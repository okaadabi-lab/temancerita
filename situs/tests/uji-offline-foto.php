<?php
/**
 * Uji foto besar di halaman Rental Offline (1 Okt 2026).
 *
 * 1. foto_set(): salinan WebP 560, 900, dan 1200 piksel dibuat dari foto
 *    contoh, ukurannya benar, foto kecil tidak diperbesar, dan jalur yang
 *    tidak ada tetap aman.
 * 2. Halaman sungguhan diminta lewat HTTP: setiap kartu memakai srcset
 *    dengan salinan besar, ukurannya dicadangkan, cuma tiga foto pertama
 *    yang dimuat langsung, penampil fotonya ada dan menekan tombol asli,
 *    gayanya dari offline.css (bukan beranda.css), dan versi Inggrisnya
 *    ikut diterjemahkan.
 * 3. Berkas gambarnya benar-benar bisa diambil dan beratnya masuk akal.
 *
 * Foto contoh dibuat sendiri dengan GD lalu dihapus lagi bersama semua
 * salinannya. Tidak ada data talent yang diubah.
 *
 * Jalankan dari CLI: php tests/uji-offline-foto.php
 */
if (PHP_SAPI !== 'cli' && !defined('TC_UJI_HTTP')) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/foto.php';
require_once __DIR__ . '/../includes/offline.php';

$lulus = 0;
$gagal = 0;
$laporan = [];

function cek(string $nama, bool $benar, string $info = ''): void
{
    global $lulus, $gagal, $laporan;
    if ($benar) { $lulus++; $laporan[] = '  ok     ' . $nama; }
    else { $gagal++; $laporan[] = '  GAGAL  ' . $nama . ($info !== '' ? '  [' . $info . ']' : ''); }
}

function bagian(string $judul): void
{
    global $laporan;
    $laporan[] = '';
    $laporan[] = '-- ' . $judul;
}

/** Minta satu alamat situs ini sendiri. */
function minta(string $jalur, string $kuki = ''): array
{
    $ch = curl_init(rtrim(APP_URL, '/') . $jalur);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT => 40,
        CURLOPT_HTTPHEADER => ['Cache-Control: no-cache'],
        CURLOPT_USERAGENT => 'TemanCerita-uji-offline-foto',
    ]);
    if ($kuki !== '') {
        curl_setopt($ch, CURLOPT_COOKIE, $kuki);
    }
    $badan = (string) curl_exec($ch);
    $hasil = [
        'kode' => (int) curl_getinfo($ch, CURLINFO_HTTP_CODE),
        'tipe' => (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE),
        'badan' => $badan,
    ];
    curl_close($ch);
    return $hasil;
}

$akar = dirname(__DIR__);
$dibuat = [];

/* ═════════════════════════════════════════════════════════════════════════
   1. foto_set()
   ═════════════════════════════════════════════════════════════════════════ */
bagian('Salinan foto besar');
$gdAda = function_exists('imagecreatetruecolor') && function_exists('imagewebp') && function_exists('imagejpeg');
cek('GD dengan WebP tersedia di server', $gdAda);

$buatFoto = static function (int $lebar, int $tinggi) use ($akar, &$dibuat): string {
    $nama = 'assets/uploads/uji-offline-foto-' . bin2hex(random_bytes(4)) . '.jpg';
    $g = imagecreatetruecolor($lebar, $tinggi);
    for ($y = 0; $y < $tinggi; $y += 20) {
        imagefilledrectangle($g, 0, $y, $lebar, $y + 19, imagecolorallocate($g, ($y / 3) % 255, 90, 160));
    }
    imagejpeg($g, $akar . '/' . $nama, 85);
    imagedestroy($g);
    $dibuat[] = $nama;
    return $nama;
};

