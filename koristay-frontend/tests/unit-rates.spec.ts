import { test, expect, type Page } from '@playwright/test'

const host = 'http://127.0.0.1:4102'
const profile = {
  user: { name: 'Maya Sari', email_verified: true, is_super_admin: false },
  workspaces: [{ name: 'Villa Utara', slug: 'utara' }],
}
const unit = {
  id: 12,
  name: 'Kamar Taman',
  slug: 'kamar-taman',
  property_id: 'a',
  base_price: 500000,
  weekend_price: 700000,
  min_nights: 2,
  max_guests: 2,
  is_published: true,
}
const season = {
  id: '01JQ8K9Z7V4M2T6W3N5X8Y1ABC',
  unit_id: 12,
  kind: 'season',
  name: 'Natal',
  start_date: '2026-12-20',
  end_date: '2026-12-31',
  price: 900000,
  weekend_price: 1100000,
  min_nights: 3,
}

async function mock(
  page: Page,
  permissions: string[],
  calls: { method: string; path: string; body: unknown }[],
) {
  const rates = [season]
  await page.route('**/api/**', (route) => {
    const request = route.request()
    const url = new URL(request.url())
    const method = request.method()
    if (url.pathname === '/api/auth/me') return route.fulfill({ json: profile })
    if (url.pathname === '/api/erp/workspace') return route.fulfill({ json: { data: { permissions } } })
    if (method !== 'GET') calls.push({ method, path: url.pathname, body: request.postDataJSON() })
    if (url.pathname === '/api/erp/units/12/rates') {
      if (method === 'GET') return route.fulfill({ json: { data: rates } })
      const body = request.postDataJSON()
      if (body.start_date === '2026-12-25') return route.fulfill({ status: 409, json: {} })
      rates.push({ ...body, id: '01JQ8K9Z7V4M2T6W3N5X8Y1ABD', unit_id: 12 })
      return route.fulfill({ status: 201, json: { data: rates.at(-1) } })
    }
    if (url.pathname.startsWith('/api/erp/unit-rates/')) {
      if (method === 'DELETE') rates.splice(0, 1)
      return route.fulfill({ status: method === 'DELETE' ? 204 : 200, json: {} })
    }
    if (url.pathname === '/api/erp/units/12/quote')
      return route.fulfill({
        json: {
          data: {
            unit_id: 12,
            check_in: url.searchParams.get('check_in'),
            check_out: url.searchParams.get('check_out'),
            currency_code: 'IDR',
            nights: [
              { date: '2026-12-19', price: 700000 },
              { date: '2026-12-20', price: 900000 },
            ],
            total_price: 1600000,
            min_nights: 3,
            meets_min_nights: false,
          },
        },
      })
    const data = url.pathname === '/api/erp/units' ? [unit] : []
    return route.fulfill({ json: { data, meta: { last_page: 1, total: data.length } } })
  })
}

test('owner sets weekend, seasonal and special prices for a unit', async ({ page }) => {
  const calls: { method: string; path: string; body: unknown }[] = []
  await mock(page, ['units.view', 'units.update'], calls)
  await page.goto(host)
  await page.getByRole('button', { name: 'Unit', exact: true }).click()
  const card = page.locator('article').filter({ hasText: 'Kamar Taman' })
  await expect(card).toContainText('Akhir pekan Rp 700.000')
  await expect(card).toContainText('Minimal 2 malam')

  await card.getByRole('button', { name: 'Atur harga' }).click()
  const dialog = page.getByRole('dialog', { name: 'Harga unit' })
  const list = dialog.getByRole('list', { name: 'Musim dan tanggal khusus' })
  await expect(list.getByRole('listitem')).toHaveCount(1)
  await expect(list).toContainText('Natal')
  await expect(list).toContainText('20 Des 2026 – 31 Des 2026')
  await expect(list).toContainText('Rp 900.000 / malam · akhir pekan Rp 1.100.000 · minimal 3 malam')
  await expect(dialog.getByRole('button', { name: 'Simpan tarif' })).toHaveCount(0)

  await dialog.getByRole('button', { name: 'Tambah tanggal khusus' }).click()
  await dialog.getByLabel('Nama tanggal khusus').fill('Malam Natal')
  await dialog.getByLabel('Malam pertama').fill('2026-12-25')
  await dialog.getByLabel('Malam terakhir').fill('2026-12-25')
  await dialog.getByLabel('Harga per malam (Rp)').fill('1500000')
  await dialog.getByRole('button', { name: 'Simpan tarif' }).click()
  await expect(dialog.getByRole('alert')).toContainText('bentrok dengan tanggal khusus lain')
  await dialog.getByLabel('Malam pertama').fill('2026-12-24')
  await dialog.getByLabel('Malam terakhir').fill('2026-12-24')
  await dialog.getByRole('button', { name: 'Simpan tarif' }).click()
  await expect(list.getByRole('listitem')).toHaveCount(2)
  expect(calls.at(-1)).toEqual({
    method: 'POST',
    path: '/api/erp/units/12/rates',
    body: {
      kind: 'special',
      name: 'Malam Natal',
      start_date: '2026-12-24',
      end_date: '2026-12-24',
      price: 1500000,
      weekend_price: null,
      min_nights: null,
    },
  })

  await list
    .getByRole('listitem')
    .filter({ hasText: 'Natal' })
    .first()
    .getByRole('button', { name: 'Ubah' })
    .click()
  await expect(dialog.getByLabel('Nama musim')).toHaveValue('Natal')
  await dialog.getByLabel('Minimal menginap (malam, opsional)').fill('')
  await dialog.getByRole('button', { name: 'Simpan tarif' }).click()
  expect(calls.at(-1)).toMatchObject({
    method: 'PATCH',
    path: '/api/erp/unit-rates/' + season.id,
    body: { name: 'Natal', price: 900000, weekend_price: 1100000, min_nights: null },
  })
  expect(calls.at(-1)?.body).not.toHaveProperty('kind')

  await list.getByRole('listitem').first().getByRole('button', { name: 'Hapus' }).click()
  await expect(dialog).toContainText('Reservasi yang sudah ada tidak berubah')
  await dialog.getByRole('button', { name: 'Hapus tarif' }).click()
  await expect(list.getByRole('listitem')).toHaveCount(1)
  expect(calls.at(-1)).toMatchObject({ method: 'DELETE', path: '/api/erp/unit-rates/' + season.id })

  await dialog.getByRole('button', { name: 'Tutup' }).click()
  await card.getByRole('button', { name: 'Ubah' }).click()
  const form = page.getByRole('dialog', { name: 'Ubah unit' })
  await expect(form.getByLabel('Tarif akhir pekan (Rp, opsional)')).toHaveValue('700000')
  await form.getByLabel('Tarif akhir pekan (Rp, opsional)').fill('')
  await form.getByLabel('Minimal menginap (malam)').fill('1')
  await form.getByRole('button', { name: 'Simpan' }).click()
  expect(calls.at(-1)).toMatchObject({
    method: 'PATCH',
    path: '/api/erp/units/12',
    body: { weekend_price: null, min_nights: 1, base_price: 500000 },
  })
  await page.setViewportSize({ width: 390, height: 844 })
  await expect.poll(() => page.evaluate(() => document.documentElement.scrollWidth)).toBe(390)
})

