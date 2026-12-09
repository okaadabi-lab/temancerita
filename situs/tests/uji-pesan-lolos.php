<?php
/**
 * uji-pesan-lolos.php
 *
 * Menjaga pesan di dashboard talent untuk orang yang sudah dinyatakan lolos
 * tes tapi akunnya belum disetujui.
 *
 * Masalah aslinya bukan bug data. Di tabel talents ada dua keadaan yang
 * terpisah dan tidak saling mengikat:
 *
 *   tes_hasil.keputusan = 'lulus'  -> HRD menyatakan lolos TES
 *   talents.is_approved = 1        -> profilnya tampil ke customer
 *
 * Lolos tes bukan berarti disetujui, karena masih ada interview di antaranya.
 * Tapi dashboard cuma punya satu kalimat untuk semua yang is_approved = 0:
 * "Akunmu belum disetujui". Jadi 161 orang yang baru dikabari lolos membuka
 * dashboard dan membaca kalimat yang terasa seperti penolakan.
 *
 * Yang diuji di sini dibaca dari berkas aslinya, bukan dari salinan teks:
 *
 *   1. Kabar lolos muncul lebih dulu dari pesan "belum disetujui", dan
 *      keduanya saling eksklusif. Ini penjaga utamanya: kalau cabangnya
 *      dibalik atau elseif-nya jadi if terpisah, satu orang bisa membaca
 *      dua pesan yang bertentangan dalam satu layar.
 *   2. Syaratnya memakai rekrut_boleh_pilih_jadwal(), fungsi yang sudah
 *      dipakai di tempat lain untuk arti "lolos tes, belum disetujui",
 *      bukan tebakan baru.
 *   3. Tiga keadaan setelah lolos (belum pilih slot, sudah pilih, sudah
 *      interview) masing-masing punya kalimatnya sendiri.
 *   4. Kalimat yang dulu bikin salah paham tidak muncul lagi untuk mereka.
 *   5. Fungsi yang dipakai benar-benar bisa dipanggil: rekrut.php di-require
 *      sebelum dipakai, dan semua fungsi yang disentuh ada.
 *   6. Warna kotak hijau memenuhi WCAG AA di atas latar biru dashboard.
 *
 * Jalankan: php tests/uji-pesan-lolos.php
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

/* ── Alat bantu warna (WCAG 2.1) ───────────────────────────────────────── */

function heks_rgb(string $h): ?array
{
    $h = ltrim(trim($h), '#');
    if (preg_match('/^[0-9a-fA-F]{3}$/', $h)) {
        $h = $h[0] . $h[0] . $h[1] . $h[1] . $h[2] . $h[2];
    }
    return preg_match('/^[0-9a-fA-F]{6}$/', $h)
        ? [hexdec(substr($h, 0, 2)), hexdec(substr($h, 2, 2)), hexdec(substr($h, 4, 2))]
        : null;
}

function luminansi(array $rgb): float
{
    $k = [];
    foreach ($rgb as $c) {
        $c /= 255;
        $k[] = $c <= 0.03928 ? $c / 12.92 : pow(($c + 0.055) / 1.055, 2.4);
    }
    return 0.2126 * $k[0] + 0.7152 * $k[1] + 0.0722 * $k[2];
}

/** Satu lapis rgba(...) di atas latar padat, hasilnya warna padat. */
function timpa(array $atas, float $alfa, array $bawah): array
{
    return [
        (int) round($atas[0] * $alfa + $bawah[0] * (1 - $alfa)),
        (int) round($atas[1] * $alfa + $bawah[1] * (1 - $alfa)),
        (int) round($atas[2] * $alfa + $bawah[2] * (1 - $alfa)),
    ];
}

function kontras(array $a, array $b): float
{
    $la = luminansi($a);
    $lb = luminansi($b);
    return (max($la, $lb) + 0.05) / (min($la, $lb) + 0.05);
}

