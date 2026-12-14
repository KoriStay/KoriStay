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
  await dialog.getByLabel('Kode').fill('TC')
  await dialog.getByRole('button', { name: 'Simpan' }).click()
  await expect(page.locator('article').first()).toContainText('Taman Sorong')
  await page.getByRole('button', { name: 'Reservasi' }).click()
  await expect(page.getByText('Tamu Test')).toBeVisible()
  await page.getByRole('button', { name: 'Konfirmasi' }).click()
  await dialog.getByRole('button', { name: 'Ya, lanjutkan' }).click()
  await expect(page.getByText('confirmed')).toBeVisible()
  await page.getByRole('button', { name: 'Aktivitas' }).click()
  await expect(page.getByText('booking.status_changed')).toBeVisible()
  await page.getByRole('button', { name: 'Keluar' }).click()
  await expect(page.getByRole('button', { name: 'Masuk' })).toBeVisible()
})
