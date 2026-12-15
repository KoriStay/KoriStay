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
  MapPin,
  CalendarCheck,
} from '@lucide/vue'
import { activityLabel, useWorkspace, type Page, type Row } from '~/composables/useWorkspace'
const props = defineProps<{
  spaces: { slug: string; name: string }[]
  admin: boolean
  username: string
  userId: string
  workspace: string
}>()
const emit = defineEmits<{ switch: [value: string]; invite: []; logout: []; expired: [] }>()
const metricIcons: Record<string, typeof House> = {
  properties: House,
  units: DoorOpen,
  bookings: CalendarDays,
  staff: Users,
  tenants: Building2,
  'activity-logs': History,
}
const {
  access,
  full,
  can,
  active,
  choices,
  result,
  page,
  message,
  headers,
  overview,
  dashboard,
  role,
  metrics,
  boards,
  loading,
  problems,
  checkAuth,
  refresh,
  formatDate,
  show,
} = useWorkspace(props.workspace, props.admin, () => emit('expired'))
function total(key: string) {
  if (key === 'units' && dashboard.value?.units) return dashboard.value.units.total
  if (key === 'properties' && dashboard.value?.properties) return dashboard.value.properties.total
  return overview.value[key]?.meta.total
}
const dialog = ref<HTMLDialogElement>()
const mode = ref('')
const title = ref('')
const item = ref<Row>()
const options = ref<Row[]>([])
const selected = ref<string[]>([])
const scope = ref('selected')
const issue = ref('')
const busy = ref(false)
const ready = ref(false)
const zones = [
  ['Asia/Jakarta', 'WIB · Jakarta'],
  ['Asia/Pontianak', 'WIB · Pontianak'],
  ['Asia/Makassar', 'WITA · Makassar'],
  ['Asia/Jayapura', 'WIT · Jayapura'],
] as const
const types = ['villa', 'hotel', 'resort', 'apartment', 'guest_house', 'other']
const hints: Record<string, string> = {
  properties: 'Kelola lokasi, kontak, dan jam menginap setiap properti.',
  units: 'Periksa kapasitas, tarif per malam, dan publikasi unit.',
  bookings: 'Pantau kedatangan tamu dan proses reservasi hingga selesai.',
  staff: 'Atur role dan cakupan properti setiap anggota tim.',
  'staff/invitations': 'Pantau masa berlaku undangan dan kirim ulang jika diperlukan.',
  roles: 'Tentukan izin untuk setiap tanggung jawab tim.',
  tenants: 'Kelola workspace, kepemilikan, dan akses tenant.',
  'activity-logs': 'Telusuri perubahan berdasarkan waktu dan nama event.',
}
const warnings: Record<string, string> = {
  removeStaff:
    'Role dan akses properti staf ini akan dicabut hanya di workspace ini. Akun dan akses ke workspace lain tetap aktif.',
  remove: 'Data ini akan dihapus. Pastikan sudah tidak digunakan.',
  archive: 'Akses workspace dihentikan dan semua undangan terbuka dicabut.',
  restore: 'Workspace akan dipulihkan. Undangan yang dicabut tetap tidak berlaku.',
  suspend: 'Anggota akan kehilangan akses sampai tenant diaktifkan kembali.',
  reactivate: 'Anggota aktif dapat kembali mengakses workspace.',
  'transfer-ownership':
    'Role dan cakupan properti kedua akun akan diatur ulang. Owner lama kehilangan hak pemilik.',
  resend: 'Tautan lama akan diganti dengan undangan baru.',
  revoke: 'Tautan undangan ini tidak bisa digunakan lagi.',
  'booking/cancel': 'Reservasi akan dibatalkan dan jadwal unit akan dibuka kembali.',
}
const formName = ref('')
const description = ref('')
const start = ref('')
const unitId = ref('')
const capacity = computed(
  () => options.value.find((o) => String(o.id) === String(unitId.value))?.max_guests,
)
const unitWrites = String(useRuntimeConfig().public.unitWrites) === 'true'
const draft = computed(() => mode.value === 'unitForm' && !unitWrites)
async function allRows(key: string, tenant = props.workspace) {
  const rows: Row[] = []
  for (let i = 1; ; i++) {
    const res = await $fetch<Page>('/api/erp/' + key, {
      headers: { 'X-Tenant': tenant },
      query: { page: i },
    })
    rows.push(...res.data)
    if (i >= res.meta.last_page) return rows
  }
}
async function edit(action: string, label: string, row?: Row) {
  start.value = ''
  unitId.value = ''
  mode.value = action
  title.value = label
  item.value = row
  formName.value = row?.name || ''
  description.value = row?.description || ''
  selected.value = []
  options.value = []
  issue.value = ''
  busy.value = true
  ready.value = false
  dialog.value?.showModal()
  try {
    if (action === 'bookings') options.value = await allRows('units')
    if (action === 'transfer-ownership' && row?.slug)
      options.value = (await allRows('staff', row.slug)).filter(
        (o) => o.user?.id && o.user.id !== row.owner?.id && o.status === 'active',
      )
    if (action === 'unitForm' && !row && can('properties.view'))
      options.value = await allRows('properties')
    if (action === 'roles') {
      const res = await $fetch<{ data: string[] }>('/api/erp/permissions', { headers: headers() })
      options.value = res.data.map((name) => ({ id: name, name }))
      selected.value = [...(row?.permissions || [])]
    }
    if (action === 'invite' || action === 'staffRoles') {
      options.value = await allRows('roles')
      selected.value = (row?.roles || []).map((r) => r.id)
    }
    if (action === 'assign' || action === 'unit') {
      options.value = await allRows('properties')
      if (action === 'assign') {
        const { data } = await $fetch<{
          data: { property_access: string; property_ids: string[] | null }
        }>('/api/erp/staff/' + row!.id + '/properties', { headers: headers() })
        selected.value = data.property_ids || []
        scope.value = data.property_access
      }
    }
    ready.value = true
  } catch (error) {
    checkAuth(error)
    issue.value = 'Tidak dapat memuat pilihan. Periksa izin Anda.'
  } finally {
    busy.value = false
  }
}
async function save(e: Event) {
  if (busy.value || draft.value) return
  const payload: Record<string, unknown> = Object.fromEntries(new FormData(e.target as HTMLFormElement))
  const id = item.value?.id
  const action = mode.value
  let route = 'erp/' + action
  let method: 'POST' | 'PUT' | 'PATCH' | 'DELETE' = 'POST'
  if (action === 'tenants' || action === 'properties') payload.country_code = 'ID'
  if (action === 'tenants') route = 'admin/tenants'
  if (action === 'invite') route = 'erp/staff/invitations'
  if (action === 'roles') payload.permissions = selected.value
  if (id && ['properties', 'roles', 'tenants'].includes(action)) {
    method = 'PATCH'
    route += '/' + id
  }
  if (action === 'unitForm') {
    route = 'erp/units'
    if (id) {
      method = 'PATCH'
      route += '/' + id
    }
    payload.base_price = Number(payload.base_price)
    payload.max_guests = Number(payload.max_guests)
    payload.is_published = payload.is_published === '1'
    payload.amenities = String(payload.amenities || '')
      .split(',')
      .map((v) => v.trim())
      .filter(Boolean)
  }
  if (action === 'bookings') {
    payload.unit_id = Number(payload.unit_id)
    payload.guests = Number(payload.guests)
  }
  if (action === 'removeStaff') {
    route = 'erp/staff/' + id
    method = 'DELETE'
  }
  if (action === 'remove') {
    route = 'erp/' + active.value + '/' + id
    method = 'DELETE'
  }
  if (action === 'resend' || action === 'revoke') {
    route =
      active.value === 'tenants'
        ? 'admin/tenants/' + id + '/owner-invitations/' + item.value?.owner_invitation?.id
        : 'erp/staff/invitations/' + id
    if (action === 'resend') route += '/resend'
    else method = 'DELETE'
  }
  if (
    ['suspend', 'reactivate', 'restore', 'archive', 'transfer-ownership', 'owner-invitations'].includes(
      action,
    )
  ) {
    route = 'admin/tenants/' + id
    if (action === 'archive') method = 'DELETE'
    else route += '/' + action
    if (action === 'transfer-ownership') payload.current_owner_id = item.value?.owner?.id
  }
  if (action === 'assign' || action === 'staffRoles') {
    method = 'PUT'
    route = 'erp/staff/' + id + (action === 'assign' ? '/properties' : '/roles')
    if (action === 'staffRoles') payload.role_ids = selected.value
    else {
      payload.property_access = scope.value
      payload.property_ids = scope.value === 'all' ? null : selected.value
    }
  }
  if (action === 'unit') {
    method = 'PUT'
    route = 'erp/units/' + id + '/property'
  }
  if (action.startsWith('booking/')) route = 'erp/bookings/' + id + '/' + action.split('/')[1]
  busy.value = true
  issue.value = ''
  try {
    await $fetch('/api/' + route, { method, headers: headers(), body: payload, retry: 0 })
    dialog.value?.close()
    if (active.value === 'overview') await show(action === 'invite' ? 'staff/invitations' : action)
    else await show(active.value, page.value)
  } catch (err) {
    checkAuth(err)
    const code = (err as { statusCode: number }).statusCode
    issue.value =
      code === 403
        ? 'Perubahan di luar izin Anda.'
        : code === 409
          ? 'Data sudah berubah atau sedang digunakan.'
          : 'Perubahan gagal. Periksa semua isian dan hak akses Anda.'
  } finally {
    busy.value = false
  }
}
const states: Record<string, string> = {
  archived: 'Diarsipkan',
  pending_activation: 'Menunggu aktivasi',
  suspended: 'Ditangguhkan',
  published: 'Tayang',
  hidden: 'Tidak tayang',
  active: 'Aktif',
  inactive: 'Nonaktif',
  draft: 'Draf',
  confirmed: 'Dikonfirmasi',
  pending: 'Menunggu',
  checked_in: 'Check-in',
  completed: 'Selesai',
  cancelled: 'Dibatalkan',
  canceled: 'Dibatalkan',
  expired: 'Kedaluwarsa',
}
function statusName(status: string) {
  return states[status] || status
}
</script>
<template>
  <ConsoleShell
    :spaces="spaces"
    :admin="admin"
    :username="username"
    :workspace="workspace"
    :role="role"
    :active="active"
    :choices="choices"
    :loading="loading"
    @go="show"
    @switch="emit('switch', $event)"
    @logout="emit('logout')"
    @invite="emit('invite')"
    @refresh="refresh"
  >
    <template v-if="active === 'overview'">
      <section class="welcome">
        <VillaLandscape class="landscape" />
        <div>
          <h1>Halo, {{ username.split(' ')[0] }}!</h1>
          <p>
            {{
              workspace ? 'Berikut ringkasan workspace Anda.' : 'Berikut ringkasan platform KoriStay.'
            }}
          </p>
          <UButton
            v-if="!workspace"
            class="primary"
            @click="edit('tenants', 'Buat tenant dan undang owner')"
            ><Plus :size="16" />Buat tenant</UButton
          >
          <UButton
            v-else-if="can('properties.create') && access?.property_access === 'all'"
            class="primary"
            @click="edit('properties', 'Tambah properti')"
            ><Plus :size="16" />Tambah properti</UButton
          >
        </div>
      </section>
      <div v-if="metrics.length" class="metrics">
        <button
          v-for="metric in metrics"
          :key="metric.key"
          :class="metric.key"
          :aria-label="'Lihat ' + metric.name + ' (' + (total(metric.key) ?? 'belum tersedia') + ')'"
          @click="show(metric.key)"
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
        <UButton v-for="choice in choices" :key="choice.key" variant="outline" @click="show(choice.key)"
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
                    ? 'Daftar reservasi'
                    : section.key === 'activity-logs'
                      ? 'Log aktivitas'
                      : 'Daftar ' + section.name.toLowerCase()
              }}
            </h2>
            <button :aria-label="'Lihat semua ' + section.name" @click="show(section.key)">
              Lihat semua <ArrowRight :size="15" />
            </button>
          </div>
          <div v-for="row in overview[section.key]?.data.slice(0, 5)" :key="row.id" class="entry">
            <span v-if="row.guest_name" class="guest">{{
              row.guest_name.slice(0, 1).toUpperCase()
            }}</span>
            <span v-else class="property-icon"
              ><component :is="metricIcons[section.key]" :size="19"
            /></span>
            <div class="entry-text">
              <strong>{{
                row.guest_name || row.name || row.user?.name || activityLabel(row.event)
              }}</strong>
              <small v-if="row.check_in"
                >{{ formatDate(row.check_in) }} – {{ formatDate(row.check_out) }} ·
                {{ row.booking_code }}</small
              >
              <small v-else-if="row.city"><MapPin :size="12" />{{ row.city }}</small>
              <small v-else>{{ row.actor?.name || row.code || row.slug || row.email }}</small>
            </div>
            <span v-if="row.status" class="state" :data-state="row.status">{{
              statusName(row.status)
            }}</span>
          </div>
          <div v-if="!overview[section.key]?.data.length" class="empty">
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
                  : 'Belum ada ' + section.name.toLowerCase()
            }}
          </div>
        </section>
      </div>
    </template>
    <template v-else-if="active">
      <div class="bar">
        <div>
          <h1>
            {{ choices.find((s) => s.key === active)?.name }}
            <span v-if="result">{{ result.meta.total }}</span>
          </h1>
          <p>{{ hints[active] }}</p>
        </div>
        <UButton
          v-if="active === 'bookings' && can('bookings.create') && can('units.view')"
          @click="edit('bookings', 'Tambah reservasi')"
          ><Plus :size="16" />Tambah reservasi</UButton
        >
        <UButton
          v-if="active === 'units' && can('units.create') && can('properties.view')"
          @click="edit('unitForm', 'Tambah unit')"
          ><Plus :size="16" />Tambah unit</UButton
        >
        <UButton v-if="active === 'tenants'" @click="edit('tenants', 'Buat tenant dan undang owner')"
          >Buat tenant</UButton
        >
        <UButton
          v-if="active === 'properties' && can('properties.create') && access?.property_access === 'all'"
          @click="edit('properties', 'Tambah properti')"
          >Tambah properti</UButton
        >
        <UButton v-if="active === 'roles' && can('roles.create')" @click="edit('roles', 'Buat role')"
          >Buat role</UButton
        >
        <UButton
          v-if="active === 'staff/invitations' && can('staff.invite') && can('roles.view')"
          @click="edit('invite', 'Undang staf')"
          >Undang staf</UButton
        >
      </div>
      <OperationalCollection
        :key="active"
        :section="active"
        :rows="result?.data"
        :states="states"
        :types="types"
        :loading="loading"
        @filter="show(active, 1, $event)"
      >
        <template #actions="{ row }">
          <template v-if="active === 'tenants'">
            <UButton v-if="row.archived_at" @click="edit('restore', 'Pulihkan tenant', row)"
              >Pulihkan</UButton
            >
            <template v-else>
              <UButton variant="outline" @click="edit('tenants', 'Ubah tenant', row)">Ubah</UButton>
              <UButton
                v-if="!row.owner && !row.owner_invitation"
                @click="edit('owner-invitations', 'Undang owner', row)"
                >Undang owner</UButton
              >
              <UButton
                v-if="row.owner && row.status === 'active'"
                variant="ghost"
                @click="edit('transfer-ownership', 'Alihkan kepemilikan', row)"
                >Alihkan owner</UButton
              >
              <UButton
                v-if="row.status === 'active'"
                variant="ghost"
                @click="edit('suspend', 'Tangguhkan tenant', row)"
                >Tangguhkan</UButton
              >
              <UButton
                v-if="row.status === 'suspended'"
                variant="ghost"
                @click="edit('reactivate', 'Aktifkan tenant', row)"
                >Aktifkan</UButton
              >
              <UButton color="error" variant="ghost" @click="edit('archive', 'Arsipkan tenant', row)"
                >Arsipkan</UButton
              >
            </template>
          </template>
          <template
            v-if="
              (active === 'staff/invitations' &&
                can('staff.invite') &&
                ['pending', 'expired'].includes(row.status || '')) ||
              (active === 'tenants' && !row.archived_at && row.owner_invitation)
            "
          >
            <UButton variant="outline" @click="edit('resend', 'Kirim ulang undangan', row)"
              >Kirim ulang</UButton
            >
            <UButton variant="ghost" color="error" @click="edit('revoke', 'Cabut undangan', row)"
              >Cabut</UButton
            >
          </template>
          <UButton
            v-if="
              (['properties', 'roles'].includes(active) || (unitWrites && active === 'units')) &&
              can(active + '.delete')
            "
            color="error"
            variant="ghost"
            @click="
              edit(
                'remove',
                active === 'roles' ? 'Hapus role' : active === 'units' ? 'Hapus unit' : 'Hapus properti',
                row,
              )
            "
            >Hapus</UButton
          >
          <UButton
            v-if="active === 'units' && can('units.update')"
            variant="outline"
            @click="edit('unitForm', 'Ubah unit', row)"
            >Ubah</UButton
          >
          <UButton
            v-if="active === 'tenants' && row.status === 'active' && row.slug && !row.archived_at"
            variant="outline"
            @click="emit('switch', row.slug)"
            >Buka</UButton
          >
          <UButton
            v-if="['roles', 'properties'].includes(active) && can(active + '.update')"
            variant="outline"
            @click="edit(active, active === 'roles' ? 'Ubah role' : 'Ubah properti', row)"
            >Ubah</UButton
          >
          <UButton
            v-if="active === 'staff' && can('staff.update') && can('properties.view')"
            variant="outline"
            @click="edit('assign', 'Akses properti', row)"
            >Properti</UButton
          >
          <UButton
            v-if="active === 'staff' && can('staff.update') && can('roles.view')"
            variant="outline"
            @click="edit('staffRoles', 'Role staf', row)"
            >Role</UButton
          >
          <UButton
            v-if="active === 'units' && full && !row.property_id"
            variant="outline"
            @click="edit('unit', 'Kaitkan unit secara permanen', row)"
            >Kaitkan properti</UButton
          >
          <UButton
            v-if="active === 'staff' && can('staff.remove') && row.user?.id && row.user.id !== userId"
            color="error"
            variant="ghost"
            @click="edit('removeStaff', 'Keluarkan staf', row)"
            >Keluarkan</UButton
          >
          <template v-if="active === 'bookings'">
            <UButton
              v-if="row.status === 'pending' && can('bookings.update')"
              @click="edit('booking/confirm', 'Konfirmasi reservasi', row)"
              >Konfirmasi</UButton
            >
            <UButton
              v-if="row.status === 'confirmed' && can('bookings.check-in')"
              @click="edit('booking/check-in', 'Check-in tamu', row)"
              >Check-in</UButton
            >
            <UButton
              v-if="row.status === 'checked_in' && can('bookings.check-in')"
              @click="edit('booking/complete', 'Selesaikan reservasi', row)"
              >Selesai</UButton
            >
            <UButton
              v-if="['confirmed', 'pending'].includes(row.status || '') && can('bookings.cancel')"
              color="error"
              variant="outline"
              @click="edit('booking/cancel', 'Batalkan reservasi', row)"
              >Batalkan</UButton
            >
          </template>
        </template></OperationalCollection
      >
      <nav v-if="result && result.meta.last_page > 1">
        <UButton :disabled="page <= 1" @click="show(active, page - 1)">Sebelumnya</UButton>
        {{ page }} / {{ result.meta.last_page }}
        <UButton :disabled="page >= result.meta.last_page" @click="show(active, page + 1)"
          >Berikutnya</UButton
        >
      </nav>
    </template>
    <div
      v-if="(message && !(active === 'overview' && loading)) || problems"
      class="notice"
      role="status"
    >
      {{ message || 'Sebagian data tidak tersedia.' }}
      <button v-if="problems && !loading" @click="refresh">Coba lagi</button>
    </div>
    <dialog ref="dialog" aria-labelledby="formTitle" @cancel="busy && $event.preventDefault()">
      <h2 id="formTitle">{{ title }}</h2>
      <p>{{ item?.user?.name || item?.guest_name || item?.name || item?.email }}</p>
      <p v-if="busy && !ready">Memuat pilihan…</p>
      <form
        v-if="ready"
        :class="{ wide: ['properties', 'bookings', 'unitForm', 'tenants'].includes(mode) }"
        @submit.prevent="save"
      >
        <p v-if="warnings[mode]" class="warn">
          {{ warnings[mode] }} {{ item?.owner_invitation?.email }}
        </p>
        <template v-if="mode === 'bookings'">
          <label
            >Unit<select v-model="unitId" name="unit_id" required>
              <option value="">{{ options.length ? 'Pilih unit' : 'Belum ada unit' }}</option>
              <option v-for="o in options" :key="o.id" :value="o.id">{{ o.name }} · #{{ o.id }}</option>
            </select></label
          >
          <label
            >Jumlah tamu<input name="guests" type="number" min="1" :max="capacity" value="1" required
          /></label>
          <label>Check-in<input v-model="start" type="date" name="check_in" required /></label>
          <label
            >Check-out<input
              type="date"
              name="check_out"
              :min="
                start ? new Date(Date.parse(start) + 86400000).toISOString().slice(0, 10) : undefined
              "
              required
          /></label>
          <label>Nama tamu<input name="guest_name" maxlength="255" required /></label>
          <label>Email tamu<input name="guest_email" type="email" required /></label>
          <label>Telepon tamu<input name="guest_phone" type="tel" maxlength="30" /></label>
          <p>Ketersediaan dan total harga diperiksa saat reservasi dibuat.</p>
        </template>
        <template v-if="mode === 'unitForm'">
          <p v-if="draft" class="warn">
            Pratinjau formulir. Penyimpanan unit belum aktif. Isian akan hilang saat ditutup.
          </p>
          <label>Nama unit<input v-model="formName" required name="name" /></label>
          <label v-if="!item"
            >Properti<select required name="property_id">
              <option value="">Pilih properti</option>
              <option v-for="o in options" :key="o.id" :value="o.id">{{ o.name }}</option>
            </select></label
          >
          <label
            >Slug<input name="slug" required pattern="[a-z0-9]+(-[a-z0-9]+)*" :value="item?.slug"
          /></label>
          <label
            >Kapasitas tamu<input
              name="max_guests"
              max="100"
              required
              type="number"
              min="1"
              :value="item?.max_guests"
          /></label>
          <label
            >Tarif per malam (Rp)<input
              name="base_price"
              max="999999999999"
              required
              type="number"
              min="0"
              :value="item?.base_price"
          /></label>
          <label
            >Publikasi<select name="is_published" :value="item?.is_published ? '1' : '0'">
              <option value="0">Tidak tayang</option>
              <option value="1">Tayang</option>
            </select></label
          >
          <label
            >Fasilitas<input
              name="amenities"
              placeholder="AC, Wi-Fi"
              :value="item?.amenities?.join(', ')"
          /></label>
        </template>
        <label v-if="mode === 'transfer-ownership'"
          >Owner baru<select name="new_owner_id" required>
            <option value="">
              {{ options.length ? 'Pilih anggota aktif' : 'Tidak ada anggota aktif' }}
            </option>
            <option v-for="o in options" :key="o.id" :value="o.user?.id">
              {{ o.user?.name }} · {{ o.user?.email }}
            </option>
          </select></label
        >

        <label v-if="['tenants', 'properties', 'roles'].includes(mode)"
          >Nama<input v-model="formName" name="name" required
        /></label>
        <label v-if="['tenants', 'properties'].includes(mode)"
          >Slug<input name="slug" :value="item?.slug" required pattern="[a-z0-9]+(-[a-z0-9]+)*"
        /></label>
        <label v-if="(mode === 'tenants' && !item) || mode === 'owner-invitations'"
          >Email owner<input type="email" name="owner_email" required
        /></label>
        <label v-if="['properties', 'tenants'].includes(mode)"
          >Zona waktu
          <select name="timezone" required :value="item?.timezone || ''">
            <option value="">Pilih zona waktu</option>
            <option v-for="[value, labelZone] in zones" :key="value" :value="value">
              {{ labelZone }}
            </option>
          </select>
        </label>
        <template v-if="mode === 'properties'">
          <label>Kabupaten atau kota<input name="city" :value="item?.city" maxlength="100" /></label>
          <label>Provinsi<input name="province" :value="item?.province" maxlength="100" /></label>
          <label>Alamat<input name="address" :value="item?.address" /></label>
          <label>Kode pos<input name="postal_code" :value="item?.postal_code" /></label>
          <label
            >Check-in<input type="time" name="check_in_time" :value="item?.check_in_time?.slice(0, 5)"
          /></label>
          <label
            >Check-out<input
              type="time"
              name="check_out_time"
              :value="item?.check_out_time?.slice(0, 5)"
          /></label>
          <label>Kode<input name="code" :value="item?.code" required /></label>
          <label
            >Tipe<select name="type" :value="item?.type || 'villa'">
              <option v-for="type in types" :key="type">{{ type }}</option>
            </select></label
          >
          <label
            >Status<select name="status" :value="item?.status || 'draft'">
              <option>draft</option>
              <option>active</option>
              <option>inactive</option>
            </select></label
          >
        </template>
        <template v-if="mode === 'properties' || mode === 'tenants'"
          ><label>Email kontak<input name="email" type="email" :value="item?.email" /></label
          ><label>Telepon<input name="phone" :value="item?.phone" /></label
        ></template>
        <label v-if="['properties', 'roles', 'unitForm'].includes(mode)" class="stretch"
          >Deskripsi<textarea v-model="description" name="description" rows="2" />
        </label>
        <label v-if="mode === 'invite'">Email staf<input type="email" name="email" required /></label>
        <label v-if="['invite', 'unit'].includes(mode)"
          >{{ mode === 'invite' ? 'Role' : 'Properti' }}
          <select :name="mode === 'invite' ? 'role_id' : 'property_id'" required>
            <option value="">Pilih</option>
            <option v-for="o in options" :key="o.id" :value="o.id">{{ o.name }}</option>
          </select>
        </label>
        <label v-if="mode === 'assign'"
          >Cakupan<select v-model="scope">
            <option value="selected">Lokasi terpilih</option>
            <option v-if="access?.property_access === 'all'" value="all">Semua lokasi</option>
          </select></label
        >
        <fieldset
          v-if="['roles', 'staffRoles'].includes(mode) || (mode === 'assign' && scope === 'selected')"
        >
          <legend>{{ mode === 'roles' ? 'Izin' : mode === 'assign' ? 'Properti' : 'Role' }}</legend>
          <label v-for="o in options" :key="o.id"
            ><input v-model="selected" type="checkbox" :value="o.id" />{{ o.name }}</label
          >
        </fieldset>
        <p v-if="mode === 'unit'">
          Riwayat reservasi ikut terlihat oleh staf yang memiliki akses ke lokasi ini.
        </p>
        <UButton v-if="!draft" block type="submit" :loading="busy">{{
          warnings[mode] || mode.startsWith('booking/')
            ? 'Ya, lanjutkan'
            : mode === 'invite' || (mode === 'tenants' && !item) || mode === 'owner-invitations'
              ? 'Kirim undangan'
              : 'Simpan'
        }}</UButton>
      </form>
      <p v-if="issue" role="alert">{{ issue }}</p>
      <UButton block variant="ghost" :disabled="busy" @click="dialog?.close()">Tutup</UButton>
    </dialog>
  </ConsoleShell>
