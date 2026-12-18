import { test, expect } from '@playwright/test'
import { resolve } from 'node:path'

test('owner manages the library and orders unit photos through Nitro', async ({ page }) => {
  test.setTimeout(60000)
  const host = 'http://127.0.0.1:4122'
  const headers = { Origin: host, 'X-Tenant': 'kori-canggu' }
  const login = await page.request.post(host + '/api/auth/login', {
    headers,
    data: { email: 'owner@koricanggu.test', password: 'password' },
  })
  expect(login.ok()).toBe(true)
  await page.goto(host)
  const click = (name: string) =>
    page.getByRole('button', { name, exact: true }).click({ timeout: 5000 })
  await click('Pustaka foto')
  const dialog = page.getByRole('dialog')
  for (const name of ['Balkon', 'Teras']) {
    await page
      .locator('input[type=file]')
      .setInputFiles(resolve('layers/shared/public/images/pool-sm.webp'))
    await page.getByLabel('Deskripsi foto (ID)').fill(name)
    await click('Unggah foto')
    await expect(page.locator('.gallery button').filter({ hasText: name })).toContainText('Privat')
  }
  await page.locator('.gallery button').filter({ hasText: 'Balkon' }).click()
  await dialog.getByLabel('Deskripsi foto (ID)').fill('Balkon atas')
  await click('Simpan')
  await expect(page.locator('.gallery')).toContainText('Balkon atas')
  await click('Unit')
  const card = page.locator('article').filter({ hasText: 'Ocean Pool Villa' })
  await card.getByText('Foto (0)').click({ timeout: 5000 })
  for (const name of ['Balkon atas', 'Teras']) {
    await click('Pilih atau unggah foto')
    await click(name)
  }
  await click('Jadikan sampul')
  await click('Simpan')
  await expect(card).toContainText('Foto (2)')
  const read = async () =>
    (await (await page.request.get(host + '/api/erp/units', { headers })).json()).data.find(
      (u: { name: string }) => u.name === 'Ocean Pool Villa',
    ).photos
  expect(await read()).toMatchObject([
    { alt: { id: 'Teras' }, is_public: true },
    { alt: { id: 'Balkon atas' } },
  ])
  await click('Pustaka foto')
  const terrace = page.locator('.gallery button').filter({ hasText: 'Teras' })
  await terrace.click()
  await click('Hapus foto')
  await click('Ya, hapus foto')
  await expect(dialog.getByRole('alert')).toContainText('digunakan')
  await click('Tutup')
  await click('Unit')
  await card.getByText('Foto (2)').click()
  for (let i = 0; i < 2; i++) await dialog.getByRole('button', { name: 'Lepas foto' }).first().click()
  await click('Simpan')
  await expect(card).toContainText('Foto (0)')
  await click('Pustaka foto')
  for (const name of ['Balkon atas', 'Teras']) {
    const photo = page.locator('.gallery button').filter({ hasText: name })
    await photo.click()
    await click('Hapus foto')
    await click('Ya, hapus foto')
    await expect(photo).toHaveCount(0)
  }

  const properties = host + '/api/erp/properties'
  const created = await page.request.post(properties, {
    headers,
    data: { name: 'Villa Tepi', slug: 'villa-tepi', code: 'MFT1', type: 'villa' },
  })
  expect(created.ok()).toBe(true)
  const property = (await created.json()).data.id
  await click('Unit')
  await click('Pustaka foto')
  await page.getByRole('combobox', { name: 'Filter properti' }).click({ timeout: 5000 })
  await page.getByRole('option', { name: 'Villa Tepi' }).click()
  await page
    .locator('input[type=file]')
    .setInputFiles(resolve('layers/shared/public/images/pool-sm.webp'))
  await page.getByLabel('Deskripsi foto (ID)').fill('Tepi kolam')
  await click('Unggah foto')
  await expect(page.locator('.gallery')).toContainText('Tepi kolam')
  const media = host + '/api/erp/media?property_id=' + property
  const list = async (status: string) =>
    (await (await page.request.get(media + '&status=' + status, { headers })).json()).data
  expect(await list('failed')).toEqual([])
  const photos = await list('ready')
  expect(photos).toMatchObject([{ property_id: property, alt: { id: 'Tepi kolam' } }])
  expect(
    (await page.request.delete(host + '/api/erp/media/' + photos[0].id, { headers, data: {} })).ok(),
  ).toBe(true)
  expect((await page.request.delete(properties + '/' + property, { headers, data: {} })).ok()).toBe(true)
})
