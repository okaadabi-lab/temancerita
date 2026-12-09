<?php
/**
 * uji-tampilan-auth.php
 *
 * Menjaga supaya halaman masuk dan daftar tidak lagi jadi kartu biru tua di
 * atas latar biru tua. Bug aslinya begini:
 *
 *   style.css           .form-card { background: var(--white) }  -> #FFFFFF
 *   header.php (inline) :root { --white: #16357A }               -> biru tua
 *
 * Blok tema biru di header.php dimuat SESUDAH style.css, jadi nilai
 * variabelnya yang menang. Nama --white tidak lagi cocok dengan isinya.
 * Akibatnya kartu formulirnya biru di atas biru dan kotak isiannya pun biru.
 *
 * Empat hal yang diuji, semuanya dibaca dari berkas asli, bukan dari salinan
 * nilai di dalam uji ini:
 *
 *   1. Variabel yang namanya menyesatkan tidak dipakai di jalur .auth-page.
 *   2. Setiap deklarasi !important di blok tema biru yang menyentuh elemen
 *      halaman auth punya pasangan penimpa di tajam.css. tajam.css dimuat
 *      paling akhir, jadi hanya dari sana !important itu bisa dikalahkan.
 *      Ini penjaga utamanya.
 *   3. Pasangan warna teks dan latar di blok .auth-page memenuhi WCAG AA.
 *   4. Tidak ada kalimat halaman auth yang tertinggal tanpa terjemahan EN.
 *
 * Jalankan: php tests/uji-tampilan-auth.php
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

/* ── Alat bantu warna ──────────────────────────────────────────────────── */

function heks_ke_rgb(string $h): ?array
{
    $h = ltrim(trim($h), '#');
    if (preg_match('/^[0-9a-fA-F]{3}$/', $h)) {
        $h = $h[0] . $h[0] . $h[1] . $h[1] . $h[2] . $h[2];
    }
    if (!preg_match('/^[0-9a-fA-F]{6}$/', $h)) { return null; }
    return [hexdec(substr($h, 0, 2)), hexdec(substr($h, 2, 2)), hexdec(substr($h, 4, 2))];
}

/** Luminansi relatif WCAG 2.1. 0 = hitam, 1 = putih. */
function luminansi(array $rgb): float
{
    $k = [];
    foreach ($rgb as $c) {
        $c /= 255;
        $k[] = $c <= 0.03928 ? $c / 12.92 : pow(($c + 0.055) / 1.055, 2.4);
    }
    return 0.2126 * $k[0] + 0.7152 * $k[1] + 0.0722 * $k[2];
}

/** Rasio kontras WCAG. 1 = sama, 21 = hitam vs putih. */
function kontras(string $depan, string $belakang): ?float
{
    $a = heks_ke_rgb($depan);
    $b = heks_ke_rgb($belakang);
    if ($a === null || $b === null) { return null; }
    $la = luminansi($a);
    $lb = luminansi($b);
    return (max($la, $lb) + 0.05) / (min($la, $lb) + 0.05);
}

/* ── Uji 0: alat bantunya sendiri benar ────────────────────────────────────
   Tanpa ini, uji di bawah bisa lulus karena kontras() selalu mengembalikan
   angka besar, bukan karena warnanya memang benar. */

periksa('heks 6 angka terbaca', heks_ke_rgb('#2F62E8') === [47, 98, 232]);
periksa('heks 3 angka terbaca', heks_ke_rgb('#fff') === [255, 255, 255]);
periksa('bukan heks ditolak', heks_ke_rgb('var(--white)') === null);
periksa('hitam vs putih = 21', abs((float) kontras('#000000', '#FFFFFF') - 21.0) < 0.01);
periksa('warna sama = 1', abs((float) kontras('#16357A', '#16357A') - 1.0) < 0.001);
periksa(
    'bug aslinya memang tidak lolos kontras',
    (float) kontras('#16357A', '#0F2D8A') < 1.5,
    'kartu biru di atas latar biru seharusnya kontrasnya hampir 1'
);

