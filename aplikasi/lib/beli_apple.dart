import 'dart:async';
import 'dart:io';

import 'package:flutter/foundation.dart';
import 'package:in_app_purchase_platform_interface/in_app_purchase_platform_interface.dart';
import 'package:in_app_purchase_storekit/in_app_purchase_storekit.dart';

import 'api.dart';

/// Satu pilihan isi saldo: harga dari App Store, saldo dari server kita.
class PaketSaldo {
  const PaketSaldo(this.produk, this.saldo);
  final ProductDetails produk;
  final int saldo;
}

/// Isi saldo lewat App Store (27 Des 2026).
///
/// Transaksi baru ditutup SETELAH server mencatat saldonya. Kalau internet
/// putus di tengah jalan, StoreKit mengirim transaksi itu lagi saat aplikasi
/// dibuka, dan server hanya menghitungnya sekali. Jadi pembeli tidak pernah
/// kehilangan uang karena aplikasi tertutup.
class BeliApple {
  BeliApple._();
  static final BeliApple i = BeliApple._();

  StreamSubscription<List<PurchaseDetails>>? _dengar;

  /// true selama ada pembelian yang sedang diproses.
  final sibuk = ValueNotifier<bool>(false);

  /// Dipanggil setelah server menambah saldo (isi: jawaban GET /dompet).
  void Function(Map<String, dynamic> dompet)? saatMasuk;
  void Function(String pesan)? saatPesan;

  InAppPurchasePlatform get _toko => InAppPurchasePlatform.instance;

  /// Mulai mendengarkan transaksi. Dipanggil saat customer sudah masuk.
  void mulai() {
    if (!tokoApple || !Platform.isIOS || _dengar != null) return;
    InAppPurchaseStoreKitPlatform.registerPlatform();
    _dengar = _toko.purchaseStream.listen((l) async {
      for (final p in l) {
        await _olah(p);
      }
    }, onError: (_) => sibuk.value = false);
  }

  /// Berhenti saat keluar akun, supaya transaksi tertunda tidak dikirim atas
  /// nama akun lain. Didengarkan lagi setelah masuk.
  Future<void> berhenti() async {
    await _dengar?.cancel();
    _dengar = null;
    sibuk.value = false;
  }

  Future<List<PaketSaldo>> paket(List<Map<String, dynamic>> daftar) async {
    mulai();
    if (!await _toko.isAvailable()) return const [];
    final saldo = {for (final d in daftar) '${d['id']}': (d['saldo'] as num).toInt()};
    final r = await _toko.queryProductDetails(saldo.keys.toSet());
    return [for (final p in r.productDetails) PaketSaldo(p, saldo[p.id] ?? 0)]..sort((a, b) => a.saldo.compareTo(b.saldo));
  }

  Future<void> beli(PaketSaldo p, String akun) async {
    if (sibuk.value) return;
    sibuk.value = true;
    try {
      await _toko.buyConsumable(purchaseParam: PurchaseParam(productDetails: p.produk, applicationUserName: akun));
    } catch (_) {
      sibuk.value = false;
      throw ApiGalat('App Store belum bisa dibuka. Coba lagi sebentar lagi.');
    }
  }

  Future<void> _olah(PurchaseDetails p) async {
    switch (p.status) {
      case PurchaseStatus.pending:
        sibuk.value = false;
        saatPesan?.call('Pembelian menunggu persetujuan. Saldo masuk otomatis setelah disetujui.');
      case PurchaseStatus.canceled:
        sibuk.value = false;
        await _tutup(p);
      case PurchaseStatus.error:
        sibuk.value = false;
        saatPesan?.call('Pembelian tidak berhasil. Kamu tidak dikenai biaya.');
        await _tutup(p);
      case PurchaseStatus.purchased:
      case PurchaseStatus.restored:
        try {
          final d = await Api.i.post('dompet/apple', {'transaksi': p.verificationData.serverVerificationData});
          await _tutup(p);
          saatMasuk?.call(d);
        } on ApiGalat catch (e) {
          /* Tidak ditutup: dikirim ulang saat aplikasi dibuka lagi. */
          saatPesan?.call(e.status == 0 || e.status >= 500 ? 'Pembelian berhasil, tapi saldonya belum tercatat. Buka lagi aplikasi saat internet stabil, saldo masuk otomatis.' : e.pesan);
        } finally {
          sibuk.value = false;
        }
    }
  }

  Future<void> _tutup(PurchaseDetails p) async {
    if (!p.pendingCompletePurchase) return;
    try {
      await _toko.completePurchase(p);
    } catch (_) {}
  }
}
