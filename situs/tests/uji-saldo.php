<?php
/**
 * Uji saldo dan penarikan.
 *
 * Jalankan dari CLI:  php tests/uji-saldo.php
 * Membuat talent contoh + order contoh, lalu menghapus semuanya.
 */
if (PHP_SAPI !== 'cli' && !defined('TC_UJI_HTTP')) {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/level.php';
require_once __DIR__ . '/../includes/saldo.php';

$lulus = 0; $gagal = 0;
function cek(string $nama, bool $benar, string $info = ''): void
{
    global $lulus, $gagal;
    if ($benar) { $lulus++; echo "  ok   $nama\n"; } else { $gagal++; echo "  GAGAL $nama $info\n"; }
}
$pdo = temancerita_db();

foreach ($pdo->query("SELECT id FROM talents WHERE email LIKE 'uji-saldo-%@contoh.invalid'")->fetchAll(PDO::FETCH_COLUMN) as $sisaId) {
    $pdo->prepare('DELETE FROM penarikan WHERE talent_id = ?')->execute([$sisaId]);
    $pdo->prepare('DELETE FROM rekening_riwayat WHERE talent_id = ?')->execute([$sisaId]);
    $pdo->prepare('DELETE FROM orders WHERE talent_id = ?')->execute([$sisaId]);
    $pdo->prepare('DELETE FROM talents WHERE id = ?')->execute([$sisaId]);
}

echo "\n== Tabel dan aturan dasar ==\n";
cek('tabel penarikan ada', (bool) $pdo->query("SHOW TABLES LIKE 'penarikan'")->fetch());
cek('kolom rekening tersimpan di talents', (bool) $pdo->query("SHOW COLUMNS FROM talents LIKE 'payout_nomor'")->fetch());
cek('minimal penarikan Rp50.000', SALDO_MIN_TARIK === 50000);
cek('daftar metode berisi bank dan e-wallet', in_array('BCA', saldo_metode(), true) && in_array('DANA', saldo_metode(), true));

echo "\n== Talent contoh ==\n";
$email = 'uji-saldo-' . bin2hex(random_bytes(6)) . '@contoh.invalid';
$pdo->prepare('INSERT INTO talents (name, email, phone, password_hash, age, gender, city, minat, hobbies, bio, rate_per_hour, services, is_approved, is_active, is_verified, applied_service, created_at)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, 1, 1, ?, NOW())')
    ->execute(['Talent Uji Saldo', $email, '081234567890', password_hash(bin2hex(random_bytes(8)), PASSWORD_DEFAULT), 22, 'P', 'Kota Uji', 'curhat', 'uji', 'bio', 25000, 'chat', 'online']);
$talentId = (int) $pdo->lastInsertId();
$cust = (int) $pdo->query('SELECT id FROM customers ORDER BY id LIMIT 1')->fetchColumn();
$talent = $pdo->query('SELECT * FROM talents WHERE id = ' . $talentId)->fetch(PDO::FETCH_ASSOC);
cek('talent contoh siap', $talentId > 0 && $cust > 0);

$s0 = saldo_talent($pdo, $talentId);
cek('saldo awal nol', $s0['diperoleh'] === 0 && $s0['tersedia'] === 0 && $s0['menunggu'] === null);

$ins = $pdo->prepare("INSERT INTO orders (customer_id, talent_id, duration_minutes, rate_per_hour, total_price, talent_persen, status, created_at, completed_at, service_type, service_code) VALUES (?, ?, 60, ?, ?, ?, ?, NOW(), ?, 'online', 'chat')");
$ins->execute([$cust, $talentId, 100000, 100000, 65, 'completed', date('Y-m-d H:i:s')]);
$ins->execute([$cust, $talentId, 100000, 100000, 70, 'completed', date('Y-m-d H:i:s')]);
$ins->execute([$cust, $talentId, 100000, 100000, 70, 'pending', null]);
$ins->execute([$cust, $talentId, 100000, 100000, 70, 'cancelled', null]);

$s1 = saldo_talent($pdo, $talentId);
cek('saldo memakai persen yang dibekukan tiap order (65rb + 70rb)', $s1['diperoleh'] === 135000, (string) $s1['diperoleh']);
cek('order menunggu dan batal tidak menambah saldo', $s1['tersedia'] === 135000);

echo "\n== Rekening: tabel dan keadaan awal ==\n";
cek('kolom kunci rekening ada', (bool) $pdo->query("SHOW COLUMNS FROM talents LIKE 'payout_dikunci_pada'")->fetch());
cek('tabel jejak rekening ada', (bool) $pdo->query("SHOW TABLES LIKE 'rekening_riwayat'")->fetch());
cek('talent baru belum punya rekening', rekening_talent($pdo, $talentId) === null);
$r = saldo_ajukan($pdo, $talent, 100000);
cek('penarikan ditolak selama rekening belum disimpan', !$r['ok'] && strpos((string) $r['error'], 'rekening') !== false, (string) $r['error']);
cek('tidak ada baris penarikan yang terbuat', (int) $pdo->query('SELECT COUNT(*) FROM penarikan WHERE talent_id = ' . $talentId)->fetchColumn() === 0);

echo "\n== Rekening: validasi ==\n";
cek('wajib centang persetujuan', !rekening_simpan($pdo, $talentId, 'BCA', '1234567890', 'Talent Uji Saldo', false)['ok']);
cek('metode di luar daftar ditolak', !rekening_simpan($pdo, $talentId, 'BankAneh', '1234567890', 'Talent Uji Saldo', true)['ok']);
cek('nomor berisi huruf ditolak', !rekening_simpan($pdo, $talentId, 'BCA', '12345abc90', 'Talent Uji Saldo', true)['ok']);
cek('nomor terlalu pendek ditolak', !rekening_simpan($pdo, $talentId, 'BCA', '12345', 'Talent Uji Saldo', true)['ok']);
cek('nama pemilik terlalu pendek ditolak', !rekening_simpan($pdo, $talentId, 'BCA', '1234567890', 'A', true)['ok']);
cek('nama pemilik berisi angka ditolak', !rekening_simpan($pdo, $talentId, 'BCA', '1234567890', 'Budi 123', true)['ok']);
cek('isian yang ditolak tidak mengunci apa pun', rekening_talent($pdo, $talentId) === null);
$pr = rekening_periksa('DANA', '0812-3456 7890', '  Talent   Uji  ');
cek('nomor dirapikan jadi angka saja dan nama dirapikan spasinya', $pr['ok'] && $pr['nomor'] === '081234567890' && $pr['atas_nama'] === 'Talent Uji', json_encode($pr));

echo "\n== Rekening: sekali simpan, terkunci ==\n";
$r = rekening_simpan($pdo, $talentId, 'DANA', '0812 3456 7890', 'Talent Uji Saldo', true);
cek('rekening pertama tersimpan', $r['ok'], (string) $r['error']);
$rek = rekening_talent($pdo, $talentId);
cek('tersimpan rapi dan terkunci', $rek !== null && $rek['metode'] === 'DANA' && $rek['nomor'] === '081234567890' && $rek['atas_nama'] === 'Talent Uji Saldo' && $rek['dikunci_pada'] !== '');
$r = rekening_simpan($pdo, $talentId, 'BCA', '9999999999', 'Orang Lain', true);
cek('simpan kedua ditolak dengan pesan terkunci', !$r['ok'] && strpos((string) $r['error'], 'terkunci') !== false, (string) $r['error']);
$rek2 = rekening_talent($pdo, $talentId);
cek('rekening tidak berubah setelah percobaan kedua', $rek2['metode'] === 'DANA' && $rek2['nomor'] === '081234567890' && $rek2['atas_nama'] === 'Talent Uji Saldo');
$pdo->prepare('UPDATE talents SET payout_nomor = ? WHERE id = ? AND payout_dikunci_pada IS NULL')->execute(['111', $talentId]);
cek('UPDATE bersyarat tidak menyentuh rekening yang terkunci', rekening_talent($pdo, $talentId)['nomor'] === '081234567890');
$jejak = rekening_riwayat($pdo, $talentId);
cek('penyimpanan tercatat di jejak', count($jejak) === 1 && $jejak[0]['aksi'] === 'simpan' && $jejak[0]['oleh'] === 'talent' && $jejak[0]['nomor'] === '081234567890');
cek('nomor bisa disamarkan untuk tampilan ringkas', rekening_samar('081234567890') === '••••7890' && rekening_samar('123') === '123');

echo "\n== Validasi pengajuan ==\n";
$r = saldo_ajukan($pdo, $talent, 40000);
cek('di bawah minimal ditolak', !$r['ok'] && strpos((string) $r['error'], 'minimal') !== false);
$r = saldo_ajukan($pdo, $talent, 200000);
cek('lebih dari saldo ditolak', !$r['ok'] && strpos((string) $r['error'], 'tidak cukup') !== false);
$belum = $talent; $belum['is_approved'] = 0;
$r = saldo_ajukan($pdo, $belum, 50000);
cek('talent yang belum disetujui tidak bisa menarik', !$r['ok'] && strpos((string) $r['error'], 'disetujui') !== false);

echo "\n== Alur penarikan ==\n";
$r = saldo_ajukan($pdo, $talent, 100000);
cek('pengajuan yang benar diterima', $r['ok'], (string) $r['error']);
$idTarik = (int) $r['id'];
$baris = $pdo->query('SELECT * FROM penarikan WHERE id = ' . $idTarik)->fetch(PDO::FETCH_ASSOC);
cek('tujuan penarikan diambil dari rekening terkunci', $baris['metode'] === 'DANA' && $baris['nomor'] === '081234567890' && $baris['atas_nama'] === 'Talent Uji Saldo');
$s2 = saldo_talent($pdo, $talentId);
cek('saldo tersedia langsung turun saat masih menunggu', $s2['tersedia'] === 35000 && $s2['ditahan'] === 100000, $s2['tersedia'] . '/' . $s2['ditahan']);
cek('ada satu pengajuan menunggu', $s2['menunggu'] !== null && (int) $s2['menunggu']['id'] === $idTarik);
$r = saldo_ajukan($pdo, $talent, 50000);
cek('tidak bisa mengajukan dua kali selagi menunggu', !$r['ok'] && strpos((string) $r['error'], 'menunggu') !== false);

cek('orang lain tidak bisa membatalkan pengajuan ini', !saldo_batalkan($pdo, $talentId + 999999, $idTarik));
cek('pemiliknya bisa membatalkan', saldo_batalkan($pdo, $talentId, $idTarik));
$s3 = saldo_talent($pdo, $talentId);
cek('setelah dibatalkan saldonya kembali', $s3['tersedia'] === 135000 && $s3['menunggu'] === null);
cek('yang sudah dibatalkan tidak bisa diproses admin', !saldo_proses($pdo, $idTarik, 'dibayar', '', 'admin')['ok']);

$r = saldo_ajukan($pdo, $talent, 100000);
$idTarik2 = (int) $r['id'];
cek('status tak dikenal ditolak', !saldo_proses($pdo, $idTarik2, 'lunas', '', 'admin')['ok']);
$p = saldo_proses($pdo, $idTarik2, 'dibayar', 'ref 001', 'admin-uji');
cek('admin menandai dibayar', $p['ok']);
$s4 = saldo_talent($pdo, $talentId);
cek('setelah dibayar: tersedia 35rb, dibayar 100rb, ditahan 0', $s4['tersedia'] === 35000 && $s4['dibayar'] === 100000 && $s4['ditahan'] === 0);
cek('tidak bisa dibayar dua kali', !saldo_proses($pdo, $idTarik2, 'dibayar', '', 'admin')['ok']);
$riw = saldo_riwayat($pdo, $talentId);
cek('riwayat mencatat dua pengajuan', count($riw) === 2 && $riw[0]['status'] === 'dibayar' && $riw[1]['status'] === 'dibatalkan');
cek('catatan dan siapa yang memproses tersimpan', $riw[0]['catatan_admin'] === 'ref 001' && $riw[0]['diproses_oleh'] === 'admin-uji');

echo "\n== Buka kunci oleh admin ==\n";
cek('buka kunci tanpa alasan ditolak', !rekening_buka_kunci($pdo, $talentId, 'admin-uji', ' ')['ok']);
cek('rekening tetap terkunci setelah percobaan tanpa alasan', rekening_talent($pdo, $talentId) !== null);
$r = rekening_buka_kunci($pdo, $talentId, 'admin-uji', 'Rekening lama ditutup bank');
cek('buka kunci dengan alasan berhasil', $r['ok'], (string) $r['error']);
cek('setelah dibuka, rekening kosong lagi', rekening_talent($pdo, $talentId) === null);
$j = rekening_riwayat($pdo, $talentId);
cek('jejak menyimpan data lama, alasan, dan siapa yang membuka', $j[0]['aksi'] === 'buka_kunci' && $j[0]['nomor'] === '081234567890' && $j[0]['oleh'] === 'admin-uji' && $j[0]['alasan'] === 'Rekening lama ditutup bank');
cek('buka kunci dua kali ditolak', !rekening_buka_kunci($pdo, $talentId, 'admin-uji', 'coba lagi dong')['ok']);
$r = saldo_ajukan($pdo, $talent, 35000 + 15000);
cek('selama belum ada rekening baru, penarikan ditolak lagi', !$r['ok'] && strpos((string) $r['error'], 'rekening') !== false);
cek('talent bisa menyimpan rekening baru setelah dibuka', rekening_simpan($pdo, $talentId, 'BCA', '1234567890', 'Talent Uji Saldo', true)['ok']);
cek('rekening baru langsung terkunci lagi', !rekening_simpan($pdo, $talentId, 'BRI', '5555555555', 'Talent Uji Saldo', true)['ok']);
$riw2 = saldo_riwayat($pdo, $talentId);
cek('riwayat penarikan lama tetap tercatat ke rekening lama', $riw2[0]['nomor'] === '081234567890');
cek('jejak lengkap: simpan, buka kunci, simpan', count(rekening_riwayat($pdo, $talentId)) === 3);

echo "\n== Penarikan tidak menyentuh level ==\n";
$lvSebelum = level_talent($pdo, $talentId);
$r = saldo_ajukan($pdo, $talent, 35000);
cek('sisa 35rb di bawah minimal, ditolak', !$r['ok']);
$lvSesudah = level_talent($pdo, $talentId);
cek('omzet level tetap 200rb walau saldo sudah ditarik', $lvSebelum['stat']['omzet'] === 200000 && $lvSesudah['stat']['omzet'] === 200000, (string) $lvSesudah['stat']['omzet']);

echo "\n== Halaman dan API ==\n";
$dash = file_get_contents(__DIR__ . '/../dashboard-talent.php');
cek('dashboard memuat saldo.php', strpos($dash, 'includes/saldo.php') !== false);
cek('ada tab Saldo dan aksi tarik_saldo', strpos($dash, 'data-pane="saldo"') !== false && strpos($dash, "value=\"tarik_saldo\"") !== false);
cek('form penarikan membatasi jumlah dengan minimal dan saldo tersedia', strpos($dash, 'min="<?= SALDO_MIN_TARIK ?>"') !== false && strpos($dash, "max=\"<?= (int) \$saldo['tersedia'] ?>\"") !== false);
cek('talent belum disetujui melihat kunci, bukan formulir', strpos($dash, 'Penarikan terbuka setelah akunmu disetujui') !== false);
cek('dashboard punya formulir simpan rekening dengan centang wajib', strpos($dash, 'value="simpan_rekening"') !== false && strpos($dash, 'name="setuju" value="1" required') !== false);
cek('formulir penarikan tidak lagi meminta nomor tujuan', substr_count($dash, 'name="nomor"') === 1);
cek('penarikan di dashboard tidak meneruskan isian tujuan', strpos($dash, 'saldo_ajukan($pdo, $talent, $jumlah);') !== false);
cek('ada konfirmasi terakhir sebelum mengunci rekening', strpos($dash, 'function rekKonfirmasi') !== false && strpos($dash, 'onsubmit="return rekKonfirmasi(this)"') !== false);
cek('talent diarahkan ke admin untuk ganti rekening', strpos($dash, '$waGantiRekening') !== false);
$api = file_get_contents(__DIR__ . '/../api/rute-talent-akun.php');
cek('API penarikan hanya memakai jumlah', strpos($api, "saldo_ajukan(api_db(), \$sesi['akun'], \$jumlah)") !== false);
$fnTarik = substr($api, (int) strpos($api, 'function rute_talent_saldo_tarik'), 900);
cek('API penarikan membaca hasil ok, bukan success (dulu selalu dianggap gagal)', strpos($fnTarik, "if (!\$hasil['ok'])") !== false && strpos($fnTarik, "\$hasil['success']") === false);
cek('API punya rute simpan rekening', strpos(file_get_contents(__DIR__ . '/../api/index.php'), 'rute_talent_rekening_simpan()') !== false);
$adm = file_get_contents(__DIR__ . '/../admin/penarikan.php');
cek('halaman admin penarikan mewajibkan login dan CSRF', strpos($adm, 'require_admin_login()') !== false && strpos($adm, 'csrf_require()') !== false);
cek('buka kunci rekening hanya untuk pemilik dan tercatat', strpos($adm, 'admin_adalah_pemilik()') !== false && strpos($adm, "security_log(\$pdo, 'admin_buka_kunci_rekening'") !== false);
cek('admin index menampilkan jumlah yang menunggu', strpos(file_get_contents(__DIR__ . '/../admin/index.php'), 'saldo_menunggu_jumlah') !== false);

echo "\n== Bersih-bersih ==\n";
$pdo->prepare('DELETE FROM penarikan WHERE talent_id = ?')->execute([$talentId]);
$pdo->prepare('DELETE FROM rekening_riwayat WHERE talent_id = ?')->execute([$talentId]);
$pdo->prepare('DELETE FROM orders WHERE talent_id = ?')->execute([$talentId]);
$pdo->prepare('DELETE FROM talents WHERE id = ?')->execute([$talentId]);
cek('data uji dihapus', (int) $pdo->query("SELECT COUNT(*) FROM talents WHERE email LIKE 'uji-saldo-%@contoh.invalid'")->fetchColumn() === 0);

echo "\n----------------------------------------\n";
echo "Lulus: $lulus   Gagal: $gagal\n";
echo "----------------------------------------\n\n";
if (PHP_SAPI === 'cli') { exit($gagal === 0 ? 0 : 1); }
