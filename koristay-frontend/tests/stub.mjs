import { createServer } from 'node:http'

const profile = {
  user: { name: 'Ayu', email_verified: true, is_super_admin: false },
  workspaces: [
    { slug: 'ubud', name: 'Demo Ubud' },
    { slug: 'canggu', name: 'Demo Canggu' },
  ],
}
const visitors = []
createServer(async (req, res) => {
  const tenant = req.headers['x-tenant']
  const path = req.url.split('?')[0]
  res.setHeader('Content-Type', 'application/json')
  function respond(data) {
    res.end(JSON.stringify(data))
  }
  if (path === '/visitors') return respond(visitors.splice(0))
  if (path.startsWith('/api/')) visitors.push(req.headers['x-forwarded-for'])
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
  if (path === '/api/public/bookings' && tenant === 'villa-live')
    return respond({ data: { booking_code: 'KS-DEMO', total_price: 100000 } })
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
  if (path === '/api/erp/workspace') return respond({ data: { permissions: ['properties.view'] } })
  if (path === '/api/erp/properties')
    return respond({
      data: [{ id: tenant, name: 'Villa ' + tenant, status: 'active' }],
      meta: { last_page: 1, total: 1 },
    })
  res.statusCode = 404
  respond({})
}).listen(4110, '127.0.0.1')
