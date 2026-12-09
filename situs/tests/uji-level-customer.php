<?php
/**
 * Uji level customer dan potongan harga.
 * Jalankan dari CLI:  php tests/uji-level-customer.php
 * Membuat customer dan talent contoh, lalu menghapus semuanya. Aturan level
 * yang tersimpan dikembalikan seperti semula.
 */
if (PHP_SAPI !== 'cli' && !defined('TC_UJI_HTTP')) { http_response_code(404); exit; }
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/orders.php';
require_once __DIR__ . '/../includes/level.php';
require_once __DIR__ . '/../includes/level-customer.php';
require_once __DIR__ . '/../includes/saldo.php';

$lulus = 0; $gagal = 0;
function cek(string $nama, bool $benar, string $info = ''): void
{
    global $lulus, $gagal;
    if ($benar) { $lulus++; echo "  ok   $nama\n"; } else { $gagal++; echo "  GAGAL $nama $info\n"; }
}
$pdo = temancerita_db();
$st = $pdo->prepare('SELECT setting_value FROM app_settings WHERE setting_key = ?');
$st->execute([LVC_KUNCI_SETELAN]);
$aturanAsli = $st->fetchColumn();
foreach ($pdo->query("SELECT id FROM customers WHERE email LIKE 'uji-lvc-%@contoh.invalid'")->fetchAll(PDO::FETCH_COLUMN) as $sisa) { $pdo->prepare('DELETE FROM orders WHERE customer_id = ?')->execute([$sisa]); $pdo->prepare('DELETE FROM customers WHERE id = ?')->execute([$sisa]); }
foreach ($pdo->query("SELECT id FROM talents WHERE email LIKE 'uji-lvc-%@contoh.invalid'")->fetchAll(PDO::FETCH_COLUMN) as $sisa) { $pdo->prepare('DELETE FROM orders WHERE talent_id = ?')->execute([$sisa]); $pdo->prepare('DELETE FROM talents WHERE id = ?')->execute([$sisa]); }

echo "\n== Aturan bawaan ==\n";
$b = lvc_aturan_bawaan();
cek('empat level: Reguler, Setia, VIP, Prestige', array_column($b, 'nama') === ['Reguler', 'Setia', 'VIP', 'Prestige']);
cek('potongan naik: 0, 3, 5, 7', array_column($b, 'diskon') === [0, 3, 5, 7]);
cek('ambang: 0, 500 ribu, 2 juta, 5 juta', array_column($b, 'belanja') === [0, 500000, 2000000, 5000000]);
$bersih = lvc_aturan_bersihkan([['nama' => 'X', 'diskon' => 99, 'belanja' => 100], ['nama' => 'Y', 'diskon' => -3, 'belanja' => 10]]);
cek('potongan dibatasi 0 sampai 50', max(array_column($bersih, 'diskon')) <= 50 && min(array_column($bersih, 'diskon')) >= 0);
cek('level pertama dipaksa belanja 0', $bersih[0]['belanja'] === 0);
cek('kurang dari dua level jatuh ke bawaan', count(lvc_aturan_bersihkan([['nama' => 'satu']])) === 4);

echo "\n== Hitung harga setelah potongan ==\n";
cek('tanpa potongan harga tetap', lvc_harga_setelah_diskon(25000, 0) === 25000);
cek('3% dari 25.000 dibulatkan ke bawah ke 24.000', lvc_harga_setelah_diskon(25000, 3) === 24000, (string) lvc_harga_setelah_diskon(25000, 3));
cek('5% dari 100.000 jadi 95.000', lvc_harga_setelah_diskon(100000, 5) === 95000);
cek('7% dari 50.000 jadi 46.500', lvc_harga_setelah_diskon(50000, 7) === 46500, (string) lvc_harga_setelah_diskon(50000, 7));
cek('hasilnya selalu kelipatan 500', lvc_harga_setelah_diskon(77777, 7) % 500 === 0);

