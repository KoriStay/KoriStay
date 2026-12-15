# Lanjutan Dashboard ERP KoriStay

15 Desember 2026 · Serah terima untuk Claude Code

## Mulai dari sini

Pengguna ingin melanjutkan Dashboard ERP setelah audit marketing. Fokus di `koristay-frontend/apps/console`. Belum ada perubahan kode dashboard pada tahap marketing. Urutan di bawah adalah rekomendasi untuk iterasi pertama. Desain rinci dan metrik bisnis masih terbuka.

Baca `AGENTS.md` root, [panduan frontend](../../koristay-frontend/AGENTS.md), [status arsitektur](architecture.md), [desain](design-system.md), [keamanan](security.md) dan [kontrak API](../api-conventions.md). Cek `git status -sb` dan `git log -5 --oneline`. Gunakan skill `frontend-architecture`, `frontend-tenant-safety`, `nuxt-ui` dan `frontend-performance`. Cocokkan rancangan lama dengan kode dan tes terkini.

## Kondisi awal

- [Console](../../koristay-frontend/apps/console/nuxt.config.ts) memakai Nuxt 4, Nuxt UI 4, Tailwind CSS 4, CSR, `noindex` dan `private, no-store`. URL lokal http://localhost:3102.
- [index.vue](../../koristay-frontend/apps/console/app/pages/index.vue) mengelola sesi, login, pendaftaran, verifikasi email, pemulihan kata sandi, undangan dan logout.
- [WorkspacePanel.vue](../../koristay-frontend/apps/console/app/components/WorkspacePanel.vue) memuat akses workspace, navigasi, daftar dengan paginasi, formulir dan aksi. Super admin bisa berpindah antara administrasi platform dan workspace. Owner dan staf menggunakan akun global dengan hak berbeda per workspace.
- `apps/console/server/api/[...action].ts` adalah perantara Nitro ke Laravel. Token Sanctum tetap di server. Browser memakai cookie sesi HttpOnly. Pertahankan daftar rute yang diizinkan dan validasi origin. Penyimpanan sesi masih dalam memori.
- Marketing sudah memiliki beranda serta Fitur, Cara Kerja, Harga, Template dan FAQ. Lihat [audit marketing](../marketing-audit.md). Jangan menggunakan data ilustrasi di sana sebagai data ERP.

## Iterasi pertama yang disarankan

1. Jalankan console dan petakan alur masuk sampai berpindah workspace. Pertahankan fungsi yang ada. Pisahkan kerangka dashboard dari layar autentikasi. Gunakan navigasi samping di desktop, menu yang bisa ditutup dengan keyboard di ponsel, pemilih workspace, identitas akun dan logout. Gunakan bahasa Indonesia dan token desain bersama.
2. Pisahkan pengelolaan konteks workspace, hak akses dan pemuatan data dari tampilan secara bertahap. Pertahankan menu platform Tenant dan Aktivitas. Di workspace, tampilkan Properti, Unit, Reservasi, Staf, Undangan, Role dan Aktivitas sesuai izin. Jangan hardcode daftar subrole karena owner dapat membuat role kustom.
3. Buat halaman Ringkasan pertama dengan nama workspace dan pintasan yang benar-benar dapat dibuka. Untuk angka, gunakan hanya data yang sudah disediakan API dan diizinkan, misalnya `meta.total` dari daftar properti. Jangan mengarang pendapatan, okupansi, atau jumlah check-in hari ini dari satu halaman daftar. Belum ada endpoint agregasi dashboard di perantara Nitro. Jika dibutuhkan, dokumentasikan kontrak yang diusulkan terlebih dahulu.
4. Pertahankan alur buat tenant dan undang owner, penugasan staf, pengaitan unit, aksi reservasi serta log. Utamakan kerangka dan Ringkasan sebelum merombak formulir tiap modul. Marketplace, penagihan, editor template dan migrasi database di luar iterasi ini.

## Kriteria selesai

- Saat workspace berubah, bersihkan daftar, izin, formulir, pilihan properti, pesan dan data Ringkasan. Abaikan respons lama termasuk yang tiba setelah berpindah workspace atau logout. Periksa mekanisme `generation` di panel saat ini. Jangan menampilkan sekilas data workspace sebelumnya.
- `GET /api/erp/workspace` menggunakan `X-Tenant` berisi slug. Laravel tetap memeriksa membership, izin dan cakupan properti. ID publik Phase 1 memakai ULID. Unit dan reservasi lama masih memakai ID numerik.
- Uji super admin platform, owner, staf dengan properti terbatas, akun tanpa akses, sesi kedaluwarsa, kondisi memuat, kosong, 403 dan gagal jaringan. Uji perpindahan cepat A → B saat respons A terlambat. Cek keyboard serta lebar 390 dan 1440 piksel.
- Tambahkan regresi Playwright. Dari `koristay-frontend` gunakan Node 26 dan jalankan `npm run typecheck -w @koristay/console`, `npm run lint -w @koristay/console`, `npm run build:console` dan `npm test`. Jika belum ada hasil build ketiga aplikasi, gunakan `npm run build` sebelum tes. Jalankan `npm run test:laravel` untuk integrasi dengan SQLite sementara sesuai [README](../../koristay-frontend/README.md). Laporkan tes dan kendala yang nyata.
- Izin commit dan push pada tahap sebelumnya hanya mencakup pekerjaan marketing dan catatan serah terima. Tunggu instruksi baru untuk commit, push atau deploy dashboard.
