import 'package:flutter/gestures.dart';
import 'package:google_sign_in/google_sign_in.dart';
import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';
import 'package:url_launcher/url_launcher.dart';

import '../api.dart';
import '../komponen.dart';
import '../masuk_apple.dart';
import '../masuk_facebook.dart';
import '../penjaga.dart';
import '../sesi.dart';
import '../tema.dart';
import 'nomor_wa.dart';

/// Client ID Google untuk iPhone. Kosong: tombol Google disembunyikan di iPhone.
const _googleIphone = String.fromEnvironment('GOOGLE_IOS_CLIENT');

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
  /// Centang 18+ dan setuju S&K + Kebijakan Privasi (15 Des 2026).
  bool setuju = false;
  String? sibukSosial; // google | facebook | apple
  bool adaGoogle = false, adaFacebook = false, adaApple = false;
  final nama = TextEditingController(), email = TextEditingController(), hp = TextEditingController(), sandi = TextEditingController();

  @override
  void initState() {
    super.initState();
    InfoServer.i.muat().then((_) {
      if (!mounted) return;
      setState(() {
        adaGoogle = InfoServer.i.googleClient.isNotEmpty && (!tokoApple || _googleIphone.isNotEmpty);
        adaFacebook = facebookDiBuild && InfoServer.i.facebook;
        adaApple = tokoApple && InfoServer.i.apple;
      });
    }, onError: (_) {});
  }

  void _selesai() {
    if (mounted) Navigator.of(context).popUntil((r) => r.isFirst);
  }

  Future<void> _kirim() async {
    final s = context.read<Sesi>();
    if (daftar && !setuju) {
      kabar(context, 'Centang dulu pernyataan 18+ dan persetujuan Syarat & Ketentuan.');
      return;
    }
    setState(() => sibuk = true);
    try {
      if (daftar) {
        await s.daftar(nama.text, email.text, hp.text, sandi.text, setuju: setuju);
      } else {
        await s.masukDengan(email.text, sandi.text, sebagai);
      }
      _selesai();
    } catch (e) {
      if (mounted) kabar(context, e);
    } finally {
      if (mounted) setState(() => sibuk = false);
    }
  }

  /* ── Google & Facebook ─────────────────────────────────────────────── */

  static bool _googleSiap = false;

  /// Ambil ID token Google. Null kalau dibatalkan.
  Future<String?> _tokenGoogle() async {
    final g = GoogleSignIn.instance;
    if (!_googleSiap) {
      await g.initialize(clientId: tokoApple ? _googleIphone : null, serverClientId: InfoServer.i.googleClient);
      _googleSiap = true;
    }
    try {
      final akun = await g.authenticate(scopeHint: const ['email']);
      return akun.authentication.idToken;
    } on GoogleSignInException catch (e) {
      if (e.code == GoogleSignInExceptionCode.canceled || e.code == GoogleSignInExceptionCode.interrupted) return null;
      throw ApiGalat('Google belum bisa dipakai di HP ini (${e.code.name}). Coba masuk pakai email.');
    } finally {
      /* Lepas sambungan di HP supaya lain kali bisa memilih akun Google lain.
         Akun TemanCerita tetap masuk lewat token kita sendiri. */
      try {
        await g.signOut();
      } catch (_) {}
    }
  }

  Future<void> _sosial(String penyedia) async {
    if (sibuk || sibukSosial != null) return;
    setState(() => sibukSosial = penyedia);
    try {
      HasilApple? apple;
      if (penyedia == 'apple') apple = await masukApple();
      final token = switch (penyedia) { 'google' => await _tokenGoogle(), 'apple' => apple?.token, _ => await tokenFacebook() };
      final tambahan = {if (apple != null) 'nonce': apple.nonce, if (apple != null) 'nama': apple.nama};
      if (token == null || token.isEmpty || !mounted) return;
      final s = context.read<Sesi>();
      Map<String, dynamic> d;
      try {
        d = await s.masukSosial(penyedia, token, sebagai, setuju: daftar && setuju, tambahan: tambahan);
      } on ApiGalat catch (e) {
        if (e.kode != 'perlu_setuju' || !mounted) rethrow;
        /* Akun baru: minta persetujuan dulu, lalu kirim ulang token yang sama. */
        if (!await _mintaSetuju() || !mounted) return;
        d = await s.masukSosial(penyedia, token, sebagai, setuju: true, tambahan: tambahan);
      }
      if (!mounted) return;
      if (d['perlu_hp'] == true) await mintaNomorWa(context);
      _selesai();
    } catch (e) {
      if (mounted) kabar(context, e);
    } finally {
      if (mounted) setState(() => sibukSosial = null);
    }
  }

  Future<bool> _mintaSetuju() async {
    var centang = false;
    final ok = await showDialog<bool>(
      context: context,
      builder: (c) => StatefulBuilder(
        builder: (c, setD) => AlertDialog(
          title: const Text('Buat akun baru'),
          content: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.start, children: [
            const Text('Akun TemanCerita untuk email ini belum ada. Sebelum dibuat:'),
            const SizedBox(height: 8),
            _KotakSetuju(nilai: centang, ubah: (v) => setD(() => centang = v)),
          ]),
          actions: [
            TextButton(onPressed: () => Navigator.pop(c, false), child: const Text('Batal')),
            FilledButton(onPressed: centang ? () => Navigator.pop(c, true) : null, child: const Text('Buat akun')),
          ],
        ),
      ),
    );
    return ok == true;
  }

  Widget _tombolSosial({required String penyedia, required String label, required Widget ikon}) {
    final jalan = sibukSosial == penyedia;
    return OutlinedButton(
      onPressed: (sibuk || sibukSosial != null) ? null : () => _sosial(penyedia),
      style: OutlinedButton.styleFrom(
        minimumSize: const Size.fromHeight(50),
        side: const BorderSide(color: W.garis),
        foregroundColor: W.teks,
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(999)),
      ),
      child: Row(mainAxisAlignment: MainAxisAlignment.center, children: [
        jalan ? const SizedBox(width: 20, height: 20, child: CircularProgressIndicator(strokeWidth: 2.2)) : ikon,
        const SizedBox(width: 10),
        Text(label, style: const TextStyle(fontWeight: FontWeight.w700)),
      ]),
    );
  }

  @override
  Widget build(BuildContext context) {
    final adaSosial = adaGoogle || adaFacebook || adaApple;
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
          if (adaSosial) ...[
            if (adaApple) ...[
              _tombolSosial(penyedia: 'apple', label: 'Lanjutkan dengan Apple', ikon: const Icon(Icons.apple_rounded, size: 24)),
              if (adaGoogle || adaFacebook) const SizedBox(height: 10),
            ],
            if (adaGoogle) _tombolSosial(penyedia: 'google', label: 'Lanjutkan dengan Google', ikon: const _IkonGoogle()),
            if (adaGoogle && adaFacebook) const SizedBox(height: 10),
            if (adaFacebook)
              _tombolSosial(penyedia: 'facebook', label: 'Lanjutkan dengan Facebook', ikon: const Icon(Icons.facebook_rounded, color: Color(0xFF1877F2), size: 22)),
            const Padding(
              padding: EdgeInsets.symmetric(vertical: 16),
              child: Row(children: [
                Expanded(child: Divider(color: W.garis)),
                Padding(padding: EdgeInsets.symmetric(horizontal: 12), child: Text('atau pakai email', style: TextStyle(color: W.redup, fontSize: 12.5))),
                Expanded(child: Divider(color: W.garis)),
              ]),
            ),
          ],
          if (daftar) ...[
            TextField(controller: nama, textCapitalization: TextCapitalization.words, decoration: const InputDecoration(labelText: 'Nama panggilan')),
            const SizedBox(height: 12),
            /* App Store: data yang tidak wajib untuk memakai aplikasi tidak diminta. */
            if (!tokoApple) ...[
              TextField(controller: hp, keyboardType: TextInputType.phone, decoration: const InputDecoration(labelText: 'Nomor WhatsApp', hintText: '08xxxxxxxxxx')),
              const SizedBox(height: 12),
            ],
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
          if (daftar) ...[
            const SizedBox(height: 10),
            _KotakSetuju(nilai: setuju, ubah: (v) => setState(() => setuju = v)),
          ],
          const SizedBox(height: 14),
          FilledButton(
            onPressed: sibuk || sibukSosial != null || (daftar && !setuju) ? null : _kirim,
            child: sibuk ? const SizedBox(width: 22, height: 22, child: CircularProgressIndicator(strokeWidth: 2.5, color: W.navy)) : Text(daftar ? 'Daftar' : 'Masuk'),
          ),
          const SizedBox(height: 12),
          TextButton(
            onPressed: () => setState(() => daftar = !daftar),
            child: Text(daftar ? 'Sudah punya akun? Masuk' : 'Belum punya akun? Daftar gratis'),
          ),
        ]),
      ),
    );
  }
}

