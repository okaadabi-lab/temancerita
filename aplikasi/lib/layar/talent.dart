import 'package:cached_network_image/cached_network_image.dart';
import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';

import '../api.dart';
import '../komponen.dart';
import '../sesi.dart';
import '../tema.dart';
import 'lapor.dart';
import 'contoh_suara.dart';
import 'masuk.dart';
import 'nomor_wa.dart';
import 'order_detail.dart';

class DetailTalent extends StatefulWidget {
  const DetailTalent({super.key, required this.id, this.awal});
  final int id;
  final Map<String, dynamic>? awal;
  @override
  State<DetailTalent> createState() => _DetailTalentState();
}

class _DetailTalentState extends State<DetailTalent> {
  final _gulir = ScrollController();

  @override
  void dispose() {
    _gulir.dispose();
    super.dispose();
  }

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
    final galeri = data['galeri'] is List ? (data['galeri'] as List).whereType<String>().toList() : const <String>[];
    final rating = (data['rating'] as num?) ?? 0;
    final jumlahUlasan = (data['jumlah_rating'] as num?)?.toInt() ?? 0;
    final sesiSelesai = (data['order_selesai'] as num?)?.toInt() ?? 0;
    final paket = ((data['paket'] as List?) ?? []).whereType<Map>().map((m) => m.cast<String, dynamic>()).toList();
    /* Server lama mengirim [] (bukan {}) untuk talent tanpa jam aktif. Dulu
       dibaca 'as Map' dan profilnya jadi layar putih (17 Des 2026). */
    final jadwal = data['jadwal'] is Map ? (data['jadwal'] as Map) : const {};
    return Scaffold(
      body: CustomScrollView(controller: _gulir, slivers: [
        SliverAppBar(
          expandedHeight: MediaQuery.of(context).size.width * 1.05,
          pinned: true,
          backgroundColor: W.latar,
          surfaceTintColor: Colors.transparent,
          scrolledUnderElevation: 0,
          title: _Judul(gulir: _gulir, batas: MediaQuery.of(context).size.width * 0.9, teks: '${data['nama']}'),
          leading: Padding(
            padding: const EdgeInsets.all(8),
            child: Material(
              color: Colors.black.withValues(alpha: .35),
              shape: const CircleBorder(),
              child: InkWell(
                customBorder: const CircleBorder(),
                onTap: () => Navigator.of(context).maybePop(),
                child: const Icon(Icons.arrow_back_rounded, size: 22),
              ),
            ),
          ),
          actions: [
            if (kunci != null)
              _TombolFavorit(key: ValueKey((kunci, widget.id)), kunci: kunci,
                id: widget.id, nama: '${data['nama']}'),
            if (sesi.masuk && sesi.customer)
              PopupMenuButton<String>(
                tooltip: 'Lainnya',
                onSelected: (v) async {
                  if (v == 'lapor') {
                    await bukaLapor(context, nama: '${data['nama']}', sumber: 'profil', talentId: widget.id);
                  } else if (await konfirmasiBlokir(context, nama: '${data['nama']}', talentId: widget.id)) {
                    _muat();
                  }
                },
                itemBuilder: (_) => [
                  const PopupMenuItem(value: 'lapor', child: Text('Laporkan')),
                  if (data['terblokir'] != true) const PopupMenuItem(value: 'blokir', child: Text('Blokir')),
                ],
              ),
          ],
          flexibleSpace: FlexibleSpaceBar(
            background: Stack(fit: StackFit.expand, children: [
              /* Galeri sampai 5 foto (15 Des 2026): geser ke samping. */
              if (galeri.length > 1)
                _GaleriFoto(foto: galeri, heroTag: 'foto-${data['id']}')
              else
                Hero(
                  tag: 'foto-${data['id']}',
                  child: data['foto'] == null
                      ? Container(color: W.permukaan2, alignment: Alignment.center, child: Avatar(nama: '${data['nama']}', ukuran: 120))
                      : GestureDetector(
                          onTap: () => LihatFoto.buka(context, '${data['foto']}', 'foto-${data['id']}'),
                          child: CachedNetworkImage(imageUrl: '${data['foto']}', fit: BoxFit.cover),
                        ),
                ),
              const IgnorePointer(
                child: DecoratedBox(
                  decoration: BoxDecoration(
                    gradient: LinearGradient(begin: Alignment.topCenter, end: Alignment.bottomCenter, colors: [Color(0x660B1330), Colors.transparent, W.latar], stops: [0, .4, 1]),
                  ),
                ),
              ),
              if (data['foto'] != null)
                Positioned(
                  right: 14,
                  bottom: 18,
                  child: IgnorePointer(
                    child: Container(
                      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 6),
                      decoration: BoxDecoration(color: Colors.black.withValues(alpha: .45), borderRadius: BorderRadius.circular(999)),
                      child: const Row(mainAxisSize: MainAxisSize.min, children: [
                        Icon(Icons.zoom_in_rounded, size: 16),
                        SizedBox(width: 4),
                        Text('Ketuk untuk perbesar', style: TextStyle(fontSize: 12, fontWeight: FontWeight.w700)),
                      ]),
                    ),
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
                if (jumlahUlasan > 0)
                  Lencana(rating > 0 ? '★ ${rating.toStringAsFixed(1)} ($jumlahUlasan ulasan)' : '$jumlahUlasan ulasan', warna: W.emas),
                if (sesiSelesai > 0) Lencana('$sesiSelesai sesi selesai', warna: W.emas) else if (jumlahUlasan == 0) const Lencana('Talent baru', warna: W.emas),
              ]),
              /* Sampai 3 contoh suara (15 Des 2026); server lama hanya 'contoh_suara'. */
              for (final (i, cs) in (data['contoh_suara_daftar'] is List
                      ? (data['contoh_suara_daftar'] as List).whereType<Map>().toList()
                      : [if (data['contoh_suara'] is Map) data['contoh_suara'] as Map])
                  .indexed) ...[
                SizedBox(height: i == 0 ? 14 : 8),
                TombolContohSuara(talentId: (data['id'] as num).toInt(), data: cs, judul: i == 0 ? 'Dengarkan contoh suara' : 'Contoh suara ${i + 1}'),
              ],
              if (data['top_kontributor'] is List && (data['top_kontributor'] as List).isNotEmpty) ...[
                const JudulBagian('Top contributor bulan ini'),
                Kartu(
                  child: Column(children: [
                    for (final k in (data['top_kontributor'] as List).whereType<Map>())
                      Padding(
                        padding: const EdgeInsets.symmetric(vertical: 4),
                        child: Row(children: [
                          Text('#${k['peringkat']}', style: const TextStyle(color: W.emas, fontWeight: FontWeight.w900)),
                          const SizedBox(width: 10),
                          Expanded(child: Text('${k['nama']}', style: const TextStyle(fontWeight: FontWeight.w700))),
                        ]),
                      ),
                  ]),
                ),
              ],
              if ((data['bio'] ?? '').toString().trim().isNotEmpty) ...[
                const JudulBagian('Tentang'),
                Text('${data['bio']}', style: const TextStyle(fontSize: 15, height: 1.6, color: W.teks2)),
              ],
              if ((data['hobi'] ?? '').toString().trim().isNotEmpty) ...[
                const JudulBagian('Suka ngobrolin'),
                Text('${data['hobi']}', style: const TextStyle(fontSize: 15, height: 1.6, color: W.teks2)),
              ],
              if (jadwal.isNotEmpty) ...[
                const JudulBagian('Jam aktif'),
                Kartu(
                  child: Column(children: [
                    for (final e in ((jadwal.entries.where((e) => e.value is Map).toList())..sort((a, b) => (int.tryParse('${a.key}') ?? 0).compareTo(int.tryParse('${b.key}') ?? 0))))
                      Padding(
                        padding: const EdgeInsets.symmetric(vertical: 4),
                        child: Row(children: [
                          Expanded(child: Text(const ['', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'][_hariKe(e.key)], style: const TextStyle(color: W.teks2))),
                          Text('${(e.value as Map)['mulai']} – ${(e.value as Map)['selesai']}', style: const TextStyle(fontWeight: FontWeight.w700)),
                        ]),
                      ),
                    if ('${data['catatan_jadwal'] ?? ''}'.trim().isNotEmpty) ...[
                      const Divider(height: 18),
                      Text('${data['catatan_jadwal']}', style: const TextStyle(color: W.teks2, fontSize: 13.5, height: 1.5)),
                    ],
                  ]),
                ),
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
          data['terblokir'] == true
              ? const Text('Akun diblokir', style: TextStyle(color: W.bahaya, fontWeight: FontWeight.w700))
              : FilledButton.icon(onPressed: paket.isEmpty ? null : _pesan, icon: const Icon(Icons.chat_bubble_rounded, size: 18), label: const Text('Pesan sesi')),
        ]),
      ),
    );
  }

  static int _hariKe(Object? kunci) {
    final h = int.tryParse('$kunci') ?? 0;
    return h >= 1 && h <= 7 ? h : 0;
  }

  String _tarifTeks(Map<String, dynamic> d, String kode) {
    final l = ((d['tarif_layanan'] as List?) ?? []).cast<Map>().where((x) => x['kode'] == kode).firstOrNull;
    if (l == null) return '';
    final satuan = l['satuan'] == 'jam' ? '/jam' : (l['satuan'] == 'hari' ? '/hari' : '/sesi');
    return '${rupiah(l['tarif'] as num)}$satuan';
  }
}

/// "Pesan lagi" dari Pesanan (18 Des 2026): muat talent, lalu buka lembar
/// pesan dengan layanan dan durasi pesanan lama sudah terpilih. Kalau talent
/// tidak bisa dipesan saat ini, profilnya yang dibuka.
bool _memuatPesanLagi = false;
Future<void> pesanLagi(BuildContext context, int talentId, {String? layanan, int? menit}) async {
  if (_memuatPesanLagi) return;
  _memuatPesanLagi = true;
  final nav = Navigator.of(context);
  try {
    final d = await Api.i.get('talent/$talentId');
    final t = (d['talent'] as Map).cast<String, dynamic>();
    final paket = ((t['paket'] as List?) ?? []).whereType<Map>().toList();
    if (!context.mounted) return;
    if (paket.isEmpty || t['terblokir'] == true) {
      nav.push(MaterialPageRoute(builder: (_) => DetailTalent(id: talentId, awal: t)));
      return;
    }
    await showModalBottomSheet(
      context: context,
      isScrollControlled: true,
      builder: (_) => LembarPesan(t: t, awalLayanan: layanan, awalMenit: menit),
    );
  } catch (e) {
    if (context.mounted) kabar(context, e);
  } finally {
    _memuatPesanLagi = false;
  }
}

/// Lembar memesan: pilih layanan, durasi, lihat total, lalu buat pesanan.
class LembarPesan extends StatefulWidget {
  const LembarPesan({super.key, required this.t, this.awalLayanan, this.awalMenit});
  final Map<String, dynamic> t;
  /// Pilihan awal untuk "Pesan lagi". Diabaikan kalau talent tidak lagi menawarkannya.
  final String? awalLayanan;
  final int? awalMenit;
  @override
  State<LembarPesan> createState() => _LembarPesanState();
}

/// Layanan yang bisa dibooking untuk jam tertentu (sama dengan BOOKING_LAYANAN di server).
const layananBooking = {'chat', 'voice_call', 'video_call', 'sleep_call', 'mabar', 'test_kesetiaan'};

class _LembarPesanState extends State<LembarPesan> {
  late final List<Map<String, dynamic>> paket =
      ((widget.t['paket'] as List?) ?? []).whereType<Map>().map((m) => m.cast<String, dynamic>()).toList();
  late Map<String, dynamic> layanan = paket.firstWhere((p) => p['kode'] == widget.awalLayanan, orElse: () => paket.first);
  Map<String, dynamic>? durasi;
  bool kirim = false;

  /* Booking terjadwal. Semua slot dihitung server dengan jam server. */
  bool jadwalkan = false;
  List<Map<String, dynamic>>? hari;
  String? aturan;
  String? tanggal;
  List<String>? slot;
  String? jam;
  bool muatSlot = false;
  Object? galatSlot;

  List<Map<String, dynamic>> get _durasi => ((layanan['durasi'] as List?) ?? []).cast<Map<String, dynamic>>();
  bool get _bisaBooking => layananBooking.contains(layanan['kode']) && durasi != null && (durasi!['menit'] as num) <= 480;

  @override
  void initState() {
    super.initState();
    durasi = _durasi.isNotEmpty ? _durasi.first : null;
    if (widget.awalMenit != null) {
      final cocok = _durasi.where((x) => (x['menit'] as num?)?.toInt() == widget.awalMenit).firstOrNull;
      if (cocok != null) durasi = cocok;
    }
  }

  /// Pilihan layanan/durasi berubah: jadwal yang sudah dipilih tidak berlaku lagi.
  void _ulangJadwal() {
    hari = null;
    tanggal = null;
    slot = null;
    jam = null;
    galatSlot = null;
    if (!_bisaBooking) jadwalkan = false;
    if (jadwalkan) _muatHari();
  }

  Future<void> _muatHari() async {
    final kode = layanan['kode'];
    final menit = durasi?['menit'];
    setState(() {
      muatSlot = true;
      galatSlot = null;
    });
    try {
      final d = await Api.i.get('talent/${widget.t['id']}/slot', {'layanan': '$kode', 'durasi_menit': '$menit'});
      if (!mounted || kode != layanan['kode'] || menit != durasi?['menit']) return;
      setState(() {
        hari = ((d['hari'] as List?) ?? []).cast<Map<String, dynamic>>();
        aturan = d['aturan'] as String?;
      });
    } catch (e) {
      if (mounted) setState(() => galatSlot = e);
    } finally {
      if (mounted) setState(() => muatSlot = false);
    }
  }

  Future<void> _pilihTanggal(String tg) async {
    setState(() {
      tanggal = tg;
      slot = null;
      jam = null;
      muatSlot = true;
      galatSlot = null;
    });
    try {
      final d = await Api.i.get('talent/${widget.t['id']}/slot', {'layanan': '${layanan['kode']}', 'durasi_menit': '${durasi?['menit']}', 'tanggal': tg});
      if (!mounted || tanggal != tg) return;
      setState(() => slot = ((d['slot'] as List?) ?? []).cast<String>());
    } catch (e) {
      if (mounted) setState(() => galatSlot = e);
    } finally {
      if (mounted) setState(() => muatSlot = false);
    }
  }

  static const _hariPendek = ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'];
  static const _bulanPendek = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

  String _labelTanggal(String tg) {
    final t = DateTime.parse(tg);
    return '${_hariPendek[t.weekday - 1]} ${t.day} ${_bulanPendek[t.month - 1]}';
  }

  Future<void> _buat() async {
    if (durasi == null) return;
    if (jadwalkan && (tanggal == null || jam == null)) return;
    setState(() => kirim = true);
    try {
      final d = await Api.i.post('customer/order', {
        'talent_id': widget.t['id'],
        'layanan': layanan['kode'],
        'durasi_menit': durasi!['menit'],
        'jenis': 'online',
        if (jadwalkan) 'jadwal': '$tanggal $jam',
      });
      final id = ((d['order'] as Map)['id'] as num).toInt();
      if (!mounted) return;
      Navigator.of(context).pop();
      Navigator.of(context).push(MaterialPageRoute(builder: (_) => DetailPesanan(id: id, baru: true)));
    } on ApiGalat catch (e) {
      /* Akun dari Google/Facebook belum punya nomor WA: minta, lalu coba lagi. */
      if (e.kode == 'perlu_hp' && mounted) {
        setState(() => kirim = false);
        if (await mintaNomorWa(context, alasan: e.pesan) && mounted) return _buat();
        return;
      }
      if (mounted) kabar(context, e);
      if (mounted && jadwalkan && tanggal != null) _pilihTanggal(tanggal!);
    } catch (e) {
      if (mounted) kabar(context, e);
      /* Slot bisa saja baru diambil orang lain: muat ulang pilihannya. */
      if (mounted && jadwalkan && tanggal != null) _pilihTanggal(tanggal!);
    } finally {
      if (mounted) setState(() => kirim = false);
    }
  }

  Widget _bagianJadwal() {
    if (!_bisaBooking) return const SizedBox.shrink();
    return Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
      const SizedBox(height: 18),
      const Text('Kapan?', style: TextStyle(fontWeight: FontWeight.w800, color: W.teks2)),
      const SizedBox(height: 8),
      Wrap(spacing: 8, children: [
        ChoiceChip(label: const Text('Sekarang'), selected: !jadwalkan, onSelected: (_) => setState(() => jadwalkan = false)),
        ChoiceChip(
          label: const Text('Jadwalkan'),
          selected: jadwalkan,
          onSelected: (_) {
            setState(() => jadwalkan = true);
            if (hari == null) _muatHari();
          },
        ),
      ]),
      if (jadwalkan) ...[
        const SizedBox(height: 12),
        if (galatSlot != null)
          Text('$galatSlot', style: const TextStyle(color: W.bahaya))
        else if (hari == null)
          const Padding(padding: EdgeInsets.all(8), child: Center(child: CircularProgressIndicator()))
        else ...[
          SizedBox(
            height: 48,
            child: ListView(scrollDirection: Axis.horizontal, children: [
              for (final h in hari!)
                Padding(
                  padding: const EdgeInsets.only(right: 8),
                  child: ChoiceChip(
                    label: Text(_labelTanggal('${h['tanggal']}')),
                    selected: tanggal == h['tanggal'],
                    onSelected: (h['jumlah'] as num) > 0 ? (_) => _pilihTanggal('${h['tanggal']}') : null,
                  ),
                ),
            ]),
          ),
          const SizedBox(height: 10),
          if (tanggal == null)
            const Text('Pilih tanggal dulu. Tanggal yang pudar sudah penuh atau di luar jam aktif talent.', style: TextStyle(color: W.redup, fontSize: 12.5))
          else if (muatSlot)
            const Padding(padding: EdgeInsets.all(8), child: Center(child: CircularProgressIndicator()))
          else if ((slot ?? []).isEmpty)
            const Text('Tidak ada jam kosong di tanggal ini.', style: TextStyle(color: W.redup))
          else
            Wrap(spacing: 8, runSpacing: 8, children: [
              for (final j in slot!) ChoiceChip(label: Text(j), selected: jam == j, onSelected: (_) => setState(() => jam = j)),
            ]),
          if (aturan != null) ...[
            const SizedBox(height: 10),
            Text(aturan!, style: const TextStyle(color: W.redup, fontSize: 12.5, height: 1.4)),
          ],
        ],
      ],
    ]);
  }

  @override
  Widget build(BuildContext context) {
    final siap = durasi != null && (!jadwalkan || (tanggal != null && jam != null));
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
                    _ulangJadwal();
                  }),
                ),
            ]),
            const SizedBox(height: 18),
            const Text('Durasi', style: TextStyle(fontWeight: FontWeight.w800, color: W.teks2)),
            const SizedBox(height: 8),
            Wrap(spacing: 8, runSpacing: 8, children: [
              for (final d in _durasi)
                ChoiceChip(
                  label: Text('${d['label']}'),
                  selected: identical(d, durasi),
                  onSelected: (_) => setState(() {
                    durasi = d;
                    _ulangJadwal();
                  }),
                ),
            ]),
            _bagianJadwal(),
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
                onPressed: kirim || !siap ? null : _buat,
                child: kirim
                    ? const SizedBox(width: 22, height: 22, child: CircularProgressIndicator(strokeWidth: 2.5, color: W.navy))
                    : Text(jadwalkan ? 'Booking ${jam ?? ''}'.trim() : 'Buat pesanan'),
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


