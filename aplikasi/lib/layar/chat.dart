import 'dart:async';

import 'package:intl/intl.dart';
import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';
import 'package:url_launcher/url_launcher.dart';

import '../api.dart';
import '../komponen.dart';
import '../sesi.dart';
import '../tema.dart';
import 'masuk.dart';
import 'ruang_chat.dart';

/// Tab Chat: semua percakapan sesi, yang berjalan di atas.
class LayarChat extends StatefulWidget {
  const LayarChat({super.key});
  @override
  State<LayarChat> createState() => _LayarChatState();
}

class _LayarChatState extends State<LayarChat> {
  List<Map<String, dynamic>>? daftar;
  Object? galat;
  Timer? _ulang;

  @override
  void initState() {
    super.initState();
    if (context.read<Sesi>().masuk) _muat();
    _ulang = Timer.periodic(const Duration(seconds: 12), (_) {
      if (mounted && context.read<Sesi>().masuk && (ModalRoute.of(context)?.isCurrent ?? true)) _muat(diam: true);
    });
  }

  @override
  void dispose() {
    _ulang?.cancel();
    super.dispose();
  }

  Future<void> _muat({bool diam = false}) async {
    try {
      final d = await Api.i.get('sesi');
      if (!mounted) return;
      setState(() {
        daftar = (d['percakapan'] as List).cast<Map<String, dynamic>>();
        galat = null;
      });
    } catch (e) {
      if (mounted && !diam) setState(() => galat = e);
    }
  }

  void _cs() => launchUrl(Uri.parse('https://wa.me/6287798344147?text=${Uri.encodeComponent('Halo TemanCerita, saya butuh bantuan soal sesi saya.')}'),
      mode: LaunchMode.externalApplication);

  String _waktu(String? iso) {
    final w = DateTime.tryParse(iso ?? '')?.toLocal();
    if (w == null) return '';
    final kini = DateTime.now();
    if (w.year == kini.year && w.month == kini.month && w.day == kini.day) return DateFormat('HH:mm').format(w);
    if (kini.difference(w).inDays < 7) return const ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'][w.weekday - 1];
    return DateFormat('d/M').format(w);
  }

  @override
  Widget build(BuildContext context) {
    final s = context.watch<Sesi>();
    return Scaffold(
      appBar: AppBar(
        title: const Text('Chat'),
        actions: [IconButton(tooltip: 'Customer Service', onPressed: _cs, icon: const Icon(Icons.support_agent_rounded))],
      ),
      body: !s.masuk
          ? Kosong(
              judulnya: 'Belum masuk',
              isi: 'Masuk untuk ngobrol dan telepon dengan talent langsung dari aplikasi.',
              aksi: () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => const LayarMasuk())),
              labelAksi: 'Masuk',
            )
          : RefreshIndicator(
              onRefresh: _muat,
              color: W.navy,
              backgroundColor: Colors.white,
              child: daftar == null
                  ? ListView(children: [galat != null ? Kosong(judulnya: 'Belum bisa memuat', isi: '$galat', pose: 'kaget', aksi: _muat) : const Memuat()])
                  : daftar!.isEmpty
                      ? ListView(children: [
                          Kosong(
                            judulnya: 'Belum ada obrolan',
                            isi: s.talent
                                ? 'Begitu ada order yang dibayar, ruang chat dengan customer muncul di sini.'
                                : 'Pesan talent dulu dari Beranda. Setelah dibayar, kamu bisa chat dan telepon langsung di sini.',
                            pose: 'melambai',
                          ),
                        ])
                      : ListView.separated(
                          padding: const EdgeInsets.fromLTRB(8, 4, 8, 24),
                          itemCount: daftar!.length,
                          separatorBuilder: (_, __) => const Divider(height: 1, indent: 76, color: W.garis),
                          itemBuilder: (_, n) {
                            final c = daftar![n];
                            final lawan = (c['lawan'] as Map).cast<String, dynamic>();
                            final akhir = c['pesan_akhir'] as Map?;
                            final belum = (c['belum_dibaca'] as num).toInt();
                            final berjalan = c['berjalan'] == true;
                            final terbuka = c['terbuka'] == true;
                            return ListTile(
                              contentPadding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
                              onTap: () async {
                                await RuangChat.buka(context, (c['order_id'] as num).toInt(), lawan: lawan);
                                _muat(diam: true);
                              },
                              leading: Stack(clipBehavior: Clip.none, children: [
                                Avatar(url: lawan['foto'] as String?, nama: '${lawan['nama']}', ukuran: 52),
                                if (berjalan)
                                  Positioned(
                                    right: -1,
                                    bottom: -1,
                                    child: Container(
                                      width: 15,
                                      height: 15,
                                      decoration: BoxDecoration(color: W.hijau, shape: BoxShape.circle, border: Border.all(color: W.latar, width: 2.5)),
                                    ),
                                  ),
                              ]),
                              title: Row(children: [
                                Expanded(child: Text('${lawan['nama']}', style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 16), overflow: TextOverflow.ellipsis)),
                                Text(_waktu(c['waktu'] as String?), style: TextStyle(fontSize: 12, color: belum > 0 ? W.aksen : W.redup, fontWeight: FontWeight.w600)),
                              ]),
                              subtitle: Padding(
                                padding: const EdgeInsets.only(top: 3),
                                child: Row(children: [
                                  Expanded(
                                    child: Text(
                                      akhir == null
                                          ? (terbuka ? '${c['layanan_label']} · ketuk untuk mulai ngobrol' : '${c['layanan_label']} · selesai')
                                          : '${akhir['dari'] == 'saya' ? 'Kamu: ' : ''}${akhir['teks']}',
                                      maxLines: 1,
                                      overflow: TextOverflow.ellipsis,
                                      style: TextStyle(color: belum > 0 ? W.teks : W.teks2, fontWeight: belum > 0 ? FontWeight.w700 : FontWeight.w500, fontSize: 13.5),
                                    ),
                                  ),
                                  if (belum > 0)
                                    Container(
                                      margin: const EdgeInsets.only(left: 8),
                                      padding: const EdgeInsets.symmetric(horizontal: 7, vertical: 2),
                                      decoration: BoxDecoration(color: W.aksen, borderRadius: BorderRadius.circular(999)),
                                      child: Text('$belum', style: const TextStyle(color: W.latar, fontWeight: FontWeight.w800, fontSize: 12)),
                                    )
                                  else if (!terbuka)
                                    const Padding(padding: EdgeInsets.only(left: 8), child: Icon(Icons.lock_outline_rounded, size: 15, color: W.redup)),
                                ]),
                              ),
                            );
                          },
                        ),
            ),
    );
  }
}
