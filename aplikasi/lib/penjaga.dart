import 'dart:async';
import 'dart:io';

import 'package:flutter/foundation.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:material_ui/material_ui.dart';
import 'package:url_launcher/url_launcher.dart';

import 'api.dart';
import 'tema.dart';

/// Info umum dari server (GET /info), dimuat sekali per buka aplikasi.
/// Dipakai untuk: versi minimal/terbaru, tautan unduh, dan tombol masuk
/// Google/Facebook (tampil hanya kalau server sudah mengaktifkannya).
class InfoServer {
  InfoServer._();
  static final InfoServer i = InfoServer._();

  Map<String, dynamic>? _data;
  Future<Map<String, dynamic>>? _jalan;

  Future<Map<String, dynamic>> muat({bool paksa = false}) {
    if (!paksa && _data != null) return Future.value(_data!);
    return _jalan ??= Api.i.get('info').then((d) {
      _data = d;
      return d;
    }).whenComplete(() => _jalan = null);
  }

  String get googleClient => '${_data?['google_client'] ?? ''}';
  bool get facebook => _data?['facebook'] == true;
  bool get apple => _data?['apple'] == true;
}

/// Bandingkan dua versi a.b.c. Negatif kalau a < b.
int bandingVersi(String a, String b) {
  List<int> p(String v) => v.split(RegExp(r'[^0-9]')).where((x) => x.isNotEmpty).map(int.parse).followedBy(const [0, 0, 0]).take(3).toList();
  final x = p(a), y = p(b);
  for (var n = 0; n < 3; n++) {
    if (x[n] != y[n]) return x[n].compareTo(y[n]);
  }
  return 0;
}

/// Laporan galat dan pemeriksaan versi (15 Des 2026).
class Penjaga {
  Penjaga._();
  static final Penjaga i = Penjaga._();

  final _terkirim = <String>{};
  int _jumlah = 0;
  String _perangkat = '';

  /// Pasang penangkap galat. Dipanggil sekali di main().
  void pasang() {
    try {
      _perangkat = '${Platform.operatingSystem} ${Platform.operatingSystemVersion}';
    } catch (_) {}
    final lama = FlutterError.onError;
    FlutterError.onError = (d) {
      lama?.call(d);
      /* Galat gambar jaringan yang gagal dimuat bukan crash; jangan dilaporkan. */
      if (d.library == 'image resource service') return;
      lapor(d.exception, d.stack);
    };
    PlatformDispatcher.instance.onError = (e, s) {
      lapor(e, s);
      return true;
    };
    /* Di build rilis, widget yang gagal dibangun tampil sebagai kotak abu-abu
       polos; di layar penuh terlihat seperti layar putih (bug profil talent
       17 Des 2026). Ganti dengan pesan yang bisa dibaca. Galatnya tetap
       dilaporkan lewat FlutterError.onError di atas. */
    if (!kDebugMode) {
      ErrorWidget.builder = (_) => const Material(
            color: W.latar,
            child: Center(
              child: Padding(
                padding: EdgeInsets.all(24),
                child: Text(
                  'Bagian ini gagal dimuat. Kembali, lalu coba buka lagi.',
                  textAlign: TextAlign.center,
                  style: TextStyle(color: W.teks2, fontSize: 14),
                ),
              ),
            ),
          );
    }
  }

  /// Kirim satu galat ke server. Maksimal 10 laporan per buka aplikasi,
  /// dan galat yang sama hanya sekali. Tidak pernah melempar galat.
  void lapor(Object galat, StackTrace? tumpukan) {
    if (kDebugMode) return;
    /* Galat jaringan dan galat API sudah ditampilkan ke pengguna; bukan bug. */
    if (galat is ApiGalat || galat is SocketException || galat is TimeoutException || galat is HttpException) return;
    final pesan = galat.toString();
    final kunci = pesan.length > 200 ? pesan.substring(0, 200) : pesan;
    if (_jumlah >= 10 || !_terkirim.add(kunci)) return;
    _jumlah++;
    final s = (tumpukan ?? StackTrace.empty).toString();
    unawaited(Api.i.post('aplikasi/galat', {
      'pesan': pesan.length > 500 ? pesan.substring(0, 500) : pesan,
      'tumpukan': s.length > 8000 ? s.substring(0, 8000) : s,
      'versi': versiAplikasi,
      'perangkat': _perangkat,
    }).then((_) {}, onError: (_) {}));
  }

  bool _usangTampil = false;

  /// Dipanggil saat server menjawab 426 (versi terlalu lama) di mana pun.
  void usang(NavigatorState? nav) {
    if (_usangTampil || nav == null) return;
    _usangTampil = true;
    nav.pushAndRemoveUntil(MaterialPageRoute(builder: (_) => const LayarPerbarui()), (_) => false);
  }

  /// Cek versi saat aplikasi dibuka: wajib update, atau anjuran sekali per versi.
  Future<void> cekVersi(NavigatorState? nav) async {
    try {
      final d = await InfoServer.i.muat(paksa: true);
      final minimal = '${d['app_minimal'] ?? ''}';
      final terbaru = '${d['app_terbaru'] ?? ''}';
      if (minimal.isNotEmpty && bandingVersi(versiAplikasi, minimal) < 0) {
        usang(nav);
        return;
      }
      if (terbaru.isEmpty || bandingVersi(versiAplikasi, terbaru) >= 0 || nav == null) return;
      const simpan = FlutterSecureStorage();
      final kunci = 'anjuran_update_$terbaru';
      if (await simpan.read(key: kunci) == '1') return;
      await simpan.write(key: kunci, value: '1');
      final c = nav.context;
      if (!c.mounted) return;
      final ya = await showDialog<bool>(
        context: c,
        builder: (c) => AlertDialog(
          title: const Text('Versi baru tersedia'),
          content: Text('TemanCerita $terbaru sudah keluar. Perbarui supaya dapat perbaikan dan fitur terbaru.'),
          actions: [
            TextButton(onPressed: () => Navigator.pop(c, false), child: const Text('Nanti')),
            FilledButton(onPressed: () => Navigator.pop(c, true), child: const Text('Perbarui')),
          ],
        ),
      );
      if (ya == true) await bukaUnduh();
    } catch (_) {}
  }

  Future<void> bukaUnduh() async {
    var link = '';
    try {
      link = '${(await InfoServer.i.muat())['link_unduh'] ?? ''}';
    } catch (_) {}
    if (!link.startsWith('https://')) link = situs;
    await launchUrl(Uri.parse(link), mode: LaunchMode.externalApplication);
  }
}

/// Layar yang tidak bisa ditutup: versi aplikasi sudah tidak didukung.
class LayarPerbarui extends StatelessWidget {
  const LayarPerbarui({super.key});
  @override
  Widget build(BuildContext context) {
    return PopScope(
      canPop: false,
      child: Scaffold(
        body: SafeArea(
          child: Padding(
            padding: const EdgeInsets.all(28),
            child: Column(mainAxisAlignment: MainAxisAlignment.center, children: [
              Image.asset('assets/img/ceri-melambai.webp', height: 120),
              const SizedBox(height: 18),
              const Text('Perbarui aplikasi dulu ya', textAlign: TextAlign.center, style: judul),
              const SizedBox(height: 8),
              const Text('Versi yang kamu pakai sudah tidak didukung. Pasang versi terbaru supaya bisa lanjut ngobrol.', textAlign: TextAlign.center, style: subjudul),
              const SizedBox(height: 24),
              FilledButton(onPressed: Penjaga.i.bukaUnduh, child: const Text('Perbarui sekarang')),
            ]),
          ),
        ),
      ),
    );
  }
}
