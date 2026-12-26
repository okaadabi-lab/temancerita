import 'dart:async';

import 'package:flutter/services.dart';
import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';

import 'layar/akun.dart';
import 'layar/kenalan.dart';
import 'layar/kunci_uji.dart';
import 'layar/beranda.dart';
import 'layar/chat.dart';
import 'layar/panggilan.dart';
import 'layar/pesanan.dart';
import 'layar/ruang_chat.dart';
import 'layar/status.dart';
import 'layar/talent_dasbor.dart';
import 'api.dart';
import 'beli_apple.dart';
import 'notif.dart';
import 'penjaga.dart';
import 'sesi.dart';
import 'tema.dart';

final navigator = GlobalKey<NavigatorState>();

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();
  /* Galat yang tidak tertangani dilaporkan ke server (Admin -> Galat aplikasi). */
  Penjaga.i.pasang();
  Api.i.saatUsang = () => Penjaga.i.usang(navigator.currentState);
  await Notif.i.mulai();
  SystemChrome.setSystemUIOverlayStyle(const SystemUiOverlayStyle(
    statusBarColor: Colors.transparent,
    statusBarIconBrightness: Brightness.light,
    systemNavigationBarColor: Color(0xFF0E1838),
    systemNavigationBarIconBrightness: Brightness.light,
  ));
  final sesi = Sesi();
  /* Build uji: kunci situs uji harus ada sebelum memanggil server. */
  if (situsUji) Api.i.kunciUji = await GerbangUji.muatKunci();
  runApp(ChangeNotifierProvider.value(value: sesi, child: const AplikasiTemanCerita()));
  if (!situsUji || Api.i.kunciUji != null) sesi.muat();
  /* Wajib update atau anjuran update, setelah layar pertama tampil. */
  WidgetsBinding.instance.addPostFrameCallback((_) {
    Future.delayed(const Duration(seconds: 2), () => Penjaga.i.cekVersi(navigator.currentState));
  });
}

class AplikasiTemanCerita extends StatelessWidget {
  const AplikasiTemanCerita({super.key});
  @override
  Widget build(BuildContext context) {
    return MaterialApp(
      title: 'TemanCerita',
      navigatorKey: navigator,
      debugShowCheckedModeBanner: false,
      theme: temaTemanCerita(),
      builder: situsUji ? (_, w) => Banner(message: 'UJI', location: BannerLocation.topEnd, color: const Color(0xFFF5A524), child: w!) : null,
      home: situsUji ? const GerbangUji(anak: _Beranda()) : const _Beranda(),
    );
  }
}

class _Beranda extends StatelessWidget {
  const _Beranda();
  @override
  Widget build(BuildContext context) {
    return Consumer<Sesi>(
      builder: (_, s, _) => !s.siap
          ? const _Pembuka()
          : !s.kenalan
          ? LayarKenalan(selesai: s.selesaiKenalan)
          : Cangkang(key: ValueKey(s.peran ?? 'tamu')),
    );
  }
}

class _Pembuka extends StatelessWidget {
  const _Pembuka();
  @override
  Widget build(BuildContext context) {
    return Scaffold(
      body: Center(
        child: Column(mainAxisSize: MainAxisSize.min, children: [
          Container(
            width: 84,
            height: 84,
            alignment: Alignment.center,
            decoration: BoxDecoration(color: W.navy, borderRadius: BorderRadius.circular(24)),
            child: const Text('tc', style: TextStyle(fontSize: 38, fontWeight: FontWeight.w800, letterSpacing: -1)),
          ),
          const SizedBox(height: 18),
          const Text('TemanCerita', style: TextStyle(fontFamily: 'DMSerif', fontSize: 26)),
        ]),
      ),
    );
  }
}

/// Lima menu utama. Talent melihat Dashboard & Order masuk; customer dan
/// tamu melihat Beranda (cari talent) & Pesanan.
class Cangkang extends StatefulWidget {
  const Cangkang({super.key});
  static void keTab(BuildContext c, int i) => c.findAncestorStateOfType<_CangkangState>()?.pilih(i);
  @override
  State<Cangkang> createState() => _CangkangState();
}

