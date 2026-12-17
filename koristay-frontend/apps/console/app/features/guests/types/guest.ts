export interface Guest {
  email: string
  name: string
  phone: string | null
  bookings: number
  stays: number
  last_check_in: string | null
}
