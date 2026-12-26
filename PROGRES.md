# PROGRES TemanCerita — baca ini dulu

File ini catatan kerja bersama. Siapa pun yang melanjutkan pekerjaan (Claude dari akun mana pun, atau developer lain) wajib:

1. **Membaca file ini sebelum mulai kerja.**
2. **Memperbarui file ini setiap selesai mengerjakan sesuatu**: isi "Log kerja" (paling baru di atas), lalu sesuaikan "Posisi sekarang", "Belum selesai", dan "Menunggu keputusan Oka".
3. Tidak menulis rahasia di sini (password, token, kunci API, App Certificate, isi `config.php`). Repo ini publik.

Link baca langsung (bisa dibuka Claude mana pun):
`https://raw.githubusercontent.com/okaadabi-lab/temancerita/main/PROGRES.md`

Terakhir diperbarui: 26 Des 2026 (asal order + SEO); sebelumnya 19 Des 2026 (halaman Standar Keselamatan Anak, rilis Play 16 (2.8.4) siap); sebelumnya 18 Des 2026 (aplikasi 2.8.4 = 2.8.3 + perbaikan hasil periksa: angka di tab Chat/Pesanan, pesan lagi, profil talent bisa diklik, linimasa pesanan, Panel Admin).

---

## Posisi sekarang

- Pemilik: Oka. Website `temanceritaa.com` (PHP/MySQL, Hostinger) + aplikasi Android Flutter.
- **14 Des 15.17: 2.7.0 sudah di `main` dan terpasang di website asli** (persetujuan Oka). Backup Hostinger 14 Des 15.10 (file + database); paket rollback `public_html/cadangan/rollback-produksi-sebelum-2.7.0.zip` (isi persis server sebelum deploy; file baru di 2.7.0 tidak ada di paket itu).
- **Branch kerja terbaru: `uji-masuk-sosial`** (15 Des, dari `main`, aplikasi 2.8.0: centang 18+/S&K, halaman S&K, buang izin, laporan galat, pengingat update, masuk Google & Facebook). Belum di-deploy.
- Branch kerja sebelumnya: `uji-call-gambar` (dibuat 14 Des dari `uji-fitur-bayar` `0bcbbb3`). Berisi semua fitur `uji-fitur-bayar` + perbaikan 14 Des (lihat log). Aplikasi 2.7.0.
- Tabel baru di database produksi dibuat otomatis oleh kode saat fitur pertama dipakai (fungsi `*_siap`). Cron produksi `cron/kirim-antrean.php` tiap 5 menit sudah ikut menjalankan booking dan cek Midtrans.
- Branch lama (sudah tergabung ke `uji-fitur-bayar`): `uji-retensi`, `uji-tahap1`, `uji-contoh-suara`.
- Situs uji: `uji.temanceritaa.com` → folder `public_html/uji`, database terpisah `u803244396_tcuji`. Dilindungi kunci situs uji (`TC_UJI_KUNCI` di `public_html/uji/includes/uji-kunci.php`, jangan ditulis di sini).
- Aplikasi uji: `com.temanceritaa.app.uji` ("TemanCerita UJI"), bisa dipasang berdampingan dengan aplikasi asli. Build lewat GitHub Actions `build-aplikasi.yml` (branch selain main otomatis varian uji). Firebase uji: proyek staging `temancerita-f598b` lewat secret `TC_UJI_GOOGLE_SERVICES`.

## Fitur yang sudah ada di `uji-fitur-bayar`

- Retensi: talent favorit, Pesan lagi, label segera berakhir.
- Dashboard talent & customer, filter umur & terverifikasi, lapor & blokir, kasus admin.
- Booking terjadwal: talent konfirmasi maks 1 jam, bayar saat pesan, refund otomatis ke Dompet Saldo, anti-bentrok, pengingat H-15, ruang dibuka 10 menit sebelum mulai.
- Contoh suara talent (15–30 detik) dengan moderasi admin.
- Bayar QRIS otomatis (Midtrans) + cron cek pembayaran + pengaturan admin.
- Bayar pakai saldo langsung terpotong tanpa admin (keputusan Oka 11 Des).
- Sesi hanya menampilkan mode yang dipesan.
- Tip (100% ke talent, sampai 7 hari setelah sesi) dan perpanjang sesi (+15/30/60 menit, maks 180) dibayar dari saldo; kembali ke saldo kalau batal.
- Mood harian, layar perkenalan sekali, beranda talent baru.

## Tambahan di `uji-call-gambar` (14 Des)

