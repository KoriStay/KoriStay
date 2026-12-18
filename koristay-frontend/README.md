# KoriStay frontend

Tiga aplikasi Nuxt menggunakan npm workspaces dan `layers/shared`. Lihat [arsitektur](../docs/frontend-stack.md) dan [sumber aset](CREDITS.md).

## Struktur fitur

Kode bisnis berada di `apps/<aplikasi>/app/features/<fitur>`. Setiap fitur memiliki komponen, composable, API dan interface yang diperlukan. `pages` menyusun fitur dengan import eksplisit. UI reusable console memakai `components/ui/atoms` dan `molecules`; navigasi berada di `components/shell`. Gunakan Nuxt UI yang tersedia tanpa membungkus setiap komponen.

Pinia pada console menyimpan akun dan konteks workspace. Data daftar, filter dan draft tetap lokal. Pergantian workspace membuang view lama dan membatalkan request-nya; token Laravel tetap di Nitro. Situs villa berbagi kontrak publik di `apps/sites/shared/types` dan tetap menentukan tenant melalui host di server.

## Bagian website villa (3A.1)

Jalankan perintah dari `koristay-frontend` dengan folder [contracts](../contracts/website/sections.json) tersedia di root monorepo. Bila kontrak berubah, jalankan `npm run website:types` dan sertakan hasil `layers/shared/website/content.ts` dalam commit. `npm run typecheck` memeriksa hasil generator sebelum memeriksa ketiga aplikasi.

`layers/shared/website/registry.ts` membangun susunan awal dan menyalin nilai bawaan per permintaan. Renderer di `apps/sites/app/features/templates/WebsiteSections.vue` merender bagian berdasarkan urutan dan visibilitasnya. Semua template berbagi komponen dengan gaya masing-masing. Tautan pemesanan menuju daftar unit pertama yang tampil dan punya unit. Bila daftar itu tidak ada, tombol disembunyikan. Peta memakai tautan dari koordinat properti bila tersedia.

Host demo menampilkan konten ilustrasi. Profil host untuk villa aktif menentukan tenant, domain utama dan tampilan awal sebelum terbit.

## Susunan dan halaman website (3B)

Console membaca nama paket dari `erp/workspace` dan batas dari `contracts/website/sections.json`. Professional dan Business dapat menambah halaman, mengganti alamat, mengatur urutan halaman, serta menyeret bagian atau memakai tombol panah. Beranda tetap pertama. Setelah turun paket, konten lama tetap bisa diedit dan diterbitkan. Starter boleh menghapus halaman tambahan dan bagian tambahan, serta menyembunyikan bagian bawaan. Laravel memeriksa perubahan setiap kali menyimpan.

Halaman terbit tersedia di `/{slug}` dan `/en/{slug}`. Menu dan sitemap mengikuti daftar halaman dari `public/site` milik host aktif. Nitro membaca `public/site/pages/{slug}` hanya untuk slug yang terdaftar. Halaman tambahan tanpa bagian unit atau fasilitas tidak meminta inventaris.

### Tema website (3B.2)

Buka **Website → Tema** untuk mengatur jenis huruf dan ketebalan judul, sudut kartu dan tombol, serta bentuk foto utama. Professional dan Business dapat memilih gaya per isian. Pilihan Bawaan mengikuti template aktif. Starter dapat mempertahankan tema dari paket sebelumnya atau mengembalikan semua pilihan ke bawaan setelah konfirmasi.

Pratinjau mengikuti draf aktif. Situs tamu hanya membaca tema terbit dari Laravel. Saat seluruh pilihan kembali ke bawaan, console mengirim `theme: null`. Jalankan `npm run website:types` setelah kontrak berubah dan periksa pemetaan CSS di `apps/sites/app/features/templates/theme.ts`.

## Situs terbit dan pratinjau (3A.3)

Nitro mengambil identitas dari `public/site`, beranda dari `public/site/pages`, dan inventaris dari `public/units`. Sebelum terbit pertama (404 pada identitas), beranda memakai nama dari slug workspace, template Rimba dan unit terbit. Detail unit membaca foto berurutan melalui slug. Untuk beberapa properti, bagian lokasi atau aturan menyediakan tautan ke `/properti/{slug}` dan versi Inggrisnya. Hanya properti dengan unit tayang yang tersedia.

