import { expect, test, type APIRequestContext } from '@playwright/test'

const site = 'http://127.0.0.1:4121'
const consoleUrl = 'http://127.0.0.1:4122'
const guest = { Host: 'koricanggu.example', Origin: 'https://koricanggu.example' }
const staff = { Origin: consoleUrl, 'X-Tenant': 'kori-canggu' }
const path = consoleUrl + '/api/erp/bank-accounts'

async function login(request: APIRequestContext, email: string) {
  const response = await request.post(consoleUrl + '/api/auth/login', {
    headers: staff,
    data: { email, password: 'password' },
  })
  expect(response.ok()).toBe(true)
}

test('Laravel shows guests the account the owner set, and only the owner can change it', async ({
  playwright,
  request,
}) => {
  const owner = await playwright.request.newContext()
  await login(owner, 'owner@koricanggu.test')
  expect((await (await owner.get(path, { headers: staff })).json()).data).toEqual([])
  const account = {
    bank_name: 'BCA',
    account_number: '7710 2238 41',
    account_holder: 'PT Kori Canggu',
  }
  const added = await owner.post(path, { headers: staff, data: account })
  expect(added.ok()).toBe(true)
  const { id } = (await added.json()).data

  const others = {
    'staf@koricanggu.test': { read: 403, write: 403 },
    'admin@koristay.test': { read: 200, write: 403 },
  }
  for (const [email, expected] of Object.entries(others)) {
    const other = await playwright.request.newContext()
    await login(other, email)
    expect((await other.get(path, { headers: staff })).status()).toBe(expected.read)
    expect((await other.post(path, { headers: staff, data: account })).status()).toBe(expected.write)
    const changed = await other.patch(path + '/' + id, {
      headers: staff,
      data: { account_number: '1111111111' },
    })
    expect(changed.status()).toBe(expected.write)
    expect((await other.delete(path + '/' + id, { headers: staff, data: {} })).status()).toBe(
      expected.write,
    )
    await other.dispose()
  }

  const { units } = await (await request.get(site + '/api/site', { headers: guest })).json()
  const year = new Date().getFullYear() + 1
  const email = 'rekening@example.org'
  const made = await request.post(site + '/api/bookings', {
    headers: guest,
    data: {
      unit_id: units[0].id,
      check_in: year + '-10-12',
      check_out: year + '-10-14',
      guests: 1,
      guest_name: 'Tamu Rekening',
      guest_email: email,
      guest_phone: '+628123456789',
    },
  })
  expect(made.ok()).toBe(true)
  const booking = await made.json()
  const shown = [{ bank: 'BCA', number: '7710223841', holder: 'PT Kori Canggu' }]
  expect(booking).toMatchObject({ currency: 'IDR', accounts: shown })
  // Another test may have linked this unit to a property in a different zone.
  expect(booking.timezone).toMatch(/^Asia\/(Jakarta|Makassar|Jayapura)$/)
  expect(Date.parse(booking.expiresAt)).toBeGreaterThan(Date.now())

  const credentials = { booking_code: booking.code, guest_email: email }
  const status = async () =>
    (await request.post(site + '/api/booking-status', { headers: guest, data: credentials })).json()
  const moved = await owner.patch(path + '/' + id, {
    headers: staff,
    data: { account_number: '7710223842' },
  })
  expect(moved.ok()).toBe(true)
  expect((await status()).accounts).toEqual([{ ...shown[0], number: '7710223842' }])

  const proof = await request.post(site + '/api/transfer-proof', {
    headers: guest,
    multipart: {
      ...credentials,
      file: { name: 'bukti.pdf', mimeType: 'application/pdf', buffer: Buffer.from('%PDF-1.4\n%%EOF') },
    },
  })
  expect(await proof.json()).toMatchObject({ accounts: [], expiresAt: null })
  expect((await status()).accounts).toEqual([])

  expect((await owner.delete(path + '/' + id, { headers: staff, data: {} })).status()).toBe(204)
  expect((await (await owner.get(path, { headers: staff })).json()).data).toEqual([])
  await owner.dispose()
})
