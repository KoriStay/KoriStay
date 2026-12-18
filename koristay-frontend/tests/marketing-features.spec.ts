import { featuredTemplates, villaTemplates } from '../layers/shared/templates'
import { test, expect } from '@playwright/test'

const host = 'http://127.0.0.1:4100'
const origin = process.env.NUXT_SITE_URL || 'https://koristay.com'
const pairs = [
  ['/faq', '/en/faq'],
  ['/template', '/en/templates'],
  ['/harga', '/en/pricing'],
  ['/cara-kerja', '/en/how-it-works'],
  ['/fitur', '/en/features'],
  ['/fitur/reservasi', '/en/features/reservations'],
  ['/fitur/website-villa', '/en/features/villa-website'],
  ['/fitur/akses-tim', '/en/features/team-access'],
] as const

test('marketing pages have unique metadata, reciprocal language links and visible breadcrumbs without JS', async ({
  browser,
  request,
}) => {
  const page = await browser.newPage({ javaScriptEnabled: false })
  const xml = await (await request.get(host + '/sitemap.xml')).text()
  const titles = new Set<string>()
  const descriptions = new Set<string>()
  for (const [id, en] of pairs) {
    for (const path of [id, en]) {
      const canonical = origin + path
      expect(xml).toContain('<loc>' + canonical + '</loc>')
      const res = await page.goto(host + path + '/')
      expect(res?.status()).toBe(200)
      await expect(page.locator('html')).toHaveAttribute('lang', path === id ? 'id' : 'en')
      await expect(page.locator('h1')).toHaveCount(1)
      await expect(page.locator('link[rel="canonical"]')).toHaveAttribute('href', canonical)
      await expect(page.locator('link[hreflang="id"]')).toHaveAttribute('href', origin + id)
      await expect(page.locator('link[hreflang="en"]')).toHaveAttribute('href', origin + en)
      const title = await page.title()
      titles.add(title)
      const description = await page.locator('meta[name="description"]').getAttribute('content')
      expect(description?.length).toBeGreaterThan(55)
      descriptions.add(description!)
      await expect(page.locator('meta[property="og:url"]')).toHaveAttribute('content', canonical)
      for (const prefix of ['property="og:', 'name="twitter:']) {
        await expect(page.locator('meta[' + prefix + 'title"]')).toHaveAttribute('content', title)
        await expect(page.locator('meta[' + prefix + 'description"]')).toHaveAttribute(
          'content',
          description!,
        )
        await expect(page.locator('meta[' + prefix + 'image"]')).toHaveAttribute(
          'content',
          /^https:\/\//,
        )
      }
      await expect(page.locator('meta[name="twitter:card"]')).toHaveAttribute(
        'content',
        'summary_large_image',
      )
      const nodes = JSON.parse(await page.locator('script[type="application/ld+json"]').innerText())[
        '@graph'
      ]
      const breadcrumb = nodes.find((n: Record<string, string>) => n['@type'] === 'BreadcrumbList')
      const items = breadcrumb.itemListElement
      expect(items.at(-1).item).toBe(canonical)
      expect(items.map((item: { name: string }) => item.name)).toEqual(
        await page.locator('nav[aria-label=Breadcrumb] :is(a,span)').allTextContents(),
      )
      if (id === '/faq') {
        const faq = nodes.find((n: { '@type': string[] }) => n['@type'].includes('FAQPage'))
        expect(faq.mainEntity).toHaveLength(13)
        const details = page.locator('main details')
        await expect(details).toHaveCount(13)
        await expect(page.getByRole('searchbox')).toHaveCount(0)
        for (const [i, ref] of faq.mainEntity.entries()) {
          const question = nodes.find((node: Record<string, string>) => node['@id'] === ref['@id'])
          const item = details.nth(i)
          await expect(item.locator('summary')).toHaveText(question.name)
          await item.locator('summary').press('Enter')
          await expect(item.locator('p')).toBeVisible()
          await expect(item.locator('p')).toHaveText(question.acceptedAnswer.text)
        }
      } else if (id === '/template') {
        await expect(page.locator('article h2')).toHaveText(
          villaTemplates.map((id) => id[0]!.toUpperCase() + id.slice(1)),
        )
        await expect(page.locator('article a.demo')).toHaveCount(villaTemplates.length)
        for (const theme of villaTemplates) {
          await expect(page.locator('#' + theme + ' .preview.' + theme + ' img.photo')).toHaveCount(2)
        }
      } else if (id === '/harga') {
        const rows = page.locator('main tbody tr')
        await expect(rows).toHaveCount(6)
        await expect(rows.nth(0).locator('td')).toHaveText(['Rp149.000', 'Rp299.000', 'Rp599.000'])
        await expect(rows.nth(1).locator('td')).toHaveText(['Rp1.490.000', 'Rp2.990.000', 'Rp5.990.000'])
        await expect(rows.nth(2).locator('td')).toHaveText(['Rp298.000', 'Rp598.000', 'Rp1.198.000'])
        await expect(rows.nth(3).locator('td')).toHaveText(['1', '5', '15'])
        await expect(rows.nth(4).locator('td')).toHaveText(['3', '15', '50'])
        await expect(rows.nth(5).locator('td')).toHaveText([
          '3',
          '15',
          path === id ? 'Tanpa batas' : 'Unlimited',
        ])
      } else if (id === '/cara-kerja') {
        await expect(page.locator('main .step h2')).toHaveCount(3)
        await expect(page.locator('main .step p')).toHaveCount(6)
      } else await expect(page.locator('main .card')).toHaveCount(id === '/fitur' ? 3 : 2)
    }
  }
  expect(titles.size).toBe(pairs.length * 2)
  expect(descriptions.size).toBe(pairs.length * 2)
  expect((await request.get(host + '/fitur/tidak-ada')).status()).toBe(404)
  await page.close()
})

