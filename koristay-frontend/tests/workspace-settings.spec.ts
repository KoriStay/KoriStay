import { test, expect, type Page } from '@playwright/test'

const host = 'http://127.0.0.1:4102'
const menu = (page: Page) =>
  page.getByRole('navigation').getByRole('button', { name: 'Pengaturan workspace', exact: true })
const save = (page: Page) => page.getByRole('button', { name: 'Simpan perubahan' })
const initial = {
  name: 'Villa Selatan',
  slug: 'selatan',
  email: 'info@example.org',
  phone: '0812',
  currency_code: 'IDR',
  timezone: 'Asia/Makassar',
  country_code: 'ID',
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
    if (!req.url().endsWith('/erp/settings') || slug !== 'selatan')
      return route.fulfill({ status: 403, json: {} })
    if (req.method() === 'PATCH') {
      body = req.postDataJSON()
      if (status !== 200)
        return route.fulfill({
          status,
          json: { data: { errors: { name: ['Nama tidak boleh berisi tautan.'] } } },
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
  await page.getByLabel('Nama workspace').fill('Villa Sejuk')
  await page.getByLabel('Email', { exact: true }).fill('')
  await page.getByLabel('Telepon', { exact: true }).fill('')
  await save(page).click()
  await expect(page.getByText('Nama tidak boleh berisi tautan.')).toBeVisible()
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
