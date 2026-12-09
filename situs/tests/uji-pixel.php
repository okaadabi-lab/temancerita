<?php
/**
 * Uji Meta Pixel dan Conversions API.
 *
 * Pixel itu kode yang mengirim data pengunjung ke pihak lain. Yang diuji di
 * sini bukan cuma "apakah jalan", tapi terutama tiga hal yang kalau salah
 * akibatnya mahal:
 *
 * 1. Selama ID-nya kosong, situs harus benar-benar bersih. Tidak boleh ada
 *    satu pun jejak Meta di halaman.
 * 2. Token Conversions API tidak boleh pernah sampai ke HTML. Token itu
 *    setara sandi, dan yang bocor sekali tidak bisa ditarik lagi.
 * 3. Email dan nomor HP tidak boleh keluar apa adanya. Harus diacak dulu.
 *
 * Jalankan dari CLI:  php tests/uji-pixel.php
 */
if (PHP_SAPI !== 'cli' && !defined('TC_UJI_HTTP')) { http_response_code(404); exit; }

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/meta-pixel.php';

$pdo = temancerita_db();
$lulus = 0; $gagal = 0;

function cek(string $nama, bool $benar, string $info = ''): void
{
    global $lulus, $gagal;
    if ($benar) { $lulus++; echo "  ok   $nama\n"; }
    else        { $gagal++; echo "  GAGAL $nama " . $info . "\n"; }
}

function isiBerkas(string $rel): string
{
    return (string) @file_get_contents(__DIR__ . '/../' . $rel);
}

/* ─────────────────────────────────────────────────────────────────────── */
echo "\n== 1. Berkas dan fungsi ==\n";

cek('includes/meta-pixel.php ada', is_file(__DIR__ . '/../includes/meta-pixel.php'));

$fungsi = [
    'pixel_aktif', 'pixel_capi_aktif', 'pixel_id', 'pixel_boleh', 'pixel_event_id',
    'pixel_fbp', 'pixel_fbc', 'pixel_acak', 'pixel_acak_hp', 'pixel_antre',
    'pixel_ambil_antrean', 'pixel_js', 'pixel_baris', 'pixel_kode_dasar',
    'pixel_kepala', 'pixel_noscript', 'pixel_kaki', 'pixel_siapkan_kolom',
    'pixel_simpan_penanda', 'pixel_bersih', 'pixel_capi_kirim', 'pixel_data_order',
    'pixel_sumber_url', 'pixel_initiate_checkout', 'pixel_purchase', 'pixel_capi_orang',
];
$hilang = array_values(array_filter($fungsi, static fn ($f) => !function_exists($f)));
cek('semua fungsi pixel tersedia', $hilang === [], implode(', ', $hilang));

cek('berkas aman dimuat dua kali', (static function () {
    require __DIR__ . '/../includes/meta-pixel.php';
    return true;
})());

/* ─────────────────────────────────────────────────────────────────────── */
echo "\n== 2. Saat ID kosong, situs harus bersih ==\n";

$idSekarang = defined('META_PIXEL_ID') ? trim((string) META_PIXEL_ID) : '';
$kosong = $idSekarang === '';

if ($kosong) {
    cek('pixel dinyatakan mati', pixel_aktif() === false);
    cek('tidak ada halaman yang boleh dipasangi', pixel_boleh() === false);
    cek('kode kepala kosong', pixel_kepala() === '');
    cek('penanda noscript kosong', pixel_noscript() === '');
    cek('kode kaki kosong', pixel_kaki() === '');
    cek('event yang dititipkan dibuang', (static function () {
        pixel_antre('ViewContent', ['a' => 1]);
        return pixel_ambil_antrean() === [];
    })());
    cek('Conversions API ikut mati', pixel_capi_aktif() === false);
} else {
    cek('ID terisi, jadi pixel hidup', pixel_aktif() === true);
    cek('kode kepala benar-benar keluar', strpos(pixel_kepala(), 'fbq(') !== false);
}

/* ─────────────────────────────────────────────────────────────────────── */
echo "\n== 3. Perakit kode dasar ==\n";

$uji = pixel_kode_dasar('1234567890');
cek('kode dasar memuat pemanggil fbevents', strpos($uji, 'connect.facebook.net') !== false);
cek('ID ikut tercetak di init', strpos($uji, "fbq('init', '1234567890')") !== false);
cek('PageView ikut dikirim', strpos($uji, "fbq('track', 'PageView')") !== false);
cek('dibungkus tag script', strpos($uji, '<script>') === 0 && substr(trim($uji), -9) === '</script>');

