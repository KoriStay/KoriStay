import type { ConsoleApi } from '~/shared/api/client'
import type { CollectionQuery, PaginatedResponse } from '~/shared/types/api'
import type { Unit, UnitInput } from '../types/unit'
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
  }
}
