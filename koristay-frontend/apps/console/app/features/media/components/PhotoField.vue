<script setup lang="ts">
import { ImagePlus, ChevronLeft, ChevronRight, X, RefreshCw } from '@lucide/vue'
import { useWorkspaceContext } from '~/features/workspace/context'
import { mediaApi } from '../api/media.api'
import { statusCode } from '~/shared/utils/errors'
import type { Media } from '../types'
const props = defineProps<{
  propertyId?: string | null
  library?: boolean
  status?: string
  ids: string[]
  max: number
  media: Record<string, Media>
  readonly: boolean
}>()
const emit = defineEmits<{ uploaded: []; inspect: [item: Media]; change: [items: Media[]] }>()
const workspace = useWorkspaceContext()
function sources(item?: Media) {
  return item?.variants?.map((v) => v.url + ' ' + v.width + 'w').join(', ')
}
const opened = ref(!!props.library)
const canUpload = computed(
  () =>
    !props.readonly &&
    (workspace.full() ||
      (workspace.access.value?.property_access === 'all' && workspace.can('website.update')) ||
      (!!props.propertyId && workspace.can('units.update'))),
)
onMounted(() => {
  if (opened.value) void load(1)
})
defineExpose({ refresh: () => load(page.value) })
const photos = ref<Media[]>([])
const page = ref(1)
const last = ref(1)
const issue = ref('')
const loading = ref(false)
const total = ref(0)
let generation = 0
const alt = ref('')
const english = ref('')
const file = ref<File>()
const input = ref<HTMLInputElement>()
const lifetime = new AbortController()
const api = mediaApi(workspace.api, lifetime.signal)
let poll: ReturnType<typeof setTimeout> | undefined
onBeforeUnmount(() => {
  clearTimeout(poll)
  lifetime.abort()
})
function update(ids: string[], added?: Media) {
  if (props.readonly) return
  emit(
    'change',
    ids
      .map((id) => (added?.id === id ? added : props.media[id]))
      .filter((item): item is Media => !!item),
  )
}
function toggle() {
  opened.value = !opened.value
  if (opened.value) void load(1)
  else clearTimeout(poll)
}
function choose(photo: Media) {
  if (props.library) return emit('inspect', photo)
  if (photo.status !== 'ready' && !(props.propertyId !== undefined && photo.status === 'processing'))
    return
  update(props.max === 1 ? [photo.id] : [...props.ids, photo.id], photo)
  opened.value = false
  clearTimeout(poll)
}
function move(i: number, delta: number) {
  const ids = props.ids.slice()
  ids.splice(i + delta, 0, ...ids.splice(i, 1))
  update(ids)
}
async function load(number: number): Promise<void> {
  const version = ++generation
  clearTimeout(poll)
  loading.value = true
  issue.value = ''
  try {
    const result = await api.media(number, props.status, props.library ? props.propertyId : null)
    if (lifetime.signal.aborted || generation !== version) return
    if (!result.data.length && number > 1) return await load(number - 1)
    photos.value =
      props.library || props.propertyId === undefined
        ? result.data
        : result.data.filter((p) => !p.property_id || p.property_id === props.propertyId)
    total.value = result.meta.total
    last.value = result.meta.last_page
    page.value = number
    if (opened.value) {
      const processing = photos.value.some((photo) => photo.status === 'processing')
      poll = setTimeout(() => load(number), processing ? 4000 : 25 * 60 * 1000)
    }
  } catch (error) {
    if (lifetime.signal.aborted || generation !== version) return
    if (statusCode(error) === 401) workspace.expired()
    issue.value = 'Foto gagal dimuat.'
  } finally {
    if (version === generation) loading.value = false
  }
}
async function compressed(source: File) {
  const image = await createImageBitmap(source)
  try {
    if (source.size <= 10485760 && Math.max(image.width, image.height) <= 6000) return source
    const scale = Math.min(1, 2400 / Math.max(image.width, image.height))
    const canvas = document.createElement('canvas')
    canvas.width = Math.round(image.width * scale)
    canvas.height = Math.round(image.height * scale)
    canvas.getContext('2d')!.drawImage(image, 0, 0, canvas.width, canvas.height)
    const blob = await new Promise<Blob | null>((resolve) => canvas.toBlob(resolve, 'image/webp', 0.88))
    if (!blob || blob.size > 10485760) throw new Error()
    return new File([blob], 'foto.webp', { type: blob.type })
  } finally {
    image.close()
  }
}
async function upload() {
  if (!file.value || !alt.value.trim() || loading.value || !canUpload.value) return
  clearTimeout(poll)
  loading.value = true
  issue.value = ''
  try {
    const body = new FormData()
    body.set('file', await compressed(file.value))
    if (props.propertyId) body.set('property_id', props.propertyId)
    body.set('alt_id', alt.value.trim())
    if (english.value.trim()) body.set('alt_en', english.value.trim())
    await api.upload(body)
    if (lifetime.signal.aborted) return
    emit('uploaded')
    file.value = undefined
    if (input.value) input.value.value = ''
    alt.value = english.value = ''
    await load(1)
  } catch (error) {
    if (lifetime.signal.aborted) return
    if (statusCode(error) === 401) workspace.expired()
    issue.value =
      statusCode(error) === 429
        ? 'Terlalu banyak unggahan. Tunggu sebentar.'
        : 'Gagal mengunggah. Gunakan JPG, PNG atau WebP dan lengkapi deskripsi foto.'
  } finally {
    loading.value = false
  }
}
</script>
<template>
  <div class="space-y-3">
    <div v-if="!library" class="flex flex-wrap gap-3">
      <div v-for="(id, i) in ids" :key="id" class="photo">
        <img
          v-if="media[id]?.variants?.length"
          :src="media[id]?.variants?.[0]?.url"
          :srcset="sources(media[id])"
          sizes="180px"
          :alt="media[id]?.alt.id || ''"
          referrerpolicy="no-referrer"
        />
        <span v-else>{{
          media[id]?.status === 'failed'
            ? 'Gagal diproses'
            : media[id]?.status === 'processing'
              ? 'Sedang diproses'
              : 'Foto belum tersedia'
        }}</span>
        <template v-if="propertyId !== undefined"
          ><strong v-if="!i">Sampul</strong
          ><UButton v-else-if="!readonly" size="xs" variant="ghost" @click="move(i, -i)"
            >Jadikan sampul</UButton
          ></template
        >
        <div v-if="!readonly" class="flex justify-between">
          <button v-if="i" type="button" aria-label="Geser ke kiri" @click="move(i, -1)">
            <ChevronLeft :size="18" />
          </button>
          <button
            v-if="i < ids.length - 1"
            type="button"
            aria-label="Geser ke kanan"
            @click="move(i, 1)"
          >
            <ChevronRight :size="18" />
          </button>
          <button
            type="button"
            aria-label="Lepas foto"
            @click="update(ids.filter((item) => item !== id))"
          >
            <X :size="18" />
          </button>
        </div>
      </div>
    </div>
    <button
      v-if="!library && !readonly && (max === 1 || ids.length < max)"
      type="button"
      class="pick"
      :aria-expanded="opened"
      @click="toggle"
    >
      <ImagePlus :size="19" />{{
        opened ? 'Tutup pustaka' : ids.length && max === 1 ? 'Ganti foto' : 'Pilih atau unggah foto'
      }}
    </button>
    <p v-else-if="!library && !ids.length">Belum ada foto.</p>
    <div v-if="opened" class="library space-y-3">
      <label v-if="canUpload" class="upload">
        Foto baru<input
          ref="input"
          type="file"
          accept="image/jpeg,image/png,image/webp"
          :disabled="loading"
          @change="file = input?.files?.[0]"
      /></label>
      <div v-if="file" class="space-y-3 upload-fields" @keydown.enter.prevent="upload">
        <label>Deskripsi foto (ID)<input v-model="alt" maxlength="150" /></label>
        <label>Deskripsi foto (EN, opsional)<input v-model="english" maxlength="150" /></label>
        <UButton :loading="loading" :disabled="!alt.trim()" @click="upload">Unggah foto</UButton>
      </div>
      <div class="flex items-center justify-between">
        <strong>{{ library ? total + ' foto' : 'Pustaka foto' }}</strong><button
          type="button"
          aria-label="Muat ulang foto"
          :disabled="loading"
          @click="load(page)"
        >
          <RefreshCw :size="16" />
        </button>
      </div>
      <p v-if="issue" role="alert">{{ issue }}</p>
      <p v-else-if="!photos.length">
        {{ loading ? 'Memuat foto…' : 'Tidak ada foto yang sesuai di halaman ini.' }}
      </p>
      <div :class="library ? 'gallery' : 'grid grid-cols-2 gap-3 sm:grid-cols-3'">
        <button
          v-for="photo in photos"
          :key="photo.id"
          type="button"
          :disabled="
            !library &&
            (photo.status === 'failed' ||
              (photo.status === 'processing' && propertyId === undefined) ||
              ids.includes(photo.id))
          "
          @click="choose(photo)"
        >
          <img
            v-if="photo.variants?.length"
            :src="photo.variants[0]?.url"
            :srcset="sources(photo)"
            sizes="200px"
            alt=""
            loading="lazy"
            referrerpolicy="no-referrer"
          />
          <small v-if="library" class="block text-muted"
            >{{ photo.is_public ? 'Publik' : 'Privat' }}
            {{ photo.width ? ' · ' + photo.width + ' × ' + photo.height : '' }}</small
          >{{ photo.alt.id }}
          {{
            photo.status === 'processing'
              ? ' · Diproses'
              : photo.status === 'failed'
                ? ' · Gagal'
                : ids.includes(photo.id)
                  ? ' · Dipilih'
                  : ''
          }}
        </button>
      </div>
      <div v-if="last > 1" class="flex items-center justify-between">
        <UButton variant="ghost" :disabled="loading || page === 1" @click="load(page - 1)"
          >Sebelumnya</UButton
        >{{ page }} / {{ last
        }}<UButton variant="ghost" :disabled="loading || page === last" @click="load(page + 1)"
          >Berikutnya</UButton
        >
      </div>
    </div>
  </div>
