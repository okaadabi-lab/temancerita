import 'package:cached_network_image/cached_network_image.dart';
import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';

import '../api.dart';
import '../komponen.dart';
import '../sesi.dart';
import '../tema.dart';
import 'masuk.dart';
import 'order_detail.dart';

class DetailTalent extends StatefulWidget {
  const DetailTalent({super.key, required this.id, this.awal});
  final int id;
  final Map<String, dynamic>? awal;
  @override
  State<DetailTalent> createState() => _DetailTalentState();
}

class _DetailTalentState extends State<DetailTalent> {
  Map<String, dynamic>? t;
  List<Map<String, dynamic>> ulasan = [];
  Object? galat;

  @override
  void initState() {
    super.initState();
    t = widget.awal;
    _muat();
  }

  Future<void> _muat() async {
    try {
      final d = await Api.i.get('talent/${widget.id}');
      if (!mounted) return;
      setState(() {
        t = (d['talent'] as Map).cast<String, dynamic>();
        ulasan = ((d['ulasan'] as List?) ?? []).cast<Map<String, dynamic>>();
      });
    } catch (e) {
      if (mounted) setState(() => galat = e);
    }
  }

  void _pesan() {
    final s = context.read<Sesi>();
    if (!s.masuk) {
      Navigator.of(context).push(MaterialPageRoute(builder: (_) => const LayarMasuk(alasan: 'Masuk dulu supaya pesananmu tersimpan dan bisa dibayar.')));
      return;
    }
    if (s.talent) {
      kabar(context, 'Akun talent tidak bisa memesan. Masuk sebagai customer ya.');
      return;
    }
    showModalBottomSheet(context: context, isScrollControlled: true, builder: (_) => LembarPesan(t: t!));
  }

  @override
  Widget build(BuildContext context) {
    final data = t;
    if (data == null) {
      return Scaffold(appBar: AppBar(), body: galat != null ? Kosong(judulnya: 'Talent tidak ditemukan', isi: '$galat', pose: 'kaget') : const Memuat());
    }
    final sesi = context.watch<Sesi>();
    final kunci = sesi.kunciFavorit;
    final online = data['online'] == true;
    final rating = (data['rating'] as num?) ?? 0;
    final selesai = (data['order_selesai'] as num?)?.toInt() ?? 0;
    final paket = ((data['paket'] as List?) ?? []).cast<Map<String, dynamic>>();
    return Scaffold(
      body: CustomScrollView(slivers: [
        SliverAppBar(
          expandedHeight: MediaQuery.of(context).size.width * 1.05,
          pinned: true,
          backgroundColor: W.latar,
          actions: [
            if (kunci != null)
              _TombolFavorit(key: ValueKey((kunci, widget.id)), kunci: kunci,
                id: widget.id, nama: '${data['nama']}'),
          ],
          flexibleSpace: FlexibleSpaceBar(
            background: Stack(fit: StackFit.expand, children: [
              Hero(
                tag: 'foto-${data['id']}',
                child: data['foto'] == null
                    ? Container(color: W.permukaan2, alignment: Alignment.center, child: Avatar(nama: '${data['nama']}', ukuran: 120))
                    : CachedNetworkImage(imageUrl: '${data['foto']}', fit: BoxFit.cover),
              ),
              const DecoratedBox(
                decoration: BoxDecoration(
                  gradient: LinearGradient(begin: Alignment.topCenter, end: Alignment.bottomCenter, colors: [Color(0x660B1330), Colors.transparent, W.latar], stops: [0, .4, 1]),
                ),
              ),
            ]),
          ),
        ),
        SliverToBoxAdapter(
          child: Padding(
            padding: const EdgeInsets.fromLTRB(20, 0, 20, 120),
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Row(children: [
                Flexible(child: Text('${data['nama']}, ${data['umur']}', style: judul)),
                if (data['terverifikasi'] == true) const Padding(padding: EdgeInsets.only(left: 6), child: Icon(Icons.verified_rounded, color: W.aksen)),
              ]),
              const SizedBox(height: 4),
              Text('${data['kota']}', style: subjudul),
              const SizedBox(height: 12),
              Wrap(spacing: 8, runSpacing: 8, children: [
                Lencana(online ? '● Online sekarang' : ((data['jadwal_teks'] ?? '').toString().isEmpty ? 'Jadwal menyesuaikan' : '${data['jadwal_teks']}'), warna: online ? W.hijau : W.teks2),
                Lencana(selesai > 0 ? '$selesai order selesai' : 'Talent baru', warna: W.emas),
                if (rating > 0) Lencana('★ ${rating.toStringAsFixed(1)} · ${data['jumlah_rating']} ulasan', warna: W.aksen),
              ]),
              if ((data['bio'] ?? '').toString().trim().isNotEmpty) ...[
                const JudulBagian('Tentang'),
                Text('${data['bio']}', style: const TextStyle(fontSize: 15, height: 1.6, color: W.teks2)),
              ],
              if ((data['hobi'] ?? '').toString().trim().isNotEmpty) ...[
                const JudulBagian('Suka ngobrolin'),
                Text('${data['hobi']}', style: const TextStyle(fontSize: 15, height: 1.6, color: W.teks2)),
              ],
              const JudulBagian('Layanan & tarif'),
              Kartu(
                padding: EdgeInsets.zero,
                child: Column(children: [
                  for (var n = 0; n < paket.length; n++) ...[
                    if (n > 0) const Divider(height: 1),
                    Padding(
                      padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 13),
                      child: Row(children: [
                        Expanded(child: Text('${paket[n]['label']}', style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 15))),
                        Text(_tarifTeks(data, '${paket[n]['kode']}'), style: const TextStyle(color: W.teks2, fontWeight: FontWeight.w700)),
                      ]),
                    ),
                  ],
                ]),
              ),
              if (ulasan.isNotEmpty) ...[
                const JudulBagian('Kata mereka'),
                for (final u in ulasan.take(5))
                  Padding(
                    padding: const EdgeInsets.only(bottom: 10),
                    child: Kartu(
                      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                        Row(children: [
                          Text('${u['nama']}', style: const TextStyle(fontWeight: FontWeight.w800)),
                          const Spacer(),
                          Text('★' * ((u['rating'] as num?)?.toInt() ?? 0), style: const TextStyle(color: W.emas)),
                        ]),
                        const SizedBox(height: 6),
                        Text('${u['komentar']}', style: const TextStyle(color: W.teks2, height: 1.5)),
                      ]),
                    ),
                  ),
              ],
            ]),
          ),
        ),
      ]),
      bottomSheet: Container(
        color: W.latar,
        padding: EdgeInsets.fromLTRB(20, 10, 20, 12 + MediaQuery.of(context).padding.bottom),
        child: Row(children: [
          Expanded(
            child: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.start, children: [
              const Text('Mulai', style: TextStyle(color: W.redup, fontSize: 12, fontWeight: FontWeight.w700)),
              Text('${data['tarif_mulai_teks']}', style: const TextStyle(fontSize: 17, fontWeight: FontWeight.w800)),
            ]),
          ),
          FilledButton.icon(onPressed: paket.isEmpty ? null : _pesan, icon: const Icon(Icons.chat_bubble_rounded, size: 18), label: const Text('Pesan sesi')),
        ]),
      ),
    );
  }

  String _tarifTeks(Map<String, dynamic> d, String kode) {
    final l = ((d['tarif_layanan'] as List?) ?? []).cast<Map>().where((x) => x['kode'] == kode).firstOrNull;
    if (l == null) return '';
    final satuan = l['satuan'] == 'jam' ? '/jam' : (l['satuan'] == 'hari' ? '/hari' : '/sesi');
    return '${rupiah(l['tarif'] as num)}$satuan';
  }
}

