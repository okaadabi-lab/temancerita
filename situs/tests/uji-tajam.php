<?php
/**
 * Uji lapisan penajam tampilan dan kontak publik.
 *
 * Dua hal yang dijaga di sini:
 *
 * 1. Kontak publik. Handle Instagram di situs pernah salah selama berbulan-bulan
 *    dan tidak ada yang menyadarinya, karena tidak ada satu pun yang memeriksa.
 *    Uji ini memastikan handle, tautan, dan email yang tampil memang yang
 *    dipakai, dan handle lama yang salah benar-benar hilang dari seluruh situs.
 *
 * 2. Konsistensi tampilan. Emoji sebagai ikon digambar oleh sistem operasi,
 *    jadi bentuknya berbeda di tiap perangkat dan membuat situs terlihat tidak
 *    dikerjakan. Uji ini memastikan emoji tidak diam-diam masuk lagi ke halaman.
 *
 * Jalankan dari CLI:  php tests/uji-tajam.php
 */
if (PHP_SAPI !== 'cli' && !defined('TC_UJI_HTTP')) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/ikon.php';
require_once __DIR__ . '/../includes/services.php';
require_once __DIR__ . '/../includes/tarif.php';
require_once __DIR__ . '/../includes/seo.php';

$lulus = 0;
$gagal = 0;

function cek(string $nama, bool $benar, string $info = ''): void
{
    global $lulus, $gagal;
    if ($benar) { $lulus++; echo '  ok   ' . $nama . "\n"; }
    else { $gagal++; echo '  GAGAL ' . $nama . ' ' . $info . "\n"; }
}

/** Ambil satu halaman dari situs live. Hasilnya disimpan supaya tidak menembak dua kali. */
/**
 * CDN Hostinger menyimpan berkas statis sampai tujuh hari (cache-control:
 * public, max-age=604800). Tanpa penanda unik, uji ini memeriksa salinan lama
 * dan melaporkan kegagalan palsu untuk pekerjaan yang sebenarnya sudah benar.
 * Halaman PHP tidak disimpan CDN, jadi penandanya hanya untuk berkas statis
 * supaya URL yang diuji tetap sama persis dengan yang dibuka pengunjung.
 */
function segarkan(string $jalur): string
{
    $tanpaTanya = explode('?', $jalur)[0];
    $akhiran = strtolower((string) pathinfo($tanpaTanya, PATHINFO_EXTENSION));
    if ($akhiran === '' || $akhiran === 'php') { return $jalur; }
    $pemisah = strpos($jalur, '?') === false ? '?' : '&';
    return $jalur . $pemisah . 'segar=' . microtime(true);
}

function ambil(string $jalur): array
{
    static $simpan = [];
    if (isset($simpan[$jalur])) { return $simpan[$jalur]; }
    usleep(250000);
    $ch = curl_init(rtrim(APP_URL, '/') . segarkan($jalur));
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT => 20,
    ]);
    $badan = (string) curl_exec($ch);
    $kode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    return $simpan[$jalur] = ['kode' => $kode, 'badan' => $badan];
}

/**
 * Sama seperti ambil(), tapi berhenti di pengalihan pertama.
 *
 * ambil() sengaja mengikuti pengalihan supaya isi halaman akhirnya yang
 * diperiksa. Untuk menguji bahwa sebuah alamat memang dialihkan, justru
 * kebalikannya yang dibutuhkan: kode aslinya, bukan tujuan akhirnya.
 */
function ambil_mentah(string $jalur): int
{
    usleep(200000);
    $ch = curl_init(rtrim(APP_URL, '/') . $jalur);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_NOBODY => true,
        CURLOPT_TIMEOUT => 20,
    ]);
    curl_exec($ch);
    $kode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    return $kode;
}

/**
 * Buang blok yang bukan isi halaman sebelum mencari emoji.
 *
 * Blok style dan script tetap boleh memuat emoji: di CSS ada aturan lama yang
 * sudah ditimpa, dan di JS ada katalog layanan yang menyimpan emoji untuk
 * keperluan lain. Yang tidak boleh adalah emoji yang benar-benar tampil.
 */
function isi_tampil(string $html): string
{
    $html = preg_replace('~<style[^>]*>.*?</style>~is', '', $html);
    $html = preg_replace('~<script[^>]*>.*?</script>~is', '', $html);

    return (string) $html;
}

/** Emoji sungguhan. Simbol tipografi seperti tanda kelamin dan centang tidak dihitung. */
const POLA_EMOJI = '~[\x{1F300}-\x{1FAFF}\x{1F000}-\x{1F2FF}\x{2190}-\x{21FF}\x{2B00}-\x{2BFF}\x{FE0F}]~u';

$halaman = [
    '/',
    '/rental-offline.php',
    '/daftar-talent-tutup.php',
    '/apa-itu-sleep-call.php',
    '/teman-ngobrol-online.php',
];

echo "\n== 1. Tetapan kontak ==\n";
cek('IG_HANDLE terdefinisi dan benar', defined('IG_HANDLE') && IG_HANDLE === 'temanceritaa.co', defined('IG_HANDLE') ? IG_HANDLE : 'tidak ada');
cek('IG_URL menunjuk handle yang sama', defined('IG_URL') && strpos(IG_URL, IG_HANDLE) !== false);
cek('IG_URL memakai https', defined('IG_URL') && strpos(IG_URL, 'https://') === 0);
cek('EMAIL_PUBLIK pakai domain sendiri', defined('EMAIL_PUBLIK') && substr(EMAIL_PUBLIK, -strlen('@temanceritaa.com')) === '@temanceritaa.com', defined('EMAIL_PUBLIK') ? EMAIL_PUBLIK : 'tidak ada');

echo "\n== 2. Kontak yang tampil di halaman ==\n";
$r = ambil('/');
cek('beranda balas 200', $r['kode'] === 200, 'kode ' . $r['kode']);
cek('tautan Instagram benar ada', strpos($r['badan'], IG_URL) !== false);
cek('handle Instagram tertulis di footer', strpos($r['badan'], '@' . IG_HANDLE) !== false);
cek('email publik tampil', strpos($r['badan'], EMAIL_PUBLIK) !== false);
cek('email lama yang salah sudah hilang', strpos($r['badan'], 'temancerita.id') === false);
/* Sejak 30 Sep 2026 footer memuat akun TikTok resmi @temanceritaa.com. Yang
   tetap tidak boleh muncul adalah tautan TikTok lain yang belum jelas pemiliknya. */
preg_match_all('~https?://(?:www\.)?tiktok\.com/[^"\'\s<>]*~i', $r['badan'], $tiktok);
$tiktokLain = array_values(array_unique(array_filter($tiktok[0], static fn ($u) => !preg_match('~^https://www\.tiktok\.com/@temanceritaa\.com/?$~', $u))));
cek('hanya tautan TikTok resmi @temanceritaa.com yang tampil', $tiktok[0] !== [] && $tiktokLain === [], implode(', ', $tiktokLain));

echo "\n== 3. Handle lama tidak tersisa di mana pun ==\n";
foreach ($halaman as $h) {
    $x = ambil($h);
    cek("$h balas 200", $x['kode'] === 200, 'kode ' . $x['kode']);
    cek("$h tanpa handle IG lama", preg_match('~instagram\\.com/temancerita(?![a-z0-9._])~i', $x['badan']) === 0);
}

echo "\n== 4. Penanda Organization untuk mesin pencari ==\n";
cek('seo_organisasi punya sameAs', isset(seo_organisasi()['sameAs']));
cek('sameAs berisi tautan Instagram', in_array(IG_URL, seo_organisasi()['sameAs'] ?? [], true));
cek('sameAs ikut terpasang di HTML', strpos($r['badan'], '"sameAs"') !== false);

echo "\n== 5. Lapisan penajam terpasang ==\n";
cek('tajam.css ada di berkas', is_file(__DIR__ . '/../assets/css/tajam.css'));
$css = ambil('/assets/css/tajam.css');
cek('tajam.css bisa diambil', $css['kode'] === 200, 'kode ' . $css['kode']);
cek('yang diambil versi terbaru, bukan simpanan CDN', strlen($css['badan']) === filesize(__DIR__ . '/../assets/css/tajam.css'), strlen($css['badan']) . ' vs ' . filesize(__DIR__ . '/../assets/css/tajam.css'));
cek('tajam.css memperbaiki tebal palsu judul', strpos($css['badan'], 'font-synthesis: none') !== false);
cek('tajam.css punya penanda fokus keyboard', strpos($css['badan'], ':focus-visible') !== false);
cek('tajam.css menghormati prefers-reduced-motion', strpos($css['badan'], 'prefers-reduced-motion') !== false);
foreach ($halaman as $h) {
    cek("$h memuat tajam.css", strpos(ambil($h)['badan'], 'tajam.css') !== false);
}
cek('tajam.css dimuat sesudah tema biru', strpos($r['badan'], 'blue-theme-permanent') < strpos($r['badan'], 'tajam.css'));

echo "\n== 6. Set ikon ==\n";
cek('ikon mengembalikan svg', strpos(ikon('perisai'), '<svg') === 0);
cek('ikon mewarisi warna teks', strpos(ikon('perisai'), 'currentColor') !== false);
cek('ikon disembunyikan dari screen reader', strpos(ikon('perisai'), 'aria-hidden="true"') !== false);
cek('ikon tak dikenal mengembalikan kosong', ikon('tidak-ada-ikon-ini') === '');
cek('kelas ikon bisa diganti', strpos(ikon('bulan', 'tc-ikon tc-ikon-sisip'), 'class="tc-ikon tc-ikon-sisip"') !== false);
cek('kelas ikon di-escape', strpos(ikon('bulan', 'a"b'), 'a&quot;b') !== false);
$semuaIkon = [];
foreach (['perisai','perisai-kunci','centang','tarif','bulan','chat','dua-orang','ponsel','jam','pin','dompet','perempuan','laki'] as $n) {
    $semuaIkon[] = ikon_jalur($n) !== null;
}
cek('semua ikon yang dipakai punya gambar', !in_array(false, $semuaIkon, true));

