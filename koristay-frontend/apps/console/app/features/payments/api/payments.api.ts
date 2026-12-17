import type { ConsoleApi } from '~/shared/api/client'
import type { PaymentEntry, PaymentSummary, TransferProof } from '../types/payment'

export function paymentsApi(api: ConsoleApi, bookingId: number) {
  const booking = 'erp/bookings/' + bookingId
  return {
    ledger: (signal: AbortSignal) =>
      api.request<{
        data: PaymentEntry[]
        summary: PaymentSummary & { total_price: number; currency_code: string }
      }>(booking + '/payments', { signal }),
    proofs: (signal: AbortSignal) =>
      api.request<{ data: TransferProof[] }>(booking + '/transfer-proofs', { signal }),
    record: (type: 'payments' | 'refunds', body: Record<string, unknown>, signal: AbortSignal) =>
      api.request(booking + '/' + type, { method: 'POST', body, signal }),
    review: (
      id: string,
      action: 'accept' | 'reject',
      body: Record<string, unknown>,
      signal: AbortSignal,
    ) => api.request('erp/transfer-proofs/' + id + '/' + action, { method: 'POST', body, signal }),
    file: (id: string, signal: AbortSignal) =>
      api.request<Blob>('erp/transfer-proofs/' + id + '/file', { signal }),
  }
}
