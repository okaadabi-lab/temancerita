import 'package:material_ui/material_ui.dart';

import '../api.dart';
import '../komponen.dart';
import '../tema.dart';
import 'order_detail.dart';

class LayarDompet extends StatefulWidget {
  const LayarDompet({super.key});
  @override
  State<LayarDompet> createState() => _LayarDompetState();
}

class _LayarDompetState extends State<LayarDompet> {
  Map<String, dynamic>? d;
  Object? galat;
  bool sibuk = false;
  int? pilih;
  final lain = TextEditingController();

  @override
  void initState() {
    super.initState();
    _muat();
  }

  Future<void> _muat() async {
    try {
      final x = await Api.i.get('dompet');
      setState(() {
        d = x;
        galat = null;
      });
    } catch (e) {
      setState(() => galat = e);
    }
  }

  Future<void> _jalan(Future<Map<String, dynamic>> Function() kerja, {String? ok}) async {
    setState(() => sibuk = true);
    try {
      final x = await kerja();
      if (x.containsKey('saldo')) {
        setState(() => d = x);
      } else {
        await _muat();
      }
      if (ok != null && mounted) kabar(context, ok);
    } catch (e) {
      if (mounted) kabar(context, e);
    } finally {
      if (mounted) setState(() => sibuk = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final x = d;
    return Scaffold(
      appBar: AppBar(title: const Text('Dompet Saldo')),
      body: x == null
          ? (galat != null ? Kosong(judulnya: 'Dompet belum bisa dibuka', isi: '$galat', pose: 'kaget', aksi: _muat) : const Memuat())
          : RefreshIndicator(
              onRefresh: _muat,
              color: W.navy,
              backgroundColor: Colors.white,
              child: ListView(padding: const EdgeInsets.fromLTRB(16, 4, 16, 40), children: _isi(x)),
            ),
    );
  }

  List<Widget> _isi(Map<String, dynamic> x) {
    final topup = (x['topup'] as Map?)?.cast<String, dynamic>();
    final pilihan = ((x['pilihan'] as List?) ?? []).map((e) => (e as num).toInt()).toList();
    final bonusMin = (x['bonus_min'] as num).toInt();
    final bonusPersen = (x['bonus_persen'] as num).toInt();
    final mutasi = ((x['mutasi'] as List?) ?? []).cast<Map<String, dynamic>>();
    return [
      Container(
        padding: const EdgeInsets.all(20),
        decoration: BoxDecoration(
          borderRadius: BorderRadius.circular(22),
          gradient: const LinearGradient(begin: Alignment.topLeft, end: Alignment.bottomRight, colors: [Color(0xFF1B3C9E), Color(0xFF0B1F63)]),
        ),
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          const Text('Saldo bisa dipakai', style: TextStyle(color: Color(0xFFD7E3FF))),
          Text(rupiah(x['tersedia'] as num), style: const TextStyle(fontSize: 32, fontWeight: FontWeight.w800)),
          if ((x['ditahan'] as num) > 0) Text('${rupiah(x['ditahan'] as num)} ditahan untuk pesanan', style: const TextStyle(color: Color(0xFFD7E3FF), fontSize: 13)),
        ]),
      ),
      const SizedBox(height: 18),
      if (topup != null) ..._topupTerbuka(topup, x) else ..._formIsi(pilihan, bonusMin, bonusPersen, x),
      if (mutasi.isNotEmpty) ...[
        const JudulBagian('Riwayat'),
        Kartu(
          padding: EdgeInsets.zero,
          child: Column(children: [
            for (var n = 0; n < mutasi.length; n++) ...[
              if (n > 0) const Divider(height: 1),
              Padding(
                padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 12),
                child: Row(children: [
                  Expanded(child: Text('${mutasi[n]['ket']}', style: const TextStyle(color: W.teks2))),
                  Text(
                    '${(mutasi[n]['jumlah'] as num) > 0 ? '+' : ''}${rupiah(mutasi[n]['jumlah'] as num)}',
                    style: TextStyle(fontWeight: FontWeight.w800, color: (mutasi[n]['jumlah'] as num) > 0 ? W.hijau : W.teks),
                  ),
                ]),
              ),
            ],
          ]),
        ),
      ],
    ];
  }

  List<Widget> _formIsi(List<int> pilihan, int bonusMin, int bonusPersen, Map<String, dynamic> x) {
    final nominal = pilih ?? int.tryParse(lain.text.replaceAll(RegExp(r'[^0-9]'), '')) ?? 0;
    final bonus = nominal >= bonusMin ? nominal * bonusPersen ~/ 100 : 0;
    return [
      const Text('Isi saldo', style: TextStyle(fontSize: 18, fontWeight: FontWeight.w800)),
      const SizedBox(height: 4),
      Text('Isi ${rupiah(bonusMin)} ke atas dapat bonus $bonusPersen%.', style: subjudul),
      const SizedBox(height: 12),
      GridView.count(
        crossAxisCount: 2,
        shrinkWrap: true,
        physics: const NeverScrollableScrollPhysics(),
        mainAxisSpacing: 10,
        crossAxisSpacing: 10,
        childAspectRatio: 2.6,
        children: [
          for (final p in pilihan)
            ChoiceChip(
              label: SizedBox(
                width: double.infinity,
                child: Column(mainAxisSize: MainAxisSize.min, children: [
                  Text(rupiah(p), style: const TextStyle(fontSize: 15.5)),
                  if (p >= bonusMin) Text('+${rupiah(p * bonusPersen ~/ 100)}', style: TextStyle(fontSize: 11.5, color: pilih == p ? W.navy : W.hijau)),
                ]),
              ),
              selected: pilih == p,
              onSelected: (_) => setState(() {
                pilih = p;
                lain.clear();
              }),
            ),
        ],
      ),
      const SizedBox(height: 10),
      TextField(
        controller: lain,
        keyboardType: TextInputType.number,
        onChanged: (_) => setState(() => pilih = null),
        decoration: InputDecoration(hintText: 'Nominal lain (min ${rupiah(x['minimal'] as num)})', prefixText: 'Rp '),
      ),
      const SizedBox(height: 14),
      FilledButton(
        onPressed: sibuk || nominal <= 0 || x['qris_aktif'] != true ? null : () => _jalan(() => Api.i.post('dompet/isi', {'nominal': nominal})),
        child: Text(nominal > 0 ? 'Isi ${rupiah(nominal)}${bonus > 0 ? ' (+${rupiah(bonus)})' : ''}' : 'Pilih nominal'),
      ),
      if (x['qris_aktif'] != true) const Padding(padding: EdgeInsets.only(top: 8), child: Text('Isi saldo lewat QRIS sedang ditutup sementara.', style: TextStyle(color: W.redup))),
    ];
  }

  List<Widget> _topupTerbuka(Map<String, dynamic> t, Map<String, dynamic> x) {
    final id = (t['id'] as num).toInt();
    final nominal = (t['nominal'] as num).toInt();
    final menungguCek = t['status'] == 'menunggu_cek';
    return [
      Text(menungguCek ? 'Bukti sedang dicek' : 'Bayar isi saldo', style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w800)),
      const SizedBox(height: 4),
      Text(
        menungguCek ? 'Saldo masuk begitu admin mencocokkan bukti dengan mutasi. Tarik layar ke bawah untuk memperbarui.' : 'Scan QRIS di bawah, bayar persis ${rupiah(nominal)}, lalu kirim buktinya.',
        style: subjudul,
      ),
      const SizedBox(height: 14),
      if (!menungguCek) ...[
        KotakQris(jalur: 'dompet/isi/$id/qris', nominal: nominal, merchant: '${x['qris_merchant'] ?? ''}'),
        const SizedBox(height: 14),
      ],
      FilledButton.icon(
        onPressed: sibuk
            ? null
            : () async {
                final f = await pilihBukti();
                if (f == null) return;
                await _jalan(() => Api.i.unggah('dompet/isi/$id/bukti', kolom: 'bukti', berkas: f), ok: 'Bukti terkirim. Saldo masuk begitu admin mengeceknya.');
              },
        icon: const Icon(Icons.upload_rounded),
        label: Text(sibuk ? 'Mengirim…' : (menungguCek ? 'Kirim ulang bukti' : 'Kirim bukti bayar')),
      ),
      const SizedBox(height: 8),
      TextButton(onPressed: sibuk ? null : () => _jalan(() => Api.i.post('dompet/isi/$id/batal')), child: const Text('Batalkan isi saldo')),
    ];
  }
}
