#!/bin/bash
# Pasang commit 6bf3c4e2a00c ke WEBSITE ASLI (izin Oka 15 Des 2026). Dibuat Claude.
set -u
WEB="$HOME/domains/temanceritaa.com/public_html"
cd "$WEB" || { echo "folder web tidak ada"; exit 1; }
SHA=6bf3c4e2a00c
BEDA=0
[ "$(sha1sum 'admin/contoh-suara.php' 2>/dev/null | cut -d' ' -f1)" = "18523c3c58a6d6d62cfb405e008da00ada679dde" ] || { echo "BEDA dari main lama: admin/contoh-suara.php"; BEDA=1; }
[ "$(sha1sum 'admin/pengaturan-aplikasi.php' 2>/dev/null | cut -d' ' -f1)" = "99167bb1a2e8fcfb05b9f7171fc3008ea7ba8d63" ] || { echo "BEDA dari main lama: admin/pengaturan-aplikasi.php"; BEDA=1; }
[ "$(sha1sum 'admin/pengaturan-google.php' 2>/dev/null | cut -d' ' -f1)" = "7a8a07562358138ceade2cf1b15198ddedcd57a4" ] || { echo "BEDA dari main lama: admin/pengaturan-google.php"; BEDA=1; }
[ "$(sha1sum 'api/index.php' 2>/dev/null | cut -d' ' -f1)" = "e365e5a12497f8e0852382dd8d17194cbae05398" ] || { echo "BEDA dari main lama: api/index.php"; BEDA=1; }
[ "$(sha1sum 'api/inti.php' 2>/dev/null | cut -d' ' -f1)" = "664ebc3505e2bb6688e8e1efc771535c47b3d7b6" ] || { echo "BEDA dari main lama: api/inti.php"; BEDA=1; }
[ "$(sha1sum 'api/rute-aplikasi.php' 2>/dev/null | cut -d' ' -f1)" = "218e74ec9e595677e590a602f572c543aca36acc" ] || { echo "BEDA dari main lama: api/rute-aplikasi.php"; BEDA=1; }
[ "$(sha1sum 'api/rute-auth.php' 2>/dev/null | cut -d' ' -f1)" = "c0f975bb79cc5314e1990d3eccef2a839e539560" ] || { echo "BEDA dari main lama: api/rute-auth.php"; BEDA=1; }
[ "$(sha1sum 'api/rute-customer.php' 2>/dev/null | cut -d' ' -f1)" = "8af4bb17aa891e46977a983a12cbf2396e921356" ] || { echo "BEDA dari main lama: api/rute-customer.php"; BEDA=1; }
[ "$(sha1sum 'api/rute-sesi.php' 2>/dev/null | cut -d' ' -f1)" = "2ea4bea6add1dcdc5addd87b679c6c35a1771d02" ] || { echo "BEDA dari main lama: api/rute-sesi.php"; BEDA=1; }
[ "$(sha1sum 'api/rute-talent-akun.php' 2>/dev/null | cut -d' ' -f1)" = "f68149083b9d1171af7bf966e3d31ca2a4856520" ] || { echo "BEDA dari main lama: api/rute-talent-akun.php"; BEDA=1; }
[ "$(sha1sum 'dashboard-customer.php' 2>/dev/null | cut -d' ' -f1)" = "5bb35d15ca176092ea944146c6a710717ce35b19" ] || { echo "BEDA dari main lama: dashboard-customer.php"; BEDA=1; }
[ "$(sha1sum 'dashboard-talent.php' 2>/dev/null | cut -d' ' -f1)" = "746069d7ddf9efe44ae058159836d7b1fc054eec" ] || { echo "BEDA dari main lama: dashboard-talent.php"; BEDA=1; }
[ "$(sha1sum 'includes/admin-nav.php' 2>/dev/null | cut -d' ' -f1)" = "648cb789741082c016af891527de191336a7440a" ] || { echo "BEDA dari main lama: includes/admin-nav.php"; BEDA=1; }
[ "$(sha1sum 'includes/contoh-suara.php' 2>/dev/null | cut -d' ' -f1)" = "0deb39455a5e6af62cb0d0070c81e6658e7a47f0" ] || { echo "BEDA dari main lama: includes/contoh-suara.php"; BEDA=1; }
[ "$(sha1sum 'includes/footer.php' 2>/dev/null | cut -d' ' -f1)" = "65f15f2b35b71dda582aceec6e6aae63b6c249c7" ] || { echo "BEDA dari main lama: includes/footer.php"; BEDA=1; }
[ "$(sha1sum 'includes/sesi.php' 2>/dev/null | cut -d' ' -f1)" = "282d8c4fbf6c29fc77d915f9d34f0c5f502d10bd" ] || { echo "BEDA dari main lama: includes/sesi.php"; BEDA=1; }
[ "$(sha1sum 'includes/tombol-google.php' 2>/dev/null | cut -d' ' -f1)" = "88434e1f9d80e51a0ca1b2969f773f756594f875" ] || { echo "BEDA dari main lama: includes/tombol-google.php"; BEDA=1; }
[ "$(sha1sum 'kebijakan-privasi.php' 2>/dev/null | cut -d' ' -f1)" = "acabc53f3bf5ffad7f74a7508de6b9162ef61873" ] || { echo "BEDA dari main lama: kebijakan-privasi.php"; BEDA=1; }
[ "$(sha1sum 'register-customer.php' 2>/dev/null | cut -d' ' -f1)" = "75a401ad70f3ac55a0713e3c6e9aed5d6435f9c7" ] || { echo "BEDA dari main lama: register-customer.php"; BEDA=1; }
[ "$(sha1sum 'talent.php' 2>/dev/null | cut -d' ' -f1)" = "29b490622927883dbdf56b9cc67c888d2dc67cf2" ] || { echo "BEDA dari main lama: talent.php"; BEDA=1; }
[ -e 'admin/galat-aplikasi.php' ] && { echo "SUDAH ADA: admin/galat-aplikasi.php"; BEDA=1; }
[ -e 'admin/galeri-talent.php' ] && { echo "SUDAH ADA: admin/galeri-talent.php"; BEDA=1; }
[ -e 'admin/pengaturan-facebook.php' ] && { echo "SUDAH ADA: admin/pengaturan-facebook.php"; BEDA=1; }
[ -e 'includes/aplikasi-versi.php' ] && { echo "SUDAH ADA: includes/aplikasi-versi.php"; BEDA=1; }
[ -e 'includes/galeri.php' ] && { echo "SUDAH ADA: includes/galeri.php"; BEDA=1; }
[ -e 'includes/kontributor.php' ] && { echo "SUDAH ADA: includes/kontributor.php"; BEDA=1; }
[ -e 'includes/masuk-sosial.php' ] && { echo "SUDAH ADA: includes/masuk-sosial.php"; BEDA=1; }
[ -e 'includes/tidak-cocok.php' ] && { echo "SUDAH ADA: includes/tidak-cocok.php"; BEDA=1; }
[ -e 'syarat-ketentuan.php' ] && { echo "SUDAH ADA: syarat-ketentuan.php"; BEDA=1; }
[ -e 'tests/uji-fitur-15des.php' ] && { echo "SUDAH ADA: tests/uji-fitur-15des.php"; BEDA=1; }
[ -e 'tests/uji-masuk-sosial.php' ] && { echo "SUDAH ADA: tests/uji-masuk-sosial.php"; BEDA=1; }
[ "$BEDA" = 0 ] || { echo "Berhenti: isi website asli tidak sama dengan main lama. Tidak ada yang diubah."; exit 2; }
CAD="$HOME/cadangan-asli-15des-$(date +%H%M%S).tgz"
tar czf "$CAD" 'admin/contoh-suara.php' 'admin/pengaturan-aplikasi.php' 'admin/pengaturan-google.php' 'api/index.php' 'api/inti.php' 'api/rute-aplikasi.php' 'api/rute-auth.php' 'api/rute-customer.php' 'api/rute-sesi.php' 'api/rute-talent-akun.php' 'dashboard-customer.php' 'dashboard-talent.php' 'includes/admin-nav.php' 'includes/contoh-suara.php' 'includes/footer.php' 'includes/sesi.php' 'includes/tombol-google.php' 'kebijakan-privasi.php' 'register-customer.php' 'talent.php' && echo "Cadangan: $CAD" || exit 3
TMP=$(mktemp -d); mkdir -p "$TMP/b"
GAGAL=0
# Unduh dan cek semua dulu, baru salin sekaligus supaya situs tidak setengah jadi.
mkdir -p "$TMP/b/$(dirname 'admin/contoh-suara.php')" && curl -fsSL "https://raw.githubusercontent.com/okaadabi-lab/temancerita/$SHA/situs/admin/contoh-suara.php" -o "$TMP/b/admin/contoh-suara.php" && php -l "$TMP/b/admin/contoh-suara.php" >/dev/null || { echo "GAGAL unduh/cek admin/contoh-suara.php"; GAGAL=1; }
mkdir -p "$TMP/b/$(dirname 'admin/galat-aplikasi.php')" && curl -fsSL "https://raw.githubusercontent.com/okaadabi-lab/temancerita/$SHA/situs/admin/galat-aplikasi.php" -o "$TMP/b/admin/galat-aplikasi.php" && php -l "$TMP/b/admin/galat-aplikasi.php" >/dev/null || { echo "GAGAL unduh/cek admin/galat-aplikasi.php"; GAGAL=1; }
mkdir -p "$TMP/b/$(dirname 'admin/galeri-talent.php')" && curl -fsSL "https://raw.githubusercontent.com/okaadabi-lab/temancerita/$SHA/situs/admin/galeri-talent.php" -o "$TMP/b/admin/galeri-talent.php" && php -l "$TMP/b/admin/galeri-talent.php" >/dev/null || { echo "GAGAL unduh/cek admin/galeri-talent.php"; GAGAL=1; }
mkdir -p "$TMP/b/$(dirname 'admin/pengaturan-aplikasi.php')" && curl -fsSL "https://raw.githubusercontent.com/okaadabi-lab/temancerita/$SHA/situs/admin/pengaturan-aplikasi.php" -o "$TMP/b/admin/pengaturan-aplikasi.php" && php -l "$TMP/b/admin/pengaturan-aplikasi.php" >/dev/null || { echo "GAGAL unduh/cek admin/pengaturan-aplikasi.php"; GAGAL=1; }
mkdir -p "$TMP/b/$(dirname 'admin/pengaturan-facebook.php')" && curl -fsSL "https://raw.githubusercontent.com/okaadabi-lab/temancerita/$SHA/situs/admin/pengaturan-facebook.php" -o "$TMP/b/admin/pengaturan-facebook.php" && php -l "$TMP/b/admin/pengaturan-facebook.php" >/dev/null || { echo "GAGAL unduh/cek admin/pengaturan-facebook.php"; GAGAL=1; }
mkdir -p "$TMP/b/$(dirname 'admin/pengaturan-google.php')" && curl -fsSL "https://raw.githubusercontent.com/okaadabi-lab/temancerita/$SHA/situs/admin/pengaturan-google.php" -o "$TMP/b/admin/pengaturan-google.php" && php -l "$TMP/b/admin/pengaturan-google.php" >/dev/null || { echo "GAGAL unduh/cek admin/pengaturan-google.php"; GAGAL=1; }
mkdir -p "$TMP/b/$(dirname 'api/index.php')" && curl -fsSL "https://raw.githubusercontent.com/okaadabi-lab/temancerita/$SHA/situs/api/index.php" -o "$TMP/b/api/index.php" && php -l "$TMP/b/api/index.php" >/dev/null || { echo "GAGAL unduh/cek api/index.php"; GAGAL=1; }
mkdir -p "$TMP/b/$(dirname 'api/inti.php')" && curl -fsSL "https://raw.githubusercontent.com/okaadabi-lab/temancerita/$SHA/situs/api/inti.php" -o "$TMP/b/api/inti.php" && php -l "$TMP/b/api/inti.php" >/dev/null || { echo "GAGAL unduh/cek api/inti.php"; GAGAL=1; }
mkdir -p "$TMP/b/$(dirname 'api/rute-aplikasi.php')" && curl -fsSL "https://raw.githubusercontent.com/okaadabi-lab/temancerita/$SHA/situs/api/rute-aplikasi.php" -o "$TMP/b/api/rute-aplikasi.php" && php -l "$TMP/b/api/rute-aplikasi.php" >/dev/null || { echo "GAGAL unduh/cek api/rute-aplikasi.php"; GAGAL=1; }
mkdir -p "$TMP/b/$(dirname 'api/rute-auth.php')" && curl -fsSL "https://raw.githubusercontent.com/okaadabi-lab/temancerita/$SHA/situs/api/rute-auth.php" -o "$TMP/b/api/rute-auth.php" && php -l "$TMP/b/api/rute-auth.php" >/dev/null || { echo "GAGAL unduh/cek api/rute-auth.php"; GAGAL=1; }
mkdir -p "$TMP/b/$(dirname 'api/rute-customer.php')" && curl -fsSL "https://raw.githubusercontent.com/okaadabi-lab/temancerita/$SHA/situs/api/rute-customer.php" -o "$TMP/b/api/rute-customer.php" && php -l "$TMP/b/api/rute-customer.php" >/dev/null || { echo "GAGAL unduh/cek api/rute-customer.php"; GAGAL=1; }
mkdir -p "$TMP/b/$(dirname 'api/rute-sesi.php')" && curl -fsSL "https://raw.githubusercontent.com/okaadabi-lab/temancerita/$SHA/situs/api/rute-sesi.php" -o "$TMP/b/api/rute-sesi.php" && php -l "$TMP/b/api/rute-sesi.php" >/dev/null || { echo "GAGAL unduh/cek api/rute-sesi.php"; GAGAL=1; }
mkdir -p "$TMP/b/$(dirname 'api/rute-talent-akun.php')" && curl -fsSL "https://raw.githubusercontent.com/okaadabi-lab/temancerita/$SHA/situs/api/rute-talent-akun.php" -o "$TMP/b/api/rute-talent-akun.php" && php -l "$TMP/b/api/rute-talent-akun.php" >/dev/null || { echo "GAGAL unduh/cek api/rute-talent-akun.php"; GAGAL=1; }
mkdir -p "$TMP/b/$(dirname 'dashboard-customer.php')" && curl -fsSL "https://raw.githubusercontent.com/okaadabi-lab/temancerita/$SHA/situs/dashboard-customer.php" -o "$TMP/b/dashboard-customer.php" && php -l "$TMP/b/dashboard-customer.php" >/dev/null || { echo "GAGAL unduh/cek dashboard-customer.php"; GAGAL=1; }
mkdir -p "$TMP/b/$(dirname 'dashboard-talent.php')" && curl -fsSL "https://raw.githubusercontent.com/okaadabi-lab/temancerita/$SHA/situs/dashboard-talent.php" -o "$TMP/b/dashboard-talent.php" && php -l "$TMP/b/dashboard-talent.php" >/dev/null || { echo "GAGAL unduh/cek dashboard-talent.php"; GAGAL=1; }
mkdir -p "$TMP/b/$(dirname 'includes/admin-nav.php')" && curl -fsSL "https://raw.githubusercontent.com/okaadabi-lab/temancerita/$SHA/situs/includes/admin-nav.php" -o "$TMP/b/includes/admin-nav.php" && php -l "$TMP/b/includes/admin-nav.php" >/dev/null || { echo "GAGAL unduh/cek includes/admin-nav.php"; GAGAL=1; }
mkdir -p "$TMP/b/$(dirname 'includes/aplikasi-versi.php')" && curl -fsSL "https://raw.githubusercontent.com/okaadabi-lab/temancerita/$SHA/situs/includes/aplikasi-versi.php" -o "$TMP/b/includes/aplikasi-versi.php" && php -l "$TMP/b/includes/aplikasi-versi.php" >/dev/null || { echo "GAGAL unduh/cek includes/aplikasi-versi.php"; GAGAL=1; }
mkdir -p "$TMP/b/$(dirname 'includes/contoh-suara.php')" && curl -fsSL "https://raw.githubusercontent.com/okaadabi-lab/temancerita/$SHA/situs/includes/contoh-suara.php" -o "$TMP/b/includes/contoh-suara.php" && php -l "$TMP/b/includes/contoh-suara.php" >/dev/null || { echo "GAGAL unduh/cek includes/contoh-suara.php"; GAGAL=1; }
mkdir -p "$TMP/b/$(dirname 'includes/footer.php')" && curl -fsSL "https://raw.githubusercontent.com/okaadabi-lab/temancerita/$SHA/situs/includes/footer.php" -o "$TMP/b/includes/footer.php" && php -l "$TMP/b/includes/footer.php" >/dev/null || { echo "GAGAL unduh/cek includes/footer.php"; GAGAL=1; }
mkdir -p "$TMP/b/$(dirname 'includes/galeri.php')" && curl -fsSL "https://raw.githubusercontent.com/okaadabi-lab/temancerita/$SHA/situs/includes/galeri.php" -o "$TMP/b/includes/galeri.php" && php -l "$TMP/b/includes/galeri.php" >/dev/null || { echo "GAGAL unduh/cek includes/galeri.php"; GAGAL=1; }
mkdir -p "$TMP/b/$(dirname 'includes/kontributor.php')" && curl -fsSL "https://raw.githubusercontent.com/okaadabi-lab/temancerita/$SHA/situs/includes/kontributor.php" -o "$TMP/b/includes/kontributor.php" && php -l "$TMP/b/includes/kontributor.php" >/dev/null || { echo "GAGAL unduh/cek includes/kontributor.php"; GAGAL=1; }
mkdir -p "$TMP/b/$(dirname 'includes/masuk-sosial.php')" && curl -fsSL "https://raw.githubusercontent.com/okaadabi-lab/temancerita/$SHA/situs/includes/masuk-sosial.php" -o "$TMP/b/includes/masuk-sosial.php" && php -l "$TMP/b/includes/masuk-sosial.php" >/dev/null || { echo "GAGAL unduh/cek includes/masuk-sosial.php"; GAGAL=1; }
mkdir -p "$TMP/b/$(dirname 'includes/sesi.php')" && curl -fsSL "https://raw.githubusercontent.com/okaadabi-lab/temancerita/$SHA/situs/includes/sesi.php" -o "$TMP/b/includes/sesi.php" && php -l "$TMP/b/includes/sesi.php" >/dev/null || { echo "GAGAL unduh/cek includes/sesi.php"; GAGAL=1; }
mkdir -p "$TMP/b/$(dirname 'includes/tidak-cocok.php')" && curl -fsSL "https://raw.githubusercontent.com/okaadabi-lab/temancerita/$SHA/situs/includes/tidak-cocok.php" -o "$TMP/b/includes/tidak-cocok.php" && php -l "$TMP/b/includes/tidak-cocok.php" >/dev/null || { echo "GAGAL unduh/cek includes/tidak-cocok.php"; GAGAL=1; }
mkdir -p "$TMP/b/$(dirname 'includes/tombol-google.php')" && curl -fsSL "https://raw.githubusercontent.com/okaadabi-lab/temancerita/$SHA/situs/includes/tombol-google.php" -o "$TMP/b/includes/tombol-google.php" && php -l "$TMP/b/includes/tombol-google.php" >/dev/null || { echo "GAGAL unduh/cek includes/tombol-google.php"; GAGAL=1; }
mkdir -p "$TMP/b/$(dirname 'kebijakan-privasi.php')" && curl -fsSL "https://raw.githubusercontent.com/okaadabi-lab/temancerita/$SHA/situs/kebijakan-privasi.php" -o "$TMP/b/kebijakan-privasi.php" && php -l "$TMP/b/kebijakan-privasi.php" >/dev/null || { echo "GAGAL unduh/cek kebijakan-privasi.php"; GAGAL=1; }
mkdir -p "$TMP/b/$(dirname 'register-customer.php')" && curl -fsSL "https://raw.githubusercontent.com/okaadabi-lab/temancerita/$SHA/situs/register-customer.php" -o "$TMP/b/register-customer.php" && php -l "$TMP/b/register-customer.php" >/dev/null || { echo "GAGAL unduh/cek register-customer.php"; GAGAL=1; }
mkdir -p "$TMP/b/$(dirname 'syarat-ketentuan.php')" && curl -fsSL "https://raw.githubusercontent.com/okaadabi-lab/temancerita/$SHA/situs/syarat-ketentuan.php" -o "$TMP/b/syarat-ketentuan.php" && php -l "$TMP/b/syarat-ketentuan.php" >/dev/null || { echo "GAGAL unduh/cek syarat-ketentuan.php"; GAGAL=1; }
mkdir -p "$TMP/b/$(dirname 'talent.php')" && curl -fsSL "https://raw.githubusercontent.com/okaadabi-lab/temancerita/$SHA/situs/talent.php" -o "$TMP/b/talent.php" && php -l "$TMP/b/talent.php" >/dev/null || { echo "GAGAL unduh/cek talent.php"; GAGAL=1; }
mkdir -p "$TMP/b/$(dirname 'tests/uji-fitur-15des.php')" && curl -fsSL "https://raw.githubusercontent.com/okaadabi-lab/temancerita/$SHA/situs/tests/uji-fitur-15des.php" -o "$TMP/b/tests/uji-fitur-15des.php" && php -l "$TMP/b/tests/uji-fitur-15des.php" >/dev/null || { echo "GAGAL unduh/cek tests/uji-fitur-15des.php"; GAGAL=1; }
mkdir -p "$TMP/b/$(dirname 'tests/uji-masuk-sosial.php')" && curl -fsSL "https://raw.githubusercontent.com/okaadabi-lab/temancerita/$SHA/situs/tests/uji-masuk-sosial.php" -o "$TMP/b/tests/uji-masuk-sosial.php" && php -l "$TMP/b/tests/uji-masuk-sosial.php" >/dev/null || { echo "GAGAL unduh/cek tests/uji-masuk-sosial.php"; GAGAL=1; }
[ "$GAGAL" = 0 ] || { echo "Berhenti sebelum menyalin. Website tidak berubah."; rm -rf "$TMP"; exit 4; }
( cd "$TMP/b" && find . -type f ) | while read -r f; do mkdir -p "$(dirname "$f")"; cp "$TMP/b/$f" "$f" && echo "ok $f"; done
rm -rf "$TMP"
echo "SELESAI. Kalau perlu kembali: tar xzf $CAD -C $WEB (file baru dihapus manual)"
