import { expect, test } from '@playwright/test'

const host = 'http://127.0.0.1:4100'
const origin = new URL(process.env.NUXT_SITE_URL || 'https://koristay.com').origin

test('marketing sitemap, internal links, fragments and social images resolve without JavaScript', async ({
  browser,
  request,
}) => {
  const robots = await (await request.get(host + '/robots.txt')).text()
  expect(robots).toContain('Sitemap: ' + origin + '/sitemap.xml')
  const xml = await (await request.get(host + '/sitemap.xml')).text()
  const locations = Array.from(xml.matchAll(/<loc>([^<]+)<\/loc>/g), (match) => new URL(match[1]!))
  const urls = new Set(locations.map((url) => url.pathname))
  expect(urls.size).toBe(locations.length)
  expect(urls.has('/')).toBe(true)
  const page = await browser.newPage({ javaScriptEnabled: false })
  const fragments = new Map<string, string[]>()
  const links = new Map<string, string[]>()
  const images = new Set<string>()
  for (const url of locations) {
    expect(url.origin).toBe(origin)
    expect(url.search + url.hash).toBe('')
    const res = await page.goto(host + url.pathname, { waitUntil: 'domcontentloaded' })
    expect(res?.status()).toBe(200)
    await expect(page.locator('h1')).toHaveCount(1)
    await expect(page.locator('link[rel=canonical]')).toHaveAttribute('href', url.href)
    await expect(page.locator('meta[name=robots]')).not.toHaveAttribute('content', /noindex/)
    const title = await page.title()
    for (const prefix of ['property="og:', 'name="twitter:']) {
      await expect(page.locator('meta[' + prefix + 'title"]')).toHaveAttribute('content', title)
      const image = new URL((await page.locator('meta[' + prefix + 'image"]').getAttribute('content'))!)
      expect(image.origin).toBe(origin)
      images.add(image.pathname)
    }
    fragments.set(
      url.pathname,
      await page.locator('[id]').evaluateAll((nodes) => nodes.map((n) => n.id)),
    )
    links.set(
      url.pathname,
      await page
        .locator('a[href]')
        .evaluateAll((nodes) => nodes.map((a) => (a as HTMLAnchorElement).href)),
    )
  }
  for (const [source, hrefs] of links) {
    for (const href of hrefs) {
      const target = new URL(href)
      if (target.origin !== host && target.origin !== origin) continue
      const path = target.pathname.replace(/\/$/, '') || '/'
      expect(urls.has(path), source + ' → ' + href).toBe(true)
      if (target.hash) expect(fragments.get(path), source + ' → ' + href).toContain(target.hash.slice(1))
    }
  }
  for (const image of images) expect((await request.head(host + image)).ok(), image).toBe(true)
  await page.close()
})

test('mobile keyboard users can skip navigation, open links and leave the menu', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 })
  await page.goto(host + '/', { waitUntil: 'networkidle' })
  await page.keyboard.press('Tab')
  await expect(page.locator('.skip')).toBeFocused()
  await page.keyboard.press('Enter')
  await expect(page.locator('main')).toBeFocused()
  const menu = page.getByRole('button', { name: 'Menu' })
  await menu.press('Enter')
  await page.keyboard.press('Tab')
  await expect(page.locator('header nav a').first()).toBeFocused()
  await page.keyboard.press('Escape')
  await expect(menu).toBeFocused()
  await expect(menu).toHaveAttribute('aria-expanded', 'false')
  await menu.press('Space')
  for (let i = 0; i < 7; i++) await page.keyboard.press('Tab')
  await expect(page.getByRole('link', { name: 'Bahasa Indonesia' })).toBeFocused()
  await expect(page.locator('header nav')).toBeHidden()
  for (let i = 0; i < 2; i++) await page.keyboard.press('Tab')
  await expect(page.locator('header .login')).toBeFocused()
})
test('mobile navigation remains usable without scripts', async ({ browser }) => {
  const page = await browser.newPage({ javaScriptEnabled: false, viewport: { width: 390, height: 844 } })
  await page.goto(host + '/en/faq/')
  await page.getByRole('link', { name: 'Menu' }).click()
  await expect(page.locator('#quick-links')).toBeInViewport()
  await page.locator('#quick-links a[href="/en/features"]').click()
  await expect(page.locator('html')).toHaveAttribute('lang', 'en')
  await expect(page.locator('h1')).toHaveText('KoriStay features.')
  await page.close()
})

test('narrowest full navigation stays on one line in both languages', async ({ page }) => {
  await page.setViewportSize({ width: 861, height: 768 })
  for (const path of ['/', '/en/features/']) {
    await page.goto(host + path, { waitUntil: 'networkidle' })
    const nav = page.locator('header nav')
    await expect(nav).toBeVisible()
    // Links are 44px touch targets and the nav fills its column, so measure the text itself.
    expect(
      await nav.locator('a').evaluateAll((links) =>
        links.every((a) => {
          const text = document.createRange()
          text.selectNodeContents(a)
          return text.getBoundingClientRect().height <= parseFloat(getComputedStyle(a).lineHeight) + 1
        }),
      ),
    ).toBe(true)
    const mark = await page.locator('header .mark').boundingBox()
    const first = await nav.locator('a').first().boundingBox()
    const last = await nav.locator('a').last().boundingBox()
    const actions = await page.locator('header .header-actions').boundingBox()
    expect(first!.x).toBeGreaterThan(mark!.x + mark!.width + 12)
    expect(last!.x + last!.width).toBeLessThan(actions!.x - 12)
  }
})