/// Lembar memesan: pilih layanan, durasi, lihat total, lalu buat pesanan.
class LembarPesan extends StatefulWidget {
  const LembarPesan({super.key, required this.t});
  final Map<String, dynamic> t;
  @override
  State<LembarPesan> createState() => _LembarPesanState();
}

class _LembarPesanState extends State<LembarPesan> {
  late final List<Map<String, dynamic>> paket = ((widget.t['paket'] as List?) ?? []).cast<Map<String, dynamic>>();
  late Map<String, dynamic> layanan = paket.first;
  Map<String, dynamic>? durasi;
  bool kirim = false;

  List<Map<String, dynamic>> get _durasi => ((layanan['durasi'] as List?) ?? []).cast<Map<String, dynamic>>();

  @override
  void initState() {
    super.initState();
    durasi = _durasi.isNotEmpty ? _durasi.first : null;
  }

  Future<void> _buat() async {
    if (durasi == null) return;
    setState(() => kirim = true);
    try {
      final d = await Api.i.post('customer/order', {
        'talent_id': widget.t['id'],
        'layanan': layanan['kode'],
        'durasi_menit': durasi!['menit'],
        'jenis': 'online',
      });
      final id = ((d['order'] as Map)['id'] as num).toInt();
      if (!mounted) return;
      Navigator.of(context).pop();
      Navigator.of(context).push(MaterialPageRoute(builder: (_) => DetailPesanan(id: id, baru: true)));
    } catch (e) {
      if (mounted) kabar(context, e);
    } finally {
      if (mounted) setState(() => kirim = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return SafeArea(
      child: Padding(
        padding: EdgeInsets.fromLTRB(20, 0, 20, 16 + MediaQuery.of(context).viewInsets.bottom),
        child: SingleChildScrollView(
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text('Pesan sesi dengan ${widget.t['nama'].toString().split(' ').first}', style: const TextStyle(fontFamily: 'DMSerif', fontSize: 22)),
            const SizedBox(height: 16),
            const Text('Layanan', style: TextStyle(fontWeight: FontWeight.w800, color: W.teks2)),
            const SizedBox(height: 8),
            Wrap(spacing: 8, runSpacing: 8, children: [
              for (final p in paket)
                ChoiceChip(
                  label: Text('${p['label']}'),
                  selected: identical(p, layanan),
                  onSelected: (_) => setState(() {
                    layanan = p;
                    durasi = _durasi.isNotEmpty ? _durasi.first : null;
                  }),
                ),
            ]),
            const SizedBox(height: 18),
            const Text('Durasi', style: TextStyle(fontWeight: FontWeight.w800, color: W.teks2)),
            const SizedBox(height: 8),
            Wrap(spacing: 8, runSpacing: 8, children: [
              for (final d in _durasi)
                ChoiceChip(label: Text('${d['label']}'), selected: identical(d, durasi), onSelected: (_) => setState(() => durasi = d)),
            ]),
            const SizedBox(height: 20),
            Kartu(
              warna: W.permukaan2,
              child: Row(children: [
                const Expanded(child: Text('Estimasi total', style: TextStyle(color: W.teks2, fontWeight: FontWeight.w700))),
                Text(durasi == null ? '-' : rupiah(durasi!['harga'] as num), style: const TextStyle(fontSize: 20, fontWeight: FontWeight.w800)),
              ]),
            ),
            const SizedBox(height: 6),
            const Text('Potongan level langganan (kalau ada) dihitung otomatis di pesanan.', style: TextStyle(color: W.redup, fontSize: 12.5)),
            const SizedBox(height: 16),
            SizedBox(
              width: double.infinity,
              child: FilledButton(
                onPressed: kirim || durasi == null ? null : _buat,
                child: kirim ? const SizedBox(width: 22, height: 22, child: CircularProgressIndicator(strokeWidth: 2.5, color: W.navy)) : const Text('Buat pesanan'),
              ),
            ),
          ]),
        ),
      ),
    );
  }
}

