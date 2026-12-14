import 'package:intl/intl.dart';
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
  const _BarisEmoji({required this.pilih, required this.onPilih, this.besar = 30});
  final int? pilih;
  final ValueChanged<int>? onPilih;
  final double besar;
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

  @override
  Widget build(BuildContext context) {
    if (d == null || d!['gagal'] == true) return const SizedBox.shrink();
    final hi = d!['hari_ini'] as Map?;
    final skor = (hi?['skor'] as num?)?.toInt();
    final riwayat = ((d!['riwayat'] as List?) ?? const []).cast<Map>();
    final peta = {for (final r in riwayat) '${r['tanggal']}': (r['skor'] as num).toInt()};
    final beruntun = ((d!['ringkas'] as Map?)?['beruntun'] as num? ?? 0).toInt();
    final hari = List.generate(7, (i) => DateTime.now().subtract(Duration(days: 6 - i)));
    final fmt = DateFormat('yyyy-MM-dd');

    return Container(
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(
        borderRadius: BorderRadius.circular(22),
        gradient: const LinearGradient(begin: Alignment.topLeft, end: Alignment.bottomRight, colors: [Color(0xFF1C2C5A), Color(0xFF152348)]),
        border: Border.all(color: W.garis),
      ),
      child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
        Row(children: [
          Expanded(
            child: Text(
              skor == null ? 'Gimana perasaanmu hari ini?' : 'Hari ini kamu merasa ${(_labelBawaan[skor] ?? '').toLowerCase()} ${moodEmoji[skor]}',
              style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 15.5),
            ),
          ),
          if (beruntun >= 2)
            Container(
              padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 4),
              decoration: BoxDecoration(color: W.emas.withValues(alpha: .16), borderRadius: BorderRadius.circular(99)),
              child: Text('🔥 $beruntun hari', style: const TextStyle(color: W.emas, fontWeight: FontWeight.w800, fontSize: 12)),
            ),
        ]),
        const SizedBox(height: 12),
        if (skor == null)
          _BarisEmoji(pilih: null, onPilih: _isi, besar: 24)
        else
          Row(
            mainAxisAlignment: MainAxisAlignment.spaceBetween,
            children: [
              for (final h in hari)
                Column(children: [
                  Container(
                    width: 34,
                    height: 34,
                    alignment: Alignment.center,
                    decoration: BoxDecoration(
                      shape: BoxShape.circle,
                      color: peta[fmt.format(h)] != null ? moodWarna[peta[fmt.format(h)]]!.withValues(alpha: .2) : W.permukaan,
                      border: fmt.format(h) == fmt.format(DateTime.now()) ? Border.all(color: W.aksen, width: 1.5) : null,
                    ),
                    child: Text(peta[fmt.format(h)] != null ? moodEmoji[peta[fmt.format(h)]]! : '·',
                        style: TextStyle(fontSize: peta[fmt.format(h)] != null ? 17 : 16, color: W.redup)),
                  ),
                  const SizedBox(height: 4),
                  Text(_hariPendek[h.weekday - 1], style: const TextStyle(color: W.redup, fontSize: 11, fontWeight: FontWeight.w700)),
                ]),
            ],
          ),
        const SizedBox(height: 6),
        Row(children: [
          TextButton.icon(
            onPressed: () async {
              await Navigator.of(context).push(MaterialPageRoute(builder: (_) => const LayarMood()));
              _muat();
            },
            icon: const Icon(Icons.insights_rounded, size: 18),
            label: const Text('Riwayat mood'),
          ),
          const Spacer(),
          if (skor != null) TextButton(onPressed: () => _isi(null), child: const Text('Ubah')),
        ]),
      ]),
    );
  }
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
              Text(moodEmoji[(r['skor'] as num).toInt()]!, style: const TextStyle(fontSize: 26)),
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
