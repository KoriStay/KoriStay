# Desain database Phase 1

[Arsitektur](architecture.md) · [Kontrak ID publik](api-conventions.md)

Skema target PostgreSQL memakai **Hybrid ID**. Primary key dan foreign key internal menggunakan bigint. Resource publik memiliki `ulid char(26) NOT NULL UNIQUE` yang dibuat server dan tidak berubah. Tabel pivot tidak memerlukan ULID.

```mermaid
erDiagram
    USERS ||--o{ TENANT_MEMBERS : bergabung
    TENANTS ||--o{ TENANT_MEMBERS : memiliki
    TENANTS ||--o{ TENANT_INVITATIONS : menerbitkan
    USERS ||--o{ TENANT_INVITATIONS : mengundang
    ROLES o|--o{ TENANT_INVITATIONS : ditawarkan
    TENANTS ||--o{ ROLES : mengatur
    USERS ||--o{ MODEL_HAS_ROLES : mendapat
    ROLES ||--o{ MODEL_HAS_ROLES : ditugaskan
    ROLES ||--o{ ROLE_HAS_PERMISSIONS : memberi
    PERMISSIONS ||--o{ ROLE_HAS_PERMISSIONS : mengizinkan
    TENANTS ||--o{ PROPERTIES : mengelola
    TENANT_MEMBERS ||--o{ PROPERTY_MEMBERS : ditugaskan
    PROPERTIES ||--o{ PROPERTY_MEMBERS : mencakup
    PROPERTIES o|--o{ UNITS : menaungi
    UNITS ||--o{ BOOKINGS : dipesan
    TENANTS o|--o{ ACTIVITY_LOGS : konteks
    USERS o|--o{ ACTIVITY_LOGS : pelaku
```

## Kamus kolom

Setiap tabel di bawah ini memiliki `id bigint PK` dan `ulid`, kecuali `property_members` yang hanya memiliki `id` sebagai kunci utama. Sertakan `created_at` dan `updated_at` pada semua tabel tersebut, kecuali log yang hanya memiliki `created_at`. Gunakan `timestamptz` untuk waktu kejadian baru dan UTC untuk pertukaran data. Tanda `?` berarti nullable. Kolom berakhiran `_id` menggunakan bigint. Status disimpan sebagai varchar dengan PHP backed enum dan CHECK yang selaras.

### users · identitas global

| Kolom | Tipe dan aturan |
|---|---|
| name, email, password | varchar(255), email unik setelah normalisasi lowercase, password berupa hash |
| email_verified_at, last_login_at | timestamptz? |
| phone, avatar, remember_token | varchar(30)?, varchar(2048)?, varchar(100)? |
| is_super_admin | boolean default false, hanya dikelola sistem |
| status | active (default), suspended |
| locale | varchar(10) |

Akun boleh ada tanpa membership. Penghapusan tenant tidak boleh menghapus identitas global.

### tenants · satu bisnis

| Kolom | Tipe dan aturan |
|---|---|
| name, slug | varchar(255), varchar(100) unik global |
| logo, email, phone | varchar(2048)?, varchar(255)?, varchar(30)? |
| country_code, currency_code | char(2)? ISO 3166-1 alpha-2, char(3) ISO 4217 |
| timezone, locale | varchar(64) zona IANA, varchar(10) |
| status | pending_activation (awal), active, suspended |
| plan, is_trial | starter (awal), professional, business, boolean default true |
| plan_ends_on | date?, hari terakhir yang masih berlaku menurut timezone tenant |
| settings, deleted_at | jsonb?, timestamptz? |

`tenants.subdomain` menyimpan alamat situs villa. Domain sendiri disimpan di `website_domains`, satu baris per host. Indeks unik parsial pada `host` berlaku sejak DNS terverifikasi sampai domainnya `failing`. Kolom lama `theme_config` dan `logo` dihapus setelah datanya pindah ke website. Jangan memakai JSON untuk menyimpan hak akses atau ownership.

### tenant_members · hubungan akun dan bisnis

