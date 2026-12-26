<?php
/**
 * Masuk dari aplikasi dengan Google dan Facebook (15 Des 2026).
 *
 * Website sudah punya masuk Google lewat pengalihan (masuk-google.php).
 * Aplikasi memakai tombol bawaan Android, jadi yang sampai ke server bukan
 * "code" OAuth, melainkan:
 *   - Google  : ID token (JWT) yang audiensnya Client ID web kita.
 *   - Facebook: access token pengguna dari Facebook SDK.
 *
 * Token itu TIDAK dipercaya begitu saja. Server menanyakannya ulang ke
 * Google/Facebook dan memastikan token memang diterbitkan untuk aplikasi
 * kita, bukan untuk aplikasi lain milik orang lain (serangan "token
 * substitution": token sah dari aplikasi X dipakai masuk ke aplikasi kita).
 *
 * Aturan pencocokan akun sama dengan website (lihat google_cocokkan_akun()):
 * sambung lewat ID penyedia dulu, lalu lewat email yang sudah diverifikasi
 * penyedia, akun tamu dinaikkan, akun baru lewat gerbang daftar_boleh().
 *
 * Akun BARU hanya dibuat kalau aplikasi mengirim setuju=1 (orangnya sudah
 * mencentang 18+ dan setuju Syarat & Ketentuan serta Kebijakan Privasi).
 * Tanpa itu server menjawab "perlu_setuju" dan tidak membuat apa pun.
 */

require_once __DIR__ . '/google.php';

const FB_GRAPH = 'https://graph.facebook.com/v19.0';

/* ── Google ────────────────────────────────────────────────────────── */

/**
 * Memeriksa ID token Google lewat endpoint tokeninfo milik Google.
 * Google sendiri yang memeriksa tanda tangan dan masa berlakunya; kita
 * memeriksa audiens, penerbit, dan masa berlaku sekali lagi.
 *
 * @return array{ok:bool, profil:?array{sub:string,email:string,nama:string}, error:?string}
 */
function google_periksa_id_token(PDO $pdo, string $idToken): array
{
    $gagal = static fn (string $pesan) => ['ok' => false, 'profil' => null, 'error' => $pesan];

    $clientId = google_client_id($pdo);
    if ($clientId === '' || (string) app_setting($pdo, 'google_aktif', '0') !== '1') {
        return $gagal('Masuk dengan Google belum tersedia. Pakai email dan sandi dulu ya.');
    }
    if ($idToken === '' || strlen($idToken) > 4096 || substr_count($idToken, '.') !== 2) {
        return $gagal('Data masuk Google tidak lengkap. Coba lagi.');
    }

    $r = google_http('GET', 'https://oauth2.googleapis.com/tokeninfo?id_token=' . rawurlencode($idToken));
    $j = json_decode($r['body'], true);
    if ($r['status'] !== 200 || !is_array($j)) {
        error_log('[google app] tokeninfo gagal: status ' . $r['status'] . ' ' . ($r['error'] ?: mb_substr($r['body'], 0, 200)));
        return $gagal('Google menolak permintaan masuk. Coba lagi sebentar lagi.');
    }
    if (!hash_equals($clientId, (string) ($j['aud'] ?? ''))) {
        return $gagal('Token Google ini bukan untuk TemanCerita.');
    }
    if (!in_array((string) ($j['iss'] ?? ''), ['accounts.google.com', 'https://accounts.google.com'], true)) {
        return $gagal('Token Google tidak sah.');
    }
    if ((int) ($j['exp'] ?? 0) < time()) {
        return $gagal('Waktu masuk Google sudah habis. Coba lagi.');
    }

    return google_periksa_profil($j);
}

/* ── Facebook ──────────────────────────────────────────────────────── */

function facebook_app_id(PDO $pdo): string
{
    return trim((string) app_setting($pdo, 'facebook_app_id', ''));
}

function facebook_app_secret(PDO $pdo): string
{
    return trim((string) app_setting($pdo, 'facebook_app_secret', ''));
}

function facebook_aktif(PDO $pdo): bool
{
    return (string) app_setting($pdo, 'facebook_aktif', '0') === '1'
        && facebook_app_id($pdo) !== ''
        && facebook_app_secret($pdo) !== '';
}

