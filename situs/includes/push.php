<?php
/**
 * TemanCerita - Pengirim notifikasi ke aplikasi HP.
 *
 * Memakai layanan push Expo, bukan Firebase langsung. Alasannya praktis:
 * Expo menangani perbedaan Android dan iOS, dan tidak butuh berkas kunci
 * rahasia di server. Yang dikirim ke Expo cuma token perangkat, judul, dan
 * isi pesan. Tidak ada data pribadi lain yang keluar dari server ini.
 *
 * Semua pengiriman dicatat dulu ke tabel app_notif sebelum dikirim. Itu
 * disengaja: push bisa gagal karena HP mati, izin dicabut, atau Expo sedang
 * bermasalah, dan kabar penting tidak boleh hilang hanya karena itu. Daftar
 * di dalam aplikasi membacanya dari tabel, bukan dari notifikasi.
 */

declare(strict_types=1);

if (!function_exists('push_kirim')) {

/**
 * Catat notifikasi dan kirim ke semua perangkat milik satu akun.
 *
 * Tidak pernah melempar galat. Notifikasi adalah tambahan, bukan syarat:
 * kalau pengirimannya gagal, order tetap harus tercatat dan halaman tetap
 * harus selesai memuat.
 */
function push_kirim(PDO $pdo, string $peran, int $userId, string $judul, string $isi, array $data = []): bool
{
    if (!in_array($peran, ['customer', 'talent'], true) || $userId <= 0) { return false; }

    try {
        $pdo->prepare(
            'INSERT INTO app_notif (peran, user_id, jenis, judul, isi, tautan, created_at)
             VALUES (?, ?, ?, ?, ?, ?, NOW())'
        )->execute([
            $peran,
            $userId,
            mb_substr((string) ($data['jenis'] ?? 'umum'), 0, 30),
            mb_substr($judul, 0, 120),
            mb_substr($isi, 0, 500),
            isset($data['tautan']) ? mb_substr((string) $data['tautan'], 0, 120) : null,
        ]);
        $idNotif = (int) $pdo->lastInsertId();
    } catch (Throwable $e) {
        error_log('[push] gagal mencatat: ' . $e->getMessage());
        return false;
    }

    try {
        $stmt = $pdo->prepare(
            'SELECT DISTINCT push_token FROM api_token
             WHERE peran = ? AND user_id = ? AND push_token IS NOT NULL
               AND dicabut_pada IS NULL AND kedaluwarsa > NOW()'
        );
        $stmt->execute([$peran, $userId]);
        $token = array_filter($stmt->fetchAll(PDO::FETCH_COLUMN));
    } catch (Throwable $e) {
        return false;
    }

    if (!$token) { return false; }

    /* Aplikasi native (Flutter, Des 2026) memakai Firebase Cloud Messaging
       langsung; tokennya disimpan dengan awalan "fcm:". Aplikasi lama
       berbasis Expo tetap lewat Expo. */
    $fcm = array_values(array_filter($token, fn($t) => push_fcm_token((string) $t) !== null));
    $token = array_values(array_filter($token, fn($t) => push_fcm_token((string) $t) === null));
    $okFcm = false;
    foreach ($fcm as $t) {
        [$mentah, $v2] = $pt = push_fcm_token((string) $t);
        $okFcm = push_fcm_kirim($pdo, $mentah, $judul, $isi, $data + ['notif_id' => $idNotif], $v2, !empty($pt[2])) || $okFcm;
    }
    if ($okFcm) {
        try {
            $pdo->prepare('UPDATE app_notif SET dikirim_pada = NOW() WHERE id = ?')->execute([$idNotif]);
        } catch (Throwable $e) { /* bukan hal kritis */ }
    }
    if (!$token) { return $okFcm; }

    $pesan = [];
    foreach ($token as $t) {
        $pesan[] = [
            'to'       => $t,
            'title'    => $judul,
            'body'     => $isi,
            'sound'    => 'default',
            'priority' => 'high',
            'channelId'=> 'default',
            'data'     => $data + ['notif_id' => $idNotif],
        ];
    }

    $ok = push_kirim_mentah($pesan);
    if ($ok) {
        try {
            $pdo->prepare('UPDATE app_notif SET dikirim_pada = NOW() WHERE id = ?')->execute([$idNotif]);
        } catch (Throwable $e) { /* pencatatan waktu kirim bukan hal kritis */ }
    }
    return $ok;
}

/**
 * Kirim satu kumpulan pesan ke Expo.
 *
 * Batas waktu sengaja pendek. Pemanggilnya hampir selalu adalah halaman yang
 * sedang ditunggu seseorang di browser; menunggu tiga puluh detik demi
 * notifikasi bukan pertukaran yang masuk akal.
 */
function push_kirim_mentah(array $pesan): bool
{
    if (!$pesan) { return false; }

    $ch = curl_init('https://exp.host/--/api/v2/push/send');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 8,
        CURLOPT_CONNECTTIMEOUT => 4,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode($pesan, JSON_UNESCAPED_UNICODE),
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            'Accept: application/json',
            'Accept-Encoding: gzip, deflate',
        ],
    ]);

    $badan = curl_exec($ch);
    $kode  = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $salah = curl_error($ch);
    curl_close($ch);

    if ($badan === false || $kode >= 400) {
        error_log('[push] Expo menolak: kode ' . $kode . ' ' . $salah);
        return false;
    }

    /* Token yang sudah tidak berlaku dilaporkan Expo lewat DeviceNotRegistered.
       Membiarkannya berarti tiap kiriman berikutnya membuang waktu pada
       perangkat yang sudah menghapus aplikasinya. */
    $jawab = json_decode((string) $badan, true);
    if (is_array($jawab['data'] ?? null)) {
        foreach ($jawab['data'] as $i => $hasil) {
            if (($hasil['status'] ?? '') === 'error'
                && ($hasil['details']['error'] ?? '') === 'DeviceNotRegistered') {
                push_matikan_token((string) ($pesan[$i]['to'] ?? ''));
            }
        }
    }

    return true;
}

