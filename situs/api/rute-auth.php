<?php
/**
 * TemanCerita - Endpoint autentikasi aplikasi.
 *
 * Semua logika sandi, rem percobaan gagal, dan gerbang blokir pendaftaran
 * memakai fungsi yang sama persis dengan website. Itu disengaja: kalau
 * aturannya ditulis dua kali, cepat atau lambat keduanya berbeda, dan yang
 * satu jadi lubang untuk menembus yang lain.
 */

declare(strict_types=1);
if (!defined('TC_API')) { http_response_code(404); exit; }

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/otp.php';
require_once __DIR__ . '/token.php';
require_once __DIR__ . '/../includes/masuk-sosial.php';
require_once __DIR__ . '/../includes/apple.php';

/**
 * Aplikasi 2.8.0 ke atas wajib mengirim setuju=1 saat membuat akun
 * (centang 18+ dan setuju Syarat & Ketentuan serta Kebijakan Privasi).
 * Versi lama belum punya centangnya; mereka tetap dilayani supaya orang
 * yang belum memperbarui tidak terkunci di luar.
 */
function auth_wajib_setuju(): bool
{
    $versi = trim((string) ($_SERVER['HTTP_X_TC_APP'] ?? ''));
    return $versi !== '' && version_compare($versi, '2.8.0', '>=');
}

/** Persetujuan dicatat di security_log: siapa, kapan, dari mana. */
function auth_catat_setuju(PDO $pdo, string $email, string $cara): void
{
    security_log($pdo, 'setuju_daftar', 'customer:' . $email, $cara . ', 18+, S&K, privasi, aplikasi ' . (string) ($_SERVER['HTTP_X_TC_APP'] ?? '-'));
}

/**
 * Fungsi auth bawaan menulis ke $_SESSION karena dipakai website.
 * API tidak butuh sesi, tapi tetap harus dibuka supaya fungsi itu tidak
 * error, lalu ditutup lagi setelah selesai supaya tidak ada cookie sesi
 * menggantung untuk permintaan yang sifatnya sekali jalan.
 */
function auth_sesi_sementara(callable $kerja)
{
    $sudahAda = session_status() === PHP_SESSION_ACTIVE;
    if (!$sudahAda) { @session_start(); }
    try {
        return $kerja();
    } finally {
        if (!$sudahAda) {
            $_SESSION = [];
            @session_destroy();
        }
    }
}

/** Bentuk profil customer yang dikirim ke aplikasi. */
function auth_profil_customer(array $c): array
{
    return [
        'id'           => (int) $c['id'],
        'peran'        => 'customer',
        'nama'         => (string) $c['name'],
        'email'        => (string) $c['email'],
        'hp'           => (string) $c['phone'],
        'terverifikasi'=> (int) ($c['is_verified'] ?? 0) === 1,
        'bergabung'    => api_waktu($c['created_at'] ?? null),
        /* Tampil di Top Contributor profil talent (15 Des 2026). */
        'tampil_kontributor' => (int) ($c['sembunyi_kontributor'] ?? 0) === 0,
    ];
}

/** Bentuk profil talent yang dikirim ke aplikasi. */
function auth_profil_talent(array $t): array
{
    return [
        'id'            => (int) $t['id'],
        'peran'         => 'talent',
        'nama'          => (string) $t['name'],
        'email'         => (string) $t['email'],
        'hp'            => (string) $t['phone'],
        'kota'          => (string) $t['city'],
        'umur'          => (int) $t['age'],
        'gender'        => (string) $t['gender'],
        'foto'          => api_url_berkas($t['photo_path'] ?? null),
        'tarif_per_jam' => (int) $t['rate_per_hour'],
        'aktif'         => (int) ($t['is_active'] ?? 0) === 1,
        'terverifikasi' => (int) ($t['is_verified'] ?? 0) === 1,
        'ktp_status'    => (string) ($t['ktp_status'] ?? 'belum'),
        'bergabung'     => api_waktu($t['created_at'] ?? null),
    ];
}

