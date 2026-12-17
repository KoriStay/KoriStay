<script setup lang="ts">
import { day } from '~/shared/utils/format'
import type { AvailabilityBlock } from '../api/availability.api'
import type { CalendarBooking } from '../types/booking'

interface ScheduleDay {
  date: string
  number: number
  stays: CalendarBooking[]
  blocks: AvailabilityBlock[]
}
const props = defineProps<{
  units: { id: number; name: string }[]
  days: ScheduleDay[]
  selected: string
}>()
defineEmits<{ select: [date: string, id: number] }>()
const scrollArea = ref<HTMLElement>()
const nights = computed(() =>
  props.days.map(({ date, number, stays, blocks }) => ({
    date,
    number,
    blocked: new Set(blocks.map((block) => block.unit_id)),
    occupied: new Set(
      stays
        .filter((row) => row.status !== 'completed' && row.check_out > date)
        .map((row) => row.unit_id),
    ),
  })),
)
function centerDate() {
  const container = scrollArea.value
  const heading = container?.querySelector<HTMLElement>('th[aria-current]')
  if (container && heading) container.scrollLeft = heading.offsetLeft - container.clientWidth / 2
}
onMounted(centerDate)
watch(() => props.selected, centerDate, { flush: 'post' })
</script>

<template>
  <section aria-label="Jadwal per unit">
    <h2>Jadwal per unit</h2>
    <p>● Reservasi · × Diblokir. Pilih malam untuk melihat agenda unit.</p>
    <div v-if="units.length" ref="scrollArea" class="scroll">
      <table>
        <thead>
          <tr>
            <th scope="col">Unit</th>
            <th
              v-for="night in nights"
              :key="night.date"
              scope="col"
              :aria-current="night.date === selected ? 'date' : undefined"
            >
              {{ night.number }}
            </th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="unit in units" :key="unit.id">
            <th scope="row">{{ unit.name }}</th>
            <td v-for="night in nights" :key="night.date">
              <button
                :class="{
                  booked: night.occupied.has(unit.id),
                  blocked: night.blocked.has(unit.id),
                  selected: night.date === selected,
                }"
                :aria-label="
                  unit.name +
                  ', ' +
                  day(night.date) +
                  (night.blocked.has(unit.id)
                    ? ', diblokir'
                    : night.occupied.has(unit.id)
                      ? ', ada reservasi'
                      : ', tanpa reservasi')
                "
                @click="$emit('select', night.date, unit.id)"
              >
                {{ night.blocked.has(unit.id) ? '×' : night.occupied.has(unit.id) ? '●' : '–' }}
              </button>
            </td>
          </tr>
        </tbody>
      </table>
    </div>
    <p v-else>Tidak ada unit untuk ditampilkan.</p>
  </section>
</template>
<style scoped>
section {
  margin-top: var(--gap);
  padding: var(--gap);
  border: 1px solid var(--line);
  border-radius: var(--ks-radius);
  background: white;
}
h2 {
  font-size: 18px;
  font-weight: 600;
}
p {
  color: var(--sub);
  font-size: 13px;
  margin-top: var(--ks-space);
}
.scroll {
  position: relative;
  overflow: auto;
  max-height: 55vh;
  margin-top: var(--gap);
  scroll-padding: 48px 0 0 130px;
}
table {
  border-collapse: separate;
  border-spacing: 3px;
  font-size: 13px;
  width: 100%;
}
th {
  font-weight: 500;
  padding: var(--ks-space);
  background: white;
}
thead th {
  position: sticky;
  top: 0;
  z-index: 2;
}
th:first-child {
  position: sticky;
  left: 0;
  min-width: 120px;
  max-width: 160px;
  text-align: left;
  overflow-wrap: anywhere;
}
thead th:first-child {
  z-index: 3;
}
button {
  border-radius: var(--ks-space);
  min-width: 40px;
  min-height: 42px;
  width: 100%;
  background: var(--ks-paper);
  color: var(--sub);
}
.booked {
  background: var(--accent);
  color: white;
}
.selected,
button:hover {
  box-shadow: inset 0 0 0 2px var(--ks-ink);
}
th[aria-current] {
  color: var(--accent);
  background: var(--soft);
  border-radius: var(--ks-space);
}
button:focus-visible {
  outline-offset: -3px;
}
button.blocked {
  color: var(--ui-error);
  font-weight: 700;
}
</style>