/* ── Berkas ────────────────────────────────────────────────────────────── */

$dash = (string) @file_get_contents($akar . '/dashboard-talent.php');
$rek  = (string) @file_get_contents($akar . '/includes/rekrut.php');

periksa('dashboard-talent.php terbaca', $dash !== '', 'kosong atau tidak ada');
periksa('includes/rekrut.php terbaca', $rek !== '', 'kosong atau tidak ada');
if ($dash === '' || $rek === '') {
    echo "uji-pesan-lolos: berkas utama tidak terbaca, uji dihentikan\n";
    exit(1);
}

/* ── 1. Urutan cabang: lolos menang, dan saling eksklusif ──────────────── */

$posLolos  = strpos($dash, '<?php if ($tesLolos): ?>');
$posBelum  = strpos($dash, 'Akunmu belum disetujui.');

periksa('cabang kabar lolos ada di dashboard', $posLolos !== false);
periksa('cabang "belum disetujui" masih ada', $posBelum !== false);

if ($posLolos !== false && $posBelum !== false) {
    periksa(
        'kabar lolos diperiksa sebelum pesan belum disetujui',
        $posLolos < $posBelum,
        'urutannya terbalik, orang yang lolos tetap kena pesan belum disetujui'
    );
    /* Penjaga utama: cabang keduanya harus elseif, bukan if baru. Kalau if
       baru, orang yang lolos membaca dua pesan sekaligus. */
    $antara = substr($dash, $posLolos, $posBelum - $posLolos);
    periksa(
        'pesan belum disetujui dipasang sebagai elseif',
        preg_match('/<\?php\s+elseif\s*\(\s*!\$disetujui/', $antara) === 1,
        'bukan elseif, dua pesan bisa muncul bersamaan'
    );
}

/* ── 2. Syaratnya pakai fungsi yang sudah ada ──────────────────────────── */

periksa(
    'nilai $tesLolos diambil dari rekrut_boleh_pilih_jadwal()',
    preg_match('/\$tesLolos\s*=\s*rekrut_boleh_pilih_jadwal\(\s*\$pdo\s*,\s*\$talent\s*\)/', $dash) === 1,
    'syaratnya ditulis ulang sendiri, bisa beda arti dengan tempat lain'
);
periksa(
    'rekrut_boleh_pilih_jadwal() menuntut keputusan lulus',
    preg_match("/function rekrut_boleh_pilih_jadwal.*?keputusan'\]\s*===\s*'lulus'/s", $rek) === 1,
    'artinya berubah, pesan lolos bisa muncul untuk yang belum lolos'
);
periksa(
    'rekrut_boleh_pilih_jadwal() menolak yang sudah disetujui',
    preg_match("/function rekrut_boleh_pilih_jadwal.*?is_approved'\]\s*\?\?\s*0\)\s*===\s*1/s", $rek) === 1,
    'talent yang sudah disetujui ikut melihat kabar lolos'
);
periksa(
    'rekrut_boleh_pilih_jadwal() menolak yang sudah tidak lolos',
    preg_match('/function rekrut_boleh_pilih_jadwal.*?seleksi_ditolak\(\$talent\)/s', $rek) === 1,
    'yang sudah ditolak bisa ikut melihat kabar lolos'
);

/* ── 3. Tiga keadaan setelah lolos ─────────────────────────────────────── */

$akhirLolos = strpos($dash, '<?php elseif (!$disetujui');
$blok = $akhirLolos !== false && $posLolos !== false
    ? substr($dash, $posLolos, $akhirLolos - $posLolos)
    : '';