/** POST /auth/masuk */
function rute_auth_masuk(): void
{
    api_rem('masuk', 20, 300);

    $peran = api_teks('peran');
    $email = strtolower(api_teks('email'));
    $sandi = (string) (api_masukan()['password'] ?? '');

    if (!in_array($peran, ['customer', 'talent'], true)) {
        api_galat('peran_salah', 'Pilih dulu kamu masuk sebagai customer atau talent.');
    }
    if ($email === '' || $sandi === '') {
        api_galat('isian_kurang', 'Email dan kata sandi wajib diisi.');
    }

    $pdo = api_db();
    $hasil = auth_sesi_sementara(function () use ($pdo, $peran, $email, $sandi) {
        $h = $peran === 'talent'
            ? authenticate_talent($pdo, $email, $sandi)
            : authenticate_customer($pdo, $email, $sandi);
        $h['id'] = (int) ($_SESSION[$peran === 'talent' ? 'talent_id' : 'customer_id'] ?? 0);
        return $h;
    });

    if (empty($hasil['success'])) {
        api_galat('masuk_gagal', $hasil['errors'][0] ?? 'Email atau kata sandi salah.', 401);
    }

    $userId = (int) $hasil['id'];
    if ($userId <= 0) {
        api_galat('masuk_gagal', 'Email atau kata sandi salah.', 401);
    }

    $tabel = $peran === 'talent' ? 'talents' : 'customers';
    $stmt = $pdo->prepare('SELECT * FROM ' . $tabel . ' WHERE id = ? LIMIT 1');
    $stmt->execute([$userId]);
    $akun = $stmt->fetch();

    if ($peran === 'talent' && (int) ($akun['is_approved'] ?? 0) !== 1) {
        api_galat('belum_disetujui', 'Akun talent kamu belum disetujui admin. Tunggu kabar dari kami ya.', 403);
    }

    $token = token_terbitkan(
        $pdo,
        $peran,
        $userId,
        perangkat_ringkas($_SERVER['HTTP_USER_AGENT'] ?? ''),
        (string) ($_SERVER['HTTP_X_TC_APP'] ?? '')
    );

    $push = api_teks('push_token');
    if ($push !== '') {
        $cari = $pdo->prepare('SELECT id FROM api_token WHERE token_hash = ? LIMIT 1');
        $cari->execute([token_sidik($token)]);
        $idToken = (int) $cari->fetchColumn();
        if ($idToken > 0) { token_simpan_push($pdo, $idToken, $push); }
    }

    security_log($pdo, 'api_masuk', $peran . ':' . $email, 'aplikasi');

    api_jawab([
        'token'  => $token,
        'peran'  => $peran,
        'profil' => $peran === 'talent' ? auth_profil_talent($akun) : auth_profil_customer($akun),
    ]);
}

/** POST /auth/daftar-customer */
function rute_auth_daftar_customer(): void
{
    api_rem('daftar', 10, 600);

    $nama  = api_teks('nama');
    $email = strtolower(api_teks('email'));
    $hp    = api_teks('hp');
    $sandi = (string) (api_masukan()['password'] ?? '');

    $wajibHp = !api_toko_appstore();
    if ($nama === '' || $email === '' || ($hp === '' && $wajibHp) || $sandi === '') {
        api_galat('isian_kurang', 'Nama, email, nomor HP, dan kata sandi wajib diisi.');
    }
    $setuju = api_teks('setuju') === '1';
    if (auth_wajib_setuju() && !$setuju) {
        api_galat('perlu_setuju', 'Centang dulu pernyataan 18 tahun ke atas dan persetujuan Syarat & Ketentuan serta Kebijakan Privasi.', 422);
    }

    $pdo = api_db();
    $hasil = auth_sesi_sementara(fn () => register_customer($pdo, $nama, $email, $hp, $sandi, $wajibHp));

    if (empty($hasil['success'])) {
        api_galat('daftar_gagal', $hasil['errors'][0] ?? 'Pendaftaran gagal.', 422, ['semua' => $hasil['errors'] ?? []]);
    }

    /* Langsung masuk setelah daftar. Menyuruh orang mengetik sandi yang baru
       saja mereka buat itu gesekan tanpa manfaat. */
    $cari = $pdo->prepare('SELECT * FROM customers WHERE email = ? LIMIT 1');
    $cari->execute([$email]);
    $akun = $cari->fetch();
    if (!$akun) { api_galat('daftar_gagal', 'Pendaftaran gagal. Coba lagi ya.', 500); }

    $token = token_terbitkan($pdo, 'customer', (int) $akun['id'], perangkat_ringkas($_SERVER['HTTP_USER_AGENT'] ?? ''), (string) ($_SERVER['HTTP_X_TC_APP'] ?? ''));
    if ($setuju) {
        auth_catat_setuju($pdo, $email, 'daftar email');
    }

    api_jawab([
        'token'  => $token,
        'peran'  => 'customer',
        'profil' => auth_profil_customer($akun),
    ], 201);
}

