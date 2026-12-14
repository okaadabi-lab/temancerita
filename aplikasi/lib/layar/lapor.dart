import 'package:material_ui/material_ui.dart';

import '../api.dart';
import '../komponen.dart';
import '../tema.dart';

/// Alasan laporan. Harus sama dengan LAPORAN_ALASAN di server (includes/laporan.php).
const alasanLaporan = [
  ('pelecehan', 'Pelecehan atau kata-kata kasar'),
  ('seksual', 'Konten seksual atau tidak pantas'),
  ('luar_app', 'Mengajak transaksi atau kontak di luar aplikasi'),
  ('penipuan', 'Penipuan atau minta uang'),
  ('tidak_hadir', 'Tidak membalas / tidak hadir di sesi'),
  ('anak', 'Pengguna di bawah umur'),
  ('lainnya', 'Lainnya'),
];

/// Isian yang menunjuk siapa yang dilaporkan / diblokir.
Map<String, dynamic> _sasaran({int? orderId, int? talentId, int? customerId}) => {
      if (orderId != null) 'order_id': orderId,
      if (talentId != null) 'talent_id': talentId,
      if (customerId != null) 'customer_id': customerId,
    };

/// Lembar laporan. Mengembalikan true kalau laporan terkirim.
Future<bool> bukaLapor(BuildContext context, {required String nama, required String sumber, int? orderId, int? talentId, int? customerId}) async {
  final hasil = await showModalBottomSheet<bool>(
    context: context,
    isScrollControlled: true,
    showDragHandle: true,
    builder: (c) => _LembarLapor(nama: nama, sumber: sumber, sasaran: _sasaran(orderId: orderId, talentId: talentId, customerId: customerId)),
  );
  return hasil == true;
}

/// Tanya dulu, lalu blokir. Mengembalikan true kalau berhasil diblokir.
Future<bool> konfirmasiBlokir(BuildContext context, {required String nama, int? orderId, int? talentId, int? customerId}) async {
  final yakin = await showDialog<bool>(
    context: context,
    builder: (c) => AlertDialog(
      title: Text('Blokir $nama?'),
      content: const Text(
        'Kalian tidak akan bisa saling mengirim pesan, menelepon, atau membuat pesanan baru. Sesi yang sedang berjalan dengan akun ini akan ditutup.',
        style: TextStyle(color: W.teks2, height: 1.5),
      ),
      actions: [
        TextButton(onPressed: () => Navigator.pop(c, false), child: const Text('Batal')),
        FilledButton(style: FilledButton.styleFrom(backgroundColor: W.bahaya), onPressed: () => Navigator.pop(c, true), child: const Text('Blokir')),
      ],
    ),
  );
  if (yakin != true || !context.mounted) return false;
  try {
    await Api.i.post('blokir', _sasaran(orderId: orderId, talentId: talentId, customerId: customerId));
    if (context.mounted) kabar(context, '$nama diblokir.');
    return true;
  } catch (e) {
    if (context.mounted) kabar(context, e);
    return false;
  }
}

class _LembarLapor extends StatefulWidget {
  const _LembarLapor({required this.nama, required this.sumber, required this.sasaran});
  final String nama, sumber;
  final Map<String, dynamic> sasaran;
  @override
  State<_LembarLapor> createState() => _LembarLaporState();
}

class _LembarLaporState extends State<_LembarLapor> {
  String? alasan;
  bool blokir = false;
  bool sibuk = false;
  final ket = TextEditingController();

  @override
  void dispose() {
    ket.dispose();
    super.dispose();
  }