/* ── Baca berkas ───────────────────────────────────────────────────────── */

$jalurStyle = $akar . '/assets/css/style.css';
$jalurTajam = $akar . '/assets/css/tajam.css';
$jalurHead  = $akar . '/includes/header.php';

foreach (['style.css' => $jalurStyle, 'tajam.css' => $jalurTajam, 'header.php' => $jalurHead] as $n => $j) {
    periksa("berkas $n ada", is_file($j), $j);
}
if ($gagal !== []) {
    echo "Berkas yang diuji tidak lengkap:\n  " . implode("\n  ", $gagal) . "\n";
    exit(1);
}

$style = (string) file_get_contents($jalurStyle);
$tajam = (string) file_get_contents($jalurTajam);
$head  = (string) file_get_contents($jalurHead);

$blokBiru = '';
if (preg_match('/<style id="blue-theme-permanent">(.*?)<\/style>/s', $head, $m)) {
    $blokBiru = $m[1];
}
periksa('blok tema biru ditemukan di header.php', $blokBiru !== '');

/* ── Uji 1: variabel menyesatkan tidak dipakai di jalur .auth-page ─────── */

$dibelokkan = [];
if (preg_match('/:root\{([^}]*)\}/', $blokBiru, $m)) {
    foreach (explode(';', $m[1]) as $dek) {
        if (preg_match('/--([a-z0-9-]+)\s*:\s*(#[0-9a-fA-F]{3,6})/i', $dek, $d)) {
            $dibelokkan['--' . $d[1]] = $d[2];
        }
    }
}
periksa('daftar variabel yang dibelokkan tidak kosong', count($dibelokkan) > 0);
periksa(
    '--white memang dibelokkan jadi biru tua',
    isset($dibelokkan['--white']) && luminansi((array) heks_ke_rgb($dibelokkan['--white'])) < 0.3,
    'kalau --white dikembalikan ke putih, uji nomor 1 boleh dibuang'
);

/** Buang komentar /* ... *\/ supaya tidak terbaca sebagai pemilih. */
function tanpa_komentar(string $css): string
{
    return (string) preg_replace('#/\*.*?\*/#s', '', $css);
}

function aturan_auth(string $css): array
{
    $css   = tanpa_komentar($css);
    $hasil = [];
    if (preg_match_all('/([^{}]+)\{([^{}]*)\}/', $css, $m, PREG_SET_ORDER)) {
        foreach ($m as $set) {
            $pemilih = trim((string) preg_replace('/\s+/', ' ', $set[1]));
            if (strpos($pemilih, '.auth-page') === false) { continue; }
            $hasil[] = [$pemilih, $set[2]];
        }
    }
    return $hasil;
}

$aturanStyle = aturan_auth($style);
$aturanTajam = aturan_auth($tajam);
$aturanAuth  = array_merge($aturanStyle, $aturanTajam);
periksa('ada aturan .auth-page yang terbaca', count($aturanAuth) >= 20, 'dapat ' . count($aturanAuth));

foreach ($aturanAuth as [$pemilih, $dek]) {
    if (preg_match_all('/var\(\s*(--[a-z0-9-]+)/i', $dek, $mv)) {
        foreach ($mv[1] as $nama) {
            periksa(
                "aturan .auth-page tidak memakai $nama",
                !isset($dibelokkan[$nama]),
                "$pemilih memakai var($nama); tema biru mengisinya "
                    . ($dibelokkan[$nama] ?? '?') . '. Tulis warnanya langsung.'
            );
        }
    }
}

/* ── Uji 2: setiap !important tema biru punya penimpa di tajam.css ─────── */

$halamanAuth = [];
foreach ((array) glob($akar . '/*.php') as $j) {
    $isi = (string) file_get_contents($j);
    if (strpos($isi, 'class="auth-page"') !== false) {
        $halamanAuth[basename($j)] = $isi;
    }
}
periksa('halaman auth ditemukan', count($halamanAuth) >= 4, 'dapat: ' . implode(', ', array_keys($halamanAuth)));

