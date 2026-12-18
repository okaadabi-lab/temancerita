import 'package:flutter/services.dart';
import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';
import 'package:share_plus/share_plus.dart';
import 'package:url_launcher/url_launcher.dart';

import '../api.dart';
import '../komponen.dart';
import '../main.dart';
import '../sesi.dart';
import '../tema.dart';
import 'booking.dart';
import 'contoh_suara.dart';
import 'galeri.dart';
import 'lapor.dart';
import 'ruang_chat.dart';
import 'order_detail.dart';

num _n(Object? v) => v is num ? v : (num.tryParse('$v') ?? 0);

/// Dashboard talent, isinya sama dengan dashboard di website:
/// Beranda, Saldo, Layanan & Jadwal, dan Profil. Order ada di tab bawah sendiri.
class TalentDasbor extends StatefulWidget {
  const TalentDasbor({super.key});
  @override
  State<TalentDasbor> createState() => _TalentDasborState();
}

class _TalentDasborState extends State<TalentDasbor> {
  Map<String, dynamic>? d;
  Object? galat;

  @override
  void initState() {
    super.initState();
    _muat();
  }

  Future<void> _muat() async {
    try {
      final x = await Api.i.get('akun/ringkasan');
      if (!mounted) return;
      setState(() {
        d = x;
        galat = null;
      });
    } catch (e) {
      if (mounted) setState(() => galat = e);
    }
  }

  String get _sapa {
    final j = DateTime.now().hour;
    if (j < 4 || j >= 19) return 'Selamat malam';
    if (j < 11) return 'Selamat pagi';
    if (j < 15) return 'Selamat siang';
    return 'Selamat sore';
  }

  @override
  Widget build(BuildContext context) {
    final s = context.watch<Sesi>();
    final x = d;
    return DefaultTabController(
      length: 4,
      child: Scaffold(
        appBar: AppBar(
          toolbarHeight: 66,
          title: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text(_sapa, style: const TextStyle(fontFamily: 'DMSans', fontSize: 13, color: W.redup, fontWeight: FontWeight.w700)),
            Text('Hai, ${s.nama.split(' ').first}'),
          ]),
          bottom: const PreferredSize(preferredSize: Size.fromHeight(58), child: _TabPil()),
        ),
        body: x == null
            ? (galat != null ? Kosong(judulnya: 'Dashboard belum bisa dimuat', isi: '$galat', pose: 'kaget', aksi: _muat) : const Memuat())
            : TabBarView(children: [
                _Segar(onRefresh: _muat, child: _TabBeranda(d: x, muat: _muat)),
                _Segar(onRefresh: _muat, child: _TabSaldo(d: x, muat: _muat)),
                _Segar(onRefresh: _muat, child: _TabLayanan(d: x, muat: _muat)),
                _Segar(onRefresh: _muat, child: _TabProfil(d: x, muat: _muat)),
              ]),
      ),
    );
  }
}

/// Tab berbentuk pil seperti dashboard web: satu wadah bulat, tab aktif
/// menyala putih dengan teks navy.
class _TabPil extends StatelessWidget {
  const _TabPil();
  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.fromLTRB(16, 0, 16, 10),
      child: Container(
        height: 46,
        padding: const EdgeInsets.all(4),
        decoration: BoxDecoration(color: W.permukaan, borderRadius: BorderRadius.circular(999), border: Border.all(color: W.garis)),
        child: TabBar(
          isScrollable: true,
          tabAlignment: TabAlignment.start,
          dividerColor: Colors.transparent,
          indicatorSize: TabBarIndicatorSize.tab,
          indicator: BoxDecoration(color: Colors.white, borderRadius: BorderRadius.circular(999)),
          labelColor: W.navy,
          unselectedLabelColor: W.teks2,
          labelStyle: const TextStyle(fontFamily: 'DMSans', fontWeight: FontWeight.w800, fontSize: 13.5),
          unselectedLabelStyle: const TextStyle(fontFamily: 'DMSans', fontWeight: FontWeight.w600, fontSize: 13.5),
          labelPadding: const EdgeInsets.symmetric(horizontal: 14),
          splashBorderRadius: BorderRadius.circular(999),
          tabs: const [
            Tab(height: 38, child: Row(children: [Icon(Icons.home_rounded, size: 17), SizedBox(width: 6), Text('Beranda')])),
            Tab(height: 38, child: Row(children: [Icon(Icons.account_balance_wallet_rounded, size: 17), SizedBox(width: 6), Text('Saldo')])),
            Tab(height: 38, child: Row(children: [Icon(Icons.tune_rounded, size: 17), SizedBox(width: 6), Text('Layanan & Jadwal')])),
            Tab(height: 38, child: Row(children: [Icon(Icons.person_rounded, size: 17), SizedBox(width: 6), Text('Profil')])),
          ],
        ),
      ),
    );
  }
}

class _Segar extends StatelessWidget {
  const _Segar({required this.onRefresh, required this.child});
  final Future<void> Function() onRefresh;
  final Widget child;
  @override
  Widget build(BuildContext context) => RefreshIndicator(onRefresh: onRefresh, color: W.navy, backgroundColor: Colors.white, child: child);
}

Widget _daftar(List<Widget> isi) => ListView(padding: const EdgeInsets.fromLTRB(16, 6, 16, 40), children: isi);

/// Isi muncul pelan dari bawah, bergantian sesuai urutan, supaya dashboard
/// terasa hidup waktu dibuka (meniru animasi dtMuncul di web).
class _Muncul extends StatelessWidget {
  const _Muncul({required this.urutan, required this.child});
  final int urutan;
  final Widget child;
  @override
  Widget build(BuildContext context) {
    return TweenAnimationBuilder<double>(
      tween: Tween(begin: 0, end: 1),
      duration: Duration(milliseconds: 380 + urutan * 70),
      curve: Curves.easeOutCubic,
      builder: (_, t, anak) => Opacity(
        opacity: t,
        child: Transform.translate(offset: Offset(0, (1 - t) * 14), child: anak),
      ),
      child: child,
    );
  }
}

/// Angka yang berhitung naik dari nol.
class _AngkaJalan extends StatelessWidget {
  const _AngkaJalan({required this.nilai, required this.format, required this.gaya});
  final num nilai;
  final String Function(num) format;
  final TextStyle gaya;
  @override
  Widget build(BuildContext context) {
    return TweenAnimationBuilder<double>(
      tween: Tween(begin: 0, end: nilai.toDouble()),
      duration: const Duration(milliseconds: 900),
      curve: Curves.easeOutCubic,
      builder: (_, v, _) => Text(format(v), maxLines: 1, overflow: TextOverflow.ellipsis, style: gaya),
    );
  }
}

/// Titik hijau yang berdenyut saat talent online.
class _Denyut extends StatefulWidget {
  const _Denyut({required this.nyala});
  final bool nyala;
  @override
  State<_Denyut> createState() => _DenyutState();
}

class _DenyutState extends State<_Denyut> with SingleTickerProviderStateMixin {
  late final AnimationController _a = AnimationController(vsync: this, duration: const Duration(milliseconds: 1400));

  @override
  void initState() {
    super.initState();
    if (widget.nyala) _a.repeat();
  }

  @override
  void didUpdateWidget(covariant _Denyut lama) {
    super.didUpdateWidget(lama);
    if (widget.nyala && !_a.isAnimating) _a.repeat();
    if (!widget.nyala) _a.stop();
  }

  @override
  void dispose() {
    _a.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final warna = widget.nyala ? W.hijau : W.redup;
    return SizedBox(
      width: 18,
      height: 18,
      child: AnimatedBuilder(
        animation: _a,
        builder: (_, _) => Stack(alignment: Alignment.center, children: [
          if (widget.nyala)
            Container(
              width: 8 + 10 * _a.value,
              height: 8 + 10 * _a.value,
              decoration: BoxDecoration(shape: BoxShape.circle, color: warna.withValues(alpha: (1 - _a.value) * .45)),
            ),
          Container(width: 9, height: 9, decoration: BoxDecoration(shape: BoxShape.circle, color: warna)),
        ]),
      ),
    );
  }
}

/* ── BERANDA ─────────────────────────────────────────────────────────── */

class _TabBeranda extends StatefulWidget {
  const _TabBeranda({required this.d, required this.muat});
  final Map<String, dynamic> d;
  final Future<void> Function() muat;
  @override
  State<_TabBeranda> createState() => _TabBerandaState();
}

class _TabBerandaState extends State<_TabBeranda> {
  bool sibuk = false;

  Future<void> _online(bool aktif) async {
    setState(() => sibuk = true);
    try {
      await Api.i.post('akun/status', {'aktif': aktif});
      if (mounted) kabar(context, aktif ? 'Kamu online. Customer bisa langsung memesan.' : 'Kamu offline.');
      await widget.muat();
    } catch (e) {
      if (mounted) kabar(context, e);
    } finally {
      if (mounted) setState(() => sibuk = false);
    }
  }

