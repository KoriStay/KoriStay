<script setup lang="ts">
import { thumbnail } from '../thumbnail'
import {
  Palette,
  CloudCheck,
  History,
  Layers,
  LayoutTemplate,
  Settings2,
  EyeOff,
  ArrowUpRight,
  AlertCircle,
  Check,
} from '@lucide/vue'
import SectionHeader from '~/components/ui/molecules/SectionHeader.vue'
import ResourceDialog from '~/components/ui/molecules/ResourceDialog.vue'
import { useWorkspaceContext } from '~/features/workspace/context'
import { useWebsite } from '../composables/useWebsite'
import { useInventory } from '../composables/useInventory'
import { groups, sections, sectionLabels, pageFields, plans } from '../fields'
import type { Action, Version, Media } from '../types'
import LayoutTools from './LayoutTools.vue'
import ContentFields from './ContentFields.vue'
import LivePreview from './LivePreview.vue'
import ThemePicker from './ThemePicker.vue'
import TemplatePicker from './TemplatePicker.vue'
import VersionList from './VersionList.vue'
import InventoryFields from './InventoryFields.vue'

const preview = ref(false)
const workspace = useWorkspaceContext()
const {
  site,
  draft,
  media,
  editable,
  busy,
  dirty,
  issue,
  notice,
  errors,
  save,
  apply,
  canLeave,
  refresh,
} = useWebsite()
const { properties, units, problem, loading: inventoryLoading, load } = useInventory()
const tabs = [
  { id: 'home', label: 'Beranda', icon: Layers },
  { id: 'template', label: 'Template', icon: LayoutTemplate },
  { id: 'theme', label: 'Tema', icon: Palette },
  { id: 'settings', label: 'Pengaturan', icon: Settings2 },
  { id: 'versions', label: 'Riwayat', icon: History },
] as const
const settings = [
  { id: 'brand', label: 'Identitas website' },
  { id: 'contact', label: 'Kontak' },
  { id: 'legal', label: 'Informasi usaha' },
  { id: 'seo', label: 'SEO website' },
  { id: 'inventory', label: 'Properti dan unit' },
] as const
const tab = ref<(typeof tabs)[number]['id']>('home')
const setting = ref<(typeof settings)[number]['id']>('brand')
const locale = ref<'id' | 'en'>('id')
const index = ref(0)
const position = ref(0)
const rules = computed(() => plans[workspace.access.value?.plan?.name ?? 'starter'] ?? plans.starter)
watch(draft, (next, old) => {
  const previous = old?.pages[position.value]
  const target = next?.pages.findIndex((p) => p.id === previous?.id) ?? -1
  position.value = Math.max(0, target)
  if (!next || target < 0) {
    index.value = 0
    return
  }
  const selected = previous?.sections[index.value]?.id
  index.value = next.pages[target]!.sections.findIndex((s) => s.id === selected)
})
const page = computed(() => draft.value?.pages[position.value])
const dragging = ref<number>()
function drop(target: number) {
  const from = dragging.value
  dragging.value = undefined
  const rows = page.value?.sections
  if (!rows || readonly.value || !rules.value.edit_sections || from === undefined || !rows[from]) return
  rows.splice(target, 0, ...rows.splice(from, 1))
  index.value = target
}
const section = computed(() => page.value?.sections[index.value])
const path = (i: number) => 'content.pages.' + position.value + '.sections.' + i
const invalid = (prefix: string) =>
  Object.keys(errors.value).some((k) => k === prefix || k.startsWith(prefix + '.'))
