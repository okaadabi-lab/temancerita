import 'dart:async';
import 'dart:io';
import 'dart:typed_data';

import 'package:image_picker/image_picker.dart';
import 'package:intl/intl.dart';
import 'package:material_ui/material_ui.dart';
import 'package:permission_handler/permission_handler.dart';
import 'package:provider/provider.dart';

import '../api.dart';
import '../komponen.dart';
import '../notif.dart';
import '../sesi.dart';
import '../tema.dart';
import 'lapor.dart';
import 'rating.dart';
import 'panggilan.dart';
import 'suara.dart';
import 'tambahan.dart';
import 'talent.dart';

/// Ruang chat satu sesi. Pesan baru ditanyakan ke server setiap 2,5 detik
/// selama layar ini terbuka dan aplikasi sedang di depan.
class RuangChat extends StatefulWidget {
  const RuangChat({super.key, required this.orderId, this.lawan});
  final int orderId;
  final Map<String, dynamic>? lawan;

  static Future<void> buka(BuildContext c, int orderId, {Map<String, dynamic>? lawan}) async {
    final sesi = c.read<Sesi>();
    await Navigator.of(c).push(
      MaterialPageRoute(
        builder: (_) => RuangChat(orderId: orderId, lawan: lawan),
      ),
    );
    /* Pesan di ruang ini sudah terbaca: angka di tab Chat ikut turun. */
    sesi.segarkanHitung();
  }

  @override
  State<RuangChat> createState() => _RuangChatState();
}

