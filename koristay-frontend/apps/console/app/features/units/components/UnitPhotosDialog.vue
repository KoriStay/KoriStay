<script setup lang="ts">
import ResourceDialog from '~/components/ui/molecules/ResourceDialog.vue'
import PhotoField from '~/features/media/components/PhotoField.vue'
import { mediaApi } from '~/features/media/api/media.api'
import type { Media } from '~/features/media/types'
import { useResourceDialog } from '~/shared/composables/useResourceDialog'
import { useWorkspaceContext } from '~/features/workspace/context'
import { limits } from '../../../../../../../contracts/website/sections.json'
import type { Unit } from '../types/unit'
const props = defineProps<{ writable: boolean }>()
const emit = defineEmits<{ saved: [] }>()
const ctx = useWorkspaceContext()
const { dialog, item, issue, ready, busy, save, edit } = useResourceDialog<Unit>(
  async () => emit('saved'),
  ctx.expired,
)
const photos = shallowRef<Media[]>([])
const ids = computed(() => photos.value.map((p) => p.id))
const media = computed(() => Object.fromEntries(photos.value.map((p) => [p.id, p])))
function open(unit: Unit) {
  photos.value = unit.photos?.slice() || []
  void edit('photos', 'Foto unit', unit)
}
function submit() {
  if (!props.writable || !item.value) return
  const id = item.value.id
  return save((signal) => mediaApi(ctx.api, signal).assign(id, ids.value))
}
defineExpose({ open })
</script>
<template>
  <ResourceDialog
    ref="dialog"
    title="Foto unit"
    :subtitle="item?.name"
    :busy="busy"
    :ready="ready"
    :issue="issue"
    :disabled="!writable"
    @submit="submit"
    @closed="ready = false"
  >
    <p>{{ ids.length }} / {{ limits.unit_photos }} foto · Foto pertama menjadi sampul.</p>
    <p v-if="writable" class="text-sm text-muted">
      Foto yang dipasang akan menjadi publik. Melepas foto tidak menghapusnya dari pustaka.
    </p>
    <PhotoField
      v-if="item"
      :ids="ids"
      :media="media"
      :max="limits.unit_photos"
      :property-id="item.property_id"
      :readonly="!writable || busy"
      @change="photos = $event"
    />
  </ResourceDialog>
</template>
