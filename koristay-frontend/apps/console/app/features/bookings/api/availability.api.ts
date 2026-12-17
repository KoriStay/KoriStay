import type { ConsoleApi } from '~/shared/api/client'
import type { PaginatedResponse } from '~/shared/types/api'

export const blockReasons = {
  maintenance: 'Pemeliharaan',
  owner_use: 'Penggunaan pribadi',
  other: 'Lainnya',
}
type BlockReason = keyof typeof blockReasons

export interface BlockInput {
  start_date: string
  end_date: string
  reason: BlockReason
  note: string | null
}

export interface AvailabilityBlock extends BlockInput {
  id: string
  kind: 'block' | 'external'
  unit_id: number
  unit_name: string
  property_id: string
}

export function availabilityApi(api: ConsoleApi) {
  const path = 'erp/availability-blocks'
  return {
    list: (month: string, page: number, signal: AbortSignal, propertyId?: string, unitId?: number) =>
      api.request<PaginatedResponse<AvailabilityBlock>>(path, {
        query: {
          month,
          page,
          ...(propertyId && { property_id: propertyId }),
          ...(unitId && { unit_id: unitId }),
        },
        signal,
      }),
    create: (unitId: number, input: BlockInput, signal: AbortSignal) =>
      api.request(path, { method: 'POST', body: { ...input, unit_id: unitId }, signal }),
    update: (id: string, input: BlockInput, signal: AbortSignal) =>
      api.request(path + '/' + id, { method: 'PATCH', body: { ...input }, signal }),
    remove: (id: string, signal: AbortSignal) =>
      api.request(path + '/' + id, { method: 'DELETE', body: {}, signal }),
  }
}