| Kolom | Tipe dan aturan |
|---|---|
| tenant_id, user_id | FK ke tenants dan users |
| is_owner | boolean default false |
| status | active (default), suspended, removed |
| property_access | selected (default), all |
| joined_at | timestamptz |

Unik pada `(tenant_id, user_id)` dan `(tenant_id, id)`. Tambahkan indeks `(user_id, status)` untuk daftar workspace. Gunakan kembali baris yang sama saat mengaktifkan ulang staf.

Indeks unik parsial pada `tenant_id WHERE is_owner = true` membatasi jumlah owner menjadi maksimal satu. Aplikasi memastikan setiap tenant aktif memiliki tepat satu owner aktif dengan akses all. Kunci baris tenant selama aktivasi dan transfer. Tenant yang menunggu aktivasi boleh belum memiliki owner.

### tenant_invitations · undangan sekali pakai

| Kolom | Tipe dan aturan |
|---|---|
| tenant_id, invited_by | FK ke tenants dan users |
| email | varchar(255), dinormalisasi seperti users.email |
| type, role_id | owner dengan role_id NULL atau staff dengan role_id wajib, ditegakkan CHECK |
| token_hash | varchar(64) unik |
| expires_at | timestamptz |
| accepted_at, revoked_at | timestamptz?, tidak boleh keduanya terisi |

Indeks unik parsial pada `tenant_id` untuk `type = 'owner' AND accepted_at IS NULL AND revoked_at IS NULL`. Saat mengirim pengganti, tutup undangan lama dalam transaksi yang sama meskipun sudah kedaluwarsa. [Alur penerimaan](onboarding-flow.md) tetap memeriksa waktu kedaluwarsa.

### properties · lokasi usaha

| Kolom | Tipe dan aturan |
|---|---|
| tenant_id | FK ke tenants |
| code, name, slug | varchar(30), varchar(255), varchar(150) |
| type | villa, hotel, resort, apartment, guest_house, other |
| description, address | text? |
| email, phone | varchar(255)?, varchar(30)? |
| city, province, country_code, postal_code | varchar(100)?, varchar(100)?, char(2)?, varchar(20)? |
| latitude, longitude | decimal(10,7)? masing-masing |
| timezone | varchar(64), disalin dari tenant saat dibuat dan dapat diubah |
| check_in_time, check_out_time | time? lokal properti |
| status | draft, active, inactive |
| settings, deleted_at | jsonb?, timestamptz? |

Unik per tenant untuk masing-masing `code`, `slug` dan `id`. Kode UBD dapat digunakan oleh dua bisnis berbeda.

### property_members · penugasan properti

Simpan `tenant_id`, `tenant_member_id` dan `property_id`. Pasangan `(tenant_member_id, property_id)` harus unik. Hanya akses selected yang membaca penugasan ini.

### Relasi unit dan booking

`units.property_id` bersifat nullable. Indeks dan foreign key komposit `(tenant_id, property_id)` mengacu pada `properties(tenant_id, id)`. Booking mengikuti properti melalui relasi unit. Unit yang belum memiliki lokasi hanya tersedia bagi cakupan `all` di ERP. Struktur ini berada dalam migration awal `create_units_table`. `bookings.locale` menyimpan bahasa tamu, `id` (default) atau `en`, dan ditegakkan CHECK.

### roles dan tabel Spatie

Pertahankan `roles.tenant_id`, `name`, `guard_name`, tambahkan `description text?` dan ULID. Role operasional wajib memiliki tenant. Pertahankan keunikan `(tenant_id, name, guard_name)` dan tambahkan `UNIQUE (tenant_id, id)`.

Gunakan kembali `permissions` global, `role_has_permissions` dan `model_has_roles` dengan team ID tenant. Pivot mengikuti kunci bawaan Spatie. `model_has_permissions` tetap tersedia tanpa pemberian izin langsung pada Phase 1. Lihat [aturan role](roles-and-permissions.md).

### activity_logs · riwayat append-only

