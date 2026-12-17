import { day } from '~/shared/utils/format'
import type { PlanName, PlanResource, WorkspacePlan } from '../types/plan'

export { trialDays } from '../../../../../../layers/shared/plans'
export const planLabels: Record<PlanName, string> = {
  starter: 'Starter',
  professional: 'Professional',
  business: 'Business',
}
export const planResources: { key: PlanResource; label: string }[] = [
  { key: 'properties', label: 'properti' },
  { key: 'units', label: 'unit' },
  { key: 'staff', label: 'staf' },
]
export const planNames = Object.keys(planLabels) as PlanName[]

/** Days after today until the last day of the plan, counted at the villa. */
export function daysLeft(endsOn: string, timezone: string): number {
  const today = new Intl.DateTimeFormat('sv-SE', { timeZone: timezone }).format(new Date())
  return Math.round((Date.parse(endsOn) - Date.parse(today)) / 86400000)
}

export function planPeriod(plan: WorkspacePlan): string {
  const kind = plan.is_trial ? 'Coba gratis' : 'Berlangganan'
  if (plan.ended) return (plan.is_trial ? 'Coba gratis' : 'Paket') + ' berakhir ' + day(plan.ends_on)
  if (plan.ends_on) return kind + ' sampai ' + day(plan.ends_on)
  return plan.is_trial ? kind + ' mulai saat owner bergabung' : kind
}

/** Resources that already exceed a limit. Laravel keeps them and only refuses new ones. */
export function exceeded(
  usage: WorkspacePlan['usage'],
  limits: WorkspacePlan['limits'],
): { key: PlanResource; label: string; used: number; limit: number }[] {
  return planResources.flatMap(({ key, label }) => {
    const used = usage[key]
    const limit = limits[key]
    return used !== null && limit !== null && used > limit ? [{ key, label, used, limit }] : []
  })
}

export function planUsage({ usage, limits }: WorkspacePlan): string {
  return planResources
    .map(
      ({ key, label }) => `${usage[key] ?? 0}${limits[key] === null ? '' : '/' + limits[key]} ${label}`,
    )
    .join(' · ')
}