class _RuangChatState extends State<RuangChat> with WidgetsBindingObserver {
  final _ketik = TextEditingController();
  final _gulir = ScrollController();
  final pesan = <Map<String, dynamic>>[];
  Map<String, dynamic>? d;
  Object? galat;
  int _sejak = 0;
  int? sisa;
  Timer? _tanya;
  Timer? _detik;
  bool _mengirim = false;
  bool _kirimGambar = false;
  bool _jalan = false;
  bool _depan = true;
  bool _merekam = false;
  bool _putus = false;
  DateTime _ketikTerakhir = DateTime(2000);

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    Notif.i.chatTerbuka = widget.orderId;
    _ketik.addListener(() {
      if (mounted) setState(() {});
      /* Kabari lawan bahwa kita sedang mengetik, paling sering 3 detik sekali. */
      if (_ketik.text.trim().isNotEmpty && DateTime.now().difference(_ketikTerakhir).inSeconds >= 3 && (d?['sesi']?['terbuka'] == true)) {
        _ketikTerakhir = DateTime.now();
        Api.i.post('sesi/${widget.orderId}/mengetik').catchError((_) => <String, dynamic>{});
      }
    });
    _muat();
    _tanya = Timer.periodic(const Duration(milliseconds: 2500), (_) => _muat());
    _detik = Timer.periodic(const Duration(seconds: 1), (_) {
      if (sisa != null && sisa! > 0 && mounted) setState(() => sisa = sisa! - 1);
    });
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    if (Notif.i.chatTerbuka == widget.orderId) Notif.i.chatTerbuka = null;
    _tanya?.cancel();
    _detik?.cancel();
    _ketik.dispose();
    _gulir.dispose();
    super.dispose();
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState s) {
    _depan = s == AppLifecycleState.resumed;
    if (_depan) {
      Notif.i.chatTerbuka = widget.orderId;
      _muat();
    } else if (Notif.i.chatTerbuka == widget.orderId) {
      Notif.i.chatTerbuka = null;
    }
  }

  Future<void> _muat() async {
    if (_jalan || !_depan) return;
    _jalan = true;
    try {
      final j = await Api.i.get('sesi/${widget.orderId}', {'sejak': '$_sejak'});
      if (!mounted) return;
      final baru = (j['pesan'] as List).cast<Map<String, dynamic>>();
      final s = (j['sesi'] as Map).cast<String, dynamic>();
      setState(() {
        d = j;
        galat = null;
        if (baru.isNotEmpty) {
          pesan.addAll(baru.where((p) => !pesan.any((x) => x['id'] == p['id'])));
          _sejak = (baru.last['id'] as num).toInt();
        }
        sisa = s['sisa_detik'] == null ? null : (s['sisa_detik'] as num).toInt();
      });
      final p = j['panggilan'] as Map?;
      if (p != null && p['status'] == 'berdering' && p['dari_saya'] != true && mounted) {
        LayarPanggilan.buka(
          context,
          orderId: widget.orderId,
          panggilanId: (p['id'] as num).toInt(),
          jenis: '${p['jenis']}',
          masuk: true,
          lawan: (j['lawan'] as Map).cast<String, dynamic>(),
        );
      }
      if (_putus && mounted) setState(() => _putus = false);
    } catch (e) {
      if (mounted && d == null) setState(() => galat = e);
      if (mounted && d != null && !_putus) setState(() => _putus = true);
    } finally {
      _jalan = false;
    }
  }

  Future<void> _kirim() async {
    final teks = _ketik.text.trim();
    if (teks.isEmpty || _mengirim) return;
    setState(() => _mengirim = true);
    try {
      await Api.i.post('sesi/${widget.orderId}/pesan', {'teks': teks});
      _ketik.clear();
      await _muat();
    } catch (e) {
      if (mounted) kabar(context, e);
    } finally {
      if (mounted) setState(() => _mengirim = false);
    }
  }

  /// Pilih foto dari kamera atau galeri lalu kirim. Server mengecilkan dan
  /// membuang metadata (lokasi, merek HP) sebelum disimpan.
  Future<void> _pilihGambar() async {
    if (_kirimGambar) return;
    final sumber = await showModalBottomSheet<ImageSource>(
      context: context,
      showDragHandle: true,
      builder: (c) => SafeArea(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            ListTile(leading: const Icon(Icons.photo_camera_rounded), title: const Text('Ambil foto'), onTap: () => Navigator.pop(c, ImageSource.camera)),
            ListTile(leading: const Icon(Icons.photo_library_rounded), title: const Text('Pilih dari galeri'), onTap: () => Navigator.pop(c, ImageSource.gallery)),
            const Padding(
              padding: EdgeInsets.fromLTRB(20, 4, 20, 14),
              child: Text(
                'Jangan kirim foto berisi nomor HP, akun media sosial, atau data pribadi. Admin bisa memeriksa gambar kalau ada laporan.',
                style: TextStyle(color: W.teks2, fontSize: 12.5, height: 1.4),
              ),
            ),
          ],
        ),
      ),
    );
    if (sumber == null || !mounted) return;
    final XFile? x;
    try {
      x = await pilihGambar(sumber: sumber, maxWidth: 1600, maxHeight: 1600);
    } catch (e) {
      if (mounted) kabar(context, 'Kamera atau galeri belum diizinkan. Buka pengaturan HP untuk mengizinkan.');
      return;
    }
    if (x == null || !mounted) return;
    setState(() => _kirimGambar = true);
    try {
      await Api.i.unggah('sesi/${widget.orderId}/gambar', kolom: 'gambar', berkas: File(x.path));
      await _muat();
    } catch (e) {
      if (mounted) kabar(context, e);
    } finally {
      if (mounted) setState(() => _kirimGambar = false);
    }
  }

  Widget _tombolGambar(Map bisa) {
    if (bisa['gambar'] != true) return const SizedBox.shrink();
    return Padding(
      padding: const EdgeInsets.only(right: 4),
      child: IconButton(
        tooltip: 'Kirim gambar',
        onPressed: _kirimGambar ? null : _pilihGambar,
        icon: _kirimGambar
            ? const SizedBox(width: 20, height: 20, child: CircularProgressIndicator(strokeWidth: 2.4))
            : const Icon(Icons.image_outlined),
      ),
    );
  }

  Future<void> _telepon(String jenis) async {
    final izin = await [Permission.microphone, if (jenis == 'video') Permission.camera].request();
    if (!izin.values.every((s) => s.isGranted)) {
      if (mounted) kabar(context, 'Izinkan mikrofon${jenis == 'video' ? ' dan kamera' : ''} dulu di pengaturan HP.');
      return;
    }
    try {
      final j = await Api.i.post('sesi/${widget.orderId}/panggil', {'jenis': jenis});
      final p = j['panggilan'] as Map;
      if (!mounted) return;
      await LayarPanggilan.buka(
        context,
        orderId: widget.orderId,
        panggilanId: (p['id'] as num).toInt(),
        jenis: '${p['jenis']}',
        masuk: p['dari_saya'] != true,
        lawan: (d?['lawan'] as Map? ?? widget.lawan ?? {'nama': 'Teman'}).cast<String, dynamic>(),
        agora: p['dari_saya'] == true ? (j['agora'] as Map?)?.cast<String, dynamic>() : null,
      );
      _muat();
    } catch (e) {
      if (mounted) kabar(context, e);
    }
  }

  String _jam(int detik) {
    if (detik >= 86400) return '${detik ~/ 86400} hari ${(detik % 86400) ~/ 3600} jam';
    final j = detik ~/ 3600, m = (detik % 3600) ~/ 60, s = detik % 60;
    return j > 0 ? '$j:${m.toString().padLeft(2, '0')}:${s.toString().padLeft(2, '0')}' : '${m.toString().padLeft(2, '0')}:${s.toString().padLeft(2, '0')}';
  }

  Future<void> _menu(String aksi, Map lawan) async {
    final nama = '${lawan['nama'] ?? 'akun ini'}';
    if (aksi == 'lapor') {
      await bukaLapor(context, nama: nama, sumber: 'chat', orderId: widget.orderId);
      _muat();
    } else if (aksi == 'blokir') {
      if (await konfirmasiBlokir(context, nama: nama, orderId: widget.orderId)) _muat();
    } else if (aksi == 'perpanjang' || aksi == 'tip') {
      if (await bukaTambahan(context, widget.orderId, fokus: aksi, namaTalent: nama)) _muat();
    } else if (aksi == 'tidak_cocok') {
      final yakin = await showDialog<bool>(
        context: context,
        builder: (c) => AlertDialog(
          title: const Text('Belum cocok?'),
          content: const Text(
            'Sesi langsung selesai dan seluruh pembayaran kembali ke Dompet Saldo. Fasilitas ini bisa dipakai 1 kali per 24 jam. Talent tidak kena sanksi.',
            style: TextStyle(color: W.teks2, height: 1.5),
          ),
          actions: [
            TextButton(onPressed: () => Navigator.pop(c, false), child: const Text('Lanjut ngobrol')),
            FilledButton(onPressed: () => Navigator.pop(c, true), child: const Text('Akhiri & refund')),
          ],
        ),
      );
      if (yakin != true) return;
      try {
        final h = await Api.i.post('sesi/${widget.orderId}/tidak-cocok');
        if (mounted) kabar(context, '${h['pesan'] ?? 'Uang sudah kembali ke Dompet Saldo.'}');
        _muat();
      } catch (e) {
        if (mounted) kabar(context, e);
        _muat();
      }
    } else if (aksi == 'akhiri') {
      final talent = d?['peran'] == 'talent';
      final yakin = await showDialog<bool>(
        context: context,
        builder: (c) => AlertDialog(
          title: const Text('Akhiri sesi sekarang?'),
          content: Text(
            talent
                ? 'Sisa waktu customer akan hangus dan sesi ditandai selesai. Akhiri hanya kalau customer setuju; admin bisa meninjau sesi yang diakhiri talent.'
                : 'Sisa waktu sesi akan hangus dan tidak dikembalikan. Chat tetap bisa dibaca.',
            style: const TextStyle(color: W.teks2, height: 1.5),
          ),
          actions: [
            TextButton(onPressed: () => Navigator.pop(c, false), child: const Text('Lanjutkan sesi')),
            FilledButton(onPressed: () => Navigator.pop(c, true), child: const Text('Akhiri')),
          ],
        ),
      );
      if (yakin != true) return;
      try {
        await Api.i.post('sesi/${widget.orderId}/akhiri');
        _muat();
      } catch (e) {
        if (mounted) kabar(context, e);
      }
    }
  }

  /// Bilah bawah mengikuti layanan: Chat hanya teks, Voice Note hanya pesan
  /// suara, layanan telepon hanya tombol panggilan. Server lama yang belum
  /// mengirim 'teks'/'vn' dianggap boleh keduanya.
  Widget _bilahBawah(Map bisa, Widget barisKetik) {
    final teks = bisa['teks'] ?? true;
    final vn = bisa['vn'] ?? true;
    if (teks == true) {
      if (vn == true) return barisKetik;
      return Row(
        crossAxisAlignment: CrossAxisAlignment.end,
        children: [
          _tombolGambar(bisa),
          Expanded(
            child: TextField(
              controller: _ketik,
              minLines: 1,
              maxLines: 5,
              maxLength: 1000,
              textCapitalization: TextCapitalization.sentences,
              decoration: const InputDecoration(hintText: 'Tulis pesan…', counterText: '', isDense: true),
            ),
          ),
          const SizedBox(width: 6),
          IconButton.filled(
            onPressed: _mengirim || _ketik.text.trim().isEmpty ? null : _kirim,
            icon: _mengirim
                ? const SizedBox(width: 20, height: 20, child: CircularProgressIndicator(strokeWidth: 2.4, color: W.navy))
                : const Icon(Icons.send_rounded),
          ),
        ],
      );
    }
    if (vn == true) {
      return SizedBox(
        width: double.infinity,
        child: FilledButton.icon(
          onPressed: () => setState(() => _merekam = true),
          icon: const Icon(Icons.mic_rounded),
          label: const Text('Rekam pesan suara'),
        ),
      );
    }
    final tombol = <Widget>[
      if (bisa['suara'] == true)
        Expanded(
          child: FilledButton.icon(onPressed: () => _telepon('suara'), icon: const Icon(Icons.call_rounded), label: const Text('Telepon')),
        ),
      if (bisa['video'] == true)
        Expanded(
          child: FilledButton.icon(onPressed: () => _telepon('video'), icon: const Icon(Icons.videocam_rounded), label: const Text('Video call')),
        ),
    ];
    if (tombol.isEmpty) {
      return Padding(
        padding: const EdgeInsets.symmetric(vertical: 6),
        child: Text(
          bisa['telepon_belum_aktif'] == true
              ? 'Fitur telepon belum diaktifkan admin. Coba lagi sebentar lagi.'
              : 'Sesi ini lewat panggilan. Tunggu panggilan dari lawan bicaramu.',
          textAlign: TextAlign.center,
          style: const TextStyle(color: W.teks2),
        ),
      );
    }
    return Row(children: [for (final w in tombol) ...[if (w != tombol.first) const SizedBox(width: 10), w]]);
  }

  @override
  Widget build(BuildContext context) {
    final lawan = (d?['lawan'] as Map?) ?? widget.lawan ?? {};
    final bisa = (d?['bisa'] as Map?) ?? {};
    final s = (d?['sesi'] as Map?) ?? {};
    final terbuka = s['terbuka'] == true;
    final talent = d?['peran'] == 'talent';
    final tb = (d?['tambahan'] as Map?) ?? {};
    final bisaPerpanjang = !talent && (tb['perpanjang'] as Map?)?['boleh'] == true;
    final bisaTip = !talent && (tb['tip'] as Map?)?['boleh'] == true;
    return Scaffold(
      appBar: AppBar(
        titleSpacing: 0,
        /* Customer mengetuk foto/nama talent: profilnya terbuka (18 Des 2026). */
        title: GestureDetector(
          behavior: HitTestBehavior.opaque,
          onTap: (lawan['talent_id'] as num?) == null || talent
              ? null
              : () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => DetailTalent(id: (lawan['talent_id'] as num).toInt()))),
          child: Row(
          children: [
            Avatar(url: lawan['foto'] as String?, nama: '${lawan['nama'] ?? '…'}', ukuran: 38),
            const SizedBox(width: 10),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    '${lawan['nama'] ?? 'Memuat…'}',
                    style: const TextStyle(fontFamily: 'DMSans', fontSize: 16.5, fontWeight: FontWeight.w800),
                    overflow: TextOverflow.ellipsis,
                  ),
                  Text(
                    d == null
                        ? ''
                        : d!['lawan_mengetik'] == true
                        ? 'sedang mengetik…'
                        : !terbuka
                        ? (s['booking'] != null && d!['order']['status'] == 'pending' ? 'Booking ${s['booking']['ringkas']}'.split(' (').first : 'Sesi selesai')
                        : s['belum_mulai'] == true
                        ? '${d!['order']['layanan_label']} · menunggu ${talent ? 'kamu mulai' : 'talent'}'
                        : sisa != null && sisa! <= 300
                        ? 'Segera berakhir · ${_jam(sisa!)}'
                        : '${d!['order']['layanan_label']} · sisa ${_jam(sisa ?? 0)}',
                    style: TextStyle(
                      fontFamily: 'DMSans',
                      fontSize: 12.5,
                      color: (sisa != null && sisa! <= 300 && terbuka) ? W.emas : W.teks2,
                      fontWeight: FontWeight.w600,
                    ),
                  ),
                ],
              ),
            ),
          ],
        ),
        ),
        actions: [
          if (bisa['suara'] == true) IconButton(tooltip: 'Telepon', onPressed: () => _telepon('suara'), icon: const Icon(Icons.call_rounded)),
          if (bisa['video'] == true) IconButton(tooltip: 'Video call', onPressed: () => _telepon('video'), icon: const Icon(Icons.videocam_rounded)),
          if (bisaPerpanjang)
            IconButton(tooltip: 'Perpanjang sesi', onPressed: () => _menu('perpanjang', lawan), icon: const Icon(Icons.more_time_rounded)),
          if (d != null)
            PopupMenuButton<String>(
              tooltip: 'Lainnya',
              onSelected: (v) => _menu(v, lawan),
              itemBuilder: (_) => [
                if (bisaPerpanjang) const PopupMenuItem(value: 'perpanjang', child: ListTile(leading: Icon(Icons.more_time_rounded), title: Text('Perpanjang sesi'), contentPadding: EdgeInsets.zero)),
                if (bisaTip) const PopupMenuItem(value: 'tip', child: ListTile(leading: Icon(Icons.volunteer_activism_rounded, color: W.pink), title: Text('Beri tip'), contentPadding: EdgeInsets.zero)),
                if (terbuka) const PopupMenuItem(value: 'akhiri', child: ListTile(leading: Icon(Icons.stop_circle_outlined), title: Text('Akhiri sesi'), contentPadding: EdgeInsets.zero)),
                const PopupMenuItem(value: 'lapor', child: ListTile(leading: Icon(Icons.flag_outlined), title: Text('Laporkan'), contentPadding: EdgeInsets.zero)),
                if (d!['terblokir'] != true)
                  const PopupMenuItem(value: 'blokir', child: ListTile(leading: Icon(Icons.block_rounded, color: W.bahaya), title: Text('Blokir'), contentPadding: EdgeInsets.zero)),
              ],
            ),
        ],
      ),
      body: d == null
          ? (galat != null ? Kosong(judulnya: 'Chat belum bisa dibuka', isi: '$galat', pose: 'kaget', aksi: _muat) : const Memuat())
          : Column(
              children: [
                if (_putus)
                  const _Pita(warna: W.permukaan2, ikon: Icons.wifi_off_rounded, teks: 'Koneksi terputus. Menyambungkan ulang… Pesan dan waktu sesi tetap aman.', terang: true),
                if (d!['panggilan'] != null && (d!['panggilan'] as Map)['status'] == 'aktif')
                  _Pita(warna: const Color(0xFF2FB872), ikon: Icons.call_rounded, teks: 'Panggilan sedang berjalan'),
                if (d!['lambat'] != null && terbuka)
                  _Pita(
                    warna: talent ? W.bahaya : W.emas,
                    ikon: Icons.timer_outlined,
                    teks: talent
                        ? 'Customer menunggu ${d!['lambat']['menit']} menit. Balas sekarang ya.'
                        : ((d!['lambat']['level'] as num) >= 2
                              ? 'Talent belum membalas ${d!['lambat']['menit']} menit. Admin sudah dikabari dan akan membantu.'
                              : 'Talent belum membalas. Kami sudah mengingatkannya.'),
                  ),
                /* Refund "tidak cocok" di 5 menit pertama (15 Des 2026). */
                if (!talent && terbuka && d!['tidak_cocok'] is Map && (d!['tidak_cocok'] as Map)['boleh'] == true)
                  Material(
                    color: W.permukaan2,
                    child: InkWell(
                      onTap: () => _menu('tidak_cocok', lawan),
                      child: Padding(
                        padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 10),
                        child: Row(children: [
                          const Icon(Icons.sentiment_dissatisfied_outlined, size: 18, color: W.teks2),
                          const SizedBox(width: 8),
                          Expanded(
                            child: Text(
                              'Belum cocok? Akhiri dalam ${(((((d!['tidak_cocok'] as Map)['sisa_detik'] as num?) ?? 0).toInt() + 59) ~/ 60)} menit, uang kembali ke saldo.',
                              style: const TextStyle(color: W.teks, fontWeight: FontWeight.w700, fontSize: 13),
                            ),
                          ),
                          const Icon(Icons.chevron_right_rounded, color: W.teks2),
                        ]),
                      ),
                    ),
                  ),
                if (bisaPerpanjang && sisa != null && sisa! <= 300)
                  Material(
                    color: W.emas,
                    child: InkWell(
                      onTap: () => _menu('perpanjang', lawan),
                      child: const Padding(
                        padding: EdgeInsets.symmetric(horizontal: 16, vertical: 10),
                        child: Row(children: [
                          Icon(Icons.more_time_rounded, size: 18, color: W.latar),
                          SizedBox(width: 8),
                          Expanded(child: Text('Waktu hampir habis. Masih mau ngobrol? Perpanjang sekarang.', style: TextStyle(color: W.latar, fontWeight: FontWeight.w800, fontSize: 13))),
                          Icon(Icons.chevron_right_rounded, color: W.latar),
                        ]),
                      ),
                    ),
                  ),
                if (!talent && !terbuka && bisaTip && d!['order']['status'] == 'completed' && ((tb['tip_total'] ?? 0) as num) == 0)
                  Material(
                    color: W.permukaan2,
                    child: InkWell(
                      onTap: () => _menu('tip', lawan),
                      child: const Padding(
                        padding: EdgeInsets.symmetric(horizontal: 16, vertical: 10),
                        child: Row(children: [
                          Icon(Icons.volunteer_activism_rounded, size: 18, color: W.pink),
                          SizedBox(width: 8),
                          Expanded(child: Text('Sesinya berkesan? Beri tip sebagai tanda terima kasih.', style: TextStyle(color: W.teks2, fontWeight: FontWeight.w700, fontSize: 13))),
                          Icon(Icons.chevron_right_rounded, color: W.teks2),
                        ]),
                      ),
                    ),
                  ),
                if (terbuka && s['belum_mulai'] == true)
                  _Pita(
                    warna: W.permukaan2,
                    ikon: Icons.hourglass_top_rounded,
                    teks: talent
                        ? 'Jam sesi mulai berjalan saat kamu membalas atau mengangkat telepon.'
                        : 'Jam sesi baru berjalan setelah talent membalas. Menitmu aman.',
                    terang: true,
                  ),
                Expanded(
                  child: ListView.builder(
                    controller: _gulir,
                    reverse: true,
                    padding: const EdgeInsets.fromLTRB(14, 12, 14, 12),
                    itemCount: pesan.length,
                    itemBuilder: (_, n) {
                      final p = pesan[pesan.length - 1 - n];
                      final sebelum = n + 1 < pesan.length ? pesan[pesan.length - 2 - n] : null;
                      final dibaca = p['dari'] == 'saya' && (p['id'] as num) <= ((d!['dibaca_lawan_sampai'] ?? 0) as num);
                      return _Gelembung(orderId: widget.orderId, p: p, rapat: sebelum != null && sebelum['dari'] == p['dari'], dibaca: dibaca);
                    },
                  ),
                ),
                if (terbuka)
                  SafeArea(
                    top: false,
                    child: Container(
                      padding: const EdgeInsets.fromLTRB(12, 8, 8, 10),
                      decoration: const BoxDecoration(
                        color: W.permukaan,
                        border: Border(top: BorderSide(color: W.garis)),
                      ),
                      child: _merekam
                          ? PerekamSuara(
                              orderId: widget.orderId,
                              selesai: (terkirim) {
                                if (!mounted) return;
                                setState(() => _merekam = false);
                                if (terkirim) _muat();
                              },
                            )
                          : _bilahBawah(bisa,
                              Row(
                              crossAxisAlignment: CrossAxisAlignment.end,
                              children: [
                                _tombolGambar(bisa),
                                Expanded(
                                  child: TextField(
                                    controller: _ketik,
                                    minLines: 1,
                                    maxLines: 5,
                                    maxLength: 1000,
                                    textCapitalization: TextCapitalization.sentences,
                                    decoration: const InputDecoration(hintText: 'Tulis pesan…', counterText: '', isDense: true),
                                  ),
                                ),
                                const SizedBox(width: 6),
                                _ketik.text.trim().isEmpty && !_mengirim
                                    ? IconButton.filled(
                                        tooltip: 'Pesan suara',
                                        onPressed: () => setState(() => _merekam = true),
                                        icon: const Icon(Icons.mic_rounded),
                                      )
                                    : IconButton.filled(
                                        onPressed: _mengirim ? null : _kirim,
                                        icon: _mengirim
                                            ? const SizedBox(width: 20, height: 20, child: CircularProgressIndicator(strokeWidth: 2.4, color: W.navy))
                                            : const Icon(Icons.send_rounded),
                                      ),
                              ],
                            )),
                    ),
                  )
                else
                  SafeArea(
                    top: false,
                    child: Container(
                      width: double.infinity,
                      padding: const EdgeInsets.fromLTRB(18, 14, 18, 16),
                      decoration: const BoxDecoration(
                        color: W.permukaan,
                        border: Border(top: BorderSide(color: W.garis)),
                      ),
                      child: Column(
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          Text(
                            d!['order']['status'] == 'completed'
                                ? 'Sesi sudah selesai. Chat ini hanya bisa dibaca.'
                                : (s['pesan_tertutup'] as String?) ?? 'Chat ini sudah ditutup.',
                            textAlign: TextAlign.center,
                            style: const TextStyle(color: W.teks2),
                          ),
                          if (!talent && d!['order']['status'] == 'completed') ...[
                            const SizedBox(height: 10),
                            FilledButton.icon(
                              onPressed: () async {
                                final nama = '${(d!['lawan'] as Map?)?['nama'] ?? d!['order']['talent_nama'] ?? 'talent'}';
                                if (await bukaRating(context, orderId: widget.orderId, nama: nama)) _muat();
                              },
                              icon: const Icon(Icons.star_rounded),
                              label: const Text('Beri rating'),
                            ),
                          ],
                        ],
                      ),
                    ),
                  ),
              ],
            ),
    );
  }
}

