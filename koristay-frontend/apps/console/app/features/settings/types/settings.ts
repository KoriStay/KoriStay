export interface SettingsInput {
  name: string
  email: string | null
  phone: string | null
}

export interface WorkspaceProfile extends SettingsInput {
  id: string
  slug: string
  currency_code: string
  timezone: string
  locale: string
  country_code: string | null
}
