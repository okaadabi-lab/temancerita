import 'dart:io';

import 'package:cached_network_image/cached_network_image.dart';
import 'package:image_picker/image_picker.dart';
import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';

import '../api.dart';
import '../komponen.dart';
import '../sesi.dart';
import '../tema.dart';
import 'masuk.dart';
import 'talent.dart';

class LayarStatus extends StatefulWidget {
  const LayarStatus({super.key});
  @override
  State<LayarStatus> createState() => _LayarStatusState();
}

class _LayarStatusState extends State<LayarStatus> {
  List<Map<String, dynamic>>? daftar;
  Map<String, String> alasan = {};
  bool bolehTulis = false;
  Object? galat;
  String saring = 'semua';

  @override
  void initState() {
    super.initState();
    _muat();
  }

  Future<void> _muat() async {
    try {
      final d = await Api.i.get('status', {'saring': saring});
      setState(() {
        daftar = (d['status'] as List).cast<Map<String, dynamic>>();
        alasan = (d['alasan'] as Map).map((k, v) => MapEntry('$k', '$v'));
        bolehTulis = d['boleh_tulis'] == true;
        galat = null;
      });
    } catch (e) {
      setState(() => galat = e);
    }
  }

  Future<void> _tulis() async {
    if (!context.read<Sesi>().masuk) {
      Navigator.of(context).push(MaterialPageRoute(builder: (_) => const LayarMasuk(alasan: 'Masuk dulu untuk membuat status.')));
      return;
    }
    final ok = await Navigator.of(context).push<bool>(MaterialPageRoute(fullscreenDialog: true, builder: (_) => const TulisStatus()));
    if (ok == true) _muat();
  }

  @override
  Widget build(BuildContext context) {
    context.watch<Sesi>();
    return Scaffold(
      appBar: AppBar(title: const Text('Status')),
      floatingActionButton: FloatingActionButton.extended(
        onPressed: _tulis,
        backgroundColor: Colors.white,
        foregroundColor: W.navy,
        icon: const Icon(Icons.edit_rounded),
        label: const Text('Buat status', style: TextStyle(fontWeight: FontWeight.w800)),
      ),
      body: RefreshIndicator(
        onRefresh: _muat,
        color: W.navy,
        backgroundColor: Colors.white,
        child: CustomScrollView(slivers: [
          SliverToBoxAdapter(
            child: SizedBox(
              height: 50,
              child: ListView(scrollDirection: Axis.horizontal, padding: const EdgeInsets.fromLTRB(16, 4, 16, 4), children: [
                for (final (k, l) in const [('semua', 'Semua'), ('talent', 'Talent'), ('customer', 'Customer')])
                  Padding(
                    padding: const EdgeInsets.only(right: 8),
                    child: ChoiceChip(
                      label: Text(l),
                      selected: saring == k,
                      onSelected: (_) {
                        setState(() {
                          saring = k;
                          daftar = null;
                        });
                        _muat();
                      },
                    ),
                  ),
              ]),
            ),
          ),
          if (daftar == null)
            SliverFillRemaining(hasScrollBody: false, child: galat != null ? Kosong(judulnya: 'Status belum bisa dimuat', isi: '$galat', pose: 'kaget', aksi: _muat) : const Memuat())
          else if (daftar!.isEmpty)
            const SliverFillRemaining(hasScrollBody: false, child: Kosong(judulnya: 'Belum ada status', isi: 'Jadi yang pertama cerita hari ini, yuk. Status hilang sendiri setelah 24 jam.'))
          else
            SliverPadding(
              padding: const EdgeInsets.fromLTRB(16, 6, 16, 96),
              sliver: SliverList.separated(
                itemCount: daftar!.length,
                separatorBuilder: (_, __) => const SizedBox(height: 14),
                itemBuilder: (_, n) => KartuStatus(s: daftar![n], alasan: alasan, saatBerubah: _muat),
              ),
            ),
        ]),
      ),
    );
  }
}

class KartuStatus extends StatefulWidget {
  const KartuStatus({super.key, required this.s, required this.alasan, required this.saatBerubah});
  final Map<String, dynamic> s;
  final Map<String, String> alasan;
  final VoidCallback saatBerubah;
  @override
  State<KartuStatus> createState() => _KartuStatusState();
}

class _KartuStatusState extends State<KartuStatus> {
  late bool suka = widget.s['saya_suka'] == true;
  late int jumlah = (widget.s['suka'] as num).toInt();

  static const _warna = [
    [Color(0xFF1B3C9E), Color(0xFF0F2D8A)],
    [Color(0xFF6B3FA0), Color(0xFF3B1F70)],
    [Color(0xFFB4456B), Color(0xFF6E1F45)],
    [Color(0xFF1F7A6B), Color(0xFF0F4A44)],
    [Color(0xFFB8742A), Color(0xFF6E3F12)],
  ];

