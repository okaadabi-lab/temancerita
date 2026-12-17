import 'package:cached_network_image/cached_network_image.dart';
import 'package:flutter/services.dart' show PlatformException;
import 'package:image_picker/image_picker.dart';
import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';

import 'api.dart';
import 'sesi.dart';
import 'tema.dart';

bool _pemilihTerbuka = false;

/// Buka pemilih gambar. Ketukan kedua saat pemilih masih terbuka diabaikan:
/// dulu itu crash "already_active" (Admin -> Galat aplikasi, 15 Des 2026).
/// Galat lain (mis. izin ditolak) tetap dilempar seperti sebelumnya.
Future<XFile?> pilihGambar({ImageSource sumber = ImageSource.gallery, double? maxWidth, double? maxHeight, int imageQuality = 85}) async {
  if (_pemilihTerbuka) return null;
  _pemilihTerbuka = true;
  try {
    return await ImagePicker().pickImage(source: sumber, maxWidth: maxWidth, maxHeight: maxHeight, imageQuality: imageQuality);
  } on PlatformException catch (e) {
    if (e.code == 'already_active') return null;
    rethrow;
  } finally {
    _pemilihTerbuka = false;
  }
}

void kabar(BuildContext c, Object pesan) {
  final teks = pesan is ApiGalat ? pesan.pesan : pesan.toString().replaceFirst('Exception: ', '');
  ScaffoldMessenger.of(c)
    ..hideCurrentSnackBar()
    ..showSnackBar(SnackBar(content: Text(teks)));
}

class Kartu extends StatelessWidget {
  const Kartu({super.key, required this.child, this.padding = const EdgeInsets.all(16), this.onTap, this.warna});
  final Widget child;
  final EdgeInsets padding;
  final VoidCallback? onTap;
  final Color? warna;
  @override
  Widget build(BuildContext context) {
    return Material(
      color: warna ?? W.permukaan,
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(20), side: const BorderSide(color: W.garis)),
      clipBehavior: Clip.antiAlias,
      child: InkWell(onTap: onTap, child: Padding(padding: padding, child: child)),
    );
  }
}

class Memuat extends StatelessWidget {
  const Memuat({super.key});
  @override
  Widget build(BuildContext context) => const Center(child: Padding(padding: EdgeInsets.all(32), child: CircularProgressIndicator(color: W.aksen, strokeWidth: 2.6)));
}

/// Layar kosong / galat yang ramah, dengan Ceri.
class Kosong extends StatelessWidget {
  const Kosong({super.key, required this.judulnya, this.isi, this.pose = 'mendengarkan', this.aksi, this.labelAksi});
  final String judulnya;
  final String? isi;
  final String pose;
  final VoidCallback? aksi;
  final String? labelAksi;
  @override
  Widget build(BuildContext context) {
    return Center(
      child: Padding(
        padding: const EdgeInsets.fromLTRB(32, 24, 32, 32),
        child: Column(mainAxisSize: MainAxisSize.min, children: [
          Image.asset('assets/img/ceri-$pose.webp', width: 120),
          const SizedBox(height: 14),
          Text(judulnya, textAlign: TextAlign.center, style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w800)),
          if (isi != null) ...[
            const SizedBox(height: 6),
            Text(isi!, textAlign: TextAlign.center, style: subjudul),
          ],
          if (aksi != null) ...[
            const SizedBox(height: 18),
            FilledButton(onPressed: aksi, child: Text(labelAksi ?? 'Coba lagi')),
          ],
        ]),
      ),
    );
  }
}

/// Foto bulat, atau inisial kalau tidak ada foto.
class Avatar extends StatelessWidget {
  const Avatar({super.key, this.url, required this.nama, this.ukuran = 44});
  final String? url;
  final String nama;
  final double ukuran;
  @override
  Widget build(BuildContext context) {
    final inisial = nama.trim().isEmpty
        ? '?'
        : nama.trim().split(RegExp(r'\s+')).take(2).map((k) => k.isEmpty ? '' : k[0].toUpperCase()).join();
    final cadangan = Container(
      width: ukuran,
      height: ukuran,
      alignment: Alignment.center,
      decoration: const BoxDecoration(color: W.garis, shape: BoxShape.circle),
      child: Text(inisial, style: TextStyle(fontWeight: FontWeight.w800, fontSize: ukuran * .34)),
    );
    if (url == null || url!.isEmpty) return cadangan;
    return ClipOval(
      child: CachedNetworkImage(imageUrl: url!, width: ukuran, height: ukuran, fit: BoxFit.cover, placeholder: (_, __) => cadangan, errorWidget: (_, __, ___) => cadangan),
    );
  }
}

