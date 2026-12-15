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

## Hasil iterasi pertama

15 Desember 2026 · Belum di-commit

- `app/composables/useConsole.ts` menyimpan akun, workspace aktif, akses, tampilan dan pembungkus `api()`. Slug dikunci saat permintaan dibuat. Respons 401 mengembalikan pengguna ke layar masuk.
- `app/layouts/dashboard.vue` berisi sidebar, pemilih workspace, menu sesuai izin, identitas akun, Keluar dan navbar. Di ponsel sidebar menjadi panel geser yang bisa ditutup dengan Escape.
- `AuthScreen.vue` memuat layar masuk lama tanpa perubahan alur. `InvitationForm.vue` dipakai di gerbang akun tanpa workspace dan di menu pemilih workspace.
- `WorkspaceSummary.vue` menampilkan `meta.total` tiap modul yang diizinkan, pintasan yang benar-benar bisa dibuka dan lima aktivitas terakhir. Tidak ada angka pendapatan, okupansi atau check-in.
- `WorkspacePanel.vue` masih memuat daftar dan formulir tiap modul. Komponen ini dan Ringkasan dipasang ulang setiap workspace berganti.
- Workspace dan tampilan disimpan di query `?workspace=<slug>&view=<modul>`. Slug yang bukan milik akun diabaikan, kecuali untuk super admin.
- Perantara Nitro menerima `per_page` bernilai 1, 5 atau 20.
- Tes di `tests/console-dashboard.spec.ts`: izin menu, respons terlambat A ke B, muat ulang, 403, gagal jaringan, sesi kedaluwarsa, menu ponsel dengan keyboard.

## Modul Properti

15 Desember 2026 · Belum di-commit

- `PropertiesModule.vue` menggantikan bagian properti di `WorkspacePanel.vue`: tabel Nuxt UI, pencarian dan filter status serta tipe lewat API, paginasi, form di panel samping dengan validasi Zod, dan arsip dengan konfirmasi.
- Tombol Tambah hanya muncul dengan `properties.create` dan cakupan `all`. Ubah dan Arsipkan mengikuti `properties.update` dan `properties.delete`. Laravel tetap yang memutuskan.
- Perantara Nitro meneruskan `search`, `status` dan `type` untuk `erp/properties` setelah divalidasi, menerima `DELETE erp/properties/{ulid}` dengan pemeriksaan origin, dan untuk 422 meneruskan nama field yang ditolak tanpa pesan Laravel.
- Di layar sempit tabel hanya menampilkan nama, status dan aksi. Lokasi pindah ke bawah nama.
- Pola ini menjadi acuan modul berikutnya: satu komponen per modul, dipasang ulang saat workspace berganti, memakai `api()` dengan slug terkunci.

## Modul Reservasi

15 Desember 2026 · Belum di-commit

- `BookingsModule.vue` menggantikan bagian reservasi di `WorkspacePanel.vue`: tabel, filter status dan rentang tanggal check-in, urutan, paginasi, panel detail, konfirmasi untuk tiap perubahan status dan form reservasi manual.
- Aksi mengikuti alur backend. Menunggu: Konfirmasi (`bookings.update`) atau Batalkan (`bookings.cancel`). Dikonfirmasi: Check-in (`bookings.check-in`) atau Batalkan. Check-in: Selesaikan (`bookings.check-in`). Respons 409 memuat ulang daftar.
- Nama unit dan form manual memerlukan `units.view` karena daftar unit berasal dari `GET erp/units`. Tanpa izin itu tabel menampilkan nomor unit dan tombol Reservasi manual disembunyikan, walaupun role memiliki `bookings.create`.
- Total ditampilkan sebagai rupiah. Mata uang workspace belum ada di respons `erp/workspace`.
- Perantara Nitro menerima `status`, `from`, `to` dan `sort` untuk `erp/bookings`, lalu menerjemahkannya ke `filter[...]` Laravel. `POST erp/bookings` kini diizinkan.
- Bentrok tanggal dijaga exclusion constraint PostgreSQL. Uji integrasi memakai SQLite, jadi pesan bentrok 409 di form belum teruji otomatis.

## Modul Staf, Undangan dan Role

15 Desember 2026 · Belum di-commit

