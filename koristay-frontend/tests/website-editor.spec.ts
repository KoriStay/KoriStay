import { test, expect, type Page } from '@playwright/test'
import { defaultHome } from '../layers/shared/website/registry'
const host = 'http://127.0.0.1:4102'
const spaces = [
  { name: 'Villa Utara', slug: 'utara' },
  { name: 'Villa Selatan', slug: 'selatan' },
]
function website(name: string, revision = 0) {
  const sections = defaultHome()
  const hero = sections.find((s) => s.type === 'hero')!
  hero.content.title.id = name
  return {
    revision,
    draft: { template: 'rimba', pages: [{ id: 'home', sections }] },
    media: [],
    published: null,
    unpublished_changes: null,
  }
}
async function open(page: Page, update: boolean, conflict = false, professional = false) {
  const sent: { revision: number; title: string }[] = []
  let release!: () => void
  const hold = new Promise<void>((resolve) => {
    release = resolve
  })
  let current = website('Villa Utara')
  await page.route('**/api/**', async (route) => {
    const req = route.request()
    const path = new URL(req.url()).pathname
    const north = req.headers()['x-tenant'] === 'utara'
    if (path === '/api/auth/me')
      return route.fulfill({
        json: {
          user: { name: 'Made', email_verified: true, is_super_admin: false },
          workspaces: spaces,
        },
      })
    if (path === '/api/erp/workspace')
      return route.fulfill({
        json: {
          data: {
            ...(professional
              ? {
                  plan: {
                    name: 'professional',
                    ended: false,
                    is_trial: false,
                    ends_on: null,
                    limits: {},
                    usage: {},
                  },
                }
              : {}),
            permissions: update
              ? ['website.view', 'website.update', 'website.publish']
              : ['website.view'],
            property_access: north ? 'all' : 'selected',
          },
        },
      })
    if (!north) return route.fulfill({ status: 403 })
    if (path === '/api/erp/website') return route.fulfill({ json: { data: current } })
    if (path === '/api/erp/website/draft') {
      const { revision, content } = req.postDataJSON()
      const title = content.pages[0].sections[0].content.title.id
      sent.push({ revision, title })
      if (conflict) {
        current = website('Sesi lain', 8)
        return route.fulfill({ status: 409, json: {} })
      }
      if (sent.length === 1) await hold
      current = website(title.trim(), revision + 1)
      return route.fulfill({ json: { data: current } })
    }
    return route.fulfill({ json: { data: [], meta: { last_page: 1 } } })
  })
  await page.goto(host)
  await page.getByRole('button', { name: 'Website', exact: true }).click()
  const input = page.locator('.editor [data-field$=".title"] input').first()
  await expect(input).toHaveValue('Villa Utara')
  return { input, sent, release }
}
test('only one save can run and later input survives a slow reply', async ({ page }) => {
  const { input, sent, release } = await open(page, true)
  await input.fill('Pertama')
  await expect.poll(() => sent.length).toBe(1)
  await input.fill('Kedua')
  await expect(page.getByRole('button', { name: 'Terbitkan' })).toBeDisabled()
  release()
  await expect
    .poll(() => sent)
    .toEqual([
      { revision: 0, title: 'Pertama' },
      { revision: 1, title: 'Kedua' },
    ])
  await expect(input).toHaveValue('Kedua')
  await expect(page.getByText('Draf tersimpan')).toBeVisible()
})
test('a save does not strip the space the owner is still typing after', async ({ page }) => {
  const { input, sent, release } = await open(page, true)
  release()
  await input.fill('Rumah ')
  await expect.poll(() => sent.length).toBe(1)
  await expect(page.getByText('Draf tersimpan')).toBeVisible()
  await input.press('End')
  await input.pressSequentially('Pinus')
  await expect(input).toHaveValue('Rumah Pinus')
  await expect.poll(() => sent.at(-1)?.title).toBe('Rumah Pinus')
})
test('a stale revision reloads without overwriting the other editor', async ({ page }) => {
  const { input, sent } = await open(page, true, true)
  await input.fill('Saya')
  await expect(input).toHaveValue('Sesi lain')
  await expect(page.getByText(/Draf sudah diubah/)).toBeVisible()
  expect(sent.length).toBe(1)
})
test('viewers cannot edit and switching to a partial workspace removes Website', async ({ page }) => {
  const { input } = await open(page, false)
  await expect(input).toBeDisabled()
  await expect(page.locator('.editor').getByRole('button', { name: /Terbitkan/ })).toHaveCount(0)
  await page.locator('.tabs').getByText('Template').click()
  const images = page.locator('.tiles img')
  await expect(images).toHaveCount(15)
  await images.evaluateAll(async (nodes) =>
    Promise.all(
      nodes.map((node) => {
        const image = node as HTMLImageElement
        image.loading = 'eager'
        return image.decode()
      }),
    ),
  )
  await expect(page.getByRole('button', { name: 'senja', exact: true })).toBeDisabled()
  await page.locator('.tabs').getByText('Tema').click()
  await expect(page.getByRole('button', { name: 'Georgia' })).toBeDisabled()
  await page.getByLabel('Workspace', { exact: true }).click()
  await page.getByRole('option', { name: 'Villa Selatan' }).click()
  await expect(page.locator('.editor')).toHaveCount(0)
  await expect(page.getByRole('button', { name: 'Website', exact: true })).toHaveCount(0)
})
test('website panels fit phones and desktop', async ({ page }) => {
  await open(page, true, false, true)
  for (const width of [320, 390, 820, 1440]) {
    await page.setViewportSize({ width, height: 850 })
    for (const tab of ['Beranda', 'Template', 'Tema']) {
      await page.locator('.tabs').getByText(tab).click()
      await expect.poll(() => page.evaluate(() => document.documentElement.scrollWidth)).toBe(width)
      expect(await page.locator('.panel').evaluate((el) => el.scrollWidth <= el.clientWidth + 1)).toBe(
        true,
      )
    }
  }
})

test('professional editor reorders by drag and caps extra pages at ten', async ({ page }) => {
  const { release } = await open(page, true, false, true)
  const rows = page.locator('.section-list button')
  await rows.first().dragTo(rows.nth(1))
  await expect(rows.nth(1)).toContainText('Pembuka')
  const add = page.getByRole('button', { name: 'Tambah halaman' })
  for (let i = 0; i < 10; i++) await add.click()
  await expect(add).toBeDisabled()
  await expect(page.getByLabel('Pilih halaman').locator('option')).toHaveCount(11)
  release()
})
