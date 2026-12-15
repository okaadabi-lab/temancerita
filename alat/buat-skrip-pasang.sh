#!/bin/bash
# Buat skrip pasang ke WEBSITE ASLI untuk perubahan situs/ antara dua commit.
# Pakai: bash alat/buat-skrip-pasang.sh <commit_lama_yang_ada_di_server> <commit_baru> > alat/pasang-asli-XXX.sh
set -eu
BASE=$1; BARU=$2; SHA=$(git rev-parse --short=12 "$BARU")
echo '#!/bin/bash'; echo "# Pasang $SHA ke website asli. Dibuat otomatis oleh alat/buat-skrip-pasang.sh"; echo 'set -u'
echo 'WEB="$HOME/domains/temanceritaa.com/public_html"'; echo 'cd "$WEB" || exit 1'; echo "SHA=$SHA"; echo 'BEDA=0'
for f in $(git diff --name-only --diff-filter=M "$BASE" "$BARU" -- situs); do p=${f#situs/}; h=$(git show "$BASE:$f" | sha1sum | cut -d' ' -f1); echo "[ \"\$(sha1sum '$p' 2>/dev/null | cut -d' ' -f1)\" = \"$h\" ] || { echo \"BEDA: $p\"; BEDA=1; }"; done
for f in $(git diff --name-only --diff-filter=A "$BASE" "$BARU" -- situs); do p=${f#situs/}; echo "[ -e '$p' ] && { echo \"SUDAH ADA: $p\"; BEDA=1; }"; done
echo '[ "$BEDA" = 0 ] || { echo "Berhenti: isi server beda dari commit lama. Tidak ada yang diubah."; exit 2; }'
echo 'CAD="$HOME/cadangan-asli-$(date +%Y%m%d-%H%M%S).tgz"'
M=$(git diff --name-only --diff-filter=M "$BASE" "$BARU" -- situs | sed 's#^situs/##' | sed "s/.*/'&'/" | tr '\n' ' ')
[ -n "$M" ] && echo "tar czf \"\$CAD\" $M && echo \"Cadangan: \$CAD\" || exit 3"
echo 'TMP=$(mktemp -d); mkdir -p "$TMP/b"; GAGAL=0'
for f in $(git diff --name-only --diff-filter=AM "$BASE" "$BARU" -- situs); do p=${f#situs/}; echo "mkdir -p \"\$TMP/b/\$(dirname '$p')\" && curl -fsSL \"https://raw.githubusercontent.com/okaadabi-lab/temancerita/\$SHA/situs/$p\" -o \"\$TMP/b/$p\" && { case '$p' in *.php) php -l \"\$TMP/b/$p\" >/dev/null;; *) true;; esac; } || { echo \"GAGAL $p\"; GAGAL=1; }"; done
echo '[ "$GAGAL" = 0 ] || { echo "Berhenti sebelum menyalin."; rm -rf "$TMP"; exit 4; }'
echo '( cd "$TMP/b" && find . -type f ) | while read -r f; do mkdir -p "$(dirname "$f")"; cp "$TMP/b/$f" "$f" && echo "ok $f"; done'
echo 'rm -rf "$TMP"; echo "SELESAI"'
