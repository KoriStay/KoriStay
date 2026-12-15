<script setup lang="ts">
import type { DropdownMenuItem, TableColumn } from '@nuxt/ui'

type Named = { id: string; name: string }
type Unit = {
  id: number
  name: string
  slug?: string
  description?: string | null
  base_price?: number
  max_guests?: number
  amenities?: string[] | null
  is_published?: boolean
  property_id?: string | null
}

const { full, access, can } = useConsole()
const toast = useToast()
const place = ref('all')
const { rows, total, page, loading, failed, load, reload, refresh, all, send } = useWorkspaceList<Unit>(
  'erp/units',
  () => (place.value === 'all' ? {} : { property: place.value }),
)
watch(place, refresh)

// Nama properti hanya tersedia bila role punya properties.view.
const properties = ref<Named[]>([])
onMounted(async () => {
  if (!can('properties.view')) return
  try {
    properties.value = await all<Named>('erp/properties')
  } catch {
    // Tabel tetap berguna tanpa nama properti.
  }
})
const propertyName = (id?: string | null) =>
  properties.value.find((p) => p.id === id)?.name || 'Properti terkait'
const money = (value?: number) =>
  value === undefined || value === null ? '—' : 'Rp' + value.toLocaleString('id-ID')
const everywhere = computed(() => full.value || access.value?.property_access === 'all')
// Staf dengan properti terpilih wajib memilih properti, jadi butuh daftar properti untuk membuat unit.
const mayCreate = computed(
  () => can('units.create') && (everywhere.value || properties.value.length > 0),
)
// Mengaitkan unit lama membuka riwayat reservasinya bagi staf lokasi itu, jadi hanya owner dan super admin.
const mayLink = computed(() => full.value && properties.value.length > 0)

const wide = { th: 'hidden md:table-cell', td: 'hidden md:table-cell' }
const columns = computed<TableColumn<Unit>[]>(() => [
  { accessorKey: 'name', header: 'Unit' },
  { accessorKey: 'property_id', header: 'Properti' },
  { accessorKey: 'base_price', header: 'Harga dasar', meta: { class: wide } },
  { accessorKey: 'max_guests', header: 'Kapasitas', meta: { class: wide } },
  { accessorKey: 'is_published', header: 'Website', meta: { class: wide } },
  ...(can('units.update') || can('units.delete') || mayLink.value
    ? [{ id: 'actions', header: () => h('span', { class: 'sr-only' }, 'Aksi') }]
    : []),
])
function actions(row: Unit): DropdownMenuItem[][] {
  const main: DropdownMenuItem[] = []
  if (can('units.update'))
    main.push({ label: 'Ubah', icon: 'i-lucide-pencil', onSelect: () => edit(row) })
  if (mayLink.value && !row.property_id)
    main.push({ label: 'Kaitkan ke properti', icon: 'i-lucide-link', onSelect: () => link(row) })
  const danger: DropdownMenuItem[] = can('units.delete')
    ? [
        {
          label: 'Hapus',
          icon: 'i-lucide-trash-2',
          color: 'error',
          onSelect: () => (removing.value = row),
        },
      ]
    : []
  return [main, danger].filter((group) => group.length)
}

