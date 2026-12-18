import type { Media } from '~/features/media/types'
export interface Unit {
  photos?: Media[]
  id: number
  name: string
  slug: string
  property_id: string | null
  description: string | null
  base_price: number
  weekend_price: number | null
  min_nights: number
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
  weekend_price: number | null
  min_nights: number
  max_guests: number
  amenities: string[]
  is_published: boolean
}
export type RateKind = 'season' | 'special'
export interface UnitRateInput {
  name: string
  start_date: string
  end_date: string
  price: number
  weekend_price: number | null
  min_nights: number | null
}
export interface UnitRate extends UnitRateInput {
  id: string
  unit_id: number
  kind: RateKind
}
export interface StayNight {
  date: string
  price: number
}
export interface StayQuote {
  unit_id: number
  check_in: string
  check_out: string
  currency_code: string
  nights: StayNight[]
  total_price: number
  min_nights: number
  meets_min_nights: boolean
}
