# Konvensi API ERP Phase 1

[Arsitektur](architecture.md) · [Konteks tenant](multi-tenancy.md) · [Desain database](database-design.md)

Endpoint yang tersedia memakai prefix `/api` tanpa versi. Kirim Bearer token dan `X-Tenant` berisi slug workspace aktif untuk request ERP.

## Identitas resource

| Penggunaan | Contoh |
|---|---|
| PK dan FK internal | `properties.id = 125`, `properties.tenant_id = 12` |
| Field JSON dan parameter URL resource | `id = "01JQ8K9Z7V4M2T6W3N5X8Y1ABC"` |
| Workspace pada URL frontend | `/bali-luxury/properties/01JQ8K9Z7V4M2T6W3N5X8Y1ABC` |
| Kode operasional properti | `UBD` |

Resource API memetakan ULID ke field `id` bertipe string. Gunakan ULID juga untuk referensi seperti `role_id` yang diterima dari klien. Resolusi menjadi bigint dilakukan di server dalam scope yang sesuai. Jangan mengekspos primary key numerik, `tenant_id`, hash atau token undangan melalui resource. Token autentikasi hanya diberikan melalui respons autentikasi yang sesuai.

Slug workspace unik secara global. Reservasi slug sistem seperti `admin`, `login`, `api` dan `workspaces`. Tautan undangan menggunakan token sekali pakai. ULID undangan saja tidak memberikan hak untuk menerimanya.

## Sesi website marketing

`GET /api/marketing-user` dilayani Nitro console. Hanya origin website marketing yang dikonfigurasi dapat membaca nama pengguna. Nitro memeriksa sesi melalui `GET /api/auth/me` Laravel dan mengembalikan hanya `{ "name": "Ayu" }` atau `{ "name": null }` bila sesi belum terverifikasi. Origin lain atau kosong mendapat 403. Respons bersifat privat dengan `no-store`.

## Authentication dan workspace yang tersedia

Gunakan JSON dan header `Accept: application/json`. Untuk akun yang sudah login, kirim `Authorization: Bearer <token>`. Endpoint autentikasi bersifat global dan mengabaikan `X-Tenant`.

| Method dan path | Input atau akses | Hasil |
|---|---|---|
| POST `/api/auth/register` | `name`, `email`, `token` undangan, `password`, `password_confirmation` | 201, akun baru dan email verifikasi. Membership menunggu penerimaan |
| POST `/api/auth/login` | `email`, `password`, `device_name` dan `remember` opsional | 200, token perangkat, masa berlaku dan profil |
| GET `/api/auth/me` | Bearer | 200, profil dan daftar workspace aktif tanpa token |
| POST `/api/auth/logout` | Bearer | 200, mencabut token perangkat tersebut |
| GET `/api/auth/email/verify/{ulid}/{hash}` | Buka URL bertanda tangan dari email dalam 60 menit | 200, email akun terverifikasi |
| POST `/api/auth/email/verification-notification` | Bearer | 202, kirim ulang jika diperlukan, maksimal 3 kali per menit |
| POST `/api/auth/invitations/accept` | Bearer, email terverifikasi dan `token` undangan | 200, `data` berisi workspace yang diikuti |
| POST `/api/auth/forgot-password` | `email` | 202 untuk semua alamat valid. Akun aktif menerima kode sekali pakai |
| POST `/api/auth/reset-password` | `email`, `token` dari email, `password`, `password_confirmation` | 200, semua token Sanctum akun dicabut |
| GET `/api/erp/workspace` | Bearer, email terverifikasi dan `X-Tenant` berisi slug | 200, akses efektif untuk workspace tersebut |

Password baru membutuhkan 12–72 karakter dan konfirmasi yang sama. Login tetap menerima password lama minimal 8 karakter. Kode reset berlaku 60 menit secara default sesuai pengaturan password broker. Atur `APP_URL` ke URL backend untuk tautan verifikasi dan gunakan mailer pengiriman untuk email sungguhan. Mailer log hanya cocok untuk pengembangan lokal.

### Contoh login

Respons `POST /api/auth/login` memakai field tingkat teratas untuk menjaga kompatibilitas klien.

```json
{
  "user": {
    "id": "01JQ8K9Z7V4M2T6W3N5X8Y1ABD",
    "name": "Sarah",
    "email": "sarah@example.com",
    "email_verified": true,
    "is_super_admin": false
  },
  "token": "<sanctum-token>",
  "expires_at": "2026-12-16T18:00:00.000000Z",
  "workspaces": [
    {"id": "01JQ8K9Z7V4M2T6W3N5X8Y1ABE", "name": "Bali Luxury", "slug": "bali-luxury", "is_owner": false},
    {"id": "01JQ8K9Z7V4M2T6W3N5X8Y1ABF", "name": "Kori Villa", "slug": "kori-villa", "is_owner": true}
  ]
}
```

Token berlaku 8 jam, atau 30 hari bila `remember` bernilai true. Super admin selalu 8 jam. `expires_at` memuat waktu berakhirnya dan tidak diperpanjang oleh pemakaian.

