import 'dart:convert';

import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:material_ui/material_ui.dart';

import 'api.dart';
import 'beli_apple.dart';
import 'notif.dart';

/// Siapa yang sedang masuk. Tokennya disimpan aman di HP supaya tidak perlu
/// masuk ulang tiap membuka aplikasi.
class Sesi extends ChangeNotifier {
  final _simpan = const FlutterSecureStorage();
  bool siap = false;
  /// Sudah melihat layar perkenalan? Pengguna yang sudah masuk dianggap sudah.
  bool kenalan = true;
  String? peran; // customer | talent
  Map<String, dynamic>? profil;
  /// Link panel admin web, hanya untuk email pemilik/staf/HRD (18 Des 2026).
  String? panelAdmin;

  /// Angka di tab Chat dan Pesanan/Order, seperti aplikasi chat lain.
  int hitungChat = 0;
  int hitungPesanan = 0;
  int hitungBooking = 0;
  bool _menghitung = false;

  Future<void> segarkanHitung() async {
    if (!masuk || _menghitung) return;
    _menghitung = true;
    final token = Api.i.token;
    try {
      final d = await Api.i.get('sesi/hitung');
      /* Sudah keluar atau ganti akun selagi menunggu: jangan pakai angka lama. */
      if (Api.i.token != token || !masuk) return;
      int n(Object? v) => v is num ? v.toInt() : int.tryParse('$v') ?? 0;
      final c = n(d['chat']), p = n(d['pesanan']), b = n(d['booking']);
      if (c != hitungChat || p != hitungPesanan || b != hitungBooking) {
        hitungChat = c;
        hitungPesanan = p;
        hitungBooking = b;
        notifyListeners();
      }
    } catch (_) {
      /* Server lama tanpa sesi/hitung, atau sedang offline: angka dibiarkan. */
    } finally {
      _menghitung = false;
    }
  }

  void _bacaSaya(Map<String, dynamic> d) {
    profil = (d['profil'] as Map?)?.cast<String, dynamic>() ?? d.cast<String, dynamic>();
    final pa = d['panel_admin'];
    panelAdmin = pa is String && pa.startsWith('https://') ? pa : null;
  }

  Future<void> _segarkanSaya() async {
    final token = Api.i.token;
    try {
      final d = await Api.i.get('auth/saya');
      if (Api.i.token != token || !masuk) return;
      _bacaSaya(d);
      notifyListeners();
    } catch (_) {}
  }

  bool get masuk => Api.i.token != null && peran != null;
  bool get talent => peran == 'talent';
  bool get customer => peran == 'customer';
  String get nama => (profil?['nama'] ?? '').toString();

  String? get kunciFavorit {
    final id = profil?['id'];
    return masuk && customer && id is num && id > 0 ? 'favorit_talent_${id.toInt()}' : null;
  }

  Future<Map<String, String>> bacaFavorit(String kunci) async {
    final raw = await _simpan.read(key: kunci);
    return raw == null ? {} : Map<String, String>.from(jsonDecode(raw) as Map);
  }

  Future<bool> ubahFavorit(String kunci, int id, String nama) async {
    if (kunci != kunciFavorit) throw StateError('Akun sudah berubah.');
    final daftar = await bacaFavorit(kunci);
    final ditambah = !daftar.containsKey('$id');
    if (ditambah && daftar.length >= 50) throw StateError('Maksimal 50 talent favorit.');
    if (ditambah) {
      daftar['$id'] = nama;
    } else {
      daftar.remove('$id');
    }
    if (kunci != kunciFavorit) throw StateError('Akun sudah berubah.');
    await _simpan.write(key: kunci, value: jsonEncode(daftar));
    return ditambah;
  }

  /// Token baru setelah ganti password (perangkat lain dikeluarkan server).
  Future<void> gantiToken(String token) async {
    Api.i.token = token;
    await _simpan.write(key: 'token', value: token);
  }

  Future<void> muat() async {
    Api.i.saatTokenMati = () => keluarLokal();
    try {
      final t = await _simpan.read(key: 'token');
      final p = await _simpan.read(key: 'peran');
      if (t != null && p != null) {
        Api.i.token = t;
        peran = p;
        try {
          _bacaSaya(await Api.i.get('auth/saya'));
        } on ApiGalat catch (e) {
          if (e.status == 401 || e.status == 403) await keluarLokal(beritahu: false);
        }
      }
    } catch (_) {}
    try {
      kenalan = masuk || await _simpan.read(key: 'kenalan_v1') == '1';
    } catch (_) {}
    siap = true;
    notifyListeners();
  }

  Future<void> selesaiKenalan() async {
    kenalan = true;
    notifyListeners();
    try {
      await _simpan.write(key: 'kenalan_v1', value: '1');
    } catch (_) {}
  }

  Future<void> _terima(Map<String, dynamic> d) async {
    Api.i.token = d['token'].toString();
    peran = d['peran'].toString();
    profil = (d['profil'] as Map).cast<String, dynamic>();
    await _simpan.write(key: 'token', value: Api.i.token);
    await _simpan.write(key: 'peran', value: peran);
    notifyListeners();
    _segarkanSaya();
  }

  Future<void> masukDengan(String email, String sandi, String sebagai) async {
    final d = await Api.i.post('auth/masuk', {'email': email.trim(), 'password': sandi, 'peran': sebagai});
    await _terima(d);
  }

  Future<void> daftar(String nama, String email, String hp, String sandi, {bool setuju = false}) async {
    final d = await Api.i.post('auth/daftar', {'nama': nama.trim(), 'email': email.trim(), 'hp': hp.trim(), 'password': sandi, 'setuju': setuju ? '1' : '0'});
    await _terima(d);
  }

  /// Masuk/daftar dengan Google atau Facebook (15 Des 2026).
  /// Mengembalikan jawaban server (berisi 'baru' dan 'perlu_hp').
  /// Melempar ApiGalat kode 'perlu_setuju' kalau akun baru akan dibuat
  /// tapi persetujuan belum dicentang: tidak ada yang tersimpan di server.
  Future<Map<String, dynamic>> masukSosial(String penyedia, String token, String sebagai, {bool setuju = false, Map<String, String> tambahan = const {}}) async {
    final d = await Api.i.post('auth/sosial', {...tambahan, 'penyedia': penyedia, 'token': token, 'peran': sebagai, 'setuju': setuju ? '1' : '0'});
    await _terima(d);
    return d;
  }

  /// Profil baru dari server (setelah mengubah nama/nomor).
  void gantiProfil(Map<String, dynamic> p) {
    profil = p;
    notifyListeners();
  }

  Future<void> keluar() async {
    try {
      await Api.i.post('auth/keluar');
    } catch (_) {}
    await keluarLokal();
  }

  Future<void> keluarLokal({bool beritahu = true}) async {
    Notif.i.lupakan();
    await BeliApple.i.berhenti();
    Api.i.token = null;
    peran = null;
    profil = null;
    panelAdmin = null;
    hitungChat = hitungPesanan = hitungBooking = 0;
    await _simpan.delete(key: 'token');
    await _simpan.delete(key: 'peran');
    if (beritahu) notifyListeners();
  }
}
