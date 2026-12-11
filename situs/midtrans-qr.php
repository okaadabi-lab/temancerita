<?php
/**
 * Gambar QRIS Midtrans untuk satu pesanan (?jenis=order&id=) atau isi saldo
 * (?jenis=topup&id=), hanya untuk pemiliknya (customer masuk atau tamu dari
 * browser yang sama). Dengan ?status=1 menjawab JSON status bayar, dipakai
 * halaman bayar untuk memuat ulang dirinya begitu pembayaran masuk.
 */
declare(strict_types=1);

require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/midtrans.php';

$pdo = temancerita_db();
$jenis = ($_GET['jenis'] ?? '') === 'topup' ? 'topup' : 'order';
$id = (int) ($_GET['id'] ?? 0);
$cid = (int) ($_SESSION['customer_id'] ?? 0) ?: (int) ($_SESSION['tamu_customer_id'] ?? 0);

$tolak = static function (int $kode = 404): void {
    http_response_code($kode);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Tidak ditemukan.';
    exit;
};
if ($id <= 0 || $cid <= 0 || !midtrans_aktif($pdo)) {
    $tolak();
}

if ($jenis === 'topup') {
    $st = $pdo->prepare('SELECT id, customer_id, nominal AS jumlah, status FROM dompet_topup WHERE id = ? AND customer_id = ? LIMIT 1');
    $st->execute([$id, $cid]);
    $r = $st->fetch(PDO::FETCH_ASSOC);
    $menunggu = $r && in_array($r['status'], ['menunggu_bayar', 'menunggu_cek'], true);
} else {
    $st = $pdo->prepare('SELECT id, customer_id, total_price AS jumlah, status FROM orders WHERE id = ? AND customer_id = ? LIMIT 1');
    $st->execute([$id, $cid]);
    $r = $st->fetch(PDO::FETCH_ASSOC);
    $menunggu = $r && $r['status'] === 'awaiting_payment';
}
if (!$r) {
    $tolak();
}

if (!empty($_GET['status'])) {
    if ($menunggu) {
        midtrans_cek_ref($pdo, $jenis, $id);
        $st->execute([$id, $cid]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        $menunggu = $jenis === 'topup'
            ? in_array($r['status'], ['menunggu_bayar', 'menunggu_cek'], true)
            : $r['status'] === 'awaiting_payment';
    }
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode(['lunas' => !$menunggu]);
    exit;
}

if (!$menunggu) {
    $tolak(409);
}
$c = $pdo->prepare('SELECT name, email FROM customers WHERE id = ?');
$c->execute([$cid]);
$h = midtrans_qris($pdo, $jenis, $id, (int) $r['jumlah'], (array) ($c->fetch(PDO::FETCH_ASSOC) ?: []));
if (empty($h['ok']) || !midtrans_kirim_gambar($pdo, $h['tx'])) {
    $tolak(503);
}
