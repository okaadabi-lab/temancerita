<?php
/**
 * Uji tiga perubahan 13 Okt 2026:
 *
 *  1. Order tanpa login (pemesan tamu).
 *  2. Masuk satu pintu untuk customer dan talent.
 *  3. Gerbang isi halaman admin: uang dan dokumen identitas khusus pemilik.
 *
 * Semua baris uji dibuat lalu dihapus lagi oleh berkas ini. Email dan nomor
 * yang dipakai sengaja memakai pola .test dan 62899000xxxx supaya tidak pernah
 * bentrok dengan data sungguhan.
 *
 * Jalankan dari CLI:  php tests/uji-tamu-dan-masuk.php
 */
if (PHP_SAPI !== 'cli' && !defined('TC_UJI_HTTP')) { http_response_code(404); exit; }

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin.php';
require_once __DIR__ . '/../includes/orders.php';
require_once __DIR__ . '/../includes/level-customer.php';

$pdo = temancerita_db();
$lulus = 0; $gagal = 0;

function cek(string $nama, bool $benar, string $info = ''): void
{
    global $lulus, $gagal;
    if ($benar) { $lulus++; echo "  ok   $nama\n"; }
    else        { $gagal++; echo "  GAGAL $nama " . $info . "\n"; }
}

$sufiks = 'u' . substr((string) time(), -6);
$emailTamu   = 'tamu.' . $sufiks . '@uji.temanceritaa.test';
$emailAkun   = 'akun.' . $sufiks . '@uji.temanceritaa.test';
$emailDua    = 'dua.'  . $sufiks . '@uji.temanceritaa.test';
$hpTamu      = '0899000' . substr($sufiks, -4);
$hpAkun      = '0899001' . substr($sufiks, -4);
$hpDua       = '0899002' . substr($sufiks, -4);
$sandi       = 'SandiUji12345';
$bersihkanC  = [];
$bersihkanT  = [];

/* ─────────────────────────────────────────────────────────────────────── */
echo "\n== 0. Kolom yang dibutuhkan ==\n";

$kolomTamu = false;
try {
    $pdo->query('SELECT tamu FROM customers LIMIT 1');
    $kolomTamu = true;
} catch (Throwable $e) {
    $kolomTamu = false;
}
cek('kolom customers.tamu sudah ada', $kolomTamu, 'jalankan sql/2026-10-13-tamu-dan-tes-versi.sql dulu');

$indeksTes = false;
foreach ($pdo->query('SHOW INDEX FROM tes_hasil') as $r) {
    if ($r['Key_name'] === 'uniq_tes_talent_versi') { $indeksTes = true; }
}
cek('indeks tes_hasil sudah per (talent_id, versi)', $indeksTes, 'jalankan sql/2026-10-13-tamu-dan-tes-versi.sql dulu');

if (!$kolomTamu) {
    echo "\nHasil: $lulus lulus, $gagal gagal (dihentikan, migrasi belum jalan)\n";
    exit(1);
}

/* ─────────────────────────────────────────────────────────────────────── */
echo "\n== 1. Pemesan tamu ==\n";

$t1 = tamu_customer($pdo, 'Tamu Uji', $hpTamu, '');
cek('tamu tanpa email berhasil dibuat', $t1['success'] === true, json_encode($t1['errors']));
$idTamu = (int) ($t1['customer_id'] ?? 0);
if ($idTamu) { $bersihkanC[] = $idTamu; }

$row = $pdo->query('SELECT * FROM customers WHERE id = ' . $idTamu)->fetch();
cek('baris tamu ditandai tamu = 1', (int) ($row['tamu'] ?? 0) === 1);
cek('baris tamu tidak punya sandi', (string) ($row['password_hash'] ?? 'x') === '');
cek('nomornya dinormalkan ke 62', str_starts_with((string) $row['phone'], '62'), (string) $row['phone']);
cek('email bayangan dipakai', str_ends_with((string) $row['email'], '@tamu.temanceritaa.com'), (string) $row['email']);

$t2 = tamu_customer($pdo, 'Tamu Uji Lagi', $hpTamu, '');
cek('tamu dengan nomor sama dipakai ulang, bukan bikin baris baru', (int) $t2['customer_id'] === $idTamu);

$t3 = tamu_customer($pdo, 'X', '08', '');
cek('nama terlalu pendek dan nomor ngawur ditolak', $t3['success'] === false && count($t3['errors']) === 2, json_encode($t3['errors']));

