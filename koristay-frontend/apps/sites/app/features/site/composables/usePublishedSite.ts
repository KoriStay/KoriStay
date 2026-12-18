import type { PublishedSite } from '../../../../shared/types/site'
export function usePublishedSite(home = false, unit?: string, property?: string) {
  const host = useRequestURL().host
  return useFetch<PublishedSite>('/api/site', {
    key: 'website-' + host + (home ? '-home' + (property || '') : '-detail' + (unit || '')),
    query: home ? { page: 'home', property } : unit ? { unit } : undefined,
    headers: import.meta.server ? { host } : undefined,
  })
}
