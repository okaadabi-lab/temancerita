import 'dart:async';

import 'package:flutter/services.dart';

import 'package:cached_network_image/cached_network_image.dart';
import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';

import '../api.dart';
import '../komponen.dart';
import '../sesi.dart';
import '../tema.dart';
import 'mood.dart';
import 'baris_talent.dart';
import 'contoh_suara.dart';
import 'talent.dart';

/// Beranda customer: cari dan pilih talent. Hanya yang penting: sapaan
/// singkat, kolom cari, saringan, lalu kartu talent.
class Beranda extends StatefulWidget {
  const Beranda({super.key});
  @override
  State<Beranda> createState() => _BerandaState();
}

class _BerandaState extends State<Beranda> {
  /// Naik setiap tarik-segarkan, supaya baris teman terakhir ikut dimuat ulang.
  int _segarBaris = 0;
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
  /// Label tanpa emoji; ikonnya dari [_ikonLayanan] supaya seragam.
  List<(String, String)> _daftarLayanan = const [
    ('chat', 'Chat'),
    ('voice_call', 'Voice Call'),
    ('video_call', 'Video Call'),
    ('sleep_call', 'Sleep Call'),
    ('voice_note', 'Voice Note'),
    ('mabar', 'Teman Mabar'),
    ('reminder', 'Reminder'),
  ];

  static const _ikonLayanan = <String, IconData>{
    'chat': Icons.chat_bubble_rounded,
    'voice_call': Icons.call_rounded,
    'video_call': Icons.videocam_rounded,
    'sleep_call': Icons.bedtime_rounded,
    'voice_note': Icons.mic_rounded,
    'mabar': Icons.sports_esports_rounded,
    'reminder': Icons.alarm_rounded,
    'pacar_virtual': Icons.favorite_rounded,
    'test_kesetiaan': Icons.shield_moon_rounded,
  };

  static const _kelompokUmur = [(18.0, 22.0, '18–22'), (23.0, 27.0, '23–27'), (28.0, 35.0, '28–35'), (36.0, _umurMaks, '36+')];

  static const _pilihanUrut = [('', 'Rekomendasi'), ('umur_muda', 'Termuda'), ('umur_tua', 'Tertua')];

  /// Topik obrolan (kolom minat talent), hanya di versi App Store.
  List<String> _daftarTopik = const [];
  String _topik = '';