$kelasDipakai = [];
foreach ($halamanAuth as $isi) {
    if (preg_match_all('/class="([^"]*)"/', $isi, $m)) {
        foreach ($m[1] as $daftar) {
            foreach ((array) preg_split('/\s+/', $daftar) as $k) {
                $k = trim((string) $k);
                if ($k === '' || strpos($k, '<?') !== false) { continue; }
                $kelasDipakai[$k] = true;
            }
        }
    }
}
periksa('kelas halaman auth terbaca', count($kelasDipakai) >= 10, 'dapat ' . count($kelasDipakai));
periksa('form-card termasuk', isset($kelasDipakai['form-card']));
periksa('btn-outline termasuk', isset($kelasDipakai['btn-outline']), 'dipakai verify-otp dan forgot-password');

$bahaya = [];
if (preg_match_all('/([^{}]+)\{([^{}]*)\}/', $blokBiru, $m, PREG_SET_ORDER)) {
    foreach ($m as $set) {
        $pemilih = trim((string) preg_replace('/\s+/', ' ', $set[1]));
        if (stripos($set[2], '!important') === false) { continue; }
        $kena = false;
        foreach (explode(',', $pemilih) as $satu) {
            $satu = trim($satu);
            if (preg_match('/^(input|textarea|select|button|::placeholder)/', $satu)) {
                /* radio dan checkbox dikecualikan: aturannya mengembalikan
                   tampilan bawaan, bukan merusaknya. */
                if (strpos($satu, 'radio') !== false || strpos($satu, 'checkbox') !== false) { continue; }
                $kena = true; break;
            }
            if (preg_match('/\.([a-z0-9_-]+)/i', $satu, $k) && isset($kelasDipakai[$k[1]])) {
                $kena = true; break;
            }
        }
        if ($kena) { $bahaya[] = $pemilih; }
    }
}
periksa(
    'ada aturan !important tema biru yang menyentuh halaman auth',
    count($bahaya) >= 2,
    'dapat: ' . implode(' | ', $bahaya)
);

foreach ($bahaya as $pemilih) {
    $kunci = null;
    foreach (explode(',', $pemilih) as $satu) {
        $satu = trim($satu);
        if (preg_match('/\.([a-z0-9_-]+)/i', $satu, $k)) { $kunci = $k[1]; break; }
        if (preg_match('/^(input|textarea|select|button)/', $satu, $k)) { $kunci = $k[1]; break; }
    }
    if ($kunci === null) { continue; }
    /* Dicari aturan per aturan, bukan dengan satu regex besar. Pola
       \.auth-page[^{}]*kunci[^{}]*\{ punya dua kuantor tak terbatas berurutan
       dan bikin backtracking meledak di berkas 1800 baris. */
    $ada = false;
    foreach ($aturanTajam as [$pTajam, $dTajam]) {
        if (strpos($pTajam, $kunci) === false) { continue; }
        if (stripos($dTajam, '!important') === false) { continue; }
        $ada = true;
        break;
    }
    periksa(
        "tajam.css menimpa !important tema biru untuk \"$kunci\"",
        $ada,
        "aturan \"$pemilih\" pakai !important dan dimuat sesudah style.css, "
            . 'jadi penimpanya harus ada di tajam.css'
    );
}

/* ── Uji 3: kontras warna di blok .auth-page ───────────────────────────── */

$latarKartu = null;
foreach ($aturanAuth as [$pemilih, $dek]) {
    if (!preg_match('/\.auth-page \.form-card$/', $pemilih)) { continue; }
    if (preg_match('/background\s*:\s*(#[0-9a-fA-F]{3,6})/', $dek, $mb)) { $latarKartu = $mb[1]; }
}
periksa('latar kartu formulir ditemukan', $latarKartu !== null);
periksa(
    'latar kartu formulir terang',
    $latarKartu !== null && luminansi((array) heks_ke_rgb($latarKartu)) > 0.7,
    'dapat ' . var_export($latarKartu, true)
);
periksa(
    'kartu jelas terpisah dari latar halaman',
    $latarKartu !== null && (float) kontras($latarKartu, '#0F2D8A') >= 4.5,
    'rasio ' . ($latarKartu !== null ? round((float) kontras($latarKartu, '#0F2D8A'), 2) : '?')
);

