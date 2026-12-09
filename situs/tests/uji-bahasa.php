<?php
/**
 * Uji sakelar bahasa Inggris untuk halaman customer.
 *
 * Yang dijaga:
 *  1. Penerjemah: kalimat, kalimat bertag, angka dan bentuk jamak, pola bernama,
 *     atribut, data-*, JSON-LD, pesan WhatsApp, dan hasil terjemahan yang lewat
 *     lagi tidak diterjemahkan dua kali.
 *  2. Kamus: pola valid, templat angka lengkap, tidak ada em dash atau en dash,
 *     tidak ada kata Indonesia yang tertinggal di terjemahan, kamus browser
 *     tidak memuat kalimat artikel.
 *  3. Pilihan bahasa lewat ?lang dan kuki. Halaman talent dan admin tetap
 *     Indonesia walau pengunjung memilih EN.
 *  4. Semua halaman customer versi Inggris tidak menyisakan kalimat Indonesia,
 *     kecuali isi buatan orang (nama, kota, bio, hobi, ulasan).
 *  5. Customer yang sudah masuk: dashboard, pesanan, pesan WhatsApp, galat
 *     formulir, dan email kode.
 *  6. SEO: lang, canonical, hreflang, og:locale, Content-Language, Vary.
 *
 * Akun contoh memakai email @contoh.invalid dan dihapus di akhir.
 * Jalankan dari CLI:  php tests/uji-bahasa.php
 */
if (PHP_SAPI !== 'cli' && !defined('TC_UJI_HTTP')) {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/orders.php';
require_once __DIR__ . '/../includes/bahasa.php';
require_once __DIR__ . '/../includes/otp.php';

header('Content-Type: text/plain; charset=utf-8');

$lulus = 0;
$gagal = 0;

function cek(string $nama, bool $benar, string $info = ''): void
{
    global $lulus, $gagal;
    if ($benar) {
        $lulus++;
        echo '  ok   ' . $nama . "\n";
    } else {
        $gagal++;
        echo '  GAGAL ' . $nama . ($info !== '' ? ' ' . $info : '') . "\n";
    }
}

$pdo = temancerita_db();

/* ------------------------------------------------------------------ */
/* Alat bantu                                                          */
/* ------------------------------------------------------------------ */

/** Permintaan HTTP sungguhan. Header dikumpulkan dari jawaban terakhir. */
function minta(string $jalur, array $opsi = []): array
{
    $header = [];
    $ch = curl_init(rtrim(APP_URL, '/') . $jalur);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => $opsi['ikut'] ?? true,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_HEADERFUNCTION => static function ($c, string $h) use (&$header): int {
            if (stripos($h, 'HTTP/') === 0) {
                $header = [];
            }
            $p = strpos($h, ':');
            if ($p !== false) {
                $header[strtolower(trim(substr($h, 0, $p)))][] = trim(substr($h, $p + 1));
            }
            return strlen($h);
        },
    ]);
    if (isset($opsi['toples'])) {
        curl_setopt($ch, CURLOPT_COOKIEJAR, $opsi['toples']);
        curl_setopt($ch, CURLOPT_COOKIEFILE, $opsi['toples']);
    }
    if (isset($opsi['kuki'])) {
        curl_setopt($ch, CURLOPT_COOKIE, $opsi['kuki']);
    }
    if (isset($opsi['post'])) {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($opsi['post']));
    }
    usleep(60000);
    $badan = (string) curl_exec($ch);
    $hasil = [
        'kode' => (int) curl_getinfo($ch, CURLINFO_HTTP_CODE),
        'badan' => $badan,
        'header' => $header,
        'url' => (string) curl_getinfo($ch, CURLINFO_EFFECTIVE_URL),
    ];
    curl_close($ch);
    return $hasil;
}

function kepala(array $r, string $nama): string
{
    return implode("\n", $r['header'][strtolower($nama)] ?? []);
}

function token_dari(string $html): string
{
    return preg_match('/name="csrf_token" value="([^"]+)"/', $html, $m) ? $m[1] : '';
}

function lang_html(string $html): string
{
    return preg_match('~<html[^>]*\blang="([^"]*)"~i', $html, $m) ? $m[1] : '';
}

const KATA_INDONESIA = [
    'yang', 'dan', 'di', 'ke', 'dari', 'untuk', 'dengan', 'tidak', 'kamu', 'kami', 'aku', 'saya', 'ini', 'itu',
    'ada', 'atau', 'sudah', 'belum', 'bisa', 'akan', 'juga', 'karena', 'kalau', 'saja', 'lebih', 'sampai', 'jam',
    'hari', 'lihat', 'pesan', 'pesanan', 'masuk', 'daftar', 'dulu', 'sesi', 'harga', 'tarif', 'cari', 'pilih',
    'semua', 'baru', 'lagi', 'kembali', 'halaman', 'akun', 'nomor', 'jadi', 'bukan', 'tiap', 'mulai', 'selesai',
    'menit', 'detik', 'bulan', 'tahun', 'bayar', 'dibayar', 'ulasan', 'ngobrol', 'curhat', 'tidur', 'malam',
    'silakan', 'tolong', 'maaf', 'terima', 'kasih', 'berhasil', 'gagal', 'salah', 'wajib', 'harus', 'boleh',
    'perlu', 'coba', 'ulang', 'kirim', 'kode', 'lupa', 'ganti', 'simpan', 'batal', 'lanjut', 'tunggu', 'sedang',
    'sekarang', 'hanya', 'cuma', 'lewat', 'tanpa', 'pada', 'dalam', 'sebelum', 'setelah', 'supaya', 'tapi',
    'masih', 'nama', 'umur', 'kota', 'layanan', 'beri', 'tulis', 'waktu', 'aktif', 'tersedia', 'tempat', 'umum',
    'acara', 'pacar', 'biaya', 'potongan', 'belanja', 'profil', 'foto', 'ubah', 'keluar', 'halo', 'konfirmasi',
    'hubungi', 'nggak', 'gak', 'aja', 'banget', 'bareng', 'gimana', 'apa', 'siapa', 'kapan', 'mana', 'kenapa',
    'berapa', 'hobi', 'tentang', 'tutup', 'buka', 'terverifikasi', 'menunggu', 'teman', 'cerita',
];

