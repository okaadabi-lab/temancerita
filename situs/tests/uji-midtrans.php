<?php
/**
 * Uji QRIS Midtrans + tip/perpanjang ikut kembali saat refund (12 Des 2026).
 * SQLite di memori, API Midtrans diganti pengganti. Jalankan: php tests/uji-midtrans.php
 */
if (PHP_SAPI !== 'cli' && !defined('TC_UJI_HTTP')) { http_response_code(404); exit; }
error_reporting(E_ALL);
date_default_timezone_set('Asia/Jakarta');
$lulus = 0; $gagal = 0;
function cek(string $nama, bool $benar, string $info = ''): void
{
    global $lulus, $gagal;
    if ($benar) { $lulus++; echo "  ok    $nama\n"; } else { $gagal++; echo "  GAGAL $nama $info\n"; }
}
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$pdo->sqliteCreateFunction('NOW', static fn () => date('Y-m-d H:i:s'), 0);
function temancerita_db(): PDO { global $pdo; return $pdo; }
function push_kirim(...$a): void {}
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/orders.php';
require_once __DIR__ . '/../includes/refund.php';
require_once __DIR__ . '/../includes/midtrans.php';
require_once __DIR__ . '/../includes/tambahan.php';
$GLOBALS['tg_http_pengganti'] = static fn () => ['ok' => true, 'hasil' => null, 'galat' => ''];

$pdo->exec("CREATE TABLE app_settings (setting_key TEXT PRIMARY KEY, setting_value TEXT)");
$pdo->exec("CREATE TABLE talents (id INTEGER PRIMARY KEY, name TEXT, email TEXT, nyawa INT DEFAULT 3, nyawa_pulih_dari TEXT, ditangguhkan_pada TEXT, mode_online TEXT DEFAULT 'manual', is_active INT DEFAULT 1, photo_path TEXT)");
$pdo->exec("CREATE TABLE customers (id INTEGER PRIMARY KEY, name TEXT, email TEXT, phone TEXT, tamu INT DEFAULT 0)");
$pdo->exec("CREATE TABLE orders (id INTEGER PRIMARY KEY, customer_id INT, talent_id INT, duration_minutes INT DEFAULT 60, rate_per_hour INT DEFAULT 45000,
            total_price INT, harga_asli INT, diskon_persen INT DEFAULT 0, talent_persen INT, status TEXT, created_at TEXT, paid_at TEXT, completed_at TEXT,
            service_type TEXT DEFAULT 'online', service_code TEXT DEFAULT 'chat', bukti_bayar TEXT, dibatalkan_oleh TEXT, dibatalkan_pada TEXT,
            dialihkan_ke INT, dialihkan_dari INT, jadwal_mulai TEXT, jadwal_selesai TEXT, booking_status TEXT, bayar_saldo_pada TEXT, saldo_dipotong_pada TEXT, saldo_dipotong_oleh TEXT)");
$pdo->exec("CREATE TABLE ratings (id INTEGER PRIMARY KEY, talent_id INT, customer_id INT, order_id INT, rating INT)");
$pdo->exec("CREATE TABLE nyawa_log (id INTEGER PRIMARY KEY, talent_id INT, order_id INT, perubahan INT, sisa INT, alasan TEXT, oleh TEXT, created_at TEXT)");
$pdo->exec("CREATE TABLE penarikan (id INTEGER PRIMARY KEY, talent_id INT, jumlah INT, status TEXT)");
$pdo->exec("INSERT INTO talents (id, name) VALUES (1, 'Nara')");
$pdo->exec("INSERT INTO customers (id, name, email) VALUES (1, 'Oka', 'oka@contoh.id')");
$pdo->exec("INSERT INTO app_settings VALUES ('midtrans_aktif','1'), ('midtrans_server_key','SB-Mid-server-UJICOBA123456'), ('midtrans_mode','sandbox')");
dompet_siap($pdo);
$kini = date('Y-m-d H:i:s');
$buat = static function (int $id, string $status = 'awaiting_payment', int $harga = 45000) use ($pdo, $kini): void {
    $pdo->prepare('INSERT INTO orders (id, customer_id, talent_id, total_price, harga_asli, talent_persen, status, created_at) VALUES (?, 1, 1, ?, ?, 65, ?, ?)')
        ->execute([$id, $harga, $harga, $status, $kini]);
};
$o = static function (int $id) use ($pdo): array { $s = $pdo->prepare('SELECT * FROM orders WHERE id = ?'); $s->execute([$id]); return $s->fetch(); };
$saldo = static fn () => dompet_ringkas($pdo, 1)['tersedia'];