- `RolesModule.vue`: tabel role, form dengan izin per kelompok modul dan tombol pilih semua, hapus dengan konfirmasi. Staf tanpa akses penuh hanya bisa mencentang izin yang ia miliki. Nama dilindungi atau ganda menandai field nama. Hapus role yang ditugaskan atau pernah dipakai undangan menampilkan alasan 409.
- `StaffModule.vue`: tabel staf aktif dengan role dan cakupan properti, dialog Atur role (`PUT staff/{member}/roles`) dan Atur akses properti (`PUT staff/{member}/properties`). Pilihan Semua properti hanya aktif bagi pengelola dengan cakupan `all`. Belum ada aksi mengeluarkan staf karena API belum menyediakannya, walaupun izin `staff.remove` ada di katalog.
- `InvitationsModule.vue`: tabel undangan terbuka, form undang staf, kirim ulang dan cabut dengan konfirmasi.
- `useWorkspaceList.ts` dan `ListCard.vue` dipakai ketiga modul untuk daftar berhalaman, pemuatan pilihan form dan kerangka tabel. Modul Properti dan Reservasi belum dipindahkan ke pola ini.
- Perantara Nitro kini menerima `DELETE erp/roles/{ulid}`, `DELETE erp/staff/invitations/{ulid}` dan `POST erp/staff/invitations/{ulid}/resend`.
- Label izin dalam bahasa Indonesia ada di `RolesModule.vue`. Izin baru di `PermissionCatalog` tetap tampil dengan nama aslinya sampai labelnya ditambahkan.

## Modul Unit, Aktivitas dan Tenant

15 Desember 2026 · Belum di-commit

- `UnitsModule.vue`: tabel unit dengan properti, harga dasar, kapasitas dan status terbit, filter per properti, dan dialog Kaitkan ke properti untuk owner dan super admin. API belum menyediakan tambah, ubah atau hapus unit.
- `ActivityModule.vue`: dipakai untuk workspace (`erp/activity-logs`) dan platform (`admin/activity-logs`). Filter jenis aktivitas dan rentang tanggal, panel detail dengan tabel sebelum dan sesudah. Label aktivitas ada di `app/utils/events.ts` dan dipakai juga oleh Ringkasan.
- `TenantsModule.vue`, khusus platform: cari, filter status, arsip, buat tenant dan undang owner, ubah profil, undang, kirim ulang dan cabut undangan owner, tangguhkan, aktifkan kembali, arsipkan, pulihkan dan buka workspace. Transfer ownership belum ada di console.
- `WorkspacePanel.vue` dihapus. Setiap menu kini punya komponen sendiri yang dipilih di `pages/index.vue`.
- Perantara Nitro menerima route admin tenant di atas dan memvalidasi filter untuk `erp/units`, `admin/tenants` dan kedua daftar aktivitas. Parameter yang tidak dikenal dibuang, nilai yang salah ditolak dengan 400.
- `tests/laravel.sh` membuat akun `admin@koristay.test` di database uji sementara supaya alur super admin teruji di Laravel.
- Perbaikan: memuat ulang halaman di menu platform kini mempertahankan tampilan yang diminta.

## CRUD unit

15 Desember 2026 · Belum di-commit

- Backend: `App\Actions\Unit\ManageUnit` melayani `POST /api/erp/units`, `PATCH /api/erp/units/{unit}` dan `DELETE /api/erp/units/{unit}` dengan izin `units.create`, `units.update` dan `units.delete`. Staf `selected` wajib memilih properti dalam penugasannya saat membuat unit. Unit dengan booking tidak dapat dihapus. Event audit `unit.created`, `unit.updated` dan `unit.deleted`. Tes di `tests/Feature/UnitManagementTest.php`.
- Console: `UnitsModule.vue` mendapat form tambah dan ubah (nama, slug, properti, harga dasar, kapasitas, fasilitas, deskripsi, status terbit), hapus dengan konfirmasi, dan menu aksi per baris. Properti unit yang sudah ada tetap diatur lewat Kaitkan ke properti.
- Perantara Nitro menerima `POST erp/units`, `PATCH erp/units/{id}` dan `DELETE erp/units/{id}`.

Belum dikerjakan: transfer ownership, mengeluarkan staf (menunggu API), endpoint agregasi untuk Ringkasan, filter aktivitas per pelaku dan properti, serta pemindahan modul Properti dan Reservasi ke `useWorkspaceList`.
