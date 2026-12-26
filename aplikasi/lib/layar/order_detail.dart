import 'dart:async';
import 'dart:io';
import 'dart:typed_data';

import 'package:flutter/services.dart';
import 'package:gal/gal.dart';
import 'package:material_ui/material_ui.dart';

import '../api.dart';
import '../komponen.dart';
import '../tema.dart';
import 'booking.dart';
import 'rating.dart';
import 'ruang_chat.dart';
import 'tambahan.dart';
import 'baris_talent.dart';
import 'talent.dart';

/// Ambil foto bukti bayar dari galeri, sudah dikecilkan supaya cepat terkirim.
Future<File?> pilihBukti() async {
  final x = await pilihGambar(maxWidth: 1600, maxHeight: 2400);
  return x == null ? null : File(x.path);
}

/// Kotak QRIS: gambar (butuh token), simpan ke galeri, salin nominal.
class KotakQris extends StatefulWidget {
  const KotakQris({super.key, required this.jalur, required this.nominal, this.merchant = ''});
  final String jalur;
  final int nominal;
  final String merchant;
  @override
  State<KotakQris> createState() => _KotakQrisState();
}

class _KotakQrisState extends State<KotakQris> {
  Uint8List? gambar;
  Object? galat;

  @override
  void initState() {
    super.initState();
    Api.i.gambar(widget.jalur).then((g) => mounted ? setState(() => gambar = g) : null, onError: (e) => mounted ? setState(() => galat = e) : null);
  }

  Future<void> _simpan() async {
    if (gambar == null) return;
    try {
      await Gal.putImageBytes(gambar!, name: 'QRIS-TemanCerita-${DateTime.now().millisecondsSinceEpoch}');
      if (mounted) kabar(context, 'QRIS tersimpan di galeri. Buka aplikasi bank/e-wallet, pilih Scan, lalu ambil dari galeri.');
    } catch (e) {
      if (mounted) kabar(context, 'Gagal menyimpan. Izinkan akses galeri lalu coba lagi.');
    }
  }

  @override
  Widget build(BuildContext context) {
    return Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
      Container(
        padding: const EdgeInsets.all(16),
        decoration: BoxDecoration(color: Colors.white, borderRadius: BorderRadius.circular(20)),
        child: Column(children: [
          const Text('QRIS', style: TextStyle(color: W.navy, fontWeight: FontWeight.w900, letterSpacing: 1)),
          const SizedBox(height: 8),
          AspectRatio(
            aspectRatio: 1,
            child: gambar != null
                ? Image.memory(gambar!, fit: BoxFit.contain)
                : Center(child: galat != null ? Text('$galat', textAlign: TextAlign.center, style: const TextStyle(color: W.navy)) : const CircularProgressIndicator(color: W.navy)),
          ),
          if (widget.merchant.isNotEmpty)
            Padding(
              padding: const EdgeInsets.only(top: 6),
              child: Text('Nama di aplikasimu: ${widget.merchant}', textAlign: TextAlign.center, style: const TextStyle(color: Color(0xFF4B5875), fontSize: 12.5)),
            ),
        ]),
      ),
      const SizedBox(height: 10),
      OutlinedButton.icon(onPressed: gambar == null ? null : _simpan, icon: const Icon(Icons.download_rounded), label: const Text('Simpan QRIS ke galeri')),
      const SizedBox(height: 12),
      Kartu(
        warna: W.permukaan2,
        padding: const EdgeInsets.fromLTRB(16, 12, 8, 12),
        child: Row(children: [
          Expanded(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              const Text('Bayar persis', style: TextStyle(color: W.teks2, fontSize: 12.5)),
              Text(rupiah(widget.nominal), style: const TextStyle(fontSize: 22, fontWeight: FontWeight.w800)),
            ]),
          ),
          TextButton.icon(
            onPressed: () {
              Clipboard.setData(ClipboardData(text: '${widget.nominal}'));
              kabar(context, 'Nominal tersalin');
            },
            icon: const Icon(Icons.copy_rounded, size: 18),
            label: const Text('Salin'),
          ),
        ]),
      ),
    ]);
  }
}

/// Detail pesanan customer, termasuk cara bayar.
class DetailPesanan extends StatefulWidget {
  const DetailPesanan({super.key, required this.id, this.baru = false});
  final int id;
  final bool baru;
  @override
  State<DetailPesanan> createState() => _DetailPesananState();
}

