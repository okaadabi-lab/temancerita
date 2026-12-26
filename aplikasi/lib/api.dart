import 'dart:convert';
import 'dart:io';
import 'dart:typed_data';

import 'package:http/http.dart' as http;

const versiAplikasi = '2.8.6';

/// Varian Android (flutter build --flavor asli|uji). Flutter mengisi
/// FLUTTER_APP_FLAVOR sendiri dari --flavor, jadi alamat server tidak bisa
/// tertukar lewat isian build lain: varian uji SELALU ke situs uji.
const varian = String.fromEnvironment('FLUTTER_APP_FLAVOR', defaultValue: 'asli');

/// Build uji (com.temanceritaa.app.uji): situsnya dijaga kunci.
const situsUji = varian == 'uji';

/// Toko tempat aplikasi ini dibagikan (14 Des 2026). Build untuk Google Play
/// memakai --dart-define=TOKO=play; server lalu menyembunyikan layanan yang
/// tidak cocok untuk Play Store. APK yang dipasang langsung mengosongkannya.
const toko = String.fromEnvironment('TOKO');

/// Versi App Store untuk iPhone (27 Des 2026): --dart-define=TOKO=appstore.
const tokoApple = toko == 'appstore';

/// Versi dari toko resmi mana pun: tanpa QRIS dan tanpa layanan tersembunyi.
const tokoResmi = toko == 'play' || tokoApple;

/// Server contoh untuk uji di simulator iPhone (--dart-define=SERVER_CONTOH).
/// Hanya alamat komputer sendiri yang diterima, jadi build yang keliru membawa
/// isian ini tidak bisa mengirim data ke server lain.
const _contoh = String.fromEnvironment('SERVER_CONTOH');

/// Alamat server.
const situs = _contoh == 'http://127.0.0.1:8099'
    ? _contoh
    : situsUji ? 'https://uji.temanceritaa.com' : 'https://temanceritaa.com';

class ApiGalat implements Exception {
  ApiGalat(this.pesan, {this.status = 0, this.kode = ''});
  final String pesan;
  final int status;
  final String kode;
  @override
  String toString() => pesan;
}

/// Klien API temanceritaa.com/api. Semua jawaban berbentuk
/// {ok:true, data:{...}} atau {ok:false, galat:{kode, pesan}}.
class Api {
  Api._();
  static final Api i = Api._();
  static const dasar = '$situs/api';

  String? token;
  void Function()? saatTokenMati;

  /// Server menjawab 426: versi aplikasi ini sudah tidak dilayani.
  void Function()? saatUsang;

  /// Kunci situs uji, hanya di build uji. Diketik penguji di HP, tidak
  /// pernah ditanam di APK. Dikirim lewat header X-TC-Uji-Kunci.
  String? kunciUji;
  void Function()? saatKunciUjiSalah;

  Map<String, String> get kepala => {
        'Accept': 'application/json',
        'X-TC-App': versiAplikasi,
        if (toko.isNotEmpty) 'X-TC-Toko': toko,
        if (token != null) 'Authorization': 'Bearer $token',
        if (kunciUji != null) 'X-TC-Uji-Kunci': kunciUji!,
      };

  Uri _uri(String jalur, [Map<String, String>? q]) => Uri.parse('$dasar/$jalur').replace(queryParameters: (q == null || q.isEmpty) ? null : q);

  Future<Map<String, dynamic>> get(String jalur, [Map<String, String>? q]) async =>
      _olah(await _coba(() => http.get(_uri(jalur, q), headers: kepala)));

  Future<Map<String, dynamic>> post(String jalur, [Map<String, dynamic>? isi]) async => _olah(await _coba(() => http.post(
        _uri(jalur),
        headers: {...kepala, 'Content-Type': 'application/json'},
        body: jsonEncode(isi ?? {}),
      )));

  Future<Map<String, dynamic>> patch(String jalur, Map<String, dynamic> isi) async => _olah(await _coba(() => http.patch(
        _uri(jalur),
        headers: {...kepala, 'Content-Type': 'application/json'},
        body: jsonEncode(isi),
      )));

  /// Kirim formulir dengan satu berkas (bukti bayar, foto status).
  Future<Map<String, dynamic>> unggah(String jalur, {Map<String, String> isian = const {}, String? kolom, File? berkas}) async {
    final req = http.MultipartRequest('POST', _uri(jalur))
      ..headers.addAll(kepala)
      ..fields.addAll(isian);
    if (kolom != null && berkas != null) {
      req.files.add(await http.MultipartFile.fromPath(kolom, berkas.path));
    }
    final res = await _coba(() async => http.Response.fromStream(await req.send().timeout(const Duration(seconds: 90))));
    return _olah(res);
  }

  /// Ambil gambar yang butuh token (QRIS pesanan / isi saldo).
  Future<Uint8List> gambar(String jalur) async {
    final r = await _coba(() => http.get(_uri(jalur), headers: kepala));
    if (r.statusCode != 200 || !(r.headers['content-type'] ?? '').startsWith('image/')) {
      _olah(r);
      throw ApiGalat('Gambar tidak bisa dimuat.');
    }
    return r.bodyBytes;
  }

  /// Ambil berkas apa saja yang butuh token (pesan suara).
  Future<Uint8List> berkas(String jalur) async {
    final r = await _coba(() => http.get(_uri(jalur), headers: kepala));
    if (r.statusCode != 200 || (r.headers['content-type'] ?? '').startsWith('application/json')) {
      _olah(r);
      throw ApiGalat('Berkas tidak bisa dimuat.');
    }
    return r.bodyBytes;
  }

  Future<http.Response> _coba(Future<http.Response> Function() kerja) async {
    try {
      return await kerja().timeout(const Duration(seconds: 30));
    } on SocketException {
      throw ApiGalat('Koneksi internet putus. Cek data atau Wi-Fi kamu.');
    } on HttpException {
      throw ApiGalat('Koneksi ke server terganggu. Coba lagi.');
    } on Exception catch (e) {
      if (e.toString().contains('Timeout')) throw ApiGalat('Server lama menjawab. Coba lagi sebentar.');
      rethrow;
    }
  }

  Map<String, dynamic> _olah(http.Response r) {
    Map<String, dynamic> j;
    try {
      j = jsonDecode(utf8.decode(r.bodyBytes)) as Map<String, dynamic>;
    } catch (_) {
      /* Gerbang situs uji menjawab 403 berupa halaman HTML, bukan JSON. */
      if (situsUji && r.statusCode == 403) {
        saatKunciUjiSalah?.call();
        throw ApiGalat('Kunci situs uji salah atau sudah diganti.', status: 403, kode: 'kunci_uji');
      }
      throw ApiGalat('Server sedang gangguan (${r.statusCode}). Coba lagi sebentar.', status: r.statusCode);
    }
    if (j['ok'] == true) {
      final d = j['data'];
      return d is Map<String, dynamic> ? d : <String, dynamic>{};
    }
    final g = (j['galat'] as Map?) ?? {};
    final kode = (g['kode'] ?? '').toString();
    if (r.statusCode == 426 || kode == 'aplikasi_usang') {
      saatUsang?.call();
    }
    if (r.statusCode == 401 && (kode == 'token_tidak_sah' || kode == 'akun_hilang')) {
      saatTokenMati?.call();
    }
    throw ApiGalat((g['pesan'] ?? 'Terjadi kesalahan.').toString(), status: r.statusCode, kode: kode);
  }
}