  void _keTab(int i) => DefaultTabController.of(context).animateTo(i);

  @override
  Widget build(BuildContext context) {
    final d = widget.d;
    final p = (d['profil'] as Map).cast<String, dynamic>();
    final st = (d['statistik'] as Map).cast<String, dynamic>();
    final nyawa = (d['nyawa'] as Map).cast<String, dynamic>();
    final lv = (d['level'] as Map).cast<String, dynamic>();
    final rating = (d['rating'] as Map).cast<String, dynamic>();
    final saldo = (d['saldo'] as Map).cast<String, dynamic>();
    final online = (d['online'] as Map).cast<String, dynamic>();
    final langkah = ((d['langkah'] as List?) ?? []).cast<Map<String, dynamic>>();
    final bulanan = ((d['bulanan'] as List?) ?? []).cast<Map<String, dynamic>>();
    final ulasan = ((d['ulasan'] as List?) ?? []).cast<Map<String, dynamic>>();
    final modeOnline = online['mode'] == 'online' || (online['mode'] == 'otomatis' && online['sekarang'] == true);
    final warnaLevel = Color(int.tryParse('FF${'${lv['warna']}'.replaceFirst('#', '')}', radix: 16) ?? 0xFFC0C8D8);
    final baru = _n(st['order_baru']).toInt();
    final ditangguhkan = nyawa['ditangguhkan'] == true;
    final jawab = ((d['booking_perlu_jawab'] as List?) ?? []).cast<Map<String, dynamic>>();
    final tautan = '${d['profil_publik'] ?? ''}';

    var n = 0;
    Widget m(Widget w) => _Muncul(urutan: n++, child: w);

    return _daftar([
      KartuJawabBooking(daftar: jawab, segarkan: widget.muat),
      m(_Pahlawan(
        p: p,
        lv: lv,
        warnaLevel: warnaLevel,
        nyawa: nyawa,
        saldo: _n(saldo['tersedia']),
        online: modeOnline,
        otomatis: online['mode'] == 'otomatis',
        sibuk: sibuk,
        ditangguhkan: ditangguhkan,
        ubahOnline: _online,
        tarik: () => _keTab(1),
      )),
      if (!modeOnline && !ditangguhkan) ...[
        const SizedBox(height: 10),
        m(_Pita(
          ikon: Icons.visibility_off_rounded,
          warna: W.emas,
          teks: 'Kamu sedang offline, profilmu tidak tampil ke customer. Nyalakan saat siap menerima order.',
        )),
      ],
      const SizedBox(height: 12),
      m(Row(children: [
        _AksiCepat(ikon: Icons.inbox_rounded, label: 'Order', titik: baru, onTap: () => Cangkang.keTab(context, 3)),
        _AksiCepat(ikon: Icons.payments_rounded, label: 'Tarik saldo', onTap: () => _keTab(1)),
        _AksiCepat(ikon: Icons.schedule_rounded, label: 'Jam aktif', onTap: () => _keTab(2)),
        _AksiCepat(ikon: Icons.ios_share_rounded, label: 'Bagikan', onTap: () => SharePlus.instance.share(ShareParams(text: 'Ngobrol bareng aku di TemanCerita: $tautan'))),
      ])),
      /* Ringkasan hari ini (18 Des 2026), dari server baru saja. */
      if (st.containsKey('order_hari_ini')) ...[
        const SizedBox(height: 12),
        m(Kartu(
          child: Row(children: [
            _Bulat(ikon: Icons.today_rounded, warna: W.aksen),
            const SizedBox(width: 12),
            Expanded(
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                const Text('Hari ini', style: TextStyle(color: W.teks2, fontSize: 12.5)),
                Text(
                  '${_n(st['order_hari_ini']).toInt()} order masuk · ${_n(st['selesai_hari_ini']).toInt()} sesi selesai',
                  style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 15),
                ),
              ]),
            ),
            Column(crossAxisAlignment: CrossAxisAlignment.end, children: [
              const Text('Bagianmu', style: TextStyle(color: W.redup, fontSize: 12)),
              Text(rupiah(_n(st['bersih_hari_ini'])), style: const TextStyle(fontWeight: FontWeight.w800, color: W.hijau)),
            ]),
          ]),
        )),
      ],
      const SizedBox(height: 12),
      m(GridView.count(
        crossAxisCount: 2,
        shrinkWrap: true,
        physics: const NeverScrollableScrollPhysics(),
        mainAxisSpacing: 10,
        crossAxisSpacing: 10,
        childAspectRatio: 1.75,
        children: [
          _Ubin(ikon: Icons.notifications_active_rounded, warna: W.emas, label: 'Order baru', nilai: baru, sorot: baru > 0, onTap: () => Cangkang.keTab(context, 3)),
          _Ubin(ikon: Icons.check_circle_rounded, warna: W.hijau, label: 'Sesi selesai', nilai: _n(st['order_selesai'])),
          _Ubin(
            ikon: Icons.star_rounded,
            warna: W.emas,
            label: '${rating['jumlah']} ulasan',
            nilai: _n(rating['nilai']),
            format: (v) => _n(rating['nilai']) > 0 ? v.toStringAsFixed(1) : '-',
          ),
          _Ubin(ikon: Icons.timer_rounded, warna: W.aksen, label: 'Jam menemani', nilai: _n(st['jam_total']), format: (v) => '${v.round()} jam'),
        ],
      )),
      const SizedBox(height: 10),
      m(Kartu(
        child: Row(children: [
          _Bulat(ikon: Icons.trending_up_rounded, warna: W.hijau),
          const SizedBox(width: 12),
          Expanded(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              const Text('Bagianmu bulan ini', style: TextStyle(color: W.teks2, fontSize: 12.5)),
              _AngkaJalan(nilai: _n(st['bersih_bulan']), format: rupiah, gaya: const TextStyle(fontSize: 20, fontWeight: FontWeight.w800)),
            ]),
          ),
          Column(crossAxisAlignment: CrossAxisAlignment.end, children: [
            const Text('Total', style: TextStyle(color: W.redup, fontSize: 12)),
            Text(rupiah(_n(st['bersih_total'])), style: const TextStyle(fontWeight: FontWeight.w700, color: W.teks2)),
          ]),
        ]),
      )),
      if (langkah.isNotEmpty) ...[
        const JudulBagian('Yang perlu kamu lakukan'),
        m(Kartu(
          padding: const EdgeInsets.symmetric(vertical: 6),
          child: Column(children: [
            for (var i = 0; i < langkah.length; i++) ...[
              if (i > 0) const Divider(height: 1, indent: 64),
              _BarisLangkah(
                l: langkah[i],
                onTap: switch ('${langkah[i]['kode']}') {
                  'rekening' => () => _keTab(1),
                  'jadwal' => () => _keTab(2),
                  'bio' => () => _keTab(3),
                  'menunggu' => () => Cangkang.keTab(context, 3),
                  'ktp' => () => launchUrl(Uri.parse('$situs/dashboard-talent.php#profil'), mode: LaunchMode.externalApplication),
                  _ => null,
                },
              ),
            ],
          ]),
        )),
      ],
      const JudulBagian('Level kamu'),
      m(_KartuLevel(lv: lv, warna: warnaLevel)),
      const JudulBagian('Bagianmu 6 bulan terakhir'),
      m(Kartu(child: _Grafik(bulanan: bulanan))),
      const JudulBagian('Bagikan profilmu'),
      m(_KartuBagi(tautan: tautan)),
      JudulBagian(ulasan.isEmpty ? 'Ulasan customer' : 'Ulasan customer (${rating['jumlah']})'),
      if (ulasan.isEmpty)
        m(const Kartu(
          child: Row(children: [
            _Bulat(ikon: Icons.rate_review_rounded, warna: W.aksen),
            SizedBox(width: 12),
            Expanded(child: Text('Belum ada ulasan. Ulasan muncul setelah customer memberi rating di sesi yang selesai.', style: TextStyle(color: W.teks2, height: 1.45))),
          ]),
        ))
      else
        for (final u in ulasan) m(Padding(padding: const EdgeInsets.only(bottom: 8), child: _KartuUlasan(u: u))),
    ]);
  }
}

/// Kartu besar paling atas: foto, level, nyawa, saldo, dan sakelar online.
class _Pahlawan extends StatelessWidget {
  const _Pahlawan({
    required this.p,
    required this.lv,
    required this.warnaLevel,
    required this.nyawa,
    required this.saldo,
    required this.online,
    required this.otomatis,
    required this.sibuk,
    required this.ditangguhkan,
    required this.ubahOnline,
    required this.tarik,
  });
  final Map<String, dynamic> p, lv, nyawa;
  final Color warnaLevel;
  final num saldo;
  final bool online, otomatis, sibuk, ditangguhkan;
  final ValueChanged<bool> ubahOnline;
  final VoidCallback tarik;

