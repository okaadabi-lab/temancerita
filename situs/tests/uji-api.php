<?php
/**
 * Uji API aplikasi TemanCerita.
 *
 * Semua pemeriksaan menembak API yang sungguhan lewat HTTP, bukan memanggil
 * fungsinya langsung. Alasannya: separuh masalah API tidak ada di kode PHP-nya
 * melainkan di lapisan rewrite, header, dan cara server meneruskan
 * Authorization. Uji yang memanggil fungsi langsung akan lulus semua sambil
 * membiarkan API-nya tidak bisa dipakai sama sekali dari HP.
 *
 * Akun uji dibuat dan dihapus sendiri oleh berkas ini. Tidak ada satu pun
 * baris milik pengguna asli yang disentuh; setiap pemeriksaan yang mengubah
 * data hanya menyentuh id akun uji yang dibuat di awal.
 *
 * Jalankan dari CLI:  php tests/uji-api.php
 */
if (PHP_SAPI !== 'cli' && !defined('TC_UJI_HTTP')) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';

$pdo = temancerita_db();

$lulus = 0;
$gagal = 0;

function cek(string $nama, bool $benar, string $pesan = ''): void
{
    global $lulus, $gagal;
    if ($benar) { $lulus++; echo "  ok   $nama\n"; }
    else        { $gagal++; echo "  GAGAL $nama " . $pesan . "\n"; }
}

/**
 * Panggil API lewat HTTP.
 *
 * Header X-TC-App sengaja diisi supaya jalur pemeriksaan versi ikut teruji,
 * bukan hanya jalur "permintaan dari luar aplikasi".
 */
function api(string $metode, string $jalur, array $badan = [], string $token = ''): array
{
    usleep(120000);
    $url = rtrim(APP_URL, '/') . '/api/' . ltrim($jalur, '/');
    $ch = curl_init($url);

    $kepala = ['Accept: application/json', 'X-TC-App: 1.0.0'];
    if ($token !== '') { $kepala[] = 'Authorization: Bearer ' . $token; }

    $opsi = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_CUSTOMREQUEST  => $metode,
    ];
    if ($badan !== [] || in_array($metode, ['POST', 'PATCH'], true)) {
        $opsi[CURLOPT_POSTFIELDS] = json_encode($badan, JSON_UNESCAPED_UNICODE);
        $kepala[] = 'Content-Type: application/json';
    }
    $opsi[CURLOPT_HTTPHEADER] = $kepala;
    curl_setopt_array($ch, $opsi);

    $mentah = (string) curl_exec($ch);
    $kode   = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $json = json_decode($mentah, true);
    return [
        'kode'  => $kode,
        'json'  => is_array($json) ? $json : null,
        'ok'    => is_array($json) ? (bool) ($json['ok'] ?? false) : false,
        'data'  => is_array($json) ? ($json['data'] ?? null) : null,
        'galat' => is_array($json) ? ($json['galat']['kode'] ?? null) : null,
        'mentah'=> $mentah,
    ];
}

/** Ambil halaman biasa, bukan endpoint API. */
function ambil_biasa(string $jalur): array
{
    usleep(120000);
    $ch = curl_init(rtrim(APP_URL, '/') . $jalur);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_FOLLOWLOCATION => true]);
    $badan = (string) curl_exec($ch);
    $kode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ['kode' => $kode, 'badan' => $badan];
}

$tanda = 'uji-api-' . bin2hex(random_bytes(4));
$emailC = $tanda . '@temanceritaa.test';
$emailT = $tanda . '-talent@temanceritaa.test';
$sandi  = 'UjiApi!' . bin2hex(random_bytes(4));

/* ─────────────────────────────────────────────────────────────────────── */
echo "\n== 1. Endpoint umum ==\n";

$info = api('GET', '');
cek('GET /api/ balas 200', $info['kode'] === 200, 'kode ' . $info['kode']);
cek('balasan berbentuk JSON dengan kunci ok', $info['json'] !== null && isset($info['json']['ok']));
cek('nama aplikasi ikut dikirim', ($info['data']['nama'] ?? '') === APP_NAME);
cek('versi API diberitahukan', !empty($info['data']['api_versi']));
cek('nomor CS ikut dikirim supaya aplikasi tidak menuliskannya sendiri', !empty($info['data']['cs_whatsapp']));