const blank = () => ({
  name: '',
  slug: '',
  property_id: undefined as string | undefined,
  base_price: undefined as number | undefined,
  max_guests: 2,
  is_published: true,
  description: '',
  amenities: [] as string[],
})
const state = reactive(blank())
const errors = reactive({
  name: '',
  slug: '',
  property_id: '',
  base_price: '',
  max_guests: '',
  amenities: '',
})
const open = ref(false)
const editing = ref<Unit>()
const saving = ref(false)
const issue = ref('')
const slugTouched = ref(false)
function begin(row?: Unit) {
  editing.value = row
  Object.assign(
    state,
    blank(),
    row && {
      name: row.name,
      slug: row.slug || '',
      base_price: row.base_price,
      max_guests: row.max_guests ?? 2,
      is_published: row.is_published ?? true,
      description: row.description || '',
      amenities: [...(row.amenities || [])],
    },
  )
  for (const key of Object.keys(errors) as (keyof typeof errors)[]) errors[key] = ''
  slugTouched.value = !!row
  issue.value = ''
  open.value = true
}
const create = () => begin()
const edit = (row: Unit) => begin(row)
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
const messages: Record<string, string> = {
  name: 'Nama tidak diterima',
  slug: 'Slug sudah dipakai unit lain',
  property_id: 'Properti tidak tersedia untuk Anda',
  base_price: 'Harga tidak diterima',
  max_guests: 'Kapasitas harus 1 sampai 100',
  amenities: 'Fasilitas tidak diterima',
}
async function save() {
  const whole = (value: unknown) => typeof value === 'number' && Number.isInteger(value)
  errors.name = state.name.trim() ? '' : 'Nama wajib diisi'
  errors.slug = /^[a-z0-9]+(-[a-z0-9]+)*$/.test(state.slug) ? '' : 'Huruf kecil, angka dan tanda hubung'
  errors.property_id = !editing.value && !everywhere.value && !state.property_id ? 'Pilih properti' : ''
  errors.base_price =
    whole(state.base_price) && state.base_price! >= 0 ? '' : 'Isi harga dalam rupiah tanpa desimal'
  errors.max_guests =
    whole(state.max_guests) && state.max_guests >= 1 && state.max_guests <= 100
      ? ''
      : messages.max_guests!
  errors.amenities = ''
  if (Object.values(errors).some(Boolean)) return
  const body: Record<string, unknown> = {
    name: state.name.trim(),
    slug: state.slug,
    base_price: state.base_price,
    max_guests: state.max_guests,
    is_published: state.is_published,
    description: state.description.trim() || null,
    amenities: state.amenities.length ? state.amenities : null,
  }
  if (!editing.value && state.property_id) body.property_id = state.property_id
  saving.value = true
  issue.value = ''
  try {
    await send(
      'erp/units' + (editing.value ? '/' + editing.value.id : ''),
      editing.value ? 'PATCH' : 'POST',
      body,
    )
    open.value = false
    toast.add({
      title: editing.value ? 'Unit diperbarui' : 'Unit ditambahkan',
      icon: 'i-lucide-check',
      color: 'success',
    })
    await load()
  } catch (err) {
    const code = errorStatus(err)
    const fields = errorFields(err).filter((name) => name in errors) as (keyof typeof errors)[]
    if (code === 422 && fields.length) {
      for (const name of fields) errors[name] = messages[name]!
      issue.value = 'Periksa isian yang ditandai.'
    } else
      issue.value =
        code === 403
          ? 'Perubahan ini di luar izin Anda.'
          : code === 404
            ? 'Unit tidak lagi tersedia untuk Anda.'
            : 'Unit gagal disimpan. Coba lagi.'
  } finally {
    saving.value = false
  }
}

const removing = ref<Unit>()
const removeIssue = ref('')
watch(removing, () => (removeIssue.value = ''))
async function remove() {
  saving.value = true
  removeIssue.value = ''
  try {
    await send('erp/units/' + removing.value!.id, 'DELETE')
    removing.value = undefined
    toast.add({ title: 'Unit dihapus', icon: 'i-lucide-trash-2', color: 'success' })
    await reload(true)
  } catch (err) {
    const code = errorStatus(err)
    removeIssue.value =
      code === 409
        ? 'Unit ini sudah punya reservasi, jadi tidak bisa dihapus. Ubah unit menjadi belum terbit supaya tidak tampil di website.'
        : code === 403
          ? 'Anda tidak memiliki izin menghapus unit.'
          : 'Unit gagal dihapus. Coba lagi.'
  } finally {
    saving.value = false
  }
}