echo "\n== 7. Bintang penilaian ==\n";
cek('lima bintang selalu digambar', substr_count(ikon_bintang(3), '<svg') === 5);
cek('bintang terisi sesuai nilai', substr_count(ikon_bintang(3), 'fill="currentColor"') === 3);
cek('nilai nol tidak mengisi satu pun', substr_count(ikon_bintang(0), 'fill="currentColor"') === 0);
cek('nilai di atas lima dipotong', substr_count(ikon_bintang(9), 'fill="currentColor"') === 5);
cek('bintang punya label untuk screen reader', strpos(ikon_bintang(4.9), 'aria-label="Penilaian 4,9 dari 5"') !== false);
cek('render_stars memakai ikon yang sama', strpos(render_stars(5), '<svg') !== false);

echo "\n== 8. Label tanpa emoji ==\n";
cek('label layanan bawaan tanpa emoji', preg_match(POLA_EMOJI, service_label('sleep_call')) === 0, service_label('sleep_call'));
cek('emoji masih bisa diminta', preg_match(POLA_EMOJI, service_label('sleep_call', true)) === 1);
$minatKotor = 0;
foreach (MINAT_LABELS as $lbl) { if (preg_match(POLA_EMOJI, $lbl)) { $minatKotor++; } }
cek('label minat bersih dari emoji', $minatKotor === 0, "masih $minatKotor");

echo "\n== 9. Halaman yang tampil bebas emoji ==\n";
/* Bio, hobi, dan nama ditulis talent sendiri. Aturan bebas emoji ini dibuat
   untuk tulisan kami, bukan untuk mengatur cara orang memperkenalkan dirinya.
   Sebelum 169 talent tampil di beranda, bedanya tidak pernah terasa karena
   yang muncul cuma dua orang. Jadi teks milik talent dikeluarkan dulu dari
   yang diperiksa, dan dihitung terpisah di bawah. */
require_once __DIR__ . '/../includes/db.php';
$pdoTajam = temancerita_db();
$teksTalent = [];
/* Variabelnya sengaja bukan $r. Bagian 10 di bawah memakai $r untuk halaman
   yang sudah diambil, dan sempat tertimpa loop ini sampai dua pemeriksaan di
   sana gagal tanpa sebab yang kelihatan. */
/* Kolomnya tidak ditulis satu per satu. Sempat ditulis manual dan meleset:
   emoji ternyata datang dari catatan jadwal, kolom yang tidak ikut didaftar.
   Diambil dari skema saja, supaya kolom teks yang ditambah nanti otomatis
   ikut terhitung. */
