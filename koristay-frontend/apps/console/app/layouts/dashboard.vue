<script setup lang="ts">
import type { DropdownMenuItem } from '@nuxt/ui'

const { account, slug, access, view, state, sections, title, invitation, go, open, signOut } =
  useConsole()
const menu = ref(false)
const leaving = ref(false)
const inviting = ref(!!invitation.value)

const items = computed(() => [summary, ...(state.value === 'ready' ? sections.value : [])])
function pick(key: string) {
  go(key)
  menu.value = false
}
const heading = computed(
  () => [summary, ...sections.value].find((s) => s.key === view.value)?.name || summary.name,
)
const spaces = computed<DropdownMenuItem[][]>(() => {
  const user = account.value!
  const choose = (value: string) => () => {
    menu.value = false
    if (value !== slug.value) open(value)
  }
  const list: DropdownMenuItem[] = user.workspaces.map((w) => ({
    label: w.name,
    icon: 'i-lucide-store',
    type: 'checkbox' as const,
    checked: w.slug === slug.value,
    onSelect: choose(w.slug),
  }))
  if (slug.value && !user.workspaces.some((w) => w.slug === slug.value))
    list.unshift({ label: title.value, icon: 'i-lucide-store', type: 'checkbox', checked: true })
  const groups: DropdownMenuItem[][] = []
  if (user.user.is_super_admin)
    groups.push([
      {
        label: 'Administrasi platform',
        icon: 'i-lucide-shield',
        type: 'checkbox',
        checked: !slug.value,
        onSelect: choose(''),
      },
    ])
  if (list.length) groups.push([{ type: 'label', label: 'Workspace' }, ...list])
  groups.push([
    { label: 'Terima undangan', icon: 'i-lucide-ticket', onSelect: () => (inviting.value = true) },
  ])
  return groups
})
const badge = computed(() => {
  if (!slug.value) return 'Super admin'
  if (access.value?.is_super_admin) return 'Super admin'
  if (access.value?.is_owner) return 'Owner'
  return access.value?.roles?.join(', ') || 'Staf'
})
async function leave() {
  leaving.value = true
  await signOut()
}
</script>

<template>
  <UDashboardGroup storage-key="koristay-console">
    <UDashboardSidebar
      v-model:open="menu"
      :ui="{
        root: 'dark bg-kori-950 text-default border-e-0',
        content: 'dark bg-kori-950 text-default',
        header: 'h-auto pt-5 pb-3 flex-col items-stretch gap-4',
        footer: 'flex-col items-stretch gap-2 pb-4',
      }"
    >
      <template #header>
        <KoriBrand class="px-1" />
        <UDropdownMenu :items="spaces" :content="{ align: 'start' }" :ui="{ content: 'w-64' }">
          <UButton
            color="neutral"
            variant="subtle"
            block
            trailing-icon="i-lucide-chevrons-up-down"
            :aria-label="'Workspace: ' + title"
            class="justify-between"
          >
            <span class="grid text-left min-w-0">
              <span class="text-xs text-muted font-normal">{{ slug ? 'Workspace' : 'KoriStay' }}</span>
              <span class="truncate">{{ title }}</span>
            </span>
          </UButton>
        </UDropdownMenu>
      </template>

      <nav aria-label="Menu utama" class="grid gap-1">
        <UButton
          v-for="s in items"
          :key="s.key"
          :icon="s.icon"
          color="neutral"
          :variant="view === s.key ? 'soft' : 'ghost'"
          :aria-current="view === s.key ? 'page' : undefined"
          size="lg"
          block
          class="justify-start"
          :class="view === s.key ? 'text-highlighted' : 'text-muted'"
          @click="pick(s.key)"
          >{{ s.name }}</UButton
        >
      </nav>

      <template #footer>
        <div class="flex items-center gap-3 px-1 min-w-0">
          <UAvatar :alt="account!.user.name" size="md" />
          <div class="min-w-0 grid">
            <span class="text-sm font-medium text-highlighted truncate">{{ account!.user.name }}</span>
            <span class="text-xs text-muted truncate">{{ account!.user.email || badge }}</span>
          </div>
        </div>
        <UButton
          color="neutral"
          variant="ghost"
          icon="i-lucide-log-out"
          block
          class="justify-start"
          :loading="leaving"
          @click="leave"
          >Keluar</UButton
        >
      </template>
    </UDashboardSidebar>

    <UDashboardPanel>
      <template #header>
        <UDashboardNavbar :title="heading">
          <template #right>
            <span class="hidden sm:block text-sm text-muted truncate max-w-56">{{ title }}</span>
            <UBadge v-if="state === 'ready'" color="primary" variant="subtle">{{ badge }}</UBadge>
          </template>
        </UDashboardNavbar>
      </template>
      <template #body>
        <div v-if="state === 'loading'" role="status" class="grid gap-4" aria-label="Membuka workspace">
          <USkeleton class="h-24" />
          <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <USkeleton v-for="n in 4" :key="n" class="h-28" />
          </div>
        </div>
        <UEmpty
          v-else-if="state !== 'ready'"
          :icon="state === 'forbidden' ? 'i-lucide-lock' : 'i-lucide-cloud-off'"
          :title="state === 'forbidden' ? 'Workspace tidak tersedia' : 'Layanan belum terhubung'"
          :description="
            state === 'forbidden'
              ? 'Akses Anda ke workspace ini tidak aktif. Pilih workspace lain atau hubungi owner.'
              : 'Data workspace tidak dapat dimuat. Periksa koneksi lalu coba lagi.'
          "
          :actions="[
            { label: 'Coba lagi', icon: 'i-lucide-refresh-cw', onClick: () => open(slug, view) },
          ]"
        />
        <slot v-else />
      </template>
    </UDashboardPanel>

    <UModal
      v-model:open="inviting"
      title="Terima undangan"
      description="Masukkan kode dari email undangan."
    >
      <template #body>
        <InvitationForm @done="inviting = false" />
      </template>
    </UModal>
  </UDashboardGroup>
</template>
