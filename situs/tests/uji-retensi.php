<?php
/** Uji lama simpan isi chat: 1 tahun setelah sesi, hapus akun, laporan menahan (14 Des 2026). Jalankan: php tests/uji-retensi.php */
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
function push_kirim(...$a): bool { return true; }
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/retensi.php';

$pdo->exec("CREATE TABLE customers (id INTEGER PRIMARY KEY, name TEXT, email TEXT)");
$pdo->exec("CREATE TABLE talents (id INTEGER PRIMARY KEY, name TEXT, email TEXT)");
$pdo->exec("CREATE TABLE orders (id INTEGER PRIMARY KEY, customer_id INT, talent_id INT, status TEXT)");
$pdo->exec("CREATE TABLE sesi_order (order_id INTEGER PRIMARY KEY, berakhir_pada TEXT, ditutup_pada TEXT)");
$pdo->exec("CREATE TABLE chat_pesan (id INTEGER PRIMARY KEY AUTOINCREMENT, order_id INT, pengirim TEXT, jenis TEXT DEFAULT 'teks', teks TEXT, berkas TEXT, durasi INT, created_at TEXT)");
$pdo->exec("CREATE TABLE laporan_kasus (id INTEGER PRIMARY KEY, order_id INT, status TEXT)");

$kini = strtotime('2027-12-20 12:00:00');
$tgl = static fn (int $t) => date('Y-m-d H:i:s', $t);
$hari = 86400;

$pdo->exec("INSERT INTO customers (id, name, email) VALUES (1, 'A', 'a@x.id'), (2, 'B', 'b@x.id'), (3, 'C', 'c@x.id')");
$pdo->exec("INSERT INTO talents (id, name, email) VALUES (1, 'Nara', 'nara@x.id')");
/* 1: lewat setahun  2: baru 300 hari  3: lewat setahun tapi dilaporkan
   4: customer 2 minta hapus 10 hari lalu  5: customer 3 minta hapus 2 hari lalu (belum waktunya)
   6: sesi masih berjalan */
$pdo->exec("INSERT INTO orders (id, customer_id, talent_id, status) VALUES (1,1,1,'completed'),(2,1,1,'completed'),(3,1,1,'completed'),(4,2,1,'completed'),(5,3,1,'completed'),(6,1,1,'paid')");
$sesi = $pdo->prepare('INSERT INTO sesi_order (order_id, berakhir_pada, ditutup_pada) VALUES (?, ?, ?)');
$sesi->execute([1, $tgl($kini - 400 * $hari), $tgl($kini - 400 * $hari)]);
$sesi->execute([2, $tgl($kini - 300 * $hari), null]);
$sesi->execute([3, $tgl($kini - 400 * $hari), $tgl($kini - 400 * $hari)]);
$sesi->execute([4, $tgl($kini - 20 * $hari), $tgl($kini - 20 * $hari)]);
$sesi->execute([5, $tgl($kini - 20 * $hari), $tgl($kini - 20 * $hari)]);
$sesi->execute([6, null, null]);
$pdo->exec("INSERT INTO laporan_kasus (id, order_id, status) VALUES (1, 3, 'ditangani'), (2, 1, 'selesai')");

/* Berkas suara & gambar palsu untuk order 1. */
$gambar = 'uji-retensi-' . getmypid() . '.jpg';
$suara = 'uji-retensi-' . getmypid() . '.m4a';
file_put_contents(sesi_folder_gambar() . '/' . $gambar, 'x');
file_put_contents(sesi_folder_suara() . '/' . $suara, 'x');
$ins = $pdo->prepare('INSERT INTO chat_pesan (order_id, pengirim, jenis, teks, berkas, durasi, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)');
foreach ([1, 2, 3, 4, 5, 6] as $o) {
    $ins->execute([$o, 'customer', 'teks', "rahasia order $o", null, null, $tgl($kini - 500 * $hari)]);
}
$ins->execute([1, 'talent', 'gambar', '📷 Foto', $gambar, null, $tgl($kini - 401 * $hari)]);
$ins->execute([1, 'customer', 'suara', '🎤 Pesan suara', $suara, 12, $tgl($kini - 401 * $hari)]);

echo "A. Tanpa permintaan hapus akun\n";
$daftar = retensi_order_dibersihkan($pdo, 50, $kini);
sort($daftar);
cek('hanya order 1 yang waktunya (lewat 1 tahun, tidak dilaporkan aktif)', $daftar === [1], json_encode($daftar));

echo "B. Permintaan hapus akun\n";
$pdo->exec("CREATE TABLE hapus_akun (id INTEGER PRIMARY KEY, peran TEXT, akun_id INT, email TEXT, created_at TEXT)");
$h = $pdo->prepare('INSERT INTO hapus_akun (peran, akun_id, email, created_at) VALUES (?, ?, ?, ?)');
$h->execute(['customer', null, 'b@x.id', $tgl($kini - 10 * $hari)]); // dari web: akun dicari lewat email
$h->execute(['customer', 3, 'c@x.id', $tgl($kini - 2 * $hari)]);
$daftar = retensi_order_dibersihkan($pdo, 50, $kini);
sort($daftar);
cek('order 4 ikut (hapus akun > 7 hari, dicari lewat email)', $daftar === [1, 4], json_encode($daftar));

echo "C. Jalankan\n";
[$o, $p] = retensi_jalankan($pdo, 50, $kini);
cek('2 order, 4 pesan dibersihkan', $o === 2 && $p === 4, "$o/$p");
$sisa = $pdo->query("SELECT order_id, teks FROM chat_pesan WHERE teks LIKE 'rahasia%' ORDER BY order_id")->fetchAll(PDO::FETCH_KEY_PAIR);
cek('order 2, 3, 5, 6 utuh', array_keys($sisa) === [2, 3, 5, 6], json_encode(array_keys($sisa)));
$o1 = $pdo->query('SELECT teks, berkas, jenis FROM chat_pesan WHERE order_id = 1')->fetchAll();
cek('baris tetap ada (3) dengan teks pengganti', count($o1) === 3 && count(array_filter($o1, fn ($r) => $r['teks'] === RETENSI_TEKS_DIHAPUS && $r['berkas'] === null && $r['jenis'] === 'teks')) === 3, json_encode($o1));
cek('berkas gambar terhapus dari disk', !is_file(sesi_folder_gambar() . '/' . $gambar));
cek('berkas suara terhapus dari disk', !is_file(sesi_folder_suara() . '/' . $suara));
[$o, $p] = retensi_jalankan($pdo, 50, $kini);
cek('putaran berikutnya tidak mengulang', $o === 0 && $p === 0, "$o/$p");

echo "D. Laporan selesai melepas tahanan\n";
$pdo->exec("UPDATE laporan_kasus SET status = 'selesai' WHERE id = 1");
cek('order 3 sekarang dibersihkan', retensi_order_dibersihkan($pdo, 50, $kini) === [3]);
echo "E. Batas per putaran\n";
$pdo->exec("UPDATE hapus_akun SET created_at = '2020-01-01 00:00:00'");
cek('batas 1 dihormati', count(retensi_order_dibersihkan($pdo, 1, $kini)) === 1);

@unlink(sesi_folder_gambar() . '/' . $gambar);
@unlink(sesi_folder_suara() . '/' . $suara);
echo "\nLulus: $lulus, gagal: $gagal\n";
exit($gagal > 0 ? 1 : 0);
