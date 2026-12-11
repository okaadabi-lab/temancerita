<?php
/**
 * Customer memilih (atau membatalkan) bayar pakai saldo untuk satu pesanan
 * (30 Nov 2026). Hanya POST, hanya pemilik pesanan yang sudah masuk.
 * Logikanya di includes/dompet.php.
 */
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/orders.php';
require_once __DIR__ . '/includes/dompet.php';

$pdo = temancerita_db();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('index.php#talents');
}
csrf_require();

$orderId = (int) ($_POST['order_id'] ?? 0);
$kembali = 'pesanan-dibuat.php?id=' . $orderId . '#bayar';
$customer = current_customer($pdo);
if (!dompet_boleh($customer) || $orderId <= 0) {
    flash_set('error', 'Masuk ke akunmu dulu untuk bayar pakai saldo.');
    redirect('masuk.php');
}

if ((string) ($_POST['aksi'] ?? '') === 'batal') {
    $ok = dompet_batal_bayar($pdo, (int) $customer['id'], $orderId);
    flash_set($ok ? 'success' : 'error', $ok ? 'Saldo dilepas lagi. Pilih cara bayar yang lain di bawah.' : 'Saldo untuk pesanan ini sudah dipotong admin, tidak bisa dibatalkan lagi.');
    redirect($kembali);
}

$h = dompet_minta_bayar($pdo, $customer, $orderId);
if ($h['ok']) {
    /* 11 Des 2026: saldo langsung dipotong, tanpa menunggu admin. */
    $potong = dompet_potong($pdo, $orderId, 'otomatis');
    if (!empty($potong['ok'])) {
        flash_set('success', 'Pesanan sudah dibayar pakai saldo dan langsung diteruskan ke talent.');
    } else {
        dompet_batal_bayar($pdo, (int) $customer['id'], $orderId);
        flash_set('error', (string) $potong['error']);
    }
} else {
    flash_set('error', (string) $h['error']);
}
redirect($kembali);
