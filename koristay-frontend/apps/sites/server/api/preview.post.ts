import { previewOrigins } from '../../shared/previewOrigins'
export default defineEventHandler(async (event) => {
  const origin = previewOrigins(useRuntimeConfig(event).public).preview
  const tenant = getHeader(event, 'x-tenant') || ''
  const token = getHeader(event, 'x-preview-token') || ''
  if (
    getRequestHost(event, { xForwardedHost: false }).toLowerCase() !== origin.host ||
    getHeader(event, 'origin') !== origin.origin
  )
    throw createError({ statusCode: 403 })
  if (!/^[a-z0-9-]{1,100}$/.test(tenant) || !token || token.length > 4096)
    throw createError({ statusCode: 401 })
  return websiteData(event, { home: true, preview: { tenant, token } })
})
