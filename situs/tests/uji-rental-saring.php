<?php
/**
 * uji-rental-saring.php
 *
 * Menjaga saringan halaman Rental Pacar (17 Nov 2026): kelompok umur
 * 18-25 / 25-30 / 30-45 tanpa tumpang tindih, saringan kota dan kelamin,
 * dan penggantian nama "Rental Offline" / "Offline Date" jadi "Rental Pacar"
 * di semua yang dilihat customer, talent, dan admin.
 *
 * Jalankan: php tests/uji-rental-saring.php
 */
if (PHP_SAPI !== 'cli' && !defined('TC_UJI_HTTP')) { http_response_code(404); exit; }

$akar = dirname(__DIR__);
$lulus = 0; $gagal = [];
function periksa(string $n, bool $ok, string $info = ''): void { global $lulus, $gagal; if ($ok) { $lulus++; } else { $gagal[] = $info !== '' ? "$n -> $info" : $n; } }
require_once $akar . '/includes/rental-saring.php';
$sumber = static fn (string $f): string => (string) @file_get_contents($akar . '/' . $f);

// ── A. Kelompok umur ─────────────────────────────────────────
$harap = [17 => '', 18 => '18-25', 22 => '18-25', 25 => '18-25', 26 => '25-30', 30 => '25-30', 31 => '30-45', 45 => '30-45', 46 => '', 0 => ''];
foreach ($harap as $umur => $kel) {
    periksa("A1 umur $umur masuk kelompok '" . $kel . "'", rental_kelompok_umur($umur) === $kel, rental_kelompok_umur($umur));
}
$dobel = 0;
for ($u = 18; $u <= 45; $u++) {
    $n = 0;
    foreach (RENTAL_UMUR as $k) { if ($u >= $k['min'] && $u <= $k['maks']) { $n++; } }
    if ($n !== 1) { $dobel++; }
}
periksa('A2 tiap umur 18 sampai 45 masuk tepat satu kelompok', $dobel === 0, (string) $dobel);
periksa('A3 label sesuai permintaan: 18–25, 25–30, 30–45', array_column(RENTAL_UMUR, 'label') === ['18–25', '25–30', '30–45']);

// ── B. Membaca saringan dari alamat ──────────────────────────
$s = rental_saring_dari(['umur' => '25-30', 'gender' => 'p', 'kota' => '  Jakarta   Selatan ']);
periksa('B1 nilai sah dibaca, kelamin huruf kecil diterima, spasi kota dirapikan', $s === ['umur' => '25-30', 'gender' => 'P', 'kota' => 'Jakarta Selatan'], json_encode($s));
$s = rental_saring_dari(['umur' => '99-100', 'gender' => 'X', 'kota' => str_repeat('a', 200)]);
periksa('B2 nilai asing diabaikan, kota dipotong 60 huruf', $s['umur'] === '' && $s['gender'] === '' && mb_strlen($s['kota']) === 60);
periksa('B3 tanpa parameter: semua kosong', rental_saring_dari([]) === ['umur' => '', 'gender' => '', 'kota' => '']);
$s = rental_saring_dari(['umur' => ['18-25'], 'gender' => ['P'], 'kota' => ['x']]);
periksa('B4 parameter berbentuk larik tidak membuat galat', is_array($s));

// ── C. Pencocokan ────────────────────────────────────────────
$t = ['age' => 24, 'gender' => 'P', 'city' => 'Jakarta Selatan'];
$cek = static fn (array $q) => rental_cocok($t, rental_saring_dari($q));
periksa('C1 tanpa saringan semua cocok', $cek([]));
periksa('C2 umur cocok', $cek(['umur' => '18-25']) && !$cek(['umur' => '25-30']));
periksa('C3 kelamin cocok', $cek(['gender' => 'P']) && !$cek(['gender' => 'L']));
periksa('C4 kota sebagian dan tanpa peduli huruf besar', $cek(['kota' => 'jak']) && $cek(['kota' => 'SELATAN']) && !$cek(['kota' => 'Bandung']));
periksa('C5 semua saringan sekaligus', $cek(['umur' => '18-25', 'gender' => 'P', 'kota' => 'jakarta']) && !$cek(['umur' => '18-25', 'gender' => 'L', 'kota' => 'jakarta']));
periksa('C6 talent umur 50 hanya tampil di Semua', rental_cocok(['age' => 50, 'gender' => 'L', 'city' => 'X'], rental_saring_dari([])) && !rental_cocok(['age' => 50, 'gender' => 'L', 'city' => 'X'], rental_saring_dari(['umur' => '30-45'])));
periksa('C7 karakter khusus di kota tidak dianggap pola', !rental_cocok($t, rental_saring_dari(['kota' => '.*'])));

// ── D. Daftar kota ───────────────────────────────────────────
$k = rental_daftar_kota([['city' => 'bandung'], ['city' => 'Bandung'], ['city' => 'Jakarta'], ['city' => ''], ['city' => 'Bekasi'],
    ['city' => 'Bogor'], ['city' => 'Bogor'], ['city' => 'bogor'], ['city' => 'Bogor'], ['city' => 'Aceh']]);
