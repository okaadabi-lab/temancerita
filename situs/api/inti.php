<?php
/**
 * TemanCerita - Inti API untuk aplikasi HP.
 *
 * Berkas ini memuat semua yang dipakai berulang oleh setiap endpoint:
 * pemuatan dependensi, pembacaan badan permintaan, jawaban JSON yang
 * bentuknya selalu sama, penanganan galat, dan rem laju permintaan.
 *
 * Kenapa API terpisah dan bukan memakai halaman web yang sudah ada:
 * halaman web bergantung pada sesi PHP dan cookie, sedangkan aplikasi HP
 * tidak punya cookie yang bisa diandalkan setelah aplikasi ditutup. API ini
 * memakai token perangkat yang disimpan aman di HP, jadi pengguna tidak
 * perlu masuk ulang tiap kali membuka aplikasi.
 */

declare(strict_types=1);

if (!defined('TC_API')) { define('TC_API', true); }

/* Galat tidak boleh bocor ke aplikasi sebagai HTML. Semua diubah jadi JSON. */
ini_set('display_errors', '0');
error_reporting(E_ALL);

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/toko.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/mailer.php';
require_once __DIR__ . '/../includes/aplikasi-versi.php';

const API_VERSI       = '1.0.0';
const API_APP_MINIMAL = '1.0.0';   // versi aplikasi paling lama yang masih dilayani
const API_TOKEN_HARI  = 180;       // umur token perangkat

/** Basis data, dipakai semua endpoint. */
function api_db(): PDO
{
    static $pdo = null;
    if ($pdo === null) { $pdo = temancerita_db(); }
    return $pdo;
}

/**
 * Kirim jawaban JSON lalu berhenti.
 *
 * Bentuknya selalu sama supaya aplikasi tidak perlu menebak:
 *   sukses -> { "ok": true,  "data": ... }
 *   gagal  -> { "ok": false, "galat": { "kode": "...", "pesan": "..." } }
 */
