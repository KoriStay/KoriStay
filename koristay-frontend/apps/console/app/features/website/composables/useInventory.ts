import { useWorkspaceContext } from '~/features/workspace/context'
import { collectPages } from '~/shared/api/client'
import { statusCode } from '~/shared/utils/errors'
import { propertiesApi } from '~/features/properties/api/properties.api'
import { unitsApi } from '~/features/units/api/units.api'
import type { Property } from '~/features/properties/types/property'
import type { Unit } from '~/features/units/types/unit'

export function useInventory() {
  const context = useWorkspaceContext()
  const properties = shallowRef<Property[]>([])
  const units = shallowRef<Unit[]>([])
  const lifetime = new AbortController()
  const { signal } = lifetime
  const problem = ref(false)
  const loading = ref(false)
  async function load() {
    if (loading.value) return
    loading.value = true
    problem.value = false
    try {
      const [places, rooms] = await Promise.all([
        context.can('properties.view')
          ? collectPages((q) => propertiesApi(context.api).list(q, signal))
          : [],
        context.can('units.view') ? collectPages((q) => unitsApi(context.api).list(q, signal)) : [],
      ])
      if (signal.aborted) return
      properties.value = places
      units.value = rooms
    } catch (error) {
      if (signal.aborted) return
      if (statusCode(error) === 401) context.expired()
      problem.value = true
    } finally {
      loading.value = false
    }
  }
  onBeforeUnmount(() => lifetime.abort())
  return { properties, units, problem, loading, load }
}