const title = computed(() => {
  if (tab.value === 'home')
    return section.value ? sectionLabels[section.value.type] : 'Judul dan SEO halaman'
  if (tab.value === 'settings') return settings.find((item) => item.id === setting.value)?.label
  if (tab.value === 'theme') return 'Tema website'
  return tab.value === 'template' ? 'Pilih gaya website' : 'Riwayat terbit'
})
const siteUrl = computed(() => {
  const host = site.value?.primary_host
  if (!host || !/^[a-z0-9-]+(?:\.[a-z0-9-]+)+$/.test(host)) return
  return import.meta.dev && host.endsWith('.localhost') ? 'http://' + host + ':3101' : 'https://' + host
})
const locked = computed(() => !!busy.value || dirty.value)
const readonly = computed(() => !editable.value || !!(busy.value && busy.value !== 'saving'))
const status = computed(() =>
  busy.value === 'saving'
    ? 'Menyimpan…'
    : dirty.value
      ? 'Belum tersimpan'
      : !editable.value
        ? 'Hanya baca'
        : site.value?.revision
          ? 'Draf tersimpan'
          : 'Draf awal',
)
const activeFields = computed(() => {
  if (tab.value === 'home') {
    const row = section.value
    if (row)
      return {
        fields: sections[row.type].fields,
        values: row.content,
        path: path(index.value) + '.content',
      }
    if (page.value)
      return { fields: pageFields, values: page.value, path: 'content.pages.' + position.value }
  }
  if (tab.value === 'settings' && setting.value !== 'inventory' && draft.value)
    return {
      fields: groups[setting.value],
      values: draft.value[setting.value],
      path: 'content.' + setting.value,
    }
  return undefined
})
let loaded = false
watchEffect(() => {
  if (
    !loaded &&
    ((tab.value === 'settings' && setting.value === 'inventory') ||
      (activeFields.value && 'property' in activeFields.value.fields))
  ) {
    loaded = true
    void load()
  }
})
function remember(items: Media[]) {
  for (const item of items) media.value[item.id] = item
}
const dialog = ref<InstanceType<typeof ResourceDialog>>()
const operation = ref<Action>('publish')
const version = ref<Version>()
const actions = { publish: 'Terbitkan', restore: 'Salin ke draf', discard: 'Buang draf' }
function confirmAction(action: Action, v?: Version) {
  operation.value = action
  version.value = v
  dialog.value?.showModal()
}
async function submit() {
  dialog.value?.close()
  await apply(operation.value, version.value?.id)
  if (!issue.value && operation.value !== 'publish') tab.value = 'home'
}
watch(errors, async (fields) => {
  const key = Object.keys(fields)[0]
  if (!key) return
  const parts = key.split('.')
  locale.value = key.endsWith('.en') ? 'en' : 'id'
  if (parts[1] === 'pages') {
    tab.value = 'home'
    if (draft.value?.pages[Number(parts[2])]) position.value = Number(parts[2])
    index.value = parts[3] === 'sections' ? Number(parts[4]) : -1
  } else if (parts[1] === 'theme') tab.value = 'theme'
  else if (parts[1] === 'template') tab.value = 'template'
  else {
    tab.value = 'settings'
    setting.value = settings.find((item) => item.id === parts[1])?.id ?? 'inventory'
  }
  await nextTick()
  document.querySelector('.editor [data-field]:has([role=alert])')?.scrollIntoView({ block: 'center' })
})
defineExpose({ refresh, canLeave, loading: computed(() => !!busy.value) })
</script>
<template>
  <div class="editor">
    <SectionHeader
      title="Website villa"
      :hint="
        site?.published
          ? 'Versi ' +
            site.published.number +
            ' terbit · ' +
            new Date(site.published.published_at).toLocaleDateString('id-ID', { dateStyle: 'medium' })
          : 'Kelola tampilan dan isi website untuk tamu.'
      "
    >
      <div v-if="site" class="actions">
        <UButton variant="outline" class="save" :aria-pressed="preview" @click="preview = !preview">{{
          preview ? 'Tutup pratinjau' : 'Pratinjau'
        }}</UButton>
        <span class="status" role="status"><CloudCheck v-if="!dirty" :size="17" />{{ status }}</span>
        <UButton
          v-if="editable && dirty"
          class="save"
          variant="outline"
          :loading="busy === 'saving'"
          @click="save"
          >Simpan</UButton
        >
        <UButton
          v-if="workspace.can('website.publish')"
          size="lg"
          :disabled="locked || site.unpublished_changes === 0"
          @click="confirmAction('publish')"
          >Terbitkan{{ site.unpublished_changes !== null ? ' (' + site.unpublished_changes + ')' : ''
          }}<ArrowUpRight :size="16"
        /></UButton>
      </div>
    </SectionHeader>
    <a
      v-if="siteUrl"
      class="inline-flex items-center gap-2 text-sm text-primary mb-4"
      :href="siteUrl"
      target="_blank"
      rel="noopener noreferrer"
      >{{ site?.primary_host }}<ArrowUpRight :size="16"
    /></a>
    <p v-if="issue" class="feedback error" role="alert">
      {{ issue }} <UButton v-if="!site" variant="outline" @click="refresh">Coba lagi</UButton
      ><UButton v-else-if="dirty" variant="outline" @click="refresh">Muat ulang draf</UButton>
    </p>
    <p v-if="notice" class="feedback" role="status"><Check :size="16" />{{ notice }}</p>
    <p v-if="!site && busy">Memuat website…</p>
    <template v-if="site && draft && page">
      <div class="studio" :class="{ split: preview }">
        <LivePreview
          v-if="preview"
          :draft="draft"
          :position="position"
          :media="media"
          :en="locale === 'en'"
          @close="preview = false"
        />
        <div class="forms">
          <div class="tabs">
            <button
              v-for="item in tabs"
              :key="item.id"
              :aria-pressed="tab === item.id"
              @click="tab = item.id"
            >
              <component :is="item.icon" :size="17" />{{ item.label }}
            </button>
          </div>
          <div
            class="layout"
            :class="{ single: tab === 'theme' || tab === 'template' || tab === 'versions' }"
          >
            <nav v-if="tab === 'home' || tab === 'settings'" class="card" aria-label="Bagian editor">
              <button class="theme" @click="tab = 'template'">
                <img :src="thumbnail(draft.template)" alt="" /><span
                  >Template<strong>{{ draft.template }}</strong></span
                ><LayoutTemplate :size="18" />
              </button>
              <template v-if="tab === 'home'">
                <LayoutTools
                  v-model="draft"
                  v-model:position="position"
                  v-model:index="index"
                  :readonly="readonly"
                />
                <div class="section-list">
                  <p>{{ position ? 'Isi halaman' : 'Isi beranda' }}</p>
                  <button
                    v-for="(row, i) in page.sections"
                    :key="row.id"
                    :aria-pressed="i === index"
                    :draggable="rules.edit_sections && !readonly"
                    @dragstart="dragging = i"
                    @dragend="dragging = undefined"
                    @dragover.prevent
                    @drop.prevent="drop(i)"
                    @click="index = i"
                  >
                    <span class="num">{{ String(i + 1).padStart(2, '0') }}</span>{{
                      sectionLabels[row.type]
                    }}
                    <AlertCircle
                      v-if="invalid(path(i))"
                      class="ml-auto text-error"
                      :size="16"
                      aria-label="Perlu diperiksa"
                    />
                    <EyeOff
                      v-else-if="!row.visible"
                      class="ml-auto"
                      :size="15"
                      aria-label="Disembunyikan"
                    />
                  </button>
                  <button :aria-pressed="index === -1" @click="index = -1">Judul dan SEO halaman</button>
                </div>
              </template>
              <template v-else
                ><p>Pengaturan</p>
                <button
                  v-for="item in settings"
                  :key="item.id"
                  :aria-pressed="setting === item.id"
                  @click="setting = item.id"
                >
                  {{ item.label
                  }}<AlertCircle
                    v-if="invalid('content.' + item.id)"
                    class="ml-auto text-error"
                    :size="16"
                  /></button
              ></template>
            </nav>
            <div class="card panel">
              <div class="heading">
                <h2>{{ title }}</h2>
                <div
                  v-if="tab === 'home' || (tab === 'settings' && ['seo', 'inventory'].includes(setting))"
                  class="locale"
                  aria-label="Bahasa konten"
                >
                  <button
                    v-for="lang in ['id', 'en'] as const"
                    :key="lang"
                    :aria-pressed="locale === lang"
                    @click="locale = lang"
                  >
                    {{ lang.toUpperCase() }}
                  </button>
                </div>
              </div>
              <div v-if="tab === 'home' && section" class="visibility">
                <span>{{ sections[section.type].description }}</span>
                <USwitch
                  v-model="section.visible"
                  :label="section.visible ? 'Tampil' : 'Tersembunyi'"
                  :disabled="readonly"
                />
              </div>
              <p v-if="tab === 'template'" class="hint">
                Gambar memakai data contoh. Mengganti template mempertahankan isi draf Anda.
              </p>
              <p v-if="problem" role="alert">
                Gagal memuat properti dan unit. <button @click="load">Coba lagi</button>
              </p>
              <VersionList
                v-if="tab === 'versions'"
                :key="site.revision"
                :published="site.published?.number"
                :editable="editable"
                :locked="locked"
                @restore="confirmAction('restore', $event)"
              />
              <template v-else-if="tab === 'settings' && setting === 'inventory'">
                <p v-if="inventoryLoading">Memuat properti dan unit…</p>
                <InventoryFields
                  v-else
                  v-model="draft"
                  :units="units"
                  :properties="properties"
                  :errors="errors"
                  :locale="locale"
                  :readonly="readonly"
                />
              </template>
              <fieldset v-else :disabled="readonly">
                <ThemePicker
                  v-if="tab === 'theme'"
                  v-model="draft.theme"
                  :allowed="rules.theme"
                  :readonly="readonly"
                />
                <TemplatePicker v-if="tab === 'template'" v-model="draft.template" />
                <label
                  v-if="tab === 'home' && position && !section"
                  class="grid gap-2 mb-4"
                  :data-field="'content.pages.' + position + '.slug'"
                  >Alamat halaman
                  <input
                    v-model="page.slug"
                    placeholder="contoh: paket-bulan-madu"
                    :readonly="readonly || !rules.extra_pages"
                    maxlength="60"
                  />
                  <small v-if="invalid('content.pages.' + position + '.slug')" role="alert"
                    >Gunakan alamat unik dengan huruf kecil, angka dan tanda hubung. Hindari alamat
                    sistem.</small
                  >
                </label>
                <ContentFields
                  v-if="activeFields"
                  :key="activeFields.path"
                  v-bind="activeFields"
                  :readonly="readonly"
                  :properties="properties"
                  :media="media"
                  :errors="errors"
                  :locale="locale"
                  @photos="remember"
                />
              </fieldset>
              <div class="foot">
                <span v-if="site.restored_from">Draf dari versi {{ site.restored_from }}</span>
                <span v-else-if="site.updated_at"
                  >{{ site.updated_by?.name }} ·
                  {{
                    new Date(site.updated_at).toLocaleString('id-ID', {
                      dateStyle: 'medium',
                      timeStyle: 'short',
                    })
                  }}</span
                >
                <span v-else>Belum diterbitkan</span>
                <UButton
                  v-if="editable && site.published && site.unpublished_changes"
                  variant="ghost"
                  color="error"
                  :disabled="locked"
                  @click="confirmAction('discard')"
                  >Buang draf</UButton
                >
              </div>
            </div>
          </div>
        </div>
      </div></template
    >
    <ResourceDialog
      ref="dialog"
      :title="actions[operation]"
      :ready="true"
      :busy="false"
      issue=""
      :danger="operation === 'discard'"
      :submit-label="actions[operation]"
      @submit="submit"
    >
      <p v-if="operation === 'restore'">
        Versi {{ version?.number }} akan menggantikan draf saat ini. Versi ini akan disalin ke draf.
        Harga, ketersediaan, foto unit dan informasi properti tetap memakai data terbaru.
      </p>
      <p v-else-if="operation === 'discard'">
        Perubahan yang belum diterbitkan akan hilang. Draf kembali ke versi
        {{ site?.published?.number }}.
      </p>
      <p v-else>
        Terbitkan draf sebagai versi baru? Versi sebelumnya tetap tersedia di riwayat. Tamu akan melihat
        perubahan ini di situs villa.
      </p>
    </ResourceDialog>
  </div>
</template>
<style scoped src="./editor.css"></style>
