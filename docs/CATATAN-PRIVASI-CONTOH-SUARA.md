# Contoh suara talent: catatan untuk Kebijakan Privasi dan Data safety

Dibuat 11 Des 2026 bersama fitur contoh suara (branch `uji-contoh-suara`). Belum
dimasukkan ke kebijakan privasi di website. Perlu persetujuan pemilik sebelum
fitur ini dirilis ke website asli dan Play Store.

## Data yang dikumpulkan

| Data | Dari siapa | Tujuan | Disimpan di | Lama simpan |
|---|---|---|---|---|
| Rekaman suara perkenalan 15-30 detik (AAC/M4A) | Talent, opsional | Ditampilkan di profil supaya customer bisa mendengar suara talent sebelum memesan | Server TemanCerita, folder di luar folder web (`contoh-suara`, situs uji: `contoh-suara-uji`) | Sampai talent menariknya, rekaman ditolak, atau diganti versi baru yang disetujui; berkas lama dihapus saat itu juga |
| Status peninjauan, alasan penolakan, nama admin peninjau, waktu | Sistem / admin | Moderasi dan jejak keputusan | Tabel `contoh_suara` | Selama akun talent ada |

Customer TIDAK merekam apa pun. Halaman profil customer tidak meminta izin
mikrofon dan tidak memutar otomatis.

## Akses

- Rekaman baru PRIVAT: hanya talent pemiliknya dan admin yang bisa memutarnya.
- Setelah disetujui admin: bisa diputar siapa saja yang membuka profil talent
  (sama seperti foto profil), selama profil itu tampil (disetujui, aktif,
  tidak diarsip). Profil dinonaktifkan atau diarsip = berhenti disajikan.
- Customer yang diblokir talent tidak bisa memutarnya.
- Terpisah dari pesan suara di sesi chat (tabel, folder, dan alamat API
  berbeda). Pesan suara sesi tetap hanya untuk dua pihak order itu.

## Yang perlu ditambahkan ke Kebijakan Privasi (kebijakan-privasi.php)

1. Bagian "Data yang kami kumpulkan dari talent": rekaman suara perkenalan
   yang talent unggah secara sukarela untuk ditampilkan di profil publik.
2. Penjelasan bahwa rekaman ditinjau admin sebelum tampil, dan alasan
   penolakan (kontak pribadi, media sosial, ajakan transaksi di luar
   platform, isi tidak pantas, bukan suara sendiri).
3. Hak talent untuk menghapus rekaman kapan saja dari aplikasi (Profil →
   Contoh suara → Hapus), dan bahwa berkas dihapus dari server saat itu.
4. Rekaman tidak dijual, tidak dipakai melatih model AI, dan tidak dibagikan
   ke pihak ketiga selain penyedia hosting.

## Deklarasi Data safety (Google Play Console)

Kategori **Audio → Voice or sound recordings**:

- Collected: **Yes** (hanya dari akun talent, opsional)
- Shared: **No** (ditampilkan di dalam aplikasi sendiri, bukan dibagikan ke
  pihak ketiga)
- Processed ephemerally: **No** (disimpan sampai dihapus)
- Required or optional: **Optional**
- Purposes: **App functionality** (profil talent)
- Users can request deletion: **Yes** (hapus langsung dari aplikasi)
- Encrypted in transit: **Yes** (HTTPS)

Izin `RECORD_AUDIO` sudah dideklarasikan sebelumnya untuk telepon dan pesan
suara; tidak ada izin baru.
