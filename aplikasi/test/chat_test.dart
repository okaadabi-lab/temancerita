import 'dart:convert';

import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';
import 'package:temancerita/api.dart';
import 'package:temancerita/layar/chat.dart';
import 'package:temancerita/layar/lapor.dart';
import 'package:temancerita/layar/panggilan.dart';
import 'package:temancerita/layar/ruang_chat.dart';
import 'package:temancerita/sesi.dart';
import 'package:temancerita/tema.dart';

import 'tampilan_test.dart' show muatFont;

final _kini = DateTime.now();
String _iso(int menitLalu) => _kini.subtract(Duration(minutes: menitLalu)).toIso8601String();

final _detail = {
  'order': {'id': 41, 'status': 'pending', 'layanan': 'voice_call', 'layanan_label': 'Voice Call'},
  'peran': 'customer',
  'lawan': {'nama': 'Angelika', 'foto': null},
  'sesi': {'mulai': _iso(12), 'berakhir': null, 'sisa_detik': 2862, 'durasi_menit': 60, 'terbuka': true, 'belum_mulai': false, 'alasan_tutup': null},
  'bisa': {'chat': true, 'suara': true, 'video': false},
  'lambat': null,
  'pesan': [
    {'id': 1, 'dari': 'saya', 'teks': 'kak, aku lagi susah tidur nih 🥲', 'waktu': _iso(14)},
    {'id': 2, 'dari': 'lawan', 'teks': 'haii, aku di sini ya. mau cerita dulu atau langsung telepon?', 'waktu': _iso(12)},
    {'id': 3, 'dari': 'sistem', 'teks': 'Sesi dimulai. Durasi 1 jam, berakhir pukul 23:48.', 'waktu': _iso(12)},
    {'id': 4, 'dari': 'saya', 'teks': 'cerita dulu deh', 'waktu': _iso(11)},
    {'id': 5, 'dari': 'saya', 'teks': 'hari ini capek banget di kantor', 'waktu': _iso(11)},
    {'id': 6, 'dari': 'lawan', 'teks': 'boleh banget. ceritain pelan-pelan aja, aku dengerin kok', 'waktu': _iso(10)},
    {'id': 7, 'dari': 'lawan', 'jenis': 'suara', 'teks': 'Pesan suara (0:24)', 'durasi': 24, 'waktu': _iso(3)},
    {'id': 8, 'dari': 'saya', 'teks': 'oke, abis ini telepon ya', 'waktu': _iso(2)},
  ],
  'dibaca_lawan_sampai': 6,
  'lawan_mengetik': true,
  'terblokir': false,
  'panggilan': null,
};

final _daftar = {
  'percakapan': [
    {'order_id': 41, 'layanan': 'voice_call', 'layanan_label': 'Voice Call', 'lawan': {'nama': 'Angelika', 'foto': null}, 'terbuka': true, 'berjalan': true, 'sisa_detik': 2862, 'belum_dibaca': 2, 'pesan_akhir': {'dari': 'lawan', 'teks': 'boleh banget. ceritain pelan-pelan aja', 'waktu': _iso(3)}, 'waktu': _iso(3)},
    {'order_id': 39, 'layanan': 'chat', 'layanan_label': 'Chat', 'lawan': {'nama': 'Iqbal Maulana', 'foto': null}, 'terbuka': true, 'berjalan': false, 'sisa_detik': null, 'belum_dibaca': 0, 'pesan_akhir': null, 'waktu': _iso(40)},
    {'order_id': 30, 'layanan': 'sleep_call', 'layanan_label': 'Sleep Call', 'lawan': {'nama': 'Dhanti', 'foto': null}, 'terbuka': false, 'berjalan': false, 'sisa_detik': null, 'belum_dibaca': 0, 'pesan_akhir': {'dari': 'saya', 'teks': 'makasih ya kak, aku jadi bisa tidur', 'waktu': _iso(3000)}, 'waktu': _iso(3000)},
  ],
};

Map<String, dynamic>? _panggilan;

MockClient _klien() => MockClient((r) async {
      final jalur = r.url.path.replaceFirst('/api/', '');
      Object data = {};
      if (jalur == 'sesi') data = _daftar;
      if (jalur == 'sesi/41') data = {...(r.url.queryParameters['sejak'] == '0' || r.url.queryParameters['sejak'] == null ? _detail : {..._detail, 'pesan': []}), 'panggilan': _panggilan};
      return http.Response(jsonEncode({'ok': true, 'data': data}), 200, headers: {'content-type': 'application/json'});
    });

Widget _bungkus(Widget anak) {
  Api.i.token = 'uji';
  return ChangeNotifierProvider(
    create: (_) => Sesi()
      ..siap = true
      ..peran = 'customer',
    child: MaterialApp(debugShowCheckedModeBanner: false, theme: temaTemanCerita(), home: anak),
  );
}

void main() {
  setUpAll(muatFont);

  Future<void> ukuran(WidgetTester t) async {
    t.view.physicalSize = const Size(1170, 2340);
    t.view.devicePixelRatio = 3;
  }

  Future<void> jalankan(WidgetTester t, Widget w, String berkas) async {
    await http.runWithClient(() async {
      await ukuran(t);
      await t.pumpWidget(_bungkus(w));
      for (var n = 0; n < 6; n++) {
        await t.pump(const Duration(milliseconds: 100));
      }
      await expectLater(find.byType(MaterialApp), matchesGoldenFile(berkas));
      await t.pumpWidget(const SizedBox());
      await t.pump(const Duration(seconds: 3));
    }, _klien);
  }

  testWidgets('daftar chat', (t) => jalankan(t, const LayarChat(), 'goldens/chat_daftar.png'));
  testWidgets('ruang chat', (t) => jalankan(t, const RuangChat(orderId: 41), 'goldens/chat_ruang.png'));
  testWidgets('lembar lapor', (t) async {
    await http.runWithClient(() async {
      await ukuran(t);
      await t.pumpWidget(_bungkus(Builder(builder: (c) => Scaffold(body: Center(child: TextButton(onPressed: () => bukaLapor(c, nama: 'Angelika', sumber: 'chat', orderId: 41), child: const Text('buka')))))));
      await t.tap(find.text('buka'));
      for (var n = 0; n < 8; n++) {
        await t.pump(const Duration(milliseconds: 100));
      }
      await t.tap(find.text('Mengajak transaksi atau kontak di luar aplikasi'));
      for (var n = 0; n < 5; n++) {
        await t.pump(const Duration(milliseconds: 200));
      }
      await expectLater(find.byType(MaterialApp), matchesGoldenFile('goldens/lapor.png'));
      await t.pumpWidget(const SizedBox());
    }, _klien);
  });
  testWidgets('panggilan masuk', (t) {
    _panggilan = {'id': 9, 'jenis': 'suara', 'status': 'berdering', 'dari_saya': false};
    return jalankan(
      t,
      const LayarPanggilan(orderId: 41, panggilanId: 9, jenis: 'suara', masuk: true, lawan: {'nama': 'Angelika', 'foto': null}),
      'goldens/panggilan.png');
  });
}
