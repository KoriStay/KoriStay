import type { H3Event } from 'h3'
interface Resolution {
  tenant: string
  primary_host: string
}
const cache = new Map<string, { value: Resolution; expires: number }>()
const dns = /^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)*$/
export function siteAddress(event: H3Event) {
  const host = getRequestHost(event, { xForwardedHost: false }).toLowerCase()
  const match = /^([^:]+?)[.]?(?::([0-9]{1,5}))?$/.exec(host)
  const domain = match?.[1] || ''
  const port = match?.[2]
  if (domain.length > 253 || !dns.test(domain) || (port && (+port < 1 || +port > 65535)))
    throw createError({ statusCode: 404 })
  return { domain, port: port ? ':' + port : '' }
}

export async function resolveLiveHost(event: H3Event, domain: string): Promise<Resolution> {
  if (event.context.liveHost?.domain === domain) return event.context.liveHost.value as Resolution
  const key = useRuntimeConfig(event).apiBase + '|' + domain
  const read = event.method === 'GET' || event.method === 'HEAD'
  const cached = cache.get(key)
  if (read && cached && cached.expires > Date.now()) return cached.value
  const response = await $fetch<{ data: Resolution }>('/public/sites/resolve', {
    baseURL: useRuntimeConfig(event).apiBase,
    query: { host: domain },
    headers: { Accept: 'application/json', 'X-Forwarded-For': visitorAddress(event) },
    retry: 0,
    timeout: 5000,
    redirect: 'error',
  }).catch((error) => {
    cache.delete(key)
    throw createError({
      statusCode: error.statusCode === 404 ? 404 : 502,
      statusMessage: 'Site unavailable',
    })
  })
  const value = response?.data
  if (
    typeof value?.tenant !== 'string' ||
    !/^[a-z0-9]+(?:-[a-z0-9]+)*$/.test(value.tenant) ||
    typeof value.primary_host !== 'string' ||
    value.primary_host.length > 253 ||
    !dns.test(value.primary_host)
  )
    throw createError({ statusCode: 502 })
  // Cache only the host mapping, never page content or negative results.
  if (!import.meta.dev) {
    if (cache.size >= 1000) cache.delete(cache.keys().next().value!)
    cache.set(key, { value, expires: Date.now() + 60000 })
  }
  event.context.liveHost = { domain, value }
  return value
}
