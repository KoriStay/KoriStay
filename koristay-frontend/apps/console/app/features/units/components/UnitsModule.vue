<script setup lang="ts">
import ModuleFrame from '~/components/ui/molecules/ModuleFrame.vue'
import ResourceDialog from '~/components/ui/molecules/ResourceDialog.vue'
import StatusBadge from '~/components/ui/atoms/StatusBadge.vue'
import { useWorkspaceContext } from '~/features/workspace/context'
import { useCollection } from '~/shared/composables/useCollection'
import { useResourceDialog } from '~/shared/composables/useResourceDialog'
import type { CollectionFilter } from '~/shared/types/api'

import { DoorOpen } from '@lucide/vue'
import { unitsApi } from '../api/units.api'
import { propertiesApi } from '~/features/properties/api/properties.api'
import type { Property } from '~/features/properties/types/property'
import type { Unit, UnitInput } from '../types/unit'
import { collectPages } from '~/shared/api/client'
import { money } from '~/shared/utils/format'

const context = useWorkspaceContext()
const api = unitsApi(context.api)
const { result, page, loading, message, failed, load } = useCollection<Unit>(
  (query, signal) => api.list(query, signal),
  context.expired,
)
const reload = () => load()
const {
  dialog,
  item,
  mode,
  title,
  issue,
  busy,
  ready,
  edit: begin,
  save: commit,
} = useResourceDialog<Unit>(reload, context.expired)
const filters: CollectionFilter[] = [
  {
    key: 'is_published',
    label: 'Semua publikasi',
    kind: 'select',
    options: [
      { value: '1', label: 'Tayang' },
      { value: '0', label: 'Tidak tayang' },
    ],
  },
]
defineExpose({ refresh: reload, loading, create: () => edit() })

const options = ref<Property[]>([])
const unitWrites = String(useRuntimeConfig().public.unitWrites) === 'true'
const draft = computed(() => mode.value === 'form' && !unitWrites)
const form = reactive({
  name: '',
  slug: '',
  description: '',
  property_id: '',
  max_guests: 1,
  base_price: 0,
  is_published: '0',
  amenities: '',
})
async function edit(row?: Unit) {
  Object.assign(form, {
    name: row?.name || '',
    slug: row?.slug || '',
    description: row?.description || '',
    property_id: '',
    max_guests: row?.max_guests || 1,
    base_price: row?.base_price ?? 0,
    is_published: row?.is_published ? '1' : '0',
    amenities: row?.amenities?.join(', ') || '',
  })
  options.value = []
  return begin('form', row ? 'Ubah unit' : 'Tambah unit', row, async (signal) => {
    if (!row && context.can('properties.view'))
      options.value = await collectPages((query) => propertiesApi(context.api).list(query, signal))
  })
}
function assign(row: Unit) {
  form.property_id = ''
  options.value = []
  return begin('assign', 'Kaitkan unit secara permanen', row, async (signal) => {
    options.value = await collectPages((query) => propertiesApi(context.api).list(query, signal))
  })
}
function save() {
  if (draft.value) return
  return commit((signal) => {
    if (mode.value === 'remove') return api.remove(item.value!.id, signal)
    if (mode.value === 'assign') return api.assign(item.value!.id, form.property_id, signal)
    const body: UnitInput = {
      name: form.name,
      slug: form.slug,
      description: form.description,
      base_price: Number(form.base_price),
      max_guests: Number(form.max_guests),
      is_published: form.is_published === '1',
      amenities: form.amenities
        .split(',')
        .map((value) => value.trim())
        .filter(Boolean),
      ...(!item.value ? { property_id: form.property_id } : {}),
    }
    return item.value ? api.update(item.value.id, body, signal) : api.create(body, signal)
  })
}
</script>

