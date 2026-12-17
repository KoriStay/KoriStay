<script setup lang="ts">
import type { Dashboard } from '~/features/dashboard/types/dashboard'
import { LogIn, LogOut, BedDouble, Clock3 } from '@lucide/vue'
const manualPayments = String(useRuntimeConfig().public.manualPayments) === 'true'
defineProps<{ stats: NonNullable<Dashboard['bookings']>; today: Dashboard['today'] }>()
const date = new Intl.DateTimeFormat('id-ID', {
  day: 'numeric',
  month: 'short',
  year: 'numeric',
  timeZone: 'UTC',
})
const percent = new Intl.NumberFormat('id-ID', { style: 'percent', maximumFractionDigits: 1 })
</script>
<template>
  <section class="daily" aria-label="Operasional hari ini">
    <header>
      <h2>Operasional hari ini</h2>
      <small v-for="d in today" :key="d.timezone"
        >{{ date.format(new Date(d.date)) }} · {{ d.timezone.replace('Asia/', '') }}</small
      >
    </header>
    <div class="stats">
      <div>
        <span><LogIn />Kedatangan</span><b>{{ stats.arrivals_today }}</b
        ><small>{{ stats.arrivals_waiting }} belum check-in</small>
      </div>
      <div>
        <span><LogOut />Keberangkatan</span><b>{{ stats.departures_today }}</b
        ><small>{{ stats.departures_waiting }} belum check-out</small>
      </div>
      <div>
        <span><BedDouble />Menginap</span><b>{{ stats.in_house }}</b
        ><small>Reservasi aktif</small>
      </div>
      <div>
        <span><Clock3 />Menunggu</span><b>{{ stats.pending }}</b
        ><small>Semua tanggal</small>
        <small v-if="manualPayments && stats.proofs_waiting" class="block"
          >{{ stats.proofs_waiting }} bukti menunggu verifikasi</small
        >
      </div>
      <div class="occupancy">
        <span>Okupansi malam ini</span
        ><b>{{ stats.occupancy_rate === null ? '—' : percent.format(stats.occupancy_rate) }}</b
        ><small>{{ stats.occupied_units }} unit terisi</small>
        <meter
          v-if="stats.occupancy_rate !== null"
          :value="stats.occupancy_rate"
          min="0"
          max="1"
          aria-label="Okupansi malam ini"
        />
      </div>
    </div>
  </section>
</template>
<style scoped>
.daily {
  background: white;
  border: 1px solid var(--line);
  border-radius: 16px;
  padding: clamp(16px, 2vw, 26px);
  margin-top: clamp(16px, 2vw, 24px);
}
header,
span {
  display: flex;
  align-items: center;
  gap: 8px;
  flex-wrap: wrap;
}
header {
  margin-bottom: calc(2 * var(--ks-space));
  padding-bottom: calc(2 * var(--ks-space));
  border-bottom: 1px solid var(--line);
}
h2 {
  font-size: 17px;
  font-weight: 600;
  letter-spacing: -0.03em;
  margin-right: auto;
}
.stats {
  display: grid;
  grid-template-columns: repeat(5, minmax(0, 1fr));
  gap: 16px;
}
span,
small {
  color: var(--sub);
  font-size: 12px;
}
span {
  font-size: 13px;
}
span svg {
  color: var(--accent);
  width: 16px;
  height: 16px;
}
b {
  display: block;
  font-size: 24px;
  font-weight: 600;
  line-height: 1.25;
  margin-top: var(--ks-space);
  font-variant-numeric: tabular-nums;
}
.occupancy {
  color: var(--accent);
}
meter {
  display: block;
  width: 100%;
  height: 15px;
  accent-color: var(--accent);
}
meter::-webkit-meter-optimum-value {
  background: var(--accent);
}
@media (min-width: 1101px) {
  .stats > div + div {
    border-left: 1px solid var(--line);
    padding-left: calc(2 * var(--ks-space));
  }
}
@media (max-width: 1100px) {
  .stats {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
  .occupancy {
    grid-column: 1/-1;
    border-top: 1px solid var(--line);
    padding-top: 12px;
  }
}
@media (max-width: 540px) {
  header {
    display: grid;
  }
  span,
  small {
    font-size: 12px;
  }
  span {
    gap: 4px;
  }
  .stats {
    overflow-wrap: anywhere;
    gap: calc(2 * var(--ks-space));
  }
}
</style>
