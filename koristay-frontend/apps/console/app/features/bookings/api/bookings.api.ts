import type { ConsoleApi } from '~/shared/api/client'
import type { CollectionQuery, PaginatedResponse } from '~/shared/types/api'
import type { Booking, BookingInput, BookingTransition } from '../types/booking'
export function bookingsApi(api: ConsoleApi) {
  return {
    list: (query: CollectionQuery = {}, signal?: AbortSignal) =>
      api.request<PaginatedResponse<Booking>>('erp/bookings', { query, signal }),
    create: (body: BookingInput, signal?: AbortSignal) =>
      api.request('erp/bookings', { method: 'POST', body: { ...body }, signal }),
    transition: (id: number, action: BookingTransition, signal?: AbortSignal) =>
      api.request('erp/bookings/' + id + '/' + action, { method: 'POST', body: {}, signal }),
  }
}
