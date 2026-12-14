import 'package:intl/intl.dart';
import 'package:flutter/services.dart';
import 'package:material_ui/material_ui.dart';

import '../api.dart';
import '../komponen.dart';
import '../tema.dart';

/// Mood harian (12 Des 2026): satu ketukan sehari, catatan pendek opsional.
/// Catatannya pribadi, hanya pemilik akun yang bisa melihat.
const moodEmoji = {1: '😢', 2: '😕', 3: '😐', 4: '🙂', 5: '😄'};
const moodWarna = {
  1: Color(0xFF7C8DB8),
  2: Color(0xFF8FB6FF),
  3: Color(0xFFC9D7F5),
  4: Color(0xFF5BE0A6),
  5: Color(0xFFF4C86A),
};
const _hariPendek = ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'];
const _hariPanjang = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];
const _bulan = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
const _bulanPanjang = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
String _tglPendek(DateTime d) => '${d.day} ${_bulan[d.month - 1]}';
String _tglPanjang(DateTime d) => '${_hariPanjang[d.weekday - 1]}, ${d.day} ${_bulanPanjang[d.month - 1]}';
const _labelBawaan = {1: 'Berat banget', 2: 'Kurang baik', 3: 'Biasa saja', 4: 'Baik', 5: 'Senang sekali'};

Future<bool> isiMood(BuildContext context, {int? awal, String? catatan}) async {
  final r = await showModalBottomSheet<bool>(
    context: context,
    isScrollControlled: true,
    backgroundColor: W.permukaan,
    shape: const RoundedRectangleBorder(borderRadius: BorderRadius.vertical(top: Radius.circular(24))),
    builder: (_) => _LembarMood(awal: awal, catatan: catatan),
  );
  return r == true;
}

class _LembarMood extends StatefulWidget {
  const _LembarMood({this.awal, this.catatan});
  final int? awal;
  final String? catatan;
  @override
  State<_LembarMood> createState() => _LembarMoodState();
}

class _LembarMoodState extends State<_LembarMood> {
  int? skor;
  late final _catatan = TextEditingController(text: widget.catatan ?? '');
  bool sibuk = false;

  @override
  void initState() {
    super.initState();
    skor = widget.awal;
  }

  @override
  void dispose() {
    _catatan.dispose();
    super.dispose();
  }

  Future<void> _simpan() async {
    if (skor == null) return;
    setState(() => sibuk = true);
    try {
      await Api.i.post('mood', {'skor': skor, 'catatan': _catatan.text.trim()});
      if (mounted) Navigator.pop(context, true);
    } catch (e) {
      if (mounted) {
        setState(() => sibuk = false);
        kabar(context, e);
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: EdgeInsets.fromLTRB(20, 10, 20, 20 + MediaQuery.of(context).viewInsets.bottom),
      child: SafeArea(
        top: false,
        child: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.stretch, children: [
          Center(child: Container(width: 40, height: 4, margin: const EdgeInsets.only(bottom: 16), decoration: BoxDecoration(color: W.garis, borderRadius: BorderRadius.circular(9)))),
          const Text('Gimana perasaanmu hari ini?', style: TextStyle(fontSize: 18, fontWeight: FontWeight.w800)),
          const SizedBox(height: 4),
          const Text('Cuma kamu yang bisa melihat catatan ini.', style: TextStyle(color: W.teks2, fontSize: 13)),
          const SizedBox(height: 16),
          _BarisEmoji(pilih: skor, onPilih: sibuk ? null : (v) => setState(() => skor = v)),
          const SizedBox(height: 8),
          AnimatedSwitcher(
            duration: const Duration(milliseconds: 200),
            child: Text(
              skor == null ? 'Ketuk salah satu' : _labelBawaan[skor]!,
              key: ValueKey(skor),
              textAlign: TextAlign.center,
              style: TextStyle(color: skor == null ? W.redup : moodWarna[skor], fontWeight: FontWeight.w800),
            ),
          ),
          const SizedBox(height: 14),
          TextField(
            controller: _catatan,
            maxLength: 300,
            maxLines: 3,
            minLines: 2,
            decoration: const InputDecoration(hintText: 'Apa yang bikin kamu merasa begitu? (opsional)'),
          ),
          const SizedBox(height: 8),
          FilledButton(onPressed: skor == null || sibuk ? null : _simpan, child: Text(sibuk ? 'Menyimpan…' : 'Simpan')),
        ]),
      ),
    );
  }
}

