import type { PublishedSite } from '../../../../shared/types/site'
export function usePublishedSite(home = false, unit?: string, property?: string, pageSlug?: string) {
  const host = useRequestURL().host
  return useFetch<PublishedSite>('/api/site', {
    key: JSON.stringify(['website', host, home, property, unit, pageSlug]),
    query: home ? { page: 'home', property, pageSlug } : unit ? { unit } : undefined,
    headers: import.meta.server ? { host } : undefined,
  })
}
