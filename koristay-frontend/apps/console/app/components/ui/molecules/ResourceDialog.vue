<script setup lang="ts">
defineProps<{
  title: string
  subtitle?: string
  busy: boolean
  ready: boolean
  issue: string
  wide?: boolean
  submitLabel?: string
  disabled?: boolean
}>()
const emit = defineEmits<{ submit: [event: Event]; closed: [] }>()
const element = ref<HTMLDialogElement>()
const titleId = useId()
defineExpose({
  showModal: () => element.value?.showModal(),
  close: () => element.value?.close(),
  get open() {
    return element.value?.open ?? false
  },
})
</script>

<template>
  <dialog
    ref="element"
    class="resource-dialog"
    :aria-labelledby="titleId"
    @cancel="busy && $event.preventDefault()"
    @close="emit('closed')"
  >
    <h2 :id="titleId">{{ title }}</h2>
    <p v-if="subtitle">{{ subtitle }}</p>
    <p v-if="busy && !ready">Memuat pilihan…</p>
    <form v-if="ready" :class="{ wide }" @submit.prevent="emit('submit', $event)">
      <slot />
      <UButton v-if="!disabled" block type="submit" :loading="busy">{{
        submitLabel || 'Simpan'
      }}</UButton>
    </form>
    <p v-if="issue" role="alert">{{ issue }}</p>
    <UButton block variant="ghost" :disabled="busy" @click="element?.close()">Tutup</UButton>
  </dialog>
</template>

<style>
.resource-dialog {
  border: none;
  border-radius: 20px;
  margin: auto;
  padding: 26px;
  width: min(450px, 94vw);
  max-width: 100%;
  max-height: 88dvh;
  background: white;
  color: var(--ink, var(--ks-ink));
  overflow-wrap: anywhere;
  &::backdrop {
    background: #102a207a;
  }
  &:has(.wide) {
    width: min(660px, 94vw);
  }
  h2 {
    font-size: 20px;
    font-weight: 600;
  }
  p {
    color: var(--sub, var(--muted));
    font-size: 13px;
    margin-top: 6px;
  }
  p[role='alert'] {
    color: #a32929;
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
  label,
  fieldset,
  input,
  select,
  textarea {
    min-width: 0;
  }
  label {
    font-size: 13px;
    font-weight: 500;
  }
  input:not([type='checkbox']),
  select,
  textarea {
    border: 1px solid #c6d4c7;
    padding: 10px 16px;
    border-radius: 9px;
    background: white;
    max-width: 100%;
    font-weight: 400;
  }
  fieldset {
    max-height: 34vh;
    overflow: auto;
  }
  fieldset label {
    display: flex;
    align-items: center;
    gap: 12px;
    border-bottom: 1px solid var(--line, var(--ks-line));
    padding: 10px;
  }
  form p,
  form button,
  fieldset,
  .stretch {
    grid-column: 1/-1;
  }
  .warn {
    padding: 14px;
    background: #fff4db;
    border-radius: 10px;
    color: #794710;
  }
  button[type='submit'] {
    background: var(--accent, var(--green));
    color: white;
    justify-content: center;
    border-radius: 10px;
    padding: 11px 17px;
  }
  @media (min-width: 600px) {
    .wide {
      grid-template-columns: repeat(2, minmax(0, 1fr));
    }
  }
}
</style>
