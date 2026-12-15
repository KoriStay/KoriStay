<script setup lang="ts">
type Log = { id: string; event: string; created_at: string; actor?: { name: string } | null }
type Count = { total?: number; failed?: boolean }

const { account, slug, access, sections, title, full, can, api, go } = useConsole()
// Dipasang ulang setiap workspace berganti. Respons yang tiba setelah itu dibuang.
const tenant = slug.value
let alive = true
onBeforeUnmount(() => (alive = false))

const scope = tenant ? 'erp/' : 'admin/'
const counted = sections.value.filter((s) => s.key !== 'activity-logs')
const counts = reactive<Record<string, Count>>({})
const logs = ref<Log[]>()
const logsFailed = ref(false)
const showLogs = sections.value.some((s) => s.key === 'activity-logs')

async function load() {
  for (const s of counted) counts[s.key] = {}
  logs.value = undefined
  logsFailed.value = false
  await Promise.all([
    ...counted.map(async (s) => {
      try {
        const res = await api<{ meta: { total: number } }>(
          scope + s.key,
          { query: { per_page: 1 } },
          tenant,
        )
        if (alive) counts[s.key] = { total: res.meta.total }
      } catch {
        if (alive) counts[s.key] = { failed: true }
      }
    }),
    showLogs &&
      api<{ data: Log[] }>(scope + 'activity-logs', { query: { per_page: 5 } }, tenant)
        .then((res) => alive && (logs.value = res.data))
        .catch(() => alive && (logsFailed.value = true)),
  ])
}
onMounted(load)

const role = computed(() => {
  if (!tenant || access.value?.is_super_admin) return 'Super admin'
  if (access.value?.is_owner) return 'Owner'
  return access.value?.roles?.join(', ') || 'Staf'
})
const coverage = computed(() => {
  if (!tenant) return ''
  if (full.value || access.value?.property_access === 'all') return 'Semua properti'
  const n = access.value?.property_ids?.length || 0
  return n ? n + ' properti ditugaskan' : 'Belum ada properti ditugaskan'
})
const unassigned = computed(
  () =>
    !!tenant &&
    !full.value &&
    access.value?.property_access === 'selected' &&
    !access.value.property_ids?.length,
)
const shortcuts = computed(() =>
  [
    !tenant && {
      label: 'Buat tenant',
      icon: 'i-lucide-plus',
      to: 'tenants',
      then: 'tenants|tenants|Buat tenant dan undang owner',
    },
    tenant &&
      can('properties.view') &&
      can('properties.create') &&
      (full.value || access.value?.property_access === 'all') && {
        label: 'Tambah properti',
        icon: 'i-lucide-plus',
        to: 'properties',
        then: 'properties|properties|Tambah properti',
      },
    tenant &&
      can('staff.view') &&
      can('staff.invite') &&
      can('roles.view') && {
        label: 'Undang staf',
        icon: 'i-lucide-user-plus',
        to: 'staff/invitations',
        then: 'staff/invitations|invite|Undang staf',
      },
    tenant &&
      can('roles.view') &&
      can('roles.create') && {
        label: 'Buat role',
        icon: 'i-lucide-shield-plus',
        to: 'roles',
        then: 'roles|roles|Buat role',
      },
  ].filter((x) => !!x),
)
const events: Record<string, string> = {
  'auth.login': 'Masuk ke akun',
  'auth.logout': 'Keluar dari akun',
  'tenant.created': 'Tenant dibuat',
  'tenant.updated': 'Tenant diperbarui',
  'tenant.suspended': 'Tenant ditangguhkan',
  'tenant.ownership_transferred': 'Ownership dipindahkan',
  'admin.tenant_accessed': 'Super admin membuka workspace',
  'staff.invited': 'Staf diundang',
  'staff.joined': 'Staf bergabung',
  'role.created': 'Role dibuat',
  'role.updated': 'Role diperbarui',
  'role.deleted': 'Role dihapus',
  'role.assigned': 'Role staf diubah',
  'property.created': 'Properti dibuat',
  'property.updated': 'Properti diperbarui',
  'property.deleted': 'Properti dihapus',
  'booking.created': 'Reservasi dibuat',
  'booking.status_changed': 'Status reservasi berubah',
  'booking.expired': 'Reservasi kedaluwarsa',
}
const when = (iso: string) =>
  new Date(iso).toLocaleString('id-ID', {
    day: 'numeric',
    month: 'short',
    hour: '2-digit',
    minute: '2-digit',
  })
</script>

