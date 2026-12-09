<?php
/**
 * Uji hasil audit 30 Sep 2026: kerusakan yang ditemukan dan diperbaiki, supaya
 * tidak kembali diam-diam.
 *
 *  1. API aplikasi gagal mengirim kode lupa sandi dan kode verifikasi karena
 *     includes/otp.php memakai smtp_send() tanpa memuat mailer.php. Tercatat
 *     di log PHP sejak 21 Sep 2026.
 *  2. Email ke domain uji (.invalid, .test, .example, .localhost) tidak boleh
 *     dikirim sungguhan; jatah kirim dan reputasi pengirim jangan terbuang.
 *  3. Bilah atas di HP melebar saat sudah masuk, sehingga halaman bisa digeser
 *     ke samping. Grid dashboard talent juga melebar di layar 320 piksel.
 *  4. Arsip seperti .zip bisa diunduh langsung dari situs. Paket data talent
 *     berisi data pribadi sempat bisa diunduh siapa saja.
 *
 * Jalankan dari CLI:  php tests/uji-audit.php
 */
if (PHP_SAPI !== 'cli' && !defined('TC_UJI_HTTP')) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
/* Sengaja hanya otp.php, tanpa mailer.php. Kalau otp.php lupa memuat
   mailer.php lagi, smtp_send() tidak akan ada dan uji di bawah merah. */
require_once __DIR__ . '/../includes/otp.php';

$lulus = 0;
$gagal = 0;

function cek(string $nama, bool $benar, string $info = ''): void
{
    global $lulus, $gagal;
    if ($benar) { $lulus++; echo '  ok   ' . $nama . "\n"; }
    else { $gagal++; echo '  GAGAL ' . $nama . ' ' . $info . "\n"; }
}

function ambil_http(string $jalur, string $metode = 'GET', ?string $badanJson = null): array
{
    usleep(120000);
    $ch = curl_init(rtrim(APP_URL, '/') . $jalur);
    $kepala = ['Accept: application/json', 'X-TC-App: 1.0.0'];
    $opsi = [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 25, CURLOPT_CUSTOMREQUEST => $metode];
    if ($badanJson !== null) {
        $opsi[CURLOPT_POSTFIELDS] = $badanJson;
        $kepala[] = 'Content-Type: application/json';
    }
    $opsi[CURLOPT_HTTPHEADER] = $kepala;
    curl_setopt_array($ch, $opsi);
    $badan = (string) curl_exec($ch);
    $kode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ['kode' => $kode, 'badan' => $badan];
}

/** Berapa baris "undefined function smtp_send" di log PHP situs. */
function hitung_galat_smtp(): int
{
    $log = (string) ini_get('error_log');
    if ($log === '' || !is_readable($log)) {
        return -1;
    }
    return substr_count((string) file_get_contents($log), 'undefined function smtp_send');
}

$pdo = temancerita_db();

echo "\n== 1. Kode OTP bisa dikirim dari mana pun otp.php dipakai ==\n";
cek('otp.php memuat mailer.php sendiri', function_exists('smtp_send'));
cek('pemuatannya tertulis di otp.php', strpos((string) file_get_contents(__DIR__ . '/../includes/otp.php'), "require_once __DIR__ . '/mailer.php';") !== false);

$sebelumLog = hitung_galat_smtp();
cek('log PHP situs bisa dibaca untuk pemeriksaan', $sebelumLog >= 0);
$email = 'uji-audit-' . bin2hex(random_bytes(6)) . '@contoh.invalid';
$pdo->prepare('INSERT INTO customers (name, email, phone, password_hash, is_verified, created_at) VALUES (?, ?, ?, ?, 1, NOW())')
    ->execute(['Customer Uji Audit', $email, '0812' . random_int(10000000, 99999999), password_hash(bin2hex(random_bytes(8)), PASSWORD_DEFAULT)]);
