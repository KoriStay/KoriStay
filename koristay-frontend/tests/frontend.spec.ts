import { readdirSync, readFileSync } from 'node:fs'
import { test, expect } from '@playwright/test'

const marketing = 'http://127.0.0.1:4100'
const sites = 'http://127.0.0.1:4101'
const consoleUrl = 'http://127.0.0.1:4102'

test('marketing prerenders discoverable HTML and interactive controls', async ({ page, request }) => {
  const html = await (await request.get(marketing)).text()
  expect(html).toContain('Satu pintu,')
  expect(html.match(/rel="canonical"/g)).toHaveLength(1)
  expect(html).toContain('application/ld+json')
  expect(await (await request.get(marketing + '/sitemap.xml')).text()).toContain(
    '<loc>https://koristay.com/</loc>',
  )
  await page.goto(marketing)
  await page.getByLabel('Foto berikutnya').click()
  await expect(page.getByAltText(/Kamar bernuansa/)).toBeVisible()
  await page.locator('summary').first().click()
  await expect(page.locator('details p').first()).toBeVisible()
})

test('FAQ and closing links work before hydration', async ({ browser }) => {
  const page = await browser.newPage({ javaScriptEnabled: false, viewport: { width: 390, height: 844 } })
  await page.goto(marketing + '/#faq')
  const items = page.locator('#faq details')
  await expect(items).toHaveCount(6)
  for (const item of await items.all()) {
    const summary = item.locator('summary')
    await summary.press('Enter')
    await expect(item.locator('p')).toBeVisible()
    await summary.press('Space')
    await expect(item.locator('p')).toBeHidden()
  }
  const closing = page.getByRole('region', { name: 'Lihat dari sisi tamu.' })
  await expect(closing.getByRole('link', { name: 'Buka demo villa' })).toHaveAttribute(
    'href',
    (await page.locator('.hero .ks-button').getAttribute('href'))!,
  )
  await expect(closing.getByRole('link', { name: /Masuk/ })).toHaveAttribute(
    'href',
    (await page.locator('header .login').getAttribute('href'))!,
  )
  expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(390)
  await page.close()
})

for (const width of [390, 803, 1440]) {
  test('interactive feature previews at ' + width, async ({ page }) => {
    await page.setViewportSize({ width, height: 900 })
    await page.goto(marketing + '/#fitur', { waitUntil: 'networkidle' })
    const section = page.locator('#fitur')
    const button = (name: string) => section.getByRole('button', { name, exact: true })
    const height = () => section.evaluate((el) => el.offsetHeight)
    const initial = await height()
    await button('Rina Dewi, Suite Taman').press('Enter')
    await expect(section.getByText('15–18 Des')).toBeVisible()
    await button('Website villa').press('Space')
    await expect(section.getByRole('link', { name: 'Lihat website' })).toHaveAttribute(
      'href',
      (await page.locator('.hero .ks-button').getAttribute('href')) ?? '',
    )
    await expect(section.getByText('15–18 Des')).toBeHidden()
    expect(await height()).toBe(initial)
    await button('Akses tim').click()
    await button('Villa Taman').click()
    await expect(section.getByText(/Nadia Dewi/)).toBeVisible()
    await expect(section.getByText(/Bayu Arif/)).toHaveCount(0)
    expect(await height()).toBe(initial)
    await button('Reservasi').click()
    await expect(button('Rina Dewi, Suite Taman')).toHaveAttribute('aria-pressed', 'true')
  })
}

