# Roadmap resmi KoriStay

[Panduan agen](README.md) · [Arsitektur dan status](architecture.md) · [Kontrak console](../erp-frontend-contract.md)

Urutan pengembangan disepakati pada 16 Desember 2026. Dokumen ini menjelaskan urutan, ketergantungan dan syarat selesai tiap fase. Rincian tugas ada di `.private/todo.md`, keputusan produk di `.private/decisions.md`, dan bentuk API di [kontrak API](../api-conventions.md). Jangan menyalin rincian itu ke sini.

| Phase | Modul | Bergantung pada | Status |
| --- | --- | --- | --- |
| 1 | Fondasi ERP | | Selesai |
| 2A | Kalender reservasi dan blok tanggal | 1 | Selesai |
| 2B | Detail, perubahan reservasi, dan manajemen tamu | 2A | Selesai |
| 2C | Pembayaran manual dan verifikasi transfer | 2B | Selesai |
| 2D | Harga musiman dan rate management | 2B | Selesai |
| 2E | Paket tenant dan pembatasan fitur | 1 | Selesai |
| 2F | Pembayaran online tamu | 2C, pilihan payment gateway | Direncanakan |
| 3A | Website Management | 2E | Berjalan |
| 3B | Visual Website Editor | 3A | Direncanakan |
| 3C | Domain dan publikasi website | 3A | Direncanakan |
| Pilot | Rilis terbatas untuk beberapa villa | 2C, 3C | Direncanakan |
| 3D | Paket Free | 2E, 2F, 3C | Direncanakan |
| 4A | iCal Import & Export | 2A | Berjalan |
| 4B | Channel Manager Integration | 2D, 4A | Direncanakan |
| 5 | Housekeeping, maintenance, dan laporan lanjutan | 2B | Berjalan |
| 6 | Otomatisasi billing SaaS | 2E | Direncanakan |

Status menunjukkan kemajuan modul secara keseluruhan. Sebagian fitur dapat tersedia lebih awal. Fase yang ketergantungannya sudah selesai boleh dimajukan bila pengguna memintanya. Contohnya 4A, yang hanya menunggu 2A.

## Phase 2: operasional harian

### 2A. Kalender reservasi dan blok tanggal

Kalender bulanan, agenda harian, reservasi lintas bulan, filter properti dan unit, serta jadwal per unit sudah tersedia. Formulir reservasi membawa tanggal dan filter properti dari kalender serta memilih unit bila ditentukan.

Kalender menampilkan blok tanggal per unit. Owner, super admin, dan staf dengan izin `availability.manage` dapat membuat, mengubah, dan menghapus blok manual. Halaman unit di website memeriksa rentang yang dipilih sebelum tamu mengirim pesanan. Hari check-out tetap muncul di agenda keberangkatan. Malam pada tanggal itu dapat digunakan untuk reservasi berikutnya jika tidak ada reservasi atau blok lain.

- Booking, blok manual, dan kalender luar memakai satu tabel ketersediaan per unit. Database menolak tanggal yang bentrok dari jalur mana pun.
- Laravel memeriksa hak akses, cakupan properti dan konflik jadwal. Console menampilkan status yang diterima dari server.
- Website villa menampilkan tanggal yang tidak tersedia sebelum tamu mengirim pesanan.

**Selesai bila** dua permintaan bersamaan untuk malam yang sama hanya berhasil satu, termasuk antara booking dan blok, dan terbukti lewat tes PostgreSQL.

### 2B. Detail, perubahan reservasi, dan manajemen tamu

Detail reservasi tersedia dari daftar dan kalender. Staf dengan izin pembaruan dapat mengubah tanggal, unit, jumlah tamu, dan catatan internal. Daftar tamu dapat dicari dan membuka riwayat per email dalam cakupan properti pengguna. Nomor telepon wajib untuk booking dari website villa.

**Selesai bila** front desk dapat menangani perubahan tanpa membatalkan dan membuat ulang reservasi, dan setiap perubahan tercatat di log.

### 2C. Pembayaran manual dan verifikasi transfer

Mencatat pembayaran, sisa tagihan dan refund. Owner mencantumkan rekening tujuan, dan tamu melihatnya bersama jumlah dan batas waktu setelah memesan, di Cek booking dan di email. Tamu mengunggah bukti transfer, staf menerima atau menolaknya dengan alasan. Dimulai dengan merapikan skema booking dan pembayaran: kode mata uang, status dengan CHECK, dan waktu dengan zona.

**Selesai bila** status bayar setiap reservasi terlihat di console dan booking yang sudah memiliki bukti transfer tidak batal otomatis.

### 2D. Harga musiman dan rate management

Harga akhir pekan, musim dan tanggal khusus, serta minimal menginap. Harga tiap malam disimpan di booking. Console mengatur harga per unit, formulir reservasi menampilkan kutipan dari Laravel, dan website villa menampilkan total serta minimal menginap sebelum tamu memesan. Tanggal tanpa check-out belum tersedia.

**Selesai bila** perubahan harga tidak mengubah total booking lama, dan website serta ERP menghitung harga yang sama.

### 2E. Paket tenant dan pembatasan fitur

