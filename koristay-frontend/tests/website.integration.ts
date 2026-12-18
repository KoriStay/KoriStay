import { villaTemplates } from '../layers/shared/templates'
import { test, expect } from '@playwright/test'
import { resolve } from 'node:path'
const host = 'http://127.0.0.1:4122'
const headers = { Origin: host, 'X-Tenant': 'kori-canggu' }
test('owner edits website content, uploads, publishes, restores and discards through Nitro', async ({
  page,
  playwright,
}) => {
  test.setTimeout(120000)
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
  await expect(editor.getByRole('link', { name: 'koricanggu.example' })).toHaveAttribute(
    'href',
    'https://koricanggu.example',
  )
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
    (
      await page.request.get(previewUrl + '/preview', { headers: { Host: 'koricanggu.example' } })
    ).status(),
  ).toBe(404)
  expect(
    (
      await page.request.post(previewUrl + '/api/preview', {
        headers: { Origin: previewUrl, 'X-Tenant': 'kori-canggu', 'X-Preview-Token': 'invalid' },
      })
    ).status(),
  ).toBe(401)
  expect((await page.request.post(previewUrl + '/api/bookings', { data: {} })).status()).toBe(404)
  const guest = () =>
    page.request.get('http://127.0.0.1:4121/', { headers: { Host: 'koricanggu.example' } })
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

  const admin = await playwright.request.newContext()
  expect(
    (
      await admin.post(host + '/api/auth/login', {
        headers,
        data: { email: 'admin@koristay.test', password: 'password' },
      })
    ).ok(),
  ).toBe(true)
  const tenants = (await (await admin.get(host + '/api/admin/tenants', { headers })).json()).data
  const { id, plan } = tenants.find((row: { slug: string }) => row.slug === 'kori-canggu')
  const change = async (name: string) => {
    const res = await admin.put(host + '/api/admin/tenants/' + id + '/plan', {
      headers,
      data: { plan: name, is_trial: plan.is_trial, ends_on: plan.ends_on },
    })
    expect(res.ok()).toBe(true)
    await page.reload()
    await expect(editor.getByLabel('Pilih halaman')).toBeVisible()
  }
  const click = (name: string) =>
    editor.getByRole('button', { name, exact: true }).click({ timeout: 5000 })
  try {
    await change('professional')
    await click('Tema')
    await click('Pratinjau')
    for (const [font, weight, corner, shape, radius] of [
      ['Poppins', 'Sedang', 'Tegas', 'Ikuti sudut', '0px'],
      ['Poppins', 'Sedang', 'Lembut', 'Ikuti sudut', '12px'],
      ['Georgia', 'Tebal', 'Bulat', 'Lengkung', '24px'],
    ] as const) {
      for (const name of [font, weight, corner, shape]) await click(name)
      await editor.locator('.tabs').getByText('Template').click()
      for (const template of villaTemplates) {
        await click(template)
        const root = preview.locator('.villa-home.' + template)
        await expect(root.locator('h1')).toHaveCSS('font-weight', weight === 'Sedang' ? '500' : '700')
        await expect(root.locator('h1')).toHaveCSS(
          'font-family',
          font === 'Georgia' ? /Georgia/ : /Poppins/i,
        )
        await expect(root.locator('.hero > img')).toHaveCSS(
          'border-top-left-radius',
          shape === 'Lengkung' ? '50%' : radius,
        )
        await expect(root.locator('.hero .action')).toHaveCSS('border-radius', radius)
      }
      await click('Tema')
    }
    const websiteTag = (html: string) => html.match(/<div[^>]*class="villa-home[^>]*>/)?.[0] ?? ''
    await click('Tutup pratinjau')
    await click('Beranda')
    await expect(editor.getByText('Draf tersimpan')).toBeVisible()
    expect((await read()).draft.theme).toEqual({
      heading_font: 'serif',
      heading_weight: 'bold',
      corners: 'round',
      photo_shape: 'arch',
    })
    expect(websiteTag(await (await guest()).text())).not.toContain('--weight:700')

    await click('Tambah halaman')
    await editor.getByPlaceholder('contoh: paket-bulan-madu').fill('bulan-madu')
    await editor.locator('[data-field="content.pages.1.title"] input').fill('Bulan Madu')
    await editor.locator('[data-field="content.pages.1.seo_title"] input').fill('Liburan berdua')
    const add = async (kind: string) => {
      await editor.getByLabel('Jenis bagian').selectOption(kind)
      await click('Tambah bagian')
    }
    await add('text')
    await editor.locator('[data-field$=".body"] textarea').fill('Paket menginap berdua')
    await click('Pratinjau')
    await expect(preview.locator('h1')).toHaveText('Bulan Madu')
    await expect(preview.getByText('Paket menginap berdua')).toBeVisible()
    await click('Tutup pratinjau')
    await add('contact')
    await click('Naikkan bagian')
    await expect(editor.getByText('Draf tersimpan')).toBeVisible()
    const extra = (await read()).draft.pages[1]
    expect(extra.id).toMatch(/^p_[a-z0-9]{8}$/)
    expect(extra.sections.map((s: { type: string }) => s.type)).toEqual(['contact', 'text'])
    await click('Hapus bagian')
    await click('Ya, hapus')
    await expect(editor.getByText('Draf tersimpan')).toBeVisible()
    const get = async (path: string) =>
      page.request.get(previewUrl + path, { headers: { Host: 'koricanggu.example' } })
    expect((await get('/bulan-madu')).status()).toBe(404)
    await publish()
    await expect(editor.getByText('Versi 3 berhasil diterbitkan.')).toBeVisible()
    for (const prefix of ['', '/en']) {
      const path = prefix + '/bulan-madu'
      const response = await get(path)
      expect(response.status()).toBe(200)
      const html = await response.text()
      expect(html).toContain('Paket menginap berdua')
      expect(websiteTag(html)).toContain('--weight:700')
      expect(websiteTag(html)).toContain('--corners:24px')
      expect(html).toContain('href="https://koricanggu.example' + path + '"')
      expect(await (await get(prefix || '/')).text()).toContain('href="' + path + '"')
      expect(await (await get('/sitemap.xml')).text()).toContain(
        'https://koricanggu.example' + path + '</loc>',
      )
      if (!prefix) expect(html).toContain('<title>Liburan berdua</title>')
    }
    const downgrade = await admin.put(host + '/api/admin/tenants/' + id + '/plan', {
      headers,
      data: { plan: 'starter', is_trial: false, ends_on: null },
    })
    expect(downgrade.ok()).toBe(true)
    await click('Tambah halaman')
    await expect(editor.getByRole('alert')).toContainText('Paket saat ini')
    page.once('dialog', (dialog) => dialog.accept())
    await click('Muat ulang draf')
    await expect(editor.getByText('Draf tersimpan')).toBeVisible()
    await editor.getByLabel('Pilih halaman').selectOption('1')
    await expect(editor.getByPlaceholder('contoh: paket-bulan-madu')).toHaveAttribute('readonly', '')
    await expect(editor.getByText('Tambah halaman')).toHaveCount(0)
    await expect(editor.getByText('Tambah bagian')).toHaveCount(0)
    await click('Hapus halaman')
    await click('Ya, hapus')
    await expect(editor.getByText('Draf tersimpan')).toBeVisible()
    expect((await read()).draft.pages).toHaveLength(1)
    await click('Tema')
    await expect(editor.getByRole('button', { name: 'Georgia' })).toBeDisabled()
    await click('Kembali ke bawaan')
    await click('Ya, kembalikan')
    await expect(editor.getByText('Draf tersimpan')).toBeVisible()
    expect((await read()).draft.theme).toBeNull()
    expect(websiteTag(await (await guest()).text())).toContain('--weight:700')
  } finally {
    await admin.put(host + '/api/admin/tenants/' + id + '/plan', {
      headers,
      data: { plan: plan.name, is_trial: plan.is_trial, ends_on: plan.ends_on },
    })
    await admin.dispose()
  }
  expect(errors).toEqual([])
})
