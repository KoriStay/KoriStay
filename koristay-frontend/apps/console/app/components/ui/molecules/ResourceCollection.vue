<script setup lang="ts" generic="T extends { id: string | number }">
import SelectField from '../atoms/SelectField.vue'
import { Search, SlidersHorizontal, RotateCcw } from '@lucide/vue'
import type { CollectionFilter, CollectionQuery } from '~/shared/types/api'
import { statusLabels } from '~/shared/utils/format'
defineProps<{
  rows?: T[]
  loading: boolean
  cards?: boolean
  section: string
  search?: string
  filters?: CollectionFilter[]
}>()
defineSlots<{ default(props: { row: T }): unknown }>()
const emit = defineEmits<{ filter: [query: CollectionQuery] }>()
const query = ref<Record<string, string>>({})
const applied = ref(false)
function apply() {
  applied.value = Object.values(query.value).some(Boolean)
  emit('filter', Object.fromEntries(Object.entries(query.value).filter(([, value]) => value)))
}
function reset() {
  query.value = {}
  apply()
}
</script>

<template>
  <div class="resource-collection">
    <form class="tools" @submit.prevent="apply">
      <label v-if="search" class="search"
        ><Search :size="17" />
        <input
          v-model.trim="query.search"
          type="search"
          maxlength="100"
          :placeholder="search"
          :aria-label="search"
        />
      </label>
      <template v-for="filter in filters" :key="filter.key">
        <SelectField
          v-if="filter.kind === 'select'"
          v-model="query[filter.key]"
          :options="
            (filter.options || []).map((option) => ({
              ...option,
              label: statusLabels[option.label] || option.label,
            }))
          "
          :placeholder="filter.label"
          :aria-label="filter.label"
          clearable
          empty-value=""
        />
        <label v-else
          >{{ filter.label }}
          <input
            v-model.trim="query[filter.key]"
            :type="filter.kind || 'text'"
            :aria-label="filter.label"
            :maxlength="filter.kind === 'date' ? undefined : 100"
            :pattern="filter.pattern"
            :min="filter.minKey ? query[filter.minKey] : undefined"
          />
        </label>
      </template>
      <div class="filter-actions">
        <UButton type="submit" variant="soft" :disabled="loading">
          <SlidersHorizontal v-if="filters?.length" :size="16" />
          <Search v-else :size="16" />
          {{ filters?.length ? 'Terapkan' : 'Cari' }}
        </UButton>
        <button v-if="applied || Object.values(query).some(Boolean)" type="button" @click="reset">
          <RotateCcw :size="15" /> Reset
        </button>
      </div>
    </form>
    <div v-if="rows?.length" :class="cards ? 'cards' : 'ledger'">
      <article v-for="row in rows" :key="row.id" :class="section"><slot :row="row" /></article>
    </div>
  </div>
</template>
<style src="./collection.css" />
