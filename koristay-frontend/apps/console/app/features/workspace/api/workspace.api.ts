import type { ConsoleApi } from '~/shared/api/client'
import type { ApiResponse } from '~/shared/types/api'
import type { WorkspaceAccess } from '../types/workspace'
export function workspaceApi(api: ConsoleApi) {
  return {
    access: (signal: AbortSignal) =>
      api.request<ApiResponse<WorkspaceAccess>>('erp/workspace', { signal }),
  }
}