class _DetailPesananState extends State<DetailPesanan> {
  Map<String, dynamic>? o;
  Object? galat;
  bool sibuk = false;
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

  Future<void> _muat() async {
    try {
      final d = await Api.i.get('customer/order/${widget.id}');
      if (!mounted) return;
      final baru = (d['order'] as Map).cast<String, dynamic>();
      final tadinyaMenunggu = (o?['bayar'] as Map?)?['otomatis'] == true;
      setState(() {
        o = baru;
        galat = null;
      });
      /* QRIS otomatis: server mengecek ke Midtrans tiap kali detail dimuat,
         jadi selama menunggu bayar, muat ulang tiap 5 detik. */
      final otomatis = (baru['bayar'] as Map?)?['otomatis'] == true;
      if (otomatis) {
        _pantau ??= Timer.periodic(const Duration(seconds: 5), (_) => _muat());
      } else {
        _pantau?.cancel();
        _pantau = null;
        if (tadinyaMenunggu && baru['status'] != 'awaiting_payment' && mounted) {
          kabar(context, 'Pembayaran diterima. Pesananmu sudah diteruskan ke talent.');
        }
      }
    } catch (e) {
      if (mounted) setState(() => galat = e);
    }
  }

  Future<void> _kirimBukti() async {
    final f = await pilihBukti();
    if (f == null) return;
    setState(() => sibuk = true);
    try {
      final d = await Api.i.unggah('customer/order/${widget.id}/bukti', kolom: 'bukti', berkas: f);
      setState(() => o = (d['order'] as Map).cast<String, dynamic>());
      if (mounted) kabar(context, 'Bukti terkirim. Admin mencocokkan dengan mutasi, lalu pesananmu diteruskan ke talent.');
    } catch (e) {
      if (mounted) kabar(context, e);
    } finally {
      if (mounted) setState(() => sibuk = false);
    }
  }

