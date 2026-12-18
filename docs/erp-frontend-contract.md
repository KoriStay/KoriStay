# Kontrak dashboard ERP untuk backend

Console ada di `koristay-frontend/apps/console`. Sebelum mengubah Laravel, baca `koristay-backend/AGENTS.md` dan [konvensi API](api-conventions.md). Periksa branch aktif. Pekerjaan frontend ini tidak mengubah skema maupun model.

## Sesi console

`POST /api/auth/login` menerima `remember` opsional. Laravel mengembalikan `expires_at` dan token perangkat ke Nitro. Sesi biasa dan sesi super admin berlaku 8 jam. Pengguna lain yang memilih Ingat saya memperoleh 30 hari. Nitro meneruskan hanya `user` dan `workspaces` ke browser serta mengatur cookie sesi HttpOnly dengan masa berlaku yang sesuai.

`POST /api/auth/logout` dikirim dari origin console dengan JSON kosong. Respons sukses atau 401 mengakhiri alur keluar. Saat koneksi terputus, browser menyimpan penanda `ks.logout.pending` tanpa data akun, token atau workspace. Console menunda `GET /api/auth/me` sampai percobaan keluar selesai. Penanda memakai localStorage dengan cookie cadangan jika penulisan gagal. Hanya server yang dapat mencabut sesi. Lihat [kontrak autentikasi Laravel](api-conventions.md).

Navbar marketing memanggil `GET /api/marketing-user` di Nitro console dengan kredensial browser setelah halaman aktif dan saat tab kembali terlihat. Atur `NUXT_PUBLIC_MARKETING_URL` pada console sesuai origin marketing dan `NUXT_PUBLIC_CONSOLE_URL` saat build marketing. Gunakan origin satu situs agar cookie sesi HttpOnly SameSite=Lax ikut terkirim. Nama pengguna hanya ada di memori halaman. HTML statis tetap menampilkan tautan masuk.

## Integrasi unit

CRUD unit aktif secara default di console dan Nitro. Pada instalasi Laravel lama tanpa CRUD, gunakan `NUXT_PUBLIC_UNIT_WRITES=false` untuk menutup tiga operasi tulis dan menampilkan pratinjau formulir. Pengaitan unit lama tetap tersedia. Laravel memeriksa izin dan cakupan properti untuk setiap operasi.

Dari folder `koristay-frontend`, jalankan `npm run build:sites`, `npm run build:console` dan `npm run test:laravel`. Tes memakai database SQLite sementara, termasuk satu membership tambahan untuk menguji pengeluaran staf tanpa mengubah seeder.

| Operasi | Kontrak Laravel di bawah `/api/erp` |
| --- | --- |
| POST `/units` | `name`, `slug`, `property_id` ULID dari daftar properti yang diizinkan, `max_guests` integer 1–100, `base_price` integer rupiah, `description`, `amenities` daftar string, `is_published` boolean. Console meminta properti untuk unit baru. |
| PATCH `/units/{id}` | ID unit numerik. Kolom sama tanpa `property_id`. |
| DELETE `/units/{id}` | Tolak dengan 409 bila ada riwayat reservasi. |
| PUT `/units/{id}/property` | Pengaitan permanen unit lama yang belum mempunyai properti. Kirim `property_id` ULID. |

## Kalender dan pilihan unit

Console meminta `GET /api/erp/bookings?month=YYYY-MM` dengan `property_id` (ULID) dan `unit_id` (angka) opsional. Nitro membentuk filter Laravel untuk periode menginap dan status selain batal, lalu membatasi field kalender. Kontak tamu tidak dikirim ke kalender. Formulir dari kalender meminta `GET /api/erp/units?property_id=...` bila properti dipilih. Nitro memvalidasi ULID dan meneruskan `filter[property_id]` ke Laravel pada setiap halaman. Otorisasi dan validasi ketersediaan tetap di Laravel.

## Operasi console

Browser mengakses Nitro melalui `/api`. Nitro meneruskan token hanya ke Laravel. Rute `erp` menggunakan header `X-Tenant` berisi slug. Laravel memeriksa keanggotaan, izin dan properti setiap kali. Rute `admin` terbatas untuk super admin. ID tenant, anggota, pengguna, undangan, properti dan role memakai ULID. Unit dan reservasi masih numerik.