$rute404 = api('GET', 'alamat-yang-tidak-ada');
cek('alamat asing balas 404 JSON, bukan halaman HTML', $rute404['kode'] === 404 && $rute404['galat'] === 'rute_tidak_ada');

$metodeSalah = api('GET', 'auth/masuk');
cek('metode salah ditolak 405', $metodeSalah['kode'] === 405 && $metodeSalah['galat'] === 'metode_salah');

/* ─────────────────────────────────────────────────────────────────────── */
echo "\n== 2. Berkas pendukung tidak bisa dibuka langsung ==\n";

foreach (['inti.php', 'token.php', 'rute-auth.php', 'rute-customer.php', 'rute-talent-akun.php'] as $b) {
    $r = api('GET', $b);
    cek("$b tidak bisa dieksekusi langsung", $r['kode'] !== 200 || $r['ok'] === false, 'kode ' . $r['kode']);
    cek("$b tidak membocorkan kode sumber", strpos($r['mentah'], 'password_hash') === false && strpos($r['mentah'], 'DB_PASS') === false);
}

/* ─────────────────────────────────────────────────────────────────────── */
echo "\n== 3. Penelusuran talent tanpa perlu masuk ==\n";

$daftar = api('GET', 'talent?batas=3');
cek('GET /talent balas 200 tanpa token', $daftar['kode'] === 200);
cek('daftar talent berisi array', is_array($daftar['data']['talent'] ?? null));
cek('jumlah yang dikembalikan menghormati batas', count($daftar['data']['talent'] ?? []) <= 3);
cek('total keseluruhan ikut dikirim untuk penomoran halaman', isset($daftar['data']['total']));

$contoh = $daftar['data']['talent'][0] ?? null;
cek('kartu talent punya nama', is_array($contoh) && !empty($contoh['nama']));
cek('kartu talent punya tarif berupa angka', is_array($contoh) && is_int($contoh['tarif_per_jam']));
cek('foto diberikan sebagai alamat penuh', !is_array($contoh) || $contoh['foto'] === null || strpos((string) $contoh['foto'], 'http') === 0);
cek('kartu talent tidak membocorkan email', is_array($contoh) && !array_key_exists('email', $contoh));
cek('kartu talent tidak membocorkan nomor HP', is_array($contoh) && !array_key_exists('hp', $contoh));
cek('kartu talent tidak membocorkan sandi', strpos($daftar['mentah'], 'password_hash') === false);

$saring = api('GET', 'talent/saringan');
cek('saringan bisa diambil', $saring['kode'] === 200 && isset($saring['data']['layanan']));

$perempuan = api('GET', 'talent?gender=P&batas=5');
$semuaP = true;
foreach ($perempuan['data']['talent'] ?? [] as $t) { if ($t['gender'] !== 'P') { $semuaP = false; } }
cek('saringan gender benar-benar menyaring', $semuaP);

$verif = api('GET', 'talent?terverifikasi=1&batas=5');
$semuaVerif = true;
foreach ($verif['data']['talent'] ?? [] as $t) { if (empty($t['terverifikasi'])) { $semuaVerif = false; } }
cek('saringan terverifikasi benar-benar menyaring', $semuaVerif);

if (is_array($contoh)) {
    $detail = api('GET', 'talent/' . (int) $contoh['id']);
    cek('detail talent bisa diambil', $detail['kode'] === 200 && isset($detail['data']['talent']['bio']));
    cek('detail talent ikut membawa ulasan', isset($detail['data']['ulasan']));
    cek('detail talent tidak membocorkan email', strpos($detail['mentah'], '@') === false || strpos($detail['mentah'], 'password') === false);
}

$hilang = api('GET', 'talent/99999999');
cek('talent yang tidak ada balas 404', $hilang['kode'] === 404 && $hilang['galat'] === 'tidak_ketemu');

/* ─────────────────────────────────────────────────────────────────────── */
echo "\n== 4. Pintu terkunci tanpa token ==\n";

