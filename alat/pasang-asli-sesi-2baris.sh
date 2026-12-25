#!/bin/bash
# Pasang 53afe34e6173 ke website asli. Dibuat otomatis oleh alat/buat-skrip-pasang.sh
set -u
WEB="$HOME/domains/temanceritaa.com/public_html"
cd "$WEB" || exit 1
SHA=53afe34e6173
BEDA=0
[ "$(sha1sum 'includes/bahasa/en.php' 2>/dev/null | cut -d' ' -f1)" = "3af7cd6029b703fa4de7ae80926093d76883b92c" ] || { echo "BEDA: includes/bahasa/en.php"; BEDA=1; }
[ "$(sha1sum 'includes/orders.php' 2>/dev/null | cut -d' ' -f1)" = "f96233b17477381b505b7d1fa825f7e5c89d0686" ] || { echo "BEDA: includes/orders.php"; BEDA=1; }
[ "$(sha1sum 'index.php' 2>/dev/null | cut -d' ' -f1)" = "08776b56b9af77e0f46e4a386abbcee2bff1c675" ] || { echo "BEDA: index.php"; BEDA=1; }
[ "$(sha1sum 'rental-offline.php' 2>/dev/null | cut -d' ' -f1)" = "4e6be5cfeda54ceae76f7241e2d3f52a5ed0eedd" ] || { echo "BEDA: rental-offline.php"; BEDA=1; }
[ "$(sha1sum 'talent.php' 2>/dev/null | cut -d' ' -f1)" = "7796f40aeb3bd5c4cfb1fbec1e61dd5298d1d75a" ] || { echo "BEDA: talent.php"; BEDA=1; }
[ "$BEDA" = 0 ] || { echo "Berhenti: isi server beda dari commit lama. Tidak ada yang diubah."; exit 2; }
CAD="$HOME/cadangan-asli-$(date +%Y%m%d-%H%M%S).tgz"
tar czf "$CAD" 'includes/bahasa/en.php' 'includes/orders.php' 'index.php' 'rental-offline.php' 'talent.php'  && echo "Cadangan: $CAD" || exit 3
TMP=$(mktemp -d); mkdir -p "$TMP/b"; GAGAL=0
mkdir -p "$TMP/b/$(dirname 'includes/bahasa/en.php')" && curl -fsSL "https://raw.githubusercontent.com/okaadabi-lab/temancerita/$SHA/situs/includes/bahasa/en.php" -o "$TMP/b/includes/bahasa/en.php" && { case 'includes/bahasa/en.php' in *.php) php -l "$TMP/b/includes/bahasa/en.php" >/dev/null;; *) true;; esac; } || { echo "GAGAL includes/bahasa/en.php"; GAGAL=1; }
mkdir -p "$TMP/b/$(dirname 'includes/orders.php')" && curl -fsSL "https://raw.githubusercontent.com/okaadabi-lab/temancerita/$SHA/situs/includes/orders.php" -o "$TMP/b/includes/orders.php" && { case 'includes/orders.php' in *.php) php -l "$TMP/b/includes/orders.php" >/dev/null;; *) true;; esac; } || { echo "GAGAL includes/orders.php"; GAGAL=1; }
mkdir -p "$TMP/b/$(dirname 'index.php')" && curl -fsSL "https://raw.githubusercontent.com/okaadabi-lab/temancerita/$SHA/situs/index.php" -o "$TMP/b/index.php" && { case 'index.php' in *.php) php -l "$TMP/b/index.php" >/dev/null;; *) true;; esac; } || { echo "GAGAL index.php"; GAGAL=1; }
mkdir -p "$TMP/b/$(dirname 'rental-offline.php')" && curl -fsSL "https://raw.githubusercontent.com/okaadabi-lab/temancerita/$SHA/situs/rental-offline.php" -o "$TMP/b/rental-offline.php" && { case 'rental-offline.php' in *.php) php -l "$TMP/b/rental-offline.php" >/dev/null;; *) true;; esac; } || { echo "GAGAL rental-offline.php"; GAGAL=1; }
mkdir -p "$TMP/b/$(dirname 'talent.php')" && curl -fsSL "https://raw.githubusercontent.com/okaadabi-lab/temancerita/$SHA/situs/talent.php" -o "$TMP/b/talent.php" && { case 'talent.php' in *.php) php -l "$TMP/b/talent.php" >/dev/null;; *) true;; esac; } || { echo "GAGAL talent.php"; GAGAL=1; }
[ "$GAGAL" = 0 ] || { echo "Berhenti sebelum menyalin."; rm -rf "$TMP"; exit 4; }
( cd "$TMP/b" && find . -type f ) | while read -r f; do mkdir -p "$(dirname "$f")"; cp "$TMP/b/$f" "$f" && echo "ok $f"; done
rm -rf "$TMP"; echo "SELESAI"
