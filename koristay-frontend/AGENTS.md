# Frontend KoriStay

Ikuti [panduan root](../AGENTS.md) dan [panduan lokal](README.md). Gunakan Node 26, npm workspaces dan lockfile di direktori ini.

- `apps/marketing` memakai prerender. Jaga HTML publik tetap lengkap tanpa JavaScript. Periksa tautan dan konten harga terhadap keputusan produk.
- `apps/sites` memakai SSR berdasarkan host. Gunakan profil yang dipilih server dan daftar template di `layers/shared/templates.ts`. Uji minimal dua host, dua bahasa, domain asing, canonical, redirect, sitemap dan halaman unit. Data contoh hanya pada host demo. Jangan gunakan identitas tenant dari pengunjung.
- `apps/console` memakai CSR dan noindex. Rahasiakan token di server Nitro. Pertahankan pemeriksaan origin dan sesi pada mutasi. Kosongkan data terikat workspace ketika konteks berubah.
- Kode bisnis berada di `apps/<aplikasi>/app/features/<fitur>` dengan komponen, composable, API dan interface milik fitur. Halaman menyusun fitur; gunakan import eksplisit untuk direktori fitur. `app/components/ui/atoms` dan `molecules` hanya berisi UI reusable tanpa akses API. Kerangka console berada di `app/components/shell`.
- Pinia hanya dipasang pada console untuk akun dan konteks workspace. Formulir, dialog, filter dan data resource tetap lokal pada fitur. Jangan persist token, izin atau data tenant di browser. Saat workspace berganti, buang state dan batalkan request lama.
- Gunakan `interface` untuk kontrak objek API dan input; `type` untuk union dan tipe turunan. Pertahankan ID numerik unit/booking dan ULID resource Phase 1.
- `layers/shared` dipakai bersama. Perubahan di sana perlu diperiksa pada ketiga aplikasi. Gunakan [panduan desain](../docs/ai/design-system.md).
- Skill proyek di `../.agents/skills`. Baca `frontend-architecture` untuk struktur, `frontend-tenant-safety` untuk data, `seo-standards` untuk SEO, `villa-template` untuk situs tamu, `frontend-performance` untuk performa. Bila tersedia, pakai `nuxt-ui` untuk console dan `nuxtjs-seo` untuk marketing.
- Sebelum commit perubahan tampilan atau alur, jalankan `npm run typecheck`, `npm run lint`, `npm run build` lalu `npm test`. Ikuti [aturan tes](../docs/ai/coding-standards.md#tes). Jangan menjalankannya di folder yang dev server-nya sedang hidup, karena `.nuxt` ditulis ulang. Untuk satu aplikasi, gunakan misalnya `npm run build:marketing` dan `npm run typecheck -w @koristay/marketing`. Playwright membutuhkan hasil build ketiga aplikasi. Uji kontrak nyata dengan `npm run test:laravel`. Lihat syaratnya di README.md.
