# Onboarding tenant dan staf

[Arsitektur](architecture.md) · [Tabel undangan](database-design.md) · [Hak akses](roles-and-permissions.md)

KoriStay mendukung rancangan hybrid. **Pada Phase 1 hanya super admin yang membuat tenant dan mengundang owner awal.** Pendaftaran akun baru memerlukan undangan. Pembuatan workspace mandiri belum dibuka di UI maupun API.

## Batas implementasi

Pendaftaran, verifikasi dan penerimaan undangan sudah tersedia melalui [API autentikasi](api-conventions.md). Pengguna baru menyimpan token undangan sampai selesai verifikasi dan login. Pengguna yang sudah memiliki akun dapat langsung login dan menerima undangan. Backend menyimpan hash SHA-256 dari token. Super admin dapat membuat tenant, menerbitkan, mengirim ulang dan mencabut undangan owner melalui [API administrasi](api-conventions.md#administrasi-tenant).

## Persiapan platform

1. Konfigurasikan `APP_URL`, pengiriman email dan antrean. Jalankan `php artisan queue:work` untuk antrean asinkron.
2. Jalankan `php artisan koristay:create-super-admin` secara interaktif untuk akun baru. Verifikasi email sebelum mengakses API admin.
3. Jika frontend sudah menangani `/invitations/accept#token=...`, isi `FRONTEND_URL` dengan URL dasar aplikasi. Tanpa URL ini, penerima menggunakan kode pada email.

Undangan owner berlaku 72 jam. Backend mengantrekan email terenkripsi setelah transaksi berhasil. Pengiriman ulang mencabut kode lama dan menerbitkan undangan baru untuk alamat yang sama. Untuk mengganti alamat, cabut undangan lama lalu terbitkan undangan baru.

## Aktivasi bisnis

```mermaid
sequenceDiagram
    participant A as Super admin
    participant K as KoriStay
    participant O as Calon owner
    A->>K: Isi nama bisnis, slug, mata uang, zona waktu dan email owner
    K->>K: Simpan tenant pending_activation dan undangan owner
    K-->>O: Kirim tautan setelah transaksi berhasil
    O->>K: Login atau daftar melalui undangan
    O->>K: Verifikasi email dan terima undangan
    K->>K: Buat membership owner dan aktifkan tenant dalam satu transaksi
    K-->>O: Buka dashboard workspace
```

Owner kemudian melengkapi profil bisnis, membuat properti, mengatur role dan mengundang staf. Jika email gagal terkirim, tenant tetap menunggu aktivasi. Super admin dapat mengirim ulang undangan tanpa membuat tenant kedua.

## Dua jenis undangan

| Aturan | Owner | Staf |
|---|---|---|
| Pengirim | Super admin | Owner, super admin atau staf berizin |
| Kondisi tenant | pending_activation | active |
| Role awal | role_id kosong | Satu role dari tenant yang sama |
| Membership hasil | is_owner true, all | is_owner false, selected |
| Dampak ke tenant | Menjadi active dan coba gratis 30 hari dimulai | Tetap active |
| Kuota paket | Tidak dihitung | Dihitung sebagai staf sejak undangan dikirim |

Untuk mengundang staf, pilih satu role dari workspace aktif lalu kirim email dan ULID role melalui [API staf](api-conventions.md#role-dan-undangan-staf). Setiap email hanya boleh memiliki satu undangan staf terbuka per tenant. Undangan kedaluwarsa dapat dikirim ulang atau dicabut sebelum mengganti role. Pengiriman ulang mengganti token dan memulai masa berlaku 72 jam yang baru. Staf yang memiliki izin undang hanya dapat mengirim ulang atau mencabut undangan buatannya sendiri. Owner dan super admin dapat mengelola semua undangan staf tenant tersebut.

Untuk staf baru, owner menetapkan properti setelah penerimaan. Daftar selected yang masih kosong tidak memberikan akses ke properti mana pun.

## Penerimaan undangan

1. Gunakan token acak sekali pakai. Simpan hanya hash token. Masa berlaku awal yang diusulkan adalah 72 jam.
2. Pengguna lama login dengan akun yang sudah ada. Pengguna baru mendaftar melalui undangan. Email terverifikasi harus cocok dengan email tujuan yang sudah dinormalisasi.
3. Dalam satu transaksi, kunci tenant dan undangan, lalu periksa ulang token, waktu berlaku, status tenant, jenis undangan dan hak yang akan diberikan. Tolak undangan yang sudah dipakai atau dicabut.
4. Untuk owner, pastikan belum ada owner. Untuk staf, validasi role dan kewenangan pemberi akses. Jangan mengganti hak membership aktif melalui undangan duplikat. Saat mengaktifkan kembali staf, bersihkan hak lama.
5. Simpan membership, tetapkan akses, isi `accepted_at`, aktifkan tenant bila penerima adalah owner dan catat audit. Jika salah satu langkah gagal, batalkan seluruh perubahan.

## Kondisi yang perlu diuji

| Kejadian | Hasil yang diharapkan |
|---|---|
| Undangan owner dikirim ulang | Undangan lama dicabut, hanya tautan baru berlaku |
| Token kedaluwarsa atau dicabut | Tidak ada membership baru dan status tenant tetap |
| Dua penerimaan bersamaan | Hanya satu transaksi berhasil |
| Akun dengan email berbeda membuka tautan | Penerimaan ditolak, undangan tetap tersedia bagi penerima sah |
| Role staf sudah tidak tersedia | Penerimaan ditolak sampai undangan diperbarui |
| Pemilik bisnis A menerima undangan staf bisnis B | Akun yang sama mendapat membership baru di B, ownership A tetap |

Transfer ownership pada bisnis aktif mengikuti [aturan transfer](roles-and-permissions.md). Saat self-service dibuka kelak, gunakan kembali proses pembuatan dan aktivasi tenant dengan jaminan satu owner aktif.
