import { useWorkspaceContext } from '~/features/workspace/context'
import { propertiesApi } from '~/features/properties/api/properties.api'
import { unitsApi } from '~/features/units/api/units.api'
import type { Unit } from '~/features/units/types/unit'
import type { SelectOption } from '~/shared/types/select'
import { collectPages } from '~/shared/api/client'
import { statusCode } from '~/shared/utils/errors'

export function useCalendarFilters() {
  const context = useWorkspaceContext()
  const propertyId = ref<string>()
  const unitId = ref<number>()
  const units = shallowRef<Pick<Unit, 'id' | 'property_id' | 'name'>[]>([])
  const properties = shallowRef<SelectOption[]>([])
  const pending = ref(false)
  const error = ref(false)
  const choices = computed(() =>
    units.value.filter((unit) => !propertyId.value || unit.property_id === propertyId.value),
  )
  const visibleUnits = computed(() =>
    choices.value.filter((unit) => !unitId.value || unit.id === unitId.value),
  )
  watch(
    propertyId,
    () => {
      unitId.value = undefined
    },
    { flush: 'sync' },
  )
  let request: AbortController | undefined
  async function reload() {
    request?.abort()
    request = new AbortController()
    const { signal } = request
    pending.value = true
    error.value = false
    try {
      const [locations, inventory] = await Promise.all([
        context.can('properties.view')
          ? collectPages((query) => propertiesApi(context.api).list(query, signal))
          : [],
        context.can('units.view')
          ? collectPages((query) => unitsApi(context.api).list(query, signal))
          : [],
      ])
      if (signal.aborted) return
      properties.value = locations.map(({ id, name }) => ({ value: id, label: name }))
      units.value = inventory.map(({ id, property_id, name }) => ({ id, property_id, name }))
      if (!properties.value.some((option) => option.value === propertyId.value))
        propertyId.value = undefined
      if (!choices.value.some((unit) => unit.id === unitId.value)) unitId.value = undefined
    } catch (cause) {
      if (signal.aborted) return
      if (statusCode(cause) === 401) context.expired()
      error.value = true
      units.value = []
      properties.value = []
      propertyId.value = undefined
      unitId.value = undefined
    } finally {
      if (!signal.aborted) pending.value = false
    }
  }
  onMounted(reload)
  onBeforeUnmount(() => request?.abort())
  return { propertyId, unitId, properties, choices, visibleUnits, pending, error, reload }
}
