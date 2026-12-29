import { test, expect } from '@playwright/test'
const sites = 'http://127.0.0.1:4121'
const consoleUrl = 'http://127.0.0.1:4122'
const a = 'koricanggu.example'
const b = 'ubudjungle.example'
test('Laravel resolves live hosts independently across SSR, units and sitemaps', async ({ request }) => {
  const read = (host: string, path = '/') =>
    request.get(sites + path, {
      headers: { Host: host, 'X-Tenant': 'ubud-jungle', 'X-Forwarded-Host': 'forged.example' },
    })
  for (const host of ['missing.example', 'nested.' + a, 'villa.example'])
    expect((await read(host)).status()).toBe(404)
  for (const host of [a, b, a]) {
    const html = await (await read(host)).text()
    expect(html).toContain(host === a ? 'Ocean Pool Villa' : 'Valley Bamboo Suite')
    expect(html).not.toContain(host === a ? 'Valley Bamboo Suite' : 'Ocean Pool Villa')
    expect(html).toContain('href="https://' + host + '/"')
  }
  await Promise.all(
    [a, b, a, b].map(async (host) => {
      const xml = await (await read(host, '/sitemap.xml')).text()
      expect(xml).toContain('https://' + host + '/en/unit/')
      expect(xml).not.toContain(host === a ? b : a)
    }),
  )
  expect((await read('KORICANGGU.EXAMPLE.:4121', '/unit/ocean-pool-villa')).status()).toBe(200)
  expect((await read(b, '/unit/ocean-pool-villa')).status()).toBe(404)
})
// Laravel activates a custom domain once it sees exactly this answer over HTTPS.
test('a custom domain redirects to the primary host while its certificate is pending', async ({
  request,
}) => {
  const read = (path: string) =>
    request.get(sites + path, { headers: { Host: 'villaubud.test' }, maxRedirects: 0 })
  const home = await read('/')
  expect(home.status()).toBe(301)
  expect(home.headers().location).toBe('https://' + b + '/')
  expect((await read('/unit/valley-bamboo-suite?guests=2')).headers().location).toBe(
    'https://' + b + '/unit/valley-bamboo-suite?guests=2',
  )
})
test('super admin changes a subdomain and the fresh address works without deploying', async ({
  page,
}) => {
  const headers = { Origin: consoleUrl }
  expect(
    (
      await page.request.post(consoleUrl + '/api/auth/login', {
        headers,
        data: { email: 'admin@koristay.test', password: 'password' },
      })
    ).ok(),
  ).toBe(true)
  await page.goto(consoleUrl)
  await page.getByRole('button', { name: 'Tenant', exact: true }).click({ timeout: 6000 })
  const card = page.locator('article').filter({ hasText: 'kori-canggu' })
  const open = () => card.getByRole('button', { name: 'Subdomain' }).click({ timeout: 5000 })
  const dialog = page.getByRole('dialog')
  const update = async (name: string) => {
    await dialog.getByLabel('Subdomain baru').fill(name)
    await dialog.getByRole('button', { name: 'Simpan' }).click()
  }
  await open()
  await update('preview')
  await expect(dialog.getByRole('alert')).toBeVisible()
  await update('pantai123')
  await expect(card).toContainText('pantai123')
  try {
    const response = await page.request.get(sites + '/', { headers: { Host: 'pantai123.example' } })
    expect(await response.text()).toContain('Ocean Pool Villa')
    const old = await page.request.post(sites + '/api/bookings', {
      headers: { Host: a, Origin: 'https://' + a },
      data: {},
    })
    expect(old.status()).toBe(404)
  } finally {
    await open()
    await update('koricanggu')
    await expect(card).toContainText('Subdomain · koricanggu')
  }
})
