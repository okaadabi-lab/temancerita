import 'dart:async';
import 'dart:io';

import 'package:agora_rtc_engine/agora_rtc_engine.dart';
import 'package:flutter/services.dart';
import 'package:flutter_foreground_task/flutter_foreground_task.dart';
import 'package:material_ui/material_ui.dart';
import 'package:permission_handler/permission_handler.dart';
import 'package:wakelock_plus/wakelock_plus.dart';

import '../api.dart';
import '../jendela.dart';
import '../komponen.dart';
import '../notif.dart';
import '../tema.dart';
import 'lapor.dart';

/// Layar telepon / video call di dalam aplikasi, memakai Agora.
///
/// Server yang memutuskan semuanya: siapa boleh menelepon, kapan sesi
/// berakhir, dan token Agora yang kedaluwarsa tepat di akhir sesi. Layar ini
/// menanyakan keadaan panggilan ke server setiap dua detik, jadi kalau
/// lawan bicara menutup telepon atau waktu sesi habis, panggilan di HP ini
/// ikut berakhir walaupun koneksi Agora-nya belum sempat memberi kabar.
class LayarPanggilan extends StatefulWidget {
  const LayarPanggilan({
    super.key,
    required this.orderId,
    required this.panggilanId,
    required this.jenis,
    required this.masuk,
    required this.lawan,
    this.agora,
  });

  final int orderId;
  final int panggilanId;
  final String jenis; // suara | video
  final bool masuk;
  final Map<String, dynamic> lawan;
  final Map<String, dynamic>? agora;

  /// Panggilan yang layarnya sedang terbuka, supaya tidak dibuka dua kali.
  static int? terbuka;

  /// Diisi saat tombol "Angkat" di layar dering ditekan: layar panggilan
  /// untuk id ini langsung menerima tanpa perlu menekan Angkat lagi.
  static final angkatSegera = ValueNotifier<int?>(null);

  static Future<void> buka(BuildContext c, {required int orderId, required int panggilanId, required String jenis, required bool masuk, required Map<String, dynamic> lawan, Map<String, dynamic>? agora}) async {
    if (terbuka == panggilanId) return;
    terbuka = panggilanId;
    try {
      await Navigator.of(c).push(MaterialPageRoute(
        fullscreenDialog: true,
        builder: (_) => LayarPanggilan(orderId: orderId, panggilanId: panggilanId, jenis: jenis, masuk: masuk, lawan: lawan, agora: agora),
      ));
    } finally {
      if (terbuka == panggilanId) terbuka = null;
    }
  }

  @override
  State<LayarPanggilan> createState() => _LayarPanggilanState();
}

enum _Tahap { berdering, menyambung, aktif, selesai }

class _LayarPanggilanState extends State<LayarPanggilan> {
  RtcEngine? _mesin;
  _Tahap tahap = _Tahap.berdering;
  String? ket;
  int? lawanUid;
  bool bisu = false;
  bool speaker = false;
  bool kameraMati = false;
  int? sisa;
  DateTime? tersambung;
  Timer? _tanya;
  Timer? _detik;
  Timer? _getar;
  bool _sibuk = false;
  bool _sambungUlang = false;

  bool get video => widget.jenis == 'video';

  @override
  void initState() {
    super.initState();
    speaker = video;
    Jendela.layarKunci(true);
    Jendela.kecil.addListener(_segarkan);
    if (widget.masuk) {
      Notif.i.hapusDering(widget.panggilanId);
      LayarPanggilan.angkatSegera.addListener(_cekAngkat);
      WidgetsBinding.instance.addPostFrameCallback((_) => _cekAngkat());
    }
    _tanya = Timer.periodic(const Duration(seconds: 2), (_) => _periksa());
    _detik = Timer.periodic(const Duration(seconds: 1), (_) => _tik());
    if (widget.masuk) {
      _getar = Timer.periodic(const Duration(milliseconds: 1400), (_) => HapticFeedback.heavyImpact());
      HapticFeedback.heavyImpact();
    } else if (widget.agora != null) {
      _gabung(widget.agora!);
    }
    _periksa();
  }

