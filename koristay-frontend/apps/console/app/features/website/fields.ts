import contract from '../../../../../../contracts/website/sections.json' with { type: 'json' }
import type { SectionKind } from '../../../../../layers/shared/website/registry'
export const { groups, sections, plans, limits, default_home: defaultHome } = contract
export const themeFields = contract.theme
export const { slug, ...pageFields } = contract.page.fields
export const sectionLabels: Record<SectionKind, string> = {
  hero: 'Pembuka',
  text: 'Tentang villa',
  units: 'Pilihan unit',
  gallery: 'Galeri',
  amenities: 'Fasilitas',
  location: 'Lokasi',
  rules: 'Aturan menginap',
  faq: 'Pertanyaan umum',
  contact: 'Hubungi kami',
  cta: 'Ajakan memesan',
}
export const labels: Record<string, string> = {
  slug: 'Alamat halaman',
  name: 'Nama website',
  logo: 'Logo',
  color: 'Warna utama',
  whatsapp: 'Nomor WhatsApp',
  email: 'Email',
  instagram: 'Instagram',
  entity: 'Nama badan usaha',
  address: 'Alamat',
  title: 'Judul',
  description: 'Deskripsi',
  seo_title: 'Judul SEO',
  seo_description: 'Deskripsi SEO',
  subtitle: 'Subjudul',
  photo: 'Foto',
  alignment: 'Posisi teks',
  button_label: 'Teks tombol',
  heading: 'Judul bagian',
  body: 'Isi',
  photo_side: 'Posisi foto',
  intro: 'Pengantar',
  property: 'Properti',
  photos: 'Foto galeri',
  layout: 'Tampilan foto',
  show_map: 'Tampilkan tautan peta',
  items: 'Daftar pertanyaan',
  question: 'Pertanyaan',
  answer: 'Jawaban',
  text: 'Teks',
  about: 'Tentang properti',
  directions: 'Petunjuk arah',
  rules: 'Aturan menginap',
  left: 'Kiri',
  center: 'Tengah',
  right: 'Kanan',
  grid: 'Kisi',
  carousel: 'Geser',
}
export const tips: Record<string, string> = {
  color: 'Gunakan warna gelap seperti #216a3c agar teks putih terbaca. Kosongkan untuk warna template.',
  whatsapp: 'Gunakan kode negara, misalnya +628123456789.',
  instagram: 'Nama pengguna tanpa @.',
  logo: 'Pilih logo dengan latar transparan.',
  photos: 'Pilih hingga 30 foto dan geser untuk mengubah urutannya.',
}
export interface Field {
  type: string
  required?: boolean
  max?: number
  options?: string[]
  item?: Record<string, Field>
}
export function feedback(message?: string) {
  if (message?.includes('Indonesian')) return 'Isi versi Indonesia terlebih dahulu.'
  if (message?.includes('colour')) return 'Pilih warna lebih gelap agar teks putih terbaca.'
  if (message?.includes('photo')) return 'Pilih foto dari pustaka yang selesai diproses.'
  if (message?.includes('Fill')) return 'Lengkapi sebelum diterbitkan.'
  if (message?.includes('at least')) return 'Tambahkan setidaknya satu item.'
  return 'Periksa format atau panjang isian ini.'
}