/// Nama talent di bilah atas, baru muncul setelah foto tergulir habis.
class _Judul extends StatelessWidget {
  const _Judul({required this.gulir, required this.batas, required this.teks});
  final ScrollController gulir;
  final double batas;
  final String teks;
  @override
  Widget build(BuildContext context) => AnimatedBuilder(
        animation: gulir,
        builder: (_, __) {
          final tampil = gulir.hasClients && gulir.offset > batas;
          return AnimatedOpacity(
            opacity: tampil ? 1 : 0,
            duration: const Duration(milliseconds: 180),
            child: Text(teks, style: const TextStyle(fontFamily: 'DMSans', fontSize: 18, fontWeight: FontWeight.w800)),
          );
        },
      );
}

/// Foto layar penuh: cubit atau ketuk dua kali untuk memperbesar,
/// geser ke bawah atau tekan X untuk menutup.
class LihatFoto extends StatefulWidget {
  const LihatFoto({super.key, required this.url, required this.tag});
  final String url;
  final String tag;

  static Future<void> buka(BuildContext c, String url, String tag) => Navigator.of(c).push(PageRouteBuilder(
        opaque: false,
        barrierColor: Colors.black,
        pageBuilder: (_, __, ___) => LihatFoto(url: url, tag: tag),
        transitionsBuilder: (_, a, __, child) => FadeTransition(opacity: a, child: child),
      ));

