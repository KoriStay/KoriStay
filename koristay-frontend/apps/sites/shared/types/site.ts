import type { WebsiteHome } from './website'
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
  base_price: number
  min_nights?: number
  max_guests: number
  amenities: string[] | null
}
export interface SiteUnit {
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