echo "\n== Customer dan talent contoh ==\n";
lvc_aturan_simpan($pdo, lvc_aturan_bawaan());
$emailC = 'uji-lvc-c-' . bin2hex(random_bytes(5)) . '@contoh.invalid';
$pdo->prepare('INSERT INTO customers (name, email, phone, password_hash, is_verified, created_at) VALUES (?, ?, ?, ?, 1, NOW())')->execute(['Customer Uji Level', $emailC, '081200000010', password_hash(bin2hex(random_bytes(8)), PASSWORD_DEFAULT)]);
$custId = (int) $pdo->lastInsertId();
$emailT = 'uji-lvc-t-' . bin2hex(random_bytes(5)) . '@contoh.invalid';
$pdo->prepare('INSERT INTO talents (name, email, phone, password_hash, age, gender, city, minat, hobbies, bio, rate_per_hour, services, is_approved, is_active, is_verified, applied_service, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, 1, 1, ?, NOW())')
    ->execute(['Talent Uji Level C', $emailT, '081200000011', password_hash(bin2hex(random_bytes(8)), PASSWORD_DEFAULT), 22, 'P', 'Kota Uji', 'curhat', 'uji', 'bio', 100000, 'chat', 'online']);
$talentId = (int) $pdo->lastInsertId();
cek('contoh siap', $custId > 0 && $talentId > 0);

$lv0 = lvc_customer($pdo, $custId);
cek('customer baru ada di Reguler tanpa potongan', $lv0['indeks'] === 0 && $lv0['diskon'] === 0);
cek('kurang 500 ribu lagi ke Setia', $lv0['kurang'] === 500000 && $lv0['berikut']['nama'] === 'Setia');

echo "\n== Order pertama, belum ada potongan ==\n";
$r1 = create_order($pdo, $custId, $talentId, 60, 'online', 'chat');
cek('order dibuat', $r1['success'], implode(' ', $r1['errors']));
$o1 = $pdo->query('SELECT * FROM orders WHERE id = ' . (int) $r1['order_id'])->fetch(PDO::FETCH_ASSOC);
cek('harga asli 100.000 tersimpan', (int) $o1['harga_asli'] === 100000, (string) $o1['harga_asli']);
cek('tanpa potongan, total sama dengan harga asli', (int) $o1['total_price'] === 100000 && (int) $o1['diskon_persen'] === 0);

/* Bikin customer ini tembus Setia: 6 order selesai 100rb = 600rb. */
$ins = $pdo->prepare("INSERT INTO orders (customer_id, talent_id, duration_minutes, rate_per_hour, total_price, harga_asli, diskon_persen, talent_persen, status, created_at, paid_at, completed_at, service_type, service_code) VALUES (?, ?, 60, 100000, 100000, 100000, 0, 65, 'completed', NOW(), NOW(), NOW(), 'online', 'chat')");
for ($i = 0; $i < 6; $i++) { $ins->execute([$custId, $talentId]); }
$lv1 = lvc_customer($pdo, $custId);
cek('belanja 600 ribu menaikkan ke Setia 3%', $lv1['indeks'] === 1 && $lv1['diskon'] === 3, $lv1['level']['nama'] . ' ' . $lv1['stat']['belanja']);
cek('order menunggu pembayaran tidak dihitung belanja', $lv1['stat']['belanja'] === 600000);

echo "\n== Order kedua, potongan berlaku ==\n";
$r2 = create_order($pdo, $custId, $talentId, 120, 'online', 'chat');
cek('order kedua dibuat', $r2['success'], implode(' ', $r2['errors']));
$o2 = $pdo->query('SELECT * FROM orders WHERE id = ' . (int) $r2['order_id'])->fetch(PDO::FETCH_ASSOC);
cek('harga asli 200.000', (int) $o2['harga_asli'] === 200000);
cek('potongan 3% dibekukan di order', (int) $o2['diskon_persen'] === 3);
cek('customer bayar 194.000', (int) $o2['total_price'] === 194000, (string) $o2['total_price']);
$pesan = order_pesan_wa($o2, 'Talent Uji Level C', 'Customer Uji Level');
cek('pesan WhatsApp menyebut harga, potongan, dan total', strpos($pesan, 'Harga: Rp200.000') !== false && strpos($pesan, 'Potongan level 3%') !== false && strpos($pesan, 'Total: Rp194.000') !== false);

