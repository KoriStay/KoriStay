# Audit marketing KoriStay

15 Desember 2026 · Nuxt 4.7.1 · Node 26.13.0 · Chromium lokal

## Kesimpulan

Versi lokal dapat dipakai untuk peninjauan. Rilis publik masih memerlukan konfirmasi konten dan verifikasi host. Pengujian ini mencakup aplikasi marketing. Console dan situs villa hanya diperiksa sebagai tujuan navigasi dan bagian dari tes frontend yang sudah ada.

## Yang diperiksa

- 17 URL sitemap terdiri dari beranda berbahasa Indonesia serta delapan pasang halaman Indonesia dan Inggris. Beranda belum memiliki padanan Inggris sehingga tidak diberi tautan bahasa ke halaman yang tidak ada.
- Tes tanpa JavaScript memeriksa tautan internal beserta fragmen, gambar untuk media sosial, satu H1, canonical, sitemap dan robots. Halaman bilingual juga diperiksa untuk hreflang timbal balik, metadata unik, JSON-LD dan breadcrumb. Isi FAQ dibandingkan dengan jawaban yang tampil.
- Pemindaian axe-core 4.14.1 di 390 dan 1440 piksel mencakup tampilan awal setiap URL. Dari 34 pemindaian awal, satu menemukan masalah nama tombol Reservasi. Setelah perbaikan tidak ada pelanggaran terdeteksi pada pemindaian ulang. Pengujian otomatis tidak mencakup seluruh kondisi interaksi atau pengalaman pembaca layar.
- Pemeriksaan keyboard mencakup tautan lewati navigasi, Tab, Escape, pengembalian fokus, dan akses tautan footer di ponsel tanpa JavaScript. Pemeriksaan tata letak juga mencakup batas perpindahan navigasi di 760 dan 761 piksel.

## Perubahan

- Urutan fokus menu ponsel mengikuti tombol pembuka dan daftar tautan. Escape mengembalikan fokus. Tautan pintas melewati header. Tanpa skrip, menu ponsel membuka daftar tautan di footer.
- Label fitur menggunakan teks tombol yang tampil. Navigasi tablet menyediakan ruang untuk teks Inggris.
- Beranda memakai judul sosial yang konsisten, metadata Twitter lengkap dan locale Open Graph. Browser memuat lebih awal foto hero sesuai lebar layar dan dua bobot Poppins lokal.
- Foto kalender menggunakan varian 36 dan 72 piksel. Gambar pilihan yang belum aktif pada pratinjau fitur dan panduan dimuat saat dibutuhkan. Build menghasilkan aset gzip dan Brotli.

## Pengukuran lokal

Jumlah ukuran isi respons HTML dan resource awal dari Performance API pada konteks browser baru, sebelum menggulir. Server statis lokal tidak menegosiasikan kompresi. Jumlah permintaan termasuk dokumen awal dan dipengaruhi pemuatan gambar oleh browser.

| Lebar beranda | Sebelum | Sesudah | Permintaan sebelum → sesudah |
|---|---:|---:|---:|
| 390 px | 729 KiB | 623 KiB | 25 → 23 |
| 1440 px | 963 KiB | 860 KiB | 25 → 26 |

Desktop meminta satu resource tambahan karena thumbnail berukuran kecil memiliki URL sendiri. Total ukuran turun di kedua layar. Nilai pergeseran tata letak terbesar yang teramati pada pemuatan awal 34 tampilan turun dari 0,074 ke 0,058. Angka ini dapat berubah antarpercobaan.

### Lighthouse beranda

Satu pengukuran per konfigurasi menggunakan Lighthouse 13.8.0, Chromium headless dan server statis lokal. Pengukuran dilakukan sebelum penyesuaian akhir jarak navbar tablet. Hasil ini tidak mewakili koneksi pengunjung, CDN atau server produksi.

| Simulasi | Performa | Aksesibilitas | Praktik terbaik | SEO | LCP | TBT | CLS |
|---|---:|---:|---:|---:|---:|---:|---:|
| Ponsel sebelum | 95 | 100 | 100 | 100 | 1,2 dtk | 260 ms | 0,001 |
| Ponsel sesudah | 98 | 100 | 100 | 100 | 1,2 dtk | 160 ms | 0 |
| Desktop sesudah | 100 | 100 | 100 | 100 | 0,3 dtk | 0 ms | 0 |

LCP mengukur waktu hingga elemen terbesar muncul. TBT mengukur total waktu pemblokiran utas utama. CLS mengukur pergeseran tata letak. Lighthouse masih menandai cache, kompresi server, ukuran gambar dan JavaScript yang belum digunakan saat tampilan awal. Pada simulasi ponsel, estimasi penghematan untuk gambar dan JavaScript masing-masing 88 KiB dan 78 KiB. Ukur kembali dengan cache dan kompresi host tujuan sebelum mengubah bundel lebih lanjut.

## Sebelum rilis

1. Konfirmasikan harga, batas paket, promo, komisi, isi FAQ serta hak penggunaan foto. Kontak resmi belum dikonfigurasi dan ikon pembayaran hanya ilustrasi. Akses masih melalui undangan.
2. Buat build baru dengan URL final menurut [README frontend](../koristay-frontend/README.md). Build pratinjau lokal mengarah ke console dan demo localhost. Verifikasi demo utama serta subdomain `jogja` dan `rajaampat` dalam dua bahasa, termasuk `noindex` dan penonaktifan pemesanan demo.
3. Uji host publik menggunakan HTTPS. Pastikan URL canonical dilayani langsung, alamat tidak dikenal mengembalikan status 404, dan server menyajikan varian Brotli atau gzip sesuai permintaan. Periksa cache aset ber-hash serta pembaruan HTML saat rilis. Server Python lokal mengalihkan URL direktori ke versi dengan garis miring di akhir.
4. Ulangi Lighthouse pada host tujuan dan pantau metrik pengunjung setelah rilis. Lakukan uji pembaca layar pada perangkat nyata.

## Mengulang verifikasi

Jalankan dari `koristay-frontend` dengan Node 26. Untuk pertama kali siapkan hasil build ketiga aplikasi melalui `npm run build`. Selanjutnya jalankan `npm run build:marketing`, `npm run typecheck -w @koristay/marketing`, `npm run lint -w @koristay/marketing` dan `npm test`. Tes regresi audit ada di `tests/marketing-audit.spec.ts`. Lighthouse dan axe-core dijalankan terpisah tanpa menambah dependensi proyek.
