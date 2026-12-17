export type BookingStatus = 'pending' | 'confirmed' | 'checked_in' | 'completed' | 'cancelled'
export type BookingLocale = 'id' | 'en'
export type BookingTransition = 'confirm' | 'check-in' | 'complete' | 'cancel'
export interface Booking {
  id: number
  unit_id: number
  unit_name: string
  property_id: string | null
  booking_code: string
  status: BookingStatus
  source: string
  check_in: string
  check_out: string
  guests: number
  guest_name: string
  guest_email: string
  guest_phone: string | null
  locale: BookingLocale
  total_price: number
}
export type CalendarBooking = Pick<
  Booking,
  | 'id'
  | 'unit_id'
  | 'unit_name'
  | 'booking_code'
  | 'guest_name'
  | 'guests'
  | 'status'
  | 'check_in'
  | 'check_out'
>

export interface BookingInput {
  unit_id: number
  guests: number
  check_in: string
  check_out: string
  guest_name: string
  guest_email: string
  guest_phone: string
  locale: BookingLocale
}

export interface BookingPreset {
  date: string
  propertyId?: string
  unitId?: number
}
