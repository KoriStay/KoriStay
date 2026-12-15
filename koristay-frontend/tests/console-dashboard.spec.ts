import { test, expect, type Page } from '@playwright/test'

const consoleUrl = 'http://127.0.0.1:4102'

async function login(page: Page, path = '') {
  await page.goto(consoleUrl + path)
  await page.getByLabel('Email').fill('staff@example.org')
  await page.getByLabel('Kata sandi', { exact: true }).fill('demo-password')
  await page.getByRole('button', { name: 'Masuk' }).click()
}
const tenant = (route: { request(): { headers(): Record<string, string> } }) =>
  route.request().headers()['x-tenant']

test('summary shows only permitted modules with API totals', async ({ page }) => {
  await login(page)
  await expect(page.getByRole('heading', { name: 'Demo Ubud' })).toBeVisible()
  await expect(page.getByText('Front Desk').first()).toBeVisible()
  await expect(page.getByText('1 properti ditugaskan')).toBeVisible()
  await expect(page.getByRole('button', { name: 'Buka Properti' })).toContainText('3')
  await expect(page.getByText('Properti diperbarui')).toBeVisible()
  await expect(page.getByText('Pelaku ubud')).toBeVisible()
  const menu = page.getByRole('navigation', { name: 'Menu utama' })
  await expect(menu.getByRole('button')).toHaveText(['Ringkasan', 'Properti', 'Aktivitas'])
  await expect(page.getByRole('button', { name: 'Tambah properti' })).toHaveCount(0)
  await expect(page.getByRole('button', { name: 'Undang staf' })).toHaveCount(0)
})

test('late response from the previous workspace is dropped', async ({ page }) => {
  let release = () => {}
  const held = new Promise<void>((resolve) => (release = resolve))
  await page.route('**/api/erp/**', async (route) => {
    if (tenant(route) === 'ubud' && !route.request().url().includes('/erp/workspace')) await held
    await route.continue()
  })
  await login(page)
  await expect(page.getByRole('heading', { name: 'Demo Ubud' })).toBeVisible()
  await page.getByRole('button', { name: 'Workspace: Demo Ubud' }).click()
  await page.getByRole('menuitemcheckbox', { name: 'Demo Canggu' }).click()
  await expect(page.getByRole('button', { name: 'Buka Properti' })).toContainText('7')
  release()
  await page.waitForLoadState('networkidle')
  await expect(page.getByRole('button', { name: 'Buka Properti' })).toContainText('7')
  await expect(page.getByText('Pelaku canggu')).toBeVisible()
  await expect(page.getByText('Pelaku ubud')).toHaveCount(0)
})

test('workspace and view survive reload, foreign slug is ignored', async ({ page }) => {
  await login(page)
  await page.getByRole('button', { name: 'Workspace: Demo Ubud' }).click()
  await page.getByRole('menuitemcheckbox', { name: 'Demo Canggu' }).click()
  await page.getByRole('button', { name: 'Properti', exact: true }).click()
  await expect(page).toHaveURL(/workspace=canggu&view=properties/)
  await page.reload()
  await expect(page.getByText('Villa canggu')).toBeVisible()
  await page.goto(consoleUrl + '/?workspace=bukan-milik-saya')
  await expect(page.getByRole('heading', { name: 'Demo Ubud' })).toBeVisible()
})

test('forbidden workspace, network failure and expired session', async ({ page }) => {
  let mode = 403
  await page.route('**/api/erp/workspace', (route) =>
    mode ? route.fulfill({ status: mode, json: {} }) : route.continue(),
  )
  await login(page)
  await expect(page.getByText('Workspace tidak tersedia')).toBeVisible()
  await expect(page.getByRole('navigation', { name: 'Menu utama' }).getByRole('button')).toHaveText([
    'Ringkasan',
  ])
  mode = 502
  await page.getByRole('button', { name: 'Coba lagi' }).click()
  await expect(page.getByText('Layanan belum terhubung')).toBeVisible()
  mode = 0
  await page.getByRole('button', { name: 'Coba lagi' }).click()
  await expect(page.getByRole('heading', { name: 'Demo Ubud' })).toBeVisible()
  await page.route('**/api/erp/properties*', (route) => route.fulfill({ status: 401, json: {} }))
  await page.getByRole('button', { name: 'Properti', exact: true }).click()
  await expect(page.getByText('Sesi berakhir. Silakan masuk kembali.')).toBeVisible()
  await expect(page.getByRole('button', { name: 'Masuk' })).toBeVisible()
})