class _BarisEmoji extends StatelessWidget {
  const _BarisEmoji({required this.pilih, required this.onPilih});
  final int? pilih;
  final ValueChanged<int>? onPilih;
  static const double besar = 30;
  @override
  Widget build(BuildContext context) => Row(
        mainAxisAlignment: MainAxisAlignment.spaceBetween,
        children: [
          for (var v = 1; v <= 5; v++)
            GestureDetector(
              onTap: onPilih == null ? null : () => onPilih!(v),
              child: AnimatedContainer(
                duration: const Duration(milliseconds: 220),
                curve: Curves.easeOutBack,
                width: besar + 26,
                height: besar + 26,
                alignment: Alignment.center,
                decoration: BoxDecoration(
                  shape: BoxShape.circle,
                  color: pilih == v ? moodWarna[v]!.withValues(alpha: .22) : W.permukaan2,
                  border: Border.all(color: pilih == v ? moodWarna[v]! : Colors.transparent, width: 2),
                ),
                child: AnimatedScale(
                  scale: pilih == v ? 1.18 : (pilih == null ? 1 : .9),
                  duration: const Duration(milliseconds: 220),
                  child: Text(moodEmoji[v]!, style: TextStyle(fontSize: besar)),
                ),
              ),
            ),
        ],
      );
}

/// Kartu di beranda customer: isi mood hari ini dan lihat 7 hari terakhir.
class KartuMood extends StatefulWidget {
  const KartuMood({super.key});
  @override
  State<KartuMood> createState() => _KartuMoodState();
}

class _KartuMoodState extends State<KartuMood> {
  Map<String, dynamic>? d;

  @override
  void initState() {
    super.initState();
    _muat();
  }

  Future<void> _muat() async {
    try {
      final j = await Api.i.get('mood', {'hari': '7'});
      if (mounted) setState(() => d = j);
    } catch (_) {
      /* Server lama tanpa mood: kartunya disembunyikan. */
      if (mounted) setState(() => d = const {'gagal': true});
    }
  }

  Future<void> _isi(int? awal) async {
    final hi = d?['hari_ini'] as Map?;
    if (await isiMood(context, awal: awal ?? (hi?['skor'] as num?)?.toInt(), catatan: hi?['catatan'] as String?)) _muat();
  }

  Future<void> _bukaRiwayat() async {
    HapticFeedback.selectionClick();
    await Navigator.of(context).push(MaterialPageRoute(builder: (_) => const LayarMood()));
    _muat();
  }