for (const width of [390, 803, 1440]) {
  test('feature navigation and layout at ' + width, async ({ page }) => {
    await page.setViewportSize({ width, height: 850 })
    await page.goto(host + '/', { waitUntil: 'networkidle' })
    await page.getByRole('link', { name: 'Lihat semua fitur' }).click()
    await expect(page.locator('.cards a')).toHaveCount(3)
    await expect(page.locator('header')).toHaveClass(/scrolled/)
    await expect(page.locator('header nav a[aria-current=page]')).toHaveText('Fitur')
    await page.locator('a.card[href="/fitur/akses-tim"]').click()
    await expect(page.locator('h1')).toContainText('Atur akses')
    await expect(page.locator('main .steps h2')).toHaveCount(3)
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(width)
    await page.getByRole('link', { name: 'English', exact: true }).click()
    await expect(page.locator('html')).toHaveAttribute('lang', 'en')
    await expect(page.locator('header nav a[aria-current=page]')).toHaveText('Features')
    await page.locator('main .cta').click()
    await expect(page.locator('#fitur').getByRole('button', { name: /^Akses tim/ })).toHaveAttribute(
      'aria-pressed',
      'true',
    )
    if (width <= 860) await page.getByRole('button', { name: 'Menu' }).click()
    await page.locator('header a[href="/fitur"]').click()
    await expect(page.locator('h1')).toHaveText('Fitur KoriStay.')
    if (width <= 860) await page.getByRole('button', { name: 'Menu' }).click()
    await page.locator('header nav a[href="/harga"]').click()
    await expect(page.locator('h1')).toHaveText('Paket dan harga KoriStay')
  })
}

for (const width of [320, 390, 803, 1440]) {
  test('owner guide and language navigation at ' + width, async ({ page }) => {
    await page.setViewportSize({ width, height: 800 })
    await page.goto(host + '/')
    await page.locator('#cara-kerja a[href="/cara-kerja"]').click()
    await expect(page.locator('header nav [aria-current=page]')).toHaveText('Cara kerja')
    await expect(page.locator('footer a[href="/cara-kerja"]')).toHaveCount(1)
    await expect(page.locator('main .start a')).toHaveAttribute(
      'href',
      (await page.locator('header .login').getAttribute('href'))!,
    )
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(width)
    await page.locator('main a[href="#tim"]').click()
    await expect(page.locator('#tim h2')).toBeInViewport()
    await page.getByRole('link', { name: 'English', exact: true }).click()
    await expect(page.locator('header nav [aria-current=page]')).toHaveText('How it works')
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(width)
    await page.locator('main #team a').click()
    await expect(page).toHaveURL(/\/en\/features\/team-access\/?$/)
    await page.locator('footer a[href="/en/how-it-works"]').click()
    await expect(page.locator('h1')).toHaveText('From invitation to check-in.')
  })
}

