# Isolasi tenant dan pemilihan workspace

[Arsitektur Phase 1](architecture.md) · [Aturan akses](roles-and-permissions.md)

Login menghasilkan identitas global. Setiap request ERP membawa pilihan workspace sendiri. Jangan menyimpan tenant aktif pada `users` atau menjadikannya satu pilihan bersama untuk seluruh tab.

| Tab | URL frontend | Header request ERP | Hak Sarah |
|---|---|---|---|
| A | `/bali-luxury/properties` | `X-Tenant: bali-luxury` | Housekeeping, Ubud saja |
| B | `/kori-villa/properties` | `X-Tenant: kori-villa` | Manager, semua properti Kori Villa |

## Urutan pemeriksaan

1. Autentikasi token Sanctum dan periksa status akun global. Login dan daftar workspace dapat berjalan tanpa tenant aktif.
2. Untuk operasi ERP, baca slug dari `X-Tenant`. Tolak request tanpa konteks. Jangan memilih membership pertama secara otomatis di server.
3. Cari tenant yang belum dihapus. Untuk pengguna biasa, pastikan tenant dan membership aktif. Super admin dapat mengelola tenant yang belum aktif atau ditangguhkan melalui administrasi platform.
4. Isi `TenantContext` dan team ID Spatie dengan bigint tenant yang sama. Bersihkan relasi role dan permission yang dimuat untuk konteks sebelumnya.
5. Cari resource berdasarkan ULID di dalam tenant tersebut. Periksa tindakan dan cakupan properti, termasuk untuk pencarian, jumlah hasil, ekspor dan log.
6. Catat tindakan sensitif. Bersihkan konteks tenant dan team Spatie saat request selesai, termasuk jika terjadi exception.

Route platform memeriksa hak super admin secara terpisah. Saat super admin memilih satu workspace, query tetap dibatasi pada tenant tujuan. Akses lintas tenant hanya dilakukan secara eksplisit untuk operasi platform.

## Perlindungan data

- Pertahankan `BelongsToTenant` dan `TenantScope`. Tanpa konteks, query bisnis harus gagal dengan `TenantNotResolvedException`. Proses pemilihan workspace mencari membership berdasarkan user terautentikasi sebelum scope bisnis diaktifkan.
- Server mengisi `tenant_id`. Jangan menerima nilai ini dari payload atau memasukkannya ke `$fillable`.
- Gunakan [foreign key komposit](database-design.md) agar referensi silang ditolak meski penulisan berasal dari job atau seeder.
- Job membawa ID tenant internal dan membangun ulang konteks sebelum membaca data. Sertakan identitas tenant dalam kunci cache. Pisahkan hasil yang bergantung pada izin pengguna.
- Periksa kembali membership pada setiap request. Setelah staf dicabut, token yang sama tetap dapat dipakai pada workspace lain yang sah.

## Arti status

| Kondisi | Dampak |
|---|---|
| Akun suspended | Seluruh akses akun dihentikan |
| Membership suspended atau removed | Hanya akses ke tenant terkait yang dihentikan |
| Tenant pending_activation | Hanya proses aktivasi dan administrasi platform tersedia |
| Tenant suspended | Akses ERP anggota ditangguhkan sampai super admin mengaktifkan kembali |
| Paket tenant berakhir | Website villa dan penambahan data tertutup. Staf tetap masuk dan mengurus reservasi yang ada. Lihat [paket tenant](api-conventions.md#paket-tenant) |

Status publikasi website di luar Phase 1. Penutupan website saja tidak boleh menutup ERP.

## Uji isolasi

Jalankan request A → B → A dengan akun yang sama. Pastikan role tab B tidak terbawa ke tab A. Ulangi dengan ULID properti B pada header A, header kosong, membership yang baru dicabut, serta job kedua setelah job pertama gagal. Tidak satu pun boleh mengembalikan data dari konteks sebelumnya.