/**
 * Pisahkan token FCM dari awalannya. "fcm:" = aplikasi sampai 2.6.0,
 * "fcm2:" = aplikasi yang sudah bisa menampilkan layar dering sendiri
 * (14 Des 2026). "ios:" = iPhone (27 Des 2026); panggilan dikirim sebagai
 * notifikasi bersuara karena iPhone tidak membangunkan aplikasi untuk pesan
 * data. Mengembalikan [token, v2] (iPhone: [token, false, true]) atau null kalau bukan token FCM.
 */
function push_fcm_token(string $t): ?array
{
    if (str_starts_with($t, 'fcm2:')) { return [substr($t, 5), true]; }
    if (str_starts_with($t, 'fcm:')) { return [substr($t, 4), false]; }
    if (str_starts_with($t, 'ios:')) { return [substr($t, 4), false, true]; }
    return null;
}

/**
 * Kirim pesan data tanpa notifikasi (tidak dicatat di app_notif) ke perangkat
 * "fcm2:" milik satu akun. Dipakai untuk mematikan layar dering di HP
 * penerima saat penelepon membatalkan panggilan.
 */
function push_senyap(PDO $pdo, string $peran, int $userId, array $data): void
{
    try {
        $stmt = $pdo->prepare(
            "SELECT DISTINCT push_token FROM api_token
             WHERE peran = ? AND user_id = ? AND push_token LIKE 'fcm2:%'
               AND dicabut_pada IS NULL AND kedaluwarsa > NOW()"
        );
        $stmt->execute([$peran, $userId]);
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $t) {
            push_fcm_kirim($pdo, substr((string) $t, 5), '', '', $data, true);
        }
    } catch (Throwable $e) {
        error_log('[push] senyap: ' . $e->getMessage());
    }
}

/**
 * Bentuk pesan FCM v1. Untuk aplikasi v2, panggilan masuk dan pesan senyap
 * dikirim sebagai data saja (tanpa blok notification), supaya aplikasi yang
 * menampilkan layar dering penuh walaupun sedang di belakang atau tertutup.
 */