| Modul | Operasi dan data |
| --- | --- |
| Ringkasan | GET `erp/dashboard` untuk owner, super admin di workspace atau staf dengan `dashboard.view`. Tampilkan angka sesuai izin. Simpan nilai null sebagai data yang tidak tersedia. Daftar dan jumlah per modul tetap tersedia sesuai izin masing-masing. |
| Pengaturan workspace | GET dan PATCH `erp/settings` dengan izin `settings.view` dan `settings.update`. Hanya `name`, `email` dan `phone` yang dapat diubah, sisanya tampilkan sebagai baca saja. Setelah nama berubah, muat ulang `erp/workspace` dan `auth/me`. Staf hanya dapat menyimpan dengan cakupan properti `all`. Owner dan super admin selalu dapat mengubah profil. |
| Keluarkan staf | DELETE `erp/staff/{member}` memakai ULID membership dengan izin `staff.remove`. Laravel mengembalikan 204. Akun global tetap aktif. Event `staff.removed` ditampilkan sebagai “Staf dikeluarkan dari workspace”. |
| Properti | Daftar, tambah, ubah dan hapus. Filter server `search`, `type`, `status`. Kontak, alamat, zona waktu dan jam lokal check-in serta check-out. |
| Reservasi | Filter server `filter[status]`, `filter[check_in_from]`, `filter[check_in_to]`. Untuk kalender gunakan `filter[stay_from]` dan `filter[stay_to]`. Setiap reservasi memuat `unit_name`. POST `erp/bookings` menerima `unit_id`, `guests`, `check_in`, `check_out`, `guest_name`, `guest_email`, `guest_phone` dan `locale` (`id` atau `en`, bahasa email untuk tamu). Laravel menentukan ketersediaan, total dan status. POST per reservasi untuk `confirm`, `check-in`, `complete` atau `cancel`. |
| Blok tanggal | GET `erp/availability-blocks` dengan `filter[unit_id]`, `filter[property_id]`, `filter[from]`, `filter[to]` untuk ditumpuk di kalender. POST, PATCH dan DELETE memerlukan `availability.manage`. `end_date` adalah hari pertama unit tersedia lagi. Bentrok menghasilkan 409. Lihat [kontrak API](api-conventions.md#ketersediaan-dan-blok-tanggal). |
| Harga dan minimal menginap | Unit menerima `weekend_price` dan `min_nights`. Musim dan tanggal khusus lewat GET dan POST `erp/units/{unit}/rates`, PATCH dan DELETE `erp/unit-rates/{id}`, dengan `start_date` dan `end_date` keduanya termasuk. Harga masa inap dari GET `.../quote`, harga per tanggal untuk kalender dari GET `.../prices`, tersedia di `erp` dan `public`. Jangan menghitung harga di browser. Lihat [kontrak API](api-conventions.md#harga-dan-minimal-menginap). Console memakainya lewat tombol Atur harga pada kartu unit dan kutipan di formulir reservasi. Website villa memakai `GET /api/quote` di Nitro sites, yang meneruskan ke `public/units/{unit}/quote`. |
| Ubah reservasi dan tamu | GET `erp/bookings/{id}` memuat detail melalui Nitro saat dibuka dari daftar atau kalender. PATCH `erp/bookings/{id}` untuk tanggal, unit, jumlah tamu, data tamu dan `internal_note`. Total dihitung ulang oleh Laravel bila tanggal atau unit berubah. Bentrok menghasilkan 409. Daftar reservasi menerima `filter[search]` dan `filter[guest_email]`. GET `erp/guests` mendaftar tamu per email. Menu Tamu meneruskan pencarian ke server dan membuka reservasi dengan filter email. Website villa wajib mengirim `guest_phone` sepanjang 6–30 karakter. Lihat [kontrak API](api-conventions.md#mengubah-reservasi). |
| Pembayaran dan bukti transfer | `data.payment` di setiap reservasi memuat `paid`, `refunded`, `balance_due` dan `status`. GET dan POST `erp/bookings/{id}/payments`, POST `erp/bookings/{id}/refunds` dengan alasan wajib. Bukti transfer tamu: `data.transfer_proof`, filter `filter[transfer_proof]=waiting`, GET `erp/transfer-proofs/{id}/file` untuk filenya, POST `accept` atau `reject`. Website villa mengunggah lewat POST `public/bookings/transfer-proof` (multipart). Lihat [kontrak API](api-conventions.md#pembayaran-manual). |
| Rekening transfer | GET `erp/bank-accounts` dengan `settings.view`. POST, PATCH dan DELETE hanya untuk owner (`is_owner`), super admin juga hanya melihat. Console menampilkannya di Pengaturan. Nitro sites mengirim `accounts`, `timezone` dan `expiresAt` dari `/api/bookings`, `/api/booking-status` dan `/api/transfer-proof`, lalu `TransferDetails.vue` menampilkannya setelah memesan dan di Cek booking. Lihat [kontrak API](api-conventions.md#rekening-transfer). |
| Foto | GET, POST, PATCH dan DELETE `erp/media`, serta PUT `erp/units/{id}/photos` dengan `media` berisi ULID berurutan. Editor website 3A.2 memakai GET dan POST. Nitro meneruskan `file`, `alt_id` dan `alt_en` dalam `multipart/form-data` untuk foto website tanpa properti, paling besar 10 MB per file. Perkecil foto di atas 6000 piksel di browser. Tampilkan `variants` sebagai `srcset`, muat ulang foto `processing` beberapa detik kemudian, dan minta daftar baru bila alamat privatnya kedaluwarsa setelah 30 menit. Unit memuat `photos`, dengan foto pertama sebagai sampul. Pengelola website (`website.update` dan cakupan `all`) boleh mengunggah tanpa properti. Integrasi foto unit di console masih terpisah dan perlu meneruskan `property_id`. Lihat [kontrak API](api-conventions.md#foto-dan-foto-unit). |
| Website | GET `erp/website`, PATCH dan DELETE `erp/website/draft`, POST `erp/website/publish`, GET `erp/website/versions`, POST `erp/website/versions/{id}/restore`. Semua perubahan mengirim `revision` terakhir. Simpan otomatis mengirim seluruh draf di `content` sekitar satu detik setelah berhenti mengetik, satu simpanan dalam satu waktu. Saat `409`, muat ulang lalu beri tahu bahwa ada perubahan dari orang lain. Galat `422` memakai path seperti `content.pages.0.sections.0.content.title.id`. Gunakan ID dari [daftar template](../contracts/website/sections.json) di `content.template`. Kategori hanya untuk tampilan. Sampai 3B, editor hanya mengubah isi, `visible` dan template, tanpa menambah atau memindah bagian. Tampilkan `unpublished_changes` di tombol Terbitkan dan pesan salin versi dari [rancangan](website-villa.md#draf-terbit-dan-versi). Editor terbuka untuk staf dengan cakupan `all`. Lihat [kontrak API](api-conventions.md#website-draf-terbit-dan-versi). |
| Staf dan role | PUT `erp/staff/{member}/roles` memakai `role_ids`. PUT `erp/staff/{member}/properties` memakai `property_access` dan `property_ids`. Role kustom menyimpan daftar nama izin dari `erp/permissions`. |
| Undangan | POST `erp/staff/invitations` memakai `email` dan `role_id`. Kirim ulang lewat POST `/{id}/resend` dan cabut lewat DELETE `/{id}`. |
| Aktivitas | `erp/activity-logs` atau `admin/activity-logs` memakai `event`, `from`, `to`. Tampilkan hanya konteks dan perubahan yang sudah disaring oleh Laravel. |
| Tenant | `admin/tenants` mendukung pencarian, status, arsip, pembuatan dengan `owner_email`, ubah profil, suspend, aktifkan, arsip dan pulihkan. Undangan owner di `/{id}/owner-invitations`. Transfer mengirim `current_owner_id` dan `new_owner_id` dari **user**, berbeda dengan ID membership. |
| Paket | Blok `plan` dari `erp/workspace` menjelaskan tombol yang tertutup dan pemberitahuan masa berlaku. Muat ulang setelah menambah atau menghapus properti, unit, staf atau undangan. Laravel tetap memutuskan dan menjawab 402. Super admin mengubah paket lewat PUT `admin/tenants/{id}/plan`. Angka batas di `layers/shared/plans.ts` harus sama dengan Laravel. Lihat [paket tenant](api-conventions.md#paket-tenant). |

Pencarian unit, staf, undangan dan role memakai parameter `search` di server sebelum paginasi. Pilihan publikasi unit dikirim sebagai `is_published` ke Nitro dan diteruskan sebagai `filter[is_published]` ke Laravel. Nilai 0 berarti tidak tayang, 1 berarti tayang.

Ringkasan memakai tanggal dari `today` untuk masing-masing zona properti. Okupansi tanpa unit ditampilkan sebagai garis datar. Jumlah menunggu mencakup semua tanggal. Pendapatan belum disertakan. Lihat [kontrak API](api-conventions.md#ringkasan-dashboard).

### Blok tanggal di kalender dan website

Console memakai `GET /api/erp/availability-blocks?month=YYYY-MM` dengan `unit_id` dan `property_id` opsional. Nitro menerjemahkannya ke filter Laravel dengan tanggal pertama dan terakhir bulan, lalu meneruskan mutasi blok melalui sesi console. Blok menggunakan tanggal mulai inklusif dan tanggal akhir eksklusif.

Bila Laravel menolak daftar unit dengan 403, `GET /api/site` mengembalikan `closed: true` tanpa unit. Halaman villa lalu tampil sebagai sedang ditutup dengan status 503, dan halaman Cek booking tetap terbuka.

Website memakai `GET /api/availability?unit=ID&from=YYYY-MM-DD&to=YYYY-MM-DD` setelah tamu memilih check-in dan check-out. Nitro menentukan tenant dari domain dan hanya mengembalikan rentang yang tidak tersedia. Rentang yang bertabrakan menonaktifkan tombol kirim. Laravel memeriksa ketersediaan kembali saat menerima pesanan.
