import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';

import '../api.dart';
import '../komponen.dart';
import '../sesi.dart';

/// Minta nomor WhatsApp untuk akun yang belum punya (akun dari Google atau
/// Facebook). Server menahan pesanan sampai nomornya ada, sama seperti
/// website. Mengembalikan true kalau nomor berhasil disimpan.
Future<bool> mintaNomorWa(BuildContext context, {String? alasan}) async {
  final s = context.read<Sesi>();
  final hp = TextEditingController(text: '${s.profil?['hp'] ?? ''}');
  final nama = '${s.profil?['nama'] ?? ''}';
  var sibuk = false;
  final ok = await showDialog<bool>(
    context: context,
    barrierDismissible: false,
    builder: (c) => StatefulBuilder(
      builder: (c, setD) => AlertDialog(
        title: const Text('Nomor WhatsApp kamu'),
        content: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.start, children: [
          Text(alasan ?? 'Satu langkah lagi. Admin memakai nomor ini kalau ada kabar soal pesananmu. Tidak ditampilkan ke talent.'),
          const SizedBox(height: 12),
          TextField(controller: hp, autofocus: true, keyboardType: TextInputType.phone, decoration: const InputDecoration(labelText: 'Nomor WhatsApp', hintText: '08xxxxxxxxxx')),
        ]),
        actions: [
          TextButton(onPressed: sibuk ? null : () => Navigator.pop(c, false), child: const Text('Nanti')),
          FilledButton(
            onPressed: sibuk
                ? null
                : () async {
                    setD(() => sibuk = true);
                    try {
                      final d = await Api.i.patch('customer/profil', {'nama': nama, 'hp': hp.text.trim()});
                      final p = d['profil'];
                      if (p is Map) s.gantiProfil(p.cast<String, dynamic>());
                      if (c.mounted) Navigator.pop(c, true);
                    } catch (e) {
                      if (c.mounted) kabar(c, e);
                      setD(() => sibuk = false);
                    }
                  },
            child: const Text('Simpan'),
          ),
        ],
      ),
    ),
  );
  return ok == true;
}
