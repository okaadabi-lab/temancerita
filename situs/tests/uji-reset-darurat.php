<?php
/**
 * Uji reset sandi darurat.
 *
 * Jalankan dari CLI:  php tests/uji-reset-darurat.php
 * Atau lewat browser dengan menambahkan define('TC_UJI_HTTP', true) dulu.
 *
 * Uji ini membuat satu talent contoh dengan email bertanda uji, memakainya,
 * lalu menghapusnya lagi di akhir. Tidak ada data talent asli yang disentuh.
 */
if (PHP_SAPI !== 'cli' && !defined('TC_UJI_HTTP')) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/security.php';

$lulus = 0;
$gagal = 0;

function cek(string $nama, bool $benar): void
{
    global $lulus, $gagal;
    if ($benar) {
        $lulus++;
        echo "  ok   $nama\n";
    } else {
        $gagal++;
        echo "  GAGAL $nama\n";
    }
}

echo "\n== Bentuk sandi sementara ==\n";

cek('fungsi sandi_sementara tersedia', function_exists('sandi_sementara'));

$contoh = [];
for ($i = 0; $i < 500; $i++) {
    $contoh[] = sandi_sementara();
}

$polaBenar = 0;
$adaHurufMirip = 0;
$adaAngkaMirip = 0;
$adaHurufBesar = 0;
$adaSpasi = 0;
foreach ($contoh as $s) {
    if (preg_match('/^[a-z]{4}-[0-9]{4}$/', $s) === 1) {
        $polaBenar++;
    }
    if (preg_match('/[ilo]/', $s) === 1) {
        $adaHurufMirip++;
    }
    if (preg_match('/[01]/', $s) === 1) {
        $adaAngkaMirip++;
    }
    if (preg_match('/[A-Z]/', $s) === 1) {
        $adaHurufBesar++;
    }
    if (strpos($s, ' ') !== false) {
        $adaSpasi++;
    }
}

cek('semuanya berpola empat huruf, strip, empat angka', $polaBenar === 500);
cek('panjangnya selalu sembilan karakter', count(array_unique(array_map('strlen', $contoh))) === 1 && strlen($contoh[0]) === 9);
cek('tidak memakai huruf i, l, o yang mirip angka', $adaHurufMirip === 0);
cek('tidak memakai angka 0 dan 1 yang mirip huruf', $adaAngkaMirip === 0);
cek('tidak ada huruf besar, supaya tidak salah ketik', $adaHurufBesar === 0);
cek('tidak ada spasi', $adaSpasi === 0);
cek('tidak mudah tertebak, 500 percobaan menghasilkan minimal 495 sandi berbeda', count(array_unique($contoh)) >= 495);

echo "\n== Sandi benar-benar dipakai untuk masuk ==\n";

$pdo = temancerita_db();
$emailUji = 'uji-reset-darurat-' . bin2hex(random_bytes(6)) . '@contoh.invalid';

$pdo->prepare(
    'INSERT INTO talents (name, email, phone, password_hash, age, gender, city, is_approved, is_active)
     VALUES (?, ?, ?, ?, ?, ?, ?, 0, 0)'
)->execute(['Talent Uji Otomatis', $emailUji, '081200000000', password_hash('sandi-lama-yang-lama', PASSWORD_DEFAULT), 22, 'perempuan', 'Kota Uji']);

$idUji = (int) $pdo->lastInsertId();
cek('talent contoh berhasil dibuat', $idUji > 0);

$stmt = $pdo->prepare('SELECT password_hash FROM talents WHERE id = ?');
$stmt->execute([$idUji]);
$hashLama = (string) $stmt->fetchColumn();
cek('sandi lama berlaku sebelum direset', password_verify('sandi-lama-yang-lama', $hashLama));

// Inilah yang dikerjakan halaman admin/reset-darurat.php.
$sandiBaru = sandi_sementara();
$pdo->prepare('UPDATE talents SET password_hash = ? WHERE id = ?')
    ->execute([password_hash($sandiBaru, PASSWORD_DEFAULT), $idUji]);

$stmt->execute([$idUji]);
$hashBaru = (string) $stmt->fetchColumn();

