<?php
/**
 * uji-satu-pintu-tes.php
 *
 * Menjaga penggabungan menu Seleksi dan Hasil Tes (3 Nov 2026).
 *
 * Sampai 2 Nov 2026 ada dua menu yang sama-sama berisi hasil tes:
 *
 *   Seleksi    admin/seleksi.php   tes versi 2, 30 soal pilihan ganda
 *   Hasil Tes  admin/tes-hasil.php tes versi 1, bagian A/B + empat esai
 *
 * Dua alur berbeda, tapi di menu kelihatan dobel. Sekarang keduanya jadi dua
 * panel di admin/tes-hasil.php, dan seleksi.php tinggal pengalih.
 *
 * Yang paling penting dijaga di sini bukan tampilannya, tapi bahwa tidak ada
 * fitur yang hilang waktu dipindah. Jadi daftar aksi POST kedua halaman lama
 * ditulis apa adanya di bawah, lalu dipastikan semuanya masih ada di tempat
 * barunya. Kalau nanti ada yang menghapus satu aksi, uji ini yang teriak.
 *
 * Tidak perlu database: semuanya pemeriksaan struktur berkas.
 *
 * Jalankan: php tests/uji-satu-pintu-tes.php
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

function isi(string $jalur): string
{
    return is_file($jalur) ? (string) file_get_contents($jalur) : '';
}

$pintu   = isi($akar . '/admin/tes-hasil.php');
$panelB2 = isi($akar . '/includes/tes-panel-b2.php');
$sakelar = isi($akar . '/includes/tes-sakelar.php');
$alih    = isi($akar . '/admin/seleksi.php');
$nav     = isi($akar . '/includes/admin-nav.php');
$auth    = isi($akar . '/includes/auth.php');
$adminIn = isi($akar . '/includes/admin.php');

foreach ([
    'admin/tes-hasil.php'        => $pintu,
    'includes/tes-panel-b2.php'  => $panelB2,
    'includes/tes-sakelar.php'   => $sakelar,
    'admin/seleksi.php'          => $alih,
    'includes/admin-nav.php'     => $nav,
] as $n => $t) {
    periksa("berkas $n ada", $t !== '');
}
if ($gagal !== []) {
    echo "Berkas belum lengkap:\n  " . implode("\n  ", $gagal) . "\n";
    exit(1);
}

/* ── 1. Pintu masuk ───────────────────────────────────────────────────── */

periksa('tes-hasil.php punya pemilih panel', strpos($pintu, '$tesPintu') !== false);
periksa(
    'hanya b2 dan a1 yang diterima',
    (bool) preg_match("/in_array\(\\\$tesPintu, \['b2', 'a1'\], true\)/", $pintu),
    'nilai di luar itu harus dipaksa balik ke bawaan'
);
periksa(
    'bawaannya panel Batch 2',
    (bool) preg_match("/\\\$tesPintu = \(string\) \(\\\$_GET\['tes'\] \?\? 'b2'\)/", $pintu),
    'antrean kerja terbanyak ada di Batch 2'
);
periksa(
    'alamat lama tes-hasil.php?id=123 tetap mendarat di panel Angkatan 1',
    strpos($pintu, "if ((int) (\$_GET['id'] ?? 0) > 0)") !== false
        && (bool) preg_match("/\\\$_GET\['id'\].*\n.*\\\$tesPintu = 'a1'/", $pintu),
    'memeriksa satu talent cuma ada di panel Angkatan 1'
);
periksa('panel Batch 2 dipanggil dari pintu masuk',
    strpos($pintu, "require __DIR__ . '/../includes/tes-panel-b2.php'") !== false);
periksa('TES2_VERSI tersedia di pintu masuk',
    strpos($pintu, "require_once __DIR__ . '/../includes/tes2.php'") !== false,
    'hitungan antrean Batch 2 memakainya');

/* ── 2. Panel Batch 2 tidak bisa dibuka langsung ──────────────────────── */

periksa('panel Batch 2 dijaga penanda TC_ADMIN_TES',
    strpos($panelB2, "!defined('TC_ADMIN_TES')") !== false);
