export interface BookingForm {
  check_in: string
  check_out: string
  guest_email: string
  guest_name: string
  guests: number
}
export interface BookingReceipt {
  code: string
  total: number
}
