import { createServer } from 'node:http'

const profile = {
  user: { name: 'Ayu', email_verified: true, is_super_admin: false },
  workspaces: [
    { slug: 'ubud', name: 'Demo Ubud' },
    { slug: 'canggu', name: 'Demo Canggu' },
  ],
}
createServer(async (req, res) => {
  const tenant = req.headers['x-tenant']
  const path = req.url.split('?')[0]
  res.setHeader('Content-Type', 'application/json')
  function respond(data) {
    res.end(JSON.stringify(data))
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
  if (path === '/api/public/bookings' && tenant === 'villa-live')
    return respond({ data: { booking_code: 'KS-DEMO', total_price: 100000 } })
  if (path === '/api/auth/login') return respond({ ...profile, token: 'TEST-ONLY-SERVER-TOKEN' })
  if (req.headers.authorization !== 'Bearer TEST-ONLY-SERVER-TOKEN') {
    res.statusCode = 401
    return respond({})
  }
  if (path === '/api/auth/me') return respond(profile)
  if (path === '/api/auth/logout') return respond({ ok: true })
  if (path === '/api/erp/workspace')
    return respond({
      data: {
        name: 'Demo ' + tenant,
        permissions: [
          'properties.view',
          'activity-logs.view',
          ...(tenant === 'canggu' ? ['bookings.view', 'staff.view', 'roles.view'] : []),
        ],
        roles: ['Front Desk'],
        is_owner: false,
        property_access: 'selected',
        property_ids: ['01JQ8K9Z7V4M2T6W3N5X8Y1ABC'],
      },
    })
  if (path === '/api/erp/activity-logs')
    return respond({
      data: [
        {
          id: 'log-' + tenant,
          event: 'property.updated',
          created_at: '2026-12-15T02:00:00.000Z',
          actor: { name: 'Pelaku ' + tenant },
        },
      ],
      meta: { last_page: 1, total: 1 },
    })
  if (path === '/api/erp/properties') {
    const query = new URL(req.url, 'http://stub').searchParams
    const found = !query.get('search') || ('villa ' + tenant).includes(query.get('search').toLowerCase())
    return respond({
      data: found
        ? [
            {
              id: '01JQ8K9Z7V4M2T6W3N5X8Y1ABC',
              name: 'Villa ' + tenant,
              code: tenant.slice(0, 3).toUpperCase(),
              slug: 'villa-' + tenant,
              type: 'villa',
              status: 'active',
              city: 'Gianyar',
              province: 'Bali',
              timezone: 'Asia/Makassar',
            },
          ]
        : [],
      meta: { last_page: 1, total: found ? (tenant === 'ubud' ? 3 : 7) : 0 },
    })
  }
  if (path === '/api/erp/bookings' && tenant === 'canggu') {
    const query = new URL(req.url, 'http://stub').searchParams
    const all = [
      { id: 7, booking_code: 'KS-TUNGGU', status: 'pending', guest_name: 'Tamu Menunggu' },
      { id: 8, booking_code: 'KS-TIBA', status: 'checked_in', guest_name: 'Tamu Tiba' },
    ].map((b) => ({
      ...b,
      unit_id: 4,
      check_in: '2035-02-01',
      check_out: '2035-02-03',
      guests: 2,
      guest_email: 'tamu@example.org',
      total_price: 5000000,
      source: 'villa_web',
    }))
    const data = all.filter(
      (b) => !query.get('filter[status]') || b.status === query.get('filter[status]'),
    )
    return respond({ data, meta: { last_page: 1, total: data.length } })
  }
  if (tenant === 'canggu') {
    const role = { id: '01JQ8K9Z7V4M2T6W3N5X8Y1ARL', name: 'Resepsionis' }
    const page = (data) => respond({ data, meta: { last_page: 1, total: data.length } })
    if (path === '/api/erp/roles')
      return page([
        {
          ...role,
          description: 'Meja depan',
          permissions: ['bookings.view', 'bookings.create', 'properties.view'],
        },
      ])
    if (path === '/api/erp/staff')
      return page([
        {
          id: '01JQ8K9Z7V4M2T6W3N5X8Y1AST',
          user: { name: 'Sari Dewi', email: 'sari@example.org' },
          status: 'active',
          property_access: 'selected',
          roles: [role],
        },
      ])
    if (path === '/api/erp/staff/invitations')
      return page([
        {
          id: '01JQ8K9Z7V4M2T6W3N5X8Y1AIN',
          email: 'baru@example.org',
          role,
          status: 'expired',
          expires_at: '2026-12-01T02:00:00.000Z',
        },
      ])
  }
  res.statusCode = 404
  respond({})
}).listen(4110, '127.0.0.1')