const linking = ref<Unit>()
const chosen = ref<string>()
const linkIssue = ref('')
function link(row: Unit) {
  chosen.value = undefined
  linkIssue.value = ''
  linking.value = row
}
async function saveLink() {
  if (!chosen.value) {
    linkIssue.value = 'Pilih properti lebih dulu.'
    return
  }
  saving.value = true
  linkIssue.value = ''
  try {
    await send('erp/units/' + linking.value!.id + '/property', 'PUT', { property_id: chosen.value })
    linking.value = undefined
    toast.add({ title: 'Unit dikaitkan ke properti', icon: 'i-lucide-check', color: 'success' })
    await load()
  } catch (err) {
    const code = errorStatus(err)
    linkIssue.value =
      code === 409
        ? 'Unit ini sudah dikaitkan ke properti lain.'
        : code === 403
          ? 'Hanya owner dan super admin yang dapat mengaitkan unit.'
          : code === 404
            ? 'Unit atau properti tidak lagi tersedia.'
            : 'Unit gagal dikaitkan. Coba lagi.'
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <div class="grid gap-4 max-w-6xl w-full mx-auto">
    <div class="flex flex-wrap items-center gap-3">
      <USelect
        v-if="properties.length"
        v-model="place"
        :items="[
          { label: 'Semua properti', value: 'all' },
          ...properties.map((p) => ({ label: p.name, value: p.id })),
        ]"
        aria-label="Properti"
        class="w-56"
      />
      <UButton v-if="mayCreate" icon="i-lucide-plus" class="ms-auto" @click="create"
        >Tambah unit</UButton
      >
    </div>

    <ListCard
      v-model:page="page"
      :total="total"
      :loading="loading"
      :failed="failed"
      noun="unit"
      @retry="load"
    >
      <UTable :data="rows" :columns="columns" :loading="loading" class="w-full">
        <template #name-cell="{ row }">
          <div class="grid">
            <span class="font-medium text-highlighted">{{ row.original.name }}</span>
            <span class="text-xs text-muted md:hidden"
              >{{ money(row.original.base_price) }} · {{ row.original.max_guests ?? '—' }} tamu</span
            >
          </div>
        </template>
        <template #property_id-cell="{ row }">
          <span v-if="row.original.property_id">{{ propertyName(row.original.property_id) }}</span>
          <UBadge v-else color="warning" variant="subtle">Belum dikaitkan</UBadge>
        </template>
        <template #base_price-cell="{ row }">
          <span class="tabular-nums">{{ money(row.original.base_price) }}</span>
          <span class="text-xs text-muted"> / malam</span>
        </template>
        <template #max_guests-cell="{ row }">{{ row.original.max_guests ?? '—' }} tamu</template>
        <template #is_published-cell="{ row }">
          <UBadge variant="subtle" :color="row.original.is_published ? 'success' : 'neutral'">{{
            row.original.is_published ? 'Terbit' : 'Belum terbit'
          }}</UBadge>
        </template>
        <template #actions-cell="{ row }">
          <div v-if="actions(row.original).length" class="flex justify-end">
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
            <UIcon name="i-lucide-bed-double" class="size-8 text-dimmed" />
            <p class="font-medium text-highlighted">
              {{ place === 'all' ? 'Belum ada unit' : 'Belum ada unit di properti ini' }}
            </p>
            <p class="text-sm text-muted max-w-sm">
              {{
                mayCreate
                  ? 'Tambahkan unit supaya bisa dipesan dari website villa atau dicatat staf.'
                  : 'Unit yang belum dikaitkan ke properti hanya terlihat oleh pengguna dengan akses semua properti.'
              }}
            </p>
          </div>
        </template>
      </UTable>
    </ListCard>

    <USlideover
      v-model:open="open"
      :title="editing ? 'Ubah unit' : 'Tambah unit'"
      :description="editing ? editing.name : 'Unit adalah kamar atau villa yang bisa dipesan.'"
      :dismissible="!saving"
    >
      <template #body>
        <form id="unit-form" class="grid gap-4 sm:grid-cols-2" novalidate @submit.prevent="save">
          <UFormField label="Nama unit" required :error="errors.name || undefined" class="sm:col-span-2">
            <UInput v-model="state.name" maxlength="255" class="w-full" />
          </UFormField>
          <UFormField
            label="Slug"
            required
            :error="errors.slug || undefined"
            description="Dipakai di alamat web."
          >
            <UInput v-model="state.slug" maxlength="255" class="w-full" @input="slugTouched = true" />
          </UFormField>
          <UFormField
            v-if="!editing"
            label="Properti"
            :required="!everywhere"
            :error="errors.property_id || undefined"
            :description="everywhere ? 'Boleh dikosongkan dulu.' : undefined"
          >
            <USelect
              v-model="state.property_id"
              :items="properties.map((p) => ({ label: p.name, value: p.id }))"
              placeholder="Pilih properti"
              :disabled="!properties.length"
              class="w-full"
            />
          </UFormField>
          <UFormField v-else label="Properti" description="Diatur lewat Kaitkan ke properti.">
            <UInput
              :model-value="editing.property_id ? propertyName(editing.property_id) : 'Belum dikaitkan'"
              disabled
              class="w-full"
            />
          </UFormField>
          <UFormField
            label="Harga dasar per malam"
            required
            :error="errors.base_price || undefined"
            description="Dalam rupiah."
          >
            <UInputNumber
              v-model="state.base_price"
              :min="0"
              :step="50000"
              :format-options="{ maximumFractionDigits: 0 }"
              locale="id-ID"
              class="w-full"
            />
          </UFormField>
          <UFormField label="Kapasitas tamu" required :error="errors.max_guests || undefined">
            <UInputNumber v-model="state.max_guests" :min="1" :max="100" class="w-full" />
          </UFormField>
          <UFormField
            label="Fasilitas"
            :error="errors.amenities || undefined"
            description="Ketik lalu tekan Enter."
            class="sm:col-span-2"
          >
            <UInputTags v-model="state.amenities" :max-length="50" class="w-full" />
          </UFormField>
          <UFormField label="Deskripsi" class="sm:col-span-2">
            <UTextarea v-model="state.description" :rows="3" maxlength="10000" class="w-full" />
          </UFormField>
          <USwitch
            v-model="state.is_published"
            label="Terbit di website villa"
            description="Unit yang belum terbit tetap bisa dipesan lewat reservasi manual."
            class="sm:col-span-2"
          />
          <p v-if="editing" class="text-xs text-muted sm:col-span-2">
            Perubahan harga hanya berlaku untuk reservasi baru.
          </p>
        </form>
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
        <UButton type="submit" form="unit-form" :loading="saving">Simpan</UButton>
      </template>
    </USlideover>

    <UModal
      :open="!!removing"
      title="Hapus unit?"
      :description="(removing?.name || '') + ' akan dihapus permanen.'"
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
        <UButton color="error" :loading="saving" @click="remove">Hapus</UButton>
      </template>
    </UModal>

    <UModal
      :open="!!linking"
      title="Kaitkan unit ke properti"
      :description="linking?.name"
      :dismissible="!saving"
      :ui="{ footer: 'justify-end' }"
      @update:open="(value) => value || (linking = undefined)"
    >
      <template #body>
        <form id="link-form" class="grid gap-4" @submit.prevent="saveLink">
          <UFormField label="Properti tujuan" required>
            <USelect
              v-model="chosen"
              :items="properties.map((p) => ({ label: p.name, value: p.id }))"
              placeholder="Pilih properti"
              class="w-full"
            />
          </UFormField>
          <UAlert
            color="warning"
            variant="subtle"
            icon="i-lucide-triangle-alert"
            title="Tidak bisa dipindahkan lagi"
            description="Setelah dikaitkan, unit tetap di properti ini. Riwayat reservasinya ikut terlihat oleh staf yang memiliki akses ke properti tersebut."
          />
          <p v-if="linkIssue" role="alert" class="text-sm text-error">{{ linkIssue }}</p>
        </form>
      </template>
      <template #footer>
        <UButton color="neutral" variant="outline" :disabled="saving" @click="linking = undefined"
          >Batal</UButton
        >
        <UButton type="submit" form="link-form" :loading="saving">Kaitkan</UButton>
      </template>
    </UModal>
  </div>
</template>