  Future<void> _muatLayanan() async {
    try {
      final d = await Api.i.get('talent/saringan');
      final l = (d['layanan'] as List?)?.cast<Map<String, dynamic>>() ?? const [];
      // Server lama (sebelum 14 Des) hanya mengirim 3 layanan tanpa 'ikon': abaikan.
      if (!mounted || l.isEmpty || !l.first.containsKey('ikon')) return;
      setState(() {
        _daftarLayanan = [for (final x in l) ('${x['kode']}', '${x['label']}')];
        if (tokoApple) _daftarTopik = [for (final m in (d['minat'] as List? ?? const []).whereType<Map>().take(8)) '${m['nilai']}'];
      });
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
      if (_topik.isNotEmpty) q['minat'] = _topik;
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
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                const Text('Umur talent', style: TextStyle(fontSize: 18, fontWeight: FontWeight.w800)),
                const SizedBox(height: 4),
                Text(
                  '${nilai.start.round()} – ${nilai.end >= _umurMaks ? '${_umurMaks.round()}+' : nilai.end.round()} tahun',
                  style: const TextStyle(color: W.teks2),
                ),
                RangeSlider(
                  values: nilai,
                  min: _umurMin,
                  max: _umurMaks,
                  divisions: (_umurMaks - _umurMin).round(),
                  labels: RangeLabels('${nilai.start.round()}', nilai.end >= _umurMaks ? '${_umurMaks.round()}+' : '${nilai.end.round()}'),
                  onChanged: (v) => atur(() => nilai = v),
                ),
                Row(
                  children: [
                    TextButton(onPressed: () => Navigator.pop(c, const RangeValues(_umurMin, _umurMaks)), child: const Text('Semua umur')),
                    const Spacer(),
                    FilledButton(onPressed: () => Navigator.pop(c, nilai), child: const Text('Terapkan')),
                  ],
                ),
              ],
            ),
          ),
        ),
      ),
    );
    if (hasil == null || !mounted) return;
    setState(() => _umur = hasil);
    _muat(ulang: true);
  }

  int get _jumlahAktif => [_layanan.isNotEmpty, _topik.isNotEmpty, _gender.isNotEmpty, _verif, _umurDipakai].where((x) => x).length;

  void _ubah(VoidCallback f) {
    setState(f);
    _muat(ulang: true);
  }

  void _reset() => _ubah(() {
    _layanan = '';
    _topik = '';
    _gender = '';
    _verif = false;
    _umur = const RangeValues(_umurMin, _umurMaks);
  });

  Widget _bagian(String judul, List<Widget> isi) => Padding(
    padding: const EdgeInsets.only(top: 12),
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(
          judul,
          style: const TextStyle(color: W.redup, fontWeight: FontWeight.w700, fontSize: 12.5),
        ),
        const SizedBox(height: 7),
        Wrap(spacing: 7, runSpacing: 8, children: isi),
      ],
    ),
  );

  Widget _panelSaringan() {
    final grupAktif = _kelompokUmur.any((g) => _umur.start == g.$1 && _umur.end == g.$2);
    final umurSendiri = _umurDipakai && !grupAktif;
    final ringkas = [
      if (_layanan.isNotEmpty) _daftarLayanan.firstWhere((x) => x.$1 == _layanan, orElse: () => (_layanan, _layanan)).$2,
      if (_topik.isNotEmpty) _topik,
      if (_gender == 'P') 'Perempuan',
      if (_gender == 'L') 'Laki-laki',
      if (_verif) 'Terverifikasi',
      if (_umurDipakai) '${_umur.start.round()}–${_umur.end >= _umurMaks ? '${_umurMaks.round()}+' : _umur.end.round()} th',
    ];
    return Padding(
      padding: const EdgeInsets.fromLTRB(20, 14, 20, 0),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Expanded(child: _tombolFilter(ringkas)),
              /* iPhone: tanpa urutan umur. Yang dipilih teman ngobrol, bukan pasangan. */
              if (!tokoApple) ...[const SizedBox(width: 8), _tombolUrut()],
            ],
          ),
          AnimatedSize(
            duration: const Duration(milliseconds: 280),
            curve: Curves.easeOutCubic,
            alignment: Alignment.topCenter,
            child: !_bukaSaring
                ? const SizedBox(width: double.infinity)
                : Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      _bagian('Layanan', [
                        for (final (k, l) in _daftarLayanan)
                          PilihanSaring(
                            label: l,
                            ikon: _ikonLayanan[k] ?? Icons.auto_awesome_rounded,
                            pilih: _layanan == k,
                            ketuk: () => _ubah(() => _layanan = _layanan == k ? '' : k),
                          ),
                      ]),
                      if (tokoApple) ...[
                        if (_daftarTopik.isNotEmpty)
                          _bagian('Topik obrolan', [
                            for (final m in _daftarTopik)
                              PilihanSaring(label: m, pilih: _topik == m, ketuk: () => _ubah(() => _topik = _topik == m ? '' : m)),
                          ]),
                        _bagian('Keamanan', [
                          PilihanSaring(label: 'Identitas terverifikasi', ikon: Icons.verified_rounded, pilih: _verif, ketuk: () => _ubah(() => _verif = !_verif)),
                        ]),
                      ],
                      if (!tokoApple) _bagian('Talent', [
                        PilihanSaring(
                          label: 'Perempuan',
                          ikon: Icons.female_rounded,
                          pilih: _gender == 'P',
                          ketuk: () => _ubah(() => _gender = _gender == 'P' ? '' : 'P'),
                        ),
                        PilihanSaring(
                          label: 'Laki-laki',
                          ikon: Icons.male_rounded,
                          pilih: _gender == 'L',
                          ketuk: () => _ubah(() => _gender = _gender == 'L' ? '' : 'L'),
                        ),
                        PilihanSaring(label: 'Terverifikasi', ikon: Icons.verified_rounded, pilih: _verif, ketuk: () => _ubah(() => _verif = !_verif)),
                      ]),
                      if (!tokoApple) _bagian('Umur', [
                        for (final (a, b, l) in _kelompokUmur)
                          PilihanSaring(
                            label: l,
                            pilih: _umur.start == a && _umur.end == b,
                            ketuk: () => _ubah(() => _umur = (_umur.start == a && _umur.end == b) ? const RangeValues(_umurMin, _umurMaks) : RangeValues(a, b)),
                          ),
                        PilihanSaring(
                          label: umurSendiri ? '${_umur.start.round()}–${_umur.end >= _umurMaks ? '${_umurMaks.round()}+' : _umur.end.round()}' : 'Atur',
                          ikon: Icons.tune_rounded,
                          pilih: umurSendiri,
                          ketuk: _pilihUmur,
                        ),
                      ]),
                      const SizedBox(height: 4),
                    ],
                  ),
          ),
        ],
      ),
    );
  }

  bool _bukaSaring = false;

  Widget _tombolFilter(List<String> ringkas) {
    final aktif = ringkas.isNotEmpty;
    return TekanHidup(
      skala: .97,
      child: Material(
        color: aktif ? Colors.white : W.permukaan,
        shape: StadiumBorder(side: BorderSide(color: aktif ? Colors.white : W.garis)),
        child: InkWell(
          customBorder: const StadiumBorder(),
          splashColor: W.aksen.withValues(alpha: .2),
          onTap: () {
            HapticFeedback.selectionClick();
            setState(() => _bukaSaring = !_bukaSaring);
          },
          child: Padding(
            padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 9),
            child: Row(
              children: [
                Icon(Icons.tune_rounded, size: 18, color: aktif ? W.navy : W.aksen),
                const SizedBox(width: 8),
                Expanded(
                  child: Text(
                    aktif ? ringkas.join(' · ') : 'Filter',
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: TextStyle(color: aktif ? W.navy : W.teks2, fontWeight: FontWeight.w800, fontSize: 13),
                  ),
                ),
                AnimatedRotation(
                  turns: _bukaSaring ? .5 : 0,
                  duration: const Duration(milliseconds: 250),
                  curve: Curves.easeOutCubic,
                  child: Icon(Icons.expand_more_rounded, size: 20, color: aktif ? W.navy : W.redup),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }

  Widget _tombolUrut() => PopupMenuButton<String>(
    initialValue: _urut,
    tooltip: 'Urutkan',
    color: W.permukaan2,
    shape: RoundedRectangleBorder(
      borderRadius: BorderRadius.circular(16),
      side: const BorderSide(color: W.garis),
    ),
    onOpened: HapticFeedback.selectionClick,
    onSelected: (v) {
      HapticFeedback.selectionClick();
      _ubah(() => _urut = v);
    },
    itemBuilder: (_) => [
      for (final (k, l) in _pilihanUrut)
        PopupMenuItem(
          value: k,
          child: Row(
            children: [
              Icon(k == _urut ? Icons.radio_button_checked_rounded : Icons.radio_button_off_rounded, size: 18, color: k == _urut ? W.aksen : W.redup),
              const SizedBox(width: 10),
              Text(l, style: TextStyle(fontWeight: k == _urut ? FontWeight.w800 : FontWeight.w600)),
            ],
          ),
        ),
    ],
    child: Container(
      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
      decoration: BoxDecoration(
        color: _urut.isEmpty ? W.permukaan : Colors.white,
        borderRadius: BorderRadius.circular(99),
        border: Border.all(color: _urut.isEmpty ? W.garis : Colors.white),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Icon(Icons.swap_vert_rounded, size: 17, color: _urut.isEmpty ? W.aksen : W.navy),
          const SizedBox(width: 5),
          Text(
            _pilihanUrut.firstWhere((p) => p.$1 == _urut).$2,
            style: TextStyle(color: _urut.isEmpty ? W.teks2 : W.navy, fontWeight: FontWeight.w800, fontSize: 12.5),
          ),
          Icon(Icons.expand_more_rounded, size: 17, color: _urut.isEmpty ? W.redup : W.navy),
        ],
      ),
    ),
  );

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
        onRefresh: () {
          setState(() => _segarBaris++);
          return _muat(ulang: true);
        },
        child: CustomScrollView(
          controller: _gulir,
          slivers: [
            SliverToBoxAdapter(
              child: Padding(
                padding: const EdgeInsets.fromLTRB(20, 16, 20, 4),
                child: Row(
                  children: [
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            sapa,
                            style: const TextStyle(color: W.teks2, fontSize: 14.5, fontWeight: FontWeight.w600),
                          ),
                          const SizedBox(height: 2),
                          const Text(tokoApple ? 'Mau cerita apa malam ini?' : 'Mau ditemani siapa?', style: judul),
                        ],
                      ),
                    ),
                    Image.asset('assets/img/ceri-melambai.webp', width: 64),
                  ],
                ),
              ),
            ),
            if (s.masuk && s.customer)
              const SliverToBoxAdapter(
                child: Padding(padding: EdgeInsets.fromLTRB(20, 12, 20, 0), child: KartuMood()),
              ),
            /* Talent terakhir dipesan dan favorit (18 Des 2026). */
            if (s.masuk && s.customer)
              SliverToBoxAdapter(child: BarisTemanTerakhir(key: ValueKey(('teman', s.profil?['id'], _segarBaris)))),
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
                            },
                          ),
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
                    onPressed: () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => LayarFavorit(kunci: kunciFavorit))),
                    icon: const Icon(Icons.favorite_border_rounded),
                    label: const Text('Talent favorit'),
                  ),
                ),
              ),
            if (_daftar.isNotEmpty)
              SliverToBoxAdapter(
                child: Padding(
                  padding: const EdgeInsets.fromLTRB(22, 12, 16, 6),
                  child: Row(
                    children: [
                      AnimatedSwitcher(
                        duration: const Duration(milliseconds: 250),
                        transitionBuilder: (c, a) => FadeTransition(
                          opacity: a,
                          child: SlideTransition(
                            position: Tween(begin: const Offset(0, .4), end: Offset.zero).animate(a),
                            child: c,
                          ),
                        ),
                        child: Text(
                          '$_total talent',
                          key: ValueKey(_total),
                          style: const TextStyle(color: W.teks2, fontWeight: FontWeight.w800, fontSize: 13.5),
                        ),
                      ),
                      AnimatedSwitcher(
                        duration: const Duration(milliseconds: 220),
                        transitionBuilder: (c, a) => FadeTransition(
                          opacity: a,
                          child: ScaleTransition(scale: a, child: c),
                        ),
                        child: _jumlahAktif == 0
                            ? const SizedBox.shrink()
                            : TextButton(
                                key: const ValueKey('reset'),
                                onPressed: () {
                                  HapticFeedback.lightImpact();
                                  _reset();
                                },
                                style: TextButton.styleFrom(
                                  visualDensity: VisualDensity.compact,
                                  foregroundColor: W.aksen,
                                  padding: const EdgeInsets.symmetric(horizontal: 10),
                                ),
                                child: const Text('Hapus saringan', style: TextStyle(fontWeight: FontWeight.w800, fontSize: 12.5)),
                              ),
                      ),
                    ],
                  ),
                ),
              ),
            if (_galat != null && _daftar.isEmpty)
              SliverFillRemaining(
                hasScrollBody: false,
                child: Kosong(judulnya: 'Belum bisa memuat talent', isi: '$_galat', pose: 'kaget', aksi: () => _muat(ulang: true)),
              )
            else if (!_memuat && _daftar.isEmpty)
              const SliverFillRemaining(
                hasScrollBody: false,
                child: Kosong(judulnya: 'Belum ada yang cocok', isi: 'Coba kata kunci atau saringan lain.'),
              )
            else if (tokoApple)
              SliverPadding(
                padding: const EdgeInsets.fromLTRB(16, 4, 16, 24),
                sliver: SliverList.separated(
                  itemCount: _daftar.length,
                  separatorBuilder: (_, _) => const SizedBox(height: 12),
                  itemBuilder: (_, n) => KartuTeman(t: _daftar[n]),
                ),
              )
            else
              SliverPadding(
                padding: const EdgeInsets.fromLTRB(16, 4, 16, 24),
                sliver: SliverGrid(
                  gridDelegate: const SliverGridDelegateWithFixedCrossAxisCount(
                    crossAxisCount: 2,
                    mainAxisSpacing: 12,
                    crossAxisSpacing: 12,
                    childAspectRatio: .58,
                  ),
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

/// Kartu talent versi App Store: suara dan topik obrolan di depan, foto kecil.
class KartuTeman extends StatelessWidget {
  const KartuTeman({super.key, required this.t});
  final Map<String, dynamic> t;

  @override
  Widget build(BuildContext context) {
    final online = t['online'] == true;
    final rating = (t['rating'] as num?) ?? 0;
    final ulasan = (t['jumlah_rating'] as num?)?.toInt() ?? 0;
    final sesi = (t['order_selesai'] as num?)?.toInt() ?? 0;
    final jadwal = (t['jadwal_teks'] ?? '').toString().split(', ').first;
    final topik = '${t['hobi'] ?? ''}'.trim().isNotEmpty ? '${t['hobi']}'.trim() : '${t['minat'] ?? ''}'.trim();
    final suara = t['contoh_suara'];
    return Material(
      color: W.permukaan,
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(20), side: const BorderSide(color: W.garis)),
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        splashColor: W.aksen.withValues(alpha: .18),
        onTap: () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => DetailTalent(id: (t['id'] as num).toInt(), awal: t))),
        child: Padding(
          padding: const EdgeInsets.all(14),
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Row(children: [
              Hero(
                tag: 'foto-${t['id']}',
                child: ClipOval(
                  child: t['foto'] == null
                      ? Avatar(nama: '${t['nama']}', ukuran: 56)
                      : CachedNetworkImage(imageUrl: '${t['foto']}', width: 56, height: 56, fit: BoxFit.cover, memCacheWidth: 200, placeholder: (_, _) => Container(color: W.permukaan2)),
                ),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  Row(children: [
                    Flexible(
                      child: Text('${t['nama']}', maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(fontFamily: 'DMSerif', fontSize: 18)),
                    ),
                    if (t['terverifikasi'] == true) const Padding(padding: EdgeInsets.only(left: 4), child: Icon(Icons.verified_rounded, size: 16, color: W.aksen)),
                  ]),
                  const SizedBox(height: 2),
                  Text(
                    [if (sesi > 0) '$sesi sesi', if (ulasan > 0) '${rating > 0 ? '★ ${rating.toStringAsFixed(1)} · ' : ''}$ulasan ulasan', if (sesi == 0 && ulasan == 0) 'Talent baru'].join(' · '),
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: const TextStyle(fontSize: 12.5, fontWeight: FontWeight.w800, color: W.emas),
                  ),
                ]),
              ),
              const SizedBox(width: 8),
              if (online) const _Pil(teks: 'Online', titik: W.hijau) else if (jadwal.isNotEmpty) ConstrainedBox(constraints: const BoxConstraints(maxWidth: 120), child: _Pil(teks: jadwal)),
            ]),
            if (topik.isNotEmpty) ...[
              const SizedBox(height: 12),
              Text('Suka ngobrolin $topik', maxLines: 2, overflow: TextOverflow.ellipsis, style: const TextStyle(color: W.teks2, height: 1.45)),
            ],
            if (suara is Map) ...[
              const SizedBox(height: 10),
              TombolContohSuara(talentId: (t['id'] as num).toInt(), data: suara, judul: 'Dengarkan suaranya'),
            ],
            const SizedBox(height: 12),
            Row(children: [
              Expanded(
                child: Text('Mulai ${t['tarif_mulai_teks']}', maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(fontWeight: FontWeight.w800)),
              ),
              const Text('Lihat profil', style: TextStyle(color: W.aksen, fontWeight: FontWeight.w800, fontSize: 13)),
              const Icon(Icons.chevron_right_rounded, size: 18, color: W.aksen),
            ]),
          ]),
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
    final sesiSelesai = (t['order_selesai'] as num?)?.toInt() ?? 0;
    final jadwal = (t['jadwal_teks'] ?? '').toString().split(', ').first;
    return TekanHidup(
      child: Material(
        color: W.permukaan,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(20),
          side: const BorderSide(color: W.garis),
        ),
        clipBehavior: Clip.antiAlias,
        child: InkWell(
          splashColor: W.aksen.withValues(alpha: .18),
          onTap: () => Navigator.of(context).push(
            MaterialPageRoute(
              builder: (_) => DetailTalent(id: (t['id'] as num).toInt(), awal: t),
            ),
          ),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Expanded(
                child: Stack(
                  fit: StackFit.expand,
                  children: [
                    Hero(
                      tag: 'foto-${t['id']}',
                      child: t['foto'] == null
                          ? Container(
                              color: W.permukaan2,
                              alignment: Alignment.center,
                              child: Avatar(nama: '${t['nama']}', ukuran: 72),
                            )
                          : CachedNetworkImage(
                              imageUrl: '${t['foto']}',
                              fit: BoxFit.cover,
                              memCacheWidth: 420,
                              placeholder: (_, __) => Container(color: W.permukaan2),
                            ),
                    ),
                    const DecoratedBox(
                      decoration: BoxDecoration(
                        gradient: LinearGradient(
                          begin: Alignment.topCenter,
                          end: Alignment.bottomCenter,
                          colors: [Colors.transparent, Colors.transparent, Color(0xE60B1330)],
                          stops: [0, .5, 1],
                        ),
                      ),
                    ),
                    Positioned(
                      top: 8,
                      left: 8,
                      right: 8,
                      child: Row(
                        children: [
                          if (online) const _Pil(teks: 'Online', titik: W.hijau) else if (jadwal.isNotEmpty) Flexible(child: _Pil(teks: jadwal)),
                          const Spacer(),
                          if (rating > 0) _Pil(teks: '★ ${rating.toStringAsFixed(1)}'),
                        ],
                      ),
                    ),
                    Positioned(
                      left: 10,
                      right: 10,
                      bottom: 8,
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Row(
                            children: [
                              Flexible(
                                child: Text(
                                  '${t['nama']}, ${t['umur']}',
                                  maxLines: 1,
                                  overflow: TextOverflow.ellipsis,
                                  style: const TextStyle(fontFamily: 'DMSerif', fontSize: 17),
                                ),
                              ),
                              if (t['terverifikasi'] == true)
                                const Padding(
                                  padding: EdgeInsets.only(left: 4),
                                  child: Icon(Icons.verified_rounded, size: 16, color: W.aksen),
                                ),
                            ],
                          ),
                          Text(
                            '${t['kota']}',
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                            style: const TextStyle(fontSize: 12.5, color: W.teks2),
                          ),
                          const SizedBox(height: 2),
                          Text(
                            [
                              if (sesiSelesai > 0) '$sesiSelesai sesi',
                              if (jumlahUlasan > 0) '$jumlahUlasan ulasan',
                              if (sesiSelesai == 0 && jumlahUlasan == 0) 'Talent baru',
                            ].join('\n'),
                            style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w800, color: W.emas),
                          ),
                        ],
                      ),
                    ),
                  ],
                ),
              ),
              Padding(
                padding: const EdgeInsets.fromLTRB(12, 10, 12, 12),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    const Text(
                      'MULAI',
                      style: TextStyle(fontSize: 10.5, color: W.redup, fontWeight: FontWeight.w800, letterSpacing: .6),
                    ),
                    Text(
                      '${t['tarif_mulai_teks']}',
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: const TextStyle(fontSize: 15, fontWeight: FontWeight.w800),
                    ),
                  ],
                ),
              ),
            ],
          ),
        ),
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
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          if (titik != null) ...[
            Container(
              width: 7,
              height: 7,
              decoration: BoxDecoration(color: titik, shape: BoxShape.circle),
            ),
            const SizedBox(width: 5),
          ],
          Flexible(
            child: Text(
              teks,
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: const TextStyle(fontSize: 11, fontWeight: FontWeight.w800),
            ),
          ),
        ],
      ),
    );
  }
}