periksa('penjaganya membalas 404, bukan menampilkan isi',
    (bool) preg_match("/!defined\('TC_ADMIN_TES'\)\)\s*\{\s*http_response_code\(404\);/s", $panelB2));
periksa('pintu masuk memasang penandanya', strpos($pintu, "define('TC_ADMIN_TES', 1)") !== false);

/* ── 3. Tidak ada fitur yang hilang ───────────────────────────────────────
   Daftar ini ditulis dari dua halaman lama sebelum digabung. Kalau salah satu
   hilang dari tempat barunya, berarti ada yang kebuang waktu pindah. */

$aksiB2 = ['lulus', 'tidak', 'menunggu', 'kirim_ulang'];
foreach ($aksiB2 as $a) {
    periksa("aksi Batch 2 \"$a\" masih ada", strpos($panelB2, "'$a'") !== false);
}
periksa('keputusan Batch 2 masih lewat rekrut_putuskan',
    strpos($panelB2, 'rekrut_putuskan(') !== false);
periksa('kirim ulang undangan masih ada',
    strpos($panelB2, 'rekrut_kirim_undangan(') !== false);
periksa('jejak keputusan masih dicatat ke log keamanan',
    strpos($panelB2, "security_log(\$pdo, 'seleksi_b2'") !== false);
periksa('CSRF masih dijaga di panel Batch 2', strpos($panelB2, 'csrf_require()') !== false);

$aksiA1 = ['nilai', 'sakelar', 'umumkan_massal', 'umumkan', 'dichat', 'reset'];
foreach ($aksiA1 as $a) {
    periksa("aksi Angkatan 1 \"$a\" masih ada", strpos($pintu, "\$aksi === '$a'") !== false);
}
periksa('unduh CSV Angkatan 1 masih ada', strpos($pintu, 'Content-Disposition: attachment') !== false);
periksa('penilaian esai masih ada', strpos($pintu, 'TES_SOAL_C') !== false);

/* Tab Batch 2 lengkap seperti sebelum digabung. */
foreach (['menunggu', 'lolos', 'tidak', 'berjalan', 'belum'] as $tab) {
    periksa("tab Batch 2 \"$tab\" masih ada", strpos($panelB2, "'$tab'") !== false);
}

/* ── 4. Semua tautan membawa penanda panelnya ─────────────────────────── */

periksa('tab panel Batch 2 menunjuk ke tes-hasil.php?tes=b2',
    strpos($panelB2, 'href="tes-hasil.php?tes=b2&amp;tab=') !== false);
periksa('form pencarian Batch 2 ikut membawa penanda panel',
    strpos($panelB2, '<input type="hidden" name="tes" value="b2">') !== false);
periksa('tujuan form Batch 2 sudah pindah',
    strpos($panelB2, "'tes' => 'b2'") !== false);
periksa('tidak ada lagi tautan ke seleksi.php di panel Batch 2',
    !preg_match('/(href|action)="seleksi\.php/', $panelB2));

/* Setiap angkatan_url() di panel Angkatan 1 wajib membawa tes=a1; kalau tidak,
   satu klik di dalam panel itu melempar orang balik ke panel Batch 2. */
$totalUrl = preg_match_all("/angkatan_url\('tes-hasil\.php'/", $pintu);
$urlOk    = preg_match_all("/angkatan_url\('tes-hasil\.php', \\\$angkatan, \['tes' => 'a1'/", $pintu);
periksa('ada tautan angkatan di panel Angkatan 1', $totalUrl > 0, "dapat $totalUrl");
periksa(
    'semua tautan angkatan membawa tes=a1',
    $totalUrl === $urlOk,
    "$urlOk dari $totalUrl"
);
periksa('tautan "Kembali ke daftar" tidak lompat panel',
    strpos($pintu, 'href="tes-hasil.php?tes=a1">Kembali ke daftar</a>') !== false);

/* ── 5. Pengalih seleksi.php ──────────────────────────────────────────── */