  @override
  State<LihatFoto> createState() => _LihatFotoState();
}

class _LihatFotoState extends State<LihatFoto> with SingleTickerProviderStateMixin {
  final _ubah = TransformationController();
  late final AnimationController _anim = AnimationController(vsync: this, duration: const Duration(milliseconds: 220));
  Animation<Matrix4>? _gerak;
  TapDownDetails? _ketuk;
  double _turun = 0;

  @override
  void initState() {
    super.initState();
    _anim.addListener(() {
      if (_gerak != null) _ubah.value = _gerak!.value;
    });
  }

  @override
  void dispose() {
    _anim.dispose();
    _ubah.dispose();
    super.dispose();
  }

  bool get _diperbesar => _ubah.value.getMaxScaleOnAxis() > 1.01;

  void _ketukDua() {
    final akhir = _diperbesar
        ? Matrix4.identity()
        : (Matrix4.identity()
          ..translateByDouble(-(_ketuk?.localPosition.dx ?? 0) * 1.5, -(_ketuk?.localPosition.dy ?? 0) * 1.5, 0, 1)
          ..scaleByDouble(2.5, 2.5, 1, 1));
    _gerak = Matrix4Tween(begin: _ubah.value, end: akhir).animate(CurvedAnimation(parent: _anim, curve: Curves.easeOut));
    _anim.forward(from: 0);
  }

