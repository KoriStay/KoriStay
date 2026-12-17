import { useWorkspaceContext } from '~/features/workspace/context'
import { statusCode } from '~/shared/utils/errors'
import { availabilityApi, type AvailabilityBlock } from '../api/availability.api'
import { collectPages } from '~/shared/api/client'
import { bookingsApi } from '../api/bookings.api'
import { isoDate, monthStart, workspaceDate } from '../utils/calendar'
import type { CalendarBooking } from '../types/booking'
import type { Ref } from 'vue'

export function useBookingCalendar(
  propertyId: Ref<string | undefined>,
  unitId: Ref<number | undefined>,
) {
  const context = useWorkspaceContext()
  const api = bookingsApi(context.api)
  const availability = availabilityApi(context.api)
  const blocks = shallowRef<AvailabilityBlock[]>([])
  const timezone = context.access.value!.timezone
  const today = ref(workspaceDate(timezone))
  const selected = ref(today.value)
  const month = computed(() => selected.value.slice(0, 7))
  const rows = shallowRef<CalendarBooking[]>([])
  const loading = ref(false)
  const failed = ref(false)
  const more = ref(false)
  let page = 1
  let controller: AbortController | undefined

  async function refresh(append = false) {
    controller?.abort()
    controller = new AbortController()
    const { signal } = controller
    today.value = workspaceDate(timezone)
    if (!append) {
      page = 1
      rows.value = []
      blocks.value = []
    }
    loading.value = true
    failed.value = false
    more.value = false
    try {
      if (!append) {
        const [calendarMonth, property, unit] = [month.value, propertyId.value, unitId.value] as const
        const ranges = await collectPages(({ page }) =>
          availability.list(calendarMonth, Number(page), signal, property, unit),
        )
        if (signal.aborted) return
        blocks.value = ranges
      }
      // Bound requests per interaction. A busier month continues with the load more button.
      const records = new Map(rows.value.map((row) => [row.id, row]))
      for (let i = 0; i < 5; i++) {
        const result = await api.calendar(month.value, page, signal, propertyId.value, unitId.value)
        if (signal.aborted) return
        for (const row of result.data) records.set(row.id, row)
        more.value = page < result.meta.last_page
        if (!more.value) break
        page++
      }
      rows.value = [...records.values()]
    } catch (error) {
      if (signal.aborted) return
      failed.value = true
      if (statusCode(error) === 401) context.expired()
    } finally {
      if (!signal.aborted) loading.value = false
    }
  }

  const days = computed(() => {
    const first = new Date(monthStart(selected.value))
    const offset = (first.getUTCDay() + 6) % 7
    const end = monthStart(selected.value, 1)
    const dates = []
    for (let date = isoDate(first); date < end; date = isoDate(first)) {
      const stays = rows.value.filter((row) => row.check_in <= date && row.check_out >= date)
      dates.push({
        date,
        number: first.getUTCDate(),
        stays,
        blocks: blocks.value.filter((row) => row.start_date <= date && row.end_date > date),
        arrivals: stays.filter((row) => row.check_in === date).length,
        departures: stays.filter((row) => row.check_out === date).length,
        continuing: stays.filter((row) => row.check_in < date && row.check_out > date).length,
        column: dates.length ? undefined : offset + 1,
      })
      first.setUTCDate(first.getUTCDate() + 1)
    }
    return dates
  })
  const agenda = computed(() => days.value.find((day) => day.date === selected.value)?.stays || [])
  function goToday() {
    selected.value = today.value = workspaceDate(timezone)
  }
  watch([month, propertyId, unitId], () => refresh(), { immediate: true })
  onBeforeUnmount(() => controller?.abort())
  return { timezone, today, selected, days, agenda, loading, failed, more, refresh, goToday }
}
