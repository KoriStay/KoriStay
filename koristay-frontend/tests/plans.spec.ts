import { expect, test, type Page } from '@playwright/test'

const host = 'http://127.0.0.1:4102'
const id = '01JQ8K9Z7V4M2T6W3N5X8Y1ABG'
const limits = { properties: 1, units: 3, staff: 3 }
const full = {
  name: 'starter',
  is_trial: false,
  ends_on: null as string | null,
  ended: false,
  limits,
  usage: { properties: 1, units: 3, staff: 2 },
}
const ended = { ...full, is_trial: true, ends_on: '2026-12-16', ended: true }
const unit = {
  id: 12,
  name: 'Kamar Taman',
  slug: 'kamar-taman',
  property_id: 'a',
  base_price: 500000,
  weekend_price: null,
  min_nights: 1,
  max_guests: 2,
  is_published: true,
}
const everything = [
  'properties.view',
  'properties.create',
  'units.view',
  'units.create',
  'units.delete',
  'bookings.view',
  'bookings.create',
  'staff.view',
  'staff.invite',
  'roles.view',
  'settings.view',
]
const open = (page: Page, name: string) =>
  page.getByRole('navigation').getByRole('button', { name, exact: true }).click()

/** The villa is in Makassar, where this test says it is noon on 17 December 2026. */
async function workspace(page: Page, plan: object, access: object = { is_owner: true }) {
  const state = { plan, units: [unit], writes: [] as { method: string; path: string; body: unknown }[] }
  await page.clock.setFixedTime('2026-12-17T04:00:00Z')
  await page.route('**/api/**', (route) => {
    const request = route.request()
    const { pathname } = new URL(request.url())
    if (pathname === '/api/auth/me')
      return route.fulfill({
        json: {
          user: { id: 'me', name: 'Maya Sari', email_verified: true, is_super_admin: false },
          workspaces: [{ name: 'Villa Utara', slug: 'utara' }],
        },
      })
    if (pathname === '/api/erp/workspace')
      return route.fulfill({
        json: {
          data: {
            name: 'Villa Utara',
            slug: 'utara',
            timezone: 'Asia/Makassar',
            permissions: everything,
            property_access: 'all',
            plan: state.plan,
            ...access,
          },
        },
      })
    if (pathname === '/api/erp/settings')
      return route.fulfill({
        json: {
          data: {
            name: 'Villa Utara',
            slug: 'utara',
            email: null,
            phone: null,
            currency_code: 'IDR',
            timezone: 'Asia/Makassar',
            country_code: 'ID',
            locale: 'id',
          },
        },
      })
    if (request.method() !== 'GET') {
      state.writes.push({ method: request.method(), path: pathname, body: request.postDataJSON() })
      if (request.method() === 'DELETE') {
        state.units = []
        state.plan = { ...full, usage: { ...full.usage, units: 2 } }
        return route.fulfill({ status: 204 })
      }
      return route.fulfill({ status: 402, json: {} })
    }
    const data = pathname === '/api/erp/units' ? state.units : []
    return route.fulfill({ json: { data, meta: { last_page: 1, total: data.length } } })
  })
  await page.goto(host)
  return state
}

test('a full plan explains the closed button and opens it again after a deletion', async ({ page }) => {
  await workspace(page, full)
  // One property is all this plan allows, so the overview does not invite the owner to add another.
  await expect(page.getByRole('heading', { name: 'Halo, Maya!' })).toBeVisible()
  await expect(page.getByRole('button', { name: 'Tambah properti' })).toHaveCount(0)
  await expect(page.getByRole('button', { name: 'Tambah reservasi' })).toBeEnabled()

  await open(page, 'Unit')
  const add = page.getByRole('button', { name: 'Tambah unit' })
  await expect(add).toBeDisabled()
  await expect(page.getByText('Batas 3 unit di paket Starter sudah tercapai.')).toBeVisible()
  await page.getByRole('button', { name: 'Hapus' }).click()
  await page.getByRole('dialog').getByRole('button', { name: 'Hapus unit' }).click()
  await expect(add).toBeEnabled()
  await expect(page.getByText('sudah tercapai')).toHaveCount(0)

  await open(page, 'Undangan')
  await expect(page.getByRole('button', { name: 'Undang staf' })).toBeEnabled()
})

test('a refusal by Laravel is explained in the form', async ({ page }) => {
  // Someone else took the last place after this page was opened.
  const state = await workspace(page, { ...full, usage: { ...full.usage, properties: 0 } })
  await open(page, 'Properti')
  await page.getByRole('button', { name: 'Tambah properti' }).click()
  const dialog = page.getByRole('dialog')
  await dialog.getByLabel('Nama').fill('Rumah Kedua')
  await dialog.getByLabel('Slug').fill('rumah-kedua')
  await dialog.getByLabel('Zona waktu').click()
  await page.getByRole('option', { name: /Makassar/ }).click()
  await dialog.getByLabel('Kabupaten atau kota').fill('Badung')
  await dialog.getByLabel('Provinsi').fill('Bali')
  await dialog.getByLabel('Kode', { exact: true }).fill('DUA')
  await dialog.getByRole('button', { name: 'Simpan' }).click()
  await expect(dialog.getByRole('alert')).toContainText('sudah penuh atau masa berlakunya berakhir')
  await expect(dialog.getByLabel('Nama')).toHaveValue('Rumah Kedua')
  expect(state.writes.map((write) => write.path)).toEqual(['/api/erp/properties'])
})

