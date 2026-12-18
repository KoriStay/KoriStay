import type { Localized } from '../../../../../layers/shared/website/content'
import type { WebsiteSection } from '../../../../../layers/shared/website/registry'
import type { PublishedSite } from '../../../shared/types/site'
import type { WebsiteHome } from '../../../shared/types/website'

export function local(value: Localized, en: boolean) {
  return (en && value.en) || value.id || ''
}
export function language(value: Localized, en: boolean) {
  return en && !value.en ? 'id' : undefined
}

export function visibleSections(site: PublishedSite, home: WebsiteHome) {
  const rank = new Map(home.unit_order.map((id, i) => [id, i]))
  const sorted = [...site.units].sort(
    (a, b) => (rank.get(a.id) ?? rank.size) - (rank.get(b.id) ?? rank.size),
  )
  return home.sections
    .filter((section) => section.visible)
    .map((section) => {
      const content = section.content
      const property = 'property' in content ? content.property : null
      const units = property === null ? sorted : sorted.filter((unit) => unit.propertyId === property)
      const properties = home.properties.filter((p) => property === null || p.id === property)
      const amenities =
        section.type === 'amenities' ? [...new Set(units.flatMap((unit) => unit.amenities))] : []
      return { section, units, properties, amenities }
    })
    .filter(({ section, units, properties, amenities }) => {
      switch (section.type) {
        case 'units':
          return units.length > 0
        case 'amenities':
          return amenities.length > 0
        case 'location':
        case 'rules':
          return properties.length > 0
        case 'contact':
          return Object.values(home.contact).some(Boolean)
        case 'gallery':
          return section.content.photos.some((id) => home.media[id])
        case 'faq':
          return section.content.items.length > 0
        case 'hero':
        case 'text':
        case 'cta':
          return true
        default:
          return false
      }
    })
}

export function sectionAnchor(section: WebsiteSection) {
  return section.id === 'units' ? 'units' : 'section-' + section.id
}
