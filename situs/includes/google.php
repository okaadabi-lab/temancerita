<?php
/**
 * Masuk dan daftar dengan Google (OAuth 2.0 / OpenID Connect, sisi server).
 *
 * Berjalan berdampingan dengan masuk email + sandi, tidak menggantikannya.
 *
 * Alur:
 *   1. masuk-google.php tanpa ?code  -> buat state + PKCE, simpan di sesi,
 *      lempar ke halaman izin Google.
 *   2. Google mengembalikan ke masuk-google.php?code=..&state=..
 *   3. state dicocokkan (anti CSRF), code ditukar jadi access token memakai
 *      client secret + code_verifier, lalu profil diambil dari userinfo.
 *   4. google_cocokkan_akun() memutuskan: masuk ke akun yang ada,
 *      menyambungkan akun email lama, menaikkan baris tamu, atau membuat
 *      akun customer baru.
 *
 * Aturan pencocokan (urut, berhenti di yang pertama cocok):
 *   a. customers.google_sub sama           -> akun itu.
 *   b. customers.email sama, bukan tamu    -> akun itu, google_sub disambung.
 *   c. customers.email sama, baris tamu    -> dinaikkan jadi akun penuh,
 *                                             riwayat pesanannya ikut.
 *   d. tidak ada, tapi ada talent dengan email itu -> masuk sebagai talent
 *                                             saja, tidak dibuatkan customer.
 *   e. tidak ada sama sekali               -> akun customer baru, lewat
 *                                             gerbang daftar_boleh() yang sama
 *                                             dengan formulir daftar biasa.
 *   Talent dengan email yang sama selalu ikut dibukakan sesinya, persis
 *   seperti masuk_satu_pintu() untuk sandi yang cocok di dua tabel.
 *
 * Email hanya dipercaya kalau Google menyatakan email_verified = true.
 * Itu setara dengan kode OTP yang kita kirim saat daftar biasa, dan setara
 * dengan reset sandi lewat email, jadi tidak membuka celah baru.
 *
 * Akun yang dibuat lewat Google belum punya nomor WhatsApp. Mereka diminta
 * mengisinya di lengkapi-akun.php sebelum bisa memesan.
 */

require_once __DIR__ . '/mailer.php';

const GOOGLE_AUTH_URL     = 'https://accounts.google.com/o/oauth2/v2/auth';
const GOOGLE_TOKEN_URL    = 'https://oauth2.googleapis.com/token';
const GOOGLE_USERINFO_URL = 'https://openidconnect.googleapis.com/v1/userinfo';

function google_client_id(PDO $pdo): string
{
    return trim((string) app_setting($pdo, 'google_client_id', ''));
}

function google_client_secret(PDO $pdo): string
{
    return trim((string) app_setting($pdo, 'google_client_secret', ''));
}

/** Tombol Google tampil hanya kalau sakelar menyala DAN kuncinya lengkap. */
function google_aktif(PDO $pdo): bool
{
    return (string) app_setting($pdo, 'google_aktif', '0') === '1'
        && google_client_id($pdo) !== ''
        && google_client_secret($pdo) !== '';
}

/** Alamat kembali yang harus didaftarkan persis sama di Google Cloud Console. */
function google_redirect_uri(): string
{
    return rtrim(APP_URL, '/') . '/masuk-google.php';
}

/** base64url tanpa padding, dipakai PKCE. */
function google_b64url(string $biner): string
{
    return rtrim(strtr(base64_encode($biner), '+/', '-_'), '=');
}

/**
 * Menyiapkan alamat izin Google dan menyimpan state + verifier di sesi.
 * $balik adalah halaman lokal tujuan setelah masuk (sudah diperiksa pemanggil).
 */
