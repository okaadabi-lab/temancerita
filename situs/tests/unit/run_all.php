<?php
/**
 * Unit tests untuk includes/functions.php dan includes/auth.php.
 * Jalankan: php tests/unit/run_all.php
 * (atau lewat tests/integration/run.mjs kalau PHP tidak tersedia di komputer kamu)
 */

require_once __DIR__ . '/../bootstrap.php';

$GLOBALS['__pass'] = 0;
$GLOBALS['__fail'] = 0;
$GLOBALS['__fail_msgs'] = [];

function ok($cond, string $desc): void
{
    if ($cond) {
        $GLOBALS['__pass']++;
        echo "  ✓ $desc\n";
    } else {
        $GLOBALS['__fail']++;
        $GLOBALS['__fail_msgs'][] = $desc;
        echo "  ✗ $desc\n";
    }
}

function section(string $name): void
{
    echo "\n== $name ==\n";
}

// ============================================================
section('normalize_id_phone');
ok(normalize_id_phone('08123456789') === '628123456789', '0812... -> 62812...');
ok(normalize_id_phone('+6281234567890') === '6281234567890', '+62... dipertahankan');
ok(normalize_id_phone('8123456789') === '628123456789', '812... (tanpa 0/62) -> 62812...');
ok(normalize_id_phone('0812-3456-789') === '628123456789', 'strip simbol non-digit (strip/spasi)');
ok(normalize_id_phone('abc') === null, 'huruf saja -> invalid');
ok(normalize_id_phone('123') === null, 'terlalu pendek -> invalid');

// ============================================================
section('validate_email / validate_password');
ok(validate_email('a@b.com') === true, 'email valid');
ok(validate_email('bukan-email') === false, 'email invalid');
ok(validate_password('12345678') === true, 'password 8 char valid');
ok(validate_password('1234567') === false, 'password 7 char invalid');

// ============================================================
section('CSRF token');
$_SESSION = [];
$t1 = csrf_token();
$t2 = csrf_token();
ok($t1 === $t2, 'token stabil dalam 1 sesi');
ok(csrf_verify($t1) === true, 'verify token benar -> true');
ok(csrf_verify('salah') === false, 'verify token salah -> false');
ok(csrf_verify(null) === false, 'verify token null -> false');

// ============================================================
section('register_customer + authenticate_customer');
$pdo = tc_reset_test_db();

$r = register_customer($pdo, 'Budi Santoso', 'budi@example.com', '08123456789', 'password123');
ok($r['success'] === true, 'register customer sukses dengan data valid');

$r2 = register_customer($pdo, 'Budi Lagi', 'budi@example.com', '08123456780', 'password123');
ok($r2['success'] === false, 'register customer gagal kalau email duplikat');
ok(in_array('Email ini sudah terdaftar. Silakan login.', $r2['errors']), 'pesan error duplikat email sesuai');

$r3 = register_customer($pdo, 'X', 'bukanemail', '123', 'short');
ok($r3['success'] === false, 'register customer gagal dengan data semua invalid');
ok(count($r3['errors']) >= 3, 'mengembalikan banyak pesan error sekaligus (nama, email, phone, password)');

$_SESSION = [];
$auth1 = authenticate_customer($pdo, 'budi@example.com', 'password123');
ok($auth1['success'] === true, 'login customer sukses dengan password benar');
ok(($_SESSION['customer_id'] ?? null) !== null, 'session customer_id ter-set setelah login');

$_SESSION = [];
$auth2 = authenticate_customer($pdo, 'budi@example.com', 'password_salah');
ok($auth2['success'] === false, 'login customer gagal dengan password salah');
ok(empty($_SESSION['customer_id']), 'session TIDAK ter-set kalau password salah');

$auth3 = authenticate_customer($pdo, 'tidakada@example.com', 'password123');
ok($auth3['success'] === false, 'login customer gagal untuk email yang tidak terdaftar');

// rate limiting
$_SESSION = [];
for ($i = 0; $i < 8; $i++) {
    authenticate_customer($pdo, 'ratelimit@example.com', 'salahterus');
}
$authLimited = authenticate_customer($pdo, 'ratelimit@example.com', 'salahterus');
ok(
    str_contains($authLimited['errors'][0] ?? '', 'Terlalu banyak percobaan'),
    'rate limiting aktif setelah 8x percobaan gagal beruntun'
);

// ============================================================
section('update_customer_profile + update_customer_password');
$stmt = $pdo->prepare('SELECT id FROM customers WHERE email = ?');
$stmt->execute(['budi@example.com']);
$budiId = (int) $stmt->fetch()['id'];

$up = update_customer_profile($pdo, $budiId, 'Budi S. Update', '081298765432');
ok($up['success'] === true, 'update profil customer sukses');
$stmt = $pdo->prepare('SELECT name, phone FROM customers WHERE id = ?');
$stmt->execute([$budiId]);
$row = $stmt->fetch();
ok($row['name'] === 'Budi S. Update', 'nama tersimpan setelah update');
ok($row['phone'] === '6281298765432', 'nomor HP dinormalisasi & tersimpan setelah update');

$pwWrong = update_customer_password($pdo, $budiId, 'passwordSALAH', 'newpassword123', 'newpassword123');
ok($pwWrong['success'] === false, 'ubah password gagal kalau password lama salah');

$pwOk = update_customer_password($pdo, $budiId, 'password123', 'newpassword123', 'newpassword123');
ok($pwOk['success'] === true, 'ubah password sukses dengan password lama yang benar');

