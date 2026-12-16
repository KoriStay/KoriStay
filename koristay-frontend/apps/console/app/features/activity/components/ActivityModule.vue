<script setup lang="ts">
import { History } from '@lucide/vue'
import ModuleFrame from '~/components/ui/molecules/ModuleFrame.vue'
import { useWorkspaceContext } from '~/features/workspace/context'
import { useCollection } from '~/shared/composables/useCollection'
import type { CollectionFilter } from '~/shared/types/api'
import type { ActivityLog } from '../types/activity'
import { activityApi } from '../api/activity.api'
import { activityLabel } from '../utils/labels'
import { day, clock } from '~/shared/utils/format'
const context = useWorkspaceContext()
const api = activityApi(context.api, !context.workspace)
const { result, page, loading, message, failed, load } = useCollection<ActivityLog>(
  (query, signal) => api.list(query, signal),
  context.expired,
)
const reload = () => load()
defineExpose({ refresh: reload, loading })
const filters: CollectionFilter[] = [
  { key: 'event', label: 'Nama event', kind: 'text', pattern: '[a-z][a-z0-9_.\\-]*' },
  { key: 'from', label: 'Dari', kind: 'date' },
  { key: 'to', label: 'Sampai', kind: 'date', minKey: 'from' },
]
function fields(row: ActivityLog) {
  return Object.entries({
    Sebelum: row.old_values,
    Sesudah: row.new_values,
    Konteks: row.metadata,
  }).filter(([, value]) => value && Object.keys(value).length)
}
</script>

<template>
  <ModuleFrame
    title="Aktivitas"
    hint="Telusuri perubahan berdasarkan waktu dan nama event."
    section="activity-logs"
    :result="result"
    :page="page"
    :loading="loading"
    :message="message"
    :failed="failed"
    :filters="filters"
    @filter="load(1, $event)"
    @page="load"
    @refresh="reload"
  >
    <template #default="{ row }"
      ><header>
        <span class="avatar"><History /></span>
        <div>
          <strong>{{ activityLabel(row.event) }}</strong><small
            >{{ row.actor?.name || 'Sistem' }} · {{ day(row.created_at) }}
            {{ clock(row.created_at) }}</small
          >
        </div>
      </header>
      <details class="audit">
        <summary>Detail perubahan</summary>
        <small v-if="row.subject">{{ row.subject.type }} · {{ row.subject.id }}</small
        ><small v-if="row.tenant_id">Tenant · {{ row.tenant_id }}</small
        ><small v-if="row.property_id">Properti · {{ row.property_id }}</small>
        <section v-for="[title, data] in fields(row)" :key="title">
          <b>{{ title }}</b><small v-for="(value, key) in data" :key="key"
            >{{ key }} · {{ value ?? '—' }}</small
          >
        </section>
      </details></template
    >
  </ModuleFrame>
</template>
