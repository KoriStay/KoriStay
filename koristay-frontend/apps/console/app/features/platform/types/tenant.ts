import type { PlanName, WorkspacePlan } from '~/features/plans/types/plan'

export interface TenantOwner {
  id: string
  name: string
  email: string
}
export interface OwnerInvitation {
  id: string
  email: string
  expires_at: string
  status: string
}
export interface Tenant {
  id: string
  name: string
  slug: string
  subdomain: string
  timezone: string
  status: 'pending_activation' | 'active' | 'suspended'
  email: string | null
  phone: string | null
  owner: TenantOwner | null
  owner_invitation: OwnerInvitation | null
  archived_at: string | null
  plan?: WorkspacePlan
}
export interface TenantInput {
  name: string
  slug: string
  timezone: string
  email: string
  phone: string
  country_code: string
  owner_email?: string
  plan?: PlanName
}
export type TenantAction =
  'restore' | 'suspend' | 'reactivate' | 'archive' | 'transfer-ownership' | 'owner-invitations'
