export type PropertyStatus = 'draft' | 'active' | 'inactive'
export type PropertyType = 'villa' | 'hotel' | 'resort' | 'apartment' | 'guest_house' | 'other'
export interface Property {
  id: string
  name: string
  slug: string
  code: string
  type: PropertyType
  status: PropertyStatus
  timezone: string
  city: string | null
  province: string | null
  address: string | null
  postal_code: string | null
  email: string | null
  phone: string | null
  description: string | null
  check_in_time: string | null
  check_out_time: string | null
}
export interface PropertyInput {
  name: string
  slug: string
  code: string
  type: PropertyType
  status: PropertyStatus
  timezone: string
  country_code: string
  city: string
  province: string
  address: string
  postal_code: string
  email: string
  phone: string
  description: string
  check_in_time: string
  check_out_time: string
}
