<script setup lang="ts">
import ResourceDialog from '~/components/ui/molecules/ResourceDialog.vue'
import type { DialogHandle } from '~/shared/composables/useResourceDialog'

defineProps<{ busy: boolean; warning: string }>()
const invitation = defineModel<string>({ required: true })
const emit = defineEmits<{ accept: []; closed: [] }>()
const dialog = ref<DialogHandle>()
defineExpose({
  showModal: () => dialog.value?.showModal(),
  close: () => dialog.value?.close(),
  get open() {
    return dialog.value?.open ?? false
  },
})
</script>

<template>
  <ResourceDialog
    ref="dialog"
    title="Gabung workspace"
    :busy="busy"
    ready
    :issue="warning"
    submit-label="Terima undangan"
    @submit="emit('accept')"
    @closed="emit('closed')"
  >
    <label
      >Kode undangan<input v-model="invitation" required type="password" autocomplete="off"
    /></label>
  </ResourceDialog>
</template>