function ada_kata_indonesia(string $s): ?string
{
    static $re = null;
    if ($re === null) {
        $re = '~(?<![\p{L}\p{N}_])(?:' . implode('|', KATA_INDONESIA) . ')(?![\p{L}\p{N}_])~iu';
    }
    return preg_match($re, $s, $m) ? $m[0] : null;
}

/** Isi buatan orang yang memang dibiarkan apa adanya. */
function isi_orang(PDO $pdo): array
{
    $isi = [];
    $tambah = static function (string $v) use (&$isi): void {
        $v = bahasa_normal($v);
        if (mb_strlen($v) >= 2) {
            $isi[$v] = true;
        }
    };
    foreach ($pdo->query("SELECT name, city, hobbies, bio FROM talents WHERE is_approved = 1 AND is_active = 1 AND arsip_pada IS NULL")->fetchAll(PDO::FETCH_ASSOC) as $t) {
        foreach (['name', 'city', 'hobbies', 'bio'] as $k) {
            $v = (string) ($t[$k] ?? '');
            $tambah($v);
            if ($k === 'name') {
                $tambah(explode(' ', trim($v))[0]);
            }
            if ($k === 'bio') {
                foreach (preg_split('/\R+/u', $v) ?: [] as $baris) {
                    $tambah($baris);
                }
            }
        }
    }
    if (!function_exists('ulasan_samarkan_nama')) {
        require_once __DIR__ . '/../includes/ulasan.php';
    }
    foreach ($pdo->query("SELECT r.comment, c.name FROM ratings r JOIN customers c ON c.id = r.customer_id")->fetchAll(PDO::FETCH_ASSOC) as $u) {
        $tambah((string) $u['comment']);
        $tambah((string) $u['name']);
        $tambah(ulasan_samarkan_nama((string) $u['name']));
    }
    foreach (['Customer Uji Bahasa', 'Talent Uji Bahasa', 'Kota Uji', 'uji', 'bio uji', 'Uji bahasa, abaikan.'] as $v) {
        $tambah($v);
    }
    /* Huruf kecil semua, yang panjang dicocokkan lebih dulu. */
    $daftar = array_values(array_unique(array_map('mb_strtolower', array_map('strval', array_keys($isi)))));
    usort($daftar, static fn ($a, $b) => mb_strlen($b) <=> mb_strlen($a));
    return $daftar;
}

/**
 * Sisa teks setelah isi buatan orang dibuang, atau null kalau seluruhnya isi
 * orang. Potongan pendek tidak dianggap isi orang hanya karena kebetulan ada
 * di dalam bio seseorang, supaya kata antarmuka yang lupa diterjemahkan
 * (misalnya "Ngobrol") tetap tertangkap.
 */
function tanpa_isi_orang(string $t, array $isiOrang): ?string
{
    $kecil = mb_strtolower($t);
    $potongan = (string) preg_replace('/\s*(?:…|\.\.\.)$/u', '', $kecil);
    $terpotong = $potongan !== $kecil;
    foreach ($isiOrang as $v) {
        if ($v === $kecil) {
            return null;
        }
        /* Bio atau hobi yang dipotong di kartu. */
        if ((mb_strlen($kecil) >= 25 || ($terpotong && mb_strlen($potongan) >= 8)) && mb_strpos($v, $potongan) !== false) {
            return null;
        }
    }
    foreach ($isiOrang as $v) {
        if (mb_strlen($v) >= 3 && mb_stripos($t, $v) !== false) {
            $t = (string) preg_replace('~(?<![\p{L}\p{N}])' . preg_quote($v, '~') . '(?![\p{L}\p{N}])~iu', ' ', $t);
        }
    }
    return $t;
}

/**
 * Kalimat Indonesia yang masih tampil di halaman versi Inggris: teks, atribut
 * yang dibaca orang, meta, dan JSON-LD. Wordmark logo (teman + cerita) dan
 * elemen translate="no" dilewati.
 */
function sisa_indonesia(string $html, array $isiOrang): array
{
    $sisa = [];
    $periksa = static function (string $asal, string $teks) use (&$sisa, $isiOrang): void {
        $t = bahasa_normal($teks);
        if ($t === '' || in_array(mb_strtolower($t), ['teman', 'cerita', 'tc'], true) || ada_kata_indonesia($t) === null) {
            return;
        }
        $bersih = tanpa_isi_orang($t, $isiOrang);
        if ($bersih === null) {
            return;
        }
        $kata = ada_kata_indonesia($bersih);
        if ($kata !== null) {
            $sisa[$asal . ': ' . mb_substr($t, 0, 150)] = $kata;
        }
    };
    $dom = new DOMDocument();
    libxml_use_internal_errors(true);
    $dom->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NOERROR | LIBXML_NOWARNING);
    libxml_clear_errors();
    $xp = new DOMXPath($dom);
    $lewati = 'ancestor::script or ancestor::style or ancestor::noscript or ancestor::template or ancestor::textarea or ancestor::svg or ancestor::*[@translate="no"]';
    foreach ($xp->query('//text()[not(' . $lewati . ')]') ?: [] as $n) {
        $periksa('teks', (string) $n->nodeValue);
    }
    foreach ($xp->query('//*[@placeholder or @title or @aria-label or @alt][not(' . $lewati . ')]') ?: [] as $el) {
        foreach (['placeholder', 'title', 'aria-label', 'alt'] as $a) {
            if ($el instanceof DOMElement && $el->hasAttribute($a)) {
                $periksa('@' . $a, $el->getAttribute($a));
            }
        }
    }
    foreach ($xp->query('//input[@type="submit" or @type="button"][@value]') ?: [] as $el) {
        $periksa('@value', $el->getAttribute('value'));
    }
    foreach ($xp->query('//meta[@content][@name="description" or @property="og:title" or @property="og:description" or @property="og:image:alt" or @name="twitter:title" or @name="twitter:description"]') ?: [] as $el) {
        $periksa('meta', $el->getAttribute('content'));
    }
    foreach ($xp->query('//title') ?: [] as $el) {
        $periksa('title', (string) $el->textContent);
    }
    foreach ($xp->query('//script[@type="application/ld+json"]') ?: [] as $el) {
        $data = json_decode((string) $el->textContent, true);
        if (!is_array($data)) {
            $sisa['json-ld tidak terbaca'] = '-';
            continue;
        }
        array_walk_recursive($data, static function ($v, $k) use ($periksa) {
            if (is_string($v) && !preg_match('~^https?://~', $v)
                && !in_array((string) $k, ['@context', '@type', '@id', 'url', 'image', 'logo', 'sameAs', 'item', 'email', 'telephone'], true)) {
                $periksa('json-ld ' . $k, $v);
            }
        });
    }
    foreach ($xp->query('//a[contains(@href, "wa.me/") and contains(@href, "text=")]') ?: [] as $el) {
        if (preg_match('~[?&]text=([^&#]*)~', $el->getAttribute('href'), $m)) {
            foreach (preg_split('/\R/u', rawurldecode(str_replace('+', ' ', $m[1]))) ?: [] as $baris) {
                $periksa('wa', $baris);
            }
        }
    }
    return $sisa;
}