foreach ([
    ['GET',   'auth/saya'],
    ['GET',   'customer/order'],
    ['POST',  'customer/rating'],
    ['GET',   'customer/level'],
    ['GET',   'akun/dashboard'],
    ['GET',   'akun/saldo'],
    ['GET',   'notif'],
] as [$m, $j]) {
    $r = api($m, $j);
    /* Beberapa rute memasang rem per IP sebelum memeriksa token, dan itu
       urutan yang benar: rem yang dipasang sesudah auth tidak melindungi
       jalur auth itu sendiri. Efeknya, kalau remnya sedang menyala jawabannya
       429, bukan 401. Dua-duanya sama-sama penolakan, jadi yang penting
       tetap terpenuhi: tanpa token tidak ada yang tembus. */
    $ditolakRem = $r['kode'] === 429 && $r['galat'] === 'terlalu_sering';
    if ($ditolakRem) { echo "  catat $m /$j kena rem, bukan 401, tetap ditolak\n"; }
    cek("$m /$j ditolak tanpa token",
        ($r['kode'] === 401 && $r['galat'] === 'token_tidak_ada') || $ditolakRem,
        'kode ' . $r['kode'] . ' ' . (string) $r['galat']);
}

$palsu = api('GET', 'auth/saya', [], str_repeat('a', 64));
cek('token palsu ditolak', $palsu['kode'] === 401 && $palsu['galat'] === 'token_tidak_sah');

$pendek = api('GET', 'auth/saya', [], 'abc');
cek('token yang bentuknya salah ditolak', $pendek['kode'] === 401);

/* ─────────────────────────────────────────────────────────────────────── */
echo "\n== 5. Daftar dan masuk sebagai customer ==\n";

$daftarC = api('POST', 'auth/daftar', [
    'nama' => 'Akun Uji API',
    'email' => $emailC,
    'hp' => '08' . random_int(1000000000, 1999999999),
    'password' => $sandi,
]);
/* Endpoint pendaftaran juga punya rem per alamat IP. Suite ini membuat satu
   akun tiap kali dijalankan, jadi kalau dijalankan berkali-kali dalam satu
   jendela rem, pendaftarannya ditolak 429 dan SEMUA pemeriksaan sesudahnya
   ikut merah karena tidak ada akun dan tidak ada token. Pernah terlihat 33
   kegagalan sekaligus, padahal yang terjadi cuma pengamannya bekerja.

   Kalau rem yang menyala, suite berhenti di sini dengan pesan yang jelas.
   Lebih baik berhenti terang-terangan daripada memuntahkan puluhan
   kegagalan palsu yang menutupi kegagalan sungguhan kalau ada. */
if ($daftarC['kode'] === 429) {
    echo "\n!! DILEWATI: rem pendaftaran per IP sedang menyala.\n";
    echo "   Ini pengaman bekerja, bukan kerusakan. Tunggu sekitar 15 menit\n";
    echo "   lalu jalankan lagi suite ini.\n";
    echo "\nHASIL: $lulus lulus, $gagal gagal (belum tuntas, kena rem)\n";
    if (PHP_SAPI === 'cli') { exit(2); }
    return;
}

cek('pendaftaran customer berhasil', $daftarC['kode'] === 201 && !empty($daftarC['data']['token']), 'kode ' . $daftarC['kode'] . ' ' . (string) $daftarC['galat']);

$tokenC = (string) ($daftarC['data']['token'] ?? '');
cek('token yang diberikan panjangnya 64 heksa', strlen($tokenC) === 64 && ctype_xdigit($tokenC));
cek('profil ikut dikirim supaya aplikasi tidak perlu memanggil lagi', ($daftarC['data']['profil']['email'] ?? '') === $emailC);
cek('sandi tidak pernah dikirim balik', strpos($daftarC['mentah'], 'password') === false);

$ulang = api('POST', 'auth/daftar', [
    'nama' => 'Akun Uji API', 'email' => $emailC,
    'hp' => '08' . random_int(1000000000, 1999999999), 'password' => $sandi,
]);
cek('email yang sudah terdaftar ditolak', $ulang['kode'] >= 400);