periksa('blok kabar lolos bisa dipotong', $blok !== '');
periksa(
    'kalimat intinya: lolos tes seleksi',
    stripos($blok, 'lolos tes seleksi') !== false,
    'kalimat pokoknya hilang'
);
periksa(
    'keadaan belum pilih slot: diminta pilih jadwal',
    preg_match('/\$tesLolosSlot === null.*?[Pp]ilih jadwal/s', $blok) === 1,
    'yang belum punya slot tidak diajak memilih jadwal'
);
periksa(
    'keadaan sudah pilih slot: jamnya ditampilkan',
    strpos($blok, 'rekrut_label_waktu(') !== false,
    'jadwal yang sudah dipilih tidak ditampilkan'
);
periksa(
    'keadaan sudah interview: kalimatnya sendiri',
    preg_match("/\\\$tesLolosSlot\['status'\]\s*===\s*'selesai'/", $blok) === 1,
    'yang sudah interview masih diajak memilih jadwal'
);
periksa(
    'profil belum tampil tetap dijelaskan, bukan disembunyikan',
    stripos($blok, 'tampil ke customer') !== false,
    'talent tidak diberi tahu profilnya belum tampil'
);

/* ── 4. Kalimat yang bikin salah paham tidak dipakai lagi di blok ini ──── */

periksa(
    'kalimat "Akunmu belum disetujui" tidak ada di blok lolos',
    stripos($blok, 'belum disetujui') === false,
    'kalimat lamanya ikut terbawa'
);
periksa(
    'blok lolos bukan alert-error',
    strpos($blok, 'alert-error') === false,
    'kabar baik masih dipasang dengan gaya pesan galat'
);
periksa(
    'blok lolos memakai kelas alert-lolos',
    strpos($blok, 'alert alert-lolos') !== false,
    'kelas gayanya tidak dipasang'
);

/* ── 5. Fungsi yang dipakai benar-benar bisa dipanggil ─────────────────── */

$posReq  = strpos($dash, "require_once __DIR__ . '/includes/rekrut.php';");
periksa('rekrut.php di-require di dashboard', $posReq !== false);
if ($posReq !== false) {
    $posPakai = strpos($dash, 'rekrut_boleh_pilih_jadwal($pdo, $talent)');
    periksa(
        'rekrut.php di-require sebelum fungsinya dipakai',
        $posPakai !== false && $posReq < $posPakai,
        'dipakai sebelum dimuat, halaman akan 500'
    );
}
/* Pelajaran dari regresi "server sedang sibuk": lint tidak menangkap fungsi
   yang ada tapi belum dimuat. Jadi setiap fungsi rekrut_* yang dipanggil di
   dashboard dipastikan memang didefinisikan di rekrut.php. */
preg_match_all('/\brekrut_[a-z0-9_]+\(/', $dash, $m);
$dipakai = array_values(array_unique(array_map(fn($x) => rtrim($x, '('), $m[0])));
$hilang = [];
foreach ($dipakai as $fn) {
    if (preg_match('/function\s+' . preg_quote($fn, '/') . '\s*\(/', $rek) !== 1) {
        $hilang[] = $fn;
    }
}
periksa('ada fungsi rekrut_* yang dipakai', count($dipakai) >= 2, 'dapat ' . count($dipakai));
periksa(
    'semua fungsi rekrut_* yang dipakai ada di rekrut.php',
    $hilang === [],
    'tidak ketemu: ' . implode(', ', $hilang)
);
/*
 * Bagian ini yang paling penting dijaga, dan sebabnya konkret. Regresi
 * "server sedang sibuk" kemarin terjadi karena includes/tes-panel-b2.php
 * memanggil app_setting() tanpa me-require mailer.php: fungsinya ada di
 * repo, cuma belum dimuat waktu dipanggil. php -l tidak melihatnya, dan
 * jalurnya cuma kebuka waktu POST.
 *
 * Jadi di sini bukan cuma dicek "fungsinya ada di suatu tempat", tapi
 * "berkas yang menyediakannya benar-benar di-require oleh berkas yang
 * memanggilnya". Dua arah:
 *
 *   1. rekrut.php me-require sendiri semua yang dipakainya, jadi aman
 *      dipanggil dari mana saja, termasuk dari baris baru di dashboard.
 *   2. dashboard-talent.php memuat yang dibutuhkan sebelum barisnya.
 */
