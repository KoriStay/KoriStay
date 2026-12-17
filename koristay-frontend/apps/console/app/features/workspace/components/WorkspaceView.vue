<script setup lang="ts">
import type { Component } from 'vue'
import { storeToRefs } from 'pinia'
import ConsoleShell from '~/components/shell/ConsoleShell.vue'
import WorkspaceOverview from '~/features/dashboard/components/WorkspaceOverview.vue'
import PropertiesModule from '~/features/properties/components/PropertiesModule.vue'
import UnitsModule from '~/features/units/components/UnitsModule.vue'
import BookingCalendar from '~/features/bookings/components/BookingCalendar.vue'
import BookingsModule from '~/features/bookings/components/BookingsModule.vue'
import StaffModule from '~/features/team/components/StaffModule.vue'
import InvitationsModule from '~/features/team/components/InvitationsModule.vue'
import RolesModule from '~/features/team/components/RolesModule.vue'
import TenantsModule from '~/features/platform/components/TenantsModule.vue'
import WorkspaceSettings from '~/features/settings/components/WorkspaceSettings.vue'
import { authApi } from '~/features/auth/api/auth.api'
import { useAuthStore } from '~/features/auth/stores/auth.store'
import ActivityModule from '~/features/activity/components/ActivityModule.vue'
import { workspaceContextKey } from '../context'
import { useWorkspaceStore } from '../stores/workspace.store'
import { workspaceApi } from '../api/workspace.api'
import { workspaceSections, platformSections } from '../data/sections'
import { createConsoleApi } from '~/shared/api/client'
import { statusCode } from '~/shared/utils/errors'

interface WorkspaceViewProps {
  spaces: { slug: string; name: string }[]
  admin: boolean
  username: string
  userId: string
  workspace: string
}
const props = defineProps<WorkspaceViewProps>()
const emit = defineEmits<{ switch: [slug: string]; invite: []; logout: []; expired: [] }>()
const store = useWorkspaceStore()
const auth = useAuthStore()
const { access } = storeToRefs(store)
const workspace = props.workspace
const version = store.revision
const api = createConsoleApi(workspace)
const active = ref('overview')
const loading = ref(true)
const ready = ref(false)
const message = ref('')
const content = ref<{
  refresh: () => Promise<void>
  create?: (date?: string, unitId?: number) => void
  loading?: boolean
}>()
const full = () => !!(workspace ? access.value?.is_owner || access.value?.is_super_admin : props.admin)
const can = (permission: string) => full() || !!access.value?.permissions.includes(permission)
const role = computed(() =>
  props.admin ? 'Super admin' : access.value?.is_owner ? 'Pemilik' : access.value ? 'Staf' : '',
)
const choices = computed(() =>
  workspace
    ? workspaceSections.filter((section) => can(section.permission))
    : props.admin
      ? platformSections
      : [],
)
provide(workspaceContextKey, {
  workspace,
  admin: props.admin,
  userId: props.userId,
  api,
  access,
  full,
  can,
  expired: () => emit('expired'),
})
const visibleSpaces = computed(() => {
  const current = access.value
  if (!current || props.spaces.some((space) => space.slug === workspace)) return props.spaces
  return [...props.spaces, { slug: workspace, name: current.name || workspace }]
})
const modules: Record<string, Component> = {
  properties: PropertiesModule,
  units: UnitsModule,
  bookings: BookingsModule,
  calendar: BookingCalendar,
  staff: StaffModule,
  'staff/invitations': InvitationsModule,
  roles: RolesModule,
  tenants: TenantsModule,
  'activity-logs': ActivityModule,
}
const current = computed(() => (active.value === 'overview' ? WorkspaceOverview : modules[active.value]))
const listeners = computed(() =>
  active.value === 'calendar'
    ? {
        create: (date: string, unitId?: number) => create('bookings', date, unitId),
        list: () => show('bookings'),
      }
    : active.value === 'tenants'
      ? { switch: (slug: string) => emit('switch', slug) }
      : {},
)
let disposed = false
let controller: AbortController | undefined
async function reloadIdentity() {
  if (disposed || version !== store.revision) return
  controller?.abort()
  const request = new AbortController()
  controller = request
  try {
    const [{ data }, account] = await Promise.all([
      workspaceApi(api).access(request.signal),
      authApi.me(request.signal),
    ])
    if (request.signal.aborted || version !== store.revision || account.user.id !== props.userId) return
    store.setAccess(workspace, version, data)
    // setAccount selects the default workspace. Keep the current workspace and screen here.
    auth.account = account
    if (!choices.value.some((section) => section.key === active.value)) active.value = 'overview'
  } catch (error) {
    if (request.signal.aborted) return
    if (statusCode(error) === 401) emit('expired')
    throw error
  }
}
async function open() {
  controller?.abort()
  controller = new AbortController()
  const request = controller
  loading.value = true
  ready.value = false
  message.value = 'Membuka workspace…'
  try {
    if (workspace) {
      const { data } = await workspaceApi(api).access(controller.signal)
      if (disposed || request !== controller) return
      store.setAccess(workspace, version, data)
    }
    if (disposed || request !== controller || version !== store.revision) return
    ready.value = true
    message.value = ''
  } catch (error) {
    if (disposed || request !== controller) return
    if (statusCode(error) === 401) emit('expired')
    message.value = 'Workspace tidak tersedia.'
  } finally {
    if (!disposed && request === controller) loading.value = false
  }
}
function show(key: string) {
  if (key !== 'overview' && !choices.value.some((choice) => choice.key === key)) return
  if (active.value === key) void content.value?.refresh()
  else active.value = key
}
async function create(key: string, date?: string, unitId?: number) {
  show(key)
  await nextTick()
  content.value?.create?.(date, unitId)
}
function refresh() {
  if (!ready.value) void open()
  else void content.value?.refresh()
}
onMounted(open)
onBeforeUnmount(() => {
  disposed = true
  controller?.abort()
})
</script>

<template>
  <ConsoleShell
    :spaces="visibleSpaces"
    :admin="admin"
    :username="username"
    :workspace="workspace"
    :role="role"
    :active="active"
    :choices="choices"
    :loading="loading || !!content?.loading"
    @go="show"
    @switch="emit('switch', $event)"
    @logout="emit('logout')"
    @invite="emit('invite')"
    @refresh="refresh"
  >
    <WorkspaceOverview
      v-if="ready && active === 'overview'"
      ref="content"
      :username="username"
      :workspace-name="visibleSpaces.find((space) => space.slug === workspace)?.name || workspace"
      :choices="choices"
      @go="show"
      @create="create"
    />
    <WorkspaceSettings
      v-else-if="ready && active === 'settings'"
      ref="content"
      :reload-identity="reloadIdentity"
    />
    <component :is="current" v-else-if="ready && current" :key="active" ref="content" v-on="listeners" />
    <div v-if="message" class="notice" role="status">
      {{ message }}<button v-if="!loading" @click="open">Coba lagi</button>
    </div>
  </ConsoleShell>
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
