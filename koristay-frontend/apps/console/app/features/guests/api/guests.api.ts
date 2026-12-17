import type { ConsoleApi } from '~/shared/api/client'
import type { CollectionQuery, PaginatedResponse } from '~/shared/types/api'
import type { Guest } from '../types/guest'

export function guestsApi(api: ConsoleApi) {
  return {
    list: (query: CollectionQuery, signal: AbortSignal) =>
      api.request<PaginatedResponse<Guest>>('erp/guests', { query, signal }),
  }
}