/* Pengganti API Midtrans: $GLOBALS['mt'][order_id] = status */
$GLOBALS['mt'] = [];
$GLOBALS['midtrans_http'] = static function (string $m, string $j, ?array $isi) {
    if ($m === 'POST' && $j === '/v2/charge') {
        $id = $isi['transaction_details']['order_id'];
        $GLOBALS['mt'][$id] = ['status' => 'pending', 'jumlah' => $isi['transaction_details']['gross_amount']];
        return ['kode' => 200, 'data' => ['status_code' => '201', 'transaction_id' => 'trx-' . $id, 'order_id' => $id,
            'actions' => [['name' => 'generate-qr-code', 'url' => 'https://api.sandbox.midtrans.com/v2/qris/' . $id . '/qr-code']]]];
    }
    if ($m === 'GET' && preg_match('#^/v2/([^/]+)/status$#', $j, $x)) {
        $id = rawurldecode($x[1]);
        $t = $GLOBALS['mt'][$id] ?? null;
        if (!$t) { return ['kode' => 404, 'data' => ['status_code' => '404']]; }
        return ['kode' => 200, 'data' => ['order_id' => $id, 'transaction_status' => $t['status'], 'gross_amount' => ($t['bayar'] ?? $t['jumlah']) . '.00', 'fraud_status' => 'accept']];
    }
    return ['kode' => 500, 'data' => []];
};
$bayar = static function (array $tx, ?int $nominal = null): void { $GLOBALS['mt'][$tx['mt_order_id']]['status'] = 'settlement'; if ($nominal) { $GLOBALS['mt'][$tx['mt_order_id']]['bayar'] = $nominal; } };

echo "A. QRIS order lunas otomatis\n";
$buat(10);
$q = midtrans_qris($pdo, 'order', 10, 45000, ['name' => 'Oka']);
cek('QRIS dibuat', $q['ok'] && !empty($q['tx']['qr_url']));
cek('dipakai ulang selama berlaku', midtrans_qris($pdo, 'order', 10, 45000)['tx']['id'] === $q['tx']['id']);
cek('masih menunggu sebelum dibayar', midtrans_cek($pdo, $q['tx'], true) === 'pending' && $o(10)['status'] === 'awaiting_payment');
$bayar($q['tx'], 40000);
cek('nominal kurang tidak dianggap lunas', midtrans_cek($pdo, $q['tx'], true) === 'pending' && $o(10)['status'] === 'awaiting_payment');
$bayar($q['tx'], 45000);
cek('settlement -> order dibayar', midtrans_cek($pdo, $q['tx'], true) === 'dibayar' && $o(10)['status'] === 'pending');
$tx = $pdo->query('SELECT * FROM midtrans_tx WHERE ref_id = 10')->fetch();
cek('cek ulang tidak dobel', midtrans_cek($pdo, $tx, true) === 'dibayar' && $saldo() === 0);

