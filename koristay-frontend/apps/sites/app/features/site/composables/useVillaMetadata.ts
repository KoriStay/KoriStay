import type { PublishedSite, SiteUnit } from '../../../../shared/types/site'
export function useVillaMetadata(site: PublishedSite, unit: SiteUnit | undefined) {
  const { locale } = useI18n()
  const en = computed(() => locale.value === 'en')
  const t = (id: string, english: string) => (en.value ? english : id)
  const path = site.pageSlug
    ? '/' + encodeURIComponent(site.pageSlug)
    : site.propertySlug
      ? '/properti/' + encodeURIComponent(site.propertySlug)
      : unit
        ? '/unit/' + encodeURIComponent(unit.slug)
        : '/'
  const english = path === '/' ? '/en' : '/en' + path
  const home = computed(() => (en.value ? '/en' : '/'))
  const name = unit
    ? t(unit.name, unit.en)
    : (en.value && site.pageTitle?.en) || site.pageTitle?.id || site.name
  const title = unit
    ? name + ' | ' + site.name
    : (en.value && site.seo?.title.en) ||
      site.seo?.title.id ||
      [site.name, site.location].filter(Boolean).join(' — ')
  const desc =
    (unit ? unit.description : (en.value && site.seo?.description.en) || site.seo?.description.id) ||
    t('Temukan pilihan menginap di ', 'Find your stay at ') +
      [site.name, site.location].filter(Boolean).join(', ') +
      '. ' +
      t('Lihat fasilitas dan harga per malam.', 'Explore the amenities and nightly rates.')
  const canonical = site.origin + (en.value ? english : path)
  const photo = '/images/' + (unit?.image || site.photo)
  const hero = site.home?.sections.find((s) => s.type === 'hero' && s.visible)
  const cover = hero?.type === 'hero' ? site.home?.media[hero.content.photo || ''] : undefined
  const socialImage = (unit?.photos?.[0] || cover)?.variants.at(-1)?.url || site.origin + photo + '.webp'
  useSeoMeta({
    title,
    description: desc,
    ogTitle: title,
    ogDescription: desc,
    ogImage: socialImage,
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
          '@type': site.pageSlug ? 'WebPage' : unit ? 'Accommodation' : 'LodgingBusiness',
          name,
          url: canonical,
          image: socialImage,
          ...(site.pageSlug
            ? { isPartOf: { '@type': 'WebSite', name: site.name, url: site.origin } }
            : unit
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
