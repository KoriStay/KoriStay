import { expect, test } from '@playwright/test'

test('Laravel holds and confirms a booking with proof, then records a refund', async ({ request }) => {
  const site = 'http://127.0.0.1:4121'
  const consoleUrl = 'http://127.0.0.1:4122'
  const guest = {
    Host: 'koricanggu.example',
    Origin: 'https://koricanggu.example',
    'X-Tenant': 'ubud-jungle',
  }
  const owner = { Origin: consoleUrl, 'X-Tenant': 'kori-canggu' }
  const units = await (await request.get(site + '/api/site', { headers: guest })).json()
  const year = new Date().getFullYear() + 1
  const email = 'transfer-phase2c@example.org'
  const made = await request.post(site + '/api/bookings', {
    headers: guest,
    data: {
      unit_id: units.units[0].id,
      check_in: year + '-05-12',
      check_out: year + '-05-14',
      guests: 2,
      guest_name: 'Tamu Transfer',
      guest_email: email,
      guest_phone: '+628123456789',
    },
  })
  expect(made.ok()).toBe(true)
  const { code, total } = await made.json()
  const credentials = { booking_code: code, guest_email: email }
  const lookup = () => request.post(site + '/api/booking-status', { headers: guest, data: credentials })
  const upload = () =>
    request.post(site + '/api/transfer-proof', {
      headers: guest,
      multipart: {
        ...credentials,
        file: { name: 'bukti.pdf', mimeType: 'application/pdf', buffer: Buffer.from('%PDF-1.4\n%%EOF') },
      },
    })
  expect(await (await lookup()).json()).toMatchObject({ status: 'pending', proof: null })
  const submitted = await upload()
  expect(submitted.ok()).toBe(true)
  expect(await submitted.json()).toMatchObject({ proof: { status: 'submitted' } })
  expect((await upload()).status()).toBe(409)

  const login = await request.post(consoleUrl + '/api/auth/login', {
    headers: owner,
    data: { email: 'owner@koricanggu.test', password: 'password' },
  })
  expect(login.ok()).toBe(true)
  const waiting = async () => {
    const response = await request.get(consoleUrl + '/api/erp/bookings?transfer_proof=waiting', {
      headers: owner,
    })
    expect(response.ok()).toBe(true)
    return (await response.json()).data
  }
  const row = (await waiting()).find(
    (booking: { booking_code: string }) => booking.booking_code === code,
  )
  expect(row?.transfer_proof?.status).toBe('submitted')
  const proofPath = consoleUrl + '/api/erp/transfer-proofs/' + row.transfer_proof.id
  const file = await request.get(proofPath + '/file', { headers: owner })
  expect(file.headers()['content-disposition']).toContain('attachment')
  expect(await file.text()).toContain('%PDF-1.4')
  const accepted = await request.post(proofPath + '/accept', { headers: owner, data: { amount: total } })
  expect(accepted.ok()).toBe(true)
  expect(await (await lookup()).json()).toMatchObject({
    status: 'confirmed',
    proof: { status: 'accepted' },
  })
  expect(
    (await waiting()).some((booking: { booking_code: string }) => booking.booking_code === code),
  ).toBe(false)

  const bookingPath = consoleUrl + '/api/erp/bookings/' + row.id
  const refund = await request.post(bookingPath + '/refunds', {
    headers: owner,
    data: { method: 'bank_transfer', amount: 100000, note: 'Koreksi pembayaran' },
  })
  expect(refund.ok()).toBe(true)
  const ledger = await request.get(bookingPath + '/payments', { headers: owner })
  expect(await ledger.json()).toMatchObject({
    summary: { paid: total, refunded: 100000, balance_due: 100000, status: 'partial' },
    data: [
      { kind: 'payment', amount: total },
      { kind: 'refund', amount: 100000 },
    ],
  })
})
