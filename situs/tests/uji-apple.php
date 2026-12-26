<?php
/**
 * uji-apple.php (27 Des 2026): versi App Store.
 * Masuk dengan Apple, pembelian saldo StoreKit, refund, penyaring layanan,
 * notifikasi iPhone. SQLite di memori, sertifikat dan kunci buatan sendiri.
 * Jalankan: php tests/uji-apple.php   (butuh perintah openssl)
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
error_reporting(E_ALL);
$lulus = 0; $gagal = 0;
function cek(string $nama, bool $benar, string $info = ''): void
{
    global $lulus, $gagal;
    if ($benar) { $lulus++; echo "  ok    $nama\n"; } else { $gagal++; echo "  GAGAL $nama $info\n"; }
}
foreach (['APP_URL' => 'https://temanceritaa.com', 'APP_NAME' => 'TemanCerita', 'DAFTAR_PEPPER' => 'uji', 'DAFTAR_JEDA_BULAN' => 6,
    'ORDER_WHATSAPP' => '62800', 'CS_WHATSAPP' => '62800', 'EMAIL_PUBLIK' => 'uji@contoh.id'] as $k => $v) { define($k, $v); }
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$akar = dirname(__DIR__);
require_once $akar . '/includes/toko.php';
require_once $akar . '/includes/functions.php';
require_once $akar . '/includes/mailer.php';
require_once $akar . '/includes/push.php';
require_once $akar . '/includes/apple.php';
if (!function_exists('daftar_boleh')) { require_once $akar . '/includes/pendaftaran.php'; }

$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$pdo->exec("CREATE TABLE customers (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, email TEXT UNIQUE, email_norm TEXT, phone TEXT DEFAULT '', password_hash TEXT,
    is_verified INTEGER DEFAULT 0, tamu INTEGER DEFAULT 0, apple_sub TEXT UNIQUE, apple_terhubung TEXT, created_at TEXT DEFAULT CURRENT_TIMESTAMP);
  CREATE TABLE talents (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, email TEXT, email_norm TEXT, phone TEXT DEFAULT '', created_at TEXT DEFAULT CURRENT_TIMESTAMP);
  CREATE TABLE orders (id INTEGER PRIMARY KEY, customer_id INTEGER, status TEXT, total_price INTEGER);
  CREATE TABLE app_settings (setting_key TEXT PRIMARY KEY, setting_value TEXT);");
/* app_setting() membaca semua pengaturan sekali per proses, jadi keadaan
   bawaan (tanpa pengaturan) diperiksa di proses terpisah. */
if (($argv[1] ?? '') === 'bawaan') {
    echo (int) apple_masuk_aktif($pdo), (int) apple_beli_aktif($pdo), (int) apple_akun_uji($pdo, 'lama@contoh.id');
    exit;
}
cek('semua fitur Apple mati bawaan', shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' bawaan') === '000');
$pdo->exec("INSERT INTO app_settings (setting_key, setting_value) VALUES ('apple_masuk_aktif', '1'), ('apple_beli_aktif', '1'), ('apple_akun_uji', 'demo@contoh.id, tamu@contoh.id')");

