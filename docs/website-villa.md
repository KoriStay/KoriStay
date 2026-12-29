# Rancangan website villa

[Roadmap](ai/roadmap.md) · [Kontrak API](api-conventions.md) · [Arsitektur frontend](frontend-stack.md) · [Design system](ai/design-system.md)

Rancangan Phase 3A, 3B dan 3C. Keputusan produk disetujui pemilik pada 18 Desember 2026, setelah dibahas bersama Codex. Bentuk akhir endpoint ditulis di [kontrak API](api-conventions.md) bersama kodenya.

## Ringkasan

Pemilik villa mengubah isi website dari console sambil melihat pratinjaunya, lalu menerbitkannya. Tamu hanya melihat versi yang sudah terbit. Setiap penerbitan disimpan sebagai versi, jadi pemilik bisa kembali ke versi sebelumnya. Website tampil di subdomain KoriStay atau domain sendiri tanpa deploy ulang.

| Phase | Isi | Selesai bila |
|---|---|---|
| 3A | Isi website, foto, draf, terbit, versi dan pratinjau langsung | Pemilik dapat mengubah dan menerbitkan website tanpa bantuan KoriStay, dan dapat kembali ke versi sebelumnya |
| 3B | Halaman tambahan, susunan bagian, tema dan batas per paket | Batas tiap paket ditegakkan Laravel, dan hasil editor tetap cepat, responsif dan terbaca mesin pencari |
| 3C | Subdomain, domain sendiri, HTTPS dan pemetaan host dari database | Domain baru aktif tanpa deploy ulang, dan host yang tidak dikenal tetap mendapat 404 |

## Kondisi sekarang