- Atur `NUXT_PUBLIC_PREVIEW_ORIGIN` pada console dan sites ke origin yang sama. Nilai lokal `http://preview.localhost:3101` dan produksi `https://preview.koristay.com`. Arahkan DNS dan HTTPS host ini ke aplikasi sites, terpisah dari domain tamu.
- Pada sites, `NUXT_PUBLIC_EDITOR_ORIGIN` harus sama dengan origin console, termasuk port. Nilai lokal `http://localhost:3102` dan produksi `https://app.koristay.com`. Pertahankan header Host pada proxy.
- Di Website pilih Pratinjau. Iframe menerima draf dan token 15 menit lewat postMessage dengan origin dan jendela pengirim yang diperiksa. Nitro mengirim token ke Laravel lewat header, tanpa URL atau penyimpanan browser. Halaman yang dipilih dirender di iframe dan pemesanan dinonaktifkan.

## Editor website (3A.2)

Buka **Pengelolaan → Website** di workspace dengan izin `website.view` dan akses semua properti. Pemilik dan super admin memiliki akses penuh. Modul `apps/console/app/features/website` dimuat saat dibuka. Editor membaca draf Laravel, susunan bagian dan definisi isian dari kontrak. Pemilihan properti dan pengurutan unit menggunakan izin baca resource masing-masing.

- `website.update` mengaktifkan perubahan konten, pilihan template, foto, buang draf dan penyalinan versi. Draf disimpan sekitar satu detik setelah berhenti mengetik. Saat terjadi konflik revisi, console memuat ulang draf dan memperingatkan pengguna. Perubahan lokal yang belum tersimpan perlu dimasukkan lagi.
- `website.publish` mengaktifkan penerbitan versi ketika tidak ada simpanan tertunda. Situs tamu membaca versi terbit pada permintaan berikutnya. Gambar di `apps/console/app/features/website/thumbnails` adalah cuplikan demo, bukan konten workspace.
- Nitro meneruskan GET dan POST `erp/media` untuk pustaka dan unggahan website. Jalankan antrean Laravel agar foto selesai diproses. Tautan privat diperbarui tanpa mengganti draf. Pustaka foto memakai PATCH dan DELETE untuk deskripsi dan penghapusan. Dialog Foto di Unit menyimpan urutan dan sampul melalui PUT `erp/units/{id}/photos`.
- Uji editor dengan `npm test -- tests/website-editor.spec.ts` dan `npm run test:laravel -- website.integration.ts` setelah build. Integrasi memakai SQLite sementara.

## Pengembangan di WSL

Gunakan Node 26. Jalankan `nvm use` lalu `npm ci` dari direktori ini. Jalankan masing-masing perintah di terminal terpisah.

| Perintah | URL lokal | Fungsi |
|---|---|---|
| `npm run dev:marketing` | http://localhost:3100 | Landing page untuk pemilik villa di Indonesia |
| `npm run dev:sites` | http://localhost:3101 | SSR situs villa, versi Inggris di `/en` |
| `npm run dev:console` | http://localhost:3102 | ERP yang menggunakan API Laravel |

Domain demo lain meliputi `jogja.localhost:3101`, `rajaampat.localhost:3101` dan `canggu.localhost:3101`. Pakai Chrome atau Edge. Demo memakai inventaris ilustrasi, menonaktifkan pemesanan dan meminta mesin pencari mengabaikan halaman.

Untuk menyalakan API Laravel, antrean, log dan ketiga aplikasi ini sekaligus, jalankan `composer dev` dari `../koristay-backend`. Hentikan dengan Ctrl+C.

### Mencoba alur tamu