$_SESSION = [];
$reauth = authenticate_customer($pdo, 'budi@example.com', 'newpassword123');
ok($reauth['success'] === true, 'login sukses dengan password BARU setelah diubah');

// ============================================================
section('register_talent + authenticate_talent + approval gating');
$rt = register_talent($pdo, [
    'name' => 'Aira Anindya',
    'email' => 'aira@example.com',
    'phone' => '08111222333',
    'password' => 'talentpass123',
    'age' => '22',
    'city' => 'Jakarta',
    'minat' => 'musik',
    'hobbies' => 'Gitar, nulis lirik',
    'bio' => 'Halo aku suka musik banget dari kecil',
], null);
ok($rt['success'] === true, 'register talent sukses dengan data valid');

$stmt = $pdo->prepare('SELECT * FROM talents WHERE email = ?');
$stmt->execute(['aira@example.com']);
$aira = $stmt->fetch();
ok(((int) $aira['is_approved']) === 0, 'talent baru berstatus BELUM disetujui (is_approved=0) secara default');
ok(((int) $aira['is_active']) === 1, 'talent baru berstatus aktif/online secara default');

$rtBadAge = register_talent($pdo, [
    'name' => 'Anak Kecil', 'email' => 'anak@example.com', 'phone' => '08111222334',
    'password' => 'password123', 'age' => '15', 'city' => 'Jakarta', 'minat' => 'musik',
    'hobbies' => 'main', 'bio' => 'halo perkenalkan aku',
], null);
ok($rtBadAge['success'] === false, 'register talent gagal kalau umur di bawah 18');

$rtBadMinat = register_talent($pdo, [
    'name' => 'Test Orang', 'email' => 'testorang@example.com', 'phone' => '08111222335',
    'password' => 'password123', 'age' => '20', 'city' => 'Jakarta', 'minat' => 'minat-ngasal',
    'hobbies' => 'main', 'bio' => 'halo perkenalkan aku ya',
], null);
ok($rtBadMinat['success'] === false, 'register talent gagal kalau kategori minat tidak dikenal');

$_SESSION = [];
$authTalent = authenticate_talent($pdo, 'aira@example.com', 'talentpass123');
ok($authTalent['success'] === true, 'talent yang belum diverifikasi TETAP BISA login (untuk lengkapi profil)');
ok(($_SESSION['talent_id'] ?? null) !== null, 'session talent_id ter-set setelah login talent');

// approval oleh admin
set_talent_approved($pdo, (int) $aira['id'], true);
$stmt = $pdo->prepare('SELECT is_approved FROM talents WHERE id = ?');
$stmt->execute([$aira['id']]);
ok(((int) $stmt->fetch()['is_approved']) === 1, 'set_talent_approved(true) mengubah status jadi disetujui');

set_talent_active($pdo, (int) $aira['id'], false);
$stmt = $pdo->prepare('SELECT is_active FROM talents WHERE id = ?');
$stmt->execute([$aira['id']]);
ok(((int) $stmt->fetch()['is_active']) === 0, 'set_talent_active(false) mengubah status jadi offline');

// ============================================================
section('update_talent_profile');
$upt = update_talent_profile($pdo, (int) $aira['id'], [
    'name' => 'Aira A. Updated', 'phone' => '08199988877', 'age' => '23', 'city' => 'Bandung',
    'minat' => 'film', 'hobbies' => 'Nonton, baca', 'bio' => 'Bio baru yang lebih panjang dari sebelumnya',
    'rate_text' => 'Rp 30rb/jam',
], null);
ok($upt['success'] === true, 'update profil talent sukses');
$stmt = $pdo->prepare('SELECT * FROM talents WHERE id = ?');
$stmt->execute([$aira['id']]);
$airaUpdated = $stmt->fetch();
ok($airaUpdated['city'] === 'Bandung', 'kota talent berhasil diupdate');
ok($airaUpdated['minat'] === 'film', 'minat talent berhasil diupdate');

// ============================================================
section('authenticate_admin');
ok(authenticate_admin('admin', 'supersecret123') === true, 'login admin sukses dengan kredensial benar');
$_SESSION = [];
ok(authenticate_admin('admin', 'salahdong') === false, 'login admin gagal dengan password salah');
$_SESSION = [];
ok(authenticate_admin('bukanadmin', 'supersecret123') === false, 'login admin gagal dengan username salah');

// ============================================================
section('delete_talent');
$stmt = $pdo->prepare('SELECT COUNT(*) AS c FROM talents WHERE email = ?');
$stmt->execute(['aira@example.com']);
ok(((int) $stmt->fetch()['c']) === 1, 'talent ada sebelum dihapus');
delete_talent($pdo, (int) $aira['id']);
$stmt = $pdo->prepare('SELECT COUNT(*) AS c FROM talents WHERE email = ?');
$stmt->execute(['aira@example.com']);
ok(((int) $stmt->fetch()['c']) === 0, 'talent hilang dari database setelah delete_talent()');

// ============================================================
echo "\n============================================\n";
printf("HASIL: %d lulus, %d gagal\n", $GLOBALS['__pass'], $GLOBALS['__fail']);
if ($GLOBALS['__fail'] > 0) {
    echo "Detail yang gagal:\n";
    foreach ($GLOBALS['__fail_msgs'] as $m) {
        echo "  - $m\n";
    }
    exit(1);
}
echo "Semua unit test lulus. ✅\n";
exit(0);