function google_mulai(PDO $pdo, string $balik = ''): string
{
    $state = bin2hex(random_bytes(24));
    $verifier = google_b64url(random_bytes(48));
    $_SESSION['google_oauth'] = [
        'state'    => $state,
        'verifier' => $verifier,
        'balik'    => $balik,
        'dibuat'   => time(),
    ];

    return GOOGLE_AUTH_URL . '?' . http_build_query([
        'client_id'             => google_client_id($pdo),
        'redirect_uri'          => google_redirect_uri(),
        'response_type'         => 'code',
        'scope'                 => 'openid email profile',
        'state'                 => $state,
        'code_challenge'        => google_b64url(hash('sha256', $verifier, true)),
        'code_challenge_method' => 'S256',
        'prompt'                => 'select_account',
        'access_type'           => 'online',
        'include_granted_scopes' => 'true',
    ], '', '&', PHP_QUERY_RFC3986);
}

/**
 * Memeriksa state yang kembali dari Google terhadap yang disimpan di sesi.
 * Sekali pakai: apa pun hasilnya, datanya dihapus dari sesi.
 *
 * @return array{ok:bool, verifier:string, balik:string, error:?string}
 */
function google_ambil_state(string $stateMasuk): array
{
    $simpan = $_SESSION['google_oauth'] ?? null;
    unset($_SESSION['google_oauth']);

    if (!is_array($simpan) || empty($simpan['state'])) {
        return ['ok' => false, 'verifier' => '', 'balik' => '', 'error' => 'Sesi masuk dengan Google sudah habis. Coba tekan tombolnya lagi.'];
    }
    if (time() - (int) ($simpan['dibuat'] ?? 0) > 600) {
        return ['ok' => false, 'verifier' => '', 'balik' => '', 'error' => 'Terlalu lama di halaman Google. Coba tekan tombolnya lagi.'];
    }
    if ($stateMasuk === '' || !hash_equals((string) $simpan['state'], $stateMasuk)) {
        return ['ok' => false, 'verifier' => '', 'balik' => '', 'error' => 'Permintaan masuk tidak cocok. Coba tekan tombolnya lagi dari halaman Masuk.'];
    }

    return ['ok' => true, 'verifier' => (string) $simpan['verifier'], 'balik' => (string) ($simpan['balik'] ?? ''), 'error' => null];
}

/**
 * Permintaan HTTP ke Google. Dipisah supaya uji bisa menggantinya
 * (lihat $GLOBALS['google_http_pengganti'] di tests/uji-google.php).
 *
 * @return array{status:int, body:string, error:string}
 */
function google_http(string $metode, string $url, array $form = [], array $header = []): array
{
    if (isset($GLOBALS['google_http_pengganti']) && is_callable($GLOBALS['google_http_pengganti'])) {
        return ($GLOBALS['google_http_pengganti'])($metode, $url, $form, $header);
    }
    if (!function_exists('curl_init')) {
        return ['status' => 0, 'body' => '', 'error' => 'curl tidak tersedia di server'];
    }
    $ch = curl_init($url);
    $opsi = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 12,
        CURLOPT_CONNECTTIMEOUT => 6,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_HTTPHEADER     => array_merge(['Accept: application/json'], $header),
    ];
    if ($metode === 'POST') {
        $opsi[CURLOPT_POST] = true;
        $opsi[CURLOPT_POSTFIELDS] = http_build_query($form, '', '&');
    }
    curl_setopt_array($ch, $opsi);
    $body = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = $body === false ? curl_error($ch) : '';
    curl_close($ch);

    return ['status' => $status, 'body' => $body === false ? '' : (string) $body, 'error' => $err];
}

/**
 * Menukar code jadi profil Google yang sudah diperiksa.
 *
 * @return array{ok:bool, profil:?array{sub:string,email:string,nama:string}, error:?string}
 */
