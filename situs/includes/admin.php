<?php
/**
 * Akun admin per orang.
 *
 * Dulu cuma ada satu username dan satu password di config.php yang dipakai
 * bersama. Sekarang tiap orang punya akunnya sendiri di tabel admin_users,
 * jadi log keamanan bisa menyebut siapa yang melakukan apa, dan satu orang
 * bisa dimatikan tanpa mengganggu yang lain.
 *
 * Tiga peran:
 *  - pemilik : semua halaman, termasuk mengelola akun admin lain.
 *  - staf    : semua halaman operasional. Tidak bisa mengelola akun admin.
 *  - hrd     : hanya halaman rekrutmen: Talent, Seleksi, Jadwal Interview,
 *              Hasil Tes, dan akunnya sendiri. Tidak bisa menghapus talent,
 *              membuka atau menutup pendaftaran, atau melihat order dan uang.
 *
 * Akun dari config.php tetap dikenali sebagai cadangan kalau tabelnya kosong
 * atau belum ada, supaya pemilik tidak pernah terkunci.
 */

const ADMIN_PERAN = ['pemilik' => 'Pemilik', 'staf' => 'Staf', 'admin' => 'Admin order', 'hrd' => 'HRD'];

/** Penjelasan singkat tiap peran, dipakai di halaman Tim admin. */
const ADMIN_PERAN_KET = [
    'staf'    => 'Staf, semua halaman operasional',
    'admin'   => 'Admin order, alur order dan pembayaran, plus lihat kontak talent aktif',
    'hrd'     => 'HRD, hanya halaman rekrutmen (Talent, Seleksi, Jadwal Interview, Hasil Tes)',
    'pemilik' => 'Pemilik, termasuk mengelola akun admin',
];

/** Halaman admin yang boleh dibuka peran HRD. Sisanya dialihkan ke Seleksi. */
const ADMIN_HALAMAN_HRD = ['index.php', 'seleksi.php', 'interview.php', 'tes-hasil.php', 'kpi.php', 'akun.php', 'logout.php', 'login.php'];

/**
 * Halaman untuk peran Admin order (18 Nov 2026): hanya alur order dan
 * pembayaran customer, ditambah Talent Aktif dalam mode lihat saja untuk
 * mencari nomor WhatsApp talent (19 Nov 2026). Tidak ada talent, KTP, penarikan, level, omzet, atau
 * pengaturan. Angka uang tingkat usaha di halaman Order sudah tersembunyi
 * lewat admin_boleh_uang(), yang hanya benar untuk pemilik.
 */
const ADMIN_HALAMAN_ORDER = ['order.php', 'lihat-bukti.php', 'dompet.php', 'lihat-bukti-topup.php', 'talent-aktif.php', 'kpi.php', 'akun.php', 'logout.php', 'login.php'];

/** Peran yang dibatasi ke sekumpulan halaman, beserta halaman awalnya. */
const ADMIN_PERAN_TERBATAS = [
    'hrd'   => ['halaman' => ADMIN_HALAMAN_HRD, 'awal' => 'tes-hasil.php'],
    'admin' => ['halaman' => ADMIN_HALAMAN_ORDER, 'awal' => 'order.php'],
];

function admin_adalah_hrd(): bool
{
    return admin_peran_aktif() === 'hrd';
}

/** Peran Admin order: hanya alur order dan pembayaran. */
function admin_adalah_admin_order(): bool
{
    return admin_peran_aktif() === 'admin';
}

/** Boleh tidaknya peran yang sedang masuk membuka halaman admin bernama $berkas. */
function admin_halaman_boleh(string $berkas): bool
{
    $batas = ADMIN_PERAN_TERBATAS[admin_peran_aktif()] ?? null;
    return $batas === null || in_array($berkas, $batas['halaman'], true);
}

/** Halaman pertama yang dibuka peran yang sedang masuk. */
function admin_halaman_awal(): string
{
    return ADMIN_PERAN_TERBATAS[admin_peran_aktif()]['awal'] ?? 'index.php';
}

/** Sandi sementara yang gampang dibacakan: 4 huruf, strip, 4 angka, tanpa karakter mirip. */
function admin_sandi_sementara(): string
{
    if (function_exists('sandi_sementara')) {
        return sandi_sementara();
    }
    $huruf = 'abcdefghjkmnpqrstuvwxyz';
    $angka = '23456789';
    $s = '';
    for ($i = 0; $i < 4; $i++) { $s .= $huruf[random_int(0, strlen($huruf) - 1)]; }
    $s .= '-';
    for ($i = 0; $i < 4; $i++) { $s .= $angka[random_int(0, strlen($angka) - 1)]; }
    return $s;
}

