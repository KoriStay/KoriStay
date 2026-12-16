import { mutationMessage, statusCode } from '../utils/errors'

export interface DialogHandle {
  showModal: () => void
  close: () => void
  open: boolean
}

export function useResourceDialog<T>(refresh: () => Promise<void>, expired: () => void) {
  const dialog = ref<DialogHandle>()
  const item = shallowRef<T>()
  const mode = ref('')
  const title = ref('')
  const issue = ref('')
  const busy = ref(false)
  const ready = ref(false)
  let generation = 0
  let controller: AbortController | undefined

  async function edit(
    action: string,
    label: string,
    row?: T,
    prepare?: (signal: AbortSignal) => Promise<void>,
  ) {
    controller?.abort()
    controller = new AbortController()
    const version = ++generation
    mode.value = action
    title.value = label
    item.value = row
    issue.value = ''
    ready.value = false
    busy.value = true
    dialog.value?.showModal()
    try {
      await prepare?.(controller.signal)
      if (version === generation) ready.value = true
    } catch (error) {
      if (version !== generation) return
      if (statusCode(error) === 401) expired()
      issue.value = 'Tidak dapat memuat pilihan. Periksa izin Anda.'
    } finally {
      if (version === generation) busy.value = false
    }
  }

  async function save(mutate: (signal: AbortSignal) => Promise<unknown>) {
    if (busy.value || !ready.value) return
    const version = generation
    busy.value = true
    issue.value = ''
    try {
      await mutate(controller!.signal)
      if (version !== generation) return
      dialog.value?.close()
      await refresh()
    } catch (error) {
      if (version !== generation) return
      if (statusCode(error) === 401) expired()
      issue.value = mutationMessage(error)
    } finally {
      if (version === generation) busy.value = false
    }
  }

  onBeforeUnmount(() => {
    generation++
    controller?.abort()
  })
  return { dialog, item, mode, title, issue, busy, ready, edit, save }
}