/* ── Masuk dengan Apple ── */
$b = static fn (string $t): string => rtrim(strtr(base64_encode($t), '+/', '-_'), '=');
$rsa = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
$d = openssl_pkey_get_details($rsa)['rsa'];
$GLOBALS['google_http_pengganti'] = static fn () => ['status' => 200, 'error' => '', 'body' => json_encode(['keys' => [['kty' => 'RSA', 'kid' => 'K1', 'n' => $b($d['n']), 'e' => $b($d['e'])]]])];
$nonce = 'nonce-acak-untuk-uji-1234';
$jwt = static function (array $ubah = [], array $kepala = []) use ($b, $rsa, $nonce): string {
    $isi = $ubah + ['iss' => 'https://appleid.apple.com', 'aud' => APPLE_BUNDLE, 'exp' => time() + 600, 'sub' => '001234.abcdef.0001', 'email' => 'baru@contoh.id', 'email_verified' => 'true', 'nonce' => hash('sha256', $nonce)];
    $t = $b(json_encode($kepala + ['alg' => 'RS256', 'kid' => 'K1'])) . '.' . $b(json_encode($isi));
    openssl_sign($t, $s, $rsa, OPENSSL_ALGO_SHA256);
    return $t . '.' . $b($s);
};
$r = apple_periksa_id_token($pdo, $jwt(), $nonce, 'Rina  Uji');
cek('token sah diterima', $r['ok'] && $r['profil']['nama'] === 'Rina Uji', json_encode($r));
cek('audiens lain ditolak', !apple_periksa_id_token($pdo, $jwt(['aud' => 'com.orang.lain']), $nonce)['ok']);
cek('penerbit lain ditolak', !apple_periksa_id_token($pdo, $jwt(['iss' => 'https://palsu.id']), $nonce)['ok']);
cek('kedaluwarsa ditolak', !apple_periksa_id_token($pdo, $jwt(['exp' => time() - 5]), $nonce)['ok']);
cek('nonce lain ditolak', !apple_periksa_id_token($pdo, $jwt(), 'nonce-yang-berbeda-9999')['ok']);
cek('alg none ditolak', !apple_periksa_id_token($pdo, $jwt([], ['alg' => 'none']), $nonce)['ok']);
$x = $jwt(); $p = explode('.', $x); $p[1] = $b(json_encode(['email' => 'admin@contoh.id'] + json_decode(apple_b64($p[1]), true)));
cek('isi yang diubah ditolak', !apple_periksa_id_token($pdo, implode('.', $p), $nonce)['ok']);
cek('email belum terverifikasi ditolak', !apple_periksa_id_token($pdo, $jwt(['email_verified' => 'false']), $nonce)['ok']);
$rl = apple_periksa_id_token($pdo, $jwt(['email' => 'x7k2@privaterelay.appleid.com']), $nonce);
cek('email tersembunyi Apple diterima, nama tidak acak', $rl['ok'] && $rl['profil']['nama'] === 'Teman Cerita');

$pdo->exec("INSERT INTO customers (id, name, email, phone) VALUES (1, 'Lama', 'lama@contoh.id', '0812'); INSERT INTO customers (id, name, email, tamu) VALUES (2, 'Tamu', 'tamu@contoh.id', 1); INSERT INTO talents (name, email) VALUES ('T', 'talent@contoh.id')");
$h = apple_cocokkan_akun($pdo, ['sub' => 'sub-lama-1', 'email' => 'lama@contoh.id', 'nama' => 'Lama']);
cek('email yang sama disambung', $h['ok'] && $h['customer_id'] === 1 && $h['cara'] === 'disambung');
$h = apple_cocokkan_akun($pdo, ['sub' => 'sub-lama-1', 'email' => 'ganti@contoh.id', 'nama' => 'Lama']);
cek('berikutnya lewat ID Apple', $h['customer_id'] === 1 && $h['cara'] === 'tersambung');
cek('ID Apple lain untuk email sama ditolak', !apple_cocokkan_akun($pdo, ['sub' => 'sub-lain-9', 'email' => 'lama@contoh.id', 'nama' => 'X'])['ok']);
cek('tamu dinaikkan', apple_cocokkan_akun($pdo, ['sub' => 'sub-tamu-1', 'email' => 'tamu@contoh.id', 'nama' => 'Tamu'])['cara'] === 'tamu_naik');
cek('email talent tidak dibuatkan akun customer', apple_cocokkan_akun($pdo, ['sub' => 'sub-tal-1', 'email' => 'talent@contoh.id', 'nama' => 'T'])['cara'] === 'talent_saja');

