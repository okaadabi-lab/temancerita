# Progres Claude 2: TemanCerita

Catatan dari chat Claude kedua milik Kautsar ("Merapihkan link dengan permintaan memasukan (TC)"). Isinya hanya pekerjaan yang dilakukan di chat ini. Ringkasan proyek, aturan kerja, dan log utama ada di `PROGRES.md` (dari chat Claude pertama). Baca itu dulu.

Link baca langsung:
`https://raw.githubusercontent.com/okaadabi-lab/temancerita/main/PROGRES-CLAUDE-2.md`

Terakhir diperbarui: 14 Des 2026. Tidak ada password, token, atau kunci di file ini, karena repo ini publik.

---

## Yang dikerjakan di chat ini

### 11 Des 2026: serah terima dari link share
- Membaca seluruh chat dari link share Oka (dari perbaikan refund #3337 sampai booking terjadwal dan pertanyaan kunci situs uji).
- Membuat dokumen konteks `TemanCerita-konteks-tim.md`: gambaran sistem, branch & build, fitur yang sudah live di website, aturan bisnis yang diputuskan Oka, dan pekerjaan terbuka. Disimpan di Project Claude chat ini, tidak di repo.
- Clone repo (baca saja) dan mencocokkan isi chat dengan branch `main`, `uji-retensi`, `uji-tahap1`, `uji-contoh-suara`. Hasilnya cocok.
- **Temuan keamanan:** App Certificate Agora tertulis jelas di link share chat yang bisa dibuka publik. Sudah disampaikan ke Kautsar agar Oka mengganti (rotate) certificate di konsol Agora, memasang yang baru di admin, dan berhenti membagikan link itu.

### 12 Des 2026: cek posisi terbaru
- Menemukan branch baru `uji-fitur-bayar` (Midtrans QRIS, bayar saldo langsung terpotong, tip, perpanjang sesi, mood harian, layar perkenalan, dashboard talent baru). Ditambahkan ke dokumen konteks.
- Mengecek Firebase staging `temancerita-f598b`: aplikasi `com.temanceritaa.app.uji` sudah terdaftar. Proyek ini terpisah dari Firebase produksi (`temancerita-e09c5`).
- Saat itu secret `TC_UJI_GOOGLE_SERVICES` belum ada. Memberi Kautsar langkah: isi secret dari `google-services.json` aplikasi uji, buat service account key dan pasang sendiri di admin situs uji (Pengaturan → Aplikasi HP → Notifikasi HP), lalu hapus file key-nya.

### 14 Des 2026: cek ulang dan catatan ini
- Secret `TC_UJI_GOOGLE_SERVICES` sekarang sudah ada di repo.
- Build Actions #13 (`uji-fitur-bayar` @ `3007c5c`, versi 2.6.0 UJI) sukses, tanpa peringatan Firebase. Artinya konfigurasi notifikasi uji sudah ikut masuk ke APK.
- Membuat file ini.

## Yang belum bisa dipastikan dari chat ini

Chat ini tidak punya akses hPanel, admin situs uji, maupun izin push dari sesi kerja. Jadi hal-hal ini belum terverifikasi:

1. Kunci service account FCM staging sudah dipasang di admin situs uji atau belum.
2. Kunci Agora sudah diisi di admin situs uji atau belum.
3. Kode `uji-fitur-bayar` terbaru sudah disalin ke `public_html/uji` atau belum.
4. App Certificate Agora sudah di-rotate atau belum.

## Catatan untuk Claude berikutnya

- Chat ini hanya bisa membaca repo. File ini dibuat lewat GitHub web di browser akun `okaadabi-lab`.
- Kalau ada yang bertentangan dengan `PROGRES.md`, ikuti yang tanggalnya lebih baru, lalu cek ulang di GitHub.
