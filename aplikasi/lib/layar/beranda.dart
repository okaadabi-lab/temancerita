import 'dart:async';

import 'package:cached_network_image/cached_network_image.dart';
import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';

import '../api.dart';
import '../komponen.dart';
import '../sesi.dart';
import '../tema.dart';
import 'talent.dart';

/// Beranda customer: cari dan pilih talent. Hanya yang penting: sapaan
/// singkat, kolom cari, saringan, lalu kartu talent.
class Beranda extends StatefulWidget {
  const Beranda({super.key});
  @override
  State<Beranda> createState() => _BerandaState();
}

class _BerandaState extends State<Beranda> {
  final _daftar = <Map<String, dynamic>>[];
  final _gulir = ScrollController();
  final _cari = TextEditingController();
  Timer? _tunda;
  bool _memuat = false, _habis = false;
  Object? _galat;
  int _total = 0;
  int _generasi = 0;
  String _saring = 'semua';

  static const _saringan = [
    ('semua', 'Semua'),
    ('online', 'Online'),
    ('P', 'Perempuan'),
    ('L', 'Laki-laki'),
    ('sleep_call', 'Sleep Call'),
    ('voice_call', 'Voice Call'),
    ('chat', 'Chat'),
  ];

  @override
  void initState() {
    super.initState();
    _muat(ulang: true);
    _gulir.addListener(() {
      if (_gulir.position.pixels > _gulir.position.maxScrollExtent - 600) _muat();
    });
  }

  @override
  void dispose() {
    _gulir.dispose();
    _cari.dispose();
    _tunda?.cancel();
    super.dispose();
  }

  Future<void> _muat({bool ulang = false}) async {
    if (!mounted || (!ulang && (_memuat || _habis || (_tunda?.isActive ?? false)))) return;
    if (ulang) _tunda?.cancel();
    final generasi = ++_generasi;
    setState(() {
      _memuat = true;
      if (ulang) {
        _galat = null;
        _daftar.clear();
        _habis = false;
        _total = 0;
      }
    });
    try {
      final q = <String, String>{'batas': '20', 'lewati': ulang ? '0' : '${_daftar.length}'};
      if (_cari.text.trim().isNotEmpty) q['cari'] = _cari.text.trim();
      if (_saring == 'online') q['online'] = '1';
      if (_saring == 'P' || _saring == 'L') q['gender'] = _saring;
      if (['sleep_call', 'voice_call', 'chat'].contains(_saring)) q['layanan'] = _saring;
      final d = await Api.i.get('talent', q);
      if (!mounted || generasi != _generasi) return;
      final baru = (d['talent'] as List).cast<Map<String, dynamic>>();
      setState(() {
        _daftar.addAll(baru);
        _total = (d['total'] as num).toInt();
        _habis = _daftar.length >= _total || baru.isEmpty;
      });
    } catch (e) {
      if (mounted && generasi == _generasi) setState(() => _galat = e);
    } finally {
      if (mounted && generasi == _generasi) setState(() => _memuat = false);
    }
  }

  void _ubahCari(String _) {
    _tunda?.cancel();
    ++_generasi;
    setState(() => _memuat = true);
    _tunda = Timer(const Duration(milliseconds: 450), () => _muat(ulang: true));
  }