  @override
  Widget build(BuildContext context) {
    final sisa = _n(nyawa['sisa']).toInt();
    final maks = _n(nyawa['maks']).toInt();
    return Container(
      decoration: BoxDecoration(
        borderRadius: BorderRadius.circular(24),
        gradient: const LinearGradient(begin: Alignment.topLeft, end: Alignment.bottomRight, colors: [Color(0xFF2A55C9), Color(0xFF1B3C9E), Color(0xFF0B1F63)]),
        boxShadow: [BoxShadow(color: const Color(0xFF2A55C9).withValues(alpha: .35), blurRadius: 26, offset: const Offset(0, 12))],
      ),
      child: Stack(children: [
        Positioned(right: -30, top: -40, child: _Lingkar(ukuran: 150, alpha: .08)),
        Positioned(right: 40, bottom: -60, child: _Lingkar(ukuran: 120, alpha: .06)),
        Padding(
          padding: const EdgeInsets.all(18),
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Row(children: [
              Container(
                padding: const EdgeInsets.all(3),
                decoration: BoxDecoration(shape: BoxShape.circle, border: Border.all(color: online ? W.hijau : Colors.white24, width: 2.5)),
                child: Avatar(url: p['foto'] as String?, nama: '${p['nama']}', ukuran: 56),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  Row(children: [
                    Flexible(child: Text('${p['nama']}', maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(fontSize: 19, fontWeight: FontWeight.w800))),
                    if (p['terverifikasi'] == true || p['ktp_status'] == 'terverifikasi') ...[
                      const SizedBox(width: 6),
                      const Icon(Icons.verified_rounded, size: 18, color: W.aksen),
                    ],
                  ]),
                  const SizedBox(height: 6),
                  Wrap(spacing: 6, runSpacing: 6, crossAxisAlignment: WrapCrossAlignment.center, children: [
                    Container(
                      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
                      decoration: BoxDecoration(color: Colors.white.withValues(alpha: .12), borderRadius: BorderRadius.circular(999)),
                      child: Row(mainAxisSize: MainAxisSize.min, children: [
                        Container(width: 9, height: 9, decoration: BoxDecoration(color: warnaLevel, shape: BoxShape.circle)),
                        const SizedBox(width: 6),
                        Text('${lv['nama']} · ${lv['bagian']}%', style: const TextStyle(fontSize: 12.5, fontWeight: FontWeight.w800)),
                      ]),
                    ),
                    Row(mainAxisSize: MainAxisSize.min, children: [
                      for (var i = 0; i < maks; i++)
                        Padding(
                          padding: const EdgeInsets.only(right: 2),
                          child: Icon(i < sisa ? Icons.favorite_rounded : Icons.favorite_border_rounded, size: 16, color: ditangguhkan ? W.bahaya : W.pink),
                        ),
                    ]),
                  ]),
                ]),
              ),
            ]),
            const SizedBox(height: 18),
            const Text('Saldo bisa ditarik', style: TextStyle(color: Color(0xFFD7E3FF), fontSize: 12.5)),
            const SizedBox(height: 2),
            Row(crossAxisAlignment: CrossAxisAlignment.end, children: [
              Expanded(child: _AngkaJalan(nilai: saldo, format: rupiah, gaya: const TextStyle(fontSize: 30, fontWeight: FontWeight.w800, height: 1.1))),
              TextButton.icon(
                onPressed: tarik,
                style: TextButton.styleFrom(foregroundColor: Colors.white, backgroundColor: Colors.white.withValues(alpha: .12), shape: const StadiumBorder()),
                icon: const Icon(Icons.arrow_outward_rounded, size: 17),
                label: const Text('Tarik'),
              ),
            ]),
            const SizedBox(height: 14),
            Container(
              padding: const EdgeInsets.fromLTRB(12, 6, 6, 6),
              decoration: BoxDecoration(color: Colors.black.withValues(alpha: .18), borderRadius: BorderRadius.circular(999)),
              child: Row(children: [
                _Denyut(nyala: online),
                const SizedBox(width: 8),
                Expanded(
                  child: Text(
                    ditangguhkan ? 'Akun ditangguhkan' : (online ? (otomatis ? 'Online otomatis (jam aktif)' : 'Online, siap terima order') : 'Offline'),
                    style: TextStyle(fontWeight: FontWeight.w800, color: online ? W.hijau : const Color(0xFFD7E3FF)),
                  ),
                ),
                Switch(value: online, onChanged: sibuk || ditangguhkan ? null : ubahOnline, activeTrackColor: W.hijau),
              ]),
            ),
          ]),
        ),
      ]),
    );
  }
}

class _Lingkar extends StatelessWidget {
  const _Lingkar({required this.ukuran, required this.alpha});
  final double ukuran, alpha;
  @override
  Widget build(BuildContext context) =>
      Container(width: ukuran, height: ukuran, decoration: BoxDecoration(shape: BoxShape.circle, color: Colors.white.withValues(alpha: alpha)));
}

class _Pita extends StatelessWidget {
  const _Pita({required this.ikon, required this.warna, required this.teks});
  final IconData ikon;
  final Color warna;
  final String teks;
  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: warna.withValues(alpha: .1),
        borderRadius: BorderRadius.circular(16),
        border: Border.all(color: warna.withValues(alpha: .4)),
      ),
      child: Row(children: [
        Icon(ikon, color: warna, size: 20),
        const SizedBox(width: 10),
        Expanded(child: Text(teks, style: const TextStyle(fontSize: 13, height: 1.45, color: W.teks2))),
      ]),
    );
  }
}

class _AksiCepat extends StatelessWidget {
  const _AksiCepat({required this.ikon, required this.label, required this.onTap, this.titik = 0});
  final IconData ikon;
  final String label;
  final VoidCallback onTap;
  final int titik;
  @override
  Widget build(BuildContext context) {
    return Expanded(
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(16),
        child: Padding(
          padding: const EdgeInsets.symmetric(vertical: 6),
          child: Column(children: [
            Badge(
              isLabelVisible: titik > 0,
              label: Text('$titik'),
              backgroundColor: W.bahaya,
              child: Container(
                width: 52,
                height: 52,
                decoration: BoxDecoration(color: W.permukaan, borderRadius: BorderRadius.circular(16), border: Border.all(color: W.garis)),
                child: Icon(ikon, color: W.aksen),
              ),
            ),
            const SizedBox(height: 6),
            Text(label, maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w700, color: W.teks2)),
          ]),
        ),
      ),
    );
  }
}

class _Bulat extends StatelessWidget {
  const _Bulat({required this.ikon, required this.warna, this.ukuran = 40});
  final IconData ikon;
  final Color warna;
  final double ukuran;
  @override
  Widget build(BuildContext context) => Container(
        width: ukuran,
        height: ukuran,
        decoration: BoxDecoration(color: warna.withValues(alpha: .16), shape: BoxShape.circle),
        child: Icon(ikon, color: warna, size: ukuran * .52),
      );
}

String _bulat(num v) => '${v.round()}';

class _Ubin extends StatelessWidget {
  const _Ubin({required this.ikon, required this.warna, required this.label, required this.nilai, this.format = _bulat, this.onTap, this.sorot = false});
  final IconData ikon;
  final Color warna;
  final String label;
  final num nilai;
  final String Function(num) format;
  final VoidCallback? onTap;
  final bool sorot;
  @override
  Widget build(BuildContext context) {
    return Kartu(
      onTap: onTap,
      warna: sorot ? W.emas.withValues(alpha: .12) : null,
      padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
      child: Row(children: [
        _Bulat(ikon: ikon, warna: warna, ukuran: 38),
        const SizedBox(width: 10),
        Expanded(
          child: Column(mainAxisAlignment: MainAxisAlignment.center, crossAxisAlignment: CrossAxisAlignment.start, children: [
            _AngkaJalan(nilai: nilai, format: format, gaya: TextStyle(fontSize: 20, fontWeight: FontWeight.w800, color: sorot ? W.emas : W.teks)),
            Text(label, maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(color: W.teks2, fontSize: 12.5)),
          ]),
        ),
      ]),
    );
  }
}

