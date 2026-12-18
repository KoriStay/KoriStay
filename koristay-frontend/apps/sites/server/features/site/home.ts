import { centeredTemplates } from '../../../../../layers/shared/templates'
import { defaultContent, defaultHome } from '../../../../../layers/shared/website/registry'
import type { PublishedSite } from '../../../shared/types/site'
import type { WebsiteHome, WebsitePhoto } from '../../../shared/types/website'

function photo(key: string, label: string): WebsitePhoto {
  return {
    alt: { id: label, en: label },
    width: 1820,
    height: 1180,
    variants: [
      { width: 820, url: '/images/' + key + '-sm.webp' },
      { width: 1820, url: '/images/' + key + '.webp' },
    ],
  }
}

// Until the published page API arrives, project the existing host profile onto the v1 sections.
export function homeContent(site: PublishedSite): WebsiteHome {
  const home: WebsiteHome = {
    sections: defaultHome(),
    media: { [site.photo]: photo(site.photo, site.name) },
    properties: [],
    unit_order: [],
    contact: { whatsapp: null, email: null, instagram: null },
  }
  for (const section of home.sections) {
    if (section.type === 'hero') {
      section.content.title = { id: site.name, en: site.name }
      section.content.subtitle = {
        id: 'Pilih villa dan pesan langsung dengan tim kami.',
        en: 'Choose your villa and book directly with our team.',
      }
      section.content.photo = site.photo
      section.content.alignment = centeredTemplates.has(site.template) ? 'center' : 'left'
      section.content.button_label = { id: 'Pilihan villa', en: 'Our stays' }
    }
  }
  if (site.demo) fillDemo(home, site)
  return home
}

function fillDemo(home: WebsiteHome, site: PublishedSite) {
  const property = 'demo'
  const images = [
    ...new Set([site.photo, ...site.units.map((u) => u.image), 'pool', 'suite', 'terrace']),
  ].slice(0, 4)
  const labels: Record<string, [string, string]> = {
    bay: ['Villa di tepi teluk', 'Villa by the bay'],
    ocean: ['Pemandangan laut', 'Ocean view'],
    terrace: ['Teras villa dan kolam renang', 'Villa terrace and pool'],
    pool: ['Kolam renang villa', 'Villa pool'],
    suite: ['Kamar tidur dengan pemandangan taman', 'Bedroom overlooking the garden'],
  }
  for (const key of images) {
    const [id, en] = labels[key] ?? [site.name, site.name]
    home.media[key] = { ...photo(key, site.name), alt: { id, en } }
  }
  home.contact.email = 'villa@example.com'
  home.properties = [
    {
      id: property,
      name: site.name,
      address: site.location,
      checkIn: '14.00',
      checkOut: '11.00',
      about: { id: null, en: null },
      directions: { id: null, en: null },
      rules: {
        id: 'Hubungi pengelola untuk kedatangan di luar jam check-in.',
        en: 'Contact the host for arrivals outside check-in hours.',
      },
    },
  ]
  for (const section of home.sections) {
    section.visible = true
    switch (section.type) {
      case 'text':
        section.content.heading = { id: 'Menginap di ' + site.name, en: 'Stay at ' + site.name }
        section.content.body = {
          id:
            'Rencanakan perjalanan Anda ke ' +
            site.location +
            '. Bandingkan pilihan villa dan temukan ruang yang pas untuk perjalanan Anda.',
          en:
            'Plan your visit to ' +
            site.location +
            '. Explore the villas and find a space that fits your group.',
        }
        section.content.photo = images[1]!
        section.content.photo_side = site.template === 'laras' ? 'left' : 'right'
        break
      case 'gallery':
        section.content.photos = images
        section.content.layout = site.template === 'pesisir' ? 'carousel' : 'grid'
        break
      case 'faq':
        section.content.items = [
          {
            id: 'i_00000001',
            content: {
              question: { id: 'Bagaimana cara memilih villa?', en: 'How do I choose a villa?' },
              answer: {
                id: 'Pilih jumlah tamu untuk melihat unit yang sesuai, lalu buka detail villa.',
                en: 'Select your guest count to see suitable stays, then open a villa for details.',
              },
            },
          },
        ]
        break
    }
  }
  home.sections.push({
    type: 'cta',
    id: 's_00000001',
    visible: true,
    content: {
      ...defaultContent('cta'),
      heading: { id: 'Temukan villa Anda', en: 'Find your villa' },
      button_label: { id: 'Lihat pilihan villa', en: 'Explore stays' },
      photo: site.photo,
    },
  })
}
