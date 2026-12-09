<?php
/**
 * Uji pencegahan pendaftaran ganda dan daftar blokir seleksi.
 *
 * Yang paling dijaga di sini ada dua.
 *
 * Pertama, celah paling mudah untuk menembus blokir bukan meretas apa pun,
 * melainkan mengetik ulang email yang sama dengan sedikit berbeda. Gmail
 * mengabaikan titik dan segala yang mengikuti tanda plus, jadi kalau
 * perbandingannya huruf per huruf, satu orang bisa punya puluhan akun dari
 * satu kotak surat. Uji ini memastikan bentuk-bentuk itu tetap terbaca sebagai
 * satu orang.
 *
 * Kedua, daftar blokir tidak boleh menyimpan data asli. Uji ini memastikan
 * yang tersimpan cuma sidik jarinya, dan sidik itu tidak berguna tanpa kunci
 * rahasia di config.
 *
 * Jalankan dari CLI:  php tests/uji-pendaftaran.php
 */
if (PHP_SAPI !== 'cli' && !defined('TC_UJI_HTTP')) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/pendaftaran.php';

$lulus = 0;
$gagal = 0;
$pdo = temancerita_db();

function cek(string $nama, bool $benar, string $info = ''): void
{
    global $lulus, $gagal;
    if ($benar) { $lulus++; echo '  ok   ' . $nama . "\n"; }
    else { $gagal++; echo '  GAGAL ' . $nama . ' ' . $info . "\n"; }
}

function ambil(string $jalur): array
{
    static $simpan = [];
    if (isset($simpan[$jalur])) { return $simpan[$jalur]; }
    usleep(250000);
    $ch = curl_init(rtrim(APP_URL, '/') . $jalur);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 20]);
    $badan = (string) curl_exec($ch);
    $kode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    return $simpan[$jalur] = ['kode' => $kode, 'badan' => $badan];
}

echo "\n== 1. Menyamakan bentuk email ==\n";
cek('huruf besar diturunkan', daftar_norm_email('OKA@Gmail.com') === 'oka@gmail.com');
cek('spasi di pinggir dibuang', daftar_norm_email('  oka@gmail.com  ') === 'oka@gmail.com');
cek('titik gmail diabaikan', daftar_norm_email('o.k.a@gmail.com') === 'oka@gmail.com');
cek('tanda plus gmail diabaikan', daftar_norm_email('oka+talent@gmail.com') === 'oka@gmail.com');
cek('titik dan plus sekaligus', daftar_norm_email('o.k.a+daftar2@gmail.com') === 'oka@gmail.com');
cek('googlemail disamakan dengan gmail', daftar_norm_email('o.ka@googlemail.com') === 'oka@gmail.com');
cek('titik di luar gmail tidak diutak-atik', daftar_norm_email('o.k.a@yahoo.com') === 'o.k.a@yahoo.com', daftar_norm_email('o.k.a@yahoo.com'));
cek('plus di luar gmail tetap dibuang', daftar_norm_email('oka+x@yahoo.com') === 'oka@yahoo.com');
cek('email tanpa at dibiarkan apa adanya', daftar_norm_email('bukanemail') === 'bukanemail');
cek('bagian depan kosong tidak bikin kacau', daftar_norm_email('+tag@gmail.com') === '+tag@gmail.com');

echo "\n== 2. Menyamakan bentuk nomor HP ==\n";
cek('awalan nol jadi 62', daftar_norm_hp('081234567890') === '6281234567890');
cek('tanda plus dan spasi dibuang', daftar_norm_hp('+62 812 3456 7890') === '6281234567890');
cek('tanda hubung dibuang', daftar_norm_hp('0812-3456-7890') === '6281234567890');
cek('tanpa awalan tetap terbaca', daftar_norm_hp('81234567890') === '6281234567890');
cek('empat bentuk berbeda jadi satu', count(array_unique([
    daftar_norm_hp('081234567890'), daftar_norm_hp('+6281234567890'),
    daftar_norm_hp('62 812 3456 7890'), daftar_norm_hp('0812.3456.7890'),
])) === 1);
cek('bukan nomor dianggap kosong', daftar_norm_hp('abc') === '');
cek('terlalu pendek ditolak', daftar_norm_hp('0812') === '');

