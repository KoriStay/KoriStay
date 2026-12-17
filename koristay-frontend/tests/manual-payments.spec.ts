import { expect, test } from '@playwright/test'

const site = 'http://127.0.0.1:4101'
const consoleUrl = 'http://127.0.0.1:4102'
const pdf = { name: 'bukti.pdf', mimeType: 'application/pdf', buffer: Buffer.from('%PDF-1.4') }
const siteHeaders = { Host: 'villa.example:4101', Origin: 'https://villa.example' }
const tenant = { 'X-Tenant': 'payments-test', Origin: consoleUrl }

test('villa accepts transfer proof only from the configured site origin', async ({ request }) => {
  const credentials = { booking_code: 'KS-PROOF', guest_email: 'guest@example.org' }
  const lookup = await request.post(site + '/api/booking-status', {
    headers: siteHeaders,
    data: credentials,
  })
  expect(lookup.ok()).toBe(true)
  expect(await lookup.json()).toMatchObject({ code: 'KS-PROOF', proof: null })
  const wrongOrigin = await request.post(site + '/api/transfer-proof', {
    headers: { ...siteHeaders, Origin: 'https://foreign.example' },
    multipart: { ...credentials, file: pdf },
  })
  expect(wrongOrigin.status()).toBe(403)
  const upload = await request.post(site + '/api/transfer-proof', {
    headers: siteHeaders,
    multipart: { ...credentials, file: pdf },
  })
  expect(upload.ok()).toBe(true)
  expect(await upload.json()).toMatchObject({ proof: { status: 'submitted' } })
  expect(await upload.text()).not.toContain('guest@example.org')
})

test('console proxies payment entries and downloads private proofs as attachments', async ({
  request,
}) => {
  const id = '01JQ8K9Z7V4M2T6W3N5X8Y1ABG'
  const file = consoleUrl + '/api/erp/transfer-proofs/' + id + '/file'
  expect((await request.get(file, { headers: tenant })).status()).toBe(401)
  expect(
    (
      await request.post(consoleUrl + '/api/auth/login', {
        headers: tenant,
        data: { email: 'staff@example.org', password: 'demo-password' },
      })
    ).ok(),
  ).toBe(true)
  const ledger = consoleUrl + '/api/erp/bookings/1/payments'
  const before = await request.get(ledger, { headers: tenant })
  expect(await before.json()).toMatchObject({ summary: { paid: 0, balance_due: 100000 } })
  const recorded = await request.post(ledger, {
    headers: tenant,
    data: { method: 'bank_transfer', amount: 100000 },
  })
  expect(recorded.ok()).toBe(true)
  const after = await request.get(ledger, { headers: tenant })
  expect(await after.json()).toMatchObject({ summary: { paid: 100000, balance_due: 0 } })
  const proof = await request.get(file, { headers: tenant })
  expect(proof.ok()).toBe(true)
  expect(proof.headers()['content-disposition']).toContain('attachment')
  expect(proof.headers()['cache-control']).toContain('no-store')
  expect(await proof.text()).toBe('%PDF-1.4')
})

test('staff records a manual payment from booking detail', async ({ page }) => {
  const row = {
    id: 1,
    booking_code: 'KS-MANUAL',
    status: 'confirmed',
    source: 'erp_manual',
    unit_id: 1,
    unit_name: 'Kamar Taman',
    guest_name: 'Ayu',
    guest_email: 'ayu@example.org',
    guests: 2,
    check_in: '2035-02-01',
    check_out: '2035-02-03',
    total_price: 100000,
  }
  let paid = 0
  let recorded: unknown
  await page.route('**/api/**', async (route) => {
    const request = route.request()
    const path = new URL(request.url()).pathname
    if (path === '/api/auth/me')
      return route.fulfill({
        json: {
          user: { id: 'owner', name: 'Ayu', email_verified: true, is_super_admin: false },
          workspaces: [{ slug: 'payments-test', name: 'Villa Test' }],
        },
      })
    if (path === '/api/erp/workspace')
      return route.fulfill({
        json: {
          data: {
            permissions: ['bookings.view', 'payments.view', 'payments.record'],
            timezone: 'Asia/Jakarta',
          },
        },
      })
    if (path === '/api/erp/bookings')
      return route.fulfill({ json: { data: [row], meta: { last_page: 1, total: 1 } } })
    if (path === '/api/erp/bookings/1') return route.fulfill({ json: { data: row } })
    if (path.endsWith('/transfer-proofs')) return route.fulfill({ json: { data: [] } })
    if (path.endsWith('/payments')) {
      if (request.method() === 'POST') {
        recorded = request.postDataJSON()
        paid = 100000
        return route.fulfill({ json: { data: {} } })
      }
      return route.fulfill({
        json: {
          data: [],
          summary: {
            paid,
            balance_due: 100000 - paid,
            refunded: 0,
            status: paid ? 'paid' : 'unpaid',
            currency_code: 'IDR',
          },
        },
      })
    }
    return route.fulfill({ json: { data: [], meta: { last_page: 1, total: 0 } } })
  })
  await page.goto(consoleUrl)
  await page.getByRole('button', { name: 'Reservasi', exact: true }).click()
  await page.getByRole('button', { name: 'Detail', exact: true }).click()
  const dialog = page.getByRole('dialog')
  await dialog.getByRole('button', { name: 'Lihat pembayaran' }).click()
  await dialog.getByRole('button', { name: 'Catat pembayaran' }).click()
  await dialog.getByLabel('Nominal').fill('100000')
  await dialog.getByRole('button', { name: 'Simpan transaksi' }).click()
  await expect(dialog.getByText('Lunas', { exact: true })).toBeVisible()
  expect(recorded).toEqual({ amount: 100000, method: 'bank_transfer', note: null })
  await expect(dialog.getByRole('button', { name: 'Catat pengembalian dana' })).toHaveCount(0)
})
