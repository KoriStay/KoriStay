# Keamanan dan otorisasi

[Panduan utama](../../AGENTS.md) · Rincian di [isolasi tenant](../multi-tenancy.md) dan [role dan permission](../roles-and-permissions.md)

## Tiga lapis hak

| Lapis | Sumber | Lingkup |
|---|---|---|
| Super admin | `users.is_super_admin` | Seluruh platform. Tidak perlu membership |
| Owner | `tenant_members.is_owner` | Satu tenant, semua properti |
| Staf | Role Spatie dalam team tenant, ditambah `property_access` dan `property_members` | Sesuai izin dan properti yang ditugaskan |

`is_super_admin` dan `is_owner` tidak boleh bisa diubah lewat payload biasa. Nama role `owner` dan `super_admin` dilindungi.

## Urutan pemeriksaan request ERP

1. Token Sanctum sah dan akun aktif.
2. Slug workspace dibaca dari `X-Tenant`. Tanpa header, request ditolak. Server tidak memilih workspace sendiri.
3. `ResolveTenant` memuat tenant aktif dan menyelaraskan `TenantContext` dengan team Spatie. Bersihkan konteks dan relasi izin dalam `finally`.
4. `EnsureUserBelongsToTenant` memeriksa email terverifikasi dan membership aktif. Untuk super admin, catat `admin.tenant_accessed` sebagai pengganti pemeriksaan membership.
5. Periksa permission tindakan. `GET /api/erp/workspace` mengembalikan konteks pengguna yang sudah lolos middleware grup.
6. Cakupan properti pada daftar, detail, jumlah hasil dan log.

Route dikelompokkan di `routes/api.php`: `auth/*`, `admin/*` untuk super admin, `erp/*` untuk workspace, `public/*` untuk tamu. Untuk operasi bisnis di `erp/*` pasang middleware `permission:<nama>` sesuai tindakan.

## Aturan yang tidak boleh dilanggar

- Jangan mempercayai tenant, role atau cakupan properti dari browser. Frontend hanya meneruskan pilihan, Laravel yang memutuskan.
- `tenant_id` diisi server. Model milik tenant memakai `BelongsToTenant`.
- Staf yang mengelola role atau mengundang anggota hanya boleh memberi izin dan cakupan yang ia miliki sendiri.
- `selected` tanpa penugasan berarti tidak ada akses properti. Staf baru mulai dari kondisi ini.
- Job di antrean membawa ID tenant dan membangun ulang konteks sebelum membaca data.
- Kunci cache menyertakan identitas tenant. Hasil yang bergantung pada izin pengguna tidak dibagi.
- IP pengunjung hanya dipercaya dari server di `TRUSTED_PROXIES`. Jangan memakai `*`. Di Nitro ambil alamat lewat `visitorAddress(event)`, bukan langsung dari `X-Forwarded-For`.
- Akun demo dan kata sandi umum hanya dibuat di environment `local` dan `testing`.
- Teks bebas dari tamu atau tenant yang masuk email melewati `EmailText`. Jangan menaruh teks tamu di email untuk alamat yang belum terverifikasi.
- Token undangan disimpan sebagai hash, sekali pakai, berlaku 72 jam. Email dikirim setelah transaksi berhasil.
- Rekening tujuan transfer hanya diubah owner, karena menentukan ke mana uang tamu dikirim. Super admin dan staf hanya melihat. Log memuat nama bank dan empat angka terakhir.
- Tindakan sensitif dicatat ke `activity_logs` dalam transaksi yang sama. Password, token, hash, kontak, data tamu dan isi `settings` tidak boleh masuk log.
- Endpoint autentikasi dan undangan memakai throttle. Pertahankan saat mengubah route.

## Frontend

- Console menyimpan token Laravel di server Nitro dengan cookie sesi HttpOnly. Kunci enkripsinya hanya ada di cookie, jadi isi penyimpanan saja tidak bisa dipakai masuk. Masa berlaku ditentukan Laravel: 8 jam, 30 hari dengan “Ingat saya”, dan selalu 8 jam untuk super admin. Mutasi memeriksa origin dan sesi.
- Data yang terikat workspace dikosongkan saat workspace berganti.
- Situs villa menentukan tenant dari host yang terdaftar di server. Host tak dikenal mendapat 404. Header `X-Tenant` dari pengunjung tidak diteruskan.
- Halaman privat memakai `noindex` dan tidak masuk sitemap. Itu bukan pengganti autentikasi.

## Uji yang wajib ada

- Request A, B, lalu A dengan akun yang sama. Role dan data B tidak terbawa ke A.
- ULID milik tenant B dengan header tenant A harus 404.
- Tindakan tanpa izin, di luar cakupan properti, dan dengan membership yang baru dicabut harus ditolak.
- Upaya menaikkan hak lewat payload harus diabaikan atau ditolak.
- Untuk situs villa: dua host dengan path yang sama, berurutan dan bersamaan.

## Rahasia

Jangan menulis kredensial, token atau data pelanggan ke kode, tes, log atau dokumentasi. Pakai placeholder pada contoh. Jangan membuat akun atau mengubah data di database pengembangan tanpa diminta.
