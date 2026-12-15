type Section = { name: string; key: string; permission: string }
export type Row = {
  id: string
  timezone?: string
  city?: string
  province?: string
  name?: string
  slug?: string
  user?: { name: string; id?: string; email?: string }
  owner?: Row
  owner_invitation?: Row
  role?: Row
  archived_at?: string
  property_access?: string
  description?: string
  address?: string
  postal_code?: string
  phone?: string
  check_in_time?: string
  check_out_time?: string
  guests?: number
  guest_email?: string
  guest_phone?: string
  total_price?: number
  source?: string
  unit_id?: number
  base_price?: number
  amenities?: string[]
  is_published?: boolean
  expires_at?: string
  subject?: { type: string; id: string }
  tenant_id?: string
  email?: string
  guest_name?: string
  check_in?: string
  check_out?: string
  booking_code?: string
  max_guests?: number
  status?: string
  event?: string
  created_at?: string
  permissions?: string[]
  roles?: Row[]
  code?: string
  type?: string
  property_id?: string | null
  actor?: { name: string }
  old_values?: object
  new_values?: object
  metadata?: object
}
export type Page = { data: Row[]; meta: { last_page: number; total: number } }
export type Dashboard = {
  today: { date: string; timezone: string }[]
  properties: { total: number; active: number } | null
  units: { total: number; published: number } | null
  bookings: {
    pending: number
    arrivals_today: number
    arrivals_waiting: number
    departures_today: number
    departures_waiting: number
    in_house: number
    occupied_units: number
    occupancy_rate: number | null
  } | null
}
export function activityLabel(event?: string) {
  return event === 'staff.removed' ? 'Staf dikeluarkan dari workspace' : event
}
type Workspace = {
  timezone: string
  currency_code: string
  locale: string
  permissions: string[]
  is_owner: boolean
  is_super_admin: boolean
  property_access: string
}

// The parent keys the entire panel by workspace. Requests keep that immutable scope.
export function useWorkspace(workspace: string, admin: boolean, expired: () => void) {
  const sections: Section[] = [
    { name: 'Properti', key: 'properties', permission: 'properties.view' },
    { name: 'Unit', key: 'units', permission: 'units.view' },
    { name: 'Reservasi', key: 'bookings', permission: 'bookings.view' },
    { name: 'Staf', key: 'staff', permission: 'staff.view' },
    { name: 'Undangan', key: 'staff/invitations', permission: 'staff.view' },
    { name: 'Role', key: 'roles', permission: 'roles.view' },
    { name: 'Aktivitas', key: 'activity-logs', permission: 'activity-logs.view' },
  ]
  const active = ref('')
  const access = ref<Workspace>()
  const full = computed(() => access.value?.is_owner || access.value?.is_super_admin)
  function can(permission: string) {
    return full.value || access.value?.permissions.includes(permission)
  }
  const choices = computed(() =>
    workspace
      ? sections.filter((s) => can(s.permission))
      : [{ name: 'Tenant', key: 'tenants' }, sections[6]!],
  )
  const result = ref<Page>()
  const page = ref(1)
  const message = ref('')
  let generation = 0
  const headers = () => ({ 'X-Tenant': workspace })
  const dashboard = ref<Dashboard>()
  const overview = ref<Record<string, Page | null>>({})
  const role = computed(() =>
    admin ? 'Super admin' : access.value?.is_owner ? 'Pemilik' : access.value ? 'Staf' : '',
  )
  const permitted = computed(() => !workspace || !!access.value)
  const metrics = computed(() =>
    choices.value.filter(
      (c) =>
        ['properties', 'bookings', 'staff', 'units', 'tenants'].includes(c.key) ||
        (!workspace && c.key === 'activity-logs'),
    ),
  )
  const boards = computed(() => {
    const main = metrics.value.filter((s) =>
      ['bookings', 'tenants', 'properties', 'activity-logs'].includes(s.key),
    )
    return main.length
      ? main.sort((a, b) => Number(b.key === 'bookings') - Number(a.key === 'bookings'))
      : metrics.value
  })
  const loading = ref(true)
  const problems = ref(false)
  function checkAuth(error: unknown) {
    if ((error as { statusCode?: number }).statusCode === 401) expired()
  }
  let filters: Record<string, string> = {}
  function read(key: string, number = 1) {
    const scope = workspace ? 'erp' : 'admin'
    return $fetch<Page>('/api/' + scope + '/' + key, {
      headers: headers(),
      query: { page: number, ...filters },
      retry: 0,
    })
  }
  function refresh() {
    if (!permitted.value || active.value === 'overview') return open()
    return show(active.value || 'overview', page.value)
  }
  function formatDate(date?: string) {
    return date
      ? new Date(date + 'T00:00:00').toLocaleDateString('id-ID', { day: 'numeric', month: 'short' })
      : ''
  }
  async function show(key: string, number = 1, params?: Record<string, string>) {
    if (!permitted.value || (key !== 'overview' && !choices.value.some((c) => c.key === key))) return
    loading.value = true
    problems.value = false
    dashboard.value = undefined
    overview.value = {}
    const version = ++generation
    filters = params ?? (active.value === key ? filters : {})
    active.value = key
    page.value = number
    result.value = undefined
    message.value = 'Memuat…'
    try {
      if (key === 'overview') {
        const summary = async () => {
          if (!workspace || !can('dashboard.view')) return
          try {
            const { data } = await $fetch<{ data: Dashboard }>('/api/erp/dashboard', {
              headers: headers(),
              retry: 0,
            })
            if (generation === version) dashboard.value = data
          } catch (error) {
            if (generation !== version) return
            checkAuth(error)
            problems.value = true
          }
        }
        await Promise.all([
          summary(),
          ...metrics.value.map(async ({ key: section }) => {
            try {
              const data = await read(section)
              if (generation === version) overview.value[section] = data
            } catch (error) {
              if (generation !== version) return
              checkAuth(error)
              overview.value[section] = null
              problems.value = true
            }
          }),
        ])
        if (generation === version)
          message.value = choices.value.length ? '' : 'Belum ada modul yang dapat diakses.'
        return
      }
      const rows = await read(key, number)
      if (generation !== version) return
      if (!rows.data.length && number > 1) {
        await show(key, number - 1)
        return
      }
      result.value = rows
      message.value = rows.data.length ? '' : 'Belum ada data.'
    } catch (error) {
      if (generation === version) {
        checkAuth(error)
        message.value = 'Data tidak tersedia. Periksa akses workspace Anda.'
        problems.value = true
      }
    } finally {
      if (generation === version) loading.value = false
    }
  }
  async function open() {
    const version = ++generation
    loading.value = true
    problems.value = false
    message.value = 'Membuka workspace…'
    access.value = undefined
    active.value = ''
    dashboard.value = undefined
    overview.value = {}
    result.value = undefined
    if (workspace) {
      try {
        const { data } = await $fetch<{ data: Workspace }>('/api/erp/workspace', {
          headers: headers(),
          retry: 0,
        })
        if (version !== generation) return
        access.value = data
      } catch (error) {
        if (version !== generation) return
        checkAuth(error)
        message.value = 'Workspace tidak tersedia.'
        problems.value = true
        loading.value = false
        return
      }
    }
    await show('overview')
  }
  onMounted(open)
  onBeforeUnmount(() => {
    generation++
  })
  return {
    access,
    full,
    can,
    active,
    choices,
    result,
    page,
    message,
    headers,
    overview,
    dashboard,
    role,
    metrics,
    boards,
    loading,
    problems,
    checkAuth,
    refresh,
    formatDate,
    show,
  }
}