periksa('D1 kota digabung tanpa peduli huruf besar, kosong dilewati, ada jumlahnya',
    count($k) === 5 && $k[0]['nama'] === 'Bogor' && $k[0]['jumlah'] === 4 && $k[1]['nama'] === 'Bandung', json_encode($k));
periksa('D2 urut dari talent terbanyak, jumlah sama urut abjad (Bogor 4, Bandung 2, lalu Aceh, Bekasi, Jakarta)',
    array_column($k, 'nama') === ['Bogor', 'Bandung', 'Aceh', 'Bekasi', 'Jakarta'], json_encode(array_column($k, 'nama')));
periksa('D3 nama kota dirapikan untuk tampilan', rental_rapikan_kota('jakarta selatan') === 'Jakarta Selatan' && rental_rapikan_kota('magelang') === 'Magelang'
    && rental_rapikan_kota('Denpasar dan Yogyakarta') === 'Denpasar dan Yogyakarta' && rental_rapikan_kota('weda (maluku utara)') === 'Weda (Maluku Utara)' && rental_rapikan_kota('  bogor   ') === 'Bogor');
$k2 = rental_daftar_kota([['city' => 'Jakarta selatan'], ['city' => 'Jakarta Selatan']]);
periksa('D4 "Jakarta selatan" dan "Jakarta Selatan" jadi satu tombol', count($k2) === 1 && $k2[0]['nama'] === 'Jakarta Selatan' && $k2[0]['jumlah'] === 2);

// ── E. Halaman dan nama ──────────────────────────────────────
$h = $sumber('rental-offline.php');
periksa('E1 halaman memuat formulir saringan dengan umur, kelamin, dan kota', str_contains($h, 'id="rpSaring"') && str_contains($h, 'name="umur"') && str_contains($h, 'name="gender"') && str_contains($h, 'name="kota"'));
periksa('E2 kartu membawa data umur, kelamin, kota untuk saringan di browser', str_contains($h, 'data-umur="') && str_contains($h, 'data-gender="') && str_contains($h, 'data-kota="'));
periksa('E3 tanpa JavaScript tetap bisa disaring (kartu tak cocok diberi hidden dari server)', str_contains($h, "rental_cocok(\$t, \$saring) ? '' : ' hidden'"));
periksa('E4 penampil foto hanya menggeser foto yang sedang tampil', str_contains($h, 'function kumpulkan()') && str_contains($h, 'return !k || !k.hidden;'));
periksa('E5 halaman tersaring menunjuk alamat kanonis tanpa saringan', str_contains($h, '$page_canonical = rtrim(APP_URL'));
periksa('E6 ada pesan kalau tidak ada yang cocok', str_contains($h, 'id="rpKosong"') && str_contains($h, 'Belum ada talent yang cocok dengan saringan ini.'));
$hd = $sumber('includes/header.php');
periksa('E7 menu atas dan menu HP bernama Rental Pacar', substr_count($hd, '>Rental Pacar</a>') === 2 && !str_contains($hd, '>Rental Offline<'));
periksa('E8 menu admin bernama Rental Pacar', str_contains($sumber('includes/admin-nav.php'), "'offline-date.php', 'Rental Pacar'"));
periksa('E9 judul halaman admin Rental Pacar dan saringannya ikut', str_contains($sumber('admin/offline-date.php'), '<h1>Rental Pacar</h1>') && str_contains($sumber('admin/offline-date.php'), 'name="gender"') && str_contains($sumber('admin/offline-date.php'), 'name="umur"'));
periksa('E10 label layanan di order dan WA bernama Rental Pacar', str_contains($sumber('includes/services.php'), "'Rental Pacar'"));
foreach (['rental-offline.php', 'includes/header.php', 'index.php', 'dashboard-talent.php', 'includes/offline.php', 'admin/offline-date.php', 'includes/admin-nav.php'] as $f) {
    $baris = array_filter(explode("\n", $sumber($f)), static fn ($b) => !preg_match('~^\s*(\*|/\*|//)~', $b));
    periksa("E11 tidak ada sisa 'Rental Offline' / 'Offline Date' yang tampil di $f", !preg_match('/Rental Offline|Offline Date|[Oo]ffline date/', implode("\n", $baris)));
}
periksa('E14 kota di luar 8 teratas disembunyikan di balik tombol Kota lainnya', str_contains($h, 'rp-kota-lebih') && str_contains($h, 'id="rpKotaSemua"') && str_contains($sumber('assets/css/offline.css'), '.rp-saring.rp-js:not(.rp-kota-buka) .rp-kota-lebih'));
$en = $sumber('includes/bahasa/en.php');
periksa('E12 kamus Inggris memuat label baru', str_contains($en, "'Rental Pacar' => 'Rent a Date'") && str_contains($en, "'Menampilkan # dari # talent'") && str_contains($en, "'Hapus saringan'") && str_contains($en, "'#–# tahun'"));
periksa('E13 Google Sheets dan ekspor tidak ikut diganti (nama kolom dibaca Apps Script)', !str_contains($sumber('admin/api-sheets.php'), 'Rental Pacar'));

$total = $lulus + count($gagal);
if ($gagal) { echo "uji-rental-saring: " . count($gagal) . " dari $total GAGAL\n"; foreach ($gagal as $g) { echo "  - $g\n"; } exit(1); }
echo "uji-rental-saring: $total pemeriksaan, semua lolos\n";
exit(0);
