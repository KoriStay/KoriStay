export default defineEventHandler(async (event) => {
  const { units, origin } = await websiteData(event)
  const pages = ['/', ...units.map((u) => '/unit/' + encodeURIComponent(u.slug))]
  const urls = pages.flatMap((p) => [p, p === '/' ? '/en' : '/en' + p])
  setResponseHeader(event, 'Content-Type', 'application/xml; charset=utf-8')
  return (
    '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' +
    urls.map((p) => '<url><loc>' + origin + p + '</loc></url>').join('') +
    '</urlset>'
  )
})
