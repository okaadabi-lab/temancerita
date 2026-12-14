import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';

import '../api.dart';
import '../sesi.dart';
import '../tema.dart';

/// Gerbang khusus build uji (SITUS bukan website asli).
///
/// Situs uji dijaga kunci. APK uji tidak menyimpan kunci apa pun: penguji
/// mengetiknya sekali, lalu kunci disimpan terenkripsi di HP ini saja dan
/// dikirim lewat header X-TC-Uji-Kunci. Kalau kunci di server diganti, server
/// menjawab 403 dan layar ini muncul lagi.
class GerbangUji extends StatefulWidget {
  const GerbangUji({super.key, required this.anak});
  final Widget anak;

  static const _simpan = FlutterSecureStorage();
  static const _nama = 'kunci_uji';

  static Future<String?> muatKunci() async {
    try {
      final k = await _simpan.read(key: _nama);
      return (k == null || k.isEmpty) ? null : k;
    } catch (_) {
      return null;
    }
  }

  @override
  State<GerbangUji> createState() => _GerbangUjiState();
}

class _GerbangUjiState extends State<GerbangUji> {
  final _isi = TextEditingController();
  bool _cek = false;
  bool _sembunyi = true;
  String? _galat;

  @override
  void initState() {
    super.initState();
    Api.i.saatKunciUjiSalah = _kunciSalah;
  }

  @override
  void dispose() {
    _isi.dispose();
    super.dispose();
  }

  void _kunciSalah() {
    if (Api.i.kunciUji == null) return;
    Api.i.kunciUji = null;
    GerbangUji._simpan.delete(key: GerbangUji._nama).catchError((_) {});
    if (mounted) {
      setState(() => _galat = 'Kunci situs uji sudah tidak berlaku. Masukkan kunci yang baru.');
    }
  }

  Future<void> _masuk() async {
    final kunci = _isi.text.trim();
    if (kunci.isEmpty || _cek) return;
    setState(() {
      _cek = true;
      _galat = null;
    });
    Api.i.kunciUji = kunci;
    try {
      await Api.i.get('talent', {'batas': '1'});
      await GerbangUji._simpan.write(key: GerbangUji._nama, value: kunci);
      if (!mounted) return;
      setState(() => _cek = false);
      context.read<Sesi>().muat();
    } on ApiGalat catch (e) {
      Api.i.kunciUji = null;
      if (!mounted) return;
      setState(() {
        _cek = false;
        _galat = e.status == 403 ? 'Kunci salah. Coba lagi.' : e.pesan;
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    if (Api.i.kunciUji != null) return widget.anak;
    return Scaffold(
      body: SafeArea(
        child: Center(
          child: SingleChildScrollView(
            padding: const EdgeInsets.all(28),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Align(
                  child: Container(
                    padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 6),
                    decoration: BoxDecoration(color: const Color(0xFFF5A524), borderRadius: BorderRadius.circular(999)),
                    child: const Text(
                      'SITUS UJI',
                      style: TextStyle(color: Color(0xFF3A2600), fontWeight: FontWeight.w800, fontSize: 12, letterSpacing: .5),
                    ),
                  ),
                ),
                const SizedBox(height: 20),
                const Text(
                  'Aplikasi versi uji',
                  textAlign: TextAlign.center,
                  style: TextStyle(fontFamily: 'DMSerif', fontSize: 26),
                ),
                const SizedBox(height: 10),
                Text(
                  'Versi ini tersambung ke uji.temanceritaa.com, bukan website asli. Uang dan email di sini tidak sungguhan. '
                  'Masukkan kunci situs uji yang sama dengan kunci di browser.',
                  textAlign: TextAlign.center,
                  style: TextStyle(color: W.teks2, height: 1.5),
                ),
                const SizedBox(height: 24),
                TextField(
                  controller: _isi,
                  obscureText: _sembunyi,
                  autocorrect: false,
                  enableSuggestions: false,
                  textInputAction: TextInputAction.done,
                  onSubmitted: (_) => _masuk(),
                  decoration: InputDecoration(
                    labelText: 'Kunci situs uji',
                    errorText: _galat,
                    suffixIcon: IconButton(
                      tooltip: _sembunyi ? 'Tampilkan kunci' : 'Sembunyikan kunci',
                      icon: Icon(_sembunyi ? Icons.visibility_outlined : Icons.visibility_off_outlined),
                      onPressed: () => setState(() => _sembunyi = !_sembunyi),
                    ),
                  ),
                ),
                const SizedBox(height: 16),
                FilledButton(
                  onPressed: _cek ? null : _masuk,
                  child: _cek
                      ? const SizedBox(width: 20, height: 20, child: CircularProgressIndicator(strokeWidth: 2.4, color: Colors.white))
                      : const Text('Masuk'),
                ),
                const SizedBox(height: 14),
                Text(
                  'Kunci disimpan terenkripsi di HP ini saja.',
                  textAlign: TextAlign.center,
                  style: TextStyle(color: W.teks2, fontSize: 12.5),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}