- Nitro membaca slug workspace dan host utama dari Laravel. Identitas dan konten mengikuti versi terbit.
- Detail unit membaca unit beserta galeri. Halaman tambahan tanpa bagian unit atau fasilitas tidak meminta inventaris.
- Ada 15 template di [katalog](../koristay-frontend/README.md#galeri-template). Kategori hanya untuk navigasi. Draf dan versi menyimpan satu ID template dari `contracts/website/sections.json`. Nama di desain lama (Standar, Tropical Minimal, Wooden Sanctuary) dan di seeder tidak dipakai lagi.
- `tenants.subdomain` dan `GET /api/public/sites/resolve` memetakan host ke workspace sejak 3C.1. `tenants.theme_config` dan `tenants.logo` tidak dibaca API.
- Properti sudah menyimpan alamat, titik peta, jam check-in dan check-out, serta zona waktu.
- Editor memakai izin website dan pustaka foto workspace.

## Keputusan

Disetujui pemilik pada 18 Desember 2026.

1. **Template** dipilih sendiri oleh pemilik di semua paket, sebagai perubahan draf. Super admin juga dapat mengganti template ke draf. Ini menggantikan keputusan 1 Desember bahwa template dipilih KoriStay.
2. **Satu website per workspace.** Beranda menampilkan semua properti aktif. Bila ada lebih dari satu properti, setiap properti mendapat halaman sendiri.
3. **Data operasional langsung tampil.** Foto, deskripsi, harga dan status tayang unit, serta alamat dan jam properti, tampil begitu disimpan di modulnya. Draf hanya untuk isi website.
4. **Izin** `website.view`, `website.update` untuk draf dan `website.publish` untuk terbit. Role bawaan `manager` mendapat ketiganya, sedangkan front desk dan housekeeping tidak, tetapi owner bisa memberikannya lewat role. Tombol "Minta diterbitkan" memakai [permintaan perubahan](api-conventions.md#permintaan-perubahan).
5. **Kembali ke versi lama** berarti versi itu disalin ke draf, lalu diterbitkan seperti biasa.
6. **Perbedaan paket.** Ketiga paket memakai editor yang sama. Kemampuannya disesuaikan dengan paket.

   | Kemampuan | Starter | Professional | Business |
   |---|:---:|:---:|:---:|
   | Memilih template | ✓ | ✓ | ✓ |
   | Mengubah teks dan foto | ✓ | ✓ | ✓ |
   | Logo dan warna utama | ✓ | ✓ | ✓ |
   | Pratinjau langsung | ✓ | ✓ | ✓ |
   | Domain sendiri | ✓ | ✓ | ✓ |
   | Menambah, menghapus dan mengurutkan bagian | | ✓ | ✓ |
   | Tema: tipografi dan gaya bagian | | ✓ | ✓ |
   | Halaman tambahan | | 10 | 30 |

7. **Domain sendiri dipasang pemilik.** Console menampilkan petunjuk DNS, lalu sistem memeriksa dan mengaktifkannya otomatis. Admin melihat daftar dan dapat mematikan domain.

## Aturan umum

- Isi website disimpan sebagai JSON dengan skema yang diperiksa Laravel. Kunci di luar skema ditolak. Villa tidak dapat memasukkan HTML, CSS atau JavaScript. Peta dibuat dari titik koordinat properti, bukan dari iframe yang ditempel.
- Laravel memutuskan validasi akhir, kepemilikan foto, izin dan batas paket. Console hanya menyembunyikan atau menonaktifkan kontrol.
- Pengelola website wajib memiliki akses ke semua properti workspace. Staf dengan akses properti terbatas tetap dapat mengatur foto unit sesuai izin `units.update` dan cakupan propertinya.
- Subdomain disimpan di kolom sendiri, awalnya slug tanpa tanda hubung, misalnya `rumahsawah`. Hanya super admin yang dapat menggantinya. Slug tetap dipakai di API dan `X-Tenant`.
- Tidak ada cache HTML bersama. Data operasional dapat berubah tanpa versi website baru, jadi nomor versi saja tidak cukup sebagai kunci cache. Cache baru ditambahkan bersama mekanisme pembatalan untuk perubahan unit, properti, harga dan foto.

## Isi website

### Halaman dan bagian sejak 3A

Isi memakai halaman dan bagian sejak 3A. Di 3A pemilik mengisi, menyembunyikan dan menampilkan bagian pada susunan bawaan. 3B membuka kemampuan menambah, menghapus dan mengurutkan bagian, tanpa mengubah bentuk data, API, renderer atau versi lama.

```json
{
  "schema_version": 1,
  "template": "rimba",
  "brand": {"name": "Villa Contoh", "logo": null, "color": "#237a3b"},
  "theme": null,
  "contact": {"whatsapp": "+620000000000", "email": "halo@example.com", "instagram": "villacontoh"},
  "legal": {"entity": "PT Contoh Villa", "address": "..."},
  "seo": {"title": {"id": "...", "en": null}, "description": {"id": "...", "en": null}},
  "properties": [
    {
      "id": "01JQ8K9Z7V4M2T6W3N5X8Y1ABE",
      "about": {"id": "...", "en": null},
      "directions": {"id": "...", "en": null},
      "rules": {"id": "...", "en": null}
    }
  ],
  "unit_order": [3, 1, 2],
  "pages": [
    {
      "id": "home",
      "slug": "",
      "title": {"id": "Beranda", "en": "Home"},
      "seo_title": {"id": null, "en": null},
      "seo_description": {"id": null, "en": null},
      "sections": [
        {
          "id": "hero",
          "type": "hero",
          "visible": true,
          "content": {
            "title": {"id": "Tiga unit di tepi sawah.", "en": null},
            "subtitle": {"id": null, "en": null},
            "photo": "01JQ8K9Z7V4M2T6W3N5X8Y1ABC",
            "alignment": "center",
            "button_label": {"id": "Pesan sekarang", "en": "Book now"}
          }
        },
        {
          "id": "s_7f3k2m9q",
          "type": "units",
          "visible": true,
          "content": {"heading": {"id": "Pilihan menginap", "en": "Places to stay"}, "intro": {"id": null, "en": null}, "property": null}
        }
      ]
    }
  ]
}
```

- ID bagian tetap sama walau urutannya berubah, dan unik di seluruh website. Bagian dari susunan bawaan memakai ID bawaannya, misalnya `hero` dan `about`. Bagian yang ditambahkan kemudian memakai `s_` dan 8 huruf kecil atau angka, dibuat console dan diperiksa Laravel. ID dipakai untuk menyeret bagian, memilih bagian di pratinjau dan memperbarui komponen.
- Setiap bagian punya `visible`. Bagian yang disembunyikan tetap tersimpan, tidak dirender, dan tidak diperiksa saat terbit. Semua paket boleh menyembunyikan dan menampilkan bagian.
- Halaman tambahan memakai ID `p_` dan 8 huruf kecil atau angka. Beranda selalu ber-ID `home` dengan slug kosong.
- Header dan footer bukan bagian. Isinya berasal dari `brand`, `contact`, navigasi halaman dan `legal`, dan tampilannya diatur template.
- Halaman unit, halaman properti, Cek booking dan halaman hukum adalah halaman sistem. Halaman sistem tidak berisi bagian yang bisa diatur.
- Teks yang dibaca tamu disimpan dalam dua bahasa. `en` boleh null. Isian English yang kosong menampilkan teks Indonesia dengan `lang="id"`, sesuai keputusan 3 Desember.
- Warna utama berupa kode hex huruf kecil. Laravel menolak warna yang kontrasnya di bawah 4,5:1 terhadap teks putih. `null` berarti warna bawaan template.
- `theme` berisi pilihan tipografi dan gaya, atau `null` bila semuanya mengikuti template. Lihat [Tema](#tema).
- `properties` memuat teks per properti, dikunci dengan ULID properti milik tenant. `unit_order` memuat ID unit milik tenant. Unit yang belum ada di daftar tampil setelahnya, dan ID properti atau unit yang sudah dihapus diabaikan saat dirender lalu dibuang pada simpanan berikutnya.
- Teks panjang di 3A hanya teks biasa dengan pemisah paragraf. Tautan di dalam teks menunggu 3B.

### Definisi bagian

Jenis bagian, isian, batas karakter, nilai bawaan dan susunan awal ditulis sekali di [`contracts/website/sections.json`](../contracts/website/sections.json). Laravel membangun aturan validasi dari file itu. Nuxt memakainya untuk tipe dan formulir editor. Komponen Vue setiap bagian tetap ditulis biasa, tidak dihasilkan dari JSON.

| Jenis isian | Nilai | Nilai kosong | `required` berarti |
|---|---|---|---|
| `text` | String satu baris, bisa dengan `format` | `null` | Tidak `null` |
| `localized_text` | `{"id": string atau null, "en": string atau null}`, satu baris | `{"id": null, "en": null}` | `id` tidak `null` |
| `localized_paragraphs` | Sama, paragraf dipisah baris kosong | `{"id": null, "en": null}` | `id` tidak `null` |
| `select` | Salah satu `options` | Tidak ada, selalu berisi | Tidak dipakai |
| `boolean` | `true` atau `false` | Tidak ada, selalu berisi | Tidak dipakai |
| `media` | ULID foto | `null` | Tidak `null` |
| `property_ref` | ULID properti. `null` berarti semua properti | `null` | Tidak `null` |
| `media_list` | Daftar ULID foto, urutan dipertahankan | `[]` | Memakai `min` |
| `repeater` | Daftar item `{"id": "i_...", "content": {...}}` | `[]` | Memakai `min` |

- Setiap isian punya `default`. Laravel mengisi kunci yang hilang dengan nilai bawaannya, dan menolak kunci yang tidak ada di kontrak.
- Spasi di awal dan akhir teks dibuang, dan string kosong disimpan sebagai `null`. `en` hanya boleh terisi bila `id` terisi. Batas `max` dihitung dalam karakter, bukan byte.
- `repeater` hanya satu tingkat. Isian di dalam item tidak boleh berupa `repeater` atau `media_list`. ID item memakai `i_` dan 8 huruf kecil atau angka, dan tetap sama walau urutannya berubah.
- Draf boleh belum lengkap. Saat draf disimpan, Laravel memeriksa jenis nilai, `max`, `format`, pilihan, ID, kepemilikan foto dan properti, serta aturan paket. `required` dan `min` baru diperiksa saat terbit, hanya untuk halaman dan bagian yang tampil. Penolakan terbit menyebut halaman, bagian dan isian yang kurang.
- Bagian yang mengambil data dari modul lain (`units`, `amenities`, `location`, `rules`, `contact`) tidak dirender bila datanya kosong.
- `max_per_page` membatasi jumlah bagian sejenis di satu halaman. Saat ini hanya `hero`, satu per halaman.
- Warna utama dibandingkan dengan teks putih (`contrast_with`) dan harus mencapai `min_contrast`.

Bagian `amenities` memakai fasilitas unit terbit dan [fasilitas bersama](api-conventions.md#fasilitas) properti yang ditandai `show_on_home`.

Jenis bagian awal: `hero`, `text`, `units`, `gallery`, `amenities`, `location`, `rules`, `contact`, `faq` dan `cta`. Bagian ulasan menunggu modul ulasan. Setiap template wajib dapat menampilkan semua jenis bagian dan semua pilihannya, dan tes memeriksanya. Template tidak boleh menambah isian sendiri.

Versi isi berlaku untuk seluruh website lewat `schema_version`, bukan per jenis bagian. Kontrak yang mengubah bentuk isi menaikkan `schema_version` dan disertai migrasi isi untuk draf dan versi lama.

Folder `contracts/` harus ikut di deploy backend dan frontend. CI backend sekarang hanya berjalan untuk `koristay-backend/**`, jadi path itu ditambahkan bersama kode Laravel yang membacanya.

### Website baru dan ganti template

- Saat website dibuat, Laravel menyusun beranda dari `default_home`: ID bawaan, nilai bawaan setiap isian, dan `visible` sesuai kontrak. `brand.name` dan judul `hero` diisi nama workspace, kontak diisi dari profil workspace bila ada.
- Dengan susunan itu, terbit pertama hanya membutuhkan foto `hero`. Bagian Tentang, Galeri dan Tanya-jawab awalnya disembunyikan sampai diisi.
- Mengganti template hanya mengubah `template`. Halaman, bagian, ID, `visible` dan isi tidak berubah, karena semua template menampilkan semua jenis bagian. `default_home` hanya dipakai saat website dibuat.

### Draf, terbit dan versi

- Setiap workspace memiliki satu website. Sebelum terbit pertama kali, tamu melihat halaman "Segera dibuka" dengan `noindex`, sesuai keputusan 10 Desember.
- Console menyimpan draf otomatis sekitar satu detik setelah pemilik berhenti mengetik, dan hanya satu simpanan berjalan dalam satu waktu. Pratinjau tidak menunggu simpanan.
- Setiap simpanan menaikkan `revision`. Simpanan, terbit, buang draf dan salin versi lama dengan `revision` lama ditolak dengan 409, supaya dua orang tidak saling menimpa tanpa sadar.
- Menerbitkan membuat versi baru yang tidak dapat diubah, berisi nomor, penerbit dan waktunya. Situs langsung memakai versi itu.
- Saat menyalin versi lama, console menulis: "Versi ini akan disalin ke draf. Harga, ketersediaan, foto unit dan informasi properti tetap memakai data terbaru."
- Semua versi terbit disimpan. Laravel mencatat total ukuran foto per tenant, supaya aturan penghapusan dapat diputuskan dari data pemakaian.

### Turun paket

Laravel membandingkan susunan draf yang dikirim dengan susunan draf sebelumnya, lalu memeriksa setiap perubahan terhadap paket saat ini. Penolakannya 402.

| Perubahan | Starter | Professional dan Business |
|---|---|---|
| Mengubah isi bagian, halaman dan grup | Boleh | Boleh |
| Menyembunyikan atau menampilkan bagian | Boleh | Boleh |
| Menghapus bagian ber-ID `s_` atau halaman tambahan | Boleh | Boleh |
| Menghapus bagian bawaan seperti `hero` | Tidak, hanya disembunyikan | Boleh |
| Menambah atau mengurutkan bagian | Tidak | Boleh |
| Menambah halaman | Tidak | Sampai batas paket |
| Mengubah tema atau slug halaman | Tidak | Boleh |
| Menyalin versi lama ke draf | Boleh | Boleh |
| Menerbitkan | Boleh | Boleh |

- Halaman, bagian dan tema dari paket sebelumnya tidak pernah dihapus otomatis. Isinya tetap dapat diubah dan diterbitkan.
- Pengecualian penghapusan di Starter ada supaya pemilik bisa menyesuaikan website dengan paketnya sendiri. Console menandai halaman dan bagian dari paket sebelumnya dan menyediakan tombol hapus untuk keduanya.
- Bagian bawaan tidak bisa dihapus di Starter, karena Starter tidak dapat menambahkannya kembali.
- Menyalin versi lama selalu boleh, walau versi itu memakai susunan dari paket yang lebih tinggi, karena isinya milik pemilik sendiri.

### Tema

Usulan Claude untuk 3B.2, disetujui Codex pada 18 Desember 2026. Isiannya ada di `theme` pada `sections.json`.

Tema hanya berisi pilihan tetap, bukan nilai bebas. Setiap template harus bisa menampilkan semua pilihan, dan tes dapat memeriksanya. Tidak ada font, warna atau CSS buatan pemilik. Warna utama tetap di `brand.color` untuk semua paket.

| Isian | Pilihan | Arti di renderer |
|---|---|---|
| `heading_font` | `template`, `sans`, `serif` | `--display`: Poppins lokal atau Georgia bawaan sistem. Teks biasa tetap Poppins. |
| `heading_weight` | `template`, `regular`, `bold` | `--weight`: 500 atau 700 |
| `corners` | `template`, `square`, `soft`, `round` | `--corners` untuk kartu, foto galeri dan tombol: 0, 12px atau 24px |
| `photo_shape` | `template`, `plain`, `arch` | `--shape` untuk foto besar: mengikuti `corners` atau lengkung atas `50% 50% 0 0` |

- `template` berarti nilai bawaan template. Mengganti template tidak mengubah tema, dan isian `template` mengikuti template baru.
- Kontrak menulis isian ini di kunci `theme` dengan bentuk yang sama seperti grup: `type: select`, `options` dan `default: template`. Laravel mengisi kunci yang hilang dan menolak kunci lain. `theme` disimpan `null` bila semua isian `template`, jadi website yang sudah ada tidak berubah.
- Renderer memasang tema sebagai variabel CSS pada pembungkus halaman, seperti warna utama sekarang. Tidak ada file font baru, jadi halaman tidak bertambah berat.
- Gaya berlaku untuk semua bagian sekaligus. Gaya per bagian, misalnya latar gelap untuk satu bagian, tidak masuk 3B.2.
- Professional dan Business bebas mengubah tema. Starter mendapat `402` "The starter plan cannot change the theme.", kecuali mengembalikan semua isian ke `template`, sama seperti hapus bagian pada turun paket. Tema dari paket sebelumnya tetap terbit apa adanya.
- `GET /public/site` dan pratinjau mengirim `theme` apa adanya.
- Tes template merender setiap template dengan setiap pilihan.

### Foto

- Unggahan JPG, PNG atau WebP sampai 10 MB. Laravel membuang metadata, termasuk lokasi GPS, lalu membuat WebP lebar 480, 960 dan 1600 piksel lewat antrean.
- Alt bahasa Indonesia wajib, English opsional.
- Foto baru bersifat privat. Pratinjau memakai alamat sementara bertanda tangan. Foto menjadi publik saat dipakai unit atau versi yang diterbitkan.
- Foto unit berupa daftar berurutan, dan foto pertama menjadi sampul. Batas awal 20 foto per unit dan 30 foto di galeri website.
- Foto yang masih dipakai draf, versi mana pun atau unit tidak dapat dihapus (409).
- Foto punya `property_id` opsional. Foto yang diunggah untuk unit memakai properti unit itu. Foto yang diunggah dari editor website tidak terikat properti.
- Staf dengan akses properti terbatas hanya melihat, mengunggah dan menghapus foto milik properti yang dipegangnya. Foto tanpa properti dan foto properti lain tidak terlihat olehnya, kecuali yang sudah terpasang di unit yang dapat dilihatnya.
- Foto unit harus foto tanpa properti atau foto dari properti unit itu. Staf terbatas hanya bisa memasang foto yang terlihat olehnya. Pelanggaran ditolak dengan 422 tanpa menyebut apakah fotonya ada.
- Draf website boleh memakai foto mana pun milik tenant, karena pengelola website memegang semua properti.
- Produksi memakai penyimpanan yang kompatibel dengan S3. Pengembangan memakai disk lokal.

### Hak akses

Owner dan super admin selalu dapat melakukan semuanya. Akses super admin ke workspace tetap tercatat.

| Tindakan | Izin staf |
|---|---|
| Membuka editor, versi dan pratinjau | `website.view` dan akses semua properti |
| Mengubah draf, mengunggah foto website, membuang draf, menyalin versi lama ke draf | `website.update` dan akses semua properti |
| Menerbitkan, mengatur domain sendiri | `website.publish` dan akses semua properti |
| Mengatur foto unit | `units.update` dalam cakupan properti |
| Mengganti subdomain | Hanya super admin |

Log aktivitas mencatat penerbitan, pembuangan draf, penyalinan versi lama, penggantian template dan perubahan domain. Simpanan draf tidak dicatat satu per satu. Website menyimpan siapa dan kapan draf terakhir diubah.

## Editor dan pratinjau

```text
┌──────────────────────────────────────────────────────────────┐
│ ← Website    Beranda ▾       Desktop  HP    Tersimpan   Terbitkan │
├─────────────────┬────────────────────────────────────────────┤
│ Bagian halaman  │                                            │
│ ⠿ Hero          │        Pratinjau situs villa (iframe)       │
│ ⠿ Tentang       │                                            │
│ ⠿ Galeri        │                                            │
│ ⠿ Daftar unit   │                                            │
│ + Tambah bagian │                                            │
└─────────────────┴────────────────────────────────────────────┘
```

- Ketiga paket memakai editor yang sama. Starter melihat daftar bagian dengan tombol tampil dan sembunyi, tanpa pegangan seret dan tanpa "Tambah bagian". Professional dan Business juga melihat Halaman dan Tema.
- Pengurutan bagian hanya vertikal. Tidak ada pengaturan posisi bebas per piksel.
- Di HP, editor berganti antara mode Edit dan Pratinjau.
- Pratinjau dibuka di `preview.koristay.com`, dilayani aplikasi `apps/sites` yang sama dengan website terbit. Editor tetap jalan sebelum domain villa aktif, dan tidak ada renderer kedua.
- Console mengirim draf ke iframe lewat `postMessage` dengan `targetOrigin` eksplisit. Iframe memeriksa `event.origin`, `event.source` dan bentuk pesan. Pratinjau berubah tanpa memuat ulang, dan posisi gulir tetap.
- Halaman pratinjau hanya boleh ditampilkan console lewat CSP `frame-ancestors`, memakai `noindex` dan `private, no-store`, dan pemesanan dimatikan.
- Token pratinjau terikat ke satu tenant dan berlaku 15 menit. Console memperbaruinya selama editor terbuka dan sesi masih berlaku.
- Komponen template hanya ada di `apps/sites`, jadi tidak ikut membesarkan JavaScript console.

## Website untuk tamu

Nitro mengambil data per halaman, bukan seluruh isi website sekaligus. Untuk satu halaman, Nitro boleh menggabungkan beberapa jawaban Laravel dalam satu respons SSR, supaya browser tidak membuat banyak request berurutan.

| Endpoint publik | Isi | Phase |
|---|---|---|
| `GET /public/site` | Identitas website, template, tema, navigasi, kontak dan pengaturan umum dari versi terbit | 3A |
| `GET /public/site/pages/{slug}` | Bagian satu halaman. Tanpa slug untuk beranda | 3A |
| `GET /public/properties/{slug}` | Detail properti dan teksnya | 3A |
| `GET /public/units` | Ringkasan unit dengan foto sampul, sudah ada dan ditambah sampul | 3A |
| `GET /public/units/{slug}` | Detail satu unit dengan semua fotonya | 3A |
| `GET /public/units/{id}/quote` dan `/prices` | Harga, sudah ada | |
| `GET /public/sites/resolve?host=` | Tenant dan host utama | 3C |

- Dengan token pratinjau di header `X-Preview-Token`, endpoint website membaca draf tenant pemilik token. Tanpa token, hanya versi terbit. Lihat [kontrak API](api-conventions.md#website-untuk-tamu-dan-pratinjau).
- Properti tampil di website selama memiliki unit yang tayang.
- Alamat halaman: `/`, `/unit/{slug}`, `/properti/{slug}` bila ada lebih dari satu properti, dan halaman tambahan di `/{slug}`. Versi English diawali `/en`. Slug halaman tambahan tidak boleh memakai path sistem seperti `unit`, `properti`, `cek-booking` atau `en`.
- Workspace nonaktif atau paket yang berakhir tetap menampilkan halaman tutup dari Phase 2E.
- Halaman hukum memakai template KoriStay atas nama villa, sesuai keputusan 3 Desember. Isi finalnya menunggu konsultan hukum.
- SEO mengikuti [design system](ai/design-system.md#seo): title, description, canonical di domain utama, `hreflang`, sitemap berisi halaman terbit, serta JSON-LD LodgingBusiness atau VacationRental dari alamat dan titik peta properti. Tidak ada rating sampai modul ulasan ada.
- Semua bagian dirender di server. Hanya foto pembuka yang diprioritaskan. Ukur LCP, INP dan CLS di HP sesuai skill `frontend-performance`.

## Domain (3C)

### Subdomain dan pemetaan host

- Setiap website mendapat `{subdomain}.koristay.com`. Subdomain unik, huruf kecil dan angka, minimal 3 karakter. Subdomain sistem dicadangkan, misalnya `www`, `app`, `api`, `admin`, `preview`, `demo`, `mail`, `status`, `blog`, `help` dan `sites`.
- DNS memakai wildcard `*.koristay.com` dengan sertifikat wildcard.
- Nitro bertanya ke Laravel lewat `GET /api/public/sites/resolve?host=...`. Host yang tidak dikenal mendapat 404 tanpa tenant cadangan. Nitro boleh menyimpan jawaban di memori paling lama 60 detik per host.
- `NUXT_SITE_HOSTS` hanya tersisa untuk profil demo.
- Host yang bukan host utama dialihkan dengan 301 ke path yang sama di host utama.

### Domain sendiri

```text
pending → dns_verified → ssl_pending → active → host utama
```

1. Pemilik memasukkan domainnya, misalnya `villacontoh.com`. Laravel menormalkannya (huruf kecil, nama domain internasional diubah ke punycode), lalu menolak subdomain KoriStay dan domain yang sudah terverifikasi di tenant lain. Domain yang baru diketik belum menjadi milik siapa pun, supaya orang tidak bisa menahan domain yang bukan miliknya.
2. Console menampilkan data DNS: TXT `_koristay.villacontoh.com` berisi token, CNAME `www` ke `sites.koristay.com`, dan A record domain utama ke alamat IP server.
3. Laravel memeriksa DNS ketika pemilik menekan Periksa, dan secara berkala selama 72 jam. Bila token cocok dan semua alamatnya mengarah ke KoriStay, status menjadi `dns_verified`.
4. Job antrean mengubah status menjadi `ssl_pending`, lalu membuka `https://villacontoh.com/` tanpa mengikuti pengalihan. Permintaan itu membuat reverse proxy, misalnya Caddy, menerbitkan sertifikat. Sebelum menerbitkan, proxy bertanya ke Laravel, dan Laravel hanya mengizinkan host berstatus `dns_verified`, `ssl_pending` atau `active`. Endpoint itu dilindungi rahasia di path dan tidak dibuka ke internet. Tanpa pemeriksaan itu, siapa pun dapat mengarahkan domain acak ke server dan menghabiskan batas penerbitan sertifikat.
5. Selama `ssl_pending`, Nitro sudah mengenali host itu, tetapi host utama tetap subdomain. Pengunjung domain baru dialihkan ke subdomain, jadi tidak pernah diarahkan ke alamat yang HTTPS-nya belum siap.
6. Job mencoba lagi dengan jeda yang makin panjang. Berhasil bila sertifikatnya sah untuk host itu dan situs menjawab dengan pengalihan 301 ke salah satu host website itu. Host yang belum aktif tidak pernah menjadi host utama, jadi jawabannya selalu pengalihan. Status lalu menjadi `active`.
7. Bila setelah 24 jam belum berhasil, misalnya karena record CAA menolak penerbit sertifikat, status menjadi `failing` dengan alasan `ssl` dan owner mendapat email. Tombol Periksa mengulang dari langkah 3.
8. Setelah `active`, domain menjadi host utama dan subdomain dialihkan ke sana. Pemilik memilih antara `villacontoh.com` dan `www.villacontoh.com`. Setiap host punya status sendiri, dan host utama hanya berpindah ke host yang sudah `active`.
9. Domain aktif diperiksa ulang setiap hari. Bila tidak lagi mengarah ke KoriStay selama tiga hari, statusnya menjadi `failing` dengan alasan `dns`, owner mendapat email, dan host lain yang masih aktif atau subdomain menjadi host utama. Domain yang `failing` boleh diverifikasi workspace lain, supaya domain yang sudah dijual tidak tertahan.
10. Menghapus domain mengembalikan subdomain sebagai host utama. Super admin yang mematikan domain mengubah statusnya menjadi `disabled`. Workspace tidak bisa menghapusnya, supaya larangan itu tidak hilang dengan menambah domain yang sama lagi. Super admin dapat mengaktifkannya lagi, dan pemeriksaan mulai dari awal.

Satu domain sendiri per website, ditambah versi `www`-nya. Super admin melihat daftar domain beserta statusnya dan dapat mematikan domain yang disalahgunakan. Semua tindakan tercatat di log aktivitas.

## Data

Semua tabel memakai `tenant_id`, ULID untuk API, dan foreign key komposit sesuai [aturan database](ai/database.md). Hak akses tidak disimpan di JSON.

| Tabel | Isi |
|---|---|
| `websites` | Satu per tenant: `draft` (jsonb), `draft_revision`, nomor versi yang terakhir disalin ke draf, siapa dan kapan draf terakhir diubah. Versi tayang adalah versi bernomor terbesar. Subdomain disimpan di `tenants.subdomain`, karena host harus dikenali sebelum website dibuat |
| `website_versions` | Versi terbit yang tidak dapat diubah: nomor unik per website, `content` (jsonb), versi skema isi, penerbit, waktu terbit, asal versi bila disalin dari versi lama |
| `website_media` | Foto yang dipakai draf atau setiap versi. Foto di sini tidak dapat dihapus, dan foto versi tayang menjadi publik |
| `media` | Foto per tenant: properti opsional, status pemrosesan, jenis file, lebar, tinggi, lebar salinan WebP, ukuran salinan, publik atau privat, alt dua bahasa, pengunggah. Lokasi file diturunkan dari ULID |
| `unit_photos` | Foto unit berurutan: unit, foto dan posisi |
| `website_domains` | Domain sendiri, satu baris untuk domain dan satu untuk `www`-nya: host yang unik sejak terverifikasi sampai `failing`, status `pending`, `dns_verified`, `ssl_pending`, `active`, `failing` atau `disabled`, alasan gagal, token verifikasi, batas waktu status sekarang, waktu verifikasi dan pemeriksaan terakhir. `is_primary` menandai host utama, paling banyak satu per workspace. Tanpa tanda itu, host utamanya subdomain |

`tenants.custom_domain` dihapus di 3C.1. Domain sendiri disimpan di `website_domains`. `tenants.theme_config` dan `tenants.logo` dihapus setelah datanya pindah.

## API console

Path relatif terhadap `/api/erp` dan memakai `X-Tenant`. Izin website juga membutuhkan akses semua properti.

| Metode dan path | Izin staf | Hasil |
|---|---|---|
| `GET /website` | `website.view` | Draf, `revision`, versi terbit dan jumlah perubahan yang belum terbit |
| `PATCH /website/draft` | `website.update` | Simpan draf dengan `revision`. 409 bila sudah lama, 402 bila perubahan susunan di luar paket |
| `DELETE /website/draft` | `website.update` | Kembalikan draf ke versi terbit, dengan `revision` |
| `POST /website/publish` | `website.publish` | Terbitkan draf dengan `revision` |
| `GET /website/versions` | `website.view` | Daftar versi terbit |
| `POST /website/versions/{id}/restore` | `website.update` | Salin versi lama ke draf, dengan `revision` |
| `POST /website/preview` | `website.view` | Token pratinjau dan waktu berakhirnya |
| `GET`, `POST /media`, `PATCH`, `DELETE /media/{id}` | `website.update` atau `units.update` | Daftar, unggah, ubah alt dan hapus foto. Lihat [kontrak API](api-conventions.md#foto-dan-foto-unit) |
| `PUT /units/{id}/photos` | `units.update` | Ganti daftar foto unit beserta urutannya |
| `GET`, `POST /website/domains`, `POST /website/domains/{id}/check`, `POST /website/domains/{id}/primary`, `DELETE /website/domains/{id}` | `website.publish` | Domain sendiri, pemeriksaan dan pilihan host utama. Lihat [kontrak API](api-conventions.md#domain-sendiri) |

Untuk super admin: `PUT /api/admin/tenants/{tenant}/website/subdomain`, serta `GET /api/admin/domains`, `POST /api/admin/domains/{id}/disable` dan `POST /api/admin/domains/{id}/enable`.

## Urutan kerja

Pembagian mengikuti [AGENTS.md](../AGENTS.md): backend dan kontrak oleh Claude, frontend oleh Codex. Pemilik dapat memindahkan tugas.

| Langkah | Backend | Frontend |
|---|---|---|
| 3A.1 | `contracts/website/sections.json`, tabel, unggah foto dan foto unit | Struktur template per bagian di `apps/sites` |
| 3A.2 | Draf, terbit, `revision` dan riwayat versi | Editor isi dan simpan otomatis |
| 3A.3 | API publik per halaman dan token pratinjau | Situs villa membaca dari Laravel, iframe pratinjau |
| 3B.1 | Validasi susunan bagian dan batas paket | Seret dan urutkan bagian |
| 3B.2 | Halaman tambahan dan tema | Editor halaman, tipografi dan gaya |
| 3C.1 | Subdomain dan resolve host | Nitro memakai resolve dan pengalihan 301 |
| 3C.2 | Domain sendiri dan pemeriksaan DNS | Pengaturan domain dan petunjuk DNS |
| 3C.3 | HTTPS, host utama, pemeriksaan harian dan daftar domain admin | Status aktivasi dan pilihan host utama |

`sections.json` disepakati kedua pihak sebelum 3A.1 berjalan paralel. Backend foto dan renderer beranda 3A.1 tersedia sejak 18 Desember 2026. Backend dan editor console 3A.2 tersedia untuk draf, terbit dan riwayat versi. Backend 3A.3 menyediakan API publik per halaman dan token pratinjau. Gambar pemilih template berasal dari demo. Console membuka pratinjau draf di iframe aplikasi sites. Backend 3B.1 memeriksa penambahan, penghapusan dan urutan bagian menurut paket. Backend 3B.2 menerima halaman tambahan sesuai batas paket dan tema untuk Professional dan Business. Backend 3C.1 menyimpan subdomain per workspace dan menjawab resolve host. Backend 3C.2 menyimpan domain sendiri dan memeriksa DNS-nya. Backend 3C.3 menunggu sertifikat, memindahkan host utama dan memeriksa domain aktif setiap hari. Pengaturan domain di console menyusul, dan sertifikat baru bisa dicoba setelah ada server. Nitro menggunakan nama dari slug dan template Rimba sebelum terbit pertama dan versi Laravel setelahnya. Host demo menampilkan seluruh jenis bagian dengan data ilustrasi.

Di frontend, console memuat editor di `apps/console/app/features/website`. `apps/sites` memuat template per bagian di `app/features/templates` dengan gaya tambahan di `layers/shared/villa-themes.css` dan pratinjau di `app/features/preview`. Tipe dan registri bersama ada di `layers/shared/website`.

## Tes penerimaan

- Draf tenant A tidak pernah muncul di route publik. Token pratinjau A tidak dapat membaca B. Request A → B → A tidak membawa isi tenant lain, termasuk metadata dan sitemap.
- Dua simpanan dengan `revision` yang sama: satu berhasil, satu 409. Hal yang sama untuk terbit, buang draf dan salin versi lama.
- Terbitkan, salin versi lama, lalu terbitkan lagi menghasilkan isi yang benar, dan versi lama tidak berubah.
- Foto milik tenant lain ditolak. Foto privat tidak dapat dibuka tanpa alamat bertanda tangan. Staf yang hanya memegang properti A tidak dapat melihat atau memasang foto properti B.
- Setelah turun paket, isi tetap dapat diubah dan diterbitkan, bagian `s_` dan halaman tambahan dapat dihapus, tetapi bagian tidak dapat ditambah atau diurutkan.
- Mengganti template tidak mengubah ID, urutan, `visible` atau isi bagian.
- Setiap isian di kontrak punya `default` yang lolos aturannya sendiri, dan PHP serta Node membaca kontrak yang sama.
- Halaman unit hanya mengambil data unit itu.
- Halaman pratinjau menolak ditampilkan dari origin selain console.
- Host yang tidak dikenal mendapat 404. Domain baru aktif tanpa deploy ulang dan baru menjadi host utama setelah HTTPS siap. Selama `ssl_pending`, domain itu mengalihkan ke subdomain. Endpoint sertifikat menolak domain yang belum diverifikasi.
- HTML dari server memuat title, canonical, `hreflang` dan JSON-LD sebelum JavaScript berjalan.

## Di luar rancangan ini

Ulasan, isi final halaman hukum, cache HTML bersama, marketplace dan paket Free (3D).
