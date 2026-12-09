<?php
/**
 * Menyalurkan foto KTP ke admin yang sudah login. Satu-satunya pintu ke folder
 * berkas-identitas, karena foldernya sendiri ditutup rapat oleh .htaccess.
 *
 * Tidak ada cache, tidak boleh diindeks, dan tidak bisa dibuka lewat iframe
 * situs lain. Setiap pembukaan dicatat ke log keamanan supaya ada jejak siapa
 * melihat KTP siapa.
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin.php';
require_once __DIR__ . '/../includes/identitas.php';

$pdo = temancerita_db();
require_admin_login();
require_admin_identitas();

$talentId = (int) ($_GET['t'] ?? 0);
$s = $pdo->prepare('SELECT name, ktp_berkas, ktp_status FROM talents WHERE id = ?');
$s->execute([$talentId]);
$talent = $s->fetch(PDO::FETCH_ASSOC);

if (!$talent || !$talent['ktp_berkas']) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Berkas tidak ada.';
    exit;
}

$jalur = ktp_jalur((string) $talent['ktp_berkas']);
if ($jalur === null) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Berkasnya sudah tidak ada di server.';
    exit;
}

// Jejak: siapa membuka KTP siapa, dan kapan.
ktp_catat_akses($pdo, $talentId, admin_nama_aktif(), 'lihat');

$tipe = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];
$ext = strtolower(pathinfo($jalur, PATHINFO_EXTENSION));

header('Content-Type: ' . ($tipe[$ext] ?? 'application/octet-stream'));
header('Content-Length: ' . (string) filesize($jalur));
header('Content-Disposition: inline; filename="ktp-talent-' . $talentId . '.' . $ext . '"');
header('Cache-Control: no-store, no-cache, must-revalidate, private');
header('Pragma: no-cache');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
readfile($jalur);
