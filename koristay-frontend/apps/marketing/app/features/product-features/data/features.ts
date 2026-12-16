export const features = [
  {
    key: 'calendar',
    photo: 'suite',
    id: {
      slug: 'reservasi',
      name: 'Reservasi',
      title: 'Manajemen Reservasi Villa',
      heading: 'Ikuti setiap reservasi sampai check-out.',
      description:
        'Catat pesanan langsung, periksa tanggal menginap, dan ikuti status reservasi setiap unit dari konfirmasi hingga tamu pulang.',
      alt: 'Kamar villa dengan pintu terbuka ke taman',
      steps: [
        [
          'Catat pesanan dari berbagai jalur',
          'Pesanan dari website masuk ke daftar reservasi. Untuk tamu yang memesan lewat telepon atau WhatsApp, staf bisa memasukkan pesanan secara manual.',
        ],
        [
          'Periksa unit dan tanggal',
          'Pilih properti dan lihat reservasi berdasarkan unit, tanggal kedatangan, atau status. KoriStay memeriksa benturan tanggal sebelum menyimpan pesanan.',
        ],
        [
          'Sambut tamu yang tiba',
          'Buka detail pesanan untuk mencocokkan nama dan jumlah tamu. Staf yang berwenang dapat mengonfirmasi reservasi, mencatat check-in, lalu menyelesaikan kunjungan.',
        ],
      ],
    },
    en: {
      slug: 'reservations',
      name: 'Reservations',
      title: 'Villa reservation management',
      heading: 'Follow every stay through check-out.',
      description:
        'Record direct bookings, check stay dates and track reservations for each villa from confirmation to departure.',
      alt: 'Villa bedroom with doors opening onto a garden',
      steps: [
        [
          'Record direct bookings',
          'Website bookings appear in your reservation list. Your team can also enter bookings received by phone or WhatsApp.',
        ],
        [
          'Check units and dates',
          'Choose a property and filter by unit, arrival date or status. KoriStay checks for overlapping stays before saving a reservation.',
        ],
        [
          'Welcome your guests',
          'Check the guest name and party size against the reservation. Authorized staff can confirm the booking, check guests in and complete the stay.',
        ],
      ],
    },
  },
  {
    key: 'website',
    photo: 'bay',
    id: {
      slug: 'website-villa',
      name: 'Website villa',
      title: 'Website Villa untuk Pemesanan Langsung',
      heading: 'Terima pesanan di website villa Anda.',
      description:
        'Tampilkan unit, fasilitas, dan harga per malam di website villa dua bahasa agar tamu bisa memilih tempat menginap dan memesan langsung.',
      alt: 'Pemandangan taman dan laut dari penginapan tepi pantai',
      steps: [
        [
          'Tampilkan unit yang siap dipesan',
          'Tamu hanya melihat unit yang sudah dipublikasikan. Setiap unit memiliki halaman tersendiri untuk foto, kapasitas, fasilitas, dan harga dasar per malam.',
        ],
        [
          'Bantu tamu menemukan pilihan',
          'Tamu dapat menyaring unit sesuai jumlah orang dan membaca informasi dalam bahasa Indonesia atau Inggris. Jika terjemahan belum tersedia, deskripsi asli tetap ditampilkan.',
        ],
        [
          'Terima pesanan langsung',
          'Tamu memilih tanggal dan mengisi data pemesanan. Tim villa menerima reservasi untuk ditindaklanjuti. Di situs demo, pemesanan dinonaktifkan.',
        ],
      ],
    },
    en: {
      slug: 'villa-website',
      name: 'Villa website',
      title: 'Direct booking websites for villas',
      heading: 'Take bookings on your own villa website.',
      description:
        'Show guests your villas, amenities and nightly rates on a bilingual website where they can choose a unit and book directly.',
      alt: 'Gardens and ocean viewed from a coastal property',
      steps: [
        [
          'Show published units',
          'Guests only see published units. Each unit has its own page with photos, capacity, amenities and a base rate per night.',
        ],
        [
          'Help guests choose',
          'Visitors can filter by party size and switch between English and Indonesian. The original description remains visible when a translation is unavailable.',
        ],
        [
          'Receive direct bookings',
          'Guests select dates and enter their details. The reservation goes to the villa team for follow-up. Booking is disabled on demonstration sites.',
        ],
      ],
    },
  },
  {
    key: 'team',
    photo: 'pool',
    id: {
      slug: 'akses-tim',
      name: 'Akses tim',
      title: 'Hak Akses Staf dan Tim Villa',
      heading: 'Atur akses tim di setiap properti.',
      description:
        'Undang staf, buat peran sesuai tugas, dan tentukan properti yang boleh dikelola setiap anggota tim dalam satu workspace.',
      alt: 'Villa dua lantai di tepi kolam renang pribadi',
      steps: [
        [
          'Undang staf dengan email',
          'Undang anggota ke workspace bisnis Anda. Staf yang sudah memiliki akun KoriStay dapat menerima undangan dan berpindah workspace dengan akun yang sama.',
        ],
        [
          'Tentukan tugas setiap peran',
          'Buat peran sesuai kebutuhan. Misalnya, beri resepsionis izin mencatat kedatangan tamu dan batasi tim housekeeping pada informasi unit yang diperlukan.',
        ],
        [
          'Batasi akses menurut lokasi',
          'Tugaskan staf ke properti tertentu. Misalnya, staf di Sleman hanya melihat reservasi di lokasi itu, sementara owner bisa memantau semua properti dalam bisnisnya.',
        ],
      ],
    },
    en: {
      slug: 'team-access',
      name: 'Team access',
      title: 'Villa staff roles and property access',
      heading: 'Set team access for each property.',
      description:
        'Invite staff, create roles and choose which properties each team member can manage within a workspace.',
      alt: 'Two-storey villa beside a private pool',
      steps: [
        [
          'Invite staff by email',
          'Invite people to your business workspace. Existing KoriStay users can accept invitations and switch workspaces with the same account.',
        ],
        [
          'Define each role',
          'Create roles that reflect day-to-day duties. Let receptionists check guests in while limiting housekeeping staff to the unit information they need.',
        ],
        [
          'Limit access by location',
          'Assign each employee to specific properties. Staff in Sleman can see only reservations at their assigned location while the owner oversees the entire business.',
        ],
      ],
    },
  },
] as const

export function featurePath(lang: 'id' | 'en', feature?: (typeof features)[number]) {
  const base = lang === 'id' ? '/fitur' : '/en/features'
  return feature ? base + '/' + feature[lang].slug : base
}

export const featureRoutes = (['id', 'en'] as const).flatMap((lang) => [
  featurePath(lang),
  ...features.map((feature) => featurePath(lang, feature)),
])