| Kolom | Tipe dan aturan |
|---|---|
| tenant_id, property_id, user_id | bigint?, konteks platform boleh tanpa tenant, pelaku sistem boleh tanpa user |
| event | varchar(100), misalnya staff.invited atau admin.tenant_accessed |
| subject_type, subject_id | varchar(255)?, bigint? untuk objek terkait |
| old_values, new_values, metadata | jsonb?, hanya field yang diizinkan |
| ip_address, user_agent | varchar(45)?, text? |

Indeks `(tenant_id, created_at)`, `(tenant_id, property_id, created_at)`, `(created_at, id)` dan `user_id` mendukung pencarian. Foreign key mencegah penghapusan riwayat secara cascade. Trigger pada migration awal menolak UPDATE dan DELETE langsung, serta TRUNCATE pada PostgreSQL.

Perubahan dicatat dalam transaksi yang sama dengan operasi bisnis. `AuditData` membatasi nilai sebelum dan sesudah serta metadata saat menulis dan membaca. ULID objek disimpan di metadata saat tersedia sehingga objek yang telah dihapus tetap dapat dikenali. Isi kontak, kredensial, data tamu, kode booking, token, hash dan isi settings tidak disalin ke rincian perubahan. IP dan keluarga aplikasi klien yang dikenali hanya disimpan secara internal.

Peristiwa mencakup autentikasi, administrasi tenant, undangan, perubahan role dan penugasan, properti, pemetaan unit serta booking. `booking.created` menyimpan sumber dan status awal. `booking.status_changed` menyimpan transisi ERP. `booking.expired` mencatat pembatalan otomatis per booking dengan tenant dan lokasi unit terkait.

## Integritas lintas tenant

Setiap pasangan berikut mereferensikan `(tenant_id, id)` pada tabel tujuan.

| Tabel asal | Kolom bersama tenant_id | Tabel tujuan |
|---|---|---|
| property_members | tenant_member_id | tenant_members |
| property_members | property_id | properties |
| units | property_id | properties |
| tenant_invitations | role_id | roles |
| model_has_roles | role_id | roles |
| activity_logs | property_id | properties |

Jika log memiliki property_id, tenant_id wajib terisi. Untuk pivot polimorfik Spatie, validasi juga membership user di tenant yang sama saat penugasan.

## Kalender OTA

| Tabel | Aturan |
|---|---|
| `calendar_feeds` | Satu baris per unit dan situs, unik kecuali `channel` `other`. `url` terenkripsi dan boleh null. `token` adalah bagian rahasia dari alamat ekspor |
| `calendar_events` | Acara dari situs itu, unik per `uid`. `is_conflict` menandai acara yang berbagi malam dengan booking, dan `handled_at` hanya boleh terisi untuk acara itu |

Malam yang ditutup sebuah acara disimpan di `unit_occupancies` dengan `kind` `external` dan `calendar_event_id`. Satu acara boleh punya beberapa baris, karena booking dan blok didahulukan dan acara hanya menutup malam di sekitarnya. `App\Support\UnitCalendar` membaginya ulang setiap kali acara, booking atau blok melepas malam, setelah mengunci baris tenant.

## Perawatan unit

| Tabel | Aturan |
|---|---|
| `housekeeping_statuses` | Satu baris per unit. Unit tanpa baris berarti `ready`. Check-in menulis `dirty`, dan API menampilkannya sebagai `occupied` selama tamunya belum check-out |
| `maintenance_reports` | Laporan terbuka bila `resolved_at` null. `photo_path` menunjuk ke berkas privat, terpisah dari `media` |

## Permintaan perubahan

`change_requests` menyimpan `area`, `unit_id` opsional, tanggal opsional (keduanya termasuk), isi dan status. `closed_at` terisi untuk semua status selain `open`, dan penolakan wajib disertai `reply`. Hak meminta dan menjawab ditentukan `App\Enums\ChangeRequestArea` dari izin yang sudah ada.

## Fasilitas

| Tabel | Aturan |
|---|---|
| `amenities` | `tenant_id` null dan `key` terisi untuk fasilitas standar, sebaliknya untuk buatan villa. `level` bernilai `property` atau `unit` |
| `property_amenities` | Fasilitas bersama sebuah properti, dengan `show_on_home` |
| `unit_amenities` | Fasilitas sebuah unit |