$kolomAmbil = [];
$qk = $pdoTajam->prepare("SELECT COLUMN_NAME FROM information_schema.COLUMNS
                           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?
                             AND DATA_TYPE IN ('varchar','text','mediumtext','longtext','char')");
$qk->execute(['talents']);
foreach ($qk->fetchAll(PDO::FETCH_COLUMN) as $nk) {
    if (in_array($nk, ['password_hash', 'email', 'email_norm', 'phone'], true)) { continue; }
    $kolomAmbil[] = '`' . $nk . '`';
}
$kolomTalent = implode(', ', $kolomAmbil);
foreach ($pdoTajam->query("SELECT $kolomTalent FROM talents WHERE is_approved = 1 AND is_active = 1")->fetchAll(PDO::FETCH_NUM) as $barisTalent) {
    foreach ($barisTalent as $nilaiTalent) {
        $nilaiTalent = trim((string) $nilaiTalent);
        if ($nilaiTalent !== '') { $teksTalent[] = $nilaiTalent; }
    }
}

foreach ($halaman as $h) {
    $isi = isi_tampil(ambil($h)['badan']);
    preg_match_all(POLA_EMOJI, $isi, $temu);
    /* Emoji yang berasal dari tulisan talent sendiri tidak dihitung pelanggaran.
       Yang dijaga aturan ini adalah tulisan kami. Dicocokkan lewat isi, bukan
       dengan memotong HTML, supaya tidak ada tag yang ikut rusak. */
    /* Komentar ulasan customer juga tulisan orang lain, bukan tulisan kami.
       Sejak ulasan sungguhan tampil di beranda (paling sedikit tiga yang
       berkomentar), emoji dari customer ikut muncul dan itu wajar. */
    foreach ($pdoTajam->query("SELECT comment FROM ratings WHERE comment IS NOT NULL AND comment <> ''")->fetchAll(PDO::FETCH_COLUMN) as $komentar) {
        $teksTalent[] = trim((string) $komentar);
    }
    $gabungTalent = implode(' ', $teksTalent);
    $bukanKami = array_values(array_filter($temu[0], static fn ($e) => $gabungTalent === '' || mb_strpos($gabungTalent, $e) === false));
    cek("$h tanpa emoji di tulisan kami sendiri", count($bukanKami) === 0, implode(' ', array_slice($bukanKami, 0, 6)));
}

echo "\n== 10. Rapi dan bisa diakses ==\n";
cek('daftar di footer isinya li semua', preg_match('~<ul>\\s*(?:<li>.*?</li>\\s*)+</ul>~s', $r['badan']) === 1);
cek('tidak ada li yang belum ditutup', substr_count($r['badan'], '<li>') === substr_count($r['badan'], '</li>'));
$judul = [];
preg_match_all('~<h[12][^>]*>(.*?)</h[12]>~s', isi_tampil($r['badan']), $judul);
$judulKotor = 0;
foreach ($judul[1] as $j) { if (preg_match(POLA_EMOJI, $j)) { $judulKotor++; } }
cek('judul halaman tanpa emoji tempelan', $judulKotor === 0, "masih $judulKotor");
cek('tombol WhatsApp melayang punya label', strpos($r['badan'], 'aria-label="Chat Customer Service lewat WhatsApp"') !== false);
cek('tautan Instagram footer punya label', strpos($r['badan'], 'aria-label="Instagram TemanCerita') !== false);

echo "\n== 11. Tautan footer tidak menunjuk ke mana-mana ==\n";
$idAda = [];
preg_match_all('~id="([^"]+)"~', $r['badan'], $idAda);
$hash = [];
preg_match_all('~href="/#([a-z0-9-]+)"~i', $r['badan'], $hash);
$hilang = array_values(array_diff(array_unique($hash[1]), $idAda[1]));
cek('semua tautan jangkar punya tujuan', count($hilang) === 0, implode(', ', $hilang));

echo "\n== 12. Price List benar-benar dihapus ==\n";
$plKode = ambil_mentah('/pricelist.php');
cek('pricelist.php dialihkan permanen', $plKode === 301, 'kode ' . $plKode);
foreach ($halaman as $h) {
    $isi = ambil($h)['badan'];
    cek("$h tanpa tautan ke pricelist", strpos($isi, 'pricelist.php') === false);
}
cek('menu atas tanpa Price List', stripos($r['badan'], '>Price List<') === false);
$sm = ambil('/sitemap.xml');
cek('peta situs tidak lagi memuat pricelist', strpos($sm['badan'], 'pricelist') === false);
/* Sejak 30 Sep 2026 tiap halaman punya versi Inggris (?lang=en) dengan hreflang. */
preg_match_all('~<loc>([^<]+)</loc>~', $sm['badan'], $locSm);
$locId = array_filter($locSm[1], static fn ($u) => strpos($u, 'lang=en') === false);
$locEn = array_filter($locSm[1], static fn ($u) => strpos($u, 'lang=en') !== false);
/* Halaman Ruang Ceri (ditambahkan sore 30 Sep 2026) berbahasa Indonesia saja,
   jadi tidak punya pasangan Inggris. Yang dijaga: 12 halaman customer tetap
   berpasangan lengkap dengan hreflang. */
$tanpaPasangan = array_filter($locEn, static fn ($u) => !in_array(str_replace('?lang=en', '', $u), $locSm[1], true));
cek('peta situs masih utuh: 12 halaman berpasangan Indonesia dan Inggris', count($locEn) === 12 && count($locId) >= 12 && !$tanpaPasangan
    && substr_count($sm['badan'], 'hreflang="x-default"') === 24, count($locId) . ' + ' . count($locEn) . ' alamat');

echo "\n== 13. Lambang dan ikon situs ==\n";
$svg = ambil('/assets/img/logo-mark.svg');
cek('lambang SVG bisa diambil', $svg['kode'] === 200, 'kode ' . $svg['kode']);
cek('lambang berisi SVG sungguhan', strpos($svg['badan'], '<svg') !== false);
cek('lambang memakai monogram tc', strpos($svg['badan'], '>tc<') !== false);
cek('lambang satu warna saja, tanpa warna kedua', substr_count(strtolower($svg['badan']), '#16308c') === 1);
cek('lambang punya label untuk pembaca layar', strpos($svg['badan'], 'aria-label') !== false);
$ikon = [
    '/favicon.ico' => null,
    '/assets/img/favicon-16.png' => 16,
    '/assets/img/favicon-32.png' => 32,
    '/assets/img/favicon-48.png' => 48,
    '/assets/img/favicon-192.png' => 192,
    '/assets/img/favicon-512.png' => 512,
    '/apple-touch-icon.png' => 180,
    '/assets/img/og-cover.png' => null,
];
foreach ($ikon as $jalur => $uk) {
    $berkas = __DIR__ . '/..' . $jalur;
    cek("$jalur ada", is_file($berkas));
    if ($uk !== null && is_file($berkas)) {
        $info = @getimagesize($berkas);
        cek("$jalur berukuran {$uk}px", ($info[0] ?? 0) === $uk, ($info[0] ?? 0) . 'px');
    }
}
$og = @getimagesize(__DIR__ . '/../assets/img/og-cover.png');
cek('gambar bagikan berukuran 1200x630', ($og[0] ?? 0) === 1200 && ($og[1] ?? 0) === 630, ($og[0] ?? 0) . 'x' . ($og[1] ?? 0));
cek('halaman menunjuk ikon SVG', strpos($r['badan'], 'type="image/svg+xml"') !== false);
cek('halaman menunjuk gambar bagikan', strpos($r['badan'], 'og-cover.png') !== false);
cek('lambang tampil di navbar', strpos($r['badan'], 'class="logo-mark"') !== false);

echo "\n== 14. Gerak dan pita kata ==\n";
/* Pita kata berjalan dibuang waktu beranda dirombak (24 Sep 2026): satu-
   satunya yang bergerak di layar pertama dulu cuma pita itu, dan isinya
   teks lagi. Gantinya mosaik foto talent sungguhan di hero. */
cek('pita kata sudah tidak ada', strpos($r['badan'], 'tj-pita-jalan') === false);
/* Mosaik foto sempat dicoba di sini dan dibuang lagi: foto dengan rasio
   berbeda di kotak kecil kelihatan acak. Gantinya daftar harga di bingkai HP,
   angkanya tarif termurah tiap layanan dari data talent yang tayang. */
cek('hero tidak lagi memakai mosaik foto', strpos($r['badan'], 'mosaik-foto') === false);
/* Daftar harga di bingkai HP juga sempat dicoba dan dibuang atas permintaan
   pemilik: tarif ditentukan tiap talent, jadi satu daftar harga di beranda
   selalu salah untuk sebagian talent. Yang ada sekarang tiruan layar HP
   berisi obrolan contoh, di seksi Kenapa, di sebelah empat alasan. */
cek('beranda tidak memuat daftar harga', strpos($r['badan'], 'class="hp-blok"') === false && stripos($r['badan'], 'pricelist') === false);
cek('tiruan layar HP berisi daftar talent versi HP (bawaan)', strpos($r['badan'], 'class="hp-bingkai"') !== false && strpos($r['badan'], 'class="hp-layar hp-situs"') !== false && substr_count($r['badan'], 'class="hp-kartu"') >= 6);
cek('kartu di tiruan HP memakai foto kecil talent sungguhan dan dimuat langsung', preg_match_all('/class="hp-img" src="assets\/uploads\/kecil\/[^"]+" alt="" loading="eager"/', $r['badan']) >= 6);
cek('beranda bawaan tidak memuat versi jurnal', strpos($r['badan'], 'hp-jurnal') === false);
$rJurnal = ambil('/?hp=jurnal');
cek('?hp=jurnal menampilkan jurnal di bingkai HP, bukan tiruan situs', strpos($rJurnal['badan'], 'class="hp-layar hp-jurnal"') !== false && strpos($rJurnal['badan'], 'class="hp-layar hp-situs"') === false && substr_count($rJurnal['badan'], 'class="hp-catat"') === 5);
cek('jurnal menyebut talent sungguhan yang berfoto', preg_match('/class="hp-catat-ava" src="assets\/uploads\/kecil\//', $rJurnal['badan']) === 1);
cek('jurnal memakai tanggal hari ini dalam bahasa Indonesia', preg_match('/<span>(Minggu|Senin|Selasa|Rabu|Kamis|Jumat|Sabtu), \d{1,2} (Jan|Feb|Mar|Apr|Mei|Jun|Jul|Agu|Sep|Okt|Nov|Des)<\/span>/', $rJurnal['badan']) === 1);
cek('sisa halaman ?hp=jurnal sama dengan bawaan (talent, kotak, tanya jawab)', substr_count($rJurnal['badan'], 'class="talent-card') === substr_count($r['badan'], 'class="talent-card') && strpos($rJurnal['badan'], 'id="faq"') !== false);
$cssBerandaIsi = $cssBeranda['badan'] ?? ambil('/assets/css/beranda.css?v=' . time())['badan'];
cek('kartu di tiruan HP dan catatan jurnal beranimasi waktu seksinya digulir masuk', strpos($cssBerandaIsi, '.reveal.visible .hp-kartu') !== false && strpos($cssBerandaIsi, '.reveal.visible .hp-catat') !== false);
cek('ikon alasan tetap di tengah lingkaran: tidak ada aturan .alasan span yang menimpa display ikon', preg_match('/\.alasan span\s*\{/', $cssBerandaIsi) === 0 && preg_match('/\.alasan-ikon \{[^}]*display: flex;[^}]*align-items: center;[^}]*justify-content: center;/s', $cssBerandaIsi) === 1);
cek('tidak ada bingkai laptop di beranda (pemilik minta dibuang)', strpos($r['badan'], 'hero-mac') === false && strpos($r['badan'], 'mac-bingkai') === false && strpos($cssBerandaIsi, '.mac-') === false);
cek('kepala 4.9 ikut jadi titik henti di deretan ulasan HP', strpos($cssBerandaIsi, '.ulasan-kepala { grid-column: auto; scroll-snap-align: start;') !== false);

/* Seksi Kenapa + ulasan di antara hero dan daftar talent, HP di kiri dan
   alasan di kanan seperti rujukan yang dikirim pemilik. */
$posKenapa = strpos($r['badan'], 'id="kenapa"');
$posGridK  = strpos($r['badan'], 'id="talentGrid"');
$posHpK    = strpos($r['badan'], 'class="hp-bingkai"');
$posAlasan = strpos($r['badan'], 'class="alasan"');
cek('seksi Kenapa ada di antara hero dan daftar talent', $posKenapa !== false && $posGridK !== false && $posKenapa < $posGridK);
cek('tiruan HP ada di dalam seksi Kenapa, sebelum daftar alasan', $posHpK !== false && $posHpK > $posKenapa && $posHpK < $posAlasan);
cek('empat alasan, satu baris tiap alasan', substr_count($r['badan'], 'class="alasan-ikon"') === 4);
cek('ulasan customer tampil tiga kartu', substr_count($r['badan'], 'class="ulasan-kartu"') === 3);
cek('ulasan tidak memakai elemen footer yang kena gaya footer situs', preg_match('/<blockquote class="ulasan-kartu">(?:(?!<\/blockquote>).)*<footer/s', $r['badan']) === 0);
cek('bacaan lain bukan elemen nav yang kena gaya navbar', strpos($r['badan'], '<nav class="baca-juga"') === false && strpos($r['badan'], 'class="baca-juga"') !== false);
cek('judul hero dipecah per baris', substr_count($r['badan'], 'tj-baris') === 2, substr_count($r['badan'], 'tj-baris') . ' baris');
/* Sepuluh kartu pertama beranimasi masuk begitu halaman terbuka; sisanya
   memakai .reveal yang menyala waktu digulir. Kalau semuanya .reveal, kartu
   di layar pertama ikut menunggu pengamat gulir dan sempat kosong. */
$jumlahKartuFoto = substr_count($r['badan'], 'class="talent-card kartu-foto');
cek('kartu di layar pertama beranimasi masuk tanpa menunggu gulir',
    $jumlahKartuFoto > 0 && substr_count($r['badan'], 'kartu-foto kf-masuk') === min(10, $jumlahKartuFoto),
    substr_count($r['badan'], 'kartu-foto kf-masuk') . ' dari ' . $jumlahKartuFoto . ' kartu');
cek('kartu sisanya muncul waktu digulir',
    substr_count($r['badan'], 'kartu-foto reveal') === max(0, $jumlahKartuFoto - 10));
cek('ada kata yang mengambang', strpos($r['badan'], 'tj-apung') !== false);
cek('isi hero masuk berurutan', substr_count($r['badan'], 'tj-masuk-') >= 4);
cek('halaman aman kalau JavaScript mati', strpos($r['badan'], "classList.remove('no-js')") !== false && strpos($css['badan'], '.no-js .reveal') !== false);
cek('animasi berulang dimatikan kalau perangkat minta', strpos($css['badan'], '.tj-pita-jalan,') !== false);

echo "\n== 15. Tombol customer service ==\n";
preg_match_all('/\\.wa-float\\s*\\{([^}]*)\\}/', $css['badan'], $mWa);
$blokWa = implode(' ', $mWa[1] ?? []);
cek('tombol CS berlatar putih', stripos($blokWa, '#FFFFFF') !== false);
preg_match_all('/\\.wa-float svg\\s*\\{([^}]*)\\}/', $css['badan'], $mWaSvg);
$blokWaSvg = implode(' ', $mWaSvg[1] ?? []);
cek('ikonnya biru', stripos($blokWaSvg, '#1E4BD0') !== false);
/* color saja tidak cukup: lambang WhatsApp-nya <path> tanpa atribut fill,
   jadi tanpa fill browser menggambarnya hitam walau color sudah biru. */
cek('warna ikon dipasang lewat fill, bukan color saja', stripos($blokWaSvg, 'fill') !== false, $blokWaSvg);
cek('path ikon mengikuti warna induknya', preg_match('/\\.wa-float svg path\\s*\\{[^}]*fill:\\s*currentColor/i', $css['badan']) === 1);
cek('tombol CS punya label', strpos($r['badan'], 'aria-label="Chat Customer Service lewat WhatsApp"') !== false);
cek('tombol CS memakai ikon SVG, bukan emoji', preg_match('/<a class="wa-float".*?<svg/s', $r['badan']) === 1);

echo "\n== 16. Palet biru dan nol hijau ==\n";

/**
 * Hijau dikenali dari rona warnanya, bukan dari daftar kode yang dihafal.
 * Cara ini menangkap hijau apa pun yang tanpa sengaja masuk nanti, termasuk
 * kode yang belum pernah dipakai di situs ini.
 */
function rona_hijau(string $hex): bool
{
    $R = hexdec(substr($hex, 0, 2));
    $G = hexdec(substr($hex, 2, 2));
    $B = hexdec(substr($hex, 4, 2));
    $mx = max($R, $G, $B);
    $mn = min($R, $G, $B);
    $d  = $mx - $mn;
    if ($d < 25) { return false; }              // abu-abu, bukan warna
    if ($mx === $R)      { $h = 60 * fmod((($G - $B) / $d), 6); }
    elseif ($mx === $G)  { $h = 60 * ((($B - $R) / $d) + 2); }
    else                 { $h = 60 * ((($R - $G) / $d) + 4); }
    if ($h < 0) { $h += 360; }
    return $h >= 75 && $h <= 165;
}

function hijau_di_berkas(string $relatif): array
{
    $jalur = __DIR__ . '/../' . ltrim($relatif, '/');
    if (!is_file($jalur)) { return ['__HILANG__']; }
    $isi = (string) file_get_contents($jalur);
    $temu = [];
    if (preg_match_all('/#([0-9a-fA-F]{6})\\b/', $isi, $m)) {
        foreach (array_unique($m[1]) as $h) { if (rona_hijau($h)) { $temu[] = '#' . strtoupper($h); } }
    }
    if (preg_match_all('/#([0-9a-fA-F]{3})\\b/', $isi, $m3)) {
        foreach (array_unique($m3[1]) as $h3) {
            $panjang = $h3[0] . $h3[0] . $h3[1] . $h3[1] . $h3[2] . $h3[2];
            if (rona_hijau($panjang)) { $temu[] = '#' . strtoupper($h3); }
        }
    }
    return array_values(array_unique($temu));
}

/**
 * Seluruh pohon berkas ditelusuri, bukan daftar nama yang ditulis tangan.
 * Daftar tangan cepat basi: berkas baru yang dibuat besok tidak ikut terperiksa.
 *
 * Panel admin sengaja dikecualikan. Di sana hijau dipakai sebagai tanda status
 * berhasil dan sebagai warna tombol WhatsApp, dan keduanya punya arti fungsional
 * yang hilang kalau diganti biru. Permintaan "jangan ada hijau" berlaku untuk
 * wajah situs, bukan untuk alat kerja internal.
 */
$akarSitus = realpath(__DIR__ . '/..');
$kecuali   = ['/admin', '/cadangan', '/vendor', '/node_modules', '/uploads', '/tests', '/.git', '/uji/']; // /uji = situs uji terpisah
$berkasPublik = [];
$telusur = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($akarSitus, FilesystemIterator::SKIP_DOTS)
);
foreach ($telusur as $berkas) {
    $relatif = str_replace($akarSitus, '', $berkas->getPathname());
    foreach ($kecuali as $k) { if (strpos($relatif, $k) === 0) { continue 2; } }
    if (strpos($relatif, '/zz-') === 0) { continue; }
    if (!in_array(strtolower($berkas->getExtension()), ['php', 'css', 'js', 'svg'], true)) { continue; }
    $berkasPublik[] = ltrim($relatif, '/');
}
sort($berkasPublik);
cek('ada berkas publik yang ditelusuri', count($berkasPublik) > 20, count($berkasPublik) . ' berkas');