  Future<void> _suka() async {
    if (!context.read<Sesi>().masuk) {
      Navigator.of(context).push(MaterialPageRoute(builder: (_) => const LayarMasuk()));
      return;
    }
    setState(() {
      suka = !suka;
      jumlah += suka ? 1 : -1;
    });
    try {
      final d = await Api.i.post('status/${widget.s['id']}/suka');
      setState(() {
        suka = d['suka'] == true;
        jumlah = (d['jumlah'] as num).toInt();
      });
    } catch (_) {}
  }

  Future<void> _aksi(String aksi, [String? alasan]) async {
    try {
      final d = await Api.i.post('status/${widget.s['id']}/$aksi', {if (alasan != null) 'alasan': alasan});
      if (mounted) kabar(context, '${d['pesan'] ?? 'Selesai.'}');
      widget.saatBerubah();
    } catch (e) {
      if (mounted) kabar(context, e);
    }
  }

  void _menu() {
    if (!context.read<Sesi>().masuk) {
      Navigator.of(context).push(MaterialPageRoute(builder: (_) => const LayarMasuk()));
      return;
    }
    final milik = widget.s['milik_saya'] == true;
    showModalBottomSheet(
      context: context,
      builder: (c) => SafeArea(
        child: Column(mainAxisSize: MainAxisSize.min, children: [
          if (milik)
            ListTile(
              leading: const Icon(Icons.delete_outline_rounded, color: W.bahaya),
              title: const Text('Hapus status saya', style: TextStyle(color: W.bahaya, fontWeight: FontWeight.w700)),
              onTap: () {
                Navigator.pop(c);
                _aksi('hapus');
              },
            )
          else ...[
            ListTile(
              leading: const Icon(Icons.flag_outlined),
              title: const Text('Laporkan status', style: TextStyle(fontWeight: FontWeight.w700)),
              onTap: () {
                Navigator.pop(c);
                _lapor();
              },
            ),
            ListTile(
              leading: const Icon(Icons.visibility_off_outlined),
              title: const Text('Sembunyikan semua status dari akun ini', style: TextStyle(fontWeight: FontWeight.w700)),
              onTap: () {
                Navigator.pop(c);
                _aksi('blokir');
              },
            ),
          ],
          const SizedBox(height: 8),
        ]),
      ),
    );
  }

  void _lapor() {
    showModalBottomSheet(
      context: context,
      builder: (c) => SafeArea(
        child: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.start, children: [
          const Padding(padding: EdgeInsets.fromLTRB(20, 0, 20, 8), child: Text('Kenapa status ini dilaporkan?', style: TextStyle(fontWeight: FontWeight.w800, fontSize: 16))),
          for (final e in widget.alasan.entries)
            ListTile(
              title: Text(e.value),
              onTap: () {
                Navigator.pop(c);
                _aksi('lapor', e.key);
              },
            ),
          const SizedBox(height: 8),
        ]),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final s = widget.s;
    final p = (s['penulis'] as Map).cast<String, dynamic>();
    final talent = p['tipe'] == 'talent';
    final teks = '${s['teks'] ?? ''}'.trim();
    final warna = _warna[(s['id'] as num).toInt() % _warna.length];
    return Kartu(
      padding: EdgeInsets.zero,
      child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
        Padding(
          padding: const EdgeInsets.fromLTRB(14, 12, 4, 10),
          child: Row(children: [
            GestureDetector(
              onTap: talent ? () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => DetailTalent(id: (p['id'] as num).toInt()))) : null,
              child: Avatar(url: p['foto'] as String?, nama: '${p['nama']}', ukuran: 42),
            ),
            const SizedBox(width: 10),
            Expanded(
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Text('${p['nama']}', maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 15)),
                Text.rich(TextSpan(children: [
                  TextSpan(text: talent ? 'Talent' : 'Customer', style: TextStyle(color: talent ? W.emas : W.teks2, fontWeight: FontWeight.w800)),
                  TextSpan(text: ' · ${s['waktu']}'),
                ]), style: const TextStyle(color: W.redup, fontSize: 12.5)),
              ]),
            ),
            IconButton(onPressed: _menu, icon: const Icon(Icons.more_horiz_rounded, color: W.teks2)),
          ]),
        ),
        if (s['foto'] != null) ...[
          if (teks.isNotEmpty) Padding(padding: const EdgeInsets.fromLTRB(14, 0, 14, 10), child: Text(teks, style: const TextStyle(fontSize: 15, height: 1.5))),
          ConstrainedBox(
            constraints: const BoxConstraints(maxHeight: 480),
            child: CachedNetworkImage(imageUrl: '${s['foto']}', fit: BoxFit.cover, width: double.infinity, placeholder: (_, __) => const SizedBox(height: 240, child: Memuat())),
          ),
        ] else
          Container(
            constraints: const BoxConstraints(minHeight: 190),
            alignment: Alignment.center,
            padding: const EdgeInsets.symmetric(horizontal: 24, vertical: 30),
            decoration: BoxDecoration(gradient: LinearGradient(begin: Alignment.topLeft, end: Alignment.bottomRight, colors: warna)),
            child: Text(teks, textAlign: TextAlign.center, style: const TextStyle(fontSize: 20, fontWeight: FontWeight.w800, height: 1.4)),
          ),
        Padding(
          padding: const EdgeInsets.fromLTRB(8, 4, 12, 6),
          child: Row(children: [
            TextButton.icon(
              onPressed: _suka,
              style: TextButton.styleFrom(foregroundColor: suka ? W.pink : W.teks2),
              icon: Icon(suka ? Icons.favorite_rounded : Icons.favorite_border_rounded),
              label: Text('$jumlah'),
            ),
            const Spacer(),
            if (talent)
              FilledButton(
                style: FilledButton.styleFrom(minimumSize: const Size(0, 38), padding: const EdgeInsets.symmetric(horizontal: 16)),
                onPressed: () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => DetailTalent(id: (p['id'] as num).toInt()))),
                child: Text('Ngobrol sama ${'${p['nama']}'.split(' ').first}', style: const TextStyle(fontSize: 13.5)),
              ),
          ]),
        ),
      ]),
    );
  }
}

