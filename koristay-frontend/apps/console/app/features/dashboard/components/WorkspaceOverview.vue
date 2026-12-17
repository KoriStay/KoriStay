<script setup lang="ts">
import {
  ArrowRight,
  House,
  Users,
  DoorOpen,
  CalendarDays,
  Building2,
  History,
  ChevronRight,
  Plus,
  Inbox,
  CalendarCheck,
} from '@lucide/vue'
import { useWorkspaceContext } from '~/features/workspace/context'
import type { WorkspaceSection } from '~/features/workspace/types/workspace'
import { usePlan } from '~/features/plans/composables/usePlan'
import { useDashboard } from '../composables/useDashboard'
import { statusLabels } from '~/shared/utils/format'
import DailyOperations from './DailyOperations.vue'
import VillaLandscape from './VillaLandscape.vue'
const props = defineProps<{ username: string; workspaceName: string; choices: WorkspaceSection[] }>()
const emit = defineEmits<{ go: [key: string]; create: [key: string] }>()
const context = useWorkspaceContext()
const workspace = context.workspace
const access = context.access
const can = context.can
const { plan, obstacle } = usePlan()
const choices = computed(() => props.choices)
const { dashboard, overview, loading, problems, metrics, boards, total, refresh } = useDashboard(choices)
const metricIcons: Record<string, typeof House> = {
  properties: House,
  units: DoorOpen,
  bookings: CalendarDays,
  staff: Users,
  tenants: Building2,
  'activity-logs': History,
}
defineExpose({ refresh, loading })
</script>

<template>
  <section class="welcome">
    <VillaLandscape class="landscape" />
    <div>
      <h1>Halo, {{ username.split(' ')[0] }}!</h1>
      <p>
        {{ workspace ? workspaceName : 'Administrasi platform KoriStay' }}
      </p>
      <UButton v-if="!workspace" class="primary" @click="emit('create', 'tenants')"
        ><Plus :size="16" />Buat tenant</UButton
      >
      <UButton
        v-else-if="
          can('properties.create') && access?.property_access === 'all' && !obstacle('properties')
        "
        class="primary"
        @click="emit('create', 'properties')"
        ><Plus :size="16" />Tambah properti</UButton
      >
    </div>
  </section>
  <div v-if="workspace && can('bookings.view')" class="quick">
    <button @click="emit('go', 'calendar')"><CalendarDays :size="17" /> Kalender reservasi</button>
    <button
      v-if="can('bookings.create') && can('units.view') && !plan?.ended"
      @click="emit('create', 'bookings')"
    >
      <Plus :size="17" /> Tambah reservasi
    </button>
  </div>
  <div v-if="metrics.length" class="metrics">
    <button
      v-for="metric in metrics"
      :key="metric.key"
      :class="metric.key"
      :aria-label="'Lihat ' + metric.name + ' (' + (total(metric.key) ?? 'belum tersedia') + ')'"
      @click="emit('go', metric.key)"
    >
      <span class="badge"><component :is="metricIcons[metric.key]" :size="21" /></span>
      <span class="metric-name">{{ metric.name }}</span>
      <b
        >{{ total(metric.key) ?? (loading ? '…' : '—') }}
        <small v-if="metric.key === 'units' && dashboard?.units" class="breakdown"
          >{{ dashboard.units.published }} tayang</small
        >
        <small v-if="metric.key === 'properties' && dashboard?.properties" class="breakdown"
          >{{ dashboard.properties.active }} aktif</small
        ></b
      >
      <ChevronRight :size="16" class="chevron" />
    </button>
  </div>
  <div v-if="!metrics.length && choices.length" class="shortcuts">
    <UButton
      v-for="choice in choices"
      :key="choice.key"
      variant="outline"
      @click="emit('go', choice.key)"
      >Buka {{ choice.name }} <ArrowRight :size="15"
    /></UButton>
  </div>
  <DailyOperations
    v-if="dashboard?.bookings && can('bookings.view')"
    :stats="dashboard.bookings"
    :today="dashboard.today"
  />
  <div class="boards">
    <section v-for="section in boards" :key="section.key" class="box">
      <div class="box-top">
        <h2>
          {{
            section.key === 'properties'
              ? 'Properti Anda'
              : section.key === 'bookings'
                ? 'Kedatangan terdekat'
                : section.key === 'activity-logs'
                  ? 'Log aktivitas'
                  : 'Daftar ' + section.name.toLowerCase()
          }}
        </h2>
        <button :aria-label="'Lihat semua ' + section.name" @click="emit('go', section.key)">
          Lihat semua <ArrowRight :size="15" />
        </button>
      </div>
      <div v-for="row in overview[section.key]?.entries.slice(0, 5)" :key="row.id" class="entry">
        <span v-if="row.guest" class="guest">{{ row.title.slice(0, 1).toUpperCase() }}</span>
        <span v-else class="property-icon"><component :is="metricIcons[section.key]" :size="19" /></span>
        <div class="entry-text">
          <strong>{{ row.title }}</strong>
          <small>{{ row.subtitle }}</small>
        </div>
        <span v-if="row.status" class="state" :data-state="row.status">{{
          statusLabels[row.status] || row.status
        }}</span>
      </div>
      <div v-if="!overview[section.key]?.entries.length" class="empty">
        <component
          :is="section.key === 'bookings' ? CalendarCheck : Inbox"
          :size="30"
          :stroke-width="1.4"
        />
        {{
          overview[section.key] === null
            ? 'Data tidak tersedia'
            : loading
              ? 'Memuat…'
              : section.key === 'bookings'
                ? 'Tidak ada kedatangan terjadwal'
                : 'Belum ada ' + section.name.toLowerCase()
        }}
      </div>
    </section>
  </div>

  <div v-if="problems || (!loading && !choices.length)" class="notice" role="status">
    {{ problems ? 'Sebagian data tidak tersedia.' : 'Belum ada modul yang dapat diakses.'
    }}<button v-if="problems && !loading" @click="refresh">Coba lagi</button>
  </div>
