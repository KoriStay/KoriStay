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
| Mengubah rekening tujuan transfer tamu | Hanya melihat | Tenant sendiri | Hanya melihat, dengan `settings.view` |
| Membaca audit | Semua | Tenant sendiri | Sesuai izin dan cakupan |

## Sumber hak akses

- **Super admin** ditentukan oleh `users.is_super_admin`. Tidak perlu membership untuk masuk ke tenant. Catat `admin.tenant_accessed` dengan pelaku asli dan tenant tujuan.
- **Owner** ditentukan oleh `tenant_members.is_owner`. Owner mendapat akses penuh dalam bisnisnya. Cegah penghapusan atau penangguhan owner melalui pengelolaan staf.
- **Staf** mendapat role melalui Spatie Teams dalam konteks tenant. Role berlaku sama di semua properti yang ditugaskan dalam tenant itu. Pada Phase 1, staf mendapat izin melalui role saja.

Nama `owner` dan `super_admin` dilindungi. Role buatan tenant tidak dapat mengubah atribut otoritas sistem. Owner mengelola susunan permission dari katalog yang ditentukan aplikasi.

## Katalog izin

| Modul | Permission |
|---|---|
| Unit | `units.view`, `units.create`, `units.update`, `units.delete` |
| Booking | `bookings.view`, `bookings.create`, `bookings.update`, `bookings.cancel`, `bookings.check-in` |
| Blok tanggal | `availability.manage` |
| Housekeeping dan kerusakan | `housekeeping.view`, `housekeeping.update`, `housekeeping.resolve` |
| Pembayaran | `payments.view`, `payments.record`, `payments.refund` |
| Dashboard dan laporan | `dashboard.view`, `reports.view` |
| Properti | `properties.view`, `properties.create`, `properties.update`, `properties.delete` |
| Staf | `staff.view`, `staff.invite`, `staff.update`, `staff.remove` |
| Role | `roles.view`, `roles.create`, `roles.update`, `roles.delete` |
| Pengaturan umum | `settings.view`, `settings.update` |
| Audit | `activity-logs.view` |
| Website | `website.view`, `website.update`, `website.publish` |