/** Sisa templat kamus yang bocor ke halaman: [satu|banyak], {t1}, Rp#. */
function sisa_templat(string $html): array
{
    $teks = strip_tags((string) preg_replace('~<(script|style)\b.*?</\1>~is', '', $html));
    $hasil = [];
    if (preg_match_all('~\[[^\]\[|<>]{1,30}\|[^\]\[|<>]{1,30}\]|\{[tl]?\d\}|Rp#|(?<![\w&])#\d?(?=[\s/.,]|$)~u', $teks, $m)) {
        foreach ($m[0] as $x) {
            $hasil[$x] = true;
        }
    }
    return array_keys($hasil);
}

function ringkas(array $sisa, int $maks = 6): string
{
    $baris = [];
    foreach (array_slice($sisa, 0, $maks, true) as $k => $v) {
        $baris[] = is_int($k) ? (string) $v : ('[' . $v . '] ' . $k);
    }
    return "\n        " . implode("\n        ", $baris) . (count($sisa) > $maks ? "\n        … " . (count($sisa) - $maks) . ' lagi' : '');
}

/* ------------------------------------------------------------------ */
echo "\n== 1. Penerjemah ==\n";
/* ------------------------------------------------------------------ */

bahasa_paksa('en');
cek('menu', bahasa_html('<li><a href="/#talents">Temukan Teman</a></li>') === '<li><a href="/#talents">Find a Friend</a></li>');
$h = bahasa_html('<div class="hero-pil"><span class="tc-titik"></span>152 talent aktif, 1 online sekarang</div>');
cek('angka dan bentuk jamak', strpos($h, '152 active talents, 1 online now') !== false, $h);
$h = bahasa_html('<div>1 talent aktif, 3 online sekarang</div>');
cek('bentuk tunggal', strpos($h, '1 active talent, 3 online now') !== false, $h);
$h = bahasa_html('<div class="talent-rate"><span class="rate-mulai">mulai</span> <strong>Rp20.000/jam</strong></div>');
cek('harga gaya Inggris', strpos($h, 'from</span> <strong>Rp20,000/hour</strong>') !== false, $h);
$h = bahasa_html('<p class="modal-login-note">Kamu perlu <a href="login-customer.php">login sebagai customer</a> dulu untuk memesan sesi.</p>');
cek('kalimat bertautan', strpos($h, 'You need to <a href="login-customer.php">log in as a customer</a> first to book a session.') !== false, $h);
$h = bahasa_html('<button aria-label="Buka menu" title="Terverifikasi KTP"></button>');
cek('atribut', strpos($h, 'aria-label="Open menu"') !== false && strpos($h, 'title="ID verified"') !== false, $h);
$h = bahasa_html('<button data-ket="Jakarta · 24 tahun" data-layanan="Chat|Rental Offline" data-tarif="Mulai Rp20.000/jam">x</button>');
cek('data-* untuk jendela foto', strpos($h, 'data-ket="Jakarta · 24 years old"') !== false
    && strpos($h, 'data-layanan="Chat|Offline Date"') !== false && strpos($h, 'data-tarif="From Rp20,000/hour"') !== false, $h);
$h = bahasa_html('<script>var a = "Temukan Teman";</script><style>.x:after{content:"Masuk"}</style><p>Masuk <span translate="no">Masuk</span></p>');
cek('script, style, dan translate="no" tidak disentuh',
    $h === '<script>var a = "Temukan Teman";</script><style>.x:after{content:"Masuk"}</style><p>Log in <span translate="no">Masuk</span></p>', $h);
$h = bahasa_html('<p>Tom &amp; Jerry &lt;3</p><textarea placeholder="Nama lengkap">Masuk</textarea>');
cek('entitas dan isi textarea utuh', $h === '<p>Tom &amp; Jerry &lt;3</p><textarea placeholder="Full name">Masuk</textarea>', $h);
$h = bahasa_html('<h3><span class="talent-nama">Nadia Putri</span><span class="kf-umur">, 23</span></h3>');
cek('nama orang dibiarkan', $h === '<h3><span class="talent-nama">Nadia Putri</span><span class="kf-umur">, 23</span></h3>', $h);

/* Tulisan orang tidak boleh tersentuh kamus pola, misalnya bio yang dibuka
   dengan "Halo ..., ..." atau hobi yang dibuka dengan "Foto ...". */