test('mobile menu opens and closes with the keyboard', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 })
  await login(page)
  await expect(page.getByRole('heading', { name: 'Demo Ubud' })).toBeVisible()
  expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(390)
  const toggle = page.getByRole('button', { name: 'Buka sidebar' })
  await toggle.focus()
  await page.keyboard.press('Enter')
  const menu = page.getByRole('navigation', { name: 'Menu utama' })
  await expect(menu).toBeVisible()
  await page.keyboard.press('Escape')
  await expect(menu).toBeHidden()
  await toggle.click()
  await menu.getByRole('button', { name: 'Properti' }).click()
  await expect(menu).toBeHidden()
  await expect(page.getByText('Villa ubud')).toBeVisible()
})

test('property table searches through the API and hides actions without permission', async ({
  page,
}) => {
  await login(page)
  await page.getByRole('button', { name: 'Properti', exact: true }).click()
  const row = page.getByRole('row', { name: /Villa ubud/ })
  await expect(row).toContainText('Gianyar, Bali')
  await expect(row).toContainText('WITA')
  await expect(row).toContainText('Aktif')
  await expect(page.getByRole('button', { name: 'Tambah properti' })).toHaveCount(0)
  await expect(page.getByRole('button', { name: /Aksi untuk/ })).toHaveCount(0)
  const searched = page.waitForRequest(
    (r) => r.url().includes('/api/erp/properties') && r.url().includes('search=tidak'),
  )
  await page.getByLabel('Cari properti').fill('tidak ada')
  await searched
  await expect(page.getByText('Tidak ada properti yang cocok')).toBeVisible()
  await page.getByLabel('Cari properti').fill('ubud')
  await expect(row).toBeVisible()
})

test('proxy rejects unknown property filters and foreign delete origins', async ({ page, request }) => {
  await login(page)
  await expect(page.getByRole('heading', { name: 'Demo Ubud' })).toBeVisible()
  const bad = await page.evaluate(() =>
    fetch('/api/erp/properties?status=semua', { headers: { 'X-Tenant': 'ubud' } }).then((r) => r.status),
  )
  expect(bad).toBe(400)
  const id = '01JQ8K9Z7V4M2T6W3N5X8Y1ABC'
  expect(
    (
      await request.delete(consoleUrl + '/api/erp/properties/' + id, {
        headers: { origin: 'https://other.example' },
      })
    ).status(),
  ).toBe(403)
  expect(
    (
      await request.delete(consoleUrl + '/api/erp/units/1/property', { headers: { origin: consoleUrl } })
    ).status(),
  ).toBe(404)
})

test('read-only staff sees bookings, filters through the API and gets no status actions', async ({
  page,
}) => {
  await login(page, '/?workspace=canggu&view=bookings')
  const waiting = page.getByRole('row', { name: /Tamu Menunggu/ })
  await expect(waiting).toContainText('KS-TUNGGU')
  await expect(waiting).toContainText('Menunggu')
  await expect(waiting).toContainText('Kamar Taman')
  await expect(waiting).toContainText('Rp5.000.000')
  await expect(waiting).toContainText('2 malam')
  await expect(page.getByRole('button', { name: 'Reservasi manual' })).toHaveCount(0)
  await page.getByRole('button', { name: 'Aksi untuk Tamu Menunggu' }).click()
  await expect(page.getByRole('menuitem')).toHaveText(['Lihat detail'])
  await page.getByRole('menuitem', { name: 'Lihat detail' }).click()
  await expect(page.getByRole('dialog')).toContainText('tamu@example.org')
  await expect(page.getByRole('dialog').getByRole('button', { name: 'Konfirmasi' })).toHaveCount(0)
  await page.keyboard.press('Escape')
  await page.getByLabel('Status').press('Enter')
  await page.getByRole('option', { name: 'Check-in', exact: true }).click()
  await expect(page.getByRole('row', { name: /Tamu Tiba/ })).toBeVisible()
  await expect(waiting).toHaveCount(0)
  const bad = await page.evaluate(() =>
    fetch('/api/erp/bookings?sort=total_price', { headers: { 'X-Tenant': 'canggu' } }).then(
      (r) => r.status,
    ),
  )
  expect(bad).toBe(400)
})

