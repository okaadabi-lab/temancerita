<?php
/** Uji chat: tolak kontak, nomor terpecah, catatan admin, dan olah gambar (14 Des 2026). Jalankan: php tests/uji-chat-gambar.php */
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
function push_kirim(...$a): bool { $GLOBALS['push'][] = $a; return true; }
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/sesi.php';

$pdo->exec("CREATE TABLE app_settings (setting_key TEXT PRIMARY KEY, setting_value TEXT)");
$pdo->exec("CREATE TABLE security_log (id INTEGER PRIMARY KEY AUTOINCREMENT, jenis TEXT, identitas TEXT, ip TEXT, agen TEXT, keterangan TEXT, created_at TEXT DEFAULT CURRENT_TIMESTAMP)");
$pdo->exec("CREATE TABLE talents (id INTEGER PRIMARY KEY, name TEXT, photo_path TEXT)");
$pdo->exec("CREATE TABLE customers (id INTEGER PRIMARY KEY, name TEXT)");
$pdo->exec("CREATE TABLE orders (id INTEGER PRIMARY KEY, customer_id INT, talent_id INT, duration_minutes INT DEFAULT 60, status TEXT, service_code TEXT, created_at TEXT, paid_at TEXT)");
$pdo->exec("CREATE TABLE sesi_order (order_id INTEGER PRIMARY KEY, mulai_pada TEXT, berakhir_pada TEXT, ditutup_pada TEXT, alasan_tutup TEXT,
            sisa5_dikirim INT DEFAULT 0, lambat_pesan_id INT, lambat_level INT DEFAULT 0, created_at TEXT, mengetik_customer TEXT, mengetik_talent TEXT, diakhiri_sisa_detik INT)");
$pdo->exec("CREATE TABLE chat_pesan (id INTEGER PRIMARY KEY AUTOINCREMENT, order_id INT, pengirim TEXT, jenis TEXT DEFAULT 'teks', teks TEXT, berkas TEXT, durasi INT, created_at TEXT, dibaca_pada TEXT)");
$pdo->exec("CREATE TABLE panggilan (id INTEGER PRIMARY KEY AUTOINCREMENT, order_id INT, jenis TEXT, pemanggil TEXT, status TEXT, dibuat_pada TEXT, diangkat_pada TEXT, selesai_pada TEXT)");
$pdo->exec("CREATE TABLE blokir_pengguna (id INTEGER PRIMARY KEY, customer_id INT, talent_id INT)");
$pdo->exec("CREATE TABLE chat_lambat (id INTEGER PRIMARY KEY AUTOINCREMENT, order_id INT, talent_id INT, pesan_id INT, level INT, created_at TEXT)");
$pdo->exec("INSERT INTO talents (id, name) VALUES (1, 'Nara')");
$pdo->exec("INSERT INTO customers (id, name) VALUES (1, 'Oka')");
$kini = date('Y-m-d H:i:s');
$pdo->prepare("INSERT INTO orders (id, customer_id, talent_id, status, service_code, created_at, paid_at) VALUES (10, 1, 1, 'pending', 'chat', ?, ?), (11, 1, 1, 'pending', 'video_call', ?, ?)")
    ->execute([$kini, $kini, $kini, $kini]);
$pdo->prepare("INSERT INTO sesi_order (order_id, mulai_pada, berakhir_pada, created_at) VALUES (10, ?, ?, ?), (11, ?, ?, ?)")
    ->execute([$kini, date('Y-m-d H:i:s', time() + 3600), $kini, $kini, date('Y-m-d H:i:s', time() + 3600), $kini]);
$order = sesi_order($pdo, 10);
$orderVideo = sesi_order($pdo, 11);
$jumlahPesan = static fn () => (int) $pdo->query('SELECT COUNT(*) FROM chat_pesan WHERE order_id = 10')->fetchColumn();