class Lencana extends StatelessWidget {
  const Lencana(this.teks, {super.key, this.warna = W.aksen, this.isi = false});
  final String teks;
  final Color warna;
  final bool isi;
  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
      decoration: BoxDecoration(
        color: isi ? warna : warna.withValues(alpha: .16),
        borderRadius: BorderRadius.circular(999),
      ),
      child: Text(teks, style: TextStyle(fontSize: 12, fontWeight: FontWeight.w800, color: isi ? W.navy : warna)),
    );
  }
}

/// Warna lencana status pesanan.
Color warnaStatus(String s) => switch (s) {
      'awaiting_payment' => W.emas,
      'pending' => W.aksen,
      'completed' => W.hijau,
      'cancelled' || 'expired' => W.bahaya,
      _ => W.teks2,
    };

class JudulBagian extends StatelessWidget {
  const JudulBagian(this.teks, {super.key});
  final String teks;
  @override
  Widget build(BuildContext context) => Padding(
        padding: const EdgeInsets.fromLTRB(4, 22, 4, 10),
        child: Text(teks.toUpperCase(), style: const TextStyle(color: W.redup, fontSize: 12, fontWeight: FontWeight.w800, letterSpacing: .8)),
      );
}

class BarisMenu extends StatelessWidget {
  const BarisMenu({super.key, required this.ikon, required this.judul, this.ket, this.onTap, this.bahaya = false});
  final IconData ikon;
  final String judul;
  final String? ket;
  final VoidCallback? onTap;
  final bool bahaya;
  @override
  Widget build(BuildContext context) {
    final w = bahaya ? W.bahaya : W.teks;
    return InkWell(
      onTap: onTap,
      child: Padding(
        padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 13),
        child: Row(children: [
          Container(
            width: 36,
            height: 36,
            decoration: BoxDecoration(color: (bahaya ? W.bahaya : W.aksen).withValues(alpha: .15), borderRadius: BorderRadius.circular(11)),
            child: Icon(ikon, size: 20, color: bahaya ? W.bahaya : W.aksen),
          ),
          const SizedBox(width: 14),
          Expanded(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text(judul, style: TextStyle(fontSize: 15.5, fontWeight: FontWeight.w700, color: w)),
              if (ket != null) Padding(padding: const EdgeInsets.only(top: 2), child: Text(ket!, style: const TextStyle(fontSize: 12.5, color: W.redup))),
            ]),
          ),
          const Icon(Icons.chevron_right_rounded, color: W.redup),
        ]),
      ),
    );
  }
}

class GrupMenu extends StatelessWidget {
  const GrupMenu({super.key, required this.anak});
  final List<Widget> anak;
  @override
  Widget build(BuildContext context) {
    final isi = <Widget>[];
    for (var i = 0; i < anak.length; i++) {
      if (i > 0) isi.add(const Divider(height: 1, indent: 66));
      isi.add(anak[i]);
    }
    return Kartu(padding: EdgeInsets.zero, child: Column(children: isi));
  }
}


/// Tanya dulu sebelum keluar akun, supaya tidak keluar karena salah pencet.
Future<void> konfirmasiKeluar(BuildContext context) async {
  final yakin = await showDialog<bool>(
    context: context,
    builder: (c) => AlertDialog(
      title: const Text('Keluar dari akun?'),
      content: const Text('Kamu perlu masuk lagi untuk melihat pesanan, chat, dan saldo.', style: TextStyle(color: W.teks2, height: 1.5)),
      actions: [
        TextButton(onPressed: () => Navigator.pop(c, false), child: const Text('Batal')),
        FilledButton(onPressed: () => Navigator.pop(c, true), child: const Text('Ya, keluar')),
      ],
    ),
  );
  if (yakin == true && context.mounted) await context.read<Sesi>().keluar();
}
