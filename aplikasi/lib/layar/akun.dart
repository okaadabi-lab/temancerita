import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';
import 'package:url_launcher/url_launcher.dart';

import '../api.dart';
import '../komponen.dart';
import '../sesi.dart';
import '../tema.dart';
import 'ceri.dart';
import 'dompet.dart';
import 'lapor.dart';
import 'masuk.dart';
import 'mood.dart';
import 'booking.dart';
import 'order_detail.dart';
import 'rating.dart';
import 'talent.dart';
import 'tes_notif.dart';

class LayarAkun extends StatefulWidget {
  const LayarAkun({super.key});
  @override
  State<LayarAkun> createState() => _LayarAkunState();
}

class _LayarAkunState extends State<LayarAkun> {
  int? saldo;
  Map<String, dynamic>? ring;

  @override
  void initState() {
    super.initState();
    _muatSaldo();
  }

  Future<void> _muatSaldo() async {
    final s = context.read<Sesi>();
    if (!s.customer) return;
    try {
      final d = await Api.i.get('customer/ringkasan');
      if (!mounted) return;
      setState(() {
        ring = d;
        final sal = d['saldo'] as Map?;
        if (sal != null) saldo = (sal['tersedia'] as num).toInt();
      });
    } catch (_) {
      try {
        final d = await Api.i.get('dompet');
        if (mounted) setState(() => saldo = (d['tersedia'] as num).toInt());
      } catch (_) {}
    }
  }

  Future<void> _nilai(Map<String, dynamic> o) async {
    if (await bukaRating(context, orderId: (o['id'] as num).toInt(), nama: '${o['talent_nama']}')) _muatSaldo();
  }

  Future<void> _ubahProfil(Map p) async {
    final nama = TextEditingController(text: '${p['nama'] ?? ''}'), hp = TextEditingController(text: '${p['hp'] ?? ''}');
    final ok = await showDialog<bool>(
      context: context,
      builder: (c) => AlertDialog(
        title: const Text('Ubah profil'),
        content: Column(mainAxisSize: MainAxisSize.min, children: [
          TextField(controller: nama, decoration: const InputDecoration(labelText: 'Nama')),
          const SizedBox(height: 10),
          TextField(controller: hp, keyboardType: TextInputType.phone, decoration: const InputDecoration(labelText: 'Nomor WhatsApp')),
        ]),
        actions: [
          TextButton(onPressed: () => Navigator.pop(c, false), child: const Text('Batal')),
          FilledButton(onPressed: () => Navigator.pop(c, true), child: const Text('Simpan')),
        ],
      ),
    );
    if (ok != true) return;
    try {
      await Api.i.patch('customer/profil', {'nama': nama.text.trim(), 'hp': hp.text.trim()});
      if (!mounted) return;
      await context.read<Sesi>().muat();
      if (mounted) kabar(context, 'Profil disimpan.');
    } catch (e) {
      if (mounted) kabar(context, e);
    }
  }

  /// Tampil/sembunyi di Top Contributor profil talent (15 Des 2026).
  Future<void> _aturKontributor(Sesi s) async {
    var tampil = s.profil?['tampil_kontributor'] != false;
    final ok = await showDialog<bool>(
      context: context,
      builder: (c) => StatefulBuilder(
        builder: (c, setD) => AlertDialog(
          title: const Text('Top Contributor'),
          content: Column(mainAxisSize: MainAxisSize.min, children: [
            const Text('Profil talent menampilkan 3 customer dengan belanja terbesar bulan ini. Namamu tampil tersamar (misalnya Bu**i), tanpa nominal.'),
            SwitchListTile(
              contentPadding: EdgeInsets.zero,
              value: tampil,
              onChanged: (v) => setD(() => tampil = v),
              title: const Text('Tampilkan aku'),
            ),
          ]),
          actions: [
            TextButton(onPressed: () => Navigator.pop(c, false), child: const Text('Batal')),
            FilledButton(onPressed: () => Navigator.pop(c, true), child: const Text('Simpan')),
          ],
        ),
      ),
    );
    if (ok != true) return;
    try {
      await Api.i.post('customer/kontributor', {'tampil': tampil ? '1' : '0'});
      s.gantiProfil({...?s.profil, 'tampil_kontributor': tampil});
      if (mounted) kabar(context, tampil ? 'Namamu bisa tampil di Top Contributor.' : 'Namamu disembunyikan dari Top Contributor.');
    } catch (e) {
      if (mounted) kabar(context, e);
    }
  }