$syarat = "is_approved = 1 AND is_active = 1 AND arsip_pada IS NULL";
$bio = (string) $pdo->query("SELECT bio FROM talents WHERE $syarat AND bio LIKE 'Halo %,%' LIMIT 1")->fetchColumn();
if ($bio === '') {
    $bio = (string) $pdo->query("SELECT bio FROM talents WHERE $syarat AND CHAR_LENGTH(bio) > 40 LIMIT 1")->fetchColumn();
}
$asliHtml = '<p class="profil-bio">' . nl2br(htmlspecialchars(trim($bio), ENT_QUOTES, 'UTF-8')) . '</p>';
$GLOBALS['__bahasa_asli'] = [];
$h = bahasa_html($asliHtml);
cek('bio talent tidak disentuh kamus', $bio !== '' && $h === $asliHtml, $h);
$titip = bahasa_sisip_asli('<html><body><p>x</p></body></html>');
cek('bio yang dibiarkan dititipkan ke browser', strpos($titip, '<script type="application/json" id="tc-isi-asli">') !== false
    && strpos($titip, "</script>\n</body>") !== false);
cek('halaman tanpa tulisan orang tidak berubah', bahasa_sisip_asli('<html><body></body></html>') === '<html><body></body></html>');
$hobi = (string) $pdo->query("SELECT hobbies FROM talents WHERE $syarat AND CHAR_LENGTH(hobbies) >= 12 AND hobbies LIKE '% %' ORDER BY hobbies LIKE 'Foto %' DESC LIMIT 1")->fetchColumn();
cek('hobi talent tidak disentuh kamus', $hobi !== '' && bahasa_teks($hobi) === $hobi, bahasa_teks($hobi));
$ulasan = (string) $pdo->query("SELECT comment FROM ratings WHERE CHAR_LENGTH(comment) >= 12 AND comment LIKE '% %' LIMIT 1")->fetchColumn();
cek('isi ulasan tidak disentuh kamus', $ulasan === '' || bahasa_teks($ulasan) === bahasa_rapikan_angka($ulasan) || bahasa_teks($ulasan) === $ulasan);
cek('jadwal aktif talent', bahasa_teks('Sen-Jum 19.00-23.00, Sab 10.00-02.00') === 'Mon-Fri 19:00-23:00, Sat 10:00-02:00');
cek('tanggal', bahasa_teks('30 Agu 2026 13:59') === '30 Aug 2026 13:59' && bahasa_teks('Customer sejak Okt 2026') === 'Customer since Oct 2026');
cek('desimal rating', bahasa_teks('★ 4,8') === '★ 4.8');
cek('email dan akun @ tidak dianggap belum diterjemahkan',
    bahasa_teks_inti('admin@temanceritaa.com') === 'admin@temanceritaa.com' && bahasa_teks_inti('@temanceritaa.co') === '@temanceritaa.co');

$wa = 'https://wa.me/6281234?text=' . rawurlencode("Halo TemanCerita! 👋\nSaya ingin memesan sesi berikut:\nDurasi: 2 jam\nNama saya: Budi");
$h = bahasa_html('<a href="' . htmlspecialchars($wa) . '">x</a>');
preg_match('~text=([^"&]*)~', $h, $m);
$pesan = rawurldecode($m[1] ?? '');
cek('pesan WhatsApp di tautan wa.me', strpos($pesan, "I'd like to book this session:") !== false && strpos($pesan, 'Length: 2 hours') !== false
    && strpos($pesan, 'My name: Budi') !== false, $pesan);
$sekali = bahasa_teks_baris("Halo TemanCerita!\nDurasi: 1 jam");
cek('hasil terjemahan tidak diterjemahkan dua kali', bahasa_teks_baris($sekali) === $sekali, bahasa_teks_baris($sekali));

$h = bahasa_html('<script type="application/ld+json">{"@context":"https://schema.org","@type":"WebSite","name":"Jasa Teman Ngobrol & Sleep Call Online 24 Jam | TemanCerita","inLanguage":"id-ID","url":"https://temanceritaa.com/","publisher":{"@type":"Organization","contactPoint":{"@type":"ContactPoint","availableLanguage":["id"]},"address":{"@type":"PostalAddress","addressCountry":"ID"}}}</script>');
$ld = json_decode((string) preg_replace('~^<script[^>]*>|</script>$~', '', $h), true);
cek('JSON-LD diterjemahkan, inLanguage jadi en, kode bahasa dan negara utuh',
    is_array($ld) && $ld['inLanguage'] === 'en' && strpos($ld['name'], 'Someone to Talk To') === 0
    && $ld['publisher']['contactPoint']['availableLanguage'] === ['id'] && $ld['publisher']['address']['addressCountry'] === 'ID'
    && $ld['url'] === 'https://temanceritaa.com/', $h);

$desk = [
    'Ngobrol, curhat, atau sleep call bareng Nabil (28, Tegal). Chat, Voice Call, Pacar Virtual. Tarif mulai Rp30.000/jam. Pesan langsung di TemanCerita.'
        => 'Chat, vent, or have a sleep call with Nabil (28, Tegal). Chat, Voice Call, Virtual Partner. Rates from Rp30,000/hour. Book directly on TemanCerita.',
    'Ngobrol, curhat, atau sleep call bareng Nabil (28, Tegal). Chat. Tarif Rp30.000/jam. Pesan langsung di TemanCerita.'
        => 'Chat, vent, or have a sleep call with Nabil (28, Tegal). Chat. Rate: Rp30,000/hour. Book directly on TemanCerita.',
    'Ngobrol, curhat, atau sleep call bareng Nabil (28, Kabupaten Tegal). Chat, Voice Call. Tarif mulai Rp30.000/jam. Pesan langsung di Tem'
        => 'Chat, vent, or have a sleep call with Nabil (28, Kabupaten Tegal). Chat, Voice Call. Rates from Rp30,000/hour. Book directly on TemanCerita.',
    'Ngobrol, curhat, atau sleep call bareng Nabil (28, Kabupaten Tegal). Chat, Voice Call, Pacar Vir'
        => 'Chat, vent, or have a sleep call with Nabil (28, Kabupaten Tegal) on TemanCerita.',
];
$semua = true;
$contohSalah = '';
foreach ($desk as $id => $en) {
    if (bahasa_teks($id) !== $en) {
        $semua = false;
        $contohSalah = bahasa_teks($id);
    }
}
cek('deskripsi profil talent, termasuk yang terpotong 180 karakter', $semua, $contohSalah);

