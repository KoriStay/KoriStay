<script setup lang="ts">
import { CalendarDays, ChevronLeft, ChevronRight, List, Plus } from '@lucide/vue'
import StatusBadge from '~/components/ui/atoms/StatusBadge.vue'
import { useWorkspaceContext } from '~/features/workspace/context'
import { day, formatDate } from '~/shared/utils/format'
import { useBookingCalendar } from '../composables/useBookingCalendar'
import { monthStart } from '../utils/calendar'

defineEmits<{ create: [date: string]; list: [] }>()
const { can } = useWorkspaceContext()
const { timezone, today, selected, days, agenda, loading, failed, more, refresh, goToday } =
  useBookingCalendar()
const monthLabel = new Intl.DateTimeFormat('id-ID', { month: 'long', year: 'numeric', timeZone: 'UTC' })
const weekday = new Intl.DateTimeFormat('id-ID', { weekday: 'long', timeZone: 'UTC' })
defineExpose({ refresh, loading })
</script>

<template>
  <div class="calendar">
    <header>
      <div>
        <h1>Kalender reservasi</h1>
        <p>Zona waktu workspace · {{ timezone }}</p>
      </div>
      <button class="outline" @click="$emit('list')"><List :size="17" /> Daftar reservasi</button>
    </header>
    <div class="layout">
      <section aria-label="Kalender bulanan">
        <header>
          <h2 aria-live="polite">{{ monthLabel.format(new Date(selected)) }}</h2>
          <div class="controls">
            <button @click="goToday">Hari ini</button>
            <button aria-label="Bulan sebelumnya" @click="selected = monthStart(selected, -1)">
              <ChevronLeft :size="18" />
            </button>
            <button aria-label="Bulan berikutnya" @click="selected = monthStart(selected, 1)">
              <ChevronRight :size="18" />
            </button>
          </div>
        </header>
        <div class="grid-month">
          <small v-for="name in ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min']" :key="name">{{
            name
          }}</small>
          <button
            v-for="cell in days"
            :key="cell.date"
            :style="{ gridColumnStart: cell.column }"
            :aria-label="day(cell.date) + ', ' + cell.stays.length + ' reservasi'"
            :aria-pressed="cell.date === selected"
            :aria-current="cell.date === today ? 'date' : undefined"
            @click="selected = cell.date"
          >
            {{ cell.number }}
            <span class="dots" aria-hidden="true">
              <i v-if="cell.arrivals" class="arrival" />
              <i v-if="cell.continuing" class="stay" />
              <i v-if="cell.departures" class="departure" />
            </span>
          </button>
        </div>
        <div class="legend">
          <span><i class="arrival" /> Kedatangan</span>
          <span><i class="stay" /> Menginap</span>
          <span><i class="departure" /> Keberangkatan</span>
        </div>
        <div v-if="loading || failed || more" class="notice" role="status">
          <template v-if="loading">Memuat jadwal…</template>
          <template v-else-if="failed"
            >Jadwal gagal dimuat. <button @click="refresh()">Coba lagi</button></template
          >
          <template v-else
            >Riwayat belum lengkap. <button @click="refresh(true)">Muat lebih banyak</button></template
          >
        </div>
      </section>
      <section class="agenda" aria-label="Agenda harian">
        <header>
          <div aria-live="polite">
            <p>{{ weekday.format(new Date(selected)) }}</p>
            <h2>{{ day(selected) }}</h2>
          </div>
          <CalendarDays :size="22" />
        </header>
        <article v-for="row in agenda" :key="row.id">
          <div class="event">
            <span v-if="row.check_in === selected"><i class="arrival" /> Kedatangan</span>
            <span v-else-if="row.check_out === selected"><i class="departure" /> Keberangkatan</span>
            <span v-else><i class="stay" /> Menginap</span>
            <StatusBadge v-if="row.status !== 'checked_in'" :status="row.status" />
            <span v-else>Sudah check-in</span>
          </div>
          <strong>{{ row.guest_name }}</strong>
          <p>{{ row.booking_code }} · Unit #{{ row.unit_id }} · {{ row.guests }} tamu</p>
          <p>{{ formatDate(row.check_in) }} – {{ formatDate(row.check_out) }}</p>
        </article>
        <div v-if="!agenda.length" class="empty">
          <CalendarDays :size="32" :stroke-width="1.4" />
          <p>
            {{
              loading
                ? 'Memuat jadwal…'
                : failed || more
                  ? 'Jadwal belum lengkap'
                  : 'Tidak ada agenda pada tanggal ini'
            }}
          </p>
        </div>
        <button
          v-if="selected >= today && can('bookings.create') && can('units.view')"
          class="create"
          @click="$emit('create', selected)"
        >
          <Plus :size="17" /> Tambah reservasi
        </button>
      </section>
    </div>
  </div>