class _Pita extends StatelessWidget {
  const _Pita({required this.warna, required this.ikon, required this.teks, this.terang = false});
  final Color warna;
  final IconData ikon;
  final String teks;
  final bool terang;
  @override
  Widget build(BuildContext context) {
    final fg = terang ? W.teks2 : W.latar;
    return Container(
      width: double.infinity,
      color: warna,
      padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 9),
      child: Row(
        children: [
          Icon(ikon, size: 18, color: fg),
          const SizedBox(width: 8),
          Expanded(
            child: Text(
              teks,
              style: TextStyle(color: fg, fontWeight: FontWeight.w700, fontSize: 13),
            ),
          ),
        ],
      ),
    );
  }
}

class _Gelembung extends StatelessWidget {
  const _Gelembung({required this.orderId, required this.p, required this.rapat, required this.dibaca});
  final int orderId;
  final Map<String, dynamic> p;
  final bool rapat;
  final bool dibaca;
  @override
  Widget build(BuildContext context) {
    final waktu = DateTime.tryParse('${p['waktu']}')?.toLocal();
    final jam = waktu == null ? '' : DateFormat('HH:mm').format(waktu);
    if (p['dari'] == 'sistem') {
      return Padding(
        padding: const EdgeInsets.symmetric(vertical: 10),
        child: Center(
          child: Container(
            padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 7),
            constraints: const BoxConstraints(maxWidth: 320),
            decoration: BoxDecoration(color: W.permukaan2, borderRadius: BorderRadius.circular(12)),
            child: Text(
              '${p['teks']}',
              textAlign: TextAlign.center,
              style: const TextStyle(color: W.teks2, fontSize: 12.5, height: 1.4),
            ),
          ),
        ),
      );
    }
    final saya = p['dari'] == 'saya';
    return Align(
      alignment: saya ? Alignment.centerRight : Alignment.centerLeft,
      child: Container(
        margin: EdgeInsets.only(top: rapat ? 3 : 10, left: saya ? 56 : 0, right: saya ? 0 : 56),
        padding: const EdgeInsets.fromLTRB(13, 9, 11, 7),
        decoration: BoxDecoration(
          color: saya ? W.aksen : W.permukaan2,
          borderRadius: BorderRadius.only(
            topLeft: const Radius.circular(18),
            topRight: const Radius.circular(18),
            bottomLeft: Radius.circular(saya ? 18 : 5),
            bottomRight: Radius.circular(saya ? 5 : 18),
          ),
        ),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.end,
          mainAxisSize: MainAxisSize.min,
          children: [
            if (p['jenis'] == 'suara')
              PemutarSuara(orderId: orderId, pesanId: (p['id'] as num).toInt(), durasi: ((p['durasi'] ?? 0) as num).toInt(), saya: saya)
            else if (p['jenis'] == 'gambar')
              GambarChat(orderId: orderId, pesanId: (p['id'] as num).toInt())
            else
              SelectableText('${p['teks']}', style: TextStyle(color: saya ? W.latar : W.teks, fontSize: 15, height: 1.38)),
            const SizedBox(height: 2),
            Row(
              mainAxisSize: MainAxisSize.min,
              children: [
                Text(jam, style: TextStyle(fontSize: 11, color: saya ? W.latar.withValues(alpha: .65) : W.redup)),
                if (saya) ...[
                  const SizedBox(width: 3),
                  Icon(dibaca ? Icons.done_all_rounded : Icons.done_rounded, size: 14, color: dibaca ? W.navy : W.latar.withValues(alpha: .6)),
                ],
              ],
            ),
          ],
        ),
      ),
    );
  }
}

