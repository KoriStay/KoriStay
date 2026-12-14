export const villaTemplates = ['pesisir', 'laras', 'rimba'] as const
export type VillaTemplate = (typeof villaTemplates)[number]

export const demoProfiles = {
  pesisir: {
    name: 'Villa Teluk',
    location: 'Raja Ampat, Papua Barat Daya',
    photo: 'bay',
    domain: 'rajaampat',
  },
  laras: {
    name: 'Villa Taman Jogja',
    location: 'Sleman, DI Yogyakarta',
    photo: 'terrace',
    domain: 'jogja',
  },
  rimba: { name: 'Rumah Sawah Ubud', location: 'Ubud, Bali', photo: 'suite', domain: '' },
} as const