</template>
<style scoped>
.gallery {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(min(195px, 100%), 1fr));
  gap: 16px;
}
.gallery button {
  background: var(--ui-bg);
  border-radius: 14px;
  text-align: left;
  border: 1px solid var(--line);
}
.gallery button:hover {
  border-color: var(--accent);
}
.gallery small {
  margin: 10px 0 4px;
}
.upload {
  display: grid;
  gap: 8px;
  border: 1px dashed var(--accent);
  padding: 14px;
  border-radius: 12px;
}
.upload-fields label {
  display: grid;
  gap: 6px;
}
.upload-fields input {
  padding: 10px;
  border-radius: 8px;
  background: var(--ui-bg);
  border: 1px solid var(--line);
}
.upload input::file-selector-button {
  color: var(--accent);
  cursor: pointer;
  font-weight: 600;
  margin-right: 10px;
}
.pick,
.library {
  border-radius: 12px;
  padding: 16px;
  background: var(--soft);
  font-size: 13px;
}
.pick {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  border: 1px dashed var(--accent);
  color: var(--accent);
  width: 100%;
}
.photo {
  width: min(180px, 100%);
}
img {
  width: 100%;
  aspect-ratio: 1.65;
  object-fit: cover;
  border-radius: 9px;
}
button:disabled {
  opacity: 0.6;
}
button:not(.pick) {
  padding: 5px;
  overflow-wrap: anywhere;
}
</style>
