<?php
/**
 * uji-masuk-sosial.php (15 Des 2026)
 *
 * Menjaga:
 *   A. Token Google dari aplikasi: audiens harus Client ID kita, penerbit
 *      Google, belum habis, email terverifikasi.
 *   B. Token Facebook: harus sah, untuk App ID kita, user id cocok, punya email.
 *   C. Pencocokan akun Facebook: sambung, naikkan tamu, talent saja, baru,
 *      tolak kalau email sudah tersambung ke akun Facebook lain.
 *   D. Akun baru lewat login sosial butuh persetujuan (sosial_akan_buat_baru).
 *   E. Versi aplikasi: minimal tidak bisa diturunkan di bawah kode,
 *      tautan Play/unduh.
 *   F. Laporan galat: digabung, data pribadi dibuang.
 *   G. Sumber: endpoint, centang daftar web/aplikasi, nomor WA sebelum pesan,
 *      izin yang dibuang di manifest.
 *
 * SQLite di memori, permintaan ke Google/Facebook diganti fungsi palsu.
 * Jalankan: php tests/uji-masuk-sosial.php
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

if (is_file($akar . '/includes/config.php')) {
    require_once $akar . '/includes/config.php';
}
foreach ([
    'APP_URL' => 'https://temanceritaa.com', 'APP_NAME' => 'TemanCerita',
    'ORDER_WHATSAPP' => '6280000000000', 'CS_WHATSAPP' => '6280000000000',
    'EMAIL_PUBLIK' => 'admin@temanceritaa.com', 'DAFTAR_PEPPER' => 'uji-pepper',
    'DAFTAR_JEDA_BULAN' => 6,
] as $k => $v) {
    if (!defined($k)) { define($k, $v); }
}
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['HTTP_USER_AGENT'] = 'uji';
$_SESSION = [];

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$pdo->sqliteCreateFunction('NOW', fn () => date('Y-m-d H:i:s'), 0);
$pdo->sqliteCreateFunction('CURDATE', fn () => date('Y-m-d'), 0);
$pdo->sqliteCreateFunction('GREATEST', fn (...$a) => max($a));
$pdo->sqliteCreateFunction('FIELD', function ($v, ...$daftar) { $i = array_search($v, $daftar, false); return $i === false ? 0 : $i + 1; });
$pdo->exec("
CREATE TABLE app_settings (setting_key TEXT PRIMARY KEY, setting_value TEXT);
INSERT INTO app_settings VALUES
    ('google_client_id', '123-abc.apps.googleusercontent.com'), ('google_client_secret', 'GOCSPX-rahasia-uji-123456'), ('google_aktif', '1'),
    ('facebook_app_id', '111222333'), ('facebook_app_secret', '0123456789abcdef0123456789abcdef'), ('facebook_aktif', '1'),
    ('apl_versi_minimal', '2.5.0'), ('apl_versi_terbaru', '2.8.0'), ('apl_link_unduh', 'https://temanceritaa.com/unduh');
CREATE TABLE customers (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, email TEXT UNIQUE, email_norm TEXT, phone TEXT NOT NULL DEFAULT '',
    password_hash TEXT NOT NULL, is_verified INTEGER DEFAULT 0, tamu INTEGER DEFAULT 0, hp_kembar INTEGER DEFAULT 0,
    google_sub TEXT UNIQUE, google_terhubung TEXT, facebook_id TEXT UNIQUE, facebook_terhubung TEXT, created_at TEXT DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE talents (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, email TEXT UNIQUE, email_norm TEXT, phone TEXT, password_hash TEXT,
    is_approved INTEGER DEFAULT 0, created_at TEXT DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE daftar_blokir (id INTEGER PRIMARY KEY AUTOINCREMENT, sidik TEXT, tingkat TEXT, sampai TEXT, dicabut_pada TEXT);
CREATE TABLE security_log (id INTEGER PRIMARY KEY AUTOINCREMENT, jenis TEXT, identitas TEXT, ip TEXT, agen TEXT, keterangan TEXT);
CREATE TABLE galat_aplikasi (id INTEGER PRIMARY KEY AUTOINCREMENT, sidik TEXT UNIQUE, pesan TEXT, tumpukan TEXT, versi TEXT, perangkat TEXT,
    peran TEXT, akun_id INTEGER, jumlah INTEGER DEFAULT 1, pertama TEXT, terakhir TEXT, selesai INTEGER DEFAULT 0);
");

require_once $akar . '/includes/functions.php';
require_once $akar . '/includes/auth.php';
require_once $akar . '/includes/security.php';
require_once $akar . '/includes/masuk-sosial.php';
require_once $akar . '/includes/aplikasi-versi.php';

$sumber = static fn (string $f): string => (string) @file_get_contents($akar . '/' . $f);

/* Jawaban palsu Google/Facebook, diatur per kasus. */
$jawab = [];
$GLOBALS['google_http_pengganti'] = function (string $metode, string $url) use (&$jawab): array {
    foreach ($jawab as $awalan => $j) {
        if (str_contains($url, $awalan)) {
            return ['status' => $j[0], 'body' => json_encode($j[1]), 'error' => ''];
        }
    }
    return ['status' => 500, 'body' => '', 'error' => 'tidak diatur'];
};
$idt = 'aaa.bbb.ccc';

