<?php
/**
 * Uji sistem level bagi hasil.
 *
 * Jalankan dari CLI:  php tests/uji-level.php
 *
 * Membuat satu talent contoh dan beberapa order contoh, lalu menghapus semuanya.
 * Aturan level yang tersimpan di app_settings disentuh, tapi dikembalikan persis
 * seperti semula di akhir.
 */
if (PHP_SAPI !== 'cli' && !defined('TC_UJI_HTTP')) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/orders.php';
require_once __DIR__ . '/../includes/level.php';

$lulus = 0;
$gagal = 0;
function cek(string $nama, bool $benar, string $info = ''): void
{
    global $lulus, $gagal;
    if ($benar) { $lulus++; echo "  ok   $nama\n"; }
    else { $gagal++; echo "  GAGAL $nama $info\n"; }
}

$pdo = temancerita_db();
$tahun = (int) date('Y');

/* Simpan aturan yang sedang berlaku supaya bisa dikembalikan. */
$st = $pdo->prepare('SELECT setting_value FROM app_settings WHERE setting_key = ?');
$st->execute([LEVEL_KUNCI_SETELAN]);
$aturanAsli = $st->fetchColumn();

echo "\n== Aturan bawaan ==\n";
$bawaan = level_aturan_bawaan();
cek('ada empat level', count($bawaan) === 4);
cek('urutan persen naik: 65, 70, 75, 80', array_column($bawaan, 'talent') === [65, 70, 75, 80]);
cek('ambang omzet: 0, 1 juta, 5 juta, 15 juta', array_column($bawaan, 'omzet') === [0, 1000000, 5000000, 15000000]);
cek('level pertama tidak mensyaratkan rating', $bawaan[0]['rating'] == 0);
cek('level teratas mensyaratkan rating 4,7', $bawaan[3]['rating'] == 4.7);

echo "\n== Pembersihan aturan dari admin ==\n";
$acak = [
    ['kode' => 'x', 'nama' => 'Tinggi', 'talent' => 90, 'omzet' => 9000000, 'rating' => 9, 'batal_maks' => -5, 'warna' => 'merah'],
    ['kode' => 'y', 'nama' => '', 'talent' => 0, 'omzet' => 500, 'rating' => 2, 'batal_maks' => 50, 'warna' => '#ABCDEF'],
    ['kode' => 'z', 'nama' => str_repeat('a', 80), 'talent' => 150, 'omzet' => 2000000, 'rating' => 4, 'batal_maks' => 20],
];
$bersih = level_aturan_bersihkan($acak);
cek('diurutkan dari omzet terkecil', array_column($bersih, 'omzet')[0] < array_column($bersih, 'omzet')[1]);
cek('level pertama dipaksa omzet 0', $bersih[0]['omzet'] === 0);
cek('persen dibatasi 1 sampai 100', $bersih[0]['talent'] >= 1 && max(array_column($bersih, 'talent')) <= 100);
cek('rating dibatasi maksimal 5', max(array_column($bersih, 'rating')) <= 5);
cek('batas pembatalan tidak boleh negatif', min(array_column($bersih, 'batal_maks')) >= 0);
cek('nama kosong diganti bawaan', $bersih[0]['nama'] !== '');
cek('nama terlalu panjang dipotong', mb_strlen($bersih[2]['nama']) <= 30);
cek('warna tidak valid diganti bawaan', preg_match('/^#[0-9A-F]{6}$/', $bersih[2]['warna']) === 1);
cek('warna valid dipertahankan', in_array('#ABCDEF', array_column($bersih, 'warna'), true));
cek('kurang dari dua level jatuh ke bawaan', count(level_aturan_bersihkan([['nama' => 'satu']])) === 4);

