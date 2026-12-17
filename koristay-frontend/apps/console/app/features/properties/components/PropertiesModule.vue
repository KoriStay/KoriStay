<script setup lang="ts">
import ModuleFrame from '~/components/ui/molecules/ModuleFrame.vue'
import ResourceDialog from '~/components/ui/molecules/ResourceDialog.vue'
import StatusBadge from '~/components/ui/atoms/StatusBadge.vue'
import PlanButton from '~/features/plans/components/PlanButton.vue'
import { useWorkspaceContext } from '~/features/workspace/context'
import { useCollection } from '~/shared/composables/useCollection'
import { useResourceDialog } from '~/shared/composables/useResourceDialog'
import type { CollectionFilter } from '~/shared/types/api'

import { House, MapPin } from '@lucide/vue'
import { propertiesApi } from '../api/properties.api'
import type { Property, PropertyInput } from '../types/property'
import { propertyTypes } from '../data/options'
import PropertyForm from './PropertyForm.vue'

const context = useWorkspaceContext()
const api = propertiesApi(context.api)
const { result, page, loading, message, failed, load } = useCollection<Property>(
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
} = useResourceDialog<Property>(changed, context.expired)
const filters: CollectionFilter[] = [
  {
    key: 'status',
    label: 'Semua status',
    kind: 'select',
    options: ['active', 'draft', 'inactive'].map((value) => ({ value, label: value })),
  },
  {
    key: 'type',
    label: 'Semua tipe',
    kind: 'select',
    options: propertyTypes.map((value) => ({ value, label: value.replace('_', ' ') })),
  },
]
defineExpose({ refresh: reload, loading, create: () => edit() })

function emptyForm(): PropertyInput {
  return {
    name: '',
    slug: '',
    code: '',
    type: 'villa',
    status: 'draft',
    timezone: '',
    country_code: 'ID',
    city: '',
    province: '',
    address: '',
    postal_code: '',
    email: '',
    phone: '',
    description: '',
    check_in_time: '',
    check_out_time: '',
  }
}
const form = ref<PropertyInput>(emptyForm())
function edit(row?: Property) {
  form.value = {
    name: row?.name || '',
    slug: row?.slug || '',
    code: row?.code || '',
    type: row?.type || 'villa',
    status: row?.status || 'draft',
    timezone: row?.timezone || '',
    country_code: 'ID',
    city: row?.city || '',
    province: row?.province || '',
    address: row?.address || '',
    postal_code: row?.postal_code || '',
    email: row?.email || '',
    phone: row?.phone || '',
    description: row?.description || '',
    check_in_time: row?.check_in_time?.slice(0, 5) || '',
    check_out_time: row?.check_out_time?.slice(0, 5) || '',
  }
  return begin('form', row ? 'Ubah properti' : 'Tambah properti', row)
}
function save() {
  return commit((signal) =>
    mode.value === 'remove'
      ? api.remove(item.value!.id, signal)
      : item.value
        ? api.update(item.value.id, form.value, signal)
        : api.create(form.value, signal),
  )
}
</script>

<template>
  <ModuleFrame
    title="Properti"
    hint="Kelola lokasi, kontak, dan jam menginap setiap properti."
    section="properties"
    :result="result"
    :page="page"
    :loading="loading"
    :message="message"
    :failed="failed"
    :filters="filters"
    cards
    search="Cari nama, kode, atau slug"
    @filter="load(1, $event)"
    @page="load"
    @refresh="reload"
  >
    <template #actions
      ><PlanButton
        v-if="context.can('properties.create') && context.access.value?.property_access === 'all'"
        resource="properties"
        @click="edit()"
        >Tambah properti</PlanButton
      ></template
    >
    <template #default="{ row }"
      ><header>
        <span class="avatar"><House /></span>
        <div>
          <strong>{{ row.name }}</strong><small>{{ row.code || row.slug }}</small>
        </div>
      </header>
      <div class="info">
        <span
          ><MapPin :size="15" />{{
            [row.city, row.province].filter(Boolean).join(', ') || 'Lokasi belum diisi'
          }}</span
        ><small>{{ row.type.replace('_', ' ') }} · {{ row.timezone }}</small
        ><small v-if="row.check_in_time || row.check_out_time"
          >Check-in {{ row.check_in_time?.slice(0, 5) || '—' }} · Check-out
          {{ row.check_out_time?.slice(0, 5) || '—' }}</small
        >
      </div>
      <StatusBadge :status="row.status" />
      <footer>
        <UButton
          v-if="context.can('properties.delete')"
          color="error"
          variant="ghost"
          @click="begin('remove', 'Hapus properti', row)"
          >Hapus</UButton
        ><UButton v-if="context.can('properties.update')" variant="outline" @click="edit(row)"
          >Ubah</UButton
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
    :danger="mode === 'remove'"
    :submit-label="mode === 'remove' ? title : 'Simpan'"
    @submit="save"
    ><p v-if="mode === 'remove'" class="warn">Data ini akan dihapus. Pastikan sudah tidak digunakan.</p>
    <PropertyForm v-else v-model="form"
  /></ResourceDialog>
</template>
