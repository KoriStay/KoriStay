# Kontrak dashboard ERP untuk backend

Console ada di `koristay-frontend/apps/console`. Sebelum mengubah Laravel, baca `koristay-backend/AGENTS.md` dan [konvensi API](api-conventions.md). Periksa branch aktif. Pekerjaan frontend ini tidak mengubah skema maupun model.

## Prioritas integrasi unit

Implementasi Laravel tersedia di branch lokal `claude/unit-crud-backend` pada `0d05b06`. Bandingkan `app/Actions/Unit/ManageUnit.php`, `app/Support/AuditData.php`, `routes/api.php` dan `tests/Feature/UnitManagementTest.php` dengan branch tujuan. Tabel dan model unit sudah ada. Periksa perubahan backend itu sebelum menambahkan migration. Integrasi ini tidak membutuhkan penggantian frontend dari branch lain.

1. Setelah backend mendukung ketiga operasi, aktifkan `NUXT_PUBLIC_UNIT_WRITES=true` di lingkungan **console** dan mulai ulang Nuxt. Nilai bawaan `false` menampilkan pratinjau tambah dan ubah, menyembunyikan hapus, dan menutup ketiga rute tulis di Nitro. Pengaitan unit lama tetap tersedia.
2. Dari folder `koristay-frontend` jalankan `npm run build:console` dan `NUXT_PUBLIC_UNIT_WRITES=true npm run test:laravel` dengan build sites tersedia. Tes memakai Laravel dari folder saudara dan SQLite sementara. Pada backend main tanpa CRUD jalankan tes tanpa flag.
3. Verifikasi izin `units.create`, `units.update`, `units.delete`, cakupan properti dan audit di Laravel. Flag frontend hanya mengatur ketersediaan fitur.

| Operasi | Kontrak Laravel di bawah `/api/erp` |
| --- | --- |
| POST `/units` | `name`, `slug`, `property_id` ULID dari daftar properti yang diizinkan, `max_guests` integer 1–100, `base_price` integer rupiah, `description`, `amenities` daftar string, `is_published` boolean. Console meminta properti untuk unit baru. |
| PATCH `/units/{id}` | ID unit numerik. Kolom sama tanpa `property_id`. |
| DELETE `/units/{id}` | Tolak dengan 409 bila ada riwayat reservasi. |
| PUT `/units/{id}/property` | Pengaitan permanen unit lama yang belum mempunyai properti. Kirim `property_id` ULID. |

## Operasi yang sudah tersedia di main

Browser mengakses Nitro melalui `/api`. Nitro meneruskan token hanya ke Laravel. Rute `erp` menggunakan header `X-Tenant` berisi slug. Laravel memeriksa keanggotaan, izin dan properti setiap kali. Rute `admin` terbatas untuk super admin. ID tenant, anggota, pengguna, undangan, properti dan role memakai ULID. Unit dan reservasi masih numerik.

| Modul | Operasi dan data |
| --- | --- |
| Ringkasan | `meta.total` dari daftar berizin dan maksimal lima entri per panel. Tidak ada asumsi periode atau pendapatan. |
| Properti | Daftar, tambah, ubah dan hapus. Filter server `search`, `type`, `status`. Kontak, alamat, zona waktu dan jam lokal check-in serta check-out. |
| Reservasi | Filter server `filter[status]`, `filter[check_in_from]`, `filter[check_in_to]`. POST `erp/bookings` menerima `unit_id`, `guests`, `check_in`, `check_out`, `guest_name`, `guest_email` dan `guest_phone`. Laravel menentukan ketersediaan, total dan status. POST per reservasi untuk `confirm`, `check-in`, `complete` atau `cancel`. |
| Staf dan role | PUT `erp/staff/{member}/roles` memakai `role_ids`. PUT `erp/staff/{member}/properties` memakai `property_access` dan `property_ids`. Role kustom menyimpan daftar nama izin dari `erp/permissions`. |
| Undangan | POST `erp/staff/invitations` memakai `email` dan `role_id`. Kirim ulang lewat POST `/{id}/resend` dan cabut lewat DELETE `/{id}`. |
| Aktivitas | `erp/activity-logs` atau `admin/activity-logs` memakai `event`, `from`, `to`. Tampilkan hanya konteks dan perubahan yang sudah disaring oleh Laravel. |
| Tenant | `admin/tenants` mendukung pencarian, status, arsip, pembuatan dengan `owner_email`, ubah profil, suspend, aktifkan, arsip dan pulihkan. Undangan owner di `/{id}/owner-invitations`. Transfer mengirim `current_owner_id` dan `new_owner_id` dari **user**, berbeda dengan ID membership. |

Pencarian unit, staf, undangan dan role hanya mencakup halaman aktif. Untuk pencarian lintas halaman tambahkan filter server pada modul yang membutuhkan lalu sesuaikan daftar parameter Nitro. Statistik okupansi, pendapatan dan kedatangan harian memerlukan definisi periode, zona waktu dan endpoint agregasi tersendiri. Fitur tersebut belum ditampilkan.