// ═════════ A. Google ═════════
$dasar = ['aud' => '123-abc.apps.googleusercontent.com', 'iss' => 'https://accounts.google.com', 'exp' => time() + 600,
          'sub' => '10987', 'email' => 'Budi@Gmail.com', 'email_verified' => 'true', 'name' => 'Budi Santoso'];
$jawab = ['tokeninfo' => [200, $dasar]];
$h = google_periksa_id_token($pdo, $idt);
periksa('A1 token Google sah diterima, email dikecilkan', $h['ok'] && $h['profil']['email'] === 'budi@gmail.com' && $h['profil']['sub'] === '10987');
$jawab = ['tokeninfo' => [200, ['aud' => '999-lain.apps.googleusercontent.com'] + $dasar]];
periksa('A2 token untuk aplikasi lain ditolak', !google_periksa_id_token($pdo, $idt)['ok']);
$jawab = ['tokeninfo' => [200, ['iss' => 'https://jahat.example'] + $dasar]];
periksa('A3 penerbit selain Google ditolak', !google_periksa_id_token($pdo, $idt)['ok']);
$jawab = ['tokeninfo' => [200, ['exp' => time() - 5] + $dasar]];
periksa('A4 token kedaluwarsa ditolak', !google_periksa_id_token($pdo, $idt)['ok']);
$jawab = ['tokeninfo' => [200, ['email_verified' => 'false'] + $dasar]];
periksa('A5 email belum diverifikasi Google ditolak', !google_periksa_id_token($pdo, $idt)['ok']);
$jawab = ['tokeninfo' => [400, ['error' => 'invalid_token']]];
periksa('A6 token palsu (Google menolak) ditolak', !google_periksa_id_token($pdo, $idt)['ok']);
periksa('A7 bentuk token bukan JWT ditolak tanpa bertanya ke Google', !google_periksa_id_token($pdo, 'bukan-jwt')['ok']);

// ═════════ B. Facebook ═════════
$fbOk = ['debug_token' => [200, ['data' => ['is_valid' => true, 'app_id' => '111222333', 'user_id' => '5550001', 'expires_at' => time() + 3600]]],
         '/me?' => [200, ['id' => '5550001', 'name' => 'Sari Dewi', 'email' => 'sari@contoh.id']]];