echo "\n== Pemeriksaan syarat satu level ==\n";
$lvReguler = $bawaan[1];
$s = level_periksa($lvReguler, ['omzet' => 1500000, 'rating' => 4.8, 'ulasan' => 10, 'batal_persen' => 5.0]);
cek('lolos kalau semua syarat terpenuhi', $s['lolos']);
$s = level_periksa($lvReguler, ['omzet' => 900000, 'rating' => 4.8, 'ulasan' => 10, 'batal_persen' => 5.0]);
cek('gagal kalau omzet kurang', !$s['lolos']);
$s = level_periksa($lvReguler, ['omzet' => 1500000, 'rating' => 3.9, 'ulasan' => 10, 'batal_persen' => 5.0]);
cek('gagal kalau rating di bawah syarat', !$s['lolos']);
$s = level_periksa($lvReguler, ['omzet' => 1500000, 'rating' => 2.0, 'ulasan' => 2, 'batal_persen' => 5.0]);
cek('rating diabaikan selama ulasan belum ' . LEVEL_MIN_ULASAN, $s['lolos']);
$s = level_periksa($lvReguler, ['omzet' => 1500000, 'rating' => 4.8, 'ulasan' => 10, 'batal_persen' => 20.0]);
cek('gagal kalau pembatalan terlalu sering', !$s['lolos']);
cek('level pertama selalu lolos', level_periksa($bawaan[0], ['omzet' => 0, 'rating' => 0, 'ulasan' => 0, 'batal_persen' => 100.0])['lolos']);

echo "\n== Bagian talent per order ==\n";
cek('memakai persen yang dibekukan di order', level_bagian_talent(['total_price' => 100000, 'talent_persen' => 75]) === 75000);
cek('order lama tanpa persen memakai cadangan', level_bagian_talent(['total_price' => 100000, 'talent_persen' => null], 65) === 65000);
cek('pembulatan wajar', level_bagian_talent(['total_price' => 25000, 'talent_persen' => 65]) === 16250);

echo "\n== Perhitungan level dengan data sungguhan ==\n";
/* Pastikan aturan bawaan yang dipakai selama uji. */
level_aturan_simpan($pdo, level_aturan_bawaan());
$refleksi = new ReflectionFunction('level_aturan');
$staticCache = $refleksi->getStaticVariables();

/* Sisa dari uji sebelumnya yang mungkin terputus di tengah jalan. */
foreach ($pdo->query("SELECT id FROM talents WHERE email LIKE 'uji-level-%@contoh.invalid'")->fetchAll(PDO::FETCH_COLUMN) as $sisaId) {
    $pdo->prepare('DELETE FROM ratings WHERE talent_id = ?')->execute([$sisaId]);
    $pdo->prepare('DELETE FROM orders WHERE talent_id = ?')->execute([$sisaId]);
    $pdo->prepare('DELETE FROM talents WHERE id = ?')->execute([$sisaId]);
}
$emailUji = 'uji-level-' . bin2hex(random_bytes(6)) . '@contoh.invalid';
$pdo->prepare('INSERT INTO talents (name, email, phone, password_hash, age, gender, city, minat, hobbies, bio, rate_per_hour, services, is_approved, is_active, is_verified, applied_service, created_at)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, 1, 1, ?, NOW())')
    ->execute(['Talent Uji Level', $emailUji, '081234567890', password_hash(bin2hex(random_bytes(8)), PASSWORD_DEFAULT), 22, 'P', 'Kota Uji', 'curhat', 'uji', 'bio uji', 25000, 'chat,call', 'online']);
$talentId = (int) $pdo->lastInsertId();
$custId = (int) $pdo->query('SELECT id FROM customers ORDER BY id LIMIT 1')->fetchColumn();
cek('talent dan customer contoh siap', $talentId > 0 && $custId > 0);

$lv0 = level_talent($pdo, $talentId);
cek('talent tanpa order ada di level pertama', $lv0['indeks'] === 0 && $lv0['talent'] === 65);
cek('progres nol dan kurang sama dengan ambang berikut', $lv0['progres'] === 0 && $lv0['kurang'] === 1000000);
cek('level berikutnya terbaca', $lv0['berikut']['nama'] === 'Gold');

