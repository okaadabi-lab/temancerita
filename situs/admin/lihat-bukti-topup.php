<?php
/**
 * Menyalurkan bukti isi saldo ke admin yang sudah masuk (30 Nov 2026).
 * Sama seperti lihat-bukti.php untuk order: berkasnya ada di folder
 * berkas-bukti yang ditutup .htaccess, dan setiap pembukaan tercatat.
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/qris.php';
require_once __DIR__ . '/../includes/dompet.php';

$pdo = temancerita_db();
require_admin_login();

$topupId = (int) ($_GET['t'] ?? 0);
$berkas = false;
if (dompet_siap($pdo)) {
    $st = $pdo->prepare('SELECT bukti FROM dompet_topup WHERE id = ? LIMIT 1');
    $st->execute([$topupId]);
    $berkas = $st->fetchColumn();
}

$jalur = $berkas ? bukti_jalur((string) $berkas) : null;
if ($jalur === null) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Bukti untuk isi saldo ini tidak ada.';
    exit;
}

security_log($pdo, 'admin_lihat_bukti', admin_nama_aktif(), 'isi saldo #' . $topupId);

$info = @getimagesize($jalur);
header('Content-Type: ' . ($info['mime'] ?? 'image/jpeg'));
header('Content-Length: ' . (string) filesize($jalur));
header('Cache-Control: private, no-store');
header('X-Robots-Tag: noindex, nofollow');
header('X-Frame-Options: SAMEORIGIN');
readfile($jalur);
