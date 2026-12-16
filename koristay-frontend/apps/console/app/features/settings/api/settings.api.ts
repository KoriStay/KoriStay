import type { ConsoleApi } from '~/shared/api/client'
import type { ApiResponse } from '~/shared/types/api'
import type { SettingsInput, WorkspaceProfile } from '../types/settings'

export function settingsApi(api: ConsoleApi) {
  const path = 'erp/settings'
  return {
    read: (signal: AbortSignal) => api.request<ApiResponse<WorkspaceProfile>>(path, { signal }),
    update: (body: SettingsInput, signal: AbortSignal) =>
      api.request<ApiResponse<WorkspaceProfile>>(path, { method: 'PATCH', body: { ...body }, signal }),
  }
}
