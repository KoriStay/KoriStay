import { homeContent } from '../features/site/home'

export default defineEventHandler(async (event) => {
  const site = await websiteData(event)
  if (site.closed || getQuery(event).page !== 'home') return site
  return { ...site, home: homeContent(site) }
})