class TulisStatus extends StatefulWidget {
  const TulisStatus({super.key});
  @override
  State<TulisStatus> createState() => _TulisStatusState();
}

class _TulisStatusState extends State<TulisStatus> {
  final teks = TextEditingController();
  File? foto;
  bool kirim = false;

  Future<void> _pilih() async {
    final x = await ImagePicker().pickImage(source: ImageSource.gallery, maxWidth: 1600, imageQuality: 85);
    if (x != null) setState(() => foto = File(x.path));
  }

  Future<void> _posting() async {
    if (teks.text.trim().isEmpty && foto == null) {
      kabar(context, 'Tulis sesuatu atau pilih foto dulu.');
      return;
    }
    setState(() => kirim = true);
    try {
      await Api.i.unggah('status', isian: {'teks': teks.text}, kolom: foto == null ? null : 'foto', berkas: foto);
      if (mounted) {
        kabar(context, 'Status kamu sudah tayang. Hilang sendiri setelah 24 jam.');
        Navigator.of(context).pop(true);
      }
    } catch (e) {
      if (mounted) kabar(context, e);
    } finally {
      if (mounted) setState(() => kirim = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: const Text('Buat status'),
        actions: [
          Padding(
            padding: const EdgeInsets.only(right: 12),
            child: FilledButton(
              style: FilledButton.styleFrom(minimumSize: const Size(0, 40)),
              onPressed: kirim ? null : _posting,
              child: kirim ? const SizedBox(width: 18, height: 18, child: CircularProgressIndicator(strokeWidth: 2.4, color: W.navy)) : const Text('Posting'),
            ),
          ),
        ],
      ),
      body: ListView(padding: const EdgeInsets.all(20), children: [
        TextField(
          controller: teks,
          autofocus: true,
          maxLength: 280,
          minLines: 4,
          maxLines: 8,
          style: const TextStyle(fontSize: 17, height: 1.5),
          decoration: const InputDecoration(hintText: 'Lagi kepikiran apa?'),
        ),
        const SizedBox(height: 8),
        if (foto != null)
          Stack(children: [
            ClipRRect(borderRadius: BorderRadius.circular(16), child: Image.file(foto!, fit: BoxFit.cover, width: double.infinity, height: 280)),
            Positioned(
              right: 8,
              top: 8,
              child: IconButton.filled(style: IconButton.styleFrom(backgroundColor: Colors.black54), onPressed: () => setState(() => foto = null), icon: const Icon(Icons.close_rounded)),
            ),
          ])
        else
          OutlinedButton.icon(onPressed: _pilih, icon: const Icon(Icons.image_outlined), label: const Text('Tambah foto')),
        const SizedBox(height: 16),
        const Text(
          'Tanpa nomor HP, tautan, atau akun media sosial. Konten seksual, kasar, atau menipu akan dihapus dan akunnya bisa diblokir.',
          style: TextStyle(color: W.redup, fontSize: 12.5, height: 1.5),
        ),
      ]),
    );
  }
}