  @override
  Widget build(BuildContext context) {
    final s = context.watch<Sesi>();
    final kunciFavorit = s.kunciFavorit;
    final sapa = s.masuk ? 'Hai, ${s.nama.split(' ').first}' : 'Hai, teman cerita';
    return SafeArea(
      bottom: false,
      child: RefreshIndicator(
        color: W.navy,
        backgroundColor: Colors.white,
        onRefresh: () => _muat(ulang: true),
        child: CustomScrollView(
          controller: _gulir,
          slivers: [
            SliverToBoxAdapter(
              child: Padding(
                padding: const EdgeInsets.fromLTRB(20, 16, 20, 4),
                child: Row(children: [
                  Expanded(
                    child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                      Text(sapa, style: const TextStyle(color: W.teks2, fontSize: 14.5, fontWeight: FontWeight.w600)),
                      const SizedBox(height: 2),
                      const Text('Mau ditemani siapa?', style: judul),
                    ]),
                  ),
                  Image.asset('assets/img/ceri-melambai.webp', width: 64),
                ]),
              ),
            ),
            SliverToBoxAdapter(
              child: Padding(
                padding: const EdgeInsets.fromLTRB(20, 12, 20, 0),
                child: TextField(
                  controller: _cari,
                  onChanged: _ubahCari,
                  textInputAction: TextInputAction.search,
                  decoration: InputDecoration(
                    hintText: 'Cari nama atau kota',
                    prefixIcon: const Icon(Icons.search_rounded, color: W.redup),
                    suffixIcon: _cari.text.isEmpty
                        ? null
                        : IconButton(
                            icon: const Icon(Icons.close_rounded, color: W.redup),
                            onPressed: () {
                              _cari.clear();
                              _muat(ulang: true);
                            }),
                  ),
                ),
              ),
            ),
            SliverToBoxAdapter(
              child: SizedBox(
                height: 54,
                child: ListView(
                  scrollDirection: Axis.horizontal,
                  padding: const EdgeInsets.fromLTRB(20, 10, 12, 4),
                  children: [
                    for (final (k, l) in _saringan)
                      Padding(
                        padding: const EdgeInsets.only(right: 8),
                        child: ChoiceChip(
                          label: Row(mainAxisSize: MainAxisSize.min, children: [
                            if (k == 'online') ...[
                              Container(width: 8, height: 8, decoration: const BoxDecoration(color: W.hijau, shape: BoxShape.circle)),
                              const SizedBox(width: 6),
                            ],
                            Text(l),
                          ]),
                          selected: _saring == k,
                          onSelected: (_) {
                            setState(() => _saring = k);
                            _muat(ulang: true);
                          },
                        ),
                      ),
                  ],
                ),
              ),
            ),
            if (kunciFavorit != null)
              SliverToBoxAdapter(
                child: Padding(
                  padding: const EdgeInsets.symmetric(horizontal: 16),
                  child: TextButton.icon(
                    onPressed: () => Navigator.of(context).push(
                      MaterialPageRoute(builder: (_) => LayarFavorit(kunci: kunciFavorit)),
                    ),
                    icon: const Icon(Icons.favorite_border_rounded),
                    label: const Text('Talent favorit'),
                  ),
                ),
              ),
            if (_daftar.isNotEmpty)
              SliverToBoxAdapter(
                child: Padding(
                  padding: const EdgeInsets.fromLTRB(22, 8, 22, 6),
                  child: Text('$_total talent', style: const TextStyle(color: W.redup, fontWeight: FontWeight.w700, fontSize: 13)),
                ),
              ),
            if (_galat != null && _daftar.isEmpty)
              SliverFillRemaining(hasScrollBody: false, child: Kosong(judulnya: 'Belum bisa memuat talent', isi: '$_galat', pose: 'kaget', aksi: () => _muat(ulang: true)))
            else if (!_memuat && _daftar.isEmpty)
              const SliverFillRemaining(hasScrollBody: false, child: Kosong(judulnya: 'Belum ada yang cocok', isi: 'Coba kata kunci atau saringan lain.'))
            else
              SliverPadding(
                padding: const EdgeInsets.fromLTRB(16, 4, 16, 24),
                sliver: SliverGrid(
                  gridDelegate: const SliverGridDelegateWithFixedCrossAxisCount(crossAxisCount: 2, mainAxisSpacing: 12, crossAxisSpacing: 12, childAspectRatio: .58),
                  delegate: SliverChildBuilderDelegate((c, n) => KartuTalent(t: _daftar[n]), childCount: _daftar.length),
                ),
              ),
            if (_memuat) const SliverToBoxAdapter(child: Memuat()),
          ],
        ),
      ),
    );
  }
}