  @override
  Widget build(BuildContext context) {
    if (d == null || d!['gagal'] == true) return const SizedBox.shrink();
    final hi = d!['hari_ini'] as Map?;
    final skor = (hi?['skor'] as num?)?.toInt();
    final catatan = (hi?['catatan'] as String? ?? '').trim();
    final riwayat = ((d!['riwayat'] as List?) ?? const []).cast<Map>();
    final peta = {for (final r in riwayat) '${r['tanggal']}': (r['skor'] as num).toInt()};
    final beruntun = ((d!['ringkas'] as Map?)?['beruntun'] as num? ?? 0).toInt();
    final kini = DateTime.now();
    final hari = List.generate(7, (i) => kini.subtract(Duration(days: 6 - i)));
    final fmt = DateFormat('yyyy-MM-dd');
    final warna = skor == null ? W.aksen : moodWarna[skor]!;

    return AnimatedContainer(
      duration: const Duration(milliseconds: 400),
      curve: Curves.easeOutCubic,
      clipBehavior: Clip.antiAlias,
      decoration: BoxDecoration(
        borderRadius: BorderRadius.circular(26),
        gradient: LinearGradient(
          begin: Alignment.topLeft,
          end: Alignment.bottomRight,
          colors: [Color.lerp(const Color(0xFF1D2F63), warna, .14)!, const Color(0xFF121E45)],
        ),
        border: Border.all(color: Color.lerp(W.garis, warna, .25)!),
        boxShadow: [BoxShadow(color: warna.withValues(alpha: .10), blurRadius: 24, offset: const Offset(0, 10))],
      ),
      child: Stack(children: [
        // cahaya lembut di pojok, warnanya ikut mood hari ini
        Positioned(
          right: -46,
          top: -56,
          child: AnimatedContainer(
            duration: const Duration(milliseconds: 400),
            width: 170,
            height: 170,
            decoration: BoxDecoration(
              shape: BoxShape.circle,
              gradient: RadialGradient(colors: [warna.withValues(alpha: .28), warna.withValues(alpha: 0)]),
            ),
          ),
        ),
        Padding(
          padding: const EdgeInsets.fromLTRB(18, 16, 18, 12),
          child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
            Row(children: [
              Text(_tglPanjang(kini).toUpperCase(), style: const TextStyle(color: W.redup, fontWeight: FontWeight.w800, fontSize: 11, letterSpacing: 1)),
              const Spacer(),
              if (beruntun >= 2)
                Container(
                  padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
                  decoration: BoxDecoration(
                    gradient: LinearGradient(colors: [W.emas.withValues(alpha: .26), W.emas.withValues(alpha: .12)]),
                    borderRadius: BorderRadius.circular(99),
                    border: Border.all(color: W.emas.withValues(alpha: .35)),
                  ),
                  child: Row(mainAxisSize: MainAxisSize.min, children: [
                    const Icon(Icons.local_fire_department_rounded, size: 15, color: W.emas),
                    const SizedBox(width: 3),
                    Text('$beruntun hari', style: const TextStyle(color: W.emas, fontWeight: FontWeight.w800, fontSize: 12)),
                  ]),
                ),
            ]),
            const SizedBox(height: 6),
            AnimatedSwitcher(
              duration: const Duration(milliseconds: 300),
              layoutBuilder: (kini, lama) => Stack(alignment: Alignment.topLeft, children: [...lama, ?kini]),
              child: skor == null
                  ? const Text('Gimana perasaanmu\nhari ini?',
                      key: ValueKey('tanya'), style: TextStyle(fontFamily: 'DMSerif', fontSize: 24, height: 1.15))
                  : Row(key: ValueKey('isi$skor'), children: [
                      Container(
                        width: 56,
                        height: 56,
                        alignment: Alignment.center,
                        decoration: BoxDecoration(
                          shape: BoxShape.circle,
                          color: warna.withValues(alpha: .2),
                          border: Border.all(color: warna.withValues(alpha: .7), width: 2),
                          boxShadow: [BoxShadow(color: warna.withValues(alpha: .35), blurRadius: 16)],
                        ),
                        child: Text(moodEmoji[skor]!, style: const TextStyle(fontSize: 28, fontFamilyFallback: _emoji)),
                      ),
                      const SizedBox(width: 14),
                      Expanded(
                        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                          const Text('Hari ini kamu merasa', style: TextStyle(color: W.teks2, fontSize: 13, fontWeight: FontWeight.w600)),
                          Text(_labelBawaan[skor] ?? '', style: TextStyle(fontFamily: 'DMSerif', fontSize: 23, color: warna, height: 1.2)),
                          if (catatan.isNotEmpty)
                            Text('“$catatan”', maxLines: 1, overflow: TextOverflow.ellipsis,
                                style: const TextStyle(color: W.redup, fontSize: 12.5, fontStyle: FontStyle.italic)),
                        ]),
                      ),
                    ]),
            ),
            const SizedBox(height: 14),
            if (skor == null) ...[
              Row(children: [
                for (var v = 1; v <= 5; v++) ...[
                  if (v > 1) const SizedBox(width: 8),
                  Expanded(child: _TombolMood(nilai: v, ketuk: () => _isi(v))),
                ],
              ]),
              const SizedBox(height: 10),
              const Text('Ketuk satu, catatan boleh dikosongkan. Hanya kamu yang bisa melihat.',
                  textAlign: TextAlign.center, style: TextStyle(color: W.redup, fontSize: 11.5)),
            ] else
              Container(
                padding: const EdgeInsets.fromLTRB(8, 10, 8, 8),
                decoration: BoxDecoration(color: const Color(0x33000000), borderRadius: BorderRadius.circular(18)),
                child: Row(mainAxisAlignment: MainAxisAlignment.spaceAround, children: [
                  for (final h in hari)
                    () {
                      final s = peta[fmt.format(h)];
                      final hariIni = fmt.format(h) == fmt.format(kini);
                      return Column(children: [
                        Container(
                          width: 32,
                          height: 32,
                          alignment: Alignment.center,
                          decoration: BoxDecoration(
                            shape: BoxShape.circle,
                            color: s != null ? moodWarna[s]!.withValues(alpha: .22) : Colors.white.withValues(alpha: .04),
                            border: Border.all(color: hariIni ? W.aksen : Colors.transparent, width: 1.6),
                          ),
                          child: s != null
                              ? Text(moodEmoji[s]!, style: const TextStyle(fontSize: 16, fontFamilyFallback: _emoji))
                              : Container(width: 5, height: 5, decoration: const BoxDecoration(color: W.garis, shape: BoxShape.circle)),
                        ),
                        const SizedBox(height: 5),
                        Text(hariIni ? 'Hari ini' : _hariPendek[h.weekday - 1],
                            style: TextStyle(color: hariIni ? W.aksen : W.redup, fontSize: 10.5, fontWeight: FontWeight.w800)),
                      ]);
                    }(),
                ]),
              ),
            const SizedBox(height: 10),
            Row(children: [
              _TombolKecil(ikon: Icons.insights_rounded, label: 'Riwayat mood', ketuk: _bukaRiwayat),
              const Spacer(),
              if (skor != null) _TombolKecil(ikon: Icons.edit_rounded, label: 'Ubah', ketuk: () => _isi(null)),
            ]),
          ]),
        ),
      ]),
    );
  }
}