periksa('seleksi.php mengalihkan ke tes-hasil.php',
    strpos($alih, 'Location: tes-hasil.php?') !== false);
periksa('pengalihannya permanen (301)', strpos($alih, '301') !== false);
periksa('pengalih tetap mewajibkan login admin',
    strpos($alih, 'require_admin_login()') !== false,
    'jangan sampai jadi jalan mengintip struktur admin tanpa masuk');
periksa('pengalih membawa tab', strpos($alih, "\$bawa['tab']") !== false);
periksa('pengalih membawa kata pencarian', strpos($alih, "\$bawa['cari']") !== false);
periksa('pengalih memvalidasi tab, tidak menelan apa saja',
    strpos($alih, "in_array(\$tab, ['menunggu', 'lolos', 'tidak', 'berjalan', 'belum'], true)") !== false);
periksa('pengalih selalu menuju panel Batch 2',
    strpos($alih, "'tes' => 'b2'") !== false);

/* ── 6. Menu jadi satu ────────────────────────────────────────────────── */

periksa('menu Hasil Tes ada', strpos($nav, "'tes-hasil.php', 'Hasil Tes'") !== false);
periksa('menu Seleksi sudah tidak berdiri sendiri', strpos($nav, "['seleksi.php'") === false);
periksa('angka menu menjumlahkan kedua antrean',
    strpos($nav, "\$navHitung['seleksi'] + \$navHitung['tes']") !== false);
periksa('hanya ada satu menu yang menunjuk tes-hasil.php',
    preg_match_all("/=> \['tes-hasil\.php'/", $nav) === 1,
    'dapat ' . preg_match_all("/=> \['tes-hasil\.php'/", $nav));
/* Sejak 19 Nov 2026 halaman awal tiap peran diatur di ADMIN_PERAN_TERBATAS
   (includes/admin.php), dan tautan merek memakai admin_halaman_awal(). */
periksa('tautan merek HRD menuju halaman gabungan',
    strpos($nav, 'admin_halaman_awal()') !== false
    && (bool) preg_match("/'hrd'\\s*=>\\s*\\['halaman' => ADMIN_HALAMAN_HRD, 'awal' => 'tes-hasil\\.php'\\]/", $adminIn));

/* ── 7. Berlaku untuk semua peran ─────────────────────────────────────── */

periksa('HRD boleh membuka halaman gabungan',
    strpos($adminIn, "'tes-hasil.php'") !== false
        && strpos($adminIn, 'ADMIN_HALAMAN_HRD') !== false);
periksa('pengalih seleksi.php tetap boleh dibuka HRD',
    (bool) preg_match("/ADMIN_HALAMAN_HRD = \[[^\]]*'seleksi\.php'/", $adminIn),
    'kalau tidak, bookmark lama HRD kena tolak sebelum sempat dialihkan');
periksa('HRD yang nyasar dialihkan ke halaman gabungan',
    strpos($auth, 'redirect(admin_halaman_awal())') !== false
    && (bool) preg_match("/'hrd'\\s*=>\\s*\\['halaman' => ADMIN_HALAMAN_HRD, 'awal' => 'tes-hasil\\.php'\\]/", $adminIn));
periksa('tidak ada lagi pengalihan ke seleksi.php di auth',
    strpos($auth, "redirect('seleksi.php')") === false);
periksa('ketiga peran masih terdaftar',
    strpos($adminIn, "'pemilik' => 'Pemilik'") !== false
        && strpos($adminIn, "'staf' => 'Staf'") !== false
        && strpos($adminIn, "'hrd' => 'HRD'") !== false);

/* ── 8. Sakelar antar panel ───────────────────────────────────────────── */

periksa('fungsi sakelar ada', strpos($sakelar, 'function tes_sakelar_html') !== false);
periksa('CSS sakelar ikut disediakan', strpos($sakelar, 'function tes_sakelar_css') !== false);
periksa('sakelar menyebut kedua panel',
    strpos($sakelar, "'b2' =>") !== false && strpos($sakelar, "'a1' =>") !== false);
