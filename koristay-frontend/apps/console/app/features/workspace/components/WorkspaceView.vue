<script setup lang="ts">
import { lazyModule } from '~/shared/utils/lazyModule'
import type { BookingPreset } from '~/features/bookings/types/booking'
import type { Component } from 'vue'
import { storeToRefs } from 'pinia'
import ConsoleShell from '~/components/shell/ConsoleShell.vue'
import PlanNotice from '~/features/plans/components/PlanNotice.vue'
import WorkspaceOverview from '~/features/dashboard/components/WorkspaceOverview.vue'
import { authApi } from '~/features/auth/api/auth.api'
import { useAuthStore } from '~/features/auth/stores/auth.store'
import { workspaceContextKey } from '../context'
import { useWorkspaceStore } from '../stores/workspace.store'
import { workspaceApi } from '../api/workspace.api'
import { workspaceSections, platformSections } from '../data/sections'
import { createConsoleApi } from '~/shared/api/client'
import { statusCode } from '~/shared/utils/errors'

const PropertiesModule = lazyModule(
  () => import('~/features/properties/components/PropertiesModule.vue'),
)
const UnitsModule = lazyModule(() => import('~/features/units/components/UnitsModule.vue'))
const BookingCalendar = lazyModule(() => import('~/features/bookings/components/BookingCalendar.vue'))
const BookingsModule = lazyModule(() => import('~/features/bookings/components/BookingsModule.vue'))
const GuestsModule = lazyModule(() => import('~/features/guests/components/GuestsModule.vue'))
const StaffModule = lazyModule(() => import('~/features/team/components/StaffModule.vue'))
const InvitationsModule = lazyModule(() => import('~/features/team/components/InvitationsModule.vue'))
const RolesModule = lazyModule(() => import('~/features/team/components/RolesModule.vue'))
const TenantsModule = lazyModule(() => import('~/features/platform/components/TenantsModule.vue'))
const WorkspaceSettings = lazyModule(
  () => import('~/features/settings/components/WorkspaceSettings.vue'),
)
const ActivityModule = lazyModule(() => import('~/features/activity/components/ActivityModule.vue'))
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
const guestEmail = ref<string>()
const loading = ref(true)
const ready = ref(false)
const message = ref('')
const content = ref<{
  canLeave?: () => boolean
  refresh: () => Promise<void>
  create?: (preset?: BookingPreset) => void
  loading?: boolean
}>()
const full = () => !!(workspace ? access.value?.is_owner || access.value?.is_super_admin : props.admin)
const can = (permission: string) => full() || !!access.value?.permissions.includes(permission)
const role = computed(() =>
  props.admin ? 'Super admin' : access.value?.is_owner ? 'Pemilik' : access.value ? 'Staf' : '',
)
const choices = computed(() =>
  workspace
    ? workspaceSections.filter((section) =>
        section.key === 'media'
          ? can('units.view') ||
            can('units.update') ||
            (access.value?.property_access === 'all' &&
              ['website.view', 'website.update', 'website.publish'].some(can))
          : can(section.permission) &&
            (section.key !== 'website' || full() || access.value?.property_access === 'all'),
      )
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
  reloadPlan,
  expired: () => emit('expired'),
})
const visibleSpaces = computed(() => {
  const current = access.value
  if (!current || props.spaces.some((space) => space.slug === workspace)) return props.spaces
  return [...props.spaces, { slug: workspace, name: current.name || workspace }]
})
const modules: Record<string, Component> = {
  media: lazyModule(() => import('~/features/media/components/MediaLibrary.vue')),
  website: lazyModule(() => import('~/features/website/components/WebsiteEditor.vue')),
  properties: PropertiesModule,
  units: UnitsModule,
  bookings: BookingsModule,
  guests: GuestsModule,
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
        create: (preset: BookingPreset) => create('bookings', preset),
        list: () => show('bookings'),
      }
    : active.value === 'tenants'
      ? { switch: (slug: string) => emit('switch', slug) }
      : active.value === 'guests'
        ? {
            reservations: (email: string) => {
              show('bookings')
              guestEmail.value = email
            },
          }
        : {},
)
const moduleProps = computed(() => (active.value === 'bookings' ? { guestEmail: guestEmail.value } : {}))
let disposed = false
let controller: AbortController | undefined
const lifetime = new AbortController()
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
    store.rememberView(workspace, active.value)
  } catch (error) {
    if (request.signal.aborted) return
    if (statusCode(error) === 401) emit('expired')
    throw error
  }
}
async function reloadPlan() {
  try {
    const { data } = await workspaceApi(api).access(lifetime.signal)
    const current = access.value
    if (!lifetime.signal.aborted && current)
      store.setAccess(workspace, version, { ...current, plan: data.plan })
  } catch {
    // The totals only explain a closed button. Laravel checks the plan on every request.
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
    const previous = store.rememberedView()
    if (
      previous?.workspace === workspace &&
      choices.value.some((choice) => choice.key === previous.section)
    )
      active.value = previous.section
    store.rememberView(workspace, active.value)
    ready.value = true
    message.value = ''
  } catch (error) {
    if (disposed || request !== controller) return
    const status = statusCode(error)
    if (status === 401) emit('expired')
    if (
      props.admin &&
      workspace &&
      [403, 404].includes(status ?? 0) &&
      store.rememberedView()?.workspace === workspace
    ) {
      store.forgetView()
      emit('switch', '')
      return
    }
    message.value = 'Workspace tidak tersedia.'
  } finally {
    if (!disposed && request === controller) loading.value = false
  }
}
// Lazy modules can mount after multiple ticks. Deliver the intent only to the requested view.
let pendingCreate: { key: string; preset?: BookingPreset } | undefined
watch(
  content,
  (module) => {
    if (!module?.create || pendingCreate?.key !== active.value || disposed || version !== store.revision)
      return
    const { preset } = pendingCreate
    pendingCreate = undefined
    module.create(preset)
  },
  { flush: 'post' },
)
function mayLeave() {
  return content.value?.canLeave?.() ?? true
}
function show(key: string) {
  if (active.value !== key && !mayLeave()) return
  if (key !== 'overview' && !choices.value.some((choice) => choice.key === key)) return
  pendingCreate = undefined
  if (active.value === 'bookings' && key !== 'bookings') guestEmail.value = undefined
  if (active.value === key) void content.value?.refresh()
  else active.value = key
  store.rememberView(workspace, active.value)
}
function create(key: string, preset?: BookingPreset) {
  if (!choices.value.some((choice) => choice.key === key)) return
  if (active.value === key && content.value?.create) return content.value.create(preset)
  pendingCreate = { key, preset }
  active.value = key
  store.rememberView(workspace, active.value)
}
function refresh() {
  if (!ready.value) void open()
  else void content.value?.refresh()
}
onMounted(open)
onBeforeUnmount(() => {
  disposed = true
  controller?.abort()
  lifetime.abort()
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
    @switch="mayLeave() && emit('switch', $event)"
    @logout="mayLeave() && emit('logout')"
    @invite="mayLeave() && emit('invite')"
    @refresh="refresh"
  >
    <PlanNotice v-if="ready && workspace" />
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
    <component
      :is="current"
      v-else-if="ready && current"
      :key="active"
      ref="content"
      v-bind="moduleProps"
      v-on="listeners"
    />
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
