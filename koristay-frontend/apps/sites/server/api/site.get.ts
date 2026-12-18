import { homeContent } from '../features/site/home'

export default defineEventHandler(async (event) => {
  const { unit, page, property } = getQuery(event)
  if (unit !== undefined && (typeof unit !== 'string' || !/^[a-zA-Z0-9_-]{1,255}$/.test(unit)))
    throw createError({ statusCode: 400 })
  if (
    property !== undefined &&
    (typeof property !== 'string' || !/^[a-z0-9-]{1,255}$/.test(property) || unit || page !== 'home')
  )
    throw createError({ statusCode: 400 })
  const site = await websiteData(event, {
    home: page === 'home',
    property: typeof property === 'string' ? property : undefined,
    slug: typeof unit === 'string' ? unit : undefined,
  })
  if (site.home || site.closed || getQuery(event).page !== 'home') return site
  return { ...site, home: homeContent(site) }
})
