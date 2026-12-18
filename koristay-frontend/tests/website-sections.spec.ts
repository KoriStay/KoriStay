import { expect, test } from '@playwright/test'
import contract from '../../contracts/website/sections.json' with { type: 'json' }
import { villaTemplates, templateGroups, demoProfiles, villaLayouts } from '../layers/shared/templates'
import { defaultHome, defaultContent } from '../layers/shared/website/registry'
import { language, local, visibleSections } from '../apps/sites/app/features/templates/sections'
import type { PublishedSite } from '../apps/sites/shared/types/site'
import type { WebsiteHome } from '../apps/sites/shared/types/website'

const base = 'http://127.0.0.1:4101'
const hosts = { rimba: 'localhost', laras: 'jogja.localhost', pesisir: 'rajaampat.localhost' }

test('the v1 registry isolates defaults and filters hidden, empty and property-scoped sections', () => {
  for (const group of templateGroups) expect(group.themes.length).toBeGreaterThanOrEqual(3)
  expect(new Set(villaTemplates).size).toBe(villaTemplates.length)
  expect(contract.templates).toEqual(villaTemplates)
  expect(contract.schema_version).toBe(1)
  const draft = defaultHome()
  const gallery = defaultContent('gallery')
  gallery.photos.push('local')
  expect(defaultContent('gallery').photos).toEqual([])
  expect(draft.map((s) => s.id)).toEqual(contract.default_home.map((s) => s.id))
  const title = { id: 'Selamat datang', en: null }
  expect(local(title, true)).toBe(title.id)
  expect(language(title, true)).toBe('id')
  const site: PublishedSite = {
    name: 'A',
    location: 'A',
    origin: 'https://a.example',
    template: 'rimba',
    photo: 'pool',
    demo: false,
    units: ['a', 'b', 'a'].map((propertyId, i) => ({
      id: i + 1,
      propertyId,
      name: 'unit',
      en: 'unit',
      slug: 'unit-' + i,
      capacity: 2,
      price: 100,
      minNights: 1,
      image: 'pool',
      description: null,
      amenities: ['Wi-Fi'],
    })),
  }
  const home: WebsiteHome = {
    media: {},
    sections: draft,
    properties: [],
    contact: { email: null, instagram: null, whatsapp: null },
    unit_order: [3, 1],
  }
  for (const section of draft) {
    if (section.type === 'units') section.content.property = 'a'
    if (section.type === 'hero') section.visible = false
  }
  const rows = visibleSections(site, home)
  expect(rows.map((r) => r.section.type)).toEqual(['units', 'amenities'])
  expect(rows[0]!.units.map((u) => u.id)).toEqual([3, 1])
  expect(rows[1]!.amenities).toEqual(['Wi-Fi'])
  expect(visibleSections({ ...site, units: [] }, home)).toEqual([])
  expect(site.units.map((u) => u.id)).toEqual([1, 2, 3])
})

for (const theme of villaTemplates) {
  test(theme + ' renders all contract sections in both languages on the server', async ({ request }) => {
    for (const path of ['/', '/en']) {
      const response = await request.get(base + path, {
        headers: { Host: [demoProfiles[theme].domain, 'localhost'].filter(Boolean).join('.') },
      })
      expect(response.status()).toBe(200)
      const html = await response.text()
      expect(html).toContain('class="villa-home ' + theme + '"')
      expect(html.match(/<h1\b/g)).toHaveLength(1)
      expect(html.match(/fetchpriority="high"/g)).toHaveLength(1)
      expect(html.match(/rel="canonical"/g)).toHaveLength(1)
      expect(html).toContain('hreflang="en"')
      expect(html).toContain('application/ld+json')
      expect(html).toContain(path === '/' ? 'Pertanyaan umum' : 'Frequently asked questions')
      expect(html).toContain('href="#units"')
      expect(response.headers()['x-robots-tag']).toContain('noindex')
      const types = Array.from(html.matchAll(/data-section="([a-z]+)"/g), (m) => m[1])
      expect(types.sort()).toEqual(Object.keys(contract.sections).sort())
    }
  })
}
test('published hosts never inherit the demo or hidden copy', async ({ request }) => {
  const headers = { Host: 'villa.example' }
  const html = await (await request.get(base, { headers })).text()
  expect(html).not.toContain('villa@example.com')
  expect(html).not.toContain('data-section="faq"')
  expect(html).toContain('data-section="units"')
  expect(html).toContain('Kamar Live')
  const detail = await (await request.get(base + '/unit/live', { headers })).text()
  expect(detail).not.toContain('data-section=')
})

for (const width of [390, 1440]) {
  test(
    'villa sections respond to guests, carousel controls and keyboard at ' + width,
    async ({ page }) => {
      await page.setViewportSize({ width, height: 850 })
      const errors: string[] = []
      page.on('pageerror', (e) => errors.push(e.message))
      for (const host of Object.values(hosts)) {
        await page.goto('http://' + host + ':4101/', { waitUntil: 'networkidle' })
        expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(width)
        await page.locator('summary').press('Enter')
        await expect(page.locator('details p')).toBeVisible()
        await page.locator('.hero .action').click()
        await expect(page.locator('#units')).toBeInViewport()
        if (host === hosts.pesisir) {
          await page.getByRole('button', { name: 'Foto berikutnya' }).click()
          await expect
            .poll(() => page.locator('.carousel').evaluate((el) => el.scrollLeft))
            .toBeGreaterThan(0)
        }
      }
      expect(errors).toEqual([])
    },
  )
}

test('no booking target is rendered when the host has no published units', async ({ request }) => {
  const page = await request.get(base, { headers: { Host: 'empty.example' } })
  expect(page.status()).toBe(200)
  const html = await page.text()
  expect(html).toContain('Belum ada unit yang sesuai.')
  expect(html).not.toContain('href="#units"')
  expect(html).not.toContain('data-section="units"')
  expect(html).toContain('href="/cek-booking"')
})

for (const theme of villaTemplates.filter((theme) => villaLayouts[theme] === 'split')) {
  test(theme + ' keeps the photo clear of the heading on desktop and mobile', async ({ page }) => {
    await page.goto('http://' + demoProfiles[theme].domain + '.localhost:4101/')
    await page.evaluate(() => document.fonts.ready)
    for (const width of [1200, 320]) {
      await page.setViewportSize({ width, height: 800 })
      const photo = (await page.locator('.hero > img').boundingBox())!
      const heading = (await page.locator('.hero .headline').boundingBox())!
      if (width === 1200) expect(photo.x).toBeGreaterThanOrEqual(heading.x + heading.width)
      else expect(photo.y + photo.height).toBeLessThanOrEqual(heading.y + 1)
      expect(await page.locator('header.overlay').evaluate((el) => getComputedStyle(el).color)).not.toBe(
        'rgb(255, 255, 255)',
      )
      expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(width)
    }
  })
}

test('multi-property websites link only their own homes and filter inventory', async ({ request }) => {
  const read = (path: string) => request.get(base + path, { headers: { Host: 'group.example' } })
  const home = await (await read('/')).text()
  expect(home).toContain('href="/properti/utara"')
  expect(home.indexOf('Kamar selatan')).toBeLessThan(home.indexOf('Kamar utara'))
  const detail = await (await read('/en/properti/utara')).text()
  expect(detail).toContain('Kamar utara')
  expect(detail).not.toContain('Kamar selatan')
  expect(detail).toContain('https://group.example/en/properti/utara')
  expect((await read('/properti/unknown')).status()).toBe(404)
  expect(await (await read('/sitemap.xml')).text()).toContain('/en/properti/utara')
})