for (const width of [320, 803, 1440]) {
  test('owner walkthrough at ' + width, async ({ page }) => {
    await page.setViewportSize({ width, height: 900 })
    await page.goto(marketing + '/#cara-kerja', { waitUntil: 'networkidle' })
    const section = page.locator('#cara-kerja')
    const height = await section.evaluate((el) => el.offsetHeight)
    const status = section.locator('[aria-live]')
    await expect(status).toContainText('Undangan diterima')
    for (const [name, result, photo] of [
      ['Siapkan villa dan tim', 'Akses staf diberikan', 'suite'],
      ['Sambut tamu', 'Check-in berhasil', 'ocean'],
      ['Terima undangan', 'Undangan diterima', 'pool'],
    ] as const) {
      const step = section.getByRole('button', { name })
      await step.press('Enter')
      await expect(step).toHaveAttribute('aria-pressed', 'true')
      await expect(status).toContainText(result)
      await expect(section.getByRole('img')).toHaveAttribute('src', '/images/' + photo + '-sm.webp')
      expect(await section.evaluate((el) => el.offsetHeight)).toBe(height)
    }
    await expect(section.getByRole('link', { name: 'Baca panduan lengkap' })).toHaveAttribute(
      'href',
      '/cara-kerja',
    )
    await expect(section.getByRole('link', { name: 'Masuk ke workspace' })).toHaveAttribute(
      'href',
      (await page.locator('header .login').getAttribute('href'))!,
    )
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(width)
  })
}

for (const width of [390, 803, 1440]) {
  test('villa template gallery at ' + width, async ({ page, request }) => {
    await page.setViewportSize({ width, height: 900 })
    await page.goto(marketing + '/#template', { waitUntil: 'networkidle' })
    const gallery = page.locator('#template')
    const base = new URL((await page.locator('.hero .ks-button').getAttribute('href'))!)
    const height = await gallery.evaluate((el) => el.offsetHeight)
    for (const [theme, domain, name] of [
      ['laras', 'jogja.', 'Villa Taman Jogja'],
      ['rimba', '', 'Rumah Sawah Ubud'],
      ['pesisir', 'rajaampat.', 'Villa Teluk'],
    ] as const) {
      const button = gallery.getByRole('button', { name: new RegExp(theme, 'i') })
      await button.press('Enter')
      await expect(button).toHaveAttribute('aria-pressed', 'true')
      await expect(gallery.locator('.caption strong')).toHaveText(name)
      await expect(gallery.getByRole('link', { name: 'Semua template' })).toHaveAttribute(
        'href',
        '/template#' + theme,
      )
      await expect(gallery.getByRole('link', { name: 'Buka demo' })).toHaveAttribute(
        'href',
        base.protocol + '//' + domain + base.host + '/',
      )
      expect(await gallery.evaluate((el) => el.offsetHeight)).toBe(height)
      expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(width)
      if (width === 803) {
        for (const path of ['/', '/en']) {
          const response = await request.get(sites + path, { headers: { Host: domain + 'localhost' } })
          expect(response.status()).toBe(200)
          expect(response.headers()['x-robots-tag']).toBe('noindex')
          const html = await response.text()
          expect(html).toContain('<main class="' + theme + '"')
          expect(html).toContain(name)
        }
      }
    }
  })
}

for (const width of [320, 803, 1440]) {
  test('flat prices at ' + width, async ({ page }) => {
    await page.setViewportSize({ width, height: 900 })
    await page.goto(marketing + '/#harga', { waitUntil: 'networkidle' })
    const pricing = page.locator('#harga')
    const amounts = pricing.locator('article strong')
    await expect(amounts).toHaveText(['Rp149.000', 'Rp299.000', 'Rp599.000'])
    await pricing.getByRole('button', { name: /Tahunan/ }).press('Enter')
    await expect(amounts).toHaveText(['Rp1.490.000', 'Rp2.990.000', 'Rp5.990.000'])
    await expect(pricing.locator('article')).toHaveCount(3)
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(width)
    if (process.env.KS_CAPTURE)
      await pricing.screenshot({ path: 'test-results/pricing-' + width + '.png' })
    await pricing.getByRole('button', { name: 'Bulanan' }).click()
    await expect(amounts.first()).toHaveText('Rp149.000')
  })
}

