export default defineEventHandler(async (event) => {
  const { units, origin, home, pages: extra } = await websiteData(event, { home: true })
  const pages = [
    '/',
    ...(extra || []).map((p) => '/' + encodeURIComponent(p.slug)),
    ...units.map((u) => '/unit/' + encodeURIComponent(u.slug)),
  ]
  if (home && home.properties.length > 1)
    for (const p of home.properties) if (p.slug) pages.push('/properti/' + encodeURIComponent(p.slug))
  const urls = pages.flatMap((p) => [p, p === '/' ? '/en' : '/en' + p])
  setResponseHeader(event, 'Content-Type', 'application/xml; charset=utf-8')
  return (
    '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' +
    urls.map((p) => '<url><loc>' + origin + p + '</loc></url>').join('') +
    '</urlset>'
  )
})
