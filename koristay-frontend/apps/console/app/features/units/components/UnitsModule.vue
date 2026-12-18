<script setup lang="ts">
import SelectField from '~/components/ui/atoms/SelectField.vue'
import ModuleFrame from '~/components/ui/molecules/ModuleFrame.vue'
import ResourceDialog from '~/components/ui/molecules/ResourceDialog.vue'
import StatusBadge from '~/components/ui/atoms/StatusBadge.vue'
import PlanButton from '~/features/plans/components/PlanButton.vue'
import { useWorkspaceContext } from '~/features/workspace/context'
import { useCollection } from '~/shared/composables/useCollection'
import { useResourceDialog } from '~/shared/composables/useResourceDialog'
import type { CollectionFilter } from '~/shared/types/api'

import { DoorOpen } from '@lucide/vue'
import { unitsApi } from '../api/units.api'
import UnitPhotosDialog from './UnitPhotosDialog.vue'
import UnitRatesDialog from './UnitRatesDialog.vue'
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
async function changed() {
  await Promise.all([reload(), context.reloadPlan()])
}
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
} = useResourceDialog<Unit>(changed, context.expired)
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
const photos = ref<InstanceType<typeof UnitPhotosDialog>>()
const rates = ref<InstanceType<typeof UnitRatesDialog>>()
const unitWrites = String(useRuntimeConfig().public.unitWrites) === 'true'
const draft = computed(() => mode.value === 'form' && !unitWrites)
const form = reactive({
  name: '',
  slug: '',
  description: '',
  property_id: '',
  max_guests: 1,
  base_price: 0,
  weekend_price: '' as number | '',
  min_nights: 1,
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
    weekend_price: row?.weekend_price ?? '',
    min_nights: row?.min_nights ?? 1,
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
      weekend_price: form.weekend_price === '' ? null : Number(form.weekend_price),
      min_nights: Number(form.min_nights),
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
      ><PlanButton
        v-if="context.can('units.create') && context.can('properties.view')"
        resource="units"
        @click="edit()"
        >Tambah unit</PlanButton
      ></template
    >
    <template #default="{ row }"
      ><header>
        <span class="avatar"
          ><img
            v-if="row.photos?.[0]?.variants?.[0]"
            :src="row.photos[0].variants[0].url"
            class="size-full object-cover rounded-xl"
            alt=""
            loading="lazy"
            referrerpolicy="no-referrer" /><DoorOpen v-else
        /></span>
        <div>
          <strong>{{ row.name }}</strong><small>{{ row.slug }}</small>
        </div>
      </header>
      <div class="info">
        <b>{{ money.format(row.base_price) }}</b> / malam<small
          >{{ row.max_guests }} tamu ·
          {{ row.property_id ? 'Terhubung ke properti' : 'Tanpa properti' }}</small
        ><small
          ><template v-if="row.weekend_price !== null"
            >Akhir pekan {{ money.format(row.weekend_price) }} · </template
          >Minimal {{ row.min_nights }} malam</small
        >
        <details v-if="row.description || row.amenities?.length">
          <summary>Informasi unit</summary>
          {{ row.description }}<small>{{ row.amenities?.join(' · ') }}</small>
        </details>
      </div>
      <StatusBadge :status="row.is_published ? 'published' : 'hidden'" />
      <footer>
        <UButton v-if="row.photos" variant="outline" @click="photos?.open(row)"
          >Foto ({{ row.photos.length }})</UButton
        >
        <UButton
          v-if="unitWrites && context.can('units.delete')"
          color="error"
          variant="ghost"
          @click="begin('remove', 'Hapus unit', row)"
          >Hapus</UButton
        ><UButton variant="outline" @click="rates?.open(row)">Atur harga</UButton
        ><UButton v-if="context.can('units.update')" variant="outline" @click="edit(row)">Ubah</UButton
        ><UButton v-if="context.full() && !row.property_id" variant="outline" @click="assign(row)"
          >Kaitkan properti</UButton
        >
      </footer></template
    >
  </ModuleFrame>
  <UnitPhotosDialog ref="photos" :writable="unitWrites && context.can('units.update')" @saved="reload" />
  <UnitRatesDialog ref="rates" :writable="unitWrites && context.can('units.update')" />
  <ResourceDialog
    ref="dialog"
    :title="title"
    :subtitle="item?.name"
    :busy="busy"
    :ready="ready"
    :issue="issue"
    wide
    :disabled="draft"
    :danger="mode === 'remove'"
    :submit-label="mode === 'remove' ? title : 'Simpan'"
    @submit="save"
  >
    <p v-if="mode === 'remove'" class="warn">Data ini akan dihapus. Pastikan sudah tidak digunakan.</p>
    <template v-else-if="mode === 'assign'"
      ><label
        >Properti<SelectField
          v-model="form.property_id"
          :options="options.map((option) => ({ value: option.id, label: option.name }))"
          placeholder="Pilih properti"
          name="property_id"
          required
      /></label>
      <p>Riwayat reservasi ikut terlihat oleh staf yang memiliki akses ke lokasi ini.</p></template
    >
    <template v-else>
      <p v-if="draft" class="warn">
        Pratinjau formulir. Penyimpanan unit belum aktif. Isian akan hilang saat ditutup.
      </p>
      <label>Nama unit<input v-model="form.name" required name="name" /></label>
      <label v-if="!item"
        >Properti<SelectField
          v-model="form.property_id"
          :options="options.map((option) => ({ value: option.id, label: option.name }))"
          placeholder="Pilih properti"
          name="property_id"
          required
      /></label>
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
        >Tarif akhir pekan (Rp, opsional)<input
          v-model="form.weekend_price"
          name="weekend_price"
          max="999999999999"
          type="number"
          min="0"
      /></label>
      <label
        >Minimal menginap (malam)<input
          v-model="form.min_nights"
          name="min_nights"
          max="365"
          required
          type="number"
          min="1"
      /></label>
      <label
        >Publikasi<SelectField
          v-model="form.is_published"
          :options="[
            { value: '0', label: 'Tidak tayang' },
            { value: '1', label: 'Tayang' },
          ]"
          placeholder="Pilih publikasi"
          name="is_published"
      /></label>
      <label>Fasilitas<input v-model="form.amenities" name="amenities" placeholder="AC, Wi-Fi" /></label>
      <label class="stretch"
        >Deskripsi<textarea v-model="form.description" name="description" rows="2" />
      </label>
    </template>
  </ResourceDialog>
</template>
