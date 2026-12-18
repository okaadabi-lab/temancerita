import 'package:cached_network_image/cached_network_image.dart';
import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';

import '../api.dart';
import '../komponen.dart';
import '../sesi.dart';
import '../tema.dart';
import 'talent.dart';

/*
 * Baris talent cepat (18 Des 2026):
 *  - BarisTemanTerakhir : di Beranda customer, talent yang terakhir dipesan
 *                         dan talent favorit, satu ketukan ke profil atau
 *                         langsung "Pesan lagi".
 *  - TalentSerupa       : di detail pesanan yang selesai, talent lain dengan
 *                         layanan yang sama.
 */

void _bukaTalent(BuildContext context, int id, [Map<String, dynamic>? awal]) =>
    Navigator.of(context).push(MaterialPageRoute(builder: (_) => DetailTalent(id: id, awal: awal)));

class BarisTemanTerakhir extends StatefulWidget {
  const BarisTemanTerakhir({super.key});
  @override
  State<BarisTemanTerakhir> createState() => _BarisTemanTerakhirState();
}

class _Teman {
  _Teman(this.id, this.nama, {this.foto, this.layanan, this.menit, this.favorit = false});
  final int id;
  final String nama;
  final String? foto;
  final String? layanan;
  final int? menit;
  bool favorit;
}

class _BarisTemanTerakhirState extends State<BarisTemanTerakhir> {
  List<_Teman>? teman;

  @override
  void initState() {
    super.initState();
    _muat();
  }

  Future<void> _muat() async {
    final s = context.read<Sesi>();
    final kunci = s.kunciFavorit;
    final hasil = <int, _Teman>{};
    try {
      final d = await Api.i.get('customer/order');
      for (final o in ((d['order'] as List?) ?? []).whereType<Map>()) {
        final id = (o['talent_id'] as num?)?.toInt() ?? 0;
        if (id <= 0 || hasil.containsKey(id) || '${o['status']}' != 'completed') continue;
        hasil[id] = _Teman(id, '${o['talent_nama'] ?? ''}',
            foto: o['talent_foto'] as String?, layanan: o['layanan']?.toString(), menit: (o['durasi_menit'] as num?)?.toInt());
        if (hasil.length >= 8) break;
      }
    } catch (_) {}
    try {
      if (kunci != null) {
        final fav = await s.bacaFavorit(kunci);
        for (final e in fav.entries) {
          final id = int.tryParse(e.key) ?? 0;
          if (id <= 0) continue;
          if (hasil.containsKey(id)) {
            hasil[id]!.favorit = true;
          } else if (hasil.length < 14) {
            hasil[id] = _Teman(id, e.value, favorit: true);
          }
        }
      }
    } catch (_) {}
    if (!mounted) return;
    /* Favorit di depan, lalu yang terakhir dipesan. */
    final daftar = hasil.values.toList()..sort((a, b) => (b.favorit ? 1 : 0) - (a.favorit ? 1 : 0));
    setState(() => teman = daftar);
  }

  @override
  Widget build(BuildContext context) {
    final t = teman;
    if (t == null || t.isEmpty) return const SizedBox.shrink();
    return Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
      const Padding(
        padding: EdgeInsets.fromLTRB(20, 14, 20, 8),
        child: Text('Teman ngobrolmu', style: TextStyle(color: W.teks2, fontWeight: FontWeight.w800, fontSize: 13.5)),
      ),
      SizedBox(
        height: 112,
        child: ListView.separated(
          scrollDirection: Axis.horizontal,
          padding: const EdgeInsets.symmetric(horizontal: 16),
          itemCount: t.length,
          separatorBuilder: (_, __) => const SizedBox(width: 6),
          itemBuilder: (c, n) {
            final x = t[n];
            return InkWell(
              borderRadius: BorderRadius.circular(16),
              onTap: () => _bukaTalent(c, x.id),
              onLongPress: x.layanan == null ? null : () => pesanLagi(c, x.id, layanan: x.layanan, menit: x.menit),
              child: SizedBox(
                width: 74,
                child: Column(children: [
                  const SizedBox(height: 4),
                  Stack(clipBehavior: Clip.none, children: [
                    Avatar(url: x.foto, nama: x.nama, ukuran: 58),
                    if (x.favorit)
                      const Positioned(
                        right: -2,
                        bottom: -2,
                        child: CircleAvatar(radius: 11, backgroundColor: W.latar, child: Icon(Icons.favorite_rounded, color: W.pink, size: 15)),
                      ),
                  ]),
                  const SizedBox(height: 6),
                  Text(x.nama.split(' ').first, maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(fontSize: 12.5, fontWeight: FontWeight.w700)),
                  if (x.layanan != null)
                    GestureDetector(
                      onTap: () => pesanLagi(c, x.id, layanan: x.layanan, menit: x.menit),
                      child: const Text('Pesan lagi', style: TextStyle(fontSize: 11.5, color: W.aksen, fontWeight: FontWeight.w800)),
                    ),
                ]),
              ),
            );
          },
        ),
      ),
    ]);
  }
}