Daftar standar ditulis di `App\Support\AmenityCatalog` dan diisi migration. Setelah mengubah daftarnya, jalankan `AmenityCatalog::seed()`, yang menambah dan memperbaiki tanpa menghapus. Jangan mengganti `key` yang sudah dipakai. Database tidak dapat membandingkan tenant dan `level` pada `amenity_id`, jadi keduanya diperiksa saat menyimpan. Relasinya bernama `amenityList()`.

## Tagihan tambahan dan deposit

| Tabel | Aturan |
|---|---|
| `services` | Layanan berbayar satu workspace. Nama unik diperiksa saat menyimpan |
| `booking_charges` | Baris tagihan di atas harga kamar. `amount` untuk seluruh baris, dalam mata uang booking. `charged_on` adalah hari dalam masa inap. |
| `booking_deposits` | Entri deposit: `received`, `returned` atau `used`. Tidak pernah diubah. `used` selalu punya `payment_id` dan `note`, yang lain punya `method` |

`Booking::money()` menjumlahkan harga kamar, tagihan, pembayaran dan deposit yang dipegang. `bookings.unsettled_reason` berisi alasan check-out saat masih ada sisa bayar atau deposit.

## Tabel yang fiturnya belum dibuat

Migration dan model di bawah ini sudah ada, tetapi belum ada endpoint, job atau halaman yang memakainya. Semua model memakai `$guarded = ['*']`, jadi kolom diisi lewat kode server. Saat fiturnya dibuat, kolom boleh disesuaikan di migration `create_*` asalnya.

| Bagian | Tabel | Catatan |
|---|---|---|
| Pembayaran online | `cancellation_policies`, `payment_accounts`, `payment_webhooks`, `platform_fees` | `external_id` webhook unik per akun gateway. Booking menyimpan salinan `cancellation_policy` dan `commission_rate` |
| Langganan | `subscriptions`, `subscription_invoices`, `subscription_payments`, `tenant_verifications` | Satu langganan berjalan dan satu pengajuan verifikasi terbuka per tenant |
| Channel manager | `channel_connections`, `channel_unit_mappings`, `channel_reservations` | Reservasi yang bentrok disimpan tanpa `booking_id` |
| Marketplace | `regencies`, `areas`, `area_slugs`, `area_faqs`, `commission_rates`, `marketplace_referrals` | Empat tabel pertama milik platform, tanpa `tenant_id`. `commission_rates.tenant_id` null berarti komisi umum |
| Tamu | `booking_guests`, `online_checkins` | `passport_number` terenkripsi, `token_hash` hanya menyimpan hash |
| Pesan dan ulasan | `message_templates`, `message_logs`, `reviews`, `review_reports` | Baris ulasan dibuat bersama tautannya. Rating, isi dan nama wajib sejak `submitted_at` terisi |

Baris platform di `commission_rates`, seperti di `amenities`, tidak terbaca dalam `TenantScope`. Bacalah dengan `withoutGlobalScope(TenantScope::class)` dan batasi sendiri ke baris platform dan milik tenant. Jangan membuat baris platform ketika `TenantContext` terisi, karena `BelongsToTenant` akan mengisi `tenant_id`.

## Membuat skema dari nol

Selama proyek masih dalam pengembangan awal, setiap migration pembuatan tabel memuat struktur akhirnya. Tidak ada pemindahan data dari skema lama. Gunakan database kosong untuk instalasi baru. Menjalankan migrate pada database yang sudah mencatat migration lama tidak akan memperbarui tabel yang telah dibuat.

Urutan dependensi dimulai dari akun dan tenant, lalu membership, role dan undangan. Properti dan membership harus ada sebelum tabel penugasan. Tabel unit, booking dan pembayaran tetap memiliki constraint masing-masing.

WorkspaceMigrationTest menguji pembuatan skema, seeding, rollback dan pembuatan ulang pada database pengujian. Jalankan juga suite PostgreSQL untuk memeriksa aturan yang tidak tersedia di SQLite.