/// Gambar di gelembung chat. Diambil lewat API (wajib login sebagai pihak
/// order itu), disimpan sementara di memori supaya tidak diunduh ulang
/// setiap layar digambar ulang.
class GambarChat extends StatefulWidget {
  const GambarChat({super.key, required this.orderId, required this.pesanId});
  final int orderId;
  final int pesanId;

  static final _simpanan = <String, Uint8List>{};

  @override
  State<GambarChat> createState() => _GambarChatState();
}

class _GambarChatState extends State<GambarChat> {
  Uint8List? _data;
  bool _gagal = false;

  String get _jalur => 'sesi/${widget.orderId}/gambar/${widget.pesanId}';

  @override
  void initState() {
    super.initState();
    _data = GambarChat._simpanan[_jalur];
    if (_data == null) _ambil();
  }

  Future<void> _ambil() async {
    setState(() => _gagal = false);
    try {
      final b = await Api.i.gambar(_jalur);
      if (GambarChat._simpanan.length > 60) GambarChat._simpanan.remove(GambarChat._simpanan.keys.first);
      GambarChat._simpanan[_jalur] = b;
      if (mounted) setState(() => _data = b);
    } catch (_) {
      if (mounted) setState(() => _gagal = true);
    }
  }

  @override
  Widget build(BuildContext context) {
    const sisi = 220.0;
    if (_data == null) {
      return SizedBox(
        width: sisi,
        height: 160,
        child: Center(
          child: _gagal
              ? TextButton.icon(onPressed: _ambil, icon: const Icon(Icons.refresh_rounded), label: const Text('Muat ulang gambar'))
              : const CircularProgressIndicator(strokeWidth: 2.4),
        ),
      );
    }
    return GestureDetector(
      onTap: () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => _LihatGambar(data: _data!))),
      child: ClipRRect(
        borderRadius: BorderRadius.circular(12),
        child: ConstrainedBox(
          constraints: const BoxConstraints(maxWidth: sisi, maxHeight: 300),
          child: Image.memory(_data!, fit: BoxFit.cover, gaplessPlayback: true),
        ),
      ),
    );
  }
}

class _LihatGambar extends StatelessWidget {
  const _LihatGambar({required this.data});
  final Uint8List data;
  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: Colors.black,
      appBar: AppBar(backgroundColor: Colors.black, foregroundColor: Colors.white),
      body: Center(
        child: InteractiveViewer(minScale: 1, maxScale: 5, child: Image.memory(data)),
      ),
    );
  }
}
