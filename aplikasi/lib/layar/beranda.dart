import 'dart:async';

import 'package:cached_network_image/cached_network_image.dart';
import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';

import '../api.dart';
import '../komponen.dart';
import '../sesi.dart';
import '../tema.dart';
import 'mood.dart';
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
  /// Saringan (14 Des 2026, permintaan Oka): semua pilihan tampil tanpa
  /// digeser ke samping, tanpa tombol "Semua". Ketuk lagi untuk melepas.
  String _layanan = '', _gender = '', _urut = '';
  bool _verif = false;
  RangeValues _umur = const RangeValues(_umurMin, _umurMaks);
  static const double _umurMin = 18, _umurMaks = 45;
  bool get _umurDipakai => _umur.start > _umurMin || _umur.end < _umurMaks;

  /// Dipakai sampai daftar dari server (GET talent/saringan) datang.
  List<(String, String)> _daftarLayanan = const [
    ('chat', '💬 Chat'),
    ('voice_call', '📞 Voice Call'),
    ('video_call', '📹 Video Call'),
    ('sleep_call', '🌙 Sleep Call'),
    ('voice_note', '🎤 Voice Note'),
    ('mabar', '🎮 Teman Mabar'),
    ('reminder', '⏰ Reminder'),
  ];

  static const _kelompokUmur = [
    (18.0, 22.0, '18–22'),
    (23.0, 27.0, '23–27'),
    (28.0, 35.0, '28–35'),
    (36.0, _umurMaks, '36+'),
  ];

  static const _pilihanUrut = [
    ('', 'Rekomendasi'),
    ('umur_muda', 'Termuda'),
    ('umur_tua', 'Tertua'),
  ];

  Future<void> _muatLayanan() async {
    try {
      final d = await Api.i.get('talent/saringan');
      final l = (d['layanan'] as List?)?.cast<Map<String, dynamic>>() ?? const [];
      // Server lama (sebelum 14 Des) hanya mengirim 3 layanan tanpa 'ikon': abaikan.
      if (!mounted || l.isEmpty || !l.first.containsKey('ikon')) return;
      setState(() => _daftarLayanan = [for (final x in l) ('${x['kode']}', '${x['ikon'] ?? ''} ${x['label']}'.trim())]);
    } catch (_) {
      // daftar bawaan tetap dipakai
    }
  }

  @override
  void initState() {
    super.initState();
    _muat(ulang: true);
    _muatLayanan();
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
      if (_verif) q['terverifikasi'] = '1';
      if (_umurDipakai) {
        q['umur_min'] = '${_umur.start.round()}';
        if (_umur.end < _umurMaks) q['umur_maks'] = '${_umur.end.round()}';
      }
      if (_gender.isNotEmpty) q['gender'] = _gender;
      if (_layanan.isNotEmpty) q['layanan'] = _layanan;
      if (_urut.isNotEmpty) q['urut'] = _urut;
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

  Future<void> _pilihUmur() async {
    var nilai = _umur;
    final hasil = await showModalBottomSheet<RangeValues>(
      context: context,
      showDragHandle: true,
      builder: (c) => StatefulBuilder(
        builder: (c, atur) => SafeArea(
          child: Padding(
            padding: const EdgeInsets.fromLTRB(22, 0, 22, 18),
            child: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.start, children: [
              const Text('Umur talent', style: TextStyle(fontSize: 18, fontWeight: FontWeight.w800)),
              const SizedBox(height: 4),
              Text('${nilai.start.round()} – ${nilai.end >= _umurMaks ? '${_umurMaks.round()}+' : nilai.end.round()} tahun', style: const TextStyle(color: W.teks2)),
              RangeSlider(
                values: nilai,
                min: _umurMin,
                max: _umurMaks,
                divisions: (_umurMaks - _umurMin).round(),
                labels: RangeLabels('${nilai.start.round()}', nilai.end >= _umurMaks ? '${_umurMaks.round()}+' : '${nilai.end.round()}'),
                onChanged: (v) => atur(() => nilai = v),
              ),
              Row(children: [
                TextButton(onPressed: () => Navigator.pop(c, const RangeValues(_umurMin, _umurMaks)), child: const Text('Semua umur')),
                const Spacer(),
                FilledButton(onPressed: () => Navigator.pop(c, nilai), child: const Text('Terapkan')),
              ]),
            ]),
          ),
        ),
      ),
    );
    if (hasil == null || !mounted) return;
    setState(() => _umur = hasil);
    _muat(ulang: true);
  }

  Widget _chip(String label, bool pilih, VoidCallback ketuk, {IconData? ikon}) => FilterChip(
        avatar: ikon == null ? null : Icon(ikon, size: 16, color: pilih ? W.navy : W.aksen),
        label: Text(label),
        selected: pilih,
        showCheckmark: false,
        visualDensity: VisualDensity.compact,
        materialTapTargetSize: MaterialTapTargetSize.shrinkWrap,
        labelStyle: const TextStyle(fontSize: 12.5),
        onSelected: (_) {
          ketuk();
          _muat(ulang: true);
        },
      );

  Widget _baris(String judul, List<Widget> isi) => Padding(
        padding: const EdgeInsets.only(top: 10),
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Text(judul, style: const TextStyle(color: W.redup, fontWeight: FontWeight.w800, fontSize: 12, letterSpacing: .3)),
          const SizedBox(height: 6),
          Wrap(spacing: 6, runSpacing: 6, children: isi),
        ]),
      );

  Widget _panelSaringan() {
    final grupAktif = _kelompokUmur.any((g) => _umur.start == g.$1 && _umur.end == g.$2);
    return Padding(
      padding: const EdgeInsets.fromLTRB(20, 2, 20, 6),
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        _baris('LAYANAN', [
          for (final (k, l) in _daftarLayanan) _chip(l, _layanan == k, () => setState(() => _layanan = _layanan == k ? '' : k)),
        ]),
        _baris('TALENT', [
          _chip('Perempuan', _gender == 'P', () => setState(() => _gender = _gender == 'P' ? '' : 'P')),
          _chip('Laki-laki', _gender == 'L', () => setState(() => _gender = _gender == 'L' ? '' : 'L')),
          _chip('Terverifikasi', _verif, () => setState(() => _verif = !_verif), ikon: Icons.verified_rounded),
        ]),
        _baris('UMUR', [
          for (final (a, b, l) in _kelompokUmur)
            _chip(l, _umur.start == a && _umur.end == b,
                () => setState(() => _umur = (_umur.start == a && _umur.end == b) ? const RangeValues(_umurMin, _umurMaks) : RangeValues(a, b))),
          ActionChip(
            avatar: Icon(Icons.tune_rounded, size: 16, color: _umurDipakai && !grupAktif ? W.navy : W.aksen),
            label: Text(_umurDipakai && !grupAktif ? '${_umur.start.round()}–${_umur.end >= _umurMaks ? '${_umurMaks.round()}+' : _umur.end.round()}' : 'Atur'),
            visualDensity: VisualDensity.compact,
            materialTapTargetSize: MaterialTapTargetSize.shrinkWrap,
            labelStyle: const TextStyle(fontSize: 12.5),
            backgroundColor: _umurDipakai && !grupAktif ? Colors.white : null,
            onPressed: _pilihUmur,
          ),
        ]),
      ]),
    );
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
            if (s.masuk && s.customer)
              const SliverToBoxAdapter(
                child: Padding(padding: EdgeInsets.fromLTRB(20, 12, 20, 0), child: KartuMood()),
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
            SliverToBoxAdapter(child: _panelSaringan()),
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
                  padding: const EdgeInsets.fromLTRB(22, 4, 12, 2),
                  child: Row(children: [
                    Text('$_total talent', style: const TextStyle(color: W.redup, fontWeight: FontWeight.w700, fontSize: 13)),
                    const Spacer(),
                    PopupMenuButton<String>(
                      initialValue: _urut,
                      tooltip: 'Urutkan',
                      onSelected: (v) {
                        setState(() => _urut = v);
                        _muat(ulang: true);
                      },
                      itemBuilder: (_) => [for (final (k, l) in _pilihanUrut) PopupMenuItem(value: k, child: Text(l))],
                      child: Padding(
                        padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 8),
                        child: Row(mainAxisSize: MainAxisSize.min, children: [
                          const Icon(Icons.swap_vert_rounded, size: 18, color: W.teks2),
                          const SizedBox(width: 4),
                          Text(_pilihanUrut.firstWhere((p) => p.$1 == _urut).$2, style: const TextStyle(color: W.teks2, fontWeight: FontWeight.w700, fontSize: 13)),
                        ]),
                      ),
                    ),
                  ]),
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
    final jumlahUlasan = (t['jumlah_rating'] as num?)?.toInt() ?? 0;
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
                  Text(jumlahUlasan > 0 ? '$jumlahUlasan ulasan' : 'Talent baru', style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w800, color: W.emas)),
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