cek('ID yang bukan angka ditolak diam-diam', pixel_kode_dasar('abc') === '');
cek('ID kosong tidak menghasilkan apa-apa', pixel_kode_dasar('') === '');

/* ID yang mengandung penutup skrip adalah percobaan menyusupkan kode. Yang
   tersisa setelah disaring harus tinggal angkanya saja. */
$nakal = pixel_kode_dasar('123</script><script>alert(1)</script>');
cek('tag yang diselipkan ke ID dibuang', strpos($nakal, 'alert') === false && strpos($nakal, "'1231'") !== false,
    substr($nakal, 0, 120));

$dgnEvent = pixel_kode_dasar('999', [['nama' => 'ViewContent', 'data' => ['num_items' => 3], 'id' => 'vc.1']]);
cek('event titipan ikut tercetak', strpos($dgnEvent, "fbq('track', 'ViewContent'") !== false);
cek('eventID ikut supaya tidak dihitung dua kali', strpos($dgnEvent, 'vc.1') !== false);
cek('PageView tetap lebih dulu dari event lain',
    strpos($dgnEvent, 'PageView') < strpos($dgnEvent, 'ViewContent'));


/* ─────────────────────────────────────────────────────────────────────── */
echo "\n== 4. Nilai yang masuk ke script tidak pernah ditempel mentah ==\n";

$js = pixel_js(['a' => '</script><script>alert(1)</script>']);
cek('penutup script diubah jadi aman', strpos($js, '</script>') === false, $js);
cek('kutip ganda ikut diamankan', strpos(pixel_js(['a' => 'x"y']), '"y') === false);
cek('huruf non-latin tidak dirusak', strpos(pixel_js(['a' => 'sepi bangét']), 'bang') !== false);

cek('nama event disaring ke huruf saja',
    pixel_baris(['nama' => "Lead');alert(1);//", 'data' => []]) === "  fbq('track', 'Leadalert', []);",
    pixel_baris(['nama' => "Lead');alert(1);//", 'data' => []]));
cek('nama event kosong tidak mencetak apa pun', pixel_baris(['nama' => '123', 'data' => []]) === '');

/* ─────────────────────────────────────────────────────────────────────── */
echo "\n== 5. Data pengenal orang selalu diacak ==\n";

$em = pixel_acak('Oka@Contoh.COM');
cek('email jadi sidik 64 karakter', is_string($em) && strlen($em) === 64 && ctype_xdigit($em));
cek('besar kecil huruf email tidak berpengaruh', $em === pixel_acak('oka@contoh.com'));
cek('spasi di email dibersihkan', $em === pixel_acak('  oka@contoh.com  '));
cek('hasilnya bukan email aslinya', strpos((string) $em, '@') === false);
cek('email kosong jadi null', pixel_acak('') === null && pixel_acak(null) === null);

$a = pixel_acak_hp('081234567890');
$b = pixel_acak_hp('6281234567890');
$c = pixel_acak_hp('+62 812-3456-7890');
cek('nomor 08 dan 62 menghasilkan sidik yang sama', $a === $b);
cek('spasi, plus, dan tanda hubung tidak mengubah hasil', $a === $c);
cek('nomor jadi sidik 64 karakter', is_string($a) && strlen($a) === 64);
cek('nomor kosong jadi null', pixel_acak_hp('') === null && pixel_acak_hp('abc') === null);

/* ─────────────────────────────────────────────────────────────────────── */
echo "\n== 6. Pengenal event untuk deduplikasi ==\n";

cek('event id sama untuk order yang sama', pixel_event_id('Purchase', '41') === pixel_event_id('Purchase', '41'));
cek('event id beda untuk order berbeda', pixel_event_id('Purchase', '41') !== pixel_event_id('Purchase', '42'));
cek('event id beda untuk jenis event berbeda',
    pixel_event_id('Purchase', '41') !== pixel_event_id('InitiateCheckout', '41'));
cek('karakter aneh dibuang dari event id', pixel_event_id('Purchase', "41' OR 1=1") === 'purchase.41OR11',
    pixel_event_id('Purchase', "41' OR 1=1"));

/* ─────────────────────────────────────────────────────────────────────── */
echo "\n== 7. Penanda klik iklan ==\n";

$_GET['fbclid'] = 'IwAR0contohKlik123';
unset($_COOKIE['_fbc']);
$fbc = pixel_fbc();
cek('fbclid di alamat dirakit jadi penanda fbc', is_string($fbc) && strpos($fbc, 'fb.1.') === 0, (string) $fbc);
cek('fbclid ikut utuh di dalam penandanya', strpos((string) $fbc, 'IwAR0contohKlik123') !== false);