/** Kolom facebook_id di customers, dibuat saat pertama dipakai. */
function facebook_siap(PDO $pdo): void
{
    static $sudah = false;
    if ($sudah) { return; }
    try {
        $pdo->query('SELECT facebook_id, facebook_terhubung FROM customers LIMIT 0');
        $sudah = true;
        return;
    } catch (Throwable $e) {
    }
    $kolom = [];
    foreach ($pdo->query('SHOW COLUMNS FROM customers') as $b) {
        $kolom[(string) $b['Field']] = true;
    }
    if (!isset($kolom['facebook_id'])) {
        $pdo->exec('ALTER TABLE customers ADD COLUMN facebook_id VARCHAR(64) NULL DEFAULT NULL, ADD UNIQUE INDEX uq_customers_facebook_id (facebook_id)');
    }
    if (!isset($kolom['facebook_terhubung'])) {
        $pdo->exec('ALTER TABLE customers ADD COLUMN facebook_terhubung DATETIME NULL DEFAULT NULL');
    }
    $sudah = true;
}

/**
 * Memeriksa access token Facebook:
 *   1. debug_token dengan app token kita: sah, untuk app_id kita, belum habis.
 *   2. /me dengan appsecret_proof: ambil id, nama, email.
 *
 * Facebook hanya memberikan email yang sudah dikonfirmasi pemiliknya. Akun
 * Facebook tanpa email (daftar pakai nomor HP) ditolak dengan sopan,
 * karena akun TemanCerita butuh email untuk kode, struk, dan reset sandi.
 *
 * @return array{ok:bool, profil:?array{fbid:string,email:string,nama:string}, error:?string}
 */
function facebook_periksa_token(PDO $pdo, string $token): array
{
    $gagal = static fn (string $pesan) => ['ok' => false, 'profil' => null, 'error' => $pesan];

    if (!facebook_aktif($pdo)) {
        return $gagal('Masuk dengan Facebook belum tersedia. Pakai email dan sandi dulu ya.');
    }
    if ($token === '' || strlen($token) > 1024 || preg_match('/^[A-Za-z0-9|_\-.]+$/', $token) !== 1) {
        return $gagal('Data masuk Facebook tidak lengkap. Coba lagi.');
    }

    $appId = facebook_app_id($pdo);
    $secret = facebook_app_secret($pdo);

    $d = google_http('GET', FB_GRAPH . '/debug_token?' . http_build_query([
        'input_token'  => $token,
        'access_token' => $appId . '|' . $secret,
    ]));
    $dj = json_decode($d['body'], true);
    $data = is_array($dj) ? ($dj['data'] ?? null) : null;
    if ($d['status'] !== 200 || !is_array($data)) {
        error_log('[facebook] debug_token gagal: status ' . $d['status'] . ' ' . ($d['error'] ?: mb_substr($d['body'], 0, 200)));
        return $gagal('Facebook menolak permintaan masuk. Coba lagi sebentar lagi.');
    }
    if (empty($data['is_valid']) || !hash_equals($appId, (string) ($data['app_id'] ?? ''))) {
        return $gagal('Token Facebook ini bukan untuk TemanCerita.');
    }
    if (!empty($data['expires_at']) && (int) $data['expires_at'] < time()) {
        return $gagal('Waktu masuk Facebook sudah habis. Coba lagi.');
    }

    $m = google_http('GET', FB_GRAPH . '/me?' . http_build_query([
        'fields'          => 'id,name,email',
        'access_token'    => $token,
        'appsecret_proof' => hash_hmac('sha256', $token, $secret),
    ]));
    $me = json_decode($m['body'], true);
    if ($m['status'] !== 200 || !is_array($me)) {
        error_log('[facebook] /me gagal: status ' . $m['status'] . ' ' . ($m['error'] ?: mb_substr($m['body'], 0, 200)));
        return $gagal('Profil Facebook tidak bisa dibaca. Coba lagi sebentar lagi.');
    }

    return facebook_periksa_profil($me, (string) ($data['user_id'] ?? ''));
}

/**
 * @return array{ok:bool, profil:?array{fbid:string,email:string,nama:string}, error:?string}
 */
function facebook_periksa_profil(array $me, string $userIdDebug): array
{
    $id = trim((string) ($me['id'] ?? ''));
    $email = strtolower(trim((string) ($me['email'] ?? '')));
    if ($id === '' || preg_match('/^[0-9]{1,40}$/', $id) !== 1 || ($userIdDebug !== '' && $userIdDebug !== $id)) {
        return ['ok' => false, 'profil' => null, 'error' => 'Akun Facebook ini tidak bisa dipakai. Masuk pakai email dan sandi ya.'];
    }
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'profil' => null, 'error' => 'Akun Facebook ini tidak punya email (atau izin email tidak diberikan). Masuk pakai Google atau email dan sandi ya.'];
    }
    $nama = trim(preg_replace('/\s+/', ' ', (string) ($me['name'] ?? '')) ?? '');
    if (mb_strlen($nama) < 2) {
        $nama = ucfirst(explode('@', $email)[0]);
    }
    return ['ok' => true, 'profil' => ['fbid' => $id, 'email' => $email, 'nama' => mb_substr($nama, 0, 100)], 'error' => null];
}