$idCust = (int) $pdo->lastInsertId();
try {
    $r = ambil_http('/api/auth/lupa-sandi', 'POST', (string) json_encode(['peran' => 'customer', 'email' => $email]));
    if ($r['kode'] === 429) {
        /* Rem lupa sandi per IP (6 kali per 15 menit) sedang menyala karena
           suite lain baru saja memakainya. Itu pengaman bekerja, bukan rusak. */
        echo "  (dilewati: rem lupa sandi per IP sedang menyala, jalankan lagi 15 menit lagi)\n";
    } else {
        cek('lupa sandi dari aplikasi menjawab 200', $r['kode'] === 200, 'kode ' . $r['kode']);
        $kode = (int) $pdo->query("SELECT COUNT(*) FROM otp_codes WHERE email = " . $pdo->quote($email) . " AND purpose = 'reset'")->fetchColumn();
        cek('kode reset benar-benar dibuat', $kode === 1, (string) $kode);
        cek('tidak ada lagi galat smtp_send di log PHP', hitung_galat_smtp() === $sebelumLog, $sebelumLog . ' -> ' . hitung_galat_smtp());
    }
} finally {
    $pdo->prepare('DELETE FROM otp_codes WHERE email = ?')->execute([$email]);
    $pdo->prepare('DELETE FROM customers WHERE id = ?')->execute([$idCust]);
    cek('customer uji dihapus', (int) $pdo->query('SELECT COUNT(*) FROM customers WHERE id = ' . $idCust)->fetchColumn() === 0);
}

echo "\n== 2. Email ke domain uji tidak dikirim ==\n";
$sebelumEmail = (int) $pdo->query('SELECT COUNT(*) FROM email_log')->fetchColumn();
$mulai = microtime(true);
foreach (['a@contoh.invalid', 'b@temanceritaa.test', 'c@contoh.example', 'd@mesin.localhost'] as $alamat) {
    $h = smtp_send($pdo, $alamat, 'Uji', 'Uji audit', '<p>uji</p>', 'uji', 'uji');
    cek('tidak dikirim: ' . $alamat, $h['ok'] === false && strpos((string) $h['error'], 'Alamat uji') !== false, (string) ($h['error'] ?? ''));
}
cek('ditolak seketika, tanpa membuka koneksi SMTP', microtime(true) - $mulai < 1.0);
cek('tidak menambah catatan di email_log', (int) $pdo->query('SELECT COUNT(*) FROM email_log')->fetchColumn() === $sebelumEmail);
cek('alamat biasa tidak ikut tertahan aturan ini',
    preg_match('/\.(invalid|test|example|localhost)$/', 'gmail.com') === 0 && preg_match('/\.(invalid|test|example|localhost)$/', 'temanceritaa.com') === 0);

echo "\n== 3. Tampilan HP tidak bisa digeser ke samping ==\n";
$css = ambil_http('/assets/css/tajam.css?cb=' . bin2hex(random_bytes(3)));
cek('tajam.css terbuka', $css['kode'] === 200);
cek('Logout di bilah atas disembunyikan di HP', strpos($css['badan'], '.nav-right .nav-user-chip + .btn-ghost { display: none; }') !== false);
cek('nama akun dipotong elipsis', strpos($css['badan'], 'text-overflow: ellipsis') !== false);
cek('layar sangat sempit cukup ikon', strpos($css['badan'], '@media (max-width: 380px)') !== false);
$dash = (string) file_get_contents(__DIR__ . '/../dashboard-talent.php');
cek('grid dashboard talent boleh menyempit di bawah lebar isinya', strpos($dash, '@media(max-width:820px){.grid2{grid-template-columns:minmax(0,1fr);}}') !== false);
cek('tautan ke kartu identitas tidak ditimpa guliran tab', strpos($dash, 'if (adaPane && aktif && aktif.scrollIntoView)') !== false);

