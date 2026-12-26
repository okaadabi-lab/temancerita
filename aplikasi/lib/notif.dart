import 'dart:async';
import 'dart:convert';
import 'dart:io';
import 'dart:typed_data';

import 'package:firebase_core/firebase_core.dart';
import 'package:firebase_messaging/firebase_messaging.dart';
import 'package:flutter_local_notifications/flutter_local_notifications.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:material_ui/material_ui.dart';
import 'package:permission_handler/permission_handler.dart';

import 'api.dart';
import 'penjaga.dart';
import 'layar/kunci_uji.dart';

/// Pesan Firebase yang masuk saat aplikasi di belakang atau tertutup.
///
/// Panggilan masuk dikirim server sebagai pesan data saja (token "fcm2:"),
/// jadi di sinilah layar dering dibuat: notifikasi layar penuh yang
/// berbunyi terus dengan tombol Angkat dan Tolak, seperti telepon biasa.
/// Pesan lain (chat, order) masih membawa blok notification dan sudah
/// ditampilkan Android sendiri.
@pragma('vm:entry-point')
Future<void> notifLatar(RemoteMessage m) async {
  final d = m.data;
  final jenis = '${d['jenis'] ?? ''}';
  if (jenis != 'panggilan' && jenis != 'panggilan_batal') return;
  final lokal = FlutterLocalNotificationsPlugin();
  await lokal.initialize(
    settings: const InitializationSettings(android: AndroidInitializationSettings('ic_notif')),
    onDidReceiveBackgroundNotificationResponse: notifAksiLatar,
  );
  await Notif.buatSaluran(lokal);
  if (jenis == 'panggilan') {
    await Notif.tampilDering(lokal, d);
  } else {
    await lokal.cancel(id: Notif.idDering(d['panggilan_id']));
  }
}

/// Tombol "Tolak" di layar dering ditekan saat aplikasi tertutup. Berjalan
/// di isolate terpisah, jadi token dibaca ulang dari penyimpanan aman.
@pragma('vm:entry-point')
Future<void> notifAksiLatar(NotificationResponse r) async {
  if (r.actionId != 'tolak') return;
  final d = Notif.bacaMuatan(r.payload);
  if (d == null) return;
  try {
    Api.i.token ??= await const FlutterSecureStorage().read(key: 'token');
    if (situsUji) Api.i.kunciUji ??= await GerbangUji.muatKunci();
    if (Api.i.token == null) return;
    await Api.i.post('sesi/${d['order_id']}/panggilan/${d['panggilan_id']}/tolak');
  } catch (_) {
    /* Gagal menolak: panggilan tetap berakhir sendiri setelah 45 detik. */
  }
}