Untuk klien web, token dan waktu kedaluwarsa diproses di Nitro. Alur pemulihan sesi dan percobaan ulang logout dijelaskan di [kontrak console](erp-frontend-contract.md#sesi-console).

### Memilih workspace

Klien dapat membuka satu workspace otomatis atau menampilkan pemilih ketika ada beberapa pilihan. Daftar kosong tetap valid, termasuk untuk super admin tanpa membership. Gunakan slug dari tab aktif untuk setiap request ERP. Token yang sama bisa dipakai pada beberapa tab tanpa endpoint switch.

```http
GET /api/erp/workspace HTTP/1.1
Accept: application/json
Authorization: Bearer <sanctum-token>
X-Tenant: bali-luxury
```

```json
{
  "data": {
    "id": "01JQ8K9Z7V4M2T6W3N5X8Y1ABE",
    "name": "Bali Luxury",
    "slug": "bali-luxury",
    "timezone": "Asia/Makassar",
    "currency_code": "IDR",
    "locale": "id",
    "is_super_admin": false,
    "is_owner": false,
    "roles": ["Villa Manager"],
    "permissions": ["properties.view"],
    "property_access": "selected",
    "property_ids": ["01JQ8K9Z7V4M2T6W3N5X8Y1ABC"],
    "plan": {
      "name": "starter",
      "is_trial": true,
      "ends_on": "2027-01-16",
      "ended": false,
      "limits": {"properties": 1, "units": 3, "staff": 3},
      "usage": {"properties": null, "units": null, "staff": null}
    }
  }
}
```

`plan` dijelaskan di [paket tenant](#paket-tenant). Untuk akses `all`, `property_ids` bernilai null. Untuk `selected`, array kosong berarti tidak ada penugasan. Daftar izin menunjukkan tindakan yang tersedia. Cakupan properti membatasi data yang dapat dibaca dan diubah untuk setiap tindakan. Hak owner dan super admin ditandai secara khusus dan daftar role operasional untuk keduanya kosong.

`timezone`, `currency_code` dan `locale` berasal dari profil tenant. Harga unit dan total booking disimpan sebagai bilangan bulat dalam mata uang tersebut.

## Ringkasan dashboard

`GET /api/erp/dashboard` membutuhkan izin `dashboard.view`. Owner dan super admin selalu memilikinya. Dari role bawaan, hanya `manager` yang memuat izin ini.

```json
{
  "data": {
    "generated_at": "2026-12-15T06:13:04.989067Z",
    "today": [{"timezone": "Asia/Makassar", "date": "2026-12-15"}],
    "properties": {"total": 2, "active": 1},
    "units": {"total": 8, "published": 6},
    "bookings": {
      "pending": 1,
      "arrivals_today": 3,
      "arrivals_waiting": 2,
      "departures_today": 2,
      "departures_waiting": 1,
      "in_house": 4,
      "occupied_units": 5,
      "occupancy_rate": 0.625
    }
  }
}
```

Semua angka mengikuti cakupan properti pengguna. `properties`, `units` dan `bookings` bernilai null bila pengguna tidak memiliki `properties.view`, `units.view` atau `bookings.view`. Hari ini dihitung per zona waktu properti. Unit tanpa properti memakai zona waktu tenant. `today` memuat tanggal lokal tiap zona yang dipakai.

| Field | Definisi |
|---|---|
| `pending` | Booking berstatus `pending`, tanpa batas tanggal |
| `arrivals_today` | Check-in hari ini berstatus `confirmed` atau `checked_in` |
| `arrivals_waiting` | Bagian dari kedatangan hari ini yang masih `confirmed` |
| `departures_today` | Check-out hari ini berstatus `checked_in` atau `completed` |
| `departures_waiting` | Bagian dari keberangkatan hari ini yang masih `checked_in` |
| `in_house` | Booking berstatus `checked_in` |
| `occupied_units` | Unit dengan booking `confirmed` atau `checked_in` yang menginap malam ini |
| `occupancy_rate` | `occupied_units` dibagi seluruh unit dalam cakupan, 0 sampai 1 dengan empat desimal, null tanpa unit |

Pendapatan belum tersedia karena periode dan perlakuan pembatalan belum diputuskan.

## Pengaturan workspace

| Method dan path | Izin | Hasil |
|---|---|---|
| `GET /api/erp/settings` | `settings.view` | Profil bisnis |
| `PATCH /api/erp/settings` | `settings.update` | Ubah sebagian profil |

`data` memuat `id`, `name`, `slug`, `email`, `phone`, `country_code`, `currency_code`, `timezone` dan `locale`. Yang dapat diubah hanya `name`, `email` dan `phone`. `email` dan `phone` menerima null. Field lain menghasilkan `422` dan tetap dikelola super admin. Profil berlaku untuk semua properti, jadi staf memerlukan cakupan `all` untuk mengubahnya. Tanpa itu hasilnya `403`. Log mencatat `tenant.updated` tanpa isi email dan telepon. Rekening untuk tamu diatur lewat [endpoint tersendiri](#rekening-transfer).

## Request properti

```http
GET /api/erp/properties/01JQ8K9Z7V4M2T6W3N5X8Y1ABC HTTP/1.1
Accept: application/json
Authorization: Bearer <sanctum-token>
X-Tenant: bali-luxury
```

```json
{
  "data": {
    "id": "01JQ8K9Z7V4M2T6W3N5X8Y1ABC",
    "name": "Villa Ubud",
    "code": "UBD",
    "status": "active"
  }
}
```

| Method | Path relatif terhadap prefix API | Izin staf |
|---|---|---|
| GET | `/erp/properties` | properties.view |
| POST | `/erp/properties` | properties.create |
| GET | `/erp/properties/{ulid}` | properties.view |
| PATCH | `/erp/properties/{ulid}` | properties.update |
| DELETE | `/erp/properties/{ulid}` | properties.delete |
| GET | `/erp/staff/{member}/properties` | staff.view |
| PUT | `/erp/staff/{member}/properties` | staff.update |
| DELETE | `/erp/staff/{member}` | staff.remove |
| PUT | `/erp/units/{unit}/property` | Khusus owner dan super admin |
| POST | `/erp/units` | units.create |
| PATCH | `/erp/units/{unit}` | units.update |
| DELETE | `/erp/units/{unit}` | units.delete |

### Profil dan pencarian

Contoh body `POST /api/erp/properties`

```json
{
  "name": "Villa Ubud",
  "code": "UBD",
  "slug": "villa-ubud",
  "type": "villa",
  "check_in_time": "14:00",
  "check_out_time": "11:00"
}
```

Empat field pertama wajib. Lihat [kolom profil](database-design.md#properties--lokasi-usaha) untuk tipe, kontak, alamat dan koordinat. Waktu lokal memakai `HH:mm`. Tanpa nilai eksplisit, status awal `draft` dan zona waktu disalin dari tenant. Gunakan `PATCH` untuk perubahan parsial, termasuk status `active` atau `inactive`. Status ini tidak mengubah publikasi unit secara otomatis.

Daftar mendukung `search` pada nama, kode dan slug, serta filter `status` dan `type`. Pencarian dan jumlah hasil mengikuti penugasan pengguna. Penghapusan mengarsipkan properti dan menghapus penugasan. Kode dan slug tetap dicadangkan. Properti yang masih memiliki unit menghasilkan `409`.

### Penugasan lokasi

Gunakan ULID membership dari `GET /api/erp/staff` sebagai `{member}`. Kirim body berikut melalui `PUT /api/erp/staff/{member}/properties` untuk mengganti seluruh penugasan tanpa mengganti role.

```json
{
  "property_access": "selected",
  "property_ids": ["01JQ8K9Z7V4M2T6W3N5X8Y1ABC"]
}
```

Kirim `{"property_access":"selected","property_ids":[]}` untuk mencabut seluruh akses lokasi. Kirim `{"property_access":"all"}` untuk mencakup semua lokasi sekarang dan mendatang. Respons `GET` dan `PUT` memuat `data.id` milik membership, `property_access` dan `property_ids`. Pergantian ke `all` membersihkan penugasan eksplisit dan mengembalikan `property_ids` bernilai null.

### Mengeluarkan staf

`DELETE /api/erp/staff/{member}` tanpa body mengeluarkan staf dari workspace dan menghasilkan `204`. Role, penugasan lokasi dan membership di workspace itu dicabut. Akun global, token dan membership di workspace lain tidak berubah. Owner, super admin dan diri sendiri menghasilkan `403`. Staf tanpa akses penuh hanya dapat mengeluarkan anggota yang izin dan lokasinya berada dalam wewenangnya. Anggota yang sudah keluar menghasilkan `404`. Undangan baru ke email yang sama mengaktifkan kembali membership tanpa role dan lokasi lama. Log aktivitas mencatat `staff.removed`.

### Unit dan booking

Contoh body `POST /api/erp/units`

```json
{
  "name": "Kamar Taman",
  "slug": "kamar-taman",
  "base_price": 750000,
  "max_guests": 2,
  "amenity_ids": ["01JQ8K9Z7V4M2T6W3N5X8Y1ABP"],
  "is_published": true,
  "property_id": "01JQ8K9Z7V4M2T6W3N5X8Y1ABC"
}
```

`name`, `slug` dan `base_price` wajib. `base_price` berupa bilangan bulat tanpa desimal. `max_guests` 1 sampai 100 dengan nilai bawaan 2. `amenity_ids` berisi ID dari [daftar fasilitas](#fasilitas). `description` opsional. Slug unik per tenant. `property_id` opsional bagi pengguna dengan cakupan `all` dan wajib bagi staf `selected`, yang hanya boleh memilih properti dalam penugasannya. Properti di luar cakupan atau milik tenant lain menghasilkan `422` pada `property_id`. Respons `201` memakai `UnitResource`.

`PATCH /api/erp/units/{unit}` menerima field yang sama kecuali `property_id`. Unit di luar cakupan menghasilkan `404`. Perubahan `base_price` tidak mengubah total booking yang sudah ada. `DELETE /api/erp/units/{unit}` menghapus unit secara permanen dan menghasilkan `204`. Unit yang sudah memiliki booking menghasilkan `409`. Gunakan `is_published: false` untuk menyembunyikannya dari website.

Kirim `{"property_id":"01JQ8K9Z7V4M2T6W3N5X8Y1ABC"}` ke `PUT /api/erp/units/{unit}/property` untuk mengaitkan unit yang belum dipetakan. Parameter unit mengikuti ID numerik endpoint lama. Riwayat booking mengikuti lokasi unit. Pengulangan lokasi yang sama diperbolehkan, pemindahan ke properti lain menghasilkan `409`.

Resource ERP unit dan booking memuat `property_id` berupa ULID atau null. Kedua daftar menerima `filter[property_id]`. Staf `selected` tidak melihat unit tanpa lokasi atau booking unit tersebut. Detail dan perubahan status di luar cakupan menghasilkan `404`. Pembuatan booking untuk unit yang tidak tersedia menghasilkan `422` pada `unit_id`. Booking publik memvalidasi tanggal check-in menurut zona waktu properti, dengan `Asia/Makassar` sebagai nilai cadangan bagi unit tanpa lokasi.

### Email booking

Hanya booking dari website villa yang mengirim email. Booking yang dicatat staf lewat ERP tidak mengirim apa pun.

| Kejadian | Penerima |
|---|---|
| `POST /api/public/bookings` berhasil | Tamu dan owner aktif. Email owner memuat batas waktu konfirmasi menurut zona waktu properti |
| Booking dikonfirmasi | Tamu |
| Booking dibatalkan staf atau batal otomatis setelah 60 menit | Tamu |

Email tamu memakai bahasa booking. Kirim `locale` bernilai `id` atau `en` saat membuat booking publik maupun ERP. Tanpa nilai, booking memakai `id`. Website villa mengirim bahasa halaman, staf memilihnya di formulir ERP. Balasan tamu menuju email properti, atau email tenant bila properti tidak memilikinya. Pengiriman memerlukan queue worker dan pembatalan otomatis memerlukan scheduler. Isi `FRONTEND_URL` agar email owner memiliki tombol ke console.

Batas untuk booking publik

- 5 booking per kotak masuk tamu per jam, lalu `429`. Permintaan yang ditolak tidak dihitung. Alias `nama+x@` dan titik pada alamat Gmail dihitung sebagai kotak yang sama.
- 5 booking per IP pengunjung per jam di satu workspace, lalu `429`. Satu jaringan IPv6 `/64` dihitung sebagai satu pengunjung.
- Maksimal 90 malam dan check-in paling jauh 2 tahun ke depan. Selebihnya `422` pada `check_out` atau `check_in`. Booking ERP tidak dibatasi.
- Owner menerima maksimal 10 email booking baru per jam per workspace. Semua booking tetap tampil di ERP.

`guest_name` booking publik serta nama tenant, properti dan unit menolak alamat web dengan `422`. Teks tersebut juga dipisah saat ditampilkan di email supaya tidak menjadi tautan.

### Filter booking

Booking ERP juga memuat `unit_name`, `locale`, `internal_note`, `nightly_rates`, `currency_code`, `payment` dan `transfer_proof`. `GET /api/erp/bookings` menerima filter berikut, yang dapat digabung.

| Filter | Hasil |
|---|---|
| `filter[status]` | Satu atau beberapa status dipisah koma |
| `filter[unit_id]` | Booking pada unit tersebut |
| `filter[check_in_from]` dan `filter[check_in_to]` | Tanggal check-in dalam rentang |
| `filter[stay_from]` dan `filter[stay_to]` | Tamu berada di unit pada rentang tersebut, termasuk yang datang sebelumnya. Hari check-in dan check-out ikut dihitung |

Tanggal memakai `YYYY-MM-DD` dan kedua batas termasuk. Untuk kalender, kirim tanggal pertama dan terakhir bulan sebagai `stay_from` dan `stay_to` beserta status yang ditampilkan. Tanpa filter status, booking yang dibatalkan ikut muncul.

Daftar unit, staf, undangan dan role menerima `search` (1–100 karakter, tidak membedakan huruf besar dan kecil) yang dicocokkan di server sebelum pagination. Unit mencari pada nama dan slug, staf pada nama dan email akun, undangan pada email, role pada nama dan deskripsi. Daftar unit juga menerima `filter[is_published]` bernilai `1` atau `0`. Hasil dan `meta.total` tetap mengikuti cakupan properti pengguna.

Gunakan Eloquent API Resource dengan field eksplisit dan pembungkus `data`. Untuk daftar, terapkan scope sebelum pagination. Sertakan `links` dan `meta`. Default 20 hasil per halaman, `per_page` 1–100, urutan stabil berdasarkan ID internal.


`filter[search]` mencari pada nama tamu, email, telepon dan kode booking, tanpa membedakan huruf besar dan kecil, paling panjang 100 karakter. `filter[guest_email]` mengembalikan semua booking satu tamu dan dipakai untuk riwayat menginapnya. Email tamu disimpan dalam huruf kecil.

### Mengubah reservasi

| Method | Path relatif terhadap prefix API | Izin staf |
|---|---|---|
| PATCH | `/erp/bookings/{id}` | bookings.update |
| GET | `/erp/guests` | bookings.view |

`PATCH /api/erp/bookings/{id}` mengubah reservasi di tempat, jadi kode booking tamu tidak berubah. Kirim hanya field yang berubah: `check_in`, `check_out`, `unit_id`, `guests`, `guest_name`, `guest_email`, `guest_phone`, `locale` dan `internal_note`. Field lain seperti `status` dan `total_price` diabaikan. Respons memakai resource booking ERP.

```json
{
  "check_in": "2026-12-11",
  "check_out": "2026-12-14",
  "unit_id": 15,
  "internal_note": "Datang malam, sudah transfer"
}
```

Saat tanggal atau unit berubah, total dihitung ulang seperti dijelaskan di [harga dan minimal menginap](#harga-dan-minimal-menginap), dan tanggal lama langsung dibuka. Perubahan lain tidak menyentuh total. `internal_note` hanya untuk staf, paling panjang 2000 karakter, dapat diisi juga saat `POST /api/erp/bookings`, dan tidak pernah muncul di respons publik.

| Keadaan | Respons |
|---|---|
| Tanggal atau unit tujuan sudah terisi booking atau blok | `409`, `errors.check_in` |
| Reservasi `completed` atau `cancelled`, selain mengubah `internal_note` | `409` |
| Reservasi `pending` dari website yang batas waktunya sudah lewat | `409` |
| Mengubah `check_in` setelah tamu check-in | `422` pada `check_in` |
| `check_out` tidak setelah `check_in` | `422` pada `check_out` |
| Unit tujuan di luar cakupan atau milik tenant lain | `422` pada `unit_id` |
| Jumlah tamu melebihi kapasitas unit | `422` pada `guests` |
| Reservasi di luar cakupan atau milik tenant lain | `404` |

Log mencatat `booking.updated` dengan nilai lama dan baru untuk `check_in`, `check_out`, `unit`, `guests` dan `total_price`, serta nama field yang berubah. Nama, email, telepon tamu dan isi catatan tidak masuk log. Tamu tidak dikirimi email saat reservasi diubah.

`GET /api/erp/guests` mendaftar tamu dari reservasi yang boleh dilihat pengguna, satu baris per email, dengan pagination dan `search` pada nama, email atau telepon. Tamu tidak mempunyai akun maupun ID.

```json
{
  "data": [
    {
      "email": "ayu@example.com",
      "name": "Ayu Lestari",
      "phone": "+62811111111",
      "bookings": 3,
      "stays": 2,
      "last_check_in": "2026-12-10"
    }
  ]
}
```

`name` dan `phone` diambil dari reservasi terbaru. `bookings` menghitung semua reservasi, `stays` hanya yang `confirmed`, `checked_in` atau `completed`. Urutan dari tamu dengan reservasi terbaru. Riwayat satu tamu diambil lewat `GET /api/erp/bookings?filter[guest_email]=...`.

Booking dari website villa (`POST /api/public/bookings`) kini mewajibkan `guest_phone`, 6 sampai 30 karakter. Booking yang dicatat staf tetap boleh tanpa telepon.

### Pembayaran manual

KoriStay hanya mencatat uang yang diterima villa. Uangnya sendiri tidak lewat KoriStay. Setiap booking menyimpan `currency_code` tenant saat dipesan, dan pembayarannya memakai mata uang itu.

| Method | Path relatif terhadap prefix API | Izin staf |
|---|---|---|
| GET | `/erp/bookings/{id}/payments` | payments.view |
| POST | `/erp/bookings/{id}/payments` | payments.record |
| POST | `/erp/bookings/{id}/refunds` | payments.refund |

```json
{
  "amount": 300000,
  "method": "cash",
  "paid_at": "2026-12-01T10:00:00+08:00",
  "note": "DP di villa"
}
```

`amount` bilangan bulat tanpa desimal. `method` bernilai `cash` atau `bank_transfer`. `paid_at` opsional, tidak boleh di masa depan, tanpa nilai memakai waktu sekarang. `note` opsional untuk pembayaran dan wajib untuk refund sebagai alasannya, paling panjang 500 karakter. Respons `201` memuat entri dan ringkasan terbaru.

```json
{
  "data": {
    "id": "01JQ8K9Z7V4M2T6W3N5X8Y1ABH",
    "kind": "payment",
    "method": "cash",
    "amount": 300000,
    "currency_code": "IDR",
    "status": "paid",
    "paid_at": "2026-12-01T02:00:00.000000Z",
    "note": "DP di villa",
    "recorded_by": {"id": "01JQ8K9Z7V4M2T6W3N5X8Y1ABD", "name": "Sarah"},
    "created_at": "2026-12-01T03:00:00.000000Z"
  },
  "summary": {
    "total_price": 1000000,
    "currency_code": "IDR",
    "charges": 0,
    "paid": 300000,
    "refunded": 0,
    "balance_due": 700000,
    "deposit_held": 0,
    "status": "partial"
  }
}
```

`kind` bernilai `payment` atau `refund`. `summary.status` bernilai `unpaid`, `partial`, `paid`, atau `refunded` bila semua yang dibayar sudah dikembalikan. `GET` mengembalikan seluruh entri dari yang terlama beserta `summary`. `summary.charges` adalah jumlah [tagihan tambahan](#layanan-dan-tagihan-tambahan), dan `balance_due` serta `status` sudah menghitungnya. `deposit_held` adalah [deposit](#deposit-jaminan-dan-check-out) yang masih dipegang villa. Pembayaran dari potongan deposit punya `method` `deposit` dan tidak bisa dikirim lewat endpoint ini. Resource booking ERP memuat ringkasan yang sama tanpa `total_price` dan `currency_code` di `data.payment`, juga pada daftar.

Entri tidak dapat diubah atau dihapus. Kesalahan dikoreksi dengan entri refund. Mencatat pembayaran tidak mengubah status booking.

| Keadaan | Respons |
|---|---|
| Pembayaran melebihi sisa tagihan | `422` pada `amount` |
| Refund melebihi yang sudah dibayar dikurangi refund sebelumnya | `422` pada `amount` |
| Pembayaran untuk booking `cancelled` | `409`. Refund tetap boleh |
| Booking di luar cakupan atau milik tenant lain | `404` |

Log mencatat `payment.recorded` dan `payment.refunded` dengan jumlah dan metode, tanpa isi catatan.

### Rekening transfer

Owner mencantumkan rekening yang dituju tamu website. Daftarnya berlaku untuk seluruh workspace dan paling banyak 5 rekening.

| Method | Path relatif terhadap prefix API | Akses |
|---|---|---|
| GET | `/erp/bank-accounts` | settings.view |
| POST | `/erp/bank-accounts` | Khusus owner |
| PATCH | `/erp/bank-accounts/{ulid}` | Khusus owner |
| DELETE | `/erp/bank-accounts/{ulid}` | Khusus owner |

Super admin dan staf dengan `settings.update` mendapat `403` saat mengubah, karena rekening menentukan ke mana uang tamu dikirim.

```json
{
  "bank_name": "BCA",
  "account_number": "7710 2238 41",
  "account_holder": "PT Rumah Sawah"
}
```

Kirim `account_number` sebagai teks supaya nol di depan tidak hilang. Spasi, titik dan tanda hubung dibuang, lalu tersisa 6 sampai 20 angka. `bank_name` dan `account_holder` paling panjang 100 karakter dan tidak boleh berisi alamat web. `PATCH` menerima sebagian field. Respons memuat field yang sama ditambah `id`, `created_at` dan `updated_at`. Daftarnya tanpa pagination. Rekening keenam menghasilkan `409`.

Log mencatat `bank_account.created`, `bank_account.updated` dan `bank_account.deleted` dengan `bank_name` dan `account_ending`, yaitu empat angka terakhir. Nomor lengkap dan nama pemilik tidak masuk log.

Resource booking publik memuat dua field untuk menampilkannya kepada tamu. Keduanya tidak ada di resource ERP.

```json
{
  "timezone": "Asia/Makassar",
  "bank_accounts": [
    {"bank_name": "BCA", "account_number": "7710223841", "account_holder": "PT Rumah Sawah"}
  ]
}
```

`bank_accounts` terisi hanya selama transfer masih berguna: booking dari website berstatus `pending`, batas waktunya belum lewat, dan tidak ada bukti yang menunggu jawaban. Setelah bukti ditolak daftarnya terisi lagi. Selain itu, atau bila villa belum mencantumkan rekening, nilainya daftar kosong. `timezone` adalah zona waktu properti, dengan `Asia/Makassar` sebagai cadangan. Pakai untuk menampilkan `expires_at` sebagai jam villa, sama seperti di email.

Email booking yang masih menunggu memuat jumlah, rekening dan batas waktunya. Email penolakan bukti memuat rekening sebagai rujukan saja. Tamu bisa jadi sudah membayar, jadi jangan meminta jumlah penuh lagi setelah bukti ditolak.

### Bukti transfer

Tamu yang memesan lewat website villa mengirim bukti transfer sebelum batas satu jam habis. Sejak itu booking tetap `pending` dan menahan tanggalnya sampai staf menjawab, tanpa batal otomatis.

| Method | Path relatif terhadap prefix API | Akses |
|---|---|---|
| POST | `/public/bookings/transfer-proof` | Tanpa login, `X-Tenant` wajib, 10 kali per menit per pengunjung |
| GET | `/erp/bookings/{id}/transfer-proofs` | payments.view |
| GET | `/erp/transfer-proofs/{ulid}/file` | payments.view |
| POST | `/erp/transfer-proofs/{ulid}/accept` | payments.record dan bookings.update |
| POST | `/erp/transfer-proofs/{ulid}/reject` | payments.record dan bookings.update |

Unggahan memakai `multipart/form-data` dengan `booking_code`, `guest_email` dan `file`. Kode dan email harus cocok, seperti pada lookup. File berupa JPG, PNG, WebP atau PDF, paling besar 5 MB. Jenisnya dibaca dari isi file. Respons `201` memakai resource booking publik.

Resource booking publik memuat `currency_code` dan `transfer_proof`, yang bernilai null sebelum ada bukti. Rekening tujuannya dijelaskan di [rekening transfer](#rekening-transfer).

```json
{
  "transfer_proof": {
    "status": "rejected",
    "submitted_at": "2026-12-01T03:10:00.000000Z",
    "reject_reason": "amount_mismatch",
    "reject_message": "Kurang Rp100.000"
  }
}
```

`status` bernilai `submitted`, `accepted` atau `rejected`. Di resource booking ERP objek yang sama juga memuat `id` bukti dan `overdue`, yang bernilai true setelah bukti menunggu 24 jam. `GET /api/erp/bookings?filter[transfer_proof]=waiting` mendaftar booking yang buktinya menunggu jawaban. `data.bookings.proofs_waiting` di ringkasan dashboard memuat jumlahnya.

| Keadaan saat mengunggah | Respons |
|---|---|
| Kode atau email tidak cocok, atau booking milik tenant lain | `404` |
| Booking bukan dari website, atau sudah tidak `pending` | `409` |
| Batas waktu booking sudah lewat | `409` |
| Masih ada bukti yang menunggu jawaban | `409` |
| File bukan gambar atau PDF, atau lebih dari 5 MB | `422` pada `file` |

`POST .../accept` menerima `amount` opsional. Tanpa nilai, seluruh sisa tagihan dicatat. Bukti menjadi `accepted`, pembayaran `bank_transfer` tercatat, booking menjadi `confirmed`, dan tamu menerima email konfirmasi. `POST .../reject` mewajibkan `reason` bernilai `funds_not_received`, `amount_mismatch`, `unreadable` atau `other`, dengan `message` opsional sampai 500 karakter. Tamu menerima alasan dan pesan itu lewat email dalam bahasa booking, dan mendapat 60 menit untuk mengirim bukti baru. Lewat itu booking batal otomatis. Bukti yang sudah dijawab atau booking yang sudah tidak `pending` menghasilkan `409`.

`GET .../file` mengirim file apa adanya dengan jenis yang sudah diperiksa, `X-Content-Type-Options: nosniff`, kebijakan `sandbox` dan `Cache-Control: private, no-store`. File disimpan di disk privat dan tidak punya URL publik. Tampilkan lewat Nitro, jangan sebagai halaman.

Bukti yang menunggu lebih dari 24 jam mengirim satu email pengingat ke owner. Booking tidak dibatalkan karena staf terlambat. Pengingat memerlukan scheduler (`bookings:remind-transfer-proofs`, tiap jam) dan queue worker. Log mencatat `proof.submitted`, `proof.accepted` dan `proof.rejected`.

### Harga dan minimal menginap

Harga satu malam diambil dari yang pertama berlaku: tanggal khusus, lalu musim, lalu harga unit. Malam Jumat dan Sabtu memakai harga akhir pekan bila diisi. Website villa, staf dan kutipan memakai perhitungan yang sama di Laravel. Booking menyimpan harga tiap malamnya, jadi perubahan harga hanya berlaku untuk booking baru.

Unit menerima dua field baru lewat `POST` dan `PATCH /erp/units`: `weekend_price` (bilangan bulat atau null, null berarti sama dengan `base_price`) dan `min_nights` (1 sampai 365, bawaan 1). Keduanya ikut tampil di resource unit, termasuk yang publik.

| Method | Path relatif terhadap prefix API | Izin staf |
|---|---|---|
| GET | `/erp/units/{unit}/rates` | units.view |
| POST | `/erp/units/{unit}/rates` | units.update |
| PATCH | `/erp/unit-rates/{ulid}` | units.update |
| DELETE | `/erp/unit-rates/{ulid}` | units.update |
| GET | `/erp/units/{unit}/quote` dan `/erp/units/{unit}/prices` | units.view |
| GET | `/public/units/{unit}/quote` dan `/public/units/{unit}/prices` | Tanpa login, `X-Tenant` wajib, hanya unit yang tayang |

```json
{
  "kind": "season",
  "name": "Natal dan Tahun Baru",
  "start_date": "2026-12-20",
  "end_date": "2026-12-31",
  "price": 900000,
  "weekend_price": 1100000,
  "min_nights": 3
}
```

`kind` bernilai `season` atau `special` dan tidak dapat diubah setelah dibuat. `start_date` dan `end_date` adalah malam pertama dan malam terakhir yang memakai harga itu, keduanya termasuk. Ini berbeda dari blok tanggal dan `check_out`, yang tanggal akhirnya tidak ikut. `weekend_price` dan `min_nights` opsional. Dua musim pada unit yang sama tidak boleh berbagi malam, begitu juga dua tanggal khusus. Tanggal khusus boleh berada di dalam musim dan mengalahkannya. Bentrok menghasilkan `409` dengan `errors.start_date`. Respons memuat field yang sama ditambah `id` dan `unit_id`.

Minimal menginap mengikuti hari kedatangan: tanggal khusus, lalu musim, lalu unit. Tamu yang datang sebelum musim memakai minimal biasa walau menginap sampai ke dalam musim. Booking dari website villa yang lebih pendek menghasilkan `422` pada `check_out`. Staf tetap dapat mencatat masa inap yang lebih pendek.

`GET .../quote?check_in=2026-12-23&check_out=2026-12-27` menghitung satu masa inap.

```json
{
  "data": {
    "unit_id": 12,
    "check_in": "2026-12-23",
    "check_out": "2026-12-27",
    "currency_code": "IDR",
    "nights": [
      {"date": "2026-12-23", "price": 900000},
      {"date": "2026-12-24", "price": 1500000},
      {"date": "2026-12-25", "price": 1500000},
      {"date": "2026-12-26", "price": 1100000}
    ],
    "total_price": 5000000,
    "min_nights": 3,
    "meets_min_nights": true
  }
}
```

`GET .../prices?from=2026-12-19&to=2026-12-25` memberi harga tiap tanggal untuk kalender, kedua batas termasuk, paling panjang 400 hari. `data.days` berisi `date`, `price`, `weekend` dan `min_nights` untuk tamu yang datang hari itu. Kutipan dan kalender tidak memeriksa ketersediaan. Gunakan endpoint ketersediaan untuk itu.

Resource booking ERP memuat `nightly_rates`, daftar `date` dan `price` tiap malam. Saat reservasi diubah, malam yang tetap di unit yang sama mempertahankan harganya, malam baru memakai harga hari ini, dan pindah unit menghitung ulang semua malam. Log mencatat `rate.created`, `rate.updated` dan `rate.deleted`.

### Ketersediaan dan blok tanggal

Booking yang masih menahan tanggal (`pending`, `confirmed`, `checked_in`), blok manual dan [kalender OTA](#kalender-ota-ical) disimpan sebagai rentang di satu tabel, `unit_occupancies`. PostgreSQL menolak dua rentang yang bertabrakan pada unit yang sama, dari jalur mana pun. Rentang booking dibuat, digeser dan dilepas otomatis mengikuti status booking. Tanggal akhir tidak ikut terisi, sama seperti `check_out`, jadi rentang lain boleh mulai pada hari itu.

| Method | Path relatif terhadap prefix API | Izin staf |
|---|---|---|
| GET | `/erp/availability-blocks` | bookings.view |
| POST | `/erp/availability-blocks` | availability.manage |
| PATCH | `/erp/availability-blocks/{ulid}` | availability.manage |
| DELETE | `/erp/availability-blocks/{ulid}` | availability.manage |
| GET | `/public/units/{unit}/availability` | Tanpa login, `X-Tenant` wajib |

Owner dan super admin memiliki `availability.manage`. Dari role bawaan, hanya `manager` yang memuatnya.

```json
{
  "unit_id": 12,
  "start_date": "2026-12-10",
  "end_date": "2026-12-13",
  "reason": "maintenance",
  "note": "Ganti pompa kolam"
}
```

Contoh di atas menutup malam 10, 11 dan 12 Desember. `end_date` adalah hari pertama unit tersedia lagi. `reason` bernilai `maintenance`, `owner_use` atau `other`. `note` opsional, maksimal 500 karakter. Satu blok paling lama 366 malam. `PATCH` menerima `start_date`, `end_date`, `reason` dan `note`. Unit blok tidak dapat diganti. Hapus blok lalu buat yang baru.

```json
{
  "data": {
    "id": "01JQ8K9Z7V4M2T6W3N5X8Y1ABG",
    "kind": "block",
    "channel": null,
    "unit_id": 12,
    "unit_name": "Kamar Taman",
    "property_id": "01JQ8K9Z7V4M2T6W3N5X8Y1ABC",
    "start_date": "2026-12-10",
    "end_date": "2026-12-13",
    "reason": "maintenance",
    "note": "Ganti pompa kolam",
    "created_at": "2026-12-01T03:00:00.000000Z",
    "updated_at": "2026-12-01T03:00:00.000000Z"
  }
}
```

`kind` bernilai `block` untuk blok manual dan `external` untuk rentang dari kalender luar, yang hanya dapat dibaca. `channel` berisi situs asalnya, dan `null` untuk blok manual. Daftar menerima `filter[unit_id]`, `filter[property_id]`, `filter[from]` dan `filter[to]`. Kedua batas tanggal termasuk, jadi untuk kalender kirim tanggal pertama dan terakhir yang ditampilkan. Hasil mengikuti cakupan properti pengguna dan diurutkan menurut tanggal mulai.

| Keadaan | Respons |
|---|---|
| Tanggal bertabrakan dengan booking atau blok lain | `409`, `errors.start_date` |
| Booking pada malam yang diblok, dari website maupun ERP | `409`, `errors.check_in` |
| Unit di luar cakupan atau milik tenant lain | `422` pada `unit_id` |
| Blok di luar cakupan, milik tenant lain, atau bukan blok manual | `404` |
| Tanggal akhir tidak setelah tanggal mulai, atau lebih dari 366 malam | `422` pada `end_date` |

Booking yang dibatalkan, selesai atau kedaluwarsa langsung membuka tanggalnya. Log aktivitas mencatat `block.created`, `block.updated` dan `block.deleted` dengan tanggal dan alasan, tanpa isi catatan.

`GET /api/public/units/{unit}/availability?from=2026-12-01&to=2026-12-31` dipakai website villa sebelum tamu memesan. Kedua parameter wajib dan rentangnya paling panjang 400 hari. Unit yang tidak tayang menghasilkan `404`.

```json
{
  "data": {
    "unit_id": 12,
    "from": "2026-12-01",
    "to": "2026-12-31",
    "unavailable": [
      {"start_date": "2026-12-10", "end_date": "2026-12-13"},
      {"start_date": "2026-12-20", "end_date": "2026-12-22"}
    ]
  }
}
```

Respons hanya memuat rentang, tanpa penyebab, tamu maupun catatan. Booking `pending` ikut tercantum sampai dikonfirmasi atau kedaluwarsa.

### Kalender OTA (iCal)

Setiap unit bisa disambungkan ke kalendernya di situs lain. Satu sambungan berlaku untuk satu unit dan satu situs, dan bekerja dua arah:

- `export_url` ditempel pemilik di OTA, supaya OTA menutup malam yang terisi di KoriStay.
- `url` adalah alamat kalender dari OTA. KoriStay membacanya setiap 30 menit dan menutup malamnya di website, ERP dan kalender.

Tiap situs mendapat `export_url` sendiri. Isinya booking, blok dan malam dari situs lain, tetapi tidak pernah malam yang berasal dari situs itu sendiri. Bila tercampur, malam yang sudah dibatalkan bisa saling menutup terus.

| Method | Path relatif terhadap prefix API | Izin staf |
|---|---|---|
| GET | `/erp/calendar-feeds` | availability.manage |
| POST | `/erp/calendar-feeds` | availability.manage |
| PATCH | `/erp/calendar-feeds/{ulid}` | availability.manage |
| DELETE | `/erp/calendar-feeds/{ulid}` | availability.manage |
| POST | `/erp/calendar-feeds/{ulid}/sync` | availability.manage |
| POST | `/erp/calendar-feeds/{ulid}/link` | availability.manage |
| GET | `/erp/calendar-events` | bookings.view |
| POST | `/erp/calendar-events/{ulid}/handle` | availability.manage |
| GET | `/public/ical/{token}.ics` | Tanpa login. Siapa pun yang punya alamatnya |

Semuanya mengikuti cakupan properti pengguna. Tersedia di semua paket.

```json
{"unit_id": 12, "channel": "airbnb", "url": "https://www.airbnb.com/calendar/ical/CONTOH.ics?s=CONTOH"}
```

`channel` bernilai `airbnb`, `booking_com`, `agoda`, `vrbo` atau `other`. Satu unit punya satu sambungan per situs, dan `other` boleh lebih dari satu. Batasnya 10 sambungan per unit. `url` boleh `null`, karena sebagian situs baru memberi alamatnya setelah menerima `export_url`. `PATCH` hanya menerima `url`, dan `null` menghentikan pembacaan serta membuka malam dari situs itu.

```json
{
  "data": {
    "id": "01JQ8K9Z7V4M2T6W3N5X8Y1ABH",
    "unit_id": 12,
    "unit_name": "Kamar Taman",
    "property_id": "01JQ8K9Z7V4M2T6W3N5X8Y1ABC",
    "channel": "airbnb",
    "import_host": "www.airbnb.com",
    "export_url": "https://api.example.com/api/public/ical/CONTOHTOKEN.ics",
    "checked_at": "2026-12-01T03:00:00.000000Z",
    "last_synced_at": "2026-12-01T03:00:00.000000Z",
    "error": null,
    "read_at": null,
    "conflicts": 0,
    "created_at": "2026-12-01T03:00:00.000000Z"
  }
}
```

- `import_host` hanya nama situsnya. Alamat lengkap tidak pernah dikirim kembali, karena siapa pun yang memilikinya bisa membaca kalender itu.
- `checked_at` adalah percobaan terakhir dan `last_synced_at` pembacaan terakhir yang berhasil.
- `read_at` adalah saat terakhir `export_url` dibaca. `null` berarti belum pernah, jadi alamatnya mungkin belum ditempel di OTA.
- `conflicts` adalah jumlah bentrok yang belum ditangani.

`error` menjelaskan pembacaan terakhir:

| `error` | Arti |
|---|---|
| `not_found` | Situs itu tidak mengenal alamatnya lagi. Minta pemilik menyalin alamat baru |
| `unreachable` | Situs itu tidak menjawab. Dicoba lagi otomatis |
| `invalid` | Jawabannya bukan kalender yang utuh |
| `incomplete` | Terbaca, tetapi ada acara berulang atau tanpa tanggal yang dilewati |

Saat pembacaan gagal, malam yang sudah terbaca tetap tertutup. Bila gagal lebih dari 6 jam, owner mendapat satu email.

`POST` dan `PATCH` membaca kalendernya sebelum menyimpan, jadi jawabannya bisa beberapa detik. Alamat yang salah langsung dijawab `422` pada `url`:

- bukan `https`, memakai alamat IP, port lain atau nama pengguna, atau mengarah ke jaringan privat
- tidak bisa dibaca atau bukan kalender
- kalender KoriStay sendiri, atau sudah dipakai sambungan lain di workspace

| Keadaan lain | Respons |
|---|---|
| Unit di luar cakupan | `422` pada `unit_id` |
| Situs itu sudah tersambung di unit ini | `422` pada `channel` |
| Sudah 10 sambungan | `409` |
| `sync` pada sambungan tanpa `url` | `409` |
| Lebih dari 10 kali menambah, mengubah atau `sync` per menit | `429` |

`sync` membaca sekarang dan menjawab `200` juga bila gagal, dengan alasan di `error`. `link` mengganti `export_url`. Alamat lama langsung mati, jadi alamat baru harus ditempel lagi di OTA.

#### Acara dan bentrok

`GET /erp/calendar-events` mendaftar acara yang belum lewat, menurut tanggal mulai. Filternya `filter[status]` (`conflict` atau `handled`), `filter[feed_id]`, `filter[unit_id]` dan `filter[property_id]`.

```json
{
  "id": "01JQ8K9Z7V4M2T6W3N5X8Y1ABJ",
  "feed_id": "01JQ8K9Z7V4M2T6W3N5X8Y1ABH",
  "channel": "airbnb",
  "unit_id": 12,
  "unit_name": "Kamar Taman",
  "property_id": "01JQ8K9Z7V4M2T6W3N5X8Y1ABC",
  "start_date": "2026-12-10",
  "end_date": "2026-12-14",
  "status": "conflict",
  "handled_at": null,
  "bookings": [
    {"id": 81, "booking_code": "KS-AB12CD", "status": "confirmed", "check_in": "2026-12-12", "check_out": "2026-12-15"}
  ]
}
```

- `closed`: malamnya tertutup di KoriStay dan tidak ada yang perlu dilakukan.
- `conflict`: berbagi malam dengan booking KoriStay, jadi mungkin ada dua tamu. Booking tidak diubah, malam di sekitarnya tetap ditutup, dan owner mendapat email.
- `handled`: staf menekan "Sudah ditangani" lewat `handle`. Tidak ada malam yang berubah. Bila tanggal acaranya berubah, bentroknya dinilai ulang.

Bentrok hilang sendiri bila booking dibatalkan atau dipindahkan, dan malamnya langsung ditutup untuk acara itu. Dua hal tidak dianggap bentrok:

- Airbnb menandai malam yang ditutup pengaturannya sendiri dengan "Not available". Itu bukan tamu.
- Sebagian situs mungkin mengirim balik malam yang mereka tutup karena membaca KoriStay. Bila acaranya mencakup seluruh booking dan `export_url` unit itu dibaca setelah booking dibuat, statusnya `closed` dengan `bookings` terisi.

Rentang dari kalender lain juga muncul di `/erp/availability-blocks` dengan `kind` `external` dan `channel`. Satu acara bisa menghasilkan beberapa rentang.

#### Yang perlu dijelaskan kepada pemilik

- iCal tidak seketika. KoriStay membaca setiap 30 menit, tetapi OTA membaca KoriStay menurut jadwalnya sendiri, misalnya beberapa jam sekali. Di antara dua pembacaan, tamu masih bisa memesan malam yang sama.
- iCal hanya membawa tanggal, tanpa nama tamu dan harga.
- Setelah booking KoriStay dibatalkan, malamnya bisa tetap tertutup beberapa jam sampai OTA ikut membukanya.
- Bentrok antara dua OTA tidak bisa dikenali, karena keduanya bisa jadi saling menyalin.

#### Alamat publik dan server

`GET /api/public/ical/{token}.ics` menjawab `text/calendar` berisi tanggal saja, tanpa nama tamu, kode booking atau catatan. Alamat yang salah atau workspace yang tidak aktif menghasilkan `404`, bukan kalender kosong, supaya OTA tidak membuka semua tanggal. Hanya alamat salah yang dibatasi, 30 per menit per IP.

`export_url` memakai `APP_URL`, jadi isi dengan alamat Laravel yang bisa dibuka dari internet. Pembacaan berkala memerlukan scheduler (`calendars:sync`) dan queue worker.

Log mencatat `calendar.feed_added`, `calendar.address_changed`, `calendar.link_replaced`, `calendar.feed_removed`, `calendar.conflict_found` dan `calendar.conflict_handled` dengan situs, unit dan tanggal. Alamat kalender tidak masuk log.

### Housekeeping dan kerusakan

Status kebersihan unit terpisah dari status booking, jadi housekeeping tidak perlu menunggu front desk.

| Method | Path relatif terhadap prefix API | Izin staf |
|---|---|---|
| GET | `/erp/housekeeping` | housekeeping.view |
| PATCH | `/erp/housekeeping/{unit}` | housekeeping.update |
| GET | `/erp/maintenance-reports` | housekeeping.view |
| POST | `/erp/maintenance-reports` | housekeeping.update |
| GET | `/erp/maintenance-reports/{ulid}/photo` | housekeeping.view |
| POST | `/erp/maintenance-reports/{ulid}/resolve` | housekeeping.resolve |
| POST | `/erp/maintenance-reports/{ulid}/reopen` | housekeeping.resolve |

Role bawaan `front_desk` mendapat `housekeeping.view`, dan `housekeeping` mendapat `housekeeping.view` serta `housekeeping.update`. `manager` mendapat ketiganya, termasuk `housekeeping.resolve`. Role bawaan di workspace lama tidak berubah sendiri, jadi owner menambahkan izinnya di pengaturan role. Semua mengikuti cakupan properti pengguna.

#### Status unit

`GET /erp/housekeeping` mengirim satu baris per unit, dengan `filter[unit_id]` dan `filter[property_id]`.

```json
{
  "unit_id": 12,
  "unit_name": "Suite Taman",
  "property_id": "01JQ8K9Z7V4M2T6W3N5X8Y1ABC",
  "timezone": "Asia/Makassar",
  "check_in_time": "14:00",
  "check_out_time": "12:00",
  "status": "occupied",
  "started_at": null,
  "cleaned_at": null,
  "updated_at": "2026-12-08T06:10:00.000000Z",
  "updated_by": null,
  "guest": {
    "booking_id": 81,
    "booking_code": "KS-AB12CD",
    "guest_name": "Nama Tamu",
    "status": "checked_in",
    "check_in": "2026-12-08",
    "check_out": "2026-12-10",
    "is_overdue": true
  },
  "next_stay": {
    "booking_id": 84,
    "booking_code": "KS-EF34GH",
    "guest_name": "Tamu Berikutnya",
    "status": "pending",
    "check_in": "2026-12-11",
    "check_out": "2026-12-13"
  },
  "open_reports": 1
}
```

| `status` | Arti |
|---|---|
| `ready` | Siap untuk tamu. Unit baru mulai dari sini |
| `clean` | Bersih, belum disiapkan |
| `cleaning` | Sedang dibersihkan sejak `started_at` |
| `dirty` | Perlu dibersihkan |
| `occupied` | Ada tamu yang sudah check-in. Tidak bisa dikirim lewat `PATCH` |

- Check-in dan pindah unit saat menginap menandai unit terpakai. Status tampil `occupied` selama tamunya belum check-out, lalu `dirty`. Untuk perubahan otomatis ini `updated_by` bernilai `null`.
- `guest` adalah tamu yang sudah check-in. `is_overdue` berarti jam check-out properti sudah lewat ("Tamu belum keluar"). Tanpa jam check-out, tamu baru dianggap terlambat keesokan harinya.
- `next_stay` adalah reservasi `pending` atau `confirmed` berikutnya, termasuk tamu yang terlambat datang.
- `booking_id`, `booking_code` dan `guest_name` bernilai `null` tanpa izin `bookings.view`.

`PATCH` menerima `{"status": "cleaning"}` dan mengirim baris yang baru. Semua urutan status diperbolehkan. `cleaned_at` terisi saat selesai dibersihkan dan tidak berubah saat `clean` menjadi `ready`.

- Pada hari check-out, status boleh diubah walau check-out belum dicatat. Mencatat check-out sesudahnya tidak membuat unit kotor lagi. Sebelum hari itu jawabannya `409`, dan tamu yang pulang lebih awal dicatat check-out dulu.
- Untuk "Urungkan", kirim status sebelumnya. Dari `occupied`, kirim `dirty`. Kembali ke `cleaning` dalam 10 menit mempertahankan `started_at`.

#### Laporan kerusakan

`POST /erp/maintenance-reports` memakai `multipart/form-data`, atau JSON bila tanpa foto.

- `unit_id` dan `description` (paling panjang 1000 karakter) wajib.
- `affects_guest` opsional, `1` bila kerusakan mengganggu tamu sekarang.
- `photo` opsional, satu JPG, PNG atau WebP paling besar 10 MB. Perkecil dulu di browser.

```json
{
  "id": "01JQ8K9Z7V4M2T6W3N5X8Y1ABK",
  "unit_id": 12,
  "unit_name": "Suite Taman",
  "property_id": "01JQ8K9Z7V4M2T6W3N5X8Y1ABC",
  "status": "open",
  "description": "AC kurang dingin",
  "affects_guest": false,
  "has_photo": true,
  "reported_by": {"id": "01JQ8K9Z7V4M2T6W3N5X8Y1ABM", "name": "Nama Staf"},
  "created_at": "2026-12-08T02:15:00.000000Z",
  "resolved_by": null,
  "resolved_at": null
}
```

Daftar menampilkan laporan terbuka dulu, lalu yang terbaru. Filternya `filter[status]` (`open` atau `resolved`), `filter[unit_id]` dan `filter[property_id]`. `resolve` menandai beres dan `reopen` membatalkannya. Keduanya boleh dikirim ulang.

Foto disimpan privat, di luar [pustaka foto](#foto-dan-foto-unit), jadi tidak bisa ikut terbit di website. Ambil lewat `/photo` dengan sesi staf. Laporan dan fotonya ikut terhapus bila unitnya dihapus.

Setiap laporan mengirim email ke owner dan staf dengan `housekeeping.resolve` di properti itu. Bila `affects_guest`, staf dengan `bookings.check-in` juga menerimanya. Pelapor tidak mendapat email. Laporan tidak menutup tanggal. Untuk itu buat [blok tanggal](#ketersediaan-dan-blok-tanggal) `maintenance`.

Log mencatat `housekeeping.status_changed`, `maintenance.reported`, `maintenance.resolved` dan `maintenance.reopened` dengan unit dan status, tanpa isi laporan.

### Permintaan perubahan

Staf yang hanya boleh melihat sesuatu dapat meminta perubahannya. Permintaan masuk ke owner dan staf yang boleh mengubahnya, dan siapa pun yang lebih dulu menjawab menutupnya.

| Method | Path relatif terhadap prefix API | Yang boleh |
|---|---|---|
| GET | `/erp/change-requests` | Setiap anggota workspace |
| POST | `/erp/change-requests` | Sesuai `area` |
| POST | `/erp/change-requests/{ulid}/done` | Yang boleh menjawab |
| POST | `/erp/change-requests/{ulid}/reject` | Yang boleh menjawab |
| POST | `/erp/change-requests/{ulid}/cancel` | Pengirimnya |

Haknya mengikuti izin yang sudah ada, tanpa izin baru:

| `area` | Boleh meminta | Boleh menjawab |
|---|---|---|
| `price` | `units.view` | `units.update` |
| `unit` | `units.view` | `units.update` |
| `amenity` | `units.view` | `units.update` |
| `housekeeping` | `housekeeping.view` | `housekeeping.resolve` |
| `website` | `website.view` | `website.publish` |

Cakupan properti ikut berlaku. Permintaan tanpa unit hanya sampai ke owner dan staf dengan cakupan `all`. Pengirim selalu melihat permintaannya sendiri.

```json
{"area": "price", "unit_id": 12, "start_date": "2026-12-28", "end_date": "2026-12-29", "body": "Tutup untuk ganti AC"}
```

- `body` wajib, paling panjang 2000 karakter.
- `unit_id` wajib untuk `housekeeping`, tidak boleh untuk `website`, dan opsional untuk area lain.
- `start_date` dan `end_date` hanya untuk `price` dan diisi berpasangan. Keduanya termasuk, seperti pada harga musiman.

```json
{
  "data": {
    "id": "01JQ8K9Z7V4M2T6W3N5X8Y1ABN",
    "area": "price",
    "status": "open",
    "unit_id": 12,
    "unit_name": "Suite Taman",
    "property_id": "01JQ8K9Z7V4M2T6W3N5X8Y1ABC",
    "start_date": "2026-12-28",
    "end_date": "2026-12-29",
    "body": "Tutup untuk ganti AC",
    "requested_by": {"id": "01JQ8K9Z7V4M2T6W3N5X8Y1ABM", "name": "Nama Staf"},
    "created_at": "2026-12-10T06:00:00.000000Z",
    "reply": null,
    "closed_by": null,
    "closed_at": null,
    "can_answer": false,
    "can_cancel": true
  }
}
```

`status` bernilai `open`, `done`, `rejected` atau `cancelled`. `can_answer` dan `can_cancel` dihitung untuk pengguna yang sedang login, dan selalu `false` setelah ditutup.

Daftar menampilkan permintaan terbuka dulu, lalu yang terbaru. Filternya `filter[status]`, `filter[area]`, `filter[unit_id]` dan `filter[mine]=1` untuk "Permintaan saya". Untuk angka di sidebar, minta `filter[status]=open&per_page=1` dan baca `meta.total`.

`done` menerima `reply` opsional, dan `reject` mewajibkannya. Paling panjang 1000 karakter. Menandai selesai tidak mengubah harga, unit atau data lain.

Permintaan `website` tidak bisa ditandai selesai dengan tangan (`409`). Menerbitkan website menutup semuanya, dan `reject` tetap bisa dipakai. Selama permintaannya masih terbuka, orang yang sama mendapat `409` bila meminta lagi.

| Keadaan lain | Respons |
|---|---|
| Permintaan sudah ditutup | `409` |
| Terlihat, tetapi tidak boleh menjawab atau membatalkan | `403` |
| Di luar cakupan atau milik workspace lain | `404` |
| Lebih dari 10 permintaan per menit | `429` |

Permintaan baru mengirim email ke semua yang boleh menjawab, kecuali pengirimnya. Jawabannya tidak dikirim lewat email. Log mencatat `request.created`, `request.done`, `request.rejected` dan `request.cancelled` dengan area dan unit, tanpa isi permintaan dan balasan.

### Fasilitas

Fasilitas dipilih dari daftar standar KoriStay dan fasilitas buatan villa sendiri. Ada dua tingkat: `property` untuk fasilitas bersama, seperti parkir dan resepsionis, dan `unit` untuk yang ada di satu unit.

| Method | Path relatif terhadap prefix API | Izin staf |
|---|---|---|
| GET | `/erp/amenities` | units.view |
| POST | `/erp/amenities` | units.update |
| PATCH | `/erp/amenities/{ulid}` | units.update, cakupan `all` |
| DELETE | `/erp/amenities/{ulid}` | units.update, cakupan `all` |
| PUT | `/erp/properties/{ulid}/amenities` | properties.update |

`GET` mengirim seluruh daftar tanpa pagination, fasilitas standar lebih dulu.

```json
{"id": "01JQ8K9Z7V4M2T6W3N5X8Y1ABP", "level": "unit", "key": "wifi", "name": {"id": "Wi-Fi", "en": "Wi-Fi"}, "is_standard": true}
```

- `key` tetap untuk fasilitas standar, jadi bisa dipakai untuk memilih ikon. Fasilitas buatan villa bernilai `null`, dan `name.en`-nya boleh `null`.
- Fasilitas standar kelak menjadi filter di marketplace. Buatan villa tidak.
- `POST` menerima `level`, `name_id` dan `name_en` opsional, masing-masing paling panjang 50 karakter. `PATCH` menerima kedua nama. Nama yang sudah ada menghasilkan `422`, tanpa membedakan huruf besar, spasi dan tanda baca, juga bila cocok dengan nama Inggrisnya.
- Paling banyak 50 fasilitas buatan sendiri per workspace, lalu `409`. Fasilitas standar tidak bisa diubah atau dihapus (`404`).
- `DELETE` langsung melepasnya dari semua unit dan properti.

Untuk unit, kirim `amenity_ids` berisi ULID tingkat `unit` di POST atau PATCH `/erp/units`. Untuk properti, kirim seluruh pilihannya:

```json
{"amenities": [{"id": "01JQ8K9Z7V4M2T6W3N5X8Y1ABQ", "show_on_home": true}]}
```

`show_on_home` menandai fasilitas bersama yang tampil di beranda website, dan `false` bila tidak dikirim. ID yang tidak ada, milik workspace lain, atau dari tingkat yang salah menghasilkan `422`.

Resource unit dan properti memuat `amenity_list`, daftar `id`, `key` dan `name`, ditambah `show_on_home` pada properti. Resource publiknya sama tanpa `id`. Bagian `amenities` di website kini juga membuat halaman memuat `properties`, supaya fasilitas bersama bisa ditampilkan.

Unit masih memuat `amenities`, daftar nama Indonesia, dan masih menerimanya. Nama yang cocok dengan daftar dipakai apa adanya, dan nama baru menjadi fasilitas buatan villa. Ini untuk console dan situs yang belum memakai `amenity_list`. Jangan kirim `amenities` dan `amenity_ids` bersamaan.

Log mencatat `amenity.created`, `amenity.updated` dan `amenity.deleted` dengan `name`. Perubahan pada unit dan properti tercatat sebagai `unit.updated` dan `property.updated` dengan field `amenities`.

### Laporan bulanan

`GET /api/erp/reports/monthly?month=2026-11` mengirim okupansi dan pendapatan satu bulan. Izinnya `reports.view`, yang dimiliki owner serta role bawaan `manager` dan `accountant`. Tanpa `month`, laporan memakai bulan ini menurut zona waktu workspace. `filter[unit_id]` dan `filter[property_id]` mempersempitnya. Angka mengikuti cakupan properti pengguna.

```json
{
  "data": {
    "month": "2026-11",
    "currency_code": "IDR",
    "summary": {
      "available_nights": 28,
      "occupied_nights": 14,
      "closed_nights": 2,
      "external_nights": 3,
      "revenue": 21000000,
      "occupancy": 0.5,
      "average_rate": 1500000,
      "revenue_per_available": 750000
    },
    "history": [{"month": "2026-06", "available_nights": 30, "occupied_nights": 9}],
    "sources": [{"source": "villa_web", "bookings": 4, "nights": 9, "revenue": 13500000}],
    "units": [{"unit_id": 12, "unit_name": "Suite Taman", "property_id": "01JQ8K9Z7V4M2T6W3N5X8Y1ABC", "is_published": true, "available_nights": 28, "occupied_nights": 14}],
    "charges": {"total": 740000, "services": [{"service_id": "01JQ8K9Z7V4M2T6W3N5X8Y1ABR", "name": "Laundry", "quantity": 2, "amount": 240000}, {"service_id": null, "name": null, "quantity": 1, "amount": 500000}]},
    "payments": {"received": 18000000, "refunded": 500000, "net": 17500000},
    "unpaid": {
      "total": 3500000,
      "bookings": [{"booking_id": 81, "booking_code": "KS-AB12CD", "guest_name": "Nama Tamu", "unit_id": 12, "check_in": "2026-11-05", "check_out": "2026-11-08", "total_price": 4500000, "charges": 0, "balance_due": 3500000}]
    },
    "other_currency_bookings": 0
  }
}
```

Setiap baris `history` dan `units` memuat delapan angka yang sama dengan `summary`. Contoh di atas dipersingkat.

Cara hitungnya disetujui pemilik pada 29 Desember 2026:

| Angka | Isi |
|---|---|
| `occupied_nights` | Malam dengan booking `confirmed`, `checked_in` atau `completed`. Booking `pending` dan `cancelled` tidak dihitung |
| `revenue` | Harga malam yang tersimpan di booking, dihitung di malam menginapnya, kapan pun dibayar. Tanpa tagihan tambahan |
| `closed_nights` | Malam yang ditutup [blok manual](#ketersediaan-dan-blok-tanggal), apa pun alasannya |
| `external_nights` | Malam yang ditutup [kalender OTA](#kalender-ota-ical). Tidak masuk okupansi dan pendapatan, karena bisa jadi tamu atau hanya penutupan |
| `available_nights` | Malam unit yang tayang, dikurangi `closed_nights`. Malam dari OTA tetap termasuk di sini |
| `occupancy` | `occupied_nights` dibagi `available_nights`, dari 0 sampai 1 |
| `average_rate` | `revenue` dibagi `occupied_nights` |
| `revenue_per_available` | `revenue` dibagi `available_nights` |

Tiga angka terakhir bernilai `null` bila pembaginya nol.

- Laporan mencakup seluruh bulan, termasuk malam yang belum lewat.
- Unit baru dihitung sejak hari dibuat. Unit yang tidak tayang hanya dihitung pada malam yang dipesan staf. Status tayang memakai keadaan sekarang, juga untuk bulan lalu, karena riwayatnya tidak disimpan.
- `history` berisi enam bulan sampai bulan yang dipilih. Pakai bulan sebelum terakhir untuk selisihnya.
- Bila tamu pulang lebih awal dan malamnya terjual lagi, malam itu dihitung sekali dan kedua harganya dijumlahkan. Jumlah malam di `sources` bisa lebih besar untuk kasus ini.
- `charges` berisi [tagihan tambahan](#layanan-dan-tagihan-tambahan) menurut `charged_on`, terpisah dari `revenue`. Baris dengan `service_id` `null` adalah gabungan tagihan di luar daftar layanan.
- `payments` adalah uang yang tercatat diterima dan dikembalikan di bulan itu menurut zona waktu workspace, untuk menginap kapan pun. Deposit tidak termasuk, kecuali yang dipotong untuk tagihan. Jangan bandingkan langsung dengan `revenue`.
- `unpaid` berisi sisa tagihan seluruh masa inap, termasuk tagihan tambahan, dari booking yang menginap di bulan itu. Data tamunya `null` tanpa `bookings.view`.
- `other_currency_bookings` menghitung booking bulan itu dengan mata uang selain mata uang workspace sekarang. Malamnya dihitung, harganya tidak.

Komisi marketplace dan ekspor belum ada.

### Layanan dan tagihan tambahan

Villa menyimpan daftar layanan berbayar, misalnya antar-jemput bandara, lalu staf menambahkannya ke tagihan booking. `total_price` tetap harga kamar saja, dan tagihan tambahan dijumlahkan di atasnya.

| Method | Path relatif terhadap prefix API | Izin staf |
|---|---|---|
| GET | `/erp/services` | units.view |
| POST | `/erp/services` | units.update, cakupan `all` |
| PATCH | `/erp/services/{ulid}` | units.update, cakupan `all` |
| DELETE | `/erp/services/{ulid}` | units.update, cakupan `all` |
| GET | `/erp/bookings/{id}/charges` | payments.view |
| POST | `/erp/bookings/{id}/charges` | payments.record |
| DELETE | `/erp/bookings/{id}/charges/{ulid}` | payments.record |

Layanan berisi `id`, `name`, `price` dan `is_active`. Harganya memakai mata uang workspace. Nama unik per workspace, dan paling banyak 100 layanan. `GET` mengirim semuanya tanpa pagination, termasuk yang nonaktif. Layanan yang pernah ditagihkan tidak bisa dihapus (`409`), jadi nonaktifkan dengan `is_active: false`.

Tagihan dari daftar layanan hanya mengirim layanannya. Nama dan harga diambil Laravel, dan tidak ikut berubah bila harga layanan diganti kemudian:

```json
{"service_id": "01JQ8K9Z7V4M2T6W3N5X8Y1ABR", "quantity": 2, "charged_on": "2026-11-27"}
```

Hal di luar daftar, misalnya kerusakan, memakai keterangan dan harga satuannya sendiri:

```json
{"description": "Gelas pecah", "price": 50000}
```

`quantity` 1 sampai 1000, bawaannya 1. `charged_on` harus dalam masa inap, dari check-in sampai check-out. Tanpa nilai dipakai hari ini di properti, atau hari terdekat dalam masa inap.

```json
{
  "data": {
    "id": "01JQ8K9Z7V4M2T6W3N5X8Y1ABS",
    "service_id": "01JQ8K9Z7V4M2T6W3N5X8Y1ABR",
    "description": "Laundry",
    "quantity": 2,
    "unit_price": 120000,
    "amount": 240000,
    "charged_on": "2026-11-27",
    "created_by": {"id": "01JQ8K9Z7V4M2T6W3N5X8Y1ABM", "name": "Nama Staf"},
    "created_at": "2026-11-27T02:00:00.000000Z"
  },
  "summary": {
    "total_price": 1000000,
    "currency_code": "IDR",
    "charges": 240000,
    "paid": 0,
    "refunded": 0,
    "balance_due": 1240000,
    "deposit_held": 0,
    "status": "unpaid"
  }
}
```

`summary` sama dengan yang ada di [pembayaran](#pembayaran-manual). Pembayaran berlaku untuk seluruh tagihan, tidak per baris. `DELETE` menjawab `200` dengan `summary` terbaru.

| Keadaan | Respons |
|---|---|
| Booking `pending` atau `cancelled` | `409`. Booking `completed` masih boleh, misalnya untuk kerusakan yang baru ketahuan |
| Menghapus tagihan yang sudah terbayar | `409`. Catat refund dulu |
| Layanan nonaktif, tidak ada, atau milik workspace lain | `422` pada `service_id` |
| Layanan untuk booking dengan mata uang lama | `409`. Pakai keterangan dan harga sendiri |
| Lebih dari 100 tagihan di satu booking | `409` |
| Booking di luar cakupan | `404` |

Log mencatat `service.created`, `service.updated` dan `service.deleted` dengan nama dan harga, serta `charge.added` dan `charge.removed` dengan jumlah, tanpa keterangannya. Tamu melihat tagihannya di Cek booking: `POST /public/bookings/lookup` memuat `charges` berisi `description`, `quantity`, `amount` dan `charged_on`. Jadi tulis keterangan yang pantas dibaca tamu. Email tidak memuatnya.

### Deposit jaminan dan check-out

Deposit dicatat terpisah dari pembayaran. Deposit bukan pendapatan dan tidak mengurangi `balance_due`. Aturannya disetujui pemilik pada 29 Desember 2026.

| Method | Path relatif terhadap prefix API | Izin staf |
|---|---|---|
| GET | `/erp/bookings/{id}/deposits` | payments.view |
| POST | `/erp/bookings/{id}/deposits` | payments.record |
| POST | `/erp/bookings/{id}/deposits/return` | payments.record |
| POST | `/erp/bookings/{id}/deposits/use` | payments.record |

- Menerima dan mengembalikan: `{"amount": 1000000, "method": "cash", "note": "Uang tunai"}`. `method` bernilai `cash` atau `bank_transfer`, dan `note` opsional. Deposit boleh dikembalikan sebagian.
- Memotong untuk tagihan: `{"amount": 150000, "note": "Gelas pecah"}`. `note` wajib sebagai alasannya. Potongan menjadi pembayaran dengan `method` `deposit` dan alasan yang sama, jadi sisa bayar ikut berkurang.

```json
{
  "data": {
    "id": "01JQ8K9Z7V4M2T6W3N5X8Y1ABT",
    "kind": "used",
    "amount": 150000,
    "method": null,
    "note": "Gelas pecah",
    "recorded_by": {"id": "01JQ8K9Z7V4M2T6W3N5X8Y1ABM", "name": "Nama Staf"},
    "created_at": "2026-11-29T04:00:00.000000Z"
  },
  "summary": {
    "total_price": 500000,
    "currency_code": "IDR",
    "charges": 150000,
    "paid": 650000,
    "refunded": 0,
    "balance_due": 0,
    "deposit_held": 850000,
    "status": "paid"
  }
}
```

`kind` bernilai `received`, `returned` atau `used`. `summary.deposit_held` adalah deposit yang masih dipegang villa, dan juga ada di `data.payment` setiap booking. Entri tidak bisa diubah atau dihapus. Deposit yang salah dicatat dikoreksi dengan mengembalikannya.

| Keadaan | Respons |
|---|---|
| Menerima deposit untuk booking selain `confirmed` dan `checked_in` | `409` |
| Memotong deposit booking `pending` atau `cancelled` | `409`. Mengembalikan selalu boleh |
| Mengembalikan melebihi deposit yang dipegang | `422` pada `amount` |
| Memotong melebihi deposit atau sisa bayar | `422` pada `amount` |

`POST /erp/bookings/{id}/complete` menerima `reason`, paling panjang 500 karakter. Bila masih ada `balance_due` atau `deposit_held`, `reason` wajib diisi, kalau tidak hasilnya `422` pada `reason`. Alasannya tersimpan di `unsettled_reason` pada booking. Bila semuanya sudah beres, `reason` tidak diperlukan dan tidak disimpan. Check-out tidak pernah dikunci, supaya unitnya bisa dibersihkan.

Log mencatat `deposit.received`, `deposit.returned` dan `deposit.used` dengan jumlah dan metode, tanpa catatan. Alasan check-out juga tidak masuk log.

### Foto dan foto unit

Foto disimpan per workspace dan dipakai unit serta website. Rancangannya ada di [website villa](website-villa.md#foto).

| Method | Path relatif terhadap prefix API | Akses |
|---|---|---|
| GET | `/erp/media` | `website.view`, `website.update` atau `website.publish` dengan cakupan `all`, atau `units.view` atau `units.update` |
| POST | `/erp/media` | `website.update` dengan cakupan `all`, atau `units.update` |
| PATCH | `/erp/media/{ulid}` | Sama dengan POST |
| DELETE | `/erp/media/{ulid}` | Sama dengan POST |
| PUT | `/erp/units/{unit}/photos` | `units.update` dalam cakupan properti |

Unggahan memakai `multipart/form-data`:

- `file` berupa JPG, PNG atau WebP, paling besar 10 MB dan 6000 piksel per sisi. Console memperkecil foto yang lebih besar sebelum mengunggah.
- `alt_id` wajib dan `alt_en` opsional, masing-masing paling panjang 150 karakter.
- `property_id` berupa ULID properti dalam cakupan pengguna. Pengelola website, yaitu pemegang `website.update` dengan cakupan `all`, boleh mengosongkannya. Pengguna lain wajib mengisinya, kalau tidak hasilnya `422` pada `property_id`.

Field lain menghasilkan `422`. Setiap akun dapat mengunggah 30 foto per menit, setelahnya `429`.

Respons `201` berstatus `processing`. Antrean memutar foto sesuai EXIF, membuat salinan WebP selebar 480, 960 dan 1600 piksel, lalu menghapus file asli beserta metadatanya, termasuk lokasi pemotretan. Foto yang lebih sempit tidak diperbesar. Status lalu menjadi `ready` atau `failed`. Console memuat ulang daftar untuk melihat hasilnya.

```json
{
  "id": "01JQ8K9Z7V4M2T6W3N5X8Y1ABC",
  "property_id": null,
  "status": "ready",
  "width": 1600,
  "height": 1067,
  "bytes": 418230,
  "alt": {"id": "Kamar tidur menghadap taman", "en": "Bedroom facing the garden"},
  "is_public": false,
  "variants": [
    {"width": 480, "url": "https://api.example.com/media-files/01JQ8K9Z7V4M2T6W3N5X8Y1ABC/480.webp?expires=1797559146&signature=..."},
    {"width": 960, "url": "..."},
    {"width": 1600, "url": "..."}
  ],
  "created_at": "2026-12-18T03:00:00.000000Z"
}
```

- `variants` bernilai `null` sampai status `ready`, dan cocok untuk `srcset`.
- Foto privat dibuka lewat alamat bertanda tangan yang berlaku 30 menit. Alamat baru didapat dengan memuat ulang.
- Foto yang terpasang di unit disalin ke penyimpanan publik. `is_public` menjadi `true` dan alamatnya tetap.
- `width` dan `height` adalah ukuran foto asli setelah diputar. `bytes` adalah jumlah ukuran semua salinan WebP.

`GET /erp/media` diurutkan dari yang terbaru dengan pagination standar, `filter[property_id]` dan `filter[status]`. Staf dengan cakupan `selected` hanya melihat foto properti yang dipegangnya dan foto yang sudah terpasang di unit yang dapat dilihatnya. `PATCH` hanya mengubah `alt_id` dan `alt_en`. `DELETE` foto yang masih terpasang di unit menghasilkan `409`. Foto di luar cakupan atau milik tenant lain menghasilkan `404`.

`PUT /erp/units/{unit}/photos` mengganti seluruh daftar foto unit.

```json
{"media": ["01JQ8K9Z7V4M2T6W3N5X8Y1ABC", "01JQ8KA2D5F7H9K1M3P5R7T9VX"]}
```

- Urutan dipertahankan dan foto pertama menjadi sampul. Daftar kosong melepas semua foto.
- Paling banyak 20 foto tanpa duplikat, sesuai `limits.unit_photos` di [kontrak website](../contracts/website/sections.json).
- Setiap foto harus tanpa properti atau dari properti unit itu, terlihat oleh pengguna, dan tidak berstatus `failed`. Foto `processing` boleh dipasang dan menjadi publik setelah siap.
- Pelanggaran menghasilkan `422` pada `media` dengan pesan "The selected photos are invalid.", tanpa menyebut foto mana.
- Respons berupa `UnitResource` dengan `photos`. Foto kembali privat jika tidak dipakai unit atau website terbit.

`UnitResource` ERP memuat `photos` berupa daftar foto berurutan, juga di daftar unit. Sejak 3A.3 daftar publik hanya memuat sampul, sedangkan detail unit memuat seluruh foto publik yang siap, dimulai dari sampul.

Menghapus unit melepas fotonya dan memicu pemeriksaan ulang visibilitas. Menghapus properti mengosongkan `property_id` fotonya, sehingga foto tetap ada di pustaka dan hanya terlihat oleh pengelola website.

Log mencatat `unit.photos_updated` dan `media.deleted`. Unggahan dan perubahan alt tidak dicatat.

Foto yang dipakai draf website atau versi mana pun juga tidak dapat dihapus (`409`). Foto versi yang sedang tayang ikut menjadi publik.

Di pengembangan, foto publik disimpan di `storage/app/public/media`. Jalankan `php artisan storage:link` sekali supaya `APP_URL/storage/media/...` dapat dibuka. Penyimpanan S3-compatible untuk production disiapkan bersama deploy.

### Website: draf, terbit dan versi

Setiap workspace punya satu website. Isinya mengikuti [kontrak website](../contracts/website/sections.json) dan [rancangan website villa](website-villa.md#isi-website). Semua endpoint juga membutuhkan cakupan properti `all`. Staf dengan cakupan `selected` mendapat `403`.

| Method | Path relatif terhadap prefix API | Izin |
|---|---|---|
| GET | `/erp/website` | `website.view` |
| PATCH | `/erp/website/draft` | `website.update` |
| DELETE | `/erp/website/draft` | `website.update` |
| POST | `/erp/website/publish` | `website.publish` |
| GET | `/erp/website/versions` | `website.view` |
| POST | `/erp/website/versions/{ulid}/restore` | `website.update` |

Semua endpoint selain daftar versi mengembalikan bentuk yang sama dengan status `200`:

```json
{
  "data": {
    "revision": 4,
    "draft": {"schema_version": 1, "template": "rimba", "brand": {}, "pages": []},
    "restored_from": null,
    "updated_at": "2026-12-18T03:00:00.000000Z",
    "updated_by": {"id": "01JQ8K9Z7V4M2T6W3N5X8Y1ABD", "name": "Ayu"},
    "published": {"id": "01JQ8KA2D5F7H9K1M3P5R7T9VX", "number": 2, "schema_version": 1, "restored_from": null, "published_at": "2026-12-18T02:00:00.000000Z", "published_by": {"id": "01JQ8K9Z7V4M2T6W3N5X8Y1ABD", "name": "Ayu"}},
    "unpublished_changes": 3,
    "media": []
  }
}
```

- Sebelum ada yang menyimpan, `GET` mengembalikan draf bawaan dengan `revision` 0 tanpa membuat data. Draf bawaan memakai `default_home` dari kontrak, nama workspace di `brand.name` dan judul `hero`, serta email dan nomor workspace di `contact` bila formatnya cocok.
- `unpublished_changes` menghitung grup, halaman dan bagian yang berbeda dari versi tayang, dan bernilai `null` sebelum terbit pertama.
- `media` memuat foto yang dipakai draf dengan bentuk resource foto, supaya editor bisa menampilkannya.
- `restored_from` adalah nomor versi yang terakhir disalin ke draf. Nilainya kosong lagi setelah terbit atau draf dibuang.

**Simpan draf.** `PATCH /erp/website/draft` menerima `{"revision": 4, "content": {...}}` berisi seluruh draf, paling besar 1 MB (`413`).

- Laravel mengisi kunci yang hilang dengan nilai bawaan, membuang spasi di tepi teks, mengubah teks kosong menjadi `null`, menggabungkan baris kosong berlebih di paragraf, dan menulis warna dengan huruf kecil. Respons memuat draf hasil olahan itu.
- Properti di `properties` dan `property` serta unit di `unit_order` yang sudah tidak ada dibuang diam-diam.
- Kunci di luar kontrak, nilai yang salah jenis, teks melewati `max` karakter, format yang salah, warna dengan kontras di bawah 4,5:1 terhadap putih, `en` tanpa `id`, dan foto yang tidak ada atau `failed` menghasilkan `422`. Kunci error memakai path di dalam isi, misalnya `content.pages.0.sections.1.content.title.id`.
- Nilai `content.template` harus termasuk dalam `templates` di [kontrak website](../contracts/website/sections.json). Kategori tidak dikirim. Penambahan gaya tidak mengubah `schema_version`.
- Bagian baru memakai ID `s_` dan 8 huruf kecil atau angka yang dibuat console, unik di seluruh website. Bagian bawaan seperti `hero` dan `about` hanya boleh memakai ID dan jenisnya sendiri, dan boleh ditambahkan lagi setelah dihapus. Isi yang tidak dikirim diisi nilai bawaan kontrak. Batas `sections_per_page` dan `max_per_page` berlaku di semua paket (`422`).
- Laravel membandingkan susunan bagian di draf yang dikirim dengan draf tersimpan. Paket dengan `edit_sections` di [kontrak website](../contracts/website/sections.json) (Professional dan Business) boleh menambah, menghapus dan mengurutkan bagian. Starter boleh menyembunyikan bagian dan menghapus bagian `s_`, misalnya dari paket sebelumnya, tetapi tidak boleh menambah, mengurutkan atau menghapus bagian bawaan. Penolakan berupa `402` dengan pesan "The starter plan cannot add sections.", "... cannot remove default sections. Hide them instead." atau "... cannot change the order of sections." ID yang sama dengan jenis lain dihitung sebagai bagian baru.
- Bagian yang sudah ada tetap bisa diubah isinya setelah turun paket. Salin versi lama, buang draf dan terbit tidak diperiksa terhadap paket.
- Halaman tambahan memakai ID `p_` dan 8 huruf kecil atau angka yang dibuat console, setelah beranda. `slug` mengikuti format slug kontrak, unik, dan tidak boleh memakai `reserved_slugs`. Draf boleh menyimpan halaman tanpa `slug` dan judul, tetapi terbit mewajibkan keduanya. Kontrak membatasi 31 halaman termasuk beranda (`422`).
- Paket membatasi jumlah halaman tambahan menurut `extra_pages` di kontrak: Starter 0, Professional 10, Business 30. Menambah halaman di luar batas menghasilkan `402` dengan "The starter plan cannot add pages." atau "The professional plan has room for 10 extra pages." Professional dan Business boleh mengurutkan halaman dan mengubah `slug`.
- Paket tanpa halaman tambahan tetap boleh mengubah isi dan menghapus halaman yang sudah ada, tetapi tidak boleh mengurutkan atau mengubah `slug` (`402` "... cannot change the order of pages." atau "... cannot change page addresses."). Setelah turun paket, halaman di atas batas tetap ada dan bisa diubah, tetapi halaman baru ditolak.
- Bagian yang dipindah ke halaman lain dihitung sebagai bagian baru di halaman itu.
- `theme` berisi `heading_font`, `heading_weight`, `corners` dan `photo_shape`, masing-masing salah satu `options` di `theme` pada kontrak, dengan bawaan `template`. Kunci yang hilang diisi `template`, kunci lain ditolak `422`. Tema yang semua isiannya `template` disimpan dan dikirim sebagai `null`.
- Paket dengan `theme: true` di kontrak (Professional, Business) bebas mengubah tema. Paket lain hanya boleh mengirim tema yang sama dengan draf tersimpan atau `null`. Selain itu `402` "The starter plan cannot change the theme." Tema dari paket sebelumnya tetap terbit apa adanya.
- Isi yang sama dengan draf tersimpan tidak menaikkan `revision`.

**Revision.** Simpan, buang draf, terbit dan salin versi lama memakai `revision` yang terakhir diterima console. Simpan pertama memakai 0. Bila draf sudah diubah orang lain, hasilnya `409` dengan `{"message": "...", "revision": 5}`, dan console memuat ulang `GET /erp/website`. Setiap perubahan draf menaikkan `revision`. Terbit hanya menaikkan `revision` bila draf ikut dirapikan, misalnya unit yang dihapus dibuang dari `unit_order`.

**Terbit.** `POST /erp/website/publish` dengan `{"revision": 4}` membuat versi baru yang langsung dipakai situs. Laravel memeriksa `required` dan `min` dari kontrak untuk semua halaman dan bagian yang tampil, serta foto yang dipakai di sana harus berstatus `ready`. Kekurangannya dijawab `422` per isian, misalnya `content.pages.0.sections.0.content.photo` dengan pesan "Fill this in before publishing." Isian dua bahasa yang wajib ditandai pada `.id`. Bagian yang disembunyikan tidak diperiksa.

**Buang draf.** `DELETE /erp/website/draft` dengan `{"revision": 4}` mengganti draf dengan versi tayang. Tanpa versi tayang hasilnya `409`.

**Versi.** `GET /erp/website/versions` memuat versi dari yang terbaru dengan pagination standar, tanpa isinya. `POST /erp/website/versions/{ulid}/restore` dengan `{"revision": 4}` menyalin isi versi itu ke draf. Versi lama tidak pernah berubah, dan database menolak perubahan pada tabel versi. Menyalin selalu boleh walau versi itu dibuat dengan paket yang lebih tinggi.

Log mencatat `website.published`, `website.draft_discarded` dan `website.version_restored` dengan nomor versi, serta `website.template_changed` dengan template lama dan baru. Simpanan draf biasa tidak dicatat.

### Host situs villa

Setiap workspace punya subdomain sendiri, misalnya `rumahsawah.koristay.com`. Domain platform diatur `SITES_DOMAIN` di Laravel, misalnya `localhost` di pengembangan. Subdomain berisi 3 sampai 63 huruf kecil atau angka. Workspace baru mendapat slug tanpa tanda hubung, diberi angka bila sudah dipakai, termasuk oleh workspace yang diarsipkan, atau bila namanya dicadangkan (`www`, `app`, `api`, `admin`, `preview`, `demo`, `mail`, `status`, `blog`, `help`, `sites`). Hanya super admin yang dapat menggantinya.

Server situs bertanya ke Laravel sebelum tahu workspace-nya.

| Method | Path | Isi |
|---|---|---|
| GET | `/public/sites/resolve?host=rumahsawah.koristay.com` | Tanpa login dan tanpa `X-Tenant` |

```json
{
  "data": {
    "tenant": "rumah-sawah",
    "primary_host": "rumahsawah.koristay.com"
  }
}
```

- `tenant` adalah slug untuk `X-Tenant` pada request publik berikutnya. Bila host request berbeda dari `primary_host`, server situs mengalihkan dengan `301` ke path yang sama di `primary_host`. Host utama adalah domain sendiri yang ditandai `is_primary`, atau subdomain bila belum ada yang aktif. Domain sendiri dikenali sejak `ssl_pending`, tetapi baru menjadi host utama setelah `active`.
- Huruf besar, port dan titik di akhir host diabaikan. Host lain, subdomain bertingkat, dan workspace yang belum aktif, ditangguhkan atau diarsipkan menjawab `404` "This site does not exist." tanpa workspace cadangan. Tanpa `host` atau lebih dari 255 karakter `422`. Server situs boleh menyimpan jawaban paling lama 60 detik per host.
- `X-Tenant` hanya menerima slug. Domain tidak lagi diterima di header itu.
- `GET /erp/website` mengirim `primary_host` supaya console dapat menautkan situs tayang.

### Domain sendiri

Setiap workspace di semua paket dapat memasang satu domain, misalnya `villacontoh.com`, beserta versi `www`-nya. Keduanya tampil sebagai dua host dengan status masing-masing. Semua endpoint membutuhkan `website.publish` dan cakupan properti `all`, selain itu `403`.

| Method | Path | Isi |
|---|---|---|
| GET | `/erp/website/domains` | Kedua host, domain utama lebih dulu, atau `[]` |
| POST | `/erp/website/domains` | `{"domain": "villacontoh.com"}`, menjawab `201` dengan kedua host |
| POST | `/erp/website/domains/{ulid}/check` | Tanpa body. Memeriksa DNS kedua host sekarang dan menjawab dengan kedua host |
| POST | `/erp/website/domains/{ulid}/primary` | Tanpa body. Menjadikan host itu host utama dan menjawab dengan kedua host. `409` bila belum `active` |
| DELETE | `/erp/website/domains/{ulid}` | Menghapus kedua host sekaligus, `204`. Subdomain kembali menjadi host utama. `409` bila domain dimatikan KoriStay |

```json
{
  "data": [
    {
      "id": "01JQ8K9Z7V4M2T6W3N5X8Y1ABC",
      "host": "villacontoh.com",
      "status": "pending",
      "is_primary": false,
      "failure": "ownership",
      "records": [
        {"type": "TXT", "name": "_koristay.villacontoh.com", "value": "koristay-verification=TOKEN"},
        {"type": "A", "name": "villacontoh.com", "value": "203.0.113.10"}
      ],
      "checked_at": "2026-12-29T03:20:00.000000Z",
      "verified_at": null,
      "checks_until": "2027-01-01T03:10:00.000000Z"
    }
  ]
}
```

- Host `www` meminta TXT yang sama dan CNAME ke `sites.{SITES_DOMAIN}`. `AAAA` muncul bila server punya alamat IPv6. Tampilkan `records` apa adanya. `name` berisi nama lengkap, sedangkan sebagian penyedia domain hanya meminta bagian depannya (`_koristay`, `@`, `www`).
- `domain` hanya nama domain. Huruf besar, `www.` di depan dan titik di akhir diabaikan, dan nama internasional disimpan sebagai punycode. Alamat lengkap dengan `https://`, alamat KoriStay, dan domain yang sudah terverifikasi di workspace lain menghasilkan `422` pada `domain`.
- `409` bila workspace sudah punya domain. Hapus dulu untuk menggantinya. Menambah dan memeriksa domain menjawab `503` bila `SITES_IPS` belum diisi di server.
- Host `pending` diperiksa otomatis tiap 10 menit sampai `checks_until`, yaitu 72 jam. Setelah itu hanya tombol Periksa yang memeriksa lagi, dan menekannya memulai 72 jam baru untuk host yang belum benar.
- Tombol Periksa juga memeriksa ulang host dengan status lain, kecuali `disabled`. Host `dns_verified`, `ssl_pending` atau `failing` yang record-nya salah kembali `pending`. Host `failing` yang record-nya benar mulai lagi dari `dns_verified`. Host `ssl_pending` langsung dicoba lagi. Dibatasi 10 kali per menit, dan jawabannya bisa beberapa detik karena menunggu DNS.
- Sertifikat dikerjakan antrean, jadi jawaban Periksa biasanya masih `dns_verified` atau `ssl_pending`. Muat ulang daftar beberapa kali sesudahnya.

| `status` | Arti | `checks_until` |
|---|---|---|
| `pending` | Menunggu DNS yang benar | Akhir pemeriksaan otomatis, 72 jam |
| `dns_verified` | DNS benar, sertifikat segera diminta | `null` |
| `ssl_pending` | Menunggu sertifikat. Pengunjung domain ini dialihkan ke host utama | Batas 24 jam sebelum menjadi `failing` |
| `active` | Bisa dibuka tamu. Host yang bukan `is_primary` dialihkan ke host utama | `null`, atau batas tiga hari untuk memperbaiki DNS bila `failure` terisi |
| `failing` | Berhenti dipakai. Hanya tombol Periksa yang memulai lagi | `null` |
| `disabled` | Dimatikan KoriStay. Tidak bisa diperiksa atau dihapus workspace | `null` |

- Host pertama yang `active` menjadi host utama, dan domain tanpa `www` didahulukan bila keduanya aktif bersamaan. Setelah itu host utama hanya pindah karena pilihan pemilik atau karena host itu tidak aktif lagi. Penggantinya host lain yang masih `active`, lalu subdomain.
- Host `active` diperiksa sekali sehari, hanya alamatnya, jadi TXT boleh dihapus setelah domain aktif. Bila salah atau DNS tidak menjawab selama tiga hari, status menjadi `failing`.
- Owner mendapat satu email saat host menjadi `failing`. Kedua host digabung bila gagal bersamaan.

| `failure` | Arti |
|---|---|
| `null` | Belum diperiksa, atau sudah benar |
| `ownership` | TXT dengan token workspace ini belum ditemukan |
| `address` | Host belum mengarah ke KoriStay, masih punya alamat lain (termasuk `AAAA` lama), atau memakai proxy seperti Cloudflare |
| `taken` | Workspace lain sudah memverifikasi domain ini lebih dulu |
| `lookup` | DNS tidak menjawab. Coba lagi, record belum tentu salah |
| `ssl` | Hanya pada `failing`: sertifikat tidak terbit dalam 24 jam, misalnya karena record CAA |
| `dns` | Hanya pada `failing`: domain tidak mengarah ke KoriStay selama tiga hari |

Beberapa workspace boleh memasukkan domain yang sama selama belum ada yang terverifikasi. Domain menjadi milik workspace yang tokennya lebih dulu ditemukan di DNS, sampai statusnya `failing`. Setelah itu workspace lain boleh memverifikasinya.

Log mencatat `website.domain_added`, `website.domain_verified` per host, dan `website.domain_removed` dengan `host`. `website.domain_activated`, `website.domain_failed` (dengan `reason`), `website.domain_disabled` dan `website.domain_enabled` memakai `host`, sedangkan `website.primary_host_changed` memuat `host` lama dan baru. Perubahan oleh pemeriksaan otomatis tidak punya pelaku. Token tidak masuk log.

Di server, isi `SITES_IPS` dengan alamat IPv4 dan IPv6 publik server situs, dipisah koma, dan arahkan `sites.{SITES_DOMAIN}` ke alamat yang sama. Pemeriksaan otomatis memerlukan scheduler (`websites:check-domains`) dan queue worker.

#### Sertifikat domain sendiri

Reverse proxy di depan situs villa menerbitkan sertifikat saat domain pertama kali dibuka. Sebelum menerbitkan, proxy harus bertanya ke `GET /api/internal/site-certificates/{SITES_TLS_TOKEN}?domain={host}`. Jawaban `204` berarti boleh, dan `404` berarti tidak. Hanya host `dns_verified`, `ssl_pending` dan `active` yang boleh. Isi `SITES_TLS_TOKEN` dengan nilai acak yang panjang. Tanpa nilai itu semua permintaan ditolak. Jangan membuka path `/api/internal` ke internet.

Contoh untuk Caddy, belum dicoba di server sungguhan. Subdomain KoriStay memakai sertifikat wildcard di blok lain, dan `ask` hanya untuk domain sendiri.

```text
{
  on_demand_tls {
    ask http://127.0.0.1:8000/api/internal/site-certificates/{$SITES_TLS_TOKEN}
  }
}

https:// {
  tls {
    on_demand
  }
  reverse_proxy 127.0.0.1:3101
}
```

Laravel membuka `https://{host}/` langsung ke alamat di `SITES_IPS`, jadi server Laravel harus bisa mengakses port 443 di alamat itu. Domain dianggap aktif bila sertifikatnya sah dan situs menjawab `301` ke salah satu host workspace yang sama.

### Website untuk tamu dan pratinjau

Server situs villa membaca website per halaman. Semua endpoint publik tanpa login, wajib `X-Tenant`, dan menjawab `403` seperti endpoint publik lain bila paket workspace sudah berakhir.

| Method | Path relatif terhadap prefix API | Isi |
|---|---|---|
| GET | `/public/site` | Identitas, template, kontak, info usaha, SEO, navigasi, urutan unit dan logo |
| GET | `/public/site/pages` | Beranda |
| GET | `/public/site/pages/{slug}` | Halaman tambahan (3B) |
| GET | `/public/properties/{slug}` | Satu properti dengan teks website-nya |
| GET | `/public/units/{slug}` | Satu unit dengan semua fotonya |
| POST | `/erp/website/preview` | Token pratinjau, untuk `website.view` dengan cakupan `all` |

Tanpa token, `site` dan `pages` membaca versi tayang. Sebelum terbit pertama keduanya menjawab `404` dengan pesan "This website has not been published yet." Server situs tetap memakai profil host sampai pemilik menerbitkan. Slug yang tidak ada juga `404`.

```json
{
  "data": {
    "version": 3,
    "published_at": "2026-12-18T02:00:00.000000Z",
    "preview": false,
    "template": "rimba",
    "theme": null,
    "brand": {"name": "Rumah Sawah", "logo": "01JQ8KB0C1D2E3F4G5H6J7K8M9", "color": "#216a3c"},
    "contact": {"whatsapp": "+6281234567890", "email": null, "instagram": null},
    "legal": {"entity": null, "address": null},
    "seo": {"title": {"id": null, "en": null}, "description": {"id": null, "en": null}},
    "pages": [{"id": "home", "slug": "", "title": {"id": "Beranda", "en": "Home"}}],
    "unit_order": [12, 7],
    "media": {"01JQ8KB0C1D2E3F4G5H6J7K8M9": {"id": "01JQ8KB0C1D2E3F4G5H6J7K8M9", "alt": {"id": "Logo", "en": null}, "width": 600, "height": 400, "variants": [{"width": 480, "url": "https://..."}]}}
  }
}
```

- `unit_order` hanya memuat unit yang tayang. Urutkan unit menurut daftar itu, lalu unit lain menurut `id`.
- Halaman memuat `id`, `slug`, `title`, `seo_title`, `seo_description`, `sections`, `media` dan `properties`. Tamu hanya menerima bagian yang tampil. Bentuk bagian sama dengan draf.
- `media` berupa objek dengan ULID sebagai kunci, berisi foto `ready` yang dipakai bagian di halaman itu. Tamu hanya menerima foto publik, jadi alamatnya tidak kedaluwarsa. Objeknya `{}` bila kosong.
- Properti tampil di website selama memiliki unit yang tayang. `properties` di halaman berisi semua properti itu bila halaman punya bagian yang `data`-nya memuat `properties` di kontrak (lokasi dan aturan menginap), selain itu `[]`. `property` di bagian yang menunjuk properti di luar daftar itu dikirim `null`, artinya semua properti.
- Properti memuat `id`, `name`, `slug`, `type`, `address` (`street`, `city`, `province`, `postal_code`, `country_code`), `coordinates` (`latitude` dan `longitude`, atau null), `timezone`, `check_in_time` dan `check_out_time` (`HH:MM` atau null), serta `about`, `directions` dan `rules` dari `properties` di isi website. Email, telepon, deskripsi internal dan `settings` properti tidak dikirim. Sebelum terbit pertama ketiga teks bernilai null.
- `GET /public/units` kini memuat `property_id` dan `photos` berisi foto sampul saja. `GET /public/units/{slug}` memuat semua foto unit yang siap sesuai urutan. Foto publik memakai bentuk `id`, `alt`, `width`, `height` dan `variants`. Unit yang tidak tayang menghasilkan `404`.

**Pratinjau.** `POST /erp/website/preview` tanpa body mengembalikan `{"data": {"token": "...", "expires_at": "..."}}`. Token terikat ke satu workspace dan berlaku 15 menit. Minta token baru sebelum habis selama editor terbuka. Laravel tidak bisa mencabutnya lebih awal, jadi token tetap berlaku sampai waktunya habis walau akses pemintanya dicabut.

- Server pratinjau mengirim header `X-Preview-Token` bersama `X-Tenant` workspace yang sama ke `site`, `pages` dan `properties`. Jangan taruh token di URL, karena URL masuk log dan header `Referer`. Console memberikannya ke iframe lewat `postMessage`.
- Dengan token, jawaban dibaca dari draf, atau draf bawaan bila belum pernah disimpan. `version` dan `published_at` bernilai null dan `preview` bernilai true. Halaman memuat bagian tersembunyi dengan `visible: false` supaya pratinjau bisa memunculkannya lagi tanpa memuat ulang. Foto yang masih privat memakai alamat bertanda tangan yang berlaku 30 menit. Jawaban pratinjau dan token membawa `Cache-Control: private, no-store`.
- Token yang rusak, kedaluwarsa atau milik workspace lain menghasilkan `401` dengan pesan "The preview has expired. Open it again from the editor." Minta token baru, jangan tampilkan versi tayang sebagai gantinya.

## Respons yang diharapkan

| HTTP | Penggunaan |
|---|---|
| 200 / 201 / 204 | Berhasil membaca atau memperbarui, membuat, atau menghapus tanpa body |
| 401 | Token autentikasi tidak tersedia atau tidak valid |
| 402 | Paket workspace sudah penuh atau berakhir. Lihat [paket tenant](#paket-tenant) |
| 403 | Akses workspace atau tindakan ditolak |
| 404 | Resource tidak ditemukan dalam cakupan pengguna |
| 422 | Input gagal validasi |
| 429 | Batas request tercapai |

Nuxt meneruskan IP pengunjung, jadi batas per IP berlaku untuk tiap pengunjung. Batas request API adalah 300 per menit per akun yang login dan 60 per menit per IP tanpa login, dan 5 percobaan login per menit per kombinasi email dan IP. Hindari pesan yang mengungkap keberadaan data tenant lain.

## Administrasi tenant

Gunakan Bearer token super admin aktif dengan email terverifikasi. Backend mengabaikan `X-Tenant` pada route ini. Semua path di bawah relatif terhadap `/api/admin/tenants`. Parameter tenant dan undangan memakai ULID.

| Metode dan path | Perilaku |
|---|---|
| `GET /` | Filter `search` untuk nama atau slug, `status`, `page` dan `per_page`. Gunakan `archived=1` untuk daftar arsip saja. |
| `POST /` | Membuat tenant, [role bawaan](roles-and-permissions.md#role-bawaan) serta undangan owner dalam satu transaksi. `plan` opsional, bawaannya `starter`. |
| `GET /{tenant}` | Profil, owner dan undangan owner yang masih terbuka. |
| `PATCH /{tenant}` | Ubah nama, slug atau profil tanpa mengubah status dan owner. |
| `PUT /{tenant}/plan` | Tetapkan [paket tenant](#paket-tenant). |
| `PUT /{tenant}/website/subdomain` | Ganti `subdomain` situs villa. Format salah, nama cadangan atau subdomain yang sudah dipakai `422`. Alamat lama langsung berhenti dan tidak dialihkan. Tercatat sebagai `tenant.subdomain_changed`. |
| `DELETE /{tenant}` | Arsipkan tenant dan cabut semua undangan terbuka. |
| `POST /{tenant}/restore` | Pulihkan tenant tanpa menghidupkan kembali undangan. |
| `POST /{tenant}/suspend` | Tangguhkan tenant aktif. |
| `POST /{tenant}/reactivate` | Aktifkan kembali tenant yang ditangguhkan dan memiliki owner. |
| `POST /{tenant}/owner-invitations` | Kirim `owner_email` untuk tenant yang menunggu aktivasi tanpa undangan terbuka. |
| `POST /{tenant}/owner-invitations/{invitation}/resend` | Terbitkan pengganti dengan ULID baru, termasuk saat undangan kedaluwarsa. |
| `DELETE /{tenant}/owner-invitations/{invitation}` | Cabut undangan terbuka. |
| `POST /{tenant}/transfer-ownership` | Kirim ULID akun `current_owner_id` dan `new_owner_id`. Penerima harus aktif, terverifikasi dan anggota aktif tenant yang sama. |

Contoh body minimal untuk membuat tenant

```json
{
  "name": "Villa Pagi",
  "slug": "villa-pagi",
  "owner_email": "owner@example.com"
}
```

Profil opsional mencakup `email`, `phone`, `country_code`, `currency_code`, `timezone` dan `locale`. Respons `201` berisi `data.id`, `data.subdomain`, status `pending_activation` dan `data.owner_invitation.id`. Token hanya dikirim lewat email. Tenant aktif setelah owner menerima undangan melalui `POST /api/auth/invitations/accept`. Jika status atau owner berubah sebelum permintaan diproses, muat ulang detail tenant setelah respons `409`.

## Domain sendiri di semua workspace

Untuk super admin aktif, tanpa `X-Tenant`. Path relatif terhadap `/api/admin/domains`, dan parameternya ULID host.

| Metode dan path | Perilaku |
|---|---|
| `GET /` | Semua host, termasuk milik workspace yang diarsipkan. Filter `status` dan `search` (host, nama atau slug workspace), dengan `page` dan `per_page`. |
| `POST /{domain}/disable` | Mematikan domain beserta `www`-nya dan menjawab dengan kedua host. Subdomain kembali menjadi host utama. `409` bila workspace itu hanya mengetik domain yang sudah diverifikasi workspace lain. |
| `POST /{domain}/enable` | Mengembalikan kedua host ke `pending`, jadi DNS dan sertifikat diperiksa dari awal. |

Setiap host berisi `id`, `host`, `status`, `is_primary`, `failure`, `checked_at`, `verified_at`, `checks_until`, `created_at` dan `tenant` (`id`, `name`, `slug`, `status`, `archived_at`). Token dan record DNS tidak dikirim.

## Paket tenant

| Paket | Properti | Unit | Staf |
|---|---|---|---|
| `starter` | 1 | 3 | 3 |
| `professional` | 5 | 15 | 15 |
| `business` | 15 | 50 | Tanpa batas |

Angka berasal dari `App\Enums\TenantPlan` dan harus sama dengan `koristay-frontend/layers/shared/plans.ts`, yang dipakai halaman Harga dan console. Properti yang diarsipkan tidak dihitung. Staf mencakup anggota aktif selain owner dan undangan yang masih berlaku.

Tenant baru mendapat coba gratis 30 hari, dihitung sejak owner menerima undangan. Paket berlaku sampai akhir hari `ends_on` menurut zona waktu workspace. `ends_on` null berarti belum ada tanggal akhir.

Laravel menolak penambahan dengan `402` bila kuota penuh atau paket berakhir. Ini berlaku untuk `POST /erp/properties`, `POST /erp/units`, undangan staf termasuk kirim ulang, dan penerimaan undangan staf. Super admin di dalam workspace mengikuti batas yang sama. Turun ke paket yang lebih kecil tidak menghapus atau mengunci data. Yang berlebih tetap dapat dibaca, diubah dan dipesan.

| Setelah paket berakhir | Hasil |
|---|---|
| Daftar unit, ketersediaan, harga dan booking baru dari website | `403` dengan pesan yang sama seperti workspace nonaktif |
| `POST /public/bookings/lookup` dan `/transfer-proof` | Tetap terbuka |
| `POST /erp/bookings` | `402` |
| Login, reservasi yang sudah ada, pembayaran, laporan dan pengaturan di ERP | Tetap terbuka |

`GET /erp/workspace` dan administrasi tenant memuat blok `plan`. `limits` null berarti tanpa batas. Di `GET /erp/workspace`, isi `usage` null bila pengguna tidak memiliki izin melihat modulnya, atau hanya memegang sebagian properti untuk jumlah properti dan unit. Field `plan` hanya untuk penjelasan di antarmuka.

Pembayaran langganan masih di luar sistem. Super admin mencatat hasilnya lewat `PUT /api/admin/tenants/{tenant}/plan`. Ketiga field wajib dikirim.

```json
{"plan": "professional", "is_trial": false, "ends_on": "2027-12-16"}
```

Masa coba pada tenant yang sudah aktif wajib memiliki `ends_on`. Untuk tenant yang menunggu aktivasi, kirim null agar 30 hari dihitung saat owner bergabung. Perubahan tercatat sebagai `tenant.plan_changed`.

## Role dan undangan staf

Gunakan Bearer token akun terverifikasi dan `X-Tenant` berisi slug workspace aktif. Semua path di bawah relatif terhadap `/api/erp`. Owner dan super admin memiliki akses penuh. Kolom izin berlaku untuk staf dan tunduk pada [batas delegasi](roles-and-permissions.md#delegasi-di-api).

| Metode dan path | Izin staf | Hasil |
|---|---|---|
| `GET /permissions` | `roles.view` | Daftar nama izin global dalam `data` |
| `GET /roles` | `roles.view` | Daftar role tenant |
| `GET /roles/{role}` | `roles.view` | Detail role beserta izin |
| `POST /roles` | `roles.create` | Role baru, `201` |
| `PATCH /roles/{role}` | `roles.update` | Profil role atau penggantian seluruh daftar izin |
| `DELETE /roles/{role}` | `roles.delete` | `204` jika role tidak dipakai dan tanpa riwayat undangan |
| `GET /staff` | `staff.view` | Membership staf aktif dan daftar role per anggota |
| `PUT /staff/{member}/roles` | `staff.update` | Ganti role tanpa mengubah cakupan properti |
| `GET /staff/invitations` | `staff.view` | Undangan terbuka dengan status `pending` atau `expired` |
| `POST /staff/invitations` | `staff.invite` | Buat undangan staf, `201` |
| `POST /staff/invitations/{invitation}/resend` | `staff.invite` | Terbitkan undangan pengganti, `201` |
| `DELETE /staff/invitations/{invitation}` | `staff.invite` | Cabut undangan, `204` |

Contoh `POST /roles` untuk petugas lokasi

```json
{
  "name": "Petugas Ubud",
  "description": "Melihat properti yang ditugaskan",
  "permissions": ["properties.view"]
}
```

Gunakan `data.id` dari respons sebagai `role_id` pada `POST /staff/invitations`.

```json
{
  "email": "staf@example.com",
  "role_id": "01JQ8K9Z7V4M2T6W3N5X8Y1ABC"
}
```

Penerima menggunakan `POST /api/auth/invitations/accept` setelah login dan verifikasi email. Untuk mengganti role, ambil ULID membership dari `data[].id` pada `GET /staff`. Kirim `{"role_ids":["01JQ8K9Z7V4M2T6W3N5X8Y1ABC"]}` ke `PUT /staff/{member}/roles`. Array kosong mencabut semua role dan mempertahankan membership.

Referensi lintas tenant menghasilkan `404`. Izin yang tidak cukup menghasilkan `403`. Undangan ganda dan konflik penghapusan role menghasilkan `409`. Nama role dilindungi, izin di luar katalog dan field yang tidak didukung menghasilkan `422`.

## Activity log dan audit trail

API audit hanya menyediakan pembacaan. Gunakan Bearer token akun aktif dan terverifikasi. Parameter `{activity}` memakai ULID log.

| Endpoint | Cakupan |
|---|---|
| `GET /api/erp/activity-logs` | Daftar log dalam workspace `X-Tenant` |
| `GET /api/erp/activity-logs/{activity}` | Detail dalam cakupan yang sama |
| `GET /api/admin/activity-logs` | Super admin dapat melihat semua tenant, arsip dan aktivitas platform |
| `GET /api/admin/activity-logs/{activity}` | Detail khusus super admin |

Owner dan super admin dapat membaca seluruh log workspace aktif melalui ERP. Staf memerlukan `activity-logs.view` dan mengikuti [aturan lokasi](roles-and-permissions.md#akses-audit). Akses tanpa izin menghasilkan `403`. ULID di luar cakupan menghasilkan `404`. Filter tidak dapat memperluas cakupan.

### Filter daftar

| Parameter | Nilai |
|---|---|
| `event` | Nama event persis, misalnya `property.updated` |
| `actor_id` | ULID akun pelaku |
| `property_id` | ULID properti |
| `from` dan `to` | Tanggal `YYYY-MM-DD` dalam UTC, kedua tanggal termasuk |
| `page` dan `per_page` | Mulai halaman 1, default 20, maksimal 100 per halaman |
| `tenant_id` | ULID tenant, hanya untuk daftar admin |
| `platform_only=1` | Hanya aktivitas tanpa tenant, khusus daftar admin |

Contoh permintaan audit lokasi

```http
GET /api/erp/activity-logs?event=property.updated&from=2026-12-01&to=2026-12-14&per_page=20 HTTP/1.1
Authorization: Bearer <sanctum-token>
X-Tenant: bali-luxury
Accept: application/json
```

Daftar diurutkan dari yang terbaru, lalu ID internal menurun untuk waktu yang sama. Respons memakai `data`, `links` dan `meta`. Detail memakai `data` dengan struktur berikut.

```json
{
  "data": {
    "id": "01JQ8K9Z7V4M2T6W3N5X8Y1ABD",
    "event": "property.updated",
    "created_at": "2026-12-14T01:30:00.000000Z",
    "tenant_id": "01JQ8K9Z7V4M2T6W3N5X8Y1ABE",
    "property_id": "01JQ8K9Z7V4M2T6W3N5X8Y1ABC",
    "actor": {"id": "01JQ8K9Z7V4M2T6W3N5X8Y1ABF", "name": "Sarah"},
    "subject": {"type": "property", "id": "01JQ8K9Z7V4M2T6W3N5X8Y1ABC"},
    "old_values": {"status": "draft"},
    "new_values": {"status": "active"},
    "metadata": {"fields": ["status"]}
  }
}
```

`actor` menunjukkan akun pelaku dengan nama saat ini, atau null untuk tindakan tanpa akun seperti pembatalan otomatis dan pemesanan publik. `subject.id` bernilai null untuk objek tanpa ULID seperti unit dan booking, serta catatan lama tanpa ULID objek. API tidak mengembalikan ID internal, IP, user agent atau isi kredensial. Perubahan field sensitif seperti email atau settings hanya mencatat nama field yang diizinkan.
