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

  @override
  Widget build(BuildContext context) {
    final s = context.watch<Sesi>();
    final x = d;
    return DefaultTabController(
      length: 4,
      child: Scaffold(
        appBar: AppBar(
          title: Text('Hai, ${s.nama.split(' ').first}'),
          bottom: const TabBar(
            isScrollable: true,
            tabAlignment: TabAlignment.start,
            tabs: [Tab(text: 'Beranda'), Tab(text: 'Saldo'), Tab(text: 'Layanan & Jadwal'), Tab(text: 'Profil')],
          ),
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

class _Segar extends StatelessWidget {
  const _Segar({required this.onRefresh, required this.child});
  final Future<void> Function() onRefresh;
  final Widget child;
  @override
  Widget build(BuildContext context) => RefreshIndicator(onRefresh: onRefresh, color: W.navy, backgroundColor: Colors.white, child: child);
}

Widget _daftar(List<Widget> isi) => ListView(padding: const EdgeInsets.fromLTRB(16, 14, 16, 40), children: isi);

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

    final jawab = ((d['booking_perlu_jawab'] as List?) ?? []).cast<Map<String, dynamic>>();

    return _daftar([
      KartuJawabBooking(daftar: jawab, segarkan: widget.muat),
      Container(
        padding: const EdgeInsets.all(18),
        decoration: BoxDecoration(
          borderRadius: BorderRadius.circular(22),
          gradient: const LinearGradient(begin: Alignment.topLeft, end: Alignment.bottomRight, colors: [Color(0xFF1B3C9E), Color(0xFF0B1F63)]),
        ),
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Row(children: [
            Avatar(url: p['foto'] as String?, nama: '${p['nama']}', ukuran: 54),
            const SizedBox(width: 12),
            Expanded(
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Text('${p['nama']}', style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w800)),
                const SizedBox(height: 4),
                Wrap(spacing: 6, runSpacing: 6, children: [
                  Lencana('${lv['nama']} · ${lv['bagian']}%', warna: warnaLevel),
                  Lencana('${'❤' * _n(nyawa['sisa']).toInt()}${'♡' * (_n(nyawa['maks']) - _n(nyawa['sisa'])).toInt()} nyawa', warna: nyawa['ditangguhkan'] == true ? W.bahaya : const Color(0xFFFF8FA3)),
                  if (p['terverifikasi'] == true || p['ktp_status'] == 'terverifikasi') const Lencana('Terverifikasi', warna: W.aksen),
                ]),
              ]),
            ),
          ]),
          const SizedBox(height: 16),
          Row(children: [
            Expanded(
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                const Text('Saldo bisa ditarik', style: TextStyle(color: Color(0xFFD7E3FF), fontSize: 12.5)),
                Text(rupiah(_n(saldo['tersedia'])), style: const TextStyle(fontSize: 26, fontWeight: FontWeight.w800)),
              ]),
            ),
            Column(crossAxisAlignment: CrossAxisAlignment.end, children: [
              Text(modeOnline ? 'Online' : 'Offline', style: TextStyle(fontWeight: FontWeight.w800, color: modeOnline ? W.hijau : const Color(0xFFD7E3FF))),
              Switch(value: modeOnline, onChanged: sibuk || nyawa['ditangguhkan'] == true ? null : _online, activeTrackColor: W.hijau),
            ]),
          ]),
        ]),
      ),
      const SizedBox(height: 12),
      Row(children: [
        Expanded(child: _Angka(label: 'Order baru', nilai: '$baru', sorot: baru > 0, onTap: () => Cangkang.keTab(context, 3))),
        const SizedBox(width: 8),
        Expanded(child: _Angka(label: 'Sesi selesai', nilai: '${st['order_selesai']}')),
        const SizedBox(width: 8),
        Expanded(child: _Angka(label: '${rating['jumlah']} ulasan', nilai: _n(rating['nilai']) > 0 ? '★ ${_n(rating['nilai']).toStringAsFixed(1)}' : '-')),
      ]),
      const SizedBox(height: 8),
      Row(children: [
        Expanded(child: _Angka(label: 'Bagianmu bulan ini', nilai: rupiah(_n(st['bersih_bulan'])))),
        const SizedBox(width: 8),
        Expanded(child: _Angka(label: 'Total jam menemani', nilai: '${st['jam_total']} jam')),
      ]),
      if (langkah.isNotEmpty) ...[
        const JudulBagian('Yang perlu kamu lakukan'),
        Kartu(
          child: Column(children: [
            for (var i = 0; i < langkah.length; i++) ...[
              if (i > 0) const Divider(height: 20),
              Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Icon(
                  const {'nyawa': Icons.heart_broken_rounded, 'ktp': Icons.badge_outlined, 'rekening': Icons.account_balance_rounded, 'jadwal': Icons.schedule_rounded, 'bio': Icons.edit_note_rounded}[langkah[i]['kode']] ?? Icons.info_outline_rounded,
                  color: langkah[i]['kode'] == 'nyawa' ? W.bahaya : W.emas,
                ),
                const SizedBox(width: 12),
                Expanded(
                  child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                    Text('${langkah[i]['judul']}', style: const TextStyle(fontWeight: FontWeight.w800)),
                    const SizedBox(height: 2),
                    Text('${langkah[i]['isi']}', style: const TextStyle(color: W.teks2, fontSize: 13, height: 1.45)),
                  ]),
                ),
              ]),
            ],
          ]),
        ),
      ],
      const JudulBagian('Level'),
      Kartu(
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Row(children: [
            Icon(Icons.workspace_premium_rounded, color: warnaLevel),
            const SizedBox(width: 8),
            Text('${lv['nama']}', style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 16)),
            const Spacer(),
            Text('Bagianmu ${lv['bagian']}%', style: const TextStyle(color: W.teks2, fontWeight: FontWeight.w700)),
          ]),
          if (lv['berikut'] != null) ...[
            const SizedBox(height: 12),
            ClipRRect(
              borderRadius: BorderRadius.circular(6),
              child: LinearProgressIndicator(value: (_n(lv['progres']) / 100).clamp(0, 1).toDouble(), minHeight: 8, color: warnaLevel, backgroundColor: W.permukaan2),
            ),
            const SizedBox(height: 8),
            Text(
              _n(lv['kurang_omzet']) > 0 ? 'Kurang ${rupiah(_n(lv['kurang_omzet']))} omzet lagi menuju ${lv['berikut']}.' : 'Sedikit lagi menuju ${lv['berikut']}. Jaga rating dan jangan batalkan order.',
              style: const TextStyle(color: W.teks2, fontSize: 13),
            ),
          ] else
            const Padding(padding: EdgeInsets.only(top: 8), child: Text('Level tertinggi. Keren!', style: TextStyle(color: W.teks2))),
        ]),
      ),
      const JudulBagian('Bagianmu 6 bulan terakhir'),
      Kartu(child: _Grafik(bulanan: bulanan)),
      const JudulBagian('Bagikan profilmu'),
      Kartu(
        onTap: () => SharePlus.instance.share(ShareParams(text: 'Ngobrol bareng aku di TemanCerita: ${d['profil_publik']}')),
        child: const Row(children: [
          Icon(Icons.ios_share_rounded, color: W.aksen),
          SizedBox(width: 12),
          Expanded(child: Text('Bagikan link profil ke Instagram, TikTok, atau WhatsApp. Customer dari link-mu langsung bisa memesan.', style: TextStyle(color: W.teks2, height: 1.45))),
        ]),
      ),
      JudulBagian(ulasan.isEmpty ? 'Ulasan customer' : 'Ulasan customer (${rating['jumlah']})'),
      if (ulasan.isEmpty)
        const Kartu(child: Text('Belum ada ulasan. Ulasan muncul setelah customer memberi rating di sesi yang selesai.', style: TextStyle(color: W.teks2)))
      else
        for (final u in ulasan)
          Padding(
            padding: const EdgeInsets.only(bottom: 8),
            child: Kartu(
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Row(children: [
                  Text('${u['nama']}', style: const TextStyle(fontWeight: FontWeight.w800)),
                  const SizedBox(width: 8),
                  Text('· ${u['layanan']}', style: const TextStyle(color: W.redup, fontSize: 12.5)),
                  const Spacer(),
                  Text('★' * _n(u['rating']).toInt(), style: const TextStyle(color: W.emas)),
                ]),
                if ('${u['komentar']}'.trim().isNotEmpty) ...[
                  const SizedBox(height: 6),
                  Text('${u['komentar']}', style: const TextStyle(color: W.teks2, height: 1.45)),
                ],
              ]),
            ),
          ),
    ]);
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
      Text(rupiah(total), style: const TextStyle(fontSize: 20, fontWeight: FontWeight.w800)),
      const Text('total 6 bulan, setelah bagi hasil', style: TextStyle(color: W.teks2, fontSize: 12.5)),
      const SizedBox(height: 14),
      SizedBox(
        height: 140,
        child: Row(crossAxisAlignment: CrossAxisAlignment.end, children: [
          for (final b in bulanan)
            Expanded(
              child: Padding(
                padding: const EdgeInsets.symmetric(horizontal: 5),
                child: Column(mainAxisAlignment: MainAxisAlignment.end, children: [
                  if (_n(b['sesi']) > 0) Text('${b['sesi']}', style: const TextStyle(fontSize: 11, color: W.teks2, fontWeight: FontWeight.w700)),
                  const SizedBox(height: 3),
                  Container(
                    height: maks > 0 ? (_n(b['bersih']) / maks * 96).clamp(3, 96).toDouble() : 3,
                    decoration: BoxDecoration(color: _n(b['bersih']) > 0 ? W.aksen : W.permukaan2, borderRadius: BorderRadius.circular(6)),
                  ),
                  const SizedBox(height: 6),
                  Text('${b['label']}'.split(' ').first, style: const TextStyle(fontSize: 11, color: W.redup)),
                ]),
              ),
            ),
        ]),
      ),
      const SizedBox(height: 4),
      const Text('Angka di atas batang = jumlah sesi.', style: TextStyle(color: W.redup, fontSize: 11.5)),
    ]);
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
            child: const Text('Ganti foto & verifikasi KTP (lewat website)'),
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
      const JudulBagian('Contoh suara'),
      GrupMenu(anak: [
        BarisMenu(
          ikon: Icons.graphic_eq_rounded,
          judul: 'Contoh suara',
          ket: 'Rekam perkenalan 15-30 detik untuk profilmu',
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

class _Angka extends StatelessWidget {
  const _Angka({required this.label, required this.nilai, this.onTap, this.sorot = false});
  final String label, nilai;
  final VoidCallback? onTap;
  final bool sorot;
  @override
  Widget build(BuildContext context) {
    return Kartu(
      onTap: onTap,
      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 14),
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Text(nilai, maxLines: 1, overflow: TextOverflow.ellipsis, style: TextStyle(fontSize: 18, fontWeight: FontWeight.w800, color: sorot ? W.emas : W.teks)),
        Text(label, maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(color: W.teks2, fontSize: 12.5)),
      ]),
    );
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

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Order')),
      body: daftar == null
          ? (galat != null ? Kosong(judulnya: 'Belum bisa memuat', isi: '$galat', pose: 'kaget', aksi: _muat) : const Memuat())
          : RefreshIndicator(
              onRefresh: _muat,
              color: W.navy,
              backgroundColor: Colors.white,
              child: daftar!.isEmpty
                  ? ListView(children: const [SizedBox(height: 60), Kosong(judulnya: 'Belum ada order', isi: 'Nyalakan status online dan bagikan profilmu supaya cepat dapat order.')])
                  : ListView.separated(
                      padding: const EdgeInsets.fromLTRB(16, 4, 16, 24),
                      itemCount: daftar!.length,
                      separatorBuilder: (_, __) => const SizedBox(height: 10),
                      itemBuilder: (_, n) {
                        final o = daftar![n];
                        final status = '${o['status']}';
                        final booking = o['booking'] as Map?;
                        final tungguJawab = status == 'pending' && booking?['status'] == 'menunggu';
                        return Kartu(
                          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                            Row(children: [
                              Expanded(child: Text('${o['customer_nama']}', style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w800))),
                              Lencana('${o['status_label']}', warna: warnaStatus(status)),
                            ]),
                            const SizedBox(height: 4),
                            Text('${o['layanan_label']} · ${durasiTeks((o['durasi_menit'] as num).toInt())} · #${o['id']}', style: const TextStyle(color: W.teks2, fontSize: 13)),
                            BarisJadwal(booking),
                            if (o['bagian_talent'] != null)
                              Padding(
                                padding: const EdgeInsets.only(top: 4),
                                child: Text('Bagianmu ${rupiah(o['bagian_talent'] as num)}', style: const TextStyle(color: W.hijau, fontWeight: FontWeight.w800)),
                              ),
                            if (tungguJawab) ...[
                              const SizedBox(height: 10),
                              Text('Jawab sebelum pukul ${jamDari(booking!['batas_jawab'] as String?)}. Kalau tidak dijawab, booking batal otomatis.',
                                  style: const TextStyle(color: W.bahaya, fontWeight: FontWeight.w700, fontSize: 13)),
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
                                Expanded(child: OutlinedButton(onPressed: () => _ubah(o, 'cancelled'), child: const Text('Batalkan'))),
                                const SizedBox(width: 10),
                                Expanded(
                                  child: FilledButton.icon(
                                    onPressed: () => RuangChat.buka(context, (o['id'] as num).toInt(), lawan: {'nama': o['customer_nama']}),
                                    icon: const Icon(Icons.chat_bubble_rounded, size: 18),
                                    label: const Text('Buka chat'),
                                  ),
                                ),
                              ]),
                            ],
                          ]),
                        );
                      },
                    ),
            ),
    );
  }
}
