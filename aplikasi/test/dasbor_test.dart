import 'dart:convert';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';
import 'package:temancerita/api.dart';
import 'package:temancerita/layar/akun.dart';
import 'package:temancerita/layar/beranda.dart';
import 'package:temancerita/layar/talent.dart';
import 'package:temancerita/layar/talent_dasbor.dart';
import 'package:temancerita/sesi.dart';
import 'package:temancerita/tema.dart';

import 'tampilan_test.dart' show muatFont;

final _ringkasan = {
  'profil': {'id': 7, 'nama': 'Angelika', 'email': 'angel@contoh.id', 'umur': 22, 'foto': null, 'kota': 'Tangerang', 'ktp_status': 'terverifikasi', 'terverifikasi': true, 'bio': 'setiap cerita itu punya maknanya sendiri.', 'hobi': 'Baca buku', 'catatan_jadwal': 'chat dulu ya'},
  'online': {'mode': 'otomatis', 'sekarang': true},
  'nyawa': {'sisa': 2, 'maks': 3, 'ditangguhkan': false},
  'langkah': [
    {'kode': 'rekening', 'judul': 'Simpan rekening pencairan', 'isi': 'Tanpa rekening, saldo belum bisa ditarik.'},
  ],
  'statistik': {'order_total': 14, 'order_aktif': 1, 'order_selesai': 9, 'order_batal': 1, 'order_baru': 2, 'bersih_bulan': 162500, 'bersih_total': 812000, 'jam_total': 21.5},
  'rating': {'nilai': 4.8, 'jumlah': 3},
  'bulanan': [
    {'label': 'Jul 26', 'sesi': 0, 'bersih': 0}, {'label': 'Agu 26', 'sesi': 1, 'bersih': 32500}, {'label': 'Sep 26', 'sesi': 2, 'bersih': 81250},
    {'label': 'Okt 26', 'sesi': 3, 'bersih': 195000}, {'label': 'Nov 26', 'sesi': 2, 'bersih': 340750}, {'label': 'Des 26', 'sesi': 1, 'bersih': 162500},
  ],
  'level': {'nama': 'Silver', 'warna': '#C0C8D8', 'bagian': 65, 'berikut': 'Gold', 'progres': 42, 'kurang_omzet': 580000},
  'saldo': {'tersedia': 487500, 'diperoleh': 812000, 'dibayar': 324500, 'ditahan': 0, 'sesi': 9, 'omzet': 1249000, 'menunggu': null},
  'ulasan': [
    {'nama': 'T**o', 'rating': 5, 'komentar': 'Aku nyaman banget ngobrol sama kak Angel.', 'layanan': 'Chat'},
  ],
  'jadwal': [
    {'hari': 1, 'label': 'Senin', 'mulai': '13:00', 'selesai': '23:00'}, {'hari': 6, 'label': 'Sabtu', 'mulai': '13:00', 'selesai': '22:00'},
  ],
  'tarif': [
    {'kode': 'chat', 'label': 'Chat', 'aktif': true, 'satuan': 'jam', 'tarif': null, 'bawaan': 25000, 'min': 5000, 'maks': 1000000},
    {'kode': 'voice_call', 'label': 'Voice Call', 'aktif': true, 'satuan': 'jam', 'tarif': 30000, 'bawaan': 25000, 'min': 5000, 'maks': 1000000},
    {'kode': 'reminder', 'label': 'Reminder', 'aktif': false, 'satuan': 'sesi', 'tarif': null, 'bawaan': 25000, 'min': 5000, 'maks': 1000000},
  ],
  'profil_publik': 'https://temanceritaa.com/t/angelika',
};

final _saldo = {
  'saldo': _ringkasan['saldo'],
  'metode': ['BCA', 'DANA'],
  'riwayat': [
    {'id': 3, 'jumlah': 324500, 'status': 'dibayar', 'created_at': '2026-11-20 10:00:00'},
  ],
  'rekening': {'terkunci': true, 'metode': 'DANA', 'nomor': '0812****21', 'atas_nama': 'Angelika'},
};

final _custRing = {
  'hitung': {'awaiting_payment': 1, 'pending': 1, 'completed': 6, 'cancelled': 0},
  'belum_bayar': [
    {'id': 51, 'talent_id': 7, 'talent_nama': 'Angelika', 'talent_foto': null, 'layanan_label': 'Voice Call', 'durasi_menit': 60, 'total': 25000},
  ],
  'belum_rating': [
    {'id': 44, 'talent_id': 9, 'talent_nama': 'Dhanti', 'talent_foto': null, 'layanan_label': 'Sleep Call', 'durasi_menit': 120, 'total': 50000},
  ],
  'terakhir': {'id': 44, 'talent_id': 9, 'talent_nama': 'Dhanti', 'talent_foto': null, 'layanan_label': 'Sleep Call'},
  'level': {'nama': 'Setia', 'warna': '#4A7FD8', 'diskon': 3, 'berikut': 'VIP', 'progres': 35, 'kurang_belanja': 1300000},
  'saldo': {'tersedia': 120000, 'ditahan': 0},
};