$dasarRekrut = [
    'tes2.php'     => 'tes2_hasil',
    'seleksi.php'  => 'seleksi_ditolak',
    'angkatan.php' => 'angkatan_dari_tanggal',
];
foreach ($dasarRekrut as $berkas => $fn) {
    $isi = (string) @file_get_contents($akar . '/includes/' . $berkas);
    periksa(
        "includes/$berkas menyediakan $fn()",
        preg_match('/function\s+' . $fn . '\s*\(/', $isi) === 1,
        'fungsinya pindah atau hilang'
    );
    periksa(
        "rekrut.php me-require $berkas sendiri",
        strpos($rek, "require_once __DIR__ . '/" . $berkas . "'") !== false,
        'rekrut.php bergantung pada pemanggilnya; sekali dipanggil dari tempat baru, halaman 500'
    );
}
/* app_setting() tidak di-require oleh rekrut.php, jadi pemanggilnya yang
   wajib memuatnya lebih dulu. Di dashboard itu baris 6. */
$isiMailer = (string) @file_get_contents($akar . '/includes/mailer.php');
periksa(
    'includes/mailer.php menyediakan app_setting()',
    preg_match('/function\s+app_setting\s*\(/', $isiMailer) === 1,
    'fungsinya pindah atau hilang'
);
$posMailer = strpos($dash, "require_once __DIR__ . '/includes/mailer.php'");
periksa(
    'dashboard memuat mailer.php sebelum memakai rekrut.php',
    $posMailer !== false && $posReq !== false && $posMailer < $posReq,
    'rekrut.php dipakai sebelum app_setting() tersedia; halaman talent 500'
);

/* ── 6. Kontras kotak hijau di atas latar biru dashboard ───────────────── */

preg_match('/\.dt-body \.alert-lolos\{([^}]*)\}/', $dash, $g);
periksa('aturan .alert-lolos ada', isset($g[1]), 'gayanya belum ditulis');

if (isset($g[1])) {
    $aturan = $g[1];
    preg_match('/background:\s*rgba\((\d+),\s*(\d+),\s*(\d+),\s*([\d.]+)\)/', $aturan, $bg);
    preg_match('/color:\s*(#[0-9A-Fa-f]{3,6})/', $aturan, $fg);
    preg_match('/\.dt-body \.alert-lolos b\{color:\s*(#[0-9A-Fa-f]{3,6})/', $dash, $fb);

    periksa('latar .alert-lolos terbaca', isset($bg[4]));
    periksa('warna teks .alert-lolos terbaca', isset($fg[1]));
    periksa('warna teks tebal .alert-lolos terbaca', isset($fb[1]));

    if (isset($bg[4], $fg[1], $fb[1])) {
        /* Latar dashboard. Diambil dari berkasnya, bukan diketik ulang. */
        $style = (string) @file_get_contents($akar . '/assets/css/style.css');
        $latar = null;
        if (preg_match('/--bg:\s*(#[0-9A-Fa-f]{3,6})/', (string) @file_get_contents($akar . '/includes/header.php'), $lm)) {
            $latar = heks_rgb($lm[1]);
        }
        periksa('latar dashboard terbaca dari berkas', $latar !== null, 'variabel --bg tidak ketemu');

        if ($latar !== null) {
            $padat = timpa([(int) $bg[1], (int) $bg[2], (int) $bg[3]], (float) $bg[4], $latar);
            $kTeks = kontras((array) heks_rgb($fg[1]), $padat);
            $kTebal = kontras((array) heks_rgb($fb[1]), $padat);
            periksa(
                'teks .alert-lolos lolos WCAG AA (>= 4.5:1)',
                $kTeks >= 4.5,
                sprintf('%.2f:1', $kTeks)
            );
            periksa(
                'teks tebal .alert-lolos lolos WCAG AA (>= 4.5:1)',
                $kTebal >= 4.5,
                sprintf('%.2f:1', $kTebal)
            );
        }
        unset($style);
    }
}

