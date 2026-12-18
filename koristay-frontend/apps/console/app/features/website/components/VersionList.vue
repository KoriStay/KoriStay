<script setup lang="ts">
import { useWorkspaceContext } from '~/features/workspace/context'
import { websiteApi } from '../api/website.api'
import { statusCode } from '~/shared/utils/errors'
import type { Version } from '../types'
defineProps<{ editable: boolean; locked: boolean; published?: number }>()
defineEmits<{ restore: [version: Version] }>()
const workspace = useWorkspaceContext()
const lifetime = new AbortController()
const api = websiteApi(workspace.api, lifetime.signal)
const versions = shallowRef<Version[]>([])
const loading = ref(false)
const failed = ref(false)
const page = ref(0)
const last = ref(1)
async function more() {
  loading.value = true
  failed.value = false
  try {
    const result = await api.versions(page.value + 1)
    if (lifetime.signal.aborted) return
    versions.value = [...versions.value, ...result.data]
    last.value = result.meta.last_page
    page.value++
  } catch (error) {
    if (lifetime.signal.aborted) return
    if (statusCode(error) === 401) workspace.expired()
    failed.value = true
  } finally {
    loading.value = false
  }
}
onMounted(more)
onBeforeUnmount(() => lifetime.abort())
</script>
<template>
  <p v-if="!versions.length && !loading && !failed">Belum ada versi terbit.</p>
  <article v-for="v in versions" :key="v.id">
    <div>
      <strong>Versi {{ v.number }}</strong> {{ v.number === published ? ' · Terbit' : '' }}
      <p>
        {{ v.published_by?.name ?? 'Pengguna' }} ·
        {{
          new Date(v.published_at).toLocaleString('id-ID', { dateStyle: 'medium', timeStyle: 'short' })
        }}
      </p>
      <p v-if="v.restored_from">Disalin dari versi {{ v.restored_from }}</p>
    </div>
    <UButton
      v-if="editable && v.number !== published"
      variant="outline"
      :disabled="locked"
      @click="$emit('restore', v)"
      >Salin ke draf</UButton
    >
  </article>
  <p v-if="failed" role="alert">Riwayat gagal dimuat.</p>
  <UButton v-if="page < last" :loading="loading" variant="ghost" @click="more">{{
    failed ? 'Coba lagi' : 'Muat lainnya'
  }}</UButton>
</template>
<style scoped>
article {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  flex-wrap: wrap;
  border-bottom: 1px solid var(--line);
  padding: 16px 0;
}
p {
  font-size: 13px;
  color: var(--sub);
}
</style>