class _TombolFavorit extends StatefulWidget {
  const _TombolFavorit({super.key, required this.kunci, required this.id, required this.nama});
  final String kunci;
  final int id;
  final String nama;

  @override
  State<_TombolFavorit> createState() => _TombolFavoritState();
}

class _TombolFavoritState extends State<_TombolFavorit> {
  bool favorit = false;
  bool sibuk = true;

  @override
  void initState() {
    super.initState();
    _muat();
  }

  Future<void> _muat() async {
    try {
      final daftar = await context.read<Sesi>().bacaFavorit(widget.kunci);
      if (mounted) setState(() => favorit = daftar.containsKey('${widget.id}'));
    } catch (_) {
      if (mounted) kabar(context, 'Favorit belum bisa dimuat.');
    } finally {
      if (mounted) setState(() => sibuk = false);
    }
  }

  Future<void> _ubah() async {
    setState(() => sibuk = true);
    try {
      final hasil = await context.read<Sesi>().ubahFavorit(widget.kunci, widget.id, widget.nama);
      if (mounted) setState(() => favorit = hasil);
    } catch (e) {
      if (mounted) kabar(context, e is StateError ? e.message.toString() : 'Favorit belum bisa diperbarui.');
    } finally {
      if (mounted) setState(() => sibuk = false);
    }
  }

  @override
  Widget build(BuildContext context) => IconButton(
    tooltip: favorit ? 'Hapus dari favorit' : 'Simpan ke favorit',
    onPressed: sibuk ? null : _ubah,
    icon: Icon(favorit ? Icons.favorite_rounded : Icons.favorite_border_rounded),
  );
}

class LayarFavorit extends StatefulWidget {
  const LayarFavorit({super.key, required this.kunci});
  final String kunci;

  @override
  State<LayarFavorit> createState() => _LayarFavoritState();
}

class _LayarFavoritState extends State<LayarFavorit> {
  late Future<Map<String, String>> daftar;

  @override
  void initState() {
    super.initState();
    daftar = context.read<Sesi>().bacaFavorit(widget.kunci);
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: const Text('Talent favorit')),
    body: context.watch<Sesi>().kunciFavorit != widget.kunci
      ? const Center(child: Text('Masuk untuk melihat favorit.'))
      : FutureBuilder<Map<String, String>>(
        future: daftar,
        builder: (context, hasil) {
          if (hasil.connectionState != ConnectionState.done) return const Memuat();
          if (hasil.hasError) {
            return Center(child: TextButton(
              onPressed: () => setState(() => daftar = context.read<Sesi>().bacaFavorit(widget.kunci)),
              child: const Text('Gagal memuat. Coba lagi'),
            ));
          }
          final isi = hasil.data!.entries.toList();
          if (isi.isEmpty) return const Center(child: Text('Belum ada talent favorit.'));
          return ListView.builder(
            itemCount: isi.length,
            itemBuilder: (context, i) => ListTile(
              title: Text(isi[i].value),
              trailing: const Icon(Icons.chevron_right_rounded),
              onTap: () async {
                final id = int.tryParse(isi[i].key);
                if (id == null) return;
                await Navigator.of(context).push(MaterialPageRoute(builder: (_) => DetailTalent(id: id)));
                if (mounted && this.context.read<Sesi>().kunciFavorit == widget.kunci) {
                  setState(() => daftar = this.context.read<Sesi>().bacaFavorit(widget.kunci));
                }
              },
            ),
          );
        },
      ),
  );
}
