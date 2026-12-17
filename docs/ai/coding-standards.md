# Standar coding dan verifikasi

[Panduan utama](../../AGENTS.md) · [Kontrak API](../api-conventions.md)

## Cara bekerja

- Jangan mengarang API, package atau file. Periksa `composer.lock`, `package-lock.json` dan kode di sekitarnya sebelum memakai sesuatu.
- Ubah sesedikit mungkin. Ikuti pola file tetangga. Jangan menambah abstraksi, dependensi atau komentar yang tidak diminta.
- Jangan melaporkan selesai sebelum dijalankan. Bedakan dalam laporan: terbukti lewat tes, disimpulkan dari membaca kode, dan dugaan.
- Bila dokumen dan perilaku kode berbeda, laporkan. Jangan diam-diam memilih salah satu.
- Dokumentasi baru hanya dibuat bila diminta. Kontrak API dan status yang sudah ada tetap diperbarui bersama kodenya.

## Tes

| Perubahan | Sebelum commit |
|---|---|
| Laravel | Tes terkait, lalu `composer test`. Skema, constraint dan query tanggal juga `composer test:pgsql` |
| Tampilan atau alur Nuxt | `npm run build` lalu `npm test` |
| Kontrak antara console atau sites dan Laravel | `npm run test:laravel` |
| Hanya dokumen | Tidak perlu |

Lint, tipe dan build tidak menggantikan tes. Bila tes lama gagal karena tampilannya sengaja diubah, perbarui tesnya pada commit yang sama. Jangan melemahkan tes supaya lulus. Bila pengguna meminta tanpa tes, catat utangnya di `.private/todo.md` bagian Kualitas.

## Backend

Jalankan dari `koristay-backend/`.

`composer dev` menyalakan API di port 8000, antrean, log dan ketiga aplikasi Nuxt (port 3100, 3101, 3102) dalam satu terminal. Proses tambahan didaftarkan di `AppServiceProvider`.

- Logika bisnis berada di `app/Actions/<Modul>` dengan `AsAction`. Route menunjuk langsung ke kelas action. Lihat `routes/api.php`.
- Buat file dengan `php artisan make:* --no-interaction`. Status memakai PHP backed enum di `app/Enums`.
- Model milik tenant memakai trait `BelongsToTenant`. `tenant_id` diisi server dan tidak masuk `$fillable`.
- Respons memakai API Resource. Resource Phase 1 mengirim ULID sebagai `id`.
- Uang disimpan sebagai bilangan bulat dengan kode mata uang. Tanggal `Y-m-d`, waktu ISO 8601 UTC.
- Setelah mengubah PHP jalankan `vendor/bin/pint --dirty`. CI menjalankan `vendor/bin/pint --test` untuk seluruh backend.

| Pemeriksaan | Perintah |
|---|---|
| Format | `vendor/bin/pint --test` |
| Tes cepat, SQLite | `composer test` |
| Tes PostgreSQL, database `koristay_test` | `composer test:pgsql` |
| Satu tes | `php artisan test --compact --filter=NamaTes` |

Perubahan skema, constraint atau query tanggal wajib lulus di PostgreSQL. SQLite tidak punya exclusion constraint, tidak membatasi panjang `varchar` dan menyimpan `date` sebagai teks. Tes ditulis dengan Pest dan factory. Jangan menghapus tes tanpa persetujuan.

## Frontend

Jalankan dari `koristay-frontend/` dengan Node 26.

- TypeScript strict. Komponen, tipe API dan token desain yang dipakai lebih dari satu aplikasi masuk `layers/shared`.
- Otorisasi bisnis tetap di Laravel. Frontend hanya menyembunyikan menu, tidak menentukan hak.
- Token Laravel disimpan di server Nitro pada console. Jangan mengirimnya ke browser.
- Pakai `useFetch`, `useAsyncData` dan `$fetch` bawaan Nuxt. Jangan menambah store global tanpa kebutuhan yang jelas.

| Pemeriksaan | Perintah |
|---|---|
| Lint | `npm run lint` |
| Tipe | `npm run typecheck` |
| Build ketiga aplikasi | `npm run build` |
| Playwright, memakai hasil build | `npm test` |
| Integrasi dengan Laravel | `npm run test:laravel` |

## Git

- Commit, push, merge dan deploy hanya atas permintaan pengguna.
- Pesan commit satu baris dengan format `kategori/pesan`, misalnya `feat/add villa templates`. Tanpa atribusi agen dan tanpa baris "Generated with".
- Jangan commit `.env`, `.mcp.json`, `.claude/`, `CLAUDE.md` atau `.private/`.
- CI backend berjalan untuk push ke `main` dan pull request yang menyentuh `koristay-backend/`.