test('staff without units.update only read unit prices', async ({ page }) => {
  const calls: { method: string; path: string; body: unknown }[] = []
  await mock(page, ['units.view'], calls)
  await page.goto(host)
  await page.getByRole('button', { name: 'Unit', exact: true }).click()
  await page.getByRole('button', { name: 'Atur harga' }).click()
  const dialog = page.getByRole('dialog', { name: 'Harga unit' })
  await expect(dialog).toContainText('Natal')
  await expect(dialog).toContainText('Akhir pekan')
  for (const name of ['Tambah musim', 'Tambah tanggal khusus', 'Ubah', 'Hapus', 'Simpan tarif'])
    await expect(dialog.getByRole('button', { name })).toHaveCount(0)
  expect(calls).toEqual([])
})

test('the booking form shows the price Laravel quotes for the stay', async ({ page }) => {
  await mock(page, ['bookings.view', 'bookings.create', 'units.view'], [])
  await page.goto(host)
  await page.getByRole('button', { name: 'Reservasi', exact: true }).click()
  await page.getByRole('button', { name: 'Tambah reservasi' }).click()
  const dialog = page.getByRole('dialog', { name: 'Tambah reservasi' })
  const quote = page.waitForRequest((request) => request.url().includes('/erp/units/12/quote'))
  await dialog.getByRole('combobox', { name: 'Unit', exact: true }).click()
  await page.getByRole('option', { name: /Kamar Taman/ }).click()
  await dialog.locator('input[name="check_in"]').fill('2026-12-19')
  await dialog.locator('input[name="check_out"]').fill('2026-12-21')
  const url = new URL((await quote).url())
  expect(url.searchParams.get('check_in')).toBe('2026-12-19')
  expect(url.searchParams.get('check_out')).toBe('2026-12-21')
  await expect(dialog).toContainText('Perkiraan total Rp 1.600.000 · 2 malam')
  await expect(dialog).toContainText('minimal 3 malam')
  await dialog.locator('details summary').click()
  await expect(dialog.getByRole('list', { name: 'Harga per malam' }).getByRole('listitem')).toHaveCount(
    2,
  )
})

test('saved rate changes are not reported as failed when the list cannot reload', async ({ page }) => {
  const calls: { method: string; path: string; body: unknown }[] = []
  await mock(page, ['units.view', 'units.update'], calls)
  await page.goto(host)
  await page.getByRole('button', { name: 'Unit', exact: true }).click()
  await page.getByRole('button', { name: 'Atur harga' }).click()
  const dialog = page.getByRole('dialog', { name: 'Harga unit' })
  await dialog.getByRole('button', { name: 'Ubah' }).click()
  await page.route('**/api/erp/units/12/rates', (route) => route.fulfill({ status: 503, json: {} }))
  await dialog.getByRole('button', { name: 'Simpan tarif' }).click()
  await expect(dialog.getByRole('alert')).toContainText('Perubahan tersimpan')
  await expect(dialog.getByRole('button', { name: 'Simpan tarif' })).toHaveCount(0)
  expect(calls.map((call) => call.method)).toEqual(['PATCH'])
})
