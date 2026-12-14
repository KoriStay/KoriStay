# Konvensi API ERP Phase 1

[Arsitektur](architecture.md) · [Konteks tenant](multi-tenancy.md) · [Desain database](database-design.md)

**Contoh di bawah menggambarkan kontrak target.** Backend saat ini memakai prefix `/api` tanpa versi. Contoh rancangan menggunakan `/api/v1`. Penerapan prefix versi dan transisi klien lama perlu diselaraskan saat implementasi. Autentikasi dan resolusi workspace sudah tersedia di bawah `/api`. Endpoint CRUD properti masih berupa rancangan.

## Identitas resource

| Penggunaan | Contoh |
|---|---|
| PK dan FK internal | `properties.id = 125`, `properties.tenant_id = 12` |
| Field JSON dan parameter URL resource | `id = "01JQ8K9Z7V4M2T6W3N5X8Y1ABC"` |
| Workspace pada URL frontend | `/bali-luxury/properties/01JQ8K9Z7V4M2T6W3N5X8Y1ABC` |
| Kode operasional properti | `UBD` |

Resource API memetakan ULID ke field `id` bertipe string. Gunakan ULID juga untuk referensi seperti `role_id` yang diterima dari klien. Resolusi menjadi bigint dilakukan di server dalam scope yang sesuai. Jangan mengekspos primary key numerik, `tenant_id`, hash atau token undangan melalui resource. Token autentikasi hanya diberikan melalui respons autentikasi yang sesuai.

Slug workspace unik secara global. Reservasi slug sistem seperti `admin`, `login`, `api` dan `workspaces`. Tautan undangan menggunakan token sekali pakai. ULID undangan saja tidak memberikan hak untuk menerimanya.

## Authentication dan workspace yang tersedia

Gunakan JSON dan header `Accept: application/json`. Untuk akun yang sudah login, kirim `Authorization: Bearer <token>`. Endpoint autentikasi bersifat global dan mengabaikan `X-Tenant`.

| Method dan path | Input atau akses | Hasil |
|---|---|---|
| POST `/api/auth/register` | `name`, `email`, `token` undangan, `password`, `password_confirmation` | 201, akun baru dan email verifikasi. Membership menunggu penerimaan |
| POST `/api/auth/login` | `email`, `password`, `device_name` opsional | 200, token perangkat dan profil |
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
  "workspaces": [
    {"id": "01JQ8K9Z7V4M2T6W3N5X8Y1ABE", "name": "Bali Luxury", "slug": "bali-luxury", "is_owner": false},
    {"id": "01JQ8K9Z7V4M2T6W3N5X8Y1ABF", "name": "Kori Villa", "slug": "kori-villa", "is_owner": true}
  ]
}
```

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
    "is_super_admin": false,
    "is_owner": false,
    "roles": ["Villa Manager"],
    "permissions": ["properties.view"],
    "property_access": "selected",
    "property_ids": ["01JQ8K9Z7V4M2T6W3N5X8Y1ABC"]
  }
}
```

Untuk akses `all`, `property_ids` bernilai null. Untuk `selected`, array kosong berarti tidak ada penugasan. Unit dan booking saat ini hanya terkait tenant, sehingga akses ERP ke kedua modul memerlukan cakupan seluruh properti sampai relasi properti tersedia. Hak owner dan super admin ditandai secara khusus dan daftar role operasional untuk keduanya kosong.

## Request properti

```http
GET /api/v1/erp/properties/01JQ8K9Z7V4M2T6W3N5X8Y1ABC HTTP/1.1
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

Gunakan Eloquent API Resource dengan field eksplisit dan pembungkus `data`. Untuk daftar, terapkan scope sebelum pagination. Sertakan `links` dan `meta`. Default 20 hasil per halaman, `per_page` 1–100, urutan stabil berdasarkan ID internal.

## Respons yang diharapkan

| HTTP | Penggunaan |
|---|---|
| 200 / 201 / 204 | Berhasil membaca atau memperbarui, membuat, atau menghapus tanpa body |
| 401 | Token autentikasi tidak tersedia atau tidak valid |
| 403 | Akses workspace atau tindakan ditolak |
| 404 | Resource tidak ditemukan dalam cakupan pengguna |
| 422 | Input gagal validasi |
| 429 | Batas request tercapai |

Pertahankan batas awal 60 request API per menit per pengguna atau IP, dan 5 percobaan login per menit per kombinasi email dan IP. Hindari pesan yang mengungkap keberadaan data tenant lain.

## Administrasi tenant

Gunakan Bearer token super admin aktif dengan email terverifikasi. Backend mengabaikan `X-Tenant` pada route ini. Semua path di bawah relatif terhadap `/api/admin/tenants`. Parameter tenant dan undangan memakai ULID.

| Metode dan path | Perilaku |
|---|---|
| `GET /` | Filter `search` untuk nama atau slug, `status`, `page` dan `per_page`. Gunakan `archived=1` untuk daftar arsip saja. |
| `POST /` | Membuat tenant, role `front_desk` dan `housekeeping` serta undangan owner dalam satu transaksi. |
| `GET /{tenant}` | Profil, owner dan undangan owner yang masih terbuka. |
| `PATCH /{tenant}` | Ubah nama, slug atau profil tanpa mengubah status dan owner. |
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

Profil opsional mencakup `email`, `phone`, `country_code`, `currency_code`, `timezone` dan `locale`. Respons `201` berisi `data.id`, status `pending_activation` dan `data.owner_invitation.id`. Token hanya dikirim lewat email. Tenant aktif setelah owner menerima undangan melalui `POST /api/auth/invitations/accept`. Jika status atau owner berubah sebelum permintaan diproses, muat ulang detail tenant setelah respons `409`.
