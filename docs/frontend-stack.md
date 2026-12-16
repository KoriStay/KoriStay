# Arsitektur frontend KoriStay

Fondasi untuk landing page SaaS, website villa, dan ERP. Marketplace berada di luar lingkup tahap ini. Versi acuan saat pemeriksaan adalah [Nuxt 4.7.1](https://github.com/nuxt/nuxt/releases/tag/v4.7.1). Gunakan Node.js 26 yang tersedia di WSL, TypeScript strict, npm dan lockfile.

## Satu basis kode untuk semua villa

Simpan frontend di `koristay-frontend/`, terpisah dari Laravel. Struktur memakai npm workspaces dan [Nuxt Layers](https://nuxt.com/docs/4.x/getting-started/layers) untuk komponen dasar, tipe respons API, dan pengaturan yang memang sama. Setiap aplikasi memiliki konfigurasi rendering dan rilis sendiri. Tidak perlu build per villa.

| Aplikasi | Contoh alamat | Rendering | Tujuan |
|---|---|---|---|
| `apps/marketing` | `koristay.com` | Prerender saat build | Halaman produk, fitur, harga, FAQ, kontak dan artikel untuk calon pelanggan SaaS |
| `apps/sites` | `rumahsawah.koristay.com` dan domain villa terverifikasi | SSR melalui Nitro | Beranda villa, unit, fasilitas dan lokasi yang dapat diindeks |
| `apps/console` | `app.koristay.com` | CSR dengan `ssr: false` | Login, undangan, pemilih workspace, ERP dan administrasi platform |
| `layers/shared` | Dipakai saat build | Mengikuti aplikasi | Tipe API, elemen aksesibel, token desain dan utilitas bersama |

[Prerender](https://nuxt.com/docs/4.x/getting-started/prerendering) menghasilkan HTML siap baca di CDN. Perubahan harga paket atau artikel memerlukan build ulang halaman terkait. Gunakan [SSR](https://nuxt.com/docs/4.x/guide/concepts/rendering) di situs villa agar konten terbitan terbaru dapat dibaca tanpa menjalankan JavaScript. Pemilihan tanggal dan jumlah tamu berjalan interaktif setelah halaman dimuat. Laravel tetap menentukan ketersediaan dan harga transaksi.

Tiga target berarti tiga proses rilis. Pemisahan ini mencegah HTML statis `/` milik KoriStay menggantikan beranda `/` villa.

## Package dan alat bantu

| Lingkup | Pilihan | Peran |
|---|---|---|
| Dasar | `nuxt`, `vue`, `vue-router`, `typescript`, `vue-tsc` | Routing, rendering, pemeriksaan tipe |
| Tampilan | `tailwindcss` v4, `@tailwindcss/vite` untuk aplikasi tanpa Nuxt UI | Desain custom mengikuti brand tiap template |
| ERP | `@nuxt/ui` v4, `zod` | Komponen tabel, formulir dan validasi. Pakai integrasi Tailwind bawaan modul di ERP |
| Publik | [`@nuxt/image`](https://image.nuxt.com/usage/nuxt-img), `@nuxt/fonts` | Gambar responsif dan font lokal |
| SEO publik | [`@nuxtjs/seo`](https://nuxt.com/modules/seo), [`@nuxtjs/i18n`](https://i18n.nuxtjs.org/docs/guide/seo) | Sitemap, robots, schema, Open Graph dan bahasa. Aktifkan hanya fitur yang diperlukan |
| Data | `useFetch`, `useAsyncData`, `$fetch` bawaan Nuxt | Pengambilan data SSR dan mutasi. Laravel sebagai sumber data bisnis |
| Pengujian | `@nuxt/eslint`, `vitest`, `@nuxt/test-utils`, `@playwright/test` | Lint, uji komponen, HTML hasil SSR, isolasi domain dan alur pengguna |

Pertimbangkan `@nuxt/content` bila artikel marketing ditulis dalam Markdown. Konten villa berasal dari versi yang diterbitkan lewat ERP. Console memakai Pinia untuk profil akun dan konteks workspace yang dibagi antarfitur. Data resource, formulir dan filter tetap lokal; marketing dan sites tidak memasang Pinia.

- [Nuxt MCP](https://nuxt.com/docs/4.x/guide/ai/mcp) menyediakan dokumentasi framework resmi untuk agen. MCP adalah koneksi dokumentasi.
- [Skill nuxt-ui](https://ui.nuxt.com/docs/getting-started/ai/skills) berasal dari tim Nuxt UI. Gunakan untuk komponen ERP.
- [Skill nuxtjs-seo](https://github.com/harlan-zw/nuxt-seo/blob/main/packages/nuxt-seo/skills/nuxtjs-seo/SKILL.md) berasal dari pengelola modul Nuxt SEO. Modul ini dikelola komunitas, terpisah dari Nuxt core.

## Resolusi domain dan penerbitan

1. Konfigurasikan reverse proxy untuk memisahkan domain marketing dan console dari domain villa. Reservasi host sistem seperti `www`, `app` dan `api`.
2. Nitro mencocokkan hostname tepercaya dengan domain yang aktif dan terverifikasi. Host asing menghasilkan 404 tanpa tenant cadangan. Gunakan pemetaan eksplisit karena slug seperti `rumah-sawah` dapat berbeda dari subdomain `rumahsawah`.
3. Tambahkan kontrak publik Laravel untuk memetakan host ke situs terbitan, domain utama, bahasa, template dan versi konten. API publik saat ini mencakup daftar unit, pembuatan booking, dan pencarian booking. Jangan mengekspos pengaturan internal tenant atau draf. Kirim `X-Tenant` dari hasil resolusi server ke API publik. Jangan meneruskan nilai header bebas dari pengunjung.
4. Pilih template melalui daftar komponen yang terdaftar di aplikasi. Struktur data SEO berasal dari konten terbitan yang sama untuk setiap tema. Gunakan [konfigurasi situs per request](https://nuxtseo.com/docs/site-config/guides/multi-tenancy) untuk URL utama dan identitas situs. Jangan menyimpan tenant aktif dalam variabel global server.
5. Mulai dengan SSR tanpa cache HTML bersama untuk villa. Bila diaktifkan, kunci cache HTML, payload Nuxt, sitemap dan OG harus membedakan hostname, situs, bahasa, path, kueri relevan dan versi publikasi. Publikasi dan perpindahan domain harus membatalkan cache lama. Harga langsung, ketersediaan, draf, data akun dan transaksi memakai `private, no-store`.
6. Untuk ERP, pertahankan Sanctum dan validasi membership Laravel. Usulan integrasi memakai endpoint Nitro satu origin dengan cookie sesi host-only, HttpOnly, Secure dan perlindungan CSRF. Token Laravel tetap di server. Pisahkan state dan kunci data ERP per workspace sesuai [kontrak API](api-conventions.md).

## SEO dan pengujian penerimaan

- Marketing memakai judul dan isi untuk pemilik bisnis villa. Situs villa memakai nama properti, lokasi, fasilitas dan informasi unit untuk calon tamu. Setiap halaman publik memiliki title, description, H1, canonical absolut dan OG yang relevan dalam HTML awal.
- Gunakan bahasa Indonesia di path dasar dan Inggris di `/en/...`. Gunakan `useLocaleHead` dengan domain yang benar untuk `lang`, canonical dan `hreflang` timbal balik. Pastikan satu canonical per halaman. Tandai teks cadangan Indonesia dengan `lang="id"`. Hindari mengindeks versi Inggris yang seluruhnya duplikat.
- Buat sitemap dan robots per domain. Ketika domain kustom aktif, arahkan subdomain lama ke URL padanan dengan 301. Sitemap hanya memuat URL utama yang dapat diindeks. Kembalikan 404 untuk unit yang tidak terbit.
- Gunakan data terstruktur sesuai isi yang terlihat. Marketing memakai Organization. Website villa dapat memakai LodgingBusiness atau VacationRental jika sesuai. [Google membatasi integrasi VacationRental](https://developers.google.com/search/docs/appearance/structured-data/vacation-rental) sehingga markup saja tidak menjamin hasil khusus. Jangan membuat rating fiktif.
- Hasil pencarian bertanggal, checkout, pembayaran, cek booking, pratinjau, autentikasi dan ERP memakai `X-Robots-Tag: noindex` dan dikeluarkan dari sitemap. [Google perlu membaca aturan noindex](https://developers.google.com/search/docs/crawling-indexing/block-indexing). Lindungi halaman privat menggunakan autentikasi dan otorisasi.
- Tetapkan ukuran foto, alt deskriptif dan ukuran responsif. Prioritaskan foto utama yang terlihat saat halaman dibuka. Gunakan lazy loading untuk foto di bawah layar.
- Uji dua domain dengan path yang sama secara paralel dan berurutan A → B → A. Periksa HTML tanpa JavaScript, payload, canonical, OG, JSON-LD, bahasa dan sitemap. Pastikan tidak ada data silang setelah publikasi ulang, pergantian domain atau pergantian tema.
- Verifikasi header halaman privat, respons 404 dan redirect. Ukur LCP, INP dan CLS pada perangkat seluler. Ulangi dengan foto villa nyata.

## Implementasi awal

KoriStay melayani villa di seluruh Indonesia. Logo bersama memakai siluet gerbang putih tanpa latar. Ubud dan Canggu hanya contoh, seperti Sleman dan Raja Ampat. Lokasi situs mengikuti profil domain. Console mendukung WIB, WITA dan WIT untuk tenant dan properti.

Marketing memakai Nuxt SEO. Situs villa menghasilkan metadata, robots dan sitemap per host pada server. Profil domain masih dikonfigurasi manual. Inventaris terbit dan pemesanan situs aktif memakai API Laravel. Console sudah mencakup autentikasi, workspace, manajemen dasar tenant, tim, properti, reservasi dan log aktivitas. Penyuntingan dan publikasi konten situs dari ERP masih direncanakan.

Lihat [panduan lokal](../koristay-frontend/README.md) untuk konfigurasi dan pengujian. Skill proyek tersedia di `.agents/skills/` untuk arsitektur, isolasi tenant, SEO, template villa dan performa.