$pola = [
    'Level Setia · potongan 3%' => 'Loyal level · 3% off',
    'Selesaikan pembayaran order #12 dengan Nadia Putri' => 'Complete payment for order #12 with Nadia Putri',
    'Beri rating untuk Nadia Putri' => 'Rate your session with Nadia Putri',
    'Bagaimana sesimu bersama Nadia Putri?' => 'How was your session with Nadia Putri?',
    'hemat 5% dari level kamu' => 'you saved 5% with your level',
    '4.8 dari 3 rating' => '4.8 from 3 ratings',
];
$semua = true;
$contohSalah = '';
foreach ($pola as $id => $en) {
    if (bahasa_teks($id) !== $en) {
        $semua = false;
        $contohSalah = $id . ' => ' . bahasa_teks($id);
    }
}
cek('kalimat bernama di dashboard customer', $semua, $contohSalah);
$h = bahasa_html('<span>Kurang <b>Rp365.000</b> lagi ke Setia (potongan 3%)</span>');
cek('kalimat bertag dengan harga di tengah', strpos($h, 'Spend <b>Rp365,000</b> more to reach Loyal (3% off)') !== false, $h);
$h = bahasa_html('<p>Angka di atas adalah gambaran pasar secara umum, bukan harga resmi kami. Tarif di TemanCerita ditentukan masing-masing talent mulai dari Rp27.000 per jam, dan bisa kamu lihat di kartu profilnya sebelum memesan. Rincian per paket ada di <a href="/#talents">daftar talent beserta tarifnya</a>.</p>');
cek('kalimat artikel tetap cocok kalau tarif minimum berubah', strpos($h, 'Rp27,000 per hour') !== false && ada_kata_indonesia(strip_tags($h)) === null, $h);
bahasa_paksa('id');
cek('mode Indonesia: bahasa_en() false', bahasa_en() === false);
bahasa_paksa('en');

/* ------------------------------------------------------------------ */
echo "\n== 2. Kamus ==\n";
/* ------------------------------------------------------------------ */

$data = require __DIR__ . '/../includes/bahasa/en.php';
$masalah = [];
foreach (['umum', 'halaman', 'klien', 'angka', 'halaman_angka'] as $bagian) {
    foreach ((array) ($data[$bagian] ?? []) as $id => $en) {
        $id = (string) $id;
        $en = (string) $en;
        if ($en === '') {
            $masalah[] = 'kosong: ' . $id;
        }
        if (preg_match('/[\x{2014}\x{2013}]/u', $en)) {
            $masalah[] = 'dash: ' . mb_substr($en, 0, 80);
        }
        $bersih = (string) preg_replace(['~<[^>]+>~', '~https?://\S+|healing119\.id|temanceritaa\.\w+~'], ' ', $en);
        if ($id !== $en && ada_kata_indonesia($bersih) !== null && !in_array($en, ['teman', 'cerita'], true)) {
            $masalah[] = 'kata Indonesia "' . ada_kata_indonesia($bersih) . '" di: ' . mb_substr($en, 0, 80);
        }
        if (in_array($bagian, ['angka', 'halaman_angka'], true) && strpos($id, '#') === false) {
            $masalah[] = 'templat angka tanpa #: ' . $id;
        }
    }
}
foreach ((array) $data['pola'] as $p) {
    if (@preg_match('~' . str_replace('~', '\~', (string) $p[0]) . '~u', '') === false) {
        $masalah[] = 'pola rusak: ' . $p[0];
    }
    if (preg_match('/[\x{2014}\x{2013}]/u', (string) $p[1])) {
        $masalah[] = 'dash di pola: ' . $p[1];
    }
}
cek('kamus bersih: tanpa dash, tanpa kata Indonesia tertinggal, pola valid', !$masalah, ringkas($masalah));
$K = bahasa_kamus();
cek('ukuran kamus masuk akal', count($K['teks']) > 900 && count($K['angka']) > 50 && count($K['pola']) > 40,
    count($K['teks']) . '/' . count($K['angka']) . '/' . count($K['pola']));
$klien = bahasa_kamus_klien();
$jsonKlien = (string) json_encode($klien, JSON_UNESCAPED_UNICODE);
cek('kamus browser tanpa kalimat artikel dan cukup ringan', strpos($jsonKlien, 'Pukul satu pagi') === false
    && strpos($jsonKlien, 'Angka di atas adalah gambaran pasar') === false && strlen($jsonKlien) < 90000, strlen($jsonKlien) . ' byte');

/* ------------------------------------------------------------------ */
echo "\n== 3. Pilihan bahasa ==\n";
/* ------------------------------------------------------------------ */

$toples = (string) tempnam(sys_get_temp_dir(), 'tc-bhs');
$r = minta('/', ['toples' => $toples]);
cek('tanpa pilihan: Indonesia', $r['kode'] === 200 && lang_html($r['badan']) === 'id'
    && strpos($r['badan'], 'bahasa-kamus.php') === false && stripos(kepala($r, 'content-language'), 'en') === false);
$r = minta('/?lang=en', ['toples' => $toples]);
$kuki = kepala($r, 'set-cookie');
cek('?lang=en: halaman Inggris', $r['kode'] === 200 && lang_html($r['badan']) === 'en' && strpos($r['badan'], 'Find a Friend') !== false);
cek('kuki pilihan disimpan setahun, HttpOnly, Secure, Lax', strpos($kuki, 'tc_bahasa=en') !== false && stripos($kuki, 'httponly') !== false
    && stripos($kuki, 'secure') !== false && stripos($kuki, 'samesite=lax') !== false && stripos($kuki, 'max-age=31536000') !== false, $kuki);
