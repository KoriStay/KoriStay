export interface PaymentSummary {
  paid: number
  refunded: number
  balance_due: number
  status: 'unpaid' | 'partial' | 'paid' | 'refunded'
}
export interface PaymentEntry {
  id: string
  kind: 'payment' | 'refund'
  method: 'cash' | 'bank_transfer' | 'gateway'
  amount: number
  currency_code: string
  paid_at: string | null
  note: string | null
  status: string
}
export const rejectionLabels = {
  funds_not_received: 'Dana belum diterima',
  amount_mismatch: 'Nominal tidak sesuai',
  unreadable: 'Bukti kurang jelas',
  other: 'Alasan lain',
}
export interface TransferProof {
  id: string
  status: 'submitted' | 'accepted' | 'rejected'
  mime: string
  submitted_at: string
  overdue: boolean
  reject_reason: keyof typeof rejectionLabels | null
  reject_message: string | null
}
export const paymentLabels: Record<PaymentSummary['status'], string> = {
  unpaid: 'Belum dibayar',
  partial: 'Dibayar sebagian',
  paid: 'Lunas',
  refunded: 'Dana dikembalikan',
}
