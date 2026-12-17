import { test, expect } from '@playwright/test'
const marketing = 'http://127.0.0.1:4100'
const consoleUrl = 'http://127.0.0.1:4102'
const endpoint = consoleUrl + '/api/marketing-user'

test('only the configured marketing origin receives the display name', async ({ page }) => {
  const api = page.request
  const headers = { origin: marketing }
  expect(await (await api.get(endpoint, { headers })).json()).toEqual({ name: null })
  const auth = { headers: { origin: consoleUrl }, data: {} }
  expect((await api.post(consoleUrl + '/api/auth/login', auth)).ok()).toBeTruthy()
  const denied = await api.get(endpoint, { headers: { origin: 'https://unknown.example' } })
  expect(denied.status()).toBe(403)
  expect(denied.headers()['access-control-allow-origin']).toBeUndefined()
  const profile = await api.get(endpoint, { headers })
  expect(profile.headers()['access-control-allow-origin']).toBe(marketing)
  expect(profile.headers()['access-control-allow-credentials']).toBe('true')
  expect(profile.headers()['cache-control']).toContain('no-store')
  expect(await profile.json()).toEqual({ name: 'Ayu' })
  // A default static build points at the production console. Keep tests local.
  await page.route('**/api/marketing-user', async (route) => {
    if (route.request().url() === endpoint) return route.continue()
    await route.fulfill({ response: await api.get(endpoint, { headers }) })
  })
  await page.goto(marketing)
  const link = page.locator('header .login')
  await expect(link).toHaveAccessibleName('Ayu')
  await expect(page.getByRole('link', { name: 'Buka dashboard' })).toBeVisible()
  await page.getByRole('link', { name: 'English', exact: true }).click()
  await expect(link).toHaveAccessibleName('Ayu')
  await expect(page.getByRole('link', { name: 'Open dashboard' })).toBeVisible()
  await api.post(consoleUrl + '/api/auth/logout', auth)
  await page.evaluate(() => document.dispatchEvent(new Event('visibilitychange')))
  await expect(link).toHaveText('Log in')
})
test('long names stay inside the marketing header', async ({ page }) => {
  const name = 'Ayu Putri Maharani Wijayakusuma'
  await page.route('**/api/marketing-user', (route) =>
    route.fulfill({
      json: { name },
      headers: { 'access-control-allow-origin': marketing, 'access-control-allow-credentials': 'true' },
    }),
  )
  await page.goto(marketing + '/harga/')
  const link = page.locator('header .login')
  await expect(link).toHaveAccessibleName(name)
  for (const width of [320, 381, 390, 430, 861, 1024, 1440]) {
    await page.setViewportSize({ width, height: 800 })
    expect(await page.locator("header").evaluate((el) => el.scrollWidth <= el.clientWidth)).toBeTruthy()
    await expect(link).toBeInViewport({ ratio: 1 })
  }
})
