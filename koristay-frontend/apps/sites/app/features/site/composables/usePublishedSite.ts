import type { PublishedSite } from '../../../../shared/types/site'
export function usePublishedSite(home = false) {
  const host = useRequestURL().host
  return useFetch<PublishedSite>('/api/site', {
    key: 'website-' + host + (home ? '-home' : '-detail'),
    query: home ? { page: 'home' } : undefined,
    headers: import.meta.server ? { host } : undefined,
  })
}
