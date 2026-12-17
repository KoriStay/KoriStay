export type PlanName = 'starter' | 'professional' | 'business'
export type PlanResource = 'properties' | 'units' | 'staff'

export interface WorkspacePlan {
  name: PlanName
  is_trial: boolean
  ends_on: string | null
  ended: boolean
  // Null means no limit.
  limits: Record<PlanResource, number | null>
  // Null means this member may not see the total.
  usage: Record<PlanResource, number | null>
}

export interface PlanInput {
  plan: PlanName
  is_trial: boolean
  ends_on: string | null
}
