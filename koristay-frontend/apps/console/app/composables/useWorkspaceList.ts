type Page<T> = { data: T[]; meta: { total: number; last_page: number } }

// Daftar berhalaman untuk satu modul. Dipakai di komponen yang dipasang ulang setiap workspace
// berganti, jadi slug dikunci sekali dan respons yang tiba setelah komponen dilepas dibuang.
export function useWorkspaceList<T>(path: string, filters?: () => Record<string, unknown>) {
  const { slug, api } = useConsole()
  const tenant = slug.value
  const rows = ref<T[]>([]) as Ref<T[]>
  const total = ref(0)
  const page = ref(1)
  const loading = ref(true)
  const failed = ref(false)
  let generation = 0
  onBeforeUnmount(() => generation++)

  async function load() {
    const version = ++generation
    loading.value = true
    failed.value = false
    try {
      const res = await api<Page<T>>(path, { query: { ...filters?.(), page: page.value } }, tenant)
      if (version !== generation) return
      rows.value = res.data
      total.value = res.meta.total
    } catch {
      if (version !== generation) return
      rows.value = []
      total.value = 0
      failed.value = true
    } finally {
      if (version === generation) loading.value = false
    }
  }
  // Setelah menghapus baris terakhir di halaman, mundur satu halaman.
  async function reload(removed = false) {
    if (removed && rows.value.length === 1 && page.value > 1) page.value--
    else await load()
  }
  // Mengambil semua halaman untuk pilihan di form, dibatasi supaya tidak berjalan tanpa akhir.
  async function all<O>(other: string, limit = 10) {
    const list: O[] = []
    for (let i = 1; i <= limit; i++) {
      const res = await api<Page<O>>(other, { query: { page: i } }, tenant)
      list.push(...res.data)
      if (i >= res.meta.last_page) break
    }
    return list
  }
  const send = <R>(
    route: string,
    method: 'POST' | 'PUT' | 'PATCH' | 'DELETE',
    body?: Record<string, unknown>,
  ) => api<R>(route, { method, body }, tenant)
  const get = <R>(route: string) => api<R>(route, {}, tenant)

  // Dipanggil saat filter berubah: kembali ke halaman pertama.
  const refresh = () => (page.value === 1 ? load() : (page.value = 1))

  watch(page, load)
  onMounted(load)
  return { rows, total, page, loading, failed, load, reload, refresh, all, send, get }
}

export const errorStatus = (err: unknown) => (err as { statusCode?: number }).statusCode
export const errorFields = (err: unknown) =>
  (err as { data?: { data?: { fields?: string[] } } }).data?.data?.fields || []