cek('tamu tidak pernah dapat potongan level', lvc_diskon_untuk_order($pdo, $idTamu) === 0);
cek('tamu tidak bisa masuk walau sandinya ditebak kosong', masuk_satu_pintu($pdo, (string) $row['email'], '')['success'] === false);

/* ─────────────────────────────────────────────────────────────────────── */
echo "\n== 2. Tamu yang kemudian mendaftar ==\n";

$t4 = tamu_customer($pdo, 'Calon Akun', $hpAkun, $emailAkun);
cek('tamu dengan email sungguhan berhasil dibuat', $t4['success'] === true, json_encode($t4['errors']));
$idCalon = (int) ($t4['customer_id'] ?? 0);
if ($idCalon) { $bersihkanC[] = $idCalon; }

$daftar = register_customer($pdo, 'Calon Akun', $emailAkun, $hpAkun, $sandi);
cek('mendaftar dengan email yang sama diterima', $daftar['success'] === true, json_encode($daftar['errors']));
cek('barisnya dinaikkan, bukan dibuat baru', ($daftar['naik_dari_tamu'] ?? false) === true);
$sesudah = $pdo->query('SELECT * FROM customers WHERE id = ' . $idCalon)->fetch();
cek('baris yang sama dipakai, jadi riwayat order ikut terbawa', (int) $sesudah['id'] === $idCalon);
cek('penanda tamu dilepas', (int) $sesudah['tamu'] === 0);
cek('sandinya terpasang', $sesudah['password_hash'] !== '' && password_verify($sandi, (string) $sesudah['password_hash']));
cek('tidak ada baris customer kembar untuk email itu',
    (int) $pdo->query("SELECT COUNT(*) FROM customers WHERE email = " . $pdo->quote($emailAkun))->fetchColumn() === 1);

$t5 = tamu_customer($pdo, 'Orang Lain', $hpDua, $emailAkun);
cek('email yang sudah jadi akun ditolak di jalur tamu', $t5['success'] === false);
cek('pesannya mengarahkan masuk, bukan sekadar menolak', str_contains(implode(' ', $t5['errors']), 'Masuk dulu'), implode(' ', $t5['errors']));

/* ─────────────────────────────────────────────────────────────────────── */
echo "\n== 3. Masuk satu pintu ==\n";

$_SESSION = [];
$m1 = masuk_satu_pintu($pdo, $emailAkun, $sandi);
cek('customer bisa masuk', $m1['success'] === true && $m1['peran'] === ['customer'], json_encode($m1));
cek('sesi customer terpasang', !empty($_SESSION['customer_id']));
cek('sesi talent tidak ikut terpasang', empty($_SESSION['talent_id']));

$_SESSION = [];
$m2 = masuk_satu_pintu($pdo, $emailAkun, 'sandi-salah-sekali');
cek('sandi salah ditolak', $m2['success'] === false);
cek('sesi tetap kosong setelah ditolak', empty($_SESSION['customer_id']) && empty($_SESSION['talent_id']));

/* Talent uji dengan email yang sama persis seperti customer di atas. */
$hash = password_hash($sandi, PASSWORD_BCRYPT);
$pdo->prepare(
    'INSERT INTO talents (name, email, email_norm, phone, password_hash, age, gender, city, bio, rate_text, rate_per_hour, services,
        is_approved, is_active, is_verified, screening_status, ktp_status, akun_uji, created_at)
     VALUES (?, ?, ?, ?, ?, 23, ?, ?, ?, ?, ?, ?, 1, 1, 1, ?, ?, 1, NOW())'
)->execute(['Talent Dua Peran', $emailAkun, daftar_norm_email($emailAkun), normalize_id_phone($hpDua), $hash,
            'P', 'Bandung', 'Akun uji otomatis.', 'Rp 20rb/jam', 20000, 'chat', 'diterima', 'belum']);
$idTalent = (int) $pdo->lastInsertId();
$bersihkanT[] = $idTalent;

$_SESSION = [];
$m3 = masuk_satu_pintu($pdo, $emailAkun, $sandi);
cek('email yang punya dua peran membuka dua-duanya', $m3['success'] === true && count($m3['peran']) === 2, json_encode($m3['peran']));
cek('sesi customer dan talent sama-sama terpasang', !empty($_SESSION['customer_id']) && !empty($_SESSION['talent_id']));
cek('peran_sesi() melaporkan dua peran', count(peran_sesi()) === 2);
cek('tujuannya dashboard customer dulu', masuk_tujuan($m3['peran']) === 'dashboard-customer.php');
cek('yang cuma talent diarahkan ke dashboard talent', masuk_tujuan(['talent']) === 'dashboard-talent.php');

