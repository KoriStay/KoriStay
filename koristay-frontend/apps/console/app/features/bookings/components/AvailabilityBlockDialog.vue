<script setup lang="ts">
import ResourceDialog from '~/components/ui/molecules/ResourceDialog.vue'
import { useWorkspaceContext } from '~/features/workspace/context'
import { useResourceDialog } from '~/shared/composables/useResourceDialog'
import { statusCode } from '~/shared/utils/errors'
import {
  availabilityApi,
  blockReasons,
  type AvailabilityBlock,
  type BlockInput,
} from '../api/availability.api'

defineProps<{ units: { id: number; name: string }[] }>()
const emit = defineEmits<{ changed: [] }>()
const context = useWorkspaceContext()
const api = availabilityApi(context.api)
const { dialog, item, mode, title, issue, busy, ready, edit, save } =
  useResourceDialog<AvailabilityBlock>(async () => {
    emit('changed')
  }, context.expired)
const unit = ref<number>()
const form = reactive<BlockInput>({ start_date: '', end_date: '', reason: 'maintenance', note: '' })
const earliestEnd = computed(() => {
  if (!form.start_date) return undefined
  const next = new Date(form.start_date)
  next.setUTCDate(next.getUTCDate() + 1)
  return next.toISOString().slice(0, 10)
})

function open(date: string, unitId?: number, block?: AvailabilityBlock, remove = false) {
  unit.value = block?.unit_id ?? unitId
  form.start_date = block?.start_date ?? date
  form.end_date = block?.end_date ?? earliestEnd.value ?? ''
  form.reason = block?.reason ?? 'maintenance'
  form.note = block?.note ?? ''
  return edit(
    remove ? 'remove' : 'form',
    remove ? 'Buka kembali tanggal' : block ? 'Edit blok tanggal' : 'Blok tanggal',
    block,
  )
}

async function submit() {
  let conflict = false
  await save(async (signal) => {
    const input = { ...form, note: form.note?.trim() || null }
    try {
      if (mode.value === 'remove' && item.value) await api.remove(item.value.id, signal)
      else if (item.value) await api.update(item.value.id, input, signal)
      else if (unit.value) await api.create(unit.value, input, signal)
    } catch (error) {
      conflict = statusCode(error) === 409
      throw error
    }
  })
  if (conflict)
    issue.value = 'Rentang ini bentrok dengan reservasi atau blok lain. Pilih tanggal berbeda.'
}
defineExpose({ open })
</script>

<template>
  <ResourceDialog
    ref="dialog"
    :title="title"
    :subtitle="item?.unit_name"
    :busy="busy"
    :ready="ready"
    :issue="issue"
    :danger="mode === 'remove'"
    :submit-label="mode === 'remove' ? title : 'Simpan'"
    @submit="submit"
  >
    <p v-if="mode === 'remove'">
      Blok pada {{ item?.start_date }} hingga {{ item?.end_date }} akan dihapus.
    </p>
    <div v-else class="grid gap-3">
      <label v-if="!item" class="grid gap-1">
        Unit
        <select v-model="unit" required class="rounded-md border border-default p-2">
          <option :value="undefined" disabled>Pilih unit</option>
          <option v-for="option in units" :key="option.id" :value="option.id">{{ option.name }}</option>
        </select>
      </label>
      <label class="grid gap-1">
        Mulai blok
        <input
          v-model="form.start_date"
          type="date"
          required
          class="rounded-md border border-default p-2"
        />
      </label>
      <label class="grid gap-1">
        Tersedia kembali
        <input
          v-model="form.end_date"
          type="date"
          :min="earliestEnd"
          required
          class="rounded-md border border-default p-2"
        />
      </label>
      <label class="grid gap-1">
        Alasan
        <select v-model="form.reason" class="rounded-md border border-default p-2">
          <option v-for="(label, reason) in blockReasons" :key="reason" :value="reason">
            {{ label }}
          </option>
        </select>
      </label>
      <label class="grid gap-1">
        Catatan (opsional)
        <textarea
          v-model="form.note"
          maxlength="500"
          rows="3"
          class="rounded-md border border-default p-2"
        />
      </label>
    </div>
  </ResourceDialog>
</template>
