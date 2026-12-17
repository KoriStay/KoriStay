import type { InjectionKey, ShallowRef } from 'vue'
import type { ConsoleApi } from '~/shared/api/client'
import type { WorkspaceAccess } from './types/workspace'

export interface WorkspaceContext {
  workspace: string
  userId: string
  admin: boolean
  access: ShallowRef<WorkspaceAccess | undefined>
  api: ConsoleApi
  can: (permission: string) => boolean
  full: () => boolean
  /** Call this after adding or removing something the plan counts. */
  reloadPlan: () => Promise<void>
  expired: () => void
}

export const workspaceContextKey: InjectionKey<WorkspaceContext> = Symbol('workspace')

export function useWorkspaceContext(): WorkspaceContext {
  const context = inject(workspaceContextKey)
  if (!context) throw new Error('A workspace context is required')
  return context
}