test('marketing footer links, contacts and payment methods', async ({ page }) => {
  await page.goto(marketing, { waitUntil: 'networkidle' })
  const footer = page.getByRole('contentinfo')
  await expect(footer.getByRole('navigation', { name: 'Quick Links' }).getByRole('link')).toHaveCount(7)
  for (const name of ['WhatsApp', 'Instagram', 'TikTok', 'Threads', 'Email']) {
    await expect(footer.getByAltText(name)).toBeVisible()
  }
  await footer.scrollIntoViewIfNeeded()
  for (const label of ['GoPay', 'QRIS', 'BNI', 'BRI', 'Mandiri', 'Permata']) {
    const logo = footer.getByAltText(label, { exact: true })
    await expect(logo).toBeVisible()
    await expect
      .poll(() => logo.evaluate((img) => (img as HTMLImageElement).naturalWidth))
      .toBeGreaterThan(0)
  }
  for (const label of ['Virtual Account', 'Credit Card']) {
    await expect(footer.locator('.payments li').filter({ hasText: label }).locator('svg')).toBeVisible()
  }
  await expect(footer.locator('small')).toContainText('©')
  for (const width of [1440, 803, 390, 320]) {
    await page.setViewportSize({ width, height: 1000 })
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(width)
    if (process.env.KS_CAPTURE)
      await footer.screenshot({ path: 'test-results/footer-' + width + '.png' })
  }
  await footer.getByRole('link', { name: 'Fitur' }).click()
  await expect(page).toHaveURL(/\/fitur\/?$/)
  await expect(page.locator('h1')).toHaveText('Fitur KoriStay.')
})

for (const width of [803, 390]) {
  test('fixed marketing navigation at ' + width, async ({ page }) => {
    await page.setViewportSize({ width, height: 689 })
    await page.goto(marketing, { waitUntil: 'networkidle' })
    const header = page.locator('header')
    const mark = header.getByRole('link', { name: 'Beranda KoriStay' })
    const green = 'rgb(33, 106, 60)'
    expect(await page.locator('.hero').boundingBox()).toEqual({ x: 0, y: 0, width, height: 689 })
    await expect(mark).toHaveCSS('color', 'rgb(255, 255, 255)')
    if (process.env.KS_CAPTURE) await page.screenshot({ path: '/tmp/nav-top-' + width + '.jpg' })
    for (const label of ['Fitur', 'Cara kerja', 'Template', 'Harga', 'FAQ']) {
      const link = header.locator('nav a').filter({ hasText: label })
      if (label === 'Fitur') {
        await expect(link).toHaveAttribute('href', '/fitur')
        await page.getByRole('link', { name: 'Jelajahi fitur' }).click()
      } else {
        const id = label.toLowerCase().replace(' ', '-')
        await expect(link).toHaveAttribute('href', '/' + id)
        await page.locator('#' + id).evaluate((el) => el.scrollIntoView())
      }
      await expect(link).toHaveAttribute('aria-current', 'location')
      await expect(link).toHaveCSS('color', green)
      await expect(mark).toHaveCSS('color', green)
      await expect(header.locator('.login')).toHaveCSS('border-top-color', 'rgb(0, 0, 0)')
      await expect(header).toHaveCSS('position', 'fixed')
      if (process.env.KS_CAPTURE && label === 'Fitur') {
        await page.waitForTimeout(500)
        await page.screenshot({ path: '/tmp/nav-scroll-' + width + '.jpg' })
      }
    }
    await mark.click()
    await expect(mark).toHaveCSS('color', 'rgb(255, 255, 255)')
    await expect(header.locator('nav [aria-current]')).toHaveText('Beranda')
  })
}