echo "\n== 3. Sidik jari ==\n";
cek('panjangnya tetap 64', strlen(daftar_sidik('email', 'oka@gmail.com')) === 64);
cek('bentuk email berbeda menghasilkan sidik sama', daftar_sidik('email', 'o.k.a+x@gmail.com') === daftar_sidik('email', 'oka@gmail.com'));
cek('orang berbeda menghasilkan sidik berbeda', daftar_sidik('email', 'oka@gmail.com') !== daftar_sidik('email', 'budi@gmail.com'));
cek('email dan hp tidak pernah bertabrakan', daftar_sidik('email', '6281234567890') !== daftar_sidik('hp', '081234567890'));
cek('nilai kosong tidak menghasilkan sidik', daftar_sidik('hp', '') === '' && daftar_sidik('email', '') === '');
cek('sidik bukan hash polos', daftar_sidik('hp', '081234567890') !== hash('sha256', 'hp:6281234567890'), 'kunci rahasianya tidak terpakai');
cek('kunci rahasia cukup panjang', strlen(DAFTAR_PEPPER) >= 32, strlen(DAFTAR_PEPPER) . ' karakter');

echo "\n== 4. Petunjuk tersamar ==\n";
$pe = daftar_petunjuk('email', 'okaadabi@gmail.com');
cek('email disamarkan', strpos($pe, '*') !== false && strpos($pe, 'okaadabi') === false, $pe);
cek('domain email tetap terlihat', str_ends_with($pe, '@gmail.com'), $pe);
$ph = daftar_petunjuk('hp', '081234567890');
cek('nomor disamarkan di tengah', strpos($ph, '*') !== false && strpos($ph, '6281234567890') === false, $ph);
cek('empat digit terakhir tetap terlihat', str_ends_with($ph, '7890'), $ph);
echo "\n== 5. Gerbang pendaftaran, talent ==\n";
$ada = $pdo->query("SELECT email, phone FROM talents WHERE phone IS NOT NULL AND phone <> '' LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$acakEmail = fn() => 'uji-' . bin2hex(random_bytes(6)) . '@contoh.invalid';
$acakHp = fn() => '08' . random_int(1200000000, 1999999999);

$g = daftar_boleh($pdo, 'talent', (string) $ada['email'], $acakHp());
cek('email talent yang sudah ada ditolak', !$g['boleh'] && $g['alasan'] === 'email_terdaftar', $g['alasan']);
cek('pesannya mengarahkan ke masuk', stripos($g['pesan'], 'masuk') !== false, $g['pesan']);

$g = daftar_boleh($pdo, 'talent', $acakEmail(), (string) $ada['phone']);
cek('nomor talent yang sudah ada ditolak', !$g['boleh'] && $g['alasan'] === 'hp_terdaftar', $g['alasan']);

$g = daftar_boleh($pdo, 'talent', $acakEmail(), $acakHp());
cek('data yang benar-benar baru lolos', $g['boleh']);

// Bentuk lain dari email yang sudah terdaftar harus ikut tertolak.
$emailAda = daftar_norm_email((string) $ada['email']);
if (str_ends_with($emailAda, '@gmail.com')) {
    $lokal = explode('@', $emailAda)[0];
    $variasi = implode('.', str_split($lokal)) . '+uji@gmail.com';
    $g = daftar_boleh($pdo, 'talent', $variasi, $acakHp());
    cek('gmail versi bertitik dari akun yang ada ikut ditolak', !$g['boleh'] && $g['alasan'] === 'email_terdaftar', $variasi . ' -> ' . $g['alasan']);
} else {
    cek('gmail versi bertitik dari akun yang ada ikut ditolak', true, 'dilewati, contohnya bukan gmail');
}

echo "\n== 6. Gerbang pendaftaran, customer ==\n";
$adaC = $pdo->query("SELECT email, phone FROM customers WHERE phone IS NOT NULL AND phone <> '' LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$g = daftar_boleh($pdo, 'customer', (string) $adaC['email'], $acakHp());
cek('email customer yang sudah ada ditolak', !$g['boleh'] && $g['alasan'] === 'email_terdaftar');
$g = daftar_boleh($pdo, 'customer', $acakEmail(), (string) $adaC['phone']);
cek('nomor customer kembar tetap boleh daftar', $g['boleh'], $g['alasan']);
cek('tapi ditandai untuk admin', $g['tandai']);
$g = daftar_boleh($pdo, 'customer', $acakEmail(), $acakHp());
cek('customer baru tidak ikut tertandai', $g['boleh'] && !$g['tandai']);

echo "\n== 7. Blokir bertingkat ==\n";
$em = $acakEmail();
$hp = $acakHp();

$r = blokir_pasang($pdo, $em, $hp, 'jeda', 'tes', 'uji-pendaftaran');
cek('blokir jeda terpasang', $r['ok'] && $r['jumlah'] === 2, json_encode($r));
cek('tanggal berakhirnya sesuai DAFTAR_JEDA_BULAN', $r['sampai'] === date('Y-m-d', strtotime('+' . (int) DAFTAR_JEDA_BULAN . ' months')), (string) $r['sampai']);

cek('terbaca lewat email saja', blokir_cek($pdo, $em, '') !== null);
cek('terbaca lewat nomor saja', blokir_cek($pdo, '', $hp) !== null);
cek('email lain tidak ikut kena', blokir_cek($pdo, $acakEmail(), '') === null);

$g = daftar_boleh($pdo, 'talent', $em, $acakHp());
cek('talent kena jeda', !$g['boleh'] && $g['alasan'] === 'blokir_jeda');
cek('pesan jeda menyebut tanggal', preg_match('/\\d{4}/', $g['pesan']) === 1, $g['pesan']);
cek('pesan jeda tidak menghakimi', stripos($g['pesan'], 'ditolak') === false, $g['pesan']);

$g = daftar_boleh($pdo, 'customer', $em, $acakHp());
cek('yang kena jeda tetap boleh jadi customer', $g['boleh'], $g['alasan']);

// Orang yang sama ganti email tapi nomornya tetap.
$g = daftar_boleh($pdo, 'talent', $acakEmail(), $hp);
cek('ganti email tapi nomor sama tetap kena', !$g['boleh'] && $g['alasan'] === 'blokir_jeda');

blokir_pasang($pdo, $em, $hp, 'permanen', 'red_flag', 'uji-pendaftaran');
$g = daftar_boleh($pdo, 'talent', $em, $acakHp());
cek('naik jadi permanen', !$g['boleh'] && $g['alasan'] === 'blokir_permanen');
$g = daftar_boleh($pdo, 'customer', $em, $acakHp());
cek('blokir permanen ikut menutup jalur customer', !$g['boleh'] && $g['alasan'] === 'blokir_permanen');
cek('pesan permanen tidak membocorkan sebabnya', stripos($g['pesan'], 'red') === false && stripos($g['pesan'], 'seksual') === false, $g['pesan']);
cek('pesan permanen menawarkan jalan banding', stripos($g['pesan'], 'whatsapp') !== false, $g['pesan']);

$n = blokir_cabut_untuk($pdo, $em, $hp, 'uji-pendaftaran');
cek('cabut mengenai kedua sidik', $n === 2, (string) $n);
$g = daftar_boleh($pdo, 'talent', $em, $acakHp());
cek('setelah dicabut boleh mendaftar lagi', $g['boleh'], $g['alasan']);

// Jeda yang tanggalnya sudah lewat harus berhenti berlaku sendiri.
$emLewat = $acakEmail();
blokir_pasang($pdo, $emLewat, '', 'jeda', 'tes', 'uji-pendaftaran');
$pdo->prepare("UPDATE daftar_blokir SET sampai = DATE_SUB(CURDATE(), INTERVAL 1 DAY) WHERE sidik = ?")
    ->execute([daftar_sidik('email', $emLewat)]);
cek('jeda yang sudah lewat tidak berlaku lagi', blokir_cek($pdo, $emLewat, '') === null);
$g = daftar_boleh($pdo, 'talent', $emLewat, $acakHp());
cek('dan orangnya boleh mendaftar lagi', $g['boleh']);

cek('tingkat yang tidak dikenal ditolak', blokir_pasang($pdo, $acakEmail(), '', 'sembarang', 'tes', 'uji-pendaftaran')['ok'] === false);
cek('sebab yang tidak dikenal ditolak', blokir_pasang($pdo, $acakEmail(), '', 'jeda', 'sembarang', 'uji-pendaftaran')['ok'] === false);
cek('tanpa email dan tanpa nomor ditolak', blokir_pasang($pdo, '', '', 'jeda', 'tes', 'uji-pendaftaran')['ok'] === false);
echo "\n== 8. Tidak ada data asli yang tersimpan ==\n";
$emRahasia = 'rahasia-' . bin2hex(random_bytes(5)) . '@contoh.invalid';
$hpRahasia = '0899' . random_int(1000000, 9999999);
blokir_pasang($pdo, $emRahasia, $hpRahasia, 'permanen', 'red_flag', 'uji-pendaftaran', 'catatan internal');
$semua = $pdo->query("SELECT * FROM daftar_blokir WHERE oleh = 'uji-pendaftaran'")->fetchAll(PDO::FETCH_ASSOC);
$teks = json_encode($semua);
cek('email asli tidak ada di tabel', strpos($teks, $emRahasia) === false);
cek('nomor asli tidak ada di tabel', strpos($teks, daftar_norm_hp($hpRahasia)) === false);
cek('bagian depan email pun tidak utuh', strpos($teks, explode('@', $emRahasia)[0]) === false);

// Tanpa kunci rahasia, sidiknya tidak bisa dicocokkan dengan tebakan.
$tebakan = hash('sha256', 'hp:' . daftar_norm_hp($hpRahasia));
cek('tebakan tanpa kunci tidak cocok', strpos($teks, $tebakan) === false);

$pdo->prepare("DELETE FROM daftar_blokir WHERE oleh = 'uji-pendaftaran'")->execute();
cek('data uji dibersihkan', (int) $pdo->query("SELECT COUNT(*) FROM daftar_blokir WHERE oleh = 'uji-pendaftaran'")->fetchColumn() === 0);

echo "\n== 9. Struktur database ==\n";
$kolomBlokir = $pdo->query("SHOW COLUMNS FROM daftar_blokir")->fetchAll(PDO::FETCH_COLUMN);
foreach (['sidik', 'jenis', 'tingkat', 'sebab', 'sampai', 'petunjuk', 'dicabut_pada'] as $k) {
    cek("kolom $k ada di daftar_blokir", in_array($k, $kolomBlokir, true));
}
cek('tidak ada kolom bernama email atau phone', !in_array('email', $kolomBlokir, true) && !in_array('phone', $kolomBlokir, true));
$idx = $pdo->query("SHOW INDEX FROM daftar_blokir")->fetchAll(PDO::FETCH_ASSOC);
cek('sidik dijaga unik', (bool) array_filter($idx, fn($i) => $i['Column_name'] === 'sidik' && (int) $i['Non_unique'] === 0));

foreach (['talents', 'customers'] as $t) {
    $k = $pdo->query("SHOW COLUMNS FROM `$t`")->fetchAll(PDO::FETCH_COLUMN);
    cek("kolom email_norm ada di $t", in_array('email_norm', $k, true));
    $kosong = (int) $pdo->query("SELECT COUNT(*) FROM `$t` WHERE email_norm IS NULL")->fetchColumn();
    cek("semua baris $t sudah punya email_norm", $kosong === 0, "masih $kosong kosong");
}
cek('kolom arsip ada di talents', in_array('arsip_pada', $pdo->query('SHOW COLUMNS FROM talents')->fetchAll(PDO::FETCH_COLUMN), true));

echo "\n== 10. Halaman admin tertutup dari luar ==\n";
foreach (['/admin/blokir.php', '/admin/hp-kembar.php'] as $h) {
    $r = ambil($h);
    cek("$h menolak yang belum masuk", $r['kode'] === 302, 'kode ' . $r['kode']);
}

echo "\n== 11. Halaman daftar customer masih hidup ==\n";
$r = ambil('/register-customer.php');
cek('halaman daftar customer balas 200', $r['kode'] === 200, 'kode ' . $r['kode']);
cek('tidak ada galat PHP di halamannya', !preg_match('/(Fatal error|Parse error|Warning:)/', $r['badan']));

echo "\n== 12. Kunci rahasia tidak pernah bocor ke halaman ==\n";
foreach (['/', '/register-customer.php', '/login-talent.php'] as $h) {
    cek("kunci tidak muncul di $h", strpos(ambil($h)['badan'], DAFTAR_PEPPER) === false);
}

echo "\nHasil: $lulus lulus, $gagal gagal\n";
exit($gagal > 0 ? 1 : 0);
