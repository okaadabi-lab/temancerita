# PROGRES TemanCerita — baca ini dulu

File ini catatan kerja bersama. Siapa pun yang melanjutkan pekerjaan (Claude dari akun mana pun, atau developer lain) wajib:

1. **Membaca file ini sebelum mulai kerja.**
2. **Memperbarui file ini setiap selesai mengerjakan sesuatu**: isi "Log kerja" (paling baru di atas), lalu sesuaikan "Posisi sekarang", "Belum selesai", dan "Menunggu keputusan Oka".
3. Tidak menulis rahasia di sini (password, token, kunci API, App Certificate, isi `config.php`). Repo ini publik.

Link baca langsung (bisa dibuka Claude mana pun):
`https://raw.githubusercontent.com/okaadabi-lab/temancerita/main/PROGRES.md`

Terakhir diperbarui: 14 Des 2026, 09.30 WIB.

---

## Posisi sekarang

- Pemilik: Oka. Website `temanceritaa.com` (PHP/MySQL, Hostinger) + aplikasi Android Flutter.
- **Branch kerja aktif: `uji-fitur-bayar`** (commit terakhir `3007c5c`, 12 Des 22.55). Semua fitur baru ada di sini.
- `main` belum berubah sejak `6ca146e` (9 Des). Website asli dan database produksi belum disentuh fitur baru.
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

## Belum selesai

1. Pasang kunci notifikasi FCM staging (service account `temancerita-f598b`) di admin situs uji → Pengaturan → Aplikasi HP.
2. Pasang kunci Agora staging di admin situs uji (untuk tes call).
3. **Keamanan:** App Certificate Agora sempat terlihat di link share chat publik. Ganti (rotate) di konsol Agora, pasang yang baru di admin, jangan bagikan link itu lagi.
4. Tes di HP sungguhan dengan APK uji terbaru: booking, QRIS Midtrans (mode sandbox), tip, perpanjang sesi, notifikasi, call.
5. Persiapan Google Play: perbarui kebijakan privasi (contoh suara, mood harian).
6. Setelah semua lulus dan Oka setuju: rencana merge ke `main` dan deploy ke website asli.

## Menunggu keputusan Oka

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
