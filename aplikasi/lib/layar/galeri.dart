import 'dart:io';

import 'package:cached_network_image/cached_network_image.dart';
import 'package:image_picker/image_picker.dart';
import 'package:material_ui/material_ui.dart';

import '../api.dart';
import '../komponen.dart';
import '../tema.dart';

/// Talent → Profil → Foto profil. Maksimal 5 foto termasuk foto utama
/// (15 Des 2026). Foto langsung tampil; admin bisa menghapus yang melanggar.
class LayarGaleri extends StatefulWidget {
  const LayarGaleri({super.key});
  @override
  State<LayarGaleri> createState() => _LayarGaleriState();
}

class _LayarGaleriState extends State<LayarGaleri> {
  Map<String, dynamic>? d;
  Object? galat;
  bool sibuk = false;

  @override
  void initState() {
    super.initState();
    _muat();
  }

  Future<void> _muat() async {
    try {
      final x = await Api.i.get('akun/foto');
      if (mounted) setState(() => d = x);
    } catch (e) {
      if (mounted) setState(() => galat = e);
    }
  }

  Future<void> _tambah() async {
    final x = await ImagePicker().pickImage(source: ImageSource.gallery, maxWidth: 1400, maxHeight: 1750, imageQuality: 85);
    if (x == null || !mounted) return;
    setState(() => sibuk = true);
    try {
      final h = await Api.i.unggah('akun/foto', kolom: 'foto', berkas: File(x.path));
      if (mounted) setState(() => d = h);
    } catch (e) {
      if (mounted) kabar(context, e);
    } finally {
      if (mounted) setState(() => sibuk = false);
    }
  }

  Future<void> _aksi(int id, String aksi) async {
    if (aksi == 'hapus') {
      final ya = await showDialog<bool>(
        context: context,
        builder: (c) => AlertDialog(
          title: const Text('Hapus foto ini?'),
          actions: [
            TextButton(onPressed: () => Navigator.pop(c, false), child: const Text('Batal')),
            FilledButton(onPressed: () => Navigator.pop(c, true), child: const Text('Hapus')),
          ],
        ),
      );
      if (ya != true) return;
    }
    setState(() => sibuk = true);
    try {
      final h = await Api.i.post('akun/foto/$id/$aksi');
      if (mounted) setState(() => d = h);
    } catch (e) {
      if (mounted) kabar(context, e);
    } finally {
      if (mounted) setState(() => sibuk = false);
    }
  }

  Widget _kotak(String url, {Widget? bawah, String? label}) => Column(children: [
        ClipRRect(
          borderRadius: BorderRadius.circular(14),
          child: AspectRatio(aspectRatio: 4 / 5, child: CachedNetworkImage(imageUrl: url, fit: BoxFit.cover)),
        ),
        if (label != null) Padding(padding: const EdgeInsets.only(top: 6), child: Lencana(label, warna: W.aksen)),
        if (bawah != null) bawah,
      ]);

  @override
  Widget build(BuildContext context) {
    final x = d;
    final tambahan = (x?['tambahan'] as List? ?? const []).whereType<Map>().toList();
    final maks = ((x?['maks'] as num?) ?? 5).toInt();
    final sisa = ((x?['sisa'] as num?) ?? 0).toInt();
    return Scaffold(
      appBar: AppBar(title: const Text('Foto profil')),
      body: x == null
          ? (galat != null ? Kosong(judulnya: 'Belum bisa memuat', isi: '$galat', pose: 'kaget', aksi: _muat) : const Memuat())
          : ListView(padding: const EdgeInsets.fromLTRB(16, 8, 16, 32), children: [
              Text('Maksimal $maks foto termasuk foto utama. Customer bisa menggeser foto-foto ini di profilmu.', style: subjudul),
              const SizedBox(height: 6),
              const Text('Jangan pasang foto yang memuat nomor HP, akun media sosial, atau foto orang lain. Admin bisa menghapus foto yang melanggar.', style: TextStyle(color: W.redup, fontSize: 12.5)),
              const SizedBox(height: 14),
              GridView.count(
                crossAxisCount: 2,
                shrinkWrap: true,
                physics: const NeverScrollableScrollPhysics(),
                mainAxisSpacing: 14,
                crossAxisSpacing: 12,
                childAspectRatio: .62,
                children: [
                  if (x['utama'] != null) _kotak('${x['utama']}', label: 'Foto utama'),
                  for (final f in tambahan)
                    _kotak('${f['url']}',
                        bawah: Row(children: [
                          Expanded(child: TextButton(onPressed: sibuk ? null : () => _aksi((f['id'] as num).toInt(), 'utama'), child: const Text('Jadikan utama', style: TextStyle(fontSize: 12.5)))),
                          IconButton(onPressed: sibuk ? null : () => _aksi((f['id'] as num).toInt(), 'hapus'), icon: const Icon(Icons.delete_outline_rounded, color: W.bahaya)),
                        ])),
                ],
              ),
              const SizedBox(height: 16),
              if (sisa > 0)
                FilledButton.icon(
                  onPressed: sibuk ? null : _tambah,
                  icon: sibuk ? const SizedBox(width: 18, height: 18, child: CircularProgressIndicator(strokeWidth: 2.2, color: W.navy)) : const Icon(Icons.add_photo_alternate_rounded),
                  label: Text('Tambah foto (sisa $sisa)'),
                )
              else
                Text('Sudah $maks foto. Hapus salah satu kalau mau mengganti.', textAlign: TextAlign.center, style: const TextStyle(color: W.teks2)),
            ]),
    );
  }
}