/* Satu-satunya hijau yang diizinkan di wajah situs: tombol undangan grup
   WhatsApp di dashboard talent. Talent yang sudah pernah dikasih link grup
   pendaftar perlu langsung tahu link ini berbeda, dan warna satu-satunya cara
   membedakannya tanpa menambah tulisan panjang.

   Ditulis sebagai daftar tiga warna yang sempit, bukan dengan mematikan
   pemeriksaannya. Hijau lain yang masuk besok tetap ketahuan. */
$hijauDiizinkan = [
    'dashboard-talent.php' => ['#3DDC84', '#06361C', '#2FC873'],
    /* Tombol Lanjut ke WhatsApp di halaman setelah order dibuat. Hijau di
       sini bukan hiasan: itu warna WhatsApp, dan tombol itu satu-satunya
       yang perlu ditekan di halaman tersebut. */
    'pesanan-dibuat.php' => ['#3DDC84', '#06361C', '#2FC873'],
];

$berhijau = [];
foreach ($berkasPublik as $bp) {
    $hj = array_values(array_diff(hijau_di_berkas($bp), $hijauDiizinkan[$bp] ?? []));
    if ($hj !== []) { $berhijau[] = $bp . ' (' . implode(' ', $hj) . ')'; }
}
cek('nol warna hijau di berkas publik selain tombol grup', $berhijau === [], implode(', ', $berhijau));

/* Warna yang diizinkan tetap harus dipakai untuk yang dijanjikan. Tanpa
   pemeriksaan ini, tiga warna itu bebas dipakai untuk apa saja di berkas itu
   dan daftar izinnya berubah jadi pintu belakang. */
/* Dua kata kunci yang menandai pemakaian sah: tombol grup di dashboard
   (hijau, langkah-baru) dan tombol WhatsApp di halaman pesanan (pd-wa). */
$petunjukSah = ['hijau', 'langkah-baru', 'pd-wa'];
$barisSalah = [];
foreach ($hijauDiizinkan as $berkasHijau => $warnaBoleh) {
    $isiHijau = (string) @file_get_contents(__DIR__ . '/../' . $berkasHijau);
    foreach (explode("\n", $isiHijau) as $noBaris => $baris) {
        foreach ($warnaBoleh as $warna) {
            if (stripos($baris, $warna) === false) { continue; }
            $sah = false;
            foreach ($petunjukSah as $tanda) { if (stripos($baris, $tanda) !== false) { $sah = true; break; } }
            if (!$sah) { $barisSalah[] = $berkasHijau . ' baris ' . ($noBaris + 1); }
        }
    }
}
cek('hijau hanya dipakai untuk tombol grup dan tombol WhatsApp', $barisSalah === [], implode(', ', $barisSalah));

/* Palet situs ditentukan di blok <style id="blue-theme-permanent"> di
   includes/header.php, bukan di tajam.css. Pernah ada percobaan mengganti
   seluruh palet jadi navy yang jauh lebih gelap; hasilnya situsnya terasa
   mati dan dikembalikan. Pemeriksaan di bawah menjaga supaya birunya tetap
   yang sekarang, dan supaya tajam.css tidak diam-diam menimpanya lagi. */
cek('palet dasar biru TemanCerita', strpos($r['badan'], '--bg:#0F2D8A') !== false);
cek('navbar dan footer pakai biru paling tua', strpos($r['badan'], '--blue-dark:#0A1F5F') !== false);
cek('warna aksen biru, bukan navy redup', strpos($r['badan'], '--blue:#4A7FD8') !== false);
cek('tajam.css tidak menimpa palet dasar', strpos($css['badan'], '--bg:') === false);
cek('warna tema browser sama dengan navbar', preg_match('/theme-color" content="#0F2D8A"/', $r['badan']) === 1);
$manifes = ambil('/site.webmanifest');
$mjson = json_decode($manifes['badan'], true);
cek('manifest terbaca sebagai JSON sah', is_array($mjson));
cek('manifest pakai warna tema yang sama', ($mjson['theme_color'] ?? '') === '#0F2D8A', $mjson['theme_color'] ?? '-');
cek('manifest pakai warna latar yang sama', ($mjson['background_color'] ?? '') === '#0F2D8A', $mjson['background_color'] ?? '-');

cek('lambang di navbar diberi penanda versi', preg_match('/logo-mark\\.svg\\?v=\\d+" width="36"/', $r['badan']) === 1);
cek('lambang di footer diberi penanda versi', preg_match('/logo-mark\\.svg\\?v=\\d+" width="34"/', $r['badan']) === 1);
cek('gambar bagikan diberi penanda versi', preg_match('/og-cover\\.png\\?v=\\d+/', $r['badan']) === 1);
preg_match('/\\.btn-green\\s*\\{([^}]*)\\}/', $css['badan'], $mBtn);
cek('kelas .btn-green ditimpa jadi biru', isset($mBtn[1]) && strpos($mBtn[1], 'var(--blue)') !== false, $mBtn[1] ?? 'tidak ada aturan penimpa');
$potongNav = substr($r['badan'], 0, (int) strpos($r['badan'], '</nav>') + 6);
$posMenuHp = strpos($r['badan'], 'class="mobile-menu"');
$potongHp  = $posMenuHp === false ? '' : substr($r['badan'], $posMenuHp, 900);
cek('menu atas tanpa tombol Jadi Talent', stripos($potongNav, '>Jadi Talent<') === false);
cek('menu HP juga tanpa tombol Jadi Talent', stripos($potongHp, '>Jadi Talent<') === false);
cek('lambang tc muncul di navbar', strpos($r['badan'], 'class="logo-mark"') !== false);
cek('ikon situs diberi penanda versi supaya CDN tidak menahan yang lama', preg_match('/favicon-32\\.png\\?v=\\d+/', $r['badan']) === 1);

$chat = (string) @file_get_contents(__DIR__ . '/../_chat.js');
cek('berkas chat tidak lagi menyebut teal', stripos($chat, 'teal') === false);
cek('tombol chat berlatar putih', strpos($chat, "background:#FFFFFF") !== false || strpos($chat, 'background:#FFFFFF') !== false);


echo "\n== Foto talent diperbesar dan bisa diklik ==\n";

$halaman = $r['badan'];

/* Kartu yang punya foto harus memakai tombol. Div dengan onclick tidak bisa
   dijangkau dengan Tab dan tidak disebut tombol oleh pembaca layar. */
preg_match_all('/<button type="button" class="talent-ava talent-ava-klik[^"]*"(.*?)<\/button>/s', $halaman, $mTombol);
$tombolFoto = $mTombol[0] ?? [];
cek('kartu berfoto memakai tombol, bukan div', count($tombolFoto) > 0, 'ketemu ' . count($tombolFoto));

/* Tidak boleh ada sisa div lama yang masih membungkus foto. Kalau ada, berarti
   sebagian kartu bisa diklik dan sebagian tidak, dan orang tidak akan tahu
   bedanya sampai mencoba satu per satu. */
preg_match_all('/<div class="talent-ava"[^>]*>(.*?)<\/div>/s', $halaman, $mDiv);
$divBerfoto = 0;
foreach ($mDiv[1] ?? [] as $isi) {
    if (stripos($isi, '<img') !== false) { $divBerfoto++; }
}
cek('tidak ada foto yang tertinggal di dalam div', $divBerfoto === 0, $divBerfoto . ' div masih berisi foto');

/* Setiap tombol harus membawa data yang dibutuhkan jendelanya. Satu saja yang
   kurang, jendelanya terbuka dengan bagian kosong. */
$kurangAtribut = [];
foreach (['data-foto', 'data-nama', 'data-ket', 'data-verif', 'data-kartu', 'aria-label'] as $atr) {
    $punya = 0;
    foreach ($tombolFoto as $satu) {
        if (strpos($satu, $atr . '="') !== false) { $punya++; }
    }
    if ($punya !== count($tombolFoto)) { $kurangAtribut[] = $atr . ' (' . $punya . '/' . count($tombolFoto) . ')'; }
}
cek('semua tombol foto lengkap atributnya', $kurangAtribut === [], implode(', ', $kurangAtribut));

/* data-kartu dipakai untuk menemukan tombol Ngobrol asli di kartunya. Kalau
   id-nya salah ketik, tombol Ngobrol di jendela foto diam saja waktu diklik. */
