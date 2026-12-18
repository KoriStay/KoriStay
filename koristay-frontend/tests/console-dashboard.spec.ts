import { test, expect, type Page } from '@playwright/test'
const host = 'http://127.0.0.1:4102'
const workspaces = [
  { name: 'Villa Utara', slug: 'utara' },
  { name: 'Villa Selatan', slug: 'selatan' },
]
const profile = { user: { name: 'Maya Sari', email_verified: true, is_super_admin: false }, workspaces }
const list = (name: string, total = 1) => ({
  data: [{ id: 'item', name, status: 'active', type: 'villa', timezone: 'Asia/Makassar' }],
  meta: { total, last_page: 1 },
})
async function openWorkspace(page: Page, name: string) {
  await page.getByLabel('Workspace', { exact: true }).click()
  await page.getByRole('option', { name }).click()
}

test('workspace changes discard delayed results and respect restricted permissions', async ({
  page,
}) => {
  let release!: () => void
  const wait = new Promise<void>((resolve) => {
    release = resolve
  })
  let first = true
  const requested: string[] = []
  await page.route('**/api/**', async (route) => {
    const path = new URL(route.request().url()).pathname
    const slug = route.request().headers()['x-tenant']
    if (path === '/api/auth/me') return route.fulfill({ json: profile })
    if (path === '/api/erp/workspace')
      return route.fulfill({
        json: { data: { permissions: ['properties.view'], property_access: 'selected' } },
      })
    requested.push(path)
    if (path === '/api/erp/properties') {
      if (first) {
        first = false
        await wait
        return route.fulfill({ json: list('Hasil lama') })
      }
      return route.fulfill({ json: list('Properti ' + slug, 37) })
    }
    return route.fulfill({ status: 403, json: {} })
  })
  await page.goto(host)
  await expect.poll(() => first).toBe(false)
  // Leaving a workspace cancels its pending requests, so the late answer is never delivered.
  const cancelled = page.waitForEvent('requestfailed', (r) => r.url().includes('/erp/properties'))
  await openWorkspace(page, 'Villa Selatan')
  await cancelled
  await expect(page.getByText('Properti selatan')).toBeVisible()
  await expect(page.getByText('37')).toBeVisible()
  await openWorkspace(page, 'Villa Utara')
  await expect(page.getByText('Properti utara')).toBeVisible()
  release()
  await expect(page.getByText('Hasil lama')).toHaveCount(0)
  await expect(page.getByText('Properti selatan')).toHaveCount(0)
  await expect(page.getByText('Properti utara')).toBeVisible()
  await expect(page.getByRole('button', { name: 'Tambah properti' })).toHaveCount(0)
  await expect(page.getByRole('button', { name: 'Reservasi' })).toHaveCount(0)
  expect(requested).toEqual(Array(3).fill('/api/erp/properties'))
})
test('mobile navigation, retry on access denial and session expiry', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 })
  let status = 403
  await page.route('**/api/**', (route) => {
    const path = new URL(route.request().url()).pathname
    if (path === '/api/auth/me') return route.fulfill({ json: profile })
    if (path === '/api/erp/workspace')
      return route.fulfill({ status, json: { data: { permissions: ['properties.view'] } } })
    return route.fulfill({ json: list('Villa Mawar') })
  })
  await page.goto(host)
  await expect(page.getByText('Workspace tidak tersedia.')).toBeVisible()
  status = 200
  await page.getByRole('button', { name: 'Coba lagi' }).click()
  await expect(page.getByText('Villa Mawar')).toBeVisible()
  const menu = page.getByRole('button', { name: 'Menu', exact: true })
  await menu.click()
  await expect(page.getByRole('button', { name: 'Tutup menu' })).toBeFocused()
  await page.keyboard.press('Escape')
  await expect(menu).toBeFocused()
  await menu.click()
  await page.getByRole('button', { name: 'Properti', exact: true }).click()
  await expect(page.locator('article')).toContainText('Villa Mawar')
  expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(390)
  status = 401
  await menu.click()
  await openWorkspace(page, 'Villa Selatan')
  await expect(page.getByText(/Sesi berakhir/)).toBeVisible()
  await expect(page.getByText('Villa Mawar')).toHaveCount(0)
})
test('platform admin opens tenant and returns to platform without retaining workspace data', async ({
  page,
}) => {
  await page.route('**/api/**', (route) => {
    const path = new URL(route.request().url()).pathname
    if (path === '/api/auth/me')
      return route.fulfill({ json: { user: { ...profile.user, is_super_admin: true }, workspaces: [] } })
    if (path === '/api/admin/tenants')
      return route.fulfill({
        json: { ...list('North'), data: [{ id: 't', slug: 'north', name: 'North', status: 'active' }] },
      })
    if (path === '/api/erp/workspace')
      return route.fulfill({
        json: { data: { permissions: [], is_super_admin: true, property_access: 'all' } },
      })
    if (path === '/api/erp/properties') return route.fulfill({ json: list('Villa Merah') })
    return route.fulfill({ json: { data: [], meta: { total: 0, last_page: 1 } } })
  })
  await page.goto(host)
  await expect(page.getByRole('button', { name: 'Buat tenant' })).toBeVisible()
  await page.getByRole('button', { name: 'Tenant', exact: true }).click()
  await page.getByRole('button', { name: 'Buka', exact: true }).click()
  await expect(page.getByText('Villa Merah')).toBeVisible()
  await openWorkspace(page, 'Administrasi platform')
  await expect(page.getByText('North', { exact: true })).toBeVisible()
  await expect(page.getByText('Villa Merah')).toHaveCount(0)
})

