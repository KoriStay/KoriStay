# KoriStay

Panduan bersama untuk Codex, Claude Code, dan Gemini CLI. Bekerja dari root monorepo. Bila mulai dari subfolder, cari root lewat `git rev-parse --show-toplevel`. Baca panduan area terkait sebelum mengubah file, termasuk ketika satu tugas menyentuh kedua aplikasi.

## Mulai dari sini

Lakukan sebelum mengubah apa pun.

1. Jalankan `git status -sb` dan `git log --oneline -5`. Bila ada perubahan yang bukan milikmu atau branch aktif bukan branch-mu, beri tahu pengguna dulu.
2. Baca bagian terkait di `.private/decisions.md` dan `.private/todo.md`, lalu ikuti `.private/claude/workflow.md`. Itu repo privat terpisah di folder yang sama dan diabaikan Git. **Bila `.private` tidak ada, katakan kepada pengguna sebelum mulai.** Keputusan produk ada di sana dan bisa terlanggar tanpa disadari.
3. Buka panduan area dan dokumen pada tabel tugas di bawah.
4. Bila permintaan pengguna berbeda dari keputusan lama, sebutkan perbedaannya. Permintaan terbaru yang berlaku.

## Panduan area

- Laravel di [koristay-backend/AGENTS.md](koristay-backend/AGENTS.md). Panduan framework dihasilkan Laravel Boost. Jika MCP tidak tersedia, gunakan kode lokal, Composer, Artisan dan pengujian yang relevan.
- Nuxt di [koristay-frontend/AGENTS.md](koristay-frontend/AGENTS.md). Perintah npm dijalankan dari folder frontend.
- [Arsitektur dan status](docs/ai/architecture.md) membedakan implementasi, demo, dan rencana. Jangan menganggap usulan terakhir sudah disetujui.

## Pembagian kerja

| Agen | Area utama | Branch |
|---|---|---|
| Claude Code | `koristay-backend/`, skema, kontrak API | `claude/main`, `claude/*` |
| Codex | `koristay-frontend/` | `codex/main`, `codex/*` |

Keduanya bertemu di `develop`. Pengguna boleh memindahkan tugas ke agen lain. Perubahan API dicatat di [kontrak API](docs/api-conventions.md) dan [kontrak console](docs/erp-frontend-contract.md) pada commit yang sama, karena agen lain bekerja dari sana.

Satu folder kerja dipakai satu agen pada satu waktu. Untuk kerja paralel, beri agen kedua folder sendiri dari `develop`, misalnya `git worktree add ../KoriStay-codex -b codex/nama-tugas develop`. Pasang dependensi dan `.env` di sana, dan baca `.private` dari folder utama.

## Panduan menurut tugas

| Tugas | Baca |
|---|---|
| Perubahan kode dan verifikasi | [Standar coding](docs/ai/coding-standards.md) dan [kontrak API](docs/api-conventions.md) |
| Skema, ID, constraint, performa query | [Database](docs/ai/database.md) |
| Akun, tenant, peran, properti, log | [Keamanan](docs/ai/security.md) |
| Antarmuka, template, SEO | [Design system](docs/ai/design-system.md) |
| Memuat skill dan melanjutkan sesi | [Panduan agen](docs/ai/README.md) |

## Aturan lintas aplikasi

- Jawab dalam bahasa pengguna. Periksa versi yang dipasang, implementasi dan tes sebelum mengandalkan contoh. Laporkan bila dokumentasi dan perilaku aplikasi berbeda.
- User global dapat masuk ke banyak workspace. Verifikasi akses di Laravel sesuai tindakan dan cakupan properti. Periksa membership untuk owner dan staf. Akses super admin ke workspace dicatat. Jangan mengandalkan pilihan tenant di browser untuk otorisasi.
- ID internal bigint. Resource Phase 1 memakai ULID di API dan URL. Periksa kontrak unit dan booking lama sebelum mengubah format.
- Perubahan perilaku disertai tes. Jalankan tes yang terkait sebelum commit, dan perbarui tes lama pada commit yang sama bila tampilannya memang berubah. Bila pengguna meminta tanpa tes, ikuti, sebutkan di laporan dan catat sebagai utang tes di `.private/todo.md`.
- Pisahkan perubahan yang diminta dari pekerjaan lain. Jangan menimpa perubahan lokal, mereset database, melakukan commit, push, merge atau deploy tanpa instruksi pengguna yang mencakup tindakan itu.
- Bila diminta commit, gunakan satu baris `kategori/pesan`, misalnya `feat/add villa templates`. Tanpa atribusi agen. Ikuti branch yang diminta pengguna.
- Jangan masukkan rahasia, `.env`, konfigurasi MCP lokal, direktori privat atau instruksi Claude lokal ke commit. Gunakan placeholder pada contoh. Laporkan tes yang benar-benar dijalankan, keterbatasan dan keputusan yang perlu dikonfirmasi.
