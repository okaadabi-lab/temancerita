<?php
/**
 * Uji rating & ulasan di jendela foto talent (beranda).
 *
 * Yang dijaga:
 * - nama customer selalu disamarkan, tidak pernah keluar utuh
 * - endpoint tidak membocorkan id customer, nomor HP, email, atau id order
 * - talent yang tidak tampil di situs tidak bisa diintip ulasannya
 * - angka di jendela (data-rating, data-ulasan) sama dengan angka di daftar ulasan
 * - halaman ulasan tidak tumpang tindih dan tidak ada yang terlewat
 * - komentar tidak pernah ditulis sebagai HTML
 */
if (PHP_SAPI !== 'cli' && !defined('TC_UJI_HTTP')) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/orders.php';
require_once __DIR__ . '/../includes/ulasan.php';

$lulus = 0; $gagal = 0;
function cek(string $nama, bool $benar, string $info = ''): void
{
    global $lulus, $gagal;
    if ($benar) { $lulus++; echo '  ok   ' . $nama . PHP_EOL; } else { $gagal++; echo '  GAGAL ' . $nama . ' ' . $info . PHP_EOL; }
}
function ambil(string $jalur): array
{
    usleep(100000);
    $ch = curl_init(rtrim(APP_URL, '/') . $jalur);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_HEADER => true, CURLOPT_FOLLOWLOCATION => false]);
    $mentah = (string) curl_exec($ch);
    $kode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $uk = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);
    return [$kode, substr($mentah, 0, $uk), substr($mentah, $uk)];
}

$pdo = temancerita_db();

echo 'Penyamaran nama' . PHP_EOL;
$kasus = [
    'Rizky Pratama' => 'R***y', 'rizky' => 'R***y', 'Al' => 'A*', 'A' => 'A*', '' => 'Customer',
    '   ' => 'Customer', 'Nabila' => 'N***a', 'Ani' => 'A*i', 'Dewi Lestari Putri' => 'D**i',
];
foreach ($kasus as $masuk => $harap) {
    $hasil = ulasan_samarkan_nama($masuk);
    cek('"' . $masuk . '" jadi "' . $harap . '"', $hasil === $harap, '(dapat "' . $hasil . '")');
}
cek('nama null tidak error', ulasan_samarkan_nama(null) === 'Customer');
cek('nama panjang tidak bocor sebagian besar hurufnya', mb_strlen(str_replace('*', '', ulasan_samarkan_nama('Maharani Kusumawardhani'))) <= 2);

echo 'Tanggal' . PHP_EOL;
cek('tanggal ditulis 12 Sep 2026', ulasan_tanggal('2026-09-12 20:15:00') === '12 Sep 2026');
cek('tanggal kosong tidak error', ulasan_tanggal(null) === '' && ulasan_tanggal('bukan tanggal') === '');

echo 'JSON aman' . PHP_EOL;
$kotor = '<script>alert("x")</script> & ' . "'kutip'";
$j = ulasan_json(['komentar' => $kotor]);
cek('tag < > tidak pernah muncul mentah di JSON', strpos($j, '<') === false && strpos($j, '>') === false);
cek('& dan kutip tunggal ikut di-escape', strpos($j, '&') === false && strpos($j, "'") === false);
cek('isinya tetap utuh setelah dibaca ulang', json_decode($j, true)['komentar'] === $kotor);

echo 'Data dari database' . PHP_EOL;
$syarat = 'is_approved = 1 AND is_active = 1 AND arsip_pada IS NULL AND akun_uji = 0';
$publik = array_map('intval', $pdo->query('SELECT id FROM talents WHERE ' . $syarat)->fetchAll(PDO::FETCH_COLUMN));
$totalRating = (int) $pdo->query('SELECT COUNT(*) FROM ratings')->fetchColumn();
echo '  (info) talent tampil: ' . count($publik) . ', rating tersimpan: ' . $totalRating . PHP_EOL;