periksa('sakelar tampil di panel Batch 2', strpos($panelB2, "tes_sakelar_html('b2'") !== false);
periksa('sakelar tampil di panel Angkatan 1', strpos($pintu, "tes_sakelar_html('a1'") !== false);
periksa('CSS sakelar dimuat di kedua panel',
    substr_count($panelB2, 'tes_sakelar_css()') >= 1 && substr_count($pintu, 'tes_sakelar_css()') >= 1);
periksa('sakelar memakai biru yang sudah lolos kontras',
    strpos($sakelar, '#3F70C9') !== false && strpos($sakelar, '#4A7FD8') === false,
    'biru lama #4A7FD8 putih di atasnya cuma 3.95:1');
periksa('judul kedua panel sama, bedanya di sakelar',
    strpos($panelB2, '<h1>Hasil Tes</h1>') !== false && strpos($pintu, '<h1>Hasil Tes</h1>') !== false);

/* ── 9. Tidak ada tautan menggantung ke menu lama ─────────────────────── */

$semua = array_merge(
    (array) glob($akar . '/admin/*.php'),
    (array) glob($akar . '/includes/*.php'),
    (array) glob($akar . '/*.php')
);
$menggantung = [];
foreach ($semua as $j) {
    $n = basename($j);
    if ($n === 'seleksi.php') { continue; }          /* pengalihnya sendiri */
    $t = (string) file_get_contents($j);
    /* Yang dicari tautan dan form yang menuju admin/seleksi.php, bukan
       require ke includes/seleksi.php yang namanya kebetulan sama. */
    if (preg_match('/(href|action)="seleksi\.php/', $t)) {
        $menggantung[] = basename(dirname($j)) . '/' . $n;
    }
}
periksa('tidak ada tautan yang masih menunjuk menu Seleksi lama',
    $menggantung === [], implode(', ', $menggantung));

/* ── 10. Angka antrean tidak menyesatkan ──────────────────────────────────
   Ditemukan 3 Nov waktu mengecek halaman live: sakelar Angkatan 1 sempat
   menampilkan 438, yaitu hampir seluruh arsip tes lama, bukan antrean kerja.
   Angkanya harus sama definisinya dengan angka di menu: khusus pendaftar
   Batch 2 yang esainya belum dinilai.
   ───────────────────────────────────────────────────────────────────────── */

periksa(
    'antrean Angkatan 1 dibatasi ke pendaftar Batch 2',
    (bool) preg_match("/\\\$tesJumlahA1[^;]*angkatan_sql\('baru', 't\.created_at'\)/s", $pintu),
    'tanpa batas ini angkanya ikut menghitung 430-an arsip Angkatan 1'
);
periksa(
    'antrean Angkatan 1 hanya yang belum dinilai',
    (bool) preg_match("/\\\$tesJumlahA1[^;]*dinilai_pada IS NULL/s", $pintu)
);
periksa(
    'antrean Batch 2 hanya yang menunggu keputusan',
    (bool) preg_match("/\\\$tesJumlahB2[^;]*keputusan = 'menunggu'/s", $pintu)
);
periksa(
    'judul tab kedua panel seragam',
    strpos($panelB2, '<title>Hasil Tes &middot; Batch 2') !== false
        && strpos($pintu, '<title>Hasil Tes &middot; Angkatan 1') !== false,
    'dulu panel Angkatan 1 masih memakai judul lama "Hasil Tes Seleksi"'
);

/* ── 11. Rantai require ikut terbawa waktu kode dipindah ──────────────────
   Bug 3 Nov 2026 yang bikin HRD tidak bisa meluluskan siapa pun.

   admin/seleksi.php memanggil delapan berkas. Waktu isinya dipindah ke
   includes/tes-panel-b2.php, dua di antaranya tidak ikut: mailer.php dan
   security.php. Akibatnya klik "Lolos" mati dengan

       Call to undefined function app_setting() @ includes/rekrut.php:58

   Keputusannya tetap tersimpan karena UPDATE berjalan lebih dulu, tapi
   halamannya jadi "Server sedang sibuk" dan emailnya tidak pernah dikirim.
   Lint PHP tidak menangkap ini: fungsinya ada, cuma tidak ikut dimuat.

   Yang dijaga di sini: setiap berkas yang dulu dipanggil seleksi.php harus
   tetap terjangkau dari halaman gabungan, langsung atau lewat panelnya.
   ───────────────────────────────────────────────────────────────────────── */

