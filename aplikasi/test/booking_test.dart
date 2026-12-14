import 'dart:convert';

import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';
import 'package:temancerita/api.dart';
import 'package:temancerita/layar/booking.dart';
import 'package:temancerita/layar/talent.dart';
import 'package:temancerita/layar/talent_dasbor.dart';
import 'package:temancerita/sesi.dart';
import 'package:temancerita/tema.dart';

import 'tampilan_test.dart' show muatFont;

final _talent = {
  'id': 7,
  'nama': 'Angelika Putri',
  'paket': [
    {
      'kode': 'voice_call',
      'label': 'Voice Call',
      'durasi': [
        {'menit': 60, 'label': '1 jam', 'harga': 30000},
        {'menit': 120, 'label': '2 jam', 'harga': 60000},
      ],
    },
    {
      'kode': 'pacar_virtual',
      'label': 'Pacar Virtual',
      'durasi': [
        {'menit': 1440, 'label': '1 hari', 'harga': 50000},
      ],
    },
  ],
};

String _tgl(int tambah) {
  final t = DateTime(2026, 12, 10).add(Duration(days: tambah));
  return '${t.year}-${t.month.toString().padLeft(2, '0')}-${t.day.toString().padLeft(2, '0')}';
}

final _booking = {
  'tahap': 'menunggu_talent',
  'ruang_buka': '2026-12-14T19:50:00+07:00',
  'refund': null,
  'mulai': '2026-12-14T20:00:00+07:00',
  'selesai': '2026-12-14T21:00:00+07:00',
  'ringkas': 'Sen 14 Des, 20:00-21:00 (Voice Call)',
  'status': 'menunggu',
  'status_label': 'Menunggu konfirmasi talent',
  'batas_jawab': '2026-12-10T15:22:00+07:00',
  'alasan': '',
  'ruang': {'boleh': false, 'pesan': 'Booking ini belum dikonfirmasi talent.'},
};

http.Response _jawab(Object data) => http.Response(jsonEncode({'ok': true, 'data': data}), 200, headers: {'content-type': 'application/json; charset=utf-8'});

final _klien = MockClient((r) async {
  final rute = r.url.path;
  if (rute.endsWith('/talent/7/slot')) {
    if (r.url.queryParameters['tanggal'] != null) {
      return _jawab({'tanggal': r.url.queryParameters['tanggal'], 'slot': ['19:00', '19:30', '20:00', '22:30', '23:00']});
    }
    return _jawab({
      'hari': [for (var i = 0; i <= 14; i++) {'tanggal': _tgl(i), 'jumlah': i == 2 ? 0 : 12}],
      'aturan': 'Booking minimal 2 jam dari sekarang, paling jauh 14 hari. Talent punya 1 jam untuk menerima setelah pembayaran dikonfirmasi. Kalau ditolak atau tidak dijawab, uangmu otomatis masuk ke Dompet Saldo. Booking yang sudah dibayar tidak bisa dibatalkan.',
    });
  }
  if (rute.endsWith('/akun/order')) {
    return _jawab({
      'order': [
        {'id': 20, 'customer_nama': 'Rani', 'durasi_menit': 60, 'total': 30000, 'bagian_talent': 19500, 'status': 'pending', 'status_label': 'Menunggu konfirmasi talent', 'layanan': 'voice_call', 'layanan_label': 'Voice Call', 'booking': _booking},
        {
          'id': 13,
          'customer_nama': 'Dimas',
          'durasi_menit': 30,
          'total': 15000,
          'bagian_talent': 9750,
          'status': 'pending',
          'status_label': 'Dikonfirmasi',
          'layanan': 'chat',
          'layanan_label': 'Chat',
          'booking': {..._booking, 'ringkas': 'Jum 11 Des, 21:30-22:00 (Chat)', 'status': 'dikonfirmasi', 'status_label': 'Dikonfirmasi'},
        },
        {'id': 9, 'customer_nama': 'Sinta', 'durasi_menit': 60, 'total': 25000, 'bagian_talent': 16250, 'status': 'pending', 'status_label': 'Sudah dibayar, menunggu sesi', 'layanan': 'chat', 'layanan_label': 'Chat', 'booking': null},
      ],
    });
  }
  return http.Response('{}', 404);
});

