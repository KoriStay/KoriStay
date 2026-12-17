export interface BookingForm {
  check_in: string
  check_out: string
  guest_email: string
  guest_name: string
  guest_phone: string
  guests: number
}
export interface BookingReceipt {
  code: string
  total: number
}
export interface StayQuote {
  total: number
  currency: string
  nights: number
  minNights: number
  allowed: boolean
}
