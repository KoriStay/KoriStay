import type { ConsoleApi } from '~/shared/api/client'
import type { CollectionQuery, PaginatedResponse } from '~/shared/types/api'
import type {
  CalendarBooking,
  Booking,
  BookingChanges,
  BookingInput,
  BookingTransition,
} from '../types/booking'
export function bookingsApi(api: ConsoleApi) {
  return {
    list: (query: CollectionQuery = {}, signal?: AbortSignal) =>
      api.request<PaginatedResponse<Booking>>('erp/bookings', { query, signal }),
    calendar: (month: string, page: number, signal: AbortSignal, propertyId?: string, unitId?: number) =>
      api.request<PaginatedResponse<CalendarBooking>>('erp/bookings', {
        query: {
          month,
          page,
          ...(propertyId && { property_id: propertyId }),
          ...(unitId && { unit_id: unitId }),
        },
        signal,
      }),
    get: (id: number, signal: AbortSignal) =>
      api.request<{ data: Booking }>('erp/bookings/' + id, { signal }),
    update: (id: number, body: BookingChanges, signal: AbortSignal) =>
      api.request<{ data: Booking }>('erp/bookings/' + id, {
        method: 'PATCH',
        body: { ...body },
        signal,
      }),
    create: (body: BookingInput, signal?: AbortSignal) =>
      api.request('erp/bookings', { method: 'POST', body: { ...body }, signal }),
    transition: (id: number, action: BookingTransition, signal?: AbortSignal) =>
      api.request('erp/bookings/' + id + '/' + action, { method: 'POST', body: {}, signal }),
  }
}
