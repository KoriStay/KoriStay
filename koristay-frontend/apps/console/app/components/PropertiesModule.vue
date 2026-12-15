<script setup lang="ts">
import * as z from 'zod'
import type { DropdownMenuItem, FormSubmitEvent, TableColumn } from '@nuxt/ui'

type Property = {
  id: string
  name: string
  code?: string
  slug?: string
  type?: string
  status?: string
  timezone?: string
  city?: string | null
  province?: string | null
  address?: string | null
  postal_code?: string | null
  email?: string | null
  phone?: string | null
  description?: string | null
  check_in_time?: string | null
  check_out_time?: string | null
}
type Page = { data: Property[]; meta: { total: number } }

const { slug, access, full, intent, can, api } = useConsole()
const toast = useToast()
// Dipasang ulang setiap workspace berganti. Respons yang tiba setelah itu dibuang.
const tenant = slug.value
let generation = 0
onBeforeUnmount(() => generation++)

const types = [
  { label: 'Villa', value: 'villa' },
  { label: 'Hotel', value: 'hotel' },
  { label: 'Resort', value: 'resort' },
  { label: 'Apartemen', value: 'apartment' },
  { label: 'Guest house', value: 'guest_house' },
  { label: 'Lainnya', value: 'other' },
]
const statuses = [
  { label: 'Draf', value: 'draft', color: 'neutral' as const },
  { label: 'Aktif', value: 'active', color: 'success' as const },
  { label: 'Nonaktif', value: 'inactive', color: 'warning' as const },
]
const zones = [
  { label: 'WIB · Jakarta', value: 'Asia/Jakarta' },
  { label: 'WIB · Pontianak', value: 'Asia/Pontianak' },
  { label: 'WITA · Makassar', value: 'Asia/Makassar' },
  { label: 'WIT · Jayapura', value: 'Asia/Jayapura' },
]
const label = (list: { label: string; value: string }[], value?: string) =>
  list.find((x) => x.value === value)?.label || value || '—'

const search = ref('')
const status = ref('all')
const type = ref('all')
const page = ref(1)
const rows = ref<Property[]>([])
const total = ref(0)
const loading = ref(true)
const failed = ref(false)

async function load() {
  const version = ++generation
  loading.value = true
  failed.value = false
  const query: Record<string, unknown> = { page: page.value }
  if (search.value.trim()) query.search = search.value.trim()
  if (status.value !== 'all') query.status = status.value
  if (type.value !== 'all') query.type = type.value
  try {
    const res = await api<Page>('erp/properties', { query }, tenant)
    if (version !== generation) return
    rows.value = res.data
    total.value = res.meta.total
  } catch {
    if (version !== generation) return
    rows.value = []
    total.value = 0
    failed.value = true
  } finally {
    if (version === generation) loading.value = false
  }
}
let timer: ReturnType<typeof setTimeout>
watch(search, () => {
  clearTimeout(timer)
  timer = setTimeout(() => (page.value === 1 ? load() : (page.value = 1)), 300)
})
watch([status, type], () => (page.value === 1 ? load() : (page.value = 1)))
watch(page, load)
onBeforeUnmount(() => clearTimeout(timer))
const filtered = computed(() => !!search.value.trim() || status.value !== 'all' || type.value !== 'all')

const mayCreate = computed(
  () => can('properties.create') && (full.value || access.value?.property_access === 'all'),
)
// Di layar sempit hanya nama, status dan aksi yang tampil. Lokasi pindah ke bawah nama.
const wide = { th: 'hidden md:table-cell', td: 'hidden md:table-cell' }
const place = (row: Property) => [row.city, row.province].filter(Boolean).join(', ')
const columns = computed<TableColumn<Property>[]>(() => [
  { accessorKey: 'name', header: 'Properti' },
  { accessorKey: 'type', header: 'Tipe', meta: { class: wide } },
  { id: 'location', header: 'Lokasi', meta: { class: wide } },
  { accessorKey: 'timezone', header: 'Zona waktu', meta: { class: wide } },
  { accessorKey: 'status', header: 'Status' },
  ...(can('properties.update') || can('properties.delete')
    ? [{ id: 'actions', header: () => h('span', { class: 'sr-only' }, 'Aksi') }]
    : []),
])
function actions(row: Property): DropdownMenuItem[][] {
  const list: DropdownMenuItem[][] = []
  if (can('properties.update'))
    list.push([{ label: 'Ubah', icon: 'i-lucide-pencil', onSelect: () => edit(row) }])
  if (can('properties.delete'))
    list.push([
      {
        label: 'Arsipkan',
        icon: 'i-lucide-archive',
        color: 'error',
        onSelect: () => (removing.value = row),
      },
    ])
  return list
}

