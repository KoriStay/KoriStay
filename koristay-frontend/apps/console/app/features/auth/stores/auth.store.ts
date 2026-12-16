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

  function setAccount(value: Account) {
    account.value = value
    workspace.select(value.user.is_super_admin ? '' : (value.workspaces[0]?.slug ?? ''))
  }

  async function restore() {
    const version = generation
    const value = await authApi.me()
    if (version === generation) setAccount(value)
  }

  return { account, clear, setAccount, restore }
})