$dicek = 0;
foreach ($aturanAuth as [$pemilih, $dek]) {
    if (!preg_match('/(?<![a-z-])color\s*:\s*(#[0-9a-fA-F]{3,6})/i', $dek, $mc)) { continue; }
    $depan    = $mc[1];
    $belakang = $latarKartu;
    if (preg_match('/background(?:-color)?\s*:\s*(#[0-9a-fA-F]{3,6})/i', $dek, $mb)) { $belakang = $mb[1]; }
    if ($belakang === null) { continue; }

    $ukuran = 15.0;
    if (preg_match('/font-size\s*:\s*([0-9.]+)px/', $dek, $mf)) { $ukuran = (float) $mf[1]; }
    $tebal = (bool) preg_match('/font-weight\s*:\s*(?:[6-9]00|bold)/', $dek);
    $batas = ($ukuran >= 24 || ($ukuran >= 18.66 && $tebal)) ? 3.0 : 4.5;

    $r = kontras($depan, $belakang);
    if ($r === null) { continue; }
    $dicek++;
    periksa(
        "kontras $pemilih",
        $r >= $batas,
        sprintf('%s di atas %s = %.2f, minimal %.1f', $depan, $belakang, $r, $batas)
    );
}
periksa('ada pasangan warna yang diuji kontrasnya', $dicek >= 8, "dapat $dicek");

/* ── Uji 4: terjemahan EN halaman auth tidak ada yang tertinggal ────────── */

$kamus = require $akar . '/includes/bahasa/en.php';
periksa('kamus EN punya bagian umum', isset($kamus['umum']) && is_array($kamus['umum']));
$umum = $kamus['umum'] ?? [];

/* Kata Indonesia yang jelas. Dipakai untuk memilih kalimat mana yang perlu
   punya terjemahan; nama merek, angka dan istilah Inggris tidak ikut. */
$kataIndonesia = '/\b(kamu|akun|sandi|kode|kodenya|talent|talentnya|mendaftar|profil|profilmu|'
    . 'daftar|masuk|pesan|layanan|halaman|depan|lupa|tamu|kirim|ulang|nama|lengkap|nomor|'
    . 'alamat|pilih|wajib|sudah|belum|jenis|kelamin|tarif|minimal|angka|tanpa|klik|untuk|'
    . 'upload|wajah|maks|menit|kotak|folder|berlaku|masukkan|mengirim)\b/iu';

/* Hanya halaman yang memang punya versi Inggris yang diperiksa. Halaman yang
   sengaja Indonesia saja (dashboard talent, tes seleksi) tidak dihitung
   bocor. Daftarnya dibaca dari includes/bahasa.php, bukan ditulis tangan. */
$daftarEn = [];
$bahasaSrc = (string) file_get_contents($akar . '/includes/bahasa.php');
if (preg_match('/const BAHASA_HALAMAN_EN = \[(.*?)\];/s', $bahasaSrc, $m)) {
    preg_match_all("/'([^']+\.php)'/", $m[1], $mm);
    $daftarEn = $mm[1];
}
periksa('daftar halaman ber-EN terbaca', count($daftarEn) >= 10, 'dapat ' . count($daftarEn));
periksa('masuk.php punya versi EN', in_array('masuk.php', $daftarEn, true));

/* Kalimat yang diperiksa bukan cuma teks antar tag. Bug 30 Okt lolos karena
   "Sandi *" cuma 7 huruf dan "Sandi kamu" ada di atribut placeholder, bukan
   di antara tag. Jadi batas panjangnya diturunkan ke 3 dan atribut yang
   tampil ke pengguna ikut diperiksa. */