/// Centang 18+ dengan tautan ke Syarat & Ketentuan dan Kebijakan Privasi.
class _KotakSetuju extends StatefulWidget {
  const _KotakSetuju({required this.nilai, required this.ubah});
  final bool nilai;
  final ValueChanged<bool> ubah;
  @override
  State<_KotakSetuju> createState() => _KotakSetujuState();
}

class _KotakSetujuState extends State<_KotakSetuju> {
  late final _sk = TapGestureRecognizer()..onTap = () => _buka('syarat-ketentuan.php');
  late final _privasi = TapGestureRecognizer()..onTap = () => _buka('kebijakan-privasi.php');

  void _buka(String jalur) => launchUrl(Uri.parse('$situs/$jalur'), mode: LaunchMode.externalApplication);

  @override
  void dispose() {
    _sk.dispose();
    _privasi.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    const tautan = TextStyle(color: W.aksen, fontWeight: FontWeight.w700, decoration: TextDecoration.underline, decorationColor: W.aksen);
    return InkWell(
      borderRadius: BorderRadius.circular(12),
      onTap: () => widget.ubah(!widget.nilai),
      child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Checkbox(value: widget.nilai, onChanged: (v) => widget.ubah(v ?? false)),
        Expanded(
          child: Padding(
            padding: const EdgeInsets.only(top: 12, right: 4),
            child: Text.rich(
              TextSpan(style: const TextStyle(color: W.teks2, fontSize: 13, height: 1.5), children: [
                const TextSpan(text: 'Saya berusia '),
                const TextSpan(text: '18 tahun ke atas', style: TextStyle(fontWeight: FontWeight.w800, color: W.teks)),
                const TextSpan(text: ' dan setuju dengan '),
                TextSpan(text: 'Syarat & Ketentuan', style: tautan, recognizer: _sk),
                const TextSpan(text: ' serta '),
                TextSpan(text: 'Kebijakan Privasi', style: tautan, recognizer: _privasi),
                const TextSpan(text: ' TemanCerita.'),
              ]),
            ),
          ),
        ),
      ]),
    );
  }
}

