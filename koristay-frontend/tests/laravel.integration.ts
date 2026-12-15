import { test, expect } from '@playwright/test'

test('Laravel public inventory, booking and owner workflow', async ({ page, request }) => {
  const site = 'http://127.0.0.1:4121'
  const headers = { Host: 'villa.example', Origin: 'https://villa.example', 'X-Tenant': 'ubud-jungle' }
  const html = await (await request.get(site + '/', { headers })).text()
  expect(html).toContain('Ocean Pool Villa')
  expect(html).not.toContain('Valley Bamboo Suite')
  const inventory = await (await request.get(site + '/api/site', { headers })).json()
  const booking = await request.post(site + '/api/bookings', {
    headers,
    data: {
      unit_id: inventory.units[0].id,
      guest_name: 'Tamu Test',
      guest_email: 'tamu@example.org',
      guests: 2,
      check_in: '2035-02-01',
      check_out: '2035-02-03',
    },
  })
  expect(booking.status()).toBe(200)
  expect((await booking.json()).total).toBe(5000000)
  await page.goto('http://127.0.0.1:4122')
  await page.getByLabel('Email').fill('owner@koricanggu.test')
  await page.getByLabel('Kata sandi', { exact: true }).fill('password')
  await page.getByRole('button', { name: 'Masuk' }).click()
  await page.getByRole('button', { name: 'Tambah properti' }).click()
  const dialog = page.getByRole('dialog')
  await dialog.getByLabel('Nama').fill('Taman Sorong')
  await dialog.getByLabel('Slug').fill('taman-sorong')
  await dialog.getByLabel('Zona waktu').selectOption('Asia/Jayapura')
  await dialog.getByLabel('Kabupaten atau kota').fill('Sorong')
  await dialog.getByLabel('Provinsi').fill('Papua Barat Daya')
  await dialog.getByLabel('Kode', { exact: true }).fill('TC')
  await dialog.getByRole('button', { name: 'Simpan' }).click()
  await expect(page.locator('article').first()).toContainText('Taman Sorong')
  await page.getByRole('button', { name: 'Ringkasan' }).click()
  await expect(page.locator('main').getByText('Taman Sorong')).toBeVisible()
  await expect(page.locator('main').getByText('Tamu Test')).toBeVisible()
  if (process.env.KS_CAPTURE) {
    await page.emulateMedia({ reducedMotion: 'reduce' })
    for (const width of [390, 1366]) {
      await page.setViewportSize({ width, height: 830 })
      await expect(page.locator('aside')).toHaveJSProperty('inert', width === 390)
      await page.mouse.move(0, 0)
      await page.screenshot({
        animations: 'disabled',
        path: '/tmp/ks-erp-' + width + '.png',
        fullPage: true,
      })
    }
  }
  await page.getByRole('button', { name: 'Reservasi', exact: true }).click()
  await expect(page.getByText('Tamu Test')).toBeVisible()
  await page.getByRole('button', { name: 'Konfirmasi' }).click()
  await dialog.getByRole('button', { name: 'Ya, lanjutkan' }).click()
  await expect(page.getByText('Dikonfirmasi')).toBeVisible()
  await page.getByRole('button', { name: 'Tambah reservasi' }).click()
  await dialog.getByRole('combobox', { name: 'Unit' }).selectOption(String(inventory.units[0].id))
  await dialog.getByLabel('Nama tamu').fill('Ayu Lestari')
  await dialog.getByLabel('Email tamu').fill('ayu@example.org')
  await dialog.getByLabel('Check-in').fill('2035-03-01')
  await dialog.getByLabel('Check-out').fill('2035-03-03')
  await dialog.getByRole('button', { name: 'Simpan' }).click()
  await expect(page.locator('article').filter({ hasText: 'Ayu Lestari' })).toBeVisible()
  if (process.env.KS_CAPTURE) {
    for (const width of [390, 1366]) {
      await page.setViewportSize({ width, height: 840 })
      await page.screenshot({ path: '/tmp/reservasi-' + width + '.png', fullPage: true })
      expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(width)
    }
  }
  await page.getByLabel('Check-in dari').fill('2035-03-01')
  await page.getByRole('button', { name: 'Terapkan' }).click()
  await expect(page.locator('article')).toHaveCount(1)
  await expect(page.locator('article')).toContainText('Ayu Lestari')
  await page.getByRole('button', { name: 'Aktivitas' }).click()
  await expect(page.getByText('booking.status_changed')).toBeVisible()
  for (const name of ['Staf', 'Undangan', 'Role', 'Unit', 'Properti']) {
    await page.getByRole('button', { name, exact: true }).click()
    await expect(page.getByRole('heading', { level: 1 })).toContainText(name)
    await expect(page.getByText('Memuat…')).toHaveCount(0)
    await expect(page.getByRole('button', { name: 'Coba lagi' })).toHaveCount(0)
  }
  await page.getByRole('button', { name: 'Unit', exact: true }).click()
  await page.getByRole('button', { name: 'Tambah unit' }).click()
  if (process.env.NUXT_PUBLIC_UNIT_WRITES === 'true') {
    await dialog.getByLabel('Nama unit').fill('Suite Anggrek')
    await dialog.getByRole('combobox', { name: 'Properti' }).selectOption({ label: 'Taman Sorong' })
    await dialog.getByLabel('Slug').fill('suite-anggrek')
    await dialog.getByLabel('Kapasitas tamu').fill('3')
    await dialog.getByLabel('Tarif per malam').fill('600000')
    await dialog.getByLabel('Fasilitas').fill('AC, Wi-Fi')
    await dialog.getByRole('button', { name: 'Simpan' }).click()
    const unit = page.locator('article').filter({ hasText: 'Suite Anggrek' })
    await unit.getByRole('button', { name: 'Ubah' }).click()
    await dialog.getByLabel('Kapasitas tamu').fill('4')
    await dialog.getByRole('button', { name: 'Simpan' }).click()
    await expect(unit).toContainText('4 tamu')
    await unit.getByRole('button', { name: 'Hapus' }).click()
    await dialog.getByRole('button', { name: 'Ya, lanjutkan' }).click()
    await expect(dialog).toBeHidden()
    await expect(page.locator('article')).toContainText(['Ocean Pool Villa'])
    await expect(unit).toHaveCount(0)
  } else {
    await expect(dialog).toContainText('Pratinjau formulir')
    await expect(dialog.getByRole('button', { name: 'Simpan' })).toHaveCount(0)
    await dialog.getByRole('button', { name: 'Tutup' }).click()
  }
  await page.getByRole('button', { name: 'Properti', exact: true }).click()
  await page.getByLabel('Cari data').fill('Taman Sorong')
  await page.getByRole('button', { name: 'Terapkan' }).click()
  await expect(page.locator('article')).toHaveCount(1)
  await expect(page.locator('article')).toContainText('Taman Sorong')
  await page.getByRole('button', { name: 'Hapus' }).click()
  await dialog.getByRole('button', { name: 'Ya, lanjutkan' }).click()
  await expect(page.getByText('Belum ada data.')).toBeVisible()
  await page.getByRole('button', { name: 'Role', exact: true }).click()
  await page.getByRole('button', { name: 'Buat role' }).click()
  await dialog.getByLabel('Nama').fill('Petugas Villa')
  await dialog.getByLabel('units.view').check()
  await dialog.getByRole('button', { name: 'Simpan' }).click()
  await expect(page.locator('article').filter({ hasText: 'Petugas Villa' })).toContainText('1 izin')
  await page.getByRole('button', { name: 'Undangan', exact: true }).click()
  await page.getByRole('button', { name: 'Undang staf' }).click()
  await dialog.getByLabel('Email staf').fill('staf-villa@example.org')
  await dialog.getByRole('combobox', { name: 'Role' }).selectOption({ label: 'Petugas Villa' })
  await dialog.getByRole('button', { name: 'Kirim undangan' }).click()
  const invitation = page.locator('article').filter({ hasText: 'staf-villa@example.org' })
  for (const action of ['Kirim ulang', 'Cabut']) {
    await invitation.getByRole('button', { name: action }).click()
    await dialog.getByRole('button', { name: 'Ya, lanjutkan' }).click()
    await expect(dialog).toBeHidden()
  }
  await expect(page.getByText('Belum ada data.')).toBeVisible()
  await page.getByRole('button', { name: 'Keluar' }).click()
  await expect(page.getByRole('button', { name: 'Masuk' })).toBeVisible()
})
