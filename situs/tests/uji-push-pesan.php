<?php
/** Uji bentuk pesan Firebase untuk aplikasi lama (fcm:) dan baru (fcm2:) (14 Des 2026). Jalankan: php tests/uji-push-pesan.php */
if (PHP_SAPI !== 'cli' && !defined('TC_UJI_HTTP')) { http_response_code(404); exit; }
error_reporting(E_ALL);
date_default_timezone_set('Asia/Jakarta');
$lulus = 0; $gagal = 0;
function cek(string $nama, bool $benar, string $info = ''): void
{
    global $lulus, $gagal;
    if ($benar) { $lulus++; echo "  ok    $nama\n"; } else { $gagal++; echo "  GAGAL $nama $info\n"; }
}
function app_setting(...$a) { return ''; }
echo "D. Bentuk pesan Firebase\n";
require_once __DIR__ . '/../includes/push.php';
$dp = ['jenis' => 'panggilan', 'order_id' => 10, 'panggilan_id' => 5, 'jenis_panggilan' => 'video', 'nama' => 'Nara'];
$lama = push_fcm_pesan('T', 'Video call masuk', 'Nara menelepon', $dp, false)['message'];
cek('aplikasi lama: panggilan tetap pakai blok notification', isset($lama['notification']) && $lama['android']['notification']['channel_id'] === 'panggilan');
$baru = push_fcm_pesan('T', 'Video call masuk', 'Nara menelepon', $dp, true)['message'];
cek('aplikasi baru: panggilan dikirim data saja', !isset($baru['notification']) && !isset($baru['android']['notification']));
cek('aplikasi baru: prioritas tinggi, 45 detik', $baru['android']['priority'] === 'HIGH' && $baru['android']['ttl'] === '45s');
cek('aplikasi baru: data lengkap untuk layar dering', $baru['data']['nama'] === 'Nara' && $baru['data']['panggilan_id'] === '5' && $baru['data']['judul'] === 'Video call masuk');
$chat = push_fcm_pesan('T', 'Nara', 'halo', ['jenis' => 'chat', 'order_id' => 10], true)['message'];
cek('aplikasi baru: chat tetap notifikasi biasa', isset($chat['notification']) && $chat['android']['notification']['channel_id'] === 'chat');
$batal = push_fcm_pesan('T', '', '', ['jenis' => 'panggilan_batal', 'panggilan_id' => 5], true)['message'];
cek('pembatalan dikirim senyap', !isset($batal['notification']));
cek('token fcm2 dikenali', push_fcm_token('fcm2:abc') === ['abc', true] && push_fcm_token('fcm:abc') === ['abc', false] && push_fcm_token('ExponentPushToken[x]') === null);

echo "\n$lulus lulus, $gagal gagal\n";
exit($gagal ? 1 : 0);
