# Panduan agen

[Panduan utama](../../AGENTS.md) · [Arsitektur dan status](architecture.md) · [Roadmap resmi](roadmap.md)

Satu sumber aturan untuk Codex, Claude Code dan Gemini CLI. Aturan ditulis sekali di `AGENTS.md` dan `docs/ai/`. File per alat mengimpor panduan itu, kecuali panduan framework yang dikelola Laravel Boost.

## File yang dimuat tiap alat

| Alat | File masuk | Catatan |
|---|---|---|
| Codex | `AGENTS.md` di root dan di folder area | Skill proyek di `.agents/skills/` |
| Claude Code | `CLAUDE.md` root dan frontend mengimpor `@./AGENTS.md`. Backend memakai file Boost sendiri | Lokal dan diabaikan Git. Gunakan impor eksplisit karena pemuatan langsung bergantung pada versi dan pengaturan. Skill di `.claude/skills/` |
| Gemini CLI | `GEMINI.md` di root dan di folder area, masing-masing mengimpor `AGENTS.md` | Skill proyek di `.agents/skills/` atau `.gemini/skills/` |

Panduan folder area dimuat saat alat bekerja di folder tersebut. Bila belum termuat, buka sendiri `koristay-backend/AGENTS.md` atau `koristay-frontend/AGENTS.md` sebelum mengubah file di sana.

`koristay-backend/CLAUDE.md` dan skill framework di `koristay-backend/.claude/skills/` dihasilkan Laravel Boost. Periksa `koristay-backend/boost.json` sebelum menjalankan `php artisan boost:update`. Konfigurasi saat ini hanya memilih Claude Code. Tanpa `CLAUDE.md`, perintah itu menulis ke `koristay-backend/AGENTS.md` dan mencantumkan versi PHP mesin lokal. Periksa `git diff` sesudahnya, karena proyek dan CI memakai PHP 8.4. Periksa juga `koristay-backend/AGENTS.md` untuk Codex dan Gemini ketika memperbarui Boost. Jangan menyunting blok hasil generator secara manual.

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

## Menyiapkan skill lokal

Jalankan dari root checkout di WSL, Linux atau Git Bash di Windows. Di Windows skrip memakai junction. Perintah pertama membuat tautan yang belum ada. Perintah kedua memeriksa tautan tanpa mengubah file.

```sh
bash scripts/agent-skills.sh --link
bash scripts/agent-skills.sh
```

Dengan `.private`, jalankan `bash .private/sync.sh push` sekali setelah clone. Perintah itu memasang `CLAUDE.md`, skill privat dan semua tautan. Dari PowerShell gunakan `& "C:\Program Files\Git\bin\bash.exe" .private/sync.sh push`, karena `bash` bisa membuka WSL.

Lima skill frontend di `.agents/skills/` tersedia setelah clone. Skrip menautkannya ke `.claude/skills/`. Jika skill privat atau Boost sudah ada, skrip menautkannya ke `.agents/skills/` agar bisa dibaca dari root. Semua tautan lokal diabaikan Git. Jika ada konflik, periksa sumber dan tujuan sebelum menyelesaikannya. Skrip tidak mengganti file yang sudah ada.

Untuk memakai salinan lokal `nuxt-ui`, `nuxtjs-seo` dan `supabase-postgres-best-practices` dari satu direktori tepercaya, jalankan perintah berikut dengan path yang sesuai. Sertakan variabel yang sama saat memeriksa apakah salinan berbeda dari sumber.

```sh
KORISTAY_SKILLS_HOME="$HOME/.codex/skills" bash scripts/agent-skills.sh --link
KORISTAY_SKILLS_HOME="$HOME/.codex/skills" bash scripts/agent-skills.sh
```

Salinan dan tautan ini lokal. Periksa sumber setelah pembaruan. Jika alat melewatkan symlink atau skill lokal, buka `SKILL.md` dari direktori sumber. Pada clone tanpa file Claude lokal, gunakan `@./AGENTS.md` di `CLAUDE.md` root dan frontend bila pemuatan langsung tidak tersedia. Jangan mengganti file dari Boost.

Rujukan resmi untuk [skill Codex](https://developers.openai.com/codex/skills/), [instruksi Claude Code](https://code.claude.com/docs/en/memory), [skill Claude Code](https://code.claude.com/docs/en/skills), [impor Gemini CLI](https://geminicli.com/docs/cli/gemini-md/) dan [skill Gemini CLI](https://geminicli.com/docs/cli/skills/).

## Melanjutkan sesi

1. Baca permintaan terakhir pengguna. Usulan agen sebelumnya belum tentu disetujui.
2. Ikuti [Mulai dari sini](../../AGENTS.md#mulai-dari-sini), termasuk keputusan di `.private`.
3. Baca [status](architecture.md) untuk membedakan yang sudah berjalan, yang masih demo dan yang baru rencana.
4. Buka panduan area dan skill sesuai tugas.
5. Sebelum melaporkan selesai, jalankan pemeriksaan di [standar coding](coding-standards.md) dan sebutkan mana yang benar-benar dijalankan.

## Memelihara panduan

- Aturan baru masuk ke `AGENTS.md` atau dokumen `docs/ai/` yang sesuai. Jangan menulis aturan di `GEMINI.md` atau `CLAUDE.md`.
- Perbarui [status](architecture.md) ketika sebuah modul selesai atau ruang lingkup berubah.
- Panduan ini di-track. Jangan memasukkan rahasia, catatan pribadi atau data pelanggan.
