import { expect, test } from '@playwright/test'

const stub = 'http://127.0.0.1:4110/visitors'

test('Laravel receives the address our proxy saw, not the one a visitor claims', async ({ request }) => {
  const site = {
    Host: 'villa.example',
    Origin: 'https://villa.example',
    'X-Forwarded-For': '1.2.3.4, 203.0.113.7',
  }
  const seen = async () => (await request.get(stub)).json()
  await seen()

  expect((await request.get('http://127.0.0.1:4101/api/site', { headers: site })).ok()).toBe(true)
  // Site identity and inventory each receive the same verified client address.
  expect(await seen()).toEqual(['203.0.113.7', '203.0.113.7'])

  const booking = await request.post('http://127.0.0.1:4101/api/bookings', { headers: site, data: {} })
  expect(booking.ok()).toBe(true)
  expect(await seen()).toEqual(['203.0.113.7'])

  await request.post('http://127.0.0.1:4102/api/auth/login', {
    headers: { Origin: 'http://127.0.0.1:4102', 'X-Forwarded-For': 'bukan-ip, ::ffff:203.0.113.8' },
    data: {},
  })
  expect(await seen()).toEqual(['203.0.113.8'])

  await request.get('http://127.0.0.1:4101/api/site', {
    headers: { ...site, 'X-Forwarded-For': 'bukan-ip' },
  })
  expect(await seen()).toEqual(['127.0.0.1', '127.0.0.1'])
})