Atur `SITES_DOMAIN=localhost` di `koristay-backend/.env` dan jalankan `composer dev`. Buka [Kori Canggu](http://koricanggu.localhost:3101) atau [Ubud Jungle](http://ubudjungle.localhost:3101). Keduanya menggunakan data Laravel lokal. Booking yang dibuat masuk ke database dev.

1. Di console, masuk sebagai `owner@koricanggu.test` lalu isi Pengaturan → Rekening transfer.
2. Pesan unit di situs villa. Kirim bukti lewat Cek booking dengan kode booking dan email yang sama.
3. Di console, buka detail reservasi lalu terima atau tolak buktinya.

- Email untuk tamu dan owner ditulis ke `koristay-backend/storage/logs/laravel.log`.
- Satu pengunjung dan satu alamat email dibatasi 5 booking per jam. Kosongkan hitungannya dengan `php artisan cache:clear`.
- Pembatalan otomatis setelah satu jam memerlukan `php artisan schedule:work`, yang tidak ikut dijalankan `composer dev`.
- Untuk tenant aktif lainnya, lihat subdomain di menu Tenant atau gunakan tautan di Website. Alamat dev mengikuti `http://{subdomain}.localhost:3101`.

## Konfigurasi

Untuk pengembangan, letakkan variabel di `apps/<aplikasi>/.env`. Untuk produksi, tetapkan variabel melalui lingkungan proses. Jalankan `npm run build` untuk ketiga aplikasi.

- Marketing menghasilkan `apps/marketing/.output/public`. Atur `NUXT_SITE_URL`, `NUXT_PUBLIC_CONSOLE_URL` dan `NUXT_PUBLIC_VILLA_URL` saat build. Nilai bawaan produksi mengarah ke koristay.com, app.koristay.com dan demo.koristay.com.
- Footer marketing membaca URL lengkap dari `NUXT_PUBLIC_WHATSAPP`, `NUXT_PUBLIC_INSTAGRAM`, `NUXT_PUBLIC_TIKTOK` dan `NUXT_PUBLIC_THREADS` saat build. Isi `NUXT_PUBLIC_EMAIL` dengan alamat tanpa awalan mailto. Ikon tanpa konfigurasi tampil tanpa tautan. Daftar metode pembayaran hanya untuk tampilan.
- Sites dan console masing-masing menjalankan `node .output/server/index.mjs` dari folder aplikasi. Atur `PORT` yang berbeda dan `NUXT_API_BASE` untuk API Laravel. Nilai bawaan API adalah `http://127.0.0.1:8000/api`.
- Console memerlukan `NUXT_CONSOLE_ORIGIN` sesuai origin browser, tanpa garis miring akhir. Nilai bawaan adalah `http://localhost:3102`. Gunakan HTTPS di produksi. Sesi server disimpan terenkripsi di `.data/sessions` dari folder tempat server dijalankan. Atur `NUXT_SESSION_DIR` ke folder yang tetap ada setelah deploy agar “Ingat saya” bertahan. Siapkan penyimpanan bersama sebelum menjalankan beberapa replika.
- Atur `NUXT_PUBLIC_MARKETING_URL` pada console untuk tautan kembali ke website marketing dari login dan dashboard. Nilai bawaan development adalah `http://localhost:3100`, produksi `https://koristay.com`. Navigasi ini mempertahankan sesi login. Navbar marketing menempatkan Beranda sebelum Fitur dan menyediakan toggle ID/EN ke padanan halaman; beranda Inggris berada di `/en`.
- Sites dan console meneruskan IP pengunjung ke Laravel untuk batas request. Reverse proxy harus menambahkan alamat yang dilihatnya ke `X-Forwarded-For`, misalnya `$proxy_add_x_forwarded_for` di nginx. Satu proxy di mesin yang sama dikenali otomatis. Untuk susunan lain, isi `NUXT_PROXY_HOPS` dengan jumlah proxy milik kita di depan Nuxt, misalnya `2` untuk CDN lalu nginx. Port Nuxt tidak boleh terbuka ke internet. Bila Nuxt dan Laravel berada di server berbeda, tambahkan IP server Nuxt ke `TRUSTED_PROXIES` di Laravel. Tanpa itu semua pengunjung berbagi satu jatah.
### Resolusi subdomain (3C.1)

- Arahkan DNS dan HTTPS wildcard domain platform ke Sites. Reverse proxy perlu meneruskan Host asli. Atur `SITES_DOMAIN` Laravel ke domain platform tanpa skema atau port. Pisahkan host console, API dan preview dari situs tamu.
- Nitro meminta `GET /api/public/sites/resolve?host=...` tanpa header tenant. Hanya slug dari Laravel yang dipakai untuk data publik. Host tak dikenal menghasilkan 404. Permintaan GET/HEAD ke alias dialihkan 301 ke `primary_host` dengan path dan query yang sama. Mutasi ke alias ditolak.
- Build menyimpan pemetaan positif per host hingga 60 detik. Alamat lama bisa terbaca selama interval ini. Permintaan tulis selalu memeriksa ulang Laravel. Server dev tidak menyimpan pemetaan lintas permintaan.
- Super admin dapat mengganti subdomain dari **Tenant → Subdomain**. Slug workspace tetap sama. Tidak ada pengalihan dari subdomain lama.
- `NUXT_SITE_HOSTS` hanya untuk profil ilustrasi yang memakai inventaris demo. Aktifkan `NUXT_DEMO=true` hanya di server demo. Situs aktif mengambil isi terbit melalui Laravel.

## Galeri template

Bagian `/#template` di marketing menampilkan contoh desktop dan ponsel. Pengunjung dapat mencoba tiga gaya unggulan. Halaman `/template` dan `/en/templates` menampilkan seluruh katalog. Pemilihan di galeri tidak mengubah konfigurasi tenant.

| Nilai `template` di profil domain | Contoh lokal | Tampilan |
|---|---|---|
| `pesisir` | http://rajaampat.localhost:3101 | Foto lebar dan judul serif di tengah |
| `laras` | http://jogja.localhost:3101 | Kolom foto dan teks bernuansa pasir |
| `rimba` | http://localhost:3101 | Foto lebar dan judul rata kiri |

Dua belas demo tambahan memakai `http://<id>.localhost:3101`, misalnya `http://senja.localhost:3101`.

| Kategori | ID template |
|---|---|
| Minimalis | `hening`, `sela`, `garis` |
| Modern | `aksis`, `prisma`, `orbit` |
| Retro | `senja`, `pita`, `tempo` |
| Alam | `lumut`, `pasir`, `telaga` |

Laravel memvalidasi ID template terhadap `templates` dalam kontrak website. Draf dan versi memakai struktur v1 yang sama. Pilihan dalam draf terlihat oleh tamu setelah diterbitkan.

Untuk situs aktif, pilih template melalui editor Website lalu terbitkan. Server memakai `rimba` jika nilai kosong atau tidak dikenali. Daftar template dan profil contoh ada di `layers/shared/templates.ts`.

Galeri memakai `NUXT_PUBLIC_VILLA_URL` sebagai alamat dasar demo Rimba. Gunakan nama host, misalnya `http://localhost:3101`. Galeri menambahkan awalan `jogja.` dan `rajaampat.` untuk Laras dan Pesisir, serta ID template untuk 12 gaya tambahan. Sebelum rilis, arahkan `demo.koristay.com` dan `*.demo.koristay.com` ke aplikasi sites dengan DNS dan TLS yang sesuai. Untuk host kustom, sesuaikan daftar domain demo di `apps/sites/server/features/site/site.ts`. Aktifkan `NUXT_DEMO=true` pada server demo saja.

## Design system

`layers/shared/app/assets/base.css` menyimpan font Poppins lokal dan variabel CSS untuk warna, ukuran teks, jarak, sudut, dan durasi transisi. Warna teks utama memakai `--ks-ink`, teks sekunder memakai `--muted`, dan pilihan aktif memakai `--green`. Gunakan `--ks-space` (8 px) untuk jarak, serta `--ks-section` untuk ruang vertikal antarbagiannya.

Komponen visual marketing di `apps/marketing/app/assets/main.css` mencakup `.ks-eyebrow` untuk label bagian, `.ks-title` untuk judul dan `.ks-button` untuk aksi utama di atas latar gelap. Gunakan elemen tautan untuk berpindah halaman dan tombol untuk mengubah pilihan di halaman.

`FeatureShowcase.vue` mengatur pilihan fitur. `ReservationPreview.vue` menampilkan jadwal ilustrasi lima hari. Klik nama tamu untuk melihat masa inap. Data demo disimpan di komponen tanpa permintaan API atau informasi tamu asli. Tautan website memakai `NUXT_PUBLIC_VILLA_URL`. Sesuaikan konten contoh bila tujuan tautan berubah.

## Verifikasi

```sh
npm run lint
npm run typecheck
npm run build
npx playwright install --with-deps chromium
npm test
npm run test:laravel
```

Playwright memakai hasil build. Uji integrasi memerlukan dependensi Composer di `../koristay-backend`, PHP dengan SQLite, Bash dan OpenSSL. Skrip membuat database SQLite sementara dengan data seed serta pengiriman email dalam memori. Uji mencakup inventaris publik, reservasi, login owner dan pembuatan properti di Sorong.
