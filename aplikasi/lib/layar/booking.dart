import 'package:material_ui/material_ui.dart';

import '../api.dart';
import '../komponen.dart';
import '../tema.dart';

/// Booking terjadwal: potongan tampilan yang dipakai daftar pesanan customer,
/// detail pesanan, dan daftar order talent. Semua status dan jam berasal dari
/// server (field "booking" di JSON order).

/// "20.00 WIB". Jam dari server sudah membawa zona +07:00 (WIB); ditampilkan
/// apa adanya, tidak diubah ke zona HP, supaya sama dengan pesan pengingat.
String jamDari(String? iso) {
  final t = _wib(iso);
  if (t == null) return '';
  return '${t.hour.toString().padLeft(2, '0')}.${t.minute.toString().padLeft(2, '0')} WIB';
}

DateTime? _wib(String? iso) {
  if (iso == null || iso.isEmpty) return null;
  final t = DateTime.tryParse(iso);
  return t?.toUtc().add(const Duration(hours: 7));
}

String tanggalJamDari(String? iso) {
  final t = _wib(iso);
  if (t == null) return '';
  const b = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
  return '${t.day} ${b[t.month - 1]}, ${jamDari(iso)}';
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

/// Kalimat utama per tahap booking (sisi customer).
String kalimatBooking(Map booking, num total) {
  final refund = booking['refund'] as Map?;
  final uang = rupiah((refund?['jumlah'] as num?) ?? total);
  switch ('${booking['tahap']}') {
    case 'bukti_diperiksa':
      return 'Bukti bayarmu sedang diperiksa admin. Jam ini tetap ditahan untukmu selama pemeriksaan.';
    case 'menunggu_talent':
      return 'Pembayaran sudah diverifikasi. Talent menjawab paling lambat pukul ${jamDari(booking['batas_jawab'] as String?)}. '
          'Kalau ditolak atau tidak dijawab, uangmu otomatis masuk ke Dompet Saldo.';
    case 'dikonfirmasi':
      return (booking['ruang'] as Map?)?['boleh'] == true
          ? 'Dikonfirmasi talent. Ruang ngobrol sudah dibuka.'
          : 'Dikonfirmasi talent. Ruang ngobrol dibuka pukul ${jamDari(booking['ruang_buka'] as String?)}.';
    case 'ditolak':
      return 'Talent tidak bisa di jam ini. $uang sudah masuk ke Dompet Saldo dan bisa langsung dipakai pesan lagi.'
          '${'${booking['alasan'] ?? ''}'.isNotEmpty ? ' Alasan talent: ${booking['alasan']}' : ''}';
    case 'kedaluwarsa':
      return 'Talent tidak menjawab tepat waktu. $uang sudah masuk ke Dompet Saldo.';
    case 'dilepas':
      return 'Tidak dibayar, jam ini sudah dilepas.';
    case 'selesai':
      return 'Sesi sudah selesai.';
    case 'dibatalkan':
      return 'Booking dibatalkan.';
    default:
      return 'Selesaikan pembayaran supaya jam ini tetap untukmu. Tanpa bukti bayar, slot dilepas 30 menit setelah pesanan dibuat. '
          'Booking yang sudah dibayar tidak bisa dibatalkan.';
  }
}

/// Kartu penjelasan booking di detail pesanan customer: tahap, jam mulai,
/// jam ruang dibuka, hasil konfirmasi talent, dan pengembalian ke saldo.
class KartuBooking extends StatelessWidget {
  const KartuBooking({super.key, required this.booking, required this.total, this.bukaChat});
  final Map booking;
  final num total;
  final VoidCallback? bukaChat;

  @override
  Widget build(BuildContext context) {
    final tahap = '${booking['tahap']}';
    final ruang = (booking['ruang'] as Map?) ?? const {};
    final refund = booking['refund'] as Map?;
    final hasil = switch (tahap) {
      'dikonfirmasi' || 'selesai' => 'Diterima talent',
      'ditolak' => 'Ditolak talent',
      'kedaluwarsa' => 'Tidak dijawab talent',
      'menunggu_talent' => 'Menunggu, paling lambat ${jamDari(booking['batas_jawab'] as String?)}',
      _ => 'Setelah pembayaran diverifikasi',
    };
    Widget baris(String label, String isi) => Padding(
      padding: const EdgeInsets.only(top: 6),
      child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
        SizedBox(width: 118, child: Text(label, style: const TextStyle(color: W.redup, fontSize: 13))),
        Expanded(child: Text(isi, style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 13))),
      ]),
    );
    return Kartu(
      warna: W.permukaan2,
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Row(children: [
          const Icon(Icons.event_rounded, color: W.teks2),
          const SizedBox(width: 8),
          Expanded(child: Text('${booking['ringkas']}', style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 15.5))),
        ]),
        const SizedBox(height: 6),
        Lencana('${booking['status_label']}', warna: switch (tahap) {
          'dikonfirmasi' || 'selesai' => W.hijau,
          'ditolak' || 'kedaluwarsa' || 'dilepas' || 'dibatalkan' => W.redup,
          _ => W.emas,
        }),
        const SizedBox(height: 8),
        Text(kalimatBooking(booking, total), style: const TextStyle(color: W.teks2, height: 1.45)),
        const SizedBox(height: 4),
        baris('Mulai', tanggalJamDari(booking['mulai'] as String?)),
        baris('Ruang dibuka', jamDari(booking['ruang_buka'] as String?)),
        baris('Konfirmasi', hasil),
        if (refund != null) baris('Pengembalian', '${rupiah(refund['jumlah'] as num)} ke Dompet Saldo, ${tanggalJamDari(refund['pada'] as String?)}'),
        if (tahap == 'dikonfirmasi' && bukaChat != null) ...[
          const SizedBox(height: 12),
          SizedBox(
            width: double.infinity,
            child: FilledButton.icon(
              onPressed: ruang['boleh'] == true ? bukaChat : null,
              icon: const Icon(Icons.chat_bubble_rounded, size: 18),
              label: Text(ruang['boleh'] == true ? 'Buka ruang ngobrol' : 'Dibuka ${jamDari(booking['ruang_buka'] as String?)}'),
            ),
          ),
        ],
      ]),
    );
  }
}

