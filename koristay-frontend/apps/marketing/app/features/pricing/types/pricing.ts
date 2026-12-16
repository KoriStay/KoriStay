export interface PricingPlan {
  name: string
  monthly: number
  properties: number
  units: number
  staff: number | null
  recommended?: boolean
}