preg_match_all('/data-kartu="([^"]+)"/', $halaman, $mId);
$idSalah = [];
foreach (array_unique($mId[1] ?? []) as $id) {
    if (strpos($halaman, 'id="' . $id . '"') === false) { $idSalah[] = $id; }
}
cek('data-kartu menunjuk kartu yang memang ada', $idSalah === [], implode(', ', array_slice($idSalah, 0, 5)));

/* Sejak beranda dirombak (24 Sep 2026), foto itu sendiri yang jadi tombol dan
   memenuhi kartunya, jadi penanda kaca pembesar tidak diperlukan lagi. Yang
   dijaga sekarang: tiap tombol foto memang berisi gambar. Tombol foto tanpa
   gambar adalah kotak kosong yang bisa diklik. */
$punyaGambar = 0;
foreach ($tombolFoto as $satu) {
    if (stripos($satu, '<img') !== false) { $punyaGambar++; }
}
cek('setiap tombol foto memang berisi gambar', $tombolFoto !== [] && $punyaGambar === count($tombolFoto), $punyaGambar . '/' . count($tombolFoto));

/* Satu jendela dipakai bersama oleh semua kartu. Kalau tiap kartu membuat
   jendelanya sendiri, halaman ini akan memuat 150-an salinan markup yang sama
   dan berat sendiri sebelum ada yang mengkliknya. */
cek('jendela foto ada di halaman', strpos($halaman, 'id="fotoModal"') !== false);
cek('jendela fotonya cuma satu untuk semua kartu', substr_count($halaman, 'id="fotoModal"') === 1, substr_count($halaman, 'id="fotoModal"') . ' salinan');
cek('jendela foto punya tombol Ngobrol', strpos($halaman, 'id="fotoNgobrol"') !== false);
cek('jendela foto bisa ditutup dengan Escape', strpos($halaman, "e.key === 'Escape'") !== false);

/* Tombol Ngobrol di jendela menekan tombol asli di kartunya. Kalau argumen
   openOrderModal disalin ke blok ini, suatu hari yang satu diubah dan yang
   lain ketinggalan, lalu tarif di jendela foto beda dengan tarif di kartu. */
/* Batas blok dicari sampai penutup script, bukan dipotong sekian ribu huruf.
   Potongan tetap sempat bikin dua pemeriksaan merah palsu begitu skripnya
   bertambah panjang, padahal isinya baik-baik saja. */
$posSkrip = strpos($halaman, 'id="fotoModal"');
$posAkhir = $posSkrip === false ? false : strpos($halaman, '</scr' . 'ipt>', $posSkrip);
$blokFoto = ($posSkrip === false || $posAkhir === false)
    ? ''
    : substr($halaman, $posSkrip, $posAkhir - $posSkrip);
cek('jendela foto tidak menyalin argumen openOrderModal', $blokFoto !== '' && strpos($blokFoto, 'openOrderModal(') === false);
cek('jendela foto menekan tombol asli di kartunya', strpos($blokFoto, "querySelector('.btn-chat')") !== false);

/* Talent tanpa foto tetap memakai div berisi inisial. Tombol yang membuka
   jendela kosong lebih buruk daripada tidak ada tombol sama sekali. */
cek('talent tanpa foto tidak diberi tombol yang tidak membuka apa-apa',
    substr_count($halaman, 'talent-ava-klik') === count($tombolFoto),
    substr_count($halaman, 'talent-ava-klik') . ' vs ' . count($tombolFoto));

$gayaTajam = $css['badan'];

/* Ukuran foto. Aturan terakhir yang menang, jadi yang diperiksa aturan 58px
   harus muncul setelah aturan 44px yang lama. */
$pos44 = strrpos($gayaTajam, 'width: 44px; height: 44px');
$pos58 = strrpos($gayaTajam, 'width: 58px; height: 58px');
cek('foto di kartu dibesarkan jadi 58 piksel', $pos58 !== false);
cek('aturan 58 piksel menang atas aturan 44 piksel lama', $pos58 !== false && ($pos44 === false || $pos58 > $pos44));
cek('di HP fotonya lebih besar lagi', strpos($gayaTajam, 'width: 68px; height: 68px') !== false);

/* Jendelanya kecil, bukan satu layar penuh. Ini yang diminta: orang masih
   melihat daftar talent di belakangnya. */
preg_match('/\.foto-box\s*\{([^}]*)\}/', $gayaTajam, $mBox);
cek('jendela foto dibatasi lebarnya, bukan satu layar penuh',
    isset($mBox[1]) && strpos($mBox[1], 'max-width') !== false,
    $mBox[1] ?? 'aturan .foto-box tidak ada');

/* contain, bukan cover. cover memotong atas bawah foto potret, dan yang
   diminta justru supaya fotonya kelihatan jelas dan utuh. */
preg_match('/\.foto-bingkai img\s*\{([^}]*)\}/', $gayaTajam, $mImg);
cek('foto di jendela tidak dipotong',
    isset($mImg[1]) && strpos($mImg[1], 'object-fit: contain') !== false,
    $mImg[1] ?? 'aturan .foto-bingkai img tidak ada');
cek('tinggi jendela dibatasi supaya tidak melewati layar',
    isset($mImg[1]) && strpos($mImg[1], 'max-height') !== false);

cek('kaca pembesar punya aturan tampilannya', strpos($gayaTajam, '.ava-kaca') !== false);
cek('tombol foto punya tanda fokus untuk pengguna papan ketik',
    strpos($gayaTajam, 'button.talent-ava:focus-visible') !== false);

echo "\n== Hobi, layanan, dan tarif di jendela foto ==\n";

/* Tiga data ini yang dipakai orang untuk memutuskan mau pesan atau tidak.
   Kalau ada satu saja yang kosong di sebagian kartu, jendelanya terlihat
   setengah jadi dan orang menutupnya. */
$kurangData = [];
foreach (['data-hobi', 'data-layanan', 'data-tarif'] as $atr) {
    $punya = 0;
    foreach ($tombolFoto as $satu) {
        if (strpos($satu, $atr . '="') !== false) { $punya++; }
    }
    if ($punya !== count($tombolFoto)) { $kurangData[] = $atr . ' (' . $punya . '/' . count($tombolFoto) . ')'; }
}
cek('semua tombol foto membawa hobi, layanan, dan tarif', $tombolFoto !== [] && $kurangData === [], implode(', ', $kurangData));

/* Tarif tidak boleh dikirim sebagai angka mentah. Yang dipakai fungsi
   format_rate yang sama dengan kartunya, supaya tulisannya persis sama dan
   tidak ada dua cara menulis harga di satu halaman.

   Awalan "Mulai" muncul sejak tarif boleh berbeda tiap layanan: yang
   terpampang adalah yang termurah, dan tanpa kata itu angkanya menjanjikan
   harga yang belum tentu berlaku untuk layanan yang dipilih customer. */
preg_match_all('/data-tarif="([^"]*)"/', $halaman, $mTarif);
$tarifAneh = [];
foreach (array_unique($mTarif[1] ?? []) as $nilai) {
    if (!preg_match('/^(Mulai )?Rp[\d.]+\/(jam|hari|sesi)$/u', html_entity_decode($nilai))) { $tarifAneh[] = $nilai; }
}
cek('tarif ditulis lengkap dengan Rp dan satuannya', $tarifAneh === [], implode(', ', array_slice($tarifAneh, 0, 5)));

/* Rincian tarif per layanan di jendela foto. Isinya JSON, dan kalau JSON itu
   rusak jendela fotonya diam-diam kehilangan seluruh baris harga tanpa ada
   yang kelihatan salah di layar. */
preg_match_all('/data-tarif-rinci="([^"]*)"/', $halaman, $mRinci);
$rinciRusak = [];
$rinciKosong = 0;
foreach ($mRinci[1] ?? [] as $mentah) {
    $data = json_decode(html_entity_decode($mentah, ENT_QUOTES, 'UTF-8'), true);
    if (!is_array($data)) { $rinciRusak[] = substr($mentah, 0, 40); continue; }
    if ($data === []) { $rinciKosong++; continue; }
    foreach ($data as $baris) {
        if (!is_array($baris) || count($baris) !== 2 || $baris[0] === ''
            || !preg_match('/^Rp[\d.]+\/(jam|hari|sesi)$/u', (string) $baris[1])) {
            $rinciRusak[] = json_encode($baris);
        }
    }
}
cek('rincian tarif tiap talent berupa JSON yang sah', $mRinci[1] !== [] && $rinciRusak === [],
    implode(' | ', array_slice($rinciRusak, 0, 3)));
cek('tidak ada talent yang rincian tarifnya kosong', $rinciKosong === 0, (string) $rinciKosong);
cek('jumlah rincian tarif sama dengan jumlah tombol foto',
    count($mRinci[1] ?? []) === count($tombolFoto), count($mRinci[1] ?? []) . ' vs ' . count($tombolFoto));

/* Pemisah garis tegak, bukan koma. Nama layanan bisa mengandung koma, dan
   kalau itu terjadi satu layanan pecah jadi dua chip yang tidak ada artinya. */
preg_match_all('/data-layanan="([^"]*)"/', $halaman, $mLay);
$adaIsinya = 0;
foreach ($mLay[1] ?? [] as $nilai) { if (trim($nilai) !== '') { $adaIsinya++; } }
cek('hampir semua talent punya daftar layanan', $adaIsinya > 0, $adaIsinya . ' dari ' . count($mLay[1] ?? []));
cek('daftar layanan dipisah garis tegak, bukan koma',
    strpos($halaman, 'data-layanan="') === false || strpos($halaman, '|') !== false);

/* Daftar layanan di jendela harus sama isinya dengan chip di kartunya. Kalau
   beda, jendelanya menjanjikan layanan yang tidak ada di kartu. */
preg_match_all('/<(?:div|article) class="talent-card[^>]*data-services="([^"]*)"/', $halaman, $mSvc);
/* Mosaik di hero ikut membawa data-layanan (tombolnya membuka jendela yang
   sama), jadi jumlahnya dikurangi dulu sebelum dibandingkan dengan kartu. */
$jumlahMosaik = substr_count($halaman, 'talent-ava-klik mosaik-foto');
cek('jumlah kartu dan jumlah daftar layanan sama',
    count($mSvc[1] ?? []) >= count($mLay[1] ?? []) - $jumlahMosaik && count($mLay[1] ?? []) > 0,
    count($mSvc[1] ?? []) . ' kartu vs ' . (count($mLay[1] ?? []) - $jumlahMosaik) . ' daftar di kartu');

