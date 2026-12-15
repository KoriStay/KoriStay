# KoriStay

Panduan bersama untuk Codex, Claude Code, dan Gemini CLI. Bekerja dari root monorepo. Bila mulai dari subfolder, cari root lewat `git rev-parse --show-toplevel`. Baca panduan area terkait sebelum mengubah file, termasuk ketika satu tugas menyentuh kedua aplikasi.

- Laravel di [koristay-backend/AGENTS.md](koristay-backend/AGENTS.md). Panduan framework dihasilkan Laravel Boost. Jika MCP tidak tersedia, gunakan kode lokal, Composer, Artisan dan pengujian yang relevan.
- Nuxt di [koristay-frontend/AGENTS.md](koristay-frontend/AGENTS.md). Perintah npm dijalankan dari folder frontend.
- [Arsitektur dan status](docs/ai/architecture.md) membedakan implementasi, demo, dan rencana. Untuk melanjutkan pekerjaan, cek permintaan terakhir, `git status -sb`, perubahan lokal termasuk file baru, dan catatan area bila tersedia. Jangan menganggap usulan terakhir sudah disetujui.

Jika tersedia, ikuti alur catatan lokal di `.private/claude/workflow.md`. Simpan catatan privat di luar repo utama.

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
- Pisahkan perubahan yang diminta dari pekerjaan lain. Jangan menimpa perubahan lokal, mereset database, melakukan commit, push, merge atau deploy tanpa instruksi pengguna yang mencakup tindakan itu.
- Bila diminta commit, gunakan satu baris `kategori/pesan`, misalnya `feat/add villa templates`. Tanpa atribusi agen. Ikuti branch yang diminta pengguna.
- Jangan masukkan rahasia, `.env`, konfigurasi MCP lokal, direktori privat atau instruksi Claude lokal ke commit. Gunakan placeholder pada contoh. Laporkan tes yang benar-benar dijalankan, keterbatasan dan keputusan yang perlu dikonfirmasi.
