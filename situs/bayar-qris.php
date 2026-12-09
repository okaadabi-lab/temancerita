<?php
/**
 * Menerima bukti pembayaran QRIS dari halaman pesanan.
 *
 * Hanya POST, hanya dari pemilik order (customer yang masuk atau tamu dari
 * browser yang sama), hanya selama ordernya masih menunggu pembayaran.
 * Apa pun hasilnya, customer dikembalikan ke halaman pesanannya dengan pesan.
 */
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/security.php';
require_once __DIR__ . '/includes/qris.php';
require_once __DIR__ . '/includes/orders.php';

$pdo = temancerita_db();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('index.php#talents');
}
csrf_require();

$orderId = (int) ($_POST['order_id'] ?? 0);
$kembali = 'pesanan-dibuat.php?id=' . $orderId . '#bayar';

$customer = current_customer($pdo);
$tamuId = (int) ($_SESSION['tamu_customer_id'] ?? 0);
if (!$customer && $tamuId > 0) {
    $st = $pdo->prepare('SELECT * FROM customers WHERE id = ? LIMIT 1');
    $st->execute([$tamuId]);
    $customer = $st->fetch() ?: null;
}
if (!$customer || $orderId <= 0) {
    flash_set('error', 'Pesanan tidak ditemukan. Kalau kamu memesan sebagai tamu, buka lagi tautannya dari browser yang sama.');
    redirect('index.php#talents');
}

if (!qris_aktif($pdo)) {
    flash_set('error', 'Pembayaran QRIS sedang tidak tersedia. Lanjutkan lewat WhatsApp ya.');
    redirect($kembali);
}

/* Satu IP paling banyak 20 unggahan per jam. Cukup untuk salah kirim
   beberapa kali, terlalu sedikit untuk dipakai membanjiri folder. */
if (ip_throttle_exceeded($pdo, 'bukti_qris', 20, 3600)) {
    security_log($pdo, 'bukti_dibatasi', (string) $customer['email'], 'lebih dari 20 unggahan bukti per jam');
    flash_set('error', 'Terlalu banyak unggahan dari jaringan ini. Coba lagi sebentar lagi, atau kirim buktinya lewat WhatsApp.');
    redirect($kembali);
}
ip_throttle_hit($pdo, 'bukti_qris');

$simpan = bukti_simpan_unggahan('bukti');
if (!$simpan['ok']) {
    flash_set('error', (string) $simpan['error']);
    redirect($kembali);
}

$catat = bukti_catat($pdo, $orderId, (int) $customer['id'], (string) $simpan['berkas']);
if (!$catat['ok']) {
    flash_set('error', (string) $catat['error']);
    redirect($kembali);
}

security_log($pdo, 'bukti_qris', (string) $customer['email'], 'order #' . $orderId);

/* Pengunjung langsung kembali ke halaman pesanan; email dan Telegram ke admin
   dikirim sesudahnya supaya unggahan tidak terasa macet (8 Des 2026). */
flash_set('success', 'Bukti pembayaranmu sudah kami terima dan admin sedang dikabari. Begitu dicocokkan dengan mutasi, pesananmu diteruskan ke talent.');
redirect_lalu($kembali, static function () use ($pdo, $orderId): void {
    bukti_kabari_admin($pdo, $orderId);
    /* Grup admin di Telegram ikut dikabari. Gagal kirim tidak mengubah apa pun. */
    order_kabari_telegram($pdo, 'bukti', $orderId);
});