$jawab = $fbOk;
$h = facebook_periksa_token($pdo, 'EAAtoken123');
periksa('B1 token Facebook sah diterima', $h['ok'] && $h['profil']['fbid'] === '5550001' && $h['profil']['email'] === 'sari@contoh.id');
$jawab = ['debug_token' => [200, ['data' => ['is_valid' => true, 'app_id' => '999', 'user_id' => '5550001']]]] + $fbOk;
periksa('B2 token dari app Facebook lain ditolak', !facebook_periksa_token($pdo, 'EAAtoken123')['ok']);
$jawab = ['debug_token' => [200, ['data' => ['is_valid' => false, 'app_id' => '111222333']]]] + $fbOk;
periksa('B3 token tidak sah ditolak', !facebook_periksa_token($pdo, 'EAAtoken123')['ok']);
$jawab = ['debug_token' => $fbOk['debug_token'], '/me?' => [200, ['id' => '5550001', 'name' => 'Tanpa Email']]];
$h = facebook_periksa_token($pdo, 'EAAtoken123');
periksa('B4 akun Facebook tanpa email ditolak dengan pesan jelas', !$h['ok'] && str_contains((string) $h['error'], 'email'));
$jawab = ['debug_token' => $fbOk['debug_token'], '/me?' => [200, ['id' => '7770000', 'email' => 'x@contoh.id']]];
periksa('B5 user id di /me beda dengan debug_token ditolak', !facebook_periksa_token($pdo, 'EAAtoken123')['ok']);
periksa('B6 token berisi karakter aneh ditolak', !facebook_periksa_token($pdo, "EAA'; DROP")['ok']);
$pdo->exec("UPDATE app_settings SET setting_value = '0' WHERE setting_key = 'facebook_aktif'");
$jawab = $fbOk;
/* app_setting menyimpan cache statis; uji sakelar lewat fungsi murni. */
periksa('B7 facebook_periksa_profil: angka id saja', !facebook_periksa_profil(['id' => 'abc', 'email' => 'a@b.id'], '')['ok']);

// ═════════ C. Pencocokan akun Facebook ═════════
$pdo->exec("INSERT INTO customers (id, name, email, phone, password_hash, is_verified) VALUES (10, 'Lama', 'lama@contoh.id', '6281', 'hash-lama', 0)");
$pdo->exec("INSERT INTO customers (id, name, email, phone, password_hash, tamu) VALUES (11, 'Tamu', 'tamu@contoh.id', '', 'x', 1)");
$pdo->exec("INSERT INTO customers (id, name, email, phone, password_hash, facebook_id) VALUES (12, 'Lain', 'lain@contoh.id', '6282', 'x', '9999')");
$pdo->exec("INSERT INTO talents (id, name, email, password_hash, is_approved) VALUES (5, 'Talent', 'talent@contoh.id', 'x', 1)");

$h = facebook_cocokkan_akun($pdo, ['fbid' => '100', 'email' => 'lama@contoh.id', 'nama' => 'Lama FB']);
$b = $pdo->query('SELECT * FROM customers WHERE id = 10')->fetch();
periksa('C1 email lama disambung, sandi lama tidak diubah', $h['ok'] && $h['customer_id'] === 10 && $h['cara'] === 'disambung' && $b['facebook_id'] === '100' && $b['password_hash'] === 'hash-lama' && (int) $b['is_verified'] === 1);
$h = facebook_cocokkan_akun($pdo, ['fbid' => '100', 'email' => 'ganti@contoh.id', 'nama' => 'X']);
periksa('C2 kunjungan berikutnya dikenali dari facebook_id', $h['ok'] && $h['customer_id'] === 10 && $h['cara'] === 'tersambung' && !$h['perlu_hp']);
$h = facebook_cocokkan_akun($pdo, ['fbid' => '101', 'email' => 'tamu@contoh.id', 'nama' => 'Tamu Naik']);
$b = $pdo->query('SELECT * FROM customers WHERE id = 11')->fetch();
periksa('C3 baris tamu dinaikkan, perlu nomor WA', $h['ok'] && $h['cara'] === 'tamu_naik' && (int) $b['tamu'] === 0 && $h['perlu_hp']);
$h = facebook_cocokkan_akun($pdo, ['fbid' => '102', 'email' => 'lain@contoh.id', 'nama' => 'Penyusup']);
periksa('C4 email yang sudah tersambung ke Facebook LAIN ditolak', !$h['ok'] && $pdo->query('SELECT facebook_id FROM customers WHERE id = 12')->fetchColumn() === '9999');
$h = facebook_cocokkan_akun($pdo, ['fbid' => '103', 'email' => 'talent@contoh.id', 'nama' => 'T']);
periksa('C5 email talent saja: tidak dibuatkan customer', $h['ok'] && $h['customer_id'] === null && $h['talent_id'] === 5 && (int) $pdo->query("SELECT COUNT(*) FROM customers WHERE email = 'talent@contoh.id'")->fetchColumn() === 0);
$h = aman_cocok($pdo);
function aman_cocok(PDO $pdo): array
{
    try {
        return facebook_cocokkan_akun($pdo, ['fbid' => '104', 'email' => 'baru@contoh.id', 'nama' => 'Baru']);
    } catch (Throwable $e) {
        return ['ok' => false, 'error' => $e->getMessage(), 'baru' => false, 'perlu_hp' => false, 'customer_id' => null];
    }
}
periksa('C6 akun baru dibuat terverifikasi, tanpa nomor, perlu WA', $h['ok'] && $h['baru'] && $h['perlu_hp'] && (int) $pdo->query("SELECT is_verified FROM customers WHERE email = 'baru@contoh.id'")->fetchColumn() === 1, (string) ($h['error'] ?? ''));