test('summary respects nullable sections and resets across workspaces', async ({ page }) => {
  await page.route('**/api/**', (route) => {
    const path = new URL(route.request().url()).pathname
    const north = route.request().headers()['x-tenant'] === 'utara'
    if (path === '/api/auth/me') return route.fulfill({ json: profile })
    if (path === '/api/erp/workspace')
      return route.fulfill({ json: { data: { permissions: ['bookings.view', 'dashboard.view'] } } })
    if (path === '/api/erp/dashboard')
      return route.fulfill({
        json: {
          data: {
            today: [{ timezone: 'Asia/Makassar', date: '2026-12-15' }],
            properties: null,
            units: null,
            bookings: north
              ? {
                  pending: 2,
                  arrivals_today: 3,
                  arrivals_waiting: 1,
                  departures_today: 1,
                  departures_waiting: 0,
                  in_house: 2,
                  occupied_units: 5,
                  occupancy_rate: 0.625,
                }
              : null,
          },
        },
      })
    if (path === '/api/erp/bookings')
      return route.fulfill({
        json: {
          data: [
            {
              id: 1,
              guest_name: north ? 'Tamu utara' : 'Tamu selatan',
              booking_code: 'KS-TAMAN2',
              status: 'confirmed',
              check_in: '2026-12-20',
              check_out: '2026-12-22',
            },
          ],
          meta: { total: 1, last_page: 1 },
        },
      })
    return route.fulfill({ status: 403, json: {} })
  })
  await page.goto(host)
  await expect(page.getByText('62,5%')).toBeVisible()
  await expect(page.getByText('1 belum check-in')).toBeVisible()
  await expect(page.getByRole('button', { name: 'Unit', exact: true })).toHaveCount(0)
  await openWorkspace(page, 'Villa Selatan')
  await expect(page.getByText('Tamu selatan')).toBeVisible()
  await expect(page.getByText('Okupansi malam ini')).toHaveCount(0)
})

test('calendar shows stays that began last month with their unit name', async ({ page }) => {
  await page.clock.setFixedTime(new Date('2026-12-16T04:00:00Z'))
  const months: (string | null)[] = []
  await page.route('**/api/**', (route) => {
    const url = new URL(route.request().url())
    if (url.pathname === '/api/auth/me') return route.fulfill({ json: profile })
    if (url.pathname === '/api/erp/workspace')
      return route.fulfill({
        json: { data: { permissions: ['bookings.view'], timezone: 'Asia/Makassar' } },
      })
    if (url.pathname === '/api/erp/bookings' && url.searchParams.has('month')) {
      months.push(url.searchParams.get('month'))
      return route.fulfill({
        json: {
          data: [
            {
              id: 7,
              unit_id: 12,
              unit_name: 'Kamar Taman',
              booking_code: 'KS-TAMAN2',
              guest_name: 'Tamu Lama',
              guests: 2,
              status: 'checked_in',
              check_in: '2026-11-28',
              check_out: '2026-12-16',
            },
          ],
          meta: { total: 1, last_page: 1 },
        },
      })
    }
    return route.fulfill({ json: { data: [], meta: { total: 0, last_page: 1 } } })
  })
  await page.goto(host)
  await page.getByRole('button', { name: 'Kalender', exact: true }).click()
  const agenda = page.getByRole('region', { name: 'Agenda harian' }).locator('article')
  await expect(agenda).toContainText(['Tamu Lama'])
  await expect(agenda).toContainText(['Keberangkatan'])
  await expect(agenda).toContainText(['Kamar Taman'])
  await expect(page.getByText('Unit #12')).toHaveCount(0)
  await page.getByRole('button', { name: 'Bulan sebelumnya' }).click()
  await expect.poll(() => months).toEqual(['2026-12', '2026-11'])
})

