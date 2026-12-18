import { expect, test, type APIRequestContext } from '@playwright/test'
import { planLimits } from '../layers/shared/plans'

const site = 'http://127.0.0.1:4121'
const consoleUrl = 'http://127.0.0.1:4122'
const guest = { Host: 'koricanggu.example', Origin: 'https://koricanggu.example' }
const staff = { Origin: consoleUrl, 'X-Tenant': 'kori-canggu' }

async function login(request: APIRequestContext, email: string) {
  const response = await request.post(consoleUrl + '/api/auth/login', {
    headers: staff,
    data: { email, password: 'password' },
  })
  expect(response.ok()).toBe(true)
}

test('Laravel enforces the advertised limits and closes the villa when the plan ends', async ({
  playwright,
  request,
}) => {
  const admin = await playwright.request.newContext()
  const owner = await playwright.request.newContext()
  await login(admin, 'admin@koristay.test')
  await login(owner, 'owner@koricanggu.test')
  const tenants = (await (await admin.get(consoleUrl + '/api/admin/tenants', { headers: staff })).json())
    .data
  const { id, plan } = tenants.find((tenant: { slug: string }) => tenant.slug === 'kori-canggu')
  const path = consoleUrl + '/api/admin/tenants/' + id + '/plan'
  const change = (user: APIRequestContext, input: object) =>
    user.put(path, {
      headers: staff,
      data: { plan: plan.name, is_trial: plan.is_trial, ends_on: plan.ends_on, ...input },
    })
  const access = async () =>
    (await (await owner.get(consoleUrl + '/api/erp/workspace', { headers: staff })).json()).data.plan
  const added: string[] = []

  try {
    expect((await change(owner, { plan: 'business' })).status()).toBe(403)
    for (const [name, limits] of Object.entries(planLimits)) {
      const changed = await change(admin, { plan: name })
      expect(changed.status()).toBe(200)
      expect((await changed.json()).data.plan).toMatchObject({ name, limits })
    }

    expect((await change(admin, { plan: 'starter' })).status()).toBe(200)
    const properties = consoleUrl + '/api/erp/properties'
    const add = (code: string) =>
      owner.post(properties, {
        headers: staff,
        data: { name: 'Rumah ' + code, code, slug: 'rumah-' + code.toLowerCase(), type: 'villa' },
      })
    for (let used = (await access()).usage.properties; used < planLimits.starter.properties; used++) {
      const created = await add('PKT' + used)
      expect(created.ok()).toBe(true)
      added.push((await created.json()).data.id)
    }
    expect((await add('LEBIH')).status()).toBe(402)

    expect((await change(admin, { is_trial: true, ends_on: '2026-01-01' })).status()).toBe(200)
    expect(await access()).toMatchObject({ is_trial: true, ends_on: '2026-01-01', ended: true })
    const closed = await request.get(site + '/', { headers: guest })
    expect(closed.status()).toBe(503)
    expect(await closed.text()).toContain('Pemesanan online sedang ditutup.')
    // The lookup still answers. This booking simply does not exist.
    const lookup = await request.post(site + '/api/booking-status', {
      headers: guest,
      data: { booking_code: 'KS-TIDAKADA', guest_email: 'tamu@example.org' },
    })
    expect(lookup.status()).toBe(404)
  } finally {
    const restored = await change(admin, {})
    for (const property of added)
      await owner.delete(consoleUrl + '/api/erp/properties/' + property, { headers: staff, data: {} })
    expect(restored.status()).toBe(200)
  }
  expect((await request.get(site + '/', { headers: guest })).status()).toBe(200)
  await admin.dispose()
  await owner.dispose()
})