/* ── 7. Blok itu benar-benar dijalankan, bukan cuma dibaca ─────────────── */

/*
 * Pemeriksaan 1 sampai 6 membaca berkasnya. Bagian ini menjalankannya:
 * blok cabang diambil apa adanya dari dashboard-talent.php, lalu di-eval
 * dengan variabel yang dikarang untuk tiap keadaan talent. Yang diperiksa
 * teks yang betul-betul keluar.
 *
 * Alasannya: pesan ini cuma muncul untuk talent Batch 2 yang lolos tes dan
 * belum disetujui. Tidak ada akun seperti itu yang bisa saya buka, jadi tanpa
 * bagian ini yang terbukti cuma bentuk kodenya, bukan kalimat yang dibaca
 * orangnya.
 *
 * rekrut_label_waktu() di sini diganti pengganti sederhana supaya yang diuji
 * blok HTML-nya, bukan pemformat tanggalnya (itu sudah diuji di uji-rekrut).
 */

/* Cabang dalam (keadaan slot) punya endif-nya sendiri, jadi endif pertama
   bukan penutup cabang luar. Dicari endif pertama SETELAH baris elseif. */
$posAwal = strpos($dash, '        <?php if ($tesLolos): ?>');
$posElseif = $posAwal !== false ? strpos($dash, '<?php elseif (!$disetujui', $posAwal) : false;
/* Batasi jaraknya. Kalau cabang elseif-nya diubah atau dihapus, strpos()
   menemukan elseif lain jauh di bawah dan potongannya jadi kepanjangan,
   lalu uji di bawah gagal dengan pesan yang menyesatkan (fungsi halaman lain
   yang tidak ada). Lebih baik gagal di sini dengan sebab yang jelas. */
if ($posElseif !== false && $posElseif - (int) $posAwal > 2000) {
    $posElseif = false;
}
periksa(
    'cabang elseif ada tepat setelah blok kabar lolos',
    $posElseif !== false,
    'tidak ketemu dalam 2000 karakter sesudah cabang lolos'
);
$posTutup = $posElseif !== false ? strpos($dash, '<?php endif; ?>', $posElseif) : false;
$blok = $posAwal !== false && $posTutup !== false
    ? substr($dash, $posAwal, $posTutup + strlen('<?php endif; ?>') - $posAwal)
    : '';

periksa('blok cabang bisa diambil utuh dari berkas', $blok !== '');
periksa(
    'blok yang diambil memuat kedua cabang',
    strpos($blok, 'alert-lolos') !== false && strpos($blok, 'Akunmu belum disetujui') !== false,
    'potongannya kurang panjang, hasil uji di bawah tidak berarti'
);

if (!function_exists('e')) {
    function e($t) { return htmlspecialchars((string) $t, ENT_QUOTES, 'UTF-8'); }
}
if (!function_exists('rekrut_label_waktu')) {
    function rekrut_label_waktu(string $waktu, bool $tahun = true): string { return 'WAKTU[' . $waktu . ']'; }
}

/**
 * Menjalankan blok cabang dengan keadaan talent yang ditentukan.
 * @return string HTML yang keluar
 */
function jalankan_blok(string $blok, bool $tesLolos, $tesLolosSlot, bool $disetujui, bool $tesBelumLolos): string
{
    ob_start();
    try {
        eval('?>' . $blok);
    } catch (Throwable $e) {
        ob_end_clean();
        return 'GALAT: ' . $e->getMessage();
    }
    return (string) ob_get_clean();
}

