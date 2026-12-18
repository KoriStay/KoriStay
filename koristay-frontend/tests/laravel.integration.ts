import { test, expect, type Locator } from '@playwright/test'

test('Laravel public inventory, booking and owner workflow', async ({ page, request }) => {
  test.setTimeout(60_000)
  const site = 'http://127.0.0.1:4121'
  const headers = {
    Host: 'koricanggu.example',
    Origin: 'https://koricanggu.example',
    'X-Tenant': 'ubud-jungle',
  }
  const html = await (await request.get(site + '/', { headers })).text()
  expect(html).toContain('Ocean Pool Villa')
  expect(html).not.toContain('Valley Bamboo Suite')
  const inventory = await (await request.get(site + '/api/site', { headers })).json()
  // Guests can book at most two years ahead.
  const nextYear = new Date().getFullYear() + 1
  const booking = await request.post(site + '/api/bookings', {
    headers,
    data: {
      unit_id: inventory.units[0].id,
      guest_name: 'Tamu Test',
      guest_email: 'tamu@example.org',
      guest_phone: '+628123456789',
      guests: 2,
      locale: 'en',
      check_in: nextYear + '-02-01',
      check_out: nextYear + '-02-03',
    },
  })
  expect(booking.status()).toBe(200)
  expect((await booking.json()).total).toBe(5000000)
  await page.goto('http://127.0.0.1:4122')
  await page.getByLabel('Email').fill('owner@koricanggu.test')
  await page.getByLabel('Kata sandi', { exact: true }).fill('password')
  await page.getByRole('button', { name: 'Masuk' }).click()
  await expect(page.getByRole('heading', { name: 'Operasional hari ini' })).toBeVisible()
  await expect(page.getByText('Okupansi malam ini')).toBeVisible()
  await page.getByRole('button', { name: 'Tambah properti' }).click()
  const dialog = page.getByRole('dialog')
  const pick = async (field: Locator, option: string | RegExp) => {
    await field.click()
    await page.getByRole('option', { name: option }).click()
  }
  await dialog.getByLabel('Nama').fill('Taman Sorong')
  await dialog.getByLabel('Slug').fill('taman-sorong')
  await pick(dialog.getByLabel('Zona waktu'), /Jayapura/)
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
  await dialog.getByRole('button', { name: 'Konfirmasi reservasi' }).click()
  await expect(page.getByText('Dikonfirmasi')).toBeVisible()
  await page.getByRole('button', { name: 'Tambah reservasi' }).click()
  await pick(dialog.getByRole('combobox', { name: 'Unit' }), /Ocean Pool Villa/)
  await dialog.getByLabel('Nama tamu').fill('Ayu Lestari')
  await dialog.getByLabel('Email tamu').fill('ayu@example.org')
  await dialog.getByLabel('Check-in').fill('2035-03-01')
  await dialog.getByLabel('Check-out').fill('2035-03-03')
  await pick(dialog.getByRole('combobox', { name: 'Bahasa tamu' }), 'English')
  await dialog.getByRole('button', { name: 'Simpan' }).click()
  await expect(page.locator('article').filter({ hasText: 'Ayu Lestari' })).toContainText(
    'Ocean Pool Villa',
  )
  // The February stay is left out by Laravel, so the total covers this month only.
  const calendar = await page.evaluate(async () => {
    const response = await fetch('/api/erp/bookings?month=2035-03', {
      headers: { 'X-Tenant': 'kori-canggu' },
    })
    return response.json()
  })
  expect(calendar.meta.total).toBe(1)
  expect(calendar.data).toEqual([
    expect.objectContaining({ guest_name: 'Ayu Lestari', unit_name: 'Ocean Pool Villa' }),
  ])
  expect(calendar.data[0]).not.toHaveProperty('guest_email')
  const filtered = await page.evaluate(async (unitId: number) => {
    const headers = { 'X-Tenant': 'kori-canggu' }
    const url = '/api/erp/bookings?month=2035-03&'
    const bookings = async (query: string) =>
      (await (await fetch(url + query, { headers })).json()).meta.total
    return {
      same: await bookings('unit_id=' + unitId),
      other: await bookings('unit_id=' + (unitId + 1)),
      otherProperty: await bookings('property_id=01J00000000000000000000009'),
      invalid: (await fetch(url + 'unit_id=1,2', { headers })).status,
      invalidProperty: (await fetch('/api/erp/units?property_id=bad', { headers })).status,
      unrelatedUnits: (
        await (await fetch('/api/erp/units?property_id=01J00000000000000000000009', { headers })).json()
      ).meta.total,
    }
  }, calendar.data[0].unit_id)
  expect(filtered).toEqual({
    same: 1,
    other: 0,
    otherProperty: 0,
    invalid: 400,
    invalidProperty: 400,
    unrelatedUnits: 0,
  })
  const languages = await page.evaluate(async () => {
    const response = await fetch('/api/erp/bookings', { headers: { 'X-Tenant': 'kori-canggu' } })
    const { data } = (await response.json()) as { data: { guest_name: string; locale: string }[] }
    return Object.fromEntries(data.map((row) => [row.guest_name, row.locale]))
  })
  expect(languages).toEqual({ 'Tamu Test': 'en', 'Ayu Lestari': 'en' })
  await page.getByRole('button', { name: 'Tamu', exact: true }).click()
  await page.getByRole('searchbox').fill('ayu@example.org')
  await page.getByRole('button', { name: 'Cari', exact: true }).click()
  const guestCard = page.locator('article').filter({ hasText: 'Ayu Lestari' })
  await expect(guestCard).toContainText('ayu@example.org')
  await guestCard.getByRole('button', { name: 'Lihat reservasi' }).click()
  await expect(page.locator('article')).toHaveCount(1)
  await expect(page.locator('article')).toContainText('Ayu Lestari')
  await page.locator('article').getByRole('button', { name: 'Detail', exact: true }).click()
  await expect(dialog).toContainText(calendar.data[0].booking_code)
  await expect(dialog).toContainText('ayu@example.org')
  for (const width of [390, 1440]) {
    await page.setViewportSize({ width, height: 844 })
    await expect
      .poll(async () => {
        const bounds = await dialog.boundingBox()
        return !!bounds && bounds.x >= 0 && bounds.x + bounds.width <= width
      })
      .toBe(true)
  }

  await dialog.getByRole('button', { name: 'Ubah reservasi' }).click()
  await dialog.getByLabel('Check-in', { exact: true }).fill(nextYear + '-02-02')
  await dialog.getByLabel('Check-out', { exact: true }).fill(nextYear + '-02-04')
  await dialog.getByRole('button', { name: 'Simpan perubahan' }).click()
  await expect(dialog.getByRole('alert')).toContainText('Tanggal atau unit tujuan sudah terisi')
  await dialog.getByLabel('Check-in', { exact: true }).fill('2035-03-01')
  await dialog.getByLabel('Check-out', { exact: true }).fill('2035-03-03')
  await dialog.getByLabel('Catatan internal').fill('Tamu tiba malam')
  await dialog.getByRole('button', { name: 'Simpan perubahan' }).click()
  await expect(dialog).toBeHidden()
  await page.getByRole('button', { name: 'Semua reservasi' }).click()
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
  const apply = page.getByRole('button', { name: /^(Terapkan|Cari)$/ })
  const search = page.getByRole('searchbox')
  await search.fill('tidak-ada-2026')
  await apply.click()
  await expect(page.getByText('Tidak ada hasil yang cocok')).toBeVisible()
  await search.fill('ocean')
  await apply.click()
  await expect(page.locator('article')).toContainText(['Ocean Pool Villa'])
  await pick(page.getByLabel('Semua publikasi'), 'Tidak tayang')
  await apply.click()
  await expect(page.getByText('Tidak ada hasil yang cocok')).toBeVisible()
  await page.getByRole('button', { name: 'Reset', exact: true }).click()
  await expect(page.locator('article')).toContainText(['Ocean Pool Villa'])
  await page.getByRole('button', { name: 'Tambah unit' }).click()
  if (process.env.NUXT_PUBLIC_UNIT_WRITES !== 'false') {
    await dialog.getByLabel('Nama unit').fill('Suite Anggrek')
    await pick(dialog.getByRole('combobox', { name: 'Properti' }), 'Taman Sorong')
    await dialog.getByLabel('Slug').fill('suite-anggrek')
    await dialog.getByLabel('Kapasitas tamu').fill('3')
    await dialog.getByLabel('Tarif per malam').fill('600000')
    await dialog.getByLabel('Fasilitas').fill('AC, Wi-Fi')
    await dialog.getByRole('button', { name: 'Simpan' }).click()
    const unit = page.locator('article').filter({ hasText: 'Suite Anggrek' })
    await expect(unit).toBeVisible()
    const openAyu = async () => {
      await page
        .locator('article')
        .filter({ hasText: 'Ayu Lestari' })
        .getByRole('button', { name: 'Detail', exact: true })
        .click()
      await expect(dialog).toContainText('Tamu tiba malam')
      await dialog.getByRole('button', { name: 'Ubah reservasi' }).click()
    }
    await page.getByRole('button', { name: 'Reservasi', exact: true }).click()
    await openAyu()
    await pick(dialog.getByRole('combobox', { name: 'Unit' }), /Suite Anggrek/)
    await dialog.getByLabel('Check-in', { exact: true }).fill('2035-03-05')
    await dialog.getByLabel('Check-out', { exact: true }).fill('2035-03-08')
    await dialog.getByRole('button', { name: 'Simpan perubahan' }).click()
    await expect(page.locator('article').filter({ hasText: 'Ayu Lestari' })).toContainText(
      'Suite Anggrek',
    )
    const moved = await page.evaluate(async (id: number) => {
      const response = await fetch('/api/erp/bookings/' + id, { headers: { 'X-Tenant': 'kori-canggu' } })
      return (await response.json()).data
    }, calendar.data[0].id)
    expect(moved).toMatchObject({
      booking_code: calendar.data[0].booking_code,
      unit_name: 'Suite Anggrek',
      check_in: '2035-03-05',
      check_out: '2035-03-08',
      total_price: 1800000,
      internal_note: 'Tamu tiba malam',
    })
    await openAyu()
    await pick(dialog.getByRole('combobox', { name: 'Unit' }), /Ocean Pool Villa/)
    await dialog.getByLabel('Check-in', { exact: true }).fill('2035-03-01')
    await dialog.getByLabel('Check-out', { exact: true }).fill('2035-03-03')
    await dialog.getByRole('button', { name: 'Simpan perubahan' }).click()
    await expect(dialog).toBeHidden()
    await page.getByRole('button', { name: 'Unit', exact: true }).click()
    await unit.getByRole('button', { name: 'Ubah' }).click()
    await dialog.getByLabel('Kapasitas tamu').fill('4')
    await dialog.getByRole('button', { name: 'Simpan' }).click()
    await expect(unit).toContainText('4 tamu')
    await unit.getByRole('button', { name: 'Hapus' }).click()
    await dialog.getByRole('button', { name: 'Hapus unit' }).click()
    await expect(dialog).toBeHidden()
    await expect(page.locator('article')).toContainText(['Ocean Pool Villa'])
    await expect(unit).toHaveCount(0)
  } else {
    await expect(dialog).toContainText('Pratinjau formulir')
    await expect(dialog.getByRole('button', { name: 'Simpan' })).toHaveCount(0)
    await dialog.getByRole('button', { name: 'Tutup' }).click()
  }
  await page.getByRole('button', { name: 'Properti', exact: true }).click()
  await search.fill('Taman Sorong')
  await page.getByRole('button', { name: 'Terapkan' }).click()
  await expect(page.locator('article')).toHaveCount(1)
  await expect(page.locator('article')).toContainText('Taman Sorong')
  await page.getByRole('button', { name: 'Hapus' }).click()
  await dialog.getByRole('button', { name: 'Hapus properti' }).click()
  await expect(page.getByText('Tidak ada hasil yang cocok')).toBeVisible()
  await page.getByRole('button', { name: 'Role', exact: true }).click()
  await search.fill('tidak-ada-2026')
  await apply.click()
  await expect(page.getByText('Tidak ada hasil yang cocok')).toBeVisible()
  await page.getByRole('button', { name: 'Reset', exact: true }).click()
  await page.getByRole('button', { name: 'Buat role' }).click()
  await dialog.getByLabel('Nama').fill('Petugas Villa')
  await dialog.getByLabel('units.view').check()
  await dialog.getByRole('button', { name: 'Simpan' }).click()
  await expect(page.locator('article').filter({ hasText: 'Petugas Villa' })).toContainText('1 izin')
  await page.getByRole('button', { name: 'Undangan', exact: true }).click()
  await search.fill('tidak-ada-2026')
  await apply.click()
  await expect(page.getByText('Tidak ada hasil yang cocok')).toBeVisible()
  await page.getByRole('button', { name: 'Reset', exact: true }).click()
  await page.getByRole('button', { name: 'Undang staf' }).click()
  await dialog.getByLabel('Email staf').fill('staf-villa@example.org')
  await pick(dialog.getByRole('combobox', { name: 'Role' }), 'Petugas Villa')
  await dialog.getByRole('button', { name: 'Kirim undangan' }).click()
  const invitation = page.locator('article').filter({ hasText: 'staf-villa@example.org' })
  for (const action of ['Kirim ulang', 'Cabut']) {
    await invitation.getByRole('button', { name: action }).click()
    await dialog.getByRole('button', { name: action + ' undangan' }).click()
    await expect(dialog).toBeHidden()
  }
  await expect(page.getByText('Belum ada data')).toBeVisible()
  await page.getByRole('button', { name: 'Staf', exact: true }).click()
  await search.fill('missing@example.org')
  await apply.click()
  await expect(page.getByText('Tidak ada hasil yang cocok')).toBeVisible()
  await search.fill('ubudjungle')
  await apply.click()
  const member = page.locator('article').filter({ hasText: 'owner@ubudjungle.test' })
  await member.getByRole('button', { name: 'Keluarkan' }).click()
  await expect(dialog).toContainText('hanya di workspace ini')
  await dialog.getByRole('button', { name: 'Keluarkan staf' }).click()
  await expect(dialog).toBeHidden()
  await expect(page.getByText('Tidak ada hasil yang cocok')).toBeVisible()
  await page.getByRole('button', { name: 'Aktivitas', exact: true }).click()
  await expect(page.getByText('Staf dikeluarkan dari workspace')).toBeVisible()
  await page.getByRole('button', { name: 'Pengaturan', exact: true }).click()
  const workspacePicker = page.getByLabel('Workspace', { exact: true })
  await expect(workspacePicker).toHaveAttribute('title', 'Villa Kori Canggu')
  await expect(page.getByRole('heading', { name: 'Pengaturan workspace' })).toBeVisible()
  await page.evaluate(() => document.fonts.ready)
  for (const width of [1024, 1366]) {
    await page.setViewportSize({ width, height: 820 })
    const label = workspacePicker.getByText('Villa Kori Canggu', { exact: true })
    await expect.poll(() => label.evaluate((el) => el.scrollWidth <= el.clientWidth)).toBe(true)
  }
  await page.clock.setFixedTime(new Date('2035-03-03T04:00:00Z'))
  await page.getByRole('button', { name: 'Kalender', exact: true }).click()
  const agenda = page.getByRole('region', { name: 'Agenda harian' })
  await agenda.getByRole('button', { name: 'Blok tanggal' }).click()
  await dialog.getByLabel('Unit').selectOption(String(calendar.data[0].unit_id))
  await expect(dialog.getByLabel('Mulai blok')).toHaveValue('2035-03-03')
  await dialog.getByLabel('Catatan (opsional)').fill('Perbaikan kolam')
  await dialog.getByRole('button', { name: 'Simpan' }).click()
  await expect(agenda.getByText('Perbaikan kolam')).toBeVisible()
  const availabilityUrl =
    site + '/api/availability?unit=' + calendar.data[0].unit_id + '&from=2035-03-03&to=2035-03-04'
  const availability = await request.get(availabilityUrl, { headers })
  expect(availability.ok()).toBe(true)
  expect(await availability.json()).toEqual({
    unavailable: [{ start_date: '2035-03-03', end_date: '2035-03-04' }],
  })
  await expect(
    page.getByRole('button', { name: /Ocean Pool Villa, 3 Mar 2035, diblokir/ }),
  ).toBeVisible()
  await agenda.getByRole('button', { name: 'Edit blok' }).click()
  await dialog.getByLabel('Catatan (opsional)').fill('Ganti pompa')
  await dialog.getByRole('button', { name: 'Simpan' }).click()
  await expect(agenda.getByText('Ganti pompa')).toBeVisible()
  await agenda.getByRole('button', { name: 'Buka tanggal' }).click()
  await dialog.getByRole('button', { name: 'Buka kembali tanggal' }).click()
  await expect(agenda.getByText('Ganti pompa')).toHaveCount(0)
  expect(await (await request.get(availabilityUrl, { headers })).json()).toEqual({ unavailable: [] })
  await expect(
    page.getByRole('button', { name: /Ocean Pool Villa, 3 Mar 2035, tanpa reservasi/ }),
  ).toBeVisible()
  await page.getByRole('button', { name: 'Pengaturan', exact: true }).click()
  const workspaceName = page.getByLabel('Nama workspace')
  await expect(workspaceName).toHaveValue('Villa Kori Canggu')
  await workspaceName.fill('https://example.org')
  const saveSettings = page.getByRole('button', { name: 'Simpan perubahan' })
  await saveSettings.click()
  await expect(workspaceName).toHaveAttribute('aria-invalid', 'true')
  await expect(page.getByText('Isi nama tanpa alamat web, maksimal 255 karakter.')).toBeVisible()
  await expect(page.getByText('The name field format is invalid.')).toHaveCount(0)
  await workspaceName.fill('Villa Canggu Baru')
  await saveSettings.click()
  await expect(page.getByLabel('Workspace', { exact: true })).toContainText('Villa Canggu Baru')
  await page.reload()
  await expect(page.getByLabel('Workspace', { exact: true })).toContainText('Villa Canggu Baru')
  await page.getByRole('button', { name: 'Keluar' }).click()
  await expect(page.getByRole('button', { name: 'Masuk' })).toBeVisible()
})