test('host isolation, languages, unpublished paths and sitemap', async ({ request }) => {
  const get = (host: string, path = '/') =>
    request.get(sites + path, {
      headers: { Host: host, 'X-Tenant': 'forged', 'X-Forwarded-Host': 'evil.example' },
      maxRedirects: 0,
    })
  const pages = await Promise.all(
    ['localhost', 'canggu.localhost', 'localhost', 'canggu.localhost'].map((host) => get(host, '/en')),
  )
  for (const [i, r] of pages.entries()) {
    const html = await r.text()
    expect(r.status()).toBe(200)
    expect(html).toContain(i % 2 ? 'Villa Kori Canggu' : 'Rumah Sawah Ubud')
    expect(html).not.toContain(i % 2 ? 'Rumah Sawah Ubud' : 'Villa Kori Canggu')
    expect(html).toContain('hreflang="id"')
    expect(html).toContain('application/ld+json')
    expect(html.match(/rel="canonical"/g)).toHaveLength(1)
    expect(r.headers()['cache-control']).toContain('no-store')
  }
  const papua = await (await get('rajaampat.localhost')).text()
  expect(papua).toContain('Raja Ampat, Papua Barat Daya')
  expect(papua).not.toContain('Bali')
  expect(await (await get('jogja.localhost', '/unit/suite-taman')).text()).toContain(
    'Sleman, DI Yogyakarta',
  )
  expect((await get('evil.example')).status()).toBe(404)
  expect((await get('canggu.localhost', '/unit/suite-taman')).status()).toBe(404)
  const xml = await (await get('localhost', '/sitemap.xml')).text()
  expect(xml).toContain('/en/unit/suite-taman')
  expect(xml).not.toContain('ocean-pool-villa')
  const redirect = await get('alias.example', '/unit/live')
  expect(redirect.status()).toBe(301)
  expect(redirect.headers().location).toBe('https://villa.example/unit/live')
  const live = await get('villa.example', '/unit/live')
  expect(await live.text()).toContain('Kamar Live')
  expect(live.headers()['x-robots-tag']).toBeUndefined()
  expect(await (await get('villa.example', '/robots.txt')).text()).toContain(
    'https://villa.example/sitemap.xml',
  )
})

test('guest detail navigation and localized capacity filters', async ({ page }) => {
  await page.goto('http://localhost:4101')
  await page.getByLabel('Jumlah tamu').selectOption('4')
  await expect(page.locator('.rooms a')).toHaveCount(2)
  await page.locator('.rooms a').first().click()
  await expect(page.locator('h1')).toHaveText('Villa Kolam Dua Kamar')
  await page.getByRole('link', { name: 'EN', exact: true }).click()
  await expect(page.locator('h1')).toHaveText('Two-bedroom pool villa')
})

test('login, opaque session, workspace switching and logout', async ({ page, request }) => {
  const response = await page.goto(consoleUrl)
  expect(response?.headers()['x-robots-tag']).toContain('noindex')
  expect(
    (
      await request.post(consoleUrl + '/api/auth/login', {
        headers: { origin: 'https://other.example' },
        data: {},
      })
    ).status(),
  ).toBe(403)
  await page.getByLabel('Email').fill('staff@example.org')
  await page.getByLabel('Kata sandi', { exact: true }).fill('demo-password')
  const login = page.waitForResponse((r) => r.url().endsWith('/api/auth/login'))
  await page.getByRole('button', { name: 'Masuk' }).click()
  const auth = await login
  expect(auth.status()).toBe(200)
  expect(await auth.text()).not.toContain('TEST-ONLY-SERVER-TOKEN')
  expect((await page.context().cookies()).some((c) => c.httpOnly && c.name === 'ks-local')).toBeTruthy()
  await expect(page.getByText('Villa ubud')).toBeVisible()
  await page.getByLabel('Workspace', { exact: true }).click()
  await page.getByRole('option', { name: 'Demo Canggu' }).click()
  await expect(page.getByText('Villa canggu')).toBeVisible()
  await expect(page.getByText('Villa ubud')).toHaveCount(0)
  await page.getByRole('button', { name: 'Properti', exact: true }).click()
  await expect(page.getByRole('heading', { name: 'Properti' })).toBeVisible()
  let finishRestore!: () => void
  const restore = new Promise<void>((resolve) => {
    finishRestore = resolve
  })
  await page.route('**/api/auth/me', async (route) => {
    await restore
    await route.continue()
  })
  try {
    await page.reload({ waitUntil: 'domcontentloaded' })
    await expect(page.getByRole('status')).toContainText('Memulihkan sesi')
    await expect(page.getByRole('button', { name: 'Masuk' })).toHaveCount(0)
  } finally {
    finishRestore()
  }
  await expect(page.getByRole('heading', { name: 'Properti' })).toBeVisible()
  await expect(page.getByRole('combobox', { name: 'Workspace' })).toHaveText('Demo Canggu')
  await page.evaluate(() =>
    sessionStorage.setItem(
      'ks.console.navigation',
      JSON.stringify({
        workspace: 'canggu',
        section: 'tenants',
      }),
    ),
  )
  await page.reload()
  await expect(page.getByRole('heading', { name: 'Properti' })).toHaveCount(0)
  await expect(page.getByText('Villa canggu')).toBeVisible()

  await page.getByRole('button', { name: 'Keluar' }).click()
  await expect(page.getByRole('button', { name: 'Masuk' })).toBeVisible()
})

