<?php
/**
 * Uji peran "Admin order", ganti peran, dan hapus akun admin (19 Nov 2026).
 * SQLite di memori, tidak menyentuh database asli.
 * Jalankan: php tests/uji-peran-admin.php
 */
if (PHP_SAPI !== 'cli' && !defined('TC_UJI_HTTP')) { http_response_code(404); exit; }
error_reporting(E_ALL);
$lulus = 0; $gagal = 0;
function cek(string $nama, bool $benar, string $info = ''): void
{
    global $lulus, $gagal;
    if ($benar) { $lulus++; echo "  ok    $nama\n"; } else { $gagal++; echo "  GAGAL $nama $info\n"; }
}
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
function temancerita_db(): PDO { global $pdo; return $pdo; }
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/admin.php';

$pdo->exec("CREATE TABLE admin_users (id INTEGER PRIMARY KEY, username TEXT UNIQUE, nama TEXT, password_hash TEXT, peran TEXT NOT NULL DEFAULT 'staf',
            aktif INT DEFAULT 1, harus_ganti INT DEFAULT 0, dibuat_oleh TEXT, created_at TEXT, terakhir_masuk TEXT)");
$tambah = $pdo->prepare('INSERT INTO admin_users (id, username, nama, password_hash, peran, aktif) VALUES (?, ?, ?, ?, ?, ?)');
$tambah->execute([1, 'oka', 'Oka', 'x', 'pemilik', 1]);
$tambah->execute([2, 'ranty', 'Ranty', 'x', 'staf', 1]);
$tambah->execute([3, 'hrd1', 'Hrd Satu', 'x', 'hrd', 1]);
$tambah->execute([4, 'pemilik2', 'Pemilik Lama', 'x', 'pemilik', 0]);
$peran = static fn (int $id) => (string) $pdo->query('SELECT peran FROM admin_users WHERE id = ' . $id)->fetchColumn();

echo "A. Daftar peran\n";
cek('peran admin terdaftar', (ADMIN_PERAN['admin'] ?? '') === 'Admin order');
cek('setiap peran punya penjelasan', array_keys(ADMIN_PERAN_KET) == array_keys(ADMIN_PERAN) || !array_diff(array_keys(ADMIN_PERAN), array_keys(ADMIN_PERAN_KET)));
cek('peran lama tetap ada', isset(ADMIN_PERAN['pemilik'], ADMIN_PERAN['staf'], ADMIN_PERAN['hrd']));

echo "B. Halaman yang boleh dibuka\n";
$_SESSION['admin_peran'] = 'admin';
foreach (['order.php', 'lihat-bukti.php', 'talent-aktif.php', 'akun.php', 'logout.php'] as $h) {
    cek("admin order boleh $h", admin_halaman_boleh($h));
}
foreach (['index.php', 'penarikan.php', 'level.php', 'level-customer.php', 'verifikasi-identitas.php', 'lihat-ktp.php',
          'offline-date.php', 'tes-hasil.php', 'interview.php', 'tim.php', 'pengaturan-qris.php', 'pengaturan-telegram.php',
          'pengaturan-google.php', 'reset-darurat.php', 'keamanan.php', 'export-talents.php', 'undangan-email.php'] as $h) {
    cek("admin order DITOLAK $h", !admin_halaman_boleh($h));
}
cek('halaman awal admin order = order.php', admin_halaman_awal() === 'order.php');
cek('admin order tidak boleh lihat uang (penghasilan, omzet, penarikan)', !admin_boleh_uang());
cek('admin order tidak boleh lihat KTP', !admin_boleh_identitas());
cek('admin order bukan pemilik', !admin_adalah_pemilik());
$_SESSION['admin_peran'] = 'hrd';
cek('HRD tetap seperti dulu: tes-hasil boleh', admin_halaman_boleh('tes-hasil.php') && !admin_halaman_boleh('order.php'));
cek('halaman awal HRD = tes-hasil.php', admin_halaman_awal() === 'tes-hasil.php');
$_SESSION['admin_peran'] = 'staf';
cek('staf tetap bebas halaman operasional', admin_halaman_boleh('talent-aktif.php') && admin_halaman_awal() === 'index.php');
$_SESSION['admin_peran'] = 'pemilik';
cek('pemilik boleh semua', admin_halaman_boleh('tim.php') && admin_boleh_uang());

