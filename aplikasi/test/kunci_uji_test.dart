import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:temancerita/api.dart';
import 'package:temancerita/layar/kunci_uji.dart';

import 'tampilan_test.dart' show muatFont, bungkus;

void main() {
  setUpAll(muatFont);
  testWidgets('gerbang situs uji', (t) async {
    t.view.physicalSize = const Size(1170, 2340);
    t.view.devicePixelRatio = 3;
    Api.i.kunciUji = null;
    await t.pumpWidget(bungkus(const GerbangUji(anak: Text('isi'))));
    await t.pumpAndSettle();
    expect(find.text('Kunci situs uji'), findsOneWidget);
    expect(find.text('isi'), findsNothing);
    await expectLater(find.byType(GerbangUji), matchesGoldenFile('golden/kunci_uji.png'));
    Api.i.kunciUji = 'x';
    await t.pumpWidget(bungkus(const GerbangUji(anak: Text('isi'))));
    expect(find.text('isi'), findsOneWidget);
    Api.i.kunciUji = null;
  });
}