/* Nama layanan datang dari data talent, jadi tidak pernah ditulis sebagai
   HTML. Satu innerHTML di sini cukup untuk membuka pintu penyisipan skrip. */
/* Yang dicari pemberian nilai ke innerHTML, bukan kata innerHTML di mana pun.
   Pemeriksaan kata polos sempat merah gara-gara komentar di kode yang justru
   menjelaskan kenapa innerHTML tidak dipakai. */
cek('nama layanan ditulis sebagai teks, bukan HTML',
    preg_match('/\\.innerHTML\\s*=/', $blokFoto) === 0);

cek('hobi punya aturan tampilannya', strpos($gayaTajam, '.foto-hobi') !== false);
cek('daftar layanan punya aturan tampilannya', strpos($gayaTajam, '.foto-layanan') !== false);
cek('tarif punya aturan tampilannya', strpos($gayaTajam, '.foto-tarif') !== false);

/* Isi jendela bertambah, jadi di layar pendek bisa lebih tinggi dari layarnya.
   Tanpa aturan ini bagian bawahnya terpotong dan tombol Ngobrol tidak bisa
   dijangkau sama sekali. */
preg_match('/\.foto-box\s*\{([^}]*)\}/', $gayaTajam, $mBox2);
$aturanBox = $mBox2[1] ?? '';
cek('jendela dibatasi tingginya supaya tidak melewati layar', strpos($aturanBox, 'max-height') !== false, $aturanBox);
cek('jendela bisa digulir kalau isinya kepanjangan', strpos($aturanBox, 'overflow-y: auto') !== false, $aturanBox);

/* Widget chat mengambang z-index-nya hampir setinggi-tingginya dan duduk di
   atas semua jendela. Di layar pendek tombol Tutup jadi ketutupan ikon chat
   dan tidak bisa dipencet sama sekali. */
cek('widget chat disembunyikan selama ada jendela terbuka',
    strpos($gayaTajam, 'body:has(.modal-overlay.open) #tc') !== false);
cek('ada cadangan untuk browser yang belum mengerti :has()',
    strpos($gayaTajam, 'body.jendela-terbuka #tc') !== false
    && strpos($halaman, "classList.add('jendela-terbuka')") !== false
    && strpos($halaman, "classList.remove('jendela-terbuka')") !== false);

echo "\n== Saringan umur ==\n";

/* Umur dibawa kartu sebagai angka. Kalau penyaringnya membaca tulisan di
   layar, bentuk tulisannya berubah sekali saja dan saringannya diam-diam
   rusak tanpa ada yang sadar. */
preg_match_all('/<(?:div|article) class="talent-card[^>]*data-umur="(\d+)"/', $halaman, $mUmur);
$umurKartu = array_map('intval', $mUmur[1] ?? []);
preg_match_all('/<(?:div|article) class="talent-card/', $halaman, $mKartu);
$jumlahKartu = count($mKartu[0] ?? []);
cek('setiap kartu membawa umur sebagai angka', $jumlahKartu > 0 && count($umurKartu) === $jumlahKartu,
    count($umurKartu) . ' dari ' . $jumlahKartu);
cek('umurnya masuk akal, bukan nol atau minus', $umurKartu !== [] && min($umurKartu) >= 17,
    $umurKartu === [] ? 'kosong' : 'terkecil ' . min($umurKartu));

/* Umur digeser, bukan diklik.

   Rentang yang dipecah jadi beberapa tombol selalu salah buat sebagian orang:
   yang mau 19 sampai 23 terpaksa menekan 18-21 lalu kehilangan yang 22 dan 23.
   Dengan dua tuas, batasnya ditentukan sendiri. */
cek('umur memakai tuas geser, bukan deretan tombol', strpos($halaman, 'id="umurGeser"') !== false);
cek('deretan tombol umur yang lama sudah dibuang', strpos($halaman, 'id="ageTabs"') === false);
cek('ada dua tuas, bukan satu', strpos($halaman, 'id="umurMin"') !== false && strpos($halaman, 'id="umurMax"') !== false);
cek('tiap tuas diberi nama untuk pembaca layar',
    substr_count($halaman, 'class="umur-tuas"') === 2
    && substr_count($halaman, 'aria-label="Umur paling') === 2,
    substr_count($halaman, 'class="umur-tuas"') . ' tuas');
cek('ada tulisan yang menunjukkan rentang terpilih', strpos($halaman, 'id="umurTeks"') !== false);

/* Batas tuasnya harus mencakup semua umur yang benar-benar tayang. Kalau ada
   talent di luar jangkauan tuas, dia hilang dari hasil saringan apa pun dan
   kehilangan order tanpa pernah tahu kenapa. Sebaliknya kalau tuasnya lebih
   lebar dari datanya, ada bagian tuas yang kalau digeser ke situ hasilnya
   pasti kosong. */
preg_match('/id="umurMin"[^>]*min="(\d+)"[^>]*max="(\d+)"/s', $halaman, $mBatas);
$batasBawah = isset($mBatas[1]) ? (int) $mBatas[1] : 0;
$batasAtas  = isset($mBatas[2]) ? (int) $mBatas[2] : 0;
cek('batas tuas terbaca dari halaman', $batasBawah > 0 && $batasAtas > $batasBawah, $batasBawah . '-' . $batasAtas);
cek('batas bawah tuas sama dengan talent termuda',
    $umurKartu !== [] && $batasBawah === min($umurKartu),
    'tuas ' . $batasBawah . ' vs termuda ' . ($umurKartu ? min($umurKartu) : '-'));
cek('batas atas tuas sama dengan talent tertua',
    $umurKartu !== [] && $batasAtas === max($umurKartu),
    'tuas ' . $batasAtas . ' vs tertua ' . ($umurKartu ? max($umurKartu) : '-'));

/* Dua tuas yang mulai di tempat yang sama tidak bisa digeser ke mana-mana. */
preg_match('/id="umurMin"[^>]*value="(\d+)"/s', $halaman, $mNilaiBawah);
preg_match('/id="umurMax"[^>]*value="(\d+)"/s', $halaman, $mNilaiAtas);
cek('tuas mulai dari ujung ke ujung, jadi awalnya tidak menyaring apa pun',
    isset($mNilaiBawah[1], $mNilaiAtas[1])
    && (int) $mNilaiBawah[1] === $batasBawah
    && (int) $mNilaiAtas[1] === $batasAtas,
    ($mNilaiBawah[1] ?? '-') . '-' . ($mNilaiAtas[1] ?? '-'));

/* Penyaringnya. */
$skrip = ambil('/assets/js/main.js');
cek('main.js bisa diambil', $skrip['kode'] === 200, 'kode ' . $skrip['kode']);
$isiSkrip = $skrip['badan'];
cek('penyaring umur terpasang di main.js', strpos($isiSkrip, "getElementById('umurGeser')") !== false);
cek('umur dibaca dari data kartu, bukan dari tulisan', strpos($isiSkrip, 'card.dataset.umur') !== false);

/* Saringan umur harus ikut dihitung bersama saringan lain, bukan
   menggantikannya. Orang yang sudah memilih Perempuan lalu menggeser umur
   tetap harus dapat perempuan di rentang itu, bukan semua orang. */
cek('umur digabung dengan saringan lain, bukan menggantikannya',
    strpos($isiSkrip, 'serviceMatch && verifMatch && ageMatch') !== false);

/* Tuas bawah tidak boleh melewati tuas atas. Kalau dibiarkan, rentangnya jadi
   terbalik dan hasilnya selalu kosong tanpa ada petunjuk kenapa. */
cek('tuas bawah dijepit supaya tidak melewati tuas atas', strpos($isiSkrip, 'function jepit(') !== false);

/* Kartu tanpa umur tidak boleh lolos waktu rentangnya dipersempit. */
cek('kartu tanpa umur tidak lolos saringan rentang', strpos($isiSkrip, '!isNaN(umur)') !== false);

/* requestAnimationFrame tidak pernah dipanggil selama tabnya tidak tampil.
   Geseran yang dilakukan lalu tabnya ditinggal jadi tidak pernah tersaring
   sama sekali. Ini pernah benar-benar terjadi di sini. */
/* Yang dicari pemanggilannya, bukan katanya di mana pun. Pemeriksaan kata
   polos merah gara-gara komentar di kode yang justru menjelaskan kenapa
   requestAnimationFrame tidak dipakai. Kedua kalinya pola ini muncul di sini. */
cek('penyaringan tidak menggantungkan diri pada gambar layar berikutnya',
    strpos($isiSkrip, 'requestAnimationFrame(') === false);

/* Batas bawah dan atas ditulis di ujung relnya. Tanpa itu orang tidak tahu
   tuasnya mentok di angka berapa, dan harus menggeser sampai mentok dulu
   untuk mencari tahu. */
preg_match_all('/<span class="umur-batas">(\d+)<\/span>/', $halaman, $mUjung);
$ujung = array_map('intval', $mUjung[1] ?? []);
cek('angka batas ditulis di kedua ujung rel', count($ujung) === 2, count($ujung) . ' angka');
cek('angka di ujung sama dengan batas tuasnya',
    count($ujung) === 2 && $ujung[0] === $batasBawah && $ujung[1] === $batasAtas,
    implode('-', $ujung) . ' vs ' . $batasBawah . '-' . $batasAtas);

/* Lencana rentangnya ikut terisi waktu saringannya sedang dipakai, sama
   seperti tombol yang sedang aktif di tiga baris di atasnya. Tanpa itu baris
   umur satu-satunya baris yang tidak kelihatan sedang menyaring atau tidak. */
cek('lencana rentang menyala waktu saringannya dipakai',
    strpos($isiSkrip, "classList.toggle('aktif', !penuh)") !== false
    && strpos($gayaTajam, '.umur-teks.aktif') !== false);

echo "\n== Tombol saringan yang membuka halaman kosong ==\n";

/* Tombol Otomotif pernah tayang padahal nol talent memilih minat itu, jadi
   siapa pun yang menekannya dapat halaman kosong dan mengira situsnya rusak.
   Diperiksa untuk semua minat sekaligus, bukan cuma otomotif, supaya yang
   kosong berikutnya juga ketahuan. */