/**
 * Sama dengan google_cocokkan_akun(), untuk Facebook.
 *
 * @param array{fbid:string,email:string,nama:string} $p
 * @return array{ok:bool, error:?string, customer_id:?int, talent_id:?int, baru:bool, perlu_hp:bool, cara:string}
 */
function facebook_cocokkan_akun(PDO $pdo, array $p): array
{
    facebook_siap($pdo);
    $hasil = ['ok' => false, 'error' => null, 'customer_id' => null, 'talent_id' => null, 'baru' => false, 'perlu_hp' => false, 'cara' => ''];

    $st = $pdo->prepare('SELECT id FROM talents WHERE email = ? LIMIT 1');
    $st->execute([$p['email']]);
    $talentId = $st->fetchColumn();
    $hasil['talent_id'] = $talentId !== false ? (int) $talentId : null;

    $st = $pdo->prepare('SELECT * FROM customers WHERE facebook_id = ? LIMIT 1');
    $st->execute([$p['fbid']]);
    $c = $st->fetch(PDO::FETCH_ASSOC);
    if ($c) {
        $hasil['ok'] = true;
        $hasil['customer_id'] = (int) $c['id'];
        $hasil['perlu_hp'] = trim((string) $c['phone']) === '';
        $hasil['cara'] = 'tersambung';
        return $hasil;
    }

    $st = $pdo->prepare('SELECT * FROM customers WHERE email = ? LIMIT 1');
    $st->execute([$p['email']]);
    $c = $st->fetch(PDO::FETCH_ASSOC);
    if ($c) {
        if (!empty($c['facebook_id']) && (string) $c['facebook_id'] !== $p['fbid']) {
            $hasil['error'] = 'Email ini sudah tersambung ke akun Facebook lain. Masuk pakai email dan sandi, atau hubungi customer service.';
            return $hasil;
        }
        if ((int) ($c['tamu'] ?? 0) === 1) {
            $pdo->prepare('UPDATE customers SET name = ?, password_hash = ?, facebook_id = ?, facebook_terhubung = CURRENT_TIMESTAMP, is_verified = 1, tamu = 0 WHERE id = ?')
                ->execute([$p['nama'], google_hash_acak(), $p['fbid'], (int) $c['id']]);
            $hasil['cara'] = 'tamu_naik';
        } else {
            $pdo->prepare('UPDATE customers SET facebook_id = ?, facebook_terhubung = CURRENT_TIMESTAMP, is_verified = 1 WHERE id = ?')
                ->execute([$p['fbid'], (int) $c['id']]);
            $hasil['cara'] = 'disambung';
        }
        $hasil['ok'] = true;
        $hasil['customer_id'] = (int) $c['id'];
        $hasil['perlu_hp'] = trim((string) $c['phone']) === '';
        return $hasil;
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
        'INSERT INTO customers (name, email, email_norm, phone, password_hash, is_verified, tamu, facebook_id, facebook_terhubung)
         VALUES (?, ?, ?, ?, ?, 1, 0, ?, CURRENT_TIMESTAMP)'
    )->execute([$p['nama'], $p['email'], daftar_norm_email($p['email']), '', google_hash_acak(), $p['fbid']]);

    $hasil['ok'] = true;
    $hasil['customer_id'] = (int) $pdo->lastInsertId();
    $hasil['baru'] = true;
    $hasil['perlu_hp'] = true;
    $hasil['cara'] = 'baru';
    return $hasil;
}

/* ── Bersama ───────────────────────────────────────────────────────── */

/**
 * Apakah login sosial ini akan MEMBUAT akun customer baru?
 * Dipakai untuk meminta persetujuan (18+, S&K, privasi) sebelum membuat.
 *
 * @param string $kolom google_sub | facebook_id | apple_sub
 */
function sosial_akan_buat_baru(PDO $pdo, string $kolom, string $idPenyedia, string $email): bool
{
    if (!in_array($kolom, ['google_sub', 'facebook_id', 'apple_sub'], true)) {
        return true;
    }
    $st = $pdo->prepare('SELECT 1 FROM customers WHERE ' . $kolom . ' = ? OR email = ? LIMIT 1');
    $st->execute([$idPenyedia, $email]);
    if ($st->fetchColumn()) {
        return false;
    }
    $st = $pdo->prepare('SELECT 1 FROM talents WHERE email = ? LIMIT 1');
    $st->execute([$email]);
    return !$st->fetchColumn();
}
