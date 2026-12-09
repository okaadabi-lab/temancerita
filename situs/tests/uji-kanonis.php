<?php
/**
 * Uji kebersihan alamat dan penanda SEO.
 *
 * Latar: Google Search Console melaporkan Halaman alternatif dengan tag kanonis
 * yang tepat. Penyebabnya /index.php dapat dibuka sendiri dan ditaut dari seluruh
 * navigasi, padahal kanonisnya menunjuk /. Uji ini mengunci perbaikannya: satu
 * halaman hanya punya satu alamat, dan halaman tipis tidak masuk indeks.
 *
 * Jalankan dari CLI:  php tests/uji-kanonis.php
 */
if (PHP_SAPI !== 'cli' && !defined('TC_UJI_HTTP')) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../includes/config.php';

$lulus = 0;
$gagal = 0;

function cek(string $nama, bool $benar, string $info = ''): void
{
    global $lulus, $gagal;
    if ($benar) { $lulus++; echo '  ok   ' . $nama . "\n"; }
    else { $gagal++; echo '  GAGAL ' . $nama . ' ' . $info . "\n"; }
}

/**
 * Ambil satu alamat. Hasilnya disimpan supaya alamat yang sama tidak diambil
 * dua kali, dan tiap pengambilan nyata diberi jeda pendek. Hosting bersama ini
 * punya jatah pekerja PHP yang terbatas, dan permintaan ke diri sendiri memakai
 * pekerja kedua sementara pekerja pertama menunggu. Tanpa jeda, uji ini sendiri
 * yang membuat server membalas 500, bukan karena situsnya bermasalah.
 */
function ambil(string $jalur, bool $ikut = false): array
{
    static $simpan = [];
    $kunci = $jalur . ($ikut ? '|ikut' : '');
    if (isset($simpan[$kunci])) { return $simpan[$kunci]; }
    usleep(250000);
    $ch = curl_init(rtrim(APP_URL, '/') . $jalur);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => $ikut,
        CURLOPT_HEADER => true,
        CURLOPT_TIMEOUT => 20,
    ]);
    $mentah = (string) curl_exec($ch);
    $kode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $ukuran = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);
    $kepala = substr($mentah, 0, $ukuran);
    $badan = substr($mentah, $ukuran);
    $lokasi = preg_match('/^Location:\s*(.+)$/mi', $kepala, $m) === 1 ? trim($m[1]) : '';
    $simpan[$kunci] = ['kode' => $kode, 'lokasi' => $lokasi, 'badan' => $badan];
    return $simpan[$kunci];
}

function kanonis(string $badan): string
{
    if (preg_match('~<link[^>]+rel=["\']canonical["\'][^>]*>~i', $badan, $m) !== 1) { return ''; }
    return preg_match('~href=["\']([^"\']+)["\']~i', $m[0], $h) === 1 ? $h[1] : '';
}

function robots(string $badan): string
{
    if (preg_match('~<meta[^>]+name=["\']robots["\'][^>]*>~i', $badan, $m) !== 1) { return ''; }
    return preg_match('~content=["\']([^"\']+)["\']~i', $m[0], $h) === 1 ? $h[1] : '';
}

$situs = rtrim(APP_URL, '/');

echo "\n== Satu halaman, satu alamat ==\n";
$r = ambil('/index.php');
cek('/index.php dialihkan permanen (301)', $r['kode'] === 301, 'kode ' . $r['kode']);
cek('/index.php menunjuk ke akar', rtrim($r['lokasi'], '/') === $situs || $r['lokasi'] === $situs . '/', $r['lokasi']);

$r = ambil('/index.php?utm_source=ig');
cek('/index.php dengan query juga 301', $r['kode'] === 301, 'kode ' . $r['kode']);
cek('query string ikut terbawa', strpos($r['lokasi'], 'utm_source=ig') !== false, $r['lokasi']);

$r = ambil('/');
cek('akar tetap 200, tidak ada perulangan', $r['kode'] === 200, 'kode ' . $r['kode']);
cek('akar mengaku kanonis akar', kanonis($r['badan']) === $situs . '/', kanonis($r['badan']));

