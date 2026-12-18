export default defineEventHandler(async (event) => {
  const site = await resolveWebsite(event)
  setResponseHeader(event, 'Content-Type', 'text/plain; charset=utf-8')
  return 'User-agent: *\nAllow: /\nSitemap: ' + site.origin + '/sitemap.xml\n'
})
