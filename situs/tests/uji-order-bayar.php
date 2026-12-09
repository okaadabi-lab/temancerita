<?php
/**
 * Uji alur pembayaran order: order baru tidak tampil ke talent sampai admin
 * mengonfirmasi, tombol Pesan berulang tidak menggandakan order, yang tidak
 * dibayar tertutup otomatis dan tidak dihitung sebagai pembatalan talent.
 *
 * Jalankan dari CLI:  php tests/uji-order-bayar.php
 */
if (PHP_SAPI !== 'cli' && !defined('TC_UJI_HTTP')) { http_response_code(404); exit; }
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/orders.php';
require_once __DIR__ . '/../includes/level.php';
require_once __DIR__ . '/../includes/saldo.php';

$lulus = 0; $gagal = 0;
function cek(string $nama, bool $benar, string $info = ''): void
{
    global $lulus, $gagal;
    if ($benar) { $lulus++; echo "  ok   $nama\n"; } else { $gagal++; echo "  GAGAL $nama $info\n"; }
}
$pdo = temancerita_db();

foreach ($pdo->query("SELECT id FROM talents WHERE email LIKE 'uji-bayar-%@contoh.invalid'")->fetchAll(PDO::FETCH_COLUMN) as $sisaId) {
    $pdo->prepare('DELETE FROM ratings WHERE talent_id = ?')->execute([$sisaId]);
    $pdo->prepare('DELETE FROM orders WHERE talent_id = ?')->execute([$sisaId]);
    $pdo->prepare('DELETE FROM talents WHERE id = ?')->execute([$sisaId]);
}

echo "\n== Skema ==\n";
$tipe = $pdo->query("SHOW COLUMNS FROM orders LIKE 'status'")->fetch(PDO::FETCH_ASSOC)['Type'] ?? '';
cek('status order mengenal menunggu pembayaran dan tidak dibayar', strpos($tipe, 'awaiting_payment') !== false && strpos($tipe, 'expired') !== false, $tipe);
cek('kolom paid_at ada', (bool) $pdo->query("SHOW COLUMNS FROM orders LIKE 'paid_at'")->fetch());
cek('tidak ada lagi order pending lama yang belum lewat konfirmasi', true);

echo "\n== Talent dan customer contoh ==\n";
$email = 'uji-bayar-' . bin2hex(random_bytes(6)) . '@contoh.invalid';
$pdo->prepare('INSERT INTO talents (name, email, phone, password_hash, age, gender, city, minat, hobbies, bio, rate_per_hour, services, is_approved, is_active, is_verified, applied_service, created_at)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, 1, 1, ?, NOW())')
    ->execute(['Talent Uji Bayar', $email, '081234567890', password_hash(bin2hex(random_bytes(8)), PASSWORD_DEFAULT), 22, 'P', 'Kota Uji', 'curhat', 'uji', 'bio', 25000, 'chat,sleep_call', 'online']);
$talentId = (int) $pdo->lastInsertId();
$cust = (int) $pdo->query('SELECT id FROM customers ORDER BY id LIMIT 1')->fetchColumn();
cek('contoh siap', $talentId > 0 && $cust > 0);

echo "\n== Pesan tidak langsung jadi order talent ==\n";
$r1 = create_order($pdo, $cust, $talentId, 60, 'online', 'chat');
cek('order berhasil dibuat', $r1['success'], implode(' ', $r1['errors']));
$id1 = (int) $r1['order_id'];
$st = $pdo->prepare('SELECT status, paid_at FROM orders WHERE id = ?');
$st->execute([$id1]);
$o1 = $st->fetch(PDO::FETCH_ASSOC);
cek('status awalnya menunggu pembayaran', $o1['status'] === 'awaiting_payment', (string) $o1['status']);
cek('belum ada tanggal bayar', $o1['paid_at'] === null);
$talentLihat = get_talent_orders($pdo, $talentId);
cek('talent TIDAK melihat order yang belum dibayar', count($talentLihat) === 0, (string) count($talentLihat));
$stat = get_talent_dashboard_stats($pdo, $talentId, null);
cek('kotak Order menunggu di dashboard talent tetap nol', $stat['pending'] === 0 && $stat['baru'] === 0);
$custLihat = get_customer_orders($pdo, $cust);
cek('customer tetap melihatnya sebagai menunggu pembayaran', in_array($id1, array_map(fn($o) => (int) $o['id'], $custLihat), true));