/// Efek tekan untuk kartu: sedikit mengecil saat disentuh, kembali saat
/// dilepas atau saat jari mulai menggulir. Tidak mengambil alih ketukan,
/// jadi InkWell di dalamnya tetap bekerja.
class TekanHidup extends StatefulWidget {
  const TekanHidup({super.key, required this.child, this.skala = .965});
  final Widget child;
  final double skala;
  @override
  State<TekanHidup> createState() => _TekanHidupState();
}

class _TekanHidupState extends State<TekanHidup> {
  bool _tekan = false;
  Offset? _awal;

  void _atur(bool v) {
    if (_tekan != v) setState(() => _tekan = v);
  }

  @override
  Widget build(BuildContext context) => Listener(
    onPointerDown: (e) {
      _awal = e.position;
      _atur(true);
    },
    onPointerMove: (e) {
      if (_awal != null && (e.position - _awal!).distance > 8) _atur(false);
    },
    onPointerUp: (_) => _atur(false),
    onPointerCancel: (_) => _atur(false),
    child: AnimatedScale(
      scale: _tekan ? widget.skala : 1,
      duration: Duration(milliseconds: _tekan ? 90 : 220),
      curve: _tekan ? Curves.easeOut : Curves.easeOutBack,
      child: widget.child,
    ),
  );
}

