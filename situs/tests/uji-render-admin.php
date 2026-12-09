<?php
/**
 * Uji tampilan halaman admin yang disentuh offline date dan verifikasi KTP.
 *
 * Halamannya dirender di dalam proses ini dengan sesi admin sementara, lalu
 * sesinya dihancurkan. Sengaja tidak lewat login HTTP: login admin yang
 * berhasil mengirim email pemberitahuan ke pemilik, dan uji tidak boleh
 * membuat pemilik mengira ada orang lain yang masuk.
 *
 * Isi halamannya tidak pernah dicetak, hanya hasil pemeriksaannya, karena
 * halaman admin memuat data pribadi talent.
 *
 * Yang dicari: galat PHP apa pun saat halaman dirender (peringatan, notice,
 * pengecualian), dan unsur baru yang harus ada untuk talent contoh yang
 * sedang aktif offline date maupun yang aksesnya dicabut.
 *
 * Jalankan dari CLI:  php tests/uji-render-admin.php
 */
if (PHP_SAPI !== 'cli' && !defined('TC_UJI_HTTP')) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/offline.php';
require_once __DIR__ . '/../includes/talent-kontrol.php';

$lulus = 0;
$gagal = 0;
$laporan = [];

function cek(string $nama, bool $benar, string $info = ''): void
{
    global $lulus, $gagal, $laporan;
    if ($benar) { $lulus++; $laporan[] = '  ok   ' . $nama; }
    else { $gagal++; $laporan[] = '  GAGAL ' . $nama . ' ' . $info; }
}

/** Render satu halaman di dalam proses ini, kumpulkan keluaran dan galatnya. */
function render_halaman(string $berkas, array $get = []): array
{
    $galat = [];
    set_error_handler(static function (int $no, string $pesan, string $file, int $baris) use (&$galat): bool {
        $galat[] = basename($file) . ':' . $baris . ' ' . $pesan;
        return true;
    });
    $getLama = $_GET;
    $_GET = $get;
    $_SERVER['REQUEST_METHOD'] = 'GET';
    ob_start();
    try {
        (static function (string $berkas): void {
            include $berkas;
        })($berkas);
    } catch (Throwable $e) {
        $galat[] = get_class($e) . ': ' . $e->getMessage() . ' @' . basename($e->getFile()) . ':' . $e->getLine();
    } finally {
        $html = (string) ob_get_clean();
        restore_error_handler();
        $_GET = $getLama;
    }
    return ['html' => $html, 'galat' => $galat];
}

$pdo = temancerita_db();
$dibuat = [];
$buat = static function (string $nama, int $offline, int $ktpTerverifikasi) use ($pdo, &$dibuat): int {
    $pdo->prepare(
        "INSERT INTO talents (name, email, phone, password_hash, age, gender, city, rate_per_hour, is_approved, is_active, is_verified,
                              akun_uji, ktp_status, offline_verified, offline_available, offline_rate_per_hour, applied_service)
         VALUES (?, ?, ?, ?, 24, 'P', 'Kota Uji', 50000, 1, 1, 1, 1, ?, ?, ?, 175000, 'both')"
    )->execute([
        $nama, 'uji-render-' . bin2hex(random_bytes(6)) . '@contoh.invalid', '0813' . random_int(10000000, 99999999),
        password_hash(bin2hex(random_bytes(8)), PASSWORD_DEFAULT),
        $ktpTerverifikasi ? 'terverifikasi' : 'menunggu', $offline, $offline === 1 ? 1 : 0,
    ]);
    $id = (int) $pdo->lastInsertId();
    $dibuat[] = $id;
    return $id;
};

$_SESSION['is_admin'] = true;
$_SESSION['admin_nama'] = 'uji-render';
$_SESSION['admin_peran'] = 'pemilik';

