import { randomBytes } from 'node:crypto'
import { z } from 'zod'

const readRoutes = [
  'auth/me',
  'erp/permissions',
  'erp/staff/invitations',
  'erp/workspace',
  'erp/properties',
  'erp/staff',
  'erp/roles',
  'erp/activity-logs',
  'erp/bookings',
  'erp/units',
  'admin/tenants',
  'admin/activity-logs',
]
const writeRoutes = [
  'admin/tenants',
  'erp/properties',
  'erp/bookings',
  'erp/units',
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
type Session = { token: string; expires: number }

export default defineEventHandler(async (event) => {
  const config = useRuntimeConfig(event)
  const route = getRouterParam(event, 'action') || ''
  const method = event.method
  const write = method !== 'GET'
  const memberPath = /^erp\/staff\/[0-9A-HJKMNP-TV-Z]{26}\/(properties|roles)$/i
  const allowed =
    (method === 'GET' &&
      (readRoutes.includes(route) || (memberPath.test(route) && route.endsWith('/properties')))) ||
    (method === 'POST' &&
      (writeRoutes.includes(route) ||
        /^erp\/bookings\/\d+\/(confirm|check-in|complete|cancel)$/.test(route) ||
        /^erp\/staff\/invitations\/[0-9A-HJKMNP-TV-Z]{26}\/resend$/i.test(route) ||
        /^admin\/tenants\/[0-9A-HJKMNP-TV-Z]{26}\/(restore|suspend|reactivate|owner-invitations)$/i.test(
          route,
        ) ||
        /^admin\/tenants\/[0-9A-HJKMNP-TV-Z]{26}\/owner-invitations\/[0-9A-HJKMNP-TV-Z]{26}\/resend$/i.test(
          route,
        ))) ||
    (method === 'PATCH' &&
      (/^(erp\/(properties|roles)|admin\/tenants)\/[0-9A-HJKMNP-TV-Z]{26}$/i.test(route) ||
        /^erp\/units\/\d+$/.test(route))) ||
    (method === 'DELETE' &&
      (/^erp\/units\/\d+$/.test(route) ||
        /^(erp\/(properties|roles|staff\/invitations)|admin\/tenants)\/[0-9A-HJKMNP-TV-Z]{26}$/i.test(
          route,
        ) ||
        /^admin\/tenants\/[0-9A-HJKMNP-TV-Z]{26}\/owner-invitations\/[0-9A-HJKMNP-TV-Z]{26}$/i.test(
          route,
        ))) ||
    (method === 'PUT' && (memberPath.test(route) || /^erp\/units\/\d+\/property$/.test(route)))
  if (!allowed) {
    throw createError({ statusCode: 404 })
  }
  if (
    write &&
    (getHeader(event, 'origin') !== config.consoleOrigin ||
      (method !== 'DELETE' && !getHeader(event, 'content-type')?.startsWith('application/json')))
  ) {
    throw createError({ statusCode: 403 })
  }
  setResponseHeader(event, 'Cache-Control', 'private, no-store')
  const secure = config.consoleOrigin.startsWith('https://')
  const key = secure ? '__Host-ks' : 'ks-local'
  const id = getCookie(event, key)
  const store = useStorage<Session>('sessions')
  const session = id && /^[a-f0-9]{64}$/.test(id) ? await store.getItem(id) : null
  const publicAuth = [
    'auth/login',
    'auth/register',
    'auth/forgot-password',
    'auth/reset-password',
  ].includes(route)
  if (!publicAuth && (!session || session.expires <= Date.now())) {
    if (id && session) await store.removeItem(id)
    deleteCookie(event, key, { path: '/', secure })
    throw createError({ statusCode: 401 })
  }
  const headers: Record<string, string> = { Accept: 'application/json' }
  if (!publicAuth && session) headers.Authorization = 'Bearer ' + session.token
  if (route.startsWith('erp/')) {
    const slug = getHeader(event, 'x-tenant') || ''
    if (!/^[a-z0-9-]{1,100}$/.test(slug)) throw createError({ statusCode: 400 })
    headers['X-Tenant'] = slug
  }
  const page = Number(getQuery(event).page || 1)
  const perPage = Number(getQuery(event).per_page || 20)
  if (!Number.isSafeInteger(page) || page < 1 || ![1, 5, 20].includes(perPage))
    throw createError({ statusCode: 400 })
  const query: Record<string, unknown> = { page, per_page: perPage }
  if (route === 'erp/properties') {
    const filter = z
      .object({
        search: z.string().trim().min(1).max(100).optional(),
        status: z.enum(['draft', 'active', 'inactive']).optional(),
        type: z.enum(['villa', 'hotel', 'resort', 'apartment', 'guest_house', 'other']).optional(),
      })
      .safeParse(getQuery(event))
    if (!filter.success) throw createError({ statusCode: 400 })
    Object.assign(query, filter.data)
  }
  if (route === 'erp/bookings' && !write) {
    const day = z
      .string()
      .regex(/^\d{4}-\d{2}-\d{2}$/)
      .optional()
    const filter = z
      .object({
        status: z.enum(['pending', 'confirmed', 'checked_in', 'completed', 'cancelled']).optional(),
        from: day,
        to: day,
        sort: z.enum(['check_in', '-check_in', 'created_at', '-created_at']).optional(),
      })
      .safeParse(getQuery(event))
    if (!filter.success) throw createError({ statusCode: 400 })
    const { status, from, to, sort } = filter.data
    if (status) query['filter[status]'] = status
    if (from) query['filter[check_in_from]'] = from
    if (to) query['filter[check_in_to]'] = to
    if (sort) query.sort = sort
  }
  if (
    !write &&
    ['erp/units', 'admin/tenants', 'erp/activity-logs', 'admin/activity-logs'].includes(route)
  ) {
    const day = z
      .string()
      .regex(/^\d{4}-\d{2}-\d{2}$/)
      .optional()
    const flag = z.literal('1').optional()
    const shapes = {
      'erp/units': z.object({
        property: z
          .string()
          .regex(/^[0-9A-HJKMNP-TV-Z]{26}$/i)
          .optional(),
      }),
      'admin/tenants': z.object({
        search: z.string().trim().min(1).max(100).optional(),
        status: z.enum(['pending_activation', 'active', 'suspended']).optional(),
        archived: flag,
      }),
      'erp/activity-logs': z.object({
        event: z
          .string()
          .regex(/^[a-z][a-z0-9_.-]{0,99}$/)
          .optional(),
        from: day,
        to: day,
      }),
      'admin/activity-logs': z.object({
        event: z
          .string()
          .regex(/^[a-z][a-z0-9_.-]{0,99}$/)
          .optional(),
        from: day,
        to: day,
        platform_only: flag,
      }),
    }
    const filter = shapes[route as keyof typeof shapes].safeParse(getQuery(event))
    if (!filter.success) throw createError({ statusCode: 400 })
    const { property, ...rest } = filter.data as Record<string, string | undefined>
    if (property) query['filter[property_id]'] = property
    Object.assign(query, rest)
  }
  const result = await $fetch<Record<string, unknown>>('/' + route, {
    baseURL: config.apiBase,
    method,
    headers,
    body: write && method !== 'DELETE' ? await readBody(event) : undefined,
    query: write ? undefined : query,
    retry: 0,
    timeout: 10000,
    redirect: 'error',
  }).catch(async (err) => {
    const statusCode = [401, 403, 404, 409, 422, 429].includes(err.statusCode) ? err.statusCode : 502
    if ((statusCode === 401 || route === 'auth/logout') && id && session) {
      await store.removeItem(id)
      deleteCookie(event, key, { path: '/', secure })
    }
    // Hanya nama field yang diteruskan supaya formulir bisa menandai isian. Pesan Laravel tidak ikut.
    const fields =
      statusCode === 422 && err.data?.errors && typeof err.data.errors === 'object'
        ? Object.keys(err.data.errors).filter((name) => /^[a-z_]{1,40}$/.test(name))
        : undefined
    throw createError({ statusCode, statusMessage: 'Request rejected', data: fields && { fields } })
  })
  if (route === 'auth/login') {
    const auth = z
      .object({ token: z.string().min(1), user: z.unknown(), workspaces: z.array(z.unknown()) })
      .parse(result)
    const fresh = randomBytes(32).toString('hex')
    if (session && id) await store.removeItem(id)
    const maxAge = 8 * 60 * 60
    await store.setItem(
      fresh,
      { token: auth.token, expires: Date.now() + maxAge * 1000 },
      { ttl: maxAge },
    )
    setCookie(event, key, fresh, { httpOnly: true, sameSite: 'lax', secure, path: '/', maxAge })
    return { user: auth.user, workspaces: auth.workspaces }
  }
  if (route === 'auth/logout' && id) {
    await store.removeItem(id)
    deleteCookie(event, key, { path: '/', secure })
    return { ok: true }
  }
  return result
})