test('read-only staff sees team, invitations and roles without management actions', async ({ page }) => {
  await login(page, '/?workspace=canggu&view=staff')
  const member = page.getByRole('row', { name: /Sari Dewi/ })
  await expect(member).toContainText('sari@example.org')
  await expect(member).toContainText('Resepsionis')
  await expect(member).toContainText('Properti terpilih')
  await expect(page.getByRole('button', { name: /Aksi untuk|Undang staf/ })).toHaveCount(0)
  await page.getByRole('button', { name: 'Undangan', exact: true }).click()
  const invitation = page.getByRole('row', { name: /baru@example.org/ })
  await expect(invitation).toContainText('Kedaluwarsa')
  await expect(page.getByRole('button', { name: /Aksi untuk|Undang staf/ })).toHaveCount(0)
  await page.getByRole('button', { name: 'Role', exact: true }).click()
  const role = page.getByRole('row', { name: /Resepsionis/ })
  await expect(role).toContainText('3 izin')
  await expect(role).toContainText('Reservasi, Properti')
  await expect(page.getByRole('button', { name: /Aksi untuk|Buat role/ })).toHaveCount(0)
})

test('owner assigns roles and property scope with the exact API payloads', async ({ page }) => {
  const sent: { url: string; body: unknown }[] = []
  const member = '01JQ8K9Z7V4M2T6W3N5X8Y1AST'
  const json = (data: unknown) => ({ json: data })
  await page.route('**/api/erp/workspace', (route) =>
    route.fulfill(
      json({
        data: {
          name: 'Demo canggu',
          permissions: [],
          roles: [],
          is_owner: true,
          property_access: 'all',
          property_ids: null,
        },
      }),
    ),
  )
  await page.route('**/api/erp/staff/' + member + '/*', (route) => {
    if (route.request().method() === 'PUT') {
      sent.push({ url: route.request().url(), body: route.request().postDataJSON() })
      return route.fulfill(json({ data: {} }))
    }
    return route.fulfill(json({ data: { id: member, property_access: 'selected', property_ids: [] } }))
  })
  await login(page, '/?workspace=canggu&view=staff')
  await page.getByRole('button', { name: 'Aksi untuk Sari Dewi' }).click()
  await page.getByRole('menuitem', { name: 'Atur role' }).click()
  const dialog = page.getByRole('dialog')
  await expect(dialog.getByRole('checkbox', { name: 'Resepsionis' })).toBeChecked()
  await dialog.getByRole('checkbox', { name: 'Resepsionis' }).click()
  await expect(dialog.getByText('Tanpa role, staf tetap menjadi anggota')).toBeVisible()
  await dialog.getByRole('button', { name: 'Simpan' }).click()
  await expect(dialog).toBeHidden()
  await page.getByRole('button', { name: 'Aksi untuk Sari Dewi' }).click()
  await page.getByRole('menuitem', { name: 'Atur akses properti' }).click()
  await dialog.getByRole('checkbox', { name: 'Villa canggu' }).click()
  await dialog.getByRole('button', { name: 'Simpan' }).click()
  await expect(dialog).toBeHidden()
  await page.getByRole('button', { name: 'Aksi untuk Sari Dewi' }).click()
  await page.getByRole('menuitem', { name: 'Atur akses properti' }).click()
  await dialog.getByRole('radio', { name: /Semua properti/ }).click()
  await expect(dialog.getByRole('checkbox')).toHaveCount(0)
  await dialog.getByRole('button', { name: 'Simpan' }).click()
  await expect(dialog).toBeHidden()
  expect(sent.map((s) => [s.url.split('/').pop(), s.body])).toEqual([
    ['roles', { role_ids: [] }],
    ['properties', { property_access: 'selected', property_ids: ['01JQ8K9Z7V4M2T6W3N5X8Y1ABC'] }],
    ['properties', { property_access: 'all', property_ids: null }],
  ])
})

test('units show linkage and filter by property, activity shows readable changes', async ({ page }) => {
  await login(page, '/?workspace=canggu&view=units')
  const linked = page.getByRole('row', { name: /Kamar Taman/ })
  await expect(linked).toContainText('Villa canggu')
  await expect(linked).toContainText('Rp2.500.000')
  await expect(linked).toContainText('Terbit')
  await expect(page.getByRole('row', { name: /Kamar Lepas/ })).toContainText('Belum dikaitkan')
  await expect(page.getByRole('button', { name: /Aksi untuk|Tambah unit/ })).toHaveCount(0)
  await page.getByLabel('Properti').press('Enter')
  await page.getByRole('option', { name: 'Villa canggu' }).click()
  await expect(page.getByRole('row', { name: /Kamar Lepas/ })).toHaveCount(0)
  await expect(linked).toBeVisible()
  await page.getByRole('button', { name: 'Aktivitas', exact: true }).click()
  const log = page.getByRole('row', { name: /Properti diperbarui/ })
  await expect(log).toContainText('Pelaku canggu')
  await expect(log).toContainText('property.updated')
  await log.getByRole('button', { name: /Detail/ }).click()
  const dialog = page.getByRole('dialog')
  await expect(dialog.getByRole('row', { name: /status/ })).toContainText('draft')
  await expect(dialog.getByRole('row', { name: /status/ })).toContainText('active')
  await page.keyboard.press('Escape')
  await page.getByLabel('Jenis aktivitas').press('Enter')
  await page.getByRole('option', { name: 'Reservasi dibuat' }).click()
  await expect(page.getByRole('row', { name: /booking.created/ })).toBeVisible()
  const bad = await page.evaluate(() =>
    fetch('/api/erp/activity-logs?from=kemarin', { headers: { 'X-Tenant': 'canggu' } }).then(
      (r) => r.status,
    ),
  )
  expect(bad).toBe(400)
})

