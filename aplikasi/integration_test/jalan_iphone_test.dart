import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:integration_test/integration_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:temancerita/api.dart';
import 'package:temancerita/main.dart' as aplikasi;

/// Menjalankan aplikasi di simulator iPhone dengan server contoh
/// (ios/uji/server_contoh.py) dan meminta server itu memotret tiap layar.
void main() {
  IntegrationTestWidgetsFlutterBinding.ensureInitialized();

  testWidgets('jalan-jalan versi App Store', (t) async {
    expect(tokoApple, isTrue, reason: 'Build iPhone wajib memakai --dart-define=TOKO=appstore');
    expect(situs, 'http://127.0.0.1:8099', reason: 'Uji ini tidak boleh memakai server asli');

    Future<void> tunggu(double detik) async {
      for (var n = 0; n < detik * 10; n++) {
        await t.pump(const Duration(milliseconds: 100));
      }
    }

    Future<void> potret(String nama) async {
      await tunggu(1.5);
      /* Server contoh memotret simulator, lalu baru menjawab. */
      await http.get(Uri.parse('$situs/potret/$nama'));
    }

    await aplikasi.main();
    await tunggu(5);
    await potret('1-kenalan');
    final lewati = find.text('Lewati');
    expect(lewati, findsOneWidget);
    await t.tap(lewati);
    await tunggu(3);

    expect(find.text('Nadira, 24'), findsWidgets);
    expect(find.text('Perempuan'), findsNothing);
    await potret('2-beranda');

    await t.tap(find.text('Filter'));
    await tunggu(1);
    expect(find.text('Topik obrolan'), findsOneWidget);
    expect(find.text('Umur'), findsNothing);
    expect(find.text('Video Call'), findsNothing);
    await potret('3-filter');
    await t.tap(find.text('Filter'));
    await tunggu(1);

    await t.tap(find.text('Nadira, 24').first);
    await tunggu(3);
    await potret('4-profil');
    await t.tap(find.byIcon(Icons.arrow_back_rounded).first);
    await tunggu(2);

    await t.tap(find.text('Akun').last);
    await tunggu(2);
    await t.tap(find.text('Masuk atau daftar'));
    await tunggu(3);
    expect(find.text('Lanjutkan dengan Apple'), findsOneWidget);
    expect(find.text('Lanjutkan dengan Facebook'), findsNothing);
    await potret('5-masuk');

    await t.enterText(find.widgetWithText(TextField, 'Email'), 'contoh@contoh.id');
    await t.enterText(find.widgetWithText(TextField, 'Kata sandi'), 'contoh-saja');
    FocusManager.instance.primaryFocus?.unfocus();
    await tunggu(1);
    await t.ensureVisible(find.widgetWithText(FilledButton, 'Masuk'));
    await t.tap(find.widgetWithText(FilledButton, 'Masuk'));
    await tunggu(4);
    await t.tap(find.text('Akun').last);
    await tunggu(2);
    await potret('6-akun');
    await t.tap(find.text('Dompet Saldo').first);
    await tunggu(5);
    await potret('7-dompet');
  }, timeout: const Timeout(Duration(minutes: 6)));
}