class KartuTalent extends StatelessWidget {
  const KartuTalent({super.key, required this.t});
  final Map<String, dynamic> t;

  @override
  Widget build(BuildContext context) {
    final online = t['online'] == true;
    final rating = (t['rating'] as num?) ?? 0;
    final selesai = (t['order_selesai'] as num?)?.toInt() ?? 0;
    final jadwal = (t['jadwal_teks'] ?? '').toString().split(', ').first;
    return Material(
      color: W.permukaan,
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(20), side: const BorderSide(color: W.garis)),
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => DetailTalent(id: (t['id'] as num).toInt(), awal: t))),
        child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
          Expanded(
            child: Stack(fit: StackFit.expand, children: [
              Hero(
                tag: 'foto-${t['id']}',
                child: t['foto'] == null
                    ? Container(color: W.permukaan2, alignment: Alignment.center, child: Avatar(nama: '${t['nama']}', ukuran: 72))
                    : CachedNetworkImage(imageUrl: '${t['foto']}', fit: BoxFit.cover, memCacheWidth: 420, placeholder: (_, __) => Container(color: W.permukaan2)),
              ),
              const DecoratedBox(
                decoration: BoxDecoration(
                  gradient: LinearGradient(begin: Alignment.topCenter, end: Alignment.bottomCenter, colors: [Colors.transparent, Colors.transparent, Color(0xE60B1330)], stops: [0, .5, 1]),
                ),
              ),
              Positioned(
                top: 8,
                left: 8,
                right: 8,
                child: Row(children: [
                  if (online)
                    const _Pil(teks: 'Online', titik: W.hijau)
                  else if (jadwal.isNotEmpty)
                    Flexible(child: _Pil(teks: jadwal)),
                  const Spacer(),
                  if (rating > 0) _Pil(teks: '★ ${rating.toStringAsFixed(1)}'),
                ]),
              ),
              Positioned(
                left: 10,
                right: 10,
                bottom: 8,
                child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  Row(children: [
                    Flexible(
                      child: Text('${t['nama']}, ${t['umur']}', maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(fontFamily: 'DMSerif', fontSize: 17)),
                    ),
                    if (t['terverifikasi'] == true) const Padding(padding: EdgeInsets.only(left: 4), child: Icon(Icons.verified_rounded, size: 16, color: W.aksen)),
                  ]),
                  Text('${t['kota']}', maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(fontSize: 12.5, color: W.teks2)),
                  const SizedBox(height: 2),
                  Text(selesai > 0 ? '$selesai order selesai' : 'Talent baru', style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w800, color: W.emas)),
                ]),
              ),
            ]),
          ),
          Padding(
            padding: const EdgeInsets.fromLTRB(12, 10, 12, 12),
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              const Text('MULAI', style: TextStyle(fontSize: 10.5, color: W.redup, fontWeight: FontWeight.w800, letterSpacing: .6)),
              Text('${t['tarif_mulai_teks']}', maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(fontSize: 15, fontWeight: FontWeight.w800)),
            ]),
          ),
        ]),
      ),
    );
  }
}

class _Pil extends StatelessWidget {
  const _Pil({required this.teks, this.titik});
  final String teks;
  final Color? titik;
  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
      decoration: BoxDecoration(color: const Color(0xB30B1330), borderRadius: BorderRadius.circular(999)),
      child: Row(mainAxisSize: MainAxisSize.min, children: [
        if (titik != null) ...[
          Container(width: 7, height: 7, decoration: BoxDecoration(color: titik, shape: BoxShape.circle)),
          const SizedBox(width: 5),
        ],
        Flexible(child: Text(teks, maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(fontSize: 11, fontWeight: FontWeight.w800))),
      ]),
    );
  }
}
