<?php
/**
 * uji-ajak-ulasan.php
 *
 * Menjaga ajakan menilai yang dikirim begitu talent menandai sesi selesai.
 *
 * Latar masalahnya: 11 Nov 2026 situs cuma punya 25 ulasan dari 14 talent
 * padahal ordernya sudah ratusan, karena tidak pernah ada yang mengajak
 * customer menilai.
 *
 * Yang paling mudah rusak di sini bukan isi emailnya, tapi tiga hal yang
 * akibatnya baru terasa setelah mengenai orang sungguhan:
 *
 *   1. Terkirim dua kali. Menandai selesai dua kali tidak boleh mengirim dua
 *      email. Penjaganya bukan kolom penanda baru, tapi UPDATE yang bersyarat
 *      status masih 'pending'. Kalau syarat itu hilang, dobelnya kembali.
 *   2. Terkirim ke alamat penampung. Pemesan tamu dapat email
 *      @tamu.temanceritaa.com yang tidak pernah sampai ke siapa pun. Kiriman
 *      ke sana cuma menambah angka gagal dan memakan jatah kirim.
 *   3. Gagal kirim menggagalkan penandaan selesai. Uang talent tergantung
 *      status ini. Email bermasalah tidak boleh menahan sesuatu yang jauh
 *      lebih penting.
 *
 * Fungsi isinya dijalankan sungguhan dengan app_setting() dan smtp_send()
 * diganti pengganti, jadi tidak perlu database dan tidak ada email terkirim.
 *
 * Jalankan: php tests/uji-ajak-ulasan.php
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

if (!defined('APP_URL')) { define('APP_URL', 'https://temanceritaa.com'); }

$GLOBALS['terkirim'] = [];
if (!function_exists('app_setting')) {
    function app_setting(PDO $pdo, string $key, ?string $default = null): ?string { return $default; }
}
if (!function_exists('smtp_send')) {
    function smtp_send(PDO $pdo, string $ke, string $nama, string $judul, string $html, string $teks, string $keperluan): array
    {
        $GLOBALS['terkirim'][] = compact('ke', 'judul', 'keperluan');
        return ['ok' => true];
    }
}

/*
 * ulasan-ajak.php me-require mailer.php, dan mailer.php mendefinisikan
 * app_setting() serta smtp_send() sungguhan. Kalau dimuat apa adanya,
 * pengganti di atas bentrok dan uji ini mati sebelum mulai.
 *
 * Jadi berkasnya dimuat tanpa baris require itu. Isi fungsinya tetap yang
 * asli, dibaca langsung dari berkas, bukan disalin ke sini. Baris require-nya
 * sendiri tetap diperiksa keberadaannya di bagian 7, supaya menghapusnya di
 * sini tidak menyembunyikan kalau suatu saat require-nya benar-benar hilang.
 */
$sumberAjak = (string) @file_get_contents($akar . '/includes/ulasan-ajak.php');
if ($sumberAjak === '') {
    echo "uji-ajak-ulasan: includes/ulasan-ajak.php tidak terbaca\n";
    exit(1);
}
eval(preg_replace(
    "#^require_once __DIR__ \. '/mailer\.php';#m",
    '',
    preg_replace('/^\s*<\?php/', '', $sumberAjak, 1)
));

try {
    $pdo = new PDO('sqlite::memory:');
} catch (Throwable $e) {
    echo "uji-ajak-ulasan: PDO sqlite tidak tersedia\n";
    exit(1);
}

/* ── 1. Mana yang dianggap email sungguhan ─────────────────────────────── */

periksa('email biasa dianggap sungguhan', ulasan_email_asli('rina@gmail.com') === true);
periksa('alamat penampung tamu ditolak',
    ulasan_email_asli('order123@tamu.temanceritaa.com') === false,
    'ajakan terkirim ke alamat yang tidak pernah sampai ke siapa pun');
periksa('penampung dengan huruf besar tetap ditolak',
    ulasan_email_asli('Order123@Tamu.TemanCeritaa.com') === false);
periksa('alamat kosong ditolak', ulasan_email_asli('') === false);
periksa('alamat tanpa @ ditolak', ulasan_email_asli('bukanemail') === false);
periksa('null ditolak', ulasan_email_asli(null) === false);

/* ── 2. Isi ajakannya ──────────────────────────────────────────────────── */

$order = ['id' => 7, 'customer_name' => 'Rina Kartika', 'customer_email' => 'rina@contoh.test',
          'customer_phone' => '081234567890', 'talent_name' => 'Angelika'];
$isi = ulasan_isi_ajakan($order);

