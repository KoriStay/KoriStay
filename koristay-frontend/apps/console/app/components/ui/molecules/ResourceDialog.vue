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
  danger?: boolean
}>()
const emit = defineEmits<{ submit: [event: Event]; closed: [] }>()
const element = ref<HTMLDialogElement>()
const titleId = useId()
const formId = useId()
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
    <header>
      <h2 :id="titleId">{{ title }}</h2>
      <p v-if="subtitle">{{ subtitle }}</p>
    </header>
    <div class="dialog-body">
      <p v-if="busy && !ready" role="status">Memuat pilihan…</p>
      <form v-if="ready" :id="formId" :class="{ wide }" @submit.prevent="emit('submit', $event)">
        <slot />
      </form>
    </div>
    <p v-if="issue" role="alert">{{ issue }}</p>
    <footer>
      <UButton variant="ghost" :disabled="busy" @click="element?.close()">Tutup</UButton>
      <UButton v-if="ready && !disabled" type="submit" :form="formId" :loading="busy" :class="{ danger }">
        {{ submitLabel || 'Simpan' }}
      </UButton>
    </footer>
  </dialog>
</template>

<style>
.resource-dialog {
  border: none;
  border-radius: 20px;
  margin: auto;
  --inset: clamp(16px, 4vw, 24px);
  padding: 0;
  &[open] {
    display: flex;
    flex-direction: column;
  }
  header, footer {
    padding: calc(2 * var(--ks-space)) var(--inset);
  }
  header {
    border-bottom: 1px solid var(--ks-line);
  }
  .dialog-body {
    overflow-y: auto;
    overscroll-behavior: contain;
    scroll-padding: var(--inset);
    padding: var(--inset);
  }
  footer {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: var(--ks-space);
    border-top: 1px solid var(--ks-line);
  }
  footer button {
    min-height: 44px;
    color: var(--green);
    padding-inline: calc(2 * var(--ks-space));
  }
  footer button.danger {
    background: var(--ui-error);
    color: white;
  }
  input, textarea {
    accent-color: var(--green);
    &:focus-visible {
      outline: 2px solid var(--green);
      outline-offset: 2px;
    }
  }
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
    margin: 0;
    padding: var(--ks-space) var(--inset);
    max-height: 20dvh;
    overflow: auto;
  }
  form {
    display: grid;
    gap: 14px;
    margin: 0;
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
