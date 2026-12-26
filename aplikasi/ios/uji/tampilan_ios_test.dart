import 'package:flutter_test/flutter_test.dart';
import 'package:in_app_purchase_platform_interface/in_app_purchase_platform_interface.dart';
import 'package:material_ui/material_ui.dart';
import 'package:temancerita/api.dart';
import 'package:temancerita/beli_apple.dart';
import 'package:temancerita/layar/beranda.dart';
import 'package:temancerita/layar/dompet.dart';
import 'package:temancerita/tema.dart';

import '../../test/tampilan_test.dart' show muatFont, bungkus;

/// flutter test --dart-define=TOKO=appstore ios/uji/tampilan_ios_test.dart
void main() {
  setUpAll(muatFont);
  const talent = {
    'id': 1, 'nama': 'Nadira', 'umur': 24, 'kota': 'Bandung', 'foto': null, 'minat': 'Film', 'hobi': 'film lama, kucing, dan drama kantor',
    'online': true, 'terverifikasi': true, 'order_selesai': 21, 'jumlah_rating': 2, 'rating': 4.9, 'tarif_mulai_teks': 'Rp25.000/jam', 'jadwal_teks': '',
    'contoh_suara': {'id': 1, 'durasi': 18},
  };

  testWidgets('kartu teman dan isi saldo Apple', (t) async {
    expect(tokoApple, isTrue);
    t.view.physicalSize = const Size(1179, 2556);
    t.view.devicePixelRatio = 3;
    ProductDetails p(int n, String harga) => ProductDetails(id: 'saldo_${n}rb', title: 'Saldo', description: '', price: harga, rawPrice: 1, currencyCode: 'IDR');
    await t.pumpWidget(bungkus(Scaffold(
      backgroundColor: W.latar,
      body: SafeArea(
        child: ListView(padding: const EdgeInsets.all(16), children: [
          SizedBox(
            height: 300,
            child: Row(children: [
              const Expanded(child: KartuTalent(t: talent)),
              const SizedBox(width: 12),
              Expanded(child: KartuTalent(t: {...talent, 'id': 2, 'nama': 'Salsa dengan nama yang panjang sekali', 'online': false, 'jadwal_teks': 'Sen-Jum 20.00-02.00', 'order_selesai': 0, 'jumlah_rating': 0, 'rating': 0, 'terverifikasi': false})),
            ]),
          ),
          const SizedBox(height: 24),
          IsiApple(
            info: const {'akun': 'x', 'produk': []},
            masuk: (_) {},
            muat: () async => [PaketSaldo(p(25, 'Rp 35.000'), 25000), PaketSaldo(p(50, 'Rp 65.000'), 50000), PaketSaldo(p(100, 'Rp 129.000'), 100000)],
          ),
        ]),
      ),
    )));
    await t.pump(const Duration(milliseconds: 500));
    await t.tap(find.text('Saldo Rp50.000'));
    await t.pump(const Duration(milliseconds: 400));
    expect(find.text('Beli · Rp 65.000'), findsOneWidget);
    await t.pump(const Duration(seconds: 1));
    await expectLater(find.byType(MaterialApp), matchesGoldenFile('/tmp/ios-kartu.png'));
  });
}
