import { defineStore } from 'pinia'
import type { WorkspaceAccess } from '../types/workspace'

export const useWorkspaceStore = defineStore('workspace', () => {
  const activeSlug = ref('')
  const access = shallowRef<WorkspaceAccess>()
  const revision = ref(0)

  function select(slug: string) {
    activeSlug.value = slug
    access.value = undefined
    revision.value++
  }

  function setAccess(slug: string, version: number, value: WorkspaceAccess) {
    if (slug === activeSlug.value && version === revision.value) access.value = value
  }

  function reset() {
    select('')
  }
  return { activeSlug, access, revision, select, setAccess, reset }
})