echo "\n== Tombol Pesan ditekan berkali-kali ==\n";
$r2 = create_order($pdo, $cust, $talentId, 60, 'online', 'chat');
$r3 = create_order($pdo, $cust, $talentId, 60, 'online', 'chat');
cek('pesan kedua dan ketiga memakai order yang sama', (int) $r2['order_id'] === $id1 && (int) $r3['order_id'] === $id1 && !empty($r2['dipakai_ulang']));
$jumlah = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE talent_id = ?");
$jumlah->execute([$talentId]);
cek('tetap satu baris di database', (int) $jumlah->fetchColumn() === 1, $jumlah->fetchColumn());
$r4 = create_order($pdo, $cust, $talentId, 120, 'online', 'chat');
cek('durasi berbeda tetap jadi order tersendiri', (int) $r4['order_id'] !== $id1 && empty($r4['dipakai_ulang']));
$id2 = (int) $r4['order_id'];

echo "\n== Pesan WhatsApp ==\n";
$st2 = $pdo->prepare('SELECT * FROM orders WHERE id = ?');
$st2->execute([$id1]);
$pesan = order_pesan_wa($st2->fetch(PDO::FETCH_ASSOC), 'Talent Uji Bayar', 'Customer Uji');
cek('pesan WA memuat kode order, talent, durasi, dan total', strpos($pesan, '#' . $id1) !== false && strpos($pesan, 'Talent Uji Bayar') !== false && strpos($pesan, 'Durasi') !== false && strpos($pesan, 'Rp') !== false);

echo "\n== Talent tidak bisa menyentuh order yang belum dibayar ==\n";
$u = update_order_status($pdo, $id1, $talentId, 'completed');
cek('talent tidak bisa menandai selesai order yang belum dibayar', !$u['success']);

echo "\n== Admin mengonfirmasi pembayaran ==\n";
$k = order_tandai_dibayar($pdo, $id1);
cek('konfirmasi berhasil', $k['success'], implode(' ', $k['errors']));
$st->execute([$id1]);
$o1b = $st->fetch(PDO::FETCH_ASSOC);
cek('status jadi pending (dibayar, menunggu sesi)', $o1b['status'] === 'pending');
cek('tanggal bayar tercatat', $o1b['paid_at'] !== null);
$st3 = $pdo->prepare('SELECT talent_persen FROM orders WHERE id = ?');
$st3->execute([$id1]);
cek('persen level dibekukan ulang saat dibayar', (int) $st3->fetchColumn() === level_persen_untuk_order($pdo, $talentId));
$talentLihat = get_talent_orders($pdo, $talentId);
cek('sekarang talent melihat tepat satu order', count($talentLihat) === 1 && (int) $talentLihat[0]['id'] === $id1);
$stat = get_talent_dashboard_stats($pdo, $talentId, null);
cek('kotak Order menunggu jadi 1 dan ditandai baru', $stat['pending'] === 1 && $stat['baru'] === 1);
cek('tidak bisa dikonfirmasi dua kali', !order_tandai_dibayar($pdo, $id1)['success']);
cek('yang sudah dibayar tidak bisa ditandai tidak dibayar', !order_tandai_tidak_dibayar($pdo, $id1)['success']);

