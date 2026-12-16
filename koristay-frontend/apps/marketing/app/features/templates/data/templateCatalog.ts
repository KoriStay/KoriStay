import { demoProfiles, type VillaTemplate } from '../../../../../../layers/shared/templates'
export const templatePaths = { id: '/template', en: '/en/templates' } as const
export function templateDemo(base: string, theme: VillaTemplate, lang: 'id' | 'en') {
  const url = new URL(lang === 'en' ? '/en' : '/', base)
  const domain = demoProfiles[theme].domain
  if (domain) url.hostname = domain + '.' + url.hostname
  return url.href
}
