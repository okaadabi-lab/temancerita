import 'dart:convert';
import 'dart:io';

import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';
import 'package:temancerita/layar/beranda.dart';
import 'package:temancerita/layar/status.dart';
import 'package:temancerita/layar/talent.dart';
import 'package:temancerita/layar/ceri.dart';
import 'package:temancerita/sesi.dart';
import 'package:temancerita/tema.dart';

Future<void> muatFont() async {
  for (final (nama, berkas) in [('DMSans', 'assets/fonts/DMSans.ttf'), ('DMSerif', 'assets/fonts/DMSerifDisplay-Regular.ttf')]) {
    final f = FontLoader(nama)..addFont(Future.value(ByteData.sublistView(File(berkas).readAsBytesSync())));
    await f.load();
  }
  // Emoji untuk pratinjau (di HP memakai emoji bawaan Android).
  final emoji = File('/usr/share/fonts/truetype/noto/NotoColorEmoji.ttf');
  if (emoji.existsSync()) {
    final f = FontLoader('NotoColorEmoji')..addFont(Future.value(ByteData.sublistView(emoji.readAsBytesSync())));
    await f.load();
  }
  final akar = Platform.environment['FLUTTER_ROOT'] ?? '/opt/flutter';
  final ikon = [akar, '/opt/flutter', '/home/claude/flutter']
      .map((a) => File('$a/bin/cache/artifacts/material_fonts/MaterialIcons-Regular.otf'))
      .firstWhere((f) => f.existsSync(), orElse: () => File(''));
  if (ikon.path.isNotEmpty) {
    final f = FontLoader('MaterialIcons')..addFont(Future.value(ByteData.sublistView(ikon.readAsBytesSync())));
    await f.load();
  }
}

Widget bungkus(Widget anak) => ChangeNotifierProvider(
      create: (_) => Sesi()..siap = true,
      child: MaterialApp(debugShowCheckedModeBanner: false, theme: temaTemanCerita(), home: anak),
    );

void main() {
  setUpAll(muatFont);
  final talent = (jsonDecode(File('test/data/talent.json').readAsStringSync())['data']['talent'] as List).cast<Map<String, dynamic>>();
  final detail = (jsonDecode(File('test/data/detail.json').readAsStringSync())['data']['talent'] as Map).cast<String, dynamic>();

  Future<void> ukuran(WidgetTester t) async {
    t.view.physicalSize = const Size(1170, 2340);
    t.view.devicePixelRatio = 3;
  }

  testWidgets('kartu talent', (t) async {
    await ukuran(t);
    await t.pumpWidget(bungkus(Scaffold(
      body: SafeArea(
        child: GridView.count(
          padding: const EdgeInsets.all(16),
          crossAxisCount: 2,
          mainAxisSpacing: 12,
          crossAxisSpacing: 12,
          childAspectRatio: .58,
          children: [for (final x in talent) KartuTalent(t: {...x, 'foto': null})],
        ),
      ),
    )));
    await t.pump(const Duration(milliseconds: 300));
    await expectLater(find.byType(MaterialApp), matchesGoldenFile('goldens/kartu.png'));
  });

  testWidgets('lembar pesan', (t) async {
    await ukuran(t);
    await t.pumpWidget(bungkus(Scaffold(backgroundColor: W.permukaan, body: SafeArea(child: LembarPesan(t: detail)))));
    await t.pump();
    await expectLater(find.byType(MaterialApp), matchesGoldenFile('goldens/pesan.png'));
  });

  testWidgets('kartu status', (t) async {
    await ukuran(t);
    final s = {
      'id': 1,
      'penulis': {'tipe': 'talent', 'id': 389, 'nama': 'Angelika', 'foto': null},
      'teks': 'lagi hujan, enaknya ditemenin ngobrol sampai ketiduran',
      'foto': null,
      'suka': 12,
      'saya_suka': false,
      'milik_saya': false,
      'waktu': '5 menit lalu',
    };
    await t.pumpWidget(bungkus(Scaffold(body: ListView(padding: const EdgeInsets.all(16), children: [KartuStatus(s: s, alasan: const {}, saatBerubah: () {})]))));
    await t.pump();
    await expectLater(find.byType(MaterialApp), matchesGoldenFile('goldens/status.png'));
  });

  testWidgets('kuis', (t) async {
    await ukuran(t);
    await t.pumpWidget(bungkus(const KuisBaterai()));
    await t.pump();
    await expectLater(find.byType(MaterialApp), matchesGoldenFile('goldens/kuis.png'));
  });
}