$tersembunyi = $pdo->query('SELECT id FROM talents WHERE NOT (' . $syarat . ') LIMIT 1')->fetchColumn();
if ($tersembunyi !== false) {
    cek('talent yang tidak tampil di situs tidak bisa diintip ulasannya', ulasan_publik($pdo, (int) $tersembunyi) === null);
}
cek('talent yang tidak ada dijawab null', ulasan_publik($pdo, 999999999) === null);
cek('id nol atau negatif dijawab null', ulasan_publik($pdo, 0) === null && ulasan_publik($pdo, -5) === null);

$statBulk = get_rating_stats_bulk($pdo, $publik);
$selisih = [];
foreach ($publik as $tid) {
    $u = ulasan_publik($pdo, $tid);
    $b = $statBulk[$tid] ?? ['average' => 0.0, 'count' => 0];
    if ($u === null || abs($u['rata'] - $b['average']) > 0.001 || $u['jumlah'] !== $b['count'] || array_sum($u['sebaran']) !== $u['jumlah']) {
        $selisih[] = $tid;
    }
}
cek('rata-rata, jumlah, dan sebaran sama dengan angka di kartu untuk SEMUA ' . count($publik) . ' talent tampil', !$selisih, 'talent: ' . implode(',', array_slice($selisih, 0, 10)));

$terbanyak = $pdo->query(
    'SELECT r.talent_id, COUNT(*) n FROM ratings r JOIN talents t ON t.id = r.talent_id
      WHERE t.is_approved = 1 AND t.is_active = 1 AND t.arsip_pada IS NULL AND t.akun_uji = 0
   GROUP BY r.talent_id ORDER BY n DESC LIMIT 1'
)->fetch();
if ($terbanyak) {
    $tid = (int) $terbanyak['talent_id'];
    $n = (int) $terbanyak['n'];
    $semua = []; $hal = 1; $lagi = true; $halaman = 0;
    while ($lagi && $hal <= 50) {
        $u = ulasan_publik($pdo, $tid, $hal);
        $semua = array_merge($semua, $u['ulasan']);
        cek('halaman ' . $hal . ' isinya paling banyak ' . ULASAN_PER_HALAMAN, count($u['ulasan']) <= ULASAN_PER_HALAMAN);
        $lagi = $u['lagi']; $hal++; $halaman++;
    }
    cek('semua ' . $n . ' ulasan terkumpul, tidak ada yang terlewat atau dobel', count($semua) === $n, 'dapat ' . count($semua));
    $kunci = array_unique(array_merge(...array_map('array_keys', $semua)));
    sort($kunci);
    cek('tiap ulasan hanya berisi nama samaran, bintang, komentar, tanggal', $kunci === ['bintang', 'komentar', 'nama', 'tanggal'], implode(',', $kunci));
} else {
    echo '  (info) belum ada talent tampil yang punya ulasan; uji halaman dilewati' . PHP_EOL;
}

