import type { Localized, WebsiteGroups } from '../../../../layers/shared/website/content'
import type { WebsiteSection } from '../../../../layers/shared/website/registry'

export interface WebsitePhoto {
  alt: Localized
  width: number
  height: number
  variants: { width: number; url: string }[]
}
type PropertyTexts = WebsiteGroups['property_texts']
export interface WebsiteProperty extends PropertyTexts {
  id: string
  name: string
  slug?: string
  address: string
  checkIn: string | null
  checkOut: string | null
  coordinates?: { latitude: number; longitude: number }
}
export interface WebsiteHome {
  sections: WebsiteSection[]
  media: Record<string, WebsitePhoto>
  properties: WebsiteProperty[]
  contact: WebsiteGroups['contact']
  unit_order: number[]
}
