# PROGRES TemanCerita — baca ini dulu

File ini catatan kerja bersama. Siapa pun yang melanjutkan pekerjaan (Claude dari akun mana pun, atau developer lain) wajib:

1. **Membaca file ini sebelum mulai kerja.**
2. **Memperbarui file ini setiap selesai mengerjakan sesuatu**: isi "Log kerja" (paling baru di atas), lalu sesuaikan "Posisi sekarang", "Belum selesai", dan "Menunggu keputusan Oka".
3. Tidak menulis rahasia di sini (password, token, kunci API, App Certificate, isi `config.php`). Repo ini publik.

Link baca langsung (bisa dibuka Claude mana pun):
`https://raw.githubusercontent.com/okaadabi-lab/temancerita/main/PROGRES.md`

Terakhir diperbarui: 15 Des 2026, 12.00 WIB.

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

## Tambahan di `uji-masuk-sosial` (15 Des, aplikasi 2.8.0, BELUM di produksi)

- Daftar di aplikasi: centang wajib "18+ dan setuju S&K + Kebijakan Privasi" (server menolak aplikasi 2.8.0+ tanpa `setuju=1`; versi lama tetap dilayani). Website daftar juga pakai centang wajib, dan akun tidak lagi dibuat kalau ada galat lain (dulu tetap dibuat walau konfirmasi sandi salah). Persetujuan dicatat di `security_log` jenis `setuju_daftar`.
- Halaman `syarat-ketentuan.php` (DRAF dari aturan yang sudah jalan di kode, menunggu persetujuan Oka), ditautkan dari footer, form daftar, dan kebijakan privasi. Kebijakan privasi ditambah: masuk dengan Facebook, laporan galat aplikasi.
- Izin dibuang dari APK: READ_PHONE_STATE, berbagi layar Agora (izin + activity + service), AD_ID, ACCESS_ADSERVICES_*, install referrer. Workflow gagal kalau izin itu muncul lagi.
- Laporan galat: aplikasi mengirim galat Dart ke `POST /aplikasi/galat` (tanpa login, dibatasi per IP, email/HP/token dibuang, digabung per jenis). Tabel `galat_aplikasi` dibuat otomatis. Admin → Galat aplikasi. Jenis galat baru dikabarkan ke Telegram.
- Versi: Admin → Aplikasi HP → Versi minimal (wajib update, API jawab 426 kecuali `/info` dan laporan galat) dan Versi terbaru (anjuran, sekali per versi) + link unduh APK. Versi Play selalu ke Play Store.
- Masuk dengan Google dan Facebook di aplikasi: `POST /auth/sosial`. Google: ID token diperiksa ke Google (audiens = Client ID web di Admin → Masuk dengan Google). Facebook: token diperiksa `debug_token` (app ID harus milik kita) + `/me` dengan `appsecret_proof`; akun Facebook tanpa email ditolak. Akun baru butuh `setuju=1` (aplikasi menampilkan centang lalu kirim ulang). Login sosial tidak pernah membuat akun talent. Akun sosial tanpa nomor WA diminta mengisi nomor; pesanan dari aplikasi ditahan (`perlu_hp`) sampai nomor ada. Kolom `customers.facebook_id` dibuat otomatis.
- Pengaturan: Admin → Masuk dengan Facebook (App ID + App Secret, pemilik saja). Build: GitHub Variables `TC_FB_APP_ID`, Secrets `TC_FB_CLIENT_TOKEN`; kosong = tombol Facebook disembunyikan.
- Tes: `tests/uji-masuk-sosial.php` (48 cek lulus). Tes PHP lain: hasil sama dengan sebelum perubahan. `flutter analyze` tanpa error/warning; tes Flutter sama dengan sebelum (13 lulus, 11 golden beda piksel di Linux, sudah begitu sebelumnya). Uji ujung ke ujung di server lokal: daftar tanpa centang ditolak, dengan centang tercatat, aplikasi 2.7.1 tetap bisa daftar, pesanan tanpa nomor WA ditahan, versi di bawah minimal dapat 426, laporan galat tersimpan. Build APK uji lokal lulus.
- Yang harus Oka lakukan sebelum login sosial jalan: (1) Google Cloud: buat OAuth client **Android** (package `com.temanceritaa.app` dan `com.temanceritaa.app.uji`, SHA-1 kunci rilis, lihat Admin → Masuk dengan Google); pastikan Google aktif di admin situs uji. (2) Facebook: buat app di developers.facebook.com (langkah lengkap di Admin → Masuk dengan Facebook), isi App ID/Secret di admin, isi `TC_FB_APP_ID`/`TC_FB_CLIENT_TOKEN` di GitHub, ubah app ke Live.

## Belum selesai

1. ~~Kunci FCM staging & Agora di admin situs uji~~ sudah terpasang (dicek 14 Des).
2. **Keamanan Agora:** certificate baru (`0ad60c…`) primary, call & video call produksi sudah dites Oka (14 Des). Mematikan certificate lama (`3a2083…`) butuh kode verifikasi Agora yang dikirim ke Oka; jendela konfirmasi sudah dibuka, tinggal Oka isi kodenya.
3. Hapus berkas kunci service account Firebase yang masih ada di folder Downloads Oka.
4. Tes di HP sungguhan dengan APK uji terbaru: booking, QRIS Midtrans (mode sandbox), tip, perpanjang sesi, notifikasi, call.
5. ~~Kebijakan privasi untuk Google Play~~ selesai 14 Des (1 tahun, 18+).
6. ~~Merge ke `main` dan deploy website asli~~ selesai 14 Des. Berikutnya: akun Google Play (pribadi, dibuat Oka), closed test 12 tester × 14 hari, lalu produksi. Panduan: dokumen "Rilis TemanCerita ke Google Play".

## Menunggu keputusan Oka

- Isi Syarat & Ketentuan (draf di `syarat-ketentuan.php`, branch `uji-masuk-sosial`): terutama refund untuk "ngobrolnya tidak cocok", aturan pertemuan langsung (karena ada Rental Pacar Offline di website), dan apakah pesanan yang tidak dibayar memang batal otomatis.
- Izin merge `uji-masuk-sosial` ke `main` dan deploy, setelah S&K disetujui dan diuji di HP.

- Aturan bukti bayar yang telat diverifikasi admin (opsi A/B/C, belum diputuskan):
  - A: aturan sekarang + notifikasi Telegram ke admin.
  - B: A + kalau diverifikasi < 30 menit sebelum mulai, uang masuk saldo customer.
  - C: B + bukti wajib diunggah paling lambat 90 menit sebelum mulai.
  - Catatan: dengan QRIS otomatis, kasus ini mungkin jarang. Tanyakan Oka apakah masih perlu.

## Aturan kerja (wajib)

- Jangan merge ke `main`, deploy ke website asli, atau ubah database produksi tanpa persetujuan Oka.
- Kerja di branch uji, pakai data sintetis dan akun uji.
- Jangan minta atau menulis password, token, kunci, atau kunci penandatanganan lewat chat. Oka login sendiri.
- Backup dulu sebelum mengubah file di server.
- Tanya Oka dulu (dalam Bahasa Indonesia, dengan untung-rugi) sebelum mengubah aturan bisnis: pembatalan, refund, harga, komisi.
- Jangan membuka folder `berkas-*` atau file kredensial kecuali Oka minta.

---

## Log kerja (terbaru di atas)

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