$_GET['fbclid'] = '<script>alert(1)</script>';
cek('fbclid yang berisi tag dibersihkan', strpos((string) pixel_fbc(), '<') === false);

unset($_GET['fbclid']);
cek('tanpa fbclid dan tanpa cookie hasilnya null', pixel_fbc() === null);

$_COOKIE['_fbc'] = 'fb.1.123.abc';
cek('cookie yang sudah ada dipakai apa adanya', pixel_fbc() === 'fb.1.123.abc');
unset($_COOKIE['_fbc']);

$_COOKIE['_fbp'] = 'fb.1.999.888';
cek('cookie fbp terbaca', pixel_fbp() === 'fb.1.999.888');
unset($_COOKIE['_fbp']);
cek('tanpa cookie fbp hasilnya null', pixel_fbp() === null);

/* ─────────────────────────────────────────────────────────────────────── */
echo "\n== 8. Halaman yang tidak boleh dilacak ==\n";

$simpanUri = $_SERVER['REQUEST_URI'] ?? '/';
$terlarang = ['/admin/', '/admin/talent-aktif.php', '/dashboard-customer.php', '/dashboard-talent.php', '/api/talent'];
$bocor = [];
foreach ($terlarang as $u) {
    $_SERVER['REQUEST_URI'] = $u;
    if (pixel_boleh() !== false) { $bocor[] = $u; }
}
$_SERVER['REQUEST_URI'] = $simpanUri;
cek('panel admin, dashboard, dan API tidak pernah dipasangi pixel', $bocor === [], implode(', ', $bocor));


/* ─────────────────────────────────────────────────────────────────────── */
echo "\n== 9. Kolom penanda di tabel orders ==\n";

$kolom = [];
$s = $pdo->prepare('SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?');
$s->execute(['orders']);
foreach ($s->fetchAll() as $k) { $kolom[] = strtolower((string) $k['COLUMN_NAME']); }

foreach (['fbp', 'fbc', 'pixel_terkirim'] as $k) {
    cek('kolom ' . $k . ' ada di orders', in_array($k, $kolom, true));
}
cek('kolom lama tidak ada yang hilang',
    count(array_diff(['id','customer_id','talent_id','total_price','status','created_at','paid_at'], $kolom)) === 0);

/* Migrasi harus aman dijalankan berkali-kali. Yang tidak idempoten cepat atau
   lambat dijalankan dua kali oleh orang yang tidak tahu, dan gagal. */
cek('menjalankan migrasi lagi tidak menambah apa pun', pixel_siapkan_kolom($pdo) === []);

$jumlahOrder = (int) $pdo->query('SELECT COUNT(*) FROM orders')->fetchColumn();
cek('baris order tidak ada yang hilang', $jumlahOrder > 0, (string) $jumlahOrder);

/* ─────────────────────────────────────────────────────────────────────── */
echo "\n== 10. Jalur server saat token belum disetel ==\n";

/* Semuanya harus pulang dengan sopan, bukan melempar galat. Fungsi ini
   dipanggil dari tengah pencatatan pembayaran, dan galat di sana berarti uang
   yang sudah masuk tidak tercatat. */
$tokenKosong = !defined('META_CAPI_TOKEN') || trim((string) META_CAPI_TOKEN) === '';

if ($tokenKosong) {
    $h = pixel_capi_kirim('Purchase', ['value' => 1], []);
    cek('kirim tanpa token dijawab gagal, bukan dilempar', isset($h['ok']) && $h['ok'] === false);

    $h = pixel_purchase($pdo, 1);
    cek('purchase tanpa token tidak melempar', isset($h['ok']) && $h['ok'] === false);

    $h = pixel_initiate_checkout($pdo, 1);
    cek('initiate checkout tanpa token tidak melempar', isset($h['ok']) && $h['ok'] === false);

    $h = pixel_capi_orang($pdo, 'CompleteRegistration', 'a@b.com', '08123');
    cek('event pendaftaran tanpa token tidak melempar', isset($h['ok']) && $h['ok'] === false);
}

cek('order yang tidak ada dijawab null', pixel_data_order($pdo, 999999999) === null);
cek('nomor order nol dijawab null', pixel_data_order($pdo, 0) === null);
cek('menyimpan penanda untuk order nol ditolak', pixel_simpan_penanda($pdo, 0) === false);

/* ─────────────────────────────────────────────────────────────────────── */
echo "\n== 11. Bentuk data yang akan dikirim ke Meta ==\n";

