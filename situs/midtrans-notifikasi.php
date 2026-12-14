<?php
/**
 * Penerima notifikasi pembayaran Midtrans (HTTP Notification URL).
 * Pasang alamat ini di dashboard Midtrans > Settings > Payment > Notification URL:
 *   https://temanceritaa.com/midtrans-notifikasi.php       (akun produksi)
 *   https://uji.temanceritaa.com/midtrans-notifikasi.php   (akun sandbox)
 *
 * Isinya tidak pernah dipercaya begitu saja: tanda tangan diperiksa, lalu
 * status ditanyakan ulang ke Midtrans sebelum order ditandai dibayar.
 */
declare(strict_types=1);

require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/midtrans.php';

header('Content-Type: application/json; charset=utf-8');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    echo '{"ok":false}';
    exit;
}
$isi = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($isi)) {
    http_response_code(400);
    echo '{"ok":false}';
    exit;
}
try {
    $kode = midtrans_proses_notifikasi(temancerita_db(), $isi);
} catch (Throwable $e) {
    error_log('[midtrans-notifikasi] ' . $e->getMessage());
    $kode = 500;
}
http_response_code($kode);
echo json_encode(['ok' => $kode === 200]);
