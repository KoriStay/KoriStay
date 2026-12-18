import type { ConsoleApi } from '~/shared/api/client'
import type { ApiResponse, PaginatedResponse } from '~/shared/types/api'
import type { Action, Draft, Media, Version, Website } from '../types'

export function websiteApi(api: ConsoleApi, signal: AbortSignal) {
  const base = 'erp/website'
  const send = (path: string, method: 'POST' | 'PATCH' | 'DELETE', body: Record<string, unknown>) =>
    api.request<ApiResponse<Website>>(base + path, { method, body, signal })
  return {
    preview: () =>
      api.request<ApiResponse<{ token: string; expires_at: string }>>(base + '/preview', {
        method: 'POST',
        body: {},
        signal,
      }),
    read: () => api.request<ApiResponse<Website>>(base, { signal }),
    save: (revision: number, content: Draft) => send('/draft', 'PATCH', { revision, content }),
    apply: (action: Action, revision: number, id?: string) =>
      action === 'discard'
        ? send('/draft', 'DELETE', { revision })
        : send(action === 'publish' ? '/publish' : '/versions/' + id + '/restore', 'POST', { revision }),
    versions: (page: number) =>
      api.request<PaginatedResponse<Version>>(base + '/versions', { query: { page }, signal }),
    media: (page: number) =>
      api.request<PaginatedResponse<Media>>('erp/media', { query: { page }, signal }),
    upload: (body: FormData) =>
      api.request<ApiResponse<Media>>('erp/media', { method: 'POST', body, signal }),
  }
}
