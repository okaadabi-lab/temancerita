<?php
/**
 * Uji perubahan 19 Okt 2026: order yang belum dibayar tidak lagi tak terlihat.
 *
 *  1. Talent melihat order yang menunggu pembayaran, tanpa identitas customer.
 *  2. Admin diberi tahu kalau ada order yang menggantung lebih dari 2 jam.
 *  3. Customer diingatkan sekali lewat email kalau pesanannya belum dibayar.
 *
 * Semua baris uji dibuat lalu dihapus lagi oleh berkas ini.
 *
 * Jalankan dari CLI:  php tests/uji-order-menunggu.php
 */
if (PHP_SAPI !== 'cli' && !defined('TC_UJI_HTTP')) { http_response_code(404); exit; }

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/mailer.php';
require_once __DIR__ . '/../includes/orders.php';

$pdo = temancerita_db();
$lulus = 0; $gagal = 0;

function cek(string $nama, bool $benar, string $info = ''): void
{
    global $lulus, $gagal;
    if ($benar) { $lulus++; echo "  ok   $nama\n"; }
    else        { $gagal++; echo "  GAGAL $nama " . $info . "\n"; }
}

echo "\n== 0. Kolom yang dibutuhkan ==\n";
$adaKolom = true;
try { $pdo->query('SELECT ingat_pada FROM orders LIMIT 1'); } catch (Throwable $e) { $adaKolom = false; }
cek('kolom orders.ingat_pada sudah ada', $adaKolom, 'jalankan sql/2026-10-19-order-ingat.sql dulu');

$sufiks = substr((string) time(), -6);
$hash = password_hash('SandiUji12345', PASSWORD_BCRYPT);
$pdo->prepare(
    'INSERT INTO talents (name, email, email_norm, phone, password_hash, age, gender, city, bio, rate_text, rate_per_hour, services,
        is_approved, is_active, is_verified, screening_status, ktp_status, akun_uji, created_at)
     VALUES (?, ?, ?, ?, ?, 23, ?, ?, ?, ?, ?, ?, 1, 1, 1, ?, ?, 1, NOW())'
)->execute(['Talent Uji Order', 'talentorder' . $sufiks . '@uji.temanceritaa.test', 'talentorder' . $sufiks . '@uji.temanceritaa.test',
            '62899100' . $sufiks, $hash, 'P', 'Bandung', 'Akun uji.', 'Rp 30rb/jam', 30000, 'chat', 'diterima', 'belum']);
$idT = (int) $pdo->lastInsertId();

$pdo->prepare('INSERT INTO customers (name, email, email_norm, phone, password_hash, is_verified, tamu) VALUES (?, ?, ?, ?, ?, 1, 0)')
    ->execute(['Customer Uji Order', 'custorder' . $sufiks . '@uji.temanceritaa.test', 'custorder' . $sufiks . '@uji.temanceritaa.test', '62899200' . $sufiks, $hash]);
$idC = (int) $pdo->lastInsertId();

$pdo->prepare('INSERT INTO customers (name, email, email_norm, phone, password_hash, is_verified, tamu) VALUES (?, ?, ?, ?, ?, 0, 1)')
    ->execute(['Tamu Uji Order', 'tamu.62899300' . $sufiks . '@tamu.temanceritaa.com', 'tamu.62899300' . $sufiks . '@tamu.temanceritaa.com', '62899300' . $sufiks, '']);
$idTamu = (int) $pdo->lastInsertId();

$buat = $pdo->prepare(
    'INSERT INTO orders (customer_id, talent_id, duration_minutes, rate_per_hour, total_price, harga_asli, talent_persen, status, service_type, service_code, created_at)
     VALUES (?, ?, 60, 30000, 30000, 30000, 70, ?, ?, ?, ?)'
);
$jamLalu = static fn (int $j): string => date('Y-m-d H:i:s', time() - $j * 3600);

$buat->execute([$idC, $idT, 'awaiting_payment', 'online', 'chat', $jamLalu(5)]);   $o5 = (int) $pdo->lastInsertId();
$buat->execute([$idC, $idT, 'awaiting_payment', 'online', 'chat', $jamLalu(1)]);   $o1 = (int) $pdo->lastInsertId();
$buat->execute([$idC, $idT, 'pending', 'online', 'chat', $jamLalu(8)]);            $oBayar = (int) $pdo->lastInsertId();
$buat->execute([$idTamu, $idT, 'awaiting_payment', 'online', 'chat', $jamLalu(6)]); $oTamu = (int) $pdo->lastInsertId();
$semua = [$o5, $o1, $oBayar, $oTamu];

/* ─────────────────────────────────────────────────────────────────────── */
echo "\n== 1. Yang dilihat talent ==\n";

$menunggu = get_talent_orders_menunggu($pdo, $idT);
$idM = array_map(static fn ($o) => (int) $o['id'], $menunggu);
cek('order yang menunggu pembayaran terlihat', in_array($o5, $idM, true) && in_array($o1, $idM, true));
cek('order yang sudah dibayar tidak ikut di daftar menunggu', !in_array($oBayar, $idM, true));
$bocor = false;
foreach ($menunggu as $o) {
    if (array_key_exists('customer_name', $o) || array_key_exists('customer_phone', $o)) { $bocor = true; }
}
cek('nama dan nomor customer tidak ikut terbawa', !$bocor);

