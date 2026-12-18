<script setup lang="ts">
import { Monitor, Smartphone, X } from '@lucide/vue'
import { useWorkspaceContext } from '~/features/workspace/context'
import { statusCode } from '~/shared/utils/errors'
import { websiteApi } from '../api/website.api'
import type { Draft, Media } from '../types'
const props = defineProps<{
  position: number
  draft: Draft
  media: Record<string, Media>
  en: boolean
}>()
defineEmits<{ close: [] }>()
const context = useWorkspaceContext()
const origin = new URL(useRuntimeConfig().public.previewOrigin).origin
const frame = ref<HTMLIFrameElement>()
const phone = ref(window.innerWidth <= 760)
const viewport = ref<HTMLElement>()
const scale = ref(1)
const observer = new ResizeObserver((entries) => {
  const width = entries[0]?.contentRect.width
  if (width) scale.value = Math.min(1, width / 1200)
})
onMounted(() => observer.observe(viewport.value!))
onBeforeUnmount(() => observer.disconnect())
const issue = ref(false)
const lifetime = new AbortController()
const api = websiteApi(context.api, lifetime.signal)
let renewal: ReturnType<typeof setTimeout> | undefined
let timer: ReturnType<typeof setTimeout> | undefined
let pending = false
let retried = false
function send() {
  if (!frame.value) return
  const used = new Set<string>()
  if (props.draft.brand.logo) used.add(props.draft.brand.logo)
  for (const row of props.draft.pages[props.position]!.sections) {
    const value = row.content
    if ('photo' in value && value.photo) used.add(value.photo)
    if ('photos' in value) for (const id of value.photos) used.add(id)
  }
  const media = Object.fromEntries([...used].map((id) => [id, props.media[id]]))
  frame.value.contentWindow?.postMessage(
    JSON.parse(
      JSON.stringify({
        type: 'ks:draft',
        draft: { ...props.draft, pages: [props.draft.pages[props.position]] },
        en: props.en,
        media,
      }),
    ),
    origin,
  )
}
async function connect() {
  if (pending) return
  pending = true
  clearTimeout(renewal)
  issue.value = false
  try {
    const { data } = await api.preview()
    if (lifetime.signal.aborted) return
    frame.value?.contentWindow?.postMessage(
      { type: 'ks:connect', token: data.token, tenant: context.workspace },
      origin,
    )
    send()
    renewal = setTimeout(connect, Math.max(30000, Date.parse(data.expires_at) - Date.now() - 60000))
  } catch (error) {
    if (lifetime.signal.aborted) return
    if (statusCode(error) === 401) context.expired()
    issue.value = true
  } finally {
    pending = false
  }
}
function receive(event: MessageEvent) {
  if (event.origin !== origin || event.source !== frame.value?.contentWindow) return
  if (event.data?.type === 'ks:ready') {
    retried = false
    void connect()
  }
  if (event.data?.type === 'ks:expired' && !retried) {
    retried = true
    void connect()
  } else if (event.data?.type === 'ks:failed' || event.data?.type === 'ks:expired') issue.value = true
  if (event.data?.type === 'ks:loaded') retried = false
}
watch(
  props,
  () => {
    clearTimeout(timer)
    timer = setTimeout(send, 100)
  },
  { deep: true },
)
onMounted(() => window.addEventListener('message', receive))
onBeforeUnmount(() => {
  window.removeEventListener('message', receive)
  lifetime.abort()
  clearTimeout(renewal)
  clearTimeout(timer)
})
</script>
<template>
  <div class="preview">
    <div class="controls">
      <strong>Pratinjau draf</strong>
      <UButton variant="ghost" aria-label="Desktop" :aria-pressed="!phone" @click="phone = false"
        ><Monitor :size="18"
      /></UButton>
      <UButton variant="ghost" aria-label="Ponsel" :aria-pressed="phone" @click="phone = true"
        ><Smartphone :size="18"
      /></UButton>
      <UButton variant="ghost" aria-label="Tutup" @click="$emit('close')"><X :size="18" /></UButton>
    </div>
    <div v-if="issue" role="alert">
      Pratinjau tidak tersedia. <UButton @click="connect">Coba lagi</UButton>
    </div>
    <div ref="viewport" class="viewport">
      <iframe
        ref="frame"
        :style="
          phone
            ? undefined
            : { width: 100 / scale + '%', height: 100 / scale + '%', transform: 'scale(' + scale + ')' }
        "
        :class="{ phone }"
        :src="origin + '/preview'"
        title="Pratinjau website"
        sandbox="allow-scripts allow-same-origin"
        referrerpolicy="no-referrer"
      />
    </div>
  </div>
</template>
<style scoped>
.preview {
  padding: 12px;
  background: var(--soft);
  border-radius: 16px;
  margin-bottom: 16px;
}
.controls {
  display: flex;
  align-items: center;
  gap: 8px;
  margin-bottom: 10px;
}
strong {
  margin-right: auto;
}
button[aria-pressed='true'] {
  background: white;
}
.viewport {
  height: 65svh;
  overflow: hidden;
  border-radius: 10px;
}
iframe {
  transform-origin: top left;
  display: block;
  background: white;
  width: 100%;
  height: 100%;
  border: 0;
  border-radius: 10px;
  margin: auto;
}
.phone {
  max-width: 390px;
}
@media (max-width: 760px) {
  .preview {
    position: fixed;
    inset: 0;
    z-index: 50;
    margin: 0;
    display: flex;
    flex-direction: column;
    border-radius: 0;
  }
  .preview .viewport {
    flex: 1;
  }
}
</style>
