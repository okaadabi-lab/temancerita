<?php
/**
 * App Store / iPhone (27 Des 2026).
 *
 * 1. Masuk dengan Apple. Aplikasi mengirim identity token (JWT RS256). Tanda
 *    tangannya diperiksa dengan kunci publik Apple, lalu penerbit, audiens
 *    (Bundle ID kita), masa berlaku, dan nonce.
 *
 * 2. Isi saldo lewat In-App Purchase. Aplikasi mengirim transaksi StoreKit 2
 *    berbentuk JWS (ES256) yang ditandatangani Apple. Rantai sertifikatnya
 *    diperiksa sampai Apple Root CA G3, jadi angka dari aplikasi tidak pernah
 *    dipercaya. Nominal saldo diambil dari daftar produk di berkas ini.
 *
 * 3. App Store Server Notifications V2: kalau Apple mengembalikan uang
 *    pembeli, saldonya ditarik lagi.
 *
 * Pengaturan (app_settings), semuanya mati sampai diisi:
 *   apple_masuk_aktif  1 = tombol Masuk dengan Apple menyala
 *   apple_beli_aktif   1 = pembelian saldo menyala
 *   apple_akun_uji     email akun yang boleh memakai pembelian Sandbox.
 *                      Pemeriksa Apple membeli di Sandbox pada aplikasi asli,
 *                      jadi akun demo untuk Apple harus ada di sini. Akun lain
 *                      ditolak, supaya pembelian gratis Sandbox tidak menjadi
 *                      saldo sungguhan.
 *   apple_id_aplikasi  angka ID di App Store, untuk tautan update
 */

require_once __DIR__ . '/google.php';
require_once __DIR__ . '/dompet.php';

const APPLE_BUNDLE = 'com.temanceritaa.app';
const APPLE_KUNCI_URL = 'https://appleid.apple.com/auth/keys';

/** SHA-256 sertifikat Apple Root CA - G3 (https://www.apple.com/certificateauthority/). */
const APPLE_AKAR_G3 = '63343abfb89a6a03ebb57e9b3f5fa7be7c4f5c756f3017b3a8c488c3653e9179';

/** Penanda di sertifikat penanda tangan App Store dan sertifikat perantaranya. */
const APPLE_OID_DAUN = '1.2.840.113635.100.6.11.1';
const APPLE_OID_PERANTARA = '1.2.840.113635.100.6.2.1';

/** ID produk di App Store Connect => saldo yang masuk (rupiah). Harga jual diatur di App Store Connect. */
const APPLE_PRODUK = [
    'saldo_25rb'  => 25000,
    'saldo_50rb'  => 50000,
    'saldo_100rb' => 100000,
    'saldo_250rb' => 250000,
    'saldo_500rb' => 500000,
];

function apple_masuk_aktif(PDO $pdo): bool
{
    return (string) app_setting($pdo, 'apple_masuk_aktif', '0') === '1';
}

function apple_beli_aktif(PDO $pdo): bool
{
    return (string) app_setting($pdo, 'apple_beli_aktif', '0') === '1';
}

function apple_akun_uji(PDO $pdo, string $email): bool
{
    $daftar = preg_split('/[\s,;]+/', strtolower((string) app_setting($pdo, 'apple_akun_uji', ''))) ?: [];
    return $email !== '' && in_array(strtolower(trim($email)), $daftar, true);
}

function apple_link_toko(PDO $pdo): string
{
    $id = trim((string) app_setting($pdo, 'apple_id_aplikasi', ''));
    return preg_match('/^[0-9]{6,15}$/', $id) === 1 ? 'https://apps.apple.com/id/app/id' . $id : rtrim(APP_URL, '/') . '/';
}

/* ── Alat bersama ──────────────────────────────────────────────────── */

function apple_b64(string $t): string
{
    $h = base64_decode(strtr($t, '-_', '+/') . str_repeat('=', (4 - strlen($t) % 4) % 4), true);
    return $h === false ? '' : $h;
}