for (const role of ['owner', 'staff']) {
  test('an ended plan closes additions and says what still works: ' + role, async ({ page }) => {
    const owner = role === 'owner'
    await workspace(page, ended, { is_owner: owner })
    const notice = page.getByRole('status').filter({ hasText: 'Masa coba gratis berakhir 16 Des 2026' })
    await expect(notice).toContainText('Reservasi yang sudah ada tetap dapat dikerjakan.')
    await expect(notice).toContainText(
      owner
        ? 'Hubungi admin KoriStay untuk melanjutkan.'
        : 'Hubungi pemilik workspace untuk melanjutkan.',
    )
    await expect(page.getByRole('button', { name: 'Tambah reservasi' })).toHaveCount(0)
    for (const [section, label] of [
      ['Properti', 'Tambah properti'],
      ['Unit', 'Tambah unit'],
      ['Reservasi', 'Tambah reservasi'],
      ['Undangan', 'Undang staf'],
      ['Kalender', 'Tambah reservasi'],
    ] as const) {
      await open(page, section)
      await expect(page.getByRole('button', { name: label })).toBeDisabled()
      await expect(notice).toBeVisible()
    }
  })
}

test('only the owner is warned in the last week, counted at the villa', async ({ page }) => {
  const trial = { ...full, is_trial: true }
  const state = await workspace(page, { ...trial, ends_on: '2026-12-25' })
  await expect(page.getByRole('heading', { name: 'Halo, Maya!' })).toBeVisible()
  await expect(page.getByText('Masa coba gratis berakhir')).toHaveCount(0)
  for (const [endsOn, text] of [
    ['2026-12-24', 'Masa coba gratis berakhir dalam 7 hari'],
    ['2026-12-18', 'Masa coba gratis berakhir besok'],
    ['2026-12-17', 'Masa coba gratis berakhir hari ini'],
  ] as const) {
    state.plan = { ...trial, ends_on: endsOn }
    await page.reload()
    await expect(page.getByText(text)).toBeVisible()
  }
  // 18 December has begun in Makassar while it is still the 17th in London.
  await page.clock.setFixedTime('2026-12-17T16:30:00Z')
  state.plan = { ...trial, ends_on: '2026-12-18' }
  await page.reload()
  await expect(page.getByText('Masa coba gratis berakhir hari ini')).toBeVisible()
})

test('staff are not warned about a plan that is about to end', async ({ page }) => {
  await workspace(page, { ...full, is_trial: true, ends_on: '2026-12-18' }, { is_owner: false })
  await expect(page.getByRole('heading', { name: 'Halo, Maya!' })).toBeVisible()
  await expect(page.getByText('Masa coba gratis berakhir')).toHaveCount(0)
})

test('settings show the plan and only the totals this member may see', async ({ page }) => {
  const business = {
    ...full,
    name: 'business',
    limits: { properties: 15, units: 50, staff: null },
    usage: { properties: null, units: 12, staff: 20 },
  }
  const state = await workspace(page, business, { is_owner: false })
  await open(page, 'Pengaturan')
  const card = page.getByRole('region', { name: 'Paket Business' })
  await expect(card).toContainText('Berlangganan')
  await expect(card.locator('dl > div')).toHaveText([
    'PropertiMaksimal 15',
    'Unit12 dari 50',
    'Staf20 · tanpa batas',
  ])
  state.plan = { ...full, is_trial: true, ends_on: '2027-01-16' }
  await page.reload()
  await open(page, 'Pengaturan')
  const trial = page.getByRole('region', { name: 'Paket Starter' })
  await expect(trial).toContainText('Coba gratis sampai 16 Jan 2027')
  await expect(trial.locator('dl > div').first()).toHaveText('Properti1 dari 1')
})

