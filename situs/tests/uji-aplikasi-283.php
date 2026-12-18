<?php
/**
 * Uji server untuk aplikasi 2.8.3 (18 Des 2026):
 * sesi/hitung, ringkasan hari ini talent, email Panel Admin, foto talent di
 * daftar & detail pesanan. Jalankan: php tests/uji-aplikasi-283.php
 */
if (PHP_SAPI !== 'cli' && !defined('TC_UJI_HTTP')) { http_response_code(404); exit; }
error_reporting(E_ALL);
date_default_timezone_set('Asia/Jakarta');
define('TC_API', true);
$lulus = 0; $gagal = 0;
function cek(string $nama, bool $benar, string $info = ''): void
{
    global $lulus, $gagal;
    if ($benar) { $lulus++; echo "  ok    $nama\n"; } else { $gagal++; echo "  GAGAL $nama $info\n"; }
}
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
if (!defined('APP_URL')) define('APP_URL', 'https://temanceritaa.com');

/* Pengganti lapisan HTTP API. */
final class Jawaban extends Exception { public array $data = []; public int $kode = 200; }
$GLOBALS['masuk'] = null;
function temancerita_db(): PDO { global $pdo; return $pdo; }
function api_db(): PDO { global $pdo; return $pdo; }
function api_wajib_masuk(?string $peran = null): array { return $GLOBALS['masuk']; }
function api_sesi_db(): PDO { global $pdo; return $pdo; }
function api_jawab(array $data, int $kode = 200): void { $j = new Jawaban(); $j->data = $data; $j->kode = $kode; throw $j; }
function api_galat(string $k, string $p, int $s = 400, array $t = []): void { $j = new Jawaban($p); $j->data = ['galat' => $k]; $j->kode = $s; throw $j; }
function api_url_berkas(?string $j): ?string { return $j ? 'https://temanceritaa.com/' . ltrim($j, '/') : null; }
function api_waktu(?string $w): ?string { return $w ? date('c', strtotime($w)) : null; }
function jalankan(callable $f): array { try { $f(); } catch (Jawaban $j) { return ['kode' => $j->kode] + $j->data; } return []; }

require_once __DIR__ . '/../includes/mailer.php';
require_once __DIR__ . '/../includes/aplikasi-versi.php';

/* Fungsi baru diambil langsung dari berkasnya supaya yang diuji persis kode yang dipasang. */
function ambil_fungsi(string $berkas, string $nama): void
{
    $isi = file_get_contents($berkas);
    $awal = strpos($isi, "function $nama(");
    if ($awal === false) { throw new RuntimeException("$nama tidak ada"); }
    $kurung = strpos($isi, "\n{", $awal);
    $tingkat = 0;
    for ($i = $kurung + 1; $i < strlen($isi); $i++) {
        if ($isi[$i] === '{') $tingkat++;
        if ($isi[$i] === '}' && --$tingkat === 0) break;
    }
    eval(substr($isi, $awal, $i - $awal + 1));
}
ambil_fungsi(__DIR__ . '/../api/rute-sesi.php', 'rute_sesi_hitung');
ambil_fungsi(__DIR__ . '/../api/rute-dasbor.php', 'dasbor_talent_hari_ini');

$pdo->exec("CREATE TABLE app_settings (setting_key TEXT PRIMARY KEY, setting_value TEXT)");
$pdo->exec("CREATE TABLE orders (id INTEGER PRIMARY KEY, customer_id INT, talent_id INT, duration_minutes INT DEFAULT 60, status TEXT, service_code TEXT,
            service_type TEXT, created_at TEXT, paid_at TEXT, completed_at TEXT, booking_status TEXT, harga_asli INT, total_price INT, talent_persen INT)");
$pdo->exec("CREATE TABLE chat_pesan (id INTEGER PRIMARY KEY AUTOINCREMENT, order_id INT, pengirim TEXT, teks TEXT, created_at TEXT, dibaca_pada TEXT)");