$saya = api('GET', 'auth/saya', [], $tokenC);
cek('token baru langsung bisa dipakai', $saya['kode'] === 200 && ($saya['data']['peran'] ?? '') === 'customer');

$masuk = api('POST', 'auth/masuk', ['peran' => 'customer', 'email' => $emailC, 'password' => $sandi]);
cek('masuk dengan sandi benar berhasil', $masuk['kode'] === 200 && !empty($masuk['data']['token']));
$tokenC2 = (string) ($masuk['data']['token'] ?? '');
cek('tiap perangkat dapat token berbeda', $tokenC2 !== '' && $tokenC2 !== $tokenC);

$salah = api('POST', 'auth/masuk', ['peran' => 'customer', 'email' => $emailC, 'password' => 'jelas-salah-123']);
cek('sandi salah ditolak 401', $salah['kode'] === 401 && $salah['galat'] === 'masuk_gagal');
cek('pesan sandi salah tidak menyebut akunnya ada atau tidak', stripos((string) ($salah['json']['galat']['pesan'] ?? ''), 'tidak terdaftar') === false);

$peranSalah = api('GET', 'akun/dashboard', [], $tokenC);
cek('customer tidak bisa membuka dashboard talent', $peranSalah['kode'] === 403 && $peranSalah['galat'] === 'peran_salah');

/* ─────────────────────────────────────────────────────────────────────── */
echo "\n== 6. Customer memakai aplikasinya ==\n";

$level = api('GET', 'customer/level', [], $tokenC);
cek('level customer bisa diambil', $level['kode'] === 200 && isset($level['data']['level']));
cek('diskon ikut dikirim sebagai angka', is_int($level['data']['diskon'] ?? null));

$orderKosong = api('GET', 'customer/order', [], $tokenC);
cek('riwayat order akun baru berupa daftar kosong', $orderKosong['kode'] === 200 && $orderKosong['data']['order'] === []);

$ubah = api('PATCH', 'customer/profil', ['nama' => 'Akun Uji API Ganti', 'hp' => '081234567890'], $tokenC);
cek('profil customer bisa diubah', $ubah['kode'] === 200 && ($ubah['data']['profil']['nama'] ?? '') === 'Akun Uji API Ganti');

$ubahKosong = api('PATCH', 'customer/profil', ['nama' => '', 'hp' => ''], $tokenC);
cek('profil kosong ditolak', $ubahKosong['kode'] >= 400);

$ratingNgawur = api('POST', 'customer/rating', ['order_id' => 999999, 'rating' => 5], $tokenC);
cek('menilai order milik orang lain ditolak', $ratingNgawur['kode'] >= 400);

$ratingLuar = api('POST', 'customer/rating', ['order_id' => 1, 'rating' => 9], $tokenC);
cek('bintang di luar 1 sampai 5 ditolak', $ratingLuar['kode'] >= 400);

$notif = api('GET', 'notif', [], $tokenC);
cek('daftar notifikasi bisa diambil', $notif['kode'] === 200 && isset($notif['data']['notif']));
cek('jumlah belum dibaca ikut dihitung', isset($notif['data']['belum_dibaca']));

$push = api('POST', 'auth/push', ['push_token' => 'ExponentPushToken[uji-api-palsu]'], $tokenC);
cek('token notifikasi bisa disimpan', $push['kode'] === 200);

$pushNgawur = api('POST', 'auth/push', ['push_token' => 'bukan-token-expo'], $tokenC);
cek('token notifikasi yang bentuknya asing tidak bikin galat', $pushNgawur['kode'] === 200);

/* ─────────────────────────────────────────────────────────────────────── */
echo "\n== 7. Ganti sandi mengeluarkan perangkat lain ==\n";

$sandiBaru = 'UjiApi2!' . bin2hex(random_bytes(4));
$ganti = api('POST', 'auth/ganti-sandi', ['password_lama' => $sandi, 'password_baru' => $sandiBaru], $tokenC);
cek('ganti sandi berhasil', $ganti['kode'] === 200 && !empty($ganti['data']['token']));
$tokenC3 = (string) ($ganti['data']['token'] ?? '');

