# Design system, template dan SEO

[Panduan utama](../../AGENTS.md) · Rincian di [arsitektur frontend](../frontend-stack.md) dan [README frontend](../../koristay-frontend/README.md)

## Identitas

- Nama KoriStay berasal dari kori, gerbang rumah Bali. Logo adalah siluet gerbang putih polos tanpa kotak latar. Di atas latar terang logo memakai warna hijau.
- Font Poppins, disajikan lokal.
- KoriStay melayani villa di seluruh Indonesia. Ubud, Canggu, Sleman dan Raja Ampat hanya data contoh. Jangan menulis teks yang mengesankan khusus Bali.
- Bahasa utama Indonesia. Versi Inggris di `/en/...`.

## Token

Sumber kebenaran ada di `koristay-frontend/layers/shared/app/assets/base.css`. Pakai variabelnya, jangan menulis nilai warna atau jarak langsung.

| Token | Nilai | Pakai untuk |
|---|---|---|
| `--ks-ink` | `#162e22` | Teks utama |
| `--muted` | `#54635a` | Teks sekunder |
| `--green` | `#216a3c` | Pilihan aktif, tautan aktif |
| `--ks-paper` | `#fafbf7` | Latar halaman |
| `--ks-lime`, `--ks-sage` | `#e0f6b8`, `#edf3e9` | Latar aksen |
| `--ks-line` | `#d6ded5` | Garis pemisah |
| `--ks-space` | `8px` | Satuan jarak |
| `--ks-section` | `clamp(56px, 7vw, 110px)` | Ruang vertikal antarbagian |
| `--ks-radius`, `--ks-pill` | `18px`, `999px` | Sudut |
| `--ks-motion` | `180ms ease` | Transisi |

Kelas marketing di `apps/marketing/app/assets/main.css`: `.ks-eyebrow` untuk label bagian, `.ks-title` untuk judul, `.ks-button` untuk aksi utama. Console memakai Nuxt UI v4.

## Komponen

- Tautan untuk berpindah halaman, tombol untuk mengubah keadaan di halaman.
- Semua interaksi bisa dipakai dengan keyboard. Konten penting terbaca di HTML tanpa JavaScript pada halaman publik.
- Pergantian pilihan tidak boleh menggeser bagian di bawahnya. Tetapkan tinggi atau rasio.
- Uji pada lebar 390 dan 1440 piksel.
- Navbar marketing transparan di atas hero, lalu berlatar putih setelah digulir dengan tautan aktif hijau.

## Template situs villa

- Daftar 15 template di `layers/shared/templates.ts` harus sesuai dengan `templates` di `contracts/website/sections.json`. Galeri dan situs villa berbagi gaya tambahan di `layers/shared/villa-themes.css`. Nilai kosong atau tak dikenal jatuh ke `rimba`.
- Template dipilih dari daftar itu saja. Jangan memuat komponen dari nilai bebas.
- Fasilitas, harga, kapasitas dan lokasi berasal dari data nyata. Jangan mengarang rating atau ketersediaan.
- Data demo hanya tampil pada host demo, ditandai jelas, dengan pemesanan dimatikan dan `noindex`.
- Setiap perubahan template diuji pada host dan bahasa kedua.

## SEO

- Setiap halaman publik punya title, description, satu H1, canonical absolut dan Open Graph di HTML awal. Periksa respons server, bukan hasil setelah hidrasi.
- Marketing menulis untuk pemilik villa. Situs villa menulis untuk calon tamu dengan nama properti, lokasi dan fasilitas.
- `hreflang` Indonesia dan Inggris saling menunjuk. Satu canonical per halaman pada domain utama.
- Sitemap dan robots dibuat per host dan hanya memuat halaman terbit. Pencarian bertanggal, checkout, cek booking, pratinjau, autentikasi dan ERP memakai `noindex`.
- JSON-LD mengikuti isi yang terlihat. Marketing memakai Organization. Situs villa memakai LodgingBusiness atau VacationRental bila sesuai.
- Foto punya ukuran, alt deskriptif dan `sizes`. Hanya foto utama yang diprioritaskan, sisanya lazy.

## Yang belum final

Harga paket, isi FAQ, akun media sosial dan foto adalah pengisi sementara. Tanyakan sebelum menjadikannya acuan untuk halaman baru.
