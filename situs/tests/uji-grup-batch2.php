<?php
/**
 * Uji: talent Batch 2 yang belum lolos tes tidak melihat link grup apa pun.
 *
 * Sejak 11 Okt 2026 link grup baru muncul setelah talent dinyatakan lolos tes
 * (includes/rekrut.php).
 *
 * Diubah 5 Nov 2026. Dulu aturannya "link grup Batch 1 tidak boleh muncul di
 * dashboard Batch 2 sama sekali", karena grupnya direncanakan dipisah. Oka
 * memutuskan Batch 2 yang lolos masuk ke grup talent yang sudah ada, jadi
 * larangan itu tidak berlaku lagi. Yang masih dijaga, dan ini bagian
 * pentingnya: talent Batch 2 yang BELUM lolos tes tetap tidak boleh melihat
 * link grup mana pun. Talent uji di berkas ini memang belum mengerjakan tes,
 * jadi pemeriksaannya tetap bermakna.
 *
 * Dashboard dirender sungguhan untuk satu talent uji Batch 2. Talent uji
 * dibuat dan dihapus sendiri oleh berkas ini.
 *
 * Jalankan dari CLI:  php tests/uji-grup-batch2.php
 */
if (PHP_SAPI !== 'cli' && !defined('TC_UJI_HTTP')) { http_response_code(404); exit; }

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/mailer.php';
require_once __DIR__ . '/../includes/angkatan.php';

$pdo = temancerita_db();
$lulus = 0; $gagal = 0;

function cek(string $nama, bool $benar, string $info = ''): void
{
    global $lulus, $gagal;
    if ($benar) { $lulus++; echo "  ok   $nama\n"; }
    else        { $gagal++; echo "  GAGAL $nama " . $info . "\n"; }
}

echo "\n== 1. Kode dashboard ==\n";
$isi = (string) @file_get_contents(__DIR__ . '/../dashboard-talent.php');
cek('dashboard memuat angkatan.php', strpos($isi, "includes/angkatan.php") !== false);
/* Dashboard tidak lagi membaca app_settings sendiri untuk Batch 2. Satu
   sumber, rekrut_link_grup(), supaya dashboard, email undangan interview, dan
   email penerimaan tidak mungkin menunjuk grup yang berbeda. */
cek('Batch 2 mengambil grup lewat rekrut_link_grup()', strpos($isi, 'rekrut_link_grup($pdo)') !== false);
cek('Batch 2 mengambil nama grup lewat rekrut_nama_grup()', strpos($isi, 'rekrut_nama_grup($pdo)') !== false);
cek('dashboard memuat rekrut.php', strpos($isi, "includes/rekrut.php") !== false);
cek('Batch 2 memakai alur rekrutmen sendiri', strpos($isi, 'rekrut_langkah_batch2(') !== false);
cek('Angkatan 1 tetap memakai link grup lama', strpos($isi, "\$waLink = app_setting(\$pdo, 'wa_group_link', '');") !== false);

$linkLama  = (string) app_setting($pdo, 'wa_group_link', '');
$linkBaru  = (string) app_setting($pdo, 'wa_group_link_batch2', '');
cek('link grup Batch 1 masih terpasang untuk Angkatan 1', $linkLama !== '');
echo '  (info) link grup Batch 2 ' . ($linkBaru === '' ? 'belum diisi' : 'sudah diisi') . "\n";

echo "\n== 2. Dashboard talent Batch 2 dirender ==\n";
$email = 'uji-grup-' . bin2hex(random_bytes(4)) . '@temanceritaa.test';
$pdo->prepare(
    'INSERT INTO talents (name, email, phone, password_hash, age, gender, city, minat, hobbies, bio,
     rate_text, rate_per_hour, services, is_approved, is_active, created_at, updated_at,
     applied_service, screening_status, ktp_status, offline_available, offline_rate_per_hour, is_verified, offline_verified)
     VALUES (?, ?, ?, ?, 24, ?, ?, ?, ?, ?, ?, ?, ?, 0, 1, NOW(), NOW(), ?, ?, ?, 0, 0, 0, 0)'
)->execute([
    'Talent Uji Grup', $email, '08' . random_int(1000000000, 1999999999),
    password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT),
    'P', 'Bandung', 'musik', 'uji otomatis', 'Akun uji, bukan orang sungguhan.',
    'Rp 25rb/jam', 25000, 'chat', 'online', 'baru', 'belum',
]);
$id = (int) $pdo->lastInsertId();
cek('talent uji Batch 2 dibuat', $id > 0);

$html = '';
try {
    if (session_status() !== PHP_SESSION_ACTIVE) { @session_start(); }
    $_SESSION['talent_id'] = $id;
    $_SERVER['REQUEST_METHOD'] = 'GET';
    ob_start();
    try { include __DIR__ . '/../dashboard-talent.php'; }
    finally { $html = (string) ob_get_clean(); }
} catch (Throwable $e) {
    cek('dashboard bisa dirender', false, $e->getMessage() . ' @' . basename($e->getFile()) . ':' . $e->getLine());
}
unset($_SESSION['talent_id']);

cek('dashboard Batch 2 berhasil dirender', strlen($html) > 5000, strlen($html) . ' byte');
/* Sejak 5 Nov 2026 grupnya memang grup Batch 1. Yang dijaga bukan lagi
   "jangan sampai kelihatan", tapi "jangan kelihatan sebelum lolos tes". */
cek('link grup belum muncul sebelum lolos tes', $linkLama === '' || strpos($html, $linkLama) === false);
cek('talent Batch 2 yang belum tes diajak mengerjakan tes', strpos($html, 'tes-batch2.php') !== false);
cek('link grup Batch 2 belum muncul sebelum tes', $linkBaru === '' || strpos($html, $linkBaru) === false);
cek('tidak ada link chat.whatsapp.com sama sekali sebelum tes', strpos($html, 'chat.whatsapp.com') === false);

echo "\n== 3. Bersih-bersih ==\n";
$pdo->prepare('DELETE FROM talents WHERE id = ?')->execute([$id]);
cek('talent uji terhapus', (int) $pdo->query('SELECT COUNT(*) FROM talents WHERE id = ' . $id)->fetchColumn() === 0);

echo "\nHasil: $lulus lulus, $gagal gagal\n";
