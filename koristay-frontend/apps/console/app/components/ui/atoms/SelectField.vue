<script setup lang="ts" generic="T extends string | number | undefined">
import type { SelectOption } from '~/shared/types/select'

defineOptions({ inheritAttrs: false })
const props = defineProps<{
  options: readonly SelectOption<Exclude<T, undefined>>[]
  placeholder?: string
  id?: string
  name?: string
  required?: boolean
  disabled?: boolean
  clearable?: boolean
  emptyValue?: T
}>()
const model = defineModel<T>({ required: true })
const element = ref<HTMLElement>()
const portal = shallowRef<HTMLElement>()
const emptyOption = '__ks_empty__'
const clearOption = '__ks_clear__'
const encode = (value: string | number) => (value === '' ? emptyOption : String(value))
const items = computed(() => [
  ...(props.clearable ? [{ label: props.placeholder || 'Semua', value: clearOption }] : []),
  ...props.options.map((option) => ({ label: option.label, value: encode(option.value) })),
])
const selected = computed(() => {
  const option = props.options.find((option) => option.value === model.value)
  return option ? encode(option.value) : props.clearable ? clearOption : undefined
})
function update(value: unknown) {
  if (value === clearOption) model.value = props.emptyValue as T
  else {
    const option = props.options.find((option) => encode(option.value) === value)
    if (option) model.value = option.value as T
  }
}
onMounted(() => {
  portal.value = element.value?.closest('dialog') || undefined
})
</script>

<template>
  <span ref="element" class="ks-select-field">
    <USelect
      v-bind="$attrs"
      :id="id"
      :name="name"
      :required="required"
      :disabled="disabled"
      :items="items"
      :model-value="selected"
      :placeholder="placeholder || 'Pilih'"
      :portal="portal || true"
      :content="{ position: 'popper', sideOffset: 6, collisionPadding: 12 }"
      class="ks-select"
      :ui="{ content: 'ks-select-content', item: 'ks-select-option', trailingIcon: 'ks-select-chevron' }"
      @update:model-value="update"
    />
  </span>
</template>

<style>
.ks-select-field {
  display: inline-block;
  min-width: 0;
  width: 100%;
}
.ks-select {
  width: 100%;
  min-height: 44px;
  border-radius: 10px;
  border: 1px solid var(--ks-line);
  background: white;
  color: var(--ks-ink);
  padding: 11px 38px 11px 14px;
  font: inherit;
  font-size: 13px;
  box-shadow: none;
  cursor: pointer;
  transition:
    border-color var(--ks-motion),
    box-shadow var(--ks-motion);
}
.ks-select:hover {
  border-color: var(--green);
}
.ks-select:focus-visible,
.ks-select[data-state='open'] {
  outline: none;
  border-color: var(--green);
  box-shadow: 0 0 0 3px color-mix(in srgb, var(--green) 13%, transparent);
}
.ks-select:disabled {
  opacity: 0.55;
  cursor: not-allowed;
}
.ks-select-content {
  z-index: 80;
  min-width: var(--reka-select-trigger-width);
  max-width: min(92vw, 440px);
  max-height: min(300px, var(--reka-select-content-available-height));
  border: 1px solid var(--ks-line);
  border-radius: 12px;
  padding: 5px;
  background: white;
  color: var(--ks-ink);
  box-shadow: 0 12px 36px #16332420;
}
.ks-select-option {
  min-height: 38px;
  border-radius: 7px;
  padding: 9px 12px;
  font-size: 13px;
  cursor: pointer;
}
.ks-select-option[data-highlighted],
.ks-select-option[data-state='checked'] {
  background: var(--ks-sage);
  color: var(--green);
}
.ks-select-chevron {
  color: var(--muted);
  transition: transform var(--ks-motion);
}
.ks-select[data-state='open'] .ks-select-chevron {
  transform: rotate(180deg);
}
@media (prefers-reduced-motion: reduce) {
  .ks-select,
  .ks-select-chevron {
    transition: none;
  }
}
</style>
