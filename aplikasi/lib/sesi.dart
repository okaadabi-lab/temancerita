import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:material_ui/material_ui.dart';

import 'api.dart';
import 'notif.dart';

/// Siapa yang sedang masuk. Tokennya disimpan aman di HP supaya tidak perlu
/// masuk ulang tiap membuka aplikasi.
class Sesi extends ChangeNotifier {
  final _simpan = const FlutterSecureStorage();
  bool siap = false;
  String? peran; // customer | talent
  Map<String, dynamic>? profil;

  bool get masuk => Api.i.token != null && peran != null;
  bool get talent => peran == 'talent';
  bool get customer => peran == 'customer';
  String get nama => (profil?['nama'] ?? '').toString();

  Future<void> muat() async {
    Api.i.saatTokenMati = () => keluarLokal();
    try {
      final t = await _simpan.read(key: 'token');
      final p = await _simpan.read(key: 'peran');
      if (t != null && p != null) {
        Api.i.token = t;
        peran = p;
        try {
          final d = await Api.i.get('auth/saya');
          profil = (d['profil'] as Map?)?.cast<String, dynamic>() ?? d.cast<String, dynamic>();
        } on ApiGalat catch (e) {
          if (e.status == 401 || e.status == 403) await keluarLokal(beritahu: false);
        }
      }
    } catch (_) {}
    siap = true;
    notifyListeners();
  }

  Future<void> _terima(Map<String, dynamic> d) async {
    Api.i.token = d['token'].toString();
    peran = d['peran'].toString();
    profil = (d['profil'] as Map).cast<String, dynamic>();
    await _simpan.write(key: 'token', value: Api.i.token);
    await _simpan.write(key: 'peran', value: peran);
    notifyListeners();
  }

  Future<void> masukDengan(String email, String sandi, String sebagai) async {
    final d = await Api.i.post('auth/masuk', {'email': email.trim(), 'password': sandi, 'peran': sebagai});
    await _terima(d);
  }

  Future<void> daftar(String nama, String email, String hp, String sandi) async {
    final d = await Api.i.post('auth/daftar', {'nama': nama.trim(), 'email': email.trim(), 'hp': hp.trim(), 'password': sandi});
    await _terima(d);
  }

  Future<void> keluar() async {
    try {
      await Api.i.post('auth/keluar');
    } catch (_) {}
    await keluarLokal();
  }

  Future<void> keluarLokal({bool beritahu = true}) async {
    Notif.i.lupakan();
    Api.i.token = null;
    peran = null;
    profil = null;
    await _simpan.delete(key: 'token');
    await _simpan.delete(key: 'peran');
    if (beritahu) notifyListeners();
  }
}
