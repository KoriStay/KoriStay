export default defineEventHandler(async (event) => {
  const config = useRuntimeConfig(event)
  const origin = getHeader(event, 'origin')
  setResponseHeaders(event, { Vary: 'Origin', 'Cache-Control': 'private, no-store' })
  if (!origin || origin === 'null' || origin !== new URL(config.public.marketingUrl).origin)
    throw createError({ statusCode: 403 })
  setResponseHeaders(event, {
    'Access-Control-Allow-Origin': origin,
    'Access-Control-Allow-Credentials': 'true',
  })
  const key = config.consoleOrigin.startsWith('https://') ? '__Host-ks' : 'ks-local'
  const session = await readSession(getCookie(event, key))
  if (!session || session.expires <= Date.now()) return { name: null }
  const profile = await $fetch<{ user: { name: string } }>('/auth/me', {
    baseURL: config.apiBase,
    headers: {
      Accept: 'application/json',
      Authorization: 'Bearer ' + session.token,
      'X-Forwarded-For': visitorAddress(event),
    },
    redirect: 'error',
    retry: 0,
    timeout: 4000,
  }).catch(() => null)
  return { name: profile?.user?.name?.trim() || null }
})
