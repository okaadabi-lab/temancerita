<?php
/**
 * Pengumpul kalimat yang belum ada di kamus Inggris (includes/bahasa/en.php).
 *
 * Membuka semua halaman customer dalam bahasa Inggris seperti pengunjung
 * sungguhan (termasuk sudah masuk, punya pesanan, dan salah isi formulir),
 * lalu mencetak setiap teks yang lolos tanpa terjemahan. Nama, kota, bio,
 * hobi, dan ulasan yang ditulis orang disaring keluar dari daftar.
 *
 * Alat bantu menyusun kamus, bukan uji lulus/gagal. Uji sebenarnya ada di
 * tests/uji-bahasa.php.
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

header('Content-Type: text/plain; charset=utf-8');
$pdo = temancerita_db();

$token = bin2hex(random_bytes(16));
$fToken = __DIR__ . '/../cadangan/bahasa-kumpul.token';
$fSisa = __DIR__ . '/../cadangan/bahasa-sisa.txt';
file_put_contents($fToken, $token);
@unlink($fSisa);

function panggil(string $jalur, ?array $isi = null, bool $kumpul = true): array
{
    static $toples = null;
    if ($toples === null) {
        $toples = tempnam(sys_get_temp_dir(), 'tc-bhs');
        $GLOBALS['__toples'] = $toples;
    }
    usleep(80000);
    $ch = curl_init(rtrim(APP_URL, '/') . $jalur);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => $isi === null,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_COOKIEJAR => $toples,
        CURLOPT_COOKIEFILE => $toples,
        CURLOPT_HTTPHEADER => $kumpul ? ['X-Bahasa-Kumpul: ' . $GLOBALS['token']] : [],
    ]);
    if ($isi !== null) {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($isi));
    }
    $badan = (string) curl_exec($ch);
    $kode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $pindah = (string) curl_getinfo($ch, CURLINFO_REDIRECT_URL);
    if ($isi === null && curl_getinfo($ch, CURLINFO_REDIRECT_COUNT) > 0) {
        $pindah = '(ikut) ' . (string) curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
    }
    curl_close($ch);
    return ['kode' => $kode, 'badan' => $badan, 'pindah' => $pindah];
}

function token_dari(string $html): string
{
    return preg_match('/name="csrf_token" value="([^"]+)"/', $html, $m) ? $m[1] : '';
}

$catatan = [];
$buka = static function (string $jalur, ?array $isi = null) use (&$catatan): array {
    $r = panggil($jalur, $isi);
    $catatan[] = sprintf('%-4s %s %s%s', $isi === null ? 'GET' : 'POST', $r['kode'], $jalur, $r['pindah'] ? ' -> ' . preg_replace('~^https?://[^/]+~', '', $r['pindah']) : '');
    return $r;
};

/* Pilihan bahasa disimpan lewat ?lang=en, persis seperti pengunjung menekan EN. */
$buka('/?lang=en');

/* ---------- halaman umum ---------- */
foreach ([
    '/rental-offline.php', '/rental-pacar-kondangan.php', '/apa-itu-sleep-call.php',
    '/apakah-jasa-teman-ngobrol-aman.php', '/pacar-virtual.php', '/susah-tidur-overthinking.php',
    '/tarif-sleep-call.php', '/teman-curhat-online.php', '/teman-ngobrol-malam.php',
    '/teman-ngobrol-online.php', '/kebijakan-privasi.php', '/login-customer.php',
    '/register-customer.php', '/forgot-password.php', '/forgot-password.php?role=customer',
    '/verify-otp.php?role=customer&email=' . rawurlencode('kumpul@contoh.invalid'),
] as $j) {
    $buka($j);
}

/* Profil talent: satu berlencana KTP dan berulasan, satu tanpa lencana, satu offline. */
$idProfil = [];
foreach ([
    "SELECT t.id FROM talents t WHERE t.is_approved = 1 AND t.is_active = 1 AND t.arsip_pada IS NULL AND t.akun_uji = 0 AND t.ktp_status = 'terverifikasi' AND EXISTS (SELECT 1 FROM ratings r WHERE r.talent_id = t.id) LIMIT 1",
    "SELECT id FROM talents WHERE is_approved = 1 AND is_active = 1 AND arsip_pada IS NULL AND akun_uji = 0 AND ktp_status <> 'terverifikasi' LIMIT 1",
    "SELECT id FROM talents WHERE is_approved = 1 AND is_active = 1 AND arsip_pada IS NULL AND akun_uji = 0 AND offline_verified = 1 LIMIT 1",
    "SELECT id FROM talents WHERE is_approved = 1 AND is_active = 1 AND arsip_pada IS NULL AND akun_uji = 0 AND availability IS NOT NULL LIMIT 1",
] as $sql) {
    $id = (int) $pdo->query($sql)->fetchColumn();
    if ($id > 0 && !in_array($id, $idProfil, true)) {
        $idProfil[] = $id;
        $buka('/talent/' . $id);
    }
}

