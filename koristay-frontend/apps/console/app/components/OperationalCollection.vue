<script setup lang="ts">
import {
  Building2,
  House,
  DoorOpen,
  ShieldCheck,
  Mail,
  ClipboardList,
  Search,
  ArrowRight,
  History,
  MapPin,
} from '@lucide/vue'
import type { Row } from '~/composables/useWorkspace'
const props = defineProps<{
  section: string
  rows?: Row[]
  states: Record<string, string>
  types: string[]
  loading: boolean
}>()
defineSlots<{ actions(props: { row: Row }): unknown }>()
const emit = defineEmits<{ filter: [params: Record<string, string>] }>()
const key = props.section
const cards = ['properties', 'units', 'roles'].includes(key)
const audit = key === 'activity-logs'
const dates = audit || key === 'bookings'
const remote = ['properties', 'tenants'].includes(key)
const statuses: Record<string, string[]> = {
  properties: ['active', 'draft', 'inactive'],
  tenants: ['pending_activation', 'active', 'suspended'],
  bookings: ['pending', 'confirmed', 'checked_in', 'completed', 'cancelled'],
}
const filters = ref<Record<string, string>>({})
const term = ref('')
function apply() {
  emit('filter', Object.fromEntries(Object.entries(filters.value).filter(([, v]) => v)))
}
function reset() {
  filters.value = {}
  term.value = ''
  apply()
}
const visible = computed(() =>
  props.rows?.filter((r) =>
    [
      r.name,
      r.email,
      r.role?.name,
      r.user?.name,
      r.user?.email,
      r.slug,
      ...(r.roles || []).map((role) => role.name),
    ]
      .join(' ')
      .toLowerCase()
      .includes(term.value.toLowerCase()),
  ),
)
const money = new Intl.NumberFormat('id-ID', {
  style: 'currency',
  currency: 'IDR',
  maximumFractionDigits: 0,
})
function day(value?: string) {
  return value
    ? new Date(value.length === 10 ? value + 'T00:00:00' : value).toLocaleDateString('id-ID', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
      })
    : '—'
}
function clock(value?: string) {
  return value ? new Date(value).toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' }) : ''
}
function badge(r: Row) {
  return r.archived_at
    ? 'archived'
    : key === 'units'
      ? r.is_published
        ? 'published'
        : 'hidden'
      : r.status
}
function fields(r: Row) {
  return Object.entries({ Sebelum: r.old_values, Sesudah: r.new_values, Konteks: r.metadata }).filter(
    ([, v]) => v && Object.keys(v).length,
  )
}
</script>
<template>
  <form class="tools" @submit.prevent="apply">
    <label v-if="!dates" class="search"
      ><Search :size="17" />
      <input
        v-if="remote"
        v-model.trim="filters.search"
        type="search"
        maxlength="100"
        :placeholder="key === 'properties' ? 'Cari nama, kode, atau slug' : 'Cari nama atau slug'"
        aria-label="Cari data" />
      <input
        v-else
        v-model.trim="term"
        type="search"
        placeholder="Cari di halaman ini"
        aria-label="Cari di halaman ini"
    /></label>
    <input
      v-if="audit"
      v-model.trim="filters.event"
      placeholder="Nama event"
      aria-label="Nama event"
      maxlength="100"
      pattern="[a-z][a-z0-9_.\-]*"
    />
    <select v-if="statuses[key]" v-model="filters.status" aria-label="Filter status">
      <option :value="undefined">Semua status</option>
      <option v-for="s in statuses[key]" :key="s" :value="s" :label="states[s]" />
    </select>
    <select v-if="key === 'properties'" v-model="filters.type" aria-label="Filter tipe">
      <option :value="undefined">Semua tipe</option>
      <option v-for="t in types" :key="t" :value="t">{{ t.replace('_', ' ') }}</option>
    </select>
    <select v-if="key === 'tenants'" v-model="filters.archived" aria-label="Daftar tenant">
      <option :value="undefined">Saat ini</option>
      <option value="1">Arsip</option>
    </select>
    <template v-if="dates">
      <label
        >{{ audit ? 'Dari' : 'Check-in dari' }}
        <input v-model="filters[audit ? 'from' : 'check_in_from']" type="date"
      /></label>
      <label
        >Sampai
        <input
          v-model="filters[audit ? 'to' : 'check_in_to']"
          type="date"
          :min="filters[audit ? 'from' : 'check_in_from']" /></label
    ></template>
    <UButton v-if="remote || dates" type="submit" variant="soft" :disabled="loading">Terapkan</UButton>
    <button v-if="term || Object.values(filters).some(Boolean)" type="button" @click="reset">
      Reset
    </button>
  </form>
  <div v-if="visible?.length" :class="cards ? 'cards' : 'ledger'">
    <article v-for="row in visible" :key="row.id" :class="key">
      <header>
        <span class="avatar">
          <House v-if="key === 'properties'" /><DoorOpen v-else-if="key === 'units'" /><ShieldCheck
            v-else-if="key === 'roles'"
          /><History v-else-if="audit" /><Mail v-else-if="row.role" /><Building2
            v-else-if="key === 'tenants'"
          /><template v-else>{{ (row.user?.name || row.guest_name || '').slice(0, 1) }}</template>
        </span>
        <div>
          <strong>{{ row.name || row.event || row.user?.name || row.guest_name || row.email }}</strong>
          <small v-if="audit"
            >{{ row.actor?.name || 'Sistem' }} · {{ day(row.created_at) }}
            {{ clock(row.created_at) }}</small
          >
          <small v-else>{{
            row.booking_code ||
            row.user?.email ||
            row.code ||
            row.slug ||
            row.role?.name ||
            row.description
          }}</small>
        </div>
      </header>
      <div v-if="key === 'properties'" class="info">
        <span
          ><MapPin :size="15" />{{
            [row.city, row.province].filter(Boolean).join(', ') || 'Lokasi belum diisi'
          }}</span
        >
        <small>{{ row.type?.replace('_', ' ') }} · {{ row.timezone }}</small>
        <small v-if="row.check_in_time || row.check_out_time"
          >Check-in {{ row.check_in_time?.slice(0, 5) || '—' }} · Check-out
          {{ row.check_out_time?.slice(0, 5) || '—' }}</small
        >
      </div>
      <div v-if="key === 'units'" class="info">
        <b>{{ money.format(Number(row.base_price)) }}</b> / malam
        <small
          >{{ row.max_guests }} tamu ·
          {{ row.property_id ? 'Terhubung ke properti' : 'Tanpa properti' }}</small
        >
        <details v-if="row.description || row.amenities?.length">
          <summary>Informasi unit</summary>
          {{ row.description }}<small>{{ row.amenities?.join(' · ') }}</small>
        </details>
      </div>
      <details v-if="row.permissions">
        <summary>{{ row.permissions.length }} izin</summary>
        <small v-for="p in row.permissions" :key="p">{{ p }}</small>
      </details>
      <div v-if="key === 'staff'">
        {{ row.roles?.map((r) => r.name).join(', ') || 'Tanpa role'
        }}<small>{{ row.property_access === 'all' ? 'Semua properti' : 'Akses terbatas' }}</small>
      </div>
      <div v-if="key === 'staff/invitations'">
        <small>Berlaku hingga</small>{{ day(row.expires_at) }} {{ clock(row.expires_at) }}
      </div>
      <div v-if="key === 'tenants'">
        {{ row.owner?.name || 'Belum ada owner'
        }}<small>{{ row.owner?.email || row.owner_invitation?.email || row.timezone }}</small
        ><small v-if="row.owner_invitation"
          >Undangan hingga {{ day(row.owner_invitation.expires_at) }}</small
        >
      </div>
      <div v-if="key === 'bookings'">
        <span>{{ day(row.check_in) }} <ArrowRight :size="14" /> {{ day(row.check_out) }}</span
        ><small
          >{{ row.guests }} tamu · Unit #{{ row.unit_id }} ·
          {{
            row.source === 'erp_manual'
              ? 'Manual'
              : row.source === 'villa_web'
                ? 'Website villa'
                : row.source
          }}</small
        >
        <details>
          <summary>Kontak tamu</summary>
          {{ row.guest_email }}<small>{{ row.guest_phone }}</small>
        </details>
      </div>
      <b v-if="row.total_price != null">{{ money.format(Number(row.total_price)) }}</b>
      <span v-if="badge(row)" class="pill" :data-status="badge(row)">{{
        states[badge(row)!] || badge(row)
      }}</span>
      <details v-if="audit" class="audit">
        <summary>Detail perubahan</summary>
        <small v-if="row.subject">{{ row.subject.type }} · {{ row.subject.id }}</small>
        <small v-if="row.tenant_id">Tenant · {{ row.tenant_id }}</small>
        <small v-if="row.property_id">Properti · {{ row.property_id }}</small>
        <section v-for="[title, data] in fields(row)" :key="title">
          <b>{{ title }}</b><small v-for="(v, k) in data" :key="k">{{ k }} · {{ v ?? '—' }}</small>
        </section>
      </details>
      <footer v-if="!audit"><slot name="actions" :row="row" /></footer>
    </article>
  </div>
  <div v-else-if="rows?.length" class="empty">
    <ClipboardList />Tidak ada hasil di halaman ini.<button @click="reset">Reset</button>
  </div>