periksa('judul menyebut nama talent', strpos($isi['judul'], 'Angelika') !== false, $isi['judul']);
periksa('dipanggil nama depan saja', strpos($isi['teks'], 'Halo Rina,') === 0, substr($isi['teks'], 0, 20));
foreach (['teks', 'html'] as $bentuk) {
    periksa("[$bentuk] menyebut sesinya sudah selesai", stripos($isi[$bentuk], 'selesai') !== false);
    periksa("[$bentuk] mengarah ke riwayat order di dashboard",
        strpos($isi[$bentuk], 'dashboard-customer.php#riwayat') !== false,
        'customer tidak diberi tahu di mana menilainya');
    periksa("[$bentuk] menyebut ulasannya dibaca calon customer lain",
        stripos($isi[$bentuk], 'calon customer') !== false,
        'tidak ada alasan kenapa dia harus repot menilai');
    /* Kalau sesinya buruk, orang perlu jalur mengadu yang tidak berupa
       bintang publik. Tanpa ini ajakannya terasa cuma minta pujian. */
    periksa("[$bentuk] memberi jalan kalau sesinya kurang enak",
        stripos($isi[$bentuk], 'kurang enak') !== false,
        'cuma mengajak memuji, tidak memberi tempat mengeluh');
    periksa("[$bentuk] tidak menjanjikan hadiah atau imbalan",
        stripos($isi[$bentuk], 'hadiah') === false && stripos($isi[$bentuk], 'diskon') === false
        && stripos($isi[$bentuk], 'voucher') === false,
        'ulasan berbayar melanggar aturan platform dan merusak kepercayaan');
}
periksa('html tidak bocor ke versi teks', strpos($isi['teks'], '<div') === false);
/* Mencari '<b>' di seluruh html salah: templatnya sendiri memang memakai tag
   itu untuk menebalkan nama talent. Yang benar diperiksa: nilai dari luar
   muncul dalam bentuk yang sudah dilolosi. */
periksa('nama dengan tanda kutip dilolosi di html', (function () {
    $i = ulasan_isi_ajakan(['customer_name' => 'A"B', 'talent_name' => 'C&D']);
    return strpos($i['html'], 'A&quot;B') !== false && strpos($i['html'], 'A"B') === false;
})(), 'tanda kutip dari nama bisa merusak atribut html');
periksa('nama talent dengan ampersand dilolosi di html', (function () {
    $i = ulasan_isi_ajakan(['customer_name' => 'Rina', 'talent_name' => 'C&D']);
    return strpos($i['html'], 'C&amp;D') !== false;
})());
periksa('tag dari nama tidak ikut jadi html', (function () {
    $i = ulasan_isi_ajakan(['customer_name' => 'Rina', 'talent_name' => '<script>x</script>']);
    return strpos($i['html'], '<script>') === false && strpos($i['html'], '&lt;script&gt;') !== false;
})(), 'nama talent bisa menyuntikkan html ke email');

/* ── 3. Pengirimannya ──────────────────────────────────────────────────── */

/* Dibungkus supaya kalau suatu saat fungsinya melempar galat, uji ini gagal
   dengan sebab yang terbaca, bukan mati tanpa pesan di tengah jalan. */
function kirim_aman($pdo, array $o)
{
    try {
        return ulasan_kirim_ajakan($pdo, $o);
    } catch (Throwable $e) {
        return ['ok' => false, 'error' => 'GALAT: ' . $e->getMessage()];
    }
}

$GLOBALS['terkirim'] = [];
$h = kirim_aman($pdo, $order);
periksa('mengirim ajakan tidak melempar galat',
    strpos((string) ($h['error'] ?? ''), 'GALAT:') !== 0,
    (string) ($h['error'] ?? ''));
periksa('ajakan terkirim ke customer biasa', !empty($h['ok']));
periksa('tepat satu email', count($GLOBALS['terkirim']) === 1, (string) count($GLOBALS['terkirim']));
if ($GLOBALS['terkirim']) {
    periksa('dikirim ke alamat customer', $GLOBALS['terkirim'][0]['ke'] === 'rina@contoh.test');
    periksa('keperluannya "ulasan"', $GLOBALS['terkirim'][0]['keperluan'] === 'ulasan',
        $GLOBALS['terkirim'][0]['keperluan']);
}

$GLOBALS['terkirim'] = [];
$tamu = $order;
$tamu['customer_email'] = 'order7@tamu.temanceritaa.com';
$ht = kirim_aman($pdo, $tamu);
periksa('pemesan tamu tidak dikirimi email', empty($ht['ok']) && ($ht['lewat'] ?? '') === 'tamu');
periksa('tidak ada email terkirim untuk tamu', count($GLOBALS['terkirim']) === 0);

/* ── 4. Pesan WhatsApp untuk tamu ──────────────────────────────────────── */