$dibayar = get_talent_orders($pdo, $idT);
$idB = array_map(static fn ($o) => (int) $o['id'], $dibayar);
cek('daftar order lama tetap hanya yang sudah dibayar', in_array($oBayar, $idB, true) && !in_array($o5, $idB, true));
cek('di daftar yang sudah dibayar, nama customer tetap ada', ($dibayar[0]['customer_name'] ?? '') !== '');

cek('sisa waktu order 5 jam lalu: 19 jam', order_sisa_jam(['created_at' => $jamLalu(5)]) === 19);
cek('sisa waktu order 30 jam lalu: 0', order_sisa_jam(['created_at' => $jamLalu(30)]) === 0);

/* ─────────────────────────────────────────────────────────────────────── */
echo "\n== 2. Yang dilihat admin ==\n";

$gantung = order_menggantung($pdo, 2);
$idG = array_map(static fn ($o) => (int) $o['id'], $gantung);
cek('order 5 jam lalu masuk daftar menggantung', in_array($o5, $idG, true));
cek('order 1 jam lalu belum masuk', !in_array($o1, $idG, true));
cek('order yang sudah dibayar tidak masuk', !in_array($oBayar, $idG, true));
$punyaNama = true;
foreach ($gantung as $g) { if (($g['customer_name'] ?? '') === '' || ($g['talent_name'] ?? '') === '') { $punyaNama = false; } }
cek('admin melihat nama customer dan talentnya', $punyaNama);

$ix = (string) @file_get_contents(__DIR__ . '/../admin/index.php');
cek('halaman depan admin memasang spanduk peringatan', str_contains($ix, 'peringatan-gantung'));
$dt = (string) @file_get_contents(__DIR__ . '/../dashboard-talent.php');
cek('dashboard talent memasang kotak menunggu pembayaran', str_contains($dt, 'o-menunggu'));
cek('dashboard talent mengingatkan jangan mulai dulu', str_contains($dt, 'Jangan mulai sesinya dulu'));

/* ─────────────────────────────────────────────────────────────────────── */
echo "\n== 3. Pengingat ke customer ==\n";

$belum = (int) $pdo->query("SELECT COUNT(*) FROM orders WHERE id IN (" . implode(',', $semua) . ") AND ingat_pada IS NOT NULL")->fetchColumn();
cek('belum ada order uji yang ditandai', $belum === 0);

$hasil = order_ingatkan_customer($pdo, 3, 24, 20);
cek('pengingat berjalan tanpa galat', is_array($hasil) && isset($hasil['dikirim']));

$tandaO5 = $pdo->query("SELECT ingat_pada FROM orders WHERE id = $o5")->fetchColumn();
cek('order 5 jam lalu sudah ditandai', $tandaO5 !== null && $tandaO5 !== false);
$tandaO1 = $pdo->query("SELECT ingat_pada FROM orders WHERE id = $o1")->fetchColumn();
cek('order 1 jam lalu belum ditandai, belum waktunya', $tandaO1 === null);
$tandaTamu = $pdo->query("SELECT ingat_pada FROM orders WHERE id = $oTamu")->fetchColumn();
cek('order tamu tanpa email ikut ditandai supaya tidak diperiksa ulang', $tandaTamu !== null && $tandaTamu !== false);

$sebelum = (int) $pdo->query("SELECT COUNT(*) FROM email_outbox")->fetchColumn()
         + (int) $pdo->query("SELECT COUNT(*) FROM email_log")->fetchColumn();
$ulang = order_ingatkan_customer($pdo, 3, 24, 20);
cek('putaran kedua tidak mengirim ulang', (int) $ulang['dikirim'] === 0, json_encode($ulang));
$sesudah = (int) $pdo->query("SELECT COUNT(*) FROM email_outbox")->fetchColumn()
         + (int) $pdo->query("SELECT COUNT(*) FROM email_log")->fetchColumn();
cek('tidak ada email tambahan di putaran kedua', $sesudah === $sebelum, $sebelum . ' lalu ' . $sesudah);

$cr = (string) @file_get_contents(__DIR__ . '/../cron/kirim-antrean.php');
cek('cron yang sudah ada ikut memanggil pengingat', str_contains($cr, 'order_ingatkan_customer('));

/* ─────────────────────────────────────────────────────────────────────── */
echo "\n== 4. Bersih-bersih ==\n";

$pdo->exec('DELETE FROM orders WHERE id IN (' . implode(',', $semua) . ')');
$pdo->exec('DELETE FROM customers WHERE id IN (' . $idC . ', ' . $idTamu . ')');
$pdo->exec('DELETE FROM talents WHERE id = ' . $idT);
cek('order uji terhapus', (int) $pdo->query('SELECT COUNT(*) FROM orders WHERE id IN (' . implode(',', $semua) . ')')->fetchColumn() === 0);
cek('customer uji terhapus', (int) $pdo->query('SELECT COUNT(*) FROM customers WHERE id IN (' . $idC . ', ' . $idTamu . ')')->fetchColumn() === 0);
cek('talent uji terhapus', (int) $pdo->query('SELECT COUNT(*) FROM talents WHERE id = ' . $idT)->fetchColumn() === 0);

echo "\nHasil: $lulus lulus, $gagal gagal\n";
