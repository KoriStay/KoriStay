import { homeContent } from '../features/site/home'

export default defineEventHandler(async (event) => {
  const { unit, page, property, pageSlug } = getQuery(event)
  if (unit !== undefined && (typeof unit !== 'string' || !/^[a-zA-Z0-9_-]{1,255}$/.test(unit)))
    throw createError({ statusCode: 400 })
  if (
    property !== undefined &&
    (typeof property !== 'string' || !/^[a-z0-9-]{1,255}$/.test(property) || unit || page !== 'home')
  )
    throw createError({ statusCode: 400 })
  if (
    pageSlug !== undefined &&
    (typeof pageSlug !== 'string' ||
      pageSlug.length > 60 ||
      !/^[a-z0-9]+(?:-[a-z0-9]+)*$/.test(pageSlug) ||
      unit ||
      property ||
      page !== 'home')
  )
    throw createError({ statusCode: 404 })
  const site = await websiteData(event, {
    home: page === 'home',
    pageSlug: typeof pageSlug === 'string' ? pageSlug : undefined,
    property: typeof property === 'string' ? property : undefined,
    slug: typeof unit === 'string' ? unit : undefined,
  })
  if (site.home || site.closed || getQuery(event).page !== 'home') return site
  return { ...site, home: homeContent(site) }
})
