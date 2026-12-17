import { expect, test, type Page } from '@playwright/test'

const site = 'http://villa.example:4101'
test.use({ launchOptions: { args: ['--host-resolver-rules=MAP villa.example 127.0.0.1'] } })

const booking = {
  code: 'KS-TRF234',
  status: 'pending',
  checkIn: '2035-02-01',
  checkOut: '2035-02-03',
  total: 1500000,
  currency: 'IDR',
  expiresAt: '2035-01-31T06:32:00.000000Z',
  timezone: 'Asia/Makassar',
  accounts: [
    { bank: 'BCA', number: '7710223841', holder: 'PT Rumah Sawah' },
    { bank: 'Mandiri', number: '1450011882291', holder: 'PT Rumah Sawah' },
  ],
  proof: null,
}

async function book(page: Page, path: string, submit: string, answer: object) {
  await page.route('**/api/bookings', (route) => route.fulfill({ json: answer }))
  await page.goto(site + path, { waitUntil: 'networkidle' })
  await page.getByLabel('Check-in').fill('2035-02-01')
  await page.getByLabel('Check-out').fill('2035-02-03')
  await page.locator('input[autocomplete=name]').fill('Tamu Test')
  await page.locator('input[type=email]').fill('tamu@example.org')
  await page.locator('input[type=tel]').fill('+628123456789')
  await page.getByRole('button', { name: submit }).click()
}

test('a guest learns where, how much and until when to transfer right after booking', async ({
  page,
}) => {
  // This host is plain HTTP, where browsers offer no clipboard. Villas run on HTTPS.
  await page.addInitScript(() => {
    Object.defineProperty(navigator, 'clipboard', {
      value: {
        writeText: async (text: string) => {
          document.documentElement.dataset.copied = text
        },
      },
    })
  })
  await book(page, '/unit/live', 'Kirim pemesanan', booking)
  await expect(page.getByText('KS-TRF234').first()).toBeVisible()
  const details = page.getByRole('region', { name: 'Detail transfer' })
  await expect(details).toContainText(
    /Transfer Rp\s1\.500\.000 sebelum 31 Januari 2035 pukul 14\.32 WITA/,
  )
  await expect(details).toContainText('Cantumkan kode booking KS-TRF234 di berita transfer.')
  const accounts = details.getByRole('list', { name: 'Rekening tujuan' }).getByRole('listitem')
  await expect(accounts).toHaveCount(2)
  await expect(accounts.first()).toContainText('7710 2238 41')
  await expect(accounts.first()).toContainText('a.n. PT Rumah Sawah')

  await accounts.nth(1).getByRole('button', { name: 'Salin nomor rekening Mandiri' }).click()
  await expect(page.locator('html')).toHaveAttribute('data-copied', '1450011882291')
  await expect(accounts.nth(1).getByRole('button')).toContainText('Disalin')
  await expect(accounts.first().getByRole('button')).toContainText('Salin')
  await expect(details.getByText('Nomor rekening disalin.')).toBeAttached()

  await page.setViewportSize({ width: 360, height: 780 })
  await expect.poll(() => page.evaluate(() => document.documentElement.scrollWidth)).toBe(360)
  const upload = page.getByRole('link', { name: 'Cek booking dan unggah bukti' })
  await expect(upload).toBeVisible()
  await expect(upload).toHaveAttribute('href', '/cek-booking')
})

test('transfer details follow the page language and stay readable without a clipboard', async ({
  page,
}) => {
  await book(page, '/en/unit/live', 'Submit booking', booking)
  const details = page.getByRole('region', { name: 'Transfer details' })
  await expect(details).toContainText(
    /Transfer IDR\s1,500,000 before 31 January 2035 at 14:32 GMT\+8, then upload the receipt/,
  )
  await expect(details).toContainText('in the name of PT Rumah Sawah')
  await expect(details).toContainText('7710 2238 41')
  await expect(details.getByRole('button')).toHaveCount(0)
})

test('a villa without an account does not leave the guest guessing', async ({ page }) => {
  await book(page, '/unit/live', 'Kirim pemesanan', { ...booking, accounts: [] })
  const details = page.getByRole('region', { name: 'Detail transfer' })
  await expect(details).toContainText(/Total Rp\s1\.500\.000/)
  await expect(details).toContainText('Booking berlaku sampai 31 Januari 2035 pukul 14.32 WITA.')
  await expect(details).toContainText('Villa belum mencantumkan rekening transfer.')
  await expect(details.getByRole('list')).toHaveCount(0)
})

test('Cek booking repeats the accounts until a proof is in', async ({ page }) => {
  const answers = [
    booking,
    { ...booking, expiresAt: null, accounts: [], proof: { status: 'submitted' } },
    {
      ...booking,
      proof: { status: 'rejected', reason: 'amount_mismatch', message: 'Kurang Rp100.000' },
    },
    { ...booking, status: 'confirmed', expiresAt: null, accounts: [], proof: { status: 'accepted' } },
    { ...booking, expiresAt: '2020-01-01T00:00:00.000000Z', accounts: [] },
  ]
  await page.route('**/api/booking-status', (route) => route.fulfill({ json: answers.shift() }))
  await page.goto(site + '/cek-booking', { waitUntil: 'networkidle' })
  await page.getByLabel('Kode booking').fill('KS-TRF234')
  await page.getByLabel('Email').fill('tamu@example.org')
  const check = page.getByRole('button', { name: 'Cek status' })
  const details = page.getByRole('region', { name: 'Detail transfer' })

  await check.click()
  await expect(details).toContainText('7710 2238 41')
  await expect(page.getByRole('button', { name: 'Unggah bukti' })).toBeVisible()

  await check.click()
  await expect(page.getByText('Bukti transfer menunggu verifikasi.')).toBeVisible()
  await expect(details).toHaveCount(0)

  await check.click()
  await expect(page.getByText('Kurang Rp100.000')).toBeVisible()
  await expect(details).toContainText('Kirim bukti baru sebelum 31 Januari 2035 pukul 14.32 WITA.')
  await expect(details).toContainText('Rekening villa, bila Anda masih perlu transfer:')
  await expect(details).toContainText('1450 0118 8229 1')
  // The guest may have paid already, so the page must not ask for the full amount again.
  await expect(details).not.toContainText('1.500.000')

  await check.click()
  await expect(page.getByText('Dikonfirmasi')).toBeVisible()
  await expect(details).toHaveCount(0)

  await check.click()
  await expect(page.getByText('Menunggu konfirmasi')).toBeVisible()
  await expect(details).toHaveCount(0)
  await expect(page.getByRole('button', { name: 'Unggah bukti' })).toHaveCount(0)
})

test('the site server passes on accounts and leaves contact details out', async ({ request }) => {
  const headers = { Host: 'villa.example', Origin: 'https://villa.example' }
  const made = await request.post('http://127.0.0.1:4101/api/bookings', { headers, data: {} })
  expect(await made.json()).toEqual({
    code: 'KS-DEMO',
    status: 'pending',
    checkIn: '2035-02-01',
    checkOut: '2035-02-02',
    total: 100000,
    currency: 'IDR',
    expiresAt: '2035-01-31T00:00:00Z',
    timezone: 'Asia/Makassar',
    accounts: [{ bank: 'BCA', number: '7710223841', holder: 'PT Rumah Sawah' }],
    proof: null,
  })
})
