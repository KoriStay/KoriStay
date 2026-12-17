# Dashboard ERP KoriStay

Console berada di `koristay-frontend/apps/console`. Antarmuka untuk pemilik, staf dan super admin berbagi kerangka navigasi.

Baca `AGENTS.md` root, [panduan frontend](../../koristay-frontend/AGENTS.md), [status arsitektur](architecture.md), [desain](design-system.md), [keamanan](security.md) dan [kontrak API](../api-conventions.md). Cek `git status -sb` dan `git log -5 --oneline`. Gunakan skill `frontend-architecture`, `frontend-tenant-safety`, `nuxt-ui` dan `frontend-performance`. Cocokkan rancangan lama dengan kode dan tes terkini.

## Implementasi

- [Console](../../koristay-frontend/apps/console/nuxt.config.ts) memakai Nuxt 4, Nuxt UI 4, Tailwind CSS 4, CSR, `noindex` dan `private, no-store`. URL lokal http://localhost:3102.
- [index.vue](../../koristay-frontend/apps/console/app/pages/index.vue) menyusun fitur autentikasi dan workspace. Formulir, undangan dan pemulihan kata sandi berada di `app/features/auth`; profil akun disimpan di store Pinia auth.
- [WorkspaceView.vue](../../koristay-frontend/apps/console/app/features/workspace/components/WorkspaceView.vue) mengatur konteks dan pemilihan fitur. Dashboard, properti, unit, reservasi, tim, tenant dan aktivitas memiliki modul, interface dan akses API sendiri. Super admin bisa berpindah antara platform dan workspace.
- [ConsoleShell.vue](../../koristay-frontend/apps/console/app/components/shell/ConsoleShell.vue) menyediakan navigasi desktop dan ponsel, pemilih workspace, identitas akun, undangan dan logout.
- Store Pinia workspace menyimpan slug aktif dan akses efektif. View memakai `workspaceStore.revision` sebagai key. Setiap pilihan workspace menaikkan revisi, termasuk ketika kembali ke slug sebelumnya. Permintaan baca memakai slug tetap dan dibatalkan ketika fitur ditutup. Respons lama diabaikan. Data daftar dan formulir tidak disimpan global.
- `apps/console/server/api/[...action].ts` adalah perantara Nitro ke Laravel. Token Sanctum tetap di server. Browser memakai cookie sesi HttpOnly. Pertahankan daftar rute yang diizinkan dan validasi origin. Sesi disimpan terenkripsi di disk lewat `server/utils/sessions.ts` dan berakhir bersama token Laravel.
- Marketing sudah memiliki beranda serta Fitur, Cara Kerja, Harga, Template dan FAQ. Lihat [audit marketing](../marketing-audit.md). Jangan menggunakan data ilustrasi di sana sebagai data ERP.

## Pemuatan modul dan sesi

Saat refresh, console memulihkan sesi sebelum merender login atau workspace. Console mengingat pilihan workspace dan menu per tab dan memeriksa kembali izin sebelum menampilkan menu tersebut.

Build console menonaktifkan prefetch otomatis agar browser tidak mengunduh workspace saat halaman masuk sedang diam. Halaman masuk memuat `WorkspaceView` setelah identitas dan akses akun tersedia. Ringkasan ikut dimuat bersama kerangka workspace. Modul lain diimpor dinamis melalui `lazyModule` saat dibuka. Tombol cepat menunggu modul tujuan siap. Pindah menu atau workspace membatalkan pembukaan formulir yang tertunda.

