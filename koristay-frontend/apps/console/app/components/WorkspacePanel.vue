<script setup lang="ts">
const props = defineProps<{ spaces: { slug: string; name: string }[]; admin: boolean }>()
type Section = { name: string; key: string; permission: string }
type Row = {
  id: string
  timezone?: string
  city?: string
  province?: string
  name?: string
  slug?: string
  user?: { name: string }
  email?: string
  guest_name?: string
  status?: string
  event?: string
  created_at?: string
  permissions?: string[]
  roles?: Row[]
  code?: string
  type?: string
  property_id?: string | null
  actor?: { name: string }
  old_values?: object
  new_values?: object
  metadata?: object
}
type Page = { data: Row[]; meta: { last_page: number; total: number } }
type Workspace = {
  permissions: string[]
  is_owner: boolean
  is_super_admin: boolean
  property_access: string
}
const sections: Section[] = [
  { name: 'Properti', key: 'properties', permission: 'properties.view' },
  { name: 'Unit', key: 'units', permission: 'units.view' },
  { name: 'Reservasi', key: 'bookings', permission: 'bookings.view' },
  { name: 'Staf', key: 'staff', permission: 'staff.view' },
  { name: 'Undangan', key: 'staff/invitations', permission: 'staff.view' },
  { name: 'Role', key: 'roles', permission: 'roles.view' },
  { name: 'Aktivitas', key: 'activity-logs', permission: 'activity-logs.view' },
]
const slug = ref('')
const active = ref('')
const access = ref<Workspace>()
const full = computed(() => access.value?.is_owner || access.value?.is_super_admin)
function can(permission: string) {
  return full.value || access.value?.permissions.includes(permission)
}
const choices = computed(() =>
  slug.value
    ? sections.filter((s) => can(s.permission))
    : [{ name: 'Tenant', key: 'tenants' }, sections[6]!],
)
const result = ref<Page>()
const page = ref(1)
const message = ref('')
let generation = 0
const headers = () => ({ 'X-Tenant': slug.value })
async function show(key: string, number = 1) {
  const version = ++generation
  active.value = key
  page.value = number
  result.value = undefined
  message.value = 'Memuat…'
  try {
    const scope = slug.value ? 'erp' : 'admin'
    const rows = await $fetch<Page>('/api/' + scope + '/' + key, {
      headers: headers(),
      query: { page: number },
      retry: 0,
    })
    if (generation !== version) return
    result.value = rows
    message.value = rows.data.length ? '' : 'Belum ada data.'
  } catch {
    if (generation === version) message.value = 'Data tidak tersedia. Periksa akses workspace Anda.'
  }
}
async function open(value: string) {
  const version = ++generation
  slug.value = value
  access.value = undefined
  active.value = ''
  result.value = undefined
  message.value = 'Membuka workspace…'
  if (value) {
    try {
      const { data } = await $fetch<{ data: Workspace }>('/api/erp/workspace', {
        headers: headers(),
        retry: 0,
      })
      if (version !== generation) return
      access.value = data
    } catch {
      if (version === generation) message.value = 'Workspace tidak tersedia.'
      return
    }
  }
  if (choices.value.length) await show(choices.value[0]!.key)
  else message.value = 'Belum ada modul yang dapat diakses.'
}
watch(
  () => props.spaces,
  () => {
    if (props.admin || props.spaces.length) open(props.admin ? '' : props.spaces[0]!.slug)
  },
  { immediate: true },
)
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
async function allRows(key: string) {
  const rows: Row[] = []
  for (let i = 1; ; i++) {
    const res = await $fetch<Page>('/api/erp/' + key, { headers: headers(), query: { page: i } })
    rows.push(...res.data)
    if (i >= res.meta.last_page) return rows
  }
}
async function edit(action: string, label: string, row?: Row) {
  mode.value = action
  title.value = label
  item.value = row
  selected.value = []
  options.value = []
  issue.value = ''
  busy.value = true
  ready.value = false
  dialog.value?.showModal()
  try {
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
  } catch {
    issue.value = 'Tidak dapat memuat pilihan. Periksa izin Anda.'
  } finally {
    busy.value = false
  }
}
async function save(e: Event) {
  const payload: Record<string, unknown> = Object.fromEntries(new FormData(e.target as HTMLFormElement))
  const id = item.value?.id
  const action = mode.value
  let route = 'erp/' + action
  let method: 'POST' | 'PUT' | 'PATCH' = 'POST'
  if (action === 'tenants' || action === 'properties') payload.country_code = 'ID'
  if (action === 'tenants') route = 'admin/tenants'
  if (action === 'invite') route = 'erp/staff/invitations'
  if (action === 'roles') payload.permissions = selected.value
  if (id && ['properties', 'roles'].includes(action)) {
    method = 'PATCH'
    route += '/' + id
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
    await show(active.value, page.value)
  } catch (err) {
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
</script>
<template>
  <section v-if="admin || spaces.length">
    <label
      >Workspace
      <select :value="slug" @change="open(($event.target as HTMLSelectElement).value)">
        <option v-if="admin" value="">Administrasi platform</option>
        <option v-if="slug && !spaces.some((s) => s.slug === slug)" :value="slug">{{ slug }}</option>
        <option v-for="space in spaces" :key="space.slug" :value="space.slug">{{ space.name }}</option>
      </select>
    </label>
    <nav>
      <UButton
        v-for="s in choices"
        :key="s.key"
        :variant="active === s.key ? 'solid' : 'ghost'"
        @click="show(s.key)"
        >{{ s.name }}</UButton
      >
    </nav>
    <div class="bar">
      <strong>{{ choices.find((s) => s.key === active)?.name }} {{ result?.meta.total }}</strong>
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
    <p v-if="message" role="status">{{ message }}</p>
    <article v-for="row in result?.data" :key="row.id">
      <span>{{ row.name || row.event || row.user?.name || row.guest_name || row.email }}</span>
      <small>{{
        row.status ||
        (row.permissions
          ? row.permissions.length + ' izin'
          : row.created_at
            ? new Date(row.created_at).toLocaleString('id-ID')
            : '')
      }}</small>
      <UButton
        v-if="active === 'tenants' && row.status === 'active' && row.slug"
        variant="outline"
        @click="open(row.slug)"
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
      <details v-if="row.event">
        <summary>Detail</summary>
        <pre>{{
          JSON.stringify(
            {
              pelaku: row.actor?.name || 'Sistem / publik',
              properti: row.property_id,
              sebelum: row.old_values,
              sesudah: row.new_values,
              metadata: row.metadata,
            },
            null,
            2,
          )
        }}</pre>
      </details>
    </article>
    <nav v-if="result && result.meta.last_page > 1">
      <UButton :disabled="page <= 1" @click="show(active, page - 1)">Sebelumnya</UButton>
      {{ page }} / {{ result.meta.last_page }}
      <UButton :disabled="page >= result.meta.last_page" @click="show(active, page + 1)"
        >Berikutnya</UButton
      >
    </nav>
    <dialog ref="dialog" aria-labelledby="formTitle" @cancel="busy && $event.preventDefault()">
      <h2 id="formTitle">{{ title }}</h2>
      <p>{{ item?.user?.name || item?.guest_name || item?.name }}</p>
      <form v-if="ready" @submit.prevent="save">
        <label v-if="['tenants', 'properties', 'roles'].includes(mode)"
          >Nama<input name="name" :value="item?.name" required
        /></label>
        <label v-if="['tenants', 'properties'].includes(mode)"
          >Slug<input name="slug" :value="item?.slug" required pattern="[a-z0-9]+(-[a-z0-9]+)*"
        /></label>
        <label v-if="mode === 'tenants'"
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
        <UButton block type="submit" :loading="busy">{{
          mode.startsWith('booking/')
            ? 'Ya, lanjutkan'
            : mode === 'invite' || mode === 'tenants'
              ? 'Kirim undangan'
              : 'Simpan'
        }}</UButton>
      </form>
      <p v-if="issue" role="alert">{{ issue }}</p>
      <UButton block variant="ghost" :disabled="busy" @click="dialog?.close()">Tutup</UButton>
    </dialog>
  </section>
</template>
<style scoped>
nav,
article,
label,
.bar {
  display: flex;
  gap: 12px;
  align-items: center;
  flex-wrap: wrap;
}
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
  margin: 24px 0;
}
.bar {
  justify-content: space-between;
}
article {
  border-bottom: 1px solid #d8e2db;
  padding: 16px 0;
  overflow-wrap: anywhere;
}
small {
  margin-left: auto;
  color: #4a6055;
}
dialog {
  border: none;
  border-radius: 20px;
  margin: auto;
  padding: 26px;
  width: min(420px, 94vw);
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
h2,
strong {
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
</style>