  @override
  void dispose() {
    _tanya?.cancel();
    _detik?.cancel();
    _getar?.cancel();
    LayarPanggilan.angkatSegera.removeListener(_cekAngkat);
    Jendela.kecil.removeListener(_segarkan);
    Jendela.otomatis(false);
    Jendela.layarKunci(false);
    _lepas();
    super.dispose();
  }

  void _segarkan() {
    if (mounted) setState(() {});
  }

  void _cekAngkat() {
    if (tahap == _Tahap.berdering && LayarPanggilan.angkatSegera.value == widget.panggilanId) {
      LayarPanggilan.angkatSegera.value = null;
      _terima();
    }
  }

  /// Kecilkan panggilan jadi jendela kecil di atas aplikasi lain.
  Future<void> _kecilkan() async {
    final ok = await Jendela.kecilkan(lebar: video ? 9 : 3, tinggi: video ? 16 : 4);
    if (!ok && mounted) kabar(context, 'HP ini belum mendukung jendela kecil. Tekan tombol Home, panggilan tetap berjalan.');
  }

  void _tik() {
    if (!mounted) return;
    setState(() {
      if (sisa != null && sisa! > 0) sisa = sisa! - 1;
    });
    if (sisa == 0 && tahap != _Tahap.selesai) _selesai('Waktu sesi habis');
  }

  Future<void> _periksa() async {
    if (tahap == _Tahap.selesai) return;
    try {
      final d = await Api.i.get('sesi/${widget.orderId}');
      if (!mounted) return;
      final p = d['panggilan'] as Map?;
      final s = (d['sesi'] as Map?) ?? {};
      if (s['terbuka'] != true) return _selesai('Sesi sudah ditutup');
      if (s['sisa_detik'] != null) sisa = (s['sisa_detik'] as num).toInt();
      if (p == null || (p['id'] as num).toInt() != widget.panggilanId) {
        return _selesai(tahap == _Tahap.berdering ? (widget.masuk ? 'Panggilan dibatalkan' : 'Tidak diangkat') : 'Panggilan berakhir');
      }
      setState(() {});
    } catch (_) {
      /* Sinyal lemah: tunggu pertanyaan berikutnya. */
    }
  }

  Future<bool> _izin() async {
    final minta = [Permission.microphone, if (video) Permission.camera];
    final hasil = await minta.request();
    final ok = hasil.values.every((s) => s.isGranted);
    if (!ok && mounted) {
      kabar(context, video ? 'Izinkan mikrofon dan kamera dulu supaya video call bisa jalan.' : 'Izinkan mikrofon dulu supaya telepon bisa jalan.');
    }
    return ok;
  }

  Future<void> _terima() async {
    if (_sibuk) return;
    _getar?.cancel();
    if (!await _izin()) return;
    setState(() {
      _sibuk = true;
      tahap = _Tahap.menyambung;
    });
    try {
      final d = await Api.i.post('sesi/${widget.orderId}/panggilan/${widget.panggilanId}/terima');
      await _gabung((d['agora'] as Map).cast<String, dynamic>());
    } catch (e) {
      if (mounted) kabar(context, e);
      _selesai('Gagal tersambung');
    } finally {
      _sibuk = false;
    }
  }

  Future<void> _tolak() async {
    _getar?.cancel();
    try {
      await Api.i.post('sesi/${widget.orderId}/panggilan/${widget.panggilanId}/tolak');
    } catch (_) {}
    _selesai('Ditolak', tutupSegera: true);
  }

  Future<void> _akhiri() async {
    try {
      await Api.i.post('sesi/${widget.orderId}/panggilan/${widget.panggilanId}/akhiri');
    } catch (_) {}
    _selesai('Panggilan berakhir', tutupSegera: true);
  }

