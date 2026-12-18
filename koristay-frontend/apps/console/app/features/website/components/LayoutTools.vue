<script setup lang="ts">
import { ArrowUp, ArrowDown, Trash2, Plus } from '@lucide/vue'
import {
  defaultContent,
  type SectionKind,
  type WebsiteSection,
} from '../../../../../../layers/shared/website/registry'
import { sections, sectionLabels, plans, limits, defaultHome } from '../fields'
import type { Draft } from '../types'
import { useWorkspaceContext } from '../../workspace/context'
const draft = defineModel<Draft>({ required: true })
const position = defineModel<number>('position', { required: true })
const index = defineModel<number>('index', { required: true })
const props = defineProps<{ readonly: boolean }>()
const ctx = useWorkspaceContext()
const rules = computed(() => plans[ctx.access.value?.plan?.name ?? 'starter'] ?? plans.starter)
const pages = computed(() => draft.value.pages)
const page = computed(() => pages.value[position.value]!)
const rows = computed(() => page.value.sections)
const selected = computed(() => rows.value[index.value])
const extra = computed(() => pages.value.length - 1)
const available = computed(() =>
  (Object.keys(sections) as SectionKind[]).filter(
    (kind) =>
      rows.value.filter((row) => row.type === kind).length <
      (sections[kind].max_per_page ?? limits.sections_per_page),
  ),
)
const kind = ref<SectionKind | ''>('')
const confirm = ref<'page' | 'section'>()
watch([position, index, () => draft.value], () => {
  confirm.value = undefined
  kind.value = ''
})
function selectPage(i: number) {
  position.value = i
  index.value = -1
}
function addPage() {
  if (props.readonly || extra.value >= rules.value.extra_pages) return
  const blank = () => ({ id: null, en: null })
  pages.value.push({
    id: 'p_' + crypto.randomUUID().slice(0, 8),
    slug: null,
    title: blank(),
    seo_title: blank(),
    seo_description: blank(),
    sections: [],
  })
  selectPage(extra.value)
}
function addSection() {
  const type = kind.value
  if (
    props.readonly ||
    !rules.value.edit_sections ||
    type === '' ||
    !available.value.includes(type) ||
    rows.value.length >= limits.sections_per_page
  )
    return
  const original =
    position.value === 0
      ? defaultHome.find(
          (row) =>
            row.type === type && !pages.value.some((p) => p.sections.some((s) => s.id === row.id)),
        )
      : undefined
  rows.value.push({
    id: original?.id ?? 's_' + crypto.randomUUID().slice(0, 8),
    type,
    visible: true,
    content: defaultContent(type),
  } as WebsiteSection)
  index.value = rows.value.length - 1
}
function move(delta: number, isPage = false) {
  const active = isPage ? position : index
  const list = isPage ? pages.value : rows.value
  const target = active.value + delta
  if (props.readonly || !rules.value.edit_sections || target < Number(isPage) || target >= list.length)
    return
  if (isPage) pages.value.splice(target, 0, ...pages.value.splice(position.value, 1))
  else rows.value.splice(target, 0, ...rows.value.splice(index.value, 1))
  active.value = target
}
function remove() {
  if (props.readonly) return
  if (confirm.value === 'page' && position.value > 0) {
    pages.value.splice(position.value, 1)
    selectPage(position.value - 1)
  } else if (
    confirm.value === 'section' &&
    selected.value &&
    (rules.value.edit_sections || selected.value.id.startsWith('s_'))
  ) {
    rows.value.splice(index.value, 1)
    index.value = Math.min(index.value, rows.value.length - 1)
  }
  confirm.value = undefined
}
</script>
<template>
  <div class="tools">
    <label
      >Halaman<select
        :value="position"
        aria-label="Pilih halaman"
        @change="selectPage(Number(($event.target as HTMLSelectElement).value))"
      >
        <option v-for="(p, i) in pages" :key="p.id" :value="i">
          {{ i ? p.title?.id || p.slug || 'Halaman ' + i : 'Beranda' }}
        </option>
      </select></label
    >
    <template v-if="!readonly">
      <div v-if="rules.extra_pages" class="actions">
        <UButton size="xs" variant="soft" :disabled="extra >= rules.extra_pages" @click="addPage"
          ><Plus :size="14" />Tambah halaman</UButton
        >
        <small>{{ extra }} / {{ rules.extra_pages }}</small>
      </div>
      <div v-if="position" class="actions">
        <template v-if="rules.extra_pages">
          <UButton
            variant="outline"
            aria-label="Majukan halaman"
            :disabled="position === 1"
            @click="move(-1, true)"
            ><ArrowUp :size="15"
          /></UButton>
          <UButton
            variant="outline"
            aria-label="Mundurkan halaman"
            :disabled="position === extra"
            @click="move(1, true)"
            ><ArrowDown :size="15"
          /></UButton>
        </template>
        <UButton color="error" size="xs" variant="ghost" @click="confirm = 'page'"
          >Hapus halaman</UButton
        >
      </div>
      <small v-if="position > rules.extra_pages">Halaman dari paket sebelumnya</small>
      <div v-if="rules.edit_sections && rows.length < limits.sections_per_page" class="actions">
        <select v-model="kind" aria-label="Jenis bagian">
          <option value="" disabled>Jenis bagian</option>
          <option v-for="k in available" :key="k" :value="k">{{ sectionLabels[k] }}</option>
        </select>
        <UButton size="xs" variant="soft" :disabled="kind === ''" @click="addSection"
          ><Plus :size="14" />Tambah bagian</UButton
        >
      </div>
      <small v-else-if="rules.edit_sections"
        >Batas {{ limits.sections_per_page }} bagian tercapai.</small
      >
      <template v-if="selected">
        <small v-if="!rules.edit_sections && selected.id.startsWith('s_')"
          >Bagian dari paket sebelumnya</small
        >
        <div v-if="rules.edit_sections || selected.id.startsWith('s_')" class="actions">
          <span>{{ sectionLabels[selected.type] }}</span>
          <template v-if="rules.edit_sections">
            <UButton
              variant="outline"
              aria-label="Naikkan bagian"
              :disabled="index === 0"
              @click="move(-1)"
              ><ArrowUp :size="15"
            /></UButton>
            <UButton
              variant="outline"
              aria-label="Turunkan bagian"
              :disabled="index === rows.length - 1"
              @click="move(1)"
              ><ArrowDown :size="15"
            /></UButton>
          </template>
          <UButton color="error" variant="ghost" aria-label="Hapus bagian" @click="confirm = 'section'"
            ><Trash2 :size="15"
          /></UButton></div
      ></template>
      <div v-if="confirm" class="actions">
        <strong
          >Hapus {{ confirm === 'page' ? 'halaman beserta isinya' : 'bagian ini' }} dari draf?</strong
        ><UButton size="xs" variant="outline" @click="confirm = undefined">Batal</UButton
        ><UButton size="xs" color="error" @click="remove">Ya, hapus</UButton>
      </div>
    </template>
  </div>
</template>
<style scoped>
.tools {
  display: grid;
  gap: 12px;
  padding: 12px;
  font-size: 13px;
  border-bottom: 1px solid var(--line);
  overflow-wrap: anywhere;
}
.tools select {
  display: block;
  width: 100%;
  min-width: 0;
  background: var(--ui-bg);
  border: 1px solid var(--line);
  border-radius: 9px;
  padding: 9px;
  margin-top: 4px;
}
.actions {
  display: flex;
  align-items: center;
  gap: 6px;
  flex-wrap: wrap;
}
.tools small {
  color: var(--sub);
}
</style>
