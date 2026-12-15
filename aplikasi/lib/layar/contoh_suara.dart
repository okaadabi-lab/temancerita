import 'dart:async';
import 'dart:io';

import 'package:material_ui/material_ui.dart';
import 'package:path_provider/path_provider.dart';
import 'package:permission_handler/permission_handler.dart';
import 'package:record/record.dart';

import '../api.dart';
import '../komponen.dart';
import '../tema.dart';
import 'suara.dart';

/// Talent → Profil → Contoh suara.
///
/// Rekam perkenalan 15-30 detik, dengarkan ulang, lalu kirim untuk ditinjau
/// admin. Rekaman baru tidak tampil ke customer sebelum disetujui. Sejak
/// 15 Des 2026 talent boleh punya sampai 3 rekaman (tampil + menunggu).
class LayarContohSuara extends StatefulWidget {
  const LayarContohSuara({super.key});

  @override
  State<LayarContohSuara> createState() => _LayarContohSuaraState();
}

class _LayarContohSuaraState extends State<LayarContohSuara> {
  Map<String, dynamic>? d;
  Object? galat;

  /// Dibuat saat mulai merekam saja: membuka layar tidak menyentuh mikrofon.
  AudioRecorder? _rekam;
  bool merekam = false;
  int detik = 0;
  Timer? _jam;
  String? hasil;
  int hasilDetik = 0;
  bool kirim = false;

  int get minDetik => ((d?['aturan'] as Map?)?['min_detik'] as num? ?? 15).toInt();
  int get maksDetik => ((d?['aturan'] as Map?)?['maks_detik'] as num? ?? 30).toInt();

  @override
  void initState() {
    super.initState();
    _muat();
  }

  @override
  void dispose() {
    _jam?.cancel();
    _rekam?.dispose();
    _buangHasil();
    super.dispose();
  }

  Future<void> _muat() async {
    try {
      final x = await Api.i.get('akun/contoh-suara');
      if (mounted) setState(() => d = x);
    } catch (e) {
      if (mounted) setState(() => galat = e);
    }
  }

  void _buangHasil() {
    final h = hasil;
    if (h != null) {
      File(h).delete().catchError((_) => File(h));
    }
    hasil = null;
  }

  Future<void> _mulaiRekam() async {
    if (!(await Permission.microphone.request()).isGranted) {
      if (mounted) kabar(context, 'Izinkan mikrofon dulu supaya bisa merekam contoh suara.');
      return;
    }
    setState(_buangHasil);
    final dir = await getTemporaryDirectory();
    final jalur = '${dir.path}/contoh_${DateTime.now().millisecondsSinceEpoch}.m4a';
    final perekam = _rekam ??= AudioRecorder();
    try {
      await perekam.start(const RecordConfig(encoder: AudioEncoder.aacLc, bitRate: 64000, sampleRate: 44100, numChannels: 1), path: jalur);
    } catch (_) {
      if (mounted) kabar(context, 'Perekam tidak bisa dimulai.');
      return;
    }
    setState(() {
      merekam = true;
      detik = 0;
    });
    _jam = Timer.periodic(const Duration(seconds: 1), (_) {
      if (!mounted) return;
      setState(() => detik++);
      if (detik >= maksDetik) _berhenti();
    });
  }

  Future<void> _berhenti() async {
    _jam?.cancel();
    final p = await _rekam?.stop();
    if (!mounted) return;
    setState(() {
      merekam = false;
      if (detik < minDetik) {
        if (p != null) File(p).delete().catchError((_) => File(p));
        kabar(context, 'Rekaman minimal $minDetik detik. Coba lagi ya.');
      } else {
        hasil = p;
        hasilDetik = detik;
      }
    });
  }

  Future<void> _kirim() async {
    final h = hasil;
    if (h == null) return;
    setState(() => kirim = true);
    try {
      final x = await Api.i.unggah('akun/contoh-suara', isian: {'durasi': '$hasilDetik'}, kolom: 'suara', berkas: File(h));
      if (!mounted) return;
      setState(() {
        d = x;
        _buangHasil();
      });
      kabar(context, 'Terkirim. Admin meninjau dulu sebelum tampil di profil.');
    } catch (e) {
      if (mounted) kabar(context, e);
    } finally {
      if (mounted) setState(() => kirim = false);
    }
  }