cek('Content-Language en dan Vary: Cookie', stripos(kepala($r, 'content-language'), 'en') !== false && stripos(kepala($r, 'vary'), 'cookie') !== false);
cek('skrip penerjemah browser dimuat', strpos($r['badan'], '/bahasa-kamus.php?v=') !== false && strpos($r['badan'], '/assets/js/bahasa.js?v=') !== false);
$r = minta('/rental-offline.php', ['toples' => $toples]);
cek('kuki berlaku di halaman berikutnya tanpa ?lang', lang_html($r['badan']) === 'en' && strpos($r['badan'], 'Offline Date') !== false);
foreach (['/login-talent.php', '/register-talent.php', '/admin/login.php'] as $j) {
    $r = minta($j, ['toples' => $toples]);
    cek('tetap Indonesia walau memilih EN: ' . $j, in_array($r['kode'], [200, 302, 403], true) && lang_html($r['badan']) === 'id'
        && strpos($r['badan'], 'bahasa.js') === false && strpos($r['badan'], 'bahasa-pilih') === false, 'kode ' . $r['kode'] . ' lang ' . lang_html($r['badan']));
}
$r = minta('/?lang=id', ['toples' => $toples]);
cek('?lang=id mengembalikan ke Indonesia', lang_html($r['badan']) === 'id' && strpos(kepala($r, 'set-cookie'), 'tc_bahasa=id') !== false);
$r = minta('/rental-offline.php', ['toples' => $toples]);
cek('pilihan Indonesia ikut tersimpan', lang_html($r['badan']) === 'id');
$r = minta('/?lang=xx', ['kuki' => 'tc_bahasa=en']);
cek('nilai ?lang yang tidak dikenal diabaikan', lang_html($r['badan']) === 'en');

/* ------------------------------------------------------------------ */
echo "\n== 4. SEO dan tombol ID/EN ==\n";
/* ------------------------------------------------------------------ */

$r = minta('/rental-offline.php?utm_source=ig&lang=en');
$b = $r['badan'];
preg_match('~<link rel="canonical" href="([^"]+)"~', $b, $kan);
cek('canonical versi Inggris memakai ?lang=en', ($kan[1] ?? '') === rtrim(APP_URL, '/') . '/rental-offline.php?lang=en', $kan[1] ?? '(tidak ada)');
cek('og:locale en_US dan og:url versi Inggris', strpos($b, 'property="og:locale" content="en_US"') !== false
    && strpos($b, 'property="og:url" content="' . rtrim(APP_URL, '/') . '/rental-offline.php?lang=en"') !== false);
if (BAHASA_TAYANG) {
    cek('hreflang id, en, dan x-default', strpos($b, 'hreflang="id" href="' . rtrim(APP_URL, '/') . '/rental-offline.php"') !== false
        && strpos($b, 'hreflang="en" href="' . rtrim(APP_URL, '/') . '/rental-offline.php?lang=en"') !== false
        && strpos($b, 'hreflang="x-default" href="' . rtrim(APP_URL, '/') . '/rental-offline.php"') !== false);
    cek('tombol ID/EN di bilah atas dan menu HP, EN aktif', substr_count($b, 'class="bahasa-pilih') === 2
        && (bool) preg_match('~<a href="[^"]*lang=en"[^>]*aria-current="true"~', $b));
    cek('tombol ID mempertahankan parameter lain', strpos($b, 'href="/rental-offline.php?utm_source=ig&amp;lang=id"') !== false);
    $r = minta('/rental-offline.php');
    cek('tombol juga ada di versi Indonesia, ID aktif', substr_count($r['badan'], 'class="bahasa-pilih') === 2
        && (bool) preg_match('~<a href="[^"]*lang=id"[^>]*aria-current="true"~', $r['badan']));
} else {
    cek('tombol dan hreflang belum tampil (BAHASA_TAYANG false)', strpos($b, 'bahasa-pilih') === false && strpos($b, 'hreflang=') === false);
}
$r = minta('/bahasa-kamus.php?v=' . rawurlencode(bahasa_versi()));
$js = $r['badan'];
$json = json_decode((string) preg_replace('~^window\.TC_KAMUS=|;\s*$~', '', trim($js)), true);
cek('kamus browser: JavaScript valid, bisa di-cache lama', $r['kode'] === 200 && stripos(kepala($r, 'content-type'), 'javascript') !== false
    && stripos(kepala($r, 'cache-control'), 'immutable') !== false && is_array($json) && isset($json['t'], $json['a'], $json['p']), kepala($r, 'cache-control'));

/* ------------------------------------------------------------------ */
echo "\n== 5. Halaman customer versi Inggris ==\n";
/* ------------------------------------------------------------------ */