if ($gdAda) {
    $besar = $buatFoto(1600, 2000);
    $set = foto_set($besar);
    preg_match_all('~(/assets/uploads/kecil/[^ ,]+) (\d+)w~', $set['srcset'], $m, PREG_SET_ORDER);
    $lebarSet = array_map(static fn ($x) => (int) $x[2], $m);
    cek('foto besar mendapat tiga salinan: 560, 900, 1200', $lebarSet === [560, 900, 1200], $set['srcset']);
    $ukuranBenar = true;
    foreach ($m as $x) {
        $info = @getimagesize($akar . $x[1]);
        $ukuranBenar = $ukuranBenar && $info && (int) $info[0] === (int) $x[2] && (int) $info[1] === (int) round(2000 * (int) $x[2] / 1600)
            && ($info['mime'] ?? '') === 'image/webp';
    }
    cek('setiap salinan WebP selebar yang dijanjikan, perbandingan tetap 4:5', $m !== [] && $ukuranBenar);
    cek('src cadangan memakai salinan 900 piksel', substr($set['src'], -9) === '-900.webp' && $set['src'][0] === '/', $set['src']);
    cek('penampil foto memakai salinan 1200 piksel', substr($set['besar'], -10) === '-1200.webp', $set['besar']);
    cek('ukuran asli foto terbaca', $set['lebar'] === 1600 && $set['tinggi'] === 2000);
    $set2 = foto_set($besar);
    cek('panggilan kedua memakai salinan yang sudah ada', $set2 === $set);

    $kecil = $buatFoto(700, 875);
    $setK = foto_set($kecil);
    preg_match_all('~ (\d+)w~', $setK['srcset'], $mk);
    cek('foto kecil tidak diperbesar: salinan berhenti di lebar aslinya', array_map('intval', $mk[1]) === [560, 700], $setK['srcset']);
    $infoK = @getimagesize($akar . $setK['besar']);
    cek('salinan terbesar foto kecil selebar aslinya', $infoK && (int) $infoK[0] === 700, $setK['besar']);

    $mini = $buatFoto(400, 500);
    $setM = foto_set($mini);
    cek('foto di bawah 560 piksel cukup satu salinan', preg_match_all('~ \d+w~', $setM['srcset']) === 1 && strpos($setM['srcset'], ' 400w') !== false, $setM['srcset']);
}
$tidakAda = foto_set('assets/uploads/tidak-ada-' . bin2hex(random_bytes(3)) . '.jpg');
cek('jalur yang tidak ada tetap aman, tanpa srcset', $tidakAda['srcset'] === '' && strpos($tidakAda['src'], '/assets/uploads/tidak-ada-') === 0);
cek('jalur kosong menghasilkan isian kosong', foto_set('') === ['src' => '', 'srcset' => '', 'besar' => '', 'lebar' => 0, 'tinggi' => 0]);

/* Bersihkan foto contoh dan semua salinannya. */
$sisaBerkas = 0;
foreach ($dibuat as $nama) {
    $dasar = pathinfo($nama, PATHINFO_FILENAME);
    foreach (glob($akar . '/' . FOTO_KECIL_DIR . '/' . $dasar . '-*.webp') ?: [] as $salinan) {
        @unlink($salinan);
    }
    @unlink($akar . '/' . $nama);
    $sisaBerkas += is_file($akar . '/' . $nama) ? 1 : 0;
    $sisaBerkas += count(glob($akar . '/' . FOTO_KECIL_DIR . '/' . $dasar . '-*.webp') ?: []);
}
cek('foto contoh dan salinannya dihapus', $sisaBerkas === 0, $sisaBerkas . ' berkas tersisa');

/* ═════════════════════════════════════════════════════════════════════════
   2. Halaman Rental Offline
   ═════════════════════════════════════════════════════════════════════════ */
bagian('Halaman Rental Offline');
$pdo = temancerita_db();
$jumlahTampil = offline_jumlah_aktif($pdo);
$r = minta('/rental-offline.php', 'tc_bahasa=id');
$h = $r['badan'];
cek('halaman terbuka', $r['kode'] === 200, 'kode ' . $r['kode']);
cek('tanpa galat PHP', !preg_match('~(Warning|Notice|Fatal error|Deprecated)</b>:|Uncaught ~', $h));
cek('gaya dari offline.css', (bool) preg_match('~assets/css/offline\.css\?v=\d+~', $h));
cek('tidak memuat beranda.css dan huruf Playfair', strpos($h, 'beranda.css') === false && strpos($h, 'Playfair') === false);
cek('tidak ada lagi blok gaya sebaris kartu lama', strpos($h, '.ro-grid .talent-info') === false && strpos($h, 'class="talent-grid ro-grid"') === false);

preg_match_all('~<article class="talent-card of-kartu[^"]*" id="offline-(\d+)">(.*?)</article>~s', $h, $kartu, PREG_SET_ORDER);
cek('jumlah kartu sama dengan talent yang tampil', count($kartu) === $jumlahTampil, count($kartu) . ' kartu, ' . $jumlahTampil . ' talent');