function admin_tabel_ada(PDO $pdo): bool
{
    static $ada = null;
    if ($ada === null) {
        try {
            $ada = (bool) $pdo->query("SHOW TABLES LIKE 'admin_users'")->fetch();
        } catch (Throwable $e) {
            $ada = false;
        }
    }
    return $ada;
}

/** Nama admin yang sedang masuk, untuk log dan tampilan. */
function admin_nama_aktif(): string
{
    $n = trim((string) ($_SESSION['admin_nama'] ?? ''));
    if ($n !== '') {
        return $n;
    }
    return defined('ADMIN_USERNAME') ? ADMIN_USERNAME : 'admin';
}

function admin_peran_aktif(): string
{
    return (string) ($_SESSION['admin_peran'] ?? 'pemilik');
}

function admin_adalah_pemilik(): bool
{
    return admin_peran_aktif() === 'pemilik';
}

/** Halaman yang hanya boleh dibuka pemilik. */
function require_admin_pemilik(): void
{
    if (!admin_adalah_pemilik()) {
        flash_set('error', 'Halaman itu hanya untuk pemilik.');
        redirect(admin_halaman_awal());
    }
}

/*
 * Dua gerbang isi halaman, dipisah dari gerbang halaman di atas.
 *
 * Staf dan HRD tetap perlu membuka panel untuk bekerja, tapi tidak perlu
 * melihat semua isinya. Dua fungsi di bawah dipakai di dalam halaman untuk
 * menyembunyikan bagian yang memang bukan urusan mereka, sehingga halaman yang
 * sama bisa menampilkan versi yang pas untuk tiap peran tanpa dibuat dua kali.
 */

/**
 * Boleh melihat angka uang tingkat usaha: penghasilan dan omzet bulanan,
 * bagi hasil, saldo talent, dan penarikan.
 *
 * Nilai per order tidak termasuk di sini. Staf yang mengonfirmasi pembayaran
 * tetap harus melihat jumlah yang harus dibayar customer, kalau tidak dia
 * tidak bisa mengerjakan tugasnya.
 */
function admin_boleh_uang(): bool
{
    return admin_adalah_pemilik();
}

/**
 * Boleh membuka dokumen identitas: foto KTP, nomor KTP, dan halaman
 * verifikasinya.
 *
 * HRD tetap melihat lencana "terverifikasi" di daftar talent, karena itu yang
 * dia butuhkan untuk menilai, tanpa pernah membuka dokumennya.
 */
function admin_boleh_identitas(): bool
{
    return admin_adalah_pemilik();
}

/** Halaman yang isinya uang. Dipakai di awal berkas seperti require_admin_pemilik(). */
function require_admin_uang(): void
{
    if (!admin_boleh_uang()) {
        flash_set('error', 'Halaman itu hanya untuk pemilik.');
        redirect(admin_halaman_awal());
    }
}

/** Halaman yang isinya dokumen identitas. */
function require_admin_identitas(): void
{
    if (!admin_boleh_identitas()) {
        flash_set('error', 'Halaman itu hanya untuk pemilik.');
        redirect(admin_halaman_awal());
    }
}

/**
 * Mencocokkan username dan sandi ke tabel admin_users.
 * Mengembalikan baris akun kalau cocok, null kalau tidak.
 */
function admin_cari_akun(PDO $pdo, string $username, string $password): ?array
{
    if (!admin_tabel_ada($pdo)) {
        return null;
    }
    $st = $pdo->prepare('SELECT * FROM admin_users WHERE username = ? LIMIT 1');
    $st->execute([strtolower(trim($username))]);
    $akun = $st->fetch(PDO::FETCH_ASSOC);
    if (!$akun) {
        /* tetap verifikasi supaya waktunya mirip, mencegah tebakan lewat waktu respons */
        password_verify($password, '$2y$10$abcdefghijklmnopqrstuuABCDEFGHIJKLMNOPQRSTUVWXYZ012345');
        return null;
    }
    if ((int) $akun['aktif'] !== 1 || !password_verify($password, (string) $akun['password_hash'])) {
        return null;
    }
    return $akun;
}

function admin_catat_masuk(PDO $pdo, int $id): void
{
    try {
        $pdo->prepare('UPDATE admin_users SET terakhir_masuk = NOW() WHERE id = ?')->execute([$id]);
    } catch (Throwable $e) {
    }
}