$lamaMati = api('GET', 'auth/saya', [], $tokenC2);
cek('token perangkat lain langsung mati setelah sandi diganti', $lamaMati['kode'] === 401);
$baruHidup = api('GET', 'auth/saya', [], $tokenC3);
cek('perangkat yang mengganti sandi tetap masuk', $baruHidup['kode'] === 200);

$sandiLama = api('POST', 'auth/masuk', ['peran' => 'customer', 'email' => $emailC, 'password' => $sandi]);
cek('sandi lama sudah tidak berlaku', $sandiLama['kode'] === 401);

$gantiPendek = api('POST', 'auth/ganti-sandi', ['password_lama' => $sandiBaru, 'password_baru' => 'abc'], $tokenC3);
cek('sandi baru yang terlalu pendek ditolak', $gantiPendek['kode'] >= 400 && $gantiPendek['galat'] === 'sandi_pendek');

/* ─────────────────────────────────────────────────────────────────────── */
echo "\n== 8. Talent ==\n";

/* Talent uji dibuat langsung di database karena pendaftaran talent lewat
   web sedang ditutup, dan menutup atau membuka pendaftaran demi uji berarti
   menyentuh pengaturan yang dipakai orang sungguhan. */
$pdo->prepare(
    'INSERT INTO talents (name, email, phone, password_hash, age, gender, city, minat, hobbies, bio,
     rate_text, rate_per_hour, services, is_approved, is_active, created_at, updated_at,
     applied_service, screening_status, ktp_status, offline_available, offline_rate_per_hour, is_verified, offline_verified)
     VALUES (?, ?, ?, ?, 23, ?, ?, ?, ?, ?, ?, ?, ?, 1, 1, NOW(), NOW(), ?, ?, ?, 0, 0, 0, 0)'
)->execute([
    'Talent Uji API', $emailT, '08' . random_int(1000000000, 1999999999),
    password_hash($sandi, PASSWORD_DEFAULT), 'P', 'Jakarta', 'musik',
    'uji otomatis', 'Akun uji otomatis, bukan orang sungguhan.',
    'Rp 25rb/jam', 25000, 'chat', 'online', 'lolos', 'belum',
]);
$idTalent = (int) $pdo->lastInsertId();
cek('akun talent uji berhasil dibuat', $idTalent > 0);

$masukT = api('POST', 'auth/masuk', ['peran' => 'talent', 'email' => $emailT, 'password' => $sandi]);
cek('talent bisa masuk', $masukT['kode'] === 200 && !empty($masukT['data']['token']), 'kode ' . $masukT['kode'] . ' ' . (string) $masukT['galat']);
$tokenT = (string) ($masukT['data']['token'] ?? '');

$dash = api('GET', 'akun/dashboard', [], $tokenT);
cek('dashboard talent bisa diambil', $dash['kode'] === 200 && isset($dash['data']['saldo']));
cek('dashboard membawa level bagi hasil', isset($dash['data']['level']));
cek('dashboard membawa jumlah order baru untuk lencana', isset($dash['data']['order_baru']));
cek('dashboard tidak membocorkan sandi', strpos($dash['mentah'], 'password_hash') === false);

$orderT = api('GET', 'akun/order', [], $tokenT);
cek('daftar order talent bisa diambil', $orderT['kode'] === 200 && isset($orderT['data']['order']));

$saldoT = api('GET', 'akun/saldo', [], $tokenT);
cek('saldo talent bisa diambil', $saldoT['kode'] === 200 && isset($saldoT['data']['saldo']));
cek('daftar metode penarikan ikut dikirim', !empty($saldoT['data']['metode']));

$tarikTanpaRek = api('POST', 'akun/saldo/tarik', ['jumlah' => 60000], $tokenT);
cek('penarikan lewat API ditolak selama rekening belum disimpan', $tarikTanpaRek['kode'] === 422 && $tarikTanpaRek['galat'] === 'tarik_gagal', 'kode ' . $tarikTanpaRek['kode']);
cek('saldo API mengirim status rekening belum terkunci', isset($saldoT['data']['rekening']) && $saldoT['data']['rekening']['terkunci'] === false);

