import { createServer } from 'node:http'

const profile = {
  user: { name: 'Ayu', email_verified: true, is_super_admin: false },
  workspaces: [
    { slug: 'ubud', name: 'Demo Ubud' },
    { slug: 'canggu', name: 'Demo Canggu' },
  ],
}
const visitors = []
const proofId = '01JQ8K9Z7V4M2T6W3N5X8Y1ABG'
const guestBooking = {
  booking_code: 'KS-PROOF',
  status: 'pending',
  check_in: '2035-02-01',
  check_out: '2035-02-02',
  total_price: 100000,
  currency_code: 'IDR',
  expires_at: '2035-01-31T00:00:00Z',
  timezone: 'Asia/Makassar',
  bank_accounts: [{ bank_name: 'BCA', account_number: '7710223841', account_holder: 'PT Rumah Sawah' }],
}
let proofUploaded = false
let paymentRecorded = false

createServer(async (req, res) => {
  const tenant = req.headers['x-tenant']
  const path = req.url.split('?')[0]
  res.setHeader('Content-Type', 'application/json')
  function respond(data) {
    res.end(JSON.stringify(data))
  }
  if (path === '/api/public/sites/resolve') {
    const host = new URL(req.url, 'http://localhost').searchParams.get('host')
    const tenants = new Map([
      ['group.example', 'group'],
      ['villa.example', 'villa-live'],
      ['empty.example', 'empty'],
      ['closed.example', 'villa-tutup'],
      ['alias.example', 'villa-live'],
    ])
    if (tenant || !tenants.has(host)) {
      res.statusCode = 404
      return respond({})
    }
    return respond({
      data: {
        tenant: tenants.get(host),
        primary_host: host === 'alias.example' ? 'villa.example' : host,
      },
    })
  }
  if (tenant === 'group') {
    const empty = { id: null, en: null }
    const properties = ['utara', 'selatan'].map((slug) => ({
      id: slug,
      slug,
      name: 'Villa ' + slug,
      address: { city: 'Sleman' },
      about: { id: 'Tentang ' + slug, en: null },
      directions: empty,
      rules: empty,
    }))
    const units = properties.map((p, i) => ({
      id: i + 1,
      property_id: p.id,
      name: 'Kamar ' + p.slug,
      slug: p.slug,
      base_price: 100000,
      max_guests: 2,
      photos: [],
    }))
    if (path === '/api/public/site')
      return respond({
        data: {
          brand: { name: 'Villa Grup' },
          template: 'senja',
          media: {},
          seo: { title: empty, description: empty },
          contact: {},
          unit_order: [2, 1],
        },
      })
    if (path === '/api/public/site/pages')
      return respond({
        data: {
          properties,
          media: {},
          seo_title: empty,
          seo_description: empty,
          sections: [
            {
              type: 'hero',
              id: 'hero',
              visible: true,
              content: {
                title: { id: 'Rumah', en: null },
                subtitle: empty,
                button_label: empty,
                alignment: 'left',
              },
            },
            {
              type: 'units',
              id: 'units',
              visible: true,
              content: { property: null, heading: empty, intro: empty },
            },
            {
              type: 'location',
              id: 'location',
              visible: true,
              content: { property: null, heading: empty },
            },
          ],
        },
      })
    if (path === '/api/public/units') return respond({ data: units, meta: { last_page: 1 } })
    if (path === '/api/public/properties/utara') return respond({ data: properties[0] })
  }
  if (path === '/visitors') return respond(visitors.splice(0))
  if (path.startsWith('/api/')) visitors.push(req.headers['x-forwarded-for'])
  if (path === '/api/public/site' || /^\/api\/public\/units\/[a-z0-9-]+$/.test(path)) {
    res.statusCode = tenant === 'villa-tutup' ? 403 : 404
    return respond({})
  }
  if (path === '/api/public/units' && tenant === 'empty')
    return respond({ data: [], meta: { last_page: 1 } })
  if (path === '/api/public/units' && tenant === 'villa-tutup') {
    res.statusCode = 403
    return respond({ message: 'Your organization is not active or unavailable.' })
  }
  if (path === '/api/public/units' && tenant === 'villa-live')
    return respond({
      data: [
        {
          id: 1,
          name: 'Kamar Live',
          slug: 'live',
          base_price: 100000,
          max_guests: 2,
          description: 'Satu kamar',
        },
      ],
      meta: { last_page: 1 },
    })
  if (path === '/api/public/units/1/availability' && tenant === 'villa-live')
    return respond({ data: { unavailable: [{ start_date: '2035-02-03', end_date: '2035-02-04' }] } })
  if (path === '/api/public/units/1/quote' && tenant === 'villa-live') {
    const query = new URL(req.url, 'http://stub').searchParams
    const nights = Math.round(
      (Date.parse(query.get('check_out')) - Date.parse(query.get('check_in'))) / 86400000,
    )
    // Stays arriving in March need two nights.
    const min_nights = query.get('check_in').startsWith('2035-03') ? 2 : 1
    return respond({
      data: {
        nights: Array(nights).fill({ price: 150000 }),
        total_price: 150000 * nights,
        currency_code: 'IDR',
        min_nights,
        meets_min_nights: nights >= min_nights,
      },
    })
  }
  if (path === '/api/public/bookings' && tenant === 'villa-live')
    return respond({ data: { ...guestBooking, booking_code: 'KS-DEMO' } })
  if (tenant === 'villa-live' && path === '/api/public/bookings/lookup')
    return respond({
      data: { ...guestBooking, transfer_proof: proofUploaded ? { status: 'submitted' } : null },
    })
  if (tenant === 'villa-live' && path === '/api/public/bookings/transfer-proof') {
    let payload = ''
    for await (const chunk of req) payload += chunk
    if (
      !req.headers['content-type']?.startsWith('multipart/form-data;') ||
      !payload.includes('name="file"; filename="bukti.pdf"') ||
      !payload.includes('KS-PROOF')
    ) {
      res.statusCode = 422
      return respond({})
    }
    proofUploaded = true
    return respond({
      data: { ...guestBooking, bank_accounts: [], transfer_proof: { status: 'submitted' } },
    })
  }
  if (path === '/api/auth/login') {
    let body = ''
    for await (const chunk of req) body += chunk
    const hours = JSON.parse(body || '{}').remember ? 30 * 24 : 8
    const expires_at = new Date(Date.now() + hours * 60 * 60 * 1000).toISOString()
    return respond({ ...profile, token: 'TEST-ONLY-SERVER-TOKEN', expires_at })
  }
  if (req.headers.authorization !== 'Bearer TEST-ONLY-SERVER-TOKEN') {
    res.statusCode = 401
    return respond({})
  }
  if (path === '/api/auth/me') return respond(profile)
  if (path === '/api/auth/logout') return respond({ ok: true })
  if (path === '/api/erp/workspace' && tenant === 'payments-test')
    return respond({ data: { permissions: ['payments.view', 'payments.record', 'payments.refund'] } })
  if (tenant === 'payments-test') {
    const summary = {
      total_price: 100000,
      currency_code: 'IDR',
      paid: paymentRecorded ? 100000 : 0,
      refunded: 0,
      balance_due: paymentRecorded ? 0 : 100000,
      status: paymentRecorded ? 'paid' : 'unpaid',
    }
    if (path === '/api/erp/bookings/1/payments') {
      if (req.method === 'POST') {
        let body = ''
        for await (const chunk of req) body += chunk
        if (JSON.parse(body).amount !== 100000) {
          res.statusCode = 422
          return respond({})
        }
        paymentRecorded = true
        res.statusCode = 201
        return respond({ data: { id: proofId } })
      }
      const data = paymentRecorded
        ? [
            {
              id: proofId,
              amount: 100000,
              method: 'bank_transfer',
              kind: 'payment',
              currency_code: 'IDR',
            },
          ]
        : []
      return respond({ data, summary })
    }
    if (path === '/api/erp/transfer-proofs/' + proofId + '/file') {
      res.setHeader('Content-Type', 'application/pdf')
      return res.end('%PDF-1.4')
    }
  }
  if (tenant === 'plan-full' && path === '/api/erp/units') {
    res.statusCode = 402
    return respond({ message: 'The starter plan has no room for more units.' })
  }
  if (req.method === 'PUT' && path === '/api/admin/tenants/' + proofId + '/plan') {
    let body = ''
    for await (const chunk of req) body += chunk
    return respond({ data: { id: proofId, received: JSON.parse(body) } })
  }
  if (path === '/api/erp/workspace') return respond({ data: { permissions: ['properties.view'] } })
  if (path === '/api/erp/properties')
    return respond({
      data: [{ id: tenant, name: 'Villa ' + tenant, status: 'active' }],
      meta: { last_page: 1, total: 1 },
    })
  res.statusCode = 404
  respond({})
}).listen(4110, '127.0.0.1')