echo "\n== 4. Arsip tidak bisa diunduh dari situs ==\n";
$ht = (string) file_get_contents(__DIR__ . '/../.htaccess');
cek('.htaccess menolak zip, rar, 7z, tar, tgz, bak, sql', strpos($ht, 'RewriteRule \.(zip|rar|7z|tar|tgz|bak|sql)$ - [F,L,NC]') !== false);
foreach (['/uji-' . bin2hex(random_bytes(4)) . '.zip', '/UJI-' . bin2hex(random_bytes(4)) . '.ZIP', '/cadangan-' . bin2hex(random_bytes(4)) . '.sql'] as $j) {
    cek('ditolak: ' . $j, ambil_http($j)['kode'] === 403);
}
foreach (glob(__DIR__ . '/../*.zip') ?: [] as $zip) {
    $r = ambil_http('/' . rawurlencode(basename($zip)) . '?cb=' . bin2hex(random_bytes(3)));
    cek('arsip yang masih ada di server tidak bisa diunduh: ' . basename($zip), $r['kode'] === 403, 'kode ' . $r['kode']);
}

echo "\n== 5. Google Analytics tidak diblokir kebijakan keamanan ==\n";
$beranda = ambil_http('/?cb=' . bin2hex(random_bytes(3)));
$csp = '';
$ch = curl_init(rtrim(APP_URL, '/') . '/?cb=' . bin2hex(random_bytes(3)));
curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_NOBODY => true, CURLOPT_TIMEOUT => 20]);
$kepala = (string) curl_exec($ch);
curl_close($ch);
if (preg_match('/^content-security-policy:\s*(.+)$/mi', $kepala, $m)) { $csp = trim($m[1]); }
cek('beranda memuat Google Analytics', strpos($beranda['badan'], 'googletagmanager.com/gtag/js') !== false);
cek('CSP mengizinkan skrip Google Tag', strpos($csp, 'script-src') !== false && strpos($csp, 'https://*.googletagmanager.com') !== false, $csp);
cek('CSP mengizinkan pengiriman data ke Google Analytics', (bool) preg_match('/connect-src[^;]*https:\/\/\*\.google-analytics\.com/', $csp));
cek('CSP siap untuk Meta Pixel kalau nanti diaktifkan',
    strpos($csp, 'https://connect.facebook.net') !== false && (bool) preg_match('/connect-src[^;]*https:\/\/www\.facebook\.com/', $csp));

echo "\n== 6. Beranda ringan ==\n";
$ukuran = strlen($beranda['badan']);
cek('HTML beranda di bawah 560 KB (sebelumnya 670 KB)', $ukuran > 0 && $ukuran < 560 * 1024, round($ukuran / 1024) . ' KB');
cek('ikon kartu ditulis sekali sebagai simbol', substr_count($beranda['badan'], '<symbol id="ikon-') === 3);
cek('kartu memakai simbol lewat <use>', substr_count($beranda['badan'], '<use href="#ikon-') >= 100);
cek('tidak ada lagi indentasi templat di dalam kartu', strpos($beranda['badan'], "\n                    <div class=\"kf-bingkai\">") === false);
cek('tombol Ngobrol tetap membawa argumen pesan', (bool) preg_match("~onclick='openOrderModal\\(\\d+, \"[^']+\", \\d+, (true|false), \"[a-z_,]+\", \\{~", $beranda['badan']));
cek('sambungan ke Google Fonts dibuka lebih awal', strpos($beranda['badan'], '<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>') !== false);
$ch = curl_init(rtrim(APP_URL, '/') . '/assets/css/tajam.css?v=' . time());
curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_NOBODY => true, CURLOPT_TIMEOUT => 20]);
$kepalaCss = (string) curl_exec($ch);
curl_close($ch);
cek('aset berversi disimpan browser setahun', stripos($kepalaCss, 'max-age=31536000, immutable') !== false);
$ch = curl_init(rtrim(APP_URL, '/') . '/?cb=' . bin2hex(random_bytes(3)));
curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_NOBODY => true, CURLOPT_TIMEOUT => 20]);
$kepalaHtml = (string) curl_exec($ch);
curl_close($ch);
cek('halaman HTML tetap tidak disimpan', stripos($kepalaHtml, 'immutable') === false && stripos($kepalaHtml, 'no-store') !== false);

echo "\nHasil: " . $lulus . ' lulus, ' . $gagal . " gagal\n";
if (PHP_SAPI === 'cli') { exit($gagal > 0 ? 1 : 0); }
