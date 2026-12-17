import { defineStore } from 'pinia'
import type { Account } from '../types/auth'
import { authApi } from '../api/auth.api'
import { useWorkspaceStore } from '../../workspace/stores/workspace.store'

export const useAuthStore = defineStore('auth', () => {
  const account = shallowRef<Account>()
  let generation = 0
  const workspace = useWorkspaceStore()

  function clear() {
    generation++
    account.value = undefined
    workspace.reset()
  }

  function setAccount(value: Account, restoreView = false) {
    account.value = value
    const previous = restoreView ? workspace.rememberedView() : undefined
    if (!restoreView) workspace.forgetView()
    const preferred = previous?.workspace
    const allowed =
      preferred !== undefined &&
      (value.user.is_super_admin
        ? preferred === '' || /^[a-z0-9-]{1,100}$/.test(preferred)
        : value.workspaces.some((space) => space.slug === preferred))
    workspace.select(
      allowed ? preferred : value.user.is_super_admin ? '' : (value.workspaces[0]?.slug ?? ''),
    )
  }

  async function restore() {
    const version = generation
    const value = await authApi.me()
    if (version === generation) setAccount(value, true)
  }

  return { account, clear, setAccount, restore }
})
