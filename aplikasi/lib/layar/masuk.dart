import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';
import 'package:url_launcher/url_launcher.dart';

import '../api.dart';
import '../komponen.dart';
import '../sesi.dart';
import '../tema.dart';

class LayarMasuk extends StatefulWidget {
  const LayarMasuk({super.key, this.alasan});
  final String? alasan;
  @override
  State<LayarMasuk> createState() => _LayarMasukState();
}

class _LayarMasukState extends State<LayarMasuk> {
  bool daftar = false;
  String sebagai = 'customer';
  bool sibuk = false, lihat = false;
  final nama = TextEditingController(), email = TextEditingController(), hp = TextEditingController(), sandi = TextEditingController();

  Future<void> _kirim() async {
    final s = context.read<Sesi>();
    setState(() => sibuk = true);
    try {
      if (daftar) {
        await s.daftar(nama.text, email.text, hp.text, sandi.text);
      } else {
        await s.masukDengan(email.text, sandi.text, sebagai);
      }
      if (mounted) Navigator.of(context).popUntil((r) => r.isFirst);
    } catch (e) {
      if (mounted) kabar(context, e);
    } finally {
      if (mounted) setState(() => sibuk = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(),
      body: SafeArea(
        child: ListView(padding: const EdgeInsets.fromLTRB(24, 0, 24, 32), children: [
          Image.asset('assets/img/ceri-melambai.webp', height: 110),
          const SizedBox(height: 10),
          Text(daftar ? 'Buat akun gratis' : 'Masuk ke TemanCerita', textAlign: TextAlign.center, style: judul),
          const SizedBox(height: 6),
          Text(widget.alasan ?? (daftar ? 'Riwayat pesanan, Dompet Saldo, dan potongan level tersimpan di akunmu.' : 'Senang ketemu lagi.'), textAlign: TextAlign.center, style: subjudul),
          const SizedBox(height: 22),
          if (!daftar)
            SegmentedButton<String>(
              segments: const [ButtonSegment(value: 'customer', label: Text('Customer')), ButtonSegment(value: 'talent', label: Text('Talent'))],
              selected: {sebagai},
              onSelectionChanged: (v) => setState(() => sebagai = v.first),
              style: ButtonStyle(
                backgroundColor: WidgetStateProperty.resolveWith((s) => s.contains(WidgetState.selected) ? Colors.white : W.permukaan),
                foregroundColor: WidgetStateProperty.resolveWith((s) => s.contains(WidgetState.selected) ? W.navy : W.teks2),
                side: const WidgetStatePropertyAll(BorderSide(color: W.garis)),
              ),
            ),
          if (!daftar) const SizedBox(height: 16),
          if (daftar) ...[
            TextField(controller: nama, textCapitalization: TextCapitalization.words, decoration: const InputDecoration(labelText: 'Nama panggilan')),
            const SizedBox(height: 12),
            TextField(controller: hp, keyboardType: TextInputType.phone, decoration: const InputDecoration(labelText: 'Nomor WhatsApp', hintText: '08xxxxxxxxxx')),
            const SizedBox(height: 12),
          ],
          TextField(controller: email, keyboardType: TextInputType.emailAddress, autofillHints: const [AutofillHints.email], decoration: const InputDecoration(labelText: 'Email')),
          const SizedBox(height: 12),
          TextField(
            controller: sandi,
            obscureText: !lihat,
            autofillHints: const [AutofillHints.password],
            decoration: InputDecoration(
              labelText: 'Kata sandi',
              suffixIcon: IconButton(icon: Icon(lihat ? Icons.visibility_off_rounded : Icons.visibility_rounded, color: W.redup), onPressed: () => setState(() => lihat = !lihat)),
            ),
            onSubmitted: (_) => _kirim(),
          ),
          if (!daftar)
            Align(
              alignment: Alignment.centerRight,
              child: TextButton(onPressed: () => launchUrl(Uri.parse('$situs/forgot-password.php?role=$sebagai'), mode: LaunchMode.externalApplication), child: const Text('Lupa kata sandi?')),
            ),
          const SizedBox(height: 14),
          FilledButton(
            onPressed: sibuk ? null : _kirim,
            child: sibuk ? const SizedBox(width: 22, height: 22, child: CircularProgressIndicator(strokeWidth: 2.5, color: W.navy)) : Text(daftar ? 'Daftar' : 'Masuk'),
          ),
          const SizedBox(height: 12),
          TextButton(
            onPressed: () => setState(() => daftar = !daftar),
            child: Text(daftar ? 'Sudah punya akun? Masuk' : 'Belum punya akun? Daftar gratis'),
          ),
          if (daftar)
            const Padding(
              padding: EdgeInsets.only(top: 6),
              child: Text('Dengan mendaftar kamu setuju dengan aturan main dan kebijakan privasi TemanCerita. Layanan ini untuk 18 tahun ke atas.', textAlign: TextAlign.center, style: TextStyle(color: W.redup, fontSize: 12)),
            ),
        ]),
      ),
    );
  }
}
