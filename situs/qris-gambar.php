<?php
/**
 * Menyajikan gambar QRIS.
 *
 * Gambarnya tidak ditaruh di folder publik. Yang boleh melihat: orang yang
 * punya order menunggu pembayaran di sesi ini (customer masuk atau tamu dari
 * browser yang sama), dan admin yang sedang masuk (untuk pratinjau di
 * halaman pengaturan). Selain itu 404, seolah berkasnya tidak ada.
 *
 * Alasannya bukan karena QRIS rahasia, tapi supaya gambar ini tidak bisa
 * ditautkan dari luar dan dipakai orang lain sebagai "QRIS TemanCerita"
 * di luar alur order yang tercatat.
 */
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/qris.php';

$pdo = temancerita_db();

$tolak = static function (): void {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Tidak ditemukan.';
    exit;
};

$jalur = qris_jalur_gambar($pdo);
if ($jalur === null) {
    $tolak();
}

$boleh = !empty($_SESSION['is_admin']);

if (!$boleh) {
    $cid = (int) ($_SESSION['customer_id'] ?? 0);
    if ($cid <= 0) {
        $cid = (int) ($_SESSION['tamu_customer_id'] ?? 0);
    }
    if ($cid > 0 && qris_aktif($pdo)) {
        $st = $pdo->prepare("SELECT 1 FROM orders WHERE customer_id = ? AND status = 'awaiting_payment' LIMIT 1");
        $st->execute([$cid]);
        $boleh = $st->fetchColumn() !== false;
if (!$boleh) {
    /* Isi saldo yang masih menunggu pembayaran juga boleh melihat QRIS (30 Nov 2026). */
    try {
        $st = $pdo->prepare("SELECT 1 FROM dompet_topup WHERE customer_id = ? AND status IN ('menunggu_bayar', 'menunggu_cek') LIMIT 1");
        $st->execute([$cid]);
        $boleh = $st->fetchColumn() !== false;
    } catch (Throwable $eDompet) {
    }
}
    }
}

if (!$boleh) {
    $tolak();
}

$info = @getimagesize($jalur);
$mime = $info['mime'] ?? 'image/png';
header('Content-Type: ' . $mime);
header('Content-Length: ' . (string) filesize($jalur));
header('Cache-Control: private, max-age=300');
/* ?unduh=1: diunduh sebagai berkas, dipakai tombol Simpan QRIS di aplikasi Android (8 Des 2026). */
if (!empty($_GET['unduh'])) {
    header('Content-Disposition: attachment; filename="QRIS-TemanCerita.' . ($mime === 'image/jpeg' ? 'jpg' : 'png') . '"');
}
header('X-Robots-Tag: noindex');
readfile($jalur);