test('super admin manages tenants on the platform and opens a workspace', async ({ page }) => {
  const sent: string[] = []
  await page.route('**/api/auth/{login,me}', async (route) => {
    const response = await route.fetch()
    if (!response.ok()) return route.fulfill({ response })
    const body = await response.json()
    body.user.is_super_admin = true
    body.workspaces = []
    await route.fulfill({ response, json: body })
  })
  await page.route('**/api/admin/tenants/**', (route) => {
    sent.push(route.request().method() + ' ' + route.request().url().split('/api/admin/tenants/')[1])
    return route.fulfill({ json: { data: {} } })
  })
  await login(page)
  await expect(page.getByRole('heading', { name: 'Administrasi platform' })).toBeVisible()
  await expect(page.getByRole('navigation', { name: 'Menu utama' }).getByRole('button')).toHaveText([
    'Ringkasan',
    'Tenant',
    'Aktivitas',
  ])
  await expect(page.getByRole('button', { name: 'Buka Tenant' })).toContainText('2')
  await expect(page.getByText('Tenant dibuat')).toBeVisible()
  await page.getByRole('button', { name: 'Buat tenant' }).click()
  const dialog = page.getByRole('dialog')
  await dialog.getByLabel('Nama bisnis').fill('Villa Pagi Hari')
  await expect(dialog.getByLabel('Slug')).toHaveValue('villa-pagi-hari')
  await dialog.getByRole('button', { name: 'Kirim undangan' }).click()
  await expect(dialog.getByText('Email tidak valid')).toBeVisible()
  await dialog.getByRole('button', { name: 'Batal' }).click()
  const waiting = page.getByRole('row', { name: /Villa Baru/ })
  await expect(waiting).toContainText('Menunggu aktivasi')
  await expect(waiting).toContainText('calon@example.org')
  await page.getByRole('button', { name: 'Aksi untuk Villa Baru' }).click()
  await expect(page.getByRole('menuitem')).toHaveText([
    'Ubah profil',
    'Kirim ulang undangan owner',
    'Cabut undangan owner',
    'Arsipkan',
  ])
  await page.getByRole('menuitem', { name: 'Kirim ulang undangan owner' }).click()
  await dialog.getByRole('button', { name: 'Kirim ulang' }).click()
  await expect(dialog).toBeHidden()
  await page.getByRole('button', { name: 'Aksi untuk Demo Ubud' }).click()
  await page.getByRole('menuitem', { name: 'Tangguhkan' }).click()
  await dialog.getByRole('button', { name: 'Tangguhkan' }).click()
  await expect(dialog).toBeHidden()
  expect(sent).toEqual([
    'POST 01JQ8K9Z7V4M2T6W3N5X8Y1AT2/owner-invitations/01JQ8K9Z7V4M2T6W3N5X8Y1AOI/resend',
    'POST 01JQ8K9Z7V4M2T6W3N5X8Y1AT1/suspend',
  ])
  await page.reload()
  await expect(page.getByRole('row', { name: /Villa Baru/ })).toBeVisible()
  await page.getByLabel('Cari tenant').fill('baru')
  await expect(page.getByRole('row', { name: /Demo Ubud/ })).toHaveCount(0)
  await page.getByLabel('Cari tenant').fill('')
  await page.getByRole('button', { name: 'Aksi untuk Demo Ubud' }).click()
  await page.getByRole('menuitem', { name: 'Buka workspace' }).click()
  await expect(page.getByRole('heading', { name: 'Demo ubud' })).toBeVisible()
  await expect(page).toHaveURL(/workspace=ubud/)
  await page.getByRole('button', { name: /Workspace: / }).click()
  await page.getByRole('menuitemcheckbox', { name: 'Administrasi platform' }).click()
  await expect(page.getByRole('heading', { name: 'Administrasi platform' })).toBeVisible()
})
