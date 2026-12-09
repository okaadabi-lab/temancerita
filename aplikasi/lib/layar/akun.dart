import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';
import 'package:url_launcher/url_launcher.dart';

import '../api.dart';
import '../komponen.dart';
import '../sesi.dart';
import '../tema.dart';
import 'ceri.dart';
import 'dompet.dart';
import 'masuk.dart';

class LayarAkun extends StatefulWidget {
  const LayarAkun({super.key});
  @override
  State<LayarAkun> createState() => _LayarAkunState();
}

class _LayarAkunState extends State<LayarAkun> {
  int? saldo;

  @override
  void initState() {
    super.initState();
    _muatSaldo();
  }

  Future<void> _muatSaldo() async {
    final s = context.read<Sesi>();
    if (!s.customer) return;
    try {
      final d = await Api.i.get('dompet');
      if (mounted) setState(() => saldo = (d['tersedia'] as num).toInt());
    } catch (_) {}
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
                Container(
                  padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 8),
                  decoration: BoxDecoration(color: Colors.white, borderRadius: BorderRadius.circular(999)),
                  child: const Text('Isi saldo', style: TextStyle(color: W.navy, fontWeight: FontWeight.w800)),
                ),
              ]),
            ),
          ],
          const JudulBagian('Ruang Ceri'),
          GrupMenu(anak: [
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
          const JudulBagian('Bantuan'),
          GrupMenu(anak: [
            BarisMenu(ikon: Icons.support_agent_rounded, judul: 'Chat Customer Service', ket: 'Lewat WhatsApp', onTap: () => _buka('https://wa.me/6287798344147?text=${Uri.encodeComponent('Halo TemanCerita, saya butuh bantuan dari aplikasi.')}')),
            BarisMenu(ikon: Icons.shield_outlined, judul: 'Kebijakan privasi', onTap: () => _buka('$situs/kebijakan-privasi.php')),
            if (!s.talent) BarisMenu(ikon: Icons.groups_rounded, judul: 'Jadi talent', ket: 'Tarif dan jam aktif kamu yang atur', onTap: () => _buka('$situs/register-talent.php')),
          ]),
          if (s.masuk) ...[
            const JudulBagian('Lainnya'),
            GrupMenu(anak: [
              BarisMenu(ikon: Icons.logout_rounded, judul: 'Keluar', onTap: () => s.keluar()),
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