- Panggilan masuk saat aplikasi di belakang/tertutup: layar dering penuh (nada dering HP, Angkat/Tolak, berhenti sendiri 45 detik atau saat dibatalkan). Token aplikasi baru berawalan `fcm2:`; server mengirim panggilan sebagai pesan data hanya ke token `fcm2:`, token `fcm:` (aplikasi lama) tetap memakai cara lama.
- Video call bisa dikecilkan jadi jendela kecil (picture-in-picture), otomatis mengecil saat tombol Home ditekan. Tombol kamera mati/nyala terpisah dari putar kamera.
- Kirim gambar di chat (layanan yang membolehkan chat teks). Gambar dikodekan ulang jadi JPEG 1600 px tanpa metadata, disimpan di luar folder web (`gambar-chat/`), admin bisa melihatnya di halaman laporan.
- Filter kontak di chat diperkuat (`includes/kontak.php`): nomor (juga ditulis huruf, disamarkan o/l, atau dipecah ke beberapa pesan), email, akun "@", ajakan pindah ke WA/IG/Telegram dll, tautan. Percobaan dicatat di `security_log` (`kontak_chat`), admin dikabari Telegram pada percobaan ke-3 di order yang sama. Ulasan juga disaring.
- Rating diperbaiki: tombol "Beri rating" sebelumnya membuka detail pesanan yang tidak punya form rating. Sekarang form rating ada di chat, detail pesanan, daftar pesanan, dan Akun; talent dapat notifikasi ulasan baru.
- Menu Akun → Tes notifikasi & panggilan.
- Tes: `tests/uji-kontak.php` (89 cek), `tests/uji-chat-gambar.php` (21 cek).
- Versi Google Play: AAB dibuild dengan `--dart-define=TOKO=play`, aplikasi mengirim header `X-TC-Toko: play`, server (`includes/toko.php`) menyembunyikan Pacar Virtual dan Rental Pacar (offline) dari versi itu tanpa menghapus layanan talent yang sudah aktif. Keputusan Oka 14 Des: QRIS tetap dipakai di aplikasi (risiko kebijakan pembayaran Play sudah dijelaskan). Tes `tests/uji-toko-play.php`.
- Kebijakan privasi diperbarui 14 Des (keputusan Oka): isi chat, pesan suara, dan foto di chat disimpan 1 tahun setelah sesi selesai; ikut dihapus 7 hari setelah permintaan hapus akun; chat yang laporannya masih ditangani ditahan sampai laporan selesai. Dijalankan cron (`includes/retensi.php`, dipanggil dari `cron/kirim-antrean.php`, maks 50 order per putaran). Barisnya tetap ada dengan teks "Pesan sudah dihapus". Batas umur jadi 18+ di kebijakan dan form daftar customer (talent sudah 18–60). Tes `tests/uji-retensi.php` (10 cek).
- 15 Des 09:25: terpasang di produksi (kebijakan-privasi, register-customer, en-halaman, includes/retensi.php, api/rute-customer.php: saringan layanan lengkap + `urut=umur_muda|umur_tua`) dan di `public_html/uji` (sama + toko.php/inti.php/rute-dasbor/rute-talent-akun yang tertinggal dari 1b69544). Cadangan: `rollback-sebelum-kebijakan.zip` (produksi) dan `rollback-uji-sebelum-saringan.zip` (uji), keduanya di folder masing-masing (403 dari luar). `cron/kirim-antrean.php` dengan pemanggil retensi BELUM dipasang: menunggu izin Oka karena menghapus permanen.
- Panduan rilis Play Store: dokumen "Rilis TemanCerita ke Google Play" di Claude (akun developer Play belum dibuat per 14 Des).

## Tambahan 15 Des siang (aplikasi 2.8.0; SUDAH di website asli 15 Des)

- Daftar di aplikasi: centang wajib "18+ dan setuju S&K + Kebijakan Privasi" (server menolak aplikasi 2.8.0+ tanpa `setuju=1`; versi lama tetap dilayani). Website daftar juga pakai centang wajib, dan akun tidak lagi dibuat kalau ada galat lain (dulu tetap dibuat walau konfirmasi sandi salah). Persetujuan dicatat di `security_log` jenis `setuju_daftar`.
- Halaman `syarat-ketentuan.php` (DRAF dari aturan yang sudah jalan di kode, menunggu persetujuan Oka), ditautkan dari footer, form daftar, dan kebijakan privasi. Kebijakan privasi ditambah: masuk dengan Facebook, laporan galat aplikasi.
- Izin dibuang dari APK: READ_PHONE_STATE, berbagi layar Agora (izin + activity + service), AD_ID, ACCESS_ADSERVICES_*, install referrer. Workflow gagal kalau izin itu muncul lagi.
- Laporan galat: aplikasi mengirim galat Dart ke `POST /aplikasi/galat` (tanpa login, dibatasi per IP, email/HP/token dibuang, digabung per jenis). Tabel `galat_aplikasi` dibuat otomatis. Admin → Galat aplikasi. Jenis galat baru dikabarkan ke Telegram.
- Versi: Admin → Aplikasi HP → Versi minimal (wajib update, API jawab 426 kecuali `/info` dan laporan galat) dan Versi terbaru (anjuran, sekali per versi) + link unduh APK. Versi Play selalu ke Play Store.
- Masuk dengan Google dan Facebook di aplikasi: `POST /auth/sosial`. Google: ID token diperiksa ke Google (audiens = Client ID web di Admin → Masuk dengan Google). Facebook: token diperiksa `debug_token` (app ID harus milik kita) + `/me` dengan `appsecret_proof`; akun Facebook tanpa email ditolak. Akun baru butuh `setuju=1` (aplikasi menampilkan centang lalu kirim ulang). Login sosial tidak pernah membuat akun talent. Akun sosial tanpa nomor WA diminta mengisi nomor; pesanan dari aplikasi ditahan (`perlu_hp`) sampai nomor ada. Kolom `customers.facebook_id` dibuat otomatis.
- Pengaturan: Admin → Masuk dengan Facebook (App ID + App Secret, pemilik saja). Build: GitHub Variables `TC_FB_APP_ID`, Secrets `TC_FB_CLIENT_TOKEN`; kosong = tombol Facebook disembunyikan.
- Tes: `tests/uji-masuk-sosial.php` (48 cek lulus). Tes PHP lain: hasil sama dengan sebelum perubahan. `flutter analyze` tanpa error/warning; tes Flutter sama dengan sebelum (13 lulus, 11 golden beda piksel di Linux, sudah begitu sebelumnya). Uji ujung ke ujung di server lokal: daftar tanpa centang ditolak, dengan centang tercatat, aplikasi 2.7.1 tetap bisa daftar, pesanan tanpa nomor WA ditahan, versi di bawah minimal dapat 426, laporan galat tersimpan. Build APK uji lokal lulus.
- Yang harus Oka lakukan sebelum login sosial jalan: (1) Google Cloud: buat OAuth client **Android** (package `com.temanceritaa.app` dan `com.temanceritaa.app.uji`, SHA-1 kunci rilis, lihat Admin → Masuk dengan Google); pastikan Google aktif di admin situs uji. (2) Facebook: buat app di developers.facebook.com (langkah lengkap di Admin → Masuk dengan Facebook), isi App ID/Secret di admin, isi `TC_FB_APP_ID`/`TC_FB_CLIENT_TOKEN` di GitHub, ubah app ke Live.