if ($kartu) {
    $semuaSrcset = true;
    $semuaUkuran = true;
    $infoUkuran = [];
    $fotoKecilAsli = [];
    $tombolPesanRusak = [];
    $semuaTombol = true;
    $semuaLencana = true;
    $semuaInfo = true;
    $eager = 0;
    $besarPertama = '';
    $srcPertama = '';
    foreach ($kartu as $i => $k) {
        $isi = $k[2];
        if (!preg_match('~<img src="(/assets/uploads/kecil/[^"]+)" srcset="([^"]+)" sizes="[^"]+" alt="[^"]*" width="900" height="1125" loading="(eager|lazy)"~', $isi, $img)) {
            $semuaSrcset = false;
            continue;
        }
        /* Salinan terbesar harus 1200 piksel, atau selebar foto aslinya kalau
           aslinya memang lebih kecil. Foto tidak pernah diperbesar. */
        preg_match_all('~ (\d+)w~', $img[2], $lebarKartu);
        $maks = $lebarKartu[1] ? max(array_map('intval', $lebarKartu[1])) : 0;
        $s = $pdo->prepare('SELECT photo_path FROM talents WHERE id = ?');
        $s->execute([(int) $k[1]]);
        $fileAsli = $akar . '/' . ltrim((string) $s->fetchColumn(), '/');
        $uk = @getimagesize($fileAsli);
        $lebarAsli = $uk ? (int) $uk[0] : 0;
        if ($uk && function_exists('exif_read_data') && in_array((int) ((@exif_read_data($fileAsli))['Orientation'] ?? 1), [5, 6, 7, 8], true)) {
            $lebarAsli = (int) $uk[1];
        }
        if ($maks !== min(1200, $lebarAsli)) { $semuaUkuran = false; $infoUkuran[] = $k[1] . ': ' . $maks . ' lawan asli ' . $lebarAsli; }
        if ($lebarAsli > 0 && $lebarAsli < 800) { $fotoKecilAsli[] = $k[1] . ' (' . $lebarAsli . ' px)'; }
        if ($img[3] === 'eager') { $eager++; }
        if (!preg_match('~<button type="button" class="of-foto" data-besar="(/[^"]+)" data-nama="[^"]+" data-ket="[^"]+" aria-label="Lihat foto [^"]+">~', $isi, $tb)) {
            $semuaTombol = false;
        } elseif ($i === 0) {
            $besarPertama = $tb[1];
            $srcPertama = $img[1];
        }
        if (strpos($isi, 'lencana-verif') === false) { $semuaLencana = false; }
        if (strpos($isi, '<strong>Rp') === false || strpos($isi, 'Ajak Ketemuan') === false || strpos($isi, 'class="of-nama"') === false) { $semuaInfo = false; }
        if (!preg_match('~<button type="button" class="btn-chat" data-pesan-offline="' . (int) $k[1] . '" data-nama-talent="[^"]+" data-harga="[1-9]\d*">~', $isi)) { $tombolPesanRusak[] = $k[1]; }
    }
    /* Tombol Ajak Ketemuan sempat tidak pernah berfungsi: nama talent ditulis
       lewat json_encode di dalam onclick berpetik dua, jadi atributnya
       terpotong di petik pertama dan pendengarnya tidak pernah terpasang. */
    cek('tombol Ajak Ketemuan membawa nomor, nama, dan tarif talentnya sendiri', $tombolPesanRusak === [], implode(', ', $tombolPesanRusak));
    cek('tidak ada lagi onclick pemesanan yang bisa terpotong', strpos($h, 'onclick="openOfflineModal(') === false);
    cek('satu pendengar membuka jendela pesanan dari tombol mana pun', strpos($h, "closest('[data-pesan-offline]')") !== false
        && strpos($h, "getAttribute('data-nama-talent')") !== false && (bool) preg_match('~window\.TC_OFFLINE_LOGIN = (true|false);~', $h));
    cek('setiap foto memakai srcset salinan WebP dengan ukuran dicadangkan', $semuaSrcset);
    cek('salinan terbesar 1200 piksel, atau selebar foto asli kalau lebih kecil', $semuaUkuran, implode('; ', $infoUkuran));
    /* Bukan kegagalan kode: foto yang diunggah talentnya memang kecil. Dicetak
       supaya kelihatan siapa yang perlu diminta mengunggah ulang. */
    $laporan[] = '  info   foto asli di bawah 800 piksel: ' . ($fotoKecilAsli ? implode(', ', $fotoKecilAsli) : 'tidak ada');
    cek('cuma tiga foto pertama yang dimuat langsung', $eager === min(3, count($kartu)), $eager . ' eager');
    cek('foto pertama diberi prioritas tinggi', strpos($kartu[0][2], 'fetchpriority="high"') !== false && substr_count($h, 'fetchpriority="high"') === 1);
    cek('setiap foto bisa diklik untuk dilihat utuh', $semuaTombol);
    cek('setiap kartu tetap berlencana KTP', $semuaLencana);
    cek('setiap kartu punya nama, tarif, dan tombol Ajak Ketemuan', $semuaInfo);

    bagian('Berkas gambar');
    if ($besarPertama !== '') {
        $g = minta($besarPertama);
        cek('foto besar untuk penampil bisa diambil', $g['kode'] === 200 && stripos($g['tipe'], 'image/webp') !== false, $g['kode'] . ' ' . $g['tipe']);
        cek('foto besar di bawah 400 KB', strlen($g['badan']) > 1000 && strlen($g['badan']) < 400000, strlen($g['badan']) . ' byte');
        $s = minta($srcPertama);
        cek('foto kartu di bawah 250 KB', $s['kode'] === 200 && strlen($s['badan']) < 250000, strlen($s['badan']) . ' byte');
        $infoG = @getimagesizefromstring($g['badan']);
        cek('foto besar setidaknya 700 piksel', $infoG && (int) $infoG[0] >= 700, $infoG ? $infoG[0] . 'x' . $infoG[1] : 'tidak terbaca');
    }
}