</template>
<style scoped>
h1 {
  font-size: clamp(24px, 2.2vw, 34px);
  line-height: 1.25;
  font-weight: 600;
  letter-spacing: -0.045em;
  overflow-wrap: anywhere;
}
.welcome {
  display: flex;
  align-items: center;
  position: relative;
  isolation: isolate;
  overflow: hidden;
  background: #e5f2e8;
  border-radius: 20px;
  min-height: 190px;
  padding: 30px clamp(24px, 3vw, 50px);
  border: 1px solid #dcecdf;
}
.welcome > div {
  max-width: 55%;
}
.welcome p {
  color: #465f51;
  margin-top: 6px;
  font-size: 14px;
}
.landscape {
  position: absolute;
  right: 0;
  bottom: 0;
  height: auto;
  width: min(62%, 590px);
  z-index: -1;
}
.primary {
  background: var(--accent);
  color: white;
  border-radius: 10px;
  padding: 11px 17px;
  font-weight: 500;
  font-size: 13px;
  gap: 8px;
  justify-content: center;
}
.primary {
  margin-top: 20px;
}
.primary:hover {
  background: var(--ink);
}
.quick,
.quick button {
  display: flex;
  align-items: center;
  gap: var(--ks-space);
}
.quick {
  flex-wrap: wrap;
  margin-top: calc(2 * var(--ks-space));
}
.quick button {
  flex: 1 1 160px;
  justify-content: center;
  min-height: 44px;
  padding-inline: var(--ks-space);
  border-radius: 12px;
  border: 1px solid var(--line);
  background: white;
  color: var(--accent);
  font-size: 13px;
  font-weight: 500;
}
.quick button:hover {
  background: var(--soft);
}
.metrics,
.boards {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(0, 1fr));
  gap: clamp(12px, 1.5vw, 24px);
  margin-top: 24px;
}
.metrics button,
.box {
  background: white;
  border: 1px solid var(--line);
  border-radius: 16px;
  box-shadow: 0 2px 4px #14352203;
  min-width: 0;
}
.metrics button {
  display: grid;
  grid-template-columns: auto 1fr auto;
  text-align: left;
  align-items: center;
  column-gap: 14px;
  padding: clamp(16px, 1.7vw, 28px);
  transition:
    border-color 0.18s,
    box-shadow 0.18s;
}
.metrics button:hover {
  border-color: #9ab8a5;
  box-shadow: 0 4px 12px #17362209;
}
.metrics .badge,
.property-icon,
.guest {
  display: grid;
  place-items: center;
  width: 44px;
  height: 44px;
  border-radius: 13px;
  color: var(--accent);
  background: var(--soft);
  grid-row: span 2;
}
.metrics .units .badge {
  color: #346aab;
  background: #e9f2ff;
}
.metrics .bookings .badge {
  color: #a85c21;
  background: #fff0db;
}
.metrics .staff .badge,
.metrics .activity-logs .badge {
  color: #7653ad;
  background: #f1ebfb;
}
.metric-name {
  font-size: 13px;
  color: var(--sub);
  grid-column: 2;
}
.breakdown {
  display: inline-block;
  margin-left: 7px;
  font-weight: 400;
  color: var(--sub);
  font-size: 11px;
  letter-spacing: 0;
}
.metrics b {
  font-weight: 600;
  letter-spacing: -0.04em;
  font-size: 26px;
  line-height: 1.2;
  grid-column: 2;
}
.chevron {
  color: #7d8a82;
  grid-column: 3;
  grid-row: 1/3;
}
.boards:has(> :nth-child(2)) {
  grid-template-columns: 1.4fr 1fr;
}
.box-top,
.box-top button,
.entry,
.entry-text small,
.state,
.empty,
.notice {
  display: flex;
  align-items: center;
}
.box-top {
  justify-content: space-between;
  padding: 21px 22px;
  border-bottom: 1px solid var(--line);
  gap: 10px;
}
.box-top h2 {
  font-size: 16px;
  letter-spacing: -0.025em;
  font-weight: 600;
}
.box-top button,
.notice button {
  gap: 6px;
  font-size: 12px;
  color: var(--accent);
  font-weight: 500;
  white-space: nowrap;
}
.box-top button:hover,
.notice button:hover {
  text-decoration: underline;
}
.entry {
  gap: 12px;
  margin: 0 22px;
  padding: 18px 0;
}
.entry + .entry {
  border-top: 1px solid var(--line);
}
.entry-text {
  min-width: 0;
  flex: 1;
  overflow-wrap: anywhere;
}
.entry-text strong {
  font-weight: 500;
  font-size: 14px;
}
.entry-text small {
  margin-top: 4px;
  color: var(--sub);
  gap: 4px;
  font-size: 12px;
}
.property-icon,
.guest {
  width: 38px;
  height: 38px;
  flex: none;
  border-radius: 10px;
}
.guest {
  border-radius: 50%;
  background: #eff1fb;
  color: #575f98;
}
.state {
  background: #f2f4f2;
  color: #536359;
  border-radius: 20px;
  font-size: 11px;
  padding: 5px 10px;
  gap: 6px;
  font-weight: 500;
}
.state:before {
  content: '';
  width: 6px;
  height: 6px;
  background: currentColor;
  border-radius: 50%;
}
.state:is([data-state='active'], [data-state='confirmed']) {
  color: var(--accent);
  background: var(--soft);
}
.state[data-state='pending'] {
  color: #965712;
  background: #fff3e1;
}
.empty,
.notice {
  flex-direction: column;
  justify-content: center;
  gap: 12px;
  color: var(--sub);
  font-size: 13px;
  text-align: center;
}
.empty {
  padding: 48px 16px;
}
.notice {
  padding: 28px 0;
}
.notice:empty {
  display: none;
}
@media (max-width: 1150px) {
  .metrics button {
    column-gap: 10px;
  }
  .chevron {
    display: none;
  }
  .boards:has(> :nth-child(2)) {
    grid-template-columns: 1fr 1fr;
  }
  .box-top {
    padding: 18px;
  }
  .entry {
    margin-inline: 16px;
  }
}
@media (max-width: 1020px) {
  .metrics:has(> :nth-child(3)) {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}
@media (max-width: 750px) {
  .boards:has(> :nth-child(2)) {
    grid-template-columns: 1fr;
  }
  .welcome {
    align-items: flex-start;
    min-height: 230px;
    padding: 24px;
  }
  .welcome > div {
    max-width: 100%;
  }
  .welcome p {
    font-size: 13px;
    max-width: 24ch;
  }
  .landscape {
    width: min(94%, 440px);
    right: -8%;
  }
  .metrics,
  .boards {
    margin-top: 16px;
  }
  .metrics button {
    padding: 14px;
    column-gap: 10px;
  }
  .metrics .badge {
    width: 35px;
    height: 35px;
    border-radius: 10px;
  }
  .metric-name {
    font-size: 12px;
  }
  .breakdown {
    display: inline-block;
    margin-left: 7px;
    font-weight: 400;
    color: var(--sub);
    font-size: 11px;
    letter-spacing: 0;
  }
  .metrics b {
    font-size: 22px;
  }
}
@media (max-width: 420px) {
  .metrics button {
    padding: 12px;
    column-gap: 7px;
  }
  .metrics .badge {
    width: 29px;
    height: 32px;
  }
  .metric-name {
    font-size: 11px;
  }
  .box-top h2 {
    font-size: 14px;
  }
  .entry {
    gap: 8px;
  }
  .state {
    padding: 5px 7px;
  }
  .welcome {
    padding: 20px;
  }
  .landscape {
    width: 94%;
    right: -9%;
  }
}
@media (max-width: 600px) {
  .welcome {
    min-height: 258px;
  }
  .welcome p {
    max-width: none;
  }
  .landscape {
    max-width: 360px;
  }
  .entry-text {
    flex-basis: 105px;
  }
  article > .entry-text {
    flex-basis: 135px;
  }
}
.shortcuts {
  display: flex;
  flex-wrap: wrap;
  gap: 12px;
  margin-top: 24px;
}
.entry-text small {
  overflow-wrap: anywhere;
}
article > .entry-text {
  flex-basis: 140px;
}
@media (max-width: 480px) {
  article .property-icon {
    display: none;
  }
}
.welcome p {
  overflow-wrap: anywhere;
  max-width: 34ch;
  font-weight: 500;
}
.metrics button:focus-visible,
.box-top button:focus-visible {
  outline-offset: 2px;
}
.box-top button {
  min-height: 40px;
}
</style>