test('calendar filters inventory and carries the selected night and unit into the booking form', async ({
  page,
}) => {
  await page.clock.setFixedTime(new Date('2026-12-15T04:00:00Z'))
  const queries: URLSearchParams[] = []
  const units = [
    { id: 12, name: 'Kamar Taman', property_id: 'a', max_guests: 2 },
    { id: 13, name: 'Kamar Kolam', property_id: 'b', max_guests: 2 },
  ]
  await page.route('**/api/**', (route) => {
    const url = new URL(route.request().url())
    if (url.pathname === '/api/auth/me') return route.fulfill({ json: profile })
    if (url.pathname === '/api/erp/workspace')
      return route.fulfill({
        json: {
          data: {
            permissions: ['bookings.view', 'bookings.create', 'units.view', 'properties.view'],
            timezone: 'Asia/Makassar',
          },
        },
      })
    if (url.pathname === '/api/erp/availability-blocks')
      return route.fulfill({ json: { data: [], meta: { last_page: 1, total: 0 } } })
    if (url.searchParams.has('month')) {
      queries.push(url.searchParams)
      if (url.searchParams.get('property_id') === 'b')
        return route.fulfill({ json: { data: [], meta: { last_page: 1, total: 0 } } })
    }
    const data = url.pathname.endsWith('/units')
      ? units
      : url.pathname.endsWith('/properties')
        ? [
            { id: 'a', name: 'Villa A' },
            { id: 'b', name: 'Villa B' },
          ]
        : [
            {
              id: 1,
              unit_id: 12,
              unit_name: 'Kamar Taman',
              property_id: 'a',
              guest_name: 'Ayu',
              guests: 2,
              booking_code: 'KS-AYU',
              status: 'confirmed',
              check_in: '2026-12-15',
              check_out: '2026-12-16',
            },
          ]
    return route.fulfill({ json: { data, meta: { last_page: 1, total: data.length } } })
  })
  await page.goto(host)
  await page.getByRole('button', { name: 'Kalender', exact: true }).click()
  const schedule = page.getByRole('region', { name: 'Jadwal per unit' })
  await expect(
    schedule.getByRole('button', { name: 'Kamar Taman, 15 Des 2026, ada reservasi' }),
  ).toBeVisible()
  await page.getByLabel('Filter properti').click()
  await page.getByRole('option', { name: 'Villa B' }).click()
  await expect(schedule.getByText('Kamar Taman')).toHaveCount(0)
  await expect(page.getByText('Tidak ada agenda pada tanggal ini')).toBeVisible()
  expect(queries.at(-1)?.get('property_id')).toBe('b')
  const inventory = page.waitForRequest(
    (request) =>
      request.url().includes('/erp/units?') &&
      new URL(request.url()).searchParams.get('property_id') === 'b',
  )
  await page.getByRole('button', { name: 'Tambah reservasi' }).click()
  const form = page.getByRole('dialog')
  await expect(form.locator('input[name="check_in"]')).toHaveValue('2026-12-15')
  await inventory
  await form.getByRole('combobox', { name: 'Unit', exact: true }).click()
  await expect(page.getByRole('option', { name: /Kamar Kolam/ })).toBeVisible()
  await expect(page.getByRole('option', { name: /Kamar Taman/ })).toHaveCount(0)
  await page.getByRole('option', { name: /Kamar Kolam/ }).click()
  await form.getByRole('button', { name: 'Tutup' }).click()
  await expect(form).toBeHidden()
  await page.getByRole('button', { name: 'Kalender', exact: true }).click()
  await page.getByLabel('Filter properti').click()
  await page.getByRole('option', { name: 'Villa B' }).click()
  await page.getByRole('button', { name: 'Reset filter' }).click()
  await page.getByLabel('Filter unit').click()
  await page.getByRole('option', { name: 'Kamar Taman' }).click()
  await expect(schedule.getByText('Kamar Taman')).toBeVisible()
  expect(queries.at(-1)?.get('unit_id')).toBe('12')
  expect(queries.at(-1)?.has('property_id')).toBe(false)
  await expect(schedule.getByText('Kamar Kolam')).toHaveCount(0)
  await schedule.getByRole('button', { name: 'Kamar Taman, 15 Des 2026, ada reservasi' }).click()
  await expect(
    page.getByText('Unit ini sudah memiliki reservasi untuk malam yang dipilih.'),
  ).toBeVisible()
  await expect(page.getByRole('button', { name: 'Tambah reservasi' })).toHaveCount(0)
  await page.setViewportSize({ width: 390, height: 844 })
  await expect.poll(() => page.evaluate(() => document.documentElement.scrollWidth)).toBe(390)
  await schedule.getByRole('button', { name: 'Kamar Taman, 16 Des 2026, tanpa reservasi' }).click()
  await expect(page.getByRole('region', { name: 'Agenda harian' }).locator('article')).toContainText(
    'Keberangkatan',
  )
  await page.getByRole('button', { name: 'Tambah reservasi' }).click()
  const dialog = page.getByRole('dialog')
  await expect(dialog.locator('input[name="check_in"]')).toHaveValue('2026-12-16')
  await expect(dialog).toContainText('Kamar Taman')
})