/// Android memakai emoji bawaan; nama ini hanya terpakai di uji tampilan.
const _emoji = ['NotoColorEmoji'];
const _labelPendek = {1: 'Berat', 2: 'Kurang', 3: 'Biasa', 4: 'Baik', 5: 'Senang'};

/// Tombol pilihan mood di beranda: memantul saat ditekan, bercahaya
/// sesuai warnanya, getar halus saat dipilih.
class _TombolMood extends StatefulWidget {
  const _TombolMood({required this.nilai, required this.ketuk});
  final int nilai;
  final VoidCallback ketuk;
  @override
  State<_TombolMood> createState() => _TombolMoodState();
}

class _TombolMoodState extends State<_TombolMood> {
  bool _tekan = false;

  @override
  Widget build(BuildContext context) {
    final w = moodWarna[widget.nilai]!;
    return GestureDetector(
      onTapDown: (_) => setState(() => _tekan = true),
      onTapCancel: () => setState(() => _tekan = false),
      onTap: () async {
        HapticFeedback.mediumImpact();
        await Future<void>.delayed(const Duration(milliseconds: 120));
        if (!mounted) return;
        setState(() => _tekan = false);
        widget.ketuk();
      },
      child: AnimatedScale(
        scale: _tekan ? .9 : 1,
        duration: Duration(milliseconds: _tekan ? 90 : 300),
        curve: _tekan ? Curves.easeOut : Curves.elasticOut,
        child: AnimatedContainer(
          duration: const Duration(milliseconds: 180),
          padding: const EdgeInsets.symmetric(vertical: 11),
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(18),
            gradient: LinearGradient(
              begin: Alignment.topCenter,
              end: Alignment.bottomCenter,
              colors: [w.withValues(alpha: _tekan ? .34 : .16), w.withValues(alpha: _tekan ? .18 : .06)],
            ),
            border: Border.all(color: w.withValues(alpha: _tekan ? .9 : .28), width: 1.3),
            boxShadow: [BoxShadow(color: w.withValues(alpha: _tekan ? .4 : 0), blurRadius: 16)],
          ),
          child: Column(children: [
            AnimatedScale(
              scale: _tekan ? 1.25 : 1,
              duration: const Duration(milliseconds: 160),
              child: Text(moodEmoji[widget.nilai]!, style: const TextStyle(fontSize: 26, fontFamilyFallback: _emoji)),
            ),
            const SizedBox(height: 5),
            Text(_labelPendek[widget.nilai]!, style: TextStyle(color: w, fontSize: 11, fontWeight: FontWeight.w800)),
          ]),
        ),
      ),
    );
  }
}