</template>
<style scoped>
nav,
label,
.bar {
  display: flex;
  gap: 12px;
  align-items: center;
  flex-wrap: wrap;
}
textarea,
select,
input:not([type='checkbox']) {
  border: 1px solid #c6d4c7;
  padding: 10px 16px;
  border-radius: 9px;
  background: white;
  max-width: 100%;
}
nav,
.bar {
  margin: 0 0 24px;
}
.bar {
  justify-content: space-between;
}
dialog {
  border: none;
  border-radius: 20px;
  margin: auto;
  padding: 26px;
  width: min(450px, 94vw);
  max-height: 88dvh;
  background: white;
  color: #162e22;
}
dialog::backdrop {
  background: #102a207a;
}
form {
  display: grid;
  gap: 14px;
  margin: 20px 0;
}
form > label {
  display: grid;
  gap: 5px;
}
dialog h2 {
  font-size: 20px;
  font-weight: 600;
}
fieldset {
  max-height: 34vh;
  overflow: auto;
}
fieldset label {
  padding: 5px;
}
summary {
  cursor: pointer;
}
pre {
  white-space: pre-wrap;
  overflow-wrap: anywhere;
  font-size: 13px;
}
p[role='alert'] {
  color: #a32929;
}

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
.primary,
.bar button,
dialog button[type='submit'] {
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
.primary:hover,
.bar button:hover,
dialog button[type='submit']:hover {
  background: var(--ink);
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
.list {
  padding: 0 22px;
}
.list:empty {
  display: none;
}
article:last-child {
  border-bottom: none;
}
article details {
  flex-basis: 100%;
  min-width: 0;
}
article button {
  font-size: 12px;
}
.bar h1 span {
  font-size: 14px;
  letter-spacing: 0;
  background: var(--soft);
  color: var(--accent);
  padding: 4px 10px;
  vertical-align: middle;
  border-radius: 10px;
}
nav {
  padding-top: 20px;
}
dialog {
  max-width: 100%;
  overflow-wrap: anywhere;
}
dialog form,
dialog label,
dialog fieldset,
dialog input,
dialog select {
  min-width: 0;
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
  .list {
    padding: 0 14px;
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
article button {
  border-radius: 8px;
}
@media (max-width: 480px) {
  article .property-icon {
    display: none;
  }
}

.bar p,
dialog p {
  color: var(--sub);
  font-size: 13px;
  margin-top: 6px;
}
dialog:has(.wide) {
  width: min(660px, 94vw);
}
form label,
fieldset,
form input,
form select,
textarea {
  min-width: 0;
}
form label {
  font-size: 13px;
  font-weight: 500;
}
form input,
form select,
textarea {
  font-weight: 400;
}
form .warn {
  padding: 14px;
  background: #fff4db;
  border-radius: 10px;
  color: #794710;
}
form p,
form button,
.stretch {
  grid-column: 1/-1;
}
fieldset label {
  border-bottom: 1px solid var(--line);
  padding: 10px;
}
@media (min-width: 600px) {
  .wide {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}
</style>