echo "\n== Bagian talent tidak terpotong ==\n";
cek('bagian talent dihitung dari harga asli, bukan yang dibayar customer', level_bagian_talent($o2, 65) === 130000, (string) level_bagian_talent($o2, 65));
order_tandai_dibayar($pdo, (int) $o2['id']);
update_order_status($pdo, (int) $o2['id'], $talentId, 'completed');
$s = saldo_talent($pdo, $talentId);
cek('saldo talent memakai harga asli (6 x 65rb + 130rb)', $s['diperoleh'] === 6 * 65000 + 130000, (string) $s['diperoleh']);
$lvT = level_talent($pdo, $talentId);
cek('omzet level talent memakai harga asli (800 ribu)', $lvT['stat']['omzet'] === 800000, (string) $lvT['stat']['omzet']);
$lv2 = lvc_customer($pdo, $custId);
cek('belanja customer memakai harga yang dibayar (794 ribu)', $lv2['stat']['belanja'] === 794000, (string) $lv2['stat']['belanja']);
cek('hemat customer tercatat 6.000', $lv2['stat']['hemat'] === 6000, (string) $lv2['stat']['hemat']);
cek('talent favorit terbaca', $lv2['stat']['favorit'] && (int) $lv2['stat']['favorit']['id'] === $talentId);

echo "\n== Mengubah aturan tidak mengubah order lama ==\n";
$ubah = lvc_aturan_bawaan();
$ubah[1]['diskon'] = 10;
lvc_aturan_simpan($pdo, $ubah);
$o2b = $pdo->query('SELECT diskon_persen, total_price FROM orders WHERE id = ' . (int) $o2['id'])->fetch(PDO::FETCH_ASSOC);
cek('potongan order lama tetap 3% dan totalnya tetap', (int) $o2b['diskon_persen'] === 3 && (int) $o2b['total_price'] === 194000);

echo "\n== Halaman ==\n";
$dash = file_get_contents(__DIR__ . '/../dashboard-customer.php');
cek('dashboard customer memuat level-customer.php', strpos($dash, 'includes/level-customer.php') !== false);
cek('ada kartu level dengan tangga dan sisa belanja', strpos($dash, 'class="kartu level"') !== false && strpos($dash, 'Kurang <b>') !== false);
cek('order belum dibayar punya tombol lanjut ke WhatsApp', strpos($dash, 'Bayar lewat WhatsApp') !== false && strpos($dash, 'Lanjutkan ke WhatsApp') !== false);
cek('harga coret tampil kalau ada potongan', strpos($dash, "<s><?= e(format_rupiah((int) (\$o['harga_asli']") !== false);
cek('formulir rating masih ada', strpos($dash, 'value="submit_rating"') !== false);
cek('aksi lama update_profile dan update_password masih ada', strpos($dash, 'value="update_profile"') !== false && strpos($dash, 'value="update_password"') !== false);
$adm = file_get_contents(__DIR__ . '/../admin/level-customer.php');
cek('halaman admin level customer mewajibkan login dan CSRF', strpos($adm, 'require_admin_login()') !== false && strpos($adm, 'csrf_require()') !== false);
cek('tautannya ada di menu admin', strpos(file_get_contents(__DIR__ . '/../includes/admin-nav.php'), 'level-customer.php') !== false);
cek('dashboard talent menampilkan harga asli, bukan harga setelah potongan', strpos(file_get_contents(__DIR__ . '/../dashboard-talent.php'), "harga_asli'] ?? \$o['total_price']") !== false);

echo "\n== Bersih-bersih ==\n";
if ($aturanAsli === false || $aturanAsli === null || $aturanAsli === '') { $pdo->prepare('DELETE FROM app_settings WHERE setting_key = ?')->execute([LVC_KUNCI_SETELAN]); }
else { $pdo->prepare('UPDATE app_settings SET setting_value = ? WHERE setting_key = ?')->execute([$aturanAsli, LVC_KUNCI_SETELAN]); }
$pdo->prepare('DELETE FROM orders WHERE customer_id = ? OR talent_id = ?')->execute([$custId, $talentId]);
$pdo->prepare('DELETE FROM customers WHERE id = ?')->execute([$custId]);
$pdo->prepare('DELETE FROM talents WHERE id = ?')->execute([$talentId]);
cek('data uji dihapus', (int) $pdo->query("SELECT COUNT(*) FROM customers WHERE email LIKE 'uji-lvc-%'")->fetchColumn() === 0 && (int) $pdo->query("SELECT COUNT(*) FROM talents WHERE email LIKE 'uji-lvc-%'")->fetchColumn() === 0);

echo "\n----------------------------------------\n";
echo "Lulus: $lulus   Gagal: $gagal\n";
echo "----------------------------------------\n\n";
if (PHP_SAPI === 'cli') { exit($gagal === 0 ? 0 : 1); }
