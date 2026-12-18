<?php
/**
 * Versi aplikasi HP dan laporan crash (15 Des 2026).
 *
 * Versi:
 *   - apl_versi_minimal : versi paling lama yang masih boleh dipakai. Di
 *     bawah ini aplikasi menampilkan layar "Perbarui aplikasi" yang tidak
 *     bisa ditutup, dan API menolak dengan kode 426.
 *   - apl_versi_terbaru : versi terbaru. Di bawah ini (tapi di atas minimal)
 *     aplikasi menampilkan anjuran update yang bisa dilewati, sekali per versi.
 *   - apl_link_unduh    : tempat mengunduh APK (versi di luar Play Store).
 *     Versi Play Store selalu diarahkan ke halaman Play Store.
 *   Semua diatur pemilik di Admin -> Aplikasi HP.
 *
 * Crash:
 *   Aplikasi mengirim galat Dart yang tidak tertangani ke POST /aplikasi/galat.
 *   Galat yang sama (pesan + baris tumpukan teratas) digabung jadi satu baris
 *   dengan penghitung, supaya satu bug yang terjadi di 500 HP tidak membanjiri
 *   tabel. Yang disimpan: pesan galat, tumpukan, versi aplikasi, model HP dan
 *   versi Android, dan ID akun kalau sedang masuk. Tidak ada isi chat.
 */

const APL_PAKET_PLAY = 'com.temanceritaa.app';

function apl_versi_valid(string $v): bool
{
    return preg_match('/^[0-9]{1,3}\.[0-9]{1,3}\.[0-9]{1,3}$/', $v) === 1;
}

/** Versi minimal: yang lebih tinggi antara konstanta kode dan pengaturan admin. */
function apl_versi_minimal(PDO $pdo, string $dariKode = '1.0.0'): string
{
    $atur = trim((string) app_setting($pdo, 'apl_versi_minimal', ''));
    if (apl_versi_valid($atur) && version_compare($atur, $dariKode, '>')) {
        return $atur;
    }
    return $dariKode;
}

function apl_versi_terbaru(PDO $pdo): string
{
    $v = trim((string) app_setting($pdo, 'apl_versi_terbaru', ''));
    return apl_versi_valid($v) ? $v : '';
}

/** Tautan unduh untuk anjuran update. Versi Play selalu ke Play Store. */
function apl_link_unduh(PDO $pdo, bool $play): string
{
    if ($play) {
        return 'https://play.google.com/store/apps/details?id=' . APL_PAKET_PLAY;
    }
    $l = trim((string) app_setting($pdo, 'apl_link_unduh', ''));
    return preg_match('~^https://~', $l) === 1 ? $l : rtrim(APP_URL, '/') . '/';
}

/* ── Laporan crash ─────────────────────────────────────────────────── */

