<script setup lang="ts">
import { ArrowUp, ArrowDown } from '@lucide/vue'
import ContentFields from './ContentFields.vue'
import { groups } from '../fields'
import type { Draft, Errors } from '../types'
const props = defineProps<{
  units: { id: number; name: string }[]
  properties: { name: string; id: string }[]
  locale: 'id' | 'en'
  readonly: boolean
  errors: Errors
}>()
const draft = defineModel<Draft>({ required: true })
const property = ref('')
const current = computed(() => draft.value.properties.findIndex((p) => p.id === property.value))
const blank = () => ({ id: null, en: null })
function start() {
  draft.value.properties.push({
    id: property.value,
    about: blank(),
    directions: blank(),
    rules: blank(),
  })
}
const sorted = computed(() => {
  const order = new Map(draft.value.unit_order.map((id, i) => [id, i]))
  return [...props.units].sort((a, b) => (order.get(a.id) ?? Infinity) - (order.get(b.id) ?? Infinity))
})
function move(i: number, dir: number) {
  const ids = sorted.value.map((u) => u.id)
  ids.splice(i + dir, 0, ...ids.splice(i, 1))
  draft.value.unit_order = ids
}
watch(
  () => props.errors,
  (errors) => {
    const key = Object.keys(errors).find((k) => k.startsWith('content.properties.'))
    if (key) property.value = draft.value.properties[Number(key.split('.')[2])]?.id ?? ''
  },
  { immediate: true },
)
</script>
<template>
  <div class="space-y-4">
    <label v-if="properties.length"
      >Teks per properti
      <select v-model="property">
        <option value="">Pilih properti</option>
        <option v-for="p in properties" :key="p.id" :value="p.id">{{ p.name }}</option>
      </select></label
    >
    <fieldset v-if="current >= 0" :disabled="readonly">
      <ContentFields
        :fields="groups.property_texts"
        :values="draft.properties[current]!"
        :path="'content.properties.' + current"
        :locale="locale"
        :errors="errors"
        :readonly="readonly"
        :properties="properties"
        :media="{}"
      />
    </fieldset>
    <UButton v-else-if="property && !readonly" variant="outline" @click="start"
      >Isi teks properti</UButton
    >
    <p v-else-if="property">Belum ada teks khusus.</p>
    <h3 v-if="units.length" class="font-medium">Urutan unit</h3>
    <div v-for="(unit, i) in sorted" :key="unit.id" class="flex items-center gap-2">
      <span class="mr-auto">{{ i + 1 }}. {{ unit.name }}</span>
      <template v-if="!readonly">
        <UButton
          variant="outline"
          :aria-label="'Naikkan ' + unit.name"
          :disabled="!i"
          @click="move(i, -1)"
          ><ArrowUp :size="16"
        /></UButton>
        <UButton
          variant="outline"
          :aria-label="'Turunkan ' + unit.name"
          :disabled="i === sorted.length - 1"
          @click="move(i, 1)"
          ><ArrowDown :size="16"
        /></UButton>
      </template>
    </div>
    <p v-if="!properties.length && !units.length">Tidak ada properti atau unit yang dapat Anda akses.</p>
  </div>
</template>
