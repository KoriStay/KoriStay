# Arsitektur dan status

[Panduan utama](../../AGENTS.md) · Diperbarui 16 Desember 2026

KoriStay adalah SaaS multi-tenant untuk bisnis villa di seluruh Indonesia. Satu **tenant** adalah satu bisnis, di antarmuka disebut **workspace**. Satu akun dapat menjadi owner di satu workspace dan staf di workspace lain. Satu tenant mengelola satu atau banyak properti.

## Monorepo

| Folder | Isi | Alat |
|---|---|---|
| `koristay-backend/` | API Laravel 13, PHP 8.4, PostgreSQL | Composer, Pest, Pint |
| `koristay-frontend/` | Tiga aplikasi Nuxt 4 dan satu layer bersama | npm workspaces, Node 26, Playwright |
| `docs/` | Rancangan Phase 1 dan kontrak API | |
| `docs/ai/` | Panduan agen | |
| `.agents/skills/` | Skill frontend dan tautan lokal opsional | |

Backend dan frontend berdiri sendiri tanpa alat monorepo. Backend adalah modular monolith: logika bisnis di `app/Actions/<Modul>` dengan Laravel Actions, autentikasi token Sanctum, role per tenant dengan Spatie Permission mode teams.

| Aplikasi frontend | Rendering | Port lokal | Tujuan |
|---|---|---|---|
| `apps/marketing` | Prerender | 3100 | Landing page KoriStay |
| `apps/sites` | SSR per host | 3101 | Website tiap villa |
| `apps/console` | CSR, noindex | 3102 | ERP dan administrasi platform |

Frontend memakai feature-based architecture. Console memuat workspace dan ringkasan setelah login. Modul properti, unit, kalender, reservasi, tamu, tim, pengaturan, platform dan aktivitas dimuat saat dibuka. Atomic Design dipakai pada UI reusable; komponen bisnis tetap dimiliki fitur. Pinia hanya menyimpan akun dan konteks workspace. API dan input memakai interface per domain; data daftar dan formulir tetap lokal. Marketing mengelompokkan fitur produk, panduan, harga, template dan FAQ. Sites memisahkan rendering situs, metadata dan booking; kontrak publik dipakai bersama Nitro dan frontend.

## Dokumen acuan

| Topik | Dokumen |
|---|---|
| Batas Phase 1 dan modul | [architecture.md](../architecture.md) |
| Tabel, kolom, constraint | [database-design.md](../database-design.md) |
| Pemilihan workspace dan isolasi | [multi-tenancy.md](../multi-tenancy.md) |
| Super admin, owner, role, cakupan properti | [roles-and-permissions.md](../roles-and-permissions.md) |
| Pembuatan tenant dan undangan | [onboarding-flow.md](../onboarding-flow.md) |
| Endpoint dan format respons | [api-conventions.md](../api-conventions.md) |
| Rancangan website villa (Phase 3) | [website-villa.md](../website-villa.md) |
| Stack, domain dan SEO frontend | [frontend-stack.md](../frontend-stack.md) |
| Menjalankan frontend | [README frontend](../../koristay-frontend/README.md) |

## Status

### Sudah berjalan di backend

Di-commit di `main` dan lulus CI pada SQLite dan PostgreSQL.

