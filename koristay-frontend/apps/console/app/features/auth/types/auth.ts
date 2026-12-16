export interface AccountUser {
  id: string
  name: string
  email_verified: boolean
  is_super_admin: boolean
}

export interface AccountWorkspace {
  id: string
  name: string
  slug: string
  is_owner: boolean
}

export interface Account {
  user: AccountUser
  workspaces: AccountWorkspace[]
}

export type AuthMode = 'login' | 'register' | 'forgot-password' | 'reset-password'
export type AuthAction = AuthMode | 'logout' | 'invitations/accept' | 'email/verification-notification'