function tambahOrder(PDO $pdo, int $cust, int $talent, int $harga, string $status, string $kapan, ?int $persen = null): int
{
    $pdo->prepare("INSERT INTO orders (customer_id, talent_id, duration_minutes, rate_per_hour, total_price, talent_persen, status, created_at, completed_at, service_type, service_code)
        VALUES (?, ?, 60, ?, ?, ?, ?, ?, ?, 'online', 'chat')")
        ->execute([$cust, $talent, $harga, $harga, $persen, $status, $kapan, $status === 'completed' ? $kapan : null]);
    return (int) $pdo->lastInsertId();
}
$sekarang = date('Y-m-d H:i:s');
$tahunLalu = ($tahun - 1) . '-06-15 12:00:00';

tambahOrder($pdo, $custId, $talentId, 600000, 'completed', $sekarang, 60);
tambahOrder($pdo, $custId, $talentId, 600000, 'completed', $sekarang, 60);
tambahOrder($pdo, $custId, $talentId, 999999, 'completed', $tahunLalu, 60);
tambahOrder($pdo, $custId, $talentId, 100000, 'pending', $sekarang, 60);

$lv1 = level_talent($pdo, $talentId);
cek('omzet hanya menghitung order selesai tahun ini', $lv1['stat']['omzet'] === 1200000, (string) $lv1['stat']['omzet']);
cek('order tahun lalu tidak ikut (reset tiap tahun)', $lv1['stat']['omzet'] < 2000000);
cek('order menunggu tidak dihitung', $lv1['stat']['sesi'] === 2);
cek('tembus 1 juta naik ke Gold 70%', $lv1['indeks'] === 1 && $lv1['talent'] === 70, $lv1['level']['nama']);
cek('omzet tahun lalu terbaca kalau tahunnya diminta', level_talent($pdo, $talentId, $tahun - 1)['stat']['omzet'] === 999999);

/* Pembatalan yang terlalu sering menahan kenaikan. */
for ($i = 0; $i < 3; $i++) { tambahOrder($pdo, $custId, $talentId, 50000, 'cancelled', $sekarang, 65); }
$lv2 = level_talent($pdo, $talentId);
cek('tingkat pembatalan dihitung dari selesai + batal', $lv2['stat']['batal_persen'] == 60.0, (string) $lv2['stat']['batal_persen']);
cek('pembatalan 60% menjatuhkan kembali ke Silver', $lv2['indeks'] === 0, $lv2['level']['nama']);
$pdo->prepare("DELETE FROM orders WHERE talent_id = ? AND status = 'cancelled'")->execute([$talentId]);

/* Rating rendah dengan ulasan cukup menahan kenaikan. */
/* Satu ulasan per order, jadi tiap ulasan butuh order selesai sendiri. */
for ($i = 0; $i < 3; $i++) {
    $o = tambahOrder($pdo, $custId, $talentId, 10000, 'completed', $sekarang, 65);
    $pdo->prepare('INSERT INTO ratings (order_id, customer_id, talent_id, rating, comment, created_at) VALUES (?, ?, ?, 2, ?, NOW())')
        ->execute([$o, $custId, $talentId, 'uji-level']);
}
$lv3 = level_talent($pdo, $talentId);
cek('rating 2,0 dari 3 ulasan menahan di Silver walau omzet cukup', $lv3['indeks'] === 0, $lv3['level']['nama'] . ' rating ' . $lv3['stat']['rating']);
$pdo->prepare("DELETE FROM ratings WHERE talent_id = ?")->execute([$talentId]);

/* Tidak bisa loncat: omzet 6 juta tapi rating cuma cukup untuk Reguler. */
tambahOrder($pdo, $custId, $talentId, 5000000, 'completed', $sekarang, 65);
/* Rating rata-rata 4,33: cukup untuk Gold (4,3) tapi kurang untuk Platinum (4,5). */
foreach ([4, 4, 5] as $bintang) {
    $o = tambahOrder($pdo, $custId, $talentId, 10000, 'completed', $sekarang, 65);
    $pdo->prepare('INSERT INTO ratings (order_id, customer_id, talent_id, rating, comment, created_at) VALUES (?, ?, ?, ?, ?, NOW())')
        ->execute([$o, $custId, $talentId, $bintang, 'uji-level']);
}
$lv4 = level_talent($pdo, $talentId);
cek('omzet 6 juta dengan rating 4,3 berhenti di Gold, tidak loncat ke Platinum', $lv4['indeks'] === 1, $lv4['level']['nama'] . ' rating ' . $lv4['stat']['rating']);
$pdo->prepare("DELETE FROM ratings WHERE talent_id = ?")->execute([$talentId]);
$lv5 = level_talent($pdo, $talentId);
cek('tanpa ulasan, omzet 6 juta sampai ke Platinum 75%', $lv5['indeks'] === 2 && $lv5['talent'] === 75, $lv5['level']['nama']);
cek('progres ke Diamond dihitung dari selisih ambang', $lv5['progres'] > 0 && $lv5['progres'] < 100, (string) $lv5['progres']);

echo "\n== Persen dibekukan saat order dibuat ==\n";
$buat = create_order($pdo, $custId, $talentId, 60, 'online', 'chat');
cek('order baru berhasil dibuat lewat jalur normal', $buat['success'], implode(' ', $buat['errors']));
$st = $pdo->prepare('SELECT talent_persen FROM orders WHERE id = ?');
$st->execute([(int) $buat['order_id']]);
cek('order baru membawa persen level saat ini (75)', (int) $st->fetchColumn() === 75);

/* Aturan diubah, order lama tidak berubah. */
$ubah = level_aturan_bawaan();
$ubah[2]['talent'] = 70;
level_aturan_simpan($pdo, $ubah);
$st->execute([(int) $buat['order_id']]);
cek('mengubah aturan tidak menyentuh persen order yang sudah ada', (int) $st->fetchColumn() === 75);
$tersimpan = json_decode((string) $pdo->query("SELECT setting_value FROM app_settings WHERE setting_key = '" . LEVEL_KUNCI_SETELAN . "'")->fetchColumn(), true);
cek('aturan baru tersimpan di app_settings', (int) $tersimpan[2]['talent'] === 70);

echo "\n== Halaman ==\n";
$dash = file_get_contents(__DIR__ . '/../dashboard-talent.php');
cek('dashboard memuat level.php', strpos($dash, "includes/level.php") !== false);
cek('kartu level terkunci untuk yang belum disetujui', strpos($dash, 'kartu level terkunci') !== false && strpos($dash, 'Terbuka setelah akunmu disetujui') !== false);
cek('kartu level terbuka menampilkan sisa omzet ke level berikut', strpos($dash, "Kurang <b>") !== false);
cek('dashboard menampilkan bagian talent per order', strpos($dash, 'level_bagian_talent(') !== false);
cek('dashboard tidak lagi memakai banner tumpuk lama', strpos($dash, 'class="wa-ajak"') === false && strpos($dash, 'class="tes-ajak"') === false);
cek('semua aksi formulir lama masih ada', substr_count($dash, 'value="update_profile"') === 1 && substr_count($dash, 'value="update_password"') === 1 && substr_count($dash, 'value="update_services"') === 1 && substr_count($dash, 'value="update_availability"') === 1 && substr_count($dash, 'value="update_offline"') === 1 && substr_count($dash, 'value="toggle_active"') === 1 && strpos($dash, 'value="update_order_status"') !== false);
$adm = file_get_contents(__DIR__ . '/../admin/level.php');
cek('halaman admin level mewajibkan login dan CSRF', strpos($adm, 'require_admin_login()') !== false && strpos($adm, 'csrf_require()') !== false);
cek('halaman admin level tercantum di menu admin', strpos(file_get_contents(__DIR__ . '/../includes/admin-nav.php'), 'level.php') !== false);

echo "\n== Bersih-bersih ==\n";
if ($aturanAsli === false || $aturanAsli === null || $aturanAsli === '') {
    $pdo->prepare('DELETE FROM app_settings WHERE setting_key = ?')->execute([LEVEL_KUNCI_SETELAN]);
} else {
    $pdo->prepare('UPDATE app_settings SET setting_value = ? WHERE setting_key = ?')->execute([$aturanAsli, LEVEL_KUNCI_SETELAN]);
}
$pdo->prepare('DELETE FROM ratings WHERE talent_id = ?')->execute([$talentId]);
$pdo->prepare('DELETE FROM orders WHERE talent_id = ?')->execute([$talentId]);
$pdo->prepare('DELETE FROM talents WHERE id = ?')->execute([$talentId]);
$sisa = $pdo->prepare('SELECT COUNT(*) FROM orders WHERE talent_id = ?');
$sisa->execute([$talentId]);
cek('order uji sudah dihapus', (int) $sisa->fetchColumn() === 0);
$sisaT = $pdo->prepare('SELECT COUNT(*) FROM talents WHERE id = ?');
$sisaT->execute([$talentId]);
cek('talent uji sudah dihapus', (int) $sisaT->fetchColumn() === 0);
$st = $pdo->prepare('SELECT setting_value FROM app_settings WHERE setting_key = ?');
$st->execute([LEVEL_KUNCI_SETELAN]);
$kembali = $st->fetchColumn();
cek('aturan level dikembalikan seperti semula', ($aturanAsli === false || $aturanAsli === null || $aturanAsli === '') ? ($kembali === false || $kembali === null) : $kembali === $aturanAsli);

echo "\n----------------------------------------\n";
echo "Lulus: $lulus   Gagal: $gagal\n";
echo "----------------------------------------\n\n";
if (PHP_SAPI === 'cli') { exit($gagal === 0 ? 0 : 1); }