  Future<void> _kirim() async {
    if (alasan == null) return;
    setState(() => sibuk = true);
    try {
      final d = await Api.i.post('lapor', {
        ...widget.sasaran,
        'sumber': widget.sumber,
        'alasan': alasan,
        'keterangan': ket.text.trim(),
        'blokir': blokir,
      });
      if (!mounted) return;
      Navigator.pop(context, true);
      kabar(context, 'Laporan ${d['kode']} terkirim. Tim kami akan meninjaunya.${blokir ? ' ${widget.nama} juga sudah diblokir.' : ''}');
    } catch (e) {
      if (mounted) kabar(context, e);
    } finally {
      if (mounted) setState(() => sibuk = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: EdgeInsets.fromLTRB(20, 0, 20, MediaQuery.of(context).viewInsets.bottom + 20),
      child: SingleChildScrollView(
        child: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.start, children: [
          Text('Laporkan ${widget.nama}', style: const TextStyle(fontSize: 19, fontWeight: FontWeight.w800)),
          const SizedBox(height: 4),
          const Text('Laporanmu rahasia. Yang dilaporkan tidak diberi tahu siapa pelapornya.', style: TextStyle(color: W.teks2, fontSize: 13)),
          const SizedBox(height: 10),
          for (final (k, l) in alasanLaporan)
            ListTile(
              dense: true,
              contentPadding: EdgeInsets.zero,
              onTap: () => setState(() => alasan = k),
              leading: Icon(alasan == k ? Icons.radio_button_checked_rounded : Icons.radio_button_off_rounded, color: alasan == k ? W.aksen : W.teks2),
              title: Text(l, style: TextStyle(fontSize: 14.5, fontWeight: alasan == k ? FontWeight.w700 : FontWeight.w500)),
            ),
          TextField(controller: ket, maxLines: 3, maxLength: 1000, decoration: const InputDecoration(hintText: 'Ceritakan singkat apa yang terjadi (opsional)')),
          CheckboxListTile(
            value: blokir,
            onChanged: (v) => setState(() => blokir = v ?? false),
            contentPadding: EdgeInsets.zero,
            title: Text('Blokir ${widget.nama} juga', style: const TextStyle(fontWeight: FontWeight.w700)),
            subtitle: const Text('Tidak bisa saling chat, telepon, atau pesan lagi.', style: TextStyle(fontSize: 12.5)),
          ),
          const SizedBox(height: 6),
          SizedBox(
            width: double.infinity,
            child: FilledButton(onPressed: alasan == null || sibuk ? null : _kirim, child: Text(sibuk ? 'Mengirim…' : 'Kirim laporan')),
          ),
          const SizedBox(height: 8),
          const Text('Dalam bahaya atau darurat? Hubungi 112.', style: TextStyle(color: W.redup, fontSize: 12)),
        ]),
      ),
    );
  }
}

/// Daftar akun yang diblokir, dengan tombol buka blokir.
class LayarBlokir extends StatefulWidget {
  const LayarBlokir({super.key});
  @override
  State<LayarBlokir> createState() => _LayarBlokirState();
}

class _LayarBlokirState extends State<LayarBlokir> {
  List<Map<String, dynamic>>? daftar;
  Object? galat;

  @override
  void initState() {
    super.initState();
    _muat();
  }

  Future<void> _muat() async {
    try {
      final d = await Api.i.get('blokir');
      if (mounted) setState(() => daftar = ((d['blokir'] as List?) ?? []).cast<Map<String, dynamic>>());
    } catch (e) {
      if (mounted) setState(() => galat = e);
    }
  }

  @override
  Widget build(BuildContext context) => Scaffold(
        appBar: AppBar(title: const Text('Akun yang diblokir')),
        body: daftar == null
            ? (galat != null ? Kosong(judulnya: 'Belum bisa memuat', isi: '$galat', aksi: _muat) : const Memuat())
            : daftar!.isEmpty
                ? const Kosong(judulnya: 'Tidak ada', isi: 'Kamu belum memblokir siapa pun.', pose: 'senang')
                : ListView(children: [
                    for (final b in daftar!)
                      ListTile(
                        leading: Avatar(nama: '${b['nama']}', ukuran: 40),
                        title: Text('${b['nama']}', style: const TextStyle(fontWeight: FontWeight.w700)),
                        trailing: TextButton(
                          onPressed: () async {
                            try {
                              await Api.i.post('blokir/lepas', {'id': b['id']});
                              if (context.mounted) kabar(context, 'Blokir ${b['nama']} dibuka.');
                              _muat();
                            } catch (e) {
                              if (context.mounted) kabar(context, e);
                            }
                          },
                          child: const Text('Buka blokir'),
                        ),
                      ),
                  ]),
      );
}
