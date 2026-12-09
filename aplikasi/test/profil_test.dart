import 'dart:convert';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';
import 'package:temancerita/api.dart';
import 'package:temancerita/layar/talent.dart';
import 'package:temancerita/sesi.dart';
import 'package:temancerita/tema.dart';

import 'tampilan_test.dart' show muatFont;

void main() {
  setUpAll(muatFont);
  testWidgets('profil talent', (t) async {
    final asli = jsonDecode(File('/tmp/t389.json').readAsStringSync()) as Map<String, dynamic>;
    (asli['data']['talent'] as Map)['foto'] = null;
    await http.runWithClient(() async {
      t.view.physicalSize = const Size(1170, 2532);
      t.view.devicePixelRatio = 3;
      Api.i.token = 'uji';
      await t.pumpWidget(ChangeNotifierProvider(
        create: (_) => Sesi()..siap = true..peran = 'customer'..profil = {'id': 5, 'nama': 'Rani'},
        child: MaterialApp(debugShowCheckedModeBanner: false, theme: temaTemanCerita(), home: const DetailTalent(id: 389)),
      ));
      for (var n = 0; n < 6; n++) { await t.pump(const Duration(milliseconds: 100)); }
      await expectLater(find.byType(MaterialApp), matchesGoldenFile('goldens/profil_atas.png'));
      await t.drag(find.byType(CustomScrollView), const Offset(0, -700));
      await t.pump(const Duration(milliseconds: 300));
      await expectLater(find.byType(MaterialApp), matchesGoldenFile('goldens/profil_bawah.png'));
      await t.pumpWidget(const SizedBox());
    }, () => MockClient((r) async => http.Response(jsonEncode(asli), 200, headers: {'content-type': 'application/json'})));
  });
}
