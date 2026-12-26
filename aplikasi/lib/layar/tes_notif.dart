import 'package:material_ui/material_ui.dart';

import '../api.dart';
import '../komponen.dart';
import '../notif.dart';
import '../tema.dart';

/// Menu Akun → "Tes notifikasi & panggilan" (14 Des 2026).
///
/// Memisahkan dua sumber masalah: server (HP belum terdaftar, Firebase
/// menolak) dan pengaturan HP (izin notifikasi, layar penuh, penghemat
/// baterai yang mematikan aplikasi di belakang).
class LayarTesNotif extends StatefulWidget {
  const LayarTesNotif({super.key});
  @override
  State<LayarTesNotif> createState() => _LayarTesNotifState();
}

class _LayarTesNotifState extends State<LayarTesNotif> {
  bool? izin;
  bool sibuk = false;
  String? hasil;
  bool? berhasil;
  bool? layarPenuh;

  @override
  void initState() {
    super.initState();
    _cekIzin();
  }

  Future<void> _cekIzin() async {
    final ok = await Notif.i.notifDiizinkan();
    if (mounted) setState(() => izin = ok);
  }

  Future<void> _tes() async {
    setState(() {
      sibuk = true;
      hasil = null;
    });
    try {
      final d = await Notif.i.tes();
      berhasil = d['terkirim'] == true;
      hasil = '${d['pesan']}';
    } catch (e) {
      berhasil = false;
      hasil = e is ApiGalat ? e.pesan : '$e';
    }
    if (mounted) setState(() => sibuk = false);
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Tes notifikasi')),
      body: ListView(padding: const EdgeInsets.fromLTRB(16, 8, 16, 28), children: [
        Kartu(
          child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
            const Text('1. Kirim notifikasi uji', style: TextStyle(fontWeight: FontWeight.w800, fontSize: 16)),
            const SizedBox(height: 6),
            const Text('Tekan tombol, lalu langsung pindah ke aplikasi lain atau kunci layar. Notifikasi harus muncul dalam 10 detik.', style: subjudul),
            const SizedBox(height: 12),
            FilledButton.icon(
              onPressed: sibuk ? null : _tes,
              icon: sibuk ? const SizedBox(width: 18, height: 18, child: CircularProgressIndicator(strokeWidth: 2.4)) : const Icon(Icons.notifications_active_rounded),
              label: const Text('Kirim notifikasi uji'),
            ),
            if (hasil != null) ...[
              const SizedBox(height: 10),
              Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Icon(berhasil == true ? Icons.check_circle_rounded : Icons.error_rounded, color: berhasil == true ? const Color(0xFF2FB872) : const Color(0xFFE5484D), size: 20),
                const SizedBox(width: 8),
                Expanded(child: Text(hasil!, style: const TextStyle(height: 1.4))),
              ]),
            ],
          ]),
        ),
        const SizedBox(height: 12),
        Kartu(
          child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
            const Text('2. Izin di HP ini', style: TextStyle(fontWeight: FontWeight.w800, fontSize: 16)),
            const SizedBox(height: 8),
            ListTile(
              contentPadding: EdgeInsets.zero,
              leading: Icon(izin == false ? Icons.notifications_off_rounded : Icons.notifications_rounded, color: izin == false ? const Color(0xFFE5484D) : W.emas),
              title: Text(izin == null ? 'Memeriksa izin notifikasi…' : (izin! ? 'Notifikasi diizinkan' : 'Notifikasi dimatikan')),
              subtitle: const Text(tokoApple ? 'Suara dan spanduk notifikasi perlu menyala.' : 'Pastikan "Panggilan masuk (dering)" juga menyala.', style: subjudul),
              trailing: TextButton(
                onPressed: () async {
                  await Notif.i.bukaPengaturanNotif();
                  _cekIzin();
                },
                child: const Text('Atur'),
              ),
            ),
            if (!tokoApple) ListTile(
              contentPadding: EdgeInsets.zero,
              leading: const Icon(Icons.fullscreen_rounded, color: W.emas),
              title: const Text('Panggilan layar penuh'),
              subtitle: Text(
                layarPenuh == true
                    ? 'Sudah diizinkan (di Android 13 ke bawah izin ini otomatis aktif).'
                    : 'Android 14 ke atas: izinkan supaya panggilan muncul di atas aplikasi lain dan layar kunci.',
                style: subjudul,
              ),
              trailing: layarPenuh == true
                  ? const Padding(padding: EdgeInsets.only(right: 8), child: Icon(Icons.check_circle_rounded, color: Color(0xFF2FB872)))
                  : TextButton(
                      onPressed: () async {
                        final ok = await Notif.i.mintaLayarPenuh();
                        if (mounted) setState(() => layarPenuh = ok);
                      },
                      child: const Text('Izinkan'),
                    ),
            ),
          ]),
        ),
        const SizedBox(height: 12),
        const Kartu(
          child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
            Text('3. Kalau tetap tidak muncul', style: TextStyle(fontWeight: FontWeight.w800, fontSize: 16)),
            SizedBox(height: 6),
            Text(
              tokoApple
                  ? 'Buka Pengaturan iPhone → Notifikasi → TemanCerita, lalu nyalakan Izinkan Notifikasi, Suara, dan Notifikasi Sensitif Waktu. '
                        'Kalau mode Fokus atau Jangan Ganggu sedang menyala, izinkan TemanCerita di sana juga.'
                  : 'Beberapa HP (Xiaomi, Oppo, Vivo, Realme, Infinix) mematikan aplikasi di belakang untuk menghemat baterai. '
              'Buka Pengaturan HP → Aplikasi → TemanCerita, lalu:\n'
              '• Baterai: pilih "Tanpa batasan" / "Tidak dibatasi"\n'
              '• Mulai otomatis (Autostart): nyalakan\n'
              '• Tampilkan di atas aplikasi lain / Jendela pop-up: izinkan\n'
              'Setelah itu tutup aplikasi, buka lagi, dan ulangi tes.',
              style: TextStyle(height: 1.5),
            ),
          ]),
        ),
      ]),
    );
  }
}