logout_semua();
cek('keluar membersihkan dua peran sekaligus', peran_sesi() === []);

/* ─────────────────────────────────────────────────────────────────────── */
echo "\n== 4. Talent memesan talent lain ==\n";

$pdo->prepare(
    'INSERT INTO talents (name, email, email_norm, phone, password_hash, age, gender, city, bio, rate_text, rate_per_hour, services,
        is_approved, is_active, is_verified, screening_status, ktp_status, akun_uji, created_at)
     VALUES (?, ?, ?, ?, ?, 24, ?, ?, ?, ?, ?, ?, 1, 1, 1, ?, ?, 1, NOW())'
)->execute(['Talent Pemesan', $emailDua, daftar_norm_email($emailDua), normalize_id_phone($hpDua), $hash,
            'L', 'Depok', 'Akun uji otomatis.', 'Rp 20rb/jam', 20000, 'chat', 'diterima', 'belum']);
$idTalent2 = (int) $pdo->lastInsertId();
$bersihkanT[] = $idTalent2;
$talent2 = $pdo->query('SELECT * FROM talents WHERE id = ' . $idTalent2)->fetch();

$cid = customer_untuk_talent($pdo, $talent2);
cek('sisi customer talent dibuat otomatis', is_int($cid) && $cid > 0);
if ($cid) { $bersihkanC[] = $cid; }
$cbaris = $pdo->query('SELECT * FROM customers WHERE id = ' . (int) $cid)->fetch();
cek('emailnya sama dengan akun talent', (string) $cbaris['email'] === $emailDua);
cek('bukan baris tamu, jadi dia tetap dapat potongan level', (int) $cbaris['tamu'] === 0);
cek('sandinya ikut, jadi dia bisa masuk tanpa membuat sandi baru', password_verify($sandi, (string) $cbaris['password_hash']));
cek('dipanggil dua kali tidak membuat baris kedua', customer_untuk_talent($pdo, $talent2) === $cid);

$_SESSION = [];
$m4 = masuk_satu_pintu($pdo, $emailDua, $sandi);
cek('setelah itu dia masuk sekali dan dapat dua dashboard', count($m4['peran']) === 2, json_encode($m4['peran']));
logout_semua();

/* ─────────────────────────────────────────────────────────────────────── */
echo "\n== 5. Gerbang admin ==\n";

$_SESSION['admin_peran'] = 'pemilik';
cek('pemilik melihat angka uang', admin_boleh_uang() === true);
cek('pemilik membuka dokumen identitas', admin_boleh_identitas() === true);

$_SESSION['admin_peran'] = 'staf';
cek('staf tidak melihat angka uang', admin_boleh_uang() === false);
cek('staf tidak membuka dokumen identitas', admin_boleh_identitas() === false);

$_SESSION['admin_peran'] = 'hrd';
cek('hrd tidak melihat angka uang', admin_boleh_uang() === false);
cek('hrd tidak membuka dokumen identitas', admin_boleh_identitas() === false);
unset($_SESSION['admin_peran']);

$halaman = [
    'penarikan.php'            => 'require_admin_uang',
    'level.php'                => 'require_admin_uang',
    'level-customer.php'       => 'require_admin_uang',
    'verifikasi-identitas.php' => 'require_admin_identitas',
    'lihat-ktp.php'            => 'require_admin_identitas',
];
foreach ($halaman as $berkas => $penjaga) {
    $isi = (string) @file_get_contents(__DIR__ . '/../admin/' . $berkas);
    cek("admin/$berkas dijaga $penjaga", str_contains($isi, $penjaga . '()'));
}
$ta = (string) @file_get_contents(__DIR__ . '/../admin/talent-aktif.php');
cek('aksi verifikasi KTP ditolak juga di sisi server', str_contains($ta, "['verif', 'batal_verif'], true) && !admin_boleh_identitas()"));

/* ─────────────────────────────────────────────────────────────────────── */
echo "\n== 6. Halaman yang berubah ==\n";

$co = (string) @file_get_contents(__DIR__ . '/../create-order.php');
cek('create-order.php tidak lagi mewajibkan login', !str_contains($co, 'require_customer_login();'));
cek('create-order.php melayani pemesan tamu', str_contains($co, 'tamu_customer('));
cek('create-order.php membuatkan sisi customer untuk talent', str_contains($co, 'customer_untuk_talent('));