Widget _app(Widget anak, String peran) => ChangeNotifierProvider(
  create: (_) => Sesi()
    ..siap = true
    ..peran = peran
    ..profil = {'id': 5, 'nama': 'Rani'},
  child: MaterialApp(debugShowCheckedModeBanner: false, theme: temaTemanCerita(), home: anak),
);

void main() {
  setUpAll(muatFont);

  testWidgets('lembar pesan: jadwalkan', (t) async {
    await http.runWithClient(() async {
      t.view.physicalSize = const Size(1170, 2532);
      t.view.devicePixelRatio = 3;
      Api.i.token = 'uji';
      await t.pumpWidget(_app(Scaffold(body: Align(alignment: Alignment.bottomCenter, child: Material(child: LembarPesan(t: _talent)))), 'customer'));
      await t.pump();
      expect(find.text('Jadwalkan'), findsOneWidget);
      await t.tap(find.text('Jadwalkan'));
      for (var n = 0; n < 5; n++) {
        await t.pump(const Duration(milliseconds: 100));
      }
      await t.tap(find.textContaining('11 Des'));
      for (var n = 0; n < 5; n++) {
        await t.pump(const Duration(milliseconds: 100));
      }
      await t.tap(find.text('20:00'));
      for (var n = 0; n < 6; n++) {
        await t.pump(const Duration(milliseconds: 100));
      }
      expect(find.text('Booking 20:00'), findsOneWidget);
      await expectLater(find.byType(MaterialApp), matchesGoldenFile('golden/booking_lembar.png'));
      /* Pacar virtual tidak bisa dibooking: pilihan Jadwalkan hilang. */
      await t.tap(find.text('Pacar Virtual'));
      await t.pump(const Duration(milliseconds: 200));
      expect(find.text('Jadwalkan'), findsNothing);
      expect(find.text('Buat pesanan'), findsOneWidget);
      await t.pumpWidget(const SizedBox());
    }, () => _klien);
  });

  testWidgets('kartu booking customer', (t) async {
    t.view.physicalSize = const Size(1170, 4200);
    t.view.devicePixelRatio = 3;
    await t.pumpWidget(_app(
      Scaffold(
        body: ListView(padding: const EdgeInsets.all(16), children: [
          KartuJawabBooking(daftar: [
            {'id': 20, 'customer_nama': 'Rani', 'booking': _booking},
          ], segarkan: () async {}),
          KartuBooking(booking: _booking, total: 30000),
          const SizedBox(height: 12),
          KartuBooking(booking: {..._booking, 'status': '', 'tahap': 'bukti_diperiksa', 'status_label': 'Bukti sedang diperiksa'}, total: 30000),
          const SizedBox(height: 12),
          KartuBooking(
            booking: {..._booking, 'status': 'dikonfirmasi', 'tahap': 'dikonfirmasi', 'status_label': 'Dikonfirmasi', 'ruang': {'boleh': false, 'pesan': 'Sesi mulai pukul 20.00 WIB. Ruang ngobrol dibuka pukul 19.50 WIB.'}},
            total: 30000,
            bukaChat: () {},
          ),
          const SizedBox(height: 12),
          KartuBooking(
            booking: {..._booking, 'status': 'ditolak', 'tahap': 'ditolak', 'status_label': 'Ditolak talent, uang ke saldo', 'alasan': 'ada kuliah', 'refund': {'jumlah': 30000, 'ke': 'saldo', 'pada': '2026-12-10T15:02:00+07:00'}},
            total: 30000,
          ),
        ]),
      ),
      'customer',
    ));
    await t.pump();
    await expectLater(find.byType(MaterialApp), matchesGoldenFile('golden/booking_kartu.png'));
  });

  testWidgets('order masuk talent: terima / tolak', (t) async {
    await http.runWithClient(() async {
      t.view.physicalSize = const Size(1170, 2532);
      t.view.devicePixelRatio = 3;
      Api.i.token = 'uji';
      await t.pumpWidget(_app(const OrderMasuk(), 'talent'));
      for (var n = 0; n < 6; n++) {
        await t.pump(const Duration(milliseconds: 100));
      }
      expect(find.text('Terima'), findsOneWidget);
      expect(find.text('Tolak'), findsOneWidget);
      expect(find.textContaining('15.22 WIB'), findsOneWidget);
      await expectLater(find.byType(MaterialApp), matchesGoldenFile('golden/booking_talent.png'));
      await t.pumpWidget(const SizedBox());
    }, () => _klien);
  });
}
