<?php
/** Uji penyaringan layanan untuk versi Google Play (14 Des 2026). Jalankan: php tests/uji-toko-play.php */
if (PHP_SAPI !== 'cli' && !defined('TC_UJI_HTTP')) { http_response_code(404); exit; }
error_reporting(E_ALL);
$lulus = 0; $gagal = 0;
function cek(string $nama, bool $benar, string $info = ''): void
{
    global $lulus, $gagal;
    if ($benar) { $lulus++; echo "  ok    $nama\n"; } else { $gagal++; echo "  GAGAL $nama $info\n"; }
}
require_once __DIR__ . '/../includes/toko.php';

unset($_SERVER['HTTP_X_TC_TOKO']);
cek('APK biasa: semua layanan tetap', api_saring_layanan(['chat', 'pacar_virtual']) === ['chat', 'pacar_virtual']);
cek('APK biasa: simpan layanan apa adanya', api_gabung_layanan_tersembunyi(['chat'], ['chat', 'pacar_virtual']) === ['chat']);
$_SERVER['HTTP_X_TC_TOKO'] = 'Play';
cek('versi Play dikenali', api_toko_play());
cek('versi Play: Pacar Virtual disembunyikan', api_saring_layanan(['chat', 'pacar_virtual', 'video_call']) === ['chat', 'video_call']);
cek('versi Play: Test Kesetiaan disembunyikan', api_saring_layanan(['test_kesetiaan', 'mabar']) === ['mabar']);
cek('versi Play: layanan tersembunyi talent tidak terhapus saat menyimpan',
    api_gabung_layanan_tersembunyi(['chat', 'voice_call'], ['chat', 'pacar_virtual']) === ['chat', 'voice_call', 'pacar_virtual']);
cek('versi Play: tidak bisa menambah layanan tersembunyi', api_gabung_layanan_tersembunyi(['chat', 'pacar_virtual'], ['chat']) === ['chat']);

echo "\n$lulus lulus, $gagal gagal\n";
exit($gagal ? 1 : 0);
