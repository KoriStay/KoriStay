<script setup lang="ts" generic="T extends { id: string | number }">
import { CircleAlert, Inbox, LoaderCircle } from '@lucide/vue'
import type { PaginatedResponse, CollectionFilter, CollectionQuery } from '~/shared/types/api'
import ResourceCollection from './ResourceCollection.vue'
import SectionHeader from './SectionHeader.vue'
import PaginationControls from './PaginationControls.vue'
defineProps<{
  title: string
  hint: string
  section: string
  result?: PaginatedResponse<T>
  page: number
  loading: boolean
  message: string
  failed: boolean
  cards?: boolean
  search?: string
  filters?: CollectionFilter[]
}>()
defineSlots<{ actions(): unknown; default(props: { row: T }): unknown }>()
const emit = defineEmits<{ filter: [query: CollectionQuery]; page: [page: number]; refresh: [] }>()
</script>

<template>
  <SectionHeader :title="title" :hint="hint" :total="result?.meta.total"
    ><slot name="actions"
  /></SectionHeader>
  <ResourceCollection
    :rows="result?.data"
    :section="section"
    :loading="loading"
    :cards="cards"
    :search="search"
    :filters="filters"
    @filter="emit('filter', $event)"
  >
    <template #default="{ row }"><slot :row="row" /></template>
  </ResourceCollection>
  <PaginationControls
    v-if="result"
    :page="page"
    :last-page="result.meta.last_page"
    :loading="loading"
    @change="emit('page', $event)"
  />
  <div v-if="message || result?.data.length === 0" class="notice" role="status">
    <LoaderCircle v-if="loading" class="animate-spin" aria-hidden="true" />
    <CircleAlert v-else-if="failed" class="error" aria-hidden="true" />
    <Inbox v-else aria-hidden="true" />
    {{ !message ? 'Belum ada data ' + title.toLowerCase() + '.' : message }}
    <button v-if="failed && !loading" @click="emit('refresh')">Coba lagi</button>
  </div>
</template>

<style scoped>
.notice {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 12px;
  padding: calc(6 * var(--ks-space)) calc(2 * var(--ks-space));
  background: white;
  border: 1px solid var(--line);
  border-radius: var(--ks-radius);
  text-align: center;
  color: var(--sub);
  font-size: 13px;
}
.error {
  color: var(--ui-error);
}
button {
  padding: var(--ks-space) calc(2 * var(--ks-space));
  border-radius: var(--ks-pill);
  background: var(--soft);
  color: var(--accent);
}
</style>
