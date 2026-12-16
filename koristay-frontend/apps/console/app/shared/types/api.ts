export interface ApiResponse<T> {
  data: T
}

export interface PaginationMeta {
  current_page: number
  last_page: number
  total: number
}

export interface PaginatedResponse<T> {
  data: T[]
  meta: PaginationMeta
}

export type CollectionQuery = Record<string, string | number>

export interface CollectionFilter {
  key: string
  label: string
  kind?: 'select' | 'date' | 'text'
  options?: { value: string; label: string }[]
  pattern?: string
  minKey?: string
}
