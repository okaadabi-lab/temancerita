import 'package:material_ui/material_ui.dart';

import '../api.dart';
import '../komponen.dart';
import '../tema.dart';

/// Form rating untuk sesi yang sudah selesai (14 Des 2026).
///
/// Dipakai dari ruang chat, detail pesanan, daftar pesanan, dan menu Akun,
/// supaya semua tombol "Beri rating" membuka form yang sama. Mengembalikan
/// true kalau rating berhasil tersimpan.
Future<bool> bukaRating(BuildContext context, {required int orderId, required String nama}) async {
  final ok = await showModalBottomSheet<bool>(
    context: context,
    isScrollControlled: true,
    showDragHandle: true,
    builder: (_) => _FormRating(orderId: orderId, nama: nama),
  );
  if (ok == true && context.mounted) {
    kabar(context, 'Terima kasih! Ulasanmu membantu talent baik lebih mudah ditemukan.');
  }
  return ok == true;
}

class _FormRating extends StatefulWidget {
  const _FormRating({required this.orderId, required this.nama});
  final int orderId;
  final String nama;
  @override
  State<_FormRating> createState() => _FormRatingState();
}

class _FormRatingState extends State<_FormRating> {
  int bintang = 0;
  bool sibuk = false;
  String? galat;
  final komen = TextEditingController();

  static const _arti = ['', 'Kurang', 'Biasa', 'Lumayan', 'Bagus', 'Luar biasa'];

  @override
  void dispose() {
    komen.dispose();
    super.dispose();
  }

  Future<void> _kirim() async {
    if (bintang == 0 || sibuk) return;
    setState(() {
      sibuk = true;
      galat = null;
    });
    try {
      await Api.i.post('customer/rating', {'order_id': widget.orderId, 'rating': bintang, 'komentar': komen.text.trim()});
      if (mounted) Navigator.pop(context, true);
    } catch (e) {
      if (mounted) {
        setState(() {
          sibuk = false;
          galat = '$e';
        });
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: EdgeInsets.fromLTRB(20, 0, 20, 20 + MediaQuery.of(context).viewInsets.bottom),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Text('Gimana sesimu dengan ${widget.nama}?', textAlign: TextAlign.center, style: const TextStyle(fontFamily: 'DMSerif', fontSize: 22)),
          const SizedBox(height: 14),
          Row(
            mainAxisAlignment: MainAxisAlignment.center,
            children: [
              for (var i = 1; i <= 5; i++)
                Semantics(
                  button: true,
                  label: '$i bintang',
                  child: InkResponse(
                    radius: 28,
                    onTap: sibuk ? null : () => setState(() => bintang = i),
                    child: Padding(
                      padding: const EdgeInsets.all(6),
                      child: Icon(i <= bintang ? Icons.star_rounded : Icons.star_outline_rounded, color: W.emas, size: 42),
                    ),
                  ),
                ),
            ],
          ),
          SizedBox(
            height: 22,
            child: Text(bintang == 0 ? 'Ketuk bintang untuk menilai' : _arti[bintang],
                textAlign: TextAlign.center, style: const TextStyle(color: W.teks2, fontWeight: FontWeight.w600)),
          ),
          const SizedBox(height: 10),
          TextField(
            controller: komen,
            enabled: !sibuk,
            maxLines: 3,
            maxLength: 500,
            decoration: const InputDecoration(hintText: 'Cerita singkat soal sesinya (opsional)'),
          ),
          if (galat != null)
            Padding(
              padding: const EdgeInsets.only(bottom: 8),
              child: Text(galat!, style: const TextStyle(color: Color(0xFFE5484D), height: 1.4)),
            ),
          FilledButton(
            onPressed: bintang == 0 || sibuk ? null : _kirim,
            child: sibuk ? const SizedBox(width: 20, height: 20, child: CircularProgressIndicator(strokeWidth: 2.4)) : const Text('Kirim rating'),
          ),
        ],
      ),
    );
  }
}

/// Tampilan rating yang sudah diberikan, untuk detail pesanan.
class RatingTerkirim extends StatelessWidget {
  const RatingTerkirim({super.key, required this.bintang, this.komentar = ''});
  final int bintang;
  final String komentar;
  @override
  Widget build(BuildContext context) {
    return Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
      Row(children: [
        for (var i = 1; i <= 5; i++) Icon(i <= bintang ? Icons.star_rounded : Icons.star_outline_rounded, color: W.emas, size: 22),
        const SizedBox(width: 8),
        const Text('Rating kamu', style: TextStyle(color: W.teks2, fontWeight: FontWeight.w600)),
      ]),
      if (komentar.isNotEmpty) Padding(padding: const EdgeInsets.only(top: 6), child: Text('"$komentar"', style: const TextStyle(height: 1.45))),
    ]);
  }
}