/** @return array{0:array,1:array,2:string,3:string}|null kepala, isi, tanda tangan, teks yang ditandatangani */
function apple_pecah(string $jws, int $maks): ?array
{
    if ($jws === '' || strlen($jws) > $maks) { return null; }
    $b = explode('.', $jws);
    if (count($b) !== 3) { return null; }
    $kepala = json_decode(apple_b64($b[0]), true);
    $isi = json_decode(apple_b64($b[1]), true);
    $ttd = apple_b64($b[2]);
    if (!is_array($kepala) || !is_array($isi) || $ttd === '') { return null; }
    return [$kepala, $isi, $ttd, $b[0] . '.' . $b[1]];
}

function apple_der_panjang(int $n): string
{
    if ($n < 128) { return chr($n); }
    $b = ltrim(pack('N', $n), "\0");
    return chr(0x80 | strlen($b)) . $b;
}

function apple_der(int $jenis, string $isi): string
{
    return chr($jenis) . apple_der_panjang(strlen($isi)) . $isi;
}

function apple_der_angka(string $b): string
{
    $b = ltrim($b, "\0");
    if ($b === '' || ord($b[0]) > 127) { $b = "\0" . $b; }
    return apple_der(0x02, $b);
}

/** Kunci RSA dari JWKS (n, e) menjadi PEM. */
function apple_rsa_pem(string $n, string $e): string
{
    $kunci = apple_der(0x30, apple_der_angka($n) . apple_der_angka($e));
    $algo = apple_der(0x30, hex2bin('06092a864886f70d010101') . hex2bin('0500'));
    return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode(apple_der(0x30, $algo . apple_der(0x03, "\0" . $kunci))), 64, "\n") . "-----END PUBLIC KEY-----\n";
}

/* ── Masuk dengan Apple ────────────────────────────────────────────── */

/** Kolom apple_sub di customers, dibuat saat pertama dipakai. */
function apple_siap(PDO $pdo): void
{
    static $sudah = [];
    $k = spl_object_id($pdo);
    if (isset($sudah[$k])) { return; }
    try {
        $pdo->query('SELECT apple_sub, apple_terhubung FROM customers LIMIT 0');
        $sudah[$k] = true;
        return;
    } catch (Throwable $e) {
    }
    $ada = [];
    foreach ($pdo->query('SHOW COLUMNS FROM customers') as $b) { $ada[(string) $b['Field']] = true; }
    if (!isset($ada['apple_sub'])) {
        $pdo->exec('ALTER TABLE customers ADD COLUMN apple_sub VARCHAR(64) NULL DEFAULT NULL, ADD UNIQUE INDEX uq_customers_apple_sub (apple_sub)');
    }
    if (!isset($ada['apple_terhubung'])) {
        $pdo->exec('ALTER TABLE customers ADD COLUMN apple_terhubung DATETIME NULL DEFAULT NULL');
    }
    $sudah[$k] = true;
}

/** Kunci publik Apple, disimpan sementara satu jam. $segar memaksa mengambil ulang. */
function apple_kunci_publik(bool $segar = false): array
{
    $berkas = sys_get_temp_dir() . '/tc-apple-jwks-' . substr(sha1(__DIR__), 0, 12) . '.json';
    $palsu = isset($GLOBALS['google_http_pengganti']);
    if (!$segar && !$palsu && is_file($berkas) && filemtime($berkas) > time() - 3600) {
        $j = json_decode((string) file_get_contents($berkas), true);
        if (is_array($j) && !empty($j['keys'])) { return $j['keys']; }
    }
    $r = google_http('GET', APPLE_KUNCI_URL);
    $j = json_decode($r['body'], true);
    if ($r['status'] !== 200 || !is_array($j) || empty($j['keys'])) {
        error_log('[apple] kunci publik gagal diambil: status ' . $r['status']);
        return [];
    }
    if (!$palsu) { @file_put_contents($berkas, $r['body'], LOCK_EX); }
    return $j['keys'];
}

/**
 * @param string $nonce nilai acak asli dari aplikasi; Apple menerima SHA-256-nya
 * @param string $nama  nama dari Apple, hanya ada saat pertama kali menyetujui
 * @return array{ok:bool, profil:?array{sub:string,email:string,nama:string}, error:?string}
 */
