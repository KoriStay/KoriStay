import { features, featurePath } from '~/features/product-features/data/features'
import { pricingPaths } from '~/features/pricing/data/pricing'
import { guidePaths } from '~/features/guide/data/guide'
import { templatePaths } from '~/features/templates/data/templateCatalog'
import { faqPaths } from '~/features/faq/data/faqPaths'
import type { LocalePaths } from '../types/locale'

export const homePaths: LocalePaths = { id: '/', en: '/en' }
const routes: LocalePaths[] = [
  homePaths,
  pricingPaths,
  guidePaths,
  templatePaths,
  faqPaths,
  { id: featurePath('id'), en: featurePath('en') },
  ...features.map((feature) => ({ id: featurePath('id', feature), en: featurePath('en', feature) })),
]
export function marketingLocalePaths(path: string): LocalePaths | undefined {
  const normalized = path.replace(/\/+$/, '') || '/'
  return routes.find((paths) => paths.id === normalized || paths.en === normalized)
}
