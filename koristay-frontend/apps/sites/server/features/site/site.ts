import type { WebsiteHome, WebsitePhoto } from '../../../shared/types/website'
import type { WebsiteGroups, PageFields } from '../../../../../layers/shared/website/content'
import { demoUnits, type DemoUnit } from '../../../../../layers/shared/demoUnits'
import type { H3Event } from 'h3'
import { villaTemplates, demoProfiles } from '../../../../../layers/shared/templates'

import type { SiteProfile, PublicUnit, PublishedSite } from '../../../shared/types/site'
const previews: Record<string, SiteProfile> = {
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
const inventory: Record<string, DemoUnit[]> = {
  'kori-canggu': [['ocean-pool-villa', 'Ocean Pool Villa', 'Ocean Pool Villa', 4, 2500000, 'pool']],
}

const originalTenants = { rimba: 'rumah-sawah', laras: 'taman-jogja', pesisir: 'teluk-raja-ampat' }
for (const template of villaTemplates) {
  const { domain, inventory: sample, ...site } = demoProfiles[template]
  const tenant = domain === template ? 'demo-' + template : originalTenants[sample]
  const prefix = domain ? domain + '.' : ''
  const profile = { ...site, tenant, template }
  previews[prefix + 'localhost'] = profile
  previews[prefix + 'demo.koristay.com'] = profile
  inventory[tenant] = demoUnits[sample]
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

interface Identity extends Pick<WebsiteGroups, 'brand' | 'legal' | 'contact' | 'seo'> {
  theme: PublishedSite['theme']
  template: PublishedSite['template']
  pages: PublishedSite['pages']
  unit_order: number[]
  preview: boolean
  media: Record<string, WebsitePhoto>
}
interface HomePage extends PageFields {
  sections: WebsiteHome['sections']
  media: WebsiteHome['media']
  properties: (WebsiteGroups['property_texts'] & {
    id: string
    name: string
    slug: string
    address: Record<string, string | null>
    coordinates?: { latitude: number; longitude: number }
    check_in_time: string | null
    check_out_time: string | null
  })[]
}
interface Options {
  property?: string
  pageSlug?: string
  home?: boolean
  slug?: string
  preview?: { tenant: string; token: string }
}
export async function websiteData(event: H3Event, options: Options = {}): Promise<PublishedSite> {
  const { tenant, name, location, photo, origin, demo, template } = options.preview
    ? {
        tenant: options.preview.tenant,
        name: 'Villa',
        location: '',
        photo: 'pool',
        origin: '',
        demo: false,
        template: 'rimba' as const,
      }
    : resolveWebsite(event)
  const base = { name, location, photo, origin, demo, template }
  if (demo && (options.property || options.pageSlug)) throw createError({ statusCode: 404 })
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
        propertyId: 'demo',
        amenities: ['Wi-Fi', 'AC'],
      })),
    }
  }

  const config = useRuntimeConfig(event)
  const headers = {
    'X-Tenant': tenant,
    'X-Forwarded-For': visitorAddress(event),
    Accept: 'application/json',
  }
  async function get<T>(path: string, preview = false, optional = false) {
    try {
      return await $fetch<T>(path, {
        baseURL: config.apiBase,
        headers:
          preview && options.preview
            ? { ...headers, 'X-Preview-Token': options.preview.token }
            : headers,
        timeout: 10000,
        retry: 0,
        redirect: 'error',
      })
    } catch (err) {
      const status = (err as { statusCode?: number }).statusCode
      if (optional && status === 404) return null
      throw createError({
        statusCode: status === 403 || status === 401 || status === 404 ? status : 502,
      })
    }
  }
  try {
    const identity = (await get<{ data: Identity }>('/public/site', true, !options.preview))?.data
    if (options.preview && !identity?.preview) throw createError({ statusCode: 401 })
    const site: PublishedSite = { ...base, units: [] }
    site.pages = identity?.pages?.filter((p) => p.slug && /^[a-z0-9]+(?:-[a-z0-9]+)*$/.test(p.slug))
    if (options.pageSlug && !site.pages?.some((p) => p.slug === options.pageSlug))
      throw createError({ statusCode: 404 })
    if (identity) {
      site.name = identity.brand.name || name
      site.brand = identity.brand
      site.theme = identity.theme
      site.legal = identity.legal
      site.logo = identity.media[identity.brand.logo || '']
      site.template = villaTemplates.includes(identity.template) ? identity.template : template
      site.seo = identity.seo
      if (options.home) {
        const page = (await get<{ data: HomePage }>(
          '/public/site/pages' + (options.pageSlug ? '/' + encodeURIComponent(options.pageSlug) : ''),
          true,
        ))!.data
        if (options.pageSlug) {
          if (page.slug !== options.pageSlug) throw createError({ statusCode: 404 })
          site.pageSlug = options.pageSlug
          site.pageTitle = page.title
        }
        const fallback = (key: 'id' | 'en') =>
          page.seo_title[key] ||
          (options.pageSlug
            ? (page.title[key] || page.title.id) + ' | ' + site.name
            : identity.seo.title[key])
        site.seo = {
          title: { id: fallback('id'), en: fallback('en') },
          description: {
            id: page.seo_description.id || identity.seo.description.id,
            en: page.seo_description.en || identity.seo.description.en,
          },
        }
        site.home = {
          sections: page.sections,
          media: page.media,
          contact: identity.contact,
          unit_order: identity.unit_order,
          properties: page.properties.map((p) => ({
            ...p,
            address: [p.address.street, p.address.city, p.address.province, p.address.postal_code]
              .filter(Boolean)
              .join(', '),
            checkIn: p.check_in_time,
            checkOut: p.check_out_time,
            coordinates: p.coordinates ?? undefined,
          })),
        }
        site.location = page.properties[0]?.address.city || location
      }
    }
    const units: PublicUnit[] = []
    if (options.slug) {
      const result = await get<{ data: PublicUnit }>(
        '/public/units/' + encodeURIComponent(options.slug),
        false,
        !identity,
      )
      if (result) units.push(result.data)
    }
    if (
      (!options.slug || !units.length) &&
      (!options.pageSlug ||
        site.home?.sections.some((s) => s.type === 'units' || s.type === 'amenities'))
    ) {
      for (let page = 1; ; page++) {
        const result = await get<{ data: PublicUnit[]; meta: { last_page: number } }>(
          '/public/units?page=' + page + '&per_page=100',
        )
        units.push(...result!.data)
        if (page >= result!.meta.last_page) break
      }
    }
    site.units = units.map((u) => ({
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
      photos: u.photos,
      propertyId: u.property_id ?? undefined,
    }))
    if (options.property) {
      if (!site.home || site.home.properties.length < 2) throw createError({ statusCode: 404 })
      const match = site.home.properties.find((p) => p.slug === options.property)
      if (!match) throw createError({ statusCode: 404 })
      const property = (await get<{ data: HomePage['properties'][number] }>(
        '/public/properties/' + encodeURIComponent(match.slug!),
      ))!.data
      if (property.id !== match.id) throw createError({ statusCode: 404 })
      site.propertySlug = property.slug
      site.location = property.address.city || match.address || location
      site.seo = {
        title: { id: property.name + ' | ' + site.name, en: property.name + ' | ' + site.name },
        description: property.about,
      }
      site.units = site.units.filter((u) => u.propertyId === match.id)
      site.home.properties = [
        { ...match, about: property.about, directions: property.directions, rules: property.rules },
      ]
      const photos = site.units.flatMap((u) => u.photos || [])
      photos.forEach((photo, i) => {
        site.home!.media['property' + i] = photo
      })
      site.home.sections = site.home.sections.filter(
        (s) =>
          !('property' in s.content && s.content.property && s.content.property !== match.id) &&
          !['text', 'gallery'].includes(s.type),
      )
      for (const row of site.home.sections) {
        if (row.type === 'hero') {
          row.content.title = { id: property.name, en: property.name }
          row.content.subtitle = property.about
          if (photos.length) row.content.photo = 'property0'
        }
      }
      if (photos.length > 1)
        site.home.sections.push({
          id: 'gallery',
          visible: true,
          type: 'gallery',
          content: {
            heading: { id: 'Galeri', en: 'Gallery' },
            layout: 'carousel',
            photos: photos.map((_, i) => 'property' + i),
          },
        })
    }
    return site
  } catch (error) {
    if (!options.preview && (error as { statusCode?: number }).statusCode === 403)
      return { ...base, closed: true, units: [] }
    throw error
  }
}