class _BarisLangkah extends StatelessWidget {
  const _BarisLangkah({required this.l, this.onTap});
  final Map<String, dynamic> l;
  final VoidCallback? onTap;
  @override
  Widget build(BuildContext context) {
    final kode = '${l['kode']}';
    final ikon = const {
          'nyawa': Icons.heart_broken_rounded,
          'ktp': Icons.badge_rounded,
          'rekening': Icons.account_balance_rounded,
          'jadwal': Icons.schedule_rounded,
          'bio': Icons.edit_note_rounded,
          'menunggu': Icons.hourglass_top_rounded,
        }[kode] ??
        Icons.info_outline_rounded;
    final warna = kode == 'nyawa' ? W.bahaya : (kode == 'menunggu' ? W.aksen : W.emas);
    return InkWell(
      onTap: onTap,
      child: Padding(
        padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
        child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
          _Bulat(ikon: ikon, warna: warna, ukuran: 38),
          const SizedBox(width: 12),
          Expanded(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text('${l['judul']}', style: const TextStyle(fontWeight: FontWeight.w800)),
              const SizedBox(height: 2),
              Text('${l['isi']}', style: const TextStyle(color: W.teks2, fontSize: 13, height: 1.45)),
            ]),
          ),
          if (onTap != null) const Padding(padding: EdgeInsets.only(top: 8, left: 6), child: Icon(Icons.chevron_right_rounded, color: W.redup)),
        ]),
      ),
    );
  }
}

class _KartuLevel extends StatelessWidget {
  const _KartuLevel({required this.lv, required this.warna});
  final Map<String, dynamic> lv;
  final Color warna;
  @override
  Widget build(BuildContext context) {
    final progres = (_n(lv['progres']) / 100).clamp(0, 1).toDouble();
    return Kartu(
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Expanded(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              const Text('LEVEL', style: TextStyle(fontSize: 11, letterSpacing: .6, color: W.redup, fontWeight: FontWeight.w700)),
              const SizedBox(height: 4),
              Row(children: [
                Container(
                  width: 14,
                  height: 14,
                  decoration: BoxDecoration(color: warna, shape: BoxShape.circle, boxShadow: [BoxShadow(color: warna.withValues(alpha: .6), blurRadius: 10)]),
                ),
                const SizedBox(width: 10),
                Flexible(child: Text('${lv['nama']}', style: const TextStyle(fontFamily: 'DMSerif', fontSize: 26, height: 1))),
              ]),
            ]),
          ),
          Column(crossAxisAlignment: CrossAxisAlignment.end, children: [
            Text.rich(TextSpan(children: [
              TextSpan(text: '${lv['bagian']}', style: const TextStyle(fontSize: 28, fontWeight: FontWeight.w800)),
              const TextSpan(text: '%', style: TextStyle(fontSize: 16, color: W.redup, fontWeight: FontWeight.w700)),
            ])),
            const Text('bagianmu', style: TextStyle(fontSize: 12, color: W.redup)),
          ]),
        ]),
        if (lv['berikut'] != null) ...[
          const SizedBox(height: 16),
          TweenAnimationBuilder<double>(
            tween: Tween(begin: 0, end: progres),
            duration: const Duration(milliseconds: 1100),
            curve: Curves.easeOutCubic,
            builder: (_, v, _) => Container(
              height: 12,
              decoration: BoxDecoration(color: W.permukaan2, borderRadius: BorderRadius.circular(999)),
              alignment: Alignment.centerLeft,
              child: FractionallySizedBox(
                widthFactor: v,
                child: Container(
                  decoration: BoxDecoration(
                    borderRadius: BorderRadius.circular(999),
                    gradient: const LinearGradient(colors: [Color(0xFF4A7FD8), Color(0xFF8FB6FF)]),
                  ),
                ),
              ),
            ),
          ),
          const SizedBox(height: 10),
          Row(children: [
            Expanded(
              child: Text(
                _n(lv['kurang_omzet']) > 0 ? 'Kurang ${rupiah(_n(lv['kurang_omzet']))} omzet lagi' : 'Sedikit lagi! Jaga rating dan jangan batalkan order.',
                style: const TextStyle(color: W.teks2, fontSize: 13),
              ),
            ),
            Text('menuju ${lv['berikut']}', style: const TextStyle(color: W.aksen, fontSize: 13, fontWeight: FontWeight.w800)),
          ]),
        ] else
          const Padding(padding: EdgeInsets.only(top: 10), child: Text('Level tertinggi. Keren!', style: TextStyle(color: W.teks2))),
      ]),
    );
  }
}

class _Grafik extends StatelessWidget {
  const _Grafik({required this.bulanan});
  final List<Map<String, dynamic>> bulanan;
  @override
  Widget build(BuildContext context) {
    final maks = bulanan.fold<num>(0, (a, b) => _n(b['bersih']) > a ? _n(b['bersih']) : a);
    final total = bulanan.fold<num>(0, (a, b) => a + _n(b['bersih']));
    return Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
      _AngkaJalan(nilai: total, format: rupiah, gaya: const TextStyle(fontSize: 22, fontWeight: FontWeight.w800)),
      const Text('total 6 bulan, setelah bagi hasil', style: TextStyle(color: W.teks2, fontSize: 12.5)),
      const SizedBox(height: 14),
      SizedBox(
        height: 150,
        child: Row(crossAxisAlignment: CrossAxisAlignment.end, children: [
          for (var i = 0; i < bulanan.length; i++)
            Expanded(
              child: Padding(
                padding: const EdgeInsets.symmetric(horizontal: 5),
                child: Column(mainAxisAlignment: MainAxisAlignment.end, children: [
                  if (_n(bulanan[i]['sesi']) > 0)
                    Text('${bulanan[i]['sesi']}', style: const TextStyle(fontSize: 11, color: W.teks2, fontWeight: FontWeight.w700)),
                  const SizedBox(height: 3),
                  TweenAnimationBuilder<double>(
                    tween: Tween(begin: 0, end: maks > 0 ? (_n(bulanan[i]['bersih']) / maks * 100).clamp(4, 100).toDouble() : 4),
                    duration: Duration(milliseconds: 700 + i * 90),
                    curve: Curves.easeOutBack,
                    builder: (_, h, _) => Container(
                      height: h < 0 ? 0 : h,
                      decoration: BoxDecoration(
                        borderRadius: const BorderRadius.vertical(top: Radius.circular(8), bottom: Radius.circular(4)),
                        gradient: _n(bulanan[i]['bersih']) > 0
                            ? LinearGradient(
                                begin: Alignment.topCenter,
                                end: Alignment.bottomCenter,
                                colors: i == bulanan.length - 1 ? const [Color(0xFFFFD98A), Color(0xFFF4A93A)] : const [Color(0xFF8FB6FF), Color(0xFF4A7FD8)],
                              )
                            : null,
                        color: _n(bulanan[i]['bersih']) > 0 ? null : W.permukaan2,
                      ),
                    ),
                  ),
                  const SizedBox(height: 6),
                  Text(
                    '${bulanan[i]['label']}'.split(' ').first,
                    style: TextStyle(fontSize: 11, color: i == bulanan.length - 1 ? W.emas : W.redup, fontWeight: i == bulanan.length - 1 ? FontWeight.w800 : FontWeight.w500),
                  ),
                ]),
              ),
            ),
        ]),
      ),
      const SizedBox(height: 4),
      const Text('Angka di atas batang = jumlah sesi. Batang emas = bulan ini.', style: TextStyle(color: W.redup, fontSize: 11.5)),
    ]);
  }
}

class _KartuBagi extends StatelessWidget {
  const _KartuBagi({required this.tautan});
  final String tautan;
  @override
  Widget build(BuildContext context) {
    final teks = 'Ngobrol bareng aku di TemanCerita: $tautan';
    Widget tombol(String judul, String ket, Color garis, IconData ikon, VoidCallback aksi) => Expanded(
          child: Material(
            color: W.permukaan2.withValues(alpha: .5),
            shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(14), side: const BorderSide(color: W.garis)),
            clipBehavior: Clip.antiAlias,
            child: InkWell(
              onTap: aksi,
              child: Container(
                decoration: BoxDecoration(border: Border(left: BorderSide(color: garis, width: 3))),
                padding: const EdgeInsets.fromLTRB(12, 12, 10, 12),
                child: Row(children: [
                  Icon(ikon, size: 20, color: garis),
                  const SizedBox(width: 8),
                  Expanded(
                    child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                      Text(judul, style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 14)),
                      Text(ket, maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(fontSize: 11.5, color: W.redup)),
                    ]),
                  ),
                ]),
              ),
            ),
          ),
        );
    return Kartu(
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        const Text('Customer dari link-mu langsung bisa memesan. Pasang di bio Instagram atau TikTok.', style: TextStyle(color: W.teks2, height: 1.45, fontSize: 13.5)),
        const SizedBox(height: 10),
        Container(
          padding: const EdgeInsets.fromLTRB(12, 4, 4, 4),
          decoration: BoxDecoration(color: W.latar, borderRadius: BorderRadius.circular(12), border: Border.all(color: W.garis)),
          child: Row(children: [
            Expanded(child: Text(tautan, maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(fontSize: 13, color: W.teks2))),
            TextButton(
              onPressed: () {
                Clipboard.setData(ClipboardData(text: tautan));
                kabar(context, 'Link profil disalin.');
              },
              child: const Text('Salin'),
            ),
          ]),
        ),
        const SizedBox(height: 10),
        Row(children: [
          tombol('WhatsApp', 'Status & chat', const Color(0xFF5BE0A6), Icons.chat_rounded,
              () => launchUrl(Uri.parse('https://wa.me/?text=${Uri.encodeComponent(teks)}'), mode: LaunchMode.externalApplication)),
          const SizedBox(width: 8),
          tombol('Instagram', 'Bio & story', const Color(0xFFC58BFF), Icons.camera_alt_rounded, () => SharePlus.instance.share(ShareParams(text: teks))),
        ]),
        const SizedBox(height: 8),
        Row(children: [
          tombol('TikTok', 'Bio & video', const Color(0xFFFF6B9A), Icons.music_note_rounded, () => SharePlus.instance.share(ShareParams(text: teks))),
          const SizedBox(width: 8),
          tombol('Lihat profil', 'Seperti customer', W.aksen, Icons.open_in_new_rounded,
              () => launchUrl(Uri.parse(tautan), mode: LaunchMode.externalApplication)),
        ]),
      ]),
    );
  }
}

