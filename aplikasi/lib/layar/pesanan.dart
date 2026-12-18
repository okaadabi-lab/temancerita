import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';

import '../api.dart';
import '../komponen.dart';
import '../main.dart';
import '../sesi.dart';
import '../tema.dart';
import 'masuk.dart';
import 'booking.dart';
import 'order_detail.dart';
import 'rating.dart';
import 'talent.dart';

class LayarPesanan extends StatefulWidget {
  const LayarPesanan({super.key});
  @override
  State<LayarPesanan> createState() => _LayarPesananState();
}

class _LayarPesananState extends State<LayarPesanan> {
  List<Map<String, dynamic>>? daftar;
  Object? galat;
  int _generasi = 0;

  @override
  void initState() {
    super.initState();
    if (context.read<Sesi>().masuk) _muat();
  }

  Future<void> _muat() async {
    if (!mounted || !context.read<Sesi>().customer) return;
    final token = Api.i.token;
    final generasi = ++_generasi;
    try {
      final d = await Api.i.get('customer/order');
      if (!mounted || generasi != _generasi || Api.i.token != token) return;
      setState(() {
        daftar = (d['order'] as List).cast<Map<String, dynamic>>();
        galat = null;
      });
    } catch (e) {
      if (mounted && generasi == _generasi && Api.i.token == token) {
        setState(() => galat = e);
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final s = context.watch<Sesi>();
    return Scaffold(
      appBar: AppBar(title: const Text('Pesanan')),
      body: !s.masuk
          ? Kosong(
              judulnya: 'Belum masuk',
              isi: 'Masuk untuk melihat dan membayar pesananmu.',
              aksi: () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => const LayarMasuk())),
              labelAksi: 'Masuk',
            )
          : daftar == null
              ? (galat != null ? Kosong(judulnya: 'Belum bisa memuat', isi: '$galat', pose: 'kaget', aksi: _muat) : const Memuat())
              : RefreshIndicator(
                  onRefresh: _muat,
                  color: W.navy,
                  backgroundColor: Colors.white,
                  child: daftar!.isEmpty
                      ? ListView(children: [
                          const SizedBox(height: 60),
                          Kosong(judulnya: 'Belum ada pesanan', isi: 'Pilih teman ngobrol pertamamu di Beranda.', aksi: () => Cangkang.keTab(context, 0), labelAksi: 'Cari teman'),
                        ])
                      : ListView.separated(
                          padding: const EdgeInsets.fromLTRB(16, 4, 16, 24),
                          itemCount: daftar!.length,
                          separatorBuilder: (_, __) => const SizedBox(height: 10),
                          itemBuilder: (_, n) {
                            final o = daftar![n];
                            final status = '${o['status']}';
                            final talentId = (o['talent_id'] as num?)?.toInt();
                            void bukaTalent() {
                              if (talentId == null || talentId <= 0) return;
                              Navigator.of(context).push(MaterialPageRoute(builder: (_) => DetailTalent(id: talentId)));
                            }
                            return Kartu(
                              onTap: () async {
                                await Navigator.of(context).push(MaterialPageRoute(builder: (_) => DetailPesanan(id: (o['id'] as num).toInt())));
                                _muat();
                              },
                              child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
                                /* Foto dan nama talent membuka profilnya (18 Des 2026). */
                                GestureDetector(
                                  onTap: bukaTalent,
                                  child: Avatar(url: o['talent_foto'] as String?, nama: '${o['talent_nama']}', ukuran: 46),
                                ),
                                const SizedBox(width: 12),
                                Expanded(
                                  child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                                    GestureDetector(
                                      onTap: bukaTalent,
                                      child: Text('${o['talent_nama']}', style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w800)),
                                    ),
                                    const SizedBox(height: 3),
                                    Text('${o['layanan_label']} · ${durasiTeks((o['durasi_menit'] as num).toInt())} · #${o['id']}', style: const TextStyle(color: W.teks2, fontSize: 13)),
                                    BarisJadwal(o['booking'] as Map?),
                                    const SizedBox(height: 8),
                                    Lencana(status == 'awaiting_payment' && o['booking'] == null ? 'Menunggu bayar' : '${o['status_label']}', warna: warnaStatus(status)),
                                    if (status == 'completed' || status == 'cancelled' || status == 'expired')
                                      Wrap(spacing: 4, children: [
                                        if (status == 'completed' && o['sudah_dinilai'] == false)
                                          TextButton.icon(
                                            onPressed: () async {
                                              if (await bukaRating(context, orderId: (o['id'] as num).toInt(), nama: '${o['talent_nama']}')) _muat();
                                            },
                                            icon: const Icon(Icons.star_rounded, color: W.emas, size: 18),
                                            label: const Text('Beri rating'),
                                          ),
                                        if (talentId != null && talentId > 0)
                                          TextButton.icon(
                                            onPressed: () => pesanLagi(context, talentId, layanan: o['layanan']?.toString(), menit: (o['durasi_menit'] as num?)?.toInt()),
                                            icon: const Icon(Icons.replay_rounded, size: 18),
                                            label: Text(status == 'completed' ? 'Pesan lagi' : 'Pesan ulang'),
                                          ),
                                      ]),
                                  ]),
                                ),
                                Text(rupiah(o['total'] as num), style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 15)),
                                const Icon(Icons.chevron_right_rounded, color: W.redup),
                              ]),
                            );
                          },
                        ),
                ),
    );
  }
}
