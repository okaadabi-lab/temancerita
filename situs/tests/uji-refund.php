<?php
/**
 * Uji fitur refund order (19 Nov 2026). SQLite di memori, tanpa database asli.
 * Jalankan: php tests/uji-refund.php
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
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/refund.php';
require_once __DIR__ . '/../includes/nyawa.php';
require_once __DIR__ . '/../includes/saldo.php';
$GLOBALS['tg_http_pengganti'] = static fn () => ['ok' => true, 'hasil' => null, 'galat' => ''];

$pdo->exec("CREATE TABLE app_settings (setting_key TEXT PRIMARY KEY, setting_value TEXT)");
$pdo->exec("CREATE TABLE talents (id INTEGER PRIMARY KEY, name TEXT, nyawa INT DEFAULT 3, nyawa_pulih_dari TEXT, ditangguhkan_pada TEXT, mode_online TEXT DEFAULT 'manual', is_active INT DEFAULT 1)");
$pdo->exec("CREATE TABLE customers (id INTEGER PRIMARY KEY, name TEXT, phone TEXT)");
$pdo->exec("CREATE TABLE orders (id INTEGER PRIMARY KEY, customer_id INT, talent_id INT, duration_minutes INT DEFAULT 30, rate_per_hour INT DEFAULT 45000,
            total_price INT, harga_asli INT, diskon_persen INT DEFAULT 0, talent_persen INT, status TEXT, created_at TEXT, paid_at TEXT, completed_at TEXT,
            service_type TEXT DEFAULT 'online', service_code TEXT DEFAULT 'chat', dibatalkan_oleh TEXT, dibatalkan_pada TEXT, dialihkan_ke INT, dialihkan_dari INT)");
$pdo->exec("CREATE TABLE ratings (id INTEGER PRIMARY KEY, talent_id INT, customer_id INT, order_id INT, rating INT)");
$pdo->exec("CREATE TABLE nyawa_log (id INTEGER PRIMARY KEY, talent_id INT, order_id INT, perubahan INT, sisa INT, alasan TEXT, oleh TEXT, created_at TEXT)");
$pdo->exec("CREATE TABLE penarikan (id INTEGER PRIMARY KEY, talent_id INT, jumlah INT, status TEXT, metode TEXT, nomor TEXT, atas_nama TEXT, created_at TEXT, diproses_pada TEXT, diproses_oleh TEXT, catatan_admin TEXT)");
$pdo->exec("INSERT INTO talents (id, name) VALUES (1, 'Nara'), (2, 'Bima')");
$pdo->exec("INSERT INTO customers (id, name, phone) VALUES (1, 'beb', '628951')");
$kini = date('Y-m-d H:i:s');
$buat = static function (int $id, int $talent, string $status, ?string $oleh = null) use ($pdo, $kini): void {
    $pdo->prepare('INSERT INTO orders (id, customer_id, talent_id, total_price, harga_asli, talent_persen, status, created_at, paid_at, completed_at, dibatalkan_oleh) VALUES (?, 1, ?, 22500, 22500, 65, ?, ?, ?, ?, ?)')
        ->execute([$id, $talent, $status, $kini, $status === 'awaiting_payment' ? null : $kini, $status === 'completed' ? $kini : null, $oleh]);
};
$o = static function (int $id) use ($pdo): array { $s = $pdo->prepare('SELECT * FROM orders WHERE id = ?'); $s->execute([$id]); return $s->fetch(); };
$nyawa = static fn (int $t) => (int) $pdo->query('SELECT nyawa FROM talents WHERE id = ' . $t)->fetchColumn();
$batalLevel = static fn (int $t) => level_statistik($pdo, $t)['batal'];

echo "A. Kolom\n";
cek('kolom refund ditambahkan otomatis', refund_siap($pdo));
cek('kolomnya benar-benar ada', (bool) $pdo->query('SELECT refund_pada, refund_alasan, refund_oleh, refund_jumlah, refund_catatan FROM orders LIMIT 0'));

echo "B. Ngobrol tidak cocok (order dibayar, menunggu sesi)\n";
$buat(3305, 1, 'pending');
cek('bisa direfund', order_bisa_refund($o(3305)));
$h = order_refund($pdo, 3305, 'tidak_cocok', 'transfer DANA', 'ranty');
$r = $o(3305);
cek('refund berhasil', $h['success'], implode(' ', $h['errors']));
cek('status jadi batal', $r['status'] === 'cancelled');
cek('dicatat sebagai refund, bukan pembatalan talent', $r['dibatalkan_oleh'] === 'refund');
cek('nyawa Nara utuh', $nyawa(1) === 3);
cek('tidak dihitung pembatalan di syarat level', $batalLevel(1) === 0);
cek('jumlah, alasan, petugas, catatan tercatat', (int) $r['refund_jumlah'] === 22500 && $r['refund_alasan'] === 'tidak_cocok' && $r['refund_oleh'] === 'ranty' && $r['refund_catatan'] === 'transfer DANA');
cek('tidak muncul sebagai perlu dialihkan', !order_perlu_dialihkan($r));
cek('tidak bisa direfund dua kali', !order_refund($pdo, 3305, 'tidak_cocok', '', 'ranty')['success']);
cek('keterangan admin terbaca', str_contains(refund_keterangan($r), 'dikembalikan') && str_contains(refund_keterangan($r), 'tidak cocok'));

echo "C. Talent berhalangan\n";
$buat(3306, 1, 'pending');
$h = order_refund($pdo, 3306, 'berhalangan', '', 'ranty');
cek('refund berhasil', $h['success'], implode(' ', $h['errors']));
cek('nyawa Nara berkurang 1', $nyawa(1) === 2);
cek('hasil memberi tahu sisa nyawa', ($h['nyawa']['nyawa'] ?? null) === 2);
cek('dihitung pembatalan talent di syarat level', $batalLevel(1) === 1);
cek('tidak muncul sebagai perlu dialihkan', !order_perlu_dialihkan($o(3306)));
cek('tercatat di riwayat nyawa', (int) $pdo->query('SELECT COUNT(*) FROM nyawa_log WHERE order_id = 3306 AND perubahan = -1')->fetchColumn() === 1);

echo "D. Order sudah selesai\n";
$buat(3307, 2, 'completed');
$saldoSebelum = saldo_talent($pdo, 2)['diperoleh'];
$h = order_refund($pdo, 3307, 'tidak_cocok', '', 'oka');
cek('refund order selesai berhasil', $h['success'], implode(' ', $h['errors']));
cek('bagian talent keluar dari saldo', $saldoSebelum > 0 && saldo_talent($pdo, 2)['diperoleh'] === 0, $saldoSebelum . ' -> ' . saldo_talent($pdo, 2)['diperoleh']);
cek('nyawa Bima utuh', $nyawa(2) === 3);

echo "E. Dicancel talent lalu customer minta uang kembali\n";
$buat(3308, 2, 'cancelled', 'talent');
$pdo->exec('UPDATE talents SET nyawa = 2 WHERE id = 2'); /* sudah dikurangi waktu cancel */
cek('order perlu dialihkan sebelum refund', order_perlu_dialihkan($o(3308)));
$h = order_refund($pdo, 3308, 'tidak_cocok', '', 'oka');
cek('refund berhasil', $h['success'], implode(' ', $h['errors']));
cek('alasan dipaksa talent berhalangan', $o(3308)['refund_alasan'] === 'berhalangan');
cek('nyawa tidak dikurangi dua kali', $nyawa(2) === 2);
cek('tidak lagi perlu dialihkan', !order_perlu_dialihkan($o(3308)));
cek('pencatat pembatalan asli tetap talent', $o(3308)['dibatalkan_oleh'] === 'talent');

