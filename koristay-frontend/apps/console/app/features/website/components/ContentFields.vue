<script setup lang="ts">
import { Plus, Trash2, ArrowUp, ArrowDown } from '@lucide/vue'
import PhotoField from '~/features/media/components/PhotoField.vue'
import { labels, tips, feedback, type Field } from '../fields'
import type { Localized, SectionContent } from '../../../../../../layers/shared/website/content'
import type { Errors, Media } from '../types'

const props = defineProps<{
  fields: Record<string, Field>
  values: object
  path: string
  locale: 'id' | 'en'
  errors: Errors
  readonly: boolean
  media: Record<string, Media>
  properties: { name: string; id: string }[]
}>()
const emit = defineEmits<{ photos: [items: Media[]] }>()
const model = computed(() => props.values as Record<string, unknown>)
function local(key: string) {
  return model.value[key] as Localized
}
function items(key: string) {
  return model.value[key] as SectionContent['faq']['items']
}
function error(key: string) {
  const prefix = props.path + '.' + key
  const name = Object.keys(props.errors).find((k) => k === prefix || k.startsWith(prefix + '.'))
  return name ? feedback(props.errors[name]?.[0]) : ''
}
function add(key: string) {
  const id =
    'i_' +
    Array.from(crypto.getRandomValues(new Uint8Array(4)), (byte) =>
      byte.toString(16).padStart(2, '0'),
    ).join('')
  items(key).push({ id, content: { question: { id: null, en: null }, answer: { id: null, en: null } } })
}
function move(key: string, i: number, delta: number) {
  const list = items(key)
  list.splice(i + delta, 0, ...list.splice(i, 1))
}
function changePhotos(key: string, list: boolean, photos: Media[]) {
  emit('photos', photos)
  model.value[key] = list ? photos.map((p) => p.id) : (photos[0]?.id ?? null)
}
const uid = useId()
</script>
<template>
  <div class="fields">
    <div v-for="(field, key) in fields" :key="key" :data-field="path + '.' + key">
      <label :for="uid + key"
        >{{ labels[key]
        }}<span
          v-if="field.required && (!field.type.startsWith('localized') || locale === 'id')"
          class="required"
        >
          *</span
        ></label
      >
      <template v-if="field.type.startsWith('localized')">
        <textarea
          v-if="field.type === 'localized_paragraphs'"
          :id="uid + key"
          v-model="local(key)[locale]"
          :maxlength="field.max"
          rows="5"
          :lang="locale"
        />
        <input
          v-else
          :id="uid + key"
          v-model="local(key)[locale]"
          :maxlength="field.max"
          :lang="locale"
        />
      </template>
      <div v-else-if="field.type === 'text'" class="flex items-center gap-2">
        <input v-if="key === 'color'" v-model="model[key]" type="color" aria-label="Pilih warna" />
        <input :id="uid + key" v-model="model[key]" :maxlength="field.max" />
      </div>
      <select v-else-if="field.type === 'select'" :id="uid + key" v-model="model[key]">
        <option v-for="option in field.options" :key="option" :value="option">
          {{ labels[option] }}
        </option>
      </select>
      <select
        v-else-if="field.type === 'property_ref'"
        :id="uid + key"
        v-model="model[key]"
        :disabled="!properties.length"
      >
        <option :value="null">Semua properti</option>
        <option v-if="model[key] && !properties.some((p) => p.id === model[key])" :value="model[key]">
          Properti terpilih
        </option>
        <option v-for="property in properties" :key="property.id" :value="property.id">
          {{ property.name }}
        </option>
      </select>
      <USwitch
        v-else-if="field.type === 'boolean'"
        :id="uid + key"
        :model-value="!!model[key]"
        :disabled="readonly"
        @update:model-value="model[key] = $event"
      />
      <PhotoField
        v-else-if="field.type === 'media' || field.type === 'media_list'"
        :media="media"
        :readonly="readonly"
        :max="field.max ?? 1"
        :ids="
          field.type === 'media_list' ? (model[key] as string[]) : model[key] ? [String(model[key])] : []
        "
        @change="changePhotos(key, field.type === 'media_list', $event)"
      />
      <template v-else-if="field.type === 'repeater'">
        <div v-for="(item, i) in items(key)" :key="item.id" class="faq-item">
          <div class="flex items-center gap-2 mb-3">
            <strong class="mr-auto">#{{ i + 1 }}</strong>
            <template v-if="!readonly">
              <UButton
                variant="ghost"
                aria-label="Naikkan pertanyaan"
                :disabled="i === 0"
                @click="move(key, i, -1)"
                ><ArrowUp :size="16"
              /></UButton>
              <UButton
                variant="ghost"
                aria-label="Turunkan pertanyaan"
                :disabled="i === items(key).length - 1"
                @click="move(key, i, 1)"
                ><ArrowDown :size="16"
              /></UButton>
              <UButton
                variant="ghost"
                color="error"
                aria-label="Hapus pertanyaan"
                @click="items(key).splice(i, 1)"
                ><Trash2 :size="16"
              /></UButton>
            </template>
          </div>
          <ContentFields
            :values="item.content"
            :path="path + '.' + key + '.' + i + '.content'"
            :fields="field.item!"
            :locale="locale"
            :errors="errors"
            :readonly="readonly"
            :media="media"
            :properties="properties"
          />
        </div>
        <UButton
          v-if="!readonly"
          variant="outline"
          :disabled="items(key).length >= field.max!"
          @click="add(key)"
          ><Plus :size="16" />Tambah pertanyaan</UButton
        >
      </template>
      <small v-if="tips[key]">{{ tips[key] }}</small>
      <p v-if="error(key)" role="alert">{{ error(key) }}</p>
    </div>
  </div>
</template>
<style scoped>
.fields {
  display: grid;
  gap: 20px;
  min-width: 0;
}
.required,
[role='alert'] {
  color: var(--ui-error);
}
.faq-item {
  border: 1px solid var(--line);
  border-radius: 12px;
  padding: 16px;
  margin-bottom: 14px;
}
small,
[role='alert'] {
  display: block;
  font-size: 12px;
  margin-top: 6px;
}
</style>