$ix = (string) @file_get_contents(__DIR__ . '/../index.php');
cek('jendela pesan di beranda punya isian tamu', str_contains($ix, 'name="tamu_hp"'));
cek('ajakan masuk masih ada di jendela pesan', str_contains($ix, 'masuk dulu'));

$ro = (string) @file_get_contents(__DIR__ . '/../rental-offline.php');
cek('jendela rental offline punya isian tamu', str_contains($ro, 'name="tamu_hp"'));

cek('masuk.php ada', is_file(__DIR__ . '/../masuk.php'));
$lc = (string) @file_get_contents(__DIR__ . '/../login-customer.php');
$lt = (string) @file_get_contents(__DIR__ . '/../login-talent.php');
cek('login-customer.php mengalihkan ke masuk.php', str_contains($lc, "redirect('masuk.php'"));
cek('login-talent.php mengalihkan ke masuk.php', str_contains($lt, "redirect('masuk.php'"));

$ht = (string) @file_get_contents(__DIR__ . '/../.htaccess');
cek('alamat pendek /masuk terdaftar', str_contains($ht, 'RewriteRule ^masuk$ masuk.php'));
cek('alamat lama /masuk-talent dialihkan', str_contains($ht, '^masuk-talent/?$ /masuk'));

$hd = (string) @file_get_contents(__DIR__ . '/../includes/header.php');
cek('menu atas punya pemilih dua dashboard', str_contains($hd, '$__nav_customer && $__nav_talent'));

$sisa = [];
foreach (glob(__DIR__ . '/../*.php') as $f) {
    if (in_array(basename($f), ['login-customer.php', 'login-talent.php'], true)) { continue; }
    $isi = (string) @file_get_contents($f);
    if (preg_match('/href="login-(customer|talent)\.php|redirect\(\'login-(customer|talent)\.php/', $isi)) {
        $sisa[] = basename($f);
    }
}
cek('tidak ada lagi halaman yang menunjuk login lama', $sisa === [], implode(', ', $sisa));

/* ─────────────────────────────────────────────────────────────────────── */
echo "\n== 7. Tes seleksi, dua versi berdampingan ==\n";

$pdo->prepare("INSERT INTO tes_hasil (talent_id, versi, mulai_pada, jawaban, status, keputusan, created_at)
               VALUES (?, 1, NOW(), '{}', 'selesai', 'menunggu', NOW())")->execute([$idTalent]);
$mulai = tes2_mulai($pdo, $idTalent);
cek('talent yang punya hasil versi 1 tetap bisa memulai tes Batch 2', ($mulai['ok'] ?? false) === true,
    (string) ($mulai['error'] ?? ''));
cek('sekarang dia punya dua baris, satu per versi',
    (int) $pdo->query("SELECT COUNT(*) FROM tes_hasil WHERE talent_id = $idTalent")->fetchColumn() === 2);
$lagi = tes2_mulai($pdo, $idTalent);
cek('menekan Mulai dua kali mengembalikan tes yang sama, bukan galat',
    ($lagi['ok'] ?? false) === true && (int) $lagi['hasil']['id'] === (int) $mulai['hasil']['id']);
cek('tes_hasil_talent() tetap mengambil baris versi 1',
    (int) (tes_hasil_talent($pdo, $idTalent)['versi'] ?? 0) === 1);

/* ─────────────────────────────────────────────────────────────────────── */
echo "\n== 8. Bersih-bersih ==\n";

if ($bersihkanT) {
    $dT = implode(',', array_map('intval', $bersihkanT));
    $pdo->exec("DELETE FROM tes_hasil WHERE talent_id IN ($dT)");
    $pdo->exec("DELETE FROM talents WHERE id IN ($dT)");
    cek('talent uji terhapus', (int) $pdo->query("SELECT COUNT(*) FROM talents WHERE id IN ($dT)")->fetchColumn() === 0);
    cek('hasil tes uji terhapus', (int) $pdo->query("SELECT COUNT(*) FROM tes_hasil WHERE talent_id IN ($dT)")->fetchColumn() === 0);
}
if ($bersihkanC) {
    $dC = implode(',', array_map('intval', array_unique($bersihkanC)));
    $pdo->exec("DELETE FROM orders WHERE customer_id IN ($dC)");
    $pdo->exec("DELETE FROM customers WHERE id IN ($dC)");
    cek('customer uji terhapus', (int) $pdo->query("SELECT COUNT(*) FROM customers WHERE id IN ($dC)")->fetchColumn() === 0);
}

echo "\nHasil: $lulus lulus, $gagal gagal\n";
