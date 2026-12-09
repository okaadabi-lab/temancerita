<?php
/**
 * Uji halaman bernomor daftar talent di beranda (assets/js/halaman-talent.js).
 *
 * Yang dijaga:
 * - semua kartu tetap ditulis server di HTML (Google tetap melihat semua talent,
 *   dan tanpa JavaScript daftarnya tetap utuh)
 * - skrip halaman dimuat TANPA defer dan SEBELUM skrip tautan ?talent=, kalau
 *   urutannya terbalik tautan profil menggulir ke kartu yang tersembunyi
 * - main.js mengembalikan ke halaman 1 setiap saringan berubah
 * - kartu di halaman lain disembunyikan lewat kelas, bukan style.display, supaya
 *   tidak menimpa hasil saringan
 * - isi halaman mengikuti jumlah kolom supaya baris terakhir penuh
 */
if (PHP_SAPI !== 'cli' && !defined('TC_UJI_HTTP')) {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/../includes/config.php';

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
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_FOLLOWLOCATION => false]);
    $isi = (string) curl_exec($ch);
    $kode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return [$kode, $isi];
}

echo 'Beranda' . PHP_EOL;
[$kode, $html] = ambil('/');
cek('beranda 200', $kode === 200, '(' . $kode . ')');
$jumlahKartu = preg_match_all('~<article class="talent-card~', $html);
preg_match('~id="talentJumlah">(\d+) talent<~', $html, $m);
cek('semua kartu tetap ditulis di HTML (' . $jumlahKartu . ' kartu)', $jumlahKartu > 0 && isset($m[1]) && (int) $m[1] === $jumlahKartu, 'angka ' . ($m[1] ?? '?'));
cek('tidak ada kartu yang disembunyikan dari server (hal-lain hanya dipasang skrip)', strpos($html, 'hal-lain') === false);
$posSkrip = strpos($html, '/assets/js/halaman-talent.js');
$posTautan = strpos($html, "kartu.classList.add('kf-sorot')");
$posGrid = strpos($html, 'id="talentGrid"');
cek('halaman-talent.js dimuat dengan penanda versi', (bool) preg_match('~/assets/js/halaman-talent\.js\?v=\d+~', $html));
cek('halaman-talent.js dimuat SETELAH grid dan SEBELUM skrip tautan ?talent=', $posSkrip !== false && $posGrid !== false && $posTautan !== false && $posGrid < $posSkrip && $posSkrip < $posTautan);
cek('halaman-talent.js dimuat tanpa defer/async', (bool) preg_match('~<script src="/assets/js/halaman-talent\.js\?v=\d+"></script>~', $html));

echo 'Skrip' . PHP_EOL;
$js = (string) @file_get_contents(__DIR__ . '/../assets/js/halaman-talent.js');
cek('halaman-talent.js ada', $js !== '');
cek('kartu halaman lain disembunyikan lewat kelas, bukan style.display', strpos($js, "classList.add('hal-lain')") !== false && !preg_match('/style\.display\s*=/', $js));
cek('kartu dianggap cocok dari hasil saringan (style.display)', strpos($js, "k.style.display !== 'none'") !== false);
cek('isi halaman mengikuti jumlah kolom grid', strpos($js, 'gridTemplateColumns') !== false && strpos($js, 'hitungPer') !== false);
cek('nomor halaman disimpan di alamat dan tombol Kembali didukung', strpos($js, 'pushState') !== false && strpos($js, 'popstate') !== false);
cek('tautan ?talent= membuka halaman tempat kartunya berada', strpos($js, "'talent-' + m[1]") !== false);
cek('tidak memakai innerHTML', !preg_match('/innerHTML\s*=|insertAdjacentHTML|document\.write/', $js));
cek('tombol nomor pakai <button>, bukan tautan kosong', strpos($js, "createElement('button')") !== false);
cek('halaman aktif ditandai aria-current', strpos($js, "aria-current") !== false);
$main = (string) @file_get_contents(__DIR__ . '/../assets/js/main.js');
cek('main.js mengembalikan ke halaman 1 setiap saringan berubah', strpos($main, 'window.tcHalaman.saring()') !== false);
$pos1 = strpos($main, 'function applyFilters');
$pos2 = strpos($main, 'window.tcHalaman.saring()');
$pos3 = strpos($main, "bar.addEventListener('click'");
cek('panggilan saring() ada di dalam applyFilters', $pos1 !== false && $pos2 > $pos1 && ($pos3 === false || $pos2 < $pos3));
$css = (string) @file_get_contents(__DIR__ . '/../assets/css/tajam.css');
cek('kelas hal-lain menang atas display bawaan kartu', (bool) preg_match('/\.talent-card\.hal-lain\s*\{\s*display:\s*none\s*!important/', $css));
cek('di HP tulisan Sebelumnya/Berikutnya disembunyikan', (bool) preg_match('/@media \(max-width: 640px\)[^@]*\.hal-arah-teks \{ display: none; \}/s', $css));

echo PHP_EOL . $lulus . ' lulus, ' . $gagal . ' gagal' . PHP_EOL;
if (PHP_SAPI === 'cli') { exit($gagal ? 1 : 0); }