function api_jawab(array $data, int $kode = 200): void
{
    http_response_code($kode);
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: no-store');
    echo json_encode(['ok' => true, 'data' => $data], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/**
 * Kirim galat JSON lalu berhenti.
 *
 * $kodeGalat adalah kode mesin yang dipakai aplikasi untuk mengambil
 * keputusan (misal 'token_tidak_sah' -> paksa masuk ulang). $pesan adalah
 * kalimat bahasa Indonesia yang boleh ditampilkan apa adanya ke pengguna.
 */
function api_galat(string $kodeGalat, string $pesan, int $status = 400, array $tambahan = []): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: no-store');
    $badan = ['ok' => false, 'galat' => ['kode' => $kodeGalat, 'pesan' => $pesan]];
    if ($tambahan) { $badan['galat']['rincian'] = $tambahan; }
    echo json_encode($badan, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/**
 * Badan permintaan sebagai array.
 *
 * Aplikasi mengirim JSON, tapi form biasa (application/x-www-form-urlencoded)
 * tetap diterima supaya endpoint gampang diuji dari curl atau browser.
 */
function api_masukan(): array
{
    static $data = null;
    if ($data !== null) { return $data; }

    $tipe = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? ''));
    if (strpos($tipe, 'application/json') !== false) {
        $mentah = file_get_contents('php://input');
        $urai = json_decode((string) $mentah, true);
        $data = is_array($urai) ? $urai : [];
    } else {
        $data = array_merge($_GET, $_POST);
    }
    return $data;
}

/** Ambil satu nilai dari badan permintaan sebagai teks yang sudah dirapikan. */
function api_teks(string $kunci, string $bawaan = ''): string
{
    $v = api_masukan()[$kunci] ?? $bawaan;
    if (is_array($v)) { return $bawaan; }
    return trim((string) $v);
}

/** Ambil satu nilai sebagai bilangan bulat. */
function api_angka(string $kunci, int $bawaan = 0): int
{
    $v = api_masukan()[$kunci] ?? $bawaan;
    if (is_array($v)) { return $bawaan; }
    return (int) $v;
}

/** Ambil satu nilai sebagai benar/salah, menerima 1, "1", true, "true", "ya". */
function api_boolean(string $kunci, bool $bawaan = false): bool
{
    $data = api_masukan();
    if (!array_key_exists($kunci, $data)) { return $bawaan; }
    $v = $data[$kunci];
    if (is_bool($v)) { return $v; }
    return in_array(strtolower((string) $v), ['1', 'true', 'ya', 'on'], true);
}

/**
 * Rem laju permintaan.
 *
 * Dipakai di endpoint yang mahal atau berbahaya: masuk, daftar, lupa sandi,
 * buat order. Tanpa rem ini, satu skrip bisa mencoba ribuan sandi per menit
 * atau membanjiri database dengan order palsu.
 */
function api_rem(string $aksi, int $maks, int $detik): void
{
    if (ip_throttle_exceeded(api_db(), 'api_' . $aksi, $maks, $detik)) {
        api_galat('terlalu_sering', 'Terlalu banyak percobaan. Coba lagi beberapa menit lagi.', 429);
    }
    ip_throttle_hit(api_db(), 'api_' . $aksi);
}

/**
 * Alamat lengkap sebuah berkas di server, untuk dipakai aplikasi.
 *
 * Foto talent disimpan sebagai jalur relatif di database. Aplikasi HP tidak
 * punya konteks halaman, jadi jalur relatif tidak berarti apa-apa di sana dan
 * harus diubah jadi alamat penuh.
 */
function api_url_berkas(?string $jalur): ?string
{
    $jalur = trim((string) $jalur);
    if ($jalur === '') { return null; }
    if (preg_match('#^https?://#i', $jalur)) { return $jalur; }
    return rtrim(APP_URL, '/') . '/' . ltrim($jalur, '/');
}

/** Ubah tanggal database jadi bentuk ISO yang dimengerti semua bahasa. */
function api_waktu(?string $waktu): ?string
{
    if ($waktu === null || $waktu === '' || strpos($waktu, '0000-00-00') === 0) { return null; }
    $ts = strtotime($waktu);
    return $ts === false ? null : date('c', $ts);
}

/**
 * Pastikan versi aplikasi masih didukung.
 *
 * Aplikasi mengirim header X-TC-App berisi versinya. Kalau suatu saat ada
 * perubahan yang memutus kecocokan, API bisa memaksa pengguna memperbarui
 * aplikasi lewat satu konstanta di atas, tanpa mengubah kode aplikasi.
 */
function api_periksa_versi(): void
{
    $versi = trim((string) ($_SERVER['HTTP_X_TC_APP'] ?? ''));
    if ($versi === '') { return; }                  // permintaan dari luar aplikasi, misal uji
    /* Batas bisa dinaikkan pemilik di Admin -> Aplikasi HP (15 Des 2026).
       Kalau database bermasalah, batas dari kode tetap berlaku. */
    $minimal = API_APP_MINIMAL;
    try { $minimal = apl_versi_minimal(api_db(), API_APP_MINIMAL); } catch (Throwable $e) {}
    $versiInti = preg_replace('/[^0-9.].*$/', '', $versi) ?? $versi;
    if (version_compare($versiInti, $minimal, '<')) {
        api_galat('aplikasi_usang', 'Versi aplikasi kamu sudah terlalu lama. Perbarui dulu ke versi terbaru.', 426);
    }
}

/**
 * Tangani semua galat tak terduga sebagai JSON, bukan halaman putih.
 *
 * Tanpa ini, satu kesalahan kecil di endpoint membuat aplikasi menerima HTML
 * dan gagal mengurai, lalu menampilkan pesan yang tidak berarti apa-apa buat
 * pengguna. Rinciannya tetap masuk log server, tidak dikirim ke aplikasi.
 */
set_exception_handler(function (Throwable $e): void {
    error_log('[api] ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    api_galat('galat_server', 'Ada gangguan di server. Coba lagi sebentar lagi.', 500);
});

set_error_handler(function (int $no, string $pesan, string $berkas = '', int $baris = 0): bool {
    if (!(error_reporting() & $no)) { return false; }
    throw new ErrorException($pesan, 0, $no, $berkas, $baris);
});

register_shutdown_function(function (): void {
    $akhir = error_get_last();
    if ($akhir !== null && in_array($akhir['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        error_log('[api fatal] ' . $akhir['message'] . ' @ ' . $akhir['file'] . ':' . $akhir['line']);
        if (!headers_sent()) {
            http_response_code(500);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'galat' => ['kode' => 'galat_server', 'pesan' => 'Ada gangguan di server. Coba lagi sebentar lagi.']]);
        }
    }
});