echo "C. Menu admin order\n";
$_SESSION['admin_peran'] = 'admin';
$sumberNav = (string) file_get_contents(__DIR__ . '/../includes/admin-nav.php');
cek('menu disaring untuk semua peran terbatas', str_contains($sumberNav, 'isset(ADMIN_PERAN_TERBATAS[admin_peran_aktif()])'));
cek('logo menu mengarah ke halaman awal peran', str_contains($sumberNav, 'admin_halaman_awal()'));
$sumberAuth = (string) file_get_contents(__DIR__ . '/../includes/auth.php');
cek('gerbang halaman memakai daftar peran terbatas', str_contains($sumberAuth, 'admin_halaman_boleh(basename') && str_contains($sumberAuth, "require_once __DIR__ . '/admin.php';"));
cek('login mengarah ke halaman awal peran', str_contains((string) file_get_contents(__DIR__ . '/../admin/login.php'), 'redirect(admin_halaman_awal())'));

$ta = (string) file_get_contents(__DIR__ . '/../admin/talent-aktif.php');
cek('talent aktif: admin order hanya lihat', str_contains($ta, '$hanyaLihat = admin_adalah_admin_order();'));
cek('talent aktif: kiriman admin order ditolak server', (bool) preg_match('/csrf_require\(\);\s*if \(\$hanyaLihat\) \{/', $ta));
cek('talent aktif: tombol ubah data dibungkus mode lihat', substr_count($ta, '<?php if (!$hanyaLihat): ?>') >= 3);
cek('talent aktif: tombol Chat WhatsApp tetap ada untuk semua', str_contains($ta, 'href="https://wa.me/<?= e($wa) ?>"'));

echo "D. Ganti peran\n";
$h = admin_set_peran($pdo, 2, 'admin', 1);
cek('Ranty jadi admin order', $h['ok'] && $peran(2) === 'admin', (string) $h['error']);
cek('peran tak dikenal ditolak', !admin_set_peran($pdo, 2, 'raja', 1)['ok'] && $peran(2) === 'admin');
cek('tidak bisa ganti peran sendiri', !admin_set_peran($pdo, 1, 'staf', 1)['ok'] && $peran(1) === 'pemilik');
cek('pemilik aktif terakhir tidak bisa diturunkan', !admin_set_peran($pdo, 1, 'staf', 2)['ok'] && $peran(1) === 'pemilik');
cek('pemilik nonaktif boleh diturunkan', admin_set_peran($pdo, 4, 'staf', 1)['ok'] && $peran(4) === 'staf');
cek('id tak ada ditolak', !admin_set_peran($pdo, 99, 'staf', 1)['ok']);

echo "E. Hapus akun\n";
cek('tidak bisa hapus diri sendiri', !admin_hapus($pdo, 1, 1)['ok']);
$h = admin_hapus($pdo, 1, 3);
cek('pemilik aktif terakhir tidak bisa dihapus', !$h['ok'] && $peran(1) === 'pemilik');
$h = admin_hapus($pdo, 3, 1);
cek('akun HRD terhapus', $h['ok'] && (int) $pdo->query('SELECT COUNT(*) FROM admin_users WHERE id = 3')->fetchColumn() === 0);
cek('data akun terhapus dikembalikan untuk log', ($h['akun']['username'] ?? '') === 'hrd1');
cek('hapus id tak ada ditolak', !admin_hapus($pdo, 3, 1)['ok']);
cek('akun lain utuh', (int) $pdo->query('SELECT COUNT(*) FROM admin_users')->fetchColumn() === 3);

echo "F. Kolom peran di MySQL\n";
admin_pastikan_kolom_peran($pdo);
cek('di SQLite tidak menjalankan ALTER (aman)', true);
$sumberAdmin = (string) file_get_contents(__DIR__ . '/../includes/admin.php');
cek('ALTER menambah admin tanpa membuang peran lama', str_contains($sumberAdmin, "ENUM('pemilik','staf','hrd','admin')"));
$sumberTim = (string) file_get_contents(__DIR__ . '/../admin/tim.php');
cek('halaman Tim memastikan kolom peran', str_contains($sumberTim, 'admin_pastikan_kolom_peran($pdo);'));
cek('halaman Tim punya tombol Hapus dengan konfirmasi', str_contains($sumberTim, 'name="aksi" value="hapus"') && str_contains($sumberTim, 'untuk selamanya'));
cek('halaman Tim punya pilihan ganti peran', str_contains($sumberTim, 'name="aksi" value="peran"'));
cek('halaman Tim tetap khusus pemilik', str_contains($sumberTim, 'require_admin_pemilik();'));

echo "\nHasil: $lulus lulus, $gagal gagal\n";
exit($gagal ? 1 : 0);
