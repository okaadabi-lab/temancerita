<?php
/**
 * Customer memberi tip atau memperpanjang sesi dari dashboard web
 * (12 Des 2026). Hanya POST. Dibayar dari Dompet Saldo, langsung berlaku.
 * Logikanya di includes/tambahan.php.
 */
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/security.php';
require_once __DIR__ . '/includes/tambahan.php';

$pdo = temancerita_db();
$kembali = 'dashboard-customer.php#order';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect($kembali);
}
csrf_require();

$customer = current_customer($pdo);
if (!dompet_boleh($customer)) {
    flash_set('error', 'Masuk ke akunmu dulu ya.');
    redirect('masuk.php');
}
if (ip_throttle_exceeded($pdo, 'tambahan_web', 20, 600)) {
    flash_set('error', 'Terlalu sering. Coba lagi beberapa menit lagi.');
    redirect($kembali);
}
ip_throttle_hit($pdo, 'tambahan_web');

$orderId = (int) ($_POST['order_id'] ?? 0);
$aksi = (string) ($_POST['aksi'] ?? '');
$cid = (int) $customer['id'];

if ($aksi === 'perpanjang') {
    $menit = (int) ($_POST['menit'] ?? 0);
    $h = tambahan_perpanjang($pdo, $cid, $orderId, $menit);
    flash_set($h['ok'] ? 'success' : 'error', $h['ok']
        ? 'Sesi #' . $orderId . ' diperpanjang ' . $menit . ' menit (' . format_rupiah((int) $h['jumlah']) . ' dari saldo). Berakhir pukul ' . date('H:i', strtotime((string) $h['berakhir'])) . '.'
        : (string) $h['error']);
} elseif ($aksi === 'tip') {
    $jumlah = (int) ($_POST['jumlah'] ?? 0);
    if ($jumlah <= 0) {
        $jumlah = (int) preg_replace('/\D/', '', (string) ($_POST['jumlah_lain'] ?? ''));
    }
    $h = tambahan_tip($pdo, $cid, $orderId, $jumlah, (string) ($_POST['pesan'] ?? ''));
    flash_set($h['ok'] ? 'success' : 'error', $h['ok']
        ? 'Tip ' . format_rupiah($jumlah) . ' terkirim. Terima kasih sudah mengapresiasi talent!'
        : (string) $h['error']);
} else {
    flash_set('error', 'Aksi tidak dikenal.');
}
redirect($kembali);