## Tambahan 15 Des sore (SUDAH di website asli 15 Des 15.48 WIB, commit `6bf3c4e` di `main`)

- Keputusan Oka untuk S&K (15 Des): refund "tidak cocok" maks 5 menit pertama sesi, uang ke Dompet Saldo, 1x per 24 jam per customer; dilarang bertemu/berhubungan di luar aplikasi; pesanan tak dibayar batal otomatis; top contributor = total belanja (pesanan + tip + perpanjang) ke talent bulan berjalan, top 3, nama disamarkan, customer bisa sembunyi.
- Refund "tidak cocok": `includes/tidak-cocok.php`, `POST /sesi/{id}/tidak-cocok`, field `tidak_cocok` di detail sesi (customer). Order jadi cancelled, `dibatalkan_oleh='refund'`, `refund_oleh='customer (tidak cocok)'`, nyawa talent utuh, tip/perpanjang ikut kembali. Aplikasi: pita "Belum cocok?" di ruang chat selama 5 menit pertama.
- Galeri foto talent maks 5 (`includes/galeri.php`, tabel `talent_foto` dibuat otomatis): web dashboard talent, API `akun/foto`, aplikasi menu Profil → Foto profil, profil talent bisa digeser. Admin → Foto talent untuk menghapus yang melanggar.
- Contoh suara maks 3 (tampil + menunggu); yang disetujui tidak lagi menggantikan yang lama; tarik per rekaman. Profil web juga bisa memutar contoh suara.
- Top contributor: `includes/kontributor.php`, kolom `customers.sembunyi_kontributor` dibuat otomatis, `POST /customer/kontributor`, tampil di profil web & aplikasi, pengaturan di dashboard customer web dan menu Akun aplikasi.
- Google: OAuth client Android dibuat di proyek Google Cloud *TemanCerita Web* untuk `com.temanceritaa.app` dan `.uji` (SHA-1 kunci rilis). Status Audience: In production.
- Facebook: app "TemanCerita" ID `1164071186527048` (mode Development, batas umur 18+, izin email + public_profile, Android package + key hash). GitHub: variable `TC_FB_APP_ID`, secret `TC_FB_CLIENT_TOKEN` (diisi Oka). Sebelum Live: tayangkan S&K di website asli, pasang ikon app.
- Pemasangan ke situs uji: SSH diaktifkan (izin Oka 15 Des) dan dipakai lewat Terminal File Manager; skrip `alat/pasang-uji-15des.sh` (cek isi = main, cadangan `~/cadangan-uji-15des-*.tgz`, php -l). File Manager hPanel versi baru tidak bisa diunggahi lewat otomatisasi.
- Tes: `tests/uji-masuk-sosial.php` 48 lulus; `tests/uji-fitur-15des.php` 28 lulus di MariaDB LOKAL (`TC_UJI_LOKAL=1`, jangan dijalankan di database situs uji). Tes PHP lain sama dengan sebelumnya. Flutter analyze bersih; golden contoh suara diperbarui.

## Belum selesai

1. ~~Kunci FCM staging & Agora di admin situs uji~~ sudah terpasang (dicek 14 Des).
2. **Keamanan Agora:** certificate baru (`0ad60c…`) primary, call & video call produksi sudah dites Oka (14 Des). Mematikan certificate lama (`3a2083…`) butuh kode verifikasi Agora yang dikirim ke Oka; jendela konfirmasi sudah dibuka, tinggal Oka isi kodenya.
3. Hapus berkas kunci service account Firebase yang masih ada di folder Downloads Oka.
4. Tes di HP sungguhan dengan APK uji terbaru: booking, QRIS Midtrans (mode sandbox), tip, perpanjang sesi, notifikasi, call.
5. ~~Kebijakan privasi untuk Google Play~~ selesai 14 Des (1 tahun, 18+).
6. ~~Merge ke `main` dan deploy website asli~~ selesai 14 Des. Berikutnya: akun Google Play (pribadi, dibuat Oka), closed test 12 tester × 14 hari, lalu produksi. Panduan: dokumen "Rilis TemanCerita ke Google Play".

## Menunggu keputusan Oka

- ~~Isi S&K~~ diputuskan 15 Des (lihat bagian tambahan sore).
- Matikan lagi SSH di hPanel kalau tidak dipakai (diaktifkan 15 Des untuk pemasangan situs uji).
- Izin merge `uji-masuk-sosial` ke `main` dan deploy, setelah S&K disetujui dan diuji di HP.

- Aturan bukti bayar yang telat diverifikasi admin (opsi A/B/C, belum diputuskan):
  - A: aturan sekarang + notifikasi Telegram ke admin.
  - B: A + kalau diverifikasi < 30 menit sebelum mulai, uang masuk saldo customer.
  - C: B + bukti wajib diunggah paling lambat 90 menit sebelum mulai.
  - Catatan: dengan QRIS otomatis, kasus ini mungkin jarang. Tanyakan Oka apakah masih perlu.

