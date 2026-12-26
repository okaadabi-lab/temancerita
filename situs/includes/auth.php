<?php
/**
 * TemanCerita - Autentikasi Customer & Talent
 *
 * Butuh: includes/db.php, includes/functions.php sudah di-require,
 * dan session sudah dimulai (dilakukan oleh includes/config.php).
 */

require_once __DIR__ . '/pendaftaran.php';

const MAX_LOGIN_ATTEMPTS = 8;
const LOGIN_ATTEMPT_WINDOW_SECONDS = 600; // 10 menit

/**
 * session_regenerate_id() melempar warning kalau tidak ada session aktif
 * (mis. saat unit test memanipulasi $_SESSION langsung tanpa session_start()
 * sungguhan). Di alur HTTP normal, includes/config.php sudah memanggil
 * session_start() lebih dulu sehingga regenerate berjalan seperti biasa.
 */
function safe_regenerate_session_id(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_regenerate_id(true);
    }
}

// ── RATE LIMITING SEDERHANA ───────────────────────────────────

/*
 * Catatan: attempted_at selalu ditulis & dibaca dalam UTC secara eksplisit
 * (gmdate), TIDAK mengandalkan DEFAULT CURRENT_TIMESTAMP milik database
 * ataupun date_default_timezone_set() PHP. Kalau dicampur (mis. MySQL
 * server memakai UTC tapi PHP memakai Asia/Jakarta), perbandingan waktu
 * bisa meleset berjam-jam dan rate-limiting jadi tidak pernah aktif.
 */

function too_many_attempts(PDO $pdo, string $identifier): bool
{
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) AS c FROM login_attempts WHERE identifier = ? AND attempted_at > ?'
    );
    $since = gmdate('Y-m-d H:i:s', time() - LOGIN_ATTEMPT_WINDOW_SECONDS);
    $stmt->execute([$identifier, $since]);
    $row = $stmt->fetch();
    return ((int) $row['c']) >= MAX_LOGIN_ATTEMPTS;
}

function record_login_attempt(PDO $pdo, string $identifier): void
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    $stmt = $pdo->prepare('INSERT INTO login_attempts (identifier, ip_address, attempted_at) VALUES (?, ?, ?)');
    $stmt->execute([$identifier, $ip, date('Y-m-d H:i:s')]);
}

function clear_login_attempts(PDO $pdo, string $identifier): void
{
    $stmt = $pdo->prepare('DELETE FROM login_attempts WHERE identifier = ?');
    $stmt->execute([$identifier]);
}

// ── CUSTOMER ──────────────────────────────────────────────────

/**
 * @return array{success: bool, errors: string[]}
 */
