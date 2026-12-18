<script setup lang="ts">
import { previewOrigins } from '../../shared/previewOrigins'
import WebsiteSections from '../features/templates/WebsiteSections.vue'
import type { PublishedSite } from '../../shared/types/site'
import type { WebsiteHome } from '../../shared/types/website'
import { villaLayouts, villaTemplates } from '../../../../layers/shared/templates'
import '../../../../layers/shared/villa-themes.css'
import type { WebsiteGroups } from '../../../../layers/shared/website/content'
interface MessageDraft extends Pick<WebsiteGroups, 'brand' | 'contact' | 'legal'> {
  theme: PublishedSite['theme']
  template: PublishedSite['template']
  pages: { title: WebsiteGroups['seo']['title']; sections: WebsiteHome['sections'] }[]
  properties: ({ id: string } & WebsiteGroups['property_texts'])[]
  unit_order: number[]
}
const config = previewOrigins(useRuntimeConfig().public)
const origin = config.editor.origin
const base = shallowRef<PublishedSite>()
const draft = shallowRef<MessageDraft>()
const photos = shallowRef<WebsiteHome['media']>({})
const en = ref(false)
const failed = ref(false)
let controller: AbortController | undefined
const view = computed(() => {
  const saved = base.value
  const d = draft.value
  if (!saved?.home || !d) return
  const media = { ...saved.home.media, ...photos.value }
  const properties = saved.home.properties.map((p) => ({
    ...p,
    ...d.properties.find((item) => item.id === p.id),
  }))
  return {
    ...saved,
    name: d.brand.name || saved.name,
    pageTitle: d.pages[0]?.title,
    brand: d.brand,
    logo: media[d.brand.logo || ''],
    legal: d.legal,
    template: d.template,
    theme: d.theme,
    home: {
      ...saved.home,
      media,
      sections: d.pages[0]!.sections,
      contact: d.contact,
      unit_order: d.unit_order,
      properties,
    },
  }
})
function notify(type: string) {
  window.parent.postMessage({ type }, origin)
}
async function receive(event: MessageEvent) {
  if (event.origin !== origin || event.source !== window.parent || !event.data) return
  const { type, token, tenant, draft: value, media } = event.data
  if (
    type === 'ks:draft' &&
    value?.schema_version === 1 &&
    villaTemplates.includes(value.template) &&
    Array.isArray(value.pages?.[0]?.sections) &&
    Array.isArray(value.properties) &&
    Array.isArray(value.unit_order) &&
    value.brand &&
    value.contact &&
    value.legal &&
    media &&
    typeof event.data.en === 'boolean'
  ) {
    draft.value = value
    photos.value = media
    en.value = event.data.en
  }
  if (type !== 'ks:connect' || typeof token !== 'string' || typeof tenant !== 'string') return
  controller?.abort()
  controller = new AbortController()
  const { signal } = controller
  failed.value = false
  try {
    const data = await $fetch<PublishedSite>('/api/preview', {
      method: 'POST',
      headers: { 'X-Preview-Token': token, 'X-Tenant': tenant },
      signal,
      retry: 0,
    })
    if (signal.aborted) return
    base.value = data
    notify('ks:loaded')
  } catch (error) {
    if (signal.aborted) return
    base.value = undefined
    failed.value = true
    notify((error as { statusCode?: number }).statusCode === 401 ? 'ks:expired' : 'ks:failed')
  }
}
onMounted(() => {
  if (window.parent === window || location.origin !== config.preview.origin) {
    failed.value = true
    return
  }
  window.addEventListener('message', receive)
  notify('ks:ready')
})
onBeforeUnmount(() => {
  controller?.abort()
  window.removeEventListener('message', receive)
})
useHead({ title: 'Pratinjau website', meta: [{ name: 'robots', content: 'noindex,nofollow' }] })
</script>
<template>
  <main
    v-if="view"
    :class="view.template"
    :data-villa-layout="villaLayouts[view.template]"
    @click.capture="($event.target as Element).closest('a') && $event.preventDefault()"
  >
    <WebsiteSections :site="view" :home="view.home" :en="en" />
  </main>
  <p v-else class="p-6">
    {{ failed ? 'Buka pratinjau dari editor website.' : 'Menyiapkan pratinjau…' }}
  </p>
</template>
<style scoped>
main :deep(a) {
  pointer-events: none;
}
</style>
