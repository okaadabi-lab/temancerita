<?php
/** Uji mood harian (12 Des 2026). SQLite di memori. Jalankan: php tests/uji-mood.php */
if (PHP_SAPI !== 'cli' && !defined('TC_UJI_HTTP')) { http_response_code(404); exit; }
error_reporting(E_ALL);
date_default_timezone_set('Asia/Jakarta');
$lulus = 0; $gagal = 0;
function cek(string $nama, bool $benar, string $info = ''): void
{
    global $lulus, $gagal;
    if ($benar) { $lulus++; echo "  ok    $nama\n"; } else { $gagal++; echo "  GAGAL $nama $info\n"; }
}
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
require_once __DIR__ . '/../includes/mood.php';

cek('tabel dibuat', mood_siap($pdo));
cek('skor 0 ditolak', !mood_simpan($pdo, 'customer', 1, 0)['ok']);
cek('skor 6 ditolak', !mood_simpan($pdo, 'customer', 1, 6)['ok']);
cek('simpan hari ini', mood_simpan($pdo, 'customer', 1, 4, '  lega   habis cerita ')['ok']);
cek('isi ulang menimpa', mood_simpan($pdo, 'customer', 1, 2, 'capek')['ok']);
$r = mood_riwayat($pdo, 'customer', 1);
cek('tetap satu baris hari ini', count($r) === 1 && $r[0]['skor'] === 2 && $r[0]['catatan'] === 'capek', json_encode($r));
mood_simpan($pdo, 'customer', 1, 5, '', date('Y-m-d', strtotime('-1 day')));
mood_simpan($pdo, 'customer', 1, 5, '', date('Y-m-d', strtotime('-2 days')));
mood_simpan($pdo, 'customer', 1, 3, '', date('Y-m-d', strtotime('-4 days')));
mood_simpan($pdo, 'customer', 1, 1, '', date('Y-m-d', strtotime('-40 days')));
$r = mood_riwayat($pdo, 'customer', 1, 30);
cek('riwayat 30 hari tanpa yang lama', count($r) === 4);
cek('urut terbaru dulu', $r[0]['tanggal'] === date('Y-m-d'));
$k = mood_ringkas($r);
cek('beruntun 3 hari', $k['beruntun'] === 3, json_encode($k));
cek('rata-rata 3,8', $k['rata'] === 3.8, json_encode($k));
cek('tersering 5', $k['tersering'] === 5);
cek('akun lain tidak ikut terbaca', mood_riwayat($pdo, 'customer', 2) === [] && mood_riwayat($pdo, 'talent', 1) === []);
cek('catatan dirapikan dan dipotong', mood_simpan($pdo, 'talent', 1, 3, str_repeat('a', 400))['ok'] && mb_strlen((string) mood_riwayat($pdo, 'talent', 1)[0]['catatan']) === 300);
mood_hapus_akun($pdo, 'customer', 1);
cek('hapus akun menghapus semua mood', mood_riwayat($pdo, 'customer', 1, 366) === []);
cek('ringkas kosong aman', mood_ringkas([])['jumlah'] === 0);
echo "\n$lulus lulus, $gagal gagal\n";
exit($gagal ? 1 : 0);
