import type { PublishedSite, SiteUnit } from '../../../../shared/types/site'
export function useVillaMetadata(site: PublishedSite, unit: SiteUnit | undefined) {
  const { locale } = useI18n()
  const en = computed(() => locale.value === 'en')
  const t = (id: string, english: string) => (en.value ? english : id)
  const path = unit ? '/unit/' + encodeURIComponent(unit.slug) : '/'
  const english = path === '/' ? '/en' : '/en' + path
  const home = computed(() => (en.value ? '/en' : '/'))
  const name = unit ? t(unit.name, unit.en) : site.name
  const title = unit ? name + ' | ' + site.name : site.name + ' — ' + site.location
  const desc =
    t('Temukan pilihan menginap di ', 'Find your stay at ') +
    site.name +
    ', ' +
    site.location +
    '. ' +
    t('Lihat fasilitas dan harga per malam.', 'Explore the amenities and nightly rates.')
  const canonical = site.origin + (en.value ? english : path)
  const photo = '/images/' + (unit?.image || site.photo)
  useSeoMeta({
    title,
    description: desc,
    ogTitle: title,
    ogDescription: desc,
    ogImage: site.origin + photo + '.webp',
    ogUrl: canonical,
    ogType: 'website',
    robots: site.demo || site.closed ? 'noindex' : 'index, follow',
  })
  useHead({
    htmlAttrs: { lang: en.value ? 'en' : 'id' },
    link: [
      { rel: 'canonical', href: canonical },
      { rel: 'alternate', hreflang: 'id', href: site.origin + path },
      { rel: 'alternate', hreflang: 'en', href: site.origin + english },
    ],
    script: [
      {
        type: 'application/ld+json',
        textContent: JSON.stringify({
          '@context': 'https://schema.org',
          '@type': unit ? 'Accommodation' : 'LodgingBusiness',
          name,
          url: canonical,
          image: site.origin + photo + '.webp',
          ...(unit
            ? { containedInPlace: { '@type': 'LodgingBusiness', name: site.name } }
            : {
                address: {
                  '@type': 'PostalAddress',
                  addressLocality: site.location,
                  addressCountry: 'ID',
                },
              }),
        }).replaceAll('<', '\\u003c'),
      },
    ],
  })

  return { en, t, path, english, home, name, photo }
}
