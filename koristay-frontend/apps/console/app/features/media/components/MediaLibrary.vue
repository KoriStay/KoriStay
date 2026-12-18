<script setup lang="ts">
import ResourceDialog from '~/components/ui/molecules/ResourceDialog.vue'
import SelectField from '~/components/ui/atoms/SelectField.vue'
import { useWorkspaceContext } from '~/features/workspace/context'
import { propertiesApi } from '~/features/properties/api/properties.api'
import { collectPages } from '~/shared/api/client'
import { useResourceDialog } from '~/shared/composables/useResourceDialog'
import { statusCode } from '~/shared/utils/errors'
import PhotoField from './PhotoField.vue'
import { mediaApi } from '../api/media.api'
import type { Media } from '../types'
const ctx = useWorkspaceContext()
const library = ref<InstanceType<typeof PhotoField>>()
const refresh = async () => {
  await library.value?.refresh()
}
defineExpose({ refresh })
const { dialog, item, issue, busy, ready, edit, save } = useResourceDialog<Media>(refresh, ctx.expired)
const status = ref('')
const property = ref('')
const properties = ref([{ label: 'Semua properti', value: '' }])
const warning = ref('')
const controller = new AbortController()
onBeforeUnmount(() => controller.abort())
onMounted(async () => {
  if (!ctx.can('properties.view')) return
  try {
    const rows = await collectPages((query) => propertiesApi(ctx.api).list(query, controller.signal))
    properties.value.push(...rows.map((p) => ({ label: p.name, value: p.id })))
  } catch (error) {
    if (controller.signal.aborted) return
    if (statusCode(error) === 401) ctx.expired()
    warning.value = 'Daftar properti gagal dimuat.'
  }
})
const globalWriter = computed(
  () => ctx.full() || (ctx.can('website.update') && ctx.access.value?.property_access === 'all'),
)
const editable = computed(
  () => globalWriter.value || (!!item.value?.property_id && ctx.can('units.update')),
)
const alt = ref(''),
  english = ref(''),
  removing = ref(false)
function inspect(photo: Media) {
  alt.value = photo.alt.id || ''
  english.value = photo.alt.en || ''
  removing.value = false
  void edit('photo', 'Detail foto', photo)
}
async function submit() {
  if (!item.value || !editable.value || (!removing.value && !alt.value.trim())) return
  const id = item.value.id
  await save((signal) => {
    const api = mediaApi(ctx.api, signal)
    return removing.value ? api.remove(id) : api.update(id, alt.value, english.value)
  })
}
</script>
<template>
  <section class="space-y-5">
    <header class="flex flex-wrap justify-between gap-4">
      <div>
        <h2 class="text-xl font-semibold">Pustaka foto</h2>
        <p class="text-sm text-muted">Foto untuk unit dan website villa.</p>
      </div>
      <div class="flex flex-wrap gap-2">
        <SelectField
          v-if="properties.length > 1"
          v-model="property"
          aria-label="Filter properti"
          :options="properties"
        />
        <SelectField
          v-model="status"
          aria-label="Status foto"
          :options="[
            { label: 'Semua status', value: '' },
            { label: 'Siap', value: 'ready' },
            { label: 'Diproses', value: 'processing' },
            { label: 'Gagal', value: 'failed' },
          ]"
        />
      </div>
    </header>
    <p v-if="warning" role="alert">{{ warning }}</p>
    <p v-if="!globalWriter && ctx.can('units.update') && !property" class="text-sm">
      {{
        properties.length > 1
          ? 'Pilih properti untuk mengunggah foto.'
          : 'Unggah foto melalui menu Unit.'
      }}
    </p>
    <p v-else-if="globalWriter || (property && ctx.can('units.update'))" class="text-sm">
      {{
        property
          ? 'Unggahan baru akan terhubung ke properti yang dipilih.'
          : 'Tanpa memilih properti, unggahan bisa dipakai lintas properti di workspace ini.'
      }}
    </p>
    <PhotoField
      :key="property + status"
      ref="library"
      library
      :status="status"
      :property-id="property"
      :readonly="false"
      :max="0"
      :ids="[]"
      :media="{}"
      @inspect="inspect"
      @uploaded="status = ''"
    />
    <ResourceDialog
      ref="dialog"
      :title="removing ? 'Hapus foto?' : 'Detail foto'"
      :busy="busy"
      :ready="ready"
      :issue="issue"
      :disabled="!editable"
      :danger="removing"
      :submit-label="removing ? 'Ya, hapus foto' : 'Simpan'"
      @submit="submit"
    >
      <template v-if="item">
        <img
          v-if="item.variants?.length"
          class="rounded-lg max-h-64 object-contain w-full"
          :src="item.variants.at(-1)?.url"
          :alt="item.alt.id || ''"
          referrerpolicy="no-referrer"
        />
        <p v-if="removing">
          Hapus “{{ item.alt.id }}” dari pustaka secara permanen? Foto yang digunakan unit, draf atau
          versi website tidak bisa dihapus.
        </p>
        <template v-else>
          <p>
            {{ item.is_public ? 'Publik' : 'Privat' }}
            <span v-if="item.width">
              · {{ item.width }} × {{ item.height }} px ·
              {{ Math.ceil((item.bytes || 0) / 1024) }} KB</span
            >
            ·
            {{
              properties.find((p) => p.value === item?.property_id)?.label ||
              (item.property_id ? 'Terkait properti' : 'Tanpa properti')
            }}
          </p>
          <label
            >Deskripsi foto (ID)<input
              v-model="alt"
              required
              pattern=".*\S.*"
              maxlength="150"
              :readonly="!editable"
          /></label>
          <label
            >Deskripsi foto (EN, opsional)<input v-model="english" maxlength="150" :readonly="!editable"
          /></label>
          <UButton
            v-if="editable"
            color="error"
            variant="ghost"
            :disabled="busy"
            @click="removing = true"
            >Hapus foto</UButton
          >
        </template></template
      >
    </ResourceDialog>
  </section>
</template>