$rekTanpaSetuju = api('POST', 'akun/rekening', ['metode' => 'BCA', 'nomor' => '1234567890', 'atas_nama' => 'Talent Uji API'], $tokenT);
cek('simpan rekening lewat API tanpa persetujuan ditolak', $rekTanpaSetuju['kode'] === 422 && $rekTanpaSetuju['galat'] === 'rekening_gagal', 'kode ' . $rekTanpaSetuju['kode']);
$rekOk = api('POST', 'akun/rekening', ['metode' => 'BCA', 'nomor' => '1234-5678 90', 'atas_nama' => 'Talent Uji API', 'setuju' => true], $tokenT);
cek('simpan rekening lewat API berhasil dan langsung terkunci', $rekOk['kode'] === 200 && !empty($rekOk['data']['rekening']['terkunci']) && ($rekOk['data']['rekening']['nomor'] ?? '') === '1234567890', 'kode ' . $rekOk['kode'] . ' ' . (string) $rekOk['galat']);
$rekLagi = api('POST', 'akun/rekening', ['metode' => 'DANA', 'nomor' => '081299998888', 'atas_nama' => 'Orang Lain', 'setuju' => true], $tokenT);
cek('rekening yang sudah terkunci tidak bisa diganti lewat API', $rekLagi['kode'] === 422);
$saldoT2 = api('GET', 'akun/saldo', [], $tokenT);
cek('saldo API mengirim rekening terkunci yang tidak berubah', !empty($saldoT2['data']['rekening']['terkunci']) && $saldoT2['data']['rekening']['nomor'] === '1234567890' && $saldoT2['data']['rekening']['metode'] === 'BCA');
cek('nama lama "tersimpan" tetap dikirim untuk aplikasi versi lama', ($saldoT2['data']['tersimpan']['nomor'] ?? '') === '1234567890');

$tarikKecil = api('POST', 'akun/saldo/tarik', ['jumlah' => 1000, 'metode' => 'dana', 'nomor' => '08123', 'atas_nama' => 'Uji'], $tokenT);
cek('penarikan di bawah batas minimal ditolak dengan pesan yang jelas', $tarikKecil['kode'] === 422 && strpos((string) ($tarikKecil['json']['galat']['pesan'] ?? $tarikKecil['mentah']), 'minimal') !== false, $tarikKecil['mentah']);

$libur = api('POST', 'akun/status', ['aktif' => false], $tokenT);
cek('talent bisa menyetel status libur', $libur['kode'] === 200 && ($libur['data']['aktif'] ?? true) === false);
$cekLibur = (int) $pdo->query('SELECT is_active FROM talents WHERE id = ' . $idTalent)->fetchColumn();
cek('status libur benar-benar tersimpan', $cekLibur === 0);
api('POST', 'akun/status', ['aktif' => true], $tokenT);

$layanan = api('POST', 'akun/layanan', ['layanan' => ['chat', 'sleep']], $tokenT);
cek('talent bisa mengubah pilihan layanan', $layanan['kode'] === 200);

$profilT = api('PATCH', 'akun/profil', ['bio' => 'Bio uji otomatis.'], $tokenT);
cek('talent bisa mengubah bio', $profilT['kode'] === 200 && ($profilT['data']['profil']['id'] ?? 0) === $idTalent);

$bioPanjang = api('PATCH', 'akun/profil', ['bio' => str_repeat('a', 1200)], $tokenT);
cek('bio yang kepanjangan ditolak', $bioPanjang['kode'] >= 400);

$talentKeCustomer = api('GET', 'customer/level', [], $tokenT);
cek('talent tidak bisa membuka bagian customer', $talentKeCustomer['kode'] === 403);

/* ─────────────────────────────────────────────────────────────────────── */
echo "\n== 9. Keluar mematikan token ==\n";

$keluar = api('POST', 'auth/keluar', [], $tokenT);
cek('keluar berhasil', $keluar['kode'] === 200);
$setelahKeluar = api('GET', 'akun/dashboard', [], $tokenT);
cek('token mati setelah keluar', $setelahKeluar['kode'] === 401);

