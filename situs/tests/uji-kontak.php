<?php
/** Uji penyaring kontak pribadi di chat (14 Des 2026). Jalankan: php tests/uji-kontak.php */
if (PHP_SAPI !== 'cli' && !defined('TC_UJI_HTTP')) { http_response_code(404); exit; }
error_reporting(E_ALL);
date_default_timezone_set('Asia/Jakarta');
$lulus = 0; $gagal = 0;
function cek(string $nama, bool $benar, string $info = ''): void
{
    global $lulus, $gagal;
    if ($benar) { $lulus++; echo "  ok    $nama\n"; } else { $gagal++; echo "  GAGAL $nama $info\n"; }
}
require_once __DIR__ . '/../includes/kontak.php';
require_once __DIR__ . '/../includes/status.php';

$tolak = [
    // nomor
    '081234567890', '0812 3456 7890', '0812-3456-7890', '+62 812 3456 7890', '62.812.3456.789',
    '(0812) 345 6789', '0812/3456/7890', 'o812 3456 789o', '08l2 3456 7890',
    'nol delapan satu dua tiga empat lima enam tujuh delapan',
    'kosong lapan 1 2 3 4 5 6 7 8 9', '０８１２３４５６７８９０',
    'wa aku 0812345678901', '08 12 34 56 78 90',
    // email
    'budi@gmail.com', 'budi @ gmail.com', 'budi@gmail', 'budi at gmail dot com', 'budi(at)yahoo',
    'emailku: budi123', 'pake gmail aja', 'cek yahoo ku',
    // akun @
    '@budi_123', 'follow @budi.cantik', 'ig: @ budi', 'cari aku @ budi99', 'akunku @rara',
    // ajakan pindah aplikasi
    'wa ku aja', 'ig ku budi_123', 'igku budi', 'chat di wa aja', 'lanjut di telegram yuk', 'add line aku ya',
    'follow ig aku', 'dm ig ya', 'ig nya apa', 'tele berapa', 'id line?', 'nomor wa dong', 'no wa?', 'kontak pribadi',
    'pindah ke tiktok', 'save wa aku', 'username ig nya apa', 'kita lanjut di luar aplikasi aja',
    // tautan
    'https://instagram.com/budi', 'www.budi.com', 'wa.me/62812', 't.me/budi', 'budi dot com', 'linktr.ee/budi', 'budi.my.id',
];
foreach ($tolak as $t) {
    cek('tolak: ' . $t, kontak_terlarang($t) !== null);
}

$boleh = [
    'halo kak, apa kabar?', 'jam 20.00 - 21.00 bisa?', 'harganya Rp150.000 ya kak', 'tanggal 12-12-2026', 'umurku 21 tahun',
    'aku lagi di jalan, macet banget', 'wkwk lucu banget', 'hari ini capek, pengen cerita', 'makasih ya kak udah nemenin',
    'aku suka film horor', 'kemarin aku ke mall', 'besok jam 7 pagi aku kerja', 'pesan lagi minggu depan ya',
    'skor 3-1 tadi malam', 'aku tinggal di lantai 12 kamar 1203', 'ok siap', 'lol', 'halo', 'aku lagi online kok',
    'kamu suka main game apa?', 'tadi nonton di bioskop', 'berat badanku 55 kg tinggi 168 cm', 'jam 9.30 aku tidur',
    'sleep call nanti malam ya', 'video call jam 8 bisa?', 'aku pakai hp android', 'ya ampun idk', 'ig story kamu bagus',
];
foreach ($boleh as $t) {
    cek('boleh: ' . $t, kontak_terlarang($t) === null, (string) kontak_terlarang($t));
}

cek('status ikut memakai penyaring baru', status_teks_bermasalah('budi@gmail'));
cek('status aman tetap aman', !status_teks_bermasalah('lagi santai di rumah'));

// Nomor yang dipecah ke beberapa pesan.
cek('pecah 3 pesan ditolak', kontak_nomor_terpecah(['0812', '3456'], '7890'));
cek('pecah dengan spasi ditolak', kontak_nomor_terpecah(['0812 34'], '56 789'));
cek('pecah dengan kata ditolak', kontak_nomor_terpecah(['nol delapan satu dua', 'tiga empat'], 'lima enam tujuh'));
cek('pecah terputus obrolan tidak dihitung', !kontak_nomor_terpecah(['0812', 'halo kak gimana kabarnya', '3456'], '78'));
cek('angka di obrolan biasa tidak dihitung', !kontak_nomor_terpecah(['jam 8 ya', 'umur 21'], 'kamar 1203'));
cek('angka pendek berturut aman', !kontak_nomor_terpecah(['1', '2'], '3'));
cek('pesan baru bukan angka', !kontak_nomor_terpecah(['0812', '3456'], 'eh salah'));

echo "\n$lulus lulus, $gagal gagal\n";
exit($gagal ? 1 : 0);
