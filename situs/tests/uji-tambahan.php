<?php
/**
 * Uji tip dan perpanjang sesi (12 Des 2026). SQLite di memori.
 * Jalankan: php tests/uji-tambahan.php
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
function temancerita_db(): PDO { global $pdo; return $pdo; }
function push_kirim(...$a): void { $GLOBALS['push'][] = $a; }
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/saldo.php';
require_once __DIR__ . '/../includes/tambahan.php';

$pdo->exec("CREATE TABLE app_settings (setting_key TEXT PRIMARY KEY, setting_value TEXT)");
$pdo->exec("CREATE TABLE talents (id INTEGER PRIMARY KEY, name TEXT, photo_path TEXT)");
$pdo->exec("CREATE TABLE customers (id INTEGER PRIMARY KEY, name TEXT, tamu INT DEFAULT 0)");
$pdo->exec("CREATE TABLE orders (id INTEGER PRIMARY KEY, customer_id INT, talent_id INT, duration_minutes INT DEFAULT 60, rate_per_hour INT,
            total_price INT, harga_asli INT, diskon_persen INT DEFAULT 0, talent_persen INT, status TEXT, created_at TEXT, paid_at TEXT, completed_at TEXT,
            service_type TEXT DEFAULT 'online', service_code TEXT DEFAULT 'chat', bukti_bayar TEXT, dialihkan_dari INT, jadwal_mulai TEXT)");
$pdo->exec("CREATE TABLE penarikan (id INTEGER PRIMARY KEY, talent_id INT, jumlah INT, status TEXT)");
$pdo->exec("CREATE TABLE sesi_order (order_id INTEGER PRIMARY KEY, mulai_pada TEXT, berakhir_pada TEXT, ditutup_pada TEXT, alasan_tutup TEXT,
            sisa5_dikirim INT DEFAULT 0, lambat_pesan_id INT, lambat_level INT DEFAULT 0, created_at TEXT)");
$pdo->exec("CREATE TABLE chat_pesan (id INTEGER PRIMARY KEY AUTOINCREMENT, order_id INT, pengirim TEXT, jenis TEXT DEFAULT 'teks', teks TEXT, berkas TEXT, durasi INT, created_at TEXT, dibaca_pada TEXT)");
$pdo->exec("INSERT INTO talents (id, name) VALUES (1, 'Nara')");
$pdo->exec("INSERT INTO customers (id, name) VALUES (1, 'oka'), (2, 'lain')");
$kini = date('Y-m-d H:i:s');
/* Chat 60 menit: harga normal 50rb, customer dapat potongan level 10% jadi 45rb. */
$pdo->prepare("INSERT INTO orders (id, customer_id, talent_id, total_price, harga_asli, diskon_persen, talent_persen, status, created_at, paid_at) VALUES (10, 1, 1, 45000, 50000, 10, 70, 'pending', ?, ?)")->execute([$kini, $kini]);
cek('dompet siap', dompet_siap($pdo));
cek('tabel tambahan dibuat', tambahan_siap($pdo));
$pdo->beginTransaction();
dompet_catat($pdo, 1, 'topup', 120000, ['kunci' => 'topup:1']);
$pdo->commit();
$saldo = static fn () => dompet_ringkas($pdo, 1)['tersedia'];
$o = static function (int $id) use ($pdo): array { $s = $pdo->prepare('SELECT * FROM orders WHERE id = ?'); $s->execute([$id]); return $s->fetch(); };

