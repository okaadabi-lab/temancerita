#!/bin/bash
# Pasang 12055f1316ee ke website asli. Dibuat otomatis oleh alat/buat-skrip-pasang.sh
set -u
WEB="$HOME/domains/temanceritaa.com/public_html"
cd "$WEB" || exit 1
SHA=12055f1316ee
BEDA=0
[ "$(sha1sum '_chat.js' 2>/dev/null | cut -d' ' -f1)" = "4d4bd0987ae690e7b9190fa483e22febc897424e" ] || { echo "BEDA: _chat.js"; BEDA=1; }
[ "$(sha1sum 'includes/bahasa/en-halaman.php' 2>/dev/null | cut -d' ' -f1)" = "17131571346d63347356afbb2f19f030204618ad" ] || { echo "BEDA: includes/bahasa/en-halaman.php"; BEDA=1; }
[ "$(sha1sum 'includes/bahasa/en.php' 2>/dev/null | cut -d' ' -f1)" = "6e8cb7bad3f01c2778dde243bfe5271eafee9b65" ] || { echo "BEDA: includes/bahasa/en.php"; BEDA=1; }
[ "$(sha1sum 'includes/seo.php' 2>/dev/null | cut -d' ' -f1)" = "8aa03caf7702b388108c1b54a4c245c7cc5c2846" ] || { echo "BEDA: includes/seo.php"; BEDA=1; }
[ "$(sha1sum 'index.php' 2>/dev/null | cut -d' ' -f1)" = "e809275fa6ab17c5c6e1e5fcad4b5ff55d7a7ba9" ] || { echo "BEDA: index.php"; BEDA=1; }
[ "$(sha1sum 'jasa-sleep-call.php' 2>/dev/null | cut -d' ' -f1)" = "8597b4a8890d21f4017789e12f2a1363c52e7304" ] || { echo "BEDA: jasa-sleep-call.php"; BEDA=1; }
[ "$(sha1sum 'kebijakan-privasi.php' 2>/dev/null | cut -d' ' -f1)" = "d33abbfa5df7af42789af83ebe602b74afbee58f" ] || { echo "BEDA: kebijakan-privasi.php"; BEDA=1; }
[ "$(sha1sum 'talent.php' 2>/dev/null | cut -d' ' -f1)" = "4b52747373faff6bde397ac984a9648df8ffcb15" ] || { echo "BEDA: talent.php"; BEDA=1; }
[ "$BEDA" = 0 ] || { echo "Berhenti: isi server beda dari commit lama. Tidak ada yang diubah."; exit 2; }
CAD="$HOME/cadangan-asli-$(date +%Y%m%d-%H%M%S).tgz"
tar czf "$CAD" '_chat.js' 'includes/bahasa/en-halaman.php' 'includes/bahasa/en.php' 'includes/seo.php' 'index.php' 'jasa-sleep-call.php' 'kebijakan-privasi.php' 'talent.php'  && echo "Cadangan: $CAD" || exit 3
TMP=$(mktemp -d); mkdir -p "$TMP/b"; GAGAL=0
mkdir -p "$TMP/b/$(dirname '_chat.js')" && curl -fsSL "https://raw.githubusercontent.com/okaadabi-lab/temancerita/$SHA/situs/_chat.js" -o "$TMP/b/_chat.js" && { case '_chat.js' in *.php) php -l "$TMP/b/_chat.js" >/dev/null;; *) true;; esac; } || { echo "GAGAL _chat.js"; GAGAL=1; }
mkdir -p "$TMP/b/$(dirname 'includes/bahasa/en-halaman.php')" && curl -fsSL "https://raw.githubusercontent.com/okaadabi-lab/temancerita/$SHA/situs/includes/bahasa/en-halaman.php" -o "$TMP/b/includes/bahasa/en-halaman.php" && { case 'includes/bahasa/en-halaman.php' in *.php) php -l "$TMP/b/includes/bahasa/en-halaman.php" >/dev/null;; *) true;; esac; } || { echo "GAGAL includes/bahasa/en-halaman.php"; GAGAL=1; }
mkdir -p "$TMP/b/$(dirname 'includes/bahasa/en.php')" && curl -fsSL "https://raw.githubusercontent.com/okaadabi-lab/temancerita/$SHA/situs/includes/bahasa/en.php" -o "$TMP/b/includes/bahasa/en.php" && { case 'includes/bahasa/en.php' in *.php) php -l "$TMP/b/includes/bahasa/en.php" >/dev/null;; *) true;; esac; } || { echo "GAGAL includes/bahasa/en.php"; GAGAL=1; }
mkdir -p "$TMP/b/$(dirname 'includes/seo.php')" && curl -fsSL "https://raw.githubusercontent.com/okaadabi-lab/temancerita/$SHA/situs/includes/seo.php" -o "$TMP/b/includes/seo.php" && { case 'includes/seo.php' in *.php) php -l "$TMP/b/includes/seo.php" >/dev/null;; *) true;; esac; } || { echo "GAGAL includes/seo.php"; GAGAL=1; }
mkdir -p "$TMP/b/$(dirname 'index.php')" && curl -fsSL "https://raw.githubusercontent.com/okaadabi-lab/temancerita/$SHA/situs/index.php" -o "$TMP/b/index.php" && { case 'index.php' in *.php) php -l "$TMP/b/index.php" >/dev/null;; *) true;; esac; } || { echo "GAGAL index.php"; GAGAL=1; }
mkdir -p "$TMP/b/$(dirname 'jasa-sleep-call.php')" && curl -fsSL "https://raw.githubusercontent.com/okaadabi-lab/temancerita/$SHA/situs/jasa-sleep-call.php" -o "$TMP/b/jasa-sleep-call.php" && { case 'jasa-sleep-call.php' in *.php) php -l "$TMP/b/jasa-sleep-call.php" >/dev/null;; *) true;; esac; } || { echo "GAGAL jasa-sleep-call.php"; GAGAL=1; }
mkdir -p "$TMP/b/$(dirname 'kebijakan-privasi.php')" && curl -fsSL "https://raw.githubusercontent.com/okaadabi-lab/temancerita/$SHA/situs/kebijakan-privasi.php" -o "$TMP/b/kebijakan-privasi.php" && { case 'kebijakan-privasi.php' in *.php) php -l "$TMP/b/kebijakan-privasi.php" >/dev/null;; *) true;; esac; } || { echo "GAGAL kebijakan-privasi.php"; GAGAL=1; }
mkdir -p "$TMP/b/$(dirname 'talent.php')" && curl -fsSL "https://raw.githubusercontent.com/okaadabi-lab/temancerita/$SHA/situs/talent.php" -o "$TMP/b/talent.php" && { case 'talent.php' in *.php) php -l "$TMP/b/talent.php" >/dev/null;; *) true;; esac; } || { echo "GAGAL talent.php"; GAGAL=1; }
[ "$GAGAL" = 0 ] || { echo "Berhenti sebelum menyalin."; rm -rf "$TMP"; exit 4; }
( cd "$TMP/b" && find . -type f ) | while read -r f; do mkdir -p "$(dirname "$f")"; cp "$TMP/b/$f" "$f" && echo "ok $f"; done
rm -rf "$TMP"; echo "SELESAI"