$idOrder = (int) $pdo->query('SELECT id FROM orders ORDER BY id DESC LIMIT 1')->fetchColumn();
if ($idOrder > 0) {
    $d = pixel_data_order($pdo, $idOrder);
    cek('data order berhasil dirakit', is_array($d) && isset($d['custom'], $d['pengguna']));
    cek('mata uang selalu IDR', ($d['custom']['currency'] ?? '') === 'IDR');
    cek('nilai order ikut dikirim', isset($d['custom']['value']) && $d['custom']['value'] >= 0);
    cek('nomor order ikut dikirim', ($d['custom']['order_id'] ?? '') === (string) $idOrder);

    $rata = json_encode($d['pengguna']);
    cek('tidak ada tanda at di data pengguna, artinya email sudah diacak', strpos((string) $rata, '@') === false);
    foreach ((array) ($d['pengguna']['em'] ?? []) as $x) {
        cek('sidik email panjangnya 64', strlen((string) $x) === 64);
    }
    foreach ((array) ($d['pengguna']['ph'] ?? []) as $x) {
        cek('sidik nomor HP panjangnya 64', strlen((string) $x) === 64);
    }
}

cek('nilai kosong dibuang sebelum dikirim',
    pixel_bersih(['a' => 1, 'b' => null, 'c' => '', 'd' => [], 'e' => 0]) === ['a' => 1, 'e' => 0],
    json_encode(pixel_bersih(['a' => 1, 'b' => null, 'c' => '', 'd' => [], 'e' => 0])));


/* ─────────────────────────────────────────────────────────────────────── */
echo "\n== 12. Pemasangan di halaman ==\n";

$header = isiBerkas('includes/header.php');
$footer = isiBerkas('includes/footer.php');
$index  = isiBerkas('index.php');
$order  = isiBerkas('create-order.php');
$orders = isiBerkas('includes/orders.php');
$daftar = isiBerkas('register-customer.php');
$privasi = isiBerkas('kebijakan-privasi.php');

cek('header memuat berkas pixel', strpos($header, "meta-pixel.php'") !== false);
cek('kode dasar dicetak di dalam head',
    strpos($header, 'pixel_kepala()') !== false
    && strpos($header, 'pixel_kepala()') < strpos($header, '</head>'));
cek('penanda noscript dicetak setelah body dibuka',
    strpos($header, 'pixel_noscript()') > strpos($header, '<body>'));
cek('footer mencetak event yang tertunda', strpos($footer, 'pixel_kaki()') !== false);
cek('pixel_kaki dipanggil sebelum body ditutup',
    strpos($footer, 'pixel_kaki()') < strpos($footer, '</body>'));

cek('beranda menitipkan ViewContent', strpos($index, "pixel_antre('ViewContent'") !== false);
cek('ViewContent dititipkan sebelum header dimuat',
    strpos($index, "pixel_antre('ViewContent'") < strpos($index, "includes/header.php'"));

cek('halaman order menyimpan penanda iklan', strpos($order, 'pixel_simpan_penanda(') !== false);
cek('halaman order mengirim InitiateCheckout', strpos($order, 'pixel_initiate_checkout(') !== false);
cek('keduanya dibungkus try supaya order tidak ikut gagal',
    strpos($order, 'try {') < strpos($order, 'pixel_simpan_penanda('));
cek('penanda disimpan sebelum customer dilempar ke WhatsApp',
    strpos($order, 'pixel_simpan_penanda(') < strpos($order, 'wa.me'));

cek('Purchase dikirim saat pembayaran dikonfirmasi', strpos($orders, 'pixel_purchase(') !== false);
cek('Purchase ada di dalam order_tandai_dibayar',
    strpos($orders, 'function order_tandai_dibayar') < strpos($orders, 'pixel_purchase('));
cek('Purchase tidak dikirim saat order dibatalkan',
    substr_count($orders, 'pixel_purchase(') === 1, (string) substr_count($orders, 'pixel_purchase('));

cek('pendaftaran customer mengirim CompleteRegistration',
    strpos($daftar, "pixel_capi_orang(") !== false && strpos($daftar, 'CompleteRegistration') !== false);

cek('kebijakan privasi menyebut Meta', stripos($privasi, 'Meta Pixel') !== false);
cek('kebijakan privasi menjelaskan data diacak', stripos($privasi, 'SHA-256') !== false);
cek('kebijakan privasi memberi cara mematikannya', stripos($privasi, 'matikan') !== false);

/* ─────────────────────────────────────────────────────────────────────── */
echo "\n== 13. Rahasia tidak boleh bocor ke halaman ==\n";