/// Notifikasi HP lewat Firebase Cloud Messaging.
///
/// Empat saluran: dering (panggilan masuk, berbunyi terus seperti telepon),
/// panggilan (cadangan untuk server lama), chat, dan umum. Saat aplikasi
/// terbuka, notifikasi chat hanya ditampilkan kalau ruang chat order itu
/// sedang tidak dibuka, supaya HP tidak berbunyi untuk pesan yang sudah
/// terlihat di layar.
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
  /// Dipanggil setiap notifikasi masuk saat aplikasi terbuka: menyegarkan angka di tab.
  void Function()? saatMasuk;

  /// Saluran dering dibuat baru (bukan "panggilan" lama) karena suara dan
  /// getar saluran Android tidak bisa diubah setelah saluran dibuat.
  static const kanalDering = 'dering_v1';
  static const _lamaDering = 45;

  static final _saluran = [
    AndroidNotificationChannel(
      kanalDering,
      'Panggilan masuk (dering)',
      description: 'Telepon dan video call masuk. Berbunyi seperti telepon biasa.',
      importance: Importance.max,
      sound: const UriAndroidNotificationSound('content://settings/system/ringtone'),
      audioAttributesUsage: AudioAttributesUsage.notificationRingtone,
      vibrationPattern: Int64List.fromList([0, 900, 700, 900, 700, 900]),
    ),
    const AndroidNotificationChannel('panggilan', 'Panggilan masuk', description: 'Telepon dan video call dari talent atau customer', importance: Importance.max),
    const AndroidNotificationChannel('chat', 'Pesan chat', description: 'Pesan baru di sesi', importance: Importance.high),
    const AndroidNotificationChannel('umum', 'Info pesanan', description: 'Pembayaran, order baru, dan info akun', importance: Importance.defaultImportance),
  ];

  static Future<void> buatSaluran(FlutterLocalNotificationsPlugin lokal) async {
    final android = lokal.resolvePlatformSpecificImplementation<AndroidFlutterLocalNotificationsPlugin>();
    for (final s in _saluran) {
      await android?.createNotificationChannel(s);
    }
  }

  static int idDering(Object? panggilanId) => 700000 + (int.tryParse('$panggilanId') ?? 0) % 100000;

  static Map<String, dynamic>? bacaMuatan(String? p) {
    if (p == null || !p.startsWith('{')) return null;
    try {
      return (jsonDecode(p) as Map).cast<String, dynamic>();
    } catch (_) {
      return null;
    }
  }

  /// Layar dering: notifikasi layar penuh (muncul di atas aplikasi lain dan
  /// layar kunci), bunyi berulang sampai diangkat, ditolak, atau 45 detik.
  static Future<void> tampilDering(FlutterLocalNotificationsPlugin lokal, Map<String, dynamic> d) async {
    final dibuat = int.tryParse('${d['dibuat'] ?? ''}');
    final kini = DateTime.now().millisecondsSinceEpoch ~/ 1000;
    final sisa = dibuat == null ? _lamaDering : _lamaDering - (kini - dibuat);
    if (sisa <= 3) return; // pesan terlambat sampai, panggilannya sudah lewat
    final video = '${d['jenis_panggilan']}' == 'video';
    final muatan = jsonEncode({
      'jenis': 'panggilan',
      'order_id': '${d['order_id']}',
      'panggilan_id': '${d['panggilan_id']}',
      'jenis_panggilan': '${d['jenis_panggilan']}',
    });
    await lokal.show(
      id: idDering(d['panggilan_id']),
      title: '${d['nama'] ?? d['judul'] ?? 'TemanCerita'}',
      body: video ? 'Video call masuk…' : 'Telepon masuk…',
      payload: muatan,
      notificationDetails: NotificationDetails(
        android: AndroidNotificationDetails(
          kanalDering,
          'Panggilan masuk (dering)',
          icon: 'ic_notif',
          color: const Color(0xFF2FB872),
          importance: Importance.max,
          priority: Priority.max,
          category: AndroidNotificationCategory.call,
          fullScreenIntent: true,
          ongoing: true,
          autoCancel: false,
          visibility: NotificationVisibility.public,
          timeoutAfter: sisa * 1000,
          audioAttributesUsage: AudioAttributesUsage.notificationRingtone,
          // FLAG_INSISTENT: bunyi diulang terus sampai notifikasi ditutup.
          additionalFlags: Int32List.fromList([4]),
          actions: const [
            AndroidNotificationAction('tolak', 'Tolak', titleColor: Color(0xFFE5484D), cancelNotification: true),
            AndroidNotificationAction('angkat', 'Angkat', titleColor: Color(0xFF2FB872), showsUserInterface: true, cancelNotification: true),
          ],
        ),
      ),
    );
  }

  Future<void> hapusDering(int panggilanId) async {
    try {
      await _lokal.cancel(id: idDering(panggilanId));
    } catch (_) {}
  }

  /// Jawaban dari notifikasi yang diketuk saat aplikasi hidup.
  void _jawaban(NotificationResponse r) {
    final d = bacaMuatan(r.payload);
    if (d != null) {
      if (r.actionId == 'tolak') {
        Api.i.post('sesi/${d['order_id']}/panggilan/${d['panggilan_id']}/tolak').catchError((_) => <String, dynamic>{});
        return;
      }
      saatData?.call({...d, if (r.actionId == 'angkat') 'aksi': 'angkat'}, diketuk: true);
      return;
    }
    final bagian = (r.payload ?? '').split(':');
    if (bagian.length == 2) {
      saatData?.call({'jenis': bagian[0], 'order_id': bagian[1]}, diketuk: true);
    }
  }

  Future<void> mulai() async {
    try {
      await Firebase.initializeApp();
      _firebase = true;
    } catch (e) {
      debugPrint('Firebase gagal dimulai: $e');
      return;
    }
    FirebaseMessaging.onBackgroundMessage(notifLatar);

    await buatSaluran(_lokal);
    await _lokal.initialize(
      settings: const InitializationSettings(
        android: AndroidInitializationSettings('ic_notif'),
        /* Izin iPhone diminta setelah masuk (daftarkan), bukan saat dibuka. */
        iOS: DarwinInitializationSettings(requestAlertPermission: false, requestBadgePermission: false, requestSoundPermission: false),
      ),
      onDidReceiveNotificationResponse: _jawaban,
      onDidReceiveBackgroundNotificationResponse: notifAksiLatar,
    );

    FirebaseMessaging.onMessage.listen((m) {
      final d = m.data;
      saatMasuk?.call();
      final jenis = d['jenis'] ?? '';
      if (jenis == 'panggilan') {
        saatData?.call(d, diketuk: false);
        return;
      }
      if (jenis == 'panggilan_batal') {
        hapusDering(int.tryParse('${d['panggilan_id']}') ?? 0);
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
          iOS: const DarwinNotificationDetails(),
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

  /// Notifikasi yang membuka aplikasi dari keadaan tertutup: layar dering
  /// (Angkat / diketuk / layar penuh) atau notifikasi Firebase biasa.
  Future<Map<String, dynamic>?> pembuka() async {
    if (!_firebase) return null;
    try {
      final l = await _lokal.getNotificationAppLaunchDetails();
      final r = l?.notificationResponse;
      if (l?.didNotificationLaunchApp == true && r != null) {
        final d = bacaMuatan(r.payload);
        if (d != null && r.actionId != 'tolak') return {...d, if (r.actionId == 'angkat') 'aksi': 'angkat'};
      }
      final m = await FirebaseMessaging.instance.getInitialMessage();
      return m?.data;
    } catch (_) {
      return null;
    }
  }

  /// Galat terakhir saat mendaftarkan HP ke notifikasi (untuk menu Tes).
  String? galatDaftar;

  /// Minta izin notifikasi dan daftarkan token FCM HP ini ke akun yang masuk.
  ///
  /// 23 Des 2026: dulu memakai register()/onRegistered, yang memberi
  /// Firebase Installation ID (FID), bukan token FCM. FID tidak bisa dipakai
  /// server (API HTTP v1 butuh token FCM), dan kalau register() gagal,
  /// getToken() tidak pernah dipanggil. Akibatnya tidak ada satu HP pun yang
  /// tersimpan tokennya. Sekarang langsung getToken() + onTokenRefresh.
  Future<void> daftarkan() async {
    if (!_firebase) {
      galatDaftar = 'Layanan notifikasi (Firebase) gagal dimulai di HP ini.';
      return;
    }
    if (_terdaftar) return;
    _terdaftar = true;
    try {
      final fm = FirebaseMessaging.instance;
      await fm.requestPermission();
      // ignore: deprecated_member_use
      _dengar ??= fm.onTokenRefresh.listen((t) => _kirim(t).catchError((_) {}));
      // ignore: deprecated_member_use
      final t = await fm.getToken().timeout(const Duration(seconds: 20));
      if (t == null || t.isEmpty) throw StateError('Token notifikasi kosong');
      await _kirim(t);
      galatDaftar = null;
    } catch (e, st) {
      _terdaftar = false;
      galatDaftar = '$e';
      debugPrint('Token notifikasi gagal: $e');
      Penjaga.i.lapor(StateError('Daftar notifikasi gagal: $e'), st);
    }
  }

  void lupakan() => _terdaftar = false;

  /// "fcm2:" memberi tahu server bahwa aplikasi ini bisa membuat layar
  /// dering sendiri, jadi panggilan dikirim sebagai pesan data.
  /// Melempar galat kalau server menolak, supaya menu Tes bisa menampilkannya.
  Future<void> _kirim(String t) async {
    if (Api.i.token == null || '${Api.i.token}$t' == _terkirim) return;
    await Api.i.post('auth/push', {'push_token': '${Platform.isIOS ? 'ios' : 'fcm2'}:$t'});
    _terkirim = '${Api.i.token}$t';
  }

  /* ── Pemeriksaan untuk menu "Tes notifikasi" ── */

  AndroidFlutterLocalNotificationsPlugin? get _android => _lokal.resolvePlatformSpecificImplementation<AndroidFlutterLocalNotificationsPlugin>();

  Future<bool> notifDiizinkan() async =>
      Platform.isIOS ? await Permission.notification.isGranted : await _android?.areNotificationsEnabled() ?? true;

  Future<void> bukaPengaturanNotif() async => Platform.isIOS ? await openAppSettings() : await _android?.openAppNotificationSettings();

  /// Android 14 ke atas: izin menampilkan panggilan di layar penuh.
  /// true = sudah diizinkan (atau tidak perlu di Android versi ini).
  Future<bool> mintaLayarPenuh() async {
    try {
      return await _android?.requestFullScreenIntentPermission() ?? true;
    } catch (_) {
      return true;
    }
  }

  /// Daftar ulang token lalu minta server mengirim notifikasi uji.
  Future<Map<String, dynamic>> tes() async {
    _terdaftar = false;
    _terkirim = null;
    await daftarkan();
    if (galatDaftar != null) {
      return {'token': false, 'terkirim': false, 'pesan': 'HP ini gagal mendaftar notifikasi: $galatDaftar. ${Platform.isIOS ? 'Pastikan internet aktif dan notifikasi diizinkan' : 'Pastikan internet aktif dan Google Play Services ter-update'}, lalu tutup dan buka lagi aplikasinya.'};
    }
    return Api.i.post('auth/push/tes');
  }
}
