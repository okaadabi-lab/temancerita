import 'package:material_ui/material_ui.dart';

import '../api.dart';
import '../tema.dart';

/// Layar perkenalan saat aplikasi pertama kali dibuka (12 Des 2026).
/// Empat halaman bersama Ceri, bisa dilewati kapan saja.
class LayarKenalan extends StatefulWidget {
  const LayarKenalan({super.key, required this.selesai});
  final Future<void> Function() selesai;
  @override
  State<LayarKenalan> createState() => _LayarKenalanState();
}

class _LayarKenalanState extends State<LayarKenalan> {
  final _halaman = PageController();
  int i = 0;

  static const _isi = [
    (
      'melambai',
      'Hai, aku Ceri!',
      'Di TemanCerita kamu bisa cerita apa saja ke teman ngobrol yang siap mendengarkan, tanpa dihakimi.',
      [Color(0xFF2A55C9), Color(0xFF0B1F63)],
    ),
    (
      'mendengarkan',
      'Pilih cara ngobrolmu',
      tokoApple
          ? 'Sleep call sampai kamu tertidur, atau telepon santai buat cerita harimu. Dengarkan contoh suaranya dulu sebelum memilih.'
          : 'Chat, voice note, telepon, atau video call. Ruang sesinya menyesuaikan layanan yang kamu pesan, jadi fokus ke yang kamu butuhkan.',
      [Color(0xFF3B2A8F), Color(0xFF151A52)],
    ),
    (
      'senang',
      tokoResmi ? 'Bayar pakai saldo' : 'Bayar sekali scan',
      tokoResmi
          ? 'Pesanan dibayar dari saldo akunmu. Masih seru? Perpanjang sesi atau beri tip langsung dari ruang chat.'
          : 'Bayar pakai QRIS atau saldo, langsung lunas tanpa kirim bukti. Masih seru? Perpanjang sesi atau beri tip langsung dari ruang chat.',
      [Color(0xFF1E6B6B), Color(0xFF0B2A3A)],
    ),
    (
      'mengantuk',
      'Kenali perasaanmu',
      'Catat mood harianmu dengan satu ketukan. Polanya kelihatan dari hari ke hari, dan cuma kamu yang bisa melihatnya.',
      [Color(0xFF6B3A7A), Color(0xFF1C1840)],
    ),
  ];

  @override
  void dispose() {
    _halaman.dispose();
    super.dispose();
  }

  void _lanjut() {
    if (i == _isi.length - 1) {
      widget.selesai();
    } else {
      _halaman.nextPage(duration: const Duration(milliseconds: 380), curve: Curves.easeOutCubic);
    }
  }

  @override
  Widget build(BuildContext context) {
    final warna = _isi[i].$4;
    return Scaffold(
      body: AnimatedContainer(
        duration: const Duration(milliseconds: 450),
        decoration: BoxDecoration(gradient: LinearGradient(begin: Alignment.topCenter, end: Alignment.bottomCenter, colors: warna)),
        child: SafeArea(
          child: Column(children: [
            Align(
              alignment: Alignment.centerRight,
              child: AnimatedOpacity(
                opacity: i == _isi.length - 1 ? 0 : 1,
                duration: const Duration(milliseconds: 200),
                child: TextButton(onPressed: widget.selesai, child: const Text('Lewati', style: TextStyle(color: W.teks2))),
              ),
            ),
            Expanded(
              child: PageView.builder(
                controller: _halaman,
                itemCount: _isi.length,
                onPageChanged: (n) => setState(() => i = n),
                itemBuilder: (_, n) {
                  final (pose, judul, teks, _) = _isi[n];
                  return Padding(
                    padding: const EdgeInsets.symmetric(horizontal: 32),
                    child: Column(mainAxisAlignment: MainAxisAlignment.center, children: [
                      TweenAnimationBuilder<double>(
                        key: ValueKey(n == i),
                        tween: Tween(begin: .85, end: 1),
                        duration: const Duration(milliseconds: 600),
                        curve: Curves.elasticOut,
                        builder: (_, v, anak) => Transform.scale(scale: v, child: anak),
                        child: Container(
                          width: 210,
                          height: 210,
                          alignment: Alignment.center,
                          decoration: BoxDecoration(shape: BoxShape.circle, color: Colors.white.withValues(alpha: .08)),
                          child: Image.asset('assets/img/ceri-$pose.webp', width: 160),
                        ),
                      ),
                      const SizedBox(height: 36),
                      Text(judul, textAlign: TextAlign.center, style: const TextStyle(fontFamily: 'DMSerif', fontSize: 30, height: 1.15)),
                      const SizedBox(height: 14),
                      Text(teks, textAlign: TextAlign.center, style: const TextStyle(color: W.teks2, fontSize: 15.5, height: 1.55)),
                    ]),
                  );
                },
              ),
            ),
            Row(mainAxisAlignment: MainAxisAlignment.center, children: [
              for (var n = 0; n < _isi.length; n++)
                AnimatedContainer(
                  duration: const Duration(milliseconds: 250),
                  margin: const EdgeInsets.symmetric(horizontal: 4),
                  width: n == i ? 26 : 8,
                  height: 8,
                  decoration: BoxDecoration(color: n == i ? Colors.white : Colors.white.withValues(alpha: .3), borderRadius: BorderRadius.circular(9)),
                ),
            ]),
            Padding(
              padding: const EdgeInsets.fromLTRB(24, 24, 24, 20),
              child: SizedBox(
                width: double.infinity,
                height: 54,
                child: FilledButton(
                  onPressed: _lanjut,
                  child: Text(i == _isi.length - 1 ? 'Mulai sekarang' : 'Lanjut', style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w800)),
                ),
              ),
            ),
          ]),
        ),
      ),
    );
  }
}
