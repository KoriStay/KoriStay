# Panduan agen

[Panduan utama](../../AGENTS.md) · [Arsitektur dan status](architecture.md)

Satu sumber aturan untuk Codex, Claude Code dan Gemini CLI. Aturan ditulis sekali di `AGENTS.md` dan `docs/ai/`. File per alat hanya mengimpor panduan itu.

## File yang dimuat tiap alat

| Alat | File masuk | Catatan |
|---|---|---|
| Codex | `AGENTS.md` di root dan di folder area | Skill proyek di `.agents/skills/` |
| Claude Code | `CLAUDE.md` di root dan di folder area, masing-masing mengimpor `AGENTS.md` lewat `@./AGENTS.md` | Tidak di-track. Claude Code hanya membaca `AGENTS.md` langsung bila tidak ada `CLAUDE.md`. Skill dibaca dari `.claude/skills/`, bukan dari `.agents/` |
| Gemini CLI | `GEMINI.md` di root dan di folder area, masing-masing mengimpor `AGENTS.md` | Skill proyek di `.agents/skills/` atau `.gemini/skills/` |

Panduan folder area dimuat saat alat bekerja di folder tersebut. Bila belum termuat, buka sendiri `koristay-backend/AGENTS.md` atau `koristay-frontend/AGENTS.md` sebelum mengubah file di sana.

`koristay-backend/CLAUDE.md` dan skill framework di `koristay-backend/.claude/skills/` dihasilkan Laravel Boost. Perbarui dengan `php artisan boost:update`, jangan disunting manual.

## Skill

Skill adalah folder berisi `SKILL.md`. Bila alat tidak memuatnya otomatis, baca file itu langsung sebelum mengerjakan bidangnya.

| Bidang | Skill | Lokasi |
|---|---|---|
| Struktur Nuxt dan layer bersama | `frontend-architecture` | `.agents/skills/` |
| Resolusi host, workspace dan cache | `frontend-tenant-safety` | `.agents/skills/` |
| Metadata, canonical, sitemap, bahasa | `seo-standards` | `.agents/skills/` |
| Template situs villa dan halaman unit | `villa-template` | `.agents/skills/` |
| Gambar, font dan pengukuran performa | `frontend-performance` | `.agents/skills/` |
| Laravel, Eloquent, pengujian | `laravel-best-practices`, `testing-best-practices` | `koristay-backend/.claude/skills/` |

Skill lokal yang tidak di-track dapat tersedia di `.claude/skills/` dan `koristay-backend/.claude/skills/`, misalnya untuk isolasi tenant, aturan booking, permission, desain database dan kontrak API. Gunakan bila ada. Bila tidak ada, dokumen di `docs/` dan `docs/ai/` memuat aturan yang sama.

Skill pihak ketiga seperti `nuxt-ui`, `nuxtjs-seo` dan panduan PostgreSQL dipasang per alat di mesin masing-masing. Jangan menganggapnya tersedia. Periksa dulu.

## Melanjutkan sesi

1. Baca permintaan terakhir pengguna. Usulan agen sebelumnya belum tentu disetujui.
2. Jalankan `git status -sb` dan `git log --oneline -5`. Periksa perubahan lokal, termasuk file baru yang belum di-track.
3. Baca [status](architecture.md) untuk membedakan yang sudah berjalan, yang masih demo dan yang baru rencana.
4. Buka panduan area dan skill sesuai tugas.
5. Sebelum melaporkan selesai, jalankan pemeriksaan di [standar coding](coding-standards.md) dan sebutkan mana yang benar-benar dijalankan.

## Memelihara panduan

- Aturan baru masuk ke `AGENTS.md` atau dokumen `docs/ai/` yang sesuai. Jangan menulis aturan di `GEMINI.md` atau `CLAUDE.md`.
- Perbarui [status](architecture.md) ketika sebuah modul selesai atau ruang lingkup berubah.
- Panduan ini di-track. Jangan memasukkan rahasia, catatan pribadi atau data pelanggan.
