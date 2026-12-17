import { test, expect, type Page } from '@playwright/test'

const host = 'http://127.0.0.1:4102'
const menu = (page: Page) =>
  page.getByRole('navigation').getByRole('button', { name: 'Pengaturan', exact: true })
const save = (page: Page) => page.getByRole('button', { name: 'Simpan perubahan' })
const initial = {
  name: 'Villa Selatan',
  slug: 'selatan',
  email: 'info@example.org',
  phone: '0812',
  currency_code: 'IDR',
  timezone: 'Asia/Makassar',
  country_code: null,
  locale: 'id',
}

test('rename keeps the second workspace active and sends only editable fields', async ({ page }) => {
  let data = { ...initial }
  let accountReads = 0
  let workspaceReads = 0
  let body: unknown
  let status = 422
  await page.route('**/api/**', (route) => {
    const req = route.request()
    const slug = req.headers()['x-tenant']
    if (req.url().endsWith('/auth/me')) {
      accountReads++
      return route.fulfill({
        json: {
          user: { id: 'me', name: 'Maya', email_verified: true },
          workspaces: [
            { name: 'Villa Utara', slug: 'utara' },
            { name: data.name, slug: 'selatan' },
          ],
        },
      })
    }
    if (req.url().endsWith('/erp/workspace')) {
      if (slug === 'selatan') workspaceReads++
      return route.fulfill({
        json: {
          data: {
            name: data.name,
            slug,
            permissions: slug === 'selatan' ? ['settings.view', 'settings.update'] : [],
            property_access: 'all',
          },
        },
      })
    }
    if (req.url().endsWith('/erp/bank-accounts')) return route.fulfill({ json: { data: [] } })
    if (!req.url().endsWith('/erp/settings') || slug !== 'selatan')
      return route.fulfill({ status: 403, json: {} })
    if (req.method() === 'PATCH') {
      body = req.postDataJSON()
      if (status !== 200)
        return route.fulfill({
          status,
          json: {
            data: {
              errors: {
                name: ['The name field format is invalid.'],
                email: ['The email field must be a valid email address.'],
                phone: ['The phone field must not be greater than 30 characters.'],
              },
            },
          },
        })
      data = { ...data, ...req.postDataJSON() }
    }
    return route.fulfill({ json: { data } })
  })
  await page.goto(host)
  const picker = page.getByLabel('Workspace', { exact: true })
  await expect(picker).toContainText('Villa Utara')
  await expect(menu(page)).toHaveCount(0)
  await picker.click()
  await page.getByRole('option', { name: 'Villa Selatan' }).click()
  await menu(page).click()
  await expect(page.getByRole('heading', { name: 'Pengaturan workspace' })).toBeVisible()
  await expect(page.getByText('Belum diisi')).toBeVisible()
  await page.getByLabel('Nama workspace').fill('Villa Sejuk')
  await page.getByLabel('Email', { exact: true }).fill('')
  await page.getByLabel('Telepon', { exact: true }).fill('')
  await save(page).click()
  await expect(page.getByText('Isi nama tanpa alamat web, maksimal 255 karakter.')).toBeVisible()
  await expect(page.getByText('Isi alamat email yang valid, maksimal 255 karakter.')).toBeVisible()
  await expect(page.getByText('Isi nomor telepon maksimal 30 karakter.')).toBeVisible()
  await expect(page.getByText('The name field format is invalid.')).toHaveCount(0)
  status = 403
  await save(page).click()
  await expect(page.getByRole('alert')).toContainText('tidak memiliki izin')
  status = 200
  await save(page).click()
  await expect(picker).toContainText('Villa Sejuk')
  await expect(page.getByText('Pengaturan workspace tersimpan.')).toBeVisible()
  expect(body).toEqual({ name: 'Villa Sejuk', email: null, phone: null })
  expect(workspaceReads).toBe(2)
  expect(accountReads).toBe(2)
  await page.getByLabel('Telepon', { exact: true }).fill('081234')
  await save(page).click()
  await expect(page.getByText('Pengaturan workspace tersimpan.')).toBeVisible()
  expect(workspaceReads).toBe(2)
  expect(accountReads).toBe(2)
})

