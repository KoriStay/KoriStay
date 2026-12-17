import type { WorkspacePlan } from '~/features/plans/types/plan'

export interface WorkspaceAccess {
  id: string
  name: string
  slug: string
  timezone: string
  currency_code: string
  locale: string
  permissions: string[]
  roles: string[]
  is_owner: boolean
  is_super_admin: boolean
  property_access: 'all' | 'selected'
  property_ids: string[] | null
  plan?: WorkspacePlan
}

export interface WorkspaceSection {
  key: string
  name: string
  permission: string
}