$kasus = [
    'lolos, belum pilih slot' => [
        'arg'  => [true, null, false, false],
        'ada'  => ['alert-lolos', 'lolos tes seleksi', 'Pilih jadwalmu', 'tampil ke customer'],
        'tiada' => ['Akunmu belum disetujui', 'alert-error', 'Interviewmu sudah selesai', 'WAKTU['],
    ],
    'lolos, sudah pilih slot' => [
        'arg'  => [true, ['status' => 'dipesan', 'mulai' => '2026-11-10 14:00:00'], false, false],
        'ada'  => ['alert-lolos', 'lolos tes seleksi', 'WAKTU[2026-11-10 14:00:00]', 'nomor WhatsApp'],
        'tiada' => ['Akunmu belum disetujui', 'Pilih jadwalmu', 'Interviewmu sudah selesai'],
    ],
    'lolos, sudah interview' => [
        'arg'  => [true, ['status' => 'selesai', 'mulai' => '2026-11-01 09:00:00'], false, false],
        'ada'  => ['alert-lolos', 'Interviewmu sudah selesai', 'Keputusan akhir'],
        'tiada' => ['Akunmu belum disetujui', 'Pilih jadwalmu', 'WAKTU['],
    ],
    'belum ikut tes, belum disetujui' => [
        'arg'  => [false, null, false, false],
        'ada'  => ['alert-error', 'Akunmu belum disetujui'],
        'tiada' => ['alert-lolos', 'lolos tes seleksi'],
    ],
    'sudah tidak lolos' => [
        'arg'  => [false, null, false, true],
        'ada'  => [],
        'tiada' => ['alert-lolos', 'Akunmu belum disetujui'],
    ],
    'sudah disetujui' => [
        'arg'  => [false, null, true, false],
        'ada'  => [],
        'tiada' => ['alert-lolos', 'Akunmu belum disetujui'],
    ],
];

if ($blok !== '') {
    foreach ($kasus as $nama => $k) {
        $html = jalankan_blok($blok, ...$k['arg']);
        periksa("[$nama] blok jalan tanpa galat", strpos($html, 'GALAT:') !== 0, $html);
        foreach ($k['ada'] as $cari) {
            periksa("[$nama] memuat \"$cari\"", strpos($html, $cari) !== false, 'tidak ada di keluaran');
        }
        foreach ($k['tiada'] as $cari) {
            periksa("[$nama] tidak memuat \"$cari\"", strpos($html, $cari) === false, 'justru muncul');
        }
        if ($k['ada'] === []) {
            periksa("[$nama] tidak mengeluarkan kotak pesan apa pun", trim(strip_tags($html)) === '', trim(strip_tags($html)));
        }
        /* Tidak boleh ada dua kotak sekaligus. Ini yang paling mahal kalau
           lolos: satu orang membaca kabar lolos dan kabar belum disetujui
           dalam satu layar. */
        periksa(
            "[$nama] paling banyak satu kotak pesan",
            substr_count($html, 'class="alert') <= 1,
            substr_count($html, 'class="alert') . ' kotak'
        );
    }

    /* Pemeriksaan negatif: pastikan alat di atas memang bisa gagal. */
    $palsu = jalankan_blok('<?php if ($tesLolos): ?>kosong<?php endif; ?>', true, null, false, false);
    periksa(
        'alat uji terbukti bisa membedakan blok yang salah',
        strpos($palsu, 'alert-lolos') === false && $palsu === 'kosong',
        'alat ujinya sendiri tidak waras: ' . $palsu
    );
}

/* ── Hasil ─────────────────────────────────────────────────────────────── */

echo "\n";
if ($gagal === []) {
    echo "uji-pesan-lolos: $lulus pemeriksaan, semua lolos\n";
    exit(0);
}
echo 'uji-pesan-lolos: ' . count($gagal) . ' gagal dari ' . ($lulus + count($gagal)) . " pemeriksaan\n\n";
foreach ($gagal as $g2) { echo "  x $g2\n"; }
echo "\n";
exit(1);