/* ---------- formulir yang salah isi ---------- */
$r = $buka('/login-customer.php');
$buka('/login-customer.php', ['csrf_token' => token_dari($r['badan']), 'email' => 'tidak-ada@contoh.invalid', 'password' => 'salahsalah']);
$r = $buka('/register-customer.php');
$buka('/register-customer.php', ['csrf_token' => token_dari($r['badan']), 'name' => '', 'email' => 'bukan-email', 'phone' => '12', 'password' => '1', 'password_confirm' => '2']);
$r = $buka('/forgot-password.php?role=customer');
$buka('/forgot-password.php', ['csrf_token' => token_dari($r['badan']), 'step' => 'request', 'role' => 'customer', 'email' => 'tidak-ada@contoh.invalid']);
$buka('/forgot-password.php', ['csrf_token' => 'kedaluwarsa', 'step' => 'request', 'role' => 'customer', 'email' => 'tidak-ada@contoh.invalid']);

/* ---------- customer contoh yang sudah masuk ---------- */
$email = 'uji-bahasa-' . bin2hex(random_bytes(5)) . '@contoh.invalid';
$sandi = 'SandiUjiBahasa9';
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
$o4 = create_order($pdo, $idCust, $idTal, 30, 'online', 'chat');
$o5 = create_order($pdo, $idCust, $idTal, 180, 'online', 'sleep_call');
order_tandai_dibayar($pdo, (int) $o2['order_id']);
order_tandai_dibayar($pdo, (int) $o3['order_id']);
update_order_status($pdo, (int) $o3['order_id'], $idTal, 'completed');
order_tandai_dibayar($pdo, (int) $o5['order_id']);
update_order_status($pdo, (int) $o5['order_id'], $idTal, 'completed');
submit_rating($pdo, (int) $o5['order_id'], $idCust, 5, 'Uji bahasa, abaikan.');
order_tandai_tidak_dibayar($pdo, (int) $o4['order_id']);

$r = $buka('/login-customer.php');
$buka('/login-customer.php', ['csrf_token' => token_dari($r['badan']), 'email' => $email, 'password' => $sandi]);
$buka('/');
$buka('/dashboard-customer.php');
$buka('/pesanan-dibuat.php?id=' . (int) $o1['order_id']);
$buka('/pesanan-dibuat.php?id=' . (int) $o2['order_id']);
if ($idProfil) {
    $buka('/talent/' . $idProfil[0]);
}
/* Pesan kilat dari pemesanan yang gagal, muncul di beranda. */
$r = $buka('/');
$buka('/create-order.php', ['csrf_token' => token_dari($r['badan']), 'talent_id' => 0, 'duration_minutes' => 60, 'service_type' => 'online', 'service_code' => 'chat']);
$buka('/');
$r = $buka('/');
$buka('/create-order.php', ['csrf_token' => token_dari($r['badan']), 'talent_id' => $idTal, 'duration_minutes' => 7, 'service_type' => 'online', 'service_code' => 'chat']);
$buka('/');
/* Ganti profil dan sandi dengan isian salah supaya pesan galatnya keluar. */
$r = $buka('/dashboard-customer.php');
$tok = token_dari($r['badan']);
$buka('/dashboard-customer.php', ['csrf_token' => $tok, 'action' => 'update_profile', 'name' => '', 'phone' => '1']);
$buka('/dashboard-customer.php');
$buka('/dashboard-customer.php', ['csrf_token' => $tok, 'action' => 'update_password', 'current_password' => 'salah', 'new_password' => '1', 'new_password_confirm' => '2']);
$buka('/dashboard-customer.php');
$buka('/dashboard-customer.php', ['csrf_token' => $tok, 'action' => 'submit_rating', 'order_id' => (int) $o3['order_id'], 'rating' => 9, 'comment' => '']);
$buka('/dashboard-customer.php');
$buka('/logout.php?as=customer');
$buka('/');

/* ---------- bersih-bersih ---------- */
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
        echo 'catatan bersih-bersih: ' . $e->getMessage() . "\n";
    }
}
@unlink($fToken);
@unlink($GLOBALS['__toples'] ?? '');

/* ---------- laporan ---------- */
/* Isi buatan orang: nama, kota, hobi, bio talent, dan ulasan beserta nama
   penulisnya. Teks yang persis sama dengan salah satunya bukan urusan kamus. */