echo 'Endpoint /ulasan.php' . PHP_EOL;
[$kode] = ambil('/ulasan.php');
cek('tanpa id dijawab 400', $kode === 400, '(' . $kode . ')');
[$kode] = ambil('/ulasan.php?id=abc');
cek('id bukan angka dijawab 400', $kode === 400, '(' . $kode . ')');
[$kode] = ambil('/ulasan.php?id=999999999');
cek('talent tidak ada dijawab 404', $kode === 404, '(' . $kode . ')');
if ($tersembunyi !== false) {
    [$kode] = ambil('/ulasan.php?id=' . (int) $tersembunyi);
    cek('talent tersembunyi dijawab 404 lewat HTTP juga', $kode === 404, '(' . $kode . ')');
}
$contoh = $terbanyak ? (int) $terbanyak['talent_id'] : ($publik[0] ?? 0);
if ($contoh) {
    [$kode, $kepala, $isi] = ambil('/ulasan.php?id=' . $contoh);
    $d = json_decode($isi, true);
    cek('talent tampil dijawab 200 JSON', $kode === 200 && is_array($d) && ($d['ok'] ?? false) === true, '(' . $kode . ')');
    cek('Content-Type application/json', (bool) preg_match('~^content-type:\s*application/json~mi', $kepala));
    cek('nosniff terpasang', (bool) preg_match('~^x-content-type-options:\s*nosniff~mi', $kepala));
    cek('tidak ada id customer, HP, email, atau id order di jawaban', !preg_match('/customer_id|phone|email|order_id|"id"/i', $isi));
    cek('tidak ada karakter < mentah di jawaban', strpos($isi, '<') === false);
    [$kode] = ambil('/ulasan.php?id=' . $contoh . '&hal=0');
    cek('halaman 0 tidak bikin error', $kode === 200, '(' . $kode . ')');
    [$kode] = ambil('/ulasan.php?id=' . $contoh . '&hal=99999');
    cek('halaman di luar batas tidak bikin error', $kode === 200, '(' . $kode . ')');
}

echo 'Beranda' . PHP_EOL;
[$kode, , $html] = ambil('/');
cek('beranda 200', $kode === 200, '(' . $kode . ')');
cek('wadah ulasan ada di jendela foto', (bool) preg_match('~id="fotoUlasan"~', $html));
cek('ulasan.js dimuat dengan penanda versi', (bool) preg_match('~/assets/js/ulasan\.js\?v=\d+~', $html));
preg_match_all('~<[^>]+data-foto="[^"]*"[^>]*>~', $html, $tombol);
$tanpa = 0; $salahAngka = 0;
foreach ($tombol[0] as $t) {
    if (!preg_match('~data-id="(\d+)"~', $t, $mi) || !preg_match('~data-rating="([\d.]+)"~', $t, $mr) || !preg_match('~data-ulasan="(\d+)"~', $t, $mu)) {
        $tanpa++; continue;
    }
    $s = $statBulk[(int) $mi[1]] ?? ['average' => 0.0, 'count' => 0];
    if (abs((float) $mr[1] - $s['average']) > 0.001 || (int) $mu[1] !== $s['count']) { $salahAngka++; }
}
cek('ada tombol foto di beranda', count($tombol[0]) > 0, '0 tombol');
cek('semua ' . count($tombol[0]) . ' tombol foto membawa data-id, data-rating, data-ulasan', $tanpa === 0, $tanpa . ' tombol kurang');
cek('angka rating di tombol sama dengan database', $salahAngka === 0, $salahAngka . ' tombol beda');

echo 'Skrip' . PHP_EOL;
$js = (string) @file_get_contents(__DIR__ . '/../assets/js/ulasan.js');
cek('ulasan.js ada', $js !== '');
cek('tidak ada pemberian nilai ke innerHTML / outerHTML / insertAdjacentHTML', !preg_match('/(innerHTML|outerHTML)\s*=|insertAdjacentHTML|document\.write/', $js));
cek('isi dari server ditulis lewat textContent', substr_count($js, 'textContent') >= 2);
cek('jawaban lama untuk talent lain diabaikan', strpos($js, 'milik !== putaran') !== false);
$idx = (string) @file_get_contents(__DIR__ . '/../index.php');
cek('jendela foto memanggil tcUlasan saat dibuka', strpos($idx, 'window.tcUlasan(tombol)') !== false);
$css = (string) @file_get_contents(__DIR__ . '/../assets/css/tajam.css');
cek('gaya ulasan ada di tajam.css', strpos($css, '.u-ringkas') !== false && strpos($css, '.u-bintang-isi') !== false);

echo PHP_EOL . $lulus . ' lulus, ' . $gagal . ' gagal' . PHP_EOL;
if (PHP_SAPI === 'cli') { exit($gagal ? 1 : 0); }