/**
 * POST /auth/sosial  {penyedia: google|facebook, token, peran, setuju, push_token}
 *
 * Masuk atau daftar dari tombol Google/Facebook di aplikasi.
 * - Akun baru belum boleh dibuat tanpa setuju=1: jawabannya galat
 *   "perlu_setuju" (422) dan tidak ada yang tersimpan. Aplikasi lalu
 *   menampilkan centang persetujuan dan mengirim ulang token yang sama.
 * - peran=talent hanya membuka akun talent yang emailnya sama dan sudah
 *   disetujui admin. Login sosial tidak pernah membuat akun talent.
 */
function rute_auth_sosial(): void
{
    api_rem('masuk_sosial', 20, 300);

    $penyedia = api_teks('penyedia');
    $tokenSosial = api_teks('token');
    $peran = api_teks('peran', 'customer');
    $setuju = api_teks('setuju') === '1';

    if (!in_array($penyedia, ['google', 'facebook', 'apple'], true)) {
        api_galat('penyedia_salah', 'Pilih masuk dengan Google, Facebook, atau Apple.');
    }
    if (!in_array($peran, ['customer', 'talent'], true)) {
        api_galat('peran_salah', 'Pilih dulu kamu masuk sebagai customer atau talent.');
    }

    $pdo = api_db();
    $nama = ['google' => 'Google', 'facebook' => 'Facebook', 'apple' => 'Apple'][$penyedia];
    $cek = match ($penyedia) {
        'google'   => google_periksa_id_token($pdo, $tokenSosial),
        'facebook' => facebook_periksa_token($pdo, $tokenSosial),
        'apple'    => apple_periksa_id_token($pdo, $tokenSosial, api_teks('nonce'), api_teks('nama')),
    };
    if (!$cek['ok']) {
        security_log($pdo, 'api_sosial_ditolak', $penyedia, (string) $cek['error']);
        api_galat('sosial_gagal', (string) $cek['error'], 401);
    }
    $p = $cek['profil'];
    $email = (string) $p['email'];

    /* Talent: hanya akun talent yang sudah ada dan disetujui. */
    if ($peran === 'talent') {
        $st = $pdo->prepare('SELECT * FROM talents WHERE email = ? LIMIT 1');
        $st->execute([$email]);
        $t = $st->fetch(PDO::FETCH_ASSOC);
        if (!$t) {
            api_galat('bukan_talent', 'Email ' . $nama . ' ini belum terdaftar sebagai talent. Pilih Customer, atau masuk pakai email talent kamu.', 404);
        }
        if ((int) ($t['is_approved'] ?? 0) !== 1) {
            api_galat('belum_disetujui', 'Akun talent kamu belum disetujui admin. Tunggu kabar dari kami ya.', 403);
        }
        $token = token_terbitkan($pdo, 'talent', (int) $t['id'], perangkat_ringkas($_SERVER['HTTP_USER_AGENT'] ?? ''), (string) ($_SERVER['HTTP_X_TC_APP'] ?? ''));
        auth_sosial_push($pdo, $token);
        security_log($pdo, 'api_masuk_' . $penyedia, 'talent:' . $email, 'aplikasi');
        api_jawab(['token' => $token, 'peran' => 'talent', 'profil' => auth_profil_talent($t), 'baru' => false, 'perlu_hp' => false]);
    }

    /* Customer */
    if ($penyedia === 'facebook') {
        facebook_siap($pdo);
    }
    if ($penyedia === 'apple') {
        apple_siap($pdo);
    }
    $kolom = ['google' => 'google_sub', 'facebook' => 'facebook_id', 'apple' => 'apple_sub'][$penyedia];
    $idPenyedia = $penyedia === 'facebook' ? (string) $p['fbid'] : (string) $p['sub'];
    if (sosial_akan_buat_baru($pdo, $kolom, $idPenyedia, $email) && !$setuju) {
        api_galat('perlu_setuju', 'Sebelum akunmu dibuat, centang dulu pernyataan 18 tahun ke atas dan persetujuan Syarat & Ketentuan serta Kebijakan Privasi.', 422);
    }

    $hasil = match ($penyedia) {
        'google'   => google_cocokkan_akun($pdo, $p),
        'facebook' => facebook_cocokkan_akun($pdo, $p),
        'apple'    => apple_cocokkan_akun($pdo, $p),
    };
    if (!$hasil['ok']) {
        security_log($pdo, 'api_sosial_ditolak', $penyedia . ':' . $email, (string) $hasil['error']);
        api_galat('sosial_gagal', (string) $hasil['error'], 403);
    }
    if (empty($hasil['customer_id'])) {
        api_galat('akun_talent', 'Email ini terdaftar sebagai talent. Pilih Talent di atas lalu masuk lagi.', 409);
    }

    $st = $pdo->prepare('SELECT * FROM customers WHERE id = ? LIMIT 1');
    $st->execute([(int) $hasil['customer_id']]);
    $akun = $st->fetch(PDO::FETCH_ASSOC);

    $token = token_terbitkan($pdo, 'customer', (int) $akun['id'], perangkat_ringkas($_SERVER['HTTP_USER_AGENT'] ?? ''), (string) ($_SERVER['HTTP_X_TC_APP'] ?? ''));
    auth_sosial_push($pdo, $token);
    if ($hasil['baru']) {
        auth_catat_setuju($pdo, $email, 'daftar ' . $penyedia);
    }
    security_log($pdo, 'api_masuk_' . $penyedia, 'customer:' . $email, (string) $hasil['cara']);

    api_jawab([
        'token'    => $token,
        'peran'    => 'customer',
        'profil'   => auth_profil_customer($akun),
        'baru'     => (bool) $hasil['baru'],
        /* App Store: nomor HP tidak diminta (data yang tidak wajib). */
        'perlu_hp' => (bool) $hasil['perlu_hp'] && !api_toko_appstore(),
    ], $hasil['baru'] ? 201 : 200);
}