/// Tombol pilihan saringan: warna, bayangan, dan tanda centang berganti
/// dengan animasi, mengecil saat ditekan, ada riak dan getar halus.
class PilihanSaring extends StatefulWidget {
  const PilihanSaring({super.key, required this.label, required this.pilih, required this.ketuk, this.ikon});
  final String label;
  final bool pilih;
  final VoidCallback ketuk;
  final IconData? ikon;
  @override
  State<PilihanSaring> createState() => _PilihanSaringState();
}

class _PilihanSaringState extends State<PilihanSaring> {
  bool _tekan = false;

  @override
  Widget build(BuildContext context) {
    final p = widget.pilih;
    final warnaTeks = p ? W.navy : W.teks2;
    return AnimatedScale(
      scale: _tekan ? .92 : 1,
      duration: Duration(milliseconds: _tekan ? 80 : 260),
      curve: _tekan ? Curves.easeOut : Curves.easeOutBack,
      child: AnimatedContainer(
        duration: const Duration(milliseconds: 240),
        curve: Curves.easeOutCubic,
        decoration: BoxDecoration(
          borderRadius: BorderRadius.circular(99),
          gradient: p
              ? const LinearGradient(begin: Alignment.topLeft, end: Alignment.bottomRight, colors: [Colors.white, Color(0xFFD9E6FF)])
              : const LinearGradient(colors: [W.permukaan2, W.permukaan2]),
          border: Border.all(color: p ? Colors.white : W.garis, width: 1.2),
          boxShadow: [BoxShadow(color: p ? W.aksen.withValues(alpha: .45) : Colors.transparent, blurRadius: p ? 14 : 0, offset: const Offset(0, 4))],
        ),
        child: Material(
          type: MaterialType.transparency,
          child: InkWell(
            customBorder: const StadiumBorder(),
            splashColor: (p ? W.navy : W.aksen).withValues(alpha: .18),
            highlightColor: Colors.transparent,
            onTapDown: (_) => setState(() => _tekan = true),
            onTapCancel: () => setState(() => _tekan = false),
            onTap: () {
              setState(() => _tekan = false);
              HapticFeedback.selectionClick();
              widget.ketuk();
            },
            child: Padding(
              padding: const EdgeInsets.symmetric(horizontal: 13, vertical: 8),
              child: Row(
                mainAxisSize: MainAxisSize.min,
                children: [
                  if (widget.ikon != null)
                    Padding(
                      padding: const EdgeInsets.only(right: 6),
                      child: TweenAnimationBuilder<Color?>(
                        tween: ColorTween(end: p ? W.navy : W.aksen),
                        duration: const Duration(milliseconds: 220),
                        builder: (_, c, _) => Icon(widget.ikon, size: 16, color: c),
                      ),
                    ),
                  AnimatedDefaultTextStyle(
                    duration: const Duration(milliseconds: 200),
                    style: TextStyle(fontFamily: 'DMSans', color: warnaTeks, fontWeight: p ? FontWeight.w800 : FontWeight.w700, fontSize: 13),
                    child: Text(widget.label),
                  ),
                  AnimatedSize(
                    duration: const Duration(milliseconds: 220),
                    curve: Curves.easeOutBack,
                    child: p
                        ? const Padding(
                            padding: EdgeInsets.only(left: 6),
                            child: Icon(Icons.check_rounded, size: 15, color: W.navy),
                          )
                        : const SizedBox.shrink(),
                  ),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}