[Permintaan perubahan](api-conventions.md#permintaan-perubahan) tidak punya izin sendiri. Yang boleh melihat suatu area boleh meminta, dan yang boleh mengubahnya boleh menjawab.

Setiap tindakan ERP harus memiliki pemeriksaan izin di backend. Staf yang dapat mengelola role atau mengundang anggota hanya dapat memberikan izin dan cakupan properti dalam kewenangannya. Periksa juga dampak perubahan pada role yang digunakan bersama. Lindungi operasi khusus owner secara terpisah.

## Role bawaan

Setiap workspace baru mendapat empat role. Owner bebas mengubah atau menghapusnya, dan role yang sudah diubah tidak ditimpa.

| Izin | `manager` | `front_desk` | `accountant` | `housekeeping` |
| --- | :---: | :---: | :---: | :---: |
| Ringkasan (`dashboard.view`) | ✓ | | | |
| Laporan bulanan (`reports.view`) | ✓ | | ✓ | |
| Melihat unit dan harga | ✓ | ✓ | ✓ | ✓ |
| Menambah dan mengubah unit, harga serta daftar layanan | ✓ | | | |
| Melihat dan mengubah properti | ✓ | | | |
| Melihat booking | ✓ | ✓ | ✓ | ✓ |
| Membuat, mengubah, membatalkan, check-in | ✓ | ✓ | | |
| Blok tanggal dan kalender OTA | ✓ | | | |
| Melihat dan mencatat pembayaran, tagihan tambahan dan deposit | ✓ | ✓ | ✓ | |
| Refund | ✓ | | ✓ | |
| Melihat status kamar dan kerusakan | ✓ | ✓ | | ✓ |
| Mengubah status kamar dan melapor kerusakan | ✓ | | | ✓ |
| Menandai kerusakan beres | ✓ | | | |
| Website: draf dan terbit | ✓ | | | |
| Mengelola staf dan undangan | ✓ | | | |
| Melihat role dan pengaturan | ✓ | | | |

Yang tetap untuk owner: mengubah pengaturan dan role, log aktivitas, menghapus unit, serta menambah dan menghapus properti. Rekening transfer hanya bisa diubah owner, apa pun rolenya. Akuntan tidak bisa menerima atau menolak bukti transfer, karena itu juga mengonfirmasi atau melepas booking dan memerlukan `bookings.update`. Manajer memegang semua izin role lain, jadi bisa mengundang dan mengatur mereka. Ia juga bisa mengundang dan mengeluarkan manajer lain, karena izinnya sama.

Workspace lama tidak mendapat role baru sendiri. `App\Actions\Tenancy\SeedDefaultRoles` menambahkan role bawaan yang belum ada, dan membiarkan role buatan owner yang bernama sama.

## Delegasi di API

Katalog global `PermissionCatalog` berisi 36 nama izin. Izin website hanya diberikan ke role bawaan `manager`. Endpoint tiap modul tetap mengikuti tahap implementasinya. Pembuatan tenant melengkapi katalog dan membuat [role bawaan](#role-bawaan). Untuk melengkapi katalog pada instalasi lama, jalankan `php artisan db:seed --class=RoleAndPermissionSeeder`. Perintah ini mempertahankan role yang sudah disesuaikan.

- Owner dan super admin dapat mengubah role yang dipakai bersama. Perubahan berlaku bagi seluruh pemegangnya dan undangan yang mengacu pada role itu. Hak pengundang diperiksa kembali saat penerimaan.
- Staf dengan `roles.update` hanya boleh mengubah role tanpa penugasan dan tanpa undangan terbuka. Izin lama maupun baru harus berada dalam kewenangannya.
- Staf dengan `staff.update` hanya dapat mengubah role staf lain jika cakupan properti target termasuk dalam cakupannya dan ia memiliki seluruh izin lama serta baru. Cakupan `selected` tidak dapat mengatur staf `all`. Penggantian role tidak mengubah penugasan properti.
- Penugasan hanya berlaku bagi staf aktif dengan akun aktif dan terverifikasi. API melindungi akun sendiri, owner dan super admin.
- Penghapusan role yang sudah ditugaskan atau memiliki referensi undangan mengembalikan `409`. Relasi database mempertahankan riwayat undangan, termasuk yang sudah diterima atau dicabut.

Lihat [endpoint dan contoh payload](api-conventions.md#role-dan-undangan-staf).

## Cakupan properti

Pembuatan properti memerlukan cakupan `all` dan izin `properties.create` untuk staf. Izin baca, ubah dan hapus berlaku hanya pada lokasi yang dapat diakses. Owner dan super admin dapat mengaitkan unit dengan properti. Akses unit dan booking tetap memerlukan izin masing-masing.

Pengelola dengan `staff.update` harus memiliki seluruh izin target dan mencakup semua lokasi lama maupun baru target. Pengelola `selected` tidak dapat memberikan `all` atau mengubah cakupannya sendiri. Penugasan diperiksa di server setiap request. Lihat [contoh API](api-conventions.md#penugasan-lokasi).

## Contoh penugasan

Sarah memiliki role Housekeeping di Bali Luxury dengan `properties.view`. Owner memilih Ubud sebagai satu-satunya properti. Sarah dapat melihat Ubud dan tidak dapat mengubahnya. Saat Canggu ditambahkan, Sarah tetap hanya melihat Ubud.

- `selected` dengan daftar kosong berarti tidak ada akses properti.
- `selected` dengan penugasan berarti hanya properti dalam `property_members`.
- `all` mencakup properti sekarang dan yang ditambahkan kelak dalam tenant tersebut.

Di Kori Villa, Sarah dapat memiliki role Manager dengan `properties.update` dan cakupan all. Perubahan role di sana tidak mengubah izin Sarah di Bali Luxury.

## Akses audit

| Pengguna | Log yang dapat dibaca |
|---|---|
| Super admin di route admin | Semua tenant, termasuk arsip dan aktivitas platform |
| Owner atau super admin di ERP | Seluruh log tenant aktif yang dipilih |
| Staf dengan `activity-logs.view` dan `all` | Seluruh log tenant aktif yang dipilih |
| Staf dengan `activity-logs.view` dan `selected` | Hanya log yang memiliki properti yang masih ditugaskan dan belum diarsipkan |
| Staf tanpa `activity-logs.view` | Tidak ada akses audit |

Pembatasan berlaku untuk detail, filter, jumlah hasil dan pagination. Perubahan role atau penugasan beberapa lokasi merupakan aktivitas tingkat tenant. Staf `selected` tidak melihat log tanpa properti, termasuk aktivitas tanpa lokasi dari unit lama. Jika penugasan dicabut, akses ke riwayat lokasi tersebut ikut hilang pada request berikutnya. [Kontrak API audit](api-conventions.md#activity-log-dan-audit-trail) menjelaskan filter dan struktur respons.

## Perubahan akses

Saat mencabut membership, cabut role dan penugasan properti tenant tersebut. Pastikan aktivasi ulang tidak menghidupkan izin lama. Saat transfer ownership, kunci tenant, validasi penerima sebagai anggota aktif dari bisnis yang sama, lepaskan flag lama lalu tetapkan owner baru dengan akses all dalam satu transaksi. API super admin membersihkan role, izin langsung dan penugasan properti kedua anggota hanya di tenant tersebut. Mantan owner tetap menjadi staf aktif dengan cakupan `selected` kosong. Backend mencatat transfer di audit.

Uji penolakan untuk setiap tindakan tanpa izin, role tenant lain, akses properti di luar cakupan dan perubahan atribut khusus melalui payload staf.
