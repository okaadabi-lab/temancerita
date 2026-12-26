import 'dart:async';

import 'package:material_ui/material_ui.dart';

import '../api.dart';
import '../beli_apple.dart';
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
  Timer? _pantau;

  @override
  void initState() {
    super.initState();
    _muat();
  }

  @override
  void dispose() {
    _pantau?.cancel();
    super.dispose();
  }

  /// QRIS otomatis: selama ada isi saldo terbuka, muat ulang tiap 5 detik
  /// (server mengecek ke Midtrans setiap kali dompet dimuat).
  void _aturPantau(Map<String, dynamic> x) {
    if (x['otomatis'] == true && x['topup'] != null) {
      _pantau ??= Timer.periodic(const Duration(seconds: 5), (_) => _muat());
    } else {
      _pantau?.cancel();
      _pantau = null;
    }
  }

  Future<void> _muat() async {
    try {
      final x = await Api.i.get('dompet');
      if (!mounted) return;
      final tadiAda = d?['topup'] != null && d?['otomatis'] == true;
      setState(() {
        d = x;
        galat = null;
      });
      _aturPantau(x);
      if (tadiAda && x['topup'] == null && mounted) kabar(context, 'Pembayaran diterima. Saldo sudah masuk.');
    } catch (e) {
      if (mounted) setState(() => galat = e);
    }
  }

  Future<void> _jalan(Future<Map<String, dynamic>> Function() kerja, {String? ok}) async {
    setState(() => sibuk = true);
    try {
      final x = await kerja();
      if (x.containsKey('saldo')) {
        setState(() => d = x);
        _aturPantau(x);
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
      /* Versi Play (15 Des 2026): isi saldo tidak tersedia di aplikasi. */
      if (tokoApple && x['apple'] is Map && (x['apple'] as Map)['aktif'] == true)
        IsiApple(info: (x['apple'] as Map).cast<String, dynamic>(), masuk: (b) => setState(() => d = b))
      else if (x['isi_tersedia'] == false)
        const SizedBox.shrink()
      else if (topup != null)
        ..._topupTerbuka(topup, x)
      else
        ..._formIsi(pilihan, bonusMin, bonusPersen, x),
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
    if (x['otomatis'] == true) {
      return [
        const Text('Bayar isi saldo', style: TextStyle(fontSize: 18, fontWeight: FontWeight.w800)),
        const SizedBox(height: 4),
        Text('Scan QRIS di bawah, nominal ${rupiah(nominal)} sudah terisi. Saldo masuk otomatis begitu pembayaran diterima, tanpa kirim bukti.', style: subjudul),
        const SizedBox(height: 14),
        KotakQris(jalur: 'dompet/isi/$id/qris', nominal: nominal, merchant: '${x['qris_merchant'] ?? ''}'),
        const SizedBox(height: 12),
        const Row(mainAxisAlignment: MainAxisAlignment.center, children: [
          SizedBox(width: 16, height: 16, child: CircularProgressIndicator(strokeWidth: 2.2)),
          SizedBox(width: 10),
          Text('Menunggu pembayaran…', style: TextStyle(color: W.teks2)),
        ]),
        const SizedBox(height: 8),
        TextButton(onPressed: sibuk ? null : () => _jalan(() => Api.i.post('dompet/isi/$id/batal')), child: const Text('Batalkan isi saldo')),
      ];
    }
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

/// Isi saldo lewat App Store. Harga selalu diambil dari Apple, karena bisa
/// berbeda dari nominal saldonya dan mengikuti negara akun pembeli.
class IsiApple extends StatefulWidget {
  const IsiApple({super.key, required this.info, required this.masuk, this.muat});
  final Map<String, dynamic> info;
  final ValueChanged<Map<String, dynamic>> masuk;

  /// Pengganti sumber paket, hanya untuk uji tampilan.
  final Future<List<PaketSaldo>> Function()? muat;
  @override
  State<IsiApple> createState() => _IsiAppleState();
}

class _IsiAppleState extends State<IsiApple> {
  List<PaketSaldo>? paket;
  PaketSaldo? pilih;
  Object? galat;

  @override
  void initState() {
    super.initState();
    BeliApple.i.saatMasuk = (d) {
      if (!mounted) return;
      widget.masuk(d);
      kabar(context, 'Saldo sudah masuk.');
    };
    BeliApple.i.saatPesan = (p) => mounted ? kabar(context, p) : null;
    _muat();
  }

  @override
  void dispose() {
    BeliApple.i.saatMasuk = null;
    BeliApple.i.saatPesan = null;
    super.dispose();
  }

  Future<void> _muat() async {
    setState(() => galat = null);
    try {
      final daftar = ((widget.info['produk'] as List?) ?? []).cast<Map<String, dynamic>>();
      final p = await (widget.muat?.call() ?? BeliApple.i.paket(daftar));
      if (mounted) setState(() => paket = p);
    } catch (e) {
      if (mounted) setState(() => galat = e);
    }
  }

  Future<void> _beli() async {
    try {
      await BeliApple.i.beli(pilih!, '${widget.info['akun']}');
    } catch (e) {
      if (mounted) kabar(context, e);
    }
  }

  @override
  Widget build(BuildContext context) {
    final l = paket;
    return Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
      const Text('Isi saldo', style: TextStyle(fontSize: 18, fontWeight: FontWeight.w800)),
      const SizedBox(height: 4),
      const Text('Dibayar lewat akun Apple kamu. Saldo langsung masuk dan tidak punya masa berlaku.', style: subjudul),
      const SizedBox(height: 12),
      if (galat != null || (l != null && l.isEmpty))
        Kartu(
          child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
            const Text('Pilihan isi saldo belum bisa dimuat dari App Store.', style: TextStyle(color: W.teks2)),
            const SizedBox(height: 10),
            OutlinedButton(onPressed: _muat, child: const Text('Coba lagi')),
          ]),
        )
      else if (l == null)
        const Padding(padding: EdgeInsets.symmetric(vertical: 24), child: Center(child: CircularProgressIndicator()))
      else ...[
        for (final p in l)
          Padding(
            padding: const EdgeInsets.only(bottom: 10),
            child: Material(
              color: pilih == p ? Colors.white : W.permukaan,
              shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(18), side: BorderSide(color: pilih == p ? Colors.white : W.garis)),
              clipBehavior: Clip.antiAlias,
              child: InkWell(
                onTap: () => setState(() => pilih = p),
                child: Padding(
                  padding: const EdgeInsets.symmetric(horizontal: 18, vertical: 16),
                  child: Row(children: [
                    Expanded(
                      child: Text('Saldo ${rupiah(p.saldo)}', style: TextStyle(fontSize: 16, fontWeight: FontWeight.w800, color: pilih == p ? W.navy : W.teks)),
                    ),
                    Text(p.produk.price, style: TextStyle(fontWeight: FontWeight.w700, color: pilih == p ? W.navy : W.aksen)),
                  ]),
                ),
              ),
            ),
          ),
        const SizedBox(height: 6),
        ValueListenableBuilder(
          valueListenable: BeliApple.i.sibuk,
          builder: (_, sibuk, _) => FilledButton(
            onPressed: pilih == null || sibuk ? null : _beli,
            child: sibuk
                ? const SizedBox(width: 22, height: 22, child: CircularProgressIndicator(strokeWidth: 2.5, color: W.navy))
                : Text(pilih == null ? 'Pilih nominal' : 'Beli · ${pilih!.produk.price}'),
          ),
        ),
      ],
    ]);
  }
}