echo "A. Perpanjang\n";
$pdo->prepare('INSERT INTO sesi_order (order_id, created_at) VALUES (10, ?)')->execute([$kini]);
cek('belum mulai: ditolak', !tambahan_perpanjang($pdo, 1, 10, 30)['ok']);
$akhir = date('Y-m-d H:i:s', time() + 600);
$pdo->prepare('UPDATE sesi_order SET mulai_pada = ?, berakhir_pada = ?, sisa5_dikirim = 1 WHERE order_id = 10')->execute([$kini, $akhir]);
$c = tambahan_cek_perpanjang($pdo, $o(10));
cek('pilihan 15/30/60 tersedia', $c['boleh'] && array_column($c['pilihan'], 0) === [15, 30, 60]);
cek('harga 30 menit = separuh harga dibayar', ($c['pilihan'][1][1] ?? 0) === 22500, json_encode($c['pilihan']));
cek('menit aneh ditolak', !tambahan_perpanjang($pdo, 1, 10, 7)['ok']);
cek('customer lain ditolak', !tambahan_perpanjang($pdo, 2, 10, 30)['ok']);
$h = tambahan_perpanjang($pdo, 1, 10, 30);
cek('perpanjang 30 menit berhasil', $h['ok'], (string) ($h['error'] ?? ''));
$s = $pdo->query('SELECT * FROM sesi_order WHERE order_id = 10')->fetch();
cek('jam berakhir maju 30 menit', strtotime($s['berakhir_pada']) === strtotime($akhir) + 1800);
cek('peringatan 5 menit direset', (int) $s['sisa5_dikirim'] === 0);
cek('saldo terpotong 22.500', $saldo() === 97500, (string) $saldo());
cek('pesan sistem tercatat', str_contains((string) $pdo->query("SELECT teks FROM chat_pesan WHERE pengirim = 'sistem' ORDER BY id DESC")->fetchColumn(), 'diperpanjang'));
cek('talent dikabari', count($GLOBALS['push'] ?? []) === 1);
tambahan_perpanjang($pdo, 1, 10, 60);
tambahan_perpanjang($pdo, 1, 10, 60);
cek('total menit 150', tambahan_menit($pdo, 10) === 150);
$c = tambahan_cek_perpanjang($pdo, $o(10));
cek('jatah tersisa 30: pilihan 15 dan 30 saja', array_column($c['pilihan'], 0) === [15, 30]);
cek('saldo tidak cukup: ditolak, saldo utuh', ($sebelum = $saldo()) >= 0 && !tambahan_perpanjang($pdo, 1, 10, 30)['ok'] && $saldo() === $sebelum, (string) $saldo());

echo "B. Tip\n";
cek('tip di bawah minimum ditolak', !tambahan_tip($pdo, 1, 10, 1000)['ok']);
cek('tip bukan kelipatan 500 ditolak', !tambahan_tip($pdo, 1, 10, 2300)['ok']);
$sebelum = $saldo();
$h = tambahan_tip($pdo, 1, 10, 5000, 'makasih ya');
cek('tip 5rb berhasil', $h['ok'], (string) ($h['error'] ?? ''));
cek('saldo customer berkurang 5rb', $saldo() === $sebelum - 5000);
cek('pesan tip muncul di chat', str_contains((string) $pdo->query("SELECT teks FROM chat_pesan ORDER BY id DESC")->fetchColumn(), 'makasih ya'));
cek('tip terlalu besar dari saldo ditolak', !tambahan_tip($pdo, 1, 10, 500000)['ok']);

echo "C. Saldo talent\n";
cek('order belum selesai: tambahan belum masuk saldo', saldo_talent($pdo, 1)['diperoleh'] === 0);
$pdo->exec("UPDATE orders SET status = 'completed', completed_at = '" . $kini . "' WHERE id = 10");
$st = saldo_talent($pdo, 1);
/* sesi 50rb*70% = 35rb; perpanjang 150 menit normal 125rb*70% = 87.5rb; tip 5rb 100%. */
cek('bagian talent = sesi + perpanjang + tip', $st['diperoleh'] === 35000 + 87500 + 5000, (string) $st['diperoleh']);
cek('omzet ikut perpanjang', $st['omzet'] === 50000 + 125000, (string) $st['omzet']);
cek('potongan platform tidak terpengaruh tip', $st['potongan'] === 175000 - 122500, (string) $st['potongan']);
cek('tip tercatat', $st['tip'] === 5000);
cek('sesi selesai tidak bisa diperpanjang', !tambahan_cek_perpanjang($pdo, $o(10))['boleh']);
cek('tip setelah selesai masih boleh', tambahan_tip($pdo, 1, 10, 2000)['ok']);
$pdo->exec("UPDATE orders SET completed_at = '" . date('Y-m-d H:i:s', time() - 8 * 86400) . "' WHERE id = 10");
cek('tip lewat 7 hari ditolak', !tambahan_tip($pdo, 1, 10, 2000)['ok']);
cek('riwayat dompet punya label tip', dompet_keterangan(['jenis' => 'tip', 'order_id' => 10]) === 'Tip untuk talent #10');

echo "\n$lulus lulus, $gagal gagal\n";
exit($gagal ? 1 : 0);