function push_fcm_pesan(string $token, string $judul, string $isi, array $data, bool $v2, bool $ios = false): array
{
    $dataTeks = [];
    foreach ($data as $k => $v) {
        if (is_scalar($v)) { $dataTeks[(string) $k] = (string) $v; }
    }
    $jenis = (string) ($data['jenis'] ?? '');
    $panggilan = $jenis === 'panggilan';
    if ($ios) {
        $aps = ['sound' => $panggilan ? 'dering.caf' : 'default'];
        if ($panggilan) { $aps['interruption-level'] = 'time-sensitive'; }
        return ['message' => [
            'token'        => $token,
            'notification' => ['title' => $judul, 'body' => $isi],
            'data'         => $dataTeks,
            'apns'         => [
                'headers' => [
                    'apns-priority'   => '10',
                    'apns-expiration' => (string) (time() + ($panggilan ? 45 : 86400)),
                ],
                'payload' => ['aps' => $aps],
            ],
        ]];
    }
    $dataSaja = $v2 && ($panggilan || $jenis === 'panggilan_batal');
    if ($dataSaja) {
        $dataTeks['judul'] = $judul;
        $dataTeks['isi'] = $isi;
        return ['message' => [
            'token'   => $token,
            'data'    => $dataTeks,
            'android' => ['priority' => 'HIGH', 'ttl' => '45s', 'direct_boot_ok' => false],
        ]];
    }
    $pesan = ['message' => [
        'token'        => $token,
        'notification' => ['title' => $judul, 'body' => $isi],
        'data'         => $dataTeks,
        'android'      => [
            'priority'     => 'HIGH',
            'ttl'          => $panggilan ? '45s' : '86400s',
            'notification' => [
                'channel_id' => $panggilan ? 'panggilan' : ($jenis === 'chat' ? 'chat' : 'umum'),
                'sound'      => 'default',
                'tag'        => isset($data['order_id']) ? ('o' . $data['order_id'] . ($panggilan ? 'p' : 'c')) : null,
            ],
        ],
    ]];
    if ($pesan['message']['android']['notification']['tag'] === null) {
        unset($pesan['message']['android']['notification']['tag']);
    }
    return $pesan;
}

/**
 * Kirim satu notifikasi lewat Firebase Cloud Messaging (API HTTP v1).
 *
 * Kunci akun layanan Firebase ditempel admin di Pengaturan Aplikasi dan
 * disimpan di app_settings, tidak pernah di dalam kode. Token akses Google
 * berlaku satu jam, jadi disimpan sementara di folder temp supaya tidak
 * diminta ulang di setiap notifikasi.
 */
function push_fcm_kirim(PDO $pdo, string $token, string $judul, string $isi, array $data, bool $v2 = false, bool $ios = false): bool
{
    try {
        require_once __DIR__ . '/mailer.php';
        $sa = json_decode((string) app_setting($pdo, 'fcm_service_account', ''), true);
        if (!is_array($sa) || empty($sa['project_id']) || empty($sa['private_key']) || empty($sa['client_email'])) {
            return false;
        }
        $akses = push_fcm_akses($sa);
        if ($akses === '') { return false; }

        $pesan = push_fcm_pesan($token, $judul, $isi, $data, $v2, $ios);

        $ch = curl_init('https://fcm.googleapis.com/v1/projects/' . rawurlencode((string) $sa['project_id']) . '/messages:send');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 8,
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($pesan, JSON_UNESCAPED_UNICODE),
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json', 'Authorization: Bearer ' . $akses],
        ]);
        $badan = curl_exec($ch);
        $kode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($kode === 200) { return true; }
        if ($kode === 404 || str_contains((string) $badan, 'UNREGISTERED')) {
            push_matikan_token(($ios ? 'ios:' : ($v2 ? 'fcm2:' : 'fcm:')) . $token);
        }
        error_log('[push] FCM menolak: ' . $kode . ' ' . mb_substr((string) $badan, 0, 300));
        return false;
    } catch (Throwable $e) {
        error_log('[push] FCM: ' . $e->getMessage());
        return false;
    }
}