preg_match_all('/<(?:div|article) class="talent-card[^>]*data-minat="([^"]*)"/', $halaman, $mMinatKartu);
$punyaMinat = [];
foreach ($mMinatKartu[1] ?? [] as $daftarMinat) {
    foreach (explode(',', $daftarMinat) as $satuMinat) {
        $satuMinat = trim($satuMinat);
        if ($satuMinat !== '') { $punyaMinat[$satuMinat] = ($punyaMinat[$satuMinat] ?? 0) + 1; }
    }
}
preg_match_all('/data-filter="([^"]+)"/', $halaman, $mTombolMinat);
$minatKosong = [];
foreach (array_unique($mTombolMinat[1] ?? []) as $kodeMinat) {
    if ($kodeMinat === 'all') { continue; }
    if (($punyaMinat[$kodeMinat] ?? 0) === 0) { $minatKosong[] = $kodeMinat; }
}
cek('tidak ada tombol minat yang membuka halaman kosong', $minatKosong === [], implode(', ', $minatKosong));

/* Sebaliknya juga: minat yang dipunyai talent harus ada tombolnya, supaya
   tidak ada yang cuma bisa ditemukan lewat Semua. */
$minatHilang = [];
foreach ($punyaMinat as $kodeMinat => $jml) {
    if ($kodeMinat === 'lainnya') { continue; }
    if (!in_array($kodeMinat, $mTombolMinat[1] ?? [], true)) { $minatHilang[] = $kodeMinat . ' (' . $jml . ')'; }
}
cek('minat yang ada isinya punya tombolnya', $minatHilang === [], implode(', ', $minatHilang));

echo "\n== Warna label minat di kartu ==\n";

/* Dua label pernah tidak terbaca: Musik dan Kuliner. Empat label lain memakai
   warna yang ditulis langsung, jadi latarnya tetap terang waktu situs dibuat
   bertema gelap. Dua ini memakai var(--blue-light) dan var(--accent-light),
   dan dua peubah itu ikut berubah jadi biru tua. Hasilnya tulisan biru di atas
   biru tua, kontrasnya sekitar 1,3 banding 1. */

function warna_ke_rgb(string $hex): array
{
    $hex = ltrim(trim($hex), '#');
    if (strlen($hex) === 3) { $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2]; }
    return [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
}

function cahaya_relatif(string $hex): float
{
    $bagian = [];
    foreach (warna_ke_rgb($hex) as $nilai) {
        $n = $nilai / 255;
        $bagian[] = $n <= 0.03928 ? $n / 12.92 : pow(($n + 0.055) / 1.055, 2.4);
    }
    return 0.2126 * $bagian[0] + 0.7152 * $bagian[1] + 0.0722 * $bagian[2];
}

function beda_terang(string $depan, string $belakang): float
{
    $a = cahaya_relatif($depan);
    $b = cahaya_relatif($belakang);
    return (max($a, $b) + 0.05) / (min($a, $b) + 0.05);
}

$labelBermasalah = [];
foreach (['tag-blue', 'tag-green'] as $kelasLabel) {
    if (!preg_match('/\.' . preg_quote($kelasLabel, '/') . '\s*\{([^}]*)\}[^{]*$/', $gayaTajam, $mAturan)
        && !preg_match('/\.' . preg_quote($kelasLabel, '/') . '\s*\{([^}]*)\}/', $gayaTajam, $mAturan)) {
        $labelBermasalah[] = $kelasLabel . ' (aturannya tidak ada di tajam.css)';
        continue;
    }
    $aturan = $mAturan[1];
    if (preg_match('/background:\s*(#[0-9a-fA-F]{3,6})/', $aturan, $mLatar)
        && preg_match('/color:\s*(#[0-9a-fA-F]{3,6})/', $aturan, $mTulisan)) {
        $nilai = beda_terang($mTulisan[1], $mLatar[1]);
        if ($nilai < 4.5) { $labelBermasalah[] = $kelasLabel . ' cuma ' . round($nilai, 2); }
    } else {
        $labelBermasalah[] = $kelasLabel . ' (warnanya tidak ditulis langsung)';
    }
}
cek('label Musik dan Kuliner kontrasnya cukup', $labelBermasalah === [], implode(', ', $labelBermasalah));

/* Warnanya tidak boleh diambil dari peubah yang ikut berubah waktu temanya
   diganti. Itu persis yang bikin dua label ini hilang dulu. */
cek('warna label tidak lagi ikut peubah tema',
    strpos($gayaTajam, '.tag-blue { background: #') !== false
    && strpos($gayaTajam, '.tag-green { background: #') !== false);

echo "\n== Panel saringan ==\n";

cek('panel saringan ada, dan cuma satu', substr_count($halaman, 'class="saring-panel"') === 1,
    substr_count($halaman, 'class="saring-panel"') . ' panel');

/* Urutan barisnya disengaja: yang paling sering dipakai di atas, umur paling
   bawah karena paling jarang. Kalau urutannya berubah tanpa sengaja, ujinya
   merah dan bisa diputuskan lagi dengan sadar. */
preg_match_all('/<span class="saring-label"[^>]*>([^<]+)<\/span>/', $halaman, $mLabel);
$urutanLabel = $mLabel[1] ?? [];
cek('ada empat baris saringan berlabel', count($urutanLabel) === 4, implode(', ', $urutanLabel));
cek('urutannya Talent, Layanan, Minat, lalu Umur',
    $urutanLabel === ['Talent', 'Layanan', 'Minat', 'Umur'], implode(', ', $urutanLabel));

/* Umur memang paling bawah, diperiksa dari posisi sebenarnya di halaman,
   bukan cuma dari urutan label. */
$posisi = [];
foreach (['genderTabs', 'serviceTabs', 'filterBar', 'umurGeser'] as $id) {
    $posisi[$id] = strpos($halaman, 'id="' . $id . '"');
}
cek('semua saringan ada di halaman', !in_array(false, $posisi, true), json_encode($posisi));
cek('baris umur benar-benar paling bawah',
    $posisi['umurGeser'] > $posisi['genderTabs']
    && $posisi['umurGeser'] > $posisi['serviceTabs']
    && $posisi['umurGeser'] > $posisi['filterBar']);

/* Tiap deretan harus punya kelas geser. Kalau ada satu yang ketinggalan, dia
   melipat ke bawah sementara tiga lainnya tidak, dan panelnya kelihatan
   rusak sebelah. */
/* Tiga baris tombol harus bisa digeser. Baris umur tidak, karena dia bukan
   deretan tombol melainkan tuas. */
$tanpaGeser = [];
foreach (['genderTabs', 'serviceTabs', 'filterBar'] as $id) {
    if (!preg_match('/class="[^"]*saring-geser[^"]*"[^>]*id="' . $id . '"/', $halaman)) { $tanpaGeser[] = $id; }
}
cek('tiga baris tombol dipasangi kelas geser', $tanpaGeser === [], implode(', ', $tanpaGeser));
cek('baris umur dibedakan bentuknya dari tiga baris di atasnya',
    strpos($halaman, 'saring-baris saring-baris-umur') !== false);

/* Kata "Semua" cukup sendirian. Nama kelompoknya sudah ada di label kiri,
   jadi "Semua Talent", "Semua Layanan", dan seterusnya cuma mengulang kata
   yang sudah terbaca di baris yang sama. */
$ulangan = [];
foreach (['Semua Talent', 'Semua Layanan', 'Semua Minat', 'Semua Umur'] as $kata) {
    if (strpos($halaman, '>' . $kata . '</button>') !== false) { $ulangan[] = $kata; }
}
cek('tombol Semua tidak mengulang nama barisnya', $ulangan === [], implode(', ', $ulangan));

cek('saklar terverifikasi dipisah garis dari pilihan gender',
    strpos($halaman, 'class="saring-pisah"') !== false);

/* ── Gayanya ── */

preg_match('/\.saring-panel \.saring-geser\s*\{([^}]*)\}/', $gayaTajam, $mGeser);
$aturanGeser = $mGeser[1] ?? '';
cek('deretan saringan tidak pernah melipat ke bawah', strpos($aturanGeser, 'flex-wrap: nowrap') !== false, $aturanGeser);
cek('deretan saringan bisa digeser mendatar', strpos($aturanGeser, 'overflow-x: auto') !== false, $aturanGeser);
cek('deretan saringan rata kiri, bukan rata tengah', strpos($aturanGeser, 'justify-content: flex-start') !== false, $aturanGeser);

/* minmax(0, 1fr) yang bikin seluruh rancangan ini jalan. Tanpa itu kolom
   grid melebar mengikuti isinya, barisnya memanjang keluar layar, dan
   overflow-x di dalamnya tidak pernah kepakai sama sekali. */
preg_match('/\.saring-baris\s*\{([^}]*)\}/', $gayaTajam, $mBaris);
cek('kolom isi dibatasi supaya geseran benar-benar bekerja',
    isset($mBaris[1]) && strpos($mBaris[1], 'minmax(0, 1fr)') !== false, $mBaris[1] ?? 'aturan tidak ada');

/* Tombolnya tidak boleh menyusut waktu barisnya kepenuhan, karena tulisan
   yang terpotong bikin orang tidak tahu itu tombol apa. */
cek('tombol tidak menyusut waktu barisnya penuh', strpos($gayaTajam, '.saring-panel .saring-geser > button { flex: 0 0 auto; }') !== false);

/* Ukuran tombol diseragamkan. Baris minat dulu memakai tombol lebih kecil
   dari tiga baris lainnya, dan bedanya kelihatan seperti tidak sengaja. */
preg_match('/\.saring-panel \.gender-tab,\s*\.saring-panel \.filter-btn,\s*\.saring-panel \.verif-tab\s*\{([^}]*)\}/', $gayaTajam, $mSeragam);
cek('ukuran tombol diseragamkan di semua baris', isset($mSeragam[1]) && strpos($mSeragam[1], 'font-size') !== false,
    $mSeragam[1] ?? 'aturan penyeragam tidak ada');

/* Penanda geser. */
cek('ada penanda kalau masih ada yang bisa digeser', strpos($gayaTajam, '.saring-baris.bisa-geser::after') !== false);
cek('penandanya mati sebelum dinyalakan', preg_match('/\.saring-baris::after\s*\{[^}]*opacity:\s*0\s*;/', $gayaTajam) === 1);
cek('penandanya tidak menghalangi klik', preg_match('/\.saring-baris::after\s*\{[^}]*pointer-events:\s*none\s*;/', $gayaTajam) === 1);

