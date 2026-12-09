<?php
/**
 * TemanCerita - Penanganan galat untuk seluruh situs.
 *
 * Dimuat dari includes/config.php. Tujuannya dua:
 *
 * 1. Setiap galat tercatat. Sampai 13 Okt 2026 log_errors di server mati,
 *    jadi galat fatal tidak meninggalkan jejak apa pun dan laporan seperti
 *    "HTTP ERROR 500 waktu kumpulkan tes" tidak bisa dilacak.
 * 2. Pengunjung tidak pernah melihat layar putih "HTTP ERROR 500". Yang
 *    muncul halaman TemanCerita yang menjelaskan bahwa server sedang sibuk,
 *    dengan tombol untuk kembali ke halaman sebelumnya (bukan mengirim ulang
 *    formulir, yang di Chrome memunculkan dialog "Konfirmasi Pengiriman Ulang
 *    Formulir").
 *
 * Jawaban JSON (fetch) tetap dijawab JSON supaya JavaScript halaman bisa
 * mencoba lagi sendiri.
 */
if (defined('TC_GALAT_TERPASANG')) {
    return;
}
define('TC_GALAT_TERPASANG', true);

ini_set('log_errors', '1');
ini_set('display_errors', '0');

/**
 * Menyalin galat ke berkas yang bisa dibuka lewat File Manager.
 *
 * Ditambahkan 3 Nov 2026. error_log() bawaan menulis ke log PHP milik
 * Hostinger, yang tidak kelihatan dari File Manager maupun admin panel. Waktu
 * HRD melapor "halaman Server sedang sibuk terus", tidak ada satu pun jejak
 * yang bisa dibaca untuk tahu galat aslinya apa dan di baris berapa.
 *
 * Berkasnya dipangkas di 200 KB supaya tidak menggerogoti kuota, dan ditaruh
 * di dalam cron/ karena folder itu sudah ditutup dari web oleh .htaccess.
 * Semua kegagalan menulis diabaikan: pencatat galat tidak boleh jadi sumber
 * galat baru.
 */
function tc_galat_catat(string $pesan): void
{
    try {
        $berkas = __DIR__ . '/../cron/galat.log';
        if (is_file($berkas) && filesize($berkas) > 200000) {
            $isi = (string) @file_get_contents($berkas);
            @file_put_contents($berkas, substr($isi, -100000));
        }
        $siapa = '';
        if (!empty($_SESSION['admin_nama'])) {
            $siapa = ' | admin: ' . (string) $_SESSION['admin_nama']
                . ' (' . (string) ($_SESSION['admin_peran'] ?? '?') . ')';
        }
        @file_put_contents(
            $berkas,
            date('Y-m-d H:i:s') . ' ' . $pesan . $siapa . "\n",
            FILE_APPEND | LOCK_EX
        );
    } catch (Throwable $e) {
        /* pencatat galat tidak boleh menggagalkan apa pun */
    }
}

function tc_galat_halaman(int $kode = 503): void
{
    if (PHP_SAPI === 'cli' || defined('TC_UJI_HTTP')) {
        return;
    }
    while (ob_get_level() > 0) {
        @ob_end_clean();
    }
    if (headers_sent()) {
        return;
    }
    http_response_code($kode);
    header('Retry-After: 5');
    header('Cache-Control: no-store');
    $mintaJson = ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch'
        || stripos((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json') !== false
        || strpos((string) ($_SERVER['REQUEST_URI'] ?? ''), '/api/') === 0;
    if ($mintaJson) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'alasan' => 'server_sibuk', 'pesan' => 'Server sedang sibuk. Coba lagi beberapa detik lagi.']);
        return;
    }
    header('Content-Type: text/html; charset=utf-8');
    $kembali = 'javascript:history.back()';
    $jalur = explode('?', (string) ($_SERVER['REQUEST_URI'] ?? '/'))[0];
    if ($jalur !== '' && $jalur[0] === '/' && strpos($jalur, '//') !== 0) {
        $kembali = $jalur;
    }
    echo '<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">'
        . '<meta name="robots" content="noindex"><title>Server sedang sibuk | TemanCerita</title>'
        . '<style>body{margin:0;font-family:system-ui,-apple-system,Segoe UI,Roboto,Arial,sans-serif;background:#0F2D8A;color:#1F2A44;display:flex;align-items:center;justify-content:center;min-height:100vh;padding:24px;box-sizing:border-box}'
        . '.kotak{background:#fff;border-radius:18px;padding:30px 26px;max-width:430px;width:100%;box-shadow:0 18px 50px rgba(0,0,0,.25)}'
        . 'h1{margin:0 0 10px;font-size:21px;color:#0F2D8A}p{margin:0 0 14px;font-size:15px;line-height:1.7;color:#33415C}'
        . '.tombol{display:block;text-align:center;background:#1848CC;color:#fff;text-decoration:none;font-weight:600;padding:13px 18px;border-radius:12px;font-size:15px}'
        . '.tombol.kedua{background:#fff;color:#33415C;border:1px solid #D5DCEA;margin-top:9px}.kecil{font-size:12.5px;color:#6B7280;margin:16px 0 0}</style></head>'
        . '<body><div class="kotak"><h1>Server sedang sibuk</h1>'
        . '<p>Permintaanmu belum bisa kami proses barusan. Ini bukan karena akunmu bermasalah, dan data yang sudah tersimpan tidak hilang.</p>'
        . '<p>Tunggu beberapa detik, lalu tekan tombol di bawah. Kalau sedang mengerjakan tes, jawabanmu tersimpan otomatis dan masih ada saat halamannya dibuka lagi.</p>'
        . '<a class="tombol" href="' . htmlspecialchars($kembali, ENT_QUOTES) . '">Buka lagi halamannya</a>'
        . '<a class="tombol kedua" href="/">Ke beranda</a>'
        . '<p class="kecil">Masih muncul terus? Kabari admin lewat WhatsApp, sebutkan jam kejadiannya.</p></div></body></html>';
}

set_exception_handler(static function (Throwable $e): void {
    $pesan = '[galat] ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine() . ' | ' . ($_SERVER['REQUEST_METHOD'] ?? '') . ' ' . ($_SERVER['REQUEST_URI'] ?? '');
    error_log($pesan);
    tc_galat_catat($pesan);
    tc_galat_halaman(503);
});

register_shutdown_function(static function (): void {
    $g = error_get_last();
    if ($g && in_array($g['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true)) {
        $pesan = '[galat fatal] ' . $g['message'] . ' @ ' . $g['file'] . ':' . $g['line'] . ' | ' . ($_SERVER['REQUEST_METHOD'] ?? '') . ' ' . ($_SERVER['REQUEST_URI'] ?? '');
        error_log($pesan);
        tc_galat_catat($pesan);
        tc_galat_halaman(500);
    }
});