  Future<void> _saldo(String aksi) async {
    setState(() => sibuk = true);
    try {
      final d = await Api.i.post('customer/order/${widget.id}/saldo', {'aksi': aksi});
      setState(() => o = (d['order'] as Map).cast<String, dynamic>());
      if (mounted) kabar(context, aksi == 'bayar' ? 'Saldo ditahan untuk pesanan ini. Admin memotongnya sebentar lagi.' : 'Saldo dilepas. Pilih cara bayar lain.');
    } catch (e) {
      if (mounted) kabar(context, e);
    } finally {
      if (mounted) setState(() => sibuk = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final d = o;
    return Scaffold(
      appBar: AppBar(title: Text('Pesanan #${widget.id}')),
      body: d == null
          ? (galat != null ? Kosong(judulnya: 'Pesanan belum bisa dimuat', isi: '$galat', pose: 'kaget', aksi: _muat) : const Memuat())
          : RefreshIndicator(
              onRefresh: _muat,
              color: W.navy,
              backgroundColor: Colors.white,
              child: ListView(padding: const EdgeInsets.fromLTRB(20, 4, 20, 40), children: _isi(d)),
            ),
    );
  }

  List<Widget> _isi(Map<String, dynamic> d) {
    final bayar = (d['bayar'] as Map?)?.cast<String, dynamic>() ?? {};
    final menunggu = bayar['menunggu'] == true;
    final total = (d['total'] as num).toInt();
    final talentId = (d['talent_id'] as num?)?.toInt() ?? 0;
    final status = '${d['status']}';
    Widget pesanLagiTombol(String label) => FilledButton.icon(
          onPressed: () => pesanLagi(context, talentId, layanan: d['layanan']?.toString(), menit: (d['durasi_menit'] as num?)?.toInt()),
          icon: const Icon(Icons.replay_rounded),
          label: Text(label),
        );
    return [
      if (widget.baru && menunggu)
        const Padding(
          padding: EdgeInsets.only(bottom: 14),
          child: Text('Pesananmu sudah tercatat. Tinggal bayar, lalu langsung diteruskan ke talent.', style: subjudul),
        ),
      Kartu(
        child: Column(children: [
          Row(children: [
            /* Foto dan nama talent membuka profilnya (18 Des 2026). */
            Expanded(
              child: InkWell(
                borderRadius: BorderRadius.circular(12),
                onTap: talentId > 0 ? () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => DetailTalent(id: talentId))) : null,
                child: Row(children: [
                  Avatar(url: d['talent_foto'] as String?, nama: '${d['talent_nama']}', ukuran: 48),
                  const SizedBox(width: 12),
                  Expanded(
                    child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                      Text('${d['talent_nama']}', style: const TextStyle(fontSize: 17, fontWeight: FontWeight.w800)),
                      Text('${d['layanan_label']} · ${_durasi((d['durasi_menit'] as num).toInt())}', style: const TextStyle(color: W.teks2)),
                      if (talentId > 0) const Text('Lihat profil', style: TextStyle(color: W.aksen, fontSize: 12.5, fontWeight: FontWeight.w700)),
                    ]),
                  ),
                ]),
              ),
            ),
            Lencana('${d['status_label']}', warna: warnaStatus('${d['status']}')),
          ]),
          const Divider(height: 26),
          Row(children: [
            const Expanded(child: Text('Total', style: TextStyle(color: W.teks2, fontWeight: FontWeight.w700))),
            if ((d['diskon_persen'] as num? ?? 0) > 0)
              Padding(
                padding: const EdgeInsets.only(right: 8),
                child: Text(rupiah(d['harga_asli'] as num), style: const TextStyle(color: W.redup, decoration: TextDecoration.lineThrough)),
              ),
            Text(rupiah(total), style: const TextStyle(fontSize: 20, fontWeight: FontWeight.w800)),
          ]),
        ]),
      ),
      const SizedBox(height: 12),
      Linimasa(d: d),
      if (d['booking'] is Map) ...[
        const SizedBox(height: 12),
        KartuBooking(booking: d['booking'] as Map, total: total, bukaChat: () => RuangChat.buka(context, widget.id)),
      ],
      if (menunggu) ...[
        const JudulBagian('Pembayaran'),
        if (bayar['pakai_saldo'] == true)
          Kartu(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              const Text('Dibayar pakai saldo', style: TextStyle(fontWeight: FontWeight.w800, fontSize: 16)),
              const SizedBox(height: 4),
              const Text('Saldomu sedang dipotong untuk pesanan ini. Tarik layar ke bawah kalau dalam semenit statusnya belum berubah.', style: subjudul),
              TextButton(onPressed: sibuk ? null : () => _saldo('batal'), child: const Text('Batalkan, bayar dengan cara lain')),
            ]),
          )
        else if (bayar['bukti_terkirim'] == true)
          Kartu(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              const Row(children: [
                Icon(Icons.check_circle_rounded, color: W.hijau),
                SizedBox(width: 8),
                Text('Bukti bayar terkirim', style: TextStyle(fontWeight: FontWeight.w800, fontSize: 16)),
              ]),
              const SizedBox(height: 6),
              const Text('Biasanya dicek dalam beberapa menit pada jam aktif. Tarik layar ke bawah untuk memperbarui status.', style: subjudul),
              TextButton(onPressed: sibuk ? null : _kirimBukti, child: const Text('Salah gambar? Kirim ulang bukti')),
            ]),
          )
        else ...[
          if (bayar['saldo_tersedia'] != null)
            Padding(
              padding: const EdgeInsets.only(bottom: 14),
              child: Kartu(
                child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
                  Row(children: [
                    const Expanded(child: Text('Saldo kamu', style: TextStyle(color: W.teks2))),
                    Text(rupiah(bayar['saldo_tersedia'] as num), style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 17)),
                  ]),
                  const SizedBox(height: 10),
                  if (bayar['saldo_cukup'] == true)
                    FilledButton(onPressed: sibuk ? null : () => _saldo('bayar'), child: Text('Bayar pakai saldo · ${rupiah(total)}'))
                  else
                    Text(
                      tokoApple
                          ? 'Saldo kamu belum cukup. Isi dulu dari menu Akun → Dompet Saldo.'
                          : bayar['cara_lain'] == false
                          ? 'Saldo kamu belum cukup untuk pesanan ini.' : 'Saldo belum cukup. Isi saldo dari menu Akun, isi Rp100.000 ke atas dapat bonus 5%.',
                      style: const TextStyle(color: W.redup, fontSize: 13),
                    ),
                ]),
              ),
            ),
          if (bayar['qris_aktif'] == true) ...[
            KotakQris(jalur: 'customer/order/${widget.id}/qris', nominal: total, merchant: '${bayar['qris_merchant'] ?? ''}'),
            const SizedBox(height: 14),
            if (bayar['otomatis'] == true) ...[
              const _Langkah(otomatis: true),
              const SizedBox(height: 6),
              const Row(mainAxisAlignment: MainAxisAlignment.center, children: [
                SizedBox(width: 16, height: 16, child: CircularProgressIndicator(strokeWidth: 2.2)),
                SizedBox(width: 10),
                Text('Menunggu pembayaran…', style: TextStyle(color: W.teks2)),
              ]),
            ] else ...[
              const _Langkah(),
              const SizedBox(height: 14),
              FilledButton.icon(
                onPressed: sibuk ? null : _kirimBukti,
                icon: sibuk ? const SizedBox(width: 18, height: 18, child: CircularProgressIndicator(strokeWidth: 2.4, color: W.navy)) : const Icon(Icons.upload_rounded),
                label: Text(sibuk ? 'Mengirim…' : 'Kirim bukti bayar'),
              ),
            ],
          ] else if (bayar['cara_lain'] != false)
            const Kartu(child: Text('Pembayaran QRIS sedang ditutup. Hubungi Customer Service dari menu Akun untuk cara bayar lain.', style: subjudul)),
        ],
      ] else if (d['status'] == 'completed') ...[
        const SizedBox(height: 14),
        if (d['bisa_dinilai'] == true)
          Kartu(
            child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
              const Text('Sesi sudah selesai. Bagaimana pengalamanmu?', style: TextStyle(fontWeight: FontWeight.w700)),
              const SizedBox(height: 10),
              FilledButton.icon(
                onPressed: () async {
                  if (await bukaRating(context, orderId: widget.id, nama: '${d['talent_nama']}')) _muat();
                },
                icon: const Icon(Icons.star_rounded),
                label: const Text('Beri rating'),
              ),
            ]),
          )
        else if (d['rating'] is Map)
          Kartu(
            child: RatingTerkirim(
              bintang: ((d['rating'] as Map)['bintang'] as num).toInt(),
              komentar: '${(d['rating'] as Map)['komentar'] ?? ''}',
            ),
          ),
        const SizedBox(height: 10),
        OutlinedButton.icon(
          onPressed: () async {
            if (await bukaTambahan(context, widget.id, fokus: 'tip', namaTalent: '${d['talent_nama']}')) _muat();
          },
          icon: const Icon(Icons.volunteer_activism_rounded, color: W.pink),
          label: const Text('Beri tip'),
        ),
        if (talentId > 0) ...[
          const SizedBox(height: 10),
          pesanLagiTombol('Pesan lagi dengan ${'${d['talent_nama']}'.split(' ').first}'),
          TalentSerupa(talentId: talentId, layanan: d['layanan']?.toString()),
        ],
      ] else if ((status == 'cancelled' || status == 'expired') && talentId > 0) ...[
        const SizedBox(height: 14),
        pesanLagiTombol('Pesan ulang'),
        TalentSerupa(talentId: talentId, layanan: d['layanan']?.toString()),
      ] else if (d['status'] == 'pending' && d['booking'] == null) ...[
        const Padding(
          padding: EdgeInsets.only(top: 16),
          child: Kartu(child: Text('Sudah dibayar. Chat dan telepon talent langsung dari sini. Jam sesi baru berjalan setelah talent membalas.', style: subjudul)),
        ),
        const SizedBox(height: 14),
        FilledButton.icon(
          onPressed: () => RuangChat.buka(context, widget.id),
          icon: const Icon(Icons.chat_bubble_rounded),
          label: const Text('Buka chat'),
        ),
      ],
    ];
  }
}