$isiOrang = isi_orang($pdo);
$jalur = [
    '/', '/rental-offline.php', '/rental-pacar-kondangan.php', '/apa-itu-sleep-call.php', '/apakah-jasa-teman-ngobrol-aman.php',
    '/pacar-virtual.php', '/susah-tidur-overthinking.php', '/tarif-sleep-call.php', '/teman-curhat-online.php',
    '/teman-ngobrol-malam.php', '/teman-ngobrol-online.php', '/kebijakan-privasi.php', '/login-customer.php',
    '/register-customer.php', '/forgot-password.php', '/forgot-password.php?role=customer',
    '/verify-otp.php?role=customer&email=' . rawurlencode('uji@contoh.invalid'),
];
foreach ([
    "SELECT t.id FROM talents t WHERE t.is_approved = 1 AND t.is_active = 1 AND t.arsip_pada IS NULL AND t.akun_uji = 0 AND t.ktp_status = 'terverifikasi' AND EXISTS (SELECT 1 FROM ratings r WHERE r.talent_id = t.id) LIMIT 1",
    "SELECT id FROM talents WHERE is_approved = 1 AND is_active = 1 AND arsip_pada IS NULL AND akun_uji = 0 AND ktp_status <> 'terverifikasi' LIMIT 1",
    "SELECT id FROM talents WHERE is_approved = 1 AND is_active = 1 AND arsip_pada IS NULL AND akun_uji = 0 AND offline_verified = 1 LIMIT 1",
] as $sql) {
    $id = (int) $pdo->query($sql)->fetchColumn();
    if ($id > 0) {
        $jalur[] = '/talent/' . $id;
    }
}
$jalur = array_values(array_unique($jalur));
foreach ($jalur as $j) {
    $r = minta($j, ['kuki' => 'tc_bahasa=en']);
    $sisa = sisa_indonesia($r['badan'], $isiOrang);
    $templat = sisa_templat($r['badan']);
    $galatPhp = preg_match('~(Warning|Notice|Fatal error|Deprecated)</b>:|Uncaught ~', $r['badan']);
    cek('EN bersih: ' . $j, $r['kode'] === 200 && lang_html($r['badan']) === 'en' && !$sisa && !$templat && !$galatPhp,
        'kode ' . $r['kode'] . ($sisa ? ringkas($sisa) : '') . ($templat ? ' templat: ' . implode(', ', $templat) : '') . ($galatPhp ? ' galat PHP' : ''));
}
$r = minta('/talent/999999999-tidak-ada', ['kuki' => 'tc_bahasa=en']);
cek('profil yang tidak ada: 404 dan berbahasa Inggris', $r['kode'] === 404 && strpos($r['badan'], 'This profile is no longer available') !== false
    && !sisa_indonesia($r['badan'], $isiOrang), 'kode ' . $r['kode']);

/* Formulir yang salah isi. */
$toples = (string) tempnam(sys_get_temp_dir(), 'tc-bhs');
minta('/?lang=en', ['toples' => $toples]);
$r = minta('/login-customer.php', ['toples' => $toples]);
$r = minta('/login-customer.php', ['toples' => $toples, 'post' => ['csrf_token' => token_dari($r['badan']), 'email' => 'tidak-ada@contoh.invalid', 'password' => 'salahsalah']]);
cek('galat masuk dalam bahasa Inggris', lang_html($r['badan']) === 'en' && !sisa_indonesia($r['badan'], $isiOrang)
    && (bool) preg_match('~alert~', $r['badan']), ringkas(sisa_indonesia($r['badan'], $isiOrang)));
$r = minta('/register-customer.php', ['toples' => $toples]);
$r = minta('/register-customer.php', ['toples' => $toples, 'post' => ['csrf_token' => token_dari($r['badan']), 'name' => '', 'email' => 'bukan-email', 'phone' => '12', 'password' => '1', 'password_confirm' => '2']]);
cek('galat daftar dalam bahasa Inggris', lang_html($r['badan']) === 'en' && !sisa_indonesia($r['badan'], $isiOrang), ringkas(sisa_indonesia($r['badan'], $isiOrang)));
$r = minta('/forgot-password.php', ['toples' => $toples, 'post' => ['csrf_token' => 'kedaluwarsa', 'step' => 'request', 'role' => 'customer', 'email' => 'tidak-ada@contoh.invalid']]);
cek('halaman sesi kedaluwarsa dalam bahasa Inggris', lang_html($r['badan']) === 'en' && strpos($r['badan'], 'Try again') !== false
    && !sisa_indonesia($r['badan'], $isiOrang), ringkas(sisa_indonesia($r['badan'], $isiOrang)));

/* ------------------------------------------------------------------ */
echo "\n== 6. Customer yang sudah masuk ==\n";
/* ------------------------------------------------------------------ */

