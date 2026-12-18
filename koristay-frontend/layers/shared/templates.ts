export const templateGroups = [
  { id: 'Unggulan', en: 'Featured', themes: ['pesisir', 'laras', 'rimba'] },
  { id: 'Minimalis', en: 'Minimalist', themes: ['hening', 'sela', 'garis'] },
  { id: 'Modern', en: 'Modern', themes: ['aksis', 'prisma', 'orbit'] },
  { id: 'Retro', en: 'Retro', themes: ['senja', 'pita', 'tempo'] },
  { id: 'Alam', en: 'Nature', themes: ['lumut', 'pasir', 'telaga'] },
] as const
export const villaTemplates = templateGroups.flatMap((group) => group.themes)
export const featuredTemplates = templateGroups[0].themes
export const centeredTemplates = new Set<string>(['pesisir', 'garis', 'tempo', 'telaga'])
export type VillaTemplate = (typeof villaTemplates)[number]

export const demoProfiles = {
  pesisir: {
    name: 'Villa Teluk',
    location: 'Raja Ampat, Papua Barat Daya',
    photo: 'bay',
    inventory: 'pesisir',
    domain: 'rajaampat',
  },
  laras: {
    name: 'Villa Taman Jogja',
    location: 'Sleman, DI Yogyakarta',
    photo: 'terrace',
    inventory: 'laras',
    domain: 'jogja',
  },
  rimba: {
    name: 'Rumah Sawah Ubud',
    location: 'Ubud, Bali',
    photo: 'suite',
    inventory: 'rimba',
    domain: '',
  },
  hening: {
    name: 'Villa Embun',
    location: 'Bandung, Jawa Barat',
    photo: 'suite',
    domain: 'hening',
    inventory: 'laras',
  },
  sela: {
    name: 'Rumah Sela',
    location: 'Solo, Jawa Tengah',
    photo: 'terrace',
    domain: 'sela',
    inventory: 'rimba',
  },
  garis: {
    name: 'Villa Selat',
    location: 'Lombok, NTB',
    photo: 'coast',
    domain: 'garis',
    inventory: 'pesisir',
  },
  aksis: {
    name: 'Villa Awan',
    location: 'Bogor, Jawa Barat',
    photo: 'pool',
    domain: 'aksis',
    inventory: 'rimba',
  },
  prisma: {
    name: 'Villa Biru',
    location: 'Bintan, Kepulauan Riau',
    photo: 'ocean',
    domain: 'prisma',
    inventory: 'pesisir',
  },
  orbit: {
    name: 'Villa Orbit',
    location: 'Makassar, Sulawesi Selatan',
    photo: 'bay',
    domain: 'orbit',
    inventory: 'pesisir',
  },
  senja: {
    name: 'Villa Surya',
    location: 'Batu, Jawa Timur',
    photo: 'terrace',
    domain: 'senja',
    inventory: 'laras',
  },
  pita: {
    name: 'Rumah Pita',
    location: 'Semarang, Jawa Tengah',
    photo: 'suite',
    domain: 'pita',
    inventory: 'laras',
  },
  tempo: {
    name: 'Villa Ombak',
    location: 'Pangandaran, Jawa Barat',
    photo: 'coast',
    domain: 'tempo',
    inventory: 'pesisir',
  },
  lumut: {
    name: 'Pondok Teduh',
    location: 'Bedugul, Bali',
    photo: 'terrace',
    domain: 'lumut',
    inventory: 'rimba',
  },
  pasir: {
    name: 'Villa Karang',
    location: 'Sumba, NTT',
    photo: 'ocean',
    domain: 'pasir',
    inventory: 'pesisir',
  },
  telaga: {
    name: 'Villa Danau',
    location: 'Toba, Sumatera Utara',
    photo: 'pool',
    domain: 'telaga',
    inventory: 'rimba',
  },
} as const satisfies Record<
  VillaTemplate,
  {
    name: string
    location: string
    photo: string
    domain: string
    inventory: (typeof featuredTemplates)[number]
  }
>

export const villaLayouts = {
  pesisir: undefined,
  laras: undefined,
  rimba: undefined,
  hening: 'split',
  sela: 'panel',
  garis: 'wide',
  aksis: 'split',
  prisma: 'panel',
  orbit: 'split',
  senja: 'split',
  pita: 'panel',
  tempo: 'wide',
  lumut: 'split',
  pasir: 'panel',
  telaga: 'wide',
} as const satisfies Record<VillaTemplate, 'split' | 'panel' | 'wide' | undefined>