$kini = date('Y-m-d H:i:s');
$lalu = date('Y-m-d H:i:s', time() - 20 * 86400);
$kemarin = date('Y-m-d 23:00:00', time() - 86400);
$o = $pdo->prepare('INSERT INTO orders (id, customer_id, talent_id, status, service_code, service_type, created_at, paid_at, completed_at, booking_status, harga_asli, total_price, talent_persen) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)');
$o->execute([1, 1, 7, 'pending', 'chat', 'online', $kini, $kini, null, null, 50000, 50000, 65]);          // aktif
$o->execute([2, 1, 7, 'awaiting_payment', 'chat', 'online', $kini, null, null, null, 50000, 50000, 65]); // belum bayar
$o->execute([3, 1, 7, 'completed', 'chat', 'online', $kini, $kini, $kini, null, 100000, 90000, 70]);   // selesai hari ini
$o->execute([4, 1, 7, 'completed', 'chat', 'online', $lalu, $lalu, $lalu, null, 50000, 50000, 65]);    // selesai lama
$o->execute([5, 2, 7, 'pending', 'voice_call', 'online', $kini, $kini, null, 'menunggu', 80000, 80000, 65]); // booking menunggu
$o->execute([6, 1, 8, 'pending', 'chat', 'offline', $kini, $kini, null, null, 50000, 50000, 65]);      // offline: tidak ada chat
$o->execute([7, 1, 7, 'completed', 'chat', 'online', $kemarin, $kemarin, $kemarin, null, 60000, 60000, 65]); // kemarin
$p = $pdo->prepare('INSERT INTO chat_pesan (order_id, pengirim, teks, created_at, dibaca_pada) VALUES (?,?,?,?,?)');
$p->execute([1, 'talent', 'hai', $kini, null]);
$p->execute([1, 'talent', 'apa kabar', $kini, null]);
$p->execute([1, 'talent', 'sudah dibaca', $kini, $kini]);
$p->execute([1, 'customer', 'dari customer', $kini, null]);
$p->execute([3, 'talent', 'makasih', $kini, null]);
$p->execute([4, 'talent', 'order lama', $lalu, null]);
$p->execute([6, 'talent', 'offline', $kini, null]);
$p->execute([5, 'customer', 'halo talent', $kini, null]);

echo "A. sesi/hitung customer\n";
$GLOBALS['masuk'] = ['peran' => 'customer', 'akun' => ['id' => 1]];
$h = jalankan('rute_sesi_hitung');
cek('chat = 3 (pesan talent belum dibaca, aktif/selesai 14 hari, bukan offline)', ($h['chat'] ?? -1) === 3, json_encode($h));
cek('pesanan = 3 (pending 1 & 6 + menunggu bayar 2)', ($h['pesanan'] ?? -1) === 3, json_encode($h));
cek('booking customer = 0', ($h['booking'] ?? -1) === 0);

echo "B. sesi/hitung talent\n";
$GLOBALS['masuk'] = ['peran' => 'talent', 'akun' => ['id' => 7]];
$h = jalankan('rute_sesi_hitung');
cek('chat talent = 2 (order 1 & 5 dari customer)', ($h['chat'] ?? -1) === 2, json_encode($h));
cek('pesanan talent = 2 (pending 1 & 5, bukan menunggu bayar)', ($h['pesanan'] ?? -1) === 2, json_encode($h));
cek('booking menunggu = 1', ($h['booking'] ?? -1) === 1, json_encode($h));
$GLOBALS['masuk'] = ['peran' => 'talent', 'akun' => ['id' => 99]];
$h = jalankan('rute_sesi_hitung');
cek('akun tanpa order: semua 0', $h['chat'] === 0 && $h['pesanan'] === 0 && $h['booking'] === 0, json_encode($h));

echo "C. Ringkasan hari ini talent\n";
$r = dasbor_talent_hari_ini($pdo, 7);
cek('order dibayar hari ini = 3 (1,3,5; yang belum bayar tidak)', $r['order_hari_ini'] === 3, json_encode($r));
cek('sesi selesai hari ini = 1', $r['selesai_hari_ini'] === 1, json_encode($r));
cek('bagian hari ini = 70% dari harga asli 100.000', $r['bersih_hari_ini'] === 70000, json_encode($r));
$r = dasbor_talent_hari_ini($pdo, 99);
cek('talent tanpa order: 0', $r === ['order_hari_ini' => 0, 'selesai_hari_ini' => 0, 'bersih_hari_ini' => 0], json_encode($r));

echo "D. Panel Admin\n";
cek('email bawaan pemilik dapat link', apl_panel_admin($pdo, 'Oka.S.Adabi@gmail.com ') === 'https://temanceritaa.com/admin/');
cek('email lain tidak', apl_panel_admin($pdo, 'orang@gmail.com') === null);
cek('email kosong tidak', apl_panel_admin($pdo, '') === null);
cek('rapikan buang yang bukan email & ganda', apl_email_admin_rapikan("a@b.co, x, A@B.co; hrd@tc.com\nbukan@") === ['a@b.co', 'hrd@tc.com']);
echo "\nLulus $lulus, gagal $gagal\n";
exit($gagal ? 1 : 0);