</template>
<style scoped>
.tools,
.search,
label,
footer,
header,
span,
.empty {
  display: flex;
  align-items: center;
  gap: 9px;
}
.tools,
footer {
  flex-wrap: wrap;
}
.tools {
  margin-bottom: 22px;
  color: var(--sub);
  font-size: 13px;
}
.search,
select,
input {
  border: 1px solid #d8e1da;
  background: white;
  border-radius: 10px;
  padding: 10px 13px;
  color: var(--ink);
  min-width: 0;
  max-width: 100%;
}
.search {
  flex: 1;
  max-width: 430px;
  min-width: min(100%, 220px);
}
.search input {
  padding: 0;
  border: none;
  width: 100%;
}
.search:focus-within {
  outline: 2px solid var(--accent);
}
.search input:focus {
  outline: 0;
}
.tools button {
  cursor: pointer;
  padding: 10px 16px;
}
.cards,
.ledger {
  margin-bottom: 22px;
}
.cards {
  display: grid;
  gap: 18px;
  grid-template-columns: repeat(auto-fill, minmax(min(285px, 100%), 1fr));
  align-items: start;
}
.cards article,
.ledger,
.empty {
  background: white;
  border: 1px solid var(--line);
  border-radius: 17px;
  box-shadow: 0 3px 6px #14392103;
}
article {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: 16px;
  padding: 20px;
  font-size: 13px;
  overflow-wrap: anywhere;
}
article > * {
  min-width: 0;
}
.ledger article + article {
  border-top: 1px solid var(--line);
}
.ledger header,
.ledger article > div,
.audit {
  flex: 1 1 180px;
}
header {
  gap: 12px;
}
strong {
  font-weight: 600;
  font-size: 14px;
}
small {
  display: block;
  color: var(--sub);
  margin-top: 3px;
  font-size: 12px;
}
.avatar {
  background: #e5f2e9;
  color: var(--accent);
  height: 41px;
  width: 41px;
  flex: none;
  justify-content: center;
  border-radius: 14px;
  font-size: 16px;
  font-weight: 600;
}
.avatar svg {
  width: 20px;
}
article:nth-child(3n + 2) .avatar,
.units .avatar {
  background: #e9effc;
  color: #4764a1;
}
article:nth-child(3n) .avatar,
.roles .avatar {
  background: #fbefdc;
  color: #986423;
}
.cards article {
  display: grid;
  grid-template-columns: 1fr auto;
  gap: 16px 6px;
  padding: 22px;
}
.cards header,
.cards .info,
.cards details,
.cards footer {
  grid-column: 1/-1;
}
.cards header {
  padding-bottom: 16px;
  border-bottom: 1px solid var(--line);
}
.cards strong {
  font-size: 16px;
}
.cards .avatar {
  width: 48px;
  height: 48px;
}
.cards .info small {
  margin-top: 8px;
}
.cards footer {
  justify-content: flex-start;
}
.pill {
  background: #eef1ef;
  color: #52675a;
  border-radius: 22px;
  padding: 5px 10px;
  font-size: 11px;
  font-weight: 500;
  width: fit-content;
}
:is(
  [data-status='active'],
  [data-status='confirmed'],
  [data-status='published'],
  [data-status='completed']
) {
  background: #e7f6ea;
  color: #196340;
}
:is([data-status='pending'], [data-status='pending_activation']) {
  background: #fff3da;
  color: #865611;
}
:is([data-status='cancelled'], [data-status='suspended'], [data-status='expired']) {
  background: #ffefee;
  color: #aa4131;
}
footer {
  margin-left: auto;
  justify-content: flex-end;
}
.cards footer {
  margin-left: 0;
}
footer:empty {
  display: none;
}
summary,
.empty button {
  color: var(--accent);
  cursor: pointer;
  font-weight: 500;
}
details {
  margin-top: 5px;
}
section {
  padding: 10px;
  background: #f6f8f6;
  border-radius: 9px;
  margin-top: 10px;
}
.empty {
  padding: 32px;
  justify-content: center;
}
@media (max-width: 650px) {
  .ledger article {
    display: grid;
    grid-template-columns: 1fr auto;
    gap: 12px;
  }
  .ledger .pill {
    grid-column: 2;
    grid-row: 1;
  }
  .ledger article > div,
  footer,
  .audit {
    grid-column: 1/-1;
  }
  footer {
    margin-left: 0;
    justify-content: flex-start;
  }
  .tools label {
    flex-wrap: wrap;
  }
  .tools {
    gap: 7px;
  }
  .ledger article {
    padding: 15px;
  }
  .ledger header {
    grid-column: 1;
  }
  .ledger .activity-logs header {
    grid-column: 1/-1;
  }
}

.tools button[type='submit'] {
  background: var(--soft);
  color: var(--accent);
}
footer :deep(button) {
  border-radius: 9px;
  padding: 8px 12px;
  font-size: 12px;
}
footer :deep(button.bg-primary) {
  background: var(--accent);
}
footer :deep(button.text-primary) {
  color: var(--accent);
  --tw-ring-color: #c8dbce;
}
footer :deep(button.text-error) {
  color: #a63e33;
  --tw-ring-color: #eed0cb;
}
footer :deep(button:hover),
.tools button:hover {
  filter: brightness(0.9);
}
@media (max-width: 650px) {
  .tools label:has(input[type='date']) {
    width: 100%;
    justify-content: space-between;
  }
  .tools label input[type='date'] {
    width: 62%;
  }
  .tools select {
    flex: 1;
  }
}
</style>