/// Logo "G" Google empat warna, digambar sendiri supaya tidak butuh aset.
class _IkonGoogle extends StatelessWidget {
  const _IkonGoogle();
  @override
  Widget build(BuildContext context) => const SizedBox(width: 20, height: 20, child: CustomPaint(painter: _LukisG()));
}

class _LukisG extends CustomPainter {
  const _LukisG();
  @override
  void paint(Canvas c, Size s) {
    final r = Rect.fromLTWH(s.width * .1, s.height * .1, s.width * .8, s.height * .8);
    final p = Paint()
      ..style = PaintingStyle.stroke
      ..strokeWidth = s.width * .18;
    const pi = 3.1415926535;
    void busur(Color w, double mulai, double sapu) => c.drawArc(r, mulai, sapu, false, p..color = w);
    busur(const Color(0xFFEA4335), -pi * .78, pi * .52);
    busur(const Color(0xFFFBBC05), -pi * 1.25, pi * .47);
    busur(const Color(0xFF34A853), pi * .25, pi * .5);
    busur(const Color(0xFF4285F4), -pi * .02, pi * .3);
    c.drawLine(Offset(s.width * .5, s.height * .5), Offset(s.width * .9, s.height * .5), p..color = const Color(0xFF4285F4));
  }

  @override
  bool shouldRepaint(covariant CustomPainter o) => false;
}
