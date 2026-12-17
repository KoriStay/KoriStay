import { expect, test } from '@playwright/test'

test.use({ launchOptions: { args: ['--host-resolver-rules=MAP villa.example 127.0.0.1'] } })

for (const [path, locale, submit] of [
  ['/unit/live', 'id', 'Kirim pemesanan'],
  ['/en/unit/live', 'en', 'Submit booking'],
] as const) {
  test('booking sends the page language ' + locale, async ({ page }) => {
    let body: Record<string, unknown> | undefined
    await page.route('**/api/bookings', (route) => {
      body = route.request().postDataJSON()
      return route.fulfill({
        json: { code: 'KS-DEMO23', total: 300000, currency: 'IDR', accounts: [] },
      })
    })
    await page.goto('http://villa.example:4101' + path, { waitUntil: 'networkidle' })
    await page.getByLabel('Check-in').fill('2035-02-01')
    await page.getByLabel('Check-out').fill('2035-02-01')
    await expect(page.getByRole('alert')).toContainText(
      locale === 'id' ? 'Check-out harus setelah check-in.' : 'Check-out must be after check-in.',
    )
    await expect(page.getByRole('button', { name: submit })).toBeDisabled()
    await page.getByLabel('Check-out').fill('2035-02-04')
    await expect(page.locator('form').getByRole('status')).toContainText(
      locale === 'id' ? 'Tanggal sudah terisi' : 'Dates unavailable',
    )
    await expect(page.getByRole('button', { name: submit })).toBeDisabled()
    expect(body).toBeUndefined()
    await page.getByLabel('Check-in').fill('2035-03-10')
    await page.getByLabel('Check-out').fill('2035-03-11')
    await expect(page.locator('form').getByRole('status')).toContainText(
      locale === 'id' ? 'Minimal menginap 2 malam' : 'at least 2 nights',
    )
    await expect(page.getByRole('button', { name: submit })).toBeDisabled()
    await page.getByLabel('Check-in').fill('2035-02-01')
    await page.getByLabel('Check-out').fill('2035-02-03')
    // The total comes from Laravel, not from the unit's base price in the page.
    await expect(page.locator('form .total')).toContainText(
      locale === 'id' ? /300\.000 · 2 malam/ : /300\.000 · 2 nights/,
    )
    await expect(page.getByRole('button', { name: submit })).toBeEnabled()
    await page.locator('input[autocomplete=name]').fill('Tamu Test')
    await page.locator('input[type=email]').fill('tamu@example.org')
    await page.locator('input[type=tel]').fill('+628123456789')
    await page.getByRole('button', { name: submit }).click()
    await expect(page.getByText('KS-DEMO23')).toBeVisible()
    expect(body).toMatchObject({
      unit_id: 1,
      guest_name: 'Tamu Test',
      guest_phone: '+628123456789',
      locale,
    })
  })
}

test('a build leaves the local villa out and takes bookings over HTTPS only', async ({ request }) => {
  const server = 'http://127.0.0.1:4101'
  const local = await request.get(server + '/', { headers: { Host: 'villa.localhost' } })
  expect(local.status()).toBe(404)
  for (const [origin, status] of [
    ['https://villa.example', 200],
    ['http://villa.example', 403],
    ['http://villa.example:4101', 403],
  ] as const) {
    const booking = await request.post(server + '/api/bookings', {
      headers: { Host: 'villa.example:4101', Origin: origin },
      data: {},
    })
    expect(booking.status(), origin).toBe(status)
  }
})