/* ── Pembelian: rantai sertifikat buatan ── */
$dir = sys_get_temp_dir() . '/tc-uji-apple-' . getmypid(); mkdir($dir);
file_put_contents("$dir/c.cnf", "[req]\ndistinguished_name=dn\n[dn]\n[ca]\nbasicConstraints=critical,CA:TRUE\n[per]\nbasicConstraints=critical,CA:TRUE\n" . APPLE_OID_PERANTARA . "=DER:0500\n[daun]\nbasicConstraints=CA:FALSE\n" . APPLE_OID_DAUN . "=DER:0500\n[polos]\nbasicConstraints=CA:FALSE\n");
$jalan = static function (string $c) use ($dir): void { exec("cd $dir && $c 2>&1", $o, $k); if ($k) { echo implode("\n", $o); exit(1); } };
$buat = static function (string $n, string $induk, string $bagian, string $kurva = 'prime256v1') use ($jalan): void {
    $jalan("openssl ecparam -name $kurva -genkey -noout -out $n.key && openssl req -new -key $n.key -subj /CN=$n -config c.cnf -out $n.csr");
    $jalan($induk === '' ? "openssl x509 -req -in $n.csr -signkey $n.key -days 30 -extfile c.cnf -extensions $bagian -out $n.pem"
        : "openssl x509 -req -in $n.csr -CA $induk.pem -CAkey $induk.key -CAcreateserial -days 30 -extfile c.cnf -extensions $bagian -out $n.pem");
};
$buat('akar', '', 'ca', 'secp384r1'); $buat('per', 'akar', 'per', 'secp384r1'); $buat('daun', 'per', 'daun'); $buat('polos', 'per', 'polos');
$sidik = openssl_x509_fingerprint(file_get_contents("$dir/akar.pem"), 'sha256');
$ttd = static function (array $isi, string $daun = 'daun') use ($b, $dir): string {
    $x5c = array_map(static fn ($n) => preg_replace('/-----[^-]+-----|\s/', '', file_get_contents("$dir/$n.pem")), [$daun, 'per', 'akar']);
    $t = $b(json_encode(['alg' => 'ES256', 'x5c' => $x5c])) . '.' . $b(json_encode($isi));
    openssl_sign($t, $der, file_get_contents("$dir/$daun.key"), OPENSSL_ALGO_SHA256);
    $o = 4; $lr = ord($der[3]); $r = substr($der, $o, $lr); $ls = ord($der[$o + $lr + 1]); $s = substr($der, $o + $lr + 2, $ls);
    return $t . '.' . $b(str_pad(ltrim($r, "\0"), 32, "\0", STR_PAD_LEFT) . str_pad(ltrim($s, "\0"), 32, "\0", STR_PAD_LEFT));
};
$akun = ['id' => 1, 'email' => 'lama@contoh.id', 'tamu' => 0];
$trx = static fn (array $u = []): array => $u + ['bundleId' => APPLE_BUNDLE, 'productId' => 'saldo_50rb', 'transactionId' => '2000000000000001', 'type' => 'Consumable', 'quantity' => 1,
    'environment' => 'Production', 'appAccountToken' => apple_uuid_akun(1), 'signedDate' => (time() + 5) * 1000];
$saldo = static fn (int $c = 1): int => dompet_ringkas($pdo, $c)['saldo'];
$beli = static fn (array $u = [], ?array $a = null, string $daun = 'daun') => apple_terima_pembelian($pdo, $a ?? $akun, $ttd($trx($u), $daun), $sidik);