// ═════════ D. Persetujuan akun baru ═════════
periksa('D1 email baru = akan membuat akun (butuh setuju)', sosial_akan_buat_baru($pdo, 'facebook_id', '200', 'orangbaru@contoh.id'));
periksa('D2 email customer yang ada = tidak membuat akun', !sosial_akan_buat_baru($pdo, 'google_sub', '201', 'lama@contoh.id'));
periksa('D3 facebook_id yang ada = tidak membuat akun walau email beda', !sosial_akan_buat_baru($pdo, 'facebook_id', '100', 'apa@contoh.id'));
periksa('D4 email talent = tidak membuat akun customer', !sosial_akan_buat_baru($pdo, 'google_sub', '202', 'talent@contoh.id'));
periksa('D5 kolom selain google_sub/facebook_id tidak dipakai di SQL', sosial_akan_buat_baru($pdo, 'email; DROP TABLE customers', '1', 'lama@contoh.id'));

// ═════════ E. Versi ═════════
periksa('E1 versi minimal dari pengaturan dipakai kalau lebih tinggi dari kode', apl_versi_minimal($pdo, '1.0.0') === '2.5.0');
periksa('E2 pengaturan tidak bisa menurunkan batas dari kode', apl_versi_minimal($pdo, '2.6.0') === '2.6.0');
periksa('E3 versi terbaru terbaca', apl_versi_terbaru($pdo) === '2.8.0');
periksa('E4 versi Play selalu ke Play Store', str_starts_with(apl_link_unduh($pdo, true), 'https://play.google.com/store/apps/details?id=com.temanceritaa.app'));
periksa('E5 versi APK ke link unduh pengaturan', apl_link_unduh($pdo, false) === 'https://temanceritaa.com/unduh');
periksa('E6 bentuk versi diperiksa', apl_versi_valid('2.8.0') && !apl_versi_valid('2.8') && !apl_versi_valid('2.8.0; x'));

// ═════════ F. Galat aplikasi ═════════
$baru1 = apl_galat_simpan($pdo, 'Null check operator used on a null value (order 1234)', "#0 _Beranda.build (package:x/main.dart:55)\n#1 foo", '2.8.0', 'android 14', 'customer', 3);
$baru2 = apl_galat_simpan($pdo, 'Null check operator used on a null value (order 9876)', "#0 _Beranda.build (package:x/main.dart:55)\n#1 foo", '2.8.0', 'android 13');
$baris = $pdo->query('SELECT * FROM galat_aplikasi')->fetchAll();
periksa('F1 galat yang sama (beda angka) digabung jadi satu baris dengan penghitung', $baru1 && !$baru2 && count($baris) === 1 && (int) $baris[0]['jumlah'] === 2);
apl_galat_simpan($pdo, 'Gagal kirim ke budi@gmail.com nomor 081234567890 token ' . str_repeat('x', 50), '', '2.8.0', 'android');
$p = (string) $pdo->query("SELECT pesan FROM galat_aplikasi WHERE pesan LIKE 'Gagal kirim%'")->fetchColumn();
periksa('F2 email, nomor HP, dan token dibuang dari pesan galat', !str_contains($p, 'budi@') && !str_contains($p, '081234') && str_contains($p, '[email]') && str_contains($p, '[hp]') && str_contains($p, '[token]'), $p);
periksa('F3 pesan kosong tidak disimpan', !apl_galat_simpan($pdo, '   ', '', '2.8.0', ''));
$pdo->exec("UPDATE galat_aplikasi SET selesai = 1");
apl_galat_simpan($pdo, 'Null check operator used on a null value (order 5)', "#0 _Beranda.build (package:x/main.dart:55)\n#1 foo", '2.8.0', 'android');
periksa('F4 galat yang sudah ditandai selesai terbuka lagi kalau muncul lagi', (int) $pdo->query("SELECT selesai FROM galat_aplikasi WHERE pesan LIKE 'Null check%'")->fetchColumn() === 0);

