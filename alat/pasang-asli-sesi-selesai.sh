#!/bin/bash
# Pasang 7c1c2b22e4c3 ke website asli. Dibuat otomatis oleh alat/buat-skrip-pasang.sh
set -u
WEB="$HOME/domains/temanceritaa.com/public_html"
cd "$WEB" || exit 1
SHA=7c1c2b22e4c3
BEDA=0
[ "$(sha1sum 'includes/bahasa/en.php' 2>/dev/null | cut -d' ' -f1)" = "a9d3a5393947d826e944d615fbc92c5dcec18d29" ] || { echo "BEDA: includes/bahasa/en.php"; BEDA=1; }
[ "$(sha1sum 'includes/orders.php' 2>/dev/null | cut -d' ' -f1)" = "b28a95afbd676bc96a476cc01cc8033cbcdeff87" ] || { echo "BEDA: includes/orders.php"; BEDA=1; }
[ "$(sha1sum 'index.php' 2>/dev/null | cut -d' ' -f1)" = "69d41bed3677fe975ea9f695716bf5f2c10bf158" ] || { echo "BEDA: index.php"; BEDA=1; }
[ "$(sha1sum 'rental-offline.php' 2>/dev/null | cut -d' ' -f1)" = "6daa90969f24dd1c0227449e589bd13d4faede79" ] || { echo "BEDA: rental-offline.php"; BEDA=1; }
[ "$(sha1sum 'talent.php' 2>/dev/null | cut -d' ' -f1)" = "24a73c7b84cd341711438ef904f49de3be71833f" ] || { echo "BEDA: talent.php"; BEDA=1; }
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