String _durasi(int menit) {
  if (menit >= 1440 && menit % 1440 == 0) return '${menit ~/ 1440} hari';
  if (menit >= 60 && menit % 60 == 0) return '${menit ~/ 60} jam';
  if (menit > 60) return '${menit ~/ 60} jam ${menit % 60} menit';
  return '$menit menit';
}

String durasiTeks(int menit) => _durasi(menit);

class _Langkah extends StatelessWidget {
  const _Langkah({this.otomatis = false});
  final bool otomatis;
  @override
  Widget build(BuildContext context) {
    final langkah = otomatis
        ? const [
            'Simpan QRIS ke galeri.',
            'Buka aplikasi bank atau e-wallet, pilih Scan QRIS, ambil gambar dari galeri. Nominalnya sudah terisi.',
            'Selesai. Pembayaran dicek otomatis, tidak perlu kirim bukti. Halaman ini berganti sendiri.',
          ]
        : const [
            'Simpan QRIS ke galeri.',
            'Buka aplikasi bank atau e-wallet, pilih Scan QRIS, ambil gambar dari galeri.',
            'Ketik nominal persis seperti di atas, jangan dibulatkan.',
            'Tangkap layar bukti bayarnya, lalu kirim di bawah.',
          ];
    return Column(children: [
      for (var n = 0; n < langkah.length; n++)
        Padding(
          padding: const EdgeInsets.only(bottom: 8),
          child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Container(
              width: 24,
              height: 24,
              alignment: Alignment.center,
              decoration: BoxDecoration(color: W.aksen.withValues(alpha: .18), shape: BoxShape.circle),
              child: Text('${n + 1}', style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w800, color: W.aksen)),
            ),
            const SizedBox(width: 10),
            Expanded(child: Text(langkah[n], style: const TextStyle(color: W.teks2, height: 1.45))),
          ]),
        ),
    ]);
  }
}