class _TombolKecil extends StatelessWidget {
  const _TombolKecil({required this.ikon, required this.label, required this.ketuk});
  final IconData ikon;
  final String label;
  final VoidCallback ketuk;
  @override
  Widget build(BuildContext context) => Material(
        color: Colors.white.withValues(alpha: .06),
        shape: const StadiumBorder(),
        child: InkWell(
          customBorder: const StadiumBorder(),
          splashColor: W.aksen.withValues(alpha: .2),
          onTap: () {
            HapticFeedback.selectionClick();
            ketuk();
          },
          child: Padding(
            padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 7),
            child: Row(mainAxisSize: MainAxisSize.min, children: [
              Icon(ikon, size: 16, color: W.aksen),
              const SizedBox(width: 6),
              Text(label, style: const TextStyle(color: W.teks2, fontWeight: FontWeight.w800, fontSize: 12.5)),
            ]),
          ),
        ),
      );
}

/// Riwayat 30 hari: ringkasan, grafik titik, dan daftar catatan.
class LayarMood extends StatefulWidget {
  const LayarMood({super.key});
  @override
  State<LayarMood> createState() => _LayarMoodState();
}

class _LayarMoodState extends State<LayarMood> {
  Map<String, dynamic>? d;
  Object? galat;

  @override
  void initState() {
    super.initState();
    _muat();
  }

  Future<void> _muat() async {
    try {
      final j = await Api.i.get('mood', {'hari': '30'});
      if (mounted) setState(() => (d = j, galat = null));
    } catch (e) {
      if (mounted) setState(() => galat = e);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Mood harianku')),
      floatingActionButton: d == null
          ? null
          : FloatingActionButton.extended(
              onPressed: () async {
                final hi = d!['hari_ini'] as Map?;
                if (await isiMood(context, awal: (hi?['skor'] as num?)?.toInt(), catatan: hi?['catatan'] as String?)) _muat();
              },
              icon: const Icon(Icons.edit_rounded),
              label: Text(d!['hari_ini'] == null ? 'Isi hari ini' : 'Ubah hari ini'),
            ),
      body: d == null
          ? (galat != null ? Kosong(judulnya: 'Belum bisa dimuat', isi: '$galat', pose: 'kaget', aksi: _muat) : const Memuat())
          : RefreshIndicator(onRefresh: _muat, color: W.navy, backgroundColor: Colors.white, child: _isi()),
    );
  }

