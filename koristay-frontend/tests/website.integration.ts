import { test, expect } from '@playwright/test'
import { resolve } from 'node:path'
const host = 'http://127.0.0.1:4122'
const headers = { Origin: host, 'X-Tenant': 'kori-canggu' }
test('owner edits website content, uploads, publishes, restores and discards through Nitro', async ({
  page,
}) => {
  test.setTimeout(60000)
  const login = await page.request.post(host + '/api/auth/login', {
    headers,
    data: { email: 'owner@koricanggu.test', password: 'password' },
  })
  expect(login.ok()).toBe(true)
  const base = host + '/api/erp/website'
  const read = async () => (await (await page.request.get(base, { headers })).json()).data
  expect(
    (
      await page.request.post(base + '/publish', {
        headers: { ...headers, Origin: 'https://other.example' },
        data: { revision: 0 },
      })
    ).status(),
  ).toBe(403)
  expect(
    (
      await page.request.post(base + '/versions/invalid/restore', { headers, data: { revision: 0 } })
    ).status(),
  ).toBe(404)
  const propertyUrl = host + '/api/erp/properties'
  const created = await page.request.post(propertyUrl, {
    headers,
    data: { name: 'Rumah Pinus', code: 'WEB1', slug: 'rumah-pinus', type: 'villa' },
  })
  expect(created.ok()).toBe(true)
  const errors: string[] = []
  page.on('pageerror', (error) => errors.push(error.message))
  await page.goto(host)
  await page.getByRole('button', { name: 'Website', exact: true }).click()
  const editor = page.locator('.editor')
  const title = editor.locator('[data-field$=".title"] input').first()
  await expect(title).toBeVisible()
  const publish = async () => {
    await editor.getByRole('button', { name: /^Terbitkan/ }).click()
    await page.getByRole('dialog').getByRole('button', { name: 'Terbitkan' }).click()
  }
  await publish()
  await expect(editor.getByText('Lengkapi sebelum diterbitkan.')).toBeVisible()
  const previewUrl = 'http://127.0.0.1:4121'
  const frame = await page.request.get(previewUrl + '/preview')
  expect(frame.headers()['content-security-policy']).toContain('frame-ancestors ' + host)
  expect(frame.headers()['x-robots-tag']).toContain('noindex')
  expect(
    (await page.request.get(previewUrl + '/preview', { headers: { Host: 'villa.example' } })).status(),
  ).toBe(404)
  expect(
    (
      await page.request.post(previewUrl + '/api/preview', {
        headers: { Origin: previewUrl, 'X-Tenant': 'kori-canggu', 'X-Preview-Token': 'invalid' },
      })
    ).status(),
  ).toBe(401)
  expect((await page.request.post(previewUrl + '/api/bookings', { data: {} })).status()).toBe(404)
  const guest = () => page.request.get('http://127.0.0.1:4121/', { headers: { Host: 'villa.example' } })
  await editor.getByRole('button', { name: 'Pratinjau', exact: true }).click()
  const preview = page.frameLocator('iframe[title="Pratinjau website"]')
  await expect(preview.locator('h1')).toBeVisible({ timeout: 10000 })
  await title.fill('Rumah Pinus')
  await expect(preview.locator('h1')).toHaveText('Rumah Pinus')
  expect(await (await guest()).text()).not.toContain('Rumah Pinus')
  await editor.getByRole('button', { name: 'Tutup pratinjau' }).click()
  await editor.getByRole('button', { name: 'EN', exact: true }).click()
  await title.fill('Pine House')
  await editor.getByRole('button', { name: 'Pilih atau unggah foto' }).click()
  await editor
    .locator('input[type=file]')
    .setInputFiles(resolve('layers/shared/public/images/pool-sm.webp'))
  await editor.getByLabel('Deskripsi foto (ID)').fill('Kolam renang')
  await editor.getByRole('button', { name: 'Unggah foto', exact: true }).click()
  await editor.getByRole('button', { name: 'Kolam renang', exact: true }).click({ timeout: 12000 })
  await expect(editor.getByText('Draf tersimpan')).toBeVisible()
  await publish()
  await expect(editor.getByText('Versi 1 berhasil diterbitkan.')).toBeVisible()
  const published = await guest()
  expect(published.status()).toBe(200)
  expect(await published.text()).toContain('Rumah Pinus')
  const first = await read()
  expect(first.draft.pages[0].sections[0].content.title).toEqual({ id: 'Rumah Pinus', en: 'Pine House' })
  await editor.getByRole('button', { name: 'ID', exact: true }).click()
  await editor.getByRole('button', { name: /Pertanyaan umum/ }).click()
  await editor.getByRole('switch').click()
  await editor.getByRole('button', { name: 'Tambah pertanyaan' }).click()
  await editor.locator('.faq-item input').fill('Adakah tempat parkir?')
  await editor.locator('.faq-item textarea').fill('Ada di depan villa.')
  await editor.locator('.tabs').getByText('Pengaturan').click()
  await editor.getByLabel('Warna utama', { exact: true }).fill('#ffffff')
  await expect(editor.getByText(/Pilih warna lebih gelap/)).toBeVisible()
  await editor.getByLabel('Warna utama', { exact: true }).fill('#214736')
  await editor.getByRole('button', { name: 'Properti dan unit' }).click()
  const property = editor.locator('select')
  await expect(property).toBeVisible()
  await property.selectOption({ index: 1 })
  await editor.getByRole('button', { name: 'Isi teks properti' }).click()
  await editor.locator('textarea').first().fill('Dekat pantai')
  await expect(editor.getByText('Draf tersimpan')).toBeVisible()
  const saved = (await read()).draft
  expect(saved.properties[0].about.id).toBe('Dekat pantai')
  expect(saved.pages[0].sections.find((s: { type: string }) => s.type === 'faq')).toMatchObject({
    visible: true,
    content: { items: [{ content: { question: { id: 'Adakah tempat parkir?' } } }] },
  })
  await editor.getByRole('button', { name: 'Template', exact: true }).click()
  await editor.getByRole('button', { name: 'senja', exact: true }).click()
  await expect(editor.getByText('Draf tersimpan')).toBeVisible()
  await publish()
  await expect(editor.getByText('Versi 2 berhasil diterbitkan.')).toBeVisible()
  expect((await read()).draft.template).toBe('senja')
  await editor.getByRole('button', { name: 'Riwayat' }).click()
  await editor.getByRole('button', { name: 'Salin ke draf' }).click()
  await page.getByRole('dialog').getByRole('button', { name: 'Salin ke draf' }).click()
  await expect(editor.getByText('Draf dari versi 1')).toBeVisible()
  expect((await read()).draft.template).toBe(first.draft.template)
  await editor.getByRole('button', { name: 'Buang draf' }).click()
  await page.getByRole('dialog').getByRole('button', { name: 'Buang draf' }).click()
  await expect(editor.getByText('Draf dikembalikan ke versi terbit.')).toBeVisible()
  expect((await read()).draft.template).toBe('senja')
  expect(
    (
      await page.request.post(base + '/publish', { headers, data: { revision: first.revision } })
    ).status(),
  ).toBe(409)
  expect(errors).toEqual([])
})