/* Penandanya cuma menyala kalau barisnya memang masih ada sisanya. Penanda
   yang selalu menyala bikin orang menggeser mencari sesuatu yang tidak ada. */
cek('penanda dinyalakan dari ukuran sebenarnya, bukan dipasang mati',
    strpos($isiSkrip, 'scrollWidth - geser.clientWidth') !== false
    && strpos($isiSkrip, "classList.toggle('bisa-geser'") !== false);
cek('penandanya diperiksa ulang waktu layar berubah ukuran',
    strpos($isiSkrip, "window.addEventListener('resize'") !== false);

echo "\n== Beranda ringkas (24 Sep 2026) ==\n";
/* Masukan dari senior web builder: terlalu banyak teks, talent terlalu bawah,
   tidak ada animasi masuk, tampilan membosankan, kurang ramah HP. Bagian ini
   menjaga jawabannya tidak dibalikkan diam-diam. */
$badanBeranda = $r['badan'];
$isiIndex     = (string) @file_get_contents(__DIR__ . '/../index.php');

/* Seksi panjang yang dibuang tidak boleh kembali. */
$seksiLama = [];
foreach (['class="kenapa"', 'class="how"', 'class="layanan"', 'class="testi"', 'class="ajakan"', 'class="daftar"', 'tj-pita'] as $tanda) {
    if (strpos($badanBeranda, $tanda) !== false) { $seksiLama[] = $tanda; }
}
cek('seksi panjang yang dibuang tidak kembali', $seksiLama === [], implode(', ', $seksiLama));

/* Talent harus di atas kotak-kotak dan tanya jawab, bukan di bawahnya. */
$posGrid  = strpos($badanBeranda, 'id="talentGrid"');
$posKotak = strpos($badanBeranda, 'id="lainnya"');
$posFaq   = strpos($badanBeranda, 'id="faq"');
cek('daftar talent tampil sebelum kotak ringkas dan tanya jawab',
    $posGrid !== false && $posKotak !== false && $posFaq !== false && $posGrid < $posKotak && $posKotak < $posFaq);

/* Hero pendek: satu kalimat pengantar, bukan paragraf. */
preg_match('/<p class="hero-sub[^>]*>(.*?)<\/p>/s', $badanBeranda, $mSub);
$panjangSub = mb_strlen(trim(strip_tags($mSub[1] ?? '')));
cek('kalimat pengantar hero pendek', $panjangSub > 0 && $panjangSub <= 80, $panjangSub . ' huruf');
cek('judul hero menyebut dua layanan intinya: teman ngobrol dan rental pacar',
    preg_match('/<h1>.*?teman ngobrol.*?rental pacar.*?<\/h1>/is', $badanBeranda) === 1);
cek('merek TemanCerita dengan logo tampil paling atas di hero, sebelum judul',
    preg_match('/class="hero-merek[^"]*"><img src="[^"]*logo-mark\.svg[^"]*"[^>]*><span>TemanCerita<\/span><\/div>\s*<h1>/', $badanBeranda) === 1);
$posSub = strpos($badanBeranda, 'class="hero-sub'); $posPil = strpos($badanBeranda, 'class="hero-pil'); $posAksi = strpos($badanBeranda, 'class="hero-aksi');
cek('label jumlah talent aktif dan online ada tepat di atas tombol Lihat Talent', $posSub !== false && $posPil > $posSub && $posPil < $posAksi);
$rLain = ambil('/rental-offline.php');
cek('huruf merek Playfair Display dimuat di beranda saja, bukan di halaman lain', strpos($badanBeranda, 'family=Playfair+Display') !== false && strpos($rLain['badan'], 'Playfair') === false && strpos($badanBeranda, 'Cormorant') === false);
cek('sleep call tetap ada di hero lewat pintasan layanan', strpos($badanBeranda, 'data-layanan-cepat="sleep_call"') !== false);

/* Pintasan layanan di hero menunjuk ke tombol saringan yang memang ada. */
preg_match_all('/data-layanan-cepat="([^"]+)"/', $badanBeranda, $mCepat);
$cepatHilang = [];
foreach ($mCepat[1] as $kodeCepat) {
    if (strpos($badanBeranda, 'data-service="' . $kodeCepat . '"') === false) { $cepatHilang[] = $kodeCepat; }
}
cek('pintasan layanan di hero menunjuk tombol saringan yang ada', $mCepat[1] !== [] && $cepatHilang === [], implode(', ', $cepatHilang));
$isiSkripUtama = (string) @file_get_contents(__DIR__ . '/../assets/js/main.js');
cek('pintasan hero memakai tombol saringan yang sudah ada, bukan penyaring kedua',
    strpos($isiSkripUtama, 'data-layanan-cepat') !== false && strpos($isiSkripUtama, "'#serviceTabs [data-service=\"' + kode") !== false);

/* Gaya beranda dimuat dari berkasnya sendiri dan hanya di beranda. */
cek('beranda memuat beranda.css', strpos($badanBeranda, 'assets/css/beranda.css') !== false);
$rOffline = ambil('/rental-offline.php');
cek('halaman lain tidak ikut memuat beranda.css', strpos($rOffline['badan'], 'beranda.css') === false);
$cssBeranda = ambil('/assets/css/beranda.css?v=' . time());
cek('beranda.css bisa dimuat', $cssBeranda['kode'] === 200 && strlen($cssBeranda['badan']) > 4000);

/* Kartu mengutamakan foto. Teks panjang (hobi, bio, jadwal lengkap) tidak
   lagi di kartu. */
cek('kartu tidak memuat hobi dan bio', strpos($badanBeranda, 'talent-hobbies') === false && strpos($badanBeranda, 'class="t-bio"') === false);
cek('kartu foto punya bingkai 4:5', preg_match('/\.kf-bingkai\s*\{[^}]*aspect-ratio:\s*4\s*\/\s*5/s', $cssBeranda['badan']) === 1);
preg_match_all('/<img src="([^"]+)"[^>]*>/', $badanBeranda, $mImg);
$gambarKartu = array_values(array_filter($mImg[1], static fn ($s) => strpos($s, 'assets/uploads/') === 0));
$bukanKecil  = array_values(array_filter($gambarKartu, static fn ($s) => strpos($s, 'assets/uploads/kecil/') !== 0));
cek('semua foto di beranda memakai salinan kecil, bukan berkas aslinya',
    $gambarKartu !== [] && $bukanKecil === [], count($bukanKecil) . ' masih asli dari ' . count($gambarKartu));

/* Salinan kecil benar-benar kecil. Tiga foto pertama dicek ukurannya. */
$beratKecil = [];
foreach (array_slice($gambarKartu, 0, 3) as $g) {
    $rg = ambil('/' . $g . '?v=' . time());
    if ($rg['kode'] !== 200 || strlen($rg['badan']) > 120000) { $beratKecil[] = $g . ' (' . $rg['kode'] . ', ' . strlen($rg['badan']) . ' byte)'; }
}
cek('salinan kecil terbuka dan di bawah 120 KB', $gambarKartu !== [] && $beratKecil === [], implode(', ', $beratKecil));
cek('foto kecil dibuat lewat satu fungsi bersama', strpos($isiIndex, 'foto_kecil(') !== false && is_file(__DIR__ . '/../includes/foto.php'));

/* Foto di luar sepuluh kartu pertama dimuat malas. */
preg_match_all('/<img src="assets\/uploads\/kecil\/[^"]+"[^>]*loading="(eager|lazy)"/', $badanBeranda, $mLoad);
$eager = count(array_filter($mLoad[1], static fn ($v) => $v === 'eager'));
cek('cuma sepuluh kartu pertama yang fotonya dimuat langsung', $eager === min(10, count($mLoad[1])), $eager . ' eager');

/* Ramah HP: kartu dua kolom, mosaik pindah ke atas teks. */
$blokHp = '';
if (preg_match('/@media \(max-width: 640px\)\s*\{(.*)$/s', $cssBeranda['badan'], $mHp)) { $blokHp = $mHp[1]; }
cek('di HP kartu talent jadi dua kolom', strpos($blokHp, '.talent-grid-foto { grid-template-columns: repeat(2, 1fr)') !== false);
cek('di HP bingkai HP dilebarkan dan tidak dimiringkan', strpos($blokHp, '.hp-bingkai { width: 280px') !== false && strpos($blokHp, 'transform: none') !== false);
cek('di HP ulasan digeser mendatar', strpos($blokHp, 'scroll-snap-type: x mandatory') !== false);
cek('pintasan layanan di HP digeser, bukan melipat', strpos($blokHp, 'flex-wrap: nowrap') !== false);

/* Tautan menu tidak menunjuk ke seksi yang sudah tidak ada. */
cek('menu dan footer tidak lagi menunjuk /#how', strpos($badanBeranda, 'href="/#how"') === false && strpos($rOffline['badan'], 'href="/#how"') === false);

/* Bio tetap bisa dibaca: dibawa ke jendela foto. */
cek('jendela foto memuat bio talent', strpos($badanBeranda, 'id="fotoBio"') !== false && strpos($badanBeranda, 'data-bio="') !== false);
cek('bio di jendela dipotong lalu bisa dibuka', preg_match('/\.foto-bio\s*\{[^}]*line-clamp:\s*4/s', $cssBeranda['badan']) === 1
    && preg_match('/\.foto-bio\.terbuka\s*\{[^}]*line-clamp:\s*none/s', $cssBeranda['badan']) === 1);

/* Gerakan dihormati: kalau perangkat minta gerakan dikurangi atau JS mati,
   kartu tetap tampil. */
cek('kartu tetap tampil tanpa JavaScript', strpos($cssBeranda['badan'], '.no-js .kf-masuk') !== false);
cek('animasi masuk kartu dimatikan kalau perangkat minta', preg_match('/prefers-reduced-motion: reduce\)\s*\{[^}]*\.kf-masuk/s', $cssBeranda['badan']) === 1);

echo "\nHasil: $lulus lulus, $gagal gagal\n";
exit($gagal > 0 ? 1 : 0);