function apple_periksa_id_token(PDO $pdo, string $token, string $nonce, string $nama = ''): array
{
    $gagal = static fn (string $pesan) => ['ok' => false, 'profil' => null, 'error' => $pesan];

    if (!apple_masuk_aktif($pdo)) {
        return $gagal('Masuk dengan Apple belum tersedia. Pakai email dan sandi dulu ya.');
    }
    $j = apple_pecah($token, 4096);
    if ($j === null || strlen($nonce) < 16) {
        return $gagal('Data masuk Apple tidak lengkap. Coba lagi.');
    }
    [$kepala, $isi, $ttd, $teks] = $j;
    if (($kepala['alg'] ?? '') !== 'RS256') {
        return $gagal('Token Apple tidak sah.');
    }
    $kunci = null;
    foreach ([false, true] as $segar) {
        foreach (apple_kunci_publik($segar) as $k) {
            if (is_array($k) && ($k['kid'] ?? null) === ($kepala['kid'] ?? '') && ($k['kty'] ?? '') === 'RSA') { $kunci = $k; break 2; }
        }
    }
    if ($kunci === null) {
        return $gagal('Apple belum bisa dihubungi. Coba lagi sebentar lagi.');
    }
    if (openssl_verify($teks, $ttd, apple_rsa_pem(apple_b64((string) $kunci['n']), apple_b64((string) $kunci['e'])), OPENSSL_ALGO_SHA256) !== 1) {
        return $gagal('Token Apple tidak sah.');
    }
    if (($isi['iss'] ?? '') !== 'https://appleid.apple.com') {
        return $gagal('Token Apple tidak sah.');
    }
    if (($isi['aud'] ?? '') !== APPLE_BUNDLE) {
        return $gagal('Token Apple ini bukan untuk TemanCerita.');
    }
    if ((int) ($isi['exp'] ?? 0) < time()) {
        return $gagal('Waktu masuk Apple sudah habis. Coba lagi.');
    }
    if (!hash_equals(hash('sha256', $nonce), (string) ($isi['nonce'] ?? ''))) {
        return $gagal('Data masuk Apple tidak cocok. Coba lagi.');
    }
    $sub = (string) ($isi['sub'] ?? '');
    $email = strtolower(trim((string) ($isi['email'] ?? '')));
    $terverifikasi = in_array($isi['email_verified'] ?? false, [true, 'true'], true);
    if (preg_match('/^[A-Za-z0-9._\-]{6,64}$/', $sub) !== 1 || !$terverifikasi || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return $gagal('Akun Apple ini tidak bisa dipakai. Masuk pakai email dan sandi ya.');
    }
    $nama = trim(preg_replace('/\s+/u', ' ', strip_tags($nama)) ?? '');
    if (mb_strlen($nama) < 2) {
        /* Alamat relay Apple berupa huruf acak, jangan dijadikan nama. */
        $nama = str_ends_with($email, '@privaterelay.appleid.com') ? 'Teman Cerita' : ucfirst(explode('@', $email)[0]);
    }
    return ['ok' => true, 'profil' => ['sub' => $sub, 'email' => $email, 'nama' => mb_substr($nama, 0, 100)], 'error' => null];
}

/**
 * Sama aturannya dengan facebook_cocokkan_akun(): lewat ID Apple dulu, lalu
 * email yang sudah diverifikasi Apple, tamu dinaikkan, akun baru lewat gerbang.
 *
 * @param array{sub:string,email:string,nama:string} $p
 * @return array{ok:bool, error:?string, customer_id:?int, talent_id:?int, baru:bool, perlu_hp:bool, cara:string}
 */
