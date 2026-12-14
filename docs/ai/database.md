# Database

[Panduan utama](../../AGENTS.md) · Rincian tabel di [desain database](../database-design.md)

PostgreSQL, satu database dan satu skema bersama. Setiap tabel bisnis membawa `tenant_id`.

## Identitas

- `id bigint` untuk primary key dan foreign key internal. Tidak pernah keluar lewat API resource Phase 1.
- `ulid char(26)` unik dan tidak berubah untuk API dan URL. Tabel pivot tidak memerlukannya.
- `slug` untuk URL yang dibaca manusia, `code` untuk kode operasional. Keduanya unik dalam lingkupnya.
- Endpoint unit dan booking lama masih memakai ID numerik. Periksa route sebelum mengubah formatnya.

## Konvensi

| Hal | Aturan |
|---|---|
| Nama tabel | jamak, snake_case |
| Status | `varchar` dengan PHP backed enum dan CHECK yang selaras |
| Uang | bilangan bulat dalam satuan terkecil, disertai kode ISO 4217 |
| Waktu | `timestamptz`, UTC. Jam check-in dan check-out memakai waktu lokal properti |
| Zona waktu, negara | IANA, ISO 3166-1 alpha-2 |
| Konfigurasi lentur | `jsonb`. Hak akses dan ownership tidak boleh disimpan di JSON |
| Soft delete | Entitas bisnis utama seperti tenant dan properti |

## Integritas lintas tenant

- Tabel induk milik tenant memiliki `UNIQUE (tenant_id, id)`. Tabel anak memakai foreign key komposit `(tenant_id, <induk>_id)`, sehingga referensi silang ditolak database walau penulisan datang dari job atau seeder.
- Maksimal satu owner per tenant lewat indeks unik parsial pada `tenant_members`. Indeks hanya membatasi batas atas. Aktivasi dan transfer ownership memastikan tepat satu owner aktif dalam satu transaksi dengan mengunci baris tenant.
- Satu undangan owner terbuka per tenant lewat indeks unik parsial.
- Booking dilindungi exclusion constraint pada rentang tanggal setengah terbuka, sehingga check-in boleh di hari check-out tamu sebelumnya. Riwayat keuangan tidak ikut terhapus.
- `activity_logs` hanya bisa ditambah. Trigger menolak UPDATE dan DELETE.

## Migration

Selama belum ada deployment yang menyimpan data, ubah langsung migration `create_*` asalnya. Jangan membuat migration transisi, kolom sementara atau backfill. Urutkan induk sebelum anak. Setelah ada data yang harus dipertahankan, aturan ini berganti menjadi migration bertahap.

Menulis ulang migration tidak memberi izin mereset database pengembang. Tanyakan dulu sebelum menjalankan `migrate:fresh` di luar database tes.

## Query

- Query bisnis berjalan dalam `TenantScope`. Akses lintas tenant ditulis eksplisit dengan `withoutGlobalScope(TenantScope::class)` dan hanya untuk operasi platform.
- Terapkan filter cakupan properti sebelum pencarian, penghitungan dan pagination.
- Indeks kolom pencarian tenant dan foreign key. Perhatikan kolom terdepan pada indeks yang sudah ada sebelum menambah yang baru.
- Hindari N+1 dengan eager loading. Ukur jumlah query pada daftar yang sering dipakai.

## Verifikasi

Jalankan `composer test` dan `composer test:pgsql`. Uji pembuatan skema dari nol, rollback, seeding ulang, pelanggaran lintas tenant, owner ganda dan akses tanpa konteks tenant.