class _KartuUlasan extends StatelessWidget {
  const _KartuUlasan({required this.u});
  final Map<String, dynamic> u;
  @override
  Widget build(BuildContext context) {
    final bintang = _n(u['rating']).toInt().clamp(0, 5);
    return Kartu(
      child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Avatar(nama: '${u['nama']}', ukuran: 38),
        const SizedBox(width: 12),
        Expanded(
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Row(children: [
              Expanded(child: Text('${u['nama']}', maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(fontWeight: FontWeight.w800))),
              for (var i = 0; i < 5; i++) Icon(i < bintang ? Icons.star_rounded : Icons.star_outline_rounded, size: 16, color: W.emas),
            ]),
            Text('${u['layanan']}', style: const TextStyle(color: W.redup, fontSize: 12.5)),
            if ('${u['komentar']}'.trim().isNotEmpty) ...[
              const SizedBox(height: 6),
              Text('"${'${u['komentar']}'.trim()}"', style: const TextStyle(color: W.teks2, height: 1.5)),
            ],
          ]),
        ),
      ]),
    );
  }
}

/* ── SALDO ───────────────────────────────────────────────────────────── */

class _TabSaldo extends StatefulWidget {
  const _TabSaldo({required this.d, required this.muat});
  final Map<String, dynamic> d;
  final Future<void> Function() muat;
  @override
  State<_TabSaldo> createState() => _TabSaldoState();
}

class _TabSaldoState extends State<_TabSaldo> {
  Map<String, dynamic>? s;
  Object? galat;
  bool sibuk = false;

  @override
  void initState() {
    super.initState();
    _muat();
  }

  Future<void> _muat() async {
    try {
      final x = await Api.i.get('akun/saldo');
      if (mounted) setState(() => s = x);
    } catch (e) {
      if (mounted) setState(() => galat = e);
    }
  }

  Future<void> _tarik(int tersedia) async {
    final jumlah = TextEditingController(text: '$tersedia');
    final ok = await showDialog<bool>(
      context: context,
      builder: (c) => AlertDialog(
        title: const Text('Tarik saldo'),
        content: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.start, children: [
          Text('Tersedia ${rupiah(tersedia)}. Dikirim ke rekening yang sudah kamu simpan.', style: const TextStyle(color: W.teks2)),
          const SizedBox(height: 12),
          TextField(controller: jumlah, keyboardType: TextInputType.number, decoration: const InputDecoration(prefixText: 'Rp ', labelText: 'Jumlah')),
        ]),
        actions: [
          TextButton(onPressed: () => Navigator.pop(c, false), child: const Text('Batal')),
          FilledButton(onPressed: () => Navigator.pop(c, true), child: const Text('Ajukan')),
        ],
      ),
    );
    if (ok != true) return;
    await _kirim(() => Api.i.post('akun/saldo/tarik', {'jumlah': int.tryParse(jumlah.text.replaceAll(RegExp(r'[^0-9]'), '')) ?? 0}),
        'Pengajuan terkirim. Admin akan mentransfer dalam 1x24 jam.');
  }

  Future<void> _kirim(Future<dynamic> Function() kerja, String sukses) async {
    setState(() => sibuk = true);
    try {
      await kerja();
      if (mounted) kabar(context, sukses);
      await _muat();
      await widget.muat();
    } catch (e) {
      if (mounted) kabar(context, e);
    } finally {
      if (mounted) setState(() => sibuk = false);
    }
  }

  Future<void> _simpanRekening(List<String> metode) async {
    var pilih = metode.first;
    final nomor = TextEditingController(), nama = TextEditingController();
    var setuju = false;
    final ok = await showDialog<bool>(
      context: context,
      builder: (c) => StatefulBuilder(
        builder: (c, atur) => AlertDialog(
          title: const Text('Rekening pencairan'),
          content: SingleChildScrollView(
            child: Column(mainAxisSize: MainAxisSize.min, children: [
              DropdownButtonFormField<String>(
                initialValue: pilih,
                items: [for (final m in metode) DropdownMenuItem(value: m, child: Text(m))],
                onChanged: (v) => atur(() => pilih = v ?? pilih),
                decoration: const InputDecoration(labelText: 'Bank / e-wallet'),
              ),
              const SizedBox(height: 10),
              TextField(controller: nomor, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Nomor rekening / HP')),
              const SizedBox(height: 10),
              TextField(controller: nama, decoration: const InputDecoration(labelText: 'Atas nama')),
              CheckboxListTile(
                contentPadding: EdgeInsets.zero,
                value: setuju,
                onChanged: (v) => atur(() => setuju = v ?? false),
                title: const Text('Data ini benar. Setelah disimpan, rekening terkunci dan hanya bisa diganti lewat admin.', style: TextStyle(fontSize: 13)),
              ),
            ]),
          ),
          actions: [
            TextButton(onPressed: () => Navigator.pop(c, false), child: const Text('Batal')),
            FilledButton(onPressed: setuju ? () => Navigator.pop(c, true) : null, child: const Text('Simpan')),
          ],
        ),
      ),
    );
    if (ok != true) return;
    await _kirim(() => Api.i.post('akun/rekening', {'metode': pilih, 'nomor': nomor.text, 'atas_nama': nama.text, 'setuju': true}), 'Rekening tersimpan.');
  }

  @override
  Widget build(BuildContext context) {
    final x = s;
    if (x == null) return galat != null ? ListView(children: [Kosong(judulnya: 'Saldo belum bisa dimuat', isi: '$galat', aksi: _muat)]) : const Memuat();
    final sal = (x['saldo'] as Map).cast<String, dynamic>();
    final rek = (x['rekening'] as Map?)?.cast<String, dynamic>() ?? {};
    final riwayat = ((x['riwayat'] as List?) ?? []).cast<Map<String, dynamic>>();
    final metode = ((x['metode'] as List?) ?? []).map((e) => '$e').toList();
    final tersedia = _n(sal['tersedia']).toInt();
    final menunggu = sal['menunggu'] as Map?;
    return _daftar([
      Kartu(
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          const Text('Saldo bisa ditarik', style: TextStyle(color: W.teks2)),
          Text(rupiah(tersedia), style: const TextStyle(fontSize: 30, fontWeight: FontWeight.w800)),
          const SizedBox(height: 12),
          _Baris('Total bagianmu', rupiah(_n(sal['diperoleh']))),
          _Baris('Sudah dicairkan', rupiah(_n(sal['dibayar']))),
          if (_n(sal['ditahan']) > 0) _Baris('Sedang diproses', rupiah(_n(sal['ditahan']))),
          _Baris('Omzet ${sal['sesi']} sesi', rupiah(_n(sal['omzet']))),
          if (_n(sal['tip']) > 0) _Baris('Termasuk tip dari customer', rupiah(_n(sal['tip']))),
          const SizedBox(height: 14),
          SizedBox(
            width: double.infinity,
            child: FilledButton.icon(
              onPressed: sibuk || tersedia <= 0 || rek['terkunci'] != true || menunggu != null ? null : () => _tarik(tersedia),
              icon: const Icon(Icons.payments_rounded),
              label: Text(menunggu != null ? 'Ada pengajuan yang diproses' : 'Tarik saldo'),
            ),
          ),
        ]),
      ),
      const JudulBagian('Rekening pencairan'),
      Kartu(
        child: rek['terkunci'] == true
            ? Row(children: [
                const Icon(Icons.lock_rounded, color: W.aksen),
                const SizedBox(width: 12),
                Expanded(
                  child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                    Text('${rek['metode']} · ${rek['nomor']}', style: const TextStyle(fontWeight: FontWeight.w800)),
                    Text('a.n. ${rek['atas_nama']}', style: const TextStyle(color: W.teks2)),
                    const Text('Untuk mengganti, hubungi admin.', style: TextStyle(color: W.redup, fontSize: 12)),
                  ]),
                ),
              ])
            : Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                const Text('Belum ada rekening. Simpan sekali, saldo selalu dikirim ke sini.', style: TextStyle(color: W.teks2)),
                const SizedBox(height: 10),
                OutlinedButton(onPressed: sibuk || metode.isEmpty ? null : () => _simpanRekening(metode), child: const Text('Simpan rekening')),
              ]),
      ),
      const JudulBagian('Riwayat penarikan'),
      if (riwayat.isEmpty)
        const Kartu(child: Text('Belum pernah menarik saldo.', style: TextStyle(color: W.teks2)))
      else
        Kartu(
          padding: EdgeInsets.zero,
          child: Column(children: [
            for (var i = 0; i < riwayat.length; i++) ...[
              if (i > 0) const Divider(height: 1),
              ListTile(
                title: Text(rupiah(_n(riwayat[i]['jumlah'])), style: const TextStyle(fontWeight: FontWeight.w800)),
                subtitle: Text('${riwayat[i]['created_at'] ?? riwayat[i]['dibuat'] ?? ''}'.split(' ').first, style: const TextStyle(color: W.redup)),
                trailing: riwayat[i]['status'] == 'menunggu'
                    ? TextButton(
                        onPressed: sibuk ? null : () => _kirim(() => Api.i.post('akun/saldo/batal', {'id': riwayat[i]['id']}), 'Pengajuan dibatalkan.'),
                        child: const Text('Batalkan'))
                    : Lencana(
                        const {'dibayar': 'Dibayar', 'ditolak': 'Ditolak', 'dibatalkan': 'Dibatalkan'}['${riwayat[i]['status']}'] ?? '${riwayat[i]['status']}',
                        warna: riwayat[i]['status'] == 'dibayar' ? W.hijau : W.teks2),
              ),
            ],
          ]),
        ),
    ]);
  }
}

