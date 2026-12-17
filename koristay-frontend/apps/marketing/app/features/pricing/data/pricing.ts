import { planLimits, trialDays } from '../../../../../../layers/shared/plans'
import type { PricingPlan } from '../types/pricing'
export { trialDays }
export const pricingPaths = { id: '/harga', en: '/en/pricing' } as const
export const paidMonths = 10
export const plans: PricingPlan[] = [
  { name: 'Starter', monthly: 149000, ...planLimits.starter },
  { name: 'Professional', monthly: 299000, ...planLimits.professional, recommended: true },
  { name: 'Business', monthly: 599000, ...planLimits.business },
]

const format = new Intl.NumberFormat('id-ID')
export function rupiah(amount: number) {
  return 'Rp' + format.format(amount)
}
