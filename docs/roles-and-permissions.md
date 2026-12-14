# Role dan permission Phase 1

[Arsitektur](architecture.md) · [Isolasi tenant](multi-tenancy.md) · [Skema](database-design.md)

Hak akses ditentukan oleh identitas global, membership pada workspace yang dipilih, lalu properti yang dituju. Nama role hanya label. Role bernama Manager di dua bisnis dapat memiliki izin berbeda.

| Tindakan | Super admin | Owner | Staf |
|---|---|---|---|
| Membuat tenant dan mengundang owner awal | Ya | Tidak | Tidak |
| Mengelola status tenant dan akses platform | Ya | Tidak | Tidak |
| Membuka workspace | Semua | Miliknya | Membership aktif |
| Membuat role dan mengundang staf | Ya | Ya | Sesuai izin |
| Membaca dan mengubah properti | Semua | Semua dalam tenant | Sesuai izin dan cakupan |
| Transfer ownership dan pengaturan sensitif | Ya | Tenant sendiri | Tidak |
| Membaca audit | Semua | Tenant sendiri | Sesuai izin dan cakupan |

## Sumber hak akses

- **Super admin** ditentukan oleh `users.is_super_admin`. Tidak perlu membership untuk masuk ke tenant. Catat `admin.tenant_accessed` dengan pelaku asli dan tenant tujuan.
- **Owner** ditentukan oleh `tenant_members.is_owner`. Owner mendapat akses penuh dalam bisnisnya. Cegah penghapusan atau penangguhan owner melalui pengelolaan staf.
- **Staf** mendapat role melalui Spatie Teams dalam konteks tenant. Role berlaku sama di semua properti yang ditugaskan dalam tenant itu. Pada Phase 1, staf mendapat izin melalui role saja.

Nama `owner` dan `super_admin` dilindungi. Role buatan tenant tidak dapat mengubah atribut otoritas sistem. Owner mengelola susunan permission dari katalog yang ditentukan aplikasi.

## Katalog awal yang diusulkan

| Modul | Permission |
|---|---|
| Dashboard | `dashboard.view` |
| Properti | `properties.view`, `properties.create`, `properties.update`, `properties.delete` |
| Staf | `staff.view`, `staff.invite`, `staff.update`, `staff.remove` |
| Role | `roles.view`, `roles.create`, `roles.update`, `roles.delete` |
| Pengaturan umum | `settings.view`, `settings.update` |
| Audit | `activity-logs.view` |

Setiap tindakan ERP harus memiliki pemeriksaan izin di backend. Staf yang dapat mengelola role atau mengundang anggota hanya dapat memberikan izin dan cakupan properti dalam kewenangannya. Periksa juga dampak perubahan pada role yang digunakan bersama. Lindungi operasi khusus owner secara terpisah.

## Contoh penugasan

Sarah memiliki role Housekeeping di Bali Luxury dengan `properties.view`. Owner memilih Ubud sebagai satu-satunya properti. Sarah dapat melihat Ubud dan tidak dapat mengubahnya. Saat Canggu ditambahkan, Sarah tetap hanya melihat Ubud.

- `selected` dengan daftar kosong berarti tidak ada akses properti.
- `selected` dengan penugasan berarti hanya properti dalam `property_members`.
- `all` mencakup properti sekarang dan yang ditambahkan kelak dalam tenant tersebut.

Di Kori Villa, Sarah dapat memiliki role Manager dengan `properties.update` dan cakupan all. Perubahan role di sana tidak mengubah izin Sarah di Bali Luxury.

## Perubahan akses

Saat mencabut membership, cabut role dan penugasan properti tenant tersebut. Pastikan aktivasi ulang tidak menghidupkan izin lama. Saat transfer ownership, kunci tenant, validasi penerima sebagai anggota aktif dari bisnis yang sama, lepaskan flag lama lalu tetapkan owner baru dengan akses all dalam satu transaksi. API super admin membersihkan role, izin langsung dan penugasan properti kedua anggota hanya di tenant tersebut. Mantan owner tetap menjadi staf aktif dengan cakupan `selected` kosong. Backend mencatat transfer di audit.

Uji penolakan untuk setiap tindakan tanpa izin, role tenant lain, akses properti di luar cakupan dan perubahan atribut khusus melalui payload staf.
