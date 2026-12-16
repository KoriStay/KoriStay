import type { ConsoleApi } from '~/shared/api/client'
import type { ApiResponse, CollectionQuery, PaginatedResponse } from '~/shared/types/api'
import type {
  Staff,
  StaffInvitation,
  WorkspaceRole,
  StaffPropertyAccess,
  RoleInput,
  InvitationInput,
} from '../types/team'
export function teamApi(api: ConsoleApi) {
  return {
    staff: (query: CollectionQuery = {}, signal?: AbortSignal) =>
      api.request<PaginatedResponse<Staff>>('erp/staff', { query, signal }),
    invitations: (query: CollectionQuery = {}, signal?: AbortSignal) =>
      api.request<PaginatedResponse<StaffInvitation>>('erp/staff/invitations', { query, signal }),
    roles: (query: CollectionQuery = {}, signal?: AbortSignal) =>
      api.request<PaginatedResponse<WorkspaceRole>>('erp/roles', { query, signal }),
    permissions: (signal?: AbortSignal) =>
      api.request<ApiResponse<string[]>>('erp/permissions', { signal }),
    staffProperties: (id: string, signal?: AbortSignal) =>
      api.request<ApiResponse<StaffPropertyAccess>>('erp/staff/' + id + '/properties', { signal }),
    assignProperties: (id: string, body: StaffPropertyAccess, signal?: AbortSignal) =>
      api.request('erp/staff/' + id + '/properties', { method: 'PUT', body: { ...body }, signal }),
    assignRoles: (id: string, role_ids: string[], signal?: AbortSignal) =>
      api.request('erp/staff/' + id + '/roles', { method: 'PUT', body: { role_ids }, signal }),
    removeStaff: (id: string, signal?: AbortSignal) =>
      api.request('erp/staff/' + id, { method: 'DELETE', body: {}, signal }),
    invite: (body: InvitationInput, signal?: AbortSignal) =>
      api.request('erp/staff/invitations', { method: 'POST', body: { ...body }, signal }),
    resend: (id: string, signal?: AbortSignal) =>
      api.request('erp/staff/invitations/' + id + '/resend', { method: 'POST', body: {}, signal }),
    revoke: (id: string, signal?: AbortSignal) =>
      api.request('erp/staff/invitations/' + id, { method: 'DELETE', body: {}, signal }),
    saveRole: (body: RoleInput, id?: string, signal?: AbortSignal) =>
      api.request('erp/roles' + (id ? '/' + id : ''), {
        method: id ? 'PATCH' : 'POST',
        body: { ...body },
        signal,
      }),
    removeRole: (id: string, signal?: AbortSignal) =>
      api.request('erp/roles/' + id, { method: 'DELETE', body: {}, signal }),
  }
}
