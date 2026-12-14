import 'dart:async';
import 'dart:io';

import 'package:just_audio/just_audio.dart';
import 'package:material_ui/material_ui.dart';
import 'package:path_provider/path_provider.dart';
import 'package:permission_handler/permission_handler.dart';
import 'package:record/record.dart';

import '../api.dart';
import '../komponen.dart';
import '../tema.dart';

String menitDetik(int detik) => '${detik ~/ 60}:${(detik % 60).toString().padLeft(2, '0')}';

/// Batang perekam pesan suara. Muncul menggantikan kotak ketik selama
/// merekam. Rekaman berhenti sendiri di 3 menit dan langsung dikirim.
class PerekamSuara extends StatefulWidget {
  const PerekamSuara({super.key, required this.orderId, required this.selesai});
  final int orderId;

  /// Dipanggil setelah terkirim (true) atau dibatalkan (false).
  final void Function(bool terkirim) selesai;

  static const maksDetik = 180;

  @override
  State<PerekamSuara> createState() => _PerekamSuaraState();
}

class _PerekamSuaraState extends State<PerekamSuara> {
  final _rekam = AudioRecorder();
  String? _jalur;
  int detik = 0;
  Timer? _jam;
  bool _mengirim = false;
  bool _siap = false;

  @override
  void initState() {
    super.initState();
    _mulai();
  }

  @override
  void dispose() {
    _jam?.cancel();
    _rekam.dispose();
    super.dispose();
  }

  Future<void> _mulai() async {
    if (!(await Permission.microphone.request()).isGranted) {
      if (mounted) kabar(context, 'Izinkan mikrofon dulu supaya bisa kirim pesan suara.');
      widget.selesai(false);
      return;
    }
    final dir = await getTemporaryDirectory();
    _jalur = '${dir.path}/rekam_${DateTime.now().millisecondsSinceEpoch}.m4a';
    try {
      await _rekam.start(
        const RecordConfig(encoder: AudioEncoder.aacLc, bitRate: 64000, sampleRate: 44100, numChannels: 1),
        path: _jalur!,
      );
    } catch (_) {
      if (mounted) kabar(context, 'Perekam suara tidak bisa dimulai.');
      widget.selesai(false);
      return;
    }
    if (!mounted) return;
    setState(() => _siap = true);
    _jam = Timer.periodic(const Duration(seconds: 1), (_) {
      if (!mounted) return;
      setState(() => detik++);
      if (detik >= PerekamSuara.maksDetik) _kirim();
    });
  }

  Future<void> _batal() async {
    _jam?.cancel();
    try {
      await _rekam.cancel();
    } catch (_) {}
    widget.selesai(false);
  }

  Future<void> _kirim() async {
    if (_mengirim) return;
    _jam?.cancel();
    setState(() => _mengirim = true);
    try {
      final p = await _rekam.stop() ?? _jalur;
      if (p == null || detik < 1) {
        if (mounted) kabar(context, 'Tahan sedikit lebih lama ya, rekamannya terlalu pendek.');
        widget.selesai(false);
        return;
      }
      await Api.i.unggah('sesi/${widget.orderId}/suara', isian: {'durasi': '$detik'}, kolom: 'suara', berkas: File(p));
      try {
        await File(p).delete();
      } catch (_) {}
      widget.selesai(true);
    } catch (e) {
      if (mounted) kabar(context, e);
      widget.selesai(false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Row(children: [
      IconButton(tooltip: 'Batal', onPressed: _mengirim ? null : _batal, icon: const Icon(Icons.delete_outline_rounded, color: W.bahaya)),
      const SizedBox(width: 4),
      Container(width: 10, height: 10, decoration: BoxDecoration(color: _siap ? const Color(0xFFE5484D) : W.redup, shape: BoxShape.circle)),
      const SizedBox(width: 10),
      Text(menitDetik(detik), style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 16, fontFeatures: [FontFeature.tabularFigures()])),
      const SizedBox(width: 10),
      Expanded(
        child: Text(_mengirim ? 'Mengirim…' : 'Merekam… maks ${menitDetik(PerekamSuara.maksDetik)}',
            style: const TextStyle(color: W.teks2, fontSize: 13), overflow: TextOverflow.ellipsis),
      ),
      IconButton.filled(
        onPressed: (_mengirim || !_siap) ? null : _kirim,
        icon: _mengirim
            ? const SizedBox(width: 20, height: 20, child: CircularProgressIndicator(strokeWidth: 2.4, color: W.navy))
            : const Icon(Icons.send_rounded),
      ),
    ]);
  }
}

/// Isi gelembung pesan suara: tombol putar, garis kemajuan, dan durasi.
/// Berkasnya diunduh sekali lewat API (butuh token) lalu disimpan sementara.
class PemutarSuara extends StatefulWidget {
  const PemutarSuara({super.key, required this.orderId, required this.pesanId, required this.durasi, required this.saya, this.jalur, this.berkasLokal, this.lebar = 220});
  final int orderId;
  final int pesanId;
  final int durasi;
  final bool saya;

