import 'package:material_ui/material_ui.dart';

import '../api.dart';
import '../komponen.dart';
import '../tema.dart';

/// Kuis social battery, sama dengan di situs, dihitung di HP.
class KuisBaterai extends StatefulWidget {
  const KuisBaterai({super.key});
  @override
  State<KuisBaterai> createState() => _KuisBateraiState();
}

class _KuisBateraiState extends State<KuisBaterai> {
  static const soal = [
    ['habis ketemu banyak orang, kamu biasanya...', 'masih pengen lanjut main', 'lumayan capek, tapi oke', 'pengen langsung rebahan diem', 'butuh sehari penuh buat pulih'],
    ['notif grup chat 99+ pas kamu buka hp:', 'langsung baca semua', 'skim yang penting aja', 'mute dulu, nanti aja', 'pura-pura nggak liat seminggu'],
    ['ada yang ngajak ketemu mendadak malam ini:', 'gas!', 'oke, asal deket', 'mikir alasan dulu', '"aduh aku udah tidur" (padahal belum)'],
    ['telepon masuk dari orang yang kamu kenal:', 'angkat', 'angkat, sambil ngumpulin nyawa', 'biarin, nanti chat aja', 'hp langsung ditelungkupin'],
    ['hari ini kamu udah ngobrol sama banyak orang?', 'sedikit, masih pengen ngobrol', 'cukup', 'banyak, tenggorokan capek', 'kebanyakan, pengen jadi batu'],
    ['weekend ideal kamu:', 'acara rame bareng temen', 'nongkrong berdua', 'di kamar, nonton, sendirian', 'tidur. titik.'],
    ['pas ditanya "kamu kenapa?" kamu jawab:', 'cerita panjang', 'cerita dikit', '"nggak papa kok"', 'nggak dijawab, cuma senyum'],
    ['sekarang, badan dan kepala kamu rasanya:', 'segar', 'agak berat', 'ngantuk tapi kepala rame', 'kayak hp 1% yang lagi update'],
  ];
  static const hasil = [
    (75, 'senang', 'masih penuh!', Color(0xFF9DB8FF), 'energi sosialmu lagi bagus. pakai buat hal kecil yang berarti: tanya kabar satu temen yang belakangan diem.'),
    (45, 'mendengarkan', 'setengah, masih aman', Color(0xFF9DB8FF), 'kamu masih bisa, tapi jangan dipaksa full. sisain malam ini buat hal yang bikin tenang. nggak semua ajakan harus di-iya-in.'),
    (20, 'mengantuk', 'kamu lagi lowbat', Color(0xFFF4C86A), 'matiin notif sejam, minum air, rebahan tanpa scroll. ngecas itu bukan males, itu perawatan.'),
    (0, 'kaget', 'social battery kritis!', Color(0xFFFF7E9C), 'hari ini cukup. bilang "aku butuh istirahat dulu" itu boleh banget. kalau kepalanya masih rame, cerita aja. nggak harus rapi.'),
  ];

  int i = 0, skor = 0;

  @override
  Widget build(BuildContext context) {
    final selesai = i >= soal.length;
    return Scaffold(
      appBar: AppBar(title: const Text('Social battery')),
      body: Padding(
        padding: const EdgeInsets.fromLTRB(20, 4, 20, 24),
        child: AnimatedSwitcher(duration: const Duration(milliseconds: 250), child: selesai ? _hasil() : _soal()),
      ),
    );
  }

  Widget _soal() {
    final q = soal[i];
    return Column(key: ValueKey(i), crossAxisAlignment: CrossAxisAlignment.stretch, children: [
      ClipRRect(borderRadius: BorderRadius.circular(9), child: LinearProgressIndicator(value: i / soal.length, minHeight: 7, color: W.aksen, backgroundColor: W.garis)),
      const SizedBox(height: 18),
      Text('pertanyaan ${i + 1} dari ${soal.length}', style: const TextStyle(color: W.redup, fontWeight: FontWeight.w700)),
      const SizedBox(height: 6),
      Text(q[0], style: const TextStyle(fontFamily: 'DMSerif', fontSize: 25, height: 1.25)),
      const SizedBox(height: 18),
      for (var k = 1; k < q.length; k++)
        Padding(
          padding: const EdgeInsets.only(bottom: 10),
          child: Kartu(
            onTap: () => setState(() {
              skor += k - 1;
              i++;
            }),
            child: Text(q[k], style: const TextStyle(fontSize: 15.5, fontWeight: FontWeight.w600)),
          ),
        ),
    ]);
  }

  Widget _hasil() {
    final pct = (100 - skor / 24 * 100).round().clamp(1, 100);
    final h = hasil.firstWhere((x) => pct >= x.$1);
    return ListView(key: const ValueKey('hasil'), children: [
      Image.asset('assets/img/ceri-${h.$2}.webp', height: 130),
      const SizedBox(height: 16),
      ClipRRect(
        borderRadius: BorderRadius.circular(14),
        child: TweenAnimationBuilder<double>(
          tween: Tween(begin: 0, end: pct / 100),
          duration: const Duration(milliseconds: 900),
          builder: (_, v, __) => LinearProgressIndicator(value: v, minHeight: 26, color: h.$4, backgroundColor: W.garis),
        ),
      ),
      const SizedBox(height: 14),
      Text('$pct%', textAlign: TextAlign.center, style: const TextStyle(fontFamily: 'DMSerif', fontSize: 56, color: W.emas)),
      Text(h.$3, textAlign: TextAlign.center, style: const TextStyle(fontSize: 22, fontWeight: FontWeight.w800)),
      const SizedBox(height: 8),
      Text(h.$5, textAlign: TextAlign.center, style: subjudul),
      const SizedBox(height: 22),
      FilledButton(onPressed: () => Navigator.of(context).pushReplacement(MaterialPageRoute(builder: (_) => const CurhatCeri())), child: const Text('Curhat anonim ke Ceri')),
      const SizedBox(height: 8),
      OutlinedButton(onPressed: () => setState(() => i = skor = 0), child: const Text('Ulang kuis')),
      const SizedBox(height: 14),
      const Text('Kuis ini untuk refleksi ringan, bukan alat diagnosis.', textAlign: TextAlign.center, style: TextStyle(color: W.redup, fontSize: 12)),
    ]);
  }
}