class _Baris extends StatelessWidget {
  const _Baris(this.kiri, this.kanan);
  final String kiri, kanan;
  @override
  Widget build(BuildContext context) => Padding(
        padding: const EdgeInsets.symmetric(vertical: 4),
        child: Row(children: [
          Expanded(child: Text(kiri, style: const TextStyle(color: W.teks2))),
          Text(kanan, style: const TextStyle(fontWeight: FontWeight.w700)),
        ]),
      );
}

/* ── LAYANAN & JADWAL ────────────────────────────────────────────────── */

class _TabLayanan extends StatefulWidget {
  const _TabLayanan({required this.d, required this.muat});
  final Map<String, dynamic> d;
  final Future<void> Function() muat;
  @override
  State<_TabLayanan> createState() => _TabLayananState();
}

class _TabLayananState extends State<_TabLayanan> {
  late final List<Map<String, dynamic>> tarif = ((widget.d['tarif'] as List?) ?? []).map((e) => Map<String, dynamic>.from(e as Map)).toList();
  late final Map<String, TextEditingController> isian = {
    for (final t in tarif) '${t['kode']}': TextEditingController(text: t['tarif'] == null ? '' : '${t['tarif']}'),
  };
  late final Map<int, (String, String)?> jadwal = {
    for (var h = 1; h <= 7; h++) h: null,
    for (final j in ((widget.d['jadwal'] as List?) ?? []).cast<Map>()) _n(j['hari']).toInt(): ('${j['mulai']}', '${j['selesai']}'),
  };
  late final catatan = TextEditingController(text: '${(widget.d['profil'] as Map)['catatan_jadwal'] ?? ''}');
  bool sibuk = false;
  static const _hari = ['', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];

  @override
  void dispose() {
    for (final c in isian.values) {
      c.dispose();
    }
    catatan.dispose();
    super.dispose();
  }

  Future<void> _simpan(Future<dynamic> Function() kerja, String pesan) async {
    setState(() => sibuk = true);
    try {
      await kerja();
      if (mounted) kabar(context, pesan);
      await widget.muat();
    } catch (e) {
      if (mounted) kabar(context, e);
    } finally {
      if (mounted) setState(() => sibuk = false);
    }
  }

  Future<String?> _jam(String awal) async {
    final p = awal.split(':');
    final t = await showTimePicker(
      context: context,
      initialTime: TimeOfDay(hour: int.tryParse(p.first) ?? 20, minute: int.tryParse(p.length > 1 ? p[1] : '0') ?? 0),
      builder: (c, child) => MediaQuery(data: MediaQuery.of(c).copyWith(alwaysUse24HourFormat: true), child: child!),
    );
    if (t == null) return null;
    return '${t.hour.toString().padLeft(2, '0')}:${t.minute.toString().padLeft(2, '0')}';
  }

  void _cepat(String jenis) {
    setState(() {
      for (var h = 1; h <= 7; h++) {
        jadwal[h] = switch (jenis) {
          'malam' => ('20:00', '02:00'),
          'kerja' => h <= 5 ? ('19:00', '23:00') : null,
          'akhir' => h >= 6 ? ('10:00', '22:00') : null,
          _ => null,
        };
      }
    });
  }

  @override
  Widget build(BuildContext context) {
    return _daftar([
      const Text('Layanan yang kamu buka', style: TextStyle(fontWeight: FontWeight.w800, fontSize: 16)),
      const SizedBox(height: 4),
      Text('Kosongkan tarif untuk ikut tarif dasar ${rupiah(_n(tarif.isEmpty ? 0 : tarif.first['bawaan']))}/jam.', style: const TextStyle(color: W.teks2, fontSize: 13)),
      const SizedBox(height: 10),
      Kartu(
        padding: const EdgeInsets.fromLTRB(4, 4, 12, 4),
        child: Column(children: [
          for (final t in tarif)
            Row(children: [
              Checkbox(value: t['aktif'] == true, onChanged: sibuk ? null : (v) => setState(() => t['aktif'] = v == true)),
              Expanded(child: Text('${t['label']}', style: const TextStyle(fontWeight: FontWeight.w700))),
              SizedBox(
                width: 150,
                child: TextField(
                  controller: isian['${t['kode']}'],
                  enabled: t['aktif'] == true,
                  keyboardType: TextInputType.number,
                  textAlign: TextAlign.right,
                  style: const TextStyle(fontSize: 14.5),
                  decoration: InputDecoration(
                    isDense: true,
                    contentPadding: const EdgeInsets.symmetric(horizontal: 10, vertical: 12),
                    hintText: '${_n(t['bawaan'])}',
                    suffixText: ' /${t['satuan']}',
                    suffixStyle: const TextStyle(color: W.redup, fontSize: 12.5),
                  ),
                ),
              ),
            ]),
        ]),
      ),
      const SizedBox(height: 10),
      FilledButton(
        onPressed: sibuk
            ? null
            : () => _simpan(
                () => Api.i.post('akun/tarif', {
                      'layanan': [for (final t in tarif) if (t['aktif'] == true) t['kode']],
                      'tarif': {
                        for (final t in tarif)
                          if (t['aktif'] == true) '${t['kode']}': isian['${t['kode']}']!.text.replaceAll(RegExp(r'[^0-9]'), '').isEmpty ? null : int.parse(isian['${t['kode']}']!.text.replaceAll(RegExp(r'[^0-9]'), '')),
                      },
                    }),
                'Layanan dan tarif disimpan.'),
        child: const Text('Simpan layanan & tarif'),
      ),
      const SizedBox(height: 26),
      const Text('Jam aktif', style: TextStyle(fontWeight: FontWeight.w800, fontSize: 16)),
      const SizedBox(height: 4),
      const Text('Tampil di profilmu. Jam selesai boleh lewat tengah malam, misalnya 21.00 sampai 02.00.', style: TextStyle(color: W.teks2, fontSize: 13)),
      const SizedBox(height: 10),
      Wrap(spacing: 8, runSpacing: 8, children: [
        ActionChip(label: const Text('Tiap malam 20-02'), onPressed: () => _cepat('malam')),
        ActionChip(label: const Text('Hari kerja 19-23'), onPressed: () => _cepat('kerja')),
        ActionChip(label: const Text('Akhir pekan 10-22'), onPressed: () => _cepat('akhir')),
        ActionChip(label: const Text('Kosongkan'), onPressed: () => _cepat('kosong')),
      ]),
      const SizedBox(height: 10),
      Kartu(
        padding: const EdgeInsets.fromLTRB(4, 4, 8, 4),
        child: Column(children: [
          for (var h = 1; h <= 7; h++)
            Row(children: [
              Checkbox(value: jadwal[h] != null, onChanged: (v) => setState(() => jadwal[h] = v == true ? ('20:00', '23:00') : null)),
              SizedBox(width: 70, child: Text(_hari[h], style: TextStyle(fontWeight: FontWeight.w700, color: jadwal[h] == null ? W.redup : W.teks))),
              const Spacer(),
              if (jadwal[h] != null) ...[
                TextButton(
                  onPressed: () async {
                    final j = await _jam(jadwal[h]!.$1);
                    if (j != null) setState(() => jadwal[h] = (j, jadwal[h]!.$2));
                  },
                  child: Text(jadwal[h]!.$1),
                ),
                const Text('–', style: TextStyle(color: W.redup)),
                TextButton(
                  onPressed: () async {
                    final j = await _jam(jadwal[h]!.$2);
                    if (j != null) setState(() => jadwal[h] = (jadwal[h]!.$1, j));
                  },
                  child: Text(jadwal[h]!.$2),
                ),
              ] else
                const Padding(padding: EdgeInsets.symmetric(horizontal: 12, vertical: 14), child: Text('Libur', style: TextStyle(color: W.redup))),
            ]),
        ]),
      ),
      const SizedBox(height: 10),
      TextField(controller: catatan, maxLength: 200, decoration: const InputDecoration(labelText: 'Catatan singkat (opsional)', hintText: 'Kalau di luar jam ini, chat dulu ya')),
      FilledButton(
        onPressed: sibuk
            ? null
            : () => _simpan(
                () => Api.i.post('akun/jadwal', {
                      'jadwal': [
                        for (var h = 1; h <= 7; h++)
                          if (jadwal[h] != null) {'hari': h, 'mulai': jadwal[h]!.$1, 'selesai': jadwal[h]!.$2},
                      ],
                      'catatan': catatan.text,
                    }),
                'Jam aktif disimpan.'),
        child: const Text('Simpan jam aktif'),
      ),
    ]);
  }
}