cek('UUID akun sah', preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', apple_uuid_akun(1)) === 1 && apple_uuid_akun(1) !== apple_uuid_akun(2));
$h = $beli();
cek('pembelian sah menambah saldo', $h['ok'] && $h['baru'] && $saldo() === 50000, json_encode($h));
$h = $beli();
cek('transaksi sama tidak dihitung dua kali', $h['ok'] && !$h['baru'] && $saldo() === 50000);
cek('akar sertifikat asing ditolak', !apple_terima_pembelian($pdo, $akun, $ttd($trx(['transactionId' => '3'])))['ok']);
cek('sertifikat tanpa penanda App Store ditolak', !$beli(['transactionId' => '4'], null, 'polos')['ok']);
cek('aplikasi lain ditolak', !$beli(['transactionId' => '5', 'bundleId' => 'com.lain'])['ok']);
cek('produk tak dikenal ditolak', !$beli(['transactionId' => '6', 'productId' => 'saldo_999jt'])['ok']);
cek('Sandbox ditolak untuk akun biasa', !$beli(['transactionId' => '7', 'environment' => 'Sandbox'])['ok']);
cek('lingkungan Xcode ditolak', !$beli(['transactionId' => '8', 'environment' => 'Xcode'])['ok']);
cek('transaksi akun lain ditolak', !$beli(['transactionId' => '9', 'appAccountToken' => apple_uuid_akun(2)])['ok']);
cek('tanpa penanda akun ditolak', !$beli(['transactionId' => '10', 'appAccountToken' => null])['ok']);
cek('yang sudah dikembalikan ditolak', !$beli(['transactionId' => '11', 'revocationDate' => 1])['ok']);
$j = explode('.', $ttd($trx(['transactionId' => '12']))); $j[1] = $b(json_encode($trx(['transactionId' => '12', 'productId' => 'saldo_500rb'])));
cek('nominal yang diubah ditolak', !apple_terima_pembelian($pdo, $akun, implode('.', $j), $sidik)['ok']);
cek('teks sembarangan tidak merusak', !apple_terima_pembelian($pdo, $akun, 'a.b.c', $sidik)['ok'] && !apple_terima_pembelian($pdo, $akun, '', $sidik)['ok']);
cek('saldo tetap setelah semua penolakan', $saldo() === 50000, (string) $saldo());
$h = $beli(['transactionId' => '12', 'environment' => 'Sandbox', 'productId' => 'saldo_25rb', 'appAccountToken' => apple_uuid_akun(2)], ['id' => 2, 'email' => 'tamu@contoh.id', 'tamu' => 0]);
cek('Sandbox boleh untuk akun demo Apple', $h['ok'] && $saldo(2) === 25000 && $saldo() === 50000);
cek('produk kedua menambah saldo', $beli(['transactionId' => '13', 'productId' => 'saldo_25rb'])['ok'] && $saldo() === 75000);

$notif = static fn (string $jenis, string $id): string => $ttd(['notificationType' => $jenis, 'signedDate' => (time() + 5) * 1000, 'data' => ['signedTransactionInfo' => $ttd($trx(['transactionId' => $id]))]]);
cek('refund menarik saldo', apple_terima_notifikasi($pdo, $notif('REFUND', '2000000000000001'), $sidik)['tindakan'] === 'ditarik' && $saldo() === 25000);
apple_terima_notifikasi($pdo, $notif('REFUND', '2000000000000001'), $sidik);
cek('refund berulang tidak menarik dua kali', $saldo() === 25000);
apple_terima_notifikasi($pdo, $notif('REFUND_REVERSED', '2000000000000001'), $sidik);
apple_terima_notifikasi($pdo, $notif('REFUND_REVERSED', '2000000000000001'), $sidik);
cek('refund dibatalkan mengembalikan saldo sekali', $saldo() === 75000);
cek('refund transaksi tak dikenal diabaikan', apple_terima_notifikasi($pdo, $notif('REFUND', '77'), $sidik)['tindakan'] === 'tidak_dikenal');
cek('notifikasi palsu ditolak', !apple_terima_notifikasi($pdo, $notif('REFUND', '13'))['ok'] && $saldo() === 75000);

/* ── Penyaring toko dan notifikasi iPhone ── */
$_SERVER['HTTP_X_TC_TOKO'] = 'appstore';
cek('App Store: hanya layanan suara', api_saring_layanan(['chat', 'sleep_call', 'pacar_virtual', 'voice_call', 'video_call', 'layanan_baru']) === ['sleep_call', 'voice_call']);
cek('App Store: QRIS tertutup', api_play_tanpa_bayar());
$g = api_gabung_layanan_tersembunyi(['voice_call'], ['chat', 'voice_call', 'sleep_call', 'pacar_virtual']); sort($g);
cek('App Store: layanan lain talent tidak terhapus', $g === ['chat', 'pacar_virtual', 'voice_call'], json_encode($g));
$_SERVER['HTTP_X_TC_TOKO'] = 'play';
cek('versi Play tidak berubah', api_saring_layanan(['chat', 'pacar_virtual', 'video_call']) === ['chat', 'video_call'] && api_play_tanpa_bayar());
unset($_SERVER['HTTP_X_TC_TOKO']);
cek('APK dan website tidak berubah', api_saring_layanan(['chat', 'pacar_virtual']) === ['chat', 'pacar_virtual'] && !api_play_tanpa_bayar());

$pt = push_fcm_token('ios:' . str_repeat('a', 30));
$m = push_fcm_pesan($pt[0], 'Rani', 'Telepon masuk', ['jenis' => 'panggilan', 'order_id' => 5], $pt[1], $pt[2])['message'];
cek('iPhone: panggilan berupa notifikasi bersuara', isset($m['notification']) && $m['apns']['payload']['aps']['sound'] === 'dering.caf' && !isset($m['android']) && $m['data']['order_id'] === '5');
cek('Android: panggilan tetap pesan data', !isset(push_fcm_pesan('t', 'a', 'b', ['jenis' => 'panggilan'], true)['message']['notification']));

exec('rm -rf ' . escapeshellarg($dir));
echo "\n$lulus lulus, $gagal gagal\n";
exit($gagal ? 1 : 0);