class _CangkangState extends State<Cangkang> with WidgetsBindingObserver {
  int i = 0;
  final _dibuka = <int>{0};
  Timer? _dering;
  Timer? _hitung;
  void Function()? _saatMasuk;
  bool _depan = true;
  void pilih(int n) {
    setState(() {
      i = n;
      _dibuka.add(n);
    });
    /* Membuka tab Chat/Pesanan: angkanya disegarkan sebentar lagi, setelah
       layar itu menandai pesan sebagai sudah dibaca. */
    if (n == 2 || n == 3) Future.delayed(const Duration(seconds: 3), () => mounted ? context.read<Sesi>().segarkanHitung() : null);
  }

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    Notif.i.saatData = _data;
    if (context.read<Sesi>().masuk) {
      Notif.i.daftarkan();
      /* iPhone: terima pembelian saldo yang belum tuntas dari App Store. */
      if (context.read<Sesi>().customer) BeliApple.i.mulai();
      /* Panggilan masuk saat aplikasi terbuka: ditanyakan tiap 4 detik,
         karena notifikasi Firebase tidak selalu muncul di depan layar. */
      _dering = Timer.periodic(const Duration(seconds: 4), (_) => _cekDering());
      /* Angka di tab Chat dan Pesanan: tiap 20 detik, saat ada notifikasi
         masuk, dan saat aplikasi kembali dibuka. */
      final sesi = context.read<Sesi>();
      sesi.segarkanHitung();
      _hitung = Timer.periodic(const Duration(seconds: 20), (_) {
        if (_depan) sesi.segarkanHitung();
      });
      Notif.i.saatMasuk = _saatMasuk = sesi.segarkanHitung;
      Notif.i.pembuka().then((d) {
        if (d != null && d.isNotEmpty) _data(d, diketuk: true);
      });
    }
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    _dering?.cancel();
    _hitung?.cancel();
    /* Saat ganti akun, Cangkang baru sudah dibuat sebelum yang lama dibuang:
       jangan hapus pengait milik Cangkang baru. */
    if (identical(Notif.i.saatMasuk, _saatMasuk)) Notif.i.saatMasuk = null;
    super.dispose();
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState s) {
    _depan = s == AppLifecycleState.resumed;
    if (_depan) {
      _cekDering();
      if (mounted) context.read<Sesi>().segarkanHitung();
    }
  }

  Future<void> _cekDering() async {
    if (!_depan || LayarPanggilan.terbuka != null || !mounted || !context.read<Sesi>().masuk) return;
    try {
      final d = await Api.i.get('sesi/masuk');
      if (!mounted) return;
      final p = d['panggilan'] as Map?;
      final c = navigator.currentContext;
      if (p == null || c == null || LayarPanggilan.terbuka != null) return;
      LayarPanggilan.buka(c,
          orderId: (p['order_id'] as num).toInt(),
          panggilanId: (p['id'] as num).toInt(),
          jenis: '${p['jenis']}',
          masuk: true,
          lawan: (p['lawan'] as Map).cast<String, dynamic>());
    } catch (_) {}
  }

  /// Notifikasi diketuk, atau panggilan masuk saat aplikasi terbuka.
  void _data(Map<String, dynamic> d, {required bool diketuk}) {
    final jenis = '${d['jenis'] ?? ''}';
    final orderId = int.tryParse('${d['order_id'] ?? ''}');
    final c = navigator.currentContext;
    if (jenis == 'panggilan') {
      /* Tombol "Angkat" di layar dering: layar panggilan langsung menerima. */
      final pid = int.tryParse('${d['panggilan_id'] ?? ''}');
      if (d['aksi'] == 'angkat' && pid != null) LayarPanggilan.angkatSegera.value = pid;
      _cekDering();
    } else if (diketuk && jenis == 'chat' && orderId != null && c != null) {
      RuangChat.buka(c, orderId);
    } else if (diketuk && jenis == 'booking') {
      /* Talent: kartu Terima/Tolak booking ada paling atas di Dashboard.
         Customer: status booking ada di Pesanan. */
      pilih(context.read<Sesi>().talent ? 0 : 3);
    } else if (diketuk && (jenis == 'sesi' || jenis == 'order')) {
      pilih(3);
    } else if (diketuk && jenis == 'ulasan') {
      pilih(0);
    } else if (diketuk && jenis == 'saldo') {
      pilih(0);
    }
  }

  @override
  Widget build(BuildContext context) {
    final s = context.watch<Sesi>();
    final halaman = <Widget>[
      s.talent ? const TalentDasbor() : const Beranda(),
      const LayarStatus(),
      const LayarChat(),
      s.talent
          ? const OrderMasuk()
          : LayarPesanan(key: ValueKey((s.masuk, s.profil?['id']))),
      const LayarAkun(),
    ];
    return PopScope(
      canPop: i == 0,
      onPopInvokedWithResult: (sudah, _) {
        if (!sudah) pilih(0);
      },
      child: Scaffold(
        body: IndexedStack(
          index: i,
          children: [for (var n = 0; n < halaman.length; n++) _dibuka.contains(n) ? halaman[n] : const SizedBox.shrink()],
        ),
        bottomNavigationBar: NavigationBar(
          selectedIndex: i,
          onDestinationSelected: pilih,
          destinations: [
            NavigationDestination(
              icon: Icon(s.talent ? Icons.space_dashboard_outlined : Icons.home_outlined),
              selectedIcon: Icon(s.talent ? Icons.space_dashboard_rounded : Icons.home_rounded),
              label: s.talent ? 'Dashboard' : 'Beranda',
            ),
            const NavigationDestination(icon: Icon(Icons.motion_photos_on_outlined), selectedIcon: Icon(Icons.motion_photos_on_rounded), label: 'Status'),
            NavigationDestination(
              icon: _Angka(s.hitungChat, const Icon(Icons.chat_bubble_outline_rounded)),
              selectedIcon: _Angka(s.hitungChat, const Icon(Icons.chat_bubble_rounded)),
              label: 'Chat',
            ),
            NavigationDestination(
              icon: _Angka(s.hitungPesanan, const Icon(Icons.receipt_long_outlined)),
              selectedIcon: _Angka(s.hitungPesanan, const Icon(Icons.receipt_long_rounded)),
              label: s.talent ? 'Order' : 'Pesanan',
            ),
            const NavigationDestination(icon: Icon(Icons.person_outline_rounded), selectedIcon: Icon(Icons.person_rounded), label: 'Akun'),
          ],
        ),
      ),
    );
  }
}

/// Bulatan merah berangka di ikon tab, seperti aplikasi chat lain.
class _Angka extends StatelessWidget {
  const _Angka(this.n, this.ikon);
  final int n;
  final Widget ikon;
  @override
  Widget build(BuildContext context) => n <= 0
      ? ikon
      : Badge(
          label: Text(n > 99 ? '99+' : '$n', style: const TextStyle(fontSize: 10.5, fontWeight: FontWeight.w800, color: Colors.white)),
          backgroundColor: const Color(0xFFE5484D),
          child: ikon,
        );
}