function google_tukar_profil(PDO $pdo, string $code, string $verifier): array
{
    $gagal = static fn (string $pesan) => ['ok' => false, 'profil' => null, 'error' => $pesan];

    $t = google_http('POST', GOOGLE_TOKEN_URL, [
        'code'          => $code,
        'client_id'     => google_client_id($pdo),
        'client_secret' => google_client_secret($pdo),
        'redirect_uri'  => google_redirect_uri(),
        'grant_type'    => 'authorization_code',
        'code_verifier' => $verifier,
    ]);
    $token = json_decode($t['body'], true);
    if ($t['status'] !== 200 || !is_array($token) || empty($token['access_token'])) {
        error_log('[google] tukar token gagal: status ' . $t['status'] . ' ' . ($t['error'] ?: mb_substr($t['body'], 0, 300)));
        return $gagal('Google menolak permintaan masuk. Coba lagi sebentar lagi, atau masuk pakai email dan sandi.');
    }

    $u = google_http('GET', GOOGLE_USERINFO_URL, [], ['Authorization: Bearer ' . $token['access_token']]);
    $profil = json_decode($u['body'], true);
    if ($u['status'] !== 200 || !is_array($profil)) {
        error_log('[google] userinfo gagal: status ' . $u['status'] . ' ' . ($u['error'] ?: mb_substr($u['body'], 0, 300)));
        return $gagal('Profil Google tidak bisa dibaca. Coba lagi sebentar lagi.');
    }

    return google_periksa_profil($profil);
}

/**
 * Memeriksa isi profil dari Google. Dipisah dari pengambilannya supaya
 * aturan pentingnya bisa diuji langsung.
 *
 * @return array{ok:bool, profil:?array{sub:string,email:string,nama:string}, error:?string}
 */
function google_periksa_profil(array $profil): array
{
    $sub = trim((string) ($profil['sub'] ?? ''));
    $email = strtolower(trim((string) ($profil['email'] ?? '')));
    $terverifikasi = $profil['email_verified'] ?? false;
    $terverifikasi = $terverifikasi === true || $terverifikasi === 'true' || $terverifikasi === 1 || $terverifikasi === '1';

    if ($sub === '' || preg_match('/^[0-9A-Za-z_-]{1,64}$/', $sub) !== 1) {
        return ['ok' => false, 'profil' => null, 'error' => 'Akun Google ini tidak bisa dipakai. Masuk pakai email dan sandi ya.'];
    }
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'profil' => null, 'error' => 'Akun Google ini tidak memberikan alamat email. Masuk pakai email dan sandi ya.'];
    }
    if (!$terverifikasi) {
        return ['ok' => false, 'profil' => null, 'error' => 'Email di akun Google ini belum diverifikasi Google, jadi belum bisa kami pakai. Masuk pakai email dan sandi ya.'];
    }

    $nama = trim(preg_replace('/\s+/', ' ', (string) ($profil['name'] ?? '')) ?? '');
    if (mb_strlen($nama) < 2) {
        $nama = ucfirst(explode('@', $email)[0]);
    }

    return ['ok' => true, 'profil' => ['sub' => $sub, 'email' => $email, 'nama' => mb_substr($nama, 0, 100)], 'error' => null];
}

/**
 * Inti keputusan: profil Google -> akun mana yang dibuka.
 * Tidak menyentuh sesi; pemanggil yang membuka sesi dari hasilnya.
 *
 * @param array{sub:string,email:string,nama:string} $p
 * @return array{ok:bool, error:?string, customer_id:?int, talent_id:?int, baru:bool, perlu_hp:bool, cara:string}
 */
