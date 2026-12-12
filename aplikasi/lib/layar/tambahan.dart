import 'package:material_ui/material_ui.dart';

import '../api.dart';
import '../komponen.dart';
import '../tema.dart';
import 'dompet.dart';

/// Lembar Perpanjang sesi & Beri tip (12 Des 2026). Dibayar dari Dompet
/// Saldo dan langsung berlaku. Isinya dimuat sendiri dari GET sesi/{id}
/// supaya bisa dibuka dari ruang chat maupun detail pesanan.
///
/// Mengembalikan true kalau ada yang berhasil dibayar.
Future<bool> bukaTambahan(BuildContext context, int orderId, {String fokus = 'perpanjang', String namaTalent = 'talent'}) async {
  final hasil = await showModalBottomSheet<bool>(
    context: context,
    isScrollControlled: true,
    backgroundColor: W.permukaan,
    shape: const RoundedRectangleBorder(borderRadius: BorderRadius.vertical(top: Radius.circular(24))),
    builder: (_) => _LembarTambahan(orderId: orderId, fokus: fokus, namaTalent: namaTalent),
  );
  return hasil == true;
}

class _LembarTambahan extends StatefulWidget {
  const _LembarTambahan({required this.orderId, required this.fokus, required this.namaTalent});
  final int orderId;
  final String fokus;
  final String namaTalent;
  @override
  State<_LembarTambahan> createState() => _LembarTambahanState();
}

class _LembarTambahanState extends State<_LembarTambahan> {
  Map<String, dynamic>? t;
  Object? galat;
  bool sibuk = false;
  int? tipPilih;
  final _tipLain = TextEditingController();
  final _pesan = TextEditingController();

  @override
  void initState() {
    super.initState();
    _muat();
  }

  @override
  void dispose() {
    _tipLain.dispose();
    _pesan.dispose();
    super.dispose();
  }

  Future<void> _muat() async {
    try {
      final j = await Api.i.get('sesi/${widget.orderId}', {'sejak': '999999999'});
      if (!mounted) return;
      setState(() {
        t = (j['tambahan'] as Map?)?.cast<String, dynamic>() ?? {};
        galat = null;
      });
    } catch (e) {
      if (mounted) setState(() => galat = e);
    }
  }

  int get _saldo => ((t?['saldo'] ?? 0) as num).toInt();

  Future<bool> _yakin(String judul, String isi) async =>
      await showDialog<bool>(
        context: context,
        builder: (c) => AlertDialog(
          title: Text(judul),
          content: Text(isi, style: const TextStyle(color: W.teks2, height: 1.5)),
          actions: [
            TextButton(onPressed: () => Navigator.pop(c, false), child: const Text('Batal')),
            FilledButton(onPressed: () => Navigator.pop(c, true), child: const Text('Bayar dari saldo')),
          ],
        ),
      ) ==
      true;

  Future<void> _perpanjang(int menit, int harga) async {
    if (!await _yakin('Perpanjang $menit menit?', '${rupiah(harga)} dipotong dari saldomu dan waktu sesi langsung bertambah.')) return;
    setState(() => sibuk = true);
    try {
      await Api.i.post('sesi/${widget.orderId}/perpanjang', {'menit': menit});
      if (!mounted) return;
      kabar(context, 'Sesi diperpanjang $menit menit.');
      Navigator.pop(context, true);
    } catch (e) {
      if (mounted) {
        setState(() => sibuk = false);
        kabar(context, e);
      }
    }
  }