MockClient _klien() => MockClient((r) async {
      final j = r.url.path.replaceFirst('/api/', '');
      Object data = {};
      if (j == 'akun/ringkasan') data = _ringkasan;
      if (j == 'akun/saldo') data = _saldo;
      if (j == 'customer/ringkasan') data = _custRing;
      if (j == 'talent/389') {
        final d = jsonDecode(File('/tmp/t389.json').readAsStringSync())['data'] as Map;
        (d['talent'] as Map)['foto'] = null;
        data = d;
      }
      if (j == 'talent') {
        final t = (jsonDecode(File('/tmp/t389.json').readAsStringSync())['data']['talent'] as Map)..['foto'] = null;
        data = {'total': 2, 'talent': [t, {...t, 'id': 2, 'nama': 'Dhanti', 'jumlah_rating': 0}]};
      }
      return http.Response(jsonEncode({'ok': true, 'data': data}), 200, headers: {'content-type': 'application/json'});
    });

Future<void> _foto(WidgetTester t, Widget w, String peran, String berkas, {Future<void> Function()? lalu}) async {
  await http.runWithClient(() async {
    t.view.physicalSize = const Size(1170, 2532);
    t.view.devicePixelRatio = 3;
    Api.i.token = 'uji';
    await t.pumpWidget(ChangeNotifierProvider(
      create: (_) => Sesi()..siap = true..peran = peran..profil = {'id': 5, 'nama': peran == 'talent' ? 'Angelika' : 'Rani Putri', 'email': 'rani@contoh.id'},
      child: MaterialApp(debugShowCheckedModeBanner: false, theme: temaTemanCerita(), home: w),
    ));
    for (var n = 0; n < 6; n++) { await t.pump(const Duration(milliseconds: 100)); }
    if (lalu != null) await lalu();
    await expectLater(find.byType(MaterialApp), matchesGoldenFile(berkas));
    await t.pumpWidget(const SizedBox());
    await t.pump(const Duration(seconds: 1));
  }, _klien);
}

void main() {
  setUpAll(muatFont);
  testWidgets('talent beranda', (t) => _foto(t, const TalentDasbor(), 'talent', 'goldens/d_talent1.png'));
  testWidgets('talent beranda bawah', (t) => _foto(t, const TalentDasbor(), 'talent', 'goldens/d_talent1b.png', lalu: () async {
        await t.drag(find.byType(ListView).first, const Offset(0, -900));
        await t.pump(const Duration(milliseconds: 400));
      }));
  testWidgets('talent saldo', (t) => _foto(t, const TalentDasbor(), 'talent', 'goldens/d_talent2.png', lalu: () async {
        await t.tap(find.text('Saldo'));
        for (var n = 0; n < 8; n++) { await t.pump(const Duration(milliseconds: 100)); }
      }));
  testWidgets('talent layanan', (t) => _foto(t, const TalentDasbor(), 'talent', 'goldens/d_talent3.png', lalu: () async {
        await t.tap(find.text('Layanan & Jadwal'));
        for (var n = 0; n < 8; n++) { await t.pump(const Duration(milliseconds: 100)); }
      }));
  testWidgets('customer akun', (t) => _foto(t, const LayarAkun(), 'customer', 'goldens/d_cust.png'));
  testWidgets('beranda filter', (t) => _foto(t, const Scaffold(body: Beranda()), 'customer', 'goldens/d_beranda.png'));
  testWidgets('beranda filter dipilih', (t) => _foto(t, const Scaffold(body: Beranda()), 'customer', 'goldens/d_beranda2.png', lalu: () async {
        await t.tap(find.text('Filter'));
        for (var n = 0; n < 4; n++) { await t.pump(const Duration(milliseconds: 100)); }
        await t.tap(find.textContaining('Sleep Call').first);
        await t.tap(find.textContaining('Perempuan').first);
        await t.tap(find.text('23–27'));
        for (var n = 0; n < 8; n++) { await t.pump(const Duration(milliseconds: 100)); }
      }));
  testWidgets('profil talent', (t) => _foto(t, const DetailTalent(id: 389), 'customer', 'goldens/d_profil.png', lalu: () async {
        await t.drag(find.byType(CustomScrollView), const Offset(0, -760));
        await t.pump(const Duration(milliseconds: 400));
        await t.pump(const Duration(milliseconds: 300));
      }));
}