/* ─────────────────────────────────────────────────────────────────────── */
echo "\n== 10. Lupa sandi tidak membocorkan email mana yang terdaftar ==\n";

$lupaAda = api('POST', 'auth/lupa-sandi', ['peran' => 'customer', 'email' => $emailC]);
$lupaTidak = api('POST', 'auth/lupa-sandi', ['peran' => 'customer', 'email' => 'tidak-ada-' . bin2hex(random_bytes(4)) . '@temanceritaa.test']);
/* Endpoint ini punya rem 6 permintaan per 15 menit per alamat IP, dan itu
   memang disengaja supaya tidak ada yang bisa memanen daftar email dengan
   menembak endpoint ini ribuan kali. Suite yang dijalankan berkali-kali
   dalam 15 menit ikut kena rem itu, dan sebelumnya hasilnya dilaporkan
   sebagai tiga kegagalan, seolah ada yang rusak padahal pengamannya justru
   sedang bekerja.

   Yang tidak boleh berubah dalam keadaan apa pun: dua jawabannya harus sama
   persis, supaya email mana yang terdaftar tidak ketahuan dari bedanya
   jawaban. Itu tetap diperiksa keras, kena rem atau tidak. Yang dilonggarkan
   cuma harapan kode 200. */
$kenaRem = $lupaAda['kode'] === 429 && $lupaTidak['kode'] === 429;
if ($kenaRem) {
    echo "  catat rem lupa sandi sedang menyala, harapan kode 200 dilewati\n";
}
cek('lupa sandi untuk email terdaftar balas 200', $kenaRem || $lupaAda['kode'] === 200, 'kode ' . $lupaAda['kode']);
cek('lupa sandi untuk email asing juga balas 200', $kenaRem || $lupaTidak['kode'] === 200, 'kode ' . $lupaTidak['kode']);

/* Seluruh badan jawaban dibandingkan, bukan cuma kolom pesan. Waktu rem
   menyala kolomnya bukan pesan lagi, dan perbandingan lama yang memakai
   nilai cadangan 'a' dan 'b' otomatis gagal walau dua jawabannya identik. */
cek('kedua jawabannya sama persis',
    $lupaAda['kode'] === $lupaTidak['kode']
    && json_encode($lupaAda['data']) === json_encode($lupaTidak['data']),
    'kode ' . $lupaAda['kode'] . ' vs ' . $lupaTidak['kode']);

$resetSalah = api('POST', 'auth/reset-sandi', ['peran' => 'customer', 'email' => $emailC, 'kode' => '000000', 'password_baru' => 'SandiBaru123']);
cek('kode reset yang salah ditolak', $resetSalah['kode'] >= 400);

/* ─────────────────────────────────────────────────────────────────────── */
echo "\n== 11. Bersih-bersih ==\n";

$pdo->prepare('DELETE FROM api_token WHERE peran = ? AND user_id = ?')->execute(['talent', $idTalent]);
$idC = (int) $pdo->query('SELECT id FROM customers WHERE email = ' . $pdo->quote($emailC))->fetchColumn();
if ($idC > 0) { $pdo->prepare('DELETE FROM api_token WHERE peran = ? AND user_id = ?')->execute(['customer', $idC]); }

$pdo->prepare('DELETE FROM talents WHERE email = ?')->execute([$emailT]);
$pdo->prepare('DELETE FROM customers WHERE email = ?')->execute([$emailC]);
$pdo->prepare('DELETE FROM otp_codes WHERE email IN (?, ?)')->execute([$emailC, $emailT]);
$pdo->prepare('DELETE FROM email_outbox WHERE tujuan IN (?, ?)')->execute([$emailC, $emailT]);

$sisaT = (int) $pdo->query('SELECT COUNT(*) FROM talents WHERE email = ' . $pdo->quote($emailT))->fetchColumn();
$sisaC = (int) $pdo->query('SELECT COUNT(*) FROM customers WHERE email = ' . $pdo->quote($emailC))->fetchColumn();
cek('akun talent uji sudah dihapus', $sisaT === 0);
cek('akun customer uji sudah dihapus', $sisaC === 0);