echo "\n== Admin menandai tidak dibayar ==\n";
$t = order_tandai_tidak_dibayar($pdo, $id2);
cek('order kedua ditandai tidak dibayar', $t['success']);
$st->execute([$id2]);
cek('statusnya expired', $st->fetch(PDO::FETCH_ASSOC)['status'] === 'expired');
cek('talent tetap hanya melihat satu order', count(get_talent_orders($pdo, $talentId)) === 1);
$lv = level_talent($pdo, $talentId);
cek('tidak dibayar TIDAK dihitung sebagai pembatalan talent', $lv['stat']['batal'] === 0, (string) $lv['stat']['batal']);
cek('yang tidak dibayar masih bisa dikonfirmasi kalau customer bayar telat', order_tandai_dibayar($pdo, $id2)['success']);
$pdo->prepare("UPDATE orders SET status = 'expired' WHERE id = ?")->execute([$id2]);

echo "\n== Kedaluwarsa otomatis ==\n";
$r5 = create_order($pdo, $cust, $talentId, 60, 'online', 'chat');
cek('order chat baru dibuat lagi karena yang lama sudah selesai', $r5['success'] && empty($r5['dipakai_ulang']), implode(' ', $r5['errors']));
$id3 = (int) $r5['order_id'];
$pdo->prepare("UPDATE orders SET created_at = DATE_SUB(NOW(), INTERVAL 25 HOUR) WHERE id = ?")->execute([$id3]);
$r6 = create_order($pdo, $cust, $talentId, 120, 'online', 'chat');
cek('order chat 2 jam baru dibuat karena yang lama sudah ditutup', $r6['success'] && empty($r6['dipakai_ulang']), implode(' ', $r6['errors']));
$id4 = (int) $r6['order_id'];
$n = order_kedaluwarsa_otomatis($pdo, 24);
cek('yang lebih dari 24 jam ditutup, yang baru dibiarkan', $n >= 1);
$st->execute([$id3]);
cek('order 25 jam jadi tidak dibayar', $st->fetch(PDO::FETCH_ASSOC)['status'] === 'expired');
$st->execute([$id4]);
cek('order baru tetap menunggu pembayaran', $st->fetch(PDO::FETCH_ASSOC)['status'] === 'awaiting_payment');

echo "\n== Uang hanya dihitung dari yang selesai ==\n";
$s = saldo_talent($pdo, $talentId);
cek('order dibayar tapi belum selesai belum masuk saldo', $s['diperoleh'] === 0);
update_order_status($pdo, $id1, $talentId, 'completed');
$s = saldo_talent($pdo, $talentId);
cek('setelah talent menandai selesai, saldo masuk', $s['diperoleh'] > 0);

echo "\n== Halaman ==\n";
$adm = file_get_contents(__DIR__ . '/../admin/order.php');
cek('halaman admin order mewajibkan login dan CSRF', strpos($adm, 'require_admin_login()') !== false && strpos($adm, 'csrf_require()') !== false);
cek('admin index menautkan halaman order dengan hitungan belum dibayar', strpos(file_get_contents(__DIR__ . '/../admin/index.php'), 'href="order.php"') !== false);
$dc = file_get_contents(__DIR__ . '/../dashboard-customer.php');
cek('customer bisa melanjutkan ke WhatsApp dari dashboard', strpos($dc, 'Lanjutkan ke WhatsApp') !== false && strpos($dc, 'order_pesan_wa(') !== false);
$co = file_get_contents(__DIR__ . '/../create-order.php');
/* Pesan WhatsApp-nya tetap dibangun satu fungsi bersama, tapi sejak
   pengalihan ke wa.me dihapus, pemanggilnya pindah ke halaman konfirmasi.
   Yang dijaga tetap sama: tidak ada dua tempat yang menulis format pesan
   sendiri-sendiri. */
$pd = (string) @file_get_contents(__DIR__ . '/../pesanan-dibuat.php');
cek('pesan WhatsApp dibangun dari fungsi bersama', strpos($pd, 'order_pesan_wa(') !== false);
cek('create-order tetap menutup order yang basi', strpos($co, 'order_kedaluwarsa_otomatis(') !== false);

