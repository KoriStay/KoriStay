<script setup lang="ts" generic="T extends { id: string | number }">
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
  <div v-if="message" class="notice" role="status">
    {{ message }}<button v-if="failed && !loading" @click="emit('refresh')">Coba lagi</button>
  </div>
</template>

<style scoped>
.notice {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 12px;
  padding: 28px 0;
  color: var(--sub);
  font-size: 13px;
}
button {
  color: var(--accent);
}
</style>
