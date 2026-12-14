import 'package:flutter/services.dart';
import 'package:material_ui/material_ui.dart';

/// Jembatan ke MainActivity untuk layar panggilan (14 Des 2026):
/// jendela kecil (picture-in-picture), mengecil otomatis saat tombol Home
/// ditekan, dan tampil di atas layar kunci selama panggilan.
class Jendela {
  Jendela._();
  static const _ch = MethodChannel('temancerita/jendela');

  /// true selama aplikasi tampil sebagai jendela kecil.
  static final kecil = ValueNotifier<bool>(false);
  static bool _siap = false;

  static void _pasang() {
    if (_siap) return;
    _siap = true;
    _ch.setMethodCallHandler((c) async {
      if (c.method == 'berubah') kecil.value = c.arguments == true;
    });
  }

  static Future<bool> bisa() async {
    _pasang();
    try {
      return await _ch.invokeMethod<bool>('bisa') ?? false;
    } catch (_) {
      return false;
    }
  }

  /// Kecilkan sekarang. Rasio 9:16 untuk video tegak, 3:4 untuk telepon suara.
  static Future<bool> kecilkan({int lebar = 9, int tinggi = 16}) async {
    _pasang();
    try {
      return await _ch.invokeMethod<bool>('jendelaKecil', {'lebar': lebar, 'tinggi': tinggi}) ?? false;
    } catch (_) {
      return false;
    }
  }

  static Future<void> otomatis(bool nyala, {int lebar = 9, int tinggi = 16}) async {
    _pasang();
    try {
      await _ch.invokeMethod('otomatis', {'nyala': nyala, 'lebar': lebar, 'tinggi': tinggi});
    } catch (_) {}
  }

  static Future<void> layarKunci(bool nyala) async {
    try {
      await _ch.invokeMethod('layarKunci', {'nyala': nyala});
    } catch (_) {}
  }
}
