<?php
/**
 * Alat bantu keamanan TemanCerita.
 * Pembatasan per IP, catatan kejadian keamanan, honeypot anti bot, dan batas umur sesi.
 */

function client_ip(): string
{
    /* Hostinger memakai proxy, alamat asli ada di header ini. Ambil yang pertama saja. */
    foreach (['HTTP_CF_CONNECTING_IP', 'HTTP_X_REAL_IP', 'HTTP_X_FORWARDED_FOR'] as $h) {
        if (!empty($_SERVER[$h])) {
            $ip = trim(explode(',', $_SERVER[$h])[0]);
            if (filter_var($ip, FILTER_VALIDATE_IP)) { return $ip; }
        }
    }
    return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
}

function security_log(PDO $pdo, string $jenis, string $identitas = '', string $keterangan = ''): void
{
    try {
        $stmt = $pdo->prepare('INSERT INTO security_log (jenis, identitas, ip, agen, keterangan) VALUES (?, ?, ?, ?, ?)');
        $stmt->execute([
            mb_substr($jenis, 0, 40),
            mb_substr($identitas, 0, 190),
            client_ip(),
            mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
            mb_substr($keterangan, 0, 255),
        ]);
    } catch (Throwable $e) { /* pencatatan tidak boleh mematikan halaman */ }
}

/**
 * Hitung berapa kali IP ini melakukan aksi tertentu dalam jendela waktu.
 * Dipakai untuk membatasi pendaftaran, login admin, dan permintaan OTP.
 */
function ip_throttle_count(PDO $pdo, string $aksi, int $detik): int
{
    try {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM ip_throttle WHERE ip = ? AND aksi = ? AND created_at >= DATE_SUB(NOW(), INTERVAL ? SECOND)');
        $stmt->execute([client_ip(), $aksi, $detik]);
        return (int) $stmt->fetchColumn();
    } catch (Throwable $e) { return 0; }
}

function ip_throttle_hit(PDO $pdo, string $aksi): void
{
    try {
        $pdo->prepare('INSERT INTO ip_throttle (ip, aksi) VALUES (?, ?)')->execute([client_ip(), $aksi]);
        /* bersihkan catatan lama sesekali supaya tabel tidak membengkak */
        if (random_int(1, 50) === 1) {
            $pdo->exec('DELETE FROM ip_throttle WHERE created_at < DATE_SUB(NOW(), INTERVAL 2 DAY)');
        }
    } catch (Throwable $e) {}
}

/** true kalau sudah melewati batas */
function ip_throttle_exceeded(PDO $pdo, string $aksi, int $maks, int $detik): bool
{
    return ip_throttle_count($pdo, $aksi, $detik) >= $maks;
}

/**
 * Honeypot: kolom tersembunyi yang manusia tidak akan isi, bot biasanya mengisinya.
 * Plus stempel waktu: form yang dikirim kurang dari 3 detik setelah dibuka hampir pasti bot.
 */
function honeypot_field(): string
{
    $t = time();
    $tanda = hash_hmac('sha256', (string) $t, session_id() . 'tc-honeypot');
    return '<div style="position:absolute;left:-9999px;top:-9999px;opacity:0;height:0;overflow:hidden" aria-hidden="true">'
        . '<label>Website<input type="text" name="situs_web" tabindex="-1" autocomplete="off"></label>'
        . '</div>'
        . '<input type="hidden" name="hp_t" value="' . $t . '">'
        . '<input type="hidden" name="hp_s" value="' . $tanda . '">';
}

/** Mengembalikan null kalau lolos, atau pesan alasan kalau dicurigai bot. */
function honeypot_check(): ?string
{
    if (!empty($_POST['situs_web'])) { return 'bot: kolom umpan terisi'; }
    $t = (int) ($_POST['hp_t'] ?? 0);
    $s = (string) ($_POST['hp_s'] ?? '');
    if ($t < 1) { return 'bot: stempel waktu hilang'; }
    $harap = hash_hmac('sha256', (string) $t, session_id() . 'tc-honeypot');
    if (!hash_equals($harap, $s)) { return 'bot: stempel waktu tidak sah'; }
    $umur = time() - $t;
    if ($umur < 3) { return 'bot: form dikirim ' . $umur . ' detik setelah dibuka'; }
    if ($umur > 7200) { return 'form kedaluwarsa, muat ulang halaman'; }
    return null;
}

/**
 * Batas umur sesi. Sesi diam terlalu lama atau terlalu tua dipaksa keluar.
 */
function session_guard(int $idleDetik, int $maksDetik, string $kunci = 'sesi'): bool
{
    $kini = time();
    if (!isset($_SESSION[$kunci . '_mulai'])) {
        $_SESSION[$kunci . '_mulai'] = $kini;
    }
    if (!isset($_SESSION[$kunci . '_aktif'])) {
        $_SESSION[$kunci . '_aktif'] = $kini;
    }
    $kadaluarsa = ($kini - $_SESSION[$kunci . '_aktif'] > $idleDetik) || ($kini - $_SESSION[$kunci . '_mulai'] > $maksDetik);
    if ($kadaluarsa) {
        return false;
    }
    $_SESSION[$kunci . '_aktif'] = $kini;
    return true;
}

/** Sidik jari ringan supaya sesi tidak bisa dipindah ke perangkat lain begitu saja. */
function session_fingerprint(): string
{
    return hash('sha256', ($_SERVER['HTTP_USER_AGENT'] ?? '') . '|' . substr(client_ip(), 0, strrpos(client_ip(), '.') ?: 0));
}

/** Ubah user agent panjang jadi "Chrome di Windows", "Safari di iPhone", dst. */
function perangkat_ringkas(?string $ua): string
{
    $ua = (string) $ua;
    if ($ua === '') { return 'Perangkat tidak dikenal'; }
    $os = 'perangkat lain';
    if (stripos($ua, 'iPhone') !== false) { $os = 'iPhone'; }
    elseif (stripos($ua, 'iPad') !== false) { $os = 'iPad'; }
    elseif (stripos($ua, 'Android') !== false) { $os = 'Android'; }
    elseif (stripos($ua, 'Windows') !== false) { $os = 'Windows'; }
    elseif (stripos($ua, 'Mac OS') !== false || stripos($ua, 'Macintosh') !== false) { $os = 'Mac'; }
    elseif (stripos($ua, 'Linux') !== false) { $os = 'Linux'; }
    $browser = 'Browser';
    if (stripos($ua, 'Edg/') !== false) { $browser = 'Edge'; }
    elseif (stripos($ua, 'OPR/') !== false || stripos($ua, 'Opera') !== false) { $browser = 'Opera'; }
    elseif (stripos($ua, 'Firefox') !== false) { $browser = 'Firefox'; }
    elseif (stripos($ua, 'Chrome') !== false || stripos($ua, 'CriOS') !== false) { $browser = 'Chrome'; }
    elseif (stripos($ua, 'Safari') !== false) { $browser = 'Safari'; }
    return $browser . ' di ' . $os;
}

/** Riwayat login admin (berhasil dan gagal), terbaru dulu. */
function admin_login_riwayat(PDO $pdo, int $limit = 20): array
{
    $limit = max(1, min(200, $limit));
    try {
        return $pdo->query("SELECT * FROM security_log WHERE jenis IN ('admin_login_ok','admin_login_fail','admin_login_blocked') ORDER BY id DESC LIMIT $limit")->fetchAll();
    } catch (Throwable $e) { return []; }
}