$wa = ulasan_pesan_wa($tamu);
periksa('pesan WA menyapa nama depan', strpos($wa, 'Halo Rina') === 0, substr($wa, 0, 20));
periksa('pesan WA menyebut talentnya', strpos($wa, 'Angelika') !== false);
periksa('pesan WA memuat alamat situs', strpos($wa, 'temanceritaa.com') !== false);
periksa('pesan WA memberi jalan mengeluh', stripos($wa, 'kurang enak') !== false);
periksa('pesan WA tidak terlalu panjang untuk WhatsApp', strlen($wa) < 420, strlen($wa) . ' karakter');

/* ── 5. Penjaga kiriman dobel ada di UPDATE, bukan di pemeriksaan ──────── */

$ord = (string) @file_get_contents($akar . '/includes/orders.php');
periksa('includes/orders.php terbaca', $ord !== '');
$pos = strpos($ord, 'function update_order_status');
$blok = $pos !== false ? substr($ord, $pos, 2600) : '';
periksa('fungsi update_order_status ketemu', $blok !== '');
periksa(
    'UPDATE selesai bersyarat status masih pending',
    substr_count($blok, "AND status = 'pending'") >= 2,
    'menandai selesai dua kali bisa mengirim email dua kali'
);
periksa(
    'perubahan dianggap gagal kalau tidak ada baris yang berubah',
    strpos($blok, 'rowCount() !== 1') !== false,
    'status sudah berubah di tempat lain tapi tetap dianggap berhasil'
);
periksa(
    'ajakan dikirim hanya untuk status completed',
    preg_match("/if \(\\\$newStatus === 'completed'\) \{\s*\\\$ajakan = orders_ajak_menilai/", $blok) === 1,
    'order yang dibatalkan ikut dikirimi ajakan menilai'
);

/* ── 6. Gagal kirim tidak boleh menggagalkan penandaan selesai ─────────── */

$pos2 = strpos($ord, 'function orders_ajak_menilai');
$blok2 = $pos2 !== false ? substr($ord, $pos2, 1200) : '';
periksa('fungsi orders_ajak_menilai ketemu', $blok2 !== '');
periksa(
    'galat email ditangkap, tidak dilempar ke atas',
    strpos($blok2, 'catch (Throwable') !== false,
    'email bermasalah bisa menggagalkan penandaan selesai, dan itu menahan uang talent'
);
periksa('galatnya tetap dicatat', strpos($blok2, 'error_log(') !== false);

/* ── 7. Rantai require ─────────────────────────────────────────────────── */

$ua = (string) @file_get_contents($akar . '/includes/ulasan-ajak.php');
periksa('ulasan-ajak.php me-require mailer.php sendiri',
    strpos($ua, "require_once __DIR__ . '/mailer.php'") !== false,
    'dipanggil dari tempat baru tanpa mailer, halaman 500');
periksa('orders.php memuat ulasan-ajak.php sebelum memakainya',
    strpos($blok2, "require_once __DIR__ . '/ulasan-ajak.php'") !== false);

$adm = (string) @file_get_contents($akar . '/admin/order.php');
periksa('admin/order.php me-require ulasan-ajak.php',
    strpos($adm, "require_once __DIR__ . '/../includes/ulasan-ajak.php'") !== false,
    'memanggil ulasan_pesan_wa() tanpa memuatnya');

/* ── 8. Tombol Minta ulasan di admin ───────────────────────────────────── */

periksa('ada fungsi tombol minta ulasan', strpos($adm, 'function od_wa_ulasan') !== false);
$posA = strpos($adm, 'function od_wa_ulasan');
$blokA = $posA !== false ? substr($adm, $posA, 900) : '';
periksa(
    'tombol hanya untuk order yang sudah selesai',
    strpos($blokA, "!== 'completed'") !== false,
    'order yang belum selesai ikut diminta ulasannya'
);
periksa(
    'tombol hilang kalau sudah dinilai',
    strpos($blokA, 'sudah_dinilai') !== false,
    'customer yang sudah menilai masih ditagih lagi'
);
periksa(
    'penanda sudah dinilai diambil dari tabel ratings',
    strpos($adm, 'FROM ratings r WHERE r.order_id = o.id') !== false
);

/* ── Hasil ─────────────────────────────────────────────────────────────── */

echo "\n";
if ($gagal === []) {
    echo "uji-ajak-ulasan: $lulus pemeriksaan, semua lolos\n";
    exit(0);
}
echo 'uji-ajak-ulasan: ' . count($gagal) . ' gagal dari ' . ($lulus + count($gagal)) . " pemeriksaan\n\n";
foreach ($gagal as $g) { echo "  x $g\n"; }
echo "\n";
exit(1);