function apl_galat_siap(PDO $pdo): void
{
    static $sudah = false;
    if ($sudah) { return; }
    try {
        $pdo->query('SELECT 1 FROM galat_aplikasi LIMIT 0');
        $sudah = true;
        return;
    } catch (Throwable $e) {
    }
    $pdo->exec("CREATE TABLE IF NOT EXISTS galat_aplikasi (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        sidik CHAR(40) NOT NULL,
        pesan VARCHAR(500) NOT NULL,
        tumpukan TEXT NULL,
        versi VARCHAR(20) NOT NULL DEFAULT '',
        perangkat VARCHAR(120) NOT NULL DEFAULT '',
        peran VARCHAR(10) NOT NULL DEFAULT '',
        akun_id INT UNSIGNED NULL,
        jumlah INT UNSIGNED NOT NULL DEFAULT 1,
        pertama DATETIME NOT NULL,
        terakhir DATETIME NOT NULL,
        selesai TINYINT(1) NOT NULL DEFAULT 0,
        UNIQUE KEY uq_galat_sidik (sidik),
        KEY idx_galat_terakhir (terakhir)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $sudah = true;
}

/** Buang yang mirip data pribadi dari teks galat: email, nomor HP, token panjang. */
function apl_galat_bersihkan(string $t): string
{
    $t = preg_replace('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', '[email]', $t) ?? '';
    $t = preg_replace('/(\+?62|0)8[0-9\s\-]{7,14}/', '[hp]', $t) ?? '';
    $t = preg_replace('/[A-Za-z0-9_\-]{40,}/', '[token]', $t) ?? '';
    return $t;
}

/**
 * Simpan satu laporan. Mengembalikan true kalau ini jenis galat BARU
 * (pemanggil boleh mengabari admin), false kalau hanya menambah hitungan.
 */
function apl_galat_simpan(PDO $pdo, string $pesan, string $tumpukan, string $versi, string $perangkat, string $peran = '', ?int $akunId = null): bool
{
    apl_galat_siap($pdo);
    $pesan = mb_substr(apl_galat_bersihkan(trim($pesan)), 0, 500);
    $tumpukan = mb_substr(apl_galat_bersihkan(trim($tumpukan)), 0, 8000);
    $versi = preg_match('/^[0-9A-Za-z.+\-]{1,20}$/', $versi) === 1 ? $versi : '';
    $perangkat = mb_substr(preg_replace('/[^\p{L}\p{N} ._\-()\/]/u', '', $perangkat) ?? '', 0, 120);
    $peran = in_array($peran, ['customer', 'talent'], true) ? $peran : '';
    if ($pesan === '') { return false; }

    /* Sidik: pesan tanpa angka (ID, alamat memori) + 3 baris tumpukan teratas + versi. */
    $atas = implode("\n", array_slice(preg_split('/\R/', $tumpukan) ?: [], 0, 3));
    $sidik = sha1(preg_replace('/[0-9]+/', '#', $pesan) . '|' . preg_replace('/[0-9]+/', '#', $atas) . '|' . $versi);
    $kini = date('Y-m-d H:i:s');

    $st = $pdo->prepare('UPDATE galat_aplikasi SET jumlah = jumlah + 1, terakhir = ?, selesai = 0 WHERE sidik = ?');
    $st->execute([$kini, $sidik]);
    if ($st->rowCount() > 0) {
        return false;
    }
    $pdo->prepare('INSERT INTO galat_aplikasi (sidik, pesan, tumpukan, versi, perangkat, peran, akun_id, jumlah, pertama, terakhir) VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?, ?)')
        ->execute([$sidik, $pesan, $tumpukan, $versi, $perangkat, $peran, $akunId, $kini, $kini]);
    return true;
}

/** Galat yang lebih tua dari 90 hari dihapus. Dipanggil sesekali saat ada laporan baru. */
function apl_galat_rapikan(PDO $pdo): void
{
    apl_galat_siap($pdo);
    $pdo->prepare('DELETE FROM galat_aplikasi WHERE terakhir < ?')->execute([date('Y-m-d H:i:s', time() - 90 * 86400)]);
}

/*
 * Menu Panel Admin di aplikasi (18 Des 2026).
 *
 * Akun aplikasi (customer atau talent) yang emailnya ada di daftar ini
 * melihat menu "Panel Admin" yang membuka /admin/ di browser. Menu itu
 * hanya pintasan: login dan peran admin tetap diatur di halaman admin.
 */
const APL_EMAIL_ADMIN_BAWAAN = 'admin@temanceritaa.com, oka.s.adabi@gmail.com';

/** Pecah teks berisi email, buang yang tidak valid dan yang ganda. */
function apl_email_admin_rapikan(string $teks): array
{
    $hasil = [];
    foreach (preg_split('/[\s,;]+/', strtolower($teks)) ?: [] as $e) {
        if ($e !== '' && filter_var($e, FILTER_VALIDATE_EMAIL)) {
            $hasil[$e] = true;
        }
    }
    return array_slice(array_keys($hasil), 0, 30);
}

function apl_email_admin(PDO $pdo): array
{
    try {
        $teks = app_setting($pdo, 'apl_email_admin', null);
    } catch (Throwable $e) {
        $teks = null;
    }
    return apl_email_admin_rapikan($teks ?? APL_EMAIL_ADMIN_BAWAAN);
}

/** Link Panel Admin untuk akun dengan email ini, atau null. */
function apl_panel_admin(PDO $pdo, ?string $email): ?string
{
    $email = strtolower(trim((string) $email));
    if ($email === '' || !in_array($email, apl_email_admin($pdo), true)) {
        return null;
    }
    return rtrim(APP_URL, '/') . '/admin/';
}