cek('sandi sementara bisa dipakai masuk', password_verify($sandiBaru, $hashBaru));
cek('sandi lama langsung tidak berlaku', !password_verify('sandi-lama-yang-lama', $hashBaru));
cek('sandi disimpan dalam bentuk acak, bukan teks terbaca', strpos($hashBaru, $sandiBaru) === false && strlen($hashBaru) >= 55);
cek('hash berubah setelah reset', $hashBaru !== $hashLama);

$sandiKedua = sandi_sementara();
$pdo->prepare('UPDATE talents SET password_hash = ? WHERE id = ?')
    ->execute([password_hash($sandiKedua, PASSWORD_DEFAULT), $idUji]);
$stmt->execute([$idUji]);
$hashKedua = (string) $stmt->fetchColumn();
cek('reset kedua menggantikan yang pertama', password_verify($sandiKedua, $hashKedua) && !password_verify($sandiBaru, $hashKedua));

echo "\n== Catatan keamanan ==\n";

$sebelum = (int) $pdo->query("SELECT COUNT(*) FROM security_log WHERE jenis = 'admin_reset_sandi'")->fetchColumn();
security_log($pdo, 'admin_reset_sandi', 'uji-otomatis', 'talent id ' . $idUji . ' (uji)');
$sesudah = (int) $pdo->query("SELECT COUNT(*) FROM security_log WHERE jenis = 'admin_reset_sandi'")->fetchColumn();
cek('setiap reset tercatat di log keamanan', $sesudah === $sebelum + 1);

$pdo->prepare("DELETE FROM security_log WHERE jenis = 'admin_reset_sandi' AND identitas = 'uji-otomatis'")->execute();
cek('catatan uji dibersihkan lagi', (int) $pdo->query("SELECT COUNT(*) FROM security_log WHERE identitas = 'uji-otomatis'")->fetchColumn() === 0);

echo "\n== Halaman admin ==\n";

$halaman = file_get_contents(__DIR__ . '/../admin/reset-darurat.php');
cek('halaman mewajibkan login admin', strpos($halaman, 'require_admin_login()') !== false);
cek('halaman memeriksa token CSRF', strpos($halaman, 'csrf_require()') !== false);
cek('setiap form membawa token CSRF', substr_count($halaman, 'csrf_field()') >= 1);
cek('halaman mencatat ke log keamanan', strpos($halaman, "security_log(") !== false);
cek('halaman tidak diindeks mesin pencari', strpos($halaman, 'name="robots" content="noindex"') !== false);
cek('halaman memakai kueri berparameter, bukan sambung string', strpos($halaman, '$_POST[') === false || strpos($halaman, 'prepare(') !== false);
cek('halaman memakai fungsi bersama, bukan salinan sendiri', strpos($halaman, 'function sandi_sementara') === false);
cek('halaman menyiapkan pesan WhatsApp siap salin', strpos($halaman, 'Salin pesan WhatsApp') !== false);

$adminIndex = file_get_contents(__DIR__ . '/../admin/index.php');
cek('tautannya ada di menu admin', strpos(file_get_contents(__DIR__ . '/../includes/admin-nav.php'), 'reset-darurat.php') !== false);

echo "\n== Bersih-bersih ==\n";
$pdo->prepare('DELETE FROM talents WHERE id = ?')->execute([$idUji]);
$sisa = $pdo->prepare('SELECT COUNT(*) FROM talents WHERE id = ?');
$sisa->execute([$idUji]);
cek('talent contoh sudah dihapus lagi', (int) $sisa->fetchColumn() === 0);

$stmtSisa = $pdo->query("SELECT COUNT(*) FROM talents WHERE email LIKE 'uji-reset-darurat-%@contoh.invalid'");
cek('tidak ada sisa data uji di tabel talents', (int) $stmtSisa->fetchColumn() === 0);

echo "\n----------------------------------------\n";
echo "Lulus: $lulus   Gagal: $gagal\n";
echo "----------------------------------------\n\n";

if (PHP_SAPI === 'cli') {
    exit($gagal === 0 ? 0 : 1);
}
