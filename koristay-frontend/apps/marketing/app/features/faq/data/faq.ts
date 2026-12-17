import { plans, paidMonths, rupiah, pricingPaths, trialDays } from '~/features/pricing/data/pricing'
import { guidePaths } from '~/features/guide/data/guide'
import { featurePath } from '~/features/product-features/data/features'
import { templatePaths } from '~/features/templates/data/templateCatalog'

export function faqGroups(lang: 'id' | 'en') {
  const en = lang === 'en'
  const starter = plans[0]!
  const monthly = rupiah(starter.monthly)
  const annual = rupiah(starter.monthly * paidMonths)
  return [
    {
      id: en ? 'start' : 'mulai',
      title: en ? 'Getting started' : 'Mulai menggunakan KoriStay',
      href: guidePaths[lang],
      link: en ? 'Read the owner guide' : 'Baca panduan pemilik',
      items: [
        {
          home: true,
          question: en
            ? 'How do I get started with KoriStay?'
            : 'Bagaimana cara mulai menggunakan KoriStay?',
          answer: en
            ? 'Access is by invitation. If you do not have an account, register with the email address that received the invitation and verify it. Sign in and open the invitation link to join.'
            : 'Saat ini akses tersedia melalui undangan. Jika belum punya akun, daftar dengan alamat email yang menerima undangan, lalu verifikasi email Anda. Setelah masuk, buka tautan undangan untuk bergabung.',
        },
        {
          question: en ? 'Can I create a workspace myself?' : 'Bisakah saya membuat workspace sendiri?',
          answer: en
            ? 'The KoriStay team currently creates the workspace and invites its owner. Once you accept, you can add properties and invite your staff.'
            : 'Saat ini tim KoriStay membuat workspace dan mengundang pemilik bisnis. Setelah menerima undangan, pemilik dapat menambahkan properti dan mengundang staf.',
        },
        {
          home: true,
          question: en
            ? 'Can I manage multiple villas with one account?'
            : 'Bisakah satu akun mengelola beberapa villa?',
          answer: en
            ? 'Yes. Manage multiple properties in one business within your plan limits. If you join another business, switch workspaces with the same account.'
            : 'Bisa. Anda dapat mengelola beberapa properti dalam satu bisnis sesuai batas paket. Jika Anda bergabung dengan bisnis lain, cukup pindah workspace dengan akun yang sama.',
        },
      ],
    },
    {
      id: en ? 'team' : 'tim',
      title: en ? 'Properties and staff' : 'Properti dan staf',
      href: featurePath(lang),
      link: en ? 'Explore features' : 'Jelajahi fitur',
      items: [
        {
          home: true,
          question: en
            ? 'What is the difference between a property and a unit?'
            : 'Apa bedanya properti dan unit?',
          answer: en
            ? 'A property is a location you manage. A unit is a space that guests can book separately. Three independently bookable villas in one complex count as one property and three units.'
            : 'Properti adalah lokasi yang Anda kelola. Unit adalah tempat menginap yang bisa dipesan secara terpisah. Misalnya, satu kompleks dengan tiga villa yang disewakan masing-masing dihitung sebagai satu properti dan tiga unit.',
        },
        {
          home: true,
          question: en ? 'Can staff see all properties?' : 'Apakah staf bisa melihat semua properti?',
          answer: en
            ? 'The owner sets each person’s role and property access. For example, a housekeeper assigned only to Villa Taman cannot see Villa Teluk’s data.'
            : 'Pemilik menentukan peran dan akses setiap staf. Misalnya, staf housekeeping yang hanya ditugaskan di Villa Taman tidak bisa melihat data Villa Teluk.',
        },
        {
          question: en ? 'How do I invite a new team member?' : 'Bagaimana cara mengundang staf baru?',
          answer: en
            ? 'Choose a role that matches their duties. Open Invitations, select Invite staff and enter their email. Assign the properties they need to access.'
            : 'Siapkan peran sesuai tugas staf. Buka menu Undangan, pilih Undang staf, lalu masukkan email dan tentukan perannya. Atur akses properti sesuai lokasi kerjanya.',
        },
      ],
    },
    {
      id: 'website',
      title: en ? 'Website and bookings' : 'Website dan reservasi',
      href: templatePaths[lang],
      link: en ? 'Compare templates' : 'Bandingkan template',
      items: [
        {
          question: en
            ? 'Can guests browse the website in English?'
            : 'Apakah website villa tersedia dalam bahasa Inggris?',
          answer: en
            ? 'Yes. Guests can switch between Indonesian and English on the villa website. You can try both languages in each template demo.'
            : 'Ya. Tamu bisa beralih antara bahasa Indonesia dan Inggris di website villa. Anda dapat mencoba kedua bahasa di setiap demo template.',
        },
        {
          question: en
            ? 'Can I make a reservation on a demo site?'
            : 'Bisakah saya memesan villa lewat situs demo?',
          answer: en
            ? 'No. Demo sites use sample villas and units to show the guest experience. They do not accept real bookings.'
            : 'Tidak. Situs demo menampilkan contoh villa dan unit untuk memperlihatkan alur dari sisi tamu. Pemesanan di situs demo dinonaktifkan.',
        },
        {
          question: en ? 'How do I check in a guest?' : 'Bagaimana mencatat check-in tamu?',
          answer: en
            ? 'Open Reservations and match the guest, dates and unit to the booking. When the guest arrives, a team member with check-in permission can select Check-in on a confirmed reservation.'
            : 'Buka Reservasi dan cocokkan nama tamu, tanggal, serta unit. Saat tamu tiba, staf dengan izin check-in dapat memilih Check-in pada reservasi yang sudah dikonfirmasi.',
        },
      ],
    },
    {
      id: en ? 'pricing' : 'harga',
      title: en ? 'Pricing and fees' : 'Harga dan biaya',
      href: pricingPaths[lang],
      link: en ? 'Compare plans' : 'Bandingkan paket',
      items: [
        {
          home: true,
          question: en
            ? 'Is there a commission on direct bookings?'
            : 'Apakah ada komisi untuk pemesanan langsung?',
          answer: en
            ? 'KoriStay charges no commission on bookings made directly through your villa website. The payment provider may charge a transaction fee for online payments.'
            : 'KoriStay tidak mengambil komisi untuk pesanan tamu yang datang langsung melalui website villa. Jika tamu membayar secara online, penyedia pembayaran dapat mengenakan biaya transaksi kepada villa.',
        },
        {
          home: true,
          question: en
            ? 'How much does a subscription cost?'
            : 'Bagaimana cara menghitung biaya langganan?',
          answer: en
            ? `Each plan has a flat rate within its property, unit and staff limits. In the current preview, Starter costs ${monthly} per month or ${annual} per year. Prices may change before launch.`
            : `Harga tetap selama jumlah properti, unit, dan staf masih dalam batas paket. Dalam pratinjau saat ini, Starter seharga ${monthly} per bulan atau ${annual} per tahun. Harga bisa berubah sebelum peluncuran.`,
        },
        {
          question: en
            ? 'Can I try KoriStay before subscribing?'
            : 'Bisakah mencoba KoriStay sebelum berlangganan?',
          answer: en
            ? `Yes. Every plan starts with ${trialDays} free days, counted from the day the owner accepts the invitation. If you do not continue, your villa website stops taking new bookings. Your data stays, and bookings you already have can still be managed.`
            : `Bisa. Setiap paket dimulai dengan ${trialDays} hari gratis sejak pemilik menerima undangan. Jika tidak dilanjutkan, website villa berhenti menerima pemesanan baru. Data Anda tetap tersimpan dan reservasi yang sudah ada tetap bisa dikelola.`,
        },
        {
          question: en
            ? 'How much would I save with an annual plan?'
            : 'Berapa penghematan paket tahunan?',
          answer: en
            ? `The proposed annual price covers 12 months for the cost of ${paidMonths} monthly payments. For Starter, that saves ${rupiah(starter.monthly * (12 - paidMonths))} a year.`
            : `Dalam pratinjau paket tahunan, Anda mendapat 12 bulan dengan biaya setara ${paidMonths} bulan. Untuk Starter, selisihnya ${rupiah(starter.monthly * (12 - paidMonths))} per tahun.`,
        },
      ],
    },
  ]
}