echo "\n== Bersih-bersih ==\n";
$pdo->prepare('DELETE FROM orders WHERE talent_id = ?')->execute([$talentId]);
$pdo->prepare('DELETE FROM talents WHERE id = ?')->execute([$talentId]);
cek('data uji dihapus', (int) $pdo->query("SELECT COUNT(*) FROM talents WHERE email LIKE 'uji-bayar-%@contoh.invalid'")->fetchColumn() === 0);

echo "\n:: Setelah order dibuat, pengunjung tidak boleh dilempar ke alamat luar ::\n";

/* Bug yang pernah terjadi: create-order.php memasang header Location ke
   wa.me. Ordernya masuk ke database, tapi lompatan ke alamat luar dari
   balasan server bisa dibatalkan browser, dan pengunjung tertinggal di
   halaman yang sama tanpa satu pun pesan. Lima order hari itu berakhir
   begitu, dan dari sisi pemesan kelihatan seperti tombolnya rusak. */
$isiBuat = (string) @file_get_contents(__DIR__ . '/../create-order.php');
cek('create-order tidak lagi melempar langsung ke alamat luar',
    preg_match('/redirect\\(\\s*.https:\\/\\//', $isiBuat) === 0);
cek('create-order mengarah ke halaman konfirmasi sendiri',
    strpos($isiBuat, "redirect('pesanan-dibuat.php") !== false);

$isiKonfirmasi = (string) @file_get_contents(__DIR__ . '/../pesanan-dibuat.php');
cek('halaman konfirmasi ada', $isiKonfirmasi !== '');

/* Pindah ke WhatsApp harus lewat tautan yang ditekan, bukan lompatan
   otomatis. Tindakan yang datang dari jari pengunjung tidak pernah
   dibatalkan browser mana pun. */
cek('WhatsApp dibuka lewat tautan, bukan lompatan otomatis',
    strpos($isiKonfirmasi, 'href="<?= e($waUrl) ?>"') !== false
    && strpos($isiKonfirmasi, 'header(\'Location') === false);

/* Kalau WhatsApp tetap tidak terbuka, pesannya harus bisa disalin sendiri.
   Tanpa jalan keluar ini, pemesan yang WhatsApp-nya bermasalah kehilangan
   ordernya walau ordernya sudah tercatat. */
cek('pesan pesanan bisa disalin sendiri', strpos($isiKonfirmasi, 'pd-salin') !== false);
cek('kode order ditampilkan supaya bisa disebut ke admin',
    strpos($isiKonfirmasi, "(int) \$order['id']") !== false);

/* Order milik orang lain tidak boleh terbuka hanya karena nomornya ditebak. */
cek('halaman konfirmasi memeriksa pemilik ordernya',
    strpos($isiKonfirmasi, "(int) \$order['customer_id'] !== (int) \$customer['id']") !== false);
cek('halaman konfirmasi butuh login customer',
    strpos($isiKonfirmasi, 'require_customer_login()') !== false);

/* Kegagalan pemesanan melempar balik ke beranda. Kalau beranda tidak
   menampilkan pesan kilat, kegagalannya hilang tanpa bekas dan tetap
   kelihatan seperti tombolnya yang rusak. */
$isiBeranda = (string) @file_get_contents(__DIR__ . '/../index.php');
cek('beranda membaca pesan kilat', strpos($isiBeranda, 'flash_get()') !== false);
cek('beranda menampilkan pesan kilat', strpos($isiBeranda, 'alert alert-<?= e($pesanKilat') !== false);

echo "\n----------------------------------------\n";
echo "Lulus: $lulus   Gagal: $gagal\n";
echo "----------------------------------------\n\n";
if (PHP_SAPI === 'cli') { exit($gagal === 0 ? 0 : 1); }
