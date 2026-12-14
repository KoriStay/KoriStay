import type { H3Event } from 'h3'
import { villaTemplates, demoProfiles, type VillaTemplate } from '../../../../layers/shared/templates'

type Profile = {
  tenant: string
  name: string
  location: string
  photo: string
  primary?: string
  template?: VillaTemplate
}
type Unit = {
  id: number
  slug: string
  name: string
  description: string | null
  base_price: number
  max_guests: number
  amenities: string[] | null
}
const previews: Record<string, Profile> = {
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
  const registry: Record<string, Profile> = demo
    ? previews
    : typeof config.siteHosts === 'object'
      ? config.siteHosts
      : JSON.parse(config.siteHosts || '{}')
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
  const origin =
    demo && domain.endsWith('localhost') ? 'http://' + host : 'https://' + (profile.primary || domain)
  const template =
    profile.template && villaTemplates.includes(profile.template) ? profile.template : 'rimba'
  return { ...profile, origin, demo, template }
}

export async function websiteData(event: H3Event) {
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
        image,
        description: null as string | null,
        amenities: [] as string[],
      })),
    }
  }
  const units: Unit[] = []
  let page = 1
  while (true) {
    const result = await $fetch<{ data: Unit[]; meta: { last_page: number } }>('/public/units', {
      baseURL: useRuntimeConfig(event).apiBase,
      headers: { 'X-Tenant': tenant, Accept: 'application/json' },
      query: { page, per_page: 100 },
      timeout: 6000,
      retry: 0,
    }).catch(() => {
      throw createError({ statusCode: 502, statusMessage: 'Inventory unavailable' })
    })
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
      image: photo,
    })),
  }
}
