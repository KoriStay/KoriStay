export default defineEventHandler((event) => {
  const site = resolveWebsite(event)
  setResponseHeader(event, 'Content-Type', 'text/plain; charset=utf-8')
  return 'User-agent: *\nAllow: /\nSitemap: ' + site.origin + '/sitemap.xml\n'
})