for (const role of ['selected', 'viewer', 'owner', 'admin']) {
  test('workspace settings access: ' + role, async ({ page }) => {
    const admin = role === 'admin'
    const full = role === 'owner' || admin
    await page.route('**/api/**', (route) => {
      const url = route.request().url()
      if (url.endsWith('/auth/me'))
        return route.fulfill({
          json: {
            user: { id: 'me', name: 'Maya', email_verified: true, is_super_admin: admin },
            workspaces: [initial],
          },
        })
      if (url.endsWith('/erp/workspace'))
        return route.fulfill({
          json: {
            data: {
              is_owner: role === 'owner',
              is_super_admin: admin,
              property_access: role === 'viewer' ? 'all' : 'selected',
              permissions: full
                ? []
                : role === 'viewer'
                  ? ['settings.view']
                  : ['settings.view', 'settings.update'],
            },
          },
        })
      if (url.endsWith('/erp/settings')) return route.fulfill({ json: { data: initial } })
      if (url.endsWith('/erp/bank-accounts')) return route.fulfill({ json: { data: [] } })
      return route.fulfill({ status: 403, json: {} })
    })
    if (role === 'viewer') await page.setViewportSize({ width: 375, height: 800 })
    await page.goto(host)
    if (role === 'viewer') await page.getByRole('button', { name: 'Menu', exact: true }).click()
    if (admin) {
      await page.getByLabel('Workspace', { exact: true }).click()
      await page.getByRole('option', { name: 'Villa Selatan' }).click()
    }
    await menu(page).click()
    await expect(page.getByText('Asia/Makassar', { exact: true })).toBeVisible()
    await expect(page.getByLabel('Nama workspace')).toBeEditable({ editable: full })
    await expect(save(page)).toHaveCount(full ? 1 : 0)
    if (role === 'viewer') {
      expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(375)
    }
  })
}

test('draft survives both refresh controls and a delayed save refreshes identity after navigation', async ({
  page,
}) => {
  let name = initial.name
  let reads = 0
  let release!: () => void
  const pending = new Promise<void>((resolve) => {
    release = resolve
  })
  const identities: string[] = []
  await page.route('**/api/**', async (route) => {
    const req = route.request()
    const path = new URL(req.url()).pathname
    if (path === '/api/auth/me') {
      identities.push(path)
      return route.fulfill({
        json: {
          user: { id: 'me', name: 'Maya', email_verified: true },
          workspaces: [{ name, slug: initial.slug }],
        },
      })
    }
    if (path === '/api/erp/workspace') {
      identities.push(path)
      return route.fulfill({
        json: {
          data: { name, permissions: ['settings.view', 'settings.update'], property_access: 'all' },
        },
      })
    }
    if (path === '/api/erp/bank-accounts') return route.fulfill({ json: { data: [] } })
    if (path !== '/api/erp/settings') return route.fulfill({ status: 403, json: {} })
    if (req.method() === 'PATCH') {
      await pending
      name = req.postDataJSON().name
    } else reads++
    return route.fulfill({ json: { data: { ...initial, name } } })
  })
  await page.goto(host)
  await menu(page).click()
  const input = page.getByLabel('Nama workspace')
  await input.fill('Villa Baru')
  await page.getByLabel('Telepon', { exact: true }).fill('')
  for (const control of [menu(page), page.getByRole('button', { name: 'Muat ulang', exact: true })]) {
    await control.click()
    await expect(page.getByText(/Muat ulang dibatalkan/)).toBeVisible()
    await expect(input).toHaveValue('Villa Baru')
    await expect(page.getByLabel('Telepon', { exact: true })).toHaveValue('')
  }
  expect(reads).toBe(1)
  identities.length = 0
  const sent = page.waitForRequest(
    (req) => req.method() === 'PATCH' && req.url().endsWith('/erp/settings'),
  )
  await save(page).click()
  await sent
  await page.getByRole('button', { name: 'Ringkasan', exact: true }).click()
  await expect(input).toHaveCount(0)
  release()
  await expect(page.getByLabel('Workspace', { exact: true })).toContainText('Villa Baru')
  expect(identities.sort()).toEqual(['/api/auth/me', '/api/erp/workspace'])
  await expect(page.getByRole('main', { name: 'Ringkasan' })).toBeVisible()
})