  Future<void> _tip() async {
    final lain = int.tryParse(_tipLain.text.replaceAll(RegExp(r'\D'), ''));
    final jumlah = (lain != null && lain > 0) ? lain : tipPilih;
    if (jumlah == null) {
      kabar(context, 'Pilih atau ketik nominal tip dulu.');
      return;
    }
    if (!await _yakin('Kirim tip ${rupiah(jumlah)}?', 'Tip dipotong dari saldomu dan masuk ke ${widget.namaTalent} setelah sesinya selesai.')) return;
    setState(() => sibuk = true);
    try {
      await Api.i.post('sesi/${widget.orderId}/tip', {'jumlah': jumlah, 'pesan': _pesan.text.trim()});
      if (!mounted) return;
      kabar(context, 'Tip terkirim. Terima kasih sudah mengapresiasi ${widget.namaTalent}!');
      Navigator.pop(context, true);
    } catch (e) {
      if (mounted) {
        setState(() => sibuk = false);
        kabar(context, e);
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final bawah = MediaQuery.of(context).viewInsets.bottom;
    return Padding(
      padding: EdgeInsets.fromLTRB(20, 10, 20, 20 + bawah),
      child: SafeArea(
        top: false,
        child: t == null
            ? SizedBox(
                height: 200,
                child: galat != null ? Kosong(judulnya: 'Belum bisa dimuat', isi: '$galat', pose: 'kaget', aksi: _muat) : const Memuat(),
              )
            : SingleChildScrollView(child: _isi()),
      ),
    );
  }

  Widget _isi() {
    final pj = (t!['perpanjang'] as Map?)?.cast<String, dynamic>();
    final tip = (t!['tip'] as Map?)?.cast<String, dynamic>();
    final pilihanPj = ((pj?['pilihan'] as List?) ?? const []).cast<Map>();
    final pilihanTip = ((tip?['pilihan'] as List?) ?? const []).cast<num>();
    final bagian = <Widget>[];

    Widget judul(IconData ikon, String teks, Color warna) => Padding(
          padding: const EdgeInsets.only(bottom: 10),
          child: Row(children: [
            Container(
              width: 34,
              height: 34,
              decoration: BoxDecoration(color: warna.withValues(alpha: .16), borderRadius: BorderRadius.circular(11)),
              child: Icon(ikon, color: warna, size: 19),
            ),
            const SizedBox(width: 10),
            Text(teks, style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 16)),
          ]),
        );

    final perpanjang = <Widget>[
      judul(Icons.more_time_rounded, 'Perpanjang sesi', W.aksen),
      if (pj?['boleh'] == true)
        Wrap(spacing: 8, runSpacing: 8, children: [
          for (final p in pilihanPj)
            _Pilihan(
              atas: '+${p['menit']} menit',
              bawah: rupiah(p['harga'] as num),
              kurang: _saldo < (p['harga'] as num),
              onTap: sibuk ? null : () => _perpanjang((p['menit'] as num).toInt(), (p['harga'] as num).toInt()),
            ),
        ])
      else
        Text('${pj?['alasan'] ?? 'Sesi ini tidak bisa diperpanjang.'}', style: const TextStyle(color: W.redup, fontSize: 13)),
    ];

    final beriTip = <Widget>[
      judul(Icons.volunteer_activism_rounded, 'Beri tip untuk ${widget.namaTalent}', W.pink),
      if (tip?['boleh'] == true) ...[
        if (((t!['tip_total'] ?? 0) as num) > 0)
          Padding(
            padding: const EdgeInsets.only(bottom: 8),
            child: Text('Kamu sudah memberi ${rupiah(t!['tip_total'] as num)} di sesi ini 💛', style: const TextStyle(color: W.teks2, fontSize: 13)),
          ),
        Wrap(spacing: 8, runSpacing: 8, children: [
          for (final n in pilihanTip)
            ChoiceChip(
              label: Text(rupiah(n)),
              selected: tipPilih == n.toInt() && _tipLain.text.isEmpty,
              onSelected: sibuk
                  ? null
                  : (_) => setState(() {
                        tipPilih = n.toInt();
                        _tipLain.clear();
                      }),
            ),
        ]),
        const SizedBox(height: 10),
        TextField(
          controller: _tipLain,
          keyboardType: TextInputType.number,
          decoration: InputDecoration(hintText: 'Nominal lain, min ${rupiah((tip?['min'] ?? 2000) as num)}', prefixText: 'Rp '),
          onChanged: (_) => setState(() {}),
        ),
        const SizedBox(height: 8),
        TextField(controller: _pesan, maxLength: 200, decoration: const InputDecoration(hintText: 'Pesan untuk talent (opsional)', counterText: '')),
        const SizedBox(height: 10),
        FilledButton.icon(
          onPressed: sibuk ? null : _tip,
          icon: const Icon(Icons.favorite_rounded),
          label: const Text('Kirim tip'),
        ),
      ] else
        Text('${tip?['alasan'] ?? 'Tip belum bisa diberikan.'}', style: const TextStyle(color: W.redup, fontSize: 13)),
    ];

    if (widget.fokus == 'tip') {
      bagian.addAll(beriTip);
      if (pj?['boleh'] == true) bagian..add(const Divider(height: 32))..addAll(perpanjang);
    } else {
      bagian.addAll(perpanjang);
      bagian..add(const Divider(height: 32))..addAll(beriTip);
    }

    return Column(crossAxisAlignment: CrossAxisAlignment.stretch, mainAxisSize: MainAxisSize.min, children: [
      Center(
        child: Container(width: 40, height: 4, margin: const EdgeInsets.only(bottom: 16), decoration: BoxDecoration(color: W.garis, borderRadius: BorderRadius.circular(9))),
      ),
      Container(
        padding: const EdgeInsets.all(14),
        decoration: BoxDecoration(color: W.permukaan2, borderRadius: BorderRadius.circular(16)),
        child: Row(children: [
          const Icon(Icons.account_balance_wallet_rounded, color: W.emas),
          const SizedBox(width: 10),
          const Expanded(child: Text('Saldo kamu', style: TextStyle(color: W.teks2, fontWeight: FontWeight.w700))),
          Text(rupiah(_saldo), style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 17)),
          const SizedBox(width: 6),
          TextButton(
            onPressed: () async {
              await Navigator.of(context).push(MaterialPageRoute(builder: (_) => const LayarDompet()));
              _muat();
            },
            child: const Text('Isi'),
          ),
        ]),
      ),
      const SizedBox(height: 18),
      ...bagian,
    ]);
  }
}

class _Pilihan extends StatelessWidget {
  const _Pilihan({required this.atas, required this.bawah, required this.kurang, this.onTap});
  final String atas, bawah;
  final bool kurang;
  final VoidCallback? onTap;
  @override
  Widget build(BuildContext context) => Material(
        color: W.permukaan2,
        borderRadius: BorderRadius.circular(16),
        child: InkWell(
          borderRadius: BorderRadius.circular(16),
          onTap: onTap,
          child: Container(
            width: 104,
            padding: const EdgeInsets.symmetric(vertical: 12, horizontal: 10),
            decoration: BoxDecoration(borderRadius: BorderRadius.circular(16), border: Border.all(color: W.garis)),
            child: Column(children: [
              Text(atas, style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 15)),
              const SizedBox(height: 3),
              Text(bawah, style: TextStyle(color: kurang ? W.bahaya : W.hijau, fontWeight: FontWeight.w700, fontSize: 12.5)),
            ]),
          ),
        ),
      );
}