  /// Alamat API lain (misalnya contoh suara talent). Kosong = pesan suara sesi.
  final String? jalur;

  /// Putar berkas di HP langsung (pratinjau rekaman sebelum dikirim).
  final String? berkasLokal;
  final double lebar;

  /// Hanya satu pesan suara yang berbunyi dalam satu waktu.
  static AudioPlayer? _berbunyi;

  @override
  State<PemutarSuara> createState() => _PemutarSuaraState();
}

class _PemutarSuaraState extends State<PemutarSuara> {
  AudioPlayer? _p;
  bool _memuat = false;
  StreamSubscription<PlayerState>? _sub;
  StreamSubscription<Duration>? _posisi;
  Duration posisi = Duration.zero;
  bool main = false;

  @override
  void dispose() {
    _sub?.cancel();
    _posisi?.cancel();
    if (PemutarSuara._berbunyi == _p) PemutarSuara._berbunyi = null;
    _p?.dispose();
    super.dispose();
  }

  Future<void> _tekan() async {
    if (_memuat) return;
    final p = _p;
    if (p != null) {
      if (main) {
        await p.pause();
      } else {
        if (PemutarSuara._berbunyi != p) await PemutarSuara._berbunyi?.pause();
        PemutarSuara._berbunyi = p;
        if (p.processingState == ProcessingState.completed) await p.seek(Duration.zero);
        p.play();
      }
      return;
    }
    setState(() => _memuat = true);
    try {
      final File f;
      if (widget.berkasLokal != null) {
        f = File(widget.berkasLokal!);
      } else {
        final dir = await getTemporaryDirectory();
        final kunci = widget.jalur == null ? 'suara_${widget.orderId}_${widget.pesanId}' : 'cs_${widget.jalur!.replaceAll(RegExp(r'[^a-z0-9]'), '_')}_${widget.pesanId}';
        f = File('${dir.path}/$kunci.m4a');
        if (!await f.exists() || await f.length() == 0) {
          await f.writeAsBytes(await Api.i.berkas(widget.jalur ?? 'sesi/${widget.orderId}/suara/${widget.pesanId}'));
        }
      }
      final baru = AudioPlayer();
      await baru.setFilePath(f.path);
      _sub = baru.playerStateStream.listen((s) {
        if (!mounted) return;
        final selesai = s.processingState == ProcessingState.completed;
        setState(() => main = s.playing && !selesai);
        if (selesai) {
          baru.pause();
          baru.seek(Duration.zero);
        }
      });
      _posisi = baru.positionStream.listen((d) {
        if (mounted) setState(() => posisi = d);
      });
      _p = baru;
      await PemutarSuara._berbunyi?.pause();
      PemutarSuara._berbunyi = baru;
      baru.play();
    } catch (e) {
      if (mounted) kabar(context, 'Suara belum bisa diputar. Coba lagi.');
    } finally {
      if (mounted) setState(() => _memuat = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final warna = widget.saya ? W.latar : W.teks;
    final total = widget.durasi <= 0 ? 1 : widget.durasi;
    final maju = (posisi.inMilliseconds / 1000 / total).clamp(0.0, 1.0);
    return SizedBox(
      width: widget.lebar,
      child: Row(children: [
        InkWell(
          customBorder: const CircleBorder(),
          onTap: _tekan,
          child: Container(
            width: 38,
            height: 38,
            alignment: Alignment.center,
            decoration: BoxDecoration(color: warna.withValues(alpha: widget.saya ? .14 : .12), shape: BoxShape.circle),
            child: _memuat
                ? SizedBox(width: 18, height: 18, child: CircularProgressIndicator(strokeWidth: 2.2, color: warna))
                : Icon(main ? Icons.pause_rounded : Icons.play_arrow_rounded, color: warna, size: 26),
          ),
        ),
        const SizedBox(width: 10),
        Expanded(
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, mainAxisSize: MainAxisSize.min, children: [
            ClipRRect(
              borderRadius: BorderRadius.circular(4),
              child: LinearProgressIndicator(
                value: maju,
                minHeight: 4,
                backgroundColor: warna.withValues(alpha: .22),
                color: warna,
              ),
            ),
            const SizedBox(height: 5),
            Text(
              main || posisi > Duration.zero ? menitDetik(posisi.inSeconds) : menitDetik(widget.durasi),
              style: TextStyle(fontSize: 11.5, color: warna.withValues(alpha: .75), fontWeight: FontWeight.w600),
            ),
          ]),
        ),
      ]),
    );
  }
}
