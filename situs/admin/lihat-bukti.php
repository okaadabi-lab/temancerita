<?php
/**
 * Menyalurkan bukti bayar QRIS ke admin yang sudah masuk. Satu-satunya pintu
 * ke folder berkas-bukti, yang ditutup rapat .htaccess.
 *
 * Pemilik dan staf boleh membuka, karena staf yang mengonfirmasi pembayaran.
 * HRD tidak (halaman ini tidak ada di daftar halaman HRD, jadi
 * require_admin_login() sudah mengalihkannya). Setiap pembukaan tercatat.
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/qris.php';

$pdo = temancerita_db();
require_admin_login();

$orderId = (int) ($_GET['o'] ?? 0);
$st = $pdo->prepare('SELECT bukti_bayar FROM orders WHERE id = ? LIMIT 1');
$st->execute([$orderId]);
$berkas = $st->fetchColumn();

$jalur = $berkas ? bukti_jalur((string) $berkas) : null;
if ($jalur === null) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Bukti bayar untuk order ini tidak ada.';
    exit;
}

security_log($pdo, 'admin_lihat_bukti', admin_nama_aktif(), 'order #' . $orderId);

$info = @getimagesize($jalur);
header('Content-Type: ' . ($info['mime'] ?? 'image/jpeg'));
header('Content-Length: ' . (string) filesize($jalur));
header('Cache-Control: private, no-store');
header('X-Robots-Tag: noindex, nofollow');
header('X-Frame-Options: SAMEORIGIN');
readfile($jalur);
