import type { ConsoleApi } from '~/shared/api/client'
import type { CollectionQuery, PaginatedResponse } from '~/shared/types/api'
import type { Property, PropertyInput } from '../types/property'
export function propertiesApi(api: ConsoleApi) {
  return {
    list: (query: CollectionQuery = {}, signal?: AbortSignal) =>
      api.request<PaginatedResponse<Property>>('erp/properties', { query, signal }),
    create: (body: PropertyInput, signal?: AbortSignal) =>
      api.request('erp/properties', { method: 'POST', body: { ...body }, signal }),
    update: (id: string, body: PropertyInput, signal?: AbortSignal) =>
      api.request('erp/properties/' + id, { method: 'PATCH', body: { ...body }, signal }),
    remove: (id: string, signal?: AbortSignal) =>
      api.request('erp/properties/' + id, { method: 'DELETE', body: {}, signal }),
  }
}