  @override
  Widget build(BuildContext context) {
    final redup = (1 - (_turun.abs() / 400)).clamp(0.0, 1.0);
    return Scaffold(
      backgroundColor: Colors.black.withValues(alpha: redup),
      body: Stack(children: [
        GestureDetector(
          onDoubleTapDown: (d) => _ketuk = d,
          onDoubleTap: _ketukDua,
          onVerticalDragUpdate: (d) {
            if (!_diperbesar) setState(() => _turun += d.delta.dy);
          },
          onVerticalDragEnd: (d) {
            if (_diperbesar) return;
            if (_turun.abs() > 120 || (d.primaryVelocity ?? 0).abs() > 900) {
              Navigator.of(context).maybePop();
            } else {
              setState(() => _turun = 0);
            }
          },
          child: Transform.translate(
            offset: Offset(0, _turun),
            child: InteractiveViewer(
              transformationController: _ubah,
              minScale: 1,
              maxScale: 5,
              child: SizedBox.expand(
                child: Hero(
                  tag: widget.tag,
                  child: CachedNetworkImage(imageUrl: widget.url, fit: BoxFit.contain),
                ),
              ),
            ),
          ),
        ),
        Positioned(
          top: MediaQuery.of(context).padding.top + 8,
          right: 8,
          child: IconButton.filledTonal(
            onPressed: () => Navigator.of(context).maybePop(),
            icon: const Icon(Icons.close_rounded),
          ),
        ),
      ]),
    );
  }
}