  Widget _isi() {
    final riwayat = ((d!['riwayat'] as List?) ?? const []).cast<Map>();
    final rk = (d!['ringkas'] as Map?) ?? {};
    if (riwayat.isEmpty) {
      return ListView(children: const [
        SizedBox(height: 60),
        Kosong(judulnya: 'Belum ada catatan', isi: 'Isi mood tiap hari, nanti polanya kelihatan di sini. Cuma kamu yang bisa melihatnya.', pose: 'mendengarkan'),
      ]);
    }
    final peta = {for (final r in riwayat) '${r['tanggal']}': (r['skor'] as num).toInt()};
    final fmt = DateFormat('yyyy-MM-dd');
    final hari = List.generate(30, (i) => DateTime.now().subtract(Duration(days: 29 - i)));
    final tersering = (rk['tersering'] as num?)?.toInt();
    return ListView(padding: const EdgeInsets.fromLTRB(16, 6, 16, 100), children: [
      Row(children: [
        Expanded(child: _Angka(judul: 'Rata-rata', isi: rk['rata'] == null ? '-' : '${rk['rata']}'.replaceAll('.', ','), ikon: Icons.equalizer_rounded)),
        const SizedBox(width: 10),
        Expanded(child: _Angka(judul: 'Beruntun', isi: '${rk['beruntun'] ?? 0} hari', ikon: Icons.local_fire_department_rounded)),
        const SizedBox(width: 10),
        Expanded(child: _Angka(judul: 'Paling sering', isi: tersering == null ? '-' : moodEmoji[tersering]!, ikon: Icons.favorite_rounded)),
      ]),
      const SizedBox(height: 14),
      Kartu(
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          const Text('30 hari terakhir', style: TextStyle(fontWeight: FontWeight.w800)),
          const SizedBox(height: 12),
          SizedBox(
            height: 120,
            child: Row(crossAxisAlignment: CrossAxisAlignment.end, children: [
              for (final h in hari)
                Expanded(
                  child: Padding(
                    padding: const EdgeInsets.symmetric(horizontal: 1.5),
                    child: TweenAnimationBuilder<double>(
                      tween: Tween(begin: 0, end: (peta[fmt.format(h)] ?? 0) / 5),
                      duration: const Duration(milliseconds: 700),
                      curve: Curves.easeOutCubic,
                      builder: (_, v, _) => Container(
                        height: peta[fmt.format(h)] == null ? 4 : 120 * v,
                        decoration: BoxDecoration(
                          color: peta[fmt.format(h)] == null ? W.garis : moodWarna[peta[fmt.format(h)]],
                          borderRadius: BorderRadius.circular(4),
                        ),
                      ),
                    ),
                  ),
                ),
            ]),
          ),
          const SizedBox(height: 6),
          Row(children: [
            Text(_tglPendek(hari.first), style: const TextStyle(color: W.redup, fontSize: 11)),
            const Spacer(),
            const Text('Hari ini', style: TextStyle(color: W.redup, fontSize: 11)),
          ]),
        ]),
      ),
      const JudulBagian('Catatan'),
      for (final r in riwayat)
        Padding(
          padding: const EdgeInsets.only(bottom: 8),
          child: Kartu(
            child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text(moodEmoji[(r['skor'] as num).toInt()]!, style: const TextStyle(fontSize: 26, fontFamilyFallback: _emoji)),
              const SizedBox(width: 12),
              Expanded(
                child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  Text('${r['label']}', style: TextStyle(fontWeight: FontWeight.w800, color: moodWarna[(r['skor'] as num).toInt()])),
                  Text(_tglPanjang(DateTime.parse('${r['tanggal']}')), style: const TextStyle(color: W.redup, fontSize: 12)),
                  if ((r['catatan'] ?? '').toString().isNotEmpty) ...[
                    const SizedBox(height: 6),
                    Text('${r['catatan']}', style: const TextStyle(color: W.teks2, height: 1.4)),
                  ],
                ]),
              ),
            ]),
          ),
        ),
      if (riwayat.where((r) => (r['skor'] as num) <= 2).length >= 3)
        Padding(
          padding: const EdgeInsets.only(top: 6),
          child: Kartu(
            child: Row(children: [
              Image.asset('assets/img/ceri-mendengarkan.webp', width: 56),
              const SizedBox(width: 12),
              const Expanded(
                child: Text('Beberapa hari ini terasa berat ya. Kalau mau, cerita ke teman ngobrol bisa bikin lebih ringan. Kamu nggak sendirian.',
                    style: TextStyle(color: W.teks2, height: 1.45)),
              ),
            ]),
          ),
        ),
    ]);
  }
}

class _Angka extends StatelessWidget {
  const _Angka({required this.judul, required this.isi, required this.ikon});
  final String judul, isi;
  final IconData ikon;
  @override
  Widget build(BuildContext context) => Container(
        padding: const EdgeInsets.all(12),
        decoration: BoxDecoration(color: W.permukaan, borderRadius: BorderRadius.circular(16), border: Border.all(color: W.garis)),
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Icon(ikon, size: 18, color: W.aksen),
          const SizedBox(height: 6),
          Text(isi, style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w800)),
          Text(judul, style: const TextStyle(color: W.redup, fontSize: 12)),
        ]),
      );
}
