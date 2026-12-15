#!/bin/bash
# Pasang 1f3d7b2615e4 ke website asli. Dibuat otomatis oleh alat/buat-skrip-pasang.sh
set -u
WEB="$HOME/domains/temanceritaa.com/public_html"
cd "$WEB" || exit 1
SHA=1f3d7b2615e4
BEDA=0
[ "$(sha1sum 'api/rute-aplikasi.php' 2>/dev/null | cut -d' ' -f1)" = "c3b7d8f55f134bbc4fbf454393e8c2ac4e920bf5" ] || { echo "BEDA: api/rute-aplikasi.php"; BEDA=1; }
[ "$(sha1sum 'includes/toko.php' 2>/dev/null | cut -d' ' -f1)" = "08d8208f05417be7f9908340d79cf5ad123a45f3" ] || { echo "BEDA: includes/toko.php"; BEDA=1; }
[ "$(sha1sum 'tests/uji-masuk-sosial.php' 2>/dev/null | cut -d' ' -f1)" = "81c8b5b6758e068e687a1e51f093cb2c6d703457" ] || { echo "BEDA: tests/uji-masuk-sosial.php"; BEDA=1; }
[ "$BEDA" = 0 ] || { echo "Berhenti: isi server beda dari commit lama. Tidak ada yang diubah."; exit 2; }
CAD="$HOME/cadangan-asli-$(date +%Y%m%d-%H%M%S).tgz"
tar czf "$CAD" 'api/rute-aplikasi.php' 'includes/toko.php' 'tests/uji-masuk-sosial.php'  && echo "Cadangan: $CAD" || exit 3
TMP=$(mktemp -d); mkdir -p "$TMP/b"; GAGAL=0
mkdir -p "$TMP/b/$(dirname 'api/rute-aplikasi.php')" && curl -fsSL "https://raw.githubusercontent.com/okaadabi-lab/temancerita/$SHA/situs/api/rute-aplikasi.php" -o "$TMP/b/api/rute-aplikasi.php" && { case 'api/rute-aplikasi.php' in *.php) php -l "$TMP/b/api/rute-aplikasi.php" >/dev/null;; *) true;; esac; } || { echo "GAGAL api/rute-aplikasi.php"; GAGAL=1; }
mkdir -p "$TMP/b/$(dirname 'includes/toko.php')" && curl -fsSL "https://raw.githubusercontent.com/okaadabi-lab/temancerita/$SHA/situs/includes/toko.php" -o "$TMP/b/includes/toko.php" && { case 'includes/toko.php' in *.php) php -l "$TMP/b/includes/toko.php" >/dev/null;; *) true;; esac; } || { echo "GAGAL includes/toko.php"; GAGAL=1; }
mkdir -p "$TMP/b/$(dirname 'tests/uji-masuk-sosial.php')" && curl -fsSL "https://raw.githubusercontent.com/okaadabi-lab/temancerita/$SHA/situs/tests/uji-masuk-sosial.php" -o "$TMP/b/tests/uji-masuk-sosial.php" && { case 'tests/uji-masuk-sosial.php' in *.php) php -l "$TMP/b/tests/uji-masuk-sosial.php" >/dev/null;; *) true;; esac; } || { echo "GAGAL tests/uji-masuk-sosial.php"; GAGAL=1; }
[ "$GAGAL" = 0 ] || { echo "Berhenti sebelum menyalin."; rm -rf "$TMP"; exit 4; }
( cd "$TMP/b" && find . -type f ) | while read -r f; do mkdir -p "$(dirname "$f")"; cp "$TMP/b/$f" "$f" && echo "ok $f"; done
rm -rf "$TMP"; echo "SELESAI"