bagian('Penampil foto');
cek('penampil foto ada satu', substr_count($h, 'id="ofLihat"') === 1);
$posLihat = strpos($h, 'id="ofLihat"');
$blok = $posLihat !== false ? substr($h, $posLihat, 9000) : '';
cek('penampil punya tombol tutup, geser, dan Ajak Ketemuan', strpos($blok, 'id="ofLihatTutup"') !== false && strpos($blok, 'id="ofLihatKiri"') !== false
    && strpos($blok, 'id="ofLihatKanan"') !== false && strpos($blok, 'id="ofLihatAjak"') !== false);
cek('penampil bisa ditutup dengan Escape dan digeser dengan panah', strpos($blok, "e.key === 'Escape'") !== false && strpos($blok, "'ArrowLeft'") !== false && strpos($blok, "'ArrowRight'") !== false);
cek('penampil bisa digeser dengan jari', strpos($blok, 'touchstart') !== false && strpos($blok, 'touchend') !== false);
cek('Ajak Ketemuan di penampil menekan tombol asli di kartu', strpos($blok, "querySelector('.talent-bottom .btn-chat')") !== false && strpos($blok, 'openOfflineModal(') === false);
cek('fokus keyboard tidak lari dari penampil', strpos($blok, "e.key === 'Tab'") !== false);
cek('isi dari data ditulis sebagai teks, bukan HTML', strpos($blok, 'innerHTML') === false);
cek('jendela pesanan offline tetap ada', substr_count($h, 'id="offlineModal"') === 1 && strpos($h, 'function openOfflineModal') !== false);
cek('jendela pesanan bisa ditutup dengan Escape', strpos($h, "classList.contains('open')) { closeOfflineModal(); }") !== false);
cek('datang dari profil talent: kartunya disorot', strpos($h, "/^#offline-(\\d+)$/") !== false && strpos($h, "classList.add('of-sorot'") !== false);

bagian('Gaya');
$css = minta('/assets/css/offline.css?v=' . time());
cek('offline.css bisa dimuat', $css['kode'] === 200 && strlen($css['badan']) > 3000);
$c = $css['badan'];
cek('bingkai foto 4:5', (bool) preg_match('~\.of-bingkai\s*\{[^}]*aspect-ratio:\s*4\s*/\s*5~s', $c));
cek('tiga kolom di layar lebar', (bool) preg_match('~\.of-grid\s*\{[^}]*repeat\(3,~s', $c));
cek('satu kolom di HP', (bool) preg_match('~@media \(max-width: 560px\)\s*\{[^@]*\.of-grid \{ grid-template-columns: 1fr;~s', $c));
cek('wajah tidak terpotong: titik potong digeser ke atas', (bool) preg_match('~\.of-foto img\s*\{[^}]*object-position:\s*50% 28%~s', $c));
cek('gaya kepala halaman ikut pindah ke offline.css', strpos($c, '.ro-hero') !== false && strpos($c, '.ro-rules') !== false);

bagian('Versi Inggris');
$en = minta('/rental-offline.php', 'tc_bahasa=en');
$e = $en['badan'];
cek('halaman Inggris terbuka', $en['kode'] === 200 && (bool) preg_match('~<html[^>]*lang="en"~', $e));
if ($kartu) {
    cek('tombol kartu dan penampil berbahasa Inggris', substr_count($e, 'Ask to Meet') >= count($kartu) + 1 && strpos($e, '>Ajak Ketemuan<') === false);
    cek('label foto berbahasa Inggris', strpos($e, 'aria-label="View photo of ') !== false && strpos($e, 'aria-label="Lihat foto ') === false);
    cek('keterangan penampil berbahasa Inggris', strpos($e, 'years old"') !== false && !preg_match('~data-ket="[^"]* tahun"~', $e));
}
cek('tombol geser penampil berbahasa Inggris', strpos($e, 'aria-label="Previous photo"') !== false && strpos($e, 'aria-label="Next photo"') !== false);

if (PHP_SAPI !== 'cli' && !headers_sent()) {
    header('Content-Type: text/plain; charset=utf-8');
}
echo "\n== Foto besar Rental Offline ==" . implode("\n", $laporan) . "\n";
echo "\nHasil: " . $lulus . ' lulus, ' . $gagal . " gagal\n";
if (PHP_SAPI === 'cli') { exit($gagal > 0 ? 1 : 0); }