function apple_cocokkan_akun(PDO $pdo, array $p): array
{
    apple_siap($pdo);
    $hasil = ['ok' => false, 'error' => null, 'customer_id' => null, 'talent_id' => null, 'baru' => false, 'perlu_hp' => false, 'cara' => ''];

    $st = $pdo->prepare('SELECT id FROM talents WHERE email = ? LIMIT 1');
    $st->execute([$p['email']]);
    $talentId = $st->fetchColumn();
    $hasil['talent_id'] = $talentId !== false ? (int) $talentId : null;

    $isi = static function (array $c, string $cara) use (&$hasil): array {
        $hasil['ok'] = true;
        $hasil['customer_id'] = (int) $c['id'];
        $hasil['perlu_hp'] = trim((string) $c['phone']) === '';
        $hasil['cara'] = $cara;
        return $hasil;
    };

    $st = $pdo->prepare('SELECT * FROM customers WHERE apple_sub = ? LIMIT 1');
    $st->execute([$p['sub']]);
    if ($c = $st->fetch(PDO::FETCH_ASSOC)) { return $isi($c, 'tersambung'); }

    $st = $pdo->prepare('SELECT * FROM customers WHERE email = ? LIMIT 1');
    $st->execute([$p['email']]);
    if ($c = $st->fetch(PDO::FETCH_ASSOC)) {
        if (!empty($c['apple_sub'])) {
            $hasil['error'] = 'Email ini sudah tersambung ke akun Apple lain. Masuk pakai email dan sandi, atau hubungi customer service.';
            return $hasil;
        }
        $kini = date('Y-m-d H:i:s');
        if ((int) ($c['tamu'] ?? 0) === 1) {
            $pdo->prepare('UPDATE customers SET name = ?, password_hash = ?, apple_sub = ?, apple_terhubung = ?, is_verified = 1, tamu = 0 WHERE id = ?')
                ->execute([$p['nama'], google_hash_acak(), $p['sub'], $kini, (int) $c['id']]);
            return $isi($c, 'tamu_naik');
        }
        $pdo->prepare('UPDATE customers SET apple_sub = ?, apple_terhubung = ?, is_verified = 1 WHERE id = ?')
            ->execute([$p['sub'], $kini, (int) $c['id']]);
        return $isi($c, 'disambung');
    }

    if ($hasil['talent_id'] !== null) {
        $hasil['ok'] = true;
        $hasil['cara'] = 'talent_saja';
        return $hasil;
    }

    $gerbang = daftar_boleh($pdo, 'customer', $p['email'], '');
    if (!$gerbang['boleh']) {
        $hasil['error'] = (string) $gerbang['pesan'];
        return $hasil;
    }
    $pdo->prepare(
        'INSERT INTO customers (name, email, email_norm, phone, password_hash, is_verified, tamu, apple_sub, apple_terhubung)
         VALUES (?, ?, ?, ?, ?, 1, 0, ?, ?)'
    )->execute([$p['nama'], $p['email'], daftar_norm_email($p['email']), '', google_hash_acak(), $p['sub'], date('Y-m-d H:i:s')]);
    $hasil['baru'] = true;
    return $isi(['id' => $pdo->lastInsertId(), 'phone' => ''], 'baru');
}

/* ── Tanda tangan App Store (JWS ES256 + rantai sertifikat) ────────── */

/** Sertifikat punya ekstensi OID ini? */
function apple_punya_oid(OpenSSLCertificate $s, string $oid): bool
{
    return array_key_exists($oid, (array) ((openssl_x509_parse($s) ?: [])['extensions'] ?? []));
}

/**
 * Periksa JWS dari App Store dan kembalikan isinya, atau null kalau tidak sah.
 *
 * @param string|null $akar sidik SHA-256 sertifikat akar; hanya diganti di tes
 */
function apple_periksa_jws(string $jws, ?string $akar = null): ?array
{
    $j = apple_pecah($jws, 60000);
    if ($j === null) { return null; }
    [$kepala, $isi, $ttd, $teks] = $j;
    $x5c = $kepala['x5c'] ?? null;
    if (($kepala['alg'] ?? '') !== 'ES256' || !is_array($x5c) || count($x5c) !== 3 || strlen($ttd) !== 64) { return null; }

    $sert = [];
    foreach ($x5c as $b) {
        if (!is_string($b)) { return null; }
        $s = @openssl_x509_read("-----BEGIN CERTIFICATE-----\n" . chunk_split($b, 64, "\n") . "-----END CERTIFICATE-----\n");
        if ($s === false) { return null; }
        $sert[] = $s;
    }
    [$daun, $perantara, $induk] = $sert;
    if (!hash_equals($akar ?? APPLE_AKAR_G3, (string) openssl_x509_fingerprint($induk, 'sha256'))) { return null; }
    if (openssl_x509_verify($daun, $perantara) !== 1 || openssl_x509_verify($perantara, $induk) !== 1) { return null; }
    if (!apple_punya_oid($daun, APPLE_OID_DAUN) || !apple_punya_oid($perantara, APPLE_OID_PERANTARA)) { return null; }

    /* Masa berlaku dinilai pada waktu Apple menandatangani, bukan sekarang,
       karena transaksi lama yang baru terkirim tetap sah. */
    $pada = isset($isi['signedDate']) ? intdiv((int) $isi['signedDate'], 1000) : time();
    if ($pada > time() + 300) { return null; }
    foreach ([$daun, $perantara] as $s) {
        $p = openssl_x509_parse($s);
        if ($pada < (int) $p['validFrom_time_t'] || $pada > (int) $p['validTo_time_t']) { return null; }
    }

    $der = apple_der(0x30, apple_der_angka(substr($ttd, 0, 32)) . apple_der_angka(substr($ttd, 32)));
    return openssl_verify($teks, $der, openssl_pkey_get_public($daun), OPENSSL_ALGO_SHA256) === 1 ? $isi : null;
}

