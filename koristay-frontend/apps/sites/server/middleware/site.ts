import { previewOrigins } from '../../shared/previewOrigins'
export default defineEventHandler((event) => {
  const { preview, editor } = previewOrigins(useRuntimeConfig(event).public)
  const path = getRequestURL(event).pathname
  if (getRequestHost(event, { xForwardedHost: false }).toLowerCase() === preview.host) {
    setResponseHeaders(event, {
      'Content-Security-Policy': 'frame-ancestors ' + editor.origin,
      'X-Robots-Tag': 'noindex, nofollow',
      'Cache-Control': 'private, no-store',
      'Referrer-Policy': 'no-referrer',
    })
    if (
      path === '/preview' ||
      path === '/api/preview' ||
      path.startsWith('/_nuxt/') ||
      path === '/mark.svg' ||
      path.startsWith('/images/') ||
      path.startsWith('/_fonts/')
    )
      return
    throw createError({ statusCode: 404 })
  }
  if (path === '/preview' || path === '/api/preview') throw createError({ statusCode: 404 })
  const site = resolveWebsite(event)
  if (site.demo) setResponseHeader(event, 'X-Robots-Tag', 'noindex')
  if (site.primary && (event.method === 'GET' || event.method === 'HEAD')) {
    const url = getRequestURL(event)
    return sendRedirect(event, site.origin + url.pathname + url.search, 301)
  }
})
