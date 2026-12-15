<script setup lang="ts">
import type { TableColumn } from '@nuxt/ui'

type Log = {
  id: string
  event: string
  created_at: string
  actor?: { name: string } | null
  subject?: { type: string; id: string | null } | null
  property_id?: string | null
  tenant_id?: string | null
  old_values?: Record<string, unknown> | null
  new_values?: Record<string, unknown> | null
  metadata?: Record<string, unknown> | null
}

const { slug } = useConsole()
const platform = !slug.value
const event = ref('all')
const from = ref('')
const to = ref('')
const platformOnly = ref(false)
const { rows, total, page, loading, failed, load, refresh } = useWorkspaceList<Log>(
  (platform ? 'admin/' : 'erp/') + 'activity-logs',
  () => ({
    ...(event.value !== 'all' && { event: event.value }),
    ...(from.value && { from: from.value }),
    ...(to.value && { to: to.value }),
    ...(platform && platformOnly.value && { platform_only: 1 }),
  }),
)
watch([event, from, to, platformOnly], refresh)
const filtered = computed(
  () => event.value !== 'all' || !!from.value || !!to.value || platformOnly.value,
)
function clear() {
  event.value = 'all'
  from.value = ''
  to.value = ''
  platformOnly.value = false
}

const events = [
  { label: 'Semua aktivitas', value: 'all' },
  ...Object.entries(eventLabels).map(([value, label]) => ({ label, value })),
]
const subjects: Record<string, string> = {
  tenant: 'Tenant',
  membership: 'Keanggotaan',
  invitation: 'Undangan',
  property: 'Properti',
  role: 'Role',
  user: 'Akun',
  unit: 'Unit',
  booking: 'Reservasi',
}
const when = (iso: string) =>
  new Date(iso).toLocaleString('id-ID', {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  })
const actor = (log: Log) => log.actor?.name || 'Sistem atau tamu'

const wide = { th: 'hidden md:table-cell', td: 'hidden md:table-cell' }
const columns: TableColumn<Log>[] = [
  { accessorKey: 'event', header: 'Aktivitas' },
  { id: 'actor', header: 'Pelaku', meta: { class: wide } },
  { id: 'subject', header: 'Objek', meta: { class: wide } },
  { accessorKey: 'created_at', header: 'Waktu' },
  { id: 'actions', header: () => h('span', { class: 'sr-only' }, 'Aksi') },
]

const detail = ref<Log>()
const show = (value: unknown) =>
  value === null || value === undefined
    ? '—'
    : typeof value === 'object'
      ? JSON.stringify(value)
      : String(value)
// Gabungan field sebelum dan sesudah supaya perubahan terbaca berdampingan.
const changes = computed(() => {
  const before = detail.value?.old_values || {}
  const after = detail.value?.new_values || {}
  return [...new Set([...Object.keys(before), ...Object.keys(after)])].map((key) => ({
    key,
    before: show(before[key]),
    after: show(after[key]),
  }))
})
const extras = computed(() =>
  Object.entries(detail.value?.metadata || {}).map(([key, value]) => ({ key, value: show(value) })),
)
</script>