/* ── PROFIL ──────────────────────────────────────────────────────────── */

class _TabProfil extends StatefulWidget {
  const _TabProfil({required this.d, required this.muat});
  final Map<String, dynamic> d;
  final Future<void> Function() muat;
  @override
  State<_TabProfil> createState() => _TabProfilState();
}

class _TabProfilState extends State<_TabProfil> {
  late final Map<String, dynamic> p = (widget.d['profil'] as Map).cast<String, dynamic>();
  late final bio = TextEditingController(text: '${p['bio'] ?? ''}');
  late final hobi = TextEditingController(text: '${p['hobi'] ?? ''}');
  late final kota = TextEditingController(text: '${p['kota'] ?? ''}');
  bool sibuk = false;

  @override
  void dispose() {
    bio.dispose();
    hobi.dispose();
    kota.dispose();
    super.dispose();
  }

  Future<void> _simpan() async {
    setState(() => sibuk = true);
    try {
      await Api.i.patch('akun/profil', {'bio': bio.text.trim(), 'hobi': hobi.text.trim(), 'kota': kota.text.trim()});
      if (mounted) kabar(context, 'Profil disimpan.');
      await widget.muat();
    } catch (e) {
      if (mounted) kabar(context, e);
    } finally {
      if (mounted) setState(() => sibuk = false);
    }
  }

  Future<void> _gantiSandi() async {
    final lama = TextEditingController(), baru = TextEditingController();
    final ok = await showDialog<bool>(
      context: context,
      builder: (c) => AlertDialog(
        title: const Text('Ganti password'),
        content: Column(mainAxisSize: MainAxisSize.min, children: [
          TextField(controller: lama, obscureText: true, decoration: const InputDecoration(labelText: 'Password sekarang')),
          const SizedBox(height: 10),
          TextField(controller: baru, obscureText: true, decoration: const InputDecoration(labelText: 'Password baru (min. 8)')),
        ]),
        actions: [
          TextButton(onPressed: () => Navigator.pop(c, false), child: const Text('Batal')),
          FilledButton(onPressed: () => Navigator.pop(c, true), child: const Text('Simpan')),
        ],
      ),
    );
    if (ok != true) return;
    try {
      final h = await Api.i.post('auth/ganti-sandi', {'password_lama': lama.text, 'password_baru': baru.text});
      if (h['token'] != null && mounted) await context.read<Sesi>().gantiToken('${h['token']}');
      if (mounted) kabar(context, 'Password diganti. Perangkat lain sudah dikeluarkan.');
    } catch (e) {
      if (mounted) kabar(context, e);
    }
  }

  @override
  Widget build(BuildContext context) {
    return _daftar([
      Center(
        child: Column(children: [
          Avatar(url: p['foto'] as String?, nama: '${p['nama']}', ukuran: 96),
          const SizedBox(height: 8),
          Text('${p['nama']}, ${p['umur']}', style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w800)),
          Text('${p['email']}', style: const TextStyle(color: W.teks2)),
          TextButton(
            onPressed: () => launchUrl(Uri.parse('$situs/dashboard-talent.php#profil'), mode: LaunchMode.externalApplication),
            child: const Text('Verifikasi KTP (lewat website)'),
          ),
        ]),
      ),
      const SizedBox(height: 8),
      TextField(controller: bio, maxLines: 5, maxLength: 1000, decoration: const InputDecoration(labelText: 'Bio', alignLabelWithHint: true)),
      const SizedBox(height: 6),
      TextField(controller: hobi, maxLength: 500, decoration: const InputDecoration(labelText: 'Suka ngobrolin')),
      const SizedBox(height: 6),
      TextField(controller: kota, decoration: const InputDecoration(labelText: 'Kota')),
      const SizedBox(height: 12),
      FilledButton(onPressed: sibuk ? null : _simpan, child: const Text('Simpan profil')),
      const JudulBagian('Foto & suara'),
      GrupMenu(anak: [
        BarisMenu(
          ikon: Icons.photo_library_rounded,
          judul: 'Foto profil',
          ket: 'Sampai 5 foto yang bisa digeser customer',
          onTap: () async {
            await Navigator.of(context).push(MaterialPageRoute(builder: (_) => const LayarGaleri()));
            await widget.muat();
          },
        ),
        BarisMenu(
          ikon: Icons.graphic_eq_rounded,
          judul: 'Contoh suara',
          ket: 'Sampai 3 rekaman perkenalan, 15-30 detik',
          onTap: () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => const LayarContohSuara())),
        ),
      ]),
      const JudulBagian('Akun'),
      GrupMenu(anak: [
        BarisMenu(ikon: Icons.password_rounded, judul: 'Ganti password', onTap: _gantiSandi),
        BarisMenu(ikon: Icons.block_rounded, judul: 'Customer yang diblokir', onTap: () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => const LayarBlokir()))),
        BarisMenu(ikon: Icons.logout_rounded, judul: 'Keluar', onTap: () => konfirmasiKeluar(context)),
      ]),
    ]);
  }
}

/// Daftar order talent dengan tombol selesai / batalkan.
class OrderMasuk extends StatefulWidget {
  const OrderMasuk({super.key});
  @override
  State<OrderMasuk> createState() => _OrderMasukState();
}

class _OrderMasukState extends State<OrderMasuk> {
  List<Map<String, dynamic>>? daftar;
  Object? galat;

  @override
  void initState() {
    super.initState();
    _muat();
  }

  Future<void> _muat() async {
    try {
      final d = await Api.i.get('akun/order');
      setState(() {
        daftar = (d['order'] as List).cast<Map<String, dynamic>>();
        galat = null;
      });
    } catch (e) {
      setState(() => galat = e);
    }
  }