/* Daftar ini disalin dari admin/seleksi.php sebelum jadi pengalih. */
$dulu = ['config.php', 'db.php', 'functions.php', 'auth.php', 'admin.php',
         'mailer.php', 'security.php', 'rekrut.php'];

$rantai = $pintu . "\n" . $panelB2;
foreach ($dulu as $berkas) {
    periksa(
        "berkas \"$berkas\" masih ikut dimuat",
        strpos($rantai, "/$berkas'") !== false,
        'dulu dipanggil admin/seleksi.php; kalau hilang, fungsinya jadi undefined saat diklik'
    );
}

/* Dua fungsi yang kemarin hilang, dijaga langsung supaya pesannya jelas
   kalau requirenya dicabut lagi. */
periksa(
    'app_setting() terjangkau dari panel',
    strpos($panelB2, "/mailer.php'") !== false,
    'dipakai rekrut_link_grup() waktu menyusun email undangan'
);
periksa(
    'security_log() terjangkau dari panel',
    strpos($panelB2, "/security.php'") !== false,
    'dipakai mencatat siapa memutuskan apa'
);

/* Penjagaan yang lebih umum: fungsi buatan sendiri yang dipanggil panel harus
   terdefinisi di salah satu berkas yang ikut dimuat. Kata di dalam komentar,
   string, dan SQL dikecualikan supaya tidak ribut sendiri. */
$berkasRantai = ['tes-panel-b2.php', 'rekrut.php', 'mailer.php', 'security.php',
                 'functions.php', 'angkatan.php', 'tes2.php', 'tes-sakelar.php'];
$isiRantai = '';
foreach ($berkasRantai as $b) {
    $isiRantai .= "\n" . isi($akar . '/includes/' . $b);
}
preg_match_all('/function ([a-z_][a-z0-9_]*)\s*\(/i', $isiRantai, $def);
$terdefinisi = array_flip(array_map('strtolower', $def[1]));

/* Hanya memeriksa fungsi yang memang milik proyek ini, dikenali dari awalan
   namanya. Itu cukup untuk menangkap bug kemarin tanpa salah tuduh. */
$awalanProyek = ['app_setting', 'security_log', 'rekrut_', 'seleksi_', 'angkatan_',
                 'tes_sakelar_', 'csrf_', 'flash_', 'smtp_', 'email_'];
$kodePanel = (string) preg_replace('#/\*.*?\*/|//[^\n]*#s', '', $panelB2);
preg_match_all('/(?<![\$>:a-zA-Z_])([a-z_][a-z0-9_]{2,})\s*\(/i', $kodePanel, $pakai);
$hilang = [];
foreach (array_unique($pakai[1]) as $f) {
    $l = strtolower($f);
    $milikProyek = false;
    foreach ($awalanProyek as $aw) {
        if ($l === $aw || strpos($l, $aw) === 0) { $milikProyek = true; break; }
    }
    if (!$milikProyek || isset($terdefinisi[$l]) || function_exists($l)) { continue; }
    $hilang[] = $f;
}
periksa(
    'semua fungsi proyek yang dipanggil panel terdefinisi di rantai requirenya',
    $hilang === [],
    implode(', ', $hilang)
);

/* ── Hasil ────────────────────────────────────────────────────────────── */

echo "\n";
if ($gagal === []) {
    echo "uji-satu-pintu-tes: $lulus pemeriksaan, semua lolos\n";
    exit(0);
}
echo 'uji-satu-pintu-tes: ' . count($gagal) . ' gagal dari ' . ($lulus + count($gagal)) . " pemeriksaan\n\n";
foreach ($gagal as $g) { echo "  x $g\n"; }
echo "\n";
exit(1);
