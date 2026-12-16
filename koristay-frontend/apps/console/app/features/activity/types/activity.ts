export interface ActivityLog {
  id: string
  event: string
  created_at: string
  tenant_id: string | null
  property_id: string | null
  actor: { id: string; name: string } | null
  subject: { type: string; id: string | null } | null
  old_values: Record<string, unknown> | null
  new_values: Record<string, unknown> | null
  metadata: Record<string, unknown> | null
}
