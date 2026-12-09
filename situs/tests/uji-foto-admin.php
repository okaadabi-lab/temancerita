<?php
/**
 * uji-foto-admin.php
 *
 * Menjaga perbaikan 5 Nov 2026: admin panel yang "loading terus".
 *
 * Yang diukur waktu itu di situs live:
 *
 *   admin/index.php        2228 KB HTML, 480 foto, 0 yang ditunda muat
 *   admin/talent-aktif.php 1620 KB HTML, 189 foto, 0 yang ditunda muat
 *
 * Fotonya dipakai berkas asli: rata-rata 353 KB, jadi sekali buka halaman
 * Talent browser menarik sekitar 165 MB gambar. Waktu servernya sendiri cuma
 * 0,4 detik, jadi yang lambat bukan PHP-nya, tapi unduhan gambarnya.
 *
 * Dua hal yang diperbaiki, dan keduanya dijaga di sini:
 *
 *   1. Dipakai salinan kecil (WebP 160 px) lewat foto_admin(), bukan aslinya.
 *   2. Tiap tag img diberi loading="lazy" supaya browser cuma mengunduh yang
 *      kelihatan di layar, dan width/height supaya halaman tidak melompat.
 *
 * Satu jebakan yang juga dijaga: thumbnail dibuat saat HTML dirender, jadi
 * tanpa jatah, sekali buka halaman server harus mengecilkan 480 gambar dan
 * malah timeout. Karena itu foto_admin() punya FOTO_ADMIN_JATAH.
 *
 * Jalankan: php tests/uji-foto-admin.php
 */

if (PHP_SAPI !== 'cli' && !defined('TC_UJI_HTTP')) {
    http_response_code(404);
    exit;
}

$akar  = dirname(__DIR__);
$lulus = 0;
$gagal = [];

function periksa(string $nama, bool $benar, string $pesan = ''): void
{
    global $lulus, $gagal;
    if ($benar) { $lulus++; return; }
    $gagal[] = $pesan !== '' ? "$nama -> $pesan" : $nama;
}

require_once $akar . '/includes/functions.php';
require_once $akar . '/includes/foto.php';

/* ── 1. Fungsinya ada dan masuk akal ──────────────────────────────────── */

periksa('foto_admin() ada', function_exists('foto_admin'));
periksa('foto_admin_img() ada', function_exists('foto_admin_img'));
periksa('lebar thumbnail cukup untuk layar 2x', FOTO_ADMIN_LEBAR >= 104 && FOTO_ADMIN_LEBAR <= 320,
    'tampil 52-56 px; ' . FOTO_ADMIN_LEBAR . ' px');
periksa('ada jatah pembuatan per render', FOTO_ADMIN_JATAH > 0 && FOTO_ADMIN_JATAH <= 40,
    'tanpa batas, 480 foto dikecilkan sekaligus dan halamannya timeout; dapat ' . FOTO_ADMIN_JATAH);

/* ── 2. Benar-benar mengecilkan ───────────────────────────────────────── */

$bisaGd = function_exists('imagecreatetruecolor') && function_exists('imagewebp');
periksa('GD dengan WebP tersedia', $bisaGd, 'tanpa ini foto_admin() jatuh balik ke berkas asli');

