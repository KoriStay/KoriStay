# KoriStay ERP · Arsitektur Phase 1

**Rancangan target · 14 Desember 2026.** Mulai dari sini untuk memahami batas Phase 1. Dokumen ini memandu implementasi berikutnya. Perilaku backend saat ini masih berbeda di beberapa bagian.

Satu **tenant** mewakili satu bisnis. Di antarmuka, pengguna menyebutnya **workspace**. Satu akun dapat menjadi owner di Bali Luxury dan staf di Kori Villa. Setiap bisnis mengelola satu atau banyak properti tanpa perlu membuat akun baru untuk setiap villa.

## Peta dokumentasi

| Pertanyaan | Dokumen acuan |
|---|---|
| Tabel dan constraint apa yang dibutuhkan? | [Desain database](database-design.md) |
| Bagaimana dua tab bisa membuka workspace berbeda? | [Isolasi tenant](multi-tenancy.md) |
| Siapa boleh mengubah role atau melihat properti? | [Role dan permission](roles-and-permissions.md) |
| Kapan bisnis aktif dan siapa yang mengundang owner? | [Onboarding](onboarding-flow.md) |
| ID apa yang dikirim frontend? | [Konvensi API](api-conventions.md) |

## Struktur aplikasi

```mermaid
flowchart TD
    A[Administrasi platform] --> API[Laravel 13 API]
    B[Workspace ERP] --> API
    API --> I[Identitas dan autentikasi]
    API --> T[Tenant dan undangan]
    API --> R[Membership dan hak akses]
    API --> P[Properti]
    I & T & R & P --> DB[(PostgreSQL)]
    T --> Q[Antrean email setelah commit]
```

KoriStay memakai **modular monolith**. Satu aplikasi Laravel menjalankan modul melalui Laravel Actions. Sanctum mengenali akun, Spatie Permission Teams mengatur role staf per tenant, dan PostgreSQL menyimpan data dalam satu skema bersama. Modul berbagi transaksi sehingga aktivasi tenant dan pencatatan owner dapat berhasil atau gagal bersama. Konsekuensinya, setiap jalur akses data bisnis harus menjaga konteks tenant, termasuk job di antrean.

| Modul | Tanggung jawab Phase 1 |
|---|---|
| Identitas | Login, logout, pemulihan password, verifikasi email, pendaftaran lewat undangan |
| Administrasi platform | Super admin membuat tenant, mengundang owner dan mengelola status |
| Workspace | Pemilihan tenant, pengelolaan staf, role dan izin |
| Properti | Data lokasi, status, zona waktu dan penugasan staf |
| Audit | Mencatat pelaku asli dan perubahan, lalu membatasi [akses riwayat](api-conventions.md#activity-log-dan-audit-trail) per tenant dan properti |

## Batas cakupan

Phase 1 menyiapkan properti untuk villa utuh, beberapa villa dalam satu bisnis, dan properti dengan banyak unit. Satu properti mewakili satu lokasi yang dikelola. Pemodelan tipe unit, kamar fisik, alokasi, harga dan reservasi masuk fase berikutnya. Backend sudah memiliki fitur unit dan booking yang perlu dijaga saat migrasi kelak.

Housekeeping dapat menjadi nama role sejak awal. Pengelolaan tugas housekeeping, maintenance, pembayaran, langganan, website, marketplace dan investor berada di luar Phase 1. Onboarding dirancang hybrid. Saat peluncuran awal, hanya super admin yang dapat membuat tenant.

## Status implementasi

Skema awal sudah memakai akun global, membership, status tenant dan role per bisnis. Setiap request ERP memerlukan slug workspace melalui `X-Tenant`. Login dan profil memakai ULID untuk akun dan workspace. Endpoint unit dan booking yang sudah ada masih memakai ID numerik.

Backend menyediakan API administrasi tenant, undangan owner dan staf, katalog izin, role kustom dan penugasan role. API properti dan penugasan lokasi membatasi akses ERP ke properti, unit dan booking sesuai cakupan anggota.

## Skenario penerimaan lintas modul

1. Super admin membuat bisnis dan mengundang owner. Tenant aktif hanya setelah undangan diterima.
2. Owner mengundang staf yang sudah memiliki akun di bisnis lain. Akun tetap satu dan izin kedua bisnis tetap terpisah.
3. Staf yang hanya ditugaskan di Ubud tidak melihat data Canggu dalam daftar, detail atau audit.
4. Super admin masuk ke workspace tanpa menjadi anggota. Audit tetap mencatat identitas super admin.
5. Menghapus akses ke satu workspace tidak menghapus akun atau membership di bisnis lain.