<template>
  <div class="grid gap-6 max-w-6xl w-full mx-auto">
    <section class="rounded-xl bg-kori-900 text-white p-6 sm:p-8 grid gap-3">
      <p class="text-sm text-kori-200">Halo, {{ account?.user.name }}</p>
      <h2 class="text-2xl sm:text-3xl font-semibold tracking-tight">{{ title }}</h2>
      <div class="flex flex-wrap gap-2">
        <UBadge color="neutral" variant="solid" class="bg-white/15 text-white">{{ role }}</UBadge>
        <UBadge v-if="coverage" color="neutral" variant="solid" class="bg-white/15 text-white">{{
          coverage
        }}</UBadge>
      </div>
    </section>

    <UAlert
      v-if="unassigned"
      color="warning"
      variant="subtle"
      icon="i-lucide-map-pin-off"
      title="Belum ada properti yang ditugaskan"
      description="Data properti, unit dan reservasi baru muncul setelah owner menugaskan Anda ke properti."
    />

    <UEmpty
      v-if="!sections.length"
      icon="i-lucide-layout-grid"
      title="Belum ada modul yang dapat diakses"
      description="Role Anda belum memiliki izin di workspace ini. Hubungi owner untuk mendapatkan akses."
    />

    <section v-if="counted.length" aria-labelledby="sum-data" class="grid gap-3">
      <h2 id="sum-data" class="text-sm font-medium text-muted">Data workspace</h2>
      <div class="grid gap-4 grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
        <button
          v-for="s in counted"
          :key="s.key"
          type="button"
          class="text-left rounded-xl border border-default bg-default p-4 sm:p-5 grid gap-3 transition hover:border-primary hover:shadow-sm focus-visible:outline-primary"
          :aria-label="'Buka ' + s.name"
          @click="go(s.key)"
        >
          <span class="flex items-center justify-between gap-2 text-sm text-muted">
            {{ s.name }}
            <UIcon :name="s.icon" class="size-5 text-primary" />
          </span>
          <USkeleton
            v-if="!counts[s.key] || (counts[s.key]!.total === undefined && !counts[s.key]!.failed)"
            class="h-9 w-16"
          />
          <span v-else-if="counts[s.key]!.failed" class="text-sm text-muted h-9 flex items-center"
            >Tidak tersedia</span
          >
          <span v-else class="text-3xl font-semibold text-highlighted tabular-nums h-9">{{
            counts[s.key]!.total!.toLocaleString('id-ID')
          }}</span>
        </button>
      </div>
    </section>

    <section v-if="shortcuts.length" aria-labelledby="sum-quick" class="grid gap-3">
      <h2 id="sum-quick" class="text-sm font-medium text-muted">Pintasan</h2>
      <div class="flex flex-wrap gap-3">
        <UButton
          v-for="q in shortcuts"
          :key="q.label"
          :icon="q.icon"
          color="neutral"
          variant="outline"
          size="lg"
          @click="go(q.to, q.then)"
          >{{ q.label }}</UButton
        >
      </div>
    </section>

    <UCard v-if="showLogs" :ui="{ body: 'p-0 sm:p-0' }">
      <template #header>
        <div class="flex items-center justify-between gap-3">
          <h2 class="font-semibold text-highlighted">Aktivitas terbaru</h2>
          <UButton variant="link" trailing-icon="i-lucide-arrow-right" @click="go('activity-logs')"
            >Lihat semua</UButton
          >
        </div>
      </template>
      <div
        v-if="!logs && !logsFailed"
        class="p-4 grid gap-3"
        role="status"
        aria-label="Memuat aktivitas"
      >
        <USkeleton v-for="n in 3" :key="n" class="h-10" />
      </div>
      <p v-else-if="logsFailed" class="p-6 text-sm text-muted">
        Aktivitas tidak dapat dimuat.
        <UButton variant="link" class="p-0" @click="load">Coba lagi</UButton>
      </p>
      <p v-else-if="!logs!.length" class="p-6 text-sm text-muted">Belum ada aktivitas tercatat.</p>
      <ul v-else class="divide-y divide-default">
        <li v-for="log in logs" :key="log.id" class="flex items-center gap-3 px-4 sm:px-6 py-3">
          <UAvatar :alt="log.actor?.name || 'Sistem'" size="sm" />
          <div class="min-w-0 grid">
            <span class="text-sm text-highlighted truncate">{{ events[log.event] || log.event }}</span>
            <span class="text-xs text-muted truncate">{{ log.actor?.name || 'Sistem' }}</span>
          </div>
          <time class="ms-auto text-xs text-muted shrink-0" :datetime="log.created_at">{{
            when(log.created_at)
          }}</time>
        </li>
      </ul>
    </UCard>
  </div>
</template>
