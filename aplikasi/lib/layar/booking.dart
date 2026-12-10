import 'package:material_ui/material_ui.dart';

import '../api.dart';
import '../komponen.dart';
import '../tema.dart';

/// Booking terjadwal: potongan tampilan yang dipakai daftar pesanan customer,
/// detail pesanan, dan daftar order talent. Semua status dan jam berasal dari
/// server (field "booking" di JSON order).

String jamDari(String? iso) {
  if (iso == null || iso.isEmpty) return '';
  final t = DateTime.tryParse(iso)?.toLocal();
  if (t == null) return '';
  return '${t.hour.toString().padLeft(2, '0')}:${t.minute.toString().padLeft(2, '0')}';
}

/// Baris kecil "📅 Sen 14 Des, 20:00-21:00".
class BarisJadwal extends StatelessWidget {
  const BarisJadwal(this.booking, {super.key});
  final Map? booking;

  @override
  Widget build(BuildContext context) {
    if (booking == null) return const SizedBox.shrink();
    final teks = '${booking!['ringkas']}'.replaceFirst(RegExp(r' \(.*\)$'), '');
    return Padding(
      padding: const EdgeInsets.only(top: 4),
      child: Row(children: [
        const Icon(Icons.event_rounded, size: 16, color: W.teks2),
        const SizedBox(width: 6),
        Flexible(child: Text(teks, style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 13.5))),
      ]),
    );
  }
}

/// Kartu penjelasan booking di detail pesanan customer.
class KartuBooking extends StatelessWidget {
  const KartuBooking({super.key, required this.booking, required this.total, this.bukaChat});
  final Map booking;
  final num total;
  final VoidCallback? bukaChat;

  @override
  Widget build(BuildContext context) {
    final status = '${booking['status']}';
    final ruang = (booking['ruang'] as Map?) ?? const {};
    final String isi;
    switch (status) {
      case 'menunggu':
        isi = 'Talent menjawab paling lambat pukul ${jamDari(booking['batas_jawab'] as String?)}. '
            'Kalau ditolak atau tidak dijawab, uangmu otomatis masuk ke Dompet Saldo.';
      case 'dikonfirmasi':
        isi = ruang['boleh'] == true ? 'Ruang ngobrol sudah dibuka. Sampai jumpa di sesi!' : '${ruang['pesan'] ?? 'Talent sudah menerima booking ini.'}';
      case 'ditolak':
        isi = '${rupiah(total)} sudah masuk ke saldomu dan bisa langsung dipakai pesan lagi.'
            '${'${booking['alasan']}'.isNotEmpty ? ' Alasan talent: ${booking['alasan']}' : ''}';
      case 'kedaluwarsa':
        isi = 'Talent tidak menjawab tepat waktu. ${rupiah(total)} sudah masuk ke saldomu.';
      default:
        isi = 'Selesaikan pembayaran supaya jam ini tetap untukmu. Tanpa bukti bayar, slot dilepas 30 menit setelah pesanan dibuat. '
            'Booking yang sudah dibayar tidak bisa dibatalkan.';
    }
    return Kartu(
      warna: W.permukaan2,
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Row(children: [
          const Icon(Icons.event_rounded, color: W.teks2),
          const SizedBox(width: 8),
          Expanded(child: Text('${booking['ringkas']}', style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 15.5))),
        ]),
        const SizedBox(height: 8),
        Text(isi, style: const TextStyle(color: W.teks2, height: 1.45)),
        if (status == 'dikonfirmasi' && bukaChat != null) ...[
          const SizedBox(height: 12),
          SizedBox(
            width: double.infinity,
            child: FilledButton.icon(
              onPressed: ruang['boleh'] == true ? bukaChat : null,
              icon: const Icon(Icons.chat_bubble_rounded, size: 18),
              label: Text(ruang['boleh'] == true ? 'Buka ruang ngobrol' : 'Dibuka ${jamDari(_bukaPada())}'),
            ),
          ),
        ],
      ]),
    );
  }

  String? _bukaPada() {
    final m = DateTime.tryParse('${booking['mulai']}');
    return m?.subtract(const Duration(minutes: 10)).toIso8601String();
  }
}

/// Talent menjawab booking. Mengembalikan true kalau berhasil.
Future<bool> jawabBooking(BuildContext context, Map o, String aksi) async {
  String alasan = '';
  if (aksi == 'tolak') {
    final isi = TextEditingController();
    final yakin = await showDialog<bool>(
      context: context,
      builder: (c) => AlertDialog(
        title: const Text('Tolak booking ini?'),
        content: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.start, children: [
          Text('${(o['booking'] as Map)['ringkas']}. Uang customer otomatis kembali ke saldonya. Menolak booking tidak mengurangi nyawamu.'),
          const SizedBox(height: 12),
          TextField(controller: isi, maxLength: 160, decoration: const InputDecoration(labelText: 'Alasan (opsional)', hintText: 'Misalnya: ada kuliah di jam itu')),
        ]),
        actions: [
          TextButton(onPressed: () => Navigator.pop(c, false), child: const Text('Batal')),
          FilledButton(onPressed: () => Navigator.pop(c, true), child: const Text('Tolak')),
        ],
      ),
    );
    alasan = isi.text.trim();
    isi.dispose();
    if (yakin != true) return false;
  }
  try {
    await Api.i.post('akun/booking', {'order_id': o['id'], 'aksi': aksi, if (alasan.isNotEmpty) 'alasan': alasan});
    if (context.mounted) kabar(context, aksi == 'terima' ? 'Booking diterima. Customer sudah diberi tahu.' : 'Booking ditolak. Uang customer kembali ke saldonya.');
    return true;
  } catch (e) {
    if (context.mounted) kabar(context, e);
    return true;
  }
}