echo "\n== Admin tidak ikut terkena aturan ==\n";
$r = ambil('/admin/index.php');
cek('admin tidak dialihkan ke akar', $r['kode'] !== 301 || strpos($r['lokasi'], 'admin') !== false, $r['kode'] . ' ' . $r['lokasi']);
$r = ambil('/admin/index.php', true);
cek('admin tetap meminta login', strpos($r['badan'], 'Admin') !== false || strpos($r['badan'], 'login') !== false);

echo "\n== Halaman yang harus masuk indeks ==\n";
$cari = ['/', '/rental-offline.php', '/register-customer.php', '/apa-itu-sleep-call.php', '/tarif-sleep-call.php', '/teman-curhat-online.php', '/pacar-virtual.php', '/rental-pacar-kondangan.php', '/teman-ngobrol-online.php', '/teman-ngobrol-malam.php', '/susah-tidur-overthinking.php', '/apakah-jasa-teman-ngobrol-aman.php'];
foreach ($cari as $j) {
    $r = ambil($j, true);
    $harap = $situs . ($j === '/' ? '/' : $j);
    cek('200 dan kanonis diri sendiri: ' . $j, $r['kode'] === 200 && kanonis($r['badan']) === $harap, $r['kode'] . ' ' . kanonis($r['badan']));
    cek('boleh diindeks: ' . $j, strpos(robots($r['badan']), 'noindex') === false, robots($r['badan']));
    cek('tidak ada tautan ke index.php: ' . $j, preg_match('~href=["\']index\.php~i', $r['badan']) !== 1);
}

echo "\n== Halaman tipis yang tidak boleh masuk indeks ==\n";
foreach (['/login-talent.php', '/login-customer.php', '/forgot-password.php', '/daftar-talent-tutup.php'] as $j) {
    $r = ambil($j, true);
    cek('noindex: ' . $j, strpos(robots($r['badan']), 'noindex') === 0, robots($r['badan']));
    cek('tetap follow supaya tautannya tetap ditelusuri: ' . $j, strpos(robots($r['badan']), 'follow') !== false);
}

echo "\n== Peta situs dan robots ==\n";
$r = ambil('/robots.txt');
cek('robots.txt terbuka', $r['kode'] === 200);
cek('robots.txt menunjuk peta situs', strpos($r['badan'], '/sitemap.xml') !== false);
cek('folder internal ditutup', strpos($r['badan'], 'Disallow: /admin/') !== false && strpos($r['badan'], 'Disallow: /includes/') !== false);

$r = ambil('/sitemap.xml');
cek('sitemap.xml terbuka', $r['kode'] === 200);
preg_match_all('~<loc>([^<]+)</loc>~', $r['badan'], $m);
$peta = $m[1] ?? [];
cek('peta situs tidak kosong', count($peta) > 0, (string) count($peta));
cek('tidak ada index.php di peta situs', !preg_grep('~index\.php~', $peta));
$semuaBenar = true;
$rusak = '';
foreach ($peta as $u) {
    $j = str_replace($situs, '', $u);
    $x = ambil($j === '' ? '/' : $j, true);
    if ($x['kode'] !== 200 || kanonis($x['badan']) !== $u || strpos(robots($x['badan']), 'noindex') !== false) {
        $semuaBenar = false;
        $rusak .= $u . ' (kode ' . $x['kode'] . ', kanonis ' . kanonis($x['badan']) . ') ';
    }
}
cek('semua alamat di peta situs 200, kanonis diri sendiri, dan boleh diindeks', $semuaBenar, $rusak);

echo "\n== HTTPS tetap dipaksa ==\n";
$ch = curl_init('http://' . parse_url(APP_URL, PHP_URL_HOST) . '/');
curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_HEADER => true, CURLOPT_TIMEOUT => 20]);
$mentah = (string) curl_exec($ch);
$kode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);
cek('http dialihkan permanen ke https', $kode === 301, 'kode ' . $kode);
cek('tujuannya https', stripos($mentah, 'Location: https://') !== false);

echo "\nHasil: " . $lulus . ' lulus, ' . $gagal . " gagal\n";
if (PHP_SAPI === 'cli') { exit($gagal > 0 ? 1 : 0); }