try {
    $idAktif = $buat('Uji Render Offline Aktif', 1, 1);
    $idCabut = $buat('Uji Render Offline Dicabut', 0, 1);
    $idTunggu = $buat('Uji Render KTP Menunggu', 0, 0);
    $h = offline_cabut($pdo, $idCabut, 'Uji render alasan pencabutan', 'uji-render');
    cek('talent contoh disiapkan', $idAktif > 0 && $idCabut > 0 && $idTunggu > 0 && $h['ok']);

    $kartu = static function (string $html, int $id): string {
        $awal = strpos($html, 'name="id" value="' . $id . '"');
        if ($awal === false) {
            return '';
        }
        $mulai = strrpos(substr($html, 0, $awal), '<div class="kartu');
        $akhir = strpos($html, '<div class="kartu', $awal);
        return substr($html, (int) $mulai, ($akhir === false ? strlen($html) : $akhir) - (int) $mulai);
    };

    $r = render_halaman(__DIR__ . '/../admin/talent-aktif.php', ['cari' => 'Uji Render']);
    cek('Talent Aktif dirender tanpa galat', $r['galat'] === [], implode(' | ', $r['galat']));
    cek('Talent Aktif menampilkan ketiga talent contoh', substr_count($r['html'], 'Uji Render ') >= 3);
    $kAktif = $kartu($r['html'], $idAktif);
    $kCabut = $kartu($r['html'], $idCabut);
    $kTunggu = $kartu($r['html'], $idTunggu);
    cek('kartu talent aktif offline ditemukan', $kAktif !== '');
    cek('ringkasan offline date aktif dengan tarif', strpos($kAktif, 'Offline date: aktif, tarif') !== false);
    cek('formulir cabut akses meminta alasan', strpos($kAktif, 'value="offline_cabut"') !== false && strpos($kAktif, 'name="alasan"') !== false);
    cek('tanda KTP terverifikasi di kartu', strpos($kAktif, 'KTP terverifikasi') !== false);
    cek('tombol cabut verifikasi KTP tersedia', strpos($kAktif, 'Cabut Verifikasi KTP') !== false);
    cek('tombol lama tandai terverifikasi sudah tidak ada', strpos($r['html'], 'Tandai Terverifikasi') === false);
    cek('kartu yang dicabut menampilkan alasan dan pencabutnya',
        strpos($kCabut, 'Uji render alasan pencabutan') !== false && strpos($kCabut, 'uji-render') !== false);
    cek('kartu yang dicabut punya tombol pulihkan', strpos($kCabut, 'value="offline_pulihkan"') !== false);
    cek('KTP menunggu diarahkan ke halaman pemeriksaan', strpos($kTunggu, 'verifikasi-identitas.php') !== false);
    cek('Lihat di Situs menuju profil publik', strpos($kAktif, 'href="/talent/' . $idAktif . '"') !== false);
    cek('angka Tampil di Rental Offline ada', strpos($r['html'], 'Tampil di Rental Offline') !== false);

    $r2 = render_halaman(__DIR__ . '/../admin/talent-aktif.php', ['layanan' => 'offline', 'cari' => 'Uji Render']);
    cek('saringan offline date dirender tanpa galat', $r2['galat'] === [], implode(' | ', $r2['galat']));
    cek('saringan offline date memuat yang aktif dan yang dicabut, bukan yang belum daftar',
        strpos($r2['html'], 'value="' . $idAktif . '"') !== false && strpos($r2['html'], 'value="' . $idCabut . '"') !== false
        && strpos($r2['html'], 'value="' . $idTunggu . '"') === false);

    $r3 = render_halaman(__DIR__ . '/../admin/talent-aktif.php', ['verif' => 'belum', 'cari' => 'Uji Render']);
    cek('saringan belum KTP dirender tanpa galat', $r3['galat'] === [], implode(' | ', $r3['galat']));
    cek('saringan belum KTP hanya memuat yang belum terverifikasi',
        strpos($r3['html'], 'value="' . $idTunggu . '"') !== false && strpos($r3['html'], 'value="' . $idAktif . '"') === false);

    $r4 = render_halaman(__DIR__ . '/../admin/index.php', []);
    cek('halaman Talent (pendaftar) dirender tanpa galat', $r4['galat'] === [], implode(' | ', array_slice($r4['galat'], 0, 3)));
    cek('tombol verifikasi offline manual sudah tidak ada', strpos($r4['html'], 'toggle_offline_verified') === false);
} finally {
    foreach ($dibuat as $idHapus) {
        $pdo->prepare('DELETE FROM app_settings WHERE setting_key = ?')->execute(['offline_cabut_' . $idHapus]);
        $pdo->prepare('DELETE FROM security_log WHERE identitas LIKE ?')->execute(['talent#' . $idHapus . ' %']);
        $pdo->prepare('DELETE FROM talents WHERE id = ?')->execute([$idHapus]);
    }
    $sisa = $dibuat ? (int) $pdo->query('SELECT COUNT(*) FROM talents WHERE id IN (' . implode(',', array_map('intval', $dibuat)) . ')')->fetchColumn() : 0;
    cek('talent contoh dihapus', $sisa === 0);
    $_SESSION = [];
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
    cek('sesi admin sementara dihancurkan', empty($_SESSION['is_admin']));
}

if (PHP_SAPI !== 'cli' && !headers_sent()) {
    header('Content-Type: text/plain; charset=utf-8');
}
echo "\n== Tampilan halaman admin ==\n" . implode("\n", $laporan) . "\n";
echo "\nHasil: " . $lulus . ' lulus, ' . $gagal . " gagal\n";
if (PHP_SAPI === 'cli') { exit($gagal > 0 ? 1 : 0); }