/** Token akses OAuth Google untuk FCM, disimpan sementara 50 menit. */
function push_fcm_akses(array $sa): string
{
    $berkas = sys_get_temp_dir() . '/tc_fcm_' . md5((string) $sa['client_email']) . '.json';
    $simpan = @json_decode((string) @file_get_contents($berkas), true);
    if (is_array($simpan) && ($simpan['sampai'] ?? 0) > time() + 60 && !empty($simpan['token'])) {
        return (string) $simpan['token'];
    }
    $b64 = fn(string $s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
    $kini = time();
    $kepala = $b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
    $isi = $b64(json_encode([
        'iss'   => $sa['client_email'],
        'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
        'aud'   => 'https://oauth2.googleapis.com/token',
        'iat'   => $kini,
        'exp'   => $kini + 3600,
    ]));
    $tanda = '';
    if (!openssl_sign($kepala . '.' . $isi, $tanda, (string) $sa['private_key'], OPENSSL_ALGO_SHA256)) {
        return '';
    }
    $ch = curl_init('https://oauth2.googleapis.com/token');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 8,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => http_build_query([
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion'  => $kepala . '.' . $isi . '.' . $b64($tanda),
        ]),
    ]);
    $jawab = json_decode((string) curl_exec($ch), true);
    curl_close($ch);
    $akses = (string) ($jawab['access_token'] ?? '');
    if ($akses !== '') {
        @file_put_contents($berkas, json_encode(['token' => $akses, 'sampai' => $kini + 3000]), LOCK_EX);
        @chmod($berkas, 0600);
    }
    return $akses;
}

/** Kosongkan token perangkat yang sudah tidak terdaftar lagi di Expo. */
function push_matikan_token(string $pushToken): void
{
    if ($pushToken === '') { return; }
    try {
        require_once __DIR__ . '/db.php';
        temancerita_db()->prepare('UPDATE api_token SET push_token = NULL WHERE push_token = ?')
            ->execute([$pushToken]);
    } catch (Throwable $e) { /* diam */ }
}

/** Notifikasi ke talent saat pembayaran order dikonfirmasi admin. */
function push_order_dibayar(PDO $pdo, array $order, string $namaCustomer = ''): void
{
    $menit = (int) ($order['duration_minutes'] ?? 0);
    $lama  = $menit >= 60
        ? (intdiv($menit, 60) . ' jam' . ($menit % 60 ? ' ' . ($menit % 60) . ' menit' : ''))
        : ($menit . ' menit');

    push_kirim(
        $pdo,
        'talent',
        (int) ($order['talent_id'] ?? 0),
        'Ada order baru',
        trim(($namaCustomer !== '' ? $namaCustomer : 'Seorang customer') . ' memesan ' . $lama . '. Buka aplikasi untuk melihat rinciannya.'),
        ['jenis' => 'order', 'tujuan' => 'order', 'order_id' => (int) ($order['id'] ?? 0)]
    );
}

/** Notifikasi ke talent saat penarikan saldo diproses admin. */
function push_penarikan(PDO $pdo, int $talentId, int $jumlah, string $status, string $catatan = ''): void
{
    $rp = 'Rp ' . number_format($jumlah, 0, ',', '.');
    if ($status === 'dibayar') {
        $judul = 'Penarikan sudah dibayar';
        $isi   = $rp . ' sudah ditransfer ke rekening kamu.';
    } elseif ($status === 'ditolak') {
        $judul = 'Penarikan ditolak';
        $isi   = 'Pengajuan ' . $rp . ' tidak bisa diproses.' . ($catatan !== '' ? ' ' . $catatan : '');
    } else {
        return;
    }
    push_kirim($pdo, 'talent', $talentId, $judul, $isi, ['jenis' => 'saldo', 'tujuan' => 'saldo']);
}

}
