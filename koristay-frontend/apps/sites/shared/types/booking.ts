export interface BankAccount {
  bank: string
  number: string
  holder: string
}

export interface GuestBooking {
  code: string
  status: string
  checkIn: string
  checkOut: string
  total: number
  currency: string
  expiresAt: string | null
  timezone: string
  /** Empty once a transfer no longer helps, or while the villa has not listed an account. */
  accounts: BankAccount[]
  proof: {
    status: 'submitted' | 'accepted' | 'rejected'
    reason: string | null
    message: string | null
  } | null
}
