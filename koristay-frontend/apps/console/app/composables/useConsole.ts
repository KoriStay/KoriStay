export type Account = {
  user: { name: string; email?: string; email_verified: boolean; is_super_admin: boolean }
  workspaces: { name: string; slug: string; is_owner?: boolean }[]
}
export type Access = {
  name?: string
  permissions: string[]
  roles?: string[]
  is_owner?: boolean
  is_super_admin?: boolean
  property_access?: string
  property_ids?: string[] | null
}
export type Section = { name: string; key: string; icon: string; permission?: string }

export const summary: Section = { name: 'Ringkasan', key: 'summary', icon: 'i-lucide-layout-dashboard' }
export const workspaceSections: Section[] = [
  { name: 'Properti', key: 'properties', icon: 'i-lucide-building-2', permission: 'properties.view' },
  { name: 'Unit', key: 'units', icon: 'i-lucide-bed-double', permission: 'units.view' },
  { name: 'Reservasi', key: 'bookings', icon: 'i-lucide-calendar-check', permission: 'bookings.view' },
  { name: 'Staf', key: 'staff', icon: 'i-lucide-users', permission: 'staff.view' },
  { name: 'Undangan', key: 'staff/invitations', icon: 'i-lucide-mail', permission: 'staff.view' },
  { name: 'Role', key: 'roles', icon: 'i-lucide-shield-check', permission: 'roles.view' },
  {
    name: 'Aktivitas',
    key: 'activity-logs',
    icon: 'i-lucide-history',
    permission: 'activity-logs.view',
  },
]
export const platformSections: Section[] = [
  { name: 'Tenant', key: 'tenants', icon: 'i-lucide-briefcase-business' },
  { name: 'Aktivitas', key: 'activity-logs', icon: 'i-lucide-history' },
]

// Satu sumber untuk akun, workspace aktif dan hak akses. Laravel tetap yang memutuskan izin:
// nilai di sini hanya menentukan menu dan tombol yang ditampilkan.
export function useConsole() {
  const account = useState<Account | undefined>('account', () => undefined)
  const slug = useState('slug', () => '')
  const access = useState<Access | undefined>('access', () => undefined)
  const view = useState('view', () => summary.key)
  const state = useState<'loading' | 'ready' | 'forbidden' | 'offline'>('state', () => 'loading')
  const generation = useState('generation', () => 0)
  const intent = useState('intent', () => '')
  const invitation = useState('invitation', () => '')
  const notice = useState('notice', () => '')
  const router = useRouter()

  const full = computed(() => !!(access.value?.is_owner || access.value?.is_super_admin))
  const can = (permission?: string) =>
    !permission || full.value || !!access.value?.permissions.includes(permission)
  const sections = computed(() =>
    slug.value ? workspaceSections.filter((s) => can(s.permission)) : platformSections,
  )
  const title = computed(
    () =>
      account.value?.workspaces.find((w) => w.slug === slug.value)?.name ||
      access.value?.name ||
      slug.value ||
      'Administrasi platform',
  )

  function expire() {
    generation.value++
    account.value = undefined
    slug.value = ''
    access.value = undefined
    view.value = summary.key
    intent.value = ''
    state.value = 'loading'
    router.replace({ query: {} })
  }
  // Slug dikunci saat permintaan dibuat supaya respons lama tidak memakai workspace baru.
  async function api<T>(
    path: string,
    options: {
      method?: 'POST' | 'PUT' | 'PATCH' | 'DELETE'
      body?: Record<string, unknown>
      query?: Record<string, unknown>
    } = {},
    tenant = slug.value,
  ) {
    try {
      return await $fetch<T>('/api/' + path, {
        ...options,
        retry: 0,
        headers: path.startsWith('erp/') ? { 'X-Tenant': tenant } : undefined,
      })
    } catch (err) {
      if ((err as { statusCode?: number }).statusCode === 401 && account.value) {
        expire()
        notice.value = 'Sesi berakhir. Silakan masuk kembali.'
      }
      throw err
    }
  }
  function remember() {
    const query: Record<string, string> = {}
    if (slug.value) query.workspace = slug.value
    if (view.value !== summary.key) query.view = view.value
    router.replace({ query })
  }
  function go(key: string, then = '') {
    intent.value = then
    view.value = key
    remember()
  }
  async function open(value: string, wanted = summary.key) {
    const version = ++generation.value
    slug.value = value
    access.value = undefined
    view.value = summary.key
    intent.value = ''
    state.value = 'loading'
    if (value) {
      try {
        const { data } = await api<{ data: Access }>('erp/workspace', {}, value)
        if (version !== generation.value) return
        access.value = data
      } catch (err) {
        if (version === generation.value && account.value)
          state.value = (err as { statusCode?: number }).statusCode === 403 ? 'forbidden' : 'offline'
        remember()
        return
      }
    }
    if (sections.value.some((s) => s.key === wanted)) view.value = wanted
    state.value = 'ready'
    remember()
  }
  function enter(next: Account) {
    account.value = next
    notice.value = ''
    if (!next.user.email_verified) return
    const query = router.currentRoute.value.query
    const asked = typeof query.workspace === 'string' ? query.workspace : ''
    const allowed =
      /^[a-z0-9-]{1,100}$/.test(asked) &&
      (next.user.is_super_admin || next.workspaces.some((w) => w.slug === asked))
    const first = next.user.is_super_admin ? '' : next.workspaces[0]?.slug
    const wanted = typeof query.view === 'string' ? query.view : undefined
    if (allowed) open(asked, wanted)
    // Tanpa workspace di URL, tampilan yang diminta tetap dipakai, misalnya menu Tenant di platform.
    else if (first !== undefined) open(first, asked ? undefined : wanted)
  }
  async function refresh() {
    enter(await api<Account>('auth/me'))
  }
  async function signOut() {
    await $fetch('/api/auth/logout', { method: 'POST', body: {}, retry: 0 }).catch(() => {})
    expire()
  }

  return {
    account,
    slug,
    access,
    view,
    state,
    generation,
    intent,
    invitation,
    notice,
    full,
    sections,
    title,
    can,
    api,
    go,
    open,
    enter,
    refresh,
    signOut,
  }
}