const text = (max: number) =>
  z
    .string()
    .trim()
    .max(max, 'Maksimal ' + max + ' karakter')
const time = z.union([
  z.literal(''),
  z.string().regex(/^([01]\d|2[0-3]):[0-5]\d$/, 'Gunakan format JJ:MM'),
])
const schema = z.object({
  name: text(255).min(1, 'Nama wajib diisi'),
  code: text(30).regex(/^[a-zA-Z0-9][a-zA-Z0-9_-]*$/, 'Huruf, angka, garis bawah atau tanda hubung'),
  slug: text(150).regex(/^[a-z0-9]+(-[a-z0-9]+)*$/, 'Huruf kecil, angka dan tanda hubung'),
  type: z.string().min(1),
  status: z.string().min(1),
  timezone: z.string(),
  city: text(100),
  province: text(100),
  address: text(2000),
  postal_code: text(20),
  email: z.union([z.literal(''), z.email('Email tidak valid')]),
  phone: text(30),
  check_in_time: time,
  check_out_time: time,
  description: text(10000),
})
type Form = z.output<typeof schema>
const blank = (): Form => ({
  name: '',
  code: '',
  slug: '',
  type: 'villa',
  status: 'draft',
  timezone: '',
  city: '',
  province: '',
  address: '',
  postal_code: '',
  email: '',
  phone: '',
  check_in_time: '',
  check_out_time: '',
  description: '',
})
const optional = [
  'city',
  'province',
  'address',
  'postal_code',
  'email',
  'phone',
  'check_in_time',
  'check_out_time',
  'description',
] as const
const state = reactive<Form>(blank())
const open = ref(false)
const editing = ref<Property>()
const saving = ref(false)
const issue = ref('')
const form = useTemplateRef('form')
const slugTouched = ref(false)

function create() {
  editing.value = undefined
  Object.assign(state, blank())
  slugTouched.value = false
  issue.value = ''
  open.value = true
}
function edit(row: Property) {
  editing.value = row
  const next = blank()
  for (const key of Object.keys(next) as (keyof Form)[]) next[key] = row[key] ?? next[key]
  Object.assign(state, next)
  slugTouched.value = true
  issue.value = ''
  open.value = true
}
watch(
  () => state.name,
  (name) => {
    if (!slugTouched.value)
      state.slug = name
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-|-$/g, '')
  },
)
async function save(event: FormSubmitEvent<Form>) {
  const body: Record<string, unknown> = { ...event.data }
  for (const key of optional) body[key] = body[key] || null
  if (!body.timezone) delete body.timezone
  if (!editing.value) body.country_code = 'ID'
  saving.value = true
  issue.value = ''
  try {
    await api(
      'erp/properties' + (editing.value ? '/' + editing.value.id : ''),
      { method: editing.value ? 'PATCH' : 'POST', body },
      tenant,
    )
    open.value = false
    toast.add({
      title: editing.value ? 'Properti diperbarui' : 'Properti ditambahkan',
      icon: 'i-lucide-check',
      color: 'success',
    })
    await load()
  } catch (err) {
    const { statusCode, data } = err as { statusCode?: number; data?: { data?: { fields?: string[] } } }
    const fields = (data?.data?.fields || []).filter((name) => name in state)
    if (statusCode === 422 && fields.length) {
      form.value?.setErrors(
        fields.map((name) => ({
          name,
          message: ['code', 'slug'].includes(name)
            ? 'Sudah dipakai properti lain'
            : 'Nilai tidak diterima',
        })),
      )
      issue.value = 'Periksa isian yang ditandai.'
    } else
      issue.value =
        statusCode === 403
          ? 'Perubahan di luar izin atau cakupan properti Anda.'
          : statusCode === 404
            ? 'Properti tidak lagi tersedia.'
            : 'Perubahan gagal disimpan. Coba lagi.'
  } finally {
    saving.value = false
  }
}