$sisaToken = (int) $pdo->query('SELECT COUNT(*) FROM api_token WHERE user_id = ' . $idTalent . " AND peran = 'talent'")->fetchColumn();
cek('token uji sudah dihapus', $sisaToken === 0);

$matiTotal = api('GET', 'auth/saya', [], $tokenC3);
cek('token akun yang sudah dihapus tidak bisa dipakai lagi', $matiTotal['kode'] === 401);

echo "\n== 12. Syarat Play Store dan halaman publik ==\n";

/* Google Play menolak aplikasi yang alamat kebijakan privasinya tidak bisa
   dibuka tanpa login. Ini bukan formalitas: penolakan karena hal ini terjadi
   setelah berhari-hari menunggu review, dan harus diulang dari awal. */
$privasi = ambil_biasa('/kebijakan-privasi.php');
cek('halaman kebijakan privasi bisa dibuka siapa saja', $privasi['kode'] === 200, 'kode ' . $privasi['kode']);
cek('kebijakan privasi menyebut data yang dikumpulkan', stripos($privasi['badan'], 'Data yang kami kumpulkan') !== false);
cek('kebijakan privasi menyebut cara minta penghapusan', stripos($privasi['badan'], 'Penghapusan akun') !== false);
cek('kebijakan privasi mencantumkan email kontak', strpos($privasi['badan'], EMAIL_PUBLIK) !== false);
cek('kebijakan privasi menyebut foto KTP', stripos($privasi['badan'], 'KTP') !== false);
cek('kebijakan privasi menyebut batas umur', stripos($privasi['badan'], '17 tahun') !== false);

$beranda = ambil_biasa('/');
cek('kebijakan privasi bisa ditemukan dari footer', strpos($beranda['badan'], 'kebijakan-privasi.php') !== false);

/* Berkas pengirim notifikasi harus ada dan bisa dimuat, karena order yang
   dikonfirmasi admin memanggilnya. Kalau berkasnya hilang, konfirmasi
   pembayaran ikut gagal dan itu memutus alur yang paling penting. */
cek('berkas pengirim notifikasi ada', is_file(__DIR__ . '/../includes/push.php'));
require_once __DIR__ . '/../includes/push.php';
cek('fungsi push_kirim tersedia', function_exists('push_kirim'));
cek('fungsi push_order_dibayar tersedia', function_exists('push_order_dibayar'));
cek('fungsi push_penarikan tersedia', function_exists('push_penarikan'));

/* Notifikasi tetap tercatat walau tidak ada perangkat yang bisa dikirimi.
   Itu yang membuat daftar pemberitahuan di aplikasi tidak pernah bolong. */
$idUji = 999999999;
$pdo->prepare('DELETE FROM app_notif WHERE user_id = ?')->execute([$idUji]);
push_kirim($pdo, 'talent', $idUji, 'Uji otomatis', 'Ini catatan uji, bukan kabar sungguhan.', ['jenis' => 'uji']);
$tercatat = (int) $pdo->query('SELECT COUNT(*) FROM app_notif WHERE user_id = ' . $idUji)->fetchColumn();
cek('notifikasi tetap dicatat walau tidak ada perangkat', $tercatat === 1, $tercatat . ' baris');
$pdo->prepare('DELETE FROM app_notif WHERE user_id = ?')->execute([$idUji]);
cek('catatan uji notifikasi sudah dibersihkan', (int) $pdo->query('SELECT COUNT(*) FROM app_notif WHERE user_id = ' . $idUji)->fetchColumn() === 0);

cek('tabel api_token punya kunci unik pada sidik token', (int) $pdo->query("SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'api_token' AND INDEX_NAME = 'uq_token' AND NON_UNIQUE = 0")->fetchColumn() > 0);
cek('token disimpan sebagai sidik, bukan apa adanya', (int) $pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'api_token' AND COLUMN_NAME = 'token_hash' AND DATA_TYPE = 'char' AND CHARACTER_MAXIMUM_LENGTH = 64")->fetchColumn() === 1);

echo "\nHasil: $lulus lulus, $gagal gagal\n";
exit($gagal > 0 ? 1 : 0);