  Future<void> _ubah(Map<String, dynamic> o, String status) async {
    final yakin = await showDialog<bool>(
      context: context,
      builder: (c) => AlertDialog(
        title: Text(status == 'completed' ? 'Tandai selesai?' : 'Batalkan order?'),
        content: Text(
          status == 'completed' ? 'Sesi dengan ${o['customer_nama']} sudah selesai?' : 'Membatalkan order yang sudah dibayar mengurangi 1 nyawa. Yakin?',
          style: const TextStyle(color: W.teks2),
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(c, false), child: const Text('Tidak')),
          TextButton(onPressed: () => Navigator.pop(c, true), child: const Text('Ya')),
        ],
      ),
    );
    if (yakin != true) return;
    try {
      await Api.i.post('akun/order/status', {'order_id': o['id'], 'status': status});
      if (mounted) kabar(context, status == 'completed' ? 'Order ditandai selesai.' : 'Order dibatalkan.');
      _muat();
    } catch (e) {
      if (mounted) kabar(context, e);
    }
  }

  String _saring = 'semua';

  static const _saringan = [
    ('semua', 'Semua'),
    ('aktif', 'Aktif'),
    ('bayar', 'Menunggu bayar'),
    ('selesai', 'Selesai'),
    ('batal', 'Batal'),
  ];

  bool _cocok(Map<String, dynamic> o, String saring) {
    final s = '${o['status']}';
    return switch (saring) {
      'aktif' => s == 'pending',
      'bayar' => s == 'awaiting_payment',
      'selesai' => s == 'completed',
      'batal' => s == 'cancelled' || s == 'expired',
      _ => true,
    };
  }

  static IconData _ikonLayanan(String kode, String jenis) {
    if (jenis == 'offline') return Icons.place_rounded;
    return switch (kode) {
      'voice_note' => Icons.mic_rounded,
      'call' => Icons.call_rounded,
      'video_call' => Icons.videocam_rounded,
      _ => Icons.chat_bubble_rounded,
    };
  }

  static String _labelSesi(String kode) => switch (kode) {
        'voice_note' => 'Buka voice note',
        'call' => 'Buka sesi telepon',
        'video_call' => 'Buka video call',
        _ => 'Buka chat',
      };

  @override
  Widget build(BuildContext context) {
    final semua = daftar ?? const <Map<String, dynamic>>[];
    final tampil = semua.where((o) => _cocok(o, _saring)).toList();
    return Scaffold(
      appBar: AppBar(title: const Text('Order')),
      body: daftar == null
          ? (galat != null ? Kosong(judulnya: 'Belum bisa memuat', isi: '$galat', pose: 'kaget', aksi: _muat) : const Memuat())
          : RefreshIndicator(
              onRefresh: _muat,
              color: W.navy,
              backgroundColor: Colors.white,
              child: semua.isEmpty
                  ? ListView(children: const [SizedBox(height: 60), Kosong(judulnya: 'Belum ada order', isi: 'Nyalakan status online dan bagikan profilmu supaya cepat dapat order.')])
                  : ListView(
                      padding: const EdgeInsets.fromLTRB(16, 4, 16, 24),
                      children: [
                        SizedBox(
                          height: 40,
                          child: ListView(
                            scrollDirection: Axis.horizontal,
                            children: [
                              for (final (k, label) in _saringan)
                                Padding(
                                  padding: const EdgeInsets.only(right: 8),
                                  child: _ChipSaring(
                                    label: label,
                                    jumlah: semua.where((o) => _cocok(o, k)).length,
                                    aktif: _saring == k,
                                    onTap: () => setState(() => _saring = k),
                                  ),
                                ),
                            ],
                          ),
                        ),
                        const SizedBox(height: 12),
                        if (tampil.isEmpty)
                          const Padding(
                            padding: EdgeInsets.only(top: 40),
                            child: Kosong(judulnya: 'Tidak ada order di sini', isi: 'Coba pilih filter lain.'),
                          ),
                        for (var n = 0; n < tampil.length; n++)
                          Padding(
                            padding: const EdgeInsets.only(bottom: 10),
                            child: _Muncul(urutan: n > 6 ? 6 : n, child: _kartuOrder(tampil[n])),
                          ),
                      ],
                    ),
            ),
    );
  }

  Widget _kartuOrder(Map<String, dynamic> o) {
    final status = '${o['status']}';
    final booking = o['booking'] as Map?;
    final tungguJawab = status == 'pending' && booking?['status'] == 'menunggu';
    final warna = warnaStatus(status);
    final kode = '${o['layanan'] ?? ''}';
    final jenis = '${o['jenis'] ?? 'online'}';
    final nama = '${o['customer_nama']}';
    return Container(
      decoration: BoxDecoration(
        color: W.permukaan,
        borderRadius: BorderRadius.circular(18),
        border: Border.all(color: tungguJawab ? W.bahaya.withValues(alpha: .6) : W.garis),
      ),
      clipBehavior: Clip.antiAlias,
      child: IntrinsicHeight(
        child: Row(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
          Container(width: 5, color: warna),
          Expanded(
            child: Padding(
              padding: const EdgeInsets.fromLTRB(14, 14, 14, 14),
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Row(children: [
                  Container(
                    width: 42,
                    height: 42,
                    decoration: BoxDecoration(color: warna.withValues(alpha: .16), borderRadius: BorderRadius.circular(13)),
                    child: Icon(_ikonLayanan(kode, jenis), color: warna, size: 22),
                  ),
                  const SizedBox(width: 12),
                  Expanded(
                    child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                      Text(nama.isEmpty ? 'Customer' : nama, maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w800)),
                      const SizedBox(height: 2),
                      Text('${o['layanan_label']} · ${durasiTeks((o['durasi_menit'] as num).toInt())}',
                          maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(color: W.teks2, fontSize: 13)),
                      const SizedBox(height: 6),
                      Lencana('${o['status_label']}', warna: warna),
                    ]),
                  ),
                ]),
                BarisJadwal(booking),
                const SizedBox(height: 10),
                Row(children: [
                  Text('#${o['id']}', style: const TextStyle(color: W.redup, fontSize: 12, fontWeight: FontWeight.w700)),
                  const Spacer(),
                  if (o['bagian_talent'] != null)
                    Text('Bagianmu ${rupiah(o['bagian_talent'] as num)}', style: const TextStyle(color: W.hijau, fontWeight: FontWeight.w800)),
                ]),
                if (tungguJawab) ...[
                  const SizedBox(height: 10),
                  Container(
                    padding: const EdgeInsets.all(10),
                    decoration: BoxDecoration(color: W.bahaya.withValues(alpha: .12), borderRadius: BorderRadius.circular(12)),
                    child: Row(children: [
                      const Icon(Icons.timer_rounded, color: W.bahaya, size: 18),
                      const SizedBox(width: 8),
                      Expanded(
                        child: Text('Jawab sebelum pukul ${jamDari(booking!['batas_jawab'] as String?)}. Kalau tidak dijawab, booking batal otomatis.',
                            style: const TextStyle(color: W.bahaya, fontWeight: FontWeight.w700, fontSize: 12.5)),
                      ),
                    ]),
                  ),
                  const SizedBox(height: 10),
                  Row(children: [
                    Expanded(
                      child: OutlinedButton(
                        onPressed: () async {
                          if (await jawabBooking(context, o, 'tolak')) _muat();
                        },
                        child: const Text('Tolak'),
                      ),
                    ),
                    const SizedBox(width: 10),
                    Expanded(
                      child: FilledButton(
                        onPressed: () async {
                          if (await jawabBooking(context, o, 'terima')) _muat();
                        },
                        child: const Text('Terima'),
                      ),
                    ),
                  ]),
                ] else if (status == 'pending') ...[
                  const SizedBox(height: 12),
                  Row(children: [
                    Expanded(
                      flex: 2,
                      child: OutlinedButton(
                        style: OutlinedButton.styleFrom(padding: const EdgeInsets.symmetric(horizontal: 8)),
                        onPressed: () => _ubah(o, 'cancelled'),
                        child: const Text('Batalkan', maxLines: 1, softWrap: false, overflow: TextOverflow.fade),
                      ),
                    ),
                    const SizedBox(width: 10),
                    Expanded(
                      flex: 3,
                      child: FilledButton.icon(
                        onPressed: () => RuangChat.buka(context, (o['id'] as num).toInt(), lawan: {'nama': o['customer_nama']}),
                        icon: Icon(_ikonLayanan(kode, jenis), size: 18),
                        label: Text(jenis == 'offline' ? 'Buka chat' : _labelSesi(kode), maxLines: 1, overflow: TextOverflow.ellipsis),
                      ),
                    ),
                  ]),
                ],
              ]),
            ),
          ),
        ]),
      ),
    );
  }
}

class _ChipSaring extends StatelessWidget {
  const _ChipSaring({required this.label, required this.jumlah, required this.aktif, required this.onTap});
  final String label;
  final int jumlah;
  final bool aktif;
  final VoidCallback onTap;
  @override
  Widget build(BuildContext context) => GestureDetector(
        onTap: onTap,
        child: AnimatedContainer(
          duration: const Duration(milliseconds: 220),
          padding: const EdgeInsets.symmetric(horizontal: 14),
          alignment: Alignment.center,
          decoration: BoxDecoration(
            color: aktif ? Colors.white : W.permukaan,
            borderRadius: BorderRadius.circular(999),
            border: Border.all(color: aktif ? Colors.white : W.garis),
          ),
          child: Text(
            jumlah > 0 ? '$label  $jumlah' : label,
            style: TextStyle(color: aktif ? W.navy : W.teks2, fontWeight: FontWeight.w800, fontSize: 13),
          ),
        ),
      );
}
