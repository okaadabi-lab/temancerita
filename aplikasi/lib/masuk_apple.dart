import 'dart:convert';
import 'dart:math';

import 'package:crypto/crypto.dart';
import 'package:sign_in_with_apple/sign_in_with_apple.dart';

import 'api.dart';

/// Hasil persetujuan Apple. [nama] hanya ada saat pertama kali menyetujui.
typedef HasilApple = ({String token, String nonce, String nama});

/// Buka lembar Masuk dengan Apple. Null kalau dibatalkan.
///
/// Apple hanya menerima sidik SHA-256 dari nonce; nonce aslinya dikirim ke
/// server kita bersama token, supaya token curian tidak bisa dipakai ulang.
Future<HasilApple?> masukApple() async {
  const huruf = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789';
  final acak = Random.secure();
  final nonce = List.generate(32, (_) => huruf[acak.nextInt(huruf.length)]).join();
  try {
    final k = await SignInWithApple.getAppleIDCredential(
      scopes: const [AppleIDAuthorizationScopes.email, AppleIDAuthorizationScopes.fullName],
      nonce: sha256.convert(utf8.encode(nonce)).toString(),
    );
    final t = k.identityToken;
    if (t == null || t.isEmpty) throw ApiGalat('Apple tidak mengirim data masuk. Coba lagi.');
    return (token: t, nonce: nonce, nama: '${k.givenName ?? ''} ${k.familyName ?? ''}'.trim());
  } on SignInWithAppleAuthorizationException catch (e) {
    if (e.code == AuthorizationErrorCode.canceled) return null;
    throw ApiGalat('Masuk dengan Apple belum berhasil. Pastikan iPhone sudah masuk ke Apple Account, lalu coba lagi.');
  }
}