for (const width of [320, 390, 803, 1440]) {
  test('compare prices and switch billing period at ' + width, async ({ page }) => {
    await page.setViewportSize({ width, height: 850 })
    await page.goto(host + '/#harga')
    await page.locator('#harga a[href="/harga"]').click()
    for (const en of [false, true]) {
      await page.waitForLoadState('networkidle')
      await expect(page.locator('header nav [aria-current=page]')).toHaveText(en ? 'Pricing' : 'Harga')
      const prices = page.locator('main article strong')
      await expect(prices).toHaveText(['Rp149.000', 'Rp299.000', 'Rp599.000'])
      await page.getByRole('button', { name: en ? /Annual/ : /Tahunan/ }).press('Enter')
      await expect(prices).toHaveText(['Rp1.490.000', 'Rp2.990.000', 'Rp5.990.000'])
      expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(width)
      await page.getByRole('button', { name: en ? 'Monthly' : 'Bulanan' }).click()
      await expect(prices.first()).toHaveText('Rp149.000')
      await page.locator('main a[href="#comparison"]').click()
      await expect(page.locator('#comparison h2')).toBeInViewport()
      expect(
        await page
          .locator('table :is(td,th)')
          .evaluateAll((cells) => cells.every((el) => el.scrollWidth <= el.clientWidth + 1)),
      ).toBe(true)
      if (!en) await page.getByRole('link', { name: 'English', exact: true }).click()
    }
    await page.locator('main a[href="/en/how-it-works"]').click()
    await expect(page.locator('footer a[href="/en/pricing"]')).toHaveCount(1)
  })
}

for (const width of [320, 390, 803, 1440]) {
  test('template gallery links and localized demos at ' + width, async ({ page }) => {
    await page.setViewportSize({ width, height: 850 })
    await page.goto(host + '/#template', { waitUntil: 'networkidle' })
    const base = new URL((await page.locator('.hero .ks-button').getAttribute('href'))!)
    await page.locator('#template').getByRole('button', { name: /laras/i }).click()
    await page.locator('#template .catalog').click()
    await expect(page.locator('#laras h2')).toBeInViewport()
    for (const en of [false, true]) {
      await expect(page.locator('header nav [aria-current=page]')).toHaveText(
        en ? 'Templates' : 'Template',
      )
      await expect(
        page.locator('footer a[href="' + (en ? '/en/templates' : '/template') + '"]'),
      ).toHaveCount(1)
      expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(width)
      for (const [theme, sub] of [
        ['pesisir', 'rajaampat.'],
        ['laras', 'jogja.'],
        ['rimba', ''],
      ] as const) {
        await page.locator('main nav a[href="#' + theme + '"]').click()
        await expect(page.locator('#' + theme + ' h2')).toBeInViewport()
        const link = page.locator('#' + theme + ' .demo')
        await expect(link).toHaveAttribute(
          'href',
          base.protocol + '//' + sub + base.host + (en ? '/en' : '/'),
        )
        await expect(link).toHaveAttribute('target', '_blank')
      }
      if (!en) await page.getByRole('link', { name: 'English', exact: true }).click()
    }
    await page.locator('main .end a').click()
    await expect(page.locator('h1')).toHaveText('KoriStay plans and pricing')
  })
}