/// Linimasa status pesanan (18 Des 2026): Dipesan → Dibayar → Sesi → Selesai.
class Linimasa extends StatelessWidget {
  const Linimasa({super.key, required this.d});
  final Map<String, dynamic> d;

  static const _bulan = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

  static String? _jam(Object? v) {
    final t = DateTime.tryParse('${v ?? ''}')?.toLocal();
    if (t == null) return null;
    String dua(int n) => n.toString().padLeft(2, '0');
    return '${t.day} ${_bulan[t.month - 1]} · ${dua(t.hour)}:${dua(t.minute)}';
  }

  @override
  Widget build(BuildContext context) {
    final status = '${d['status']}';
    final kedaluwarsa = status == 'expired';
    final batal = status == 'cancelled' || kedaluwarsa;
    final selesai = status == 'completed';
    final dibayar = d['dibayar'] != null || status == 'pending' || selesai;
    final booking = d['booking'] is Map;
    final langkah = <(String, String?, bool)>[
      ('Pesanan dibuat', _jam(d['dibuat']), true),
      if (!batal || dibayar) ('Pembayaran diterima', _jam(d['dibayar']), dibayar),
      if (!batal) (booking ? 'Sesi terjadwal' : 'Sesi berjalan', null, status == 'pending' || selesai),
      if (batal) (kedaluwarsa ? 'Tidak dibayar' : 'Dibatalkan', null, true) else ('Selesai', _jam(d['selesai']), selesai),
    ];
    final aktif = langkah.lastIndexWhere((l) => l.$3);
    return Kartu(
      child: Column(children: [
        for (var n = 0; n < langkah.length; n++)
          Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
            SizedBox(
              width: 22,
              child: Column(children: [
                Icon(
                  batal && n == langkah.length - 1
                      ? Icons.cancel_rounded
                      : langkah[n].$3
                          ? (n == aktif && !selesai ? Icons.radio_button_checked_rounded : Icons.check_circle_rounded)
                          : Icons.radio_button_unchecked_rounded,
                  size: 20,
                  color: batal && n == langkah.length - 1 ? W.bahaya : (langkah[n].$3 ? W.hijau : W.redup),
                ),
                if (n < langkah.length - 1) Container(width: 2, height: 22, color: n < aktif ? W.hijau : W.garis),
              ]),
            ),
            const SizedBox(width: 10),
            Expanded(
              child: Padding(
                padding: const EdgeInsets.only(top: 1),
                child: Row(children: [
                  Expanded(
                    child: Text(langkah[n].$1,
                        style: TextStyle(fontWeight: n == aktif ? FontWeight.w800 : FontWeight.w600, color: langkah[n].$3 ? W.teks : W.redup)),
                  ),
                  if (langkah[n].$2 != null) Text(langkah[n].$2!, style: const TextStyle(color: W.redup, fontSize: 12.5)),
                ]),
              ),
            ),
          ]),
      ]),
    );
  }
}