/** Simpan token notifikasi perangkat yang baru masuk, kalau dikirim. */
function auth_sosial_push(PDO $pdo, string $token): void
{
    $push = api_teks('push_token');
    if ($push === '') { return; }
    $cari = $pdo->prepare('SELECT id FROM api_token WHERE token_hash = ? LIMIT 1');
    $cari->execute([token_sidik($token)]);
    $idToken = (int) $cari->fetchColumn();
    if ($idToken > 0) { token_simpan_push($pdo, $idToken, $push); }
}

/** GET /auth/saya */
function rute_auth_saya(): void
{
    $sesi = api_wajib_masuk();
    api_jawab([
        'peran'  => $sesi['peran'],
        'profil' => $sesi['peran'] === 'talent'
            ? auth_profil_talent($sesi['akun'])
            : auth_profil_customer($sesi['akun']),
        /* Menu Panel Admin untuk email pemilik, staf, dan HRD (18 Des 2026). */
        'panel_admin' => apl_panel_admin(api_db(), (string) ($sesi['akun']['email'] ?? '')),
    ]);
}

/** POST /auth/keluar */
function rute_auth_keluar(): void
{
    api_wajib_masuk();
    token_cabut(api_db(), token_dari_header());
    api_jawab(['keluar' => true]);
}

