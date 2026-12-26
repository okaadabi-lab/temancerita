<?php
/**
 * TemanCerita - Token perangkat untuk aplikasi HP.
 *
 * Kenapa bukan sesi PHP seperti di website:
 * sesi PHP hidup di cookie, dan cookie di aplikasi HP hilang begitu sistem
 * membersihkan penyimpanan sementara. Kalau dipaksakan, pengguna harus masuk
 * ulang berkali-kali tanpa sebab yang jelas.
 *
 * Kenapa token disimpan sebagai hash, bukan apa adanya:
 * kalau suatu hari isi database bocor, token mentah berarti siapa pun bisa
 * langsung memakai akun orang lain tanpa tahu sandinya. Yang disimpan di sini
 * hanya sidik SHA-256; token aslinya cuma pernah ada sekali, saat dikirim ke
 * aplikasi, dan setelah itu tidak bisa dibaca lagi dari server.
 */

declare(strict_types=1);

if (!defined('TC_API')) { http_response_code(404); exit; }

/** Sidik token. Sengaja tanpa garam karena tokennya sudah 256 bit acak. */
function token_sidik(string $token): string
{
    return hash('sha256', $token);
}

/**
 * Terbitkan token baru untuk satu perangkat.
 *
 * Mengembalikan token mentah. Ini satu-satunya kesempatan membacanya, jadi
 * pemanggil wajib langsung mengirimkannya ke aplikasi.
 */
function token_terbitkan(PDO $pdo, string $peran, int $userId, string $perangkat = '', string $appVersi = ''): string
{
    $token = bin2hex(random_bytes(32));
    $stmt = $pdo->prepare(
        'INSERT INTO api_token (token_hash, peran, user_id, perangkat, app_versi, dibuat_pada, dipakai_pada, kedaluwarsa)
         VALUES (?, ?, ?, ?, ?, NOW(), NOW(), DATE_ADD(NOW(), INTERVAL ? DAY))'
    );
    $stmt->execute([
        token_sidik($token),
        $peran,
        $userId,
        mb_substr($perangkat, 0, 120),
        mb_substr($appVersi, 0, 20),
        API_TOKEN_HARI,
    ]);

    /* Batasi jumlah perangkat aktif per akun. Tanpa batas, token lama
       menumpuk selamanya dan tiap token adalah satu pintu masuk yang masih
       terbuka. Sepuluh perangkat lebih dari cukup untuk orang normal. */
    $sisa = $pdo->prepare(
        'SELECT id FROM api_token
         WHERE peran = ? AND user_id = ? AND dicabut_pada IS NULL AND kedaluwarsa > NOW()
         ORDER BY dipakai_pada DESC, id DESC LIMIT 10 OFFSET 10'
    );
    $sisa->execute([$peran, $userId]);
    $buang = $sisa->fetchAll(PDO::FETCH_COLUMN);
    if ($buang) {
        $tanda = implode(',', array_fill(0, count($buang), '?'));
        $pdo->prepare('UPDATE api_token SET dicabut_pada = NOW() WHERE id IN (' . $tanda . ')')->execute($buang);
    }

    return $token;
}

/** Ambil token mentah dari header Authorization. */
function token_dari_header(): string
{
    $kepala = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
    if ($kepala === '' && function_exists('apache_request_headers')) {
        $semua = apache_request_headers();
        foreach ($semua as $nama => $nilai) {
            if (strtolower($nama) === 'authorization') { $kepala = (string) $nilai; break; }
        }
    }
    if (stripos($kepala, 'Bearer ') === 0) { return trim(substr($kepala, 7)); }
    return '';
}

/**
 * Baca token dan kembalikan barisnya, atau null kalau tidak sah.
 *
 * Token dianggap tidak sah kalau tidak ada, sudah dicabut, atau kedaluwarsa.
 * Tiap pemakaian memperbarui dipakai_pada supaya kita tahu perangkat mana
 * yang masih hidup, dan supaya pembersihan token lama punya dasar.
 */
function token_baca(PDO $pdo, string $token): ?array
{
    if (strlen($token) !== 64 || !ctype_xdigit($token)) { return null; }

    $stmt = $pdo->prepare(
        'SELECT * FROM api_token
         WHERE token_hash = ? AND dicabut_pada IS NULL AND kedaluwarsa > NOW()
         LIMIT 1'
    );
    $stmt->execute([token_sidik($token)]);
    $baris = $stmt->fetch();
    if (!$baris) { return null; }

    /* Cukup sekali per jam. Menulis tiap permintaan bikin tabel ini jadi
       titik tulis terpanas di database tanpa manfaat sepadan. */
    if (empty($baris['dipakai_pada']) || strtotime((string) $baris['dipakai_pada']) < time() - 3600) {
        $pdo->prepare('UPDATE api_token SET dipakai_pada = NOW() WHERE id = ?')->execute([(int) $baris['id']]);
    }

    return $baris;
}

