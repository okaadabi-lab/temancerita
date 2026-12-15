import 'dart:convert';

import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';
import 'package:temancerita/api.dart';
import 'package:temancerita/layar/contoh_suara.dart';
import 'package:temancerita/sesi.dart';
import 'package:temancerita/tema.dart';

import 'tampilan_test.dart' show muatFont;

http.Response _jawab(Object data) => http.Response(jsonEncode({'ok': true, 'data': data}), 200, headers: {'content-type': 'application/json; charset=utf-8'});

final _status = {
  'tampil': {'id': 3, 'durasi': 24, 'status': 'disetujui', 'alasan': null, 'catatan': null, 'bisa_diputar': true},
  'menunggu': {'id': 5, 'durasi': 18, 'status': 'menunggu', 'alasan': null, 'catatan': null, 'bisa_diputar': true},
  'ditolak': null,
  'daftar': [
    {'id': 3, 'durasi': 24, 'status': 'disetujui', 'alasan': null, 'catatan': null, 'bisa_diputar': true},
    {'id': 5, 'durasi': 18, 'status': 'menunggu', 'alasan': null, 'catatan': null, 'bisa_diputar': true},
  ],
  'maks': 3,
  'aturan': {
    'min_detik': 15,
    'maks_detik': 30,
    'larangan': 'Jangan sebut nomor HP/WhatsApp, akun media sosial, atau ajakan bertransaksi dan bertemu di luar TemanCerita. Rekaman ditinjau admin dulu sebelum tampil di profil.',
  },
};

Widget _app(Widget anak) => ChangeNotifierProvider(
  create: (_) => Sesi()
    ..siap = true
    ..peran = 'talent'
    ..profil = {'id': 7, 'nama': 'Angelika'},
  child: MaterialApp(debugShowCheckedModeBanner: false, theme: temaTemanCerita(), home: anak),
);

void main() {
  setUpAll(muatFont);

  for (final (nama, data) in [
    ('contoh_suara_talent', _status),
    ('contoh_suara_ditolak', {..._status, 'tampil': null, 'menunggu': null, 'daftar': [], 'ditolak': {'id': 6, 'durasi': 20, 'status': 'ditolak', 'alasan': 'Menyebut nomor HP, WhatsApp, atau kontak pribadi', 'catatan': 'ada nomor WA di detik 12', 'bisa_diputar': false}}),
  ]) {
    testWidgets(nama, (t) async {
      await http.runWithClient(() async {
        t.view.physicalSize = const Size(1170, 2532);
        t.view.devicePixelRatio = 3;
        Api.i.token = 'uji';
        await t.pumpWidget(_app(const LayarContohSuara()));
        for (var n = 0; n < 5; n++) {
          await t.pump(const Duration(milliseconds: 100));
        }
        if (nama == 'contoh_suara_talent') {
          expect(find.text('Suara 1 · tampil di profil'), findsOneWidget);
          expect(find.text('Suara 2 · ditinjau admin'), findsOneWidget);
          expect(find.text('2 dari 3 rekaman'), findsOneWidget);
          expect(find.text('Rekam suara ke-3'), findsOneWidget);
        } else {
          expect(find.textContaining('Catatan admin: ada nomor WA'), findsOneWidget);
          expect(find.text('Mulai merekam'), findsOneWidget);
          expect(find.byTooltip('Hapus rekaman ini'), findsNothing);
        }
        await expectLater(find.byType(MaterialApp), matchesGoldenFile('golden/$nama.png'));
        await t.pumpWidget(const SizedBox());
      }, () => MockClient((r) async => r.url.path.endsWith('/akun/contoh-suara') ? _jawab(data) : http.Response('{}', 404)));
    });
  }

  testWidgets('tombol contoh suara di profil', (t) async {
    t.view.physicalSize = const Size(1170, 600);
    t.view.devicePixelRatio = 3;
    await t.pumpWidget(_app(const Scaffold(body: Padding(padding: EdgeInsets.all(16), child: TombolContohSuara(talentId: 7, data: {'id': 3, 'durasi': 24})))));
    await t.pump();
    expect(find.text('Dengarkan contoh suara'), findsOneWidget);
    expect(find.text('0:24'), findsOneWidget);
    await expectLater(find.byType(MaterialApp), matchesGoldenFile('golden/contoh_suara_tombol.png'));
  });
}
