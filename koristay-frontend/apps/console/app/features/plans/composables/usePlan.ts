import { useWorkspaceContext } from '~/features/workspace/context'
import { planLabels, planResources } from '../utils/plan'
import type { PlanResource } from '../types/plan'

// These checks only explain a closed button. Laravel decides on every request.
export function usePlan() {
  const context = useWorkspaceContext()
  const plan = computed(() => context.access.value?.plan)
  const contact = computed(() => (context.full() ? 'admin KoriStay' : 'pemilik workspace'))

  function obstacle(resource: PlanResource | 'bookings'): string | undefined {
    if (!plan.value) return undefined
    if (plan.value.ended) return 'Paket workspace berakhir.'
    if (resource === 'bookings') return undefined
    const limit = plan.value.limits[resource]
    const used = plan.value.usage[resource]
    if (limit === null || used === null || used < limit) return undefined
    const { label } = planResources.find(({ key }) => key === resource)!
    return `Batas ${limit} ${label} di paket ${planLabels[plan.value.name]} sudah tercapai.`
  }
  return { plan, contact, obstacle }
}