/** Cabut satu token. Dipakai saat keluar dari aplikasi. */
function token_cabut(PDO $pdo, string $token): bool
{
    $stmt = $pdo->prepare('UPDATE api_token SET dicabut_pada = NOW() WHERE token_hash = ? AND dicabut_pada IS NULL');
    $stmt->execute([token_sidik($token)]);
    return $stmt->rowCount() > 0;
}

/** Cabut semua token satu akun. Dipakai saat sandi diganti. */
function token_cabut_semua(PDO $pdo, string $peran, int $userId): int
{
    $stmt = $pdo->prepare('UPDATE api_token SET dicabut_pada = NOW() WHERE peran = ? AND user_id = ? AND dicabut_pada IS NULL');
    $stmt->execute([$peran, $userId]);
    return $stmt->rowCount();
}

/** Simpan token notifikasi Expo untuk perangkat ini. */
function token_simpan_push(PDO $pdo, int $tokenId, string $pushToken): void
{
    $pushToken = trim($pushToken);
    if ($pushToken !== '' && !preg_match('/^(ExponentPushToken\[[A-Za-z0-9_-]+\]|ExpoPushToken\[[A-Za-z0-9_-]+\]|(?:fcm2?|ios):[A-Za-z0-9_:\-]{20,400})$/', $pushToken)) {
        return;   // bentuknya tidak dikenali, abaikan diam-diam
    }
    $pdo->prepare('UPDATE api_token SET push_token = ? WHERE id = ?')
        ->execute([$pushToken === '' ? null : $pushToken, $tokenId]);
}

/**
 * Wajibkan permintaan membawa token yang sah.
 *
 * Mengembalikan array berisi baris token, peran, dan baris akun pemiliknya.
 * Kalau akunnya sudah dihapus atau dinonaktifkan, tokennya ikut dicabut di
 * sini juga, supaya tidak ada token yang menggantung tanpa pemilik.
 */
function api_wajib_masuk(?string $peranWajib = null): array
{
    $pdo = api_db();
    $mentah = token_dari_header();
    if ($mentah === '') {
        api_galat('token_tidak_ada', 'Kamu belum masuk.', 401);
    }

    $baris = token_baca($pdo, $mentah);
    if ($baris === null) {
        api_galat('token_tidak_sah', 'Sesi kamu sudah berakhir. Masuk lagi ya.', 401);
    }

    $peran = (string) $baris['peran'];
    if ($peranWajib !== null && $peran !== $peranWajib) {
        api_galat('peran_salah', 'Akun ini tidak punya akses ke bagian itu.', 403);
    }

    $tabel = $peran === 'talent' ? 'talents' : 'customers';
    $akun = $pdo->prepare('SELECT * FROM ' . $tabel . ' WHERE id = ? LIMIT 1');
    $akun->execute([(int) $baris['user_id']]);
    $data = $akun->fetch();

    if (!$data) {
        $pdo->prepare('UPDATE api_token SET dicabut_pada = NOW() WHERE id = ?')->execute([(int) $baris['id']]);
        api_galat('akun_hilang', 'Akun kamu sudah tidak ada. Hubungi customer service ya.', 401);
    }

    if ($peran === 'talent' && (int) ($data['is_approved'] ?? 0) !== 1) {
        api_galat('belum_disetujui', 'Akun talent kamu belum disetujui admin.', 403);
    }

    return ['token' => $baris, 'peran' => $peran, 'akun' => $data];
}

/**
 * Seperti api_wajib_masuk, tetapi tidak menolak tamu. Dipakai endpoint publik
 * yang isinya sedikit berbeda untuk pengguna yang masuk (misalnya daftar
 * talent tanpa talent yang diblokir). Token yang rusak dianggap tamu.
 */
function api_masuk_opsional(): ?array
{
    $mentah = token_dari_header();
    if ($mentah === '') {
        return null;
    }
    try {
        $baris = token_baca(api_db(), $mentah);
    } catch (Throwable $e) {
        return null;
    }
    if ($baris === null) {
        return null;
    }
    return ['peran' => (string) $baris['peran'], 'id' => (int) $baris['user_id']];
}