Saat pengguna keluar, console menghapus state akun dan workspace segera. Bila permintaan terputus, layar menampilkan tindakan coba lagi. Tab lain pada origin yang sama mengikuti perubahan melalui event `storage`. Saat koneksi pulih atau halaman dimuat ulang, selesaikan logout sebelum meminta profil. Lihat [kontrak sesi](../erp-frontend-contract.md#sesi-console).

## Reservasi dan tamu

Detail reservasi tersedia dari daftar dan kalender. Staf dengan izin `bookings.update` dapat mengganti unit, tanggal, jumlah tamu, dan catatan internal. Daftar unit mengikuti izin baca inventaris. Tanggal check-in terkunci setelah tamu check-in. Reservasi yang berakhir masih dapat diberi catatan. Laravel menghitung ulang harga jika tanggal atau unit berubah.

Daftar Tamu menampilkan kontak dan riwayat reservasi per email sesuai cakupan properti staf. Pencarian tamu dan reservasi diproses oleh Laravel. Catatan internal hanya tersedia melalui rute ERP.

## Pembayaran manual

Frontend memuat status pembayaran, transaksi, dan bukti dari detail reservasi untuk staf dengan `payments.view`. Pencatatan pembayaran, refund, serta terima dan tolak bukti memakai izin masing-masing. Daftar reservasi menyediakan filter bukti yang menunggu verifikasi. File bukti transfer diunduh lewat rute privat tanpa cache.

Console dan situs villa membuka alur ini ketika `NUXT_PUBLIC_MANUAL_PAYMENTS` aktif. Jalankan migration pembayaran bersama rilis backend dan frontend. Situs villa menampilkan Cek Booking dalam dua bahasa untuk memeriksa status dan mengunggah bukti. Demo tetap tanpa transaksi.

## Kalender

Blok tampil di kalender bulanan, agenda harian, dan jadwal per unit. Pengguna dengan izin `bookings.view` dapat melihatnya sesuai akses properti. Pemegang izin `availability.manage` dapat membuat, mengubah, dan menghapus blok manual. Saat blok berakhir, unit terbuka kembali pada tanggal yang tercantum di kolom Tersedia kembali.

Filter properti membatasi unit yang dapat dipilih pada formulir tambah reservasi dari kalender. Memilih unit juga mengisi unit tersebut di formulir. Buka formulir dari menu Reservasi untuk melihat seluruh unit sesuai izin. Hari check-out muncul di agenda keberangkatan. Malamnya bisa dipilih bila tidak ada reservasi lain. Jadwal per unit menunggu semua halaman data bulan itu selesai dimuat.

## Ringkasan

Di workspace, pemilik, super admin dan staf dengan `dashboard.view` memuat `erp/dashboard`. Bagian operasional muncul bila data reservasi tersedia. Angka properti dan unit memakai total ringkasan bila tersedia. Jumlah modul lain dan tampilan pengguna tanpa akses ringkasan memakai `meta.total` dari daftar yang diizinkan. Platform menampilkan tenant dan aktivitas. Panel pratinjau memuat maksimal lima entri dari halaman pertama. Jika request gagal, angka tidak diganti nol.

Tanggal mengikuti zona waktu properti. Pendapatan belum tersedia. Kartu properti, unit dan role serta daftar operasional berada di fitur masing-masing, dengan kerangka reusable [ModuleFrame.vue](../../koristay-frontend/apps/console/app/components/ui/molecules/ModuleFrame.vue). Lihat [kontrak backend](../erp-frontend-contract.md) untuk filter, tindakan, dan aktivasi CRUD unit.

## Kriteria selesai

- Saat workspace berubah, bersihkan daftar, izin, formulir, pilihan properti, pesan dan data Ringkasan. Abaikan respons lama termasuk yang tiba setelah berpindah workspace atau logout. Periksa mekanisme `generation` di panel saat ini. Jangan menampilkan sekilas data workspace sebelumnya.
- `GET /api/erp/workspace` menggunakan `X-Tenant` berisi slug. Laravel tetap memeriksa membership, izin dan cakupan properti. ID publik Phase 1 memakai ULID. Unit dan reservasi lama masih memakai ID numerik.
- Uji super admin platform, owner, staf dengan properti terbatas, akun tanpa akses, sesi kedaluwarsa, kondisi memuat, kosong, 403 dan gagal jaringan. Uji perpindahan cepat A → B saat respons A terlambat. Cek keyboard serta lebar 390 dan 1440 piksel.
- Tambahkan regresi Playwright. Dari `koristay-frontend` gunakan Node 26 dan jalankan `npm run typecheck -w @koristay/console`, `npm run lint -w @koristay/console`, `npm run build:console` dan `npm test`. Jika belum ada hasil build ketiga aplikasi, gunakan `npm run build` sebelum tes. Jalankan `npm run test:laravel` untuk integrasi dengan SQLite sementara sesuai [README](../../koristay-frontend/README.md). Laporkan tes dan kendala yang nyata.