if ($bisaGd) {
    @mkdir($akar . '/assets/uploads', 0755, true);
    $im = imagecreatetruecolor(400, 600);
    imagefilledrectangle($im, 0, 0, 400, 600, imagecolorallocate($im, 90, 140, 220));
    $contoh = 'assets/uploads/_uji-foto-admin.jpg';
    imagejpeg($im, $akar . '/' . $contoh, 90);
    imagedestroy($im);

    $hasil = foto_admin($contoh);
    periksa('menghasilkan berkas WebP', strpos($hasil, '.webp') !== false, $hasil);

    if (strpos($hasil, '.webp') !== false) {
        $besarAsli  = (int) filesize($akar . '/' . $contoh);
        $besarKecil = (int) filesize($akar . '/' . $hasil);
        periksa('hasilnya jauh lebih kecil', $besarKecil < $besarAsli * 0.5,
            round($besarKecil / 1024, 1) . ' KB dari ' . round($besarAsli / 1024, 1) . ' KB');

        /* Panggilan kedua harus memakai cache, bukan membuat ulang. */
        $mtime = filemtime($akar . '/' . $hasil);
        clearstatcache();
        $lagi = foto_admin($contoh);
        periksa('panggilan kedua memakai cache', $lagi === $hasil && filemtime($akar . '/' . $hasil) === $mtime);
    }

    /* Jatah: berkas ke-13 dan seterusnya harus jatuh balik ke aslinya. */
    $jadiWebp = 0;
    for ($i = 0; $i < FOTO_ADMIN_JATAH + 8; $i++) {
        $c = 'assets/uploads/_uji-foto-admin-' . $i . '.jpg';
        @copy($akar . '/' . $contoh, $akar . '/' . $c);
        if (strpos(foto_admin($c), '.webp') !== false) { $jadiWebp++; }
    }
    periksa('jatah per render benar-benar membatasi', $jadiWebp < FOTO_ADMIN_JATAH + 8,
        "$jadiWebp jadi webp dari " . (FOTO_ADMIN_JATAH + 8) . ' percobaan');
    periksa('yang di luar jatah tetap tampil (pakai berkas asli)',
        strpos(foto_admin('assets/uploads/_uji-foto-admin-' . (FOTO_ADMIN_JATAH + 7) . '.jpg'), '.jpg') !== false,
        'jangan sampai fotonya hilang, cuma belum dikecilkan');

    array_map('unlink', glob($akar . '/assets/uploads/_uji-foto-admin*') ?: []);
    array_map('unlink', glob($akar . '/' . FOTO_KECIL_DIR . '/_uji-foto-admin*') ?: []);
}

/* ── 3. Tag yang dihasilkan ───────────────────────────────────────────── */

$tag = foto_admin_img('assets/uploads/tidak-ada.jpg', 'Foto Budi', 52, '../');
periksa('tag memakai loading="lazy"', strpos($tag, 'loading="lazy"') !== false);
periksa('tag memakai decoding="async"', strpos($tag, 'decoding="async"') !== false);
periksa('tag punya width dan height', strpos($tag, 'width="52"') !== false && strpos($tag, 'height="52"') !== false,
    'tanpa ini halaman melompat-lompat waktu gambarnya masuk satu per satu');
periksa('alt diloloskan dengan aman', strpos(foto_admin_img('x.jpg', 'Budi "A" <b>', 52), '&quot;') !== false
    || strpos(foto_admin_img('x.jpg', 'Budi "A" <b>', 52), '&lt;') !== false);
periksa('berkas yang hilang tetap menghasilkan tag', strpos($tag, '<img') === 0);

/* ── 4. Semua daftar di admin memakainya ──────────────────────────────── */

$halaman = [
    'admin/index.php'                 => 480,
    'admin/talent-aktif.php'          => 189,
    'admin/verifikasi-identitas.php'  => 0,
    'admin/interview.php'             => 0,
    'includes/tes-panel-b2.php'       => 0,
];
foreach ($halaman as $berkas => $jumlahFoto) {
    $isi = is_file($akar . '/' . $berkas) ? (string) file_get_contents($akar . '/' . $berkas) : '';
    periksa("berkas $berkas ada", $isi !== '');
    if ($isi === '') { continue; }

    periksa("$berkas memakai foto_admin_img()", strpos($isi, 'foto_admin_img(') !== false,
        $jumlahFoto > 0 ? "halaman ini memuat $jumlahFoto foto sekaligus" : '');
    periksa("$berkas memanggil includes/foto.php", strpos($isi, "foto.php'") !== false);

    /* Tidak boleh ada lagi tag img foto talent yang ditulis tangan: itu yang
       dulu melewatkan lazy dan memakai berkas aslinya. */
    $tanganan = preg_match_all('/<img[^>]*photo_path/i', $isi);
    periksa("$berkas tidak lagi menulis tag foto sendiri", $tanganan === 0, "$tanganan tersisa");
}

/* ── Hasil ────────────────────────────────────────────────────────────── */

echo "\n";
if ($gagal === []) {
    echo "uji-foto-admin: $lulus pemeriksaan, semua lolos\n";
    exit(0);
}
echo 'uji-foto-admin: ' . count($gagal) . ' gagal dari ' . ($lulus + count($gagal)) . " pemeriksaan\n\n";
foreach ($gagal as $g) { echo "  x $g\n"; }
echo "\n";
exit(1);
