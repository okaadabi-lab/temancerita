# Progres Claude 2: TemanCerita

Catatan dari akun Claude kedua (tim Kautsar), sebagai pelengkap `PROGRES.md`. Baca `PROGRES.md` dulu: itu catatan utama dan aturan kerjanya tetap berlaku. File ini berisi hasil pengecekan yang saya lakukan langsung di GitHub dan Firebase.

Link baca langsung:
`https://raw.githubusercontent.com/okaadabi-lab/temancerita/main/PROGRES-CLAUDE-2.md`

Terakhir diperbarui: 14 Des 2026. Tidak ada password, token, atau kunci di file ini, karena repo ini publik.

---

## Status yang sudah saya cek langsung (14 Des 2026)

| Hal | Status | Cara cek |
|---|---|---|
| Branch kerja aktif | `uji-fitur-bayar`. Commit kode terakhir `3007c5c` (12 Des 22.55), lalu dua commit catatan (`fd888f0`, `0bcbbb3`) | `git log` |
| `main` | Kode masih sama dengan `6ca146e` (9 Des). Hanya ditambah `PROGRES.md` (`51a3539`) | `git log` |
| Versi aplikasi di `uji-fitur-bayar` | `2.6.0+9` (varian uji) | `aplikasi/pubspec.yaml` |
| Build terakhir | Actions #13, `uji-fitur-bayar` @ `3007c5c`, sukses (8m 37s). Artifact: `TemanCerita-2.6.0-UJI-uji-fitur-bayar-3007c5c…-apk-tes` (64,9 MB) | Tab Actions |
| Firebase staging | Proyek `temancerita-f598b`, aplikasi Android `com.temanceritaa.app.uji` ("TemanCerita Uji") sudah terdaftar | Firebase console → Project settings |
| Secret GitHub | `TC_KEYSTORE_BASE64`, `TC_KEY_ALIAS`, `TC_KEY_PASSWORD`, `TC_STORE_PASSWORD`, `TC_UJI_GOOGLE_SERVICES` sudah ada | Settings → Secrets → Actions |
| Push di APK uji | Build #13 tidak lagi memunculkan peringatan "TC_UJI_GOOGLE_SERVICES belum diisi", jadi konfigurasi Firebase uji ikut masuk ke APK | Anotasi build #13 |
| Firebase produksi | Proyek lain (`temancerita-e09c5`). Workflow menolak konfigurasi ini untuk varian uji | `.github/workflows/build-aplikasi.yml` |

## Belum bisa saya pastikan

Saya tidak punya akses ke hPanel atau kunci situs uji, jadi hal-hal ini belum terverifikasi:

1. Apakah kunci service account FCM staging (`temancerita-f598b`) sudah dipasang di admin situs uji (Pengaturan → Aplikasi HP → Notifikasi HP). Tanpa ini, server uji tidak bisa mengirim notifikasi walaupun APK-nya sudah siap.
2. Apakah kunci Agora sudah diisi di admin situs uji (untuk tes telepon).
3. Apakah kode `uji-fitur-bayar` terbaru (Midtrans, tip, perpanjang sesi, mood) sudah disalin ke folder `public_html/uji`.
4. Apakah App Certificate Agora sudah di-rotate. Certificate lama sempat terlihat di link share chat publik.

## Langkah berikutnya yang saya sarankan

1. Oka atau tim mengecek 4 poin di atas di hPanel atau admin situs uji.
2. Pasang APK dari build #13 di 2 HP (customer + talent), lalu tes: booking, QRIS Midtrans sandbox, bayar saldo, tip, perpanjang sesi, notifikasi, chat, telepon.
3. Catat hasil tes di `PROGRES.md` bagian Log kerja.
4. Setelah lulus dan Oka setuju, baru rencanakan merge ke `main` dan deploy ke website asli.

## Catatan untuk Claude berikutnya

- Akun Claude kedua ini hanya bisa membaca repo. Tidak punya izin push dari sesi kerja dan tidak punya akses hPanel. File ini dibuat lewat GitHub web di browser akun `okaadabi-lab`.
- Konteks lengkap proyek (aturan bisnis, keputusan Oka, riwayat fitur web) tersimpan di Project Claude tim Kautsar, file `TemanCerita-konteks-tim.md`.
- Kalau ada yang bertentangan antara file ini dan `PROGRES.md`, ikuti yang tanggalnya lebih baru, lalu cek ulang di GitHub.