/* ── Isi saldo ─────────────────────────────────────────────────────── */

/**
 * UUID tetap untuk satu customer. Dikirim ke Apple saat membeli
 * (appAccountToken) dan dicocokkan lagi waktu transaksinya diterima, supaya
 * transaksi milik satu akun tidak bisa ditukar ke akun lain.
 */
function apple_uuid_akun(int $customerId): string
{
    $rahasia = defined('DAFTAR_PEPPER') ? (string) DAFTAR_PEPPER : APPLE_BUNDLE;
    $h = substr(hash_hmac('sha256', 'apple-akun:' . $customerId, $rahasia), 0, 32);
    $h[12] = '4';
    $h[16] = dechex((hexdec($h[16]) & 0x3) | 0x8);
    return substr($h, 0, 8) . '-' . substr($h, 8, 4) . '-' . substr($h, 12, 4) . '-' . substr($h, 16, 4) . '-' . substr($h, 20);
}

/** Data yang dibutuhkan layar Dompet di iPhone. */
function apple_info_beli(PDO $pdo, array $customer): array
{
    $produk = [];
    foreach (APPLE_PRODUK as $id => $saldo) { $produk[] = ['id' => $id, 'saldo' => $saldo]; }
    return ['aktif' => apple_beli_aktif($pdo), 'akun' => apple_uuid_akun((int) $customer['id']), 'produk' => $produk];
}

/**
 * Terima satu transaksi pembelian saldo.
 *
 * @return array{ok:bool, error?:string, status?:int, baru?:bool, produk?:string, transaksi?:string}
 */
function apple_terima_pembelian(PDO $pdo, array $customer, string $jws, ?string $akar = null): array
{
    $gagal = static fn (string $pesan, int $status = 422) => ['ok' => false, 'error' => $pesan, 'status' => $status];

    if (!apple_beli_aktif($pdo) || !dompet_boleh($customer) || !dompet_siap($pdo)) {
        return $gagal('Isi saldo lewat App Store belum tersedia.', 503);
    }
    $t = apple_periksa_jws($jws, $akar);
    if ($t === null) {
        return $gagal('Pembelian ini tidak bisa dipastikan ke Apple. Coba buka lagi Dompet Saldo.');
    }
    $produk = (string) ($t['productId'] ?? '');
    $id = (string) ($t['transactionId'] ?? '');
    $lingkungan = (string) ($t['environment'] ?? '');
    if (($t['bundleId'] ?? '') !== APPLE_BUNDLE || !isset(APPLE_PRODUK[$produk]) || ($t['type'] ?? '') !== 'Consumable' || preg_match('/^[0-9]{1,24}$/', $id) !== 1) {
        return $gagal('Pembelian ini bukan isi saldo TemanCerita.');
    }
    if ($lingkungan !== 'Production' && !($lingkungan === 'Sandbox' && apple_akun_uji($pdo, (string) $customer['email']))) {
        return $gagal('Pembelian uji coba tidak menambah saldo di akun ini.');
    }
    if (!empty($t['revocationDate'])) {
        return $gagal('Pembelian ini sudah dikembalikan oleh Apple.');
    }
    if (!hash_equals(apple_uuid_akun((int) $customer['id']), strtolower((string) ($t['appAccountToken'] ?? '')))) {
        return $gagal('Pembelian ini milik akun TemanCerita lain. Masuk dengan akun yang dipakai saat membeli.', 409);
    }
    $jumlah = APPLE_PRODUK[$produk] * max(1, min(10, (int) ($t['quantity'] ?? 1)));
    $cid = (int) $customer['id'];

    $h = dompet_transaksi($pdo, function () use ($pdo, $cid, $id, $jumlah, $produk, $lingkungan) {
        dompet_kunci_customer($pdo, $cid);
        $st = $pdo->prepare('SELECT 1 FROM dompet_mutasi WHERE kunci = ?');
        $st->execute(['apple:' . $id]);
        if ($st->fetchColumn()) { return ['ok' => true, 'baru' => false]; }
        dompet_catat($pdo, $cid, 'apple', $jumlah, ['kunci' => 'apple:' . $id, 'catatan' => $produk . ' (' . $lingkungan . ')', 'oleh' => 'app store']);
        return ['ok' => true, 'baru' => true];
    });
    return $h + ['produk' => $produk, 'transaksi' => $id, 'status' => 500];
}