Penanda paket per tenant dengan batas properti, unit, dan staf, serta coba gratis 30 hari. Batas fitur editor mengikuti 3A dan 3B, karena editornya belum ada. Penagihan otomatis menyusul di Phase 6.

**Selesai bila** batas ditegakkan Laravel, bukan hanya disembunyikan di console, dan penurunan paket tidak menghapus data.

### 2F. Pembayaran online tamu

Tamu membayar lewat payment gateway, dan uangnya masuk ke akun villa. Membutuhkan pilihan gateway serta konsultasi hukum dan pajak, yang dapat dimulai lebih awal.

**Selesai bila** webhook diverifikasi dan aman dikirim berulang, pembayaran mengonfirmasi booking, serta refund tercatat.

## Phase 3: website villa

Rancangan 3A sampai 3C ada di [website villa](../website-villa.md).

### 3A. Website Management

Memilih template, mengedit teks dan gambar, foto unit, serta draf dan versi terbit. Satu website dapat menampilkan beberapa properti.

**Selesai bila** pemilik dapat mengubah dan menerbitkan website tanpa bantuan KoriStay, dan dapat kembali ke versi sebelumnya.

### 3B. Visual Website Editor

Editor berbasis section. Starter dapat memilih template, mengedit konten, dan mengganti gambar. Professional juga dapat membuat halaman, mengatur susunan bagian, dan menyesuaikan tema.

**Selesai bila** batas tiap paket ditegakkan Laravel dan hasil editor tetap cepat, responsif dan terbaca mesin pencari.

### 3C. Domain dan publikasi website

Subdomain KoriStay dan domain sendiri, HTTPS, serta pemetaan host dari database untuk menggantikan `NUXT_SITE_HOSTS`.

**Selesai bila** domain baru aktif tanpa deploy ulang dan host yang tidak dikenal tetap mendapat 404.

### Pilot

Dimulai setelah 3C, saat pemilik sudah dapat mengatur dan menerbitkan websitenya sendiri. Villa pertama mencoba alur lengkap, dari website dan booking sampai operasional di ERP. Pembayaran online ikut bila 2F sudah siap. Bila payment gateway belum selesai, pilot berjalan dengan transfer manual dari 2C.

Siapkan sebelum villa pertama masuk:

- Server, HTTPS, queue worker, scheduler, pengiriman email dan cadangan database.
- Pengaturan proxy dan penyimpanan sesi sesuai [README frontend](../../koristay-frontend/README.md).
- Perlindungan form booking dari pesanan palsu, misalnya captcha.
- Syarat layanan dan kebijakan privasi yang sudah ditinjau.
- CI untuk frontend.

**Selesai bila** beberapa villa memakai KoriStay untuk reservasi sungguhan dan masukannya sudah mengubah urutan fase berikutnya bila perlu.

### 3D. Paket Free

Website dan ERP dasar tanpa langganan, dengan biaya dari pembayaran online tamu. Paket berbayar tetap tanpa potongan untuk booking langsung. Batas paket dan besaran biaya ada di catatan keputusan.

- Website paket ini hanya menerima pembayaran online.
- Villa diverifikasi sebelum website terbit, untuk mencegah villa palsu.
- Halaman Harga dan FAQ marketing diperbarui sebelum peluncuran.

**Selesai bila** biaya terpotong otomatis di payment gateway dan pindah paket menghentikan potongan untuk booking baru.

## Phase 4: distribusi

### 4A. iCal Import & Export

Kalender unit dapat diekspor, dan tanggal dari Airbnb atau OTA lain masuk sebagai blok. Sinkronisasi iCal berkala, jadi risiko bentrok tetap ada di antara dua pembaruan dan perlu dijelaskan kepada pemilik.

Backend sudah selesai. Halaman console dan percobaan dengan akun OTA sungguhan belum. Lihat [kontrak API](../api-conventions.md#kalender-ota-ical).

**Selesai bila** tanggal yang bentrok dengan reservasi ditandai untuk staf, tidak hilang diam-diam.

### 4B. Channel Manager Integration

Integrasi melalui penyedia channel manager sebagai tambahan berbayar, dikerjakan setelah ada pelanggan yang memintanya. Sebelum itu cukup siapkan sumber booking, ID reservasi luar dan pencegahan data ganda.

## Phase 5 dan 6

- **5. Housekeeping, maintenance, dan laporan lanjutan.** Status kebersihan unit, catatan perbaikan, okupansi dan pendapatan. Definisi pendapatan diputuskan lebih dulu. Definisinya sudah disetujui. Backend status kebersihan, laporan kerusakan dan [laporan bulanan](../api-conventions.md#laporan-bulanan) sudah selesai, halamannya di console belum. Ekspor belum ada. Lihat [kontrak API](../api-conventions.md#housekeeping-dan-kerusakan).
- **6. Otomatisasi billing SaaS.** Penagihan langganan, tunggakan, naik dan turun paket. Uang langganan terpisah dari uang tamu.

## Belum dijadwalkan

- Marketplace lintas tenant, ditunda atas keputusan pengguna.
- Portal dan bagi hasil untuk investor pemilik villa.
- Integrasi API langsung ke masing-masing OTA.
- Pendaftaran workspace mandiri. Paket Free memerlukannya atau alur undangan yang setara.
