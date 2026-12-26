import 'package:flutter_facebook_auth/flutter_facebook_auth.dart';

import 'api.dart';

/// App ID Facebook ditanam saat build (--dart-define=FB_APP_ID, dari GitHub).
/// Kosong berarti SDK Facebook tidak aktif di build ini: tombolnya disembunyikan.
const facebookDiBuild = String.fromEnvironment('FB_APP_ID') != '';

/// Ambil access token Facebook. Null kalau dibatalkan.
///
/// Berkas ini satu-satunya yang memakai SDK Facebook. Untuk iPhone, SDK-nya
/// tidak ikut: ios/siapkan.sh menggantinya dengan ios/masuk_facebook_kosong.dart.
Future<String?> tokenFacebook() async {
  final r = await FacebookAuth.instance.login(permissions: const ['email', 'public_profile']);
  try {
    if (r.status == LoginStatus.cancelled) return null;
    if (r.status != LoginStatus.success || r.accessToken == null) {
      throw ApiGalat('Facebook menolak permintaan masuk. ${r.message ?? ''}'.trim());
    }
    return r.accessToken!.tokenString;
  } finally {
    /* Server menyimpan sambungannya; sesi Facebook di HP tidak dibutuhkan lagi. */
    if (r.status == LoginStatus.success) {
      try {
        await FacebookAuth.instance.logOut();
      } catch (_) {}
    }
  }
}
