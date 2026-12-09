<?php
/**
 * Uji akun admin per orang.
 * Jalankan dari CLI:  php tests/uji-admin.php
 * Membuat akun contoh lalu menghapusnya. Akun pemilik sungguhan tidak disentuh.
 */
if (PHP_SAPI !== 'cli' && !defined('TC_UJI_HTTP')) { http_response_code(404); exit; }
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin.php';

$lulus = 0; $gagal = 0;
function cek(string $nama, bool $benar, string $info = ''): void
{
    global $lulus, $gagal;
    if ($benar) { $lulus++; echo "  ok   $nama\n"; } else { $gagal++; echo "  GAGAL $nama $info\n"; }
}
$pdo = temancerita_db();
if (session_status() !== PHP_SESSION_ACTIVE) { @session_start(); }
$pdo->exec("DELETE FROM admin_users WHERE username LIKE 'uji.admin.%'");

echo "\n== Tabel dan pemilik ==\n";
cek('tabel admin_users ada', admin_tabel_ada($pdo));
$pemilik = (int) $pdo->query("SELECT COUNT(*) FROM admin_users WHERE peran = 'pemilik' AND aktif = 1")->fetchColumn();
cek('ada minimal satu pemilik aktif', $pemilik >= 1, (string) $pemilik);
$akunLama = $pdo->query("SELECT * FROM admin_users WHERE username = " . $pdo->quote(strtolower(ADMIN_USERNAME)))->fetch(PDO::FETCH_ASSOC);
cek('akun pemilik dari config sudah dipindahkan ke tabel', (bool) $akunLama);
// Pemilik boleh sudah mengganti sandinya lewat Akun saya, jadi yang dipastikan hanya bentuk hash-nya.
cek('sandi pemilik tersimpan sebagai hash bcrypt', $akunLama && str_starts_with((string) $akunLama['password_hash'], '$2y$'));

echo "\n== Membuat akun ==\n";
$r = admin_buat($pdo, 'Uji Admin Spasi', 'Uji', 'staf', 'uji');
cek('username dengan spasi atau huruf besar ditolak', !$r['ok']);
$r = admin_buat($pdo, 'uji.admin.satu', '', 'staf', 'uji');
cek('nama kosong ditolak', !$r['ok']);
$r = admin_buat($pdo, 'uji.admin.satu', 'Uji Satu', 'dewa', 'uji');
cek('peran tak dikenal ditolak', !$r['ok']);
$r = admin_buat($pdo, 'uji.admin.satu', 'Uji Satu', 'staf', 'uji');
cek('akun staf dibuat', $r['ok'], (string) $r['error']);
$sandi1 = (string) $r['sandi'];
$id1 = (int) $r['id'];
cek('sandi sementara berpola empat huruf strip empat angka', preg_match('/^[a-z]{4}-[0-9]{4}$/', $sandi1) === 1, $sandi1);
$r2 = admin_buat($pdo, 'uji.admin.satu', 'Uji Dua', 'staf', 'uji');
cek('username kembar ditolak', !$r2['ok']);
$baris = $pdo->query('SELECT * FROM admin_users WHERE id = ' . $id1)->fetch(PDO::FETCH_ASSOC);
cek('akun baru wajib ganti sandi', (int) $baris['harus_ganti'] === 1);
cek('sandi tersimpan sebagai hash, bukan teks', strpos((string) $baris['password_hash'], $sandi1) === false);