/** Semua akun, pemilik dulu. */
function admin_daftar(PDO $pdo): array
{
    if (!admin_tabel_ada($pdo)) {
        return [];
    }
    return $pdo->query("SELECT * FROM admin_users ORDER BY (peran = 'pemilik') DESC, username")->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Membuat akun baru. Sandi sementara dikembalikan sekali untuk ditampilkan.
 *
 * @return array{ok:bool, error:?string, sandi:?string, id:?int}
 */
function admin_buat(PDO $pdo, string $username, string $nama, string $peran, string $dibuatOleh): array
{
    $username = strtolower(trim($username));
    $nama = trim(preg_replace('/\s+/', ' ', $nama));
    if (!preg_match('/^[a-z0-9._-]{3,30}$/', $username)) {
        return ['ok' => false, 'error' => 'Username 3 sampai 30 karakter, hanya huruf kecil, angka, titik, strip, atau garis bawah.', 'sandi' => null, 'id' => null];
    }
    if ($nama === '' || mb_strlen($nama) > 60) {
        return ['ok' => false, 'error' => 'Isi nama orangnya, maksimal 60 karakter.', 'sandi' => null, 'id' => null];
    }
    if (!isset(ADMIN_PERAN[$peran])) {
        return ['ok' => false, 'error' => 'Peran tidak dikenal.', 'sandi' => null, 'id' => null];
    }
    $st = $pdo->prepare('SELECT id FROM admin_users WHERE username = ?');
    $st->execute([$username]);
    if ($st->fetch()) {
        return ['ok' => false, 'error' => 'Username itu sudah dipakai.', 'sandi' => null, 'id' => null];
    }
    $sandi = admin_sandi_sementara();
    $pdo->prepare('INSERT INTO admin_users (username, nama, password_hash, peran, aktif, harus_ganti, dibuat_oleh, created_at) VALUES (?, ?, ?, ?, 1, 1, ?, NOW())')
        ->execute([$username, $nama, password_hash($sandi, PASSWORD_DEFAULT), $peran, mb_substr($dibuatOleh, 0, 60)]);

    return ['ok' => true, 'error' => null, 'sandi' => $sandi, 'id' => (int) $pdo->lastInsertId()];
}

/** Pemilik mengganti sandi orang lain dengan sandi sementara baru. */
function admin_reset_sandi(PDO $pdo, int $id): ?string
{
    $sandi = admin_sandi_sementara();
    $st = $pdo->prepare('UPDATE admin_users SET password_hash = ?, harus_ganti = 1 WHERE id = ?');
    $st->execute([password_hash($sandi, PASSWORD_DEFAULT), $id]);
    return $st->rowCount() === 1 ? $sandi : null;
}

/** Aktif atau nonaktifkan. Pemilik terakhir yang aktif tidak boleh dimatikan. */
function admin_set_aktif(PDO $pdo, int $id, bool $aktif): array
{
    if (!$aktif) {
        $st = $pdo->prepare("SELECT peran FROM admin_users WHERE id = ?");
        $st->execute([$id]);
        $peran = $st->fetchColumn();
        if ($peran === 'pemilik') {
            $sisa = (int) $pdo->query("SELECT COUNT(*) FROM admin_users WHERE peran = 'pemilik' AND aktif = 1")->fetchColumn();
            if ($sisa <= 1) {
                return ['ok' => false, 'error' => 'Harus ada minimal satu pemilik yang aktif.'];
            }
        }
    }
    $pdo->prepare('UPDATE admin_users SET aktif = ? WHERE id = ?')->execute([$aktif ? 1 : 0, $id]);
    return ['ok' => true, 'error' => null];
}

/** Admin mengganti sandinya sendiri. */
function admin_ganti_sandi_sendiri(PDO $pdo, int $id, string $lama, string $baru, string $ulang): array
{
    $st = $pdo->prepare('SELECT password_hash FROM admin_users WHERE id = ? AND aktif = 1');
    $st->execute([$id]);
    $hash = $st->fetchColumn();
    if ($hash === false || !password_verify($lama, (string) $hash)) {
        return ['ok' => false, 'error' => 'Sandi saat ini salah.'];
    }
    if (strlen($baru) < 10) {
        return ['ok' => false, 'error' => 'Sandi baru minimal 10 karakter.'];
    }
    if ($baru !== $ulang) {
        return ['ok' => false, 'error' => 'Ulangi sandi barunya tidak sama.'];
    }
    if (password_verify($baru, (string) $hash)) {
        return ['ok' => false, 'error' => 'Sandi baru tidak boleh sama dengan yang lama.'];
    }
    $pdo->prepare('UPDATE admin_users SET password_hash = ?, harus_ganti = 0 WHERE id = ?')->execute([password_hash($baru, PASSWORD_DEFAULT), $id]);
    return ['ok' => true, 'error' => null];
}

/**
 * Kolom peran di database dulu ENUM('pemilik','staf','hrd'). Peran "admin"
 * ditambahkan di sini supaya tidak perlu menjalankan SQL manual. Dipanggil dari
 * halaman Tim admin (hanya pemilik). Aman dipanggil berulang.
 */
function admin_pastikan_kolom_peran(PDO $pdo): void
{
    static $sudah = false;
    if ($sudah || !admin_tabel_ada($pdo)) {
        return;
    }
    $sudah = true;
    try {
        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql') {
            return;
        }
        $kolom = $pdo->query("SHOW COLUMNS FROM admin_users LIKE 'peran'")->fetch(PDO::FETCH_ASSOC);
        $jenis = strtolower((string) ($kolom['Type'] ?? ''));
        if ($jenis !== '' && str_starts_with($jenis, 'enum(') && strpos($jenis, "'admin'") === false) {
            $pdo->exec("ALTER TABLE admin_users MODIFY peran ENUM('pemilik','staf','hrd','admin') NOT NULL DEFAULT 'staf'");
        }
    } catch (Throwable $e) {
        error_log('[admin] gagal menambah peran admin: ' . $e->getMessage());
    }
}

