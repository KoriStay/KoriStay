import type { PricingPlan } from '../types/pricing'
export const pricingPaths = { id: '/harga', en: '/en/pricing' } as const
export const paidMonths = 10
export const plans: PricingPlan[] = [
  { name: 'Starter', monthly: 149000, properties: 1, units: 3, staff: 3 },
  { name: 'Professional', monthly: 299000, properties: 5, units: 15, staff: 15, recommended: true },
  { name: 'Business', monthly: 599000, properties: 15, units: 50, staff: null },
]

const format = new Intl.NumberFormat('id-ID')
export function rupiah(amount: number) {
  return 'Rp' + format.format(amount)
}
