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
        /^erp\/bookings\/\d+\/(confirm|check-in|complete|cancel)$/.test(route))) ||
    (method === 'PATCH' && /^erp\/(properties|roles)\/[0-9A-HJKMNP-TV-Z]{26}$/i.test(route)) ||
    (method === 'PUT' && (memberPath.test(route) || /^erp\/units\/\d+\/property$/.test(route)))
  if (!allowed) {
    throw createError({ statusCode: 404 })
  }
  if (
    write &&
    (getHeader(event, 'origin') !== config.consoleOrigin ||
      !getHeader(event, 'content-type')?.startsWith('application/json'))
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
  if (!Number.isSafeInteger(page) || page < 1) throw createError({ statusCode: 400 })
  const result = await $fetch<Record<string, unknown>>('/' + route, {
    baseURL: config.apiBase,
    method,
    headers,
    body: write ? await readBody(event) : undefined,
    query: write ? undefined : { page, per_page: 20 },
    retry: 0,
    timeout: 10000,
    redirect: 'error',
  }).catch(async (err) => {
    const statusCode = [401, 403, 404, 409, 422, 429].includes(err.statusCode) ? err.statusCode : 502
    if ((statusCode === 401 || route === 'auth/logout') && id && session) {
      await store.removeItem(id)
      deleteCookie(event, key, { path: '/', secure })
    }
    throw createError({ statusCode, statusMessage: 'Request rejected' })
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
