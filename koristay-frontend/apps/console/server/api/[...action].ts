import { z } from 'zod'

const readRoutes = [
  'auth/me',
  'erp/website',
  'erp/website/versions',
  'erp/media',
  'erp/permissions',
  'erp/staff/invitations',
  'erp/workspace',
  'erp/settings',
  'erp/bank-accounts',
  'erp/dashboard',
  'erp/properties',
  'erp/staff',
  'erp/roles',
  'erp/activity-logs',
  'erp/bookings',
  'erp/availability-blocks',
  'erp/units',
  'erp/guests',
  'admin/tenants',
  'admin/activity-logs',
]
const writeRoutes = [
  'erp/website/preview',
  'erp/bookings',
  'erp/availability-blocks',
  'erp/bank-accounts',
  'admin/tenants',
  'erp/properties',
  'erp/staff/invitations',
  'erp/roles',
  'auth/login',
  'auth/logout',
  'auth/register',
  'auth/forgot-password',
  'auth/reset-password',
  'auth/email/verification-notification',
  'auth/invitations/accept',
]

export default defineEventHandler(async (event) => {
  const config = useRuntimeConfig(event)
  const route = getRouterParam(event, 'action') || ''
  const method = event.method
  const write = method !== 'GET'
  const memberPath = /^erp\/staff\/[0-9A-HJKMNP-TV-Z]{26}\/(properties|roles)$/i
  const tenant = /^admin\/tenants\/[0-9A-HJKMNP-TV-Z]{26}$/i
  const subdomain = /^admin\/tenants\/[0-7][0-9A-HJKMNP-TV-Z]{25}\/website\/subdomain$/i.test(route)
  const tenantPlan = /^admin\/tenants\/[0-7][0-9A-HJKMNP-TV-Z]{25}\/plan$/i
  const invitation =
    /^(erp\/staff\/invitations|admin\/tenants\/[0-9A-HJKMNP-TV-Z]{26}\/owner-invitations)\/[0-9A-HJKMNP-TV-Z]{26}$/i
  const resource = /^erp\/(properties|roles)\/[0-9A-HJKMNP-TV-Z]{26}$/i
  const unitWrites = String(config.public.unitWrites) === 'true'
  const removeStaff = method === 'DELETE' && /^erp\/staff\/[0-9A-HJKMNP-TV-Z]{26}$/i.test(route)
  const block = /^erp\/availability-blocks\/[0-7][0-9A-HJKMNP-TV-Z]{25}$/i.test(route)
  const bankAccount = /^erp\/bank-accounts\/[0-7][0-9A-HJKMNP-TV-Z]{25}$/i.test(route)
  const bookingDetail = /^erp\/bookings\/[1-9]\d*$/.test(route)
  const paymentRoute = String(config.public.manualPayments) === 'true'
  const proofFile =
    paymentRoute &&
    method === 'GET' &&
    /^erp\/transfer-proofs\/[0-7][0-9A-HJKMNP-TV-Z]{25}\/file$/i.test(route)
  const paymentRead =
    paymentRoute &&
    method === 'GET' &&
    /^erp\/bookings\/[1-9]\d*\/(payments|transfer-proofs)$/.test(route)
  const paymentWrite =
    paymentRoute &&
    method === 'POST' &&
    (/^erp\/bookings\/[1-9]\d*\/(payments|refunds)$/.test(route) ||
      /^erp\/transfer-proofs\/[0-7][0-9A-HJKMNP-TV-Z]{25}\/(accept|reject)$/i.test(route))
  const unitRates = /^erp\/units\/[1-9]\d*\/rates$/.test(route)
  const unitRate = /^erp\/unit-rates\/[0-7][0-9A-HJKMNP-TV-Z]{25}$/i.test(route)
  const unitPrice =
    method === 'GET' ? /^erp\/units\/[1-9]\d*\/(quote|prices)$/.exec(route)?.[1] : undefined
  const upload = route === 'erp/media' && method === 'POST'
  const websiteWrite =
    (route === 'erp/website/draft' && (method === 'PATCH' || method === 'DELETE')) ||
    (method === 'POST' &&
      (route === 'erp/website/publish' ||
        /^erp\/website\/versions\/[0-7][0-9A-HJKMNP-TV-Z]{25}\/restore$/i.test(route)))
  const mediaItem = /^erp\/media\/[0-7][0-9A-HJKMNP-TV-Z]{25}$/i.test(route)
  const allowed =
    (mediaItem && (method === 'PATCH' || method === 'DELETE')) ||
    (unitWrites && method === 'PUT' && /^erp\/units\/[1-9]\d*\/photos$/.test(route)) ||
    upload ||
    websiteWrite ||
    unitPrice ||
    (unitRates && (method === 'GET' || (unitWrites && method === 'POST'))) ||
    (unitWrites && unitRate && (method === 'PATCH' || method === 'DELETE')) ||
    removeStaff ||
    proofFile ||
    paymentRead ||
    paymentWrite ||
    (bookingDetail && (method === 'GET' || method === 'PATCH')) ||
    ((block || bankAccount) && (method === 'PATCH' || method === 'DELETE')) ||
    (unitWrites &&
      ((method === 'POST' && route === 'erp/units') ||
        ((method === 'PATCH' || method === 'DELETE') && /^erp\/units\/\d+$/.test(route)))) ||
    (method === 'GET' &&
      (readRoutes.includes(route) || (memberPath.test(route) && route.endsWith('/properties')))) ||
    (method === 'POST' &&
      (writeRoutes.includes(route) ||
        (route.endsWith('/resend') && invitation.test(route.slice(0, -7))) ||
        /^admin\/tenants\/[0-9A-HJKMNP-TV-Z]{26}\/(restore|suspend|reactivate|transfer-ownership|owner-invitations)$/i.test(
          route,
        ) ||
        /^erp\/bookings\/\d+\/(confirm|check-in|complete|cancel)$/.test(route))) ||
    (method === 'PATCH' && (route === 'erp/settings' || resource.test(route) || tenant.test(route))) ||
    (method === 'DELETE' && (resource.test(route) || tenant.test(route) || invitation.test(route))) ||
    (method === 'PUT' &&
      (memberPath.test(route) ||
        subdomain ||
        tenantPlan.test(route) ||
        /^erp\/units\/\d+\/property$/.test(route)))
  if (!allowed) {
    throw createError({ statusCode: 404 })
  }
  if (
    write &&
    (getHeader(event, 'origin') !== config.consoleOrigin ||
      !getHeader(event, 'content-type')?.startsWith(
        upload ? 'multipart/form-data;' : 'application/json',
      ))
  ) {
    throw createError({ statusCode: 403 })
  }
  setResponseHeader(event, 'Cache-Control', 'private, no-store')
  const secure = config.consoleOrigin.startsWith('https://')
  const key = secure ? '__Host-ks' : 'ks-local'
  const id = getCookie(event, key)
  const session = await readSession(id)
  const publicAuth = [
    'auth/login',
    'auth/register',
    'auth/forgot-password',
    'auth/reset-password',
  ].includes(route)
  if (!publicAuth && (!session || session.expires <= Date.now())) {
    if (id && session) await dropSession(id)
    deleteCookie(event, key, { path: '/', secure })
    throw createError({ statusCode: 401 })
  }
  const headers: Record<string, string> = {
    Accept: 'application/json',
    'X-Forwarded-For': visitorAddress(event),
  }
  if (!publicAuth && session) headers.Authorization = 'Bearer ' + session.token
  if (route.startsWith('erp/')) {
    const slug = getHeader(event, 'x-tenant') || ''
    if (!/^[a-z0-9-]{1,100}$/.test(slug)) throw createError({ statusCode: 400 })
    headers['X-Tenant'] = slug
  }
  const page = Number(getQuery(event).page || 1)
  if (!Number.isSafeInteger(page) || page < 1) throw createError({ statusCode: 400 })
  const filters: Record<string, string[]> = {
    'erp/media': ['property_id', 'status'],
    'erp/units': ['search', 'is_published'],
    'erp/staff': ['search'],
    'erp/staff/invitations': ['search'],
    'erp/roles': ['search'],
    'erp/properties': ['search', 'status', 'type'],
    'admin/tenants': ['search', 'status', 'archived'],
    'erp/bookings': [
      'status',
      'check_in_from',
      'check_in_to',
      'search',
      'guest_email',
      'transfer_proof',
    ],
    'erp/guests': ['search'],
    'erp/activity-logs': ['event', 'from', 'to'],
    'admin/activity-logs': ['event', 'from', 'to'],
  }
  const query: Record<string, string | number> = { page, per_page: 20 }
  const params = getQuery(event)
  for (const key of filters[route] || []) {
    const value = params[key]
    if (!value) continue
    if (typeof value !== 'string' || value.length > (key === 'guest_email' ? 255 : 100))
      throw createError({ statusCode: 400 })
    if (key === 'transfer_proof' && (!paymentRoute || value !== 'waiting'))
      throw createError({ statusCode: 400 })
    if (key === 'is_published' && !['0', '1'].includes(value)) throw createError({ statusCode: 400 })
    query[
      route === 'erp/media' || route === 'erp/bookings' || key === 'is_published'
        ? 'filter[' + key + ']'
        : key
    ] = value
  }
  const bookings = !write && route === 'erp/bookings'
  const blocks = !write && route === 'erp/availability-blocks'
  const month = bookings || blocks ? params.month : undefined
  if (bookings && params.sort === 'check_in') query.sort = 'check_in'
  if (
    (month !== undefined || blocks || (!write && route === 'erp/units')) &&
    params.property_id !== undefined
  ) {
    const propertyId = params.property_id
    if (typeof propertyId !== 'string' || !/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/i.test(propertyId))
      throw createError({ statusCode: 400 })
    query['filter[property_id]'] = propertyId
  }
  if (month !== undefined) {
    if (typeof month !== 'string' || !/^[1-9]\d{3}-(0[1-9]|1[0-2])$/.test(month))
      throw createError({ statusCode: 400 })
    const unitId = params.unit_id
    if (unitId !== undefined) {
      if (
        typeof unitId !== 'string' ||
        !/^[1-9]\d*$/.test(unitId) ||
        !Number.isSafeInteger(Number(unitId))
      )
        throw createError({ statusCode: 400 })
      query['filter[unit_id]'] = unitId
    }
    const end = new Date(month + '-01')
    end.setUTCMonth(end.getUTCMonth() + 1, 0)
    query[blocks ? 'filter[from]' : 'filter[stay_from]'] = month + '-01'
    query[blocks ? 'filter[to]' : 'filter[stay_to]'] = end.toISOString().slice(0, 10)
    if (bookings) query['filter[status]'] = 'pending,confirmed,checked_in,completed'
    query.per_page = 100
  }
  if (unitPrice) {
    // Laravel prices the stay. Only the two dates are passed on.
    const [first, last] = unitPrice === 'quote' ? ['check_in', 'check_out'] : ['from', 'to']
    const date = /^[1-9]\d{3}-(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01])$/
    for (const key of ['page', 'per_page']) Reflect.deleteProperty(query, key)
    for (const key of [first!, last!]) {
      const value = params[key]
      if (typeof value !== 'string' || !date.test(value)) throw createError({ statusCode: 400 })
      query[key] = value
    }
  }
  if (proofFile) {
    const response = await fetch(config.apiBase.replace(/\/$/, '') + '/' + route, {
      headers: { ...headers, Accept: '*/*' },
      redirect: 'error',
      signal: AbortSignal.timeout(10000),
    }).catch(() => {
      throw createError({ statusCode: 502 })
    })
    if (!response.ok || !response.body) {
      if (response.status === 401 && id && session) {
        await dropSession(id)
        deleteCookie(event, key, { path: '/', secure })
      }
      throw createError({
        statusCode: [401, 403, 404].includes(response.status) ? response.status : 502,
      })
    }
    const extension = {
      'image/jpeg': 'jpg',
      'image/png': 'png',
      'image/webp': 'webp',
      'application/pdf': 'pdf',
    }[response.headers.get('content-type') || '']
    if (!extension) throw createError({ statusCode: 502 })
    setResponseHeaders(event, {
      'Content-Type': 'application/octet-stream',
      'Content-Disposition': 'attachment; filename="bukti-transfer.' + extension + '"',
      'X-Content-Type-Options': 'nosniff',
      'Content-Security-Policy': "default-src 'none'; sandbox",
    })
    return sendStream(event, response.body)
  }
  let form: FormData | undefined
  if (upload) {
    const length = Number(getHeader(event, 'content-length'))
    const limit = 10 * 1024 * 1024
    if (!Number.isSafeInteger(length) || length < 1 || length > limit + 16384)
      throw createError({ statusCode: 413 })
    const parts = await readMultipartFormData(event)
    const file = parts?.find((part) => part.name === 'file' && part.filename)
    if (
      !file ||
      !file.type ||
      !['image/png', 'image/jpeg', 'image/webp'].includes(file.type) ||
      file.data.length > limit
    )
      throw createError({ statusCode: 422 })
    form = new FormData()
    form.set('file', new Blob([new Uint8Array(file.data)], { type: file.type }), file.filename)
    for (const key of ['alt_id', 'alt_en', 'property_id']) {
      const alt = parts?.find((part) => part.name === key)?.data.toString()
      if (alt) form.set(key, alt)
    }
  }
  const result = await $fetch<Record<string, unknown>>('/' + route, {
    baseURL: config.apiBase,
    method,
    headers,
    body: form ?? (write && !removeStaff ? await readBody(event) : undefined),
    query:
      write || route === 'erp/website' || route === 'erp/dashboard' || route === 'erp/settings'
        ? undefined
        : query,
    retry: 0,
    timeout: upload ? 60000 : 10000,
    redirect: 'error',
  }).catch(async (err) => {
    const statusCode = [401, 402, 403, 404, 409, 413, 422, 429].includes(err.statusCode)
      ? err.statusCode
      : 502
    if ((statusCode === 401 || route === 'auth/logout') && id && session) {
      await dropSession(id)
      deleteCookie(event, key, { path: '/', secure })
    }
    if (websiteWrite && statusCode === 422) {
      const errors = z
        .record(z.string().regex(/^(content|revision)(\.[a-z_0-9]+)*$/), z.array(z.string()))
        .safeParse(err.data?.errors)
      if (errors.success) throw createError({ statusCode, data: { errors: errors.data } })
    }
    if (route === 'erp/settings' && statusCode === 422) {
      const field = z.array(z.string()).optional()
      const errors = z.object({ name: field, email: field, phone: field }).safeParse(err.data?.errors)
      if (errors.success) throw createError({ statusCode, data: { errors: errors.data } })
    }
    if (bookingDetail && method === 'PATCH' && (statusCode === 409 || statusCode === 422)) {
      const field = ['unit_id', 'check_in', 'check_out', 'guests', 'internal_note'].find((key) =>
        Array.isArray(err.data?.errors?.[key]),
      )
      throw createError({ statusCode, data: { field } })
    }
    throw createError({ statusCode, statusMessage: 'Request rejected' })
  })
  if (removeStaff || ((mediaItem || block || unitRate || bankAccount) && method === 'DELETE'))
    return sendNoContent(event)
  if (route === 'auth/login') {
    const auth = z
      .object({
        token: z.string().min(1),
        expires_at: z.coerce.date(),
        user: z.unknown(),
        workspaces: z.array(z.unknown()),
      })
      .parse(result)
    if (session && id) await dropSession(id)
    // Laravel decides how long the sign-in lasts. The cookie ends together with the token.
    const expires = auth.expires_at.getTime()
    const maxAge = Math.max(0, Math.floor((expires - Date.now()) / 1000))
    const fresh = await createSession(auth.token, expires)
    setCookie(event, key, fresh, { httpOnly: true, sameSite: 'lax', secure, path: '/', maxAge })
    return { user: auth.user, workspaces: auth.workspaces }
  }
  if (route === 'auth/logout' && id) {
    await dropSession(id)
    deleteCookie(event, key, { path: '/', secure })
    return { ok: true }
  }
  // The calendar never needs guest contact details.
  if (bookings && typeof month === 'string') {
    const rows = z
      .array(
        z.object({
          id: z.number(),
          unit_id: z.number(),
          unit_name: z.string(),
          booking_code: z.string(),
          guest_name: z.string(),
          guests: z.number(),
          status: z.string(),
          check_in: z.string(),
          check_out: z.string(),
        }),
      )
      .parse(result.data)
    return { meta: result.meta, data: rows }
  }
  return result
})