test('failed logout locks the console across reloads until the session is closed', async ({ page }) => {
  await page.goto(consoleUrl)
  await page.getByLabel('Email').fill('staff@example.org')
  await page.getByLabel('Kata sandi', { exact: true }).fill('demo-password')
  await page.getByRole('checkbox').check()
  await page.getByRole('button', { name: 'Masuk' }).click()
  await expect(page.getByText('Villa ubud')).toBeVisible()
  const other = await page.context().newPage()
  await other.goto(consoleUrl)
  await expect(other.getByText('Villa ubud')).toBeVisible()
  await page.route('**/api/auth/logout', (route) => route.abort())
  let restored = false
  page.on('request', (request) => {
    if (request.url().endsWith('/api/auth/me')) restored = true
  })
  await page.getByRole('button', { name: 'Keluar' }).click()
  await expect(page.getByRole('alert')).toContainText('Sesi mungkin masih aktif')
  await expect(other.getByText('Villa ubud')).toHaveCount(0)
  await page.reload()
  await expect(page.getByRole('button', { name: 'Coba keluar lagi' })).toBeEnabled()
  expect(restored).toBe(false)
  await page.unroute('**/api/auth/logout')
  await page.evaluate(() => window.dispatchEvent(new Event('online')))
  await expect(page.getByRole('button', { name: 'Masuk' })).toBeVisible()
  await expect(other.getByRole('button', { name: 'Masuk' })).toBeVisible()
  expect((await page.context().cookies()).some((c) => c.name === 'ks-local')).toBe(false)
  await page.reload()
  await expect(page.getByRole('button', { name: 'Masuk' })).toBeVisible()
})

for (const [remember, hours] of [
  [false, 8],
  [true, 30 * 24],
] as const)
  test('sign-in lasts ' + hours + ' hours and leaves nothing usable on disk', async ({ page }) => {
    await page.goto(consoleUrl)
    await page.getByLabel('Email').fill('staff@example.org')
    await page.getByLabel('Kata sandi', { exact: true }).fill('demo-password')
    const choice = page.getByRole('checkbox', { name: /Ingat saya/ })
    await expect(choice).not.toBeChecked()
    if (remember) await choice.check()
    await page.getByRole('button', { name: 'Masuk' }).click()
    await expect(page.getByText('Villa ubud')).toBeVisible()

    const cookie = (await page.context().cookies()).find((c) => c.name === 'ks-local')!
    expect(Math.abs(cookie.expires - Date.now() / 1000 - hours * 3600)).toBeLessThan(60)
    const files = readdirSync('.data/sessions').map((name) => ({
      name,
      text: readFileSync('.data/sessions/' + name, 'utf8'),
    }))
    const stored = files.find(
      ({ text }) => JSON.parse(text).expires > Date.now() + (hours - 1) * 3600000,
    )
    expect(stored).toBeTruthy()
    expect(JSON.stringify(files)).not.toContain('TEST-ONLY-SERVER-TOKEN')
    expect(JSON.stringify(files)).not.toContain(cookie.value)

    await page.getByRole('button', { name: 'Keluar' }).click()
    await expect(page.getByRole('button', { name: 'Masuk' })).toBeVisible()
    expect(readdirSync('.data/sessions')).toHaveLength(files.length - 1)
  })

for (const width of [390, 1440])
  test('responsive layouts at ' + width, async ({ page }) => {
    await page.setViewportSize({ width, height: 900 })
    for (const [i, url] of [marketing, 'http://localhost:4101', consoleUrl].entries()) {
      await page.goto(url, { waitUntil: 'networkidle' })
      await expect(page.locator('h1')).toBeVisible()
      expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(width)
      if (process.env.KS_CAPTURE)
        await page.screenshot({ path: 'test-results/preview-' + width + '-' + i + '.jpg' })
    }
  })
