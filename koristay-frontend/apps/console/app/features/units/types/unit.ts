export interface Unit {
  id: number
  name: string
  slug: string
  property_id: string | null
  description: string | null
  base_price: number
  max_guests: number
  amenities: string[] | null
  is_published: boolean
}
export interface UnitInput {
  name: string
  slug: string
  property_id?: string
  description: string
  base_price: number
  max_guests: number
  amenities: string[]
  is_published: boolean
}