/** Jumlah pemilik aktif selain akun $kecuali. */
function admin_pemilik_aktif_lain(PDO $pdo, int $kecuali): int
{
    $st = $pdo->prepare("SELECT COUNT(*) FROM admin_users WHERE peran = 'pemilik' AND aktif = 1 AND id <> ?");
    $st->execute([$kecuali]);
    return (int) $st->fetchColumn();
}

/**
 * Ganti peran seorang admin. Tidak boleh mengganti peran sendiri, dan pemilik
 * aktif terakhir tidak boleh diturunkan.
 *
 * @return array{ok:bool, error:?string}
 */
function admin_set_peran(PDO $pdo, int $id, string $peran, int $sayaId): array
{
    if (!isset(ADMIN_PERAN[$peran])) {
        return ['ok' => false, 'error' => 'Peran tidak dikenal.'];
    }
    if ($id === $sayaId) {
        return ['ok' => false, 'error' => 'Peran akunmu sendiri tidak bisa diganti dari sini.'];
    }
    $st = $pdo->prepare('SELECT peran, aktif FROM admin_users WHERE id = ?');
    $st->execute([$id]);
    $akun = $st->fetch(PDO::FETCH_ASSOC);
    if (!$akun) {
        return ['ok' => false, 'error' => 'Akun tidak ditemukan.'];
    }
    if ($akun['peran'] === 'pemilik' && $peran !== 'pemilik' && (int) $akun['aktif'] === 1 && admin_pemilik_aktif_lain($pdo, $id) < 1) {
        return ['ok' => false, 'error' => 'Harus ada minimal satu pemilik yang aktif.'];
    }
    admin_pastikan_kolom_peran($pdo);
    $pdo->prepare('UPDATE admin_users SET peran = ? WHERE id = ?')->execute([$peran, $id]);
    $cek = $pdo->prepare('SELECT peran FROM admin_users WHERE id = ?');
    $cek->execute([$id]);
    if ((string) $cek->fetchColumn() !== $peran) {
        return ['ok' => false, 'error' => 'Peran gagal disimpan. Coba lagi.'];
    }
    return ['ok' => true, 'error' => null];
}

/**
 * Hapus akun admin untuk selamanya. Tidak bisa menghapus akun sendiri, dan
 * pemilik aktif terakhir tidak bisa dihapus. Jejaknya tetap ada di log
 * keamanan karena log mencatat nama, bukan id.
 *
 * @return array{ok:bool, error:?string, akun:?array}
 */
function admin_hapus(PDO $pdo, int $id, int $sayaId): array
{
    if ($id === $sayaId) {
        return ['ok' => false, 'error' => 'Akunmu sendiri tidak bisa dihapus.', 'akun' => null];
    }
    $st = $pdo->prepare('SELECT id, username, nama, peran, aktif FROM admin_users WHERE id = ?');
    $st->execute([$id]);
    $akun = $st->fetch(PDO::FETCH_ASSOC);
    if (!$akun) {
        return ['ok' => false, 'error' => 'Akun tidak ditemukan.', 'akun' => null];
    }
    if ($akun['peran'] === 'pemilik' && admin_pemilik_aktif_lain($pdo, $id) < 1) {
        return ['ok' => false, 'error' => 'Harus ada minimal satu pemilik yang aktif.', 'akun' => null];
    }
    $pdo->prepare('DELETE FROM admin_users WHERE id = ?')->execute([$id]);
    return ['ok' => true, 'error' => null, 'akun' => $akun];
}