$email = 'uji-bahasa-' . bin2hex(random_bytes(5)) . '@contoh.invalid';
$sandi = 'SandiUjiBahasa9';
$idCust = 0;
$idTal = 0;
try {
    $pdo->prepare('INSERT INTO customers (name, email, phone, password_hash, is_verified, created_at) VALUES (?, ?, ?, ?, 1, NOW())')
        ->execute(['Customer Uji Bahasa', $email, '0812' . random_int(10000000, 99999999), password_hash($sandi, PASSWORD_DEFAULT)]);
    $idCust = (int) $pdo->lastInsertId();
    $pdo->prepare("INSERT INTO talents (name, email, phone, password_hash, age, gender, city, minat, hobbies, bio, rate_per_hour, services, is_approved, is_active, is_verified, akun_uji, applied_service, created_at)
                   VALUES (?, ?, ?, ?, 24, 'P', 'Kota Uji', 'curhat', 'uji', 'bio uji', 30000, 'chat,sleep_call,voice_call', 1, 1, 1, 1, 'online', NOW())")
        ->execute(['Talent Uji Bahasa', 'uji-bahasa-t-' . bin2hex(random_bytes(5)) . '@contoh.invalid', '0813' . random_int(10000000, 99999999), password_hash(bin2hex(random_bytes(8)), PASSWORD_DEFAULT)]);
    $idTal = (int) $pdo->lastInsertId();

    $o1 = create_order($pdo, $idCust, $idTal, 60, 'online', 'chat');
    $o2 = create_order($pdo, $idCust, $idTal, 120, 'online', 'sleep_call');
    $o3 = create_order($pdo, $idCust, $idTal, 90, 'online', 'voice_call');
    order_tandai_dibayar($pdo, (int) $o2['order_id']);
    order_tandai_dibayar($pdo, (int) $o3['order_id']);
    update_order_status($pdo, (int) $o3['order_id'], $idTal, 'completed');

    $toples = (string) tempnam(sys_get_temp_dir(), 'tc-bhs');
    minta('/?lang=en', ['toples' => $toples]);
    $r = minta('/login-customer.php', ['toples' => $toples]);
    $r = minta('/login-customer.php', ['toples' => $toples, 'post' => ['csrf_token' => token_dari($r['badan']), 'email' => $email, 'password' => $sandi]]);
    cek('masuk lewat halaman Inggris', strpos($r['url'], 'dashboard-customer.php') !== false || strpos($r['badan'], 'Customer Dashboard') !== false, $r['url']);

    foreach (['/dashboard-customer.php', '/', '/pesanan-dibuat.php?id=' . (int) $o1['order_id']] as $j) {
        $r = minta($j, ['toples' => $toples]);
        $sisa = sisa_indonesia($r['badan'], $isiOrang);
        cek('EN bersih setelah masuk: ' . preg_replace('~\?id=\d+~', '?id=…', $j), $r['kode'] === 200 && lang_html($r['badan']) === 'en' && !$sisa && !sisa_templat($r['badan']),
            ringkas($sisa) . implode(', ', sisa_templat($r['badan'])));
    }
    $r = minta('/dashboard-customer.php', ['toples' => $toples]);
    cek('dashboard: kalimat bernama ikut diterjemahkan', strpos($r['badan'], 'Complete payment for order #' . (int) $o1['order_id'] . ' with Talent Uji Bahasa') !== false
        && strpos($r['badan'], 'Rate your session with Talent Uji Bahasa') !== false);
    $r = minta('/pesanan-dibuat.php?id=' . (int) $o1['order_id'], ['toples' => $toples]);
    preg_match('~wa\.me/[^"]*[?&]text=([^"&]*)~', $r['badan'], $m);
    $pesan = rawurldecode(str_replace('+', ' ', $m[1] ?? ''));
    cek('pesan WhatsApp pesanan dalam bahasa Inggris', strpos($pesan, 'Order code: #' . (int) $o1['order_id']) !== false
        && strpos($pesan, 'Length: 1 hour') !== false && ada_kata_indonesia(str_replace(['Customer Uji Bahasa', 'Talent Uji Bahasa'], '', $pesan)) === null, $pesan);
    preg_match('~<textarea[^>]*>(.*?)</textarea>~s', $r['badan'], $m);
    $salinan = html_entity_decode($m[1] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8');
    cek('pesan yang bisa disalin sama dengan isi tautan', $salinan === '' || bahasa_normal($salinan) === bahasa_normal($pesan), $salinan);

    /* Pesan galat di dashboard. */
    $r = minta('/dashboard-customer.php', ['toples' => $toples]);
    $tok = token_dari($r['badan']);
    minta('/dashboard-customer.php', ['toples' => $toples, 'post' => ['csrf_token' => $tok, 'action' => 'update_password', 'current_password' => 'salah', 'new_password' => '1', 'new_password_confirm' => '2']]);
    $r = minta('/dashboard-customer.php', ['toples' => $toples]);
    cek('galat ganti password dalam bahasa Inggris', !sisa_indonesia($r['badan'], $isiOrang), ringkas(sisa_indonesia($r['badan'], $isiOrang)));
    $r = minta('/', ['toples' => $toples]);
    minta('/create-order.php', ['toples' => $toples, 'post' => ['csrf_token' => token_dari($r['badan']), 'talent_id' => $idTal, 'duration_minutes' => 7, 'service_type' => 'online', 'service_code' => 'chat']]);
    $r = minta('/', ['toples' => $toples]);
    cek('galat pemesanan di beranda dalam bahasa Inggris', !sisa_indonesia($r['badan'], $isiOrang), ringkas(sisa_indonesia($r['badan'], $isiOrang)));
    minta('/logout.php?as=customer', ['toples' => $toples]);
} catch (Throwable $e) {
    cek('alur customer contoh berjalan tanpa galat', false, $e->getMessage() . ' @' . basename($e->getFile()) . ':' . $e->getLine());
} finally {
    foreach ([
        ['DELETE FROM ratings WHERE customer_id = ?', [$idCust]],
        ['DELETE FROM orders WHERE customer_id = ?', [$idCust]],
        ['DELETE FROM customers WHERE id = ?', [$idCust]],
        ['DELETE FROM talents WHERE id = ?', [$idTal]],
        ['DELETE FROM login_attempts WHERE identifier LIKE ?', ['%contoh.invalid%']],
        ['DELETE FROM otp_codes WHERE email LIKE ?', ['%contoh.invalid']],
    ] as [$sql, $arg]) {
        try {
            $pdo->prepare($sql)->execute($arg);
        } catch (Throwable $e) {
            // tabel pilihan, boleh tidak ada
        }
    }
}
$sisaAkun = (int) $pdo->query("SELECT (SELECT COUNT(*) FROM customers WHERE email LIKE 'uji-bahasa-%@contoh.invalid') + (SELECT COUNT(*) FROM talents WHERE email LIKE 'uji-bahasa-t-%@contoh.invalid')")->fetchColumn();
cek('akun contoh sudah dihapus', $sisaAkun === 0, (string) $sisaAkun);

/* ------------------------------------------------------------------ */
echo "\n== 7. Email kode ==\n";
/* ------------------------------------------------------------------ */

if (function_exists('otp_isi_email')) {
    bahasa_paksa('en');
    foreach (['verify', 'reset'] as $tujuan) {
        [$judul, $teks, $html] = otp_isi_email($tujuan, 'Nadia', '482913');
        $semua = $judul . "\n" . $teks . "\n" . strip_tags($html);
        cek('email ' . $tujuan . ' dalam bahasa Inggris', ada_kata_indonesia(str_replace(['temanceritaa.com', 'teman', 'cerita'], '', $semua)) === null
            && strpos($teks, 'Your code: 482913') !== false && strpos($html, 'YOUR CODE') !== false && strpos($teks, 'Hi Nadia,') === 0, $semua);
    }
    bahasa_paksa('id');
    [$judul, $teks] = otp_isi_email('verify', 'Nadia', '482913');
    cek('email versi Indonesia tidak berubah', $judul === 'Kode verifikasi akun TemanCerita' && strpos($teks, 'Kode kamu: 482913') !== false);
    bahasa_paksa(null);
} else {
    cek('otp_isi_email tersedia', false);
}

echo "\nHasil: $lulus lulus, $gagal gagal\n";