test('a platform admin sees and changes plans', async ({ page }) => {
  const tenant = {
    id,
    name: 'Villa Utara',
    slug: 'utara',
    timezone: 'Asia/Makassar',
    status: 'active',
    email: null,
    phone: null,
    owner: { id: 'owner', name: 'Maya', email: 'maya@example.org' },
    owner_invitation: null,
    archived_at: null,
    plan: {
      ...full,
      name: 'professional',
      ends_on: '2027-06-30',
      limits: { properties: 5, units: 15, staff: 15 },
      usage: { properties: 2, units: 3, staff: 4 },
    },
  }
  const waiting = {
    ...tenant,
    id: '01JQ8K9Z7V4M2T6W3N5X8Y1ABH',
    name: 'Villa Baru',
    slug: 'baru',
    status: 'pending_activation',
    owner: null,
    plan: { ...full, is_trial: true, usage: { properties: 0, units: 0, staff: 0 } },
  }
  const writes: { method: string; path: string; body: unknown }[] = []
  await page.route('**/api/**', (route) => {
    const request = route.request()
    const { pathname } = new URL(request.url())
    if (pathname === '/api/auth/me')
      return route.fulfill({
        json: {
          user: { id: 'me', name: 'Admin', email_verified: true, is_super_admin: true },
          workspaces: [],
        },
      })
    if (request.method() !== 'GET') {
      writes.push({ method: request.method(), path: pathname, body: request.postDataJSON() })
      return route.fulfill({ json: { data: tenant } })
    }
    const data = pathname === '/api/admin/tenants' ? [tenant, waiting] : []
    return route.fulfill({ json: { data, meta: { last_page: 1, total: data.length } } })
  })
  await page.goto(host)
  await open(page, 'Tenant')
  const row = page.locator('article').filter({ hasText: 'Villa Utara' })
  await expect(row).toContainText('Berlangganan sampai 30 Jun 2027')
  await expect(row).toContainText('2/5 properti · 3/15 unit · 4/15 staf')
  const fresh = page.locator('article').filter({ hasText: 'Villa Baru' })
  await expect(fresh).toContainText('Coba gratis mulai saat owner bergabung')

  await row.getByRole('button', { name: 'Paket' }).click()
  const dialog = page.getByRole('dialog', { name: 'Paket tenant' })
  const pick = async (label: string, option: string) => {
    await dialog.getByRole('combobox', { name: label }).click()
    await page.getByRole('option', { name: option }).click()
  }
  await expect(dialog.getByLabel('Berlaku sampai')).toHaveValue('2027-06-30')
  await expect(dialog.getByText('sudah memakai')).toHaveCount(0)
  await pick('Paket', 'Starter')
  await expect(dialog.getByText('sudah memakai')).toContainText('2 properti (batas 1), 4 staf (batas 3)')
  await dialog.getByLabel('Berlaku sampai').fill('')
  await pick('Status', 'Coba gratis')
  await dialog.getByRole('button', { name: 'Simpan' }).click()
  // A running trial needs a last day, so nothing has been sent.
  expect(writes).toEqual([])
  await pick('Status', 'Berlangganan')
  await dialog.getByRole('button', { name: 'Simpan' }).click()
  await expect(dialog).toBeHidden()

  await fresh.getByRole('button', { name: 'Paket' }).click()
  await pick('Paket', 'Business')
  await expect(dialog).toContainText('30 hari dihitung sejak owner bergabung')
  await dialog.getByRole('button', { name: 'Simpan' }).click()
  await expect(dialog).toBeHidden()
  expect(writes).toEqual([
    {
      method: 'PUT',
      path: '/api/admin/tenants/' + id + '/plan',
      body: { plan: 'starter', is_trial: false, ends_on: null },
    },
    {
      method: 'PUT',
      path: '/api/admin/tenants/' + waiting.id + '/plan',
      body: { plan: 'business', is_trial: true, ends_on: null },
    },
  ])
})

test('an invitation that no longer fits the plan is explained', async ({ page }) => {
  await page.route('**/api/**', (route) =>
    route.request().url().endsWith('/auth/me')
      ? route.fulfill({
          json: {
            user: { id: 'me', name: 'Putu', email_verified: true, is_super_admin: false },
            workspaces: [],
          },
        })
      : route.fulfill({ status: 402, json: {} }),
  )
  await page.goto(host + '/invitations/accept#token=' + 'a'.repeat(64))
  await page.getByRole('button', { name: 'Terima undangan' }).click()
  const dialog = page.getByRole('dialog', { name: 'Gabung workspace' })
  await dialog.getByRole('button', { name: 'Terima undangan' }).click()
  await expect(dialog).toContainText('Tim workspace ini sudah penuh atau paketnya berakhir.')
})

test('Nitro passes plan changes and refusals on to the console', async ({ request }) => {
  const headers = { Origin: host, 'X-Tenant': 'plan-full' }
  const login = { email: 'admin@example.org', password: 'demo-password' }
  expect((await request.post(host + '/api/auth/login', { headers, data: login })).ok()).toBe(true)
  const refused = await request.post(host + '/api/erp/units', { headers, data: {} })
  expect(refused.status()).toBe(402)
  const path = host + '/api/admin/tenants/' + id + '/plan'
  const data = { plan: 'business', is_trial: false, ends_on: null }
  expect((await (await request.put(path, { headers, data })).json()).data.received).toEqual(data)
  expect((await request.post(path, { headers, data })).status()).toBe(404)
  expect(
    (
      await request.put(path, { headers: { ...headers, Origin: 'https://foreign.example' }, data })
    ).status(),
  ).toBe(403)
})