class TalentSerupa extends StatefulWidget {
  const TalentSerupa({super.key, required this.talentId, this.layanan});
  final int talentId;
  final String? layanan;
  @override
  State<TalentSerupa> createState() => _TalentSerupaState();
}

class _TalentSerupaState extends State<TalentSerupa> {
  List<Map<String, dynamic>>? daftar;

  @override
  void initState() {
    super.initState();
    _muat();
  }

  Future<void> _muat() async {
    try {
      final q = <String, String>{'batas': '12'};
      if ((widget.layanan ?? '').isNotEmpty) q['layanan'] = widget.layanan!;
      final d = await Api.i.get('talent', q);
      final semua = ((d['talent'] as List?) ?? [])
          .whereType<Map>()
          .map((m) => m.cast<String, dynamic>())
          .where((t) => (t['id'] as num?)?.toInt() != widget.talentId)
          .take(10)
          .toList();
      if (mounted) setState(() => daftar = semua);
    } catch (_) {
      if (mounted) setState(() => daftar = const []);
    }
  }

  @override
  Widget build(BuildContext context) {
    final d = daftar;
    if (d == null || d.isEmpty) return const SizedBox.shrink();
    return Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
      const JudulBagian('Mungkin kamu juga cocok dengan'),
      SizedBox(
        height: 168,
        child: ListView.separated(
          scrollDirection: Axis.horizontal,
          itemCount: d.length,
          separatorBuilder: (_, __) => const SizedBox(width: 10),
          itemBuilder: (c, n) {
            final t = d[n];
            final rating = (t['rating'] as num?) ?? 0;
            return Material(
              color: W.permukaan,
              clipBehavior: Clip.antiAlias,
              shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(16), side: const BorderSide(color: W.garis)),
              child: InkWell(
                onTap: () => _bukaTalent(c, (t['id'] as num).toInt(), t),
                child: SizedBox(
                  width: 112,
                  child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
                    Expanded(
                      child: t['foto'] == null
                          ? Container(color: W.permukaan2, alignment: Alignment.center, child: Avatar(nama: '${t['nama']}', ukuran: 52))
                          : CachedNetworkImage(imageUrl: '${t['foto']}', fit: BoxFit.cover, memCacheWidth: 240, placeholder: (_, __) => Container(color: W.permukaan2)),
                    ),
                    Padding(
                      padding: const EdgeInsets.fromLTRB(8, 6, 8, 8),
                      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                        Text('${t['nama']}', maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 13)),
                        Row(children: [
                          if (t['online'] == true) ...[
                            const Icon(Icons.circle, size: 8, color: W.hijau),
                            const SizedBox(width: 4),
                          ],
                          if (rating > 0) ...[
                            const Icon(Icons.star_rounded, size: 14, color: W.emas),
                            Text(rating.toStringAsFixed(1), style: const TextStyle(fontSize: 12, color: W.teks2)),
                          ] else
                            const Text('Baru', style: TextStyle(fontSize: 12, color: W.teks2)),
                        ]),
                      ]),
                    ),
                  ]),
                ),
              ),
            );
          },
        ),
      ),
    ]);
  }
}
