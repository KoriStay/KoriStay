import type { ConsoleApi } from '~/shared/api/client'
import type { ApiResponse } from '~/shared/types/api'
import type { Dashboard, OverviewBoard } from '../types/dashboard'
import { propertiesApi } from '~/features/properties/api/properties.api'
import { unitsApi } from '~/features/units/api/units.api'
import { workspaceDate } from '~/features/bookings/utils/calendar'
import { bookingsApi } from '~/features/bookings/api/bookings.api'
import { teamApi } from '~/features/team/api/team.api'
import { tenantsApi } from '~/features/platform/api/tenants.api'
import { activityApi } from '~/features/activity/api/activity.api'
import { activityLabel } from '~/features/activity/utils/labels'
import { formatDate } from '~/shared/utils/format'
export function dashboardApi(api: ConsoleApi, platform: boolean) {
  return {
    summary: (signal: AbortSignal) => api.request<ApiResponse<Dashboard>>('erp/dashboard', { signal }),
    async board(
      key: string,
      name: string,
      signal: AbortSignal,
      timezone?: string,
    ): Promise<OverviewBoard> {
      switch (key) {
        case 'properties': {
          const result = await propertiesApi(api).list({ page: 1 }, signal)
          return {
            key,
            name,
            total: result.meta.total,
            entries: result.data.map((row) => ({
              id: row.id,
              title: row.name,
              subtitle: row.city || row.code || row.slug,
              status: row.status,
            })),
          }
        }
        case 'units': {
          const result = await unitsApi(api).list({ page: 1 }, signal)
          return {
            key,
            name,
            total: result.meta.total,
            entries: result.data.map((row) => ({ id: row.id, title: row.name, subtitle: row.slug })),
          }
        }
        case 'bookings': {
          const bookings = bookingsApi(api)
          const [result, arrivals] = await Promise.all([
            bookings.list({ page: 1 }, signal),
            bookings.list(
              {
                check_in_from: workspaceDate(timezone || 'Asia/Makassar'),
                status: 'pending,confirmed',
                sort: 'check_in',
              },
              signal,
            ),
          ])
          return {
            key,
            name,
            total: result.meta.total,
            entries: arrivals.data.map((row) => ({
              id: row.id,
              title: row.guest_name,
              subtitle:
                formatDate(row.check_in) + ' – ' + formatDate(row.check_out) + ' · ' + row.booking_code,
              status: row.status,
              guest: true,
            })),
          }
        }
        case 'staff': {
          const result = await teamApi(api).staff({ page: 1 }, signal)
          return {
            key,
            name,
            total: result.meta.total,
            entries: result.data.map((row) => ({
              id: row.id,
              title: row.user.name,
              subtitle: row.user.email,
              status: row.status,
            })),
          }
        }
        case 'tenants': {
          const result = await tenantsApi(api).list({ page: 1 }, signal)
          return {
            key,
            name,
            total: result.meta.total,
            entries: result.data.map((row) => ({
              id: row.id,
              title: row.name,
              subtitle: row.slug,
              status: row.status,
            })),
          }
        }
        case 'activity-logs': {
          const result = await activityApi(api, platform).list({ page: 1 }, signal)
          return {
            key,
            name,
            total: result.meta.total,
            entries: result.data.map((row) => ({
              id: row.id,
              title: activityLabel(row.event),
              subtitle: row.actor?.name || '',
            })),
          }
        }
        default:
          throw new Error('Unsupported overview resource')
      }
    },
  }
}
