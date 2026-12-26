#!/usr/bin/env bash
# Jalankan sekali sebelum build iPhone, dari folder aplikasi/:
#   bash ios/siapkan.sh && flutter build ipa --dart-define=TOKO=appstore
#
# Membuang SDK Facebook dari build iPhone. Perubahan di lib/masuk_facebook.dart
# dan pubspec.* oleh skrip ini JANGAN di-commit (Android tetap memakainya).
# Mengembalikan: git checkout lib/masuk_facebook.dart pubspec.yaml pubspec.lock
set -euo pipefail
cd "$(dirname "$0")/.."
cp ios/masuk_facebook_kosong.dart lib/masuk_facebook.dart
sed -i.bak '/^  flutter_facebook_auth:/d' pubspec.yaml && rm -f pubspec.yaml.bak
flutter pub get
echo "Siap untuk build iPhone (tanpa SDK Facebook)."
