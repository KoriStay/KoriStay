import type { CollectionQuery, PaginatedResponse } from '../types/api'

export function createConsoleApi(workspace: string) {
  return {
    request<T>(
      path: string,
      options: {
        method?: 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE'
        body?: Record<string, unknown> | FormData
        query?: CollectionQuery
        signal?: AbortSignal
      } = {},
    ) {
      return $fetch<T>('/api/' + path, {
        ...options,
        headers: workspace ? { 'X-Tenant': workspace } : {},
        retry: 0,
      })
    },
  }
}

export type ConsoleApi = ReturnType<typeof createConsoleApi>

export async function collectPages<T>(
  list: (query: CollectionQuery) => Promise<PaginatedResponse<T>>,
): Promise<T[]> {
  const rows: T[] = []
  for (let page = 1; ; page++) {
    const result = await list({ page })
    rows.push(...result.data)
    if (page >= result.meta.last_page) return rows
  }
}