function ambilHal(string $jalur): string
{
    usleep(120000);
    $ch = curl_init(rtrim(APP_URL, '/') . $jalur);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_FOLLOWLOCATION => true]);
    $b = (string) curl_exec($ch);
    curl_close($ch);
    return $b;
}

$halaman = ['/', '/tarif-sleep-call.php', '/register-customer.php', '/rental-offline.php', '/kebijakan-privasi.php'];
$isi = [];
foreach ($halaman as $h) { $isi[$h] = ambilHal($h); }
$gabung = implode("\n", $isi);

$token = defined('META_CAPI_TOKEN') ? trim((string) META_CAPI_TOKEN) : '';
cek('token Conversions API tidak muncul di halaman mana pun',
    $token === '' || strpos($gabung, $token) === false);
cek('nama konstanta token pun tidak tercetak', strpos($gabung, 'META_CAPI_TOKEN') === false);
cek('tidak ada kode PHP yang bocor ke halaman', strpos($gabung, '<?php') === false);
cek('tidak ada galat PHP di halaman mana pun',
    !preg_match('/(Fatal error|Parse error|Warning:|Notice:|Deprecated)/', $gabung));

if ($kosong) {
    cek('selama ID kosong, tidak ada jejak Meta di halaman',
        strpos($gabung, 'fbq(') === false && strpos($gabung, 'connect.facebook.net') === false);
    cek('penanda gambar Meta juga tidak ada', strpos($gabung, 'facebook.com/tr') === false);
} else {
    cek('kode pixel benar-benar sampai ke beranda', strpos($isi['/'], 'fbq(') !== false);
    cek('ViewContent ikut di beranda', strpos($isi['/'], 'ViewContent') !== false);
    cek('penanda noscript ikut tercetak', strpos($isi['/'], 'facebook.com/tr') !== false);
    cek('pemantau klik WhatsApp terpasang', strpos($isi['/'], "'Lead'") !== false);
}

/* Panel admin tidak boleh ikut terpasang apa pun, bahkan setelah iklan hidup. */
$adminHal = ambilHal('/admin/talent-aktif.php');
cek('halaman admin tidak memuat skrip Meta',
    strpos($adminHal, 'connect.facebook.net') === false && strpos($adminHal, 'facebook.com/tr') === false);


/* ─────────────────────────────────────────────────────────────────────── */
echo "\n== 14. Sakelar di config ==\n";

$cfg = isiBerkas('includes/config.php');
cek('META_PIXEL_ID ada di config', strpos($cfg, "define('META_PIXEL_ID'") !== false);
cek('META_CAPI_TOKEN ada di config', strpos($cfg, "define('META_CAPI_TOKEN'") !== false);
cek('config menjelaskan cara mematikannya', stripos($cfg, 'Kosongkan isinya') !== false);

/* Rahasia tidak boleh ikut ke repositori atau cadangan yang bisa dibuka orang. */
$htaccess = isiBerkas('.htaccess');
cek('berkas config tidak bisa dibuka langsung lewat browser',
    strpos(ambilHal('/includes/config.php'), 'META_PIXEL_ID') === false);
cek('berkas meta-pixel tidak membocorkan kode sumbernya',
    strpos(ambilHal('/includes/meta-pixel.php'), 'function pixel_') === false);

/* ─────────────────────────────────────────────────────────────────────── */
echo "\n== 15. Semua berkas PHP masih bisa diuraikan ==\n";

$lipat = static function (string $dir): array {
    $keluar = [];
    foreach ((@scandir($dir) ?: []) as $n) {
        if ($n === '.' || $n === '..') { continue; }
        $penuh = $dir . '/' . $n;
        if (!is_dir($penuh) && substr($n, -4) === '.php') { $keluar[] = $penuh; }
    }
    return $keluar;
};
$berkasPhp = array_merge(
    $lipat(__DIR__ . '/../admin'),
    $lipat(__DIR__ . '/../includes'),
    $lipat(__DIR__ . '/../api'),
    $lipat(__DIR__ . '/..')
);
$rusak = [];
foreach ($berkasPhp as $b) {
    try { token_get_all((string) file_get_contents($b), TOKEN_PARSE); }
    catch (Throwable $t) { $rusak[] = basename(dirname($b)) . '/' . basename($b) . ' baris ' . $t->getLine(); }
}
cek('tidak ada berkas PHP yang galat sintaks', $rusak === [], implode('; ', $rusak));
cek('jumlah berkas yang diperiksa masuk akal', count($berkasPhp) >= 60, count($berkasPhp) . ' berkas');

echo "\nHasil: $lulus lulus, $gagal gagal\n";
exit($gagal > 0 ? 1 : 0);
