import { expect, test, type Page } from '@playwright/test'

const host = 'http://127.0.0.1:4102'
const profile = {
  name: 'Villa Utara',
  slug: 'utara',
  email: null,
  phone: null,
  currency_code: 'IDR',
  timezone: 'Asia/Makassar',
  country_code: null,
  locale: 'id',
}
const bca = {
  id: '01JQ8K9Z7V4M2T6W3N5X8Y1ABC',
  bank_name: 'BCA',
  account_number: '7710223841',
  account_holder: 'PT Rumah Sawah',
}

interface Call {
  method: string
  path: string
  body: unknown
}

/** Serves the settings screen. `answer` can replace the reply to one request on the accounts. */
async function openSettings(
  page: Page,
  access: object,
  accounts: (typeof bca)[],
  answer: (call: Call) => { status: number; json?: unknown } | undefined = () => undefined,
  admin = false,
) {
  const calls: Call[] = []
  await page.route('**/api/**', (route) => {
    const request = route.request()
    const path = new URL(request.url()).pathname
    if (path === '/api/auth/me')
      return route.fulfill({
        json: {
          user: { id: 'me', name: 'Maya', email_verified: true, is_super_admin: admin },
          workspaces: [profile],
        },
      })
    if (path === '/api/erp/workspace') return route.fulfill({ json: { data: access } })
    if (path === '/api/erp/settings') return route.fulfill({ json: { data: profile } })
    if (!path.startsWith('/api/erp/bank-accounts'))
      return route.fulfill({ json: { data: [], meta: { last_page: 1, total: 0 } } })
    const method = request.method()
    const call = { method, path, body: method === 'GET' ? undefined : request.postDataJSON() }
    if (method !== 'GET') calls.push(call)
    const replaced = answer(call)
    if (replaced) return route.fulfill({ status: replaced.status, json: replaced.json ?? {} })
    if (method === 'POST')
      accounts.push({ ...(call.body as typeof bca), id: '01JQ8K9Z7V4M2T6W3N5X8Y1ABD' })
    if (method === 'PATCH') Object.assign(accounts[0]!, call.body)
    if (method === 'DELETE') {
      accounts.shift()
      return route.fulfill({ status: 204 })
    }
    return route.fulfill({ json: { data: accounts } })
  })
  await page.goto(host)
  if (admin) {
    await page.getByLabel('Workspace', { exact: true }).click()
    await page.getByRole('option', { name: 'Villa Utara' }).click()
  }
  await page.getByRole('navigation').getByRole('button', { name: 'Pengaturan', exact: true }).click()
  return calls
}
const card = (page: Page) => page.getByRole('region', { name: 'Rekening transfer' })
const owner = { is_owner: true, is_super_admin: false, permissions: [], property_access: 'all' }

test('the owner adds, changes and removes the accounts guests transfer to', async ({ page }) => {
  let refuse: number | undefined
  const calls = await openSettings(page, owner, [], (call) =>
    call.method !== 'GET' && refuse ? { status: refuse } : undefined,
  )
  await expect(card(page)).toContainText('Tamu website belum tahu harus transfer ke mana.')

  await card(page).getByRole('button', { name: 'Tambah rekening' }).click()
  const dialog = page.getByRole('dialog')
  await dialog.getByLabel('Nama bank').fill('BCA')
  await dialog.getByLabel('Nomor rekening').fill('12345')
  await dialog.getByLabel('Nama pemilik rekening').fill('PT Rumah Sawah')
  await dialog.getByRole('button', { name: 'Simpan rekening' }).click()
  // The browser stops an incomplete number before it is sent.
  expect(calls).toEqual([])
  await dialog.getByLabel('Nomor rekening').fill('7710 2238 41')
  refuse = 422
  await dialog.getByRole('button', { name: 'Simpan rekening' }).click()
  await expect(dialog.getByRole('alert')).toContainText('nomor rekening (6 sampai 20 angka)')
  refuse = 409
  await dialog.getByRole('button', { name: 'Simpan rekening' }).click()
  await expect(dialog.getByRole('alert')).toContainText('Maksimal 5 rekening.')
  refuse = undefined
  await dialog.getByRole('button', { name: 'Simpan rekening' }).click()
  await expect(dialog).toBeHidden()
  expect(calls.at(-1)).toEqual({
    method: 'POST',
    path: '/api/erp/bank-accounts',
    body: { bank_name: 'BCA', account_number: '7710 2238 41', account_holder: 'PT Rumah Sawah' },
  })
  const row = card(page).getByRole('listitem')
  await expect(row).toHaveCount(1)
  await expect(card(page)).not.toContainText('belum tahu harus transfer')

  await row.getByRole('button', { name: 'Ubah' }).click()
  await expect(dialog.getByLabel('Nomor rekening')).toHaveValue('7710 2238 41')
  await expect(dialog).toContainText('Email yang sudah terkirim tetap memuat rekening lama.')
  await dialog.getByLabel('Nomor rekening').fill('7710223842')
  await dialog.getByRole('button', { name: 'Simpan rekening' }).click()
  await expect(row).toContainText('7710 2238 42')
  expect(calls.at(-1)).toMatchObject({
    method: 'PATCH',
    path: '/api/erp/bank-accounts/01JQ8K9Z7V4M2T6W3N5X8Y1ABD',
    body: { account_number: '7710223842' },
  })

  await page.setViewportSize({ width: 360, height: 780 })
  await expect.poll(() => page.evaluate(() => document.documentElement.scrollWidth)).toBe(360)
  await row.getByRole('button', { name: 'Hapus' }).click()
  await expect(dialog).toContainText('Tamu tidak lagi melihat rekening ini.')
  await dialog.getByRole('button', { name: 'Hapus rekening' }).click()
  await expect(row).toHaveCount(0)
  expect(calls.at(-1)).toMatchObject({ method: 'DELETE' })
})

test('the list stops growing at five accounts', async ({ page }) => {
  const accounts = Array.from({ length: 5 }, (_, index) => ({ ...bca, id: bca.id.slice(0, -1) + index }))
  await openSettings(page, owner, accounts)
  await expect(card(page).getByRole('listitem')).toHaveCount(5)
  await expect(card(page).getByRole('button', { name: 'Tambah rekening' })).toHaveCount(0)
})

for (const [role, access, admin] of [
  [
    'staff with settings.update',
    {
      is_owner: false,
      permissions: ['settings.view', 'settings.update'],
      property_access: 'all',
    },
    false,
  ],
  [
    'a platform administrator',
    { is_owner: false, is_super_admin: true, permissions: [], property_access: 'all' },
    true,
  ],
] as const) {
  test(role + ' can only look at the accounts', async ({ page }) => {
    const calls = await openSettings(page, access, [{ ...bca }], undefined, admin)
    await expect(card(page)).toContainText('7710 2238 41')
    await expect(card(page)).toContainText('Hanya owner yang dapat mengubahnya.')
    await expect(card(page).getByRole('button')).toHaveCount(0)
    expect(calls).toEqual([])
  })
}

test('accounts can be loaded again after a failure', async ({ page }) => {
  let failing = true
  await openSettings(page, owner, [{ ...bca }], () => (failing ? { status: 502 } : undefined))
  await expect(card(page).getByRole('alert')).toContainText('Rekening gagal dimuat.')
  await expect(card(page)).not.toContainText('belum tahu harus transfer')
  await expect(page.getByLabel('Nama workspace')).toHaveValue('Villa Utara')
  failing = false
  await card(page).getByRole('button', { name: 'Coba lagi' }).click()
  await expect(card(page)).toContainText('7710 2238 41')
})
