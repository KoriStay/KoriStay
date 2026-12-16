import type { PublishedSite } from '../../../../shared/types/site'
export function usePublishedSite() {
  const host = useRequestURL().host
  return useFetch<PublishedSite>('/api/site', {
    key: 'website-' + host,
    headers: import.meta.server ? { host } : undefined,
  })
}