$tertinggal = [];
foreach ($halamanAuth as $nama => $isi) {
    if (!in_array($nama, $daftarEn, true)) { continue; }

    $calon = [];
    if (preg_match_all('/>([^<>{}]{3,200})</', $isi, $m)) { $calon = $m[1]; }
    foreach (['placeholder', 'title', 'aria-label'] as $atr) {
        if (preg_match_all('/' . $atr . '="([^"]{3,160})"/', $isi, $m)) {
            $calon = array_merge($calon, $m[1]);
        }
    }
    if (preg_match_all('/value="([^"]{3,80})"/', $isi, $m)) {
        $calon = array_merge($calon, $m[1]);
    }

    foreach ($calon as $teks) {
        $teks = trim((string) preg_replace('/\s+/', ' ', $teks));
        if ($teks === '' || strpos($teks, '<?') !== false || strpos($teks, '?>') !== false) { continue; }
        if (!preg_match($kataIndonesia, $teks)) { continue; }
        if (!isset($umum[$teks])) { $tertinggal[] = "$nama :: $teks"; }
    }
}
$tertinggal = array_values(array_unique($tertinggal));
periksa(
    'semua kalimat halaman auth ber-EN ada terjemahannya',
    $tertinggal === [],
    count($tertinggal) . " tertinggal:\n      " . implode("\n      ", $tertinggal)
);

$sembilan = [
    'Masuk pakai email dan sandi kamu seperti biasa.',
    'Mau pesan cepat tanpa akun? Pilih talentnya di',
    ', lalu pesan sebagai tamu.',
    'Jadi Talent TemanCerita 🌟',
    'Isi profil kamu. Setelah diverifikasi tim kami, profilmu akan tampil di halaman utama.',
    'Kamu mendaftar untuk layanan apa? *',
    'Daftar Jadi Talent',
    'Sudah punya akun talent?',
    '. Masukkan kodenya di bawah untuk mengaktifkan akun.',
];
foreach ($sembilan as $s) {
    $t = $umum[$s] ?? null;
    periksa('terjemahan EN ada: ' . mb_substr($s, 0, 36), $t !== null, 'kunci tidak ada di kamus');
    if ($t !== null) {
        periksa(
            'terjemahan EN bukan Indonesia: ' . mb_substr($s, 0, 36),
            !preg_match('/\b(kamu|sandi|akun|daftar|profil|tamu|layanan|mendaftar)\b/i', $t),
            "dapat: $t"
        );
    }
}

/* ── Uji 5: kontras seluruh situs, bukan cuma halaman auth ────────────────
   Hasil audit 30 Okt 2026 di browser menemukan enam pasangan warna yang
   gagal WCAG AA. Perbaikannya ada di tajam.css. Yang diuji di sini bukan
   "apakah ada aturannya", tapi "apakah angkanya benar-benar lolos", dengan
   membaca nilainya dari tajam.css lalu menghitung rasionya. Jadi kalau
   suatu hari --blue dikembalikan ke warna yang lebih muda, uji ini gagal.
   ───────────────────────────────────────────────────────────────────────── */

$tajamBersih = tanpa_komentar($tajam);

/* Biru tombol: tulisannya putih, jadi birunya harus cukup pekat. */
$biruTombol = null;
if (preg_match('/:root\s*\{[^{}]*--blue\s*:\s*(#[0-9a-fA-F]{3,6})/', $tajamBersih, $m)) {
    $biruTombol = $m[1];
}
periksa('--blue disetel ulang di tajam.css', $biruTombol !== null);
periksa(
    'putih di atas biru tombol lolos AA',
    $biruTombol !== null && (float) kontras('#FFFFFF', $biruTombol) >= 4.5,
    'biru ' . var_export($biruTombol, true) . ', rasio '
        . ($biruTombol !== null ? round((float) kontras('#FFFFFF', $biruTombol), 2) : '?')
);
periksa(
    'biru lama #4A7FD8 memang tidak lolos',
    (float) kontras('#FFFFFF', '#4A7FD8') < 4.5,
    'kalau ini lolos, perbaikan nomor 1 tidak perlu lagi'
);