  Future<void> _gantiSandi() async {
    final lama = TextEditingController(), baru = TextEditingController();
    final ok = await showDialog<bool>(
      context: context,
      builder: (c) => AlertDialog(
        title: const Text('Ganti password'),
        content: Column(mainAxisSize: MainAxisSize.min, children: [
          TextField(controller: lama, obscureText: true, decoration: const InputDecoration(labelText: 'Password sekarang')),
          const SizedBox(height: 10),
          TextField(controller: baru, obscureText: true, decoration: const InputDecoration(labelText: 'Password baru (min. 8)')),
        ]),
        actions: [
          TextButton(onPressed: () => Navigator.pop(c, false), child: const Text('Batal')),
          FilledButton(onPressed: () => Navigator.pop(c, true), child: const Text('Simpan')),
        ],
      ),
    );
    if (ok != true) return;
    try {
      final h = await Api.i.post('auth/ganti-sandi', {'password_lama': lama.text, 'password_baru': baru.text});
      if (h['token'] != null && mounted) await context.read<Sesi>().gantiToken('${h['token']}');
      if (mounted) kabar(context, 'Password diganti. Perangkat lain sudah dikeluarkan.');
    } catch (e) {
      if (mounted) kabar(context, e);
    }
  }

  List<Widget> _dasborCustomer() {
    final r = ring;
    if (r == null) return const [];
    final hitung = (r['hitung'] as Map).cast<String, dynamic>();
    final belumBayar = ((r['belum_bayar'] as List?) ?? []).cast<Map<String, dynamic>>();
    final belumRating = ((r['belum_rating'] as List?) ?? []).cast<Map<String, dynamic>>();
    final terakhir = (r['terakhir'] as Map?)?.cast<String, dynamic>();
    final lv = (r['level'] as Map?)?.cast<String, dynamic>();
    Color warna(String? hex) => Color(int.tryParse('FF${(hex ?? '#93AEE0').replaceFirst('#', '')}', radix: 16) ?? 0xFF93AEE0);
    final booking = ((r['booking'] as List?) ?? []).cast<Map<String, dynamic>>();
    return [
      if (booking.isNotEmpty) ...[
        const JudulBagian('Booking'),
        for (final o in booking)
          Padding(
            padding: const EdgeInsets.only(bottom: 10),
            child: InkWell(
              borderRadius: BorderRadius.circular(20),
              onTap: () async {
                await Navigator.of(context).push(MaterialPageRoute(builder: (_) => DetailPesanan(id: (o['id'] as num).toInt())));
                _muatSaldo();
              },
              child: KartuBooking(booking: o['booking'] as Map, total: o['total'] as num),
            ),
          ),
      ],
      if (belumBayar.isNotEmpty || belumRating.isNotEmpty) ...[
        const JudulBagian('Yang perlu kamu lakukan'),
        Kartu(
          padding: EdgeInsets.zero,
          child: Column(children: [
            for (final o in belumBayar)
              ListTile(
                leading: const Icon(Icons.qr_code_2_rounded, color: W.emas),
                title: Text('Bayar order #${o['id']} · ${o['talent_nama']}', style: const TextStyle(fontWeight: FontWeight.w700)),
                subtitle: Text('${o['layanan_label']} · ${rupiah(o['total'] as num)}', style: const TextStyle(color: W.teks2)),
                trailing: const Icon(Icons.chevron_right_rounded),
                onTap: () async {
                  await Navigator.of(context).push(MaterialPageRoute(builder: (_) => DetailPesanan(id: (o['id'] as num).toInt())));
                  _muatSaldo();
                },
              ),
            for (final o in belumRating)
              ListTile(
                leading: const Icon(Icons.star_rounded, color: W.emas),
                title: Text('Beri ulasan untuk ${o['talent_nama']}', style: const TextStyle(fontWeight: FontWeight.w700)),
                subtitle: Text('${o['layanan_label']} · #${o['id']}', style: const TextStyle(color: W.teks2)),
                trailing: const Icon(Icons.chevron_right_rounded),
                onTap: () => _nilai(o),
              ),
          ]),
        ),
      ],
      if (terakhir != null) ...[
        const JudulBagian('Pesan lagi'),
        Kartu(
          onTap: () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => DetailTalent(id: (terakhir['talent_id'] as num).toInt()))),
          child: Row(children: [
            Avatar(url: terakhir['talent_foto'] as String?, nama: '${terakhir['talent_nama']}', ukuran: 48),
            const SizedBox(width: 12),
            Expanded(
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Text('${terakhir['talent_nama']}', style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 15.5)),
                Text('Terakhir: ${terakhir['layanan_label']}', style: const TextStyle(color: W.teks2, fontSize: 13)),
              ]),
            ),
            const Lencana('Pesan lagi', warna: W.aksen),
          ]),
        ),
      ],
      const JudulBagian('Ringkasan order'),
      Row(children: [
        for (final (label, kunci) in const [('Belum bayar', 'awaiting_payment'), ('Berjalan', 'pending'), ('Selesai', 'completed')]) ...[
          if (kunci != 'awaiting_payment') const SizedBox(width: 8),
          Expanded(
            child: Kartu(
              padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 14),
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Text('${hitung[kunci] ?? 0}', style: const TextStyle(fontSize: 20, fontWeight: FontWeight.w800)),
                Text(label, style: const TextStyle(color: W.teks2, fontSize: 12.5)),
              ]),
            ),
          ),
        ],
      ]),
      if (lv != null) ...[
        const JudulBagian('Level kamu'),
        Kartu(
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Row(children: [
              Icon(Icons.workspace_premium_rounded, color: warna(lv['warna'] as String?)),
              const SizedBox(width: 8),
              Text('${lv['nama']}', style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 16)),
              const Spacer(),
              if ((lv['diskon'] as num) > 0) Lencana('Potongan ${lv['diskon']}%', warna: W.hijau),
            ]),
            if (lv['berikut'] != null) ...[
              const SizedBox(height: 12),
              ClipRRect(
                borderRadius: BorderRadius.circular(6),
                child: LinearProgressIndicator(value: ((lv['progres'] as num) / 100).clamp(0, 1).toDouble(), minHeight: 8, color: warna(lv['warna'] as String?), backgroundColor: W.permukaan2),
              ),
              const SizedBox(height: 8),
              Text('Belanja ${rupiah(lv['kurang_belanja'] as num)} lagi untuk naik ke ${lv['berikut']}.', style: const TextStyle(color: W.teks2, fontSize: 13)),
            ],
          ]),
        ),
      ],
    ];
  }

  void _buka(String url) => launchUrl(Uri.parse(url), mode: LaunchMode.externalApplication);

  Future<void> _hapusAkun() async {
    final alasan = TextEditingController();
    final yakin = await showDialog<bool>(
      context: context,
      builder: (c) => AlertDialog(
        title: const Text('Hapus akun?'),
        content: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.start, children: [
          const Text('Akun dan data pribadimu (nama, email, nomor WhatsApp, foto) dihapus paling lambat 7 hari. Sisa Dompet Saldo ikut hangus. Ini tidak bisa dibatalkan.', style: TextStyle(color: W.teks2, height: 1.5)),
          const SizedBox(height: 12),
          TextField(controller: alasan, decoration: const InputDecoration(hintText: 'Alasan (boleh dikosongkan)')),
        ]),
        actions: [
          TextButton(onPressed: () => Navigator.pop(c, false), child: const Text('Batal')),
          TextButton(onPressed: () => Navigator.pop(c, true), style: TextButton.styleFrom(foregroundColor: W.bahaya), child: const Text('Hapus akun')),
        ],
      ),
    );
    if (yakin != true || !mounted) return;
    try {
      final d = await Api.i.post('akun/hapus', {'alasan': alasan.text});
      if (!mounted) return;
      kabar(context, '${d['pesan']}');
      await context.read<Sesi>().keluarLokal();
    } catch (e) {
      if (mounted) kabar(context, e);
    }
  }

  @override
  Widget build(BuildContext context) {
    final s = context.watch<Sesi>();
    final p = s.profil ?? {};
    return Scaffold(
      appBar: AppBar(title: const Text('Akun')),
      body: RefreshIndicator(
        onRefresh: _muatSaldo,
        color: W.navy,
        backgroundColor: Colors.white,
        child: ListView(padding: const EdgeInsets.fromLTRB(16, 4, 16, 32), children: [
          if (s.masuk)
            Container(
              padding: const EdgeInsets.all(18),
              decoration: BoxDecoration(
                borderRadius: BorderRadius.circular(22),
                gradient: const LinearGradient(begin: Alignment.topLeft, end: Alignment.bottomRight, colors: [Color(0xFF1B3C9E), Color(0xFF0B1F63)]),
              ),
              child: Row(children: [
                Avatar(url: p['foto'] as String?, nama: s.nama, ukuran: 56),
                const SizedBox(width: 14),
                Expanded(
                  child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                    Text(s.nama, style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w800)),
                    Text('${p['email'] ?? ''}', style: const TextStyle(color: Color(0xFFD7E3FF), fontSize: 13)),
                    const SizedBox(height: 6),
                    Lencana(s.talent ? 'Talent' : 'Customer', warna: s.talent ? W.emas : W.aksen),
                  ]),
                ),
              ]),
            )
          else
            Kartu(
              child: Column(children: [
                Image.asset('assets/img/ceri-melambai.webp', height: 90),
                const SizedBox(height: 8),
                const Text('Masuk ke TemanCerita', style: TextStyle(fontSize: 18, fontWeight: FontWeight.w800)),
                const SizedBox(height: 4),
                const Text('Simpan pesanan, pakai Dompet Saldo, dan kumpulkan potongan sampai 15%.', textAlign: TextAlign.center, style: subjudul),
                const SizedBox(height: 14),
                SizedBox(
                  width: double.infinity,
                  child: FilledButton(onPressed: () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => const LayarMasuk())), child: const Text('Masuk atau daftar')),
                ),
              ]),
            ),
          if (s.customer) ...[
            const SizedBox(height: 14),
            Kartu(
              onTap: () async {
                await Navigator.of(context).push(MaterialPageRoute(builder: (_) => const LayarDompet()));
                _muatSaldo();
              },
              child: Row(children: [
                const Icon(Icons.account_balance_wallet_rounded, color: W.aksen),
                const SizedBox(width: 12),
                Expanded(
                  child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                    const Text('Dompet Saldo', style: TextStyle(color: W.teks2, fontSize: 13)),
                    Text(saldo == null ? '…' : rupiah(saldo!), style: const TextStyle(fontSize: 20, fontWeight: FontWeight.w800)),
                  ]),
                ),
                /* Versi Play: tanpa ajakan isi saldo di dalam aplikasi. */
                if (toko != 'play')
                  Container(
                    padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 8),
                    decoration: BoxDecoration(color: Colors.white, borderRadius: BorderRadius.circular(999)),
                    child: const Text('Isi saldo', style: TextStyle(color: W.navy, fontWeight: FontWeight.w800)),
                  ),
              ]),
            ),
          ],
          if (s.customer) ..._dasborCustomer(),
          const JudulBagian('Ruang Ceri'),
          GrupMenu(anak: [
            if (s.masuk)
              BarisMenu(
                ikon: Icons.mood_rounded,
                judul: 'Mood harianku',
                ket: 'Catat perasaanmu tiap hari, cuma kamu yang lihat',
                onTap: () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => const LayarMood())),
              ),
            BarisMenu(
              ikon: Icons.battery_charging_full_rounded,
              judul: 'Cek social battery',
              ket: 'Kuis 1 menit bareng Ceri',
              onTap: () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => const KuisBaterai())),
            ),
            BarisMenu(
              ikon: Icons.mark_chat_unread_outlined,
              judul: 'Curhat anonim ke Ceri',
              ket: 'Tanpa nama, nggak perlu rapi',
              onTap: () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => const CurhatCeri())),
            ),
          ]),
          /* Pemilik, staf, dan HRD: pintasan ke panel admin web (18 Des 2026).
             Login dan peran admin tetap diatur di web. */
          if (s.panelAdmin != null) ...[
            const JudulBagian('Pengelola'),
            GrupMenu(anak: [
              BarisMenu(
                ikon: Icons.admin_panel_settings_rounded,
                judul: 'Panel Admin',
                ket: 'Order, talent, rekrutmen, dan pengaturan di temanceritaa.com/admin',
                onTap: () => _buka(s.panelAdmin!),
              ),
            ]),
          ],
          const JudulBagian('Bantuan'),
          GrupMenu(anak: [
            BarisMenu(ikon: Icons.support_agent_rounded, judul: 'Chat Customer Service', ket: 'Lewat WhatsApp', onTap: () => _buka('https://wa.me/6287798344147?text=${Uri.encodeComponent('Halo TemanCerita, saya butuh bantuan dari aplikasi.')}')),
            BarisMenu(ikon: Icons.shield_outlined, judul: 'Kebijakan privasi', onTap: () => _buka('$situs/kebijakan-privasi.php')),
          ]),
          if (s.masuk) ...[
            const JudulBagian('Lainnya'),
            GrupMenu(anak: [
              if (s.customer) BarisMenu(ikon: Icons.person_outline_rounded, judul: 'Ubah profil', ket: 'Nama dan nomor WhatsApp', onTap: () => _ubahProfil(p)),
              if (s.customer) BarisMenu(ikon: Icons.password_rounded, judul: 'Ganti password', onTap: _gantiSandi),
              if (s.customer)
                BarisMenu(
                  ikon: Icons.emoji_events_outlined,
                  judul: 'Top Contributor',
                  ket: s.profil?['tampil_kontributor'] == false ? 'Namamu disembunyikan' : 'Namamu bisa tampil tersamar di profil talent',
                  onTap: () => _aturKontributor(s),
                ),
              BarisMenu(
                ikon: Icons.notifications_active_outlined,
                judul: 'Tes notifikasi & panggilan',
                ket: 'Cek kenapa panggilan tidak berdering',
                onTap: () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => const LayarTesNotif())),
              ),
              BarisMenu(ikon: Icons.block_rounded, judul: 'Akun yang diblokir', onTap: () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => const LayarBlokir()))),
              BarisMenu(ikon: Icons.logout_rounded, judul: 'Keluar', onTap: () => konfirmasiKeluar(context)),
              BarisMenu(ikon: Icons.delete_outline_rounded, judul: 'Hapus akun', ket: 'Ajukan penghapusan akun dan data pribadi', bahaya: true, onTap: _hapusAkun),
            ]),
          ],
          const SizedBox(height: 22),
          const Text('TemanCerita · versi $versiAplikasi', textAlign: TextAlign.center, style: TextStyle(color: W.redup, fontSize: 12)),
        ]),
      ),
    );
  }
}