<template>
  <div class="grid gap-4 max-w-6xl w-full mx-auto">
    <div class="flex flex-wrap items-end gap-3">
      <USelect v-model="event" :items="events" aria-label="Jenis aktivitas" class="w-64" />
      <UFormField label="Dari tanggal" size="sm">
        <UInput v-model="from" type="date" :max="to || undefined" />
      </UFormField>
      <UFormField label="Sampai tanggal" size="sm">
        <UInput v-model="to" type="date" :min="from || undefined" />
      </UFormField>
      <USwitch v-if="platform" v-model="platformOnly" label="Hanya aktivitas platform" class="pb-1.5" />
      <UButton v-if="filtered" color="neutral" variant="ghost" icon="i-lucide-x" @click="clear"
        >Hapus filter</UButton
      >
    </div>

    <ListCard
      v-model:page="page"
      :total="total"
      :loading="loading"
      :failed="failed"
      noun="aktivitas"
      @retry="load"
    >
      <UTable :data="rows" :columns="columns" :loading="loading" class="w-full">
        <template #event-cell="{ row }">
          <div class="grid">
            <span class="font-medium text-highlighted">{{ eventLabel(row.original.event) }}</span>
            <span class="text-xs text-muted font-mono">{{ row.original.event }}</span>
            <span class="text-xs text-muted md:hidden">{{ actor(row.original) }}</span>
          </div>
        </template>
        <template #actor-cell="{ row }">{{ actor(row.original) }}</template>
        <template #subject-cell="{ row }">{{
          row.original.subject ? subjects[row.original.subject.type] || row.original.subject.type : '—'
        }}</template>
        <template #created_at-cell="{ row }">
          <time :datetime="row.original.created_at" class="whitespace-normal">{{
            when(row.original.created_at)
          }}</time>
        </template>
        <template #actions-cell="{ row }">
          <div class="flex justify-end">
            <UButton
              icon="i-lucide-eye"
              color="neutral"
              variant="ghost"
              :aria-label="
                'Detail ' + eventLabel(row.original.event) + ' ' + when(row.original.created_at)
              "
              @click="detail = row.original"
            />
          </div>
        </template>
        <template #empty>
          <div class="py-10 grid gap-2 justify-items-center text-center">
            <UIcon name="i-lucide-history" class="size-8 text-dimmed" />
            <p class="font-medium text-highlighted">
              {{ filtered ? 'Tidak ada aktivitas yang cocok' : 'Belum ada aktivitas tercatat' }}
            </p>
            <p v-if="!platform" class="text-sm text-muted max-w-sm">
              Staf dengan properti terpilih hanya melihat aktivitas di properti yang ditugaskan.
            </p>
          </div>
        </template>
      </UTable>
    </ListCard>

    <USlideover
      :open="!!detail"
      :title="detail ? eventLabel(detail.event) : ''"
      :description="detail ? when(detail.created_at) : ''"
      @update:open="(value) => value || (detail = undefined)"
    >
      <template v-if="detail" #body>
        <div class="grid gap-6 text-sm">
          <dl class="grid grid-cols-[auto_1fr] gap-x-6 gap-y-3">
            <dt class="text-muted">Pelaku</dt>
            <dd>{{ actor(detail) }}</dd>
            <dt class="text-muted">Objek</dt>
            <dd>{{ detail.subject ? subjects[detail.subject.type] || detail.subject.type : '—' }}</dd>
            <dt class="text-muted">Kode</dt>
            <dd class="font-mono text-xs break-all">{{ detail.event }}</dd>
            <dt class="text-muted">Properti</dt>
            <dd>{{ detail.property_id ? 'Terkait satu properti' : 'Tingkat workspace' }}</dd>
          </dl>
          <section v-if="changes.length" class="grid gap-2">
            <h3 class="font-medium text-highlighted">Perubahan</h3>
            <div class="rounded-lg border border-default overflow-x-auto">
              <table class="w-full text-left">
                <thead class="text-xs text-muted">
                  <tr>
                    <th class="px-3 py-2 font-medium">Field</th>
                    <th class="px-3 py-2 font-medium">Sebelum</th>
                    <th class="px-3 py-2 font-medium">Sesudah</th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-default">
                  <tr v-for="c in changes" :key="c.key" class="align-top">
                    <td class="px-3 py-2 font-mono text-xs">{{ c.key }}</td>
                    <td class="px-3 py-2 break-all text-muted">{{ c.before }}</td>
                    <td class="px-3 py-2 break-all">{{ c.after }}</td>
                  </tr>
                </tbody>
              </table>
            </div>
          </section>
          <section v-if="extras.length" class="grid gap-2">
            <h3 class="font-medium text-highlighted">Keterangan</h3>
            <dl class="grid grid-cols-[auto_1fr] gap-x-6 gap-y-2">
              <template v-for="e in extras" :key="e.key">
                <dt class="font-mono text-xs text-muted">{{ e.key }}</dt>
                <dd class="break-all">{{ e.value }}</dd>
              </template>
            </dl>
          </section>
          <p v-if="!changes.length && !extras.length" class="text-muted">
            Aktivitas ini tidak menyimpan rincian tambahan.
          </p>
        </div>
      </template>
    </USlideover>
  </div>
</template>
