import type { ConsoleApi } from '~/shared/api/client'
import type { PaginatedResponse } from '~/shared/types/api'
import type { Media } from '../types'

export function mediaApi(api: ConsoleApi, signal: AbortSignal) {
  return {
    media: (page: number, status?: string, property?: string | null) =>
      api.request<PaginatedResponse<Media>>('erp/media', {
        query: { page, ...(status ? { status } : {}), ...(property ? { property_id: property } : {}) },
        signal,
      }),
    upload: (body: FormData) => api.request('erp/media', { method: 'POST', body, signal }),
    update: (id: string, alt: string, en: string) =>
      api.request('erp/media/' + id, {
        method: 'PATCH',
        body: { alt_id: alt.trim(), alt_en: en.trim() || null },
        signal,
      }),
    remove: (id: string) => api.request('erp/media/' + id, { method: 'DELETE', body: {}, signal }),
    assign: (id: number, media: string[]) =>
      api.request('erp/units/' + id + '/photos', { method: 'PUT', body: { media }, signal }),
  }
}
