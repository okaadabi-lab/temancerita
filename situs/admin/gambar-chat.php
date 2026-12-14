<?php
/**
 * Admin - Tampilkan gambar dari chat untuk pemeriksaan laporan (14 Des 2026).
 *
 * Aturannya sama dengan isi percakapan di laporan.php: gambar hanya bisa
 * dibuka oleh admin yang baru saja (15 menit terakhir) menekan "Buka
 * percakapan" di kasus itu dengan alasan tercatat, dan hanya gambar dari
 * order kasus tersebut.
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin.php';
require_once __DIR__ . '/../includes/laporan.php';
require_once __DIR__ . '/../includes/sesi.php';

$pdo = temancerita_db();
require_admin_login();
$saya = admin_nama_aktif();
$kasusId = (int) ($_GET['k'] ?? 0);
$pesanId = (int) ($_GET['p'] ?? 0);

$tolak = static function (): void {
    http_response_code(404);
    exit('Gambar tidak ditemukan.');
};

$st = $pdo->prepare('SELECT order_id FROM laporan_kasus WHERE id = ?');
$st->execute([$kasusId]);
$orderId = (int) $st->fetchColumn();
if ($orderId <= 0) {
    $tolak();
}
$st = $pdo->prepare('SELECT aksi, admin, created_at FROM laporan_audit WHERE kasus_id = ? ORDER BY id DESC LIMIT 1');
$st->execute([$kasusId]);
$akhir = $st->fetch(PDO::FETCH_ASSOC);
if (!$akhir || $akhir['aksi'] !== 'buka_percakapan' || $akhir['admin'] !== $saya || strtotime((string) $akhir['created_at']) < time() - 900) {
    http_response_code(403);
    exit('Buka percakapan dulu dari halaman laporan.');
}
$st = $pdo->prepare("SELECT berkas FROM chat_pesan WHERE id = ? AND order_id = ? AND jenis = 'gambar' LIMIT 1");
$st->execute([$pesanId, $orderId]);
$nama = (string) $st->fetchColumn();
$jalur = sesi_folder_gambar() . '/' . basename($nama);
if ($nama === '' || !is_file($jalur)) {
    $tolak();
}
header('Content-Type: image/jpeg');
header('Content-Length: ' . filesize($jalur));
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
readfile($jalur);
