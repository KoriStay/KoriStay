import type { ConsoleApi } from '~/shared/api/client'
import type { CollectionQuery, PaginatedResponse } from '~/shared/types/api'
import type { ActivityLog } from '../types/activity'
export function activityApi(api: ConsoleApi, platform: boolean) {
  return {
    list: (query: CollectionQuery = {}, signal?: AbortSignal) =>
      api.request<PaginatedResponse<ActivityLog>>((platform ? 'admin' : 'erp') + '/activity-logs', {
        query,
        signal,
      }),
  }
}