echo "\n== Masuk ==\n";
cek('sandi sementara bisa dipakai masuk', admin_cari_akun($pdo, 'uji.admin.satu', $sandi1) !== null);
cek('username huruf besar tetap dikenali', admin_cari_akun($pdo, 'UJI.ADMIN.SATU', $sandi1) !== null);
cek('sandi salah ditolak', admin_cari_akun($pdo, 'uji.admin.satu', 'salah-0000') === null);
cek('username tak ada ditolak', admin_cari_akun($pdo, 'uji.admin.tidak.ada', $sandi1) === null);
$_SESSION = [];
cek('authenticate_admin lewat tabel berhasil', authenticate_admin('uji.admin.satu', $sandi1, $pdo));
cek('sesi menyimpan nama, peran, dan penanda wajib ganti', ($_SESSION['admin_nama'] ?? '') === 'uji.admin.satu' && ($_SESSION['admin_peran'] ?? '') === 'staf' && !empty($_SESSION['admin_harus_ganti']));
cek('helper nama aktif memakai akun yang masuk', admin_nama_aktif() === 'uji.admin.satu');
cek('staf bukan pemilik', !admin_adalah_pemilik());
$_SESSION = [];
cek('sandi bersama lama dari config tidak bisa dipakai atas nama akun tabel', !authenticate_admin('uji.admin.satu', 'apa-saja', $pdo));
$_SESSION = [];
cek('username config dengan sandi salah tetap ditolak', !authenticate_admin(ADMIN_USERNAME, 'sandi-salah-' . bin2hex(random_bytes(4)), $pdo));
$_SESSION = [];

echo "\n== Ganti sandi sendiri ==\n";
cek('sandi lama salah ditolak', !admin_ganti_sandi_sendiri($pdo, $id1, 'salah', 'SandiBaruKuat123', 'SandiBaruKuat123')['ok']);
cek('sandi baru terlalu pendek ditolak', !admin_ganti_sandi_sendiri($pdo, $id1, $sandi1, 'pendek', 'pendek')['ok']);
cek('ulangan tidak sama ditolak', !admin_ganti_sandi_sendiri($pdo, $id1, $sandi1, 'SandiBaruKuat123', 'SandiBaruKuat124')['ok']);
$pdo->prepare('UPDATE admin_users SET password_hash = ? WHERE id = ?')->execute([password_hash('SandiLama1234', PASSWORD_DEFAULT), $id1]);
cek('sama dengan sandi lama ditolak', !admin_ganti_sandi_sendiri($pdo, $id1, 'SandiLama1234', 'SandiLama1234', 'SandiLama1234')['ok']);
$pdo->prepare('UPDATE admin_users SET password_hash = ? WHERE id = ?')->execute([password_hash($sandi1, PASSWORD_DEFAULT), $id1]);
$g = admin_ganti_sandi_sendiri($pdo, $id1, $sandi1, 'SandiBaruKuat123', 'SandiBaruKuat123');
cek('ganti sandi yang benar diterima', $g['ok'], (string) $g['error']);
$baris = $pdo->query('SELECT * FROM admin_users WHERE id = ' . $id1)->fetch(PDO::FETCH_ASSOC);
cek('penanda wajib ganti dilepas', (int) $baris['harus_ganti'] === 0);
cek('sandi sementara tidak berlaku lagi', admin_cari_akun($pdo, 'uji.admin.satu', $sandi1) === null);
cek('sandi baru berlaku', admin_cari_akun($pdo, 'uji.admin.satu', 'SandiBaruKuat123') !== null);

