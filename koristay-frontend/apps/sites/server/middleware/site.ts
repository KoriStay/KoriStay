export default defineEventHandler((event) => {
  const site = resolveWebsite(event)
  if (site.demo) setResponseHeader(event, 'X-Robots-Tag', 'noindex')
  if (site.primary && (event.method === 'GET' || event.method === 'HEAD')) {
    const url = getRequestURL(event)
    return sendRedirect(event, site.origin + url.pathname + url.search, 301)
  }
})
