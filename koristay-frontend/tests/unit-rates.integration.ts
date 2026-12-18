import { expect, test } from '@playwright/test'

test('Laravel prices a season the same for the villa website and the console', async ({ request }) => {
  const site = 'http://127.0.0.1:4121'
  const consoleUrl = 'http://127.0.0.1:4122'
  const guest = { Host: 'koricanggu.example', Origin: 'https://koricanggu.example' }
  const owner = { Origin: consoleUrl, 'X-Tenant': 'kori-canggu' }
  const { units } = await (await request.get(site + '/api/site', { headers: guest })).json()
  const unit = units[0].id
  const year = new Date().getFullYear() + 1
  const login = await request.post(consoleUrl + '/api/auth/login', {
    headers: owner,
    data: { email: 'owner@koricanggu.test', password: 'password' },
  })
  expect(login.ok()).toBe(true)

  const rates = consoleUrl + '/api/erp/units/' + unit + '/rates'
  const season = {
    kind: 'season',
    name: 'Musim uji',
    start_date: year + '-08-10',
    end_date: year + '-08-20',
    price: 3100000,
    weekend_price: null,
    min_nights: 3,
  }
  const created = await request.post(rates, { headers: owner, data: season })
  expect(created.ok()).toBe(true)
  const { id } = (await created.json()).data
  expect((await request.post(rates, { headers: owner, data: season })).status()).toBe(409)
  expect((await (await request.get(rates, { headers: owner })).json()).data).toMatchObject([
    { id, name: 'Musim uji', min_nights: 3 },
  ])

  // One night before the season at the unit price, then two nights inside it.
  const stay = '&from=' + year + '-08-09&to=' + year + '-08-12'
  const guestQuote = await request.get(site + '/api/quote?unit=' + unit + stay, { headers: guest })
  expect(await guestQuote.json()).toEqual({
    total: 2500000 + 2 * 3100000,
    currency: 'IDR',
    nights: 3,
    minNights: 1,
    allowed: true,
  })
  const staffQuote = await request.get(
    consoleUrl +
      '/api/erp/units/' +
      unit +
      '/quote?check_in=' +
      year +
      '-08-09&check_out=' +
      year +
      '-08-12',
    { headers: owner },
  )
  expect((await staffQuote.json()).data).toMatchObject({
    total_price: 2500000 + 2 * 3100000,
    min_nights: 1,
  })
  expect(
    (
      await request.get(consoleUrl + '/api/erp/units/' + unit + '/quote?check_in=besok&check_out=lusa', {
        headers: owner,
      })
    ).status(),
  ).toBe(400)

  const short = await request.get(
    site + '/api/quote?unit=' + unit + '&from=' + year + '-08-12&to=' + year + '-08-13',
    { headers: guest },
  )
  expect(await short.json()).toMatchObject({ total: 3100000, minNights: 3, allowed: false })
  const booking = (check_out: string) =>
    request.post(site + '/api/bookings', {
      headers: guest,
      data: {
        unit_id: unit,
        guest_name: 'Tamu Musim',
        guest_email: 'musim@example.org',
        guest_phone: '+628123456789',
        guests: 1,
        check_in: year + '-08-12',
        check_out,
      },
    })
  expect((await booking(year + '-08-13')).status()).toBe(422)
  const booked = await booking(year + '-08-15')
  expect(booked.ok()).toBe(true)
  expect((await booked.json()).total).toBe(3 * 3100000)

  const changed = await request.patch(consoleUrl + '/api/erp/unit-rates/' + id, {
    headers: owner,
    data: { price: 3500000 },
  })
  expect((await changed.json()).data.price).toBe(3500000)
  const list = await request.get(consoleUrl + '/api/erp/bookings?search=musim@example.org', {
    headers: owner,
  })
  // The booking keeps the price of the day it was made.
  expect((await list.json()).data[0]).toMatchObject({ total_price: 3 * 3100000 })
  expect(
    (
      await request.delete(consoleUrl + '/api/erp/unit-rates/' + id, { headers: owner, data: {} })
    ).status(),
  ).toBe(204)
  expect((await (await request.get(rates, { headers: owner })).json()).data).toEqual([])
})
