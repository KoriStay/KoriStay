import { defineStore } from 'pinia'
import type { WorkspaceAccess } from '../types/workspace'

export const useWorkspaceStore = defineStore('workspace', () => {
  const activeSlug = ref('')
  const access = shallowRef<WorkspaceAccess>()
  const revision = ref(0)
  const navigationKey = 'ks.console.navigation'

  function rememberedView(): { workspace: string; section: string } | undefined {
    try {
      const value = JSON.parse(sessionStorage.getItem(navigationKey) ?? 'null')
      if (typeof value?.workspace === 'string' && typeof value.section === 'string') return value
    } catch {
      // Navigation still works when browser storage is unavailable.
    }
  }

  function rememberView(workspace: string, section: string) {
    if (workspace !== activeSlug.value) return
    try {
      sessionStorage.setItem(navigationKey, JSON.stringify({ workspace, section }))
    } catch {
      // Browser storage is optional.
    }
  }

  function forgetView() {
    try {
      sessionStorage.removeItem(navigationKey)
    } catch {
      // Browser storage is optional.
    }
  }

  function select(slug: string) {
    activeSlug.value = slug
    access.value = undefined
    revision.value++
  }

  function setAccess(slug: string, version: number, value: WorkspaceAccess) {
    if (slug === activeSlug.value && version === revision.value) access.value = value
  }

  function reset() {
    forgetView()
    select('')
  }
  return {
    activeSlug,
    access,
    revision,
    select,
    setAccess,
    reset,
    rememberedView,
    rememberView,
    forgetView,
  }
})