</template>

<style scoped>
.calendar {
  --gap: calc(2 * var(--ks-space));
  container-type: inline-size;
}
header,
.controls,
.legend,
.event,
span,
button,
.empty,
.notice {
  display: flex;
  align-items: center;
  gap: var(--ks-space);
}
header,
.event {
  flex-wrap: wrap;
  justify-content: space-between;
}
h1,
h2,
strong {
  font-weight: 600;
}
h1 {
  font-size: clamp(24px, 2.2vw, 34px);
  letter-spacing: -0.04em;
}
h2 {
  font-size: 18px;
  letter-spacing: -0.025em;
}
p,
.legend,
small {
  color: var(--sub);
  font-size: 12px;
}
button {
  min-height: 40px;
  justify-content: center;
  font-size: 13px;
  font-weight: 500;
  border-radius: 10px;
  color: var(--accent);
}
button:hover {
  background: var(--soft);
}
.outline,
.controls button {
  background: white;
  border: 1px solid var(--line);
  padding-inline: var(--ks-space);
}
.controls button:hover,
.outline:hover {
  border-color: var(--accent);
}
.layout {
  margin-top: calc(3 * var(--ks-space));
  display: grid;
  grid-template-columns: minmax(0, 1.8fr) minmax(300px, 1fr);
  align-items: start;
  gap: var(--gap);
}
section {
  background: white;
  border-radius: var(--ks-radius);
  border: 1px solid var(--line);
  padding: calc(3 * var(--ks-space));
  min-width: 0;
}
.grid-month {
  display: grid;
  grid-template-columns: repeat(7, minmax(0, 1fr));
  gap: calc(var(--ks-space) / 2);
  text-align: center;
  margin-block: var(--gap);
}
small {
  padding-block: var(--ks-space);
}
.grid-month button {
  flex-direction: column;
  gap: 4px;
  background: var(--ks-paper);
  min-height: clamp(48px, 7cqw, 82px);
  color: var(--ink);
  font-size: 14px;
  font-variant-numeric: tabular-nums;
}
.grid-month button:hover {
  background: var(--soft);
}
.grid-month [aria-current] {
  box-shadow: inset 0 0 0 2px var(--accent);
}
.grid-month button[aria-pressed='true'],
.create {
  background: var(--accent);
  color: white;
}
.dots {
  min-height: 6px;
  gap: 3px;
}
i {
  width: 7px;
  height: 7px;
  border-radius: 50%;
}
.arrival {
  background: var(--accent);
}
.stay {
  background: var(--ui-info);
}
.departure {
  background: var(--ui-warning);
}
[aria-pressed='true'] i {
  outline: 1px solid white;
}
[aria-pressed='true'] .arrival {
  background: var(--ks-lime);
}
.legend,
.notice {
  flex-wrap: wrap;
  justify-content: center;
  gap: var(--gap);
}
.notice {
  padding-top: var(--gap);
  font-size: 13px;
}
.agenda header {
  color: var(--accent);
  padding-bottom: var(--gap);
  border-bottom: 1px solid var(--line);
}
article {
  padding-block: var(--gap);
  overflow-wrap: anywhere;
}
article + article {
  border-top: 1px solid var(--line);
}
.event {
  font-size: 12px;
  margin-bottom: var(--ks-space);
}
.empty {
  flex-direction: column;
  text-align: center;
  padding: calc(6 * var(--ks-space)) var(--gap);
  color: var(--sub);
}
.create {
  width: 100%;
  min-height: 44px;
}
.create:hover {
  background: var(--ink);
}
@container (max-width: 800px) {
  .layout {
    grid-template-columns: 1fr;
  }
  section {
    padding: var(--gap);
  }
}
@container (max-width: 440px) {
  section {
    padding: calc(1.5 * var(--ks-space));
  }
  .controls {
    width: 100%;
  }
  .controls button:first-child {
    margin-right: auto;
  }
  .grid-month {
    gap: 2px;
  }
  .legend {
    gap: var(--ks-space);
    font-size: 11px;
  }
  .legend span {
    gap: 4px;
  }
  .outline {
    width: 100%;
  }
}
</style>
