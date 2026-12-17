import type { H3Event } from 'h3'
import { villaTemplates, demoProfiles } from '../../../../../layers/shared/templates'

import type { SiteProfile, PublicUnit, PublishedSite } from '../../../shared/types/site'
const previews: Record<string, SiteProfile> = {
  localhost: { ...demoProfiles.rimba, tenant: 'rumah-sawah' },
  'demo.koristay.com': { ...demoProfiles.rimba, tenant: 'rumah-sawah' },
  'jogja.localhost': { ...demoProfiles.laras, tenant: 'taman-jogja', template: 'laras' },
  'jogja.demo.koristay.com': { ...demoProfiles.laras, tenant: 'taman-jogja', template: 'laras' },
  'rajaampat.localhost': { ...demoProfiles.pesisir, tenant: 'teluk-raja-ampat', template: 'pesisir' },
  'rajaampat.demo.koristay.com': {
    ...demoProfiles.pesisir,
    tenant: 'teluk-raja-ampat',
    template: 'pesisir',
  },
  'canggu.localhost': {
    tenant: 'kori-canggu',
    name: 'Villa Kori Canggu',
    location: 'Canggu, Bali',
    photo: 'pool',
  },
}
// A bookable villa for trying the guest flow with `composer dev`. A build leaves it out.
const localSites: Record<string, SiteProfile> = import.meta.dev
  ? { 'villa.localhost': previews['canggu.localhost']! }
  : {}
const inventory: Record<string, [string, string, string, number, number, string][]> = {
  'rumah-sawah': [
    ['villa-kolam', 'Villa Kolam Dua Kamar', 'Two-bedroom pool villa', 4, 2400000, 'terrace'],
    ['suite-taman', 'Suite Taman', 'Garden suite', 2, 1350000, 'suite'],
    ['villa-keluarga', 'Villa Keluarga Tiga Kamar', 'Three-bedroom family villa', 6, 3600000, 'pool'],
  ],
  'taman-jogja': [['suite-taman', 'Suite Taman', 'Garden suite', 2, 950000, 'suite']],
  'teluk-raja-ampat': [['villa-laut', 'Villa Tepi Laut', 'Ocean villa', 4, 2700000, 'ocean']],
  'kori-canggu': [['ocean-pool-villa', 'Ocean Pool Villa', 'Ocean Pool Villa', 4, 2500000, 'pool']],
}

export function resolveWebsite(event: H3Event) {
  const config = useRuntimeConfig(event)
  const host = getRequestHost(event, { xForwardedHost: false }).toLowerCase()
  if (!/^[a-z0-9.-]+(:\d{1,5})?$/.test(host)) throw createError({ statusCode: 404 })
  const domain = host.split(':')[0]!
  const demo = (import.meta.dev || String(config.demo) === 'true') && Object.hasOwn(previews, domain)
  const configured =
    typeof config.siteHosts === 'object' ? config.siteHosts : JSON.parse(config.siteHosts || '{}')
  const registry: Record<string, SiteProfile> = demo ? previews : { ...localSites, ...configured }
  const profile = Object.hasOwn(registry, domain) ? registry[domain] : undefined
  if (!profile || !/^[a-z0-9-]+$/.test(profile.tenant))
    throw createError({ statusCode: 404, statusMessage: 'Site not found' })
  if (
    profile.primary &&
    (!/^[a-z0-9.-]+$/.test(profile.primary) ||
      !Object.hasOwn(registry, profile.primary) ||
      registry[profile.primary]?.tenant !== profile.tenant ||
      registry[profile.primary]?.primary)
  ) {
    throw createError({ statusCode: 500, statusMessage: 'Invalid primary domain' })
  }
  // Only demos and the development server are opened over plain HTTP, on a port of their own.
  const local = (demo || import.meta.dev) && domain.endsWith('localhost')
  const address = profile.primary || domain
  const origin = local ? 'http://' + address + host.slice(domain.length) : 'https://' + address
  const template =
    profile.template && villaTemplates.includes(profile.template) ? profile.template : ('rimba' as const)
  return { ...profile, origin, demo, template }
}

export async function websiteData(event: H3Event): Promise<PublishedSite> {
  const { tenant, name, location, photo, origin, demo, template } = resolveWebsite(event)
  const base = { name, location, photo, origin, demo, template }
  if (demo) {
    return {
      ...base,
      units: inventory[tenant]!.map(([slug, label, en, capacity, price, image], i) => ({
        id: i + 1,
        slug,
        name: label,
        en,
        capacity,
        price,
        minNights: 1,
        image,
        description: null as string | null,
        amenities: [] as string[],
      })),
    }
  }
  const units: PublicUnit[] = []
  let page = 1
  while (true) {
    const result = await $fetch<{ data: PublicUnit[]; meta: { last_page: number } }>('/public/units', {
      baseURL: useRuntimeConfig(event).apiBase,
      headers: {
        'X-Tenant': tenant,
        'X-Forwarded-For': visitorAddress(event),
        Accept: 'application/json',
      },
      query: { page, per_page: 100 },
      timeout: 6000,
      retry: 0,
    }).catch((error) => {
      if (error.statusCode === 403) return null
      throw createError({ statusCode: 502, statusMessage: 'Inventory unavailable' })
    })
    if (!result) return { ...base, closed: true, units: [] }
    units.push(...result.data)
    if (page >= result.meta.last_page) break
    page++
  }
  return {
    ...base,
    units: units.map((u) => ({
      id: u.id,
      slug: u.slug,
      name: u.name,
      en: u.name,
      description: u.description,
      amenities: u.amenities || [],
      capacity: u.max_guests,
      price: u.base_price,
      minNights: u.min_nights ?? 1,
      image: photo,
    })),
  }
}
