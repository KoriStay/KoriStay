<script setup lang="ts">
const { slug, view, sections, full, intent, api, open } = useConsole()
// Komponen ini dipasang ulang setiap workspace berganti, jadi slug tetap selama hidupnya.
const tenant = slug.value
type Row = {
  id: string
  timezone?: string
  city?: string
  province?: string
  name?: string
  slug?: string
  status?: string
  event?: string
  created_at?: string
  code?: string
  type?: string
  property_id?: string | null
  actor?: { name: string }
  old_values?: object
  new_values?: object
  metadata?: object
}
type Page = { data: Row[]; meta: { last_page: number; total: number } }
const active = view
const result = ref<Page>()
const page = ref(1)
const message = ref('')
let generation = 0
async function show(key: string, number = 1) {
  const version = ++generation
  active.value = key
  page.value = number
  result.value = undefined
  message.value = 'Memuat…'
  try {
    const rows = await api<Page>((tenant ? 'erp/' : 'admin/') + key, { query: { page: number } }, tenant)
    if (generation !== version) return
    result.value = rows
    message.value = rows.data.length ? '' : 'Belum ada data.'
    const [target, action, label] = intent.value.split('|')
    if (target === key && action && label) {
      intent.value = ''
      edit(action, label)
    }
  } catch {
    if (generation === version) message.value = 'Data tidak tersedia. Periksa akses workspace Anda.'
  }
}
onBeforeUnmount(() => generation++)
watch(view, (key) => key !== summary.key && show(key), { immediate: true })
const dialog = ref<HTMLDialogElement>()
const mode = ref('')
const title = ref('')
const item = ref<Row>()
const options = ref<Row[]>([])
const issue = ref('')
const busy = ref(false)
const ready = ref(false)
const zones = [
  ['Asia/Jakarta', 'WIB · Jakarta'],
  ['Asia/Pontianak', 'WIB · Pontianak'],
  ['Asia/Makassar', 'WITA · Makassar'],
  ['Asia/Jayapura', 'WIT · Jayapura'],
] as const
async function allRows(key: string) {
  const rows: Row[] = []
  for (let i = 1; ; i++) {
    const res = await api<Page>('erp/' + key, { query: { page: i } }, tenant)
    rows.push(...res.data)
    if (i >= res.meta.last_page) return rows
  }
}
async function edit(action: string, label: string, row?: Row) {
  mode.value = action
  title.value = label
  item.value = row
  options.value = []
  issue.value = ''
  busy.value = true
  ready.value = false
  dialog.value?.showModal()
  try {
    if (action === 'unit') options.value = await allRows('properties')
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
  let method: 'POST' | 'PUT' = 'POST'
  if (action === 'tenants') {
    payload.country_code = 'ID'
    route = 'admin/tenants'
  }
  if (action === 'unit') {
    method = 'PUT'
    route = 'erp/units/' + id + '/property'
  }
  busy.value = true
  issue.value = ''
  try {
    await api(route, { method, body: payload }, tenant)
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
  <section class="max-w-6xl w-full mx-auto">
    <div class="bar">
      <strong>{{ sections.find((s) => s.key === active)?.name }} {{ result?.meta.total }}</strong>
      <UButton v-if="active === 'tenants'" @click="edit('tenants', 'Buat tenant dan undang owner')"
        >Buat tenant</UButton
      >
    </div>
    <p v-if="message" role="status">{{ message }}</p>
    <article v-for="row in result?.data" :key="row.id">
      <span>{{ row.name || row.event }}</span>
      <small>{{
        row.status || (row.created_at ? new Date(row.created_at).toLocaleString('id-ID') : '')
      }}</small>
      <UButton
        v-if="active === 'tenants' && row.status === 'active' && row.slug"
        variant="outline"
        @click="open(row.slug)"
        >Buka</UButton
      >
      <UButton
        v-if="active === 'units' && full && !row.property_id"
        variant="outline"
        @click="edit('unit', 'Kaitkan unit secara permanen', row)"
        >Kaitkan properti</UButton
      >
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
      <p>{{ item?.name }}</p>
      <form v-if="ready" @submit.prevent="save">
        <label v-if="mode === 'tenants'">Nama<input name="name" :value="item?.name" required /></label>
        <label v-if="mode === 'tenants'"
          >Slug<input name="slug" :value="item?.slug" required pattern="[a-z0-9]+(-[a-z0-9]+)*"
        /></label>
        <label v-if="mode === 'tenants'"
          >Email owner<input type="email" name="owner_email" required
        /></label>
        <label v-if="mode === 'tenants'"
          >Zona waktu
          <select name="timezone" required :value="item?.timezone || ''">
            <option value="">Pilih zona waktu</option>
            <option v-for="[value, labelZone] in zones" :key="value" :value="value">
              {{ labelZone }}
            </option>
          </select>
        </label>
        <label v-if="mode === 'unit'"
          >Properti
          <select name="property_id" required>
            <option value="">Pilih</option>
            <option v-for="o in options" :key="o.id" :value="o.id">{{ o.name }}</option>
          </select>
        </label>
        <p v-if="mode === 'unit'">
          Riwayat reservasi ikut terlihat oleh staf yang memiliki akses ke lokasi ini.
        </p>
        <UButton block type="submit" :loading="busy">{{
          mode === 'tenants' ? 'Kirim undangan' : 'Simpan'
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
nav {
  margin: 24px 0;
}
.bar {
  margin-bottom: 12px;
}
.bar {
  justify-content: space-between;
}
article {
  background: white;
  border: 1px solid var(--ks-line);
  border-top-width: 0;
  padding: 14px 20px;
  overflow-wrap: anywhere;
}
article:first-of-type {
  border-top-width: 1px;
  border-radius: 12px 12px 0 0;
}
article:last-of-type {
  border-radius: 0 0 12px 12px;
}
article:only-of-type {
  border-radius: 12px;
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
