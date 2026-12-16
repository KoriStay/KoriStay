export interface TeamRole {
  id: string
  name: string
}
export interface Staff {
  id: string
  user: { id: string; name: string; email: string }
  status: string
  property_access: 'all' | 'selected'
  roles: TeamRole[]
}
export interface StaffInvitation {
  id: string
  email: string
  role: TeamRole
  status: 'pending' | 'expired'
  expires_at: string
}
export interface WorkspaceRole extends TeamRole {
  description: string | null
  permissions: string[]
}
export interface RoleInput {
  name: string
  description: string
  permissions: string[]
}
export interface InvitationInput {
  email: string
  role_id: string
}
export interface StaffPropertyAccess {
  property_access: 'all' | 'selected'
  property_ids: string[] | null
}