/* Teks aksen di atas latar biru tua. Dua latar yang dipakai situs:
   kartu #16357A dan latar halaman #0F2D8A. */
$aksen = null;
if (preg_match('/\.sec-label[^{}]{0,200}\{[^{}]*color\s*:\s*(#[0-9a-fA-F]{3,6})/s', $tajamBersih, $m)) {
    $aksen = $m[1];
}
periksa('warna aksen .sec-label ada di tajam.css', $aksen !== null);
foreach (['kartu #16357A' => '#16357A', 'latar #0F2D8A' => '#0F2D8A'] as $label => $latar) {
    periksa(
        "aksen lolos AA di atas $label",
        $aksen !== null && (float) kontras($aksen, $latar) >= 4.5,
        ($aksen ?? '?') . ' rasio ' . ($aksen !== null ? round((float) kontras($aksen, $latar), 2) : '?')
    );
}
periksa(
    'aksen tidak ikut --blue yang sudah dipekatkan',
    $aksen !== null && $biruTombol !== null && strcasecmp($aksen, $biruTombol) !== 0,
    'di latar gelap aksen harus lebih terang, bukan lebih gelap'
);

/* Footer: warnanya putih transparan di atas #0A1F5F. Alpha-nya dibaca dari
   berkas, lalu dihitung hasil campurannya. */
function campur_putih(float $alpha, string $latar): string
{
    $b = heks_ke_rgb($latar);
    $h = '#';
    foreach ($b as $c) {
        $h .= str_pad(dechex((int) round(255 * $alpha + $c * (1 - $alpha))), 2, '0', STR_PAD_LEFT);
    }
    return $h;
}

periksa('campur_putih benar: alpha 1 jadi putih', strtoupper(campur_putih(1.0, '#0A1F5F')) === '#FFFFFF');
periksa('campur_putih benar: alpha 0 jadi latar', strtoupper(campur_putih(0.0, '#0A1F5F')) === '#0A1F5F');

$alphaFooter = [];
foreach (['.footer-bottom', '.footer-links h4'] as $sel) {
    if (preg_match('/' . preg_quote($sel, '/') . '[^{}]{0,120}\{[^{}]*color\s*:\s*rgba\(\s*255,\s*255,\s*255,\s*([0-9.]+)\s*\)/s', $tajamBersih, $m)) {
        $alphaFooter[$sel] = (float) $m[1];
    }
}
periksa('alpha footer terbaca dari tajam.css', count($alphaFooter) === 2, 'dapat: ' . json_encode($alphaFooter));
foreach ($alphaFooter as $sel => $a) {
    $warna = campur_putih($a, '#0A1F5F');
    periksa(
        "footer $sel lolos AA",
        (float) kontras($warna, '#0A1F5F') >= 4.5,
        sprintf('alpha %.2f jadi %s, rasio %.2f', $a, $warna, (float) kontras($warna, '#0A1F5F'))
    );
}
periksa(
    'alpha footer lama .3 memang tidak lolos',
    (float) kontras(campur_putih(0.3, '#0A1F5F'), '#0A1F5F') < 4.5
);

/* Tulisan tombol utama tidak boleh dibiarkan terwarisi dari induknya.
   Di .ajakan tombolnya tadinya biru muda di atas biru (1.94:1). */
periksa(
    'tombol utama punya warna tulisan sendiri dengan kekhususan cukup',
    (bool) preg_match('/\.btn\.btn-primary\b/', $tajamBersih),
    'butuh pemilih .btn.btn-primary (dua kelas) supaya menang dari .ajakan p a'
);
periksa(
    'tombol di menu garis tiga juga ditangani',
    (bool) preg_match('/\.mobile-menu \.btn\.btn-primary/', $tajamBersih)
);