  Future<void> _tarik(int id) async {
    final ya = await showDialog<bool>(
      context: context,
      builder: (c) => AlertDialog(
        title: const Text('Hapus rekaman ini?'),
        content: const Text('Rekaman ini berhenti tampil di profilmu. Rekaman lain tidak terpengaruh.'),
        actions: [
          TextButton(onPressed: () => Navigator.pop(c, false), child: const Text('Batal')),
          FilledButton(onPressed: () => Navigator.pop(c, true), child: const Text('Hapus')),
        ],
      ),
    );
    if (ya != true) return;
    try {
      final x = await Api.i.post('akun/contoh-suara/tarik', {'id': id});
      if (mounted) setState(() => d = x);
    } catch (e) {
      if (mounted) kabar(context, e);
    }
  }

  Widget _rekaman(String judul, Map r, String ket, Color warna) => Kartu(
    child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
      Row(children: [
        Expanded(child: Text(judul, style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 15.5))),
        Lencana(ket, warna: warna),
      ]),
      const SizedBox(height: 10),
      Row(children: [
        if (r['bisa_diputar'] == true)
          Expanded(child: PemutarSuara(orderId: 0, pesanId: (r['id'] as num).toInt(), durasi: (r['durasi'] as num).toInt(), saya: false, jalur: 'akun/contoh-suara/${r['id']}', lebar: 240)),
        IconButton(
          tooltip: 'Hapus rekaman ini',
          onPressed: () => _tarik((r['id'] as num).toInt()),
          icon: const Icon(Icons.delete_outline_rounded, color: W.bahaya),
        ),
      ]),
    ]),
  );

  @override
  Widget build(BuildContext context) {
    final x = d;
    final ditolak = x?['ditolak'] as Map?;
    /* Server 2.8+ mengirim 'daftar' (maks 3). Server lama: tampil + menunggu. */
    final daftar = x?['daftar'] is List
        ? (x!['daftar'] as List).whereType<Map>().toList()
        : [if (x?['tampil'] is Map) x!['tampil'] as Map, if (x?['menunggu'] is Map) x!['menunggu'] as Map];
    final maks = ((x?['maks'] as num?) ?? 3).toInt();
    final penuh = daftar.length >= maks;
    return Scaffold(
      appBar: AppBar(title: const Text('Contoh suara')),
      body: x == null
          ? (galat != null ? Kosong(judulnya: 'Belum bisa memuat', isi: '$galat', pose: 'kaget', aksi: _muat) : const Memuat())
          : ListView(padding: const EdgeInsets.fromLTRB(16, 8, 16, 32), children: [
              const Text('Perkenalan singkat supaya customer bisa mendengar suaramu sebelum memesan. Opsional.', style: subjudul),
              const SizedBox(height: 10),
              Kartu(
                warna: W.permukaan2,
                child: Text('${(x['aturan'] as Map?)?['larangan'] ?? ''}', style: const TextStyle(color: W.teks2, fontSize: 13, height: 1.45)),
              ),
              const SizedBox(height: 12),
              Text('${daftar.length} dari $maks rekaman', style: const TextStyle(color: W.teks2, fontWeight: FontWeight.w700)),
              const SizedBox(height: 8),
              for (final (i, r) in daftar.indexed) ...[
                if (i > 0) const SizedBox(height: 10),
                r['status'] == 'disetujui'
                    ? _rekaman('Suara ${i + 1} · tampil di profil', r, 'Disetujui', W.hijau)
                    : _rekaman('Suara ${i + 1} · ditinjau admin', r, 'Menunggu', W.emas),
              ],
              if (ditolak != null) ...[
                const SizedBox(height: 10),
                Kartu(
                  child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                    const Row(children: [
                      Expanded(child: Text('Rekaman terakhir belum disetujui', style: TextStyle(fontWeight: FontWeight.w800))),
                      Lencana('Ditolak', warna: W.bahaya),
                    ]),
                    const SizedBox(height: 6),
                    Text('${ditolak['alasan'] ?? ''}${ditolak['catatan'] != null ? '. Catatan admin: ${ditolak['catatan']}' : ''}', style: const TextStyle(color: W.teks2)),
                  ]),
                ),
              ],
              const JudulBagian('Rekam baru'),
              Kartu(
                child: Column(children: [
                  if (merekam) ...[
                    Text(menitDetik(detik), style: const TextStyle(fontSize: 34, fontWeight: FontWeight.w800, fontFeatures: [FontFeature.tabularFigures()])),
                    const SizedBox(height: 6),
                    LinearProgressIndicator(value: detik / maksDetik, minHeight: 6, borderRadius: BorderRadius.circular(6)),
                    const SizedBox(height: 6),
                    Text(detik < minDetik ? 'Minimal $minDetik detik' : 'Berhenti otomatis di ${menitDetik(maksDetik)}', style: const TextStyle(color: W.teks2, fontSize: 13)),
                    const SizedBox(height: 14),
                    FilledButton.icon(onPressed: detik < minDetik ? null : _berhenti, icon: const Icon(Icons.stop_rounded), label: const Text('Selesai merekam')),
                  ] else if (hasil != null) ...[
                    const Text('Dengarkan dulu sebelum dikirim', style: TextStyle(fontWeight: FontWeight.w700)),
                    const SizedBox(height: 10),
                    PemutarSuara(key: ValueKey(hasil), orderId: 0, pesanId: 0, durasi: hasilDetik, saya: false, berkasLokal: hasil, lebar: 260),
                    const SizedBox(height: 14),
                    Row(children: [
                      Expanded(child: OutlinedButton(onPressed: kirim ? null : _mulaiRekam, child: const Text('Rekam ulang'))),
                      const SizedBox(width: 10),
                      Expanded(
                        child: FilledButton(
                          onPressed: kirim ? null : _kirim,
                          child: kirim ? const SizedBox(width: 20, height: 20, child: CircularProgressIndicator(strokeWidth: 2.4, color: W.navy)) : const Text('Kirim untuk ditinjau'),
                        ),
                      ),
                    ]),
                  ] else if (penuh) ...[
                    Text('Sudah $maks rekaman. Hapus salah satu dulu kalau mau merekam yang baru.', textAlign: TextAlign.center, style: const TextStyle(color: W.teks2)),
                  ] else ...[
                    Text('Rekam $minDetik-$maksDetik detik. Ceritakan sedikit tentang dirimu dan obrolan yang kamu suka.', textAlign: TextAlign.center, style: const TextStyle(color: W.teks2)),
                    const SizedBox(height: 14),
                    FilledButton.icon(onPressed: _mulaiRekam, icon: const Icon(Icons.mic_rounded), label: Text(daftar.isEmpty ? 'Mulai merekam' : 'Rekam suara ke-${daftar.length + 1}')),
                  ],
                ]),
              ),
            ]),
    );
  }
}

/// Tombol "Dengarkan contoh suara" di profil talent (customer). Tidak
/// memutar otomatis dan tidak meminta izin mikrofon.
class TombolContohSuara extends StatelessWidget {
  const TombolContohSuara({super.key, required this.talentId, required this.data, this.judul = 'Dengarkan contoh suara'});
  final int talentId;
  final Map data;
  final String judul;

  @override
  Widget build(BuildContext context) {
    final durasi = (data['durasi'] as num).toInt();
    return Kartu(
      padding: const EdgeInsets.fromLTRB(14, 10, 14, 10),
      child: Row(children: [
        const Icon(Icons.graphic_eq_rounded, color: W.teks2),
        const SizedBox(width: 10),
        Expanded(child: Text(judul, style: const TextStyle(fontWeight: FontWeight.w800))),
        PemutarSuara(orderId: 0, pesanId: (data['id'] as num).toInt(), durasi: durasi, saya: false, jalur: 'talent/$talentId/contoh-suara?id=${data['id']}', lebar: 150),
      ]),
    );
  }
}