/// Kotak curhat anonim ke Ceri.
class CurhatCeri extends StatefulWidget {
  const CurhatCeri({super.key});
  @override
  State<CurhatCeri> createState() => _CurhatCeriState();
}

class _CurhatCeriState extends State<CurhatCeri> {
  final isi = TextEditingController(), panggilan = TextEditingController();
  String suasana = '';
  bool izin = false, kirim = false;
  bool? krisis;
  static const pilihan = ['capek', 'sedih', 'bingung', 'cemas', 'kesel', 'kangen', 'kesepian', 'lega'];

  Future<void> _kirim() async {
    setState(() => kirim = true);
    try {
      final d = await Api.i.post('ceri/curhat', {'isi': isi.text, 'suasana': suasana.isEmpty ? 'lainnya' : suasana, 'panggilan': panggilan.text, 'izin': izin});
      setState(() => krisis = d['krisis'] == true);
    } catch (e) {
      if (mounted) kabar(context, e);
    } finally {
      if (mounted) setState(() => kirim = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Curhat ke Ceri')),
      body: krisis != null ? _terkirim() : _form(),
    );
  }

  Widget _terkirim() {
    return ListView(padding: const EdgeInsets.all(24), children: [
      Image.asset('assets/img/ceri-mendengarkan.webp', height: 130),
      const SizedBox(height: 14),
      const Text('Ceritamu sudah sampai ke Ceri', textAlign: TextAlign.center, style: judul),
      const SizedBox(height: 8),
      const Text('Makasih udah mau cerita. Kalau pengen ngobrol dua arah, teman cerita kami siap dengerin.', textAlign: TextAlign.center, style: subjudul),
      if (krisis == true) ...[const SizedBox(height: 18), const _KotakKrisis()],
      const SizedBox(height: 22),
      FilledButton(onPressed: () => Navigator.of(context).popUntil((r) => r.isFirst), child: const Text('Kembali')),
    ]);
  }

  Widget _form() {
    return ListView(padding: const EdgeInsets.fromLTRB(20, 4, 20, 32), children: [
      Row(children: [
        Image.asset('assets/img/ceri-mendengarkan.webp', width: 70),
        const SizedBox(width: 12),
        const Expanded(child: Text('Tulis aja apa yang lagi berat. Nggak perlu daftar, nggak perlu rapi.', style: subjudul)),
      ]),
      const SizedBox(height: 16),
      TextField(controller: isi, minLines: 6, maxLines: 12, maxLength: 1500, decoration: const InputDecoration(hintText: 'nggak tau kenapa, tapi...')),
      const SizedBox(height: 6),
      const Text('lagi ngerasa', style: TextStyle(fontWeight: FontWeight.w800, color: W.teks2)),
      const SizedBox(height: 8),
      Wrap(spacing: 8, runSpacing: 8, children: [
        for (final p in pilihan) ChoiceChip(label: Text(p), selected: suasana == p, onSelected: (_) => setState(() => suasana = suasana == p ? '' : p)),
      ]),
      const SizedBox(height: 16),
      TextField(controller: panggilan, decoration: const InputDecoration(hintText: 'nama panggilan (boleh kosong / samaran)')),
      const SizedBox(height: 8),
      CheckboxListTile(
        value: izin,
        onChanged: (v) => setState(() => izin = v ?? false),
        contentPadding: EdgeInsets.zero,
        controlAffinity: ListTileControlAffinity.leading,
        title: const Text('Boleh dibales Ceri lewat konten, tanpa nama dan tanpa detail yang bisa ngenalin aku.', style: TextStyle(fontSize: 13.5, color: W.teks2)),
      ),
      const SizedBox(height: 8),
      FilledButton(onPressed: kirim ? null : _kirim, child: Text(kirim ? 'Mengirim…' : 'Kirim ke Ceri')),
      const SizedBox(height: 18),
      const _KotakKrisis(),
    ]);
  }
}

class _KotakKrisis extends StatelessWidget {
  const _KotakKrisis();
  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(color: const Color(0x33B4456B), borderRadius: BorderRadius.circular(16), border: Border.all(color: const Color(0x66FF8FAB))),
      child: const Text(
        'Kalau kamu sedang dalam bahaya atau kepikiran menyakiti diri sendiri, tolong jangan dipendam sendirian. Hubungi orang yang kamu percaya, atau layanan kesehatan jiwa Kemenkes di 119 ext. 8 (gratis, juga lewat healing119.id). Dalam keadaan darurat, telepon 112. TemanCerita adalah teman ngobrol, bukan layanan krisis atau pengganti tenaga profesional.',
        style: TextStyle(fontSize: 13, height: 1.55, color: Color(0xFFFFE1E8)),
      ),
    );
  }
}
