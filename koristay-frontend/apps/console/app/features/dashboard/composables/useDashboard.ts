import type { ComputedRef } from 'vue'
import type { WorkspaceSection } from '~/features/workspace/types/workspace'
import { useWorkspaceContext } from '~/features/workspace/context'
import { dashboardApi } from '../api/dashboard.api'
import type { Dashboard, OverviewBoard } from '../types/dashboard'
import { statusCode } from '~/shared/utils/errors'

export function useDashboard(choices: ComputedRef<WorkspaceSection[]>) {
  const context = useWorkspaceContext()
  const api = dashboardApi(context.api, !context.workspace)
  const dashboard = shallowRef<Dashboard>()
  const overview = ref<Record<string, OverviewBoard | null>>({})
  const loading = ref(true)
  const problems = ref(false)
  const metrics = computed(() =>
    choices.value.filter(
      (section) =>
        ['properties', 'bookings', 'staff', 'units', 'tenants'].includes(section.key) ||
        (!context.workspace && section.key === 'activity-logs'),
    ),
  )
  const boards = computed(() => {
    const main = metrics.value.filter((section) =>
      ['bookings', 'tenants', 'properties', 'activity-logs'].includes(section.key),
    )
    return main.length
      ? main.sort((a, b) => Number(b.key === 'bookings') - Number(a.key === 'bookings'))
      : metrics.value
  })
  let controller: AbortController | undefined
  let generation = 0
  async function refresh() {
    controller?.abort()
    controller = new AbortController()
    const signal = controller.signal
    const version = ++generation
    loading.value = true
    problems.value = false
    overview.value = {}
    dashboard.value = undefined
    function failure(error: unknown) {
      if (version !== generation) return
      if (statusCode(error) === 401) context.expired()
      problems.value = true
    }
    await Promise.all([
      ...(context.workspace && context.can('dashboard.view')
        ? [
            api
              .summary(signal)
              .then(({ data }) => {
                if (version === generation) dashboard.value = data
              })
              .catch(failure),
          ]
        : []),
      ...metrics.value.map(async (section) => {
        try {
          const value = await api.board(
            section.key,
            section.name,
            signal,
            context.access.value?.timezone,
          )
          if (version === generation) overview.value[section.key] = value
        } catch (error) {
          if (version === generation) overview.value[section.key] = null
          failure(error)
        }
      }),
    ])
    if (version === generation) loading.value = false
  }
  onMounted(refresh)
  onBeforeUnmount(() => {
    generation++
    controller?.abort()
  })
  function total(key: string) {
    if (key === 'units' && dashboard.value?.units) return dashboard.value.units.total
    if (key === 'properties' && dashboard.value?.properties) return dashboard.value.properties.total
    return overview.value[key]?.total
  }
  return { dashboard, overview, loading, problems, metrics, boards, total, refresh }
}