/// Kartu paling atas dashboard talent: booking yang harus dijawab.
class KartuJawabBooking extends StatelessWidget {
  const KartuJawabBooking({super.key, required this.daftar, required this.segarkan});
  final List<Map<String, dynamic>> daftar;
  final Future<void> Function() segarkan;

  @override
  Widget build(BuildContext context) {
    if (daftar.isEmpty) return const SizedBox.shrink();
    return Container(
      margin: const EdgeInsets.only(bottom: 12),
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(color: const Color(0xFF3A2600), borderRadius: BorderRadius.circular(20), border: Border.all(color: W.emas)),
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Text('${daftar.length} booking menunggu jawabanmu', style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 16, color: W.emas)),
        for (final o in daftar) ...[
          const Divider(height: 22, color: Color(0x33F5A524)),
          Text('${o['customer_nama']} · ${(o['booking'] as Map)['ringkas']}', style: const TextStyle(fontWeight: FontWeight.w800)),
          const SizedBox(height: 4),
          Text('Jawab sebelum pukul ${jamDari((o['booking'] as Map)['batas_jawab'] as String?)}. Kalau tidak dijawab, booking batal otomatis dan uang customer kembali ke saldonya.',
              style: const TextStyle(color: W.teks2, fontSize: 13, height: 1.4)),
          const SizedBox(height: 10),
          Row(children: [
            Expanded(
              child: OutlinedButton(
                onPressed: () async {
                  if (await jawabBooking(context, o, 'tolak')) await segarkan();
                },
                child: const Text('Tolak'),
              ),
            ),
            const SizedBox(width: 10),
            Expanded(
              child: FilledButton(
                onPressed: () async {
                  if (await jawabBooking(context, o, 'terima')) await segarkan();
                },
                child: const Text('Terima'),
              ),
            ),
          ]),
        ],
      ]),
    );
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