echo "\n== Reset oleh pemilik dan nonaktif ==\n";
$sandi2 = admin_reset_sandi($pdo, $id1);
cek('pemilik bisa membuat sandi sementara baru', $sandi2 !== null && $sandi2 !== $sandi1);
cek('setelah reset, wajib ganti lagi', (int) $pdo->query('SELECT harus_ganti FROM admin_users WHERE id = ' . $id1)->fetchColumn() === 1);
cek('sandi pilihan sendiri tadi tidak berlaku lagi', admin_cari_akun($pdo, 'uji.admin.satu', 'SandiBaruKuat123') === null);
cek('nonaktifkan staf berhasil', admin_set_aktif($pdo, $id1, false)['ok']);
cek('akun nonaktif tidak bisa masuk walau sandinya benar', admin_cari_akun($pdo, 'uji.admin.satu', (string) $sandi2) === null);
cek('aktifkan lagi', admin_set_aktif($pdo, $id1, true)['ok'] && admin_cari_akun($pdo, 'uji.admin.satu', (string) $sandi2) !== null);
$r3 = admin_buat($pdo, 'uji.admin.pemilik', 'Uji Pemilik', 'pemilik', 'uji');
$id3 = (int) $r3['id'];
$pemilikAktif = (int) $pdo->query("SELECT COUNT(*) FROM admin_users WHERE peran = 'pemilik' AND aktif = 1")->fetchColumn();
cek('pemilik kedua bisa dinonaktifkan selama masih ada pemilik lain', $pemilikAktif >= 2 && admin_set_aktif($pdo, $id3, false)['ok']);
$pdo->prepare('UPDATE admin_users SET aktif = 0 WHERE id = ?')->execute([$id3]);
$idPemilikAsli = (int) $pdo->query("SELECT id FROM admin_users WHERE peran = 'pemilik' AND aktif = 1 ORDER BY id LIMIT 1")->fetchColumn();
$sisaPemilik = (int) $pdo->query("SELECT COUNT(*) FROM admin_users WHERE peran = 'pemilik' AND aktif = 1")->fetchColumn();
cek('pemilik terakhir yang aktif tidak bisa dinonaktifkan', $sisaPemilik !== 1 || !admin_set_aktif($pdo, $idPemilikAsli, false)['ok']);
cek('pemilik asli tetap aktif', (int) $pdo->query('SELECT aktif FROM admin_users WHERE id = ' . $idPemilikAsli)->fetchColumn() === 1);

echo "\n== Halaman ==\n";
$tim = file_get_contents(__DIR__ . '/../admin/tim.php');
cek('halaman tim hanya untuk pemilik', strpos($tim, 'require_admin_pemilik()') !== false);
cek('halaman tim memakai CSRF', strpos($tim, 'csrf_require()') !== false);
$auth = file_get_contents(__DIR__ . '/../includes/auth.php');
cek('akun wajib ganti sandi diarahkan ke akun.php', strpos($auth, "redirect('akun.php?wajib=1')") !== false);
$nav = file_get_contents(__DIR__ . '/../includes/admin-nav.php');
cek('menu Tim admin hanya tampil untuk pemilik', strpos($nav, "if (admin_adalah_pemilik())") !== false);
$hal = ['index','order','penarikan','level','tes-hasil','email-settings','email-log','keamanan','reset-darurat','wa-blast','undangan-email','google-sheets','tim','akun'];
$semuaNav = true;
foreach ($hal as $h) { if (strpos(file_get_contents(__DIR__ . '/../admin/' . $h . '.php'), 'admin-nav.php') === false) { $semuaNav = false; } }
cek('semua halaman admin memakai navigasi bersama', $semuaNav);
$idx = file_get_contents(__DIR__ . '/../admin/index.php');
cek('deretan tombol lama di kepala admin sudah hilang', strpos($idx, 'class="dash-header"') === false && strpos($idx, 'Hubungkan Google Sheets') === false);
cek('halaman talent punya saringan dan pencarian', strpos($idx, 'id="saringTalent"') !== false && strpos($idx, 'id="cariTalent"') !== false);

echo "\n== Bersih-bersih ==\n";
$pdo->exec("DELETE FROM admin_users WHERE username LIKE 'uji.admin.%'");
cek('akun uji dihapus', (int) $pdo->query("SELECT COUNT(*) FROM admin_users WHERE username LIKE 'uji.admin.%'")->fetchColumn() === 0);
$_SESSION = [];

echo "\n----------------------------------------\n";
echo "Lulus: $lulus   Gagal: $gagal\n";
echo "----------------------------------------\n\n";
if (PHP_SAPI === 'cli') { exit($gagal === 0 ? 0 : 1); }
