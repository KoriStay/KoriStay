import type { WebsiteGroups, Localized, WebsiteTheme } from '../../../../layers/shared/website/content'
import type { WebsiteHome, WebsitePhoto } from './website'
import type { VillaTemplate } from '../../../../layers/shared/templates'
export interface SiteProfile {
  tenant: string
  name: string
  location: string
  photo: string
  primary?: string
  template?: VillaTemplate
}
export interface PublicUnit {
  id: number
  slug: string
  name: string
  description: string | null
  photos?: WebsitePhoto[]
  property_id?: string | null
  base_price: number
  min_nights?: number
  max_guests: number
  amenities: string[] | null
}
export interface SiteUnit {
  photos?: WebsitePhoto[]
  propertyId?: string
  id: number
  slug: string
  name: string
  en: string
  description: string | null
  amenities: string[]
  capacity: number
  price: number
  minNights: number
  image: string
}
export interface PublishedSite {
  theme?: WebsiteTheme | null
  brand?: WebsiteGroups['brand']
  logo?: WebsitePhoto
  legal?: WebsiteGroups['legal']
  seo?: { title: Localized; description: Localized }
  pages?: { slug: string; title: Localized }[]
  pageSlug?: string
  pageTitle?: Localized
  propertySlug?: string
  home?: WebsiteHome
  name: string
  location: string
  photo: string
  origin: string
  demo: boolean
  template: VillaTemplate
  // Laravel refuses guests while a workspace is inactive or its plan has ended.
  closed?: boolean
  units: SiteUnit[]
}