const removing = ref<Property>()
const removeIssue = ref('')
watch(removing, () => (removeIssue.value = ''))
async function remove() {
  saving.value = true
  removeIssue.value = ''
  try {
    await api('erp/properties/' + removing.value!.id, { method: 'DELETE' }, tenant)
    removing.value = undefined
    toast.add({ title: 'Properti diarsipkan', icon: 'i-lucide-archive', color: 'success' })
    if (rows.value.length === 1 && page.value > 1) page.value--
    else await load()
  } catch (err) {
    const code = (err as { statusCode?: number }).statusCode
    removeIssue.value =
      code === 409
        ? 'Properti masih memiliki unit. Pindahkan atau hapus unitnya lebih dulu.'
        : code === 403
          ? 'Anda tidak memiliki izin mengarsipkan properti ini.'
          : 'Properti gagal diarsipkan. Coba lagi.'
  } finally {
    saving.value = false
  }
}

onMounted(async () => {
  const wanted = intent.value.startsWith('properties|')
  if (wanted) intent.value = ''
  await load()
  if (wanted && mayCreate.value) create()
})
</script>

<template>
  <div class="grid gap-4 max-w-6xl w-full mx-auto">
    <div class="flex flex-wrap items-center gap-3">
      <UInput
        v-model="search"
        icon="i-lucide-search"
        placeholder="Cari nama, kode atau slug"
        aria-label="Cari properti"
        maxlength="100"
        class="w-full sm:w-72"
      />
      <USelect
        v-model="status"
        :items="[{ label: 'Semua status', value: 'all' }, ...statuses]"
        aria-label="Status"
        class="w-40"
      />
      <USelect
        v-model="type"
        :items="[{ label: 'Semua tipe', value: 'all' }, ...types]"
        aria-label="Tipe"
        class="w-40"
      />
      <UButton v-if="mayCreate" icon="i-lucide-plus" class="ms-auto" @click="create"
        >Tambah properti</UButton
      >
    </div>

    <UAlert
      v-if="failed"
      color="error"
      variant="subtle"
      icon="i-lucide-triangle-alert"
      title="Properti tidak dapat dimuat"
      description="Periksa koneksi atau akses workspace Anda."
      :actions="[{ label: 'Coba lagi', color: 'neutral', variant: 'outline', onClick: load }]"
    />

    <div v-else class="rounded-xl border border-default bg-default overflow-hidden">
      <UTable :data="rows" :columns="columns" :loading="loading" class="w-full">
        <template #name-cell="{ row }">
          <div class="grid">
            <span class="font-medium text-highlighted">{{ row.original.name }}</span>
            <span v-if="row.original.code" class="text-xs text-muted">{{ row.original.code }}</span>
            <span v-if="place(row.original)" class="text-xs text-muted md:hidden">{{
              place(row.original)
            }}</span>
          </div>
        </template>
        <template #type-cell="{ row }">{{ label(types, row.original.type) }}</template>
        <template #location-cell="{ row }">{{ place(row.original) || '—' }}</template>
        <template #timezone-cell="{ row }">{{
          label(zones, row.original.timezone).split(' · ')[0]
        }}</template>
        <template #status-cell="{ row }">
          <UBadge
            variant="subtle"
            :color="statuses.find((s) => s.value === row.original.status)?.color || 'neutral'"
            >{{ label(statuses, row.original.status) }}</UBadge
          >
        </template>
        <template #actions-cell="{ row }">
          <div class="flex justify-end">
            <UDropdownMenu :items="actions(row.original)" :content="{ align: 'end' }">
              <UButton
                icon="i-lucide-ellipsis"
                color="neutral"
                variant="ghost"
                :aria-label="'Aksi untuk ' + row.original.name"
              />
            </UDropdownMenu>
          </div>
        </template>
        <template #empty>
          <div class="py-10 grid gap-2 justify-items-center text-center">
            <UIcon name="i-lucide-building-2" class="size-8 text-dimmed" />
            <p class="font-medium text-highlighted">
              {{ filtered ? 'Tidak ada properti yang cocok' : 'Belum ada properti' }}
            </p>
            <p class="text-sm text-muted max-w-sm">
              {{
                filtered
                  ? 'Ubah kata kunci atau filter.'
                  : mayCreate
                    ? 'Tambahkan properti pertama untuk mulai mengatur unit dan staf.'
                    : 'Properti muncul di sini setelah owner menugaskan Anda.'
              }}
            </p>
          </div>
        </template>
      </UTable>
    </div>

    <div v-if="total > 20" class="flex flex-wrap items-center justify-between gap-3">
      <p class="text-sm text-muted">{{ total.toLocaleString('id-ID') }} properti</p>
      <UPagination v-model:page="page" :total="total" :items-per-page="20" />
    </div>
    <p v-else-if="!failed && !loading" class="text-sm text-muted">
      {{ total.toLocaleString('id-ID') }} properti
    </p>

    <USlideover
      v-model:open="open"
      :title="editing ? 'Ubah properti' : 'Tambah properti'"
      :description="editing ? editing.name : 'Properti baru dimulai sebagai draf.'"
      :dismissible="!saving"
    >
      <template #body>
        <UForm
          id="property-form"
          ref="form"
          :schema="schema"
          :state="state"
          class="grid gap-4 sm:grid-cols-2"
          @submit="save"
        >
          <UFormField name="name" label="Nama" required class="sm:col-span-2">
            <UInput v-model="state.name" class="w-full" />
          </UFormField>
          <UFormField name="code" label="Kode" required description="Kode internal, misal UBD.">
            <UInput v-model="state.code" class="w-full" />
          </UFormField>
          <UFormField name="slug" label="Slug" required description="Dipakai di alamat web.">
            <UInput v-model="state.slug" class="w-full" @input="slugTouched = true" />
          </UFormField>
          <UFormField name="type" label="Tipe" required>
            <USelect v-model="state.type" :items="types" class="w-full" />
          </UFormField>
          <UFormField name="status" label="Status" required>
            <USelect v-model="state.status" :items="statuses" class="w-full" />
          </UFormField>

          <USeparator class="sm:col-span-2" label="Lokasi" />
          <UFormField name="address" label="Alamat" class="sm:col-span-2">
            <UTextarea v-model="state.address" :rows="2" class="w-full" />
          </UFormField>
          <UFormField name="city" label="Kabupaten atau kota">
            <UInput v-model="state.city" class="w-full" />
          </UFormField>
          <UFormField name="province" label="Provinsi">
            <UInput v-model="state.province" class="w-full" />
          </UFormField>
          <UFormField name="postal_code" label="Kode pos">
            <UInput v-model="state.postal_code" class="w-full" />
          </UFormField>
          <UFormField name="timezone" label="Zona waktu" :required="!!editing">
            <USelect
              v-model="state.timezone"
              :items="zones"
              :placeholder="editing ? 'Pilih zona waktu' : 'Ikuti workspace'"
              class="w-full"
            />
          </UFormField>

          <USeparator class="sm:col-span-2" label="Operasional dan kontak" />
          <UFormField name="check_in_time" label="Jam check-in">
            <UInput v-model="state.check_in_time" type="time" class="w-full" />
          </UFormField>
          <UFormField name="check_out_time" label="Jam check-out">
            <UInput v-model="state.check_out_time" type="time" class="w-full" />
          </UFormField>
          <UFormField name="email" label="Email properti">
            <UInput v-model="state.email" type="email" class="w-full" />
          </UFormField>
          <UFormField name="phone" label="Telepon">
            <UInput v-model="state.phone" type="tel" class="w-full" />
          </UFormField>
          <UFormField name="description" label="Deskripsi" class="sm:col-span-2">
            <UTextarea v-model="state.description" :rows="3" class="w-full" />
          </UFormField>
        </UForm>
      </template>
      <template #footer>
        <p v-if="issue" role="alert" class="text-sm text-error me-auto">{{ issue }}</p>
        <UButton
          color="neutral"
          variant="outline"
          :disabled="saving"
          class="ms-auto"
          @click="open = false"
          >Batal</UButton
        >
        <UButton type="submit" form="property-form" :loading="saving">Simpan</UButton>
      </template>
    </USlideover>

    <UModal
      :open="!!removing"
      title="Arsipkan properti?"
      :description="
        (removing?.name || '') +
        ' akan diarsipkan dan penugasan stafnya dihapus. Kode dan slug tetap dicadangkan.'
      "
      :dismissible="!saving"
      :ui="{ footer: 'justify-end' }"
      @update:open="(value) => value || (removing = undefined)"
    >
      <template v-if="removeIssue" #body>
        <p role="alert" class="text-sm text-error">{{ removeIssue }}</p>
      </template>
      <template #footer>
        <UButton color="neutral" variant="outline" :disabled="saving" @click="removing = undefined"
          >Batal</UButton
        >
        <UButton color="error" :loading="saving" @click="remove">Arsipkan</UButton>
      </template>
    </UModal>
  </div>
</template>