  Future<void> _gabung(Map<String, dynamic> a) async {
    if (!widget.masuk && !await _izin()) {
      await _akhiri();
      return;
    }
    try {
      final m = createAgoraRtcEngine();
      _mesin = m;
      await m.initialize(RtcEngineContext(appId: '${a['app_id']}', channelProfile: ChannelProfileType.channelProfileCommunication));
      m.registerEventHandler(RtcEngineEventHandler(
        onUserJoined: (_, uid, __) {
          if (!mounted) return;
          setState(() {
            lawanUid = uid;
            tahap = _Tahap.aktif;
            tersambung ??= DateTime.now();
          });
          /* Video call: tombol Home atau pindah aplikasi otomatis mengecilkan
             panggilan jadi jendela kecil, bukan menyembunyikannya. */
          if (video) Jendela.otomatis(true);
        },
        onUserOffline: (_, uid, __) {
          if (mounted && uid == lawanUid) setState(() => lawanUid = null);
        },
        onTokenPrivilegeWillExpire: (_, __) async {
          try {
            final d = await Api.i.get('sesi/${widget.orderId}/token');
            await _mesin?.renewToken('${(d['agora'] as Map)['token']}');
          } catch (_) {}
        },
        onConnectionStateChanged: (_, state, reason) {
          if (reason == ConnectionChangedReasonType.connectionChangedTokenExpired ||
              reason == ConnectionChangedReasonType.connectionChangedInvalidToken) {
            _selesai('Waktu sesi habis');
            return;
          }
          /* Pindah Wi-Fi ke data seluler atau sinyal hilang sebentar: Agora
             menyambung ulang sendiri. Jam sesi tetap berjalan di server. */
          final ulang = state == ConnectionStateType.connectionStateReconnecting;
          if (mounted && ulang != _sambungUlang) setState(() => _sambungUlang = ulang);
        },
      ));
      if (video) {
        await m.enableVideo();
        await m.startPreview();
      }
      await m.setDefaultAudioRouteToSpeakerphone(speaker);
      await m.joinChannel(
        token: '${a['token']}',
        channelId: '${a['saluran']}',
        uid: (a['uid'] as num).toInt(),
        options: ChannelMediaOptions(
          clientRoleType: ClientRoleType.clientRoleBroadcaster,
          channelProfile: ChannelProfileType.channelProfileCommunication,
          publishMicrophoneTrack: true,
          publishCameraTrack: video,
          autoSubscribeAudio: true,
          autoSubscribeVideo: video,
        ),
      );
      await _jagaLatar(true);
      if (mounted && widget.masuk) setState(() => tahap = _Tahap.menyambung);
    } catch (e) {
      if (mounted) kabar(context, 'Telepon gagal dimulai. Coba lagi.');
      await _akhiri();
    }
  }

  /// Layanan latar depan menjaga mikrofon tetap hidup saat layar mati,
  /// penting untuk sleep call yang bisa berjam-jam.
  Future<void> _jagaLatar(bool nyala) async {
    try {
      if (nyala) {
        if (video) await WakelockPlus.enable();
        /* iPhone menjaga suara lewat UIBackgroundModes audio, tanpa layanan latar. */
        if (!Platform.isAndroid) return;
        FlutterForegroundTask.init(
          androidNotificationOptions: AndroidNotificationOptions(channelId: 'panggilan_berjalan', channelName: 'Panggilan berjalan'),
          iosNotificationOptions: const IOSNotificationOptions(),
          foregroundTaskOptions: ForegroundTaskOptions(eventAction: ForegroundTaskEventAction.nothing()),
        );
        await FlutterForegroundTask.startService(
          serviceId: 701,
          serviceTypes: [ForegroundServiceTypes.microphone, if (video) ForegroundServiceTypes.camera],
          notificationTitle: video ? 'Video call berjalan' : 'Telepon berjalan',
          notificationText: 'Dengan ${widget.lawan['nama']} · TemanCerita',
        );
      } else {
        await WakelockPlus.disable();
        if (Platform.isAndroid && await FlutterForegroundTask.isRunningService) await FlutterForegroundTask.stopService();
      }
    } catch (_) {}
  }