function google_cocokkan_akun(PDO $pdo, array $p): array
{
    $hasil = ['ok' => false, 'error' => null, 'customer_id' => null, 'talent_id' => null, 'baru' => false, 'perlu_hp' => false, 'cara' => ''];

    $st = $pdo->prepare('SELECT id FROM talents WHERE email = ? LIMIT 1');
    $st->execute([$p['email']]);
    $talentId = $st->fetchColumn();
    $hasil['talent_id'] = $talentId !== false ? (int) $talentId : null;

    // a. sudah pernah tersambung
    $st = $pdo->prepare('SELECT * FROM customers WHERE google_sub = ? LIMIT 1');
    $st->execute([$p['sub']]);
    $c = $st->fetch(PDO::FETCH_ASSOC);
    if ($c) {
        $hasil['ok'] = true;
        $hasil['customer_id'] = (int) $c['id'];
        $hasil['perlu_hp'] = trim((string) $c['phone']) === '';
        $hasil['cara'] = 'tersambung';
        return $hasil;
    }

    // b / c. email yang sama
    $st = $pdo->prepare('SELECT * FROM customers WHERE email = ? LIMIT 1');
    $st->execute([$p['email']]);
    $c = $st->fetch(PDO::FETCH_ASSOC);
    if ($c) {
        if (!empty($c['google_sub']) && (string) $c['google_sub'] !== $p['sub']) {
            /* Email ini sudah disambung ke akun Google LAIN. Jangan ditimpa:
               bisa jadi email Google-nya pernah dipindah tangan. */
            $hasil['error'] = 'Email ini sudah tersambung ke akun Google lain. Masuk pakai email dan sandi, atau hubungi customer service.';
            return $hasil;
        }
        $tamu = (int) ($c['tamu'] ?? 0) === 1;
        if ($tamu) {
            $pdo->prepare('UPDATE customers SET name = ?, password_hash = ?, google_sub = ?, google_terhubung = CURRENT_TIMESTAMP, is_verified = 1, tamu = 0 WHERE id = ?')
                ->execute([$p['nama'], google_hash_acak(), $p['sub'], (int) $c['id']]);
            $hasil['cara'] = 'tamu_naik';
        } else {
            $pdo->prepare('UPDATE customers SET google_sub = ?, google_terhubung = CURRENT_TIMESTAMP, is_verified = 1 WHERE id = ?')
                ->execute([$p['sub'], (int) $c['id']]);
            $hasil['cara'] = 'disambung';
        }
        $hasil['ok'] = true;
        $hasil['customer_id'] = (int) $c['id'];
        $hasil['perlu_hp'] = trim((string) $c['phone']) === '';
        return $hasil;
    }

    // d. hanya talent
    if ($hasil['talent_id'] !== null) {
        $hasil['ok'] = true;
        $hasil['cara'] = 'talent_saja';
        return $hasil;
    }

    // e. akun baru, lewat gerbang yang sama dengan formulir daftar
    $gerbang = daftar_boleh($pdo, 'customer', $p['email'], '');
    if (!$gerbang['boleh']) {
        $hasil['error'] = (string) $gerbang['pesan'];
        return $hasil;
    }
    $pdo->prepare(
        'INSERT INTO customers (name, email, email_norm, phone, password_hash, is_verified, tamu, google_sub, google_terhubung)
         VALUES (?, ?, ?, ?, ?, 1, 0, ?, CURRENT_TIMESTAMP)'
    )->execute([$p['nama'], $p['email'], daftar_norm_email($p['email']), '', google_hash_acak(), $p['sub']]);

    $hasil['ok'] = true;
    $hasil['customer_id'] = (int) $pdo->lastInsertId();
    $hasil['baru'] = true;
    $hasil['perlu_hp'] = true;
    $hasil['cara'] = 'baru';
    return $hasil;
}

/**
 * Sandi acak yang tidak diketahui siapa pun, untuk akun yang dibuat lewat
 * Google. Kolomnya NOT NULL, dan isian kosong akan membuat password_verify
 * berperilaku aneh. Kalau orangnya kelak mau masuk pakai sandi, dia memakai
 * Lupa sandi seperti biasa.
 */
function google_hash_acak(): string
{
    return password_hash(bin2hex(random_bytes(32)), PASSWORD_BCRYPT);
}

/** Membuka sesi dari hasil google_cocokkan_akun(). */
function google_buka_sesi(array $hasil): void
{
    safe_regenerate_session_id();
    unset($_SESSION['customer_id'], $_SESSION['talent_id']);
    if (!empty($hasil['customer_id'])) {
        $_SESSION['customer_id'] = (int) $hasil['customer_id'];
    }
    if (!empty($hasil['talent_id'])) {
        $_SESSION['talent_id'] = (int) $hasil['talent_id'];
    }
}