echo "F. Yang tidak boleh direfund\n";
$buat(3309, 1, 'awaiting_payment');
$buat(3310, 1, 'expired');
$buat(3311, 1, 'cancelled', 'talent');
$pdo->exec('UPDATE orders SET dialihkan_ke = 9999 WHERE id = 3311');
cek('belum dibayar ditolak', !order_refund($pdo, 3309, 'tidak_cocok', '', 'x')['success'] && $o(3309)['status'] === 'awaiting_payment');
cek('tidak dibayar ditolak', !order_refund($pdo, 3310, 'tidak_cocok', '', 'x')['success']);
cek('sudah dialihkan ditolak', !order_refund($pdo, 3311, 'tidak_cocok', '', 'x')['success']);
$buat(3312, 1, 'pending');
cek('alasan tak dikenal ditolak', !order_refund($pdo, 3312, 'iseng', '', 'x')['success'] && $o(3312)['status'] === 'pending');
cek('order tak ada ditolak', !order_refund($pdo, 99999, 'tidak_cocok', '', 'x')['success']);

echo "G. Halaman dan peran\n";
$src = static fn (string $f): string => (string) file_get_contents(dirname(__DIR__) . '/' . $f);
$ord = $src('admin/order.php');
cek('halaman Order memuat refund', str_contains($ord, "require_once __DIR__ . '/../includes/refund.php';") && str_contains($ord, 'name="aksi" value="refund"'));
cek('ada saringan Refund', str_contains($ord, "'refund' => 'Refund ("));
cek('wajib centang uang sudah ditransfer', str_contains($ord, 'name="sudah_transfer"') && str_contains($ord, "empty(\$_POST['sudah_transfer'])"));
cek('tombol Penarikan Saldo disembunyikan untuk peran terbatas', str_contains($ord, "admin_halaman_boleh('penarikan.php') && admin_boleh_uang()"));
cek('level tidak menghitung refund sebagai pembatalan', substr_count($src('includes/level.php'), "NOT IN ('admin', 'refund')") === 2);
cek('menu admin tidak menghitung refund sebagai perlu dialihkan', str_contains($src('includes/admin-nav.php'), 'AND refund_pada IS NULL'));
cek('customer melihat "Dana dikembalikan"', str_contains($src('dashboard-customer.php'), "'Dana dikembalikan'"));
$auth = $src('includes/auth.php');
cek('admin order membuka fitur lain: halaman tidak tersedia, bukan dialihkan', str_contains($auth, 'admin_halaman_tidak_tersedia();') && str_contains($auth, 'http_response_code(404);'));
cek('Telegram punya kabar refund', str_contains($src('includes/telegram.php'), "'refund'    =>"));

echo "\nHasil: $lulus lulus, $gagal gagal\n";
exit($gagal ? 1 : 0);