test('navigation cancels a quick action while the reservations module loads', async ({ page }) => {
  await page.route('**/api/**', (route) => {
    const path = new URL(route.request().url()).pathname
    if (path === '/api/auth/me') return route.fulfill({ json: profile })
    if (path === '/api/erp/workspace')
      return route.fulfill({
        json: {
          data: {
            permissions: ['bookings.view', 'bookings.create', 'units.view'],
            timezone: 'Asia/Makassar',
          },
        },
      })
    return route.fulfill({ json: { data: [], meta: { last_page: 1, total: 0 } } })
  })
  await page.goto(host)
  const add = page.getByRole('button', { name: 'Tambah reservasi' })
  await expect(add).toBeVisible()
  let resume!: () => void
  const wait = new Promise<void>((resolve) => {
    resume = resolve
  })
  await page.route('**/_nuxt/*.js', async (route) => {
    await wait
    await route.continue()
  })
  try {
    await add.click()
    await expect(page.getByText('Memuat modul…')).toBeVisible()
    await page.getByRole('button', { name: 'Ringkasan', exact: true }).click()
  } finally {
    resume()
  }
  await page.getByRole('button', { name: 'Reservasi', exact: true }).click()
  await expect(page.getByRole('heading', { level: 1 })).toContainText('Reservasi')
  await expect(page.getByRole('dialog')).toHaveCount(0)
})

test('guest phone and reservation summary occupy separate rows', async ({ page }) => {
  const guest = {
    name: 'Dina',
    email: 'dina@example.org',
    phone: '081234567890',
    bookings: 1,
    stays: 0,
    last_check_in: '2026-12-19',
  }
  await page.route(host + '/api/**', (route) => {
    const path = new URL(route.request().url()).pathname
    if (path === '/api/auth/me') return route.fulfill({ json: profile })
    if (path === '/api/erp/workspace')
      return route.fulfill({ json: { data: { permissions: ['bookings.view'] } } })
    const data =
      path === '/api/erp/guests' ? [guest, { ...guest, email: 'other@example.org', phone: null }] : []
    return route.fulfill({ json: { data, meta: { total: data.length, last_page: 1 } } })
  })
  await page.goto(host)
  await page.getByRole('button', { name: 'Tamu', exact: true }).click()
  const cards = page.locator('.cards article')
  await expect(cards).toHaveCount(2)
  const phone = cards.first().getByText(guest.phone)
  for (const width of [1440, 390, 320]) {
    await page.setViewportSize({ width, height: 850 })
    await expect.poll(async () => (await phone.boundingBox())!.width).toBeGreaterThan(160)
    const box = (await phone.boundingBox())!
    expect(box.height).toBeLessThanOrEqual(24)
    for (const card of await cards.all()) {
      const summary = (await card.locator('dl').boundingBox())!
      expect(summary.width).toBeGreaterThanOrEqual(box.width - 1)
      expect(await card.evaluate((el) => el.scrollWidth <= el.clientWidth)).toBe(true)
    }
    expect((await cards.first().locator('dl').boundingBox())!.y).toBeGreaterThanOrEqual(
      box.y + box.height,
    )
  }
})