function register_customer(PDO $pdo, string $name, string $email, string $phone, string $password, bool $wajibHp = true): array
{
    $errors = [];
    $name = sanitize_text($name);
    $email = strtolower(trim($email));
    $phoneNorm = normalize_id_phone($phone);

    if ($name === '' || mb_strlen($name) < 3) {
        $errors[] = 'Nama lengkap minimal 3 karakter.';
    }
    if (!validate_email($email)) {
        $errors[] = 'Format email tidak valid.';
    }
    if ($phoneNorm === null && !$wajibHp && trim($phone) === '') {
        $phoneNorm = '';   // versi App Store: nomor HP tidak diminta
    }
    if ($phoneNorm === null) {
        $errors[] = 'Nomor WhatsApp tidak valid. Gunakan format 08xxxxxxxxxx.';
    }
    if (!validate_password($password)) {
        $errors[] = 'Password minimal 8 karakter.';
    }

    if ($errors) {
        return ['success' => false, 'errors' => $errors];
    }

    /* Orang yang pernah memesan sebagai tamu dengan email ini sudah punya baris
       di tabel customers, tapi tanpa sandi sehingga tidak bisa masuk. Kalau dia
       mendaftar sekarang, barisnya dinaikkan jadi akun penuh, bukan dibuatkan
       baris baru. Riwayat pesanannya ikut terbawa.

       Pencocokannya lewat email, bukan nomor HP. Email diverifikasi lewat kode
       OTP, nomor HP tidak, jadi mencocokkan lewat nomor akan membuka celah
       orang mengaku-aku riwayat pesanan orang lain. */
    $tamuLama = tamu_baris_untuk_email($pdo, $email);

    if ($tamuLama === null) {
        // Gerbang tunggal: email kembar, nomor kembar, dan blokir seleksi diperiksa
        // di satu tempat supaya aturannya tidak berbeda antar halaman.
        $gerbang = daftar_boleh($pdo, 'customer', $email, $phoneNorm);
        if (!$gerbang['boleh']) {
            return ['success' => false, 'errors' => [$gerbang['pesan']]];
        }
    } else {
        $blokir = blokir_cek($pdo, $email, $phoneNorm);
        if ($blokir !== null && $blokir['tingkat'] === 'permanen') {
            return ['success' => false, 'errors' => ['Pendaftaran dengan data ini tidak bisa kami proses. Kalau menurutmu ini keliru, hubungi kami lewat WhatsApp customer service.']];
        }
        $gerbang = ['tandai' => false];
    }

    $hash = password_hash($password, PASSWORD_BCRYPT);

    if ($tamuLama !== null) {
        $stmt = $pdo->prepare(
            'UPDATE customers SET name = ?, email = ?, email_norm = ?, phone = ?, password_hash = ?, tamu = 0, hp_kembar = 0 WHERE id = ?'
        );
        $stmt->execute([$name, $email, daftar_norm_email($email), $phoneNorm, $hash, (int) $tamuLama['id']]);

        return ['success' => true, 'errors' => [], 'naik_dari_tamu' => true];
    }

    $stmt = $pdo->prepare(
        'INSERT INTO customers (name, email, email_norm, phone, password_hash, hp_kembar) VALUES (?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([$name, $email, daftar_norm_email($email), $phoneNorm, $hash, $gerbang['tandai'] ? 1 : 0]);

    return ['success' => true, 'errors' => []];
}

/**
 * @return array{success: bool, errors: string[]}
 */
function authenticate_customer(PDO $pdo, string $email, string $password): array
{
    $email = strtolower(trim($email));
    $identifier = 'customer:' . $email;

    if (too_many_attempts($pdo, $identifier)) {
        return ['success' => false, 'errors' => ['Terlalu banyak percobaan login. Coba lagi dalam beberapa menit.']];
    }

    $stmt = $pdo->prepare('SELECT * FROM customers WHERE email = ?');
    $stmt->execute([$email]);
    $customer = $stmt->fetch();

    /* Baris tamu tidak punya sandi yang bisa dipakai, jadi tidak pernah lolos
       password_verify(). Pemeriksaan tamu ditulis tegas supaya niatnya terbaca
       dan supaya pesannya bisa mengarahkan dia mendaftar, bukan sekadar
       "password salah" yang membingungkan. */
    if ($customer && (int) ($customer['tamu'] ?? 0) === 1) {
        record_login_attempt($pdo, $identifier);
        return ['success' => false, 'errors' => ['Email ini baru dipakai memesan sebagai tamu, belum punya sandi. Daftar dulu memakai email yang sama, riwayat pesananmu ikut terbawa.']];
    }

    if (!$customer || !password_verify($password, (string) $customer['password_hash'])) {
        record_login_attempt($pdo, $identifier);
        return ['success' => false, 'errors' => ['Email atau password salah.']];
    }

    clear_login_attempts($pdo, $identifier);

    safe_regenerate_session_id();
    unset($_SESSION['talent_id']); // pastikan tidak nyampur sesi talent
    $_SESSION['customer_id'] = (int) $customer['id'];

    return ['success' => true, 'errors' => []];
}

function current_customer(PDO $pdo): ?array
{
    if (empty($_SESSION['customer_id'])) {
        return null;
    }
    $stmt = $pdo->prepare('SELECT * FROM customers WHERE id = ?');
    $stmt->execute([$_SESSION['customer_id']]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function require_customer_login(): void
{
    if (empty($_SESSION['customer_id'])) {
        flash_set('error', 'Silakan login terlebih dahulu.');
        redirect('masuk.php');
    }
    require_once __DIR__ . '/security.php';
    /* Diam 3 hari atau total 30 hari, sesi diputus. */
    if (!session_guard(259200, 2592000, 'cust_sesi')) {
        logout_customer();
        flash_set('error', 'Sesi kamu sudah berakhir. Silakan masuk lagi.');
        redirect('masuk.php');
    }
}

function logout_customer(): void
{
    unset($_SESSION['customer_id']);
    safe_regenerate_session_id();
}

/** @return array{success: bool, errors: string[]} */
function update_customer_profile(PDO $pdo, int $customerId, string $name, string $phone): array
{
    $errors = [];
    $name = sanitize_text($name);
    $phoneNorm = normalize_id_phone($phone);

    if ($name === '' || mb_strlen($name) < 3) {
        $errors[] = 'Nama lengkap minimal 3 karakter.';
    }
    if ($phoneNorm === null) {
        $errors[] = 'Nomor WhatsApp tidak valid.';
    }
    if ($errors) {
        return ['success' => false, 'errors' => $errors];
    }

    $stmt = $pdo->prepare('UPDATE customers SET name = ?, phone = ? WHERE id = ?');
    $stmt->execute([$name, $phoneNorm, $customerId]);
    return ['success' => true, 'errors' => []];
}

/** @return array{success: bool, errors: string[]} */
function update_customer_password(PDO $pdo, int $customerId, string $currentPassword, string $newPassword, string $confirmPassword): array
{
    $stmt = $pdo->prepare('SELECT password_hash FROM customers WHERE id = ?');
    $stmt->execute([$customerId]);
    $row = $stmt->fetch();

    if (!$row || !password_verify($currentPassword, $row['password_hash'])) {
        return ['success' => false, 'errors' => ['Password saat ini salah.']];
    }
    if (!validate_password($newPassword)) {
        return ['success' => false, 'errors' => ['Password baru minimal 8 karakter.']];
    }
    if ($newPassword !== $confirmPassword) {
        return ['success' => false, 'errors' => ['Konfirmasi password baru tidak sama.']];
    }

    $hash = password_hash($newPassword, PASSWORD_BCRYPT);
    $stmt = $pdo->prepare('UPDATE customers SET password_hash = ? WHERE id = ?');
    $stmt->execute([$hash, $customerId]);
    return ['success' => true, 'errors' => []];
}

// ── TALENT ────────────────────────────────────────────────────

/**
 * @param array{name:string,email:string,phone:string,password:string,age:string,gender:string,city:string,minat:string,hobbies:string,bio:string,rate_per_hour:string} $data
 * @return array{success: bool, errors: string[]}
 */
function register_talent(PDO $pdo, array $data, ?string $photoPath): array
{
    $errors = [];
    $name = sanitize_text($data['name'] ?? '');
    $email = strtolower(trim($data['email'] ?? ''));
    $phoneNorm = normalize_id_phone($data['phone'] ?? '');
    $password = $data['password'] ?? '';
    $age = (int) ($data['age'] ?? 0);
    $gender = trim($data['gender'] ?? '');
    $city = sanitize_text($data['city'] ?? '');
    $minat = trim($data['minat'] ?? '');
    $hobbies = sanitize_text($data['hobbies'] ?? '');
    $bio = sanitize_text($data['bio'] ?? '');
    $rateRaw = trim((string) ($data['rate_per_hour'] ?? ''));
    $appliedService = trim((string) ($data['applied_service'] ?? 'online'));
    if (!in_array($appliedService, ['online', 'both'], true)) {
        $appliedService = 'online';
    }

    if ($name === '' || mb_strlen($name) < 3) {
        $errors[] = 'Nama lengkap minimal 3 karakter.';
    }
    if (!validate_email($email)) {
        $errors[] = 'Format email tidak valid.';
    }
    if ($phoneNorm === null) {
        $errors[] = 'Nomor WhatsApp tidak valid. Gunakan format 08xxxxxxxxxx.';
    }
    if (!validate_password($password)) {
        $errors[] = 'Password minimal 8 karakter.';
    }
    if ($age < 18 || $age > 60) {
        $errors[] = 'Umur harus antara 18-60 tahun.';
    }
    if (!array_key_exists($gender, GENDER_LABELS)) {
        $errors[] = 'Pilih jenis kelamin (Perempuan/Laki-laki).';
    }
    if ($city === '') {
        $errors[] = 'Kota wajib diisi.';
    }
    if (!array_key_exists($minat, MINAT_LABELS)) {
        $errors[] = 'Pilih minat utama yang valid.';
    }
    if ($hobbies === '') {
        $errors[] = 'Hobi & kesukaan wajib diisi.';
    }
    if (mb_strlen($bio) < 10) {
        $errors[] = 'Ceritakan dirimu minimal 10 karakter.';
    }
    if (!validate_rate_input($rateRaw)) {
        $errors[] = 'Rate harus berupa angka bulat (tanpa titik, koma, atau huruf) dan minimal ' . format_rupiah(MIN_RATE_PER_HOUR) . '/jam.';
    }

    if ($errors) {
        return ['success' => false, 'errors' => $errors];
    }

    // Talent diperiksa lebih ketat daripada customer: nomor WhatsApp ikut dijaga,
    // dan yang pernah ditolak seleksi dicegah mendaftar ulang dengan email baru.
    $gerbang = daftar_boleh($pdo, 'talent', $email, $phoneNorm);
    if (!$gerbang['boleh']) {
        return ['success' => false, 'errors' => [$gerbang['pesan']]];
    }

    $hash = password_hash($password, PASSWORD_BCRYPT);
    $stmt = $pdo->prepare(
        'INSERT INTO talents (name, email, email_norm, phone, password_hash, age, gender, city, minat, hobbies, bio, rate_per_hour, photo_path, is_approved, is_active, applied_service, screening_status)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, 0, ?, \'baru\')'
    );
    $stmt->execute([$name, $email, daftar_norm_email($email), $phoneNorm, $hash, $age, $gender, $city, $minat, $hobbies, $bio, (int) $rateRaw, $photoPath, $appliedService]);

    return ['success' => true, 'errors' => []];
}

/**
 * @return array{success: bool, errors: string[]}
 */
function authenticate_talent(PDO $pdo, string $email, string $password): array
{
    $email = strtolower(trim($email));
    $identifier = 'talent:' . $email;

    if (too_many_attempts($pdo, $identifier)) {
        return ['success' => false, 'errors' => ['Terlalu banyak percobaan login. Coba lagi dalam beberapa menit.']];
    }

    $stmt = $pdo->prepare('SELECT * FROM talents WHERE email = ?');
    $stmt->execute([$email]);
    $talent = $stmt->fetch();

    if (!$talent || !password_verify($password, $talent['password_hash'])) {
        record_login_attempt($pdo, $identifier);
        return ['success' => false, 'errors' => ['Email atau password salah.']];
    }

    clear_login_attempts($pdo, $identifier);

    safe_regenerate_session_id();
    unset($_SESSION['customer_id']); // pastikan tidak nyampur sesi customer
    $_SESSION['talent_id'] = (int) $talent['id'];

    return ['success' => true, 'errors' => []];
}

function current_talent(PDO $pdo): ?array
{
    if (empty($_SESSION['talent_id'])) {
        return null;
    }
    $stmt = $pdo->prepare('SELECT * FROM talents WHERE id = ?');
    $stmt->execute([$_SESSION['talent_id']]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function require_talent_login(): void
{
    if (empty($_SESSION['talent_id'])) {
        flash_set('error', 'Silakan login terlebih dahulu.');
        redirect('masuk.php');
    }
    require_once __DIR__ . '/security.php';
    /* Diam 3 hari atau total 30 hari, sesi diputus. */
    if (!session_guard(259200, 2592000, 'talent_sesi')) {
        logout_talent();
        flash_set('error', 'Sesi kamu sudah berakhir. Silakan masuk lagi.');
        redirect('masuk.php');
    }
}

function logout_talent(): void
{
    unset($_SESSION['talent_id']);
    safe_regenerate_session_id();
}

/** @return array{success: bool, errors: string[]} */
function update_talent_profile(PDO $pdo, int $talentId, array $data, ?string $newPhotoPath): array
{
    $errors = [];
    $name = sanitize_text($data['name'] ?? '');
    $phoneNorm = normalize_id_phone($data['phone'] ?? '');
    $age = (int) ($data['age'] ?? 0);
    $gender = trim($data['gender'] ?? '');
    $city = sanitize_text($data['city'] ?? '');
    $minat = trim($data['minat'] ?? '');
    $hobbies = sanitize_text($data['hobbies'] ?? '');
    $bio = sanitize_text($data['bio'] ?? '');
    $rateRaw = trim((string) ($data['rate_per_hour'] ?? ''));

    if ($name === '' || mb_strlen($name) < 3) {
        $errors[] = 'Nama lengkap minimal 3 karakter.';
    }
    if ($phoneNorm === null) {
        $errors[] = 'Nomor WhatsApp tidak valid.';
    }
    if ($age < 18 || $age > 60) {
        $errors[] = 'Umur harus antara 18-60 tahun.';
    }
    if (!array_key_exists($gender, GENDER_LABELS)) {
        $errors[] = 'Pilih jenis kelamin (Perempuan/Laki-laki).';
    }
    if ($city === '') {
        $errors[] = 'Kota wajib diisi.';
    }
    if (!array_key_exists($minat, MINAT_LABELS)) {
        $errors[] = 'Pilih minat utama yang valid.';
    }
    if ($hobbies === '') {
        $errors[] = 'Hobi & kesukaan wajib diisi.';
    }
    if (mb_strlen($bio) < 10) {
        $errors[] = 'Bio minimal 10 karakter.';
    }
    if (!validate_rate_input($rateRaw)) {
        $errors[] = 'Rate harus berupa angka bulat (tanpa titik, koma, atau huruf) dan minimal ' . format_rupiah(MIN_RATE_PER_HOUR) . '/jam.';
    }

    if ($errors) {
        return ['success' => false, 'errors' => $errors];
    }

    $rate = (int) $rateRaw;

    if ($newPhotoPath !== null) {
        $stmt = $pdo->prepare(
            'UPDATE talents SET name=?, phone=?, age=?, gender=?, city=?, minat=?, hobbies=?, bio=?, rate_per_hour=?, photo_path=? WHERE id=?'
        );
        $stmt->execute([$name, $phoneNorm, $age, $gender, $city, $minat, $hobbies, $bio, $rate, $newPhotoPath, $talentId]);
    } else {
        $stmt = $pdo->prepare(
            'UPDATE talents SET name=?, phone=?, age=?, gender=?, city=?, minat=?, hobbies=?, bio=?, rate_per_hour=? WHERE id=?'
        );
        $stmt->execute([$name, $phoneNorm, $age, $gender, $city, $minat, $hobbies, $bio, $rate, $talentId]);
    }

    return ['success' => true, 'errors' => []];
}

/** @return array{success: bool, errors: string[]} */
function update_talent_password(PDO $pdo, int $talentId, string $currentPassword, string $newPassword, string $confirmPassword): array
{
    $stmt = $pdo->prepare('SELECT password_hash FROM talents WHERE id = ?');
    $stmt->execute([$talentId]);
    $row = $stmt->fetch();

    if (!$row || !password_verify($currentPassword, $row['password_hash'])) {
        return ['success' => false, 'errors' => ['Password saat ini salah.']];
    }
    if (!validate_password($newPassword)) {
        return ['success' => false, 'errors' => ['Password baru minimal 8 karakter.']];
    }
    if ($newPassword !== $confirmPassword) {
        return ['success' => false, 'errors' => ['Konfirmasi password baru tidak sama.']];
    }

    $hash = password_hash($newPassword, PASSWORD_BCRYPT);
    $stmt = $pdo->prepare('UPDATE talents SET password_hash = ? WHERE id = ?');
    $stmt->execute([$hash, $talentId]);
    return ['success' => true, 'errors' => []];
}

function set_talent_active(PDO $pdo, int $talentId, bool $active): void
{
    $stmt = $pdo->prepare('UPDATE talents SET is_active = ? WHERE id = ?');
    $stmt->execute([$active ? 1 : 0, $talentId]);
}

// ── ADMIN ─────────────────────────────────────────────────────

function authenticate_admin(string $username, string $password, ?PDO $pdo = null): bool
{
    require_once __DIR__ . '/admin.php';

    /* Jalur utama: akun per orang di tabel admin_users. */
    if ($pdo !== null) {
        $akun = admin_cari_akun($pdo, $username, $password);
        if ($akun !== null) {
            safe_regenerate_session_id();
            $_SESSION['is_admin'] = true;
            $_SESSION['admin_id'] = (int) $akun['id'];
            $_SESSION['admin_nama'] = (string) $akun['username'];
            $_SESSION['admin_nama_lengkap'] = (string) $akun['nama'];
            $_SESSION['admin_peran'] = (string) $akun['peran'];
            $_SESSION['admin_harus_ganti'] = (int) $akun['harus_ganti'] === 1;
            admin_catat_masuk($pdo, (int) $akun['id']);
            return true;
        }
        /* Kalau username itu ada di tabel tapi sandinya salah, jangan jatuh ke
           akun config, supaya sandi lama bersama tidak bisa dipakai atas nama orang lain. */
        if (admin_tabel_ada($pdo)) {
            $st = $pdo->prepare('SELECT COUNT(*) FROM admin_users WHERE username = ?');
            $st->execute([strtolower(trim($username))]);
            if ((int) $st->fetchColumn() > 0) {
                return false;
            }
            /* Kalau sudah ada akun pemilik di tabel, akun config dinonaktifkan. */
            if ((int) $pdo->query("SELECT COUNT(*) FROM admin_users WHERE peran = 'pemilik' AND aktif = 1")->fetchColumn() > 0) {
                password_verify($password, ADMIN_PASSWORD_HASH);
                return false;
            }
        }
    }

    /* Cadangan: akun dari config.php, hanya selama tabel belum berisi pemilik. */
    if (!hash_equals(ADMIN_USERNAME, $username)) {
        password_verify($password, ADMIN_PASSWORD_HASH);
        return false;
    }
    if (!password_verify($password, ADMIN_PASSWORD_HASH)) {
        return false;
    }
    safe_regenerate_session_id();
    $_SESSION['is_admin'] = true;
    $_SESSION['admin_id'] = 0;
    $_SESSION['admin_nama'] = ADMIN_USERNAME;
    $_SESSION['admin_nama_lengkap'] = 'Pemilik';
    $_SESSION['admin_peran'] = 'pemilik';
    $_SESSION['admin_harus_ganti'] = false;
    return true;
}

function require_admin_login(): void
{
    /* Gerbang peran (admin_halaman_boleh) ada di admin.php. Dimuat di sini
       supaya halaman yang lupa memuatnya tetap ikut dibatasi. */
    require_once __DIR__ . '/admin.php';
    admin_catat_lambat();
    /* Alamat dengan ekor seperti /admin/talent-aktif.php/admin/... tetap
       membuka halaman PHP-nya, tapi semua tautan relatif di menu jadi salah
       arah. Arahkan ke alamat yang bersih. */
    $ekor = (string) ($_SERVER['PATH_INFO'] ?? '');
    if ($ekor !== '' && $ekor !== '/' && strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'GET') {
        $skrip = (string) ($_SERVER['SCRIPT_NAME'] ?? '');
        if ($skrip !== '' && str_starts_with($skrip, '/')) {
            $qs = (string) ($_SERVER['QUERY_STRING'] ?? '');
            redirect($skrip . ($qs !== '' ? '?' . $qs : ''));
        }
    }
    if (empty($_SESSION['is_admin'])) {
        redirect('login.php');
    }
    require_once __DIR__ . '/security.php';
    /* Sesi admin: diam 60 menit atau total 8 jam, dipaksa keluar. */
    if (!session_guard(3600, 28800, 'admin_sesi')) {
        logout_admin();
        redirect('login.php');
    }
    /* Sesi yang berpindah perangkat atau jaringan lain ditolak. */
    if (isset($_SESSION['admin_sidik']) && !hash_equals($_SESSION['admin_sidik'], session_fingerprint())) {
        logout_admin();
        redirect('login.php');
    }
    /* Akun yang dinonaktifkan atau dihapus pemilik langsung terlempar, tidak
       menunggu sesinya habis sendiri. */
    if (!empty($_SESSION['admin_id'])) {
        try {
            $pdoCek = temancerita_db();
            $stCek = $pdoCek->prepare('SELECT aktif, harus_ganti, peran FROM admin_users WHERE id = ?');
            $stCek->execute([(int) $_SESSION['admin_id']]);
            $akunCek = $stCek->fetch(PDO::FETCH_ASSOC);
            if (!$akunCek || (int) $akunCek['aktif'] !== 1) {
                logout_admin();
                redirect('login.php');
            }
            $_SESSION['admin_harus_ganti'] = (int) $akunCek['harus_ganti'] === 1;
            $_SESSION['admin_peran'] = (string) $akunCek['peran'];
        } catch (Throwable $e) {
            /* kalau tabelnya bermasalah, jangan mengunci semua orang */
        }
    }
    /* Peran terbatas (HRD: rekrutmen, Admin order: alur order) hanya boleh
       membuka halamannya sendiri. Halaman lain dialihkan ke halaman awalnya.
       Lihat ADMIN_PERAN_TERBATAS di includes/admin.php. */
    if (function_exists('admin_halaman_boleh')
        && !admin_halaman_boleh(basename((string) ($_SERVER['SCRIPT_NAME'] ?? '')))) {
        if (admin_adalah_hrd()) {
            flash_set('error', 'Akun HRD hanya bisa membuka halaman rekrutmen.');
            redirect(admin_halaman_awal());
        }
        /* Peran lain (Admin order): fitur di luar perannya dianggap tidak
           ada. Tidak dialihkan ke mana pun, cukup halaman "tidak tersedia"
           tanpa isi apa pun dari halaman yang diminta. */
        admin_halaman_tidak_tersedia();
    }
    /* Akun baru atau yang sandinya baru direset wajib ganti sandi dulu. */
    if (!empty($_SESSION['admin_harus_ganti']) && basename((string) ($_SERVER['SCRIPT_NAME'] ?? '')) !== 'akun.php' && basename((string) ($_SERVER['SCRIPT_NAME'] ?? '')) !== 'logout.php') {
        redirect('akun.php?wajib=1');
    }
    /* Halaman yang hanya dibaca (GET) tidak perlu memegang kunci sesi sampai
       selesai dirender. Dilepas di sini supaya tab admin lain tidak antre
       menunggu halaman ini. Lihat sesi_lepas_kunci() di functions.php. */
    $metode = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    if (($metode === 'GET' || $metode === 'HEAD') && !defined('TC_SESI_TETAP')) {
        sesi_lepas_kunci();
        if ($metode === 'GET' && PHP_SAPI !== 'cli' && !defined('TC_UJI_HTTP') && ob_get_level() <= 1) {
            ob_start('admin_rapatkan_html');
        }
    } elseif ($metode === 'POST') {
        admin_nav_hitung_buang();
    }
}

/**
 * Catat halaman admin yang lambat ke cron/lambat.log: kapan, halaman apa,
 * berapa lama, berapa memori. Supaya kalau admin panel terasa berat lagi,
 * ada angka yang bisa dibaca, bukan tebakan. Hanya yang lebih dari
 * ADMIN_LAMBAT_DETIK yang dicatat, dan berkasnya dipangkas kalau membesar.
 */
const ADMIN_LAMBAT_DETIK = 2.0;

function admin_catat_lambat(): void
{
    static $sudah = false;
    if ($sudah || PHP_SAPI === 'cli') {
        return;
    }
    $sudah = true;
    $mulai = (float) ($_SERVER['REQUEST_TIME_FLOAT'] ?? microtime(true));
    $GLOBALS['__tc_waktu']['masuk'] = microtime(true) - $mulai;
    register_shutdown_function(static function () use ($mulai): void {
        $lama = microtime(true) - $mulai;
        /* Ringkasan waktu server di akhir halaman admin (komentar HTML, tidak
           tampil). Gunanya membedakan "servernya lambat" dari "internetnya
           lambat" tanpa alat tambahan: buka sumber halaman, lihat baris
           terakhir. Hanya untuk halaman HTML yang dibuka admin. */
        $header = headers_list();
        $jenis = preg_grep('/^content-type:/i', $header);
        $halamanHtml = !$jenis || stripos(implode(' ', $jenis), 'text/html') !== false;
        if (!empty($_SESSION['is_admin']) && $halamanHtml && !preg_grep('/^location:/i', $header)
            && strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'GET') {
            $w = $GLOBALS['__tc_waktu'] ?? [];
            echo "\n<!-- waktu-server " . (int) round($lama * 1000) . 'ms'
                . ' masuk=' . (int) round(($w['masuk'] ?? 0) * 1000) . 'ms'
                . (isset($w['menu']) ? ' menu=' . (int) round($w['menu'] * 1000) . 'ms' : '')
                . ' mem=' . round(memory_get_peak_usage(true) / 1048576, 1) . 'MB -->';
        }
        if ($lama < ADMIN_LAMBAT_DETIK) {
            return;
        }
        $berkas = dirname(__DIR__) . '/cron/lambat.log';
        if (@filesize($berkas) > 512 * 1024) {
            @rename($berkas, $berkas . '.1');
        }
        $jalur = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
        $baris = date('Y-m-d H:i:s') . ' ' . str_pad((string) ($_SERVER['REQUEST_METHOD'] ?? '-'), 4)
            . ' ' . number_format($lama, 2) . 's mem=' . round(memory_get_peak_usage(true) / 1048576, 1) . 'MB '
            . preg_replace('/[^A-Za-z0-9_\/.\-]/', '', $jalur) . "\n";
        @file_put_contents($berkas, $baris, FILE_APPEND | LOCK_EX);
    });
}

/** Halaman pengganti untuk fitur yang tidak ada di peran admin ini. Berhenti di sini. */
function admin_halaman_tidak_tersedia(): void
{
    http_response_code(404);
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    $awal = function_exists('admin_halaman_awal') ? admin_halaman_awal() : 'order.php';
    echo '<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<meta name="robots" content="noindex"><title>Tidak tersedia | Admin TemanCerita</title>'
        . '<style>body{margin:0;font-family:system-ui,sans-serif;background:#F4F6FC;color:#1F2A44;display:flex;min-height:100vh;align-items:center;justify-content:center;padding:20px}'
        . '.k{background:#fff;border:1px solid #E5E9F5;border-radius:16px;padding:28px 26px;max-width:380px;text-align:center}'
        . 'h1{font-size:19px;margin:0 0 8px}p{color:#6B7A99;font-size:14px;line-height:1.6;margin:0 0 18px}'
        . 'a{display:inline-block;background:#0F2D8A;color:#fff;text-decoration:none;padding:10px 18px;border-radius:10px;font-weight:600;font-size:14px}</style></head>'
        . '<body><div class="k"><h1>Halaman tidak tersedia</h1><p>Fitur ini tidak ada di akunmu.</p>'
        . '<a href="' . htmlspecialchars($awal, ENT_QUOTES, 'UTF-8') . '">Buka Order</a></div></body></html>';
    exit;
}

function logout_admin(): void
{
    sesi_buka_lagi();
    unset($_SESSION['is_admin'], $_SESSION['admin_id'], $_SESSION['admin_nama'], $_SESSION['admin_nama_lengkap'], $_SESSION['admin_peran'], $_SESSION['admin_harus_ganti']);
    safe_regenerate_session_id();
}

function set_talent_approved(PDO $pdo, int $talentId, bool $approved): void
{
    $stmt = $pdo->prepare('UPDATE talents SET is_approved = ? WHERE id = ?');
    $stmt->execute([$approved ? 1 : 0, $talentId]);
}

/** Cek apakah talent sudah punya riwayat order atau rating. */
function talent_has_history(PDO $pdo, int $talentId): bool
{
    $stmt = $pdo->prepare("SELECT (SELECT COUNT(*) FROM orders WHERE talent_id = ?) + (SELECT COUNT(*) FROM ratings WHERE talent_id = ?) AS n");
    $stmt->execute([$talentId, $talentId]);
    $row = $stmt->fetch();
    return (int) ($row['n'] ?? 0) > 0;
}

function delete_talent(PDO $pdo, int $talentId): void
{
    $stmt = $pdo->prepare('SELECT photo_path FROM talents WHERE id = ?');
    $stmt->execute([$talentId]);
    $row = $stmt->fetch();
    if ($row && !empty($row['photo_path'])) {
        $full = rtrim(UPLOAD_DIR, '/') . '/' . basename($row['photo_path']);
        if (is_file($full)) {
            @unlink($full);
        }
    }
    $stmt = $pdo->prepare('DELETE FROM talents WHERE id = ?');
    $stmt->execute([$talentId]);
}

// ── MASUK SATU PINTU ──────────────────────────────────────────
//
// Sampai 13 Okt 2026 ada dua halaman masuk yang terpisah, satu untuk customer
// dan satu untuk talent, dan sesinya saling meniadakan. Orang yang memakai
// email sama untuk dua peran harus keluar dulu sebelum bisa pindah sisi, dan
// talent tidak bisa memesan talent lain sama sekali.
//
// Sekarang pintunya satu. Sandi yang sama dicoba ke dua tabel, dan peran mana
// pun yang cocok dibukakan sesinya. Yang cuma punya satu peran tidak melihat
// perubahan apa pun.

/**
 * Mencoba masuk sebagai customer dan sebagai talent sekaligus.
 *
 * @return array{success: bool, errors: string[], peran: string[]}
 */
function masuk_satu_pintu(PDO $pdo, string $email, string $password): array
{
    $email = strtolower(trim($email));
    $identifier = 'masuk:' . $email;

    if (too_many_attempts($pdo, $identifier)) {
        return ['success' => false, 'errors' => ['Terlalu banyak percobaan masuk. Coba lagi dalam beberapa menit.'], 'peran' => []];
    }

    $st = $pdo->prepare('SELECT * FROM customers WHERE email = ?');
    $st->execute([$email]);
    $customer = $st->fetch();

    $st = $pdo->prepare('SELECT * FROM talents WHERE email = ?');
    $st->execute([$email]);
    $talent = $st->fetch();

    $peran = [];
    /* Baris tamu tidak ikut, karena sandinya memang tidak pernah diisi. */
    if ($customer && (int) ($customer['tamu'] ?? 0) === 0 && password_verify($password, (string) $customer['password_hash'])) {
        $peran[] = 'customer';
    }
    if ($talent && password_verify($password, (string) $talent['password_hash'])) {
        $peran[] = 'talent';
    }

    if (!$peran) {
        record_login_attempt($pdo, $identifier);
        if ($customer && (int) ($customer['tamu'] ?? 0) === 1 && !$talent) {
            return [
                'success' => false,
                'errors'  => ['Email ini baru dipakai memesan sebagai tamu, belum punya sandi. Daftar dulu memakai email yang sama, riwayat pesananmu ikut terbawa.'],
                'peran'   => [],
            ];
        }
        /* Akun yang dibuat lewat Google punya sandi acak yang tidak diketahui
           pemiliknya. Daripada "sandi salah" yang membingungkan, arahkan ke
           tombol Google. Pesan ini memberi tahu bahwa email tersebut memakai
           Google, setara dengan pesan tamu di atas yang sudah ada sejak
           13 Okt. Percobaan tetap dicatat dan dibatasi seperti biasa. */
        if ($customer && !empty($customer['google_sub']) && !$talent) {
            return [
                'success' => false,
                'errors'  => ['Akun ini dibuat lewat Google. Tekan Masuk dengan Google di atas, atau pakai Lupa sandi kalau mau membuat sandi.'],
                'peran'   => [],
            ];
        }
        return ['success' => false, 'errors' => ['Email atau sandi salah.'], 'peran' => []];
    }

    clear_login_attempts($pdo, $identifier);
    safe_regenerate_session_id();

    /* Sesi lama dibersihkan dulu supaya tidak ada peran nyangkut dari orang
       sebelumnya yang memakai browser yang sama. */
    unset($_SESSION['customer_id'], $_SESSION['talent_id']);

    if (in_array('customer', $peran, true)) {
        $_SESSION['customer_id'] = (int) $customer['id'];
    }
    if (in_array('talent', $peran, true)) {
        $_SESSION['talent_id'] = (int) $talent['id'];
    }

    return ['success' => true, 'errors' => [], 'peran' => $peran];
}

/** Peran yang sedang aktif di sesi ini: bisa kosong, satu, atau dua. */
function peran_sesi(): array
{
    $peran = [];
    if (!empty($_SESSION['customer_id'])) {
        $peran[] = 'customer';
    }
    if (!empty($_SESSION['talent_id'])) {
        $peran[] = 'talent';
    }
    return $peran;
}

/** Halaman tujuan setelah masuk, mengikuti peran yang dia punya. */
function masuk_tujuan(array $peran): string
{
    if (count($peran) > 1) {
        return 'dashboard-customer.php';
    }
    if ($peran === ['talent']) {
        return 'dashboard-talent.php';
    }
    return 'dashboard-customer.php';
}

function logout_semua(): void
{
    unset($_SESSION['customer_id'], $_SESSION['talent_id']);
    safe_regenerate_session_id();
}

// ── PEMESAN TAMU ──────────────────────────────────────────────
//
// Orang boleh memesan tanpa punya akun. Barisnya tetap masuk ke tabel
// customers supaya seluruh laporan, daftar order di admin, dan perhitungan
// yang sudah ada tidak perlu diubah sama sekali. Bedanya ada di kolom tamu:
// baris tamu tidak punya sandi, jadi tidak bisa dipakai masuk, dan tidak
// pernah mendapat potongan level.

/** Alamat email buatan untuk tamu yang tidak mengisi email. Unik per nomor. */
function tamu_email_bayangan(string $hpNorm): string
{
    return 'tamu.' . $hpNorm . '@tamu.temanceritaa.com';
}

/** Baris tamu dengan email ini, atau null. Dipakai waktu tamu mendaftar. */
function tamu_baris_untuk_email(PDO $pdo, string $email): ?array
{
    $email = strtolower(trim($email));
    if ($email === '') {
        return null;
    }
    try {
        $st = $pdo->prepare('SELECT * FROM customers WHERE (email = ? OR email_norm = ?) AND tamu = 1 LIMIT 1');
        $st->execute([$email, daftar_norm_email($email)]);
    } catch (PDOException $e) {
        /* Kolom tamu belum ada, berarti migrasinya belum dijalankan. Perilaku
           lama dipertahankan supaya situs tetap hidup. */
        if ($e->getCode() === '42S22') {
            return null;
        }
        throw $e;
    }
    $row = $st->fetch();
    return $row ?: null;
}

/**
 * Mencari atau membuat baris customer untuk seorang pemesan tamu.
 *
 * @return array{success: bool, errors: string[], customer_id: ?int}
 */
function tamu_customer(PDO $pdo, string $nama, string $hp, string $email = ''): array
{
    $nama = sanitize_text($nama);
    $hpNorm = normalize_id_phone($hp);
    $email = strtolower(trim($email));
    $errors = [];

    if ($nama === '' || mb_strlen($nama) < 3) {
        $errors[] = 'Isi nama kamu, minimal 3 huruf.';
    }
    if ($hpNorm === null) {
        $errors[] = 'Nomor WhatsApp tidak valid. Pakai format 08xxxxxxxxxx.';
    }
    if ($email !== '' && !validate_email($email)) {
        $errors[] = 'Format email tidak valid. Boleh dikosongkan kalau tidak mau mengisi.';
    }
    if ($errors) {
        return ['success' => false, 'errors' => $errors, 'customer_id' => null];
    }

    /* Orang yang diblokir dari seleksi tidak boleh memesan lewat pintu tamu,
       sama seperti dia tidak bisa mendaftar. */
    $blokir = blokir_cek($pdo, $email !== '' ? $email : tamu_email_bayangan($hpNorm), $hpNorm);
    if ($blokir !== null && $blokir['tingkat'] === 'permanen') {
        return [
            'success' => false,
            'errors'  => ['Pesanan dengan data ini tidak bisa kami proses. Kalau menurutmu ini keliru, hubungi kami lewat WhatsApp customer service.'],
            'customer_id' => null,
        ];
    }

    /* Email yang sudah jadi akun penuh diarahkan masuk, supaya pesanannya
       tercatat di akun itu dan dia tetap dapat potongan levelnya. */
    if ($email !== '') {
        $st = $pdo->prepare('SELECT id, tamu FROM customers WHERE email = ? LIMIT 1');
        $st->execute([$email]);
        $ada = $st->fetch();
        if ($ada && (int) ($ada['tamu'] ?? 0) === 0) {
            return [
                'success' => false,
                'errors'  => ['Email ini sudah punya akun. Masuk dulu supaya pesananmu tercatat di sana dan potongan levelmu ikut terpakai.'],
                'customer_id' => null,
            ];
        }
        if ($ada) {
            $pdo->prepare('UPDATE customers SET name = ?, phone = ? WHERE id = ?')
                ->execute([$nama, $hpNorm, (int) $ada['id']]);
            return ['success' => true, 'errors' => [], 'customer_id' => (int) $ada['id']];
        }
    }

    /* Tamu yang pernah memesan dengan nomor yang sama dipakai ulang, supaya
       satu orang tidak menumpuk puluhan baris customer. */
    $st = $pdo->prepare('SELECT id FROM customers WHERE phone = ? AND tamu = 1 ORDER BY id DESC LIMIT 1');
    $st->execute([$hpNorm]);
    $lama = $st->fetchColumn();
    if ($lama !== false) {
        $pdo->prepare('UPDATE customers SET name = ? WHERE id = ?')->execute([$nama, (int) $lama]);
        return ['success' => true, 'errors' => [], 'customer_id' => (int) $lama];
    }

    $emailSimpan = $email !== '' ? $email : tamu_email_bayangan($hpNorm);
    $st = $pdo->prepare(
        'INSERT INTO customers (name, email, email_norm, phone, password_hash, is_verified, tamu) VALUES (?, ?, ?, ?, ?, 0, 1)'
    );
    $st->execute([$nama, $emailSimpan, daftar_norm_email($emailSimpan), $hpNorm, '']);

    return ['success' => true, 'errors' => [], 'customer_id' => (int) $pdo->lastInsertId()];
}

/**
 * Sisi customer milik seorang talent, dibuat kalau belum ada.
 *
 * Talent boleh memesan talent lain. Supaya ordernya tercatat rapi dan masuk ke
 * riwayatnya sendiri, dia diberi baris customer dengan email dan nomor yang
 * sama. Sandinya disalin dari akun talent, jadi dia bisa masuk lewat pintu
 * yang sama tanpa membuat sandi baru.
 */
function customer_untuk_talent(PDO $pdo, array $talent): ?int
{
    $email = strtolower(trim((string) ($talent['email'] ?? '')));
    if ($email === '') {
        return null;
    }

    $st = $pdo->prepare('SELECT id, tamu FROM customers WHERE email = ? LIMIT 1');
    $st->execute([$email]);
    $ada = $st->fetch();

    if ($ada && (int) ($ada['tamu'] ?? 0) === 0) {
        return (int) $ada['id'];
    }

    $hp = (string) ($talent['phone'] ?? '');
    $hpNorm = normalize_id_phone($hp) ?? $hp;

    if ($ada) {
        /* Dia pernah memesan sebagai tamu dengan email yang sama. Barisnya
           dinaikkan jadi akun penuh, riwayat pesanannya ikut terbawa. */
        $pdo->prepare('UPDATE customers SET name = ?, phone = ?, password_hash = ?, is_verified = 1, tamu = 0 WHERE id = ?')
            ->execute([(string) $talent['name'], $hpNorm, (string) $talent['password_hash'], (int) $ada['id']]);
        return (int) $ada['id'];
    }

    $st = $pdo->prepare(
        'INSERT INTO customers (name, email, email_norm, phone, password_hash, is_verified, tamu) VALUES (?, ?, ?, ?, ?, 1, 0)'
    );
    $st->execute([
        (string) $talent['name'],
        $email,
        daftar_norm_email($email),
        $hpNorm,
        (string) $talent['password_hash'],
    ]);

    return (int) $pdo->lastInsertId();
}