<template>
  <ModuleFrame
    title="Unit"
    hint="Periksa kapasitas, tarif per malam, dan publikasi unit."
    section="units"
    :result="result"
    :page="page"
    :loading="loading"
    :message="message"
    :failed="failed"
    :filters="filters"
    cards
    search="Cari nama atau slug"
    @filter="load(1, $event)"
    @page="load"
    @refresh="reload"
  >
    <template #actions
      ><UButton v-if="context.can('units.create') && context.can('properties.view')" @click="edit()"
        >Tambah unit</UButton
      ></template
    >
    <template #default="{ row }"
      ><header>
        <span class="avatar"><DoorOpen /></span>
        <div>
          <strong>{{ row.name }}</strong
          ><small>{{ row.slug }}</small>
        </div>
      </header>
      <div class="info">
        <b>{{ money.format(row.base_price) }}</b> / malam<small
          >{{ row.max_guests }} tamu ·
          {{ row.property_id ? 'Terhubung ke properti' : 'Tanpa properti' }}</small
        >
        <details v-if="row.description || row.amenities?.length">
          <summary>Informasi unit</summary>
          {{ row.description }}<small>{{ row.amenities?.join(' · ') }}</small>
        </details>
      </div>
      <StatusBadge :status="row.is_published ? 'published' : 'hidden'" />
      <footer>
        <UButton
          v-if="unitWrites && context.can('units.delete')"
          color="error"
          variant="ghost"
          @click="begin('remove', 'Hapus unit', row)"
          >Hapus</UButton
        ><UButton v-if="context.can('units.update')" variant="outline" @click="edit(row)">Ubah</UButton
        ><UButton v-if="context.full() && !row.property_id" variant="outline" @click="assign(row)"
          >Kaitkan properti</UButton
        >
      </footer></template
    >
  </ModuleFrame>
  <ResourceDialog
    ref="dialog"
    :title="title"
    :subtitle="item?.name"
    :busy="busy"
    :ready="ready"
    :issue="issue"
    wide
    :disabled="draft"
    :submit-label="mode === 'remove' ? 'Ya, lanjutkan' : 'Simpan'"
    @submit="save"
  >
    <p v-if="mode === 'remove'" class="warn">Data ini akan dihapus. Pastikan sudah tidak digunakan.</p>
    <template v-else-if="mode === 'assign'"
      ><label
        >Properti<select v-model="form.property_id" name="property_id" required>
          <option value="">Pilih</option>
          <option v-for="option in options" :key="option.id" :value="option.id">
            {{ option.name }}
          </option>
        </select></label
      >
      <p>Riwayat reservasi ikut terlihat oleh staf yang memiliki akses ke lokasi ini.</p></template
    >
    <template v-else>
      <p v-if="draft" class="warn">
        Pratinjau formulir. Penyimpanan unit belum aktif. Isian akan hilang saat ditutup.
      </p>
      <label>Nama unit<input v-model="form.name" required name="name" /></label>
      <label v-if="!item"
        >Properti<select v-model="form.property_id" required name="property_id">
          <option value="">Pilih properti</option>
          <option v-for="option in options" :key="option.id" :value="option.id">
            {{ option.name }}
          </option>
        </select></label
      >
      <label
        >Slug<input v-model="form.slug" name="slug" required pattern="[a-z0-9]+(-[a-z0-9]+)*"
      /></label>
      <label
        >Kapasitas tamu<input
          v-model="form.max_guests"
          name="max_guests"
          max="100"
          required
          type="number"
          min="1"
      /></label>
      <label
        >Tarif per malam (Rp)<input
          v-model="form.base_price"
          name="base_price"
          max="999999999999"
          required
          type="number"
          min="0"
      /></label>
      <label
        >Publikasi<select v-model="form.is_published" name="is_published">
          <option value="0">Tidak tayang</option>
          <option value="1">Tayang</option>
        </select></label
      >
      <label>Fasilitas<input v-model="form.amenities" name="amenities" placeholder="AC, Wi-Fi" /></label>
      <label class="stretch"
        >Deskripsi<textarea v-model="form.description" name="description" rows="2" />
      </label>
    </template>
  </ResourceDialog>
</template>
