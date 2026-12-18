import type { featuredTemplates } from './templates'

export type DemoUnit = [
  slug: string,
  name: string,
  en: string,
  guests: number,
  price: number,
  image: string,
]

export const demoUnits: Record<(typeof featuredTemplates)[number], DemoUnit[]> = {
  rimba: [
    ['villa-kolam', 'Villa Kolam Dua Kamar', 'Two-bedroom pool villa', 4, 2400000, 'terrace'],
    ['suite-taman', 'Suite Taman', 'Garden suite', 2, 1350000, 'suite'],
    ['villa-keluarga', 'Villa Keluarga Tiga Kamar', 'Three-bedroom family villa', 6, 3600000, 'pool'],
  ],
  laras: [['suite-taman', 'Suite Taman', 'Garden suite', 2, 950000, 'suite']],
  pesisir: [['villa-laut', 'Villa Tepi Laut', 'Ocean villa', 4, 2700000, 'ocean']],
}
