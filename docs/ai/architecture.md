# Arsitektur dan status

[Panduan utama](../../AGENTS.md) · Diperbarui 15 Desember 2026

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

## Dokumen acuan

| Topik | Dokumen |
|---|---|
| Batas Phase 1 dan modul | [architecture.md](../architecture.md) |
| Tabel, kolom, constraint | [database-design.md](../database-design.md) |
| Pemilihan workspace dan isolasi | [multi-tenancy.md](../multi-tenancy.md) |
| Super admin, owner, role, cakupan properti | [roles-and-permissions.md](../roles-and-permissions.md) |
| Pembuatan tenant dan undangan | [onboarding-flow.md](../onboarding-flow.md) |
| Endpoint dan format respons | [api-conventions.md](../api-conventions.md) |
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

### Fondasi frontend di main (906e8c3)

- Fondasi tiga aplikasi Nuxt, layer bersama, uji Playwright dan uji integrasi dengan Laravel.
- Landing page: hero, navbar, fitur, cara kerja, galeri template, harga, FAQ, CTA dan footer.
- Situs villa SSR per host dengan tiga template (`pesisir`, `laras`, `rimba`) dan dua bahasa.
- Console: login, undangan, pemulihan password, pemilih workspace, tenant, tim, properti, reservasi dan log aktivitas. Sejak 15 Desember 2026 console memakai kerangka dashboard dan satu komponen per modul. Lihat [Dashboard ERP](dashboard-erp.md).

### Halaman marketing

Beranda, katalog fitur, panduan Cara Kerja, Harga, Template dan FAQ memakai layout, navbar, dan footer bersama. Katalog `/fitur` dan `/en/features` masing-masing memiliki halaman detail reservasi, website villa, dan akses tim. Nuxt melakukan prerender berdasarkan daftar di `koristay-frontend/apps/marketing/shared/features.ts`. Panduan pemilik di `/cara-kerja` dan `/en/how-it-works` juga melalui prerender. Halaman Harga di `/harga` dan `/en/pricing` memakai data paket yang sama dengan kartu harga di beranda dari `koristay-frontend/apps/marketing/shared/pricing.ts`. Katalog `/template` dan `/en/templates` menampilkan pratinjau desktop dan ponsel dari `layers/shared/templates.ts` dengan tautan ke demo sesuai bahasa. FAQ di `/faq` dan `/en/faq` menggunakan data yang sama dengan ringkasan beranda dari `koristay-frontend/apps/marketing/app/data/faq.ts`. Semua jawaban dan skema FAQPage tersedia dalam HTML awal. Pencarian berjalan di browser. Kelima bagian memakai `MarketingPageTools` untuk metadata, hreflang dan breadcrumb. Nuxt SEO menghasilkan canonical.

Lihat [audit marketing](../marketing-audit.md) untuk hasil pengujian dan hal yang perlu diverifikasi sebelum rilis.

### Masih demo atau sementara

- Data pratinjau di landing page adalah ilustrasi lokal.
- Profil domain situs villa dikonfigurasi manual lewat `NUXT_SITE_HOSTS`. Belum ada endpoint Laravel untuk memetakan host ke situs terbitan.
- Harga paket di beranda dan halaman Harga adalah usulan awal. Belum ada penagihan atau penegakan kuota.
- Ikon kontak di footer belum bertautan. Logo metode pembayaran hanya tampilan.
- Sesi console disimpan di memori server Nitro.

### Belum dibuat

- Pemilihan template dan penyuntingan konten situs dari ERP.
- Tipe unit, alokasi kamar, harga musiman, housekeeping dan maintenance.
- Pembayaran, langganan SaaS dan penagihan. Payment gateway belum dipilih.
- Pendaftaran workspace mandiri. Saat ini hanya super admin yang membuat tenant.
- Marketplace lintas tenant. Di luar ruang lingkup saat ini.
- CI untuk frontend.

## Titik lanjut

Pengembangan berikutnya berfokus pada [Dashboard ERP](dashboard-erp.md). Mulai dengan memeriksa console yang ada dan alur perpindahan workspace. Cek `git status -sb` dan `git log -5 --oneline` sebelum mengubah kode.
