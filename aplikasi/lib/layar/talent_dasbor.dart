import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';
import 'package:url_launcher/url_launcher.dart';

import '../api.dart';
import '../komponen.dart';
import '../main.dart';
import '../sesi.dart';
import '../tema.dart';
import 'ruang_chat.dart';
import 'order_detail.dart';

/// Dashboard talent: ringkasan saldo, rating, order baru, dan tombol online.
class TalentDasbor extends StatefulWidget {
  const TalentDasbor({super.key});
  @override
  State<TalentDasbor> createState() => _TalentDasborState();
}

class _TalentDasborState extends State<TalentDasbor> {
  Map<String, dynamic>? d;
  Object? galat;
  bool sibuk = false;

  @override
  void initState() {
    super.initState();
    _muat();
  }

  Future<void> _muat() async {
    try {
      final x = await Api.i.get('akun/dashboard');
      setState(() {
        d = x;
        galat = null;
      });
    } catch (e) {
      setState(() => galat = e);
    }
  }

  Future<void> _online(bool aktif) async {
    setState(() => sibuk = true);
    try {
      await Api.i.post('akun/status', {'aktif': aktif});
      if (mounted) kabar(context, aktif ? 'Kamu online. Customer bisa langsung memesan.' : 'Kamu offline.');
      await _muat();
    } catch (e) {
      if (mounted) kabar(context, e);
    } finally {
      if (mounted) setState(() => sibuk = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final s = context.watch<Sesi>();
    final x = d;
    return Scaffold(
      appBar: AppBar(title: Text('Hai, ${s.nama.split(' ').first}')),
      body: x == null
          ? (galat != null ? Kosong(judulnya: 'Dashboard belum bisa dimuat', isi: '$galat', pose: 'kaget', aksi: _muat) : const Memuat())
          : RefreshIndicator(
              onRefresh: _muat,
              color: W.navy,
              backgroundColor: Colors.white,
              child: ListView(padding: const EdgeInsets.fromLTRB(16, 4, 16, 32), children: _isi(x)),
            ),
    );
  }

  List<Widget> _isi(Map<String, dynamic> x) {
    final saldo = (x['saldo'] as Map?)?.cast<String, dynamic>() ?? {};
    final rating = (x['rating'] as Map?)?.cast<String, dynamic>() ?? {};
    final baru = (x['order_baru'] as num?)?.toInt() ?? 0;
    final profil = (x['profil'] as Map?)?.cast<String, dynamic>() ?? {};
    final online = profil['aktif'] == true;
    num angka(Object? v) => v is num ? v : (num.tryParse('$v') ?? 0);
    return [
      Container(
        padding: const EdgeInsets.all(20),
        decoration: BoxDecoration(
          borderRadius: BorderRadius.circular(22),
          gradient: const LinearGradient(begin: Alignment.topLeft, end: Alignment.bottomRight, colors: [Color(0xFF1B3C9E), Color(0xFF0B1F63)]),
        ),
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          const Text('Saldo kamu', style: TextStyle(color: Color(0xFFD7E3FF))),
          Text(rupiah(angka(saldo['tersedia'] ?? saldo['saldo'] ?? 0)), style: const TextStyle(fontSize: 30, fontWeight: FontWeight.w800)),
          const SizedBox(height: 4),
          const Text('Tarik saldo dari dashboard di website.', style: TextStyle(color: Color(0xFFD7E3FF), fontSize: 12.5)),
        ]),
      ),
      const SizedBox(height: 12),
      Row(children: [
        Expanded(child: _Angka(label: 'Order baru', nilai: '$baru', onTap: () => Cangkang.keTab(context, 3))),
        const SizedBox(width: 10),
        Expanded(child: _Angka(label: 'Rating', nilai: angka(rating['nilai']) > 0 ? '★ ${angka(rating['nilai']).toStringAsFixed(1)}' : '-')),
        const SizedBox(width: 10),
        Expanded(child: _Angka(label: 'Total order', nilai: '${x['jumlah_order'] ?? 0}')),
      ]),
      const SizedBox(height: 12),
      Kartu(
        child: Row(children: [
          Expanded(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              const Text('Terima order sekarang', style: TextStyle(fontWeight: FontWeight.w800, fontSize: 15.5)),
              Text(online ? 'Profilmu tampil sebagai Online' : 'Nyalakan supaya customer tahu kamu siap', style: const TextStyle(color: W.teks2, fontSize: 13)),
            ]),
          ),
          Switch(value: online, onChanged: sibuk ? null : _online, activeTrackColor: W.hijau),
        ]),
      ),
      const JudulBagian('Lainnya'),
      GrupMenu(anak: [
        BarisMenu(ikon: Icons.receipt_long_rounded, judul: 'Order masuk', onTap: () => Cangkang.keTab(context, 3)),
        BarisMenu(
          ikon: Icons.tune_rounded,
          judul: 'Atur profil, tarif, dan jadwal',
          ket: 'Lewat dashboard talent di website',
          onTap: () => launchUrl(Uri.parse('$situs/dashboard-talent.php'), mode: LaunchMode.externalApplication),
        ),
      ]),
    ];
  }
}

class _Angka extends StatelessWidget {
  const _Angka({required this.label, required this.nilai, this.onTap});
  final String label, nilai;
  final VoidCallback? onTap;
  @override
  Widget build(BuildContext context) {
    return Kartu(
      onTap: onTap,
      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 14),
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Text(nilai, style: const TextStyle(fontSize: 20, fontWeight: FontWeight.w800)),
        Text(label, style: const TextStyle(color: W.teks2, fontSize: 12.5)),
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
                        return Kartu(
                          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                            Row(children: [
                              Expanded(child: Text('${o['customer_nama']}', style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w800))),
                              Lencana('${o['status_label']}', warna: warnaStatus(status)),
                            ]),
                            const SizedBox(height: 4),
                            Text('${o['layanan_label']} · ${durasiTeks((o['durasi_menit'] as num).toInt())} · #${o['id']}', style: const TextStyle(color: W.teks2, fontSize: 13)),
                            if (o['bagian_talent'] != null)
                              Padding(
                                padding: const EdgeInsets.only(top: 4),
                                child: Text('Bagianmu ${rupiah(o['bagian_talent'] as num)}', style: const TextStyle(color: W.hijau, fontWeight: FontWeight.w800)),
                              ),
                            if (status == 'pending') ...[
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