  Future<void> _lepas() async {
    final m = _mesin;
    _mesin = null;
    if (m != null) {
      try {
        await m.leaveChannel();
        await m.release();
      } catch (_) {}
    }
    await _jagaLatar(false);
  }

  void _selesai(String alasan, {bool tutupSegera = false}) {
    if (tahap == _Tahap.selesai) return;
    _getar?.cancel();
    _tanya?.cancel();
    Jendela.otomatis(false);
    if (widget.masuk) Notif.i.hapusDering(widget.panggilanId);
    _lepas();
    if (!mounted) return;
    setState(() {
      tahap = _Tahap.selesai;
      ket = alasan;
    });
    Future.delayed(Duration(milliseconds: tutupSegera ? 200 : 1600), () {
      if (mounted) Navigator.of(context).maybePop();
    });
  }

  /// Tampilan saat jadi jendela kecil: hanya video lawan (atau foto, nama,
  /// dan durasi untuk telepon suara). Tombol disembunyikan; ketuk jendela
  /// untuk kembali ke layar penuh.
  Widget _jendelaKecil(RtcEngine? m, bool tampilVideo) {
    return Scaffold(
      backgroundColor: const Color(0xFF070D22),
      body: tampilVideo && lawanUid != null
          ? AgoraVideoView(
              controller: VideoViewController.remote(
                rtcEngine: m!,
                canvas: VideoCanvas(uid: lawanUid),
                connection: RtcConnection(channelId: 'tco${widget.orderId}'),
              ),
            )
          : Center(
              child: Column(mainAxisSize: MainAxisSize.min, children: [
                Avatar(url: widget.lawan['foto'] as String?, nama: '${widget.lawan['nama']}', ukuran: 48),
                const SizedBox(height: 6),
                Text('${widget.lawan['nama']}', maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 13)),
                Text(_status, style: const TextStyle(color: W.teks2, fontSize: 12)),
              ]),
            ),
    );
  }

  String _jam(int detik) {
    final j = detik ~/ 3600, m = (detik % 3600) ~/ 60, s = detik % 60;
    final mm = m.toString().padLeft(2, '0'), ss = s.toString().padLeft(2, '0');
    return j > 0 ? '$j:$mm:$ss' : '$mm:$ss';
  }

  String get _status {
    switch (tahap) {
      case _Tahap.berdering:
        return widget.masuk ? (video ? 'Video call masuk…' : 'Telepon masuk…') : 'Memanggil…';
      case _Tahap.menyambung:
        return widget.masuk ? 'Menyambungkan…' : 'Berdering…';
      case _Tahap.aktif:
        final lama = tersambung == null ? 0 : DateTime.now().difference(tersambung!).inSeconds;
        if (_sambungUlang) return 'Menyambungkan ulang…';
        return lawanUid == null ? 'Menunggu sinyal…' : _jam(lama);
      case _Tahap.selesai:
        return ket ?? 'Selesai';
    }
  }

  @override
  Widget build(BuildContext context) {
    final m = _mesin;
    final tampilVideo = video && m != null && tahap == _Tahap.aktif;
    if (Jendela.kecil.value) return _jendelaKecil(m, tampilVideo);
    final bolehKecil = tahap == _Tahap.aktif || (tahap == _Tahap.menyambung && !widget.masuk) || (tahap == _Tahap.berdering && !widget.masuk);
    return PopScope(
      canPop: tahap == _Tahap.selesai,
      /* Tombol kembali saat panggilan berjalan: kecilkan, jangan tutup. */
      onPopInvokedWithResult: (sudah, _) {
        if (!sudah && bolehKecil) _kecilkan();
      },
      child: Scaffold(
        backgroundColor: const Color(0xFF070D22),
        body: Stack(children: [
          // Tombol lapor ada di lapisan paling atas (lihat akhir Stack).
          if (tampilVideo && lawanUid != null)
            Positioned.fill(
              child: AgoraVideoView(
                controller: VideoViewController.remote(
                  rtcEngine: m,
                  canvas: VideoCanvas(uid: lawanUid),
                  connection: RtcConnection(channelId: 'tco${widget.orderId}'),
                ),
              ),
            )
          else
            Positioned.fill(
              child: DecoratedBox(
                decoration: const BoxDecoration(
                  gradient: LinearGradient(begin: Alignment.topCenter, end: Alignment.bottomCenter, colors: [Color(0xFF1C2C5A), Color(0xFF070D22)]),
                ),
                child: SafeArea(
                  child: Column(children: [
                    const SizedBox(height: 70),
                    Avatar(url: widget.lawan['foto'] as String?, nama: '${widget.lawan['nama']}', ukuran: 112),
                    const SizedBox(height: 18),
                    Text('${widget.lawan['nama']}', style: const TextStyle(fontFamily: 'DMSerif', fontSize: 30)),
                    const SizedBox(height: 6),
                    Text(_status, style: const TextStyle(color: W.teks2, fontSize: 15.5, fontWeight: FontWeight.w600)),
                  ]),
                ),
              ),
            ),
          if (tampilVideo && !kameraMati)
            Positioned(
              right: 16,
              top: MediaQuery.of(context).padding.top + 16,
              width: 108,
              height: 156,
              child: ClipRRect(
                borderRadius: BorderRadius.circular(16),
                child: AgoraVideoView(controller: VideoViewController(rtcEngine: m, canvas: const VideoCanvas(uid: 0))),
              ),
            ),
          if (tampilVideo)
            Positioned(
              left: 16,
              top: MediaQuery.of(context).padding.top + 16,
              child: Container(
                padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 7),
                decoration: BoxDecoration(color: Colors.black.withValues(alpha: .45), borderRadius: BorderRadius.circular(999)),
                child: Text('${widget.lawan['nama']} · $_status', style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 13)),
              ),
            ),
          if (bolehKecil)
            Positioned(
              left: 8,
              top: MediaQuery.of(context).padding.top + (tampilVideo ? 56 : 8),
              child: IconButton(
                tooltip: 'Kecilkan',
                onPressed: _kecilkan,
                style: IconButton.styleFrom(backgroundColor: Colors.black.withValues(alpha: .35)),
                icon: const Icon(Icons.picture_in_picture_alt_rounded, color: Colors.white),
              ),
            ),
          Positioned(
            left: 0,
            right: 0,
            bottom: 0,
            child: SafeArea(
              top: false,
              child: Padding(
                padding: const EdgeInsets.fromLTRB(24, 0, 24, 28),
                child: Column(mainAxisSize: MainAxisSize.min, children: [
                  if (sisa != null && tahap != _Tahap.selesai)
                    Padding(
                      padding: const EdgeInsets.only(bottom: 22),
                      child: Container(
                        padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 7),
                        decoration: BoxDecoration(color: (sisa! <= 300 ? W.emas : W.permukaan2).withValues(alpha: .9), borderRadius: BorderRadius.circular(999)),
                        child: Text(sisa! <= 300 ? 'Segera berakhir · ${_jam(sisa!)}' : 'Sisa sesi ${_jam(sisa!)}',
                            style: TextStyle(fontWeight: FontWeight.w800, fontSize: 13, color: sisa! <= 300 ? W.latar : W.teks)),
                      ),
                    ),
                  if (tahap == _Tahap.berdering && widget.masuk)
                    Row(mainAxisAlignment: MainAxisAlignment.spaceEvenly, children: [
                      _Tombol(ikon: Icons.call_end_rounded, label: 'Tolak', warna: const Color(0xFFE5484D), onTap: _tolak),
                      _Tombol(ikon: video ? Icons.videocam_rounded : Icons.call_rounded, label: 'Angkat', warna: const Color(0xFF2FB872), onTap: _terima),
                    ])
                  else if (tahap != _Tahap.selesai)
                    Row(mainAxisAlignment: MainAxisAlignment.spaceEvenly, children: [
                      _Tombol(
                        ikon: bisu ? Icons.mic_off_rounded : Icons.mic_rounded,
                        label: bisu ? 'Bisu' : 'Mikrofon',
                        aktif: bisu,
                        kecil: video,
                        onTap: () async {
                          setState(() => bisu = !bisu);
                          await _mesin?.muteLocalAudioStream(bisu);
                        },
                      ),
                      if (video) ...[
                        _Tombol(
                          ikon: kameraMati ? Icons.videocam_off_rounded : Icons.videocam_rounded,
                          label: kameraMati ? 'Kamera mati' : 'Kamera',
                          aktif: kameraMati,
                          kecil: true,
                          onTap: () async {
                            setState(() => kameraMati = !kameraMati);
                            await _mesin?.muteLocalVideoStream(kameraMati);
                            await (kameraMati ? _mesin?.stopPreview() : _mesin?.startPreview());
                          },
                        ),
                        _Tombol(
                          ikon: Icons.cameraswitch_rounded,
                          label: 'Putar',
                          kecil: true,
                          onTap: () => _mesin?.switchCamera(),
                        ),
                      ] else
                        _Tombol(
                          ikon: speaker ? Icons.volume_up_rounded : Icons.phone_in_talk_rounded,
                          label: speaker ? 'Speaker' : 'Telinga',
                          aktif: speaker,
                          onTap: () async {
                            setState(() => speaker = !speaker);
                            await _mesin?.setEnableSpeakerphone(speaker);
                          },
                        ),
                      _Tombol(ikon: Icons.call_end_rounded, label: 'Akhiri', warna: const Color(0xFFE5484D), kecil: video, onTap: _akhiri),
                    ]),
                ]),
              ),
            ),
          ),
          if (tahap != _Tahap.selesai && !(tahap == _Tahap.berdering && widget.masuk))
            Positioned(
              left: 8,
              bottom: MediaQuery.of(context).padding.bottom + 150,
              child: TextButton.icon(
                onPressed: () => bukaLapor(context, nama: '${widget.lawan['nama']}', sumber: 'panggilan', orderId: widget.orderId),
                icon: const Icon(Icons.flag_outlined, size: 18, color: W.teks2),
                label: const Text('Laporkan', style: TextStyle(color: W.teks2)),
              ),
            ),
        ]),
      ),
    );
  }
}

class _Tombol extends StatelessWidget {
  const _Tombol({required this.ikon, required this.label, required this.onTap, this.warna, this.aktif = false, this.kecil = false});
  final bool kecil;
  final IconData ikon;
  final String label;
  final VoidCallback onTap;
  final Color? warna;
  final bool aktif;
  @override
  Widget build(BuildContext context) {
    return Column(mainAxisSize: MainAxisSize.min, children: [
      Material(
        color: warna ?? (aktif ? Colors.white : Colors.white.withValues(alpha: .14)),
        shape: const CircleBorder(),
        child: InkWell(
          customBorder: const CircleBorder(),
          onTap: onTap,
          child: SizedBox(width: kecil ? 58 : 66, height: kecil ? 58 : 66, child: Icon(ikon, size: kecil ? 26 : 30, color: (warna == null && aktif) ? W.latar : Colors.white)),
        ),
      ),
      const SizedBox(height: 8),
      Text(label, style: const TextStyle(fontSize: 12.5, color: W.teks2, fontWeight: FontWeight.w600)),
    ]);
  }
}