echo "A. Chat teks\n";
$h = sesi_kirim_pesan($pdo, $order, 'customer', 'halo kak, jam 20.00 bisa?');
cek('pesan biasa terkirim', $h['ok'], json_encode($h));
$h = sesi_kirim_pesan($pdo, $order, 'customer', 'wa aku 0812 3456 7890');
cek('nomor ditolak', !$h['ok'] && str_contains($h['pesan'], 'nomor HP'), json_encode($h));
cek('pesan ditolak tidak tersimpan', $jumlahPesan() === 1);
cek('email tanpa .com ditolak', !sesi_kirim_pesan($pdo, $order, 'talent', 'emailku nara@gmail')['ok']);
cek('akun @ ditolak', !sesi_kirim_pesan($pdo, $order, 'customer', 'follow @oka_keren')['ok']);
sesi_kirim_pesan($pdo, $order, 'customer', 'ig ku oka123');
sesi_kirim_pesan($pdo, $order, 'customer', 'dm ig ya');
$per = $pdo->query("SELECT identitas, COUNT(*) n FROM security_log WHERE jenis = 'kontak_chat' GROUP BY identitas ORDER BY identitas")->fetchAll(PDO::FETCH_KEY_PAIR);
cek('dicatat per order dan per pihak', ($per['order:10:customer'] ?? 0) === 4 && ($per['order:10:talent'] ?? 0) === 1, json_encode($per));
$log = (int) $pdo->query("SELECT COUNT(*) FROM security_log WHERE jenis = 'kontak_chat'")->fetchColumn();
cek('semua percobaan tercatat (5)', $log === 5, (string) $log);
cek('isi pesan tidak ikut dicatat', (int) $pdo->query("SELECT COUNT(*) FROM security_log WHERE keterangan LIKE '%0812%' OR keterangan LIKE '%gmail%'")->fetchColumn() === 0);

echo "B. Nomor dipecah\n";
cek('potongan 1 lolos', sesi_kirim_pesan($pdo, $order, 'talent', '0812')['ok']);
cek('potongan 2 lolos', sesi_kirim_pesan($pdo, $order, 'talent', '3456')['ok']);
cek('potongan 3 ditolak', !sesi_kirim_pesan($pdo, $order, 'talent', '7890')['ok']);
cek('angka dari pihak lain tidak digabung', sesi_kirim_pesan($pdo, $order, 'customer', '12')['ok']);

echo "C. Gambar\n";
cek('order video call tidak boleh gambar', !sesi_boleh_gambar($orderVideo));
cek('order chat boleh gambar', sesi_boleh_gambar($order));
cek('order video call ditolak kirim gambar', !sesi_kirim_gambar($pdo, $orderVideo, 'customer', ['error' => 0, 'tmp_name' => '/tmp/x', 'size' => 1000])['ok']);
cek('unggahan palsu ditolak', !sesi_kirim_gambar($pdo, $order, 'customer', ['error' => 0, 'tmp_name' => __FILE__, 'size' => 1000])['ok']);

$tmp = sys_get_temp_dir() . '/uji-gambar-' . getmypid();
$img = imagecreatetruecolor(3000, 2000);
imagefill($img, 0, 0, imagecolorallocate($img, 200, 30, 30));
imagepng($img, $tmp . '.png');
$jpeg = sesi_olah_gambar($tmp . '.png');
$ukuran = $jpeg ? getimagesizefromstring($jpeg) : false;
cek('PNG besar jadi JPEG', $ukuran && $ukuran[2] === IMAGETYPE_JPEG);
cek('dikecilkan ke 1600 px', $ukuran && $ukuran[0] === 1600 && $ukuran[1] === 1067, json_encode($ukuran));
imagejpeg($img, $tmp . '.jpg');
// Sisipkan komentar dan penanda GPS palsu ke JPEG, harus hilang setelah diolah.
$mentah = file_get_contents($tmp . '.jpg');
$app1 = "Exif\0\0GPSLatitude-RAHASIA";
$mentah = substr($mentah, 0, 2) . "\xFF\xE1" . pack('n', strlen($app1) + 2) . $app1 . substr($mentah, 2);
file_put_contents($tmp . '-exif.jpg', $mentah);
$bersih = sesi_olah_gambar($tmp . '-exif.jpg');
cek('metadata terbuang', $bersih !== null && !str_contains($bersih, 'RAHASIA'));
file_put_contents($tmp . '.txt', '<?php echo 1; ?>');
cek('berkas teks berkedok gambar ditolak', sesi_olah_gambar($tmp . '.txt') === null);
file_put_contents($tmp . '-palsu.jpg', "\xFF\xD8\xFF\xE0" . str_repeat('A', 100) . '<?php system($_GET[1]); ?>');
cek('JPEG rusak berisi kode ditolak', sesi_olah_gambar($tmp . '-palsu.jpg') === null);
foreach (glob($tmp . '*') as $f) { @unlink($f); }

echo "\n$lulus lulus, $gagal gagal\n";
exit($gagal ? 1 : 0);
