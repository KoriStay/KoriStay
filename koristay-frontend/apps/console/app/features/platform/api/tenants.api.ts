import type { ConsoleApi } from '~/shared/api/client'
import type { CollectionQuery, PaginatedResponse } from '~/shared/types/api'
import type { PlanInput } from '~/features/plans/types/plan'
import type { Tenant, TenantInput, TenantAction } from '../types/tenant'
export function tenantsApi(api: ConsoleApi) {
  return {
    list: (query: CollectionQuery = {}, signal?: AbortSignal) =>
      api.request<PaginatedResponse<Tenant>>('admin/tenants', { query, signal }),
    subdomain: (id: string, subdomain: string, signal: AbortSignal) =>
      api.request('admin/tenants/' + id + '/website/subdomain', {
        method: 'PUT',
        body: { subdomain },
        signal,
      }),
    save: (body: TenantInput, id?: string, signal?: AbortSignal) =>
      api.request('admin/tenants' + (id ? '/' + id : ''), {
        method: id ? 'PATCH' : 'POST',
        body: { ...body },
        signal,
      }),
    action: (
      id: string,
      action: TenantAction,
      body: Record<string, unknown> = {},
      signal?: AbortSignal,
    ) =>
      api.request('admin/tenants/' + id + (action === 'archive' ? '' : '/' + action), {
        method: action === 'archive' ? 'DELETE' : 'POST',
        body,
        signal,
      }),
    plan: (id: string, body: PlanInput, signal?: AbortSignal) =>
      api.request('admin/tenants/' + id + '/plan', { method: 'PUT', body: { ...body }, signal }),
    invitation: (id: string, invitation: string, resend: boolean, signal?: AbortSignal) =>
      api.request(
        'admin/tenants/' + id + '/owner-invitations/' + invitation + (resend ? '/resend' : ''),
        { method: resend ? 'POST' : 'DELETE', body: {}, signal },
      ),
  }
}