/**
 * POST /auth/push/tes  -> kirim notifikasi uji ke perangkat ini (14 Des 2026).
 * Membantu membedakan masalah server (token belum tersimpan, FCM menolak)
 * dari masalah HP (izin notifikasi, penghemat baterai).
 */
function rute_auth_push_tes(): void
{
    $sesi = api_wajib_masuk();
    api_rem('push_tes_' . (int) $sesi['token']['id'], 5, 600);
    $pdo = api_db();
    require_once __DIR__ . '/../includes/push.php';
    $token = (string) ($sesi['token']['push_token'] ?? '');
    if ($token === '') {
        $st = $pdo->prepare('SELECT push_token FROM api_token WHERE id = ?');
        $st->execute([(int) $sesi['token']['id']]);
        $token = (string) $st->fetchColumn();
    }
    $fcm = push_fcm_token($token);
    if ($fcm === null) {
        api_jawab(['token' => false, 'terkirim' => false, 'pesan' => 'HP ini belum terdaftar untuk notifikasi. Izinkan notifikasi lalu buka ulang aplikasi.']);
    }
    $ok = push_fcm_kirim($pdo, $fcm[0], 'Tes notifikasi TemanCerita', 'Notifikasi sudah sampai di HP ini.', ['jenis' => 'tes'], $fcm[1]);
    api_jawab([
        'token'    => true,
        'terkirim' => $ok,
        'pesan'    => $ok ? 'Server sudah mengirim. Kalau dalam 10 detik tidak muncul, masalahnya di pengaturan HP.' : 'Server gagal mengirim ke Firebase. Hubungi admin.',
    ]);
}

/** POST /auth/push  -> simpan atau hapus token notifikasi perangkat ini */
function rute_auth_push(): void
{
    $sesi = api_wajib_masuk();
    token_simpan_push(api_db(), (int) $sesi['token']['id'], api_teks('push_token'));
    api_jawab(['tersimpan' => true]);
}

/** POST /auth/ganti-sandi */
function rute_auth_ganti_sandi(): void
{
    api_rem('ganti_sandi', 10, 600);
    $sesi = api_wajib_masuk();
    $pdo  = api_db();

    $lama = (string) (api_masukan()['password_lama'] ?? '');
    $baru = (string) (api_masukan()['password_baru'] ?? '');

    if ($lama === '' || $baru === '') {
        api_galat('isian_kurang', 'Kata sandi lama dan baru wajib diisi.');
    }
    if (mb_strlen($baru) < 8) {
        api_galat('sandi_pendek', 'Kata sandi baru minimal 8 karakter.');
    }
    if (!password_verify($lama, (string) $sesi['akun']['password_hash'])) {
        api_galat('sandi_salah', 'Kata sandi lama tidak cocok.', 403);
    }

    $tabel = $sesi['peran'] === 'talent' ? 'talents' : 'customers';
    $pdo->prepare('UPDATE ' . $tabel . ' SET password_hash = ?, updated_at = NOW() WHERE id = ?')
        ->execute([password_hash($baru, PASSWORD_DEFAULT), (int) $sesi['akun']['id']]);

    /* Semua perangkat lain dikeluarkan. Kalau sandi diganti karena curiga
       akunnya dipakai orang lain, membiarkan token lama hidup membuat
       penggantian sandi jadi percuma. */
    token_cabut_semua($pdo, $sesi['peran'], (int) $sesi['akun']['id']);
    $token = token_terbitkan($pdo, $sesi['peran'], (int) $sesi['akun']['id'], perangkat_ringkas($_SERVER['HTTP_USER_AGENT'] ?? ''), (string) ($_SERVER['HTTP_X_TC_APP'] ?? ''));

    security_log($pdo, 'api_ganti_sandi', $sesi['peran'] . ':' . $sesi['akun']['email'], 'aplikasi');

    api_jawab(['token' => $token, 'perangkat_lain_dikeluarkan' => true]);
}

