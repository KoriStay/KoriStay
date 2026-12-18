import { useWorkspaceContext } from '~/features/workspace/context'
import { statusCode, mutationMessage } from '~/shared/utils/errors'
import { websiteApi } from '../api/website.api'
import type { Action, Draft, Website, Errors, Media } from '../types'

export function useWebsite() {
  const context = useWorkspaceContext()
  const editable = computed(() => context.can('website.update'))
  const lifetime = new AbortController()
  const { signal } = lifetime
  const api = websiteApi(context.api, signal)
  const site = shallowRef<Website>()
  const draft = ref<Draft>()
  const media = ref<Record<string, Media>>({})
  const busy = ref<'loading' | 'saving' | Action>()
  const dirty = ref(false)
  const issue = ref('')
  const notice = ref('')
  const errors = ref<Errors>({})
  let timer: ReturnType<typeof setTimeout> | undefined
  let loadingDraft = false
  let edits = 0
  function install(data: Website) {
    loadingDraft = true
    site.value = data
    draft.value = structuredClone(data.draft)
    media.value = Object.fromEntries(data.media.map((item) => [item.id, item]))
    dirty.value = false
    loadingDraft = false
  }
  function fail(error: unknown) {
    const code = statusCode(error)
    if (code === 401) return context.expired()
    if (code === 402) {
      void context.reloadPlan()
      issue.value =
        'Paket saat ini tidak mendukung perubahan ini. Batalkan perubahan susunan atau muat ulang draf tersimpan.'
      return
    }
    if (code === 422) {
      const body = (error as { data?: { data?: { errors: Errors }; errors: Errors } }).data
      errors.value = body?.data?.errors ?? body?.errors ?? {}
      issue.value = 'Periksa isian yang ditandai sebelum melanjutkan.'
    } else if (code === 413) issue.value = 'Isi draf terlalu besar. Kurangi teks atau jumlah foto.'
    else issue.value = mutationMessage(error)
  }
  async function load(conflict = false) {
    clearTimeout(timer)
    busy.value = 'loading'
    issue.value = notice.value = ''
    errors.value = {}
    try {
      const { data } = await api.read()
      if (signal.aborted) return
      install(data)
      if (conflict)
        issue.value =
          'Draf sudah diubah dari sesi lain. Versi terbaru dimuat. Masukkan ulang perubahan Anda.'
    } catch (error) {
      if (signal.aborted) return
      site.value = undefined
      if (statusCode(error) === 401) context.expired()
      issue.value =
        statusCode(error) === 403
          ? 'Anda tidak memiliki akses website.'
          : 'Website gagal dimuat. Coba lagi.'
    } finally {
      busy.value = undefined
    }
  }
  function schedule() {
    clearTimeout(timer)
    timer = setTimeout(() => void save(), 1000)
  }
  watch(
    draft,
    () => {
      if (loadingDraft || !editable.value) return
      edits++
      dirty.value = true
      issue.value = notice.value = ''
      errors.value = {}
      schedule()
    },
    { deep: true, flush: 'sync' },
  )
  async function save() {
    if (!site.value || !draft.value || !dirty.value || busy.value || !editable.value) return
    clearTimeout(timer)
    const sent = edits
    busy.value = 'saving'
    issue.value = ''
    try {
      const { data } = await api.save(site.value.revision, structuredClone(toRaw(draft.value)))
      if (signal.aborted) return
      // Keep the local draft: Laravel trims text, and copying that back would eat the space
      // or line break someone is still typing after.
      site.value = data
      for (const item of data.media) media.value[item.id] = item
      if (sent === edits) dirty.value = false
    } catch (error) {
      if (signal.aborted) return
      if (statusCode(error) === 409) return await load(true)
      if (sent === edits) fail(error)
    } finally {
      busy.value = undefined
      if (!signal.aborted && dirty.value && sent !== edits) schedule()
    }
  }
  async function apply(action: Action, id?: string) {
    if (!site.value || busy.value || dirty.value) return
    if (action === 'publish' ? !context.can('website.publish') : !editable.value) return
    busy.value = action
    errors.value = {}
    issue.value = notice.value = ''
    try {
      const { data } = await api.apply(action, site.value.revision, id)
      if (signal.aborted) return
      install(data)
      notice.value =
        action === 'publish'
          ? 'Versi ' + data.published?.number + ' berhasil diterbitkan.'
          : action === 'discard'
            ? 'Draf dikembalikan ke versi terbit.'
            : 'Versi lama disalin ke draf. Periksa sebelum menerbitkan.'
    } catch (error) {
      if (signal.aborted) return
      if (statusCode(error) === 409) return await load(true)
      fail(error)
    } finally {
      busy.value = undefined
    }
  }
  function canLeave() {
    if (busy.value && busy.value !== 'loading') return false
    return (
      !dirty.value ||
      window.confirm('Perubahan belum tersimpan. Tinggalkan editor dan abaikan perubahan?')
    )
  }
  function beforeUnload(event: BeforeUnloadEvent) {
    if (dirty.value || (busy.value && busy.value !== 'loading')) event.preventDefault()
  }
  // Renew signed URLs without replacing any local edits or advancing the draft revision.
  const renewal = setInterval(
    async () => {
      if (!site.value?.media.length || busy.value) return
      const current = site.value
      try {
        const { data } = await api.read()
        if (signal.aborted || current !== site.value) return
        for (const item of data.media) if (media.value[item.id]) media.value[item.id] = item
      } catch (error) {
        if (!signal.aborted && statusCode(error) === 401) context.expired()
      }
    },
    25 * 60 * 1000,
  )
  window.addEventListener('beforeunload', beforeUnload)
  onBeforeUnmount(() => {
    clearTimeout(timer)
    clearInterval(renewal)
    lifetime.abort()
    window.removeEventListener('beforeunload', beforeUnload)
  })
  onMounted(() => load())
  return {
    site,
    draft,
    media,
    editable,
    busy,
    dirty,
    issue,
    notice,
    errors,
    save,
    apply,
    canLeave,
    refresh: async () => {
      if (canLeave()) await load()
    },
  }
}