// ═════════ G. Sumber ═════════
$idx = $sumber('api/index.php');
$auth = $sumber('api/rute-auth.php');
periksa('G1 rute auth/sosial dan aplikasi/galat terdaftar', str_contains($idx, "\$b === 'sosial'") && str_contains($idx, "\$b === 'galat'"));
periksa('G2 info mengirim versi, link unduh, dan sakelar login sosial', str_contains($idx, "'app_terbaru'") && str_contains($idx, "'link_unduh'") && str_contains($idx, "'google_client'") && str_contains($idx, "'facebook'"));
periksa('G3 akun sosial baru ditolak tanpa setuju', str_contains($auth, "sosial_akan_buat_baru(") && str_contains($auth, "api_galat('perlu_setuju'"));
periksa('G4 daftar email dari aplikasi 2.8.0+ wajib setuju', str_contains($auth, "version_compare(\$versi, '2.8.0', '>=')"));
periksa('G5 login sosial tidak pernah membuat akun talent', !preg_match('/INSERT INTO talents/i', $auth . $sumber('includes/masuk-sosial.php')));
periksa('G6 pesanan dari aplikasi ditahan tanpa nomor WA', str_contains($sumber('api/rute-customer.php'), "api_galat('perlu_hp'"));
$reg = $sumber('register-customer.php');
periksa('G7 daftar web: centang wajib dan akun tidak dibuat kalau ada galat', str_contains($reg, 'name="setuju"') && str_contains($reg, "empty(\$_POST['setuju'])") && str_contains($reg, '$result = empty($errors)'));
periksa('G8 halaman S&K ada dan ditautkan dari footer', str_contains($sumber('syarat-ketentuan.php'), 'Syarat &amp; Ketentuan TemanCerita') && str_contains($sumber('includes/footer.php'), 'syarat-ketentuan.php'));
periksa('G9 kebijakan privasi menyebut Facebook dan laporan galat', str_contains($sumber('kebijakan-privasi.php'), 'masuk dengan Facebook') && str_contains($sumber('kebijakan-privasi.php'), 'laporan galat'));
periksa('G10 pengaturan Facebook pemilik saja dan secret tidak ditampilkan', str_contains($sumber('admin/pengaturan-facebook.php'), 'require_admin_pemilik();') && str_contains($sumber('admin/pengaturan-facebook.php'), 'name="facebook_app_secret" value=""'));
periksa('G11 halaman galat aplikasi pemilik saja', str_contains($sumber('admin/galat-aplikasi.php'), 'require_admin_pemilik();'));
$man = (string) @file_get_contents(dirname($akar) . '/aplikasi/android/app/src/main/AndroidManifest.xml');
periksa('G12 manifest membuang READ_PHONE_STATE, berbagi layar, dan AD_ID', str_contains($man, 'READ_PHONE_STATE" tools:node="remove"') && str_contains($man, 'FOREGROUND_SERVICE_MEDIA_PROJECTION" tools:node="remove"') && str_contains($man, 'AD_ID" tools:node="remove"') && str_contains($man, 'LocalScreenSharingService" tools:node="remove"'));
periksa('G13 Facebook SDK tidak mencatat event otomatis', str_contains($man, 'AutoLogAppEventsEnabled" android:value="false"') && str_contains($man, 'AdvertiserIDCollectionEnabled" android:value="false"'));

$apl = $sumber('api/rute-aplikasi.php');
periksa('G14 versi Play: isi saldo & QRIS ditolak di 5 endpoint', substr_count($apl, "apl_tolak_bayar_play();") === 5 && str_contains($sumber('includes/toko.php'), 'function api_play_tanpa_bayar'));
periksa('G15 versi Play: pesan penolakan tanpa tautan', !preg_match('/tidak tersedia di versi aplikasi ini[^\']*(http|temanceritaa\.com|website)/i', $apl));

echo "Lulus: $lulus\n";
if ($gagal) {
    echo "GAGAL (" . count($gagal) . "):\n  - " . implode("\n  - ", $gagal) . "\n";
    exit(1);
}
echo "Semua lulus.\n";