/**
 * Notifikasi server App Store. Yang ditangani: REFUND / REVOKE (saldo ditarik)
 * dan REFUND_REVERSED (saldo dikembalikan). Jenis lain cukup dijawab diterima.
 *
 * Saldo boleh menjadi minus kalau sudah terpakai; dompet lalu menampilkan 0
 * dan isi saldo berikutnya menutup kekurangannya dulu.
 */
function apple_terima_notifikasi(PDO $pdo, string $payload, ?string $akar = null): array
{
    $n = apple_periksa_jws($payload, $akar);
    if ($n === null) { return ['ok' => false, 'error' => 'Notifikasi tidak sah.', 'status' => 400]; }
    $jenis = (string) ($n['notificationType'] ?? '');
    if (!in_array($jenis, ['REFUND', 'REVOKE', 'REFUND_REVERSED'], true)) { return ['ok' => true, 'tindakan' => 'abaikan']; }

    $data = (array) ($n['data'] ?? []);
    $t = apple_periksa_jws((string) ($data['signedTransactionInfo'] ?? ''), $akar);
    if ($t === null || ($t['bundleId'] ?? '') !== APPLE_BUNDLE) { return ['ok' => false, 'error' => 'Transaksi tidak sah.', 'status' => 400]; }
    $id = (string) ($t['transactionId'] ?? '');
    if (!dompet_siap($pdo)) { return ['ok' => false, 'error' => 'Dompet belum siap.', 'status' => 503]; }

    $h = dompet_transaksi($pdo, function () use ($pdo, $id, $jenis) {
        $cari = static function (string $kunci) use ($pdo): ?array {
            $st = $pdo->prepare('SELECT * FROM dompet_mutasi WHERE kunci = ?');
            $st->execute([$kunci]);
            return $st->fetch(PDO::FETCH_ASSOC) ?: null;
        };
        $beli = $cari('apple:' . $id);
        if (!$beli) { return ['ok' => true, 'tindakan' => 'tidak_dikenal']; }
        dompet_kunci_customer($pdo, (int) $beli['customer_id']);
        $tarik = $cari('apple-tarik:' . $id);
        $jumlah = (int) $beli['jumlah'];
        if ($jenis === 'REFUND_REVERSED') {
            if (!$tarik || $cari('apple-balik:' . $id)) { return ['ok' => true, 'tindakan' => 'abaikan']; }
            dompet_catat($pdo, (int) $beli['customer_id'], 'apple', $jumlah, ['kunci' => 'apple-balik:' . $id, 'catatan' => 'refund dibatalkan Apple', 'oleh' => 'app store']);
            return ['ok' => true, 'tindakan' => 'dikembalikan'];
        }
        if ($tarik) { return ['ok' => true, 'tindakan' => 'abaikan']; }
        dompet_catat($pdo, (int) $beli['customer_id'], 'apple_tarik', -$jumlah, ['kunci' => 'apple-tarik:' . $id, 'catatan' => 'refund dari Apple', 'oleh' => 'app store']);
        return ['ok' => true, 'tindakan' => 'ditarik'];
    });
    return $h + ['status' => 500];
}
