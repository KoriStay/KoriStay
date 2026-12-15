<script setup lang="ts">
import type { TableColumn } from '@nuxt/ui'

type Named = { id: string; name: string }
type Unit = {
  id: number
  name: string
  slug?: string
  base_price?: number
  max_guests?: number
  is_published?: boolean
  property_id?: string | null
}

const { full, can } = useConsole()
const toast = useToast()
const place = ref('all')
const { rows, total, page, loading, failed, load, refresh, all, send } = useWorkspaceList<Unit>(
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
// Mengaitkan unit membuka riwayat reservasinya bagi staf lokasi itu, jadi hanya owner dan super admin.
const mayLink = computed(() => full.value && properties.value.length > 0)

const wide = { th: 'hidden md:table-cell', td: 'hidden md:table-cell' }
const columns = computed<TableColumn<Unit>[]>(() => [
  { accessorKey: 'name', header: 'Unit' },
  { accessorKey: 'property_id', header: 'Properti' },
  { accessorKey: 'base_price', header: 'Harga dasar', meta: { class: wide } },
  { accessorKey: 'max_guests', header: 'Kapasitas', meta: { class: wide } },
  { accessorKey: 'is_published', header: 'Website', meta: { class: wide } },
  ...(mayLink.value ? [{ id: 'actions', header: () => h('span', { class: 'sr-only' }, 'Aksi') }] : []),
])

const linking = ref<Unit>()
const chosen = ref<string>()
const saving = ref(false)
const issue = ref('')
function link(row: Unit) {
  chosen.value = undefined
  issue.value = ''
  linking.value = row
}
async function save() {
  if (!chosen.value) {
    issue.value = 'Pilih properti lebih dulu.'
    return
  }
  saving.value = true
  issue.value = ''
  try {
    await send('erp/units/' + linking.value!.id + '/property', 'PUT', { property_id: chosen.value })
    linking.value = undefined
    toast.add({ title: 'Unit dikaitkan ke properti', icon: 'i-lucide-check', color: 'success' })
    await load()
  } catch (err) {
    const code = errorStatus(err)
    issue.value =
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
      <p class="text-sm text-muted max-w-xl">Penambahan dan perubahan unit belum tersedia di console.</p>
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
          <div class="flex justify-end">
            <UButton
              v-if="!row.original.property_id"
              color="neutral"
              variant="outline"
              size="sm"
              :aria-label="'Kaitkan ' + row.original.name + ' ke properti'"
              @click="link(row.original)"
              >Kaitkan</UButton
            >
          </div>
        </template>
        <template #empty>
          <div class="py-10 grid gap-2 justify-items-center text-center">
            <UIcon name="i-lucide-bed-double" class="size-8 text-dimmed" />
            <p class="font-medium text-highlighted">
              {{ place === 'all' ? 'Belum ada unit' : 'Belum ada unit di properti ini' }}
            </p>
            <p class="text-sm text-muted max-w-sm">
              Unit yang belum dikaitkan ke properti hanya terlihat oleh pengguna dengan akses semua
              properti.
            </p>
          </div>
        </template>
      </UTable>
    </ListCard>

    <UModal
      :open="!!linking"
      title="Kaitkan unit ke properti"
      :description="linking?.name"
      :dismissible="!saving"
      :ui="{ footer: 'justify-end' }"
      @update:open="(value) => value || (linking = undefined)"
    >
      <template #body>
        <form id="unit-form" class="grid gap-4" @submit.prevent="save">
          <UFormField label="Properti" required>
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
          <p v-if="issue" role="alert" class="text-sm text-error">{{ issue }}</p>
        </form>
      </template>
      <template #footer>
        <UButton color="neutral" variant="outline" :disabled="saving" @click="linking = undefined"
          >Batal</UButton
        >
        <UButton type="submit" form="unit-form" :loading="saving">Kaitkan</UButton>
      </template>
    </UModal>
  </div>
</template>