$abaikan = [];
$nama = [];
foreach ($pdo->query("SELECT name, city, hobbies, bio, minat FROM talents WHERE is_approved = 1 AND is_active = 1 AND arsip_pada IS NULL")->fetchAll(PDO::FETCH_ASSOC) as $t) {
    foreach (['name', 'city', 'hobbies', 'bio'] as $k) {
        $v = bahasa_normal((string) ($t[$k] ?? ''));
        if ($v !== '') {
            $abaikan[$v] = true;
        }
    }
    $n = bahasa_normal((string) $t['name']);
    if ($n !== '') {
        $nama[$n] = true;
        $nama[explode(' ', $n)[0]] = true;
    }
}
foreach ($pdo->query("SELECT r.comment, c.name FROM ratings r JOIN customers c ON c.id = r.customer_id")->fetchAll(PDO::FETCH_ASSOC) as $u) {
    foreach ([(string) $u['comment'], (string) $u['name'], ulasan_nama_aman((string) $u['name'])] as $v) {
        $v = bahasa_normal($v);
        if ($v !== '') {
            $abaikan[$v] = true;
        }
    }
    foreach ([(string) $u['name'], ulasan_nama_aman((string) $u['name'])] as $v) {
        $v = bahasa_normal($v);
        if ($v !== '') {
            $nama[$v] = true;
        }
    }
}
/* Isian akun contoh yang dibuat berkas ini. Disaring persis, bukan lewat
   potongan kata "uji", supaya kalimat seperti "menguji" atau "teruji" tetap
   terlaporkan. */
foreach (['Customer Uji Bahasa', 'Talent Uji Bahasa', 'Kota Uji', 'uji', 'bio uji', 'Uji bahasa, abaikan.'] as $v) {
    $abaikan[$v] = true;
}
$nama['Customer Uji Bahasa'] = true;
$nama['Talent Uji Bahasa'] = true;

/* Kalimat bertag yang memuat isi buatan orang (nama, kota, hobi, bio, ulasan)
   pasti dinamis. Kalimat hanya dicatat kalau ada potongannya yang meleset,
   dan potongan itu tetap dilaporkan sendiri sebagai [teks], jadi kalimatnya
   aman dilewati. Dicocokkan per kata utuh tanpa regex gabungan, supaya satu
   nama yang aneh tidak membuat seluruh saringan gagal diam-diam. */
$isiOrang = [];
foreach (array_keys($nama + $abaikan) as $v) {
    if (mb_strlen((string) $v) >= 3) {
        $isiOrang[] = (string) $v;
    }
}
function mengandung_kata(string $teks, string $kata): bool
{
    $mulai = 0;
    while (($i = mb_stripos($teks, $kata, $mulai)) !== false) {
        $sebelum = $i > 0 ? mb_substr($teks, $i - 1, 1) : '';
        $sesudah = mb_substr($teks, $i + mb_strlen($kata), 1);
        if (!preg_match('/^[\p{L}\p{N}]$/u', $sebelum) && !preg_match('/^[\p{L}\p{N}]$/u', $sesudah)) {
            return true;
        }
        $mulai = $i + 1;
    }
    return false;
}

$baris = is_file($fSisa) ? (file($fSisa, FILE_IGNORE_NEW_LINES) ?: []) : [];
@unlink($fSisa);
$sisa = [];
foreach ($baris as $b) {
    $p = explode("\t", $b, 3);
    if (count($p) < 3) {
        continue;
    }
    [$hal, $jenis, $teks] = $p;
    /* Inisial nama di avatar (CU, TU) juga isi buatan orang. */
    if (isset($abaikan[$teks]) || isset($nama[$teks]) || ($jenis === 'teks' && preg_match('/^\p{Lu}{1,2}$/u', $teks))
        || preg_match('/^[^,]{1,40}, \d{2}$/u', $teks)) {
        continue;
    }
    if ($jenis === 'kalimat') {
        $bersih = bahasa_normal(html_entity_decode(strip_tags($teks), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $adaIsiOrang = false;
        foreach ($isiOrang as $v) {
            if (mengandung_kata($bersih, $v)) {
                $adaIsiOrang = true;
                break;
            }
        }
        if ($adaIsiOrang) {
            continue;
        }
    }
    $hal = preg_replace('~\?.*$~', '', $hal);
    $k = $jenis . "\t" . $teks;
    $sisa[$k]['hal'][$hal] = true;
}
ksort($sisa);
echo "== Permintaan ==\n" . implode("\n", $catatan) . "\n\n";
echo '== Belum diterjemahkan: ' . count($sisa) . " ==\n";
foreach ($sisa as $k => $v) {
    [$jenis, $teks] = explode("\t", $k, 2);
    echo '[' . $jenis . '] ' . $teks . '   {' . implode(', ', array_keys($v['hal'])) . "}\n";
}

function ulasan_nama_aman(string $nama): string
{
    if (!function_exists('ulasan_samarkan_nama')) {
        require_once __DIR__ . '/../includes/ulasan.php';
    }
    return ulasan_samarkan_nama($nama);
}