## Aturan kerja (wajib)

- **Mulai 15 Des 2026 (keputusan Oka): tidak usah lewat situs uji lagi. Perubahan langsung digabung ke `main` dan dipasang ke website asli** (cek isi server = `main` lama, cadangan, `php -l`, lalu salin). Pemasangan lewat Terminal File Manager hPanel (SSH aktif) dengan skrip di folder `alat/`.

- Perubahan aturan bisnis (refund, harga, komisi, pembatalan) tetap tanya Oka dulu.
- Kerja di branch uji, pakai data sintetis dan akun uji.
- Jangan minta atau menulis password, token, kunci, atau kunci penandatanganan lewat chat. Oka login sendiri.
- Backup dulu sebelum mengubah file di server.
- Tanya Oka dulu (dalam Bahasa Indonesia, dengan untung-rugi) sebelum mengubah aturan bisnis: pembatalan, refund, harga, komisi.
- Jangan membuka folder `berkas-*` atau file kredensial kecuali Oka minta.

---

## Log kerja (terbaru di atas)

### 15 Des 2026 (15.48 WIB)
- Oka minta langsung ke website asli. `uji-masuk-sosial` digabung ke `main` (`6bf3c4e`) dan 31 file situs dipasang ke `public_html` lewat `alat/pasang-asli-15des.sh`: isi server dicek sama dengan `main` lama, cadangan `~/cadangan-asli-15des-084802.tgz`. Cek cepat: beranda, S&K, profil talent, `/api/info` (Google aktif), API detail talent jalan. Build APK asli 2.8.0 dari `main` sukses (run #24, artifact APK + AAB Play Store). Facebook aktif di website asli (App Secret ditempel Oka, `/api/info` facebook=true). App Facebook masih mode Development: login Facebook baru bisa untuk akun Oka sampai di-Live-kan (perlu ikon app).

### 15 Des 2026 (sore)
- Google & Facebook login disiapkan di konsol masing-masing; fitur refund tidak cocok, galeri 5 foto, contoh suara 3, top contributor; S&K final sesuai keputusan Oka. Dipasang di situs uji, build APK uji 2.8.0 dijalankan. Menunggu Oka menempel Client Secret Google & App Secret Facebook di admin situs uji.

### 15 Des 2026 (siang, lanjutan)
- Branch `uji-masuk-sosial` dari `main`: 4 kekurangan hasil cek APK 2.7.1 + masuk Google/Facebook di aplikasi (rincian di bagian "Tambahan di `uji-masuk-sosial`"). Aplikasi 2.8.0+12.

### 15 Des 2026 (siang)
- Cek APK `TemanCerita-2_7_1-tes.apk` (2.7.1+11, varian asli, arm64, ditandatangani kunci rilis, Firebase `temancerita-e09c5`, server `temanceritaa.com`). Temuan, belum dikerjakan:
  - Form daftar di aplikasi belum ada centang 18+ dan persetujuan kebijakan privasi (website sudah ada). Belum ada halaman Syarat & Ketentuan.
  - Izin yang tidak dipakai dan bisa ditanya Play: `FOREGROUND_SERVICE_MEDIA_PROJECTION` + layanan berbagi layar Agora, `READ_PHONE_STATE`. Bisa dibuang dengan `tools:node="remove"`.
  - Perlu deklarasi di Play Console: `USE_FULL_SCREEN_INTENT` (layar dering), foreground service mikrofon/kamera.
  - Belum ada laporan crash (mis. Firebase Crashlytics) dan belum ada paksa/anjuran update versi minimum.

### 14 Des 2026 (sore)
- Deploy 2.7.0 ke website asli: sebelum deploy, isi server dibandingkan dengan git (root, includes, admin, cron sama dengan `main`; `api` sama dengan commit `48c31b9`, jadi tidak ada perubahan langsung di server yang hilang). `cron/nav-hitung.json` dan berkas konfigurasi tidak disentuh. Setelah deploy dicek: beranda, API, 9 halaman admin, cron tanpa galat, filter versi Play bekerja.
- Test Kesetiaan ikut disembunyikan di versi Play (keputusan Oka). Akun Play: pribadi.

### 14 Des 2026 (siang)
- Cek situs uji: kunci FCM staging & Agora terpasang, kode `uji-fitur-bayar` sudah di `public_html/uji`. Folder `tests` di situs uji diperbarui (40 → 59 berkas).
- Rotasi certificate Agora (lihat "Belum selesai").
- Branch `uji-call-gambar`: layar dering panggilan, jendela kecil video call, kirim gambar, filter kontak, perbaikan rating, tes notifikasi. Aplikasi 2.7.0+10.
- Dicek: `php -l`, tes PHP baru lulus (89 + 21 cek), tes lama tidak ada yang berubah hasilnya, `flutter analyze` tanpa error/warning baru. Golden test aplikasi memang beda piksel di Linux (sudah begitu sebelum perubahan).
- Catatan: di produksi (2.2.0) notifikasi chat sampai saat aplikasi di belakang, tapi panggilan tidak. Perbaikan di atas belum ada di produksi.

### 14 Des 2026
- Membuat file `PROGRES.md` ini sebagai catatan bersama lintas akun Claude. Salinan utama di `main` (hanya file catatan ini, kode `main` tidak berubah); salinan yang sama di `uji-fitur-bayar`.
- Membaca ulang riwayat dari dua link share chat dan mencocokkan dengan GitHub. Hasilnya: posisi terbaru di `uji-fitur-bayar` `3007c5c`.

### 12 Des 2026
- Tip, perpanjang sesi, mood harian (situs, API, aplikasi), layar perkenalan, beranda talent baru.
- Perbaikan hasil cek bug: uang Midtrans aman, cegah bayar dobel, tip/perpanjang kembali ke saldo saat batal. Tes `uji-midtrans` ditambah.

### 11 Des 2026
- QRIS otomatis Midtrans (halaman bayar, callback, cron, pengaturan admin).
- Bayar saldo langsung terpotong. Sesi hanya menampilkan mode yang dipesan.
- Firebase staging `temancerita-f598b` dipasang sebagai secret GitHub; build APK uji memakai Firebase staging.

### 10 Des 2026
- Varian APK uji terpisah, booking terjadwal (70 cek lulus termasuk balapan 6 proses), contoh suara (37 cek lulus), cron situs uji tiap 5 menit, pengaman email situs uji.

### 9 Des 2026
- Fitur retensi, dashboard lengkap, lapor & blokir, situs uji dibuat.

## 26 Des 2026: asal order dan perbaikan SEO (disetujui Oka 26 Des)
- **Asal order**: `includes/asal.php` mengingat kanal terakhir yang membawa pengunjung (cookie `tc_asal`, 30 hari) dan menyimpannya di order baru (`orders.asal`, `orders.asal_halaman`, kolom dibuat otomatis). Order dari aplikasi HP dicatat `aplikasi`. Halaman baru Admin → Asal Order (khusus pemilik): order dibuat, dibayar, pelanggan baru, dan nilainya per kanal. `ceri-api.php?aksi=statistik` ikut mengirim `order_asal` (jumlah saja). Order lama tampil "Sebelum dicatat". Uji: `tests/uji-asal-order.php` (32 lulus).
- **SEO** (lanjutan AUDIT-SEO-30-OKT): 16 judul yang terpotong di Google dipendekkan; `apa-itu-sleep-call.php` ditulis ulang untuk "sleep call artinya"; `teman-curhat-online.php` jadi "Jasa Teman Curhat Online" (termasuk curhat lewat WhatsApp); `jasa-sleep-call.php` sekarang ditautkan dari beranda dan 3 halaman lain; pengantar di `artikel.php`; spasi H1 beranda; `seo_artikel()` bisa diberi tanggal diubah; sitemap diperbarui. Terjemahan EN ikut ditambah.
- **Terpasang di website asli 26 Des 10.34 WIB** lewat Terminal File Manager (commit 631d398, skrip `alat/pasang-asli-26des-asal-seo.sh`, cadangan `~/cadangan-asli-20261226-033402.tgz`). Dicek: semua halaman 200, cookie `tc_asal` terisi untuk Google dan Instagram, API mengirim `order_asal`. Pengindeksan ulang diminta di Search Console. Belum dicek: baris order asli dengan asal terisi (menunggu order pertama) dan tampilan halaman admin (butuh login pemilik).
- **Diputuskan Oka 27 Des, terpasang di website asli (commit 12055f1)**: sesudah pembayaran dikonfirmasi, talent menghubungi customer langsung lewat WhatsApp. Kalimat "nomormu tidak dibagikan" dihapus dari `index.php`, `talent.php`, `jasa-sleep-call.php`, FAQ (`includes/seo.php`), `_chat.js`, dan diganti dengan kenyataannya; `kebijakan-privasi.php` ikut diperbarui, terjemahan EN ikut. JANGAN menulis lagi bahwa nomor customer tidak dibagikan ke talent.
- Belum diputuskan Oka: `syarat-ketentuan.php` bagian 6 masih melarang bertukar nomor HP dan pindah ke aplikasi lain, padahal sesinya di WhatsApp. Perlu dicocokkan.

## 15 Des 2026 (lanjutan): versi Play tanpa pembayaran di aplikasi
- Keputusan oka: ajukan ke Play dulu tanpa isi saldo/QRIS di aplikasi; nyalakan lagi (opsi 1, QRIS di aplikasi) setelah lolos, atas perintah oka.
- Server (`includes/toko.php` → `api_play_tanpa_bayar()`): untuk header `X-TC-Toko: play`, endpoint `dompet/isi`, `dompet/isi/{id}/qris|bukti`, `customer/order/{id}/qris|bukti` ditolak 403 `tidak_tersedia` (pesan netral, tanpa tautan). `dompet` kirim `isi_tersedia=false`, detail order kirim `bayar.cara_lain=false` dan `qris_aktif=false`. Website & APK langsung tidak berubah.
- Aplikasi 2.8.1+13: versi Play menyembunyikan form isi saldo, tombol "Isi saldo" di Akun, QRIS/bukti di detail order; teks perkenalan jadi "Bayar pakai saldo". Bayar order dengan saldo yang sudah ada tetap bisa.
- Cara menyalakan lagi nanti: ubah `api_play_tanpa_bayar()` jadi `return false;` (server), lalu build Play baru (aplikasi membaca flag dari server, kecuali tombol Akun & teks perkenalan yang ikut `toko`).
- Deploy: `alat/pasang-asli-play.sh` (dibuat oleh `alat/buat-skrip-pasang.sh`, pola sama: cek sha1, cadangan, php -l, salin).
- Tes: uji-masuk-sosial 50 lulus (G14–G15 baru), uji-toko-play 7/7, E2E lokal: play → 403 `tidak_tersedia`, non-play tetap normal. Flutter: 11 golden gagal sama seperti baseline.
- Terpasang di website asli 15 Des (cadangan `~/cadangan-asli-20261215-100901.tgz`). Cek: `POST /api/dompet/isi` dengan `X-TC-Toko: play` → 403 `tidak_tersedia`; tanpa header tetap normal. `/api/info` 200.
- Build Actions #26 (main bbdde4b) sukses: AAB 2.8.1+13 untuk Play. AAB lama 2.8.0 (#24) JANGAN diunggah ke Play.

## 27 Des 2026: aplikasi iPhone (branch `ios-app-store`, BELUM di main, BELUM di server)
- Satu kode Flutter yang sama, dibangun dengan `--dart-define=TOKO=appstore`. Bundle ID `com.temanceritaa.app`, iPhone saja, iOS 15+. Sebelum build: `bash ios/siapkan.sh` (membuang SDK Facebook; perubahannya jangan di-commit).
- Isi versi iPhone: hanya Voice Call dan Sleep Call (daftar izin `API_LAYANAN_APPSTORE` di `includes/toko.php`), beranda berupa daftar suara dan topik (tanpa filter gender/umur), masuk Apple/email, nomor WhatsApp tidak diminta, saldo lewat In-App Purchase, tanpa QRIS.
- Server: `includes/apple.php` (masuk Apple, verifikasi transaksi StoreKit 2, refund lewat `POST /api/apple/notifikasi`), `POST /api/dompet/apple`, token push `ios:`. Semua mati sampai `apple_masuk_aktif` / `apple_beli_aktif` = 1 di app_settings. Akun demo untuk Apple harus ada di `apple_akun_uji`, karena pembelian Sandbox ditolak untuk akun lain.
- Produk: saldo_25rb, saldo_50rb, saldo_100rb, saldo_250rb, saldo_500rb (Consumable). Harga jual diatur di App Store Connect.
- Tes: `php tests/uji-apple.php` 44 lulus. Workflow `build-ios.yml`: build iPhone tanpa tanda tangan + 7 layar di simulator dengan server contoh, lulus.
- BELUM: akun Apple Developer, Firebase iOS + kunci APNs, Client ID Google iOS, tanda tangan dan unggah, panggilan masuk layar penuh (CallKit; sekarang notifikasi bersuara), pencabutan token Apple saat hapus akun, S&K dan Kebijakan Privasi bagian Apple, uji telepon dan pembelian di iPhone asli.

## 25 Des 2026: riset App Store (belum dikerjakan, menunggu keputusan Oka)
- Acuan: Larut SleepCall iOS (id6838825950), rilis 25 Nov 2026, v1.0, penjual akun pribadi. Saldo lewat In-App Purchase dengan harga naik ±30% (Saldo 10rb = Rp13 ribu), rating 18+, login Apple/Google, hanya 3 layanan suara. "Teman Spesial" ada di Android mereka tapi tidak di iOS.
- Usulan untuk TemanCerita iOS: hanya layanan suara, sembunyikan Pacar Virtual/Rental/Test Kesetiaan, saldo lewat IAP, Sign in with Apple, tanpa Facebook. Kerjakan setelah lolos Play.

## 25 Des 2026: label "sesi selesai (ulasan)" di talent
- Keputusan Oka 25 Des siang (final): kartu talent dua baris, "21 sesi" lalu "2 ulasan" di bawahnya; tanpa keduanya = "Talent baru". Profil: "21 sesi" lalu ★ rating (2 ulasan). "sesi" = order selesai. Fungsi `label_sesi_ulasan()` di `includes/orders.php`. Jumlah order JANGAN ditulis sebagai ulasan/review.
- Terpasang di website asli 25 Des 13.03 WIB (`alat/pasang-asli-sesi-selesai.sh`, lalu `alat/pasang-asli-sesi-2baris.sh`, cadangan pertama `~/cadangan-asli-20261225-060357.tgz`).
- Aplikasi: kode sama sudah di `main` sebagai 2.8.6+18, BELUM diunggah ke Play. Gabungkan dengan perbaikan dari masukan tester.

## 23 Des 2026 siang: notifikasi tidak pernah terdaftar + login sosial di versi Play
- Temuan: di database `api_token`, SEMUA token (22 terakhir) `push_token` kosong, dan log server tidak pernah mencatat kiriman FCM. Penyebab di aplikasi: `daftarkan()` memakai `register()`/`onRegistered` (firebase_messaging 17) yang memberi Firebase Installation ID, bukan token FCM; kalau `register()` gagal, `getToken()` tidak pernah dipanggil, dan galatnya ditelan diam-diam.
- Perbaikan aplikasi 2.8.5+17 (commit 52ff12c): `getToken()` + `onTokenRefresh`, galat pendaftaran ditampilkan di menu Tes notifikasi dan dilaporkan ke Admin → Galat aplikasi; tombol "Izinkan" layar penuh sekarang menampilkan status. Diunggah ke Closed testing - Alpha sebagai rilis "17 (2.8.5)" (menggantikan 16) dan dikirim ke review Google 23 Des ±11.10 WIB.
- Play App Signing: SHA-1 kunci Play `EE:93:36:56:22:F4:0E:46:E1:1A:D7:04:DA:43:E3:02:98:D0:02:99` (beda dari kunci unggah A2:94:…). Ditambahkan: OAuth client Android "TemanCerita Android Play" di Google Cloud proyek temancerita-web; key hash Facebook `7pM2ViL0DkbhGtcE2kPjApjQApk=`. Firebase Android key (proyek temancerita-e09c5, akun admin@temanceritaa.com) hanya dibatasi API, tidak dibatasi SHA, jadi FCM tidak terpengaruh.

## 23 Des 2026: tester closed test
- Email list "Tester TemanCerita" di Closed testing - Alpha sekarang 28 email (25 talent + okaadabi10@gmail.com + ibnu.adabi08 + indridaliantii), tersimpan 23 Des.
- Sandi Eduardo: sandisansa92 ditolak Google, diganti sandisansan92@gmail.com (diterima).
- Email "Vara sundari_varasundari@gmail.com" dibaca sebagai varasundari@gmail.com (diterima Google) — konfirmasi ke Vara.
- Link opt-in tester: https://play.google.com/apps/testing/com.temanceritaa.app. Hitungan 14 hari mulai setelah ≥12 tester opt-in dan install.
- 23 Des 09.22 WIB: email undangan + cara pasang dikirim dari admin@temanceritaa.com ke 27 tester (BCC).
- 23 Des 11.29 WIB: rilis 17 (2.8.5) terbit di Closed testing - Alpha ("Available to selected testers").
- 24 Des 19.16 WIB: email info update 2.8.5 + link opt-in dikirim dari admin@temanceritaa.com ke 27 tester (BCC).
- 25 Des 13.10 WIB: rantyfbry328@gmail.com ditambahkan, daftar tester jadi 29. Email undangan dikirim 13.20 WIB.

## 19 Des 2026: Play Console rilis 16 (2.8.4) + Standar Keselamatan Anak
- AAB 16 (2.8.4) terunggah ke Closed testing - Alpha, nama rilis "16 (2.8.4)", deklarasi foreground service diisi (kamera: youtube 9W_nRrbo35E, mikrofon: youtube QzLNIuKobUw). Status rilis "Ready to release", disimpan, belum dikirim ke review.
- Play mewajibkan "Child safety standards" untuk kategori Sosial. Halaman baru `situs/standar-keselamatan-anak.php` (disetujui Kautsar 19 Des): 18+, larangan CSAE, cara lapor (Laporkan → "Pengguna di bawah umur" / email), tindakan, pelaporan ke Polri (Dittipidsiber) & KemenPPPA. Kontak: admin@temanceritaa.com. Tautan ditambah di footer.
- Sisa sebelum kirim review: minimal 11 email tester asli.

## 18 Des 2026 (lanjutan): periksa ulang 2.8.3 → 2.8.4+16
- Bug server yang sempat live ±30 menit: foto talent di **detail pesanan** hilang (kunci `talent_foto` dari `cust_bentuk_order` menimpa nilai asli karena query detail memakai nama kolom `talent_foto`, bukan `talent_photo`). Diperbaiki: `cust_bentuk_order` membaca keduanya.
- "Order masuk hari ini" di dashboard talent dihitung dari `paid_at` (order belum dibayar tidak dihitung; talent memang belum melihatnya).
- Aplikasi: angka tab & profil dari server diabaikan kalau akun sudah keluar/ganti selagi menunggu jawaban; pengait notifikasi tidak terhapus oleh Cangkang lama saat ganti akun; pesanan "Tidak dibayar" (expired) ikut dapat "Pesan ulang" dan linimasa menampilkan "Tidak dibayar".
- Uji baru `situs/tests/uji-aplikasi-283.php` (SQLite, 15 lulus): sesi/hitung customer & talent, ringkasan hari ini, email Panel Admin.
- AAB 2.8.3+15 (build #32) JANGAN diunggah ke Play; pakai 2.8.4+16.

## 18 Des 2026: aplikasi 2.8.3+15 (permintaan Kautsar sebelum unggah ke Play)
- Angka merah di tab **Chat** (pesan belum dibaca) dan **Pesanan/Order** (customer: menunggu bayar + sedang berjalan; talent: order berjalan termasuk booking yang menunggu jawaban). Server: endpoint baru `GET /api/sesi/hitung` → `{chat, pesanan, booking}`. Aplikasi menyegarkan tiap 20 detik, saat notifikasi masuk, saat aplikasi dibuka lagi, dan setelah keluar dari ruang chat.
- Notifikasi booking diketuk: talent langsung ke Dashboard (kartu Terima/Tolak paling atas), customer ke Pesanan. Notif "Ada order baru" ke talent sudah ada sejak lama (`push_order_dibayar`).
- **Pesan lagi**: di daftar Pesanan (selesai → "Pesan lagi", batal → "Pesan ulang") dan detail pesanan; lembar pesan terbuka dengan layanan & durasi pesanan lama sudah terpilih (`pesanLagi()` di `talent.dart`). Foto & nama talent di daftar Pesanan, detail pesanan, dan judul ruang chat (customer) membuka profil talent. Server: `talent_foto` di daftar `customer/order`, `lawan.talent_id` di `sesi` (daftar & detail).
- Detail pesanan: linimasa status (Dibuat → Dibayar → Sesi → Selesai/Dibatalkan) dan "Mungkin kamu juga cocok dengan" (talent lain dengan layanan sama) setelah sesi selesai/batal.
- Beranda customer: baris "Teman ngobrolmu" (talent favorit + yang terakhir dipesan, ketuk "Pesan lagi").
- Dashboard talent: kartu "Hari ini" (order masuk, sesi selesai, bagianmu hari ini). Server: `statistik.order_hari_ini / selesai_hari_ini / bersih_hari_ini` di `akun/ringkasan`.
- **Panel Admin**: akun aplikasi dengan email di daftar Admin → Aplikasi HP → "Menu Panel Admin di aplikasi" (bawaan: admin@temanceritaa.com, oka.s.adabi@gmail.com) melihat menu Panel Admin di tab Akun yang membuka `temanceritaa.com/admin/`. Login & peran admin (pemilik/staf/admin order/HRD) tetap di web. Server: `auth/saya` mengirim `panel_admin`.
- Belum: tombol Terima/Tolak langsung di notifikasi (perlu push data-only khusus booking; sekarang notifikasi membuka kartu Terima/Tolak).
- Semua perubahan server hanya menambah field/endpoint, aplikasi lama tidak terganggu.

## 17 Des 2026: bug profil talent jadi layar putih di aplikasi
- Gejala: di aplikasi 2.8.x, membuka profil sebagian talent menampilkan layar putih/blur satu layar.
- Penyebab: API `talent/{id}` mengirim `jadwal: []` (array PHP kosong) untuk 27 talent tanpa jam aktif; aplikasi membacanya `as Map` sehingga seluruh halaman profil gagal dibangun.
- Server (terpasang di website asli 17 Des lewat Terminal File Manager): `api/rute-customer.php` → `'jadwal' => (object) availability_parse(...)`, jadi selalu `{}`. Isi lama dicek sha1 (e5c5412f…) sebelum diubah; cadangan `~/cadangan-asli-17des-rute-customer.php`; `php -l` lulus. Cek setelahnya: 207/207 talent `jadwal` berupa objek (versi biasa & Play), talent berjadwal tetap lengkap, `/api/info` 200. Aplikasi 2.8.1 yang sudah terpasang dan AAB di Play langsung ikut benar tanpa build ulang.
- Aplikasi (belum di-commit ke GitHub, ada di patch `0001-Profil-talent-tanpa-jam-aktif-tidak-lagi-layar-putih.patch`): `talent.dart` membaca jadwal dengan aman; `penjaga.dart` mengganti kotak galat abu-abu/putih di build rilis dengan pesan "Bagian ini gagal dimuat". Ikut di build berikutnya (2.8.2).
- Audit: semua field API detail talent untuk 207 talent dicocokkan dengan cara aplikasi membacanya; tidak ada ketidakcocokan lain.
- Admin → Galat aplikasi: galat `List<dynamic> is not a subtype of Map?` (10×, 2.8.1, `talent.dart:214`) = bug ini, ditandai selesai. Galat kedua `PlatformException(already_active)` (1×, 2.8.0, talent #2970, `galeri.dart:40`): pemilih foto terbuka dua kali karena ketukan ganda. Diperbaiki di aplikasi (patch 0002): semua pemilih foto (galeri, bukti bayar, gambar chat, Status) lewat `pilihGambar()` di `komponen.dart` yang mengabaikan ketukan kedua. Biarkan galat ini terbuka sampai 2.8.2 rilis.
- Log PHP server (`~/.logs/error_log_temanceritaa_com`): tidak ada bug kode baru. `app_setting()` tak dikenal (terakhir 4 Nov) dan `smtp_send()` tak dikenal (terakhir 30 Sep) sudah tidak muncul lagi. Ada putus sambungan database ±20 detik pada 17 Des 15.53 WIB (socket MySQL Hostinger tidak tersedia), setelah itu normal.
- Perbaikan aplikasi (0001 + 0002) masuk `main` 17 Des lewat unggah file di GitHub (akun Oka), versi dinaikkan ke 2.8.2+14. AAB 2.8.2 dari build Actions berikutnya menggantikan AAB 2.8.1 di rilis closed test Play (yang 2.8.1 belum dikirim ke review).

## 16–17 Des 2026: Play Console aplikasi TemanCerita (com.temanceritaa.app)
- Aplikasi dibuat 16 Des (Free, bahasa default Indonesian). Deklarasi selesai: kebijakan privasi, iklan (tidak ada), Advertising ID (tidak), aplikasi pemerintah (bukan), fitur keuangan (tidak), kesehatan (Sleep management + Stress management, keputusan Oka: A), Sign in details (akun reviewer customer sleepcallinn@gmail.com, saldo Rp0, password diisi Oka), Keamanan data, Target audiens 18+.
- 17 Des: Content rating selesai (IARC disetujui Oka): Social; bukan aplikasi kencan; tidak ada nudity/kekerasan/lokasi; ada pembelian digital (bukan loot box); ada blokir, lapor, dan moderasi chat. Hasil rating IARC sekitar 12+ (ESRB Teen, ClassInd 14).
- 17 Des: Store settings: kategori Social; kontak admin@temanceritaa.com + https://temanceritaa.com (nomor HP sengaja dikosongkan).
- 17 Des: Store listing default (id) tersimpan: deskripsi singkat & lengkap (tanpa kata pacar/kencan; ada catatan bukan layanan konseling), ikon 512, feature graphic 1024×500, 6 screenshot 1080×1920 (dibuat dari golden test aplikasi, tanpa layar Pacar Virtual/Test Kesetiaan).
- 17 Des: Closed testing - Alpha: negara Indonesia saja; email list "Tester TemanCerita" (baru 1 email: okaadabi10@gmail.com); feedback admin@temanceritaa.com; draf rilis dibuka dengan catatan rilis (id).
- Belum: unggah AAB 2.8.1+13 (Actions #26, artifact `TemanCerita-2.8.1-aab-playstore`) ke rilis closed test, tambah 11+ email tester, lalu Next → Preview → kirim ke review (persetujuan Oka).

## 15 Des 2026 malam: akun Google Play Console
- Akun developer dibuat oleh oka: pemilik admin@temanceritaa.com (tidak bisa diganti), jenis Personal, ID 5980703802854208256.
- Status trader: non-trader → aplikasi HANYA boleh didistribusikan di Indonesia (jangan buka EEA/UK, kecuali status diganti ke trader dulu).
- Akun personal: wajib closed test 12 tester selama 14 hari sebelum bisa ajukan produksi.
- Berkas untuk diunggah: AAB 2.8.1+13 dari Actions #26 (bukan 2.8.0).
