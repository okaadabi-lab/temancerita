# TemanCerita

Kode lengkap [temanceritaa.com](https://temanceritaa.com) dan aplikasi Android TemanCerita.

| Folder | Isi |
|---|---|
| `situs/` | Website + API + panel admin. PHP 8 + MySQL, berjalan di Hostinger (`public_html`). |
| `aplikasi/` | Aplikasi Android native (Flutter), package `com.temanceritaa.app`. |

## situs/

- `api/` — API JSON untuk aplikasi (`/api/...`). Router di `api/index.php`.
  - `rute-sesi.php` — chat, pesan suara, telepon/video call di aplikasi.
  - `rute-aplikasi.php` — order, QRIS, saldo/dompet, status, Ruang Ceri.
- `includes/` — logika inti (order, pembayaran, sesi, push, Telegram, email).
  - `sesi.php` — jam sesi, tutup otomatis, peringatan talent lambat membalas, panggilan Agora.
  - `push.php` — notifikasi HP (Firebase Cloud Messaging + Expo lama).
- `admin/` — panel admin. Kunci Agora & Firebase diisi di **Pengaturan → Aplikasi HP**.
- `cron/kirim-antrean.php` — cron: antrean email, pengingat, dan pemeriksaan sesi.

**Tidak ada di repo (sengaja):** `includes/config.php` dan `includes/db.php` (kredensial database),
serta semua kunci (Agora, Firebase, Telegram, Brevo) yang tersimpan di tabel `app_settings`.
Berkas-berkas itu hanya ada di server.

## aplikasi/

```bash
cd aplikasi
flutter pub get
flutter build apk --release --split-per-abi   # APK untuk tes
flutter build appbundle --release             # AAB untuk Play Store
```

Tanda tangan rilis butuh `aplikasi/android/key.properties` (tidak ada di repo):

```
storeFile=/jalur/ke/temancerita-upload.jks
storePassword=...
keyAlias=temancerita
keyPassword=...
```

Tanpa berkas itu, build tetap jalan memakai kunci debug (tidak bisa diunggah ke Play Store).

## Build otomatis (GitHub Actions)

Setiap push ke `main` yang mengubah `aplikasi/` otomatis membangun APK tes dan AAB.
Bisa juga dijalankan manual: tab **Actions → Build aplikasi Android → Run workflow**.
Hasilnya diunduh dari halaman run, bagian **Artifacts** (disimpan 30 hari).

Supaya hasilnya ditandatangani kunci resmi, isi 4 secret di
**Settings → Secrets and variables → Actions**:

| Secret | Isi |
|---|---|
| `TC_KEYSTORE_BASE64` | isi `temancerita-upload.jks` dalam base64 |
| `TC_STORE_PASSWORD` | `storePassword` dari keystore.properties |
| `TC_KEY_PASSWORD` | `keyPassword` dari keystore.properties |
| `TC_KEY_ALIAS` | `temancerita` |

Tanpa secret, build tetap jalan memakai kunci debug (hanya untuk coba-coba).

## Alur sesi singkat

1. Customer pesan → bayar (QRIS/saldo) → order `pending`.
2. Chat terbuka sejak dibayar; **jam sesi mulai saat talent membalas pertama kali atau mengangkat telepon**.
3. Waktu habis → chat & telepon ditutup otomatis, order `completed`, token Agora ikut kedaluwarsa.
4. Talent tidak membalas 3/5 menit (pacar virtual 15/30) → peringatan ke talent, lalu admin dikabari via Telegram.
