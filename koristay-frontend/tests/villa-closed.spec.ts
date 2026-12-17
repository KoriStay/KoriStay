import { expect, test } from '@playwright/test'

// Laravel refuses guests while a workspace is inactive or its plan has ended.
const site = 'http://closed.example:4101'
const headers = { Host: 'closed.example:4101' }
test.use({ launchOptions: { args: ['--host-resolver-rules=MAP closed.example 127.0.0.1'] } })

for (const [path, text, link] of [
  ['/', 'Pemesanan online sedang ditutup.', '/cek-booking'],
  ['/unit/live', 'Pemesanan online sedang ditutup.', '/cek-booking'],
  ['/en', 'Online booking is currently closed.', '/en/cek-booking'],
] as const) {
  test('a closed villa explains itself at ' + path, async ({ page }) => {
    const response = await page.goto(site + path, { waitUntil: 'networkidle' })
    expect(response?.status()).toBe(503)
    await expect(page.getByRole('heading', { level: 1 })).toHaveText('Villa Tutup')
    await expect(page.getByText(text)).toBeVisible()
    await expect(page.locator('meta[name=robots]')).toHaveAttribute('content', 'noindex')
    await expect(page.locator('#units, form')).toHaveCount(0)
    await expect(page.getByRole('link', { name: /Cek booking|Check booking/ })).toHaveAttribute(
      'href',
      link,
    )
  })
}

test('a closed villa keeps the booking check open and lists no units', async ({ page, request }) => {
  const response = await page.goto(site + '/cek-booking')
  expect(response?.status()).toBe(200)
  await expect(page.getByLabel('Kode booking')).toBeVisible()
  const sitemap = await request.get('http://127.0.0.1:4101/sitemap.xml', { headers })
  expect(await sitemap.text()).not.toContain('/unit/')
})