- Skema Phase 1 dengan Hybrid ID, ditulis langsung di migration `create_*` tanpa migration transisi.
- Autentikasi: login, pendaftaran lewat undangan, verifikasi email, pemulihan password, logout per perangkat.
- Multi-workspace lewat header `X-Tenant` dan pemeriksaan membership setiap request.
- Administrasi platform: pembuatan tenant, undangan owner, status, arsip, transfer ownership. Super admin pertama dibuat dengan `php artisan koristay:create-super-admin`.
- Role kustom per tenant, katalog 28 permission, undangan staf.
- Properti, penugasan staf ke properti, pembatasan unit dan booking per properti.
- Activity log append-only dengan pembatasan baca per tenant dan properti.
- Unit dan booking dari tahap sebelum Phase 1. Endpoint ini masih memakai ID numerik.
- Profil bisnis tersedia di Pengaturan workspace pada console melalui GET dan PATCH `erp/settings`.
- Email ke owner dan tamu untuk booking dari website villa. Lihat [kontrak API](../api-conventions.md#email-booking).

### Fondasi frontend di main (906e8c3)

- Fondasi tiga aplikasi Nuxt, layer bersama, uji Playwright dan uji integrasi dengan Laravel.
- Landing page: hero, navbar, fitur, cara kerja, galeri template, harga, FAQ, CTA dan footer.
- Situs villa SSR per host dengan 15 template dan dua bahasa. Beranda memakai renderer 10 jenis bagian dari [kontrak website](../../contracts/website/sections.json). Lihat [cara memperbarui tipe](../../koristay-frontend/README.md#bagian-website-villa-3a1).
- Console: login, undangan, pemulihan password, pemilih workspace, Ringkasan sesuai izin, tenant, tim, properti, unit, kalender, detail dan perubahan reservasi, daftar tamu, pengaturan workspace dan log aktivitas.

### Editor website di console

Modul [editor 3A.2](../../koristay-frontend/README.md#editor-website-3a2) terhubung ke draf dan versi Laravel lewat Nitro. Editor menyimpan perubahan per workspace dan berbagi pustaka foto dengan unit. [Susunan dan halaman tambahan](../../koristay-frontend/README.md#susunan-dan-halaman-website-3b) mengikuti batas paket. Situs tamu membaca versi terbit Laravel. Sebelum terbit pertama, situs memakai nama dari slug dan template Rimba. Lihat [konfigurasi iframe](../../koristay-frontend/README.md#situs-terbit-dan-pratinjau-3a3).

### Halaman marketing

Beranda, katalog fitur, panduan Cara Kerja, Harga, Template dan FAQ memakai layout, navbar, dan footer bersama. Katalog `/fitur` dan `/en/features` masing-masing memiliki halaman detail reservasi, website villa, dan akses tim. Nuxt melakukan prerender berdasarkan daftar di `koristay-frontend/apps/marketing/app/features/product-features/data/features.ts`. Panduan pemilik di `/cara-kerja` dan `/en/how-it-works` juga melalui prerender. Halaman Harga di `/harga` dan `/en/pricing` memakai data paket yang sama dengan kartu harga di beranda dari `koristay-frontend/apps/marketing/app/features/pricing/data/pricing.ts`. Katalog `/template` dan `/en/templates` menampilkan pratinjau desktop dan ponsel dari `layers/shared/templates.ts` dengan tautan ke demo sesuai bahasa. FAQ di `/faq` dan `/en/faq` menggunakan data yang sama dengan ringkasan beranda dari `koristay-frontend/apps/marketing/app/features/faq/data/faq.ts`. Semua jawaban dan skema FAQPage tersedia dalam HTML awal. Pencarian berjalan di browser. Kelima bagian memakai `MarketingPageTools` untuk metadata, hreflang dan breadcrumb. Nuxt SEO menghasilkan canonical.

Lihat [audit marketing](../marketing-audit.md) untuk hasil pengujian dan hal yang perlu diverifikasi sebelum rilis.

### Masih demo atau sementara

- Data pratinjau di landing page adalah ilustrasi lokal.
- Nitro membaca host aktif dari Laravel lewat `GET /api/public/sites/resolve`. Cache pemetaan GET/HEAD maksimal 60 detik per host. `NUXT_SITE_HOSTS` hanya digunakan untuk demo. Domain sendiri membuka situs setelah DNS dan sertifikatnya benar (3C.3). Alurnya sudah diuji dengan jawaban tiruan, tetapi belum dengan server, proxy dan sertifikat sungguhan. Halaman domain di console belum ada.
- Backend kalender OTA (4A) membaca dan membagikan iCal per unit. Sudah dicoba dengan kalender publik, tetapi belum dengan akun Airbnb atau Booking.com sungguhan. Halamannya di console belum ada.
- Backend housekeeping dan laporan kerusakan (Phase 5), laporan bulanan, permintaan perubahan, fasilitas, tagihan tambahan dan deposit sudah ada. Halamannya di console belum ada.
- Harga paket di beranda dan halaman Harga masih berlabel pratinjau. Laravel sudah menegakkan kuota dan masa berlakunya, tetapi pembayaran langganan dicatat super admin secara manual.
- Ikon kontak di footer belum bertautan. Logo metode pembayaran hanya tampilan.
- Sesi console disimpan terenkripsi di disk server Nitro (`NUXT_SESSION_DIR`). Beberapa replika memerlukan penyimpanan bersama.

### Belum dibuat

[Tabel dan model](../database-design.md#tabel-yang-fiturnya-belum-dibuat) untuk pembayaran online, langganan, channel manager, marketplace, tamu, pesan dan ulasan sudah ada. Fiturnya belum.

- Pemilihan template dan penyuntingan konten situs dari ERP.
- Tipe unit dan alokasi kamar.
- Pembayaran, langganan SaaS dan penagihan. Payment gateway belum dipilih.
- Pendaftaran workspace mandiri. Saat ini hanya super admin yang membuat tenant.
- Marketplace lintas tenant. Di luar ruang lingkup saat ini.
- CI untuk frontend.

## Titik lanjut

[Dashboard ERP](dashboard-erp.md) mencakup Ringkasan, modul operasional dan administrasi platform. [Integrasi console](../erp-frontend-contract.md) mencakup CRUD unit, pencarian server, pengeluaran staf dan ringkasan operasional. Cek `git status -sb` dan `git log -5 --oneline` sebelum mengubah kode.