/* ── Uji 6: pasangan warna di SEMUA berkas CSS, bukan cuma .auth-page ─────
   Audit 30 Okt menemukan sisa pelanggaran di beranda.css, berkas yang dimuat
   paling akhir (lewat $page_css) sehingga menimpa tajam.css. Penyebabnya
   warna biru lama ditulis langsung, bukan lewat variabel.

   Yang diuji: setiap aturan CSS yang menetapkan warna tulisan DAN warna latar
   sekaligus, keduanya dalam heksa. Itu satu-satunya kasus yang bisa dihitung
   dengan pasti tanpa menjalankan browser. Aturan yang hanya menetapkan salah
   satunya dilewati, karena latar sebenarnya baru ketahuan saat dirender, dan
   itu sudah dicek lewat audit browser.
   ───────────────────────────────────────────────────────────────────────── */

$berkasCss = glob($akar . '/assets/css/*.css');
periksa('berkas CSS ditemukan', count($berkasCss) >= 4, 'dapat ' . count($berkasCss));

$diperiksa = 0;
foreach ($berkasCss as $jalur) {
    $nama = basename($jalur);
    $isi  = tanpa_komentar((string) file_get_contents($jalur));
    if (!preg_match_all('/([^{}]+)\{([^{}]*)\}/', $isi, $m, PREG_SET_ORDER)) { continue; }

    foreach ($m as $set) {
        $pemilih = trim((string) preg_replace('/\s+/', ' ', $set[1]));
        $dek     = $set[2];
        if ($pemilih === '' || $pemilih[0] === '@') { continue; }

        if (!preg_match('/(?<![a-z-])color\s*:\s*(#[0-9a-fA-F]{3,6})/i', $dek, $mc)) { continue; }
        if (!preg_match('/background(?:-color)?\s*:\s*(#[0-9a-fA-F]{3,6})\s*[;}]?/i', $dek, $mb)) { continue; }

        $r = kontras($mc[1], $mb[1]);
        if ($r === null) { continue; }

        $ukuran = 15.0;
        if (preg_match('/font-size\s*:\s*([0-9.]+)px/', $dek, $mf)) { $ukuran = (float) $mf[1]; }
        $tebal = (bool) preg_match('/font-weight\s*:\s*(?:[6-9]00|bold)/', $dek);
        $batas = ($ukuran >= 24 || ($ukuran >= 18.66 && $tebal)) ? 3.0 : 4.5;

        $diperiksa++;
        periksa(
            "kontras [$nama] $pemilih",
            $r >= $batas,
            sprintf('%s di atas %s = %.2f, minimal %.1f', $mc[1], $mb[1], $r, $batas)
        );
    }
}
periksa('ada aturan yang punya warna tulisan dan latar sekaligus', $diperiksa >= 10, "dapat $diperiksa");

/* Biru lama tidak boleh lagi jadi latar bagi tulisan putih di mana pun. */
$biruLama = [];
foreach ($berkasCss as $jalur) {
    $isi = tanpa_komentar((string) file_get_contents($jalur));
    if (preg_match_all('/([^{}]+)\{([^{}]*)\}/', $isi, $m, PREG_SET_ORDER)) {
        foreach ($m as $set) {
            $dek = $set[2];
            $putih = (bool) preg_match('/(?<![a-z-])color\s*:\s*(#FFF(?:FFF)?|#fff(?:fff)?)\b/', $dek);
            $biru  = (bool) preg_match('/background(?:-color)?\s*:\s*#4A7FD8/i', $dek);
            if ($putih && $biru) {
                $biruLama[] = basename($jalur) . ' :: ' . trim((string) preg_replace('/\s+/', ' ', $set[1]));
            }
        }
    }
}
periksa(
    'tidak ada lagi tulisan putih di atas biru lama #4A7FD8',
    $biruLama === [],
    implode(' | ', $biruLama)
);

/* ── Hasil ─────────────────────────────────────────────────────────────── */

echo "\n";
if ($gagal === []) {
    echo "uji-tampilan-auth: $lulus pemeriksaan, semua lolos\n";
    exit(0);
}
echo 'uji-tampilan-auth: ' . count($gagal) . ' gagal dari ' . ($lulus + count($gagal)) . " pemeriksaan\n\n";
foreach ($gagal as $g) { echo "  x $g\n"; }
echo "\n";
exit(1);
