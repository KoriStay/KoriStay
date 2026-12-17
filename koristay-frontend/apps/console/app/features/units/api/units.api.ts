import type { ConsoleApi } from '~/shared/api/client'
import type { CollectionQuery, PaginatedResponse } from '~/shared/types/api'
import type { RateKind, StayQuote, Unit, UnitInput, UnitRate, UnitRateInput } from '../types/unit'
export function unitsApi(api: ConsoleApi) {
  return {
    list: (query: CollectionQuery = {}, signal?: AbortSignal) =>
      api.request<PaginatedResponse<Unit>>('erp/units', { query, signal }),
    create: (body: UnitInput, signal?: AbortSignal) =>
      api.request('erp/units', { method: 'POST', body: { ...body }, signal }),
    update: (id: number, body: UnitInput, signal?: AbortSignal) =>
      api.request('erp/units/' + id, { method: 'PATCH', body: { ...body }, signal }),
    remove: (id: number, signal?: AbortSignal) =>
      api.request('erp/units/' + id, { method: 'DELETE', body: {}, signal }),
    assign: (id: number, property_id: string, signal?: AbortSignal) =>
      api.request('erp/units/' + id + '/property', { method: 'PUT', body: { property_id }, signal }),
    rates: (id: number, signal: AbortSignal) =>
      api.request<{ data: UnitRate[] }>('erp/units/' + id + '/rates', { signal }),
    addRate: (id: number, kind: RateKind, body: UnitRateInput, signal: AbortSignal) =>
      api.request('erp/units/' + id + '/rates', { method: 'POST', body: { ...body, kind }, signal }),
    updateRate: (id: string, body: UnitRateInput, signal: AbortSignal) =>
      api.request('erp/unit-rates/' + id, { method: 'PATCH', body: { ...body }, signal }),
    removeRate: (id: string, signal: AbortSignal) =>
      api.request('erp/unit-rates/' + id, { method: 'DELETE', body: {}, signal }),
    quote: (id: number, check_in: string, check_out: string, signal: AbortSignal) =>
      api.request<{ data: StayQuote }>('erp/units/' + id + '/quote', {
        query: { check_in, check_out },
        signal,
      }),
  }
}