/** POST /auth/lupa-sandi -> kirim kode ke email */
function rute_auth_lupa_sandi(): void
{
    api_rem('lupa_sandi', 6, 900);

    $peran = api_teks('peran');
    $email = strtolower(api_teks('email'));
    if (!in_array($peran, ['customer', 'talent'], true) || $email === '') {
        api_galat('isian_kurang', 'Pilih peran dan isi email kamu.');
    }

    $pdo   = api_db();
    $tabel = $peran === 'talent' ? 'talents' : 'customers';
    $stmt  = $pdo->prepare('SELECT id, name, email FROM ' . $tabel . ' WHERE email = ? LIMIT 1');
    $stmt->execute([$email]);
    $akun = $stmt->fetch();

    /* Jawaban selalu sama, ada atau tidak ada akunnya. Kalau dibedakan,
       siapa pun bisa memakai endpoint ini untuk mengecek email mana yang
       terdaftar di TemanCerita, dan itu data yang tidak boleh bocor. */
    if ($akun) {
        /* Kegagalan kirim email tidak boleh mengubah jawaban. Kalau gagal
           kirim membuat endpoint ini balas 500 sementara email asing balas
           200, maka selisih itu sendiri sudah membocorkan email mana yang
           terdaftar, persis yang mau dihindari. */
        try {
            otp_send($pdo, $peran, (int) $akun['id'], (string) $akun['email'], (string) $akun['name'], 'reset');
        } catch (Throwable $e) {
            error_log('[api lupa-sandi] ' . $e->getMessage());
        }
    }

    api_jawab([
        'terkirim' => true,
        'pesan'    => 'Kalau email itu terdaftar, kode reset sudah kami kirim. Cek kotak masuk dan folder spam ya.',
    ]);
}

/** POST /auth/reset-sandi -> pakai kode dari email */
function rute_auth_reset_sandi(): void
{
    api_rem('reset_sandi', 10, 900);

    $peran = api_teks('peran');
    $email = strtolower(api_teks('email'));
    $kode  = api_teks('kode');
    $baru  = (string) (api_masukan()['password_baru'] ?? '');

    if (!in_array($peran, ['customer', 'talent'], true) || $email === '' || $kode === '' || $baru === '') {
        api_galat('isian_kurang', 'Email, kode, dan kata sandi baru wajib diisi.');
    }
    if (mb_strlen($baru) < 8) {
        api_galat('sandi_pendek', 'Kata sandi baru minimal 8 karakter.');
    }

    $pdo  = api_db();
    $cek  = otp_verify($pdo, $email, 'reset', $kode);
    if (empty($cek['success'])) {
        api_galat('kode_salah', $cek['errors'][0] ?? 'Kode tidak cocok atau sudah kedaluwarsa.', 422);
    }

    $tabel = $peran === 'talent' ? 'talents' : 'customers';
    $stmt  = $pdo->prepare('SELECT id FROM ' . $tabel . ' WHERE email = ? LIMIT 1');
    $stmt->execute([$email]);
    $id = (int) $stmt->fetchColumn();
    if ($id <= 0) {
        api_galat('kode_salah', 'Kode tidak cocok atau sudah kedaluwarsa.', 422);
    }

    $pdo->prepare('UPDATE ' . $tabel . ' SET password_hash = ?, updated_at = NOW() WHERE id = ?')
        ->execute([password_hash($baru, PASSWORD_DEFAULT), $id]);
    token_cabut_semua($pdo, $peran, $id);

    security_log($pdo, 'api_reset_sandi', $peran . ':' . $email, 'aplikasi');
    api_jawab(['berhasil' => true]);
}
