# Roadmap resmi KoriStay

[Panduan agen](README.md) · [Arsitektur dan status](architecture.md) · [Kontrak console](../erp-frontend-contract.md)

Urutan pengembangan disepakati pada 16 Desember 2026. Status menunjukkan kemajuan modul secara keseluruhan. Sebagian fitur dapat tersedia lebih awal.

| Phase | Modul | Status |
| --- | --- | --- |
| 1 | Fondasi ERP | Selesai |
| 2A | Kalender reservasi dan blok tanggal | Berjalan |
| 2B | Detail, perubahan reservasi, dan manajemen tamu | Direncanakan |
| 2C | Pembayaran manual dan verifikasi transfer | Direncanakan |
| 2D | Harga musiman dan rate management | Direncanakan |
| 2E | Paket tenant dan pembatasan fitur | Direncanakan |
| 3A | Website Management | Direncanakan |
| 3B | Visual Website Editor | Direncanakan |
| 3C | Domain dan publikasi website | Direncanakan |
| 4A | iCal Import & Export | Direncanakan |
| 4B | Channel Manager Integration | Direncanakan |
| 5 | Housekeeping, maintenance, dan laporan lanjutan | Direncanakan |
| 6 | Otomatisasi billing SaaS | Direncanakan |

## Phase 2A

Kalender bulanan, agenda harian, reservasi lintas bulan, dan pembuatan reservasi dari tanggal pilihan sudah tersedia.

Langkah berikutnya mencakup filter properti dan unit, tampilan jadwal per unit, blok tanggal manual dengan alasan, serta pembukaan kembali tanggal. Hari check-out tetap muncul di agenda keberangkatan. Malam pada tanggal itu dapat digunakan untuk reservasi berikutnya jika tidak ada reservasi atau blok lain.

Laravel memeriksa hak akses, cakupan properti dan konflik jadwal. Console menampilkan status yang diterima dari server. Blok manual harus berlaku juga pada pemesanan di luar console.

## Paket dan editor website

Phase 2E menetapkan akses fitur per paket. Pada Phase 3B, Starter dapat memilih template, mengedit konten, dan mengganti gambar. Professional juga dapat membuat halaman, mengatur susunan bagian, dan menyesuaikan tema.
