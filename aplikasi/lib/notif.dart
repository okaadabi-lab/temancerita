import 'dart:async';

import 'package:firebase_core/firebase_core.dart';
import 'package:firebase_messaging/firebase_messaging.dart';
import 'package:flutter_local_notifications/flutter_local_notifications.dart';
import 'package:material_ui/material_ui.dart';

import 'api.dart';

/// Pesan yang masuk saat aplikasi tertutup. Android sudah menampilkan
/// notifikasinya sendiri; di sini cukup dibiarkan kosong supaya plugin tahu
/// ada penanganan latar belakang.
@pragma('vm:entry-point')
Future<void> notifLatar(RemoteMessage m) async {}

/// Notifikasi HP lewat Firebase Cloud Messaging.
///
/// Tiga saluran: panggilan (penting, berbunyi keras), chat, dan umum. Saat
/// aplikasi terbuka, notifikasi chat hanya ditampilkan kalau ruang chat
/// order itu sedang tidak dibuka, supaya HP tidak berbunyi untuk pesan yang
/// sudah terlihat di layar.
class Notif {
  Notif._();
  static final Notif i = Notif._();

  final _lokal = FlutterLocalNotificationsPlugin();
  bool _firebase = false;
  bool _terdaftar = false;
  StreamSubscription<String>? _dengar;
  String? _terkirim;

  /// Order yang ruang chat-nya sedang terbuka di layar.
  int? chatTerbuka;

  /// Dipanggil saat ada panggilan masuk atau notifikasi diketuk.
  void Function(Map<String, dynamic> data, {required bool diketuk})? saatData;

  static const _saluran = [
    AndroidNotificationChannel('panggilan', 'Panggilan masuk', description: 'Telepon dan video call dari talent atau customer', importance: Importance.max),
    AndroidNotificationChannel('chat', 'Pesan chat', description: 'Pesan baru di sesi', importance: Importance.high),
    AndroidNotificationChannel('umum', 'Info pesanan', description: 'Pembayaran, order baru, dan info akun', importance: Importance.defaultImportance),
  ];

  Future<void> mulai() async {
    try {
      await Firebase.initializeApp();
      _firebase = true;
    } catch (e) {
      debugPrint('Firebase gagal dimulai: $e');
      return;
    }
    FirebaseMessaging.onBackgroundMessage(notifLatar);

    final android = _lokal.resolvePlatformSpecificImplementation<AndroidFlutterLocalNotificationsPlugin>();
    for (final s in _saluran) {
      await android?.createNotificationChannel(s);
    }
    await _lokal.initialize(
      settings: const InitializationSettings(android: AndroidInitializationSettings('ic_notif')),
      onDidReceiveNotificationResponse: (r) {
        final p = r.payload ?? '';
        final bagian = p.split(':');
        if (bagian.length == 2) {
          saatData?.call({'jenis': bagian[0], 'order_id': bagian[1]}, diketuk: true);
        }
      },
    );

    FirebaseMessaging.onMessage.listen((m) {
      final d = m.data;
      final jenis = d['jenis'] ?? '';
      if (jenis == 'panggilan') {
        saatData?.call(d, diketuk: false);
        return;
      }
      if (jenis == 'chat' && '${d['order_id']}' == '$chatTerbuka') return;
      final n = m.notification;
      if (n == null) return;
      final kanal = jenis == 'chat' ? 'chat' : 'umum';
      _lokal.show(
        id: d['order_id'] != null ? int.tryParse('${d['order_id']}') ?? m.hashCode : m.hashCode,
        title: n.title,
        body: n.body,
        payload: '$jenis:${d['order_id'] ?? ''}',
        notificationDetails: NotificationDetails(
          android: AndroidNotificationDetails(
            kanal,
            _saluran.firstWhere((s) => s.id == kanal).name,
            icon: 'ic_notif',
            color: const Color(0xFFF2C14E),
            importance: kanal == 'chat' ? Importance.high : Importance.defaultImportance,
            priority: kanal == 'chat' ? Priority.high : Priority.defaultPriority,
          ),
        ),
      );
    });
    FirebaseMessaging.onMessageOpenedApp.listen((m) => saatData?.call(m.data, diketuk: true));
  }

  /// Notifikasi yang membuka aplikasi dari keadaan tertutup.
  Future<Map<String, dynamic>?> pembuka() async {
    if (!_firebase) return null;
    try {
      final m = await FirebaseMessaging.instance.getInitialMessage();
      return m?.data;
    } catch (_) {
      return null;
    }
  }

  /// Minta izin notifikasi dan daftarkan token HP ini ke akun yang masuk.
  Future<void> daftarkan() async {
    if (!_firebase || _terdaftar) return;
    _terdaftar = true;
    try {
      final fm = FirebaseMessaging.instance;
      await fm.requestPermission();
      _dengar ??= fm.onRegistered.listen(_kirim);
      await fm.register();
      // Cadangan untuk perangkat yang belum memancarkan onRegistered.
      // ignore: deprecated_member_use
      final t = await fm.getToken();
      if (t != null) await _kirim(t);
    } catch (e) {
      _terdaftar = false;
      debugPrint('Token notifikasi gagal: $e');
    }
  }

  void lupakan() => _terdaftar = false;

  Future<void> _kirim(String t) async {
    if (Api.i.token == null || '${Api.i.token}$t' == _terkirim) return;
    try {
      await Api.i.post('auth/push', {'push_token': 'fcm:$t'});
      _terkirim = '${Api.i.token}$t';
    } catch (_) {}
  }
}
