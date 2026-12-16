import type { CollectionQuery, PaginatedResponse } from '../types/api'
import { statusCode } from '../utils/errors'

export function useCollection<T>(
  read: (query: CollectionQuery, signal: AbortSignal) => Promise<PaginatedResponse<T>>,
  expired: () => void,
) {
  const result = shallowRef<PaginatedResponse<T>>()
  const loading = ref(false)
  const message = ref('')
  const failed = ref(false)
  const page = ref(1)
  let filters: CollectionQuery = {}
  let controller: AbortController | undefined
  let generation = 0

  async function load(number = page.value, query?: CollectionQuery): Promise<void> {
    controller?.abort()
    controller = new AbortController()
    const version = ++generation
    if (query) filters = query
    page.value = number
    loading.value = true
    failed.value = false
    result.value = undefined
    message.value = 'Memuat…'
    try {
      const data = await read({ ...filters, page: number }, controller.signal)
      if (version !== generation) return
      if (!data.data.length && number > 1) return await load(number - 1)
      result.value = data
      message.value = !data.data.length && Object.keys(filters).length ? 'Tidak ada hasil yang cocok. Ubah atau reset filter.' : ''
    } catch (error) {
      if (version !== generation) return
      if (statusCode(error) === 401) expired()
      failed.value = true
      message.value = statusCode(error) === 403
        ? 'Anda tidak memiliki akses ke data ini.'
        : 'Data gagal dimuat. Silakan coba lagi.'
    } finally {
      if (version === generation) loading.value = false
    }
  }

  onMounted(() => load(1))
  onBeforeUnmount(() => {
    generation++
    controller?.abort()
  })
  return { result, loading, message, failed, page, load }
}