/// Foto-foto talent yang bisa digeser, dengan titik penanda di bawah.
class _GaleriFoto extends StatefulWidget {
  const _GaleriFoto({required this.foto, required this.heroTag});
  final List<String> foto;
  final String heroTag;
  @override
  State<_GaleriFoto> createState() => _GaleriFotoState();
}

class _GaleriFotoState extends State<_GaleriFoto> {
  int aktif = 0;
  @override
  Widget build(BuildContext context) {
    return Stack(fit: StackFit.expand, children: [
      PageView.builder(
        itemCount: widget.foto.length,
        onPageChanged: (i) => setState(() => aktif = i),
        itemBuilder: (c, i) {
          final tag = i == 0 ? widget.heroTag : '${widget.heroTag}-$i';
          return Hero(
            tag: tag,
            child: GestureDetector(
              onTap: () => LihatFoto.buka(context, widget.foto[i], tag),
              child: CachedNetworkImage(imageUrl: widget.foto[i], fit: BoxFit.cover),
            ),
          );
        },
      ),
      Positioned(
        left: 0,
        right: 0,
        bottom: 56,
        child: IgnorePointer(
          child: Row(mainAxisAlignment: MainAxisAlignment.center, children: [
            for (var i = 0; i < widget.foto.length; i++)
              AnimatedContainer(
                duration: const Duration(milliseconds: 200),
                margin: const EdgeInsets.symmetric(horizontal: 3),
                width: i == aktif ? 18 : 7,
                height: 7,
                decoration: BoxDecoration(color: i == aktif ? Colors.white : Colors.white54, borderRadius: BorderRadius.circular(9)),
              ),
          ]),
        ),
      ),
    ]);
  }
}