for (const width of [320, 390, 803, 1440]) {
  test('FAQ search, navigation and recovery at ' + width, async ({ page }) => {
    await page.setViewportSize({ width, height: 850 })
    await page.goto(host + '/#faq')
    await page.locator('#faq a[href="/faq"]').click()
    for (const en of [false, true]) {
      await expect(page.locator('header nav [aria-current=page]')).toHaveText('FAQ')
      await expect(page.locator('footer a[href="' + (en ? '/en/faq' : '/faq') + '"]')).toHaveCount(1)
      const field = page.getByRole('searchbox')
      const items = page.locator('main details')
      await field.fill('  sTaRTeR  ')
      await expect(items).toHaveCount(2)
      await items.first().locator('summary').press('Space')
      await expect(items.first().locator('p')).toContainText('Rp1.490.000')
      await field.fill('xyz123nomatch')
      await expect(items).toHaveCount(0)
      await expect(page.locator('main [role=status]')).toContainText(
        en ? 'No results' : 'Tidak ada hasil',
      )
      await field.press('Escape')
      await expect(items).toHaveCount(13)
      await field.fill('check-in')
      await expect(items).toHaveCount(1)
      await page.getByRole('button', { name: en ? 'Clear search' : 'Hapus pencarian' }).click()
      await expect(items).toHaveCount(13)
      await page.locator('main nav a[href="#website"]').click()
      await expect(page.locator('#website h2')).toBeInViewport()
      expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(width)
      if (!en) await page.getByRole('link', { name: 'English', exact: true }).click()
    }
    await page.locator('#pricing .more').click()
    await expect(page).toHaveURL(/\/en\/pricing\/?$/)
  })
}

for (const width of [390, 1440]) {
  test('marketing keeps the same navigation across pages at ' + width, async ({ page }) => {
    await page.setViewportSize({ width, height: 844 })
    await page.goto(host + '/harga/', { waitUntil: 'networkidle' })
    const header = page.locator('.marketing > header')
    const original = await header.elementHandle()
    const documents: string[] = []
    page.on('request', (request) => {
      if (request.resourceType() === 'document') documents.push(request.url())
    })
    for (const [label, path] of [
      ['FAQ', '/faq'],
      ['Fitur', '/fitur'],
      ['Beranda', '/'],
    ] as const) {
      if (width === 390) await header.getByRole('button', { name: 'Menu' }).click()
      await header.locator('nav').getByRole('link', { name: label, exact: true }).click()
      await expect.poll(() => new URL(page.url()).pathname).toBe(path)
      await expect(header.locator('nav [aria-current]')).toHaveText(label)
      await expect(page.locator('main h1')).toBeVisible()
      expect(documents).toEqual([])
      expect(await original?.evaluate((element) => element.isConnected)).toBe(true)
    }
    await header.getByRole('link', { name: 'English' }).click()
    await expect(page.locator('html')).toHaveAttribute('lang', 'en')
    await expect(header.locator('nav [aria-current]')).toHaveText('Home')
    expect(documents).toEqual([])
  })
}

for (const width of [390, 1440]) {
  test('template screens scroll independently at ' + width, async ({ page }) => {
    await page.setViewportSize({ width, height: 900 })
    await page.goto(host + '/#template', { waitUntil: 'networkidle' })
    const gallery = page.locator('#template')
    const desktop = gallery.locator('.desktop .viewport')
    const phone = gallery.locator('.phone .viewport')
    for (const theme of featuredTemplates) {
      await gallery.getByRole('button', { name: new RegExp(theme, 'i') }).click()
      await expect(gallery.locator('.stage')).toHaveClass(new RegExp(theme))
      for (const screen of [desktop, phone]) {
        expect(await screen.evaluate((el) => el.scrollTop)).toBe(0)
        await screen.press('End')
        await expect
          .poll(() =>
            screen.evaluate(
              (el) => el.scrollTop > 0 && el.scrollHeight - el.clientHeight - el.scrollTop < 2,
            ),
          )
          .toBe(true)
      }
    }
  })
}

test('each catalog demo has two scrollable previews and a distinct destination', async ({ page }) => {
  await page.goto(host + '/template')
  const links = await page
    .locator('article a.demo')
    .evaluateAll((links) => links.map((link) => link.getAttribute('href')))
  expect(new Set(links).size).toBe(villaTemplates.length)
  for (const width of [320, 1440]) {
    await page.setViewportSize({ width, height: 850 })
    await page.evaluate(() => document.fonts.ready)
    const frames = page.locator('article .viewport')
    await expect(frames).toHaveCount(villaTemplates.length * 2)
    expect(
      await frames.evaluateAll((items) =>
        items
          .filter((el) => el.scrollHeight <= el.clientHeight || el.scrollWidth > el.clientWidth + 1)
          .map((el) => el.closest('article')?.id),
      ),
    ).toEqual([])
  }
})