echo "B. Notifikasi\n";
$buat(11);
$q = midtrans_qris($pdo, 'order', 11, 45000);
$bayar($q['tx']);
$n = ['order_id' => $q['tx']['mt_order_id'], 'status_code' => '200', 'gross_amount' => '45000.00'];
cek('tanda tangan palsu ditolak', midtrans_proses_notifikasi($pdo, $n + ['signature_key' => 'palsu']) === 403 && $o(11)['status'] === 'awaiting_payment');
$n['signature_key'] = hash('sha512', $n['order_id'] . $n['status_code'] . $n['gross_amount'] . 'SB-Mid-server-UJICOBA123456');
cek('tanda tangan sah -> order dibayar', midtrans_proses_notifikasi($pdo, $n) === 200 && $o(11)['status'] === 'pending');
cek('transaksi asing dijawab 200 tanpa efek', midtrans_proses_notifikasi($pdo, ['order_id' => 'x', 'status_code' => '200', 'gross_amount' => '1.00',
    'signature_key' => hash('sha512', 'x2001.00SB-Mid-server-UJICOBA123456')]) === 200);

echo "C. Bayar dua kali (saldo lalu QRIS)\n";
$buat(12);
$q = midtrans_qris($pdo, 'order', 12, 45000);
cek('order dibayar dari jalur lain', order_tandai_dibayar($pdo, 12)['success']);
cek('jalur kedua tidak bisa menandai lunas lagi', !order_tandai_dibayar($pdo, 12)['success']);
$bayar($q['tx']);
midtrans_cek($pdo, $q['tx'], true);
cek('uang QRIS kedua masuk saldo customer', $saldo() === 45000, (string) $saldo());
$tx = $pdo->query('SELECT * FROM midtrans_tx WHERE ref_id = 12')->fetch();
midtrans_amankan_ke_saldo($pdo, $tx, 'ulang');
cek('tidak tercatat dua kali', $saldo() === 45000);

echo "D. Isi saldo\n";
$pdo->exec("DELETE FROM dompet_mutasi");
$t = dompet_topup_buat($pdo, ['id' => 1, 'name' => 'Oka'], 50000);
cek('isi saldo dibuat', !empty($t['ok']), (string) ($t['error'] ?? ''));
$tid = (int) $pdo->query('SELECT MAX(id) FROM dompet_topup')->fetchColumn();
$nom = (int) $pdo->query('SELECT nominal FROM dompet_topup WHERE id = ' . $tid)->fetchColumn();
$q = midtrans_qris($pdo, 'topup', $tid, $nom);
$bayar($q['tx']);
midtrans_cek($pdo, $q['tx'], true);
cek('saldo bertambah otomatis', $saldo() >= 50000, (string) $saldo());
$sebelum = $saldo();
$t2 = dompet_topup_buat($pdo, ['id' => 1, 'name' => 'Oka'], 20000);
$tid2 = (int) $pdo->query('SELECT MAX(id) FROM dompet_topup')->fetchColumn();
$q2 = midtrans_qris($pdo, 'topup', $tid2, 20000);
$pdo->exec("UPDATE dompet_topup SET status = 'ditolak' WHERE id = " . $tid2);
$bayar($q2['tx']);
midtrans_cek($pdo, $q2['tx'], true);
cek('isi saldo yang sudah ditolak tetap jadi saldo kalau uangnya masuk', $saldo() === $sebelum + 20000, $sebelum . ' -> ' . $saldo());

echo "E. Tip dan perpanjang kembali saat refund\n";
$buat(20, 'pending');
$pdo->exec("UPDATE orders SET paid_at = '$kini' WHERE id = 20");
$sebelum = $saldo();
$h = tambahan_tip($pdo, 1, 20, 10000, 'makasih');
cek('tip terpotong dari saldo', !empty($h['ok']) && $saldo() === $sebelum - 10000, (string) ($h['error'] ?? ''));
$r = order_refund($pdo, 20, 'tidak_cocok', '', 'oka');
cek('refund berhasil', $r['success'], implode(' ', $r['errors']));
cek('tip kembali ke saldo', $saldo() === $sebelum, $sebelum . ' vs ' . $saldo());
cek('tidak dikembalikan dua kali', tambahan_kembalikan($pdo, 20, 'oka') === 0 && $saldo() === $sebelum);

echo "\n$lulus lulus, $gagal gagal\n";
exit($gagal ? 1 : 0);
