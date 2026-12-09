<?php
/**
 * Uji tarif per layanan.
 *
 * Yang dijaga suite ini, dari yang paling penting:
 *  1. TIDAK ADA HARGA YANG BERUBAH untuk talent yang belum mengatur tarif
 *     sendiri. Setiap layanan, setiap durasi, dibandingkan satu per satu
 *     dengan rumus lama. Fitur ini menyentuh uang, jadi yang pertama dijaga
 *     bukan fitur barunya, melainkan bahwa yang lama tidak bergeser.
 *  2. Tarif yang diatur sendiri benar-benar dipakai waktu order dibuat.
 *  3. Layanan harian (reminder, pacar virtual) dihitung per hari, bukan per
 *     jam, dan batas bawahnya tidak ikut dikali 24.
 *
 * Jalankan dari CLI:  php tests/uji-tarif-layanan.php
 */
if (PHP_SAPI !== 'cli' && !defined('TC_UJI_HTTP')) { http_response_code(404); exit; }
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/services.php';
require_once __DIR__ . '/../includes/tarif.php';
require_once __DIR__ . '/../includes/orders.php';
require_once __DIR__ . '/../includes/talent-kontrol.php';

$lulus = 0; $gagal = 0;
function cek(string $nama, bool $benar, string $info = ''): void
{
    global $lulus, $gagal;
    if ($benar) { $lulus++; echo "  ok   $nama\n"; } else { $gagal++; echo "  GAGAL $nama $info\n"; }
}
$pdo = temancerita_db();

/* Sisa uji sebelumnya dibersihkan dulu. Baris tarif ikut terhapus sendiri
   lewat foreign key, tapi dihapus manual juga supaya ujinya tidak bergantung
   pada foreign key yang mungkin hilang di masa depan. */
foreach ($pdo->query("SELECT id FROM talents WHERE email LIKE 'uji-tarif-%@contoh.invalid'")->fetchAll(PDO::FETCH_COLUMN) as $sisaId) {
    $pdo->prepare('DELETE FROM talent_tarif_layanan WHERE talent_id = ?')->execute([$sisaId]);
    $pdo->prepare('DELETE FROM ratings WHERE talent_id = ?')->execute([$sisaId]);
    $pdo->prepare('DELETE FROM orders WHERE talent_id = ?')->execute([$sisaId]);
    $pdo->prepare('DELETE FROM talents WHERE id = ?')->execute([$sisaId]);
}

echo "\n== Skema ==\n";
$kolom = [];
foreach ($pdo->query('SHOW COLUMNS FROM talent_tarif_layanan')->fetchAll(PDO::FETCH_ASSOC) as $k) {
    $kolom[$k['Field']] = $k;
}
cek('tabel talent_tarif_layanan ada', $kolom !== []);
foreach (['id', 'talent_id', 'service_code', 'tarif', 'created_at', 'updated_at'] as $nama) {
    cek('kolom ' . $nama . ' ada', isset($kolom[$nama]));
}
cek('talent_id tidak boleh kosong', ($kolom['talent_id']['Null'] ?? '') === 'NO');
cek('tarif tidak boleh kosong', ($kolom['tarif']['Null'] ?? '') === 'NO');

$indeks = $pdo->query('SHOW INDEX FROM talent_tarif_layanan')->fetchAll(PDO::FETCH_ASSOC);
$unik = [];
foreach ($indeks as $i) {
    if ((int) $i['Non_unique'] === 0 && $i['Key_name'] !== 'PRIMARY') { $unik[$i['Key_name']][] = $i['Column_name']; }
}
cek('satu talent tidak bisa punya dua tarif untuk layanan yang sama',
    in_array(['talent_id', 'service_code'], array_values($unik), true), json_encode($unik));

echo "\n== Satuan tagihan ==\n";
cek('chat dihitung per jam', tarif_satuan('chat') === 'jam');
cek('sleep call dihitung per jam', tarif_satuan('sleep_call') === 'jam');
cek('reminder dihitung per sesi', tarif_satuan('reminder') === 'sesi');
cek('test kesetiaan dihitung per sesi', tarif_satuan('test_kesetiaan') === 'sesi');
cek('pacar virtual dihitung per hari', tarif_satuan('pacar_virtual') === 'hari');
cek('kode yang tidak dikenal dianggap per jam', tarif_satuan('layanan-ngawur') === 'jam');
cek('offline dianggap per jam', tarif_satuan('offline') === 'jam');
cek('satu jam itu 60 menit', tarif_satuan_menit('chat') === 60);
cek('satu hari itu 1440 menit', tarif_satuan_menit('pacar_virtual') === 1440);

/* Dua layanan sama-sama bersatuan "sesi" tapi panjang sesinya berbeda. Itu
   yang bikin 'satuan_menit' ada: satu sesi reminder itu sehari penuh, satu
   sesi test kesetiaan cuma sejam. */
cek('satu sesi reminder itu sehari', tarif_satuan_menit('reminder') === 1440);
cek('satu sesi test kesetiaan itu sejam', tarif_satuan_menit('test_kesetiaan') === 60);

echo "\n== Nama durasi ==\n";
cek('durasi reminder ditulis sebagai sesi', durasi_label(1440, 'reminder') === '1 sesi', durasi_label(1440, 'reminder'));
cek('reminder seminggu itu 7 sesi', durasi_label(10080, 'reminder') === '7 sesi', durasi_label(10080, 'reminder'));
/* Test kesetiaan punya durasi 30 dan 90 menit, bukan kelipatan pas dari satu
   sesi. Kalau dipaksa ditulis sesi, dropdownnya berbunyi "0,5 sesi", jadi
   yang ditulis tetap menitnya. */
cek('durasi test kesetiaan tetap ditulis waktunya', durasi_label(30, 'test_kesetiaan') === '30 menit', durasi_label(30, 'test_kesetiaan'));
cek('dan yang pas sejam pun tetap ditulis jam', durasi_label(60, 'test_kesetiaan') === '1 jam', durasi_label(60, 'test_kesetiaan'));
cek('reminder memakai penamaan sesi', tarif_durasi_pakai_sesi('reminder') === true);
cek('test kesetiaan tidak memakai penamaan sesi', tarif_durasi_pakai_sesi('test_kesetiaan') === false);
cek('layanan per jam tidak memakai penamaan sesi', tarif_durasi_pakai_sesi('chat') === false);
cek('durasi layanan biasa tidak berubah', durasi_label(90, 'chat') === duration_label(90));
cek('durasi pacar virtual tetap hari', durasi_label(4320, 'pacar_virtual') === '3 hari', durasi_label(4320, 'pacar_virtual'));

/* Kalau suatu hari ada yang menambah durasi yang bukan kelipatan sesi ke
   reminder, penamaan sesinya harus mati sendiri, bukan menghasilkan pecahan. */
$semuaSesiBulat = true;
foreach (array_keys(TC_LAYANAN) as $kodeSesi) {
    if (!tarif_durasi_pakai_sesi($kodeSesi)) { continue; }
    foreach (service_durations($kodeSesi) as $menitSesi) {
        if ($menitSesi % tarif_satuan_menit($kodeSesi) !== 0) { $semuaSesiBulat = false; }
    }
}
cek('layanan yang dinamai per sesi durasinya selalu kelipatan pas', $semuaSesiBulat);

echo "\n== Satuan tagihan (lanjutan) ==\n";

$semuaSatuanSah = true;
foreach (array_keys(TC_LAYANAN) as $kode) {
    if (!isset(TC_SATUAN_MENIT[tarif_satuan($kode)])) { $semuaSatuanSah = false; }
}
cek('semua layanan punya satuan yang dikenal', $semuaSatuanSah);

/* Layanan harian hanya masuk akal kalau semua durasinya kelipatan setengah
   hari. Kalau suatu hari ada yang menambah durasi 90 menit ke reminder,
   harganya jadi pecahan aneh dan uji ini yang pertama memberitahu. */
$durasiHarianWajar = true;
foreach (array_keys(TC_LAYANAN) as $kode) {
    if (tarif_satuan($kode) !== 'hari') { continue; }
    foreach (service_durations($kode) as $menit) {
        if ($menit % 720 !== 0) { $durasiHarianWajar = false; }
    }
}
cek('durasi layanan harian semuanya kelipatan setengah hari', $durasiHarianWajar);

echo "\n== Tidak ada harga yang berubah ==\n";
/* Inti suite ini. Untuk talent yang belum mengatur tarif sendiri, harga tiap
   layanan pada tiap durasi harus sama persis dengan rumus lama
   calculate_order_price(rate_per_hour, menit). */
$bedaHarga = [];
foreach ([5000, 20000, 25000, 33333, 75000, 1000000] as $rate) {
    foreach (array_keys(TC_LAYANAN) as $kode) {
        $warisan = tarif_berlaku([], $rate, $kode);
        foreach (service_durations($kode) as $menit) {
            $baru = tarif_total($warisan, $kode, $menit);
            $lama = calculate_order_price($rate, $menit);
            if ($baru !== $lama) { $bedaHarga[] = $rate . '/' . $kode . '/' . $menit . ': ' . $baru . ' vs ' . $lama; }
        }
    }
}
cek('harga warisan sama persis dengan rumus lama di semua kombinasi',
    $bedaHarga === [], implode(' | ', array_slice($bedaHarga, 0, 5)));

$bolakBalik = [];
foreach ([5000, 20000, 25000, 75000, 1000000] as $rate) {
    foreach (array_keys(TC_LAYANAN) as $kode) {
        $balik = tarif_ke_per_jam(tarif_dari_per_jam($rate, $kode), $kode);
        if ($balik !== $rate) { $bolakBalik[] = $kode . ' ' . $rate . ' -> ' . $balik; }
    }
}
cek('tarif per jam bolak-balik ke satuan layanan tetap utuh',
    $bolakBalik === [], implode(' | ', $bolakBalik));

echo "\n== Batas tarif ==\n";
[$minChat, $maxChat] = tarif_batas('chat');
[$minRem, $maxRem]   = tarif_batas('reminder');
cek('batas bawah chat sama dengan batas umum', $minChat === TALENT_TARIF_MIN);
cek('batas atas chat sama dengan batas umum', $maxChat === TALENT_TARIF_MAX);
/* Ini yang dulu salah: batasnya ikut dikali 24, jadi reminder paling murah
   Rp120.000 sehari, padahal reminder justru layanan yang paling perlu murah. */
cek('batas bawah reminder tidak ikut dikali 24', $minRem === TALENT_TARIF_MIN, (string) $minRem);
cek('batas atas reminder tidak ikut dikali 24', $maxRem === TALENT_TARIF_MAX, (string) $maxRem);

echo "\n== Format tampilan ==\n";
cek('tarif per jam ditulis dengan /jam', format_tarif(25000, 'chat') === 'Rp25.000/jam', format_tarif(25000, 'chat'));
cek('tarif harian ditulis dengan /hari', format_tarif(75000, 'pacar_virtual') === 'Rp75.000/hari', format_tarif(75000, 'pacar_virtual'));
cek('tarif sesi ditulis dengan /sesi', format_tarif(5000, 'reminder') === 'Rp5.000/sesi', format_tarif(5000, 'reminder'));

echo "\n== Tarif berlaku dan urutannya ==\n";
cek('tarif sendiri dipakai kalau ada', tarif_berlaku(['chat' => 12345], 25000, 'chat') === 12345);
cek('tarif nol dianggap belum diatur', tarif_berlaku(['chat' => 0], 25000, 'chat') === 25000);
cek('layanan lain tidak ikut terpengaruh', tarif_berlaku(['chat' => 12345], 25000, 'sleep_call') === 25000);

$semua = tarif_semua(['chat' => 12000], 25000, ['sleep_call', 'chat', 'reminder']);
cek('urutan tarif mengikuti urutan katalog, bukan urutan masukan',
    array_keys($semua) === ['chat', 'sleep_call', 'reminder'], implode(',', array_keys($semua)));
cek('layanan yang tidak dibuka tidak ikut muncul', !isset(tarif_semua([], 25000, ['chat'])['mabar']));
cek('tarif reminder warisan setara sehari penuh', $semua['reminder'] === 25000 * 24, (string) $semua['reminder']);

cek('termurah per jam ikut yang paling murah',
    tarif_termurah_per_jam(['chat' => 12000], 25000, ['chat', 'sleep_call']) === 12000);
cek('termurah per jam meratakan layanan bersatuan panjang dulu',
    tarif_termurah_per_jam(['reminder' => 24000], 25000, ['chat', 'reminder']) === 1000,
    (string) tarif_termurah_per_jam(['reminder' => 24000], 25000, ['chat', 'reminder']));
cek('tanpa layanan sama sekali, jatuh ke tarif profil',
    tarif_termurah_per_jam([], 25000, []) === 25000);

echo "\n== Angka \"mulai\" di kartu ==\n";
/* Ini sempat salah dan ketahuan waktu dicoba di browser: kartunya berbunyi
   "mulai Rp625/jam" karena reminder Rp15.000 sehari setara Rp625 per jam.
   Tidak ada satu pun layanan yang bisa dipesan sejam seharga itu. */
$m = tarif_mulai(['chat' => 12000, 'reminder' => 15000], 25000, ['chat', 'sleep_call', 'reminder']);
cek('yang dipampang layanan per jam termurah, bukan hasil perataan layanan harian',
    $m['kode'] === 'chat' && $m['nilai'] === 12000, json_encode($m));
cek('tulisannya lengkap dengan satuan', $m['teks'] === 'Rp12.000/jam', $m['teks']);
cek('ditandai beda karena tarifnya memang tidak seragam', $m['beda'] === true);

$m = tarif_mulai([], 25000, ['chat', 'sleep_call', 'reminder']);
cek('talent yang belum mengatur apa pun tidak ditandai beda', $m['beda'] === false, json_encode($m));
cek('dan angkanya tetap tarif profilnya', $m['teks'] === 'Rp25.000/jam', $m['teks']);

$m = tarif_mulai(['reminder' => 5000, 'pacar_virtual' => 75000], 25000, ['reminder', 'pacar_virtual']);
cek('talent tanpa layanan per jam dipampang dengan satuan aslinya',
    $m['satuan'] === 'sesi' && $m['teks'] === 'Rp5.000/sesi', json_encode($m));

$m = tarif_mulai([], 25000, []);
cek('tanpa layanan apa pun, tetap ada angka yang bisa ditampilkan',
    $m['teks'] === 'Rp25.000/jam' && $m['beda'] === false, json_encode($m));

echo "\n== Pemeriksaan masukan ==\n";
$u = periksa_tarif_layanan(['chat' => '30000'], ['chat']);
cek('angka yang wajar diterima', $u['errors'] === [] && $u['tarif'] === ['chat' => 30000]);

$u = periksa_tarif_layanan(['chat' => 'Rp 30.000'], ['chat']);
cek('titik, spasi, dan huruf Rp diabaikan', $u['tarif'] === ['chat' => 30000], json_encode($u['tarif']));

$u = periksa_tarif_layanan(['chat' => ''], ['chat']);
cek('kolom kosong berarti ikut tarif profil, bukan gratis', $u['errors'] === [] && $u['tarif'] === []);

$u = periksa_tarif_layanan(['chat' => '0'], ['chat']);
cek('nol juga berarti ikut tarif profil', $u['errors'] === [] && $u['tarif'] === []);

$u = periksa_tarif_layanan(['chat' => (string) (TALENT_TARIF_MIN - 1)], ['chat']);
cek('di bawah batas ditolak', count($u['errors']) === 1 && $u['tarif'] === []);

$u = periksa_tarif_layanan(['chat' => (string) (TALENT_TARIF_MAX + 1)], ['chat']);
cek('di atas batas ditolak', count($u['errors']) === 1 && $u['tarif'] === []);

$u = periksa_tarif_layanan(['reminder' => '5000'], ['reminder']);
cek('reminder Rp5.000 per sesi diterima', $u['errors'] === [] && $u['tarif'] === ['reminder' => 5000],
    implode(' ', $u['errors']));

$u = periksa_tarif_layanan(['mabar' => '40000'], ['chat']);
cek('tarif untuk layanan yang tidak dibuka diabaikan', $u['errors'] === [] && $u['tarif'] === []);

$u = periksa_tarif_layanan(['layanan-ngawur' => '40000'], ['layanan-ngawur']);
cek('kode layanan yang tidak dikenal diabaikan', $u['errors'] === [] && $u['tarif'] === []);

$u = periksa_tarif_layanan(['chat' => '1', 'sleep_call' => '2'], ['chat', 'sleep_call']);
cek('dua kesalahan sekaligus dilaporkan dua-duanya', count($u['errors']) === 2);

echo "\n== Talent contoh ==\n";
$email = 'uji-tarif-' . bin2hex(random_bytes(6)) . '@contoh.invalid';
$pdo->prepare('INSERT INTO talents (name, email, phone, password_hash, age, gender, city, minat, hobbies, bio, rate_per_hour, services, is_approved, is_active, is_verified, applied_service, created_at)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, 1, 1, ?, NOW())')
    ->execute(['Talent Uji Tarif', $email, '081200000001', password_hash(bin2hex(random_bytes(8)), PASSWORD_DEFAULT), 22, 'P', 'Kota Uji', 'curhat', 'uji', 'bio', 25000, 'chat,sleep_call,reminder', 'online']);
$talentId = (int) $pdo->lastInsertId();
$cust = (int) $pdo->query('SELECT id FROM customers ORDER BY id LIMIT 1')->fetchColumn();
cek('contoh siap', $talentId > 0 && $cust > 0);

echo "\n== Simpan dan baca ==\n";
cek('awalnya belum ada tarif khusus', tarif_talent($pdo, $talentId) === []);

$h = simpan_tarif_layanan($pdo, $talentId, ['chat' => '12000', 'sleep_call' => '40000', 'reminder' => '15000'], ['chat', 'sleep_call', 'reminder']);
cek('tiga tarif tersimpan', $h['success'] && count($h['tarif']) === 3, implode(' ', $h['errors']));
cek('dibaca lagi sama persis', tarif_talent($pdo, $talentId) === ['chat' => 12000, 'sleep_call' => 40000, 'reminder' => 15000],
    json_encode(tarif_talent($pdo, $talentId)));

$h = simpan_tarif_layanan($pdo, $talentId, ['chat' => '13000', 'sleep_call' => '40000', 'reminder' => '15000'], ['chat', 'sleep_call', 'reminder']);
cek('menyimpan ulang tidak menggandakan baris',
    (int) $pdo->query('SELECT COUNT(*) FROM talent_tarif_layanan WHERE talent_id = ' . $talentId)->fetchColumn() === 3);
cek('angka yang diubah ikut berubah', tarif_talent($pdo, $talentId)['chat'] === 13000);

$h = simpan_tarif_layanan($pdo, $talentId, ['chat' => '13000', 'sleep_call' => '40000'], ['chat', 'sleep_call']);
cek('layanan yang tidak lagi dibuka kehilangan tarifnya juga',
    !isset(tarif_talent($pdo, $talentId)['reminder']), json_encode(tarif_talent($pdo, $talentId)));

$h = simpan_tarif_layanan($pdo, $talentId, ['chat' => '13000', 'sleep_call' => '9'], ['chat', 'sleep_call']);
cek('satu angka salah membatalkan seluruh penyimpanan', !$h['success']);
cek('yang lama tidak ikut berubah waktu penyimpanan ditolak',
    tarif_talent($pdo, $talentId) === ['chat' => 13000, 'sleep_call' => 40000],
    json_encode(tarif_talent($pdo, $talentId)));

$h = simpan_tarif_layanan($pdo, $talentId, [], ['chat', 'sleep_call']);
cek('mengosongkan semua kolom menghapus semua tarif khusus', $h['success'] && tarif_talent($pdo, $talentId) === []);

echo "\n== Ambil banyak talent sekaligus ==\n";
simpan_tarif_layanan($pdo, $talentId, ['chat' => '11000'], ['chat']);
$peta = tarif_peta($pdo, [$talentId, 0, -5, $talentId]);
cek('peta tarif berisi talent yang diminta', ($peta[$talentId] ?? []) === ['chat' => 11000]);
cek('id yang tidak masuk akal tidak bikin galat', !isset($peta[0]) && !isset($peta[-5]));
cek('daftar kosong menghasilkan peta kosong', tarif_peta($pdo, []) === []);

/* Urutan hasilnya tidak boleh ikut urutan baris di database. Ini sempat salah
   sekali: barisnya keluar sesuai urutan MySQL, jadi hasilnya berubah-ubah
   antar panggilan dan apa pun yang membandingkannya jadi rapuh. */
simpan_tarif_layanan($pdo, $talentId, ['reminder' => '15000', 'sleep_call' => '40000', 'chat' => '11000'], ['chat', 'sleep_call', 'reminder']);
cek('urutan tarif yang dibaca mengikuti urutan katalog',
    array_keys(tarif_talent($pdo, $talentId)) === ['chat', 'sleep_call', 'reminder'],
    implode(',', array_keys(tarif_talent($pdo, $talentId))));

/* Baris dengan kode layanan yang sudah tidak dikenal (misal layanannya
   dihapus dari katalog suatu hari) harus dilewati, bukan ikut terbawa. */
$pdo->prepare('INSERT INTO talent_tarif_layanan (talent_id, service_code, tarif) VALUES (?, ?, ?)')
    ->execute([$talentId, 'layanan_dihapus', 9999]);
cek('kode layanan yang tidak dikenal di database dilewati',
    !isset(tarif_talent($pdo, $talentId)['layanan_dihapus']));
$pdo->prepare("DELETE FROM talent_tarif_layanan WHERE talent_id = ? AND service_code = 'layanan_dihapus'")->execute([$talentId]);

echo "\n== Order memakai tarif yang benar ==\n";
$pdo->prepare('DELETE FROM orders WHERE talent_id = ?')->execute([$talentId]);
simpan_tarif_layanan($pdo, $talentId, ['chat' => '12000', 'reminder' => '15000'], ['chat', 'sleep_call', 'reminder']);

function ambilOrder(PDO $pdo, int $orderId): array
{
    $s = $pdo->prepare('SELECT * FROM orders WHERE id = ?');
    $s->execute([$orderId]);
    return $s->fetch(PDO::FETCH_ASSOC) ?: [];
}

$r = create_order($pdo, $cust, $talentId, 60, 'online', 'chat');
cek('order chat berhasil dibuat', $r['success'], implode(' ', $r['errors']));
$o = ambilOrder($pdo, (int) $r['order_id']);
cek('chat 1 jam memakai tarif sendiri Rp12.000', (int) $o['harga_asli'] === 12000, (string) ($o['harga_asli'] ?? '-'));
cek('rate_per_hour di baris order ikut tarif sendiri', (int) $o['rate_per_hour'] === 12000, (string) ($o['rate_per_hour'] ?? '-'));

$r = create_order($pdo, $cust, $talentId, 90, 'online', 'chat');
$o = ambilOrder($pdo, (int) $r['order_id']);
cek('chat 90 menit dihitung setengah jam lebih', (int) $o['harga_asli'] === 18000, (string) ($o['harga_asli'] ?? '-'));

$r = create_order($pdo, $cust, $talentId, 1440, 'online', 'reminder');
cek('order reminder berhasil dibuat', $r['success'], implode(' ', $r['errors']));
$o = ambilOrder($pdo, (int) $r['order_id']);
cek('reminder 1 hari memakai tarif harian Rp15.000', (int) $o['harga_asli'] === 15000, (string) ($o['harga_asli'] ?? '-'));
cek('reminder 1 hari dicatat setara Rp625 per jam', (int) $o['rate_per_hour'] === 625, (string) ($o['rate_per_hour'] ?? '-'));

$r = create_order($pdo, $cust, $talentId, 10080, 'online', 'reminder');
$o = ambilOrder($pdo, (int) $r['order_id']);
cek('reminder 7 hari tepat tujuh kali tarif hariannya', (int) $o['harga_asli'] === 105000, (string) ($o['harga_asli'] ?? '-'));

/* sleep_call sengaja tidak diberi tarif sendiri, jadi dia harus tetap memakai
   tarif profil, dengan angka yang persis sama seperti sebelum fitur ini ada. */
$r = create_order($pdo, $cust, $talentId, 120, 'online', 'sleep_call');
$o = ambilOrder($pdo, (int) $r['order_id']);
cek('layanan tanpa tarif sendiri tetap ikut tarif profil',
    (int) $o['harga_asli'] === calculate_order_price(25000, 120), (string) ($o['harga_asli'] ?? '-'));

cek('layanan yang tidak dibuka tetap ditolak',
    create_order($pdo, $cust, $talentId, 60, 'online', 'mabar')['success'] === false);
cek('durasi di luar daftar tetap ditolak',
    create_order($pdo, $cust, $talentId, 45, 'online', 'chat')['success'] === false);

echo "\n== Tombol admin ==\n";
cek('tindakan tarif_layanan dikenal', in_array('tarif_layanan', talent_kontrol_aksi(), true));

$j = talent_kontrol($pdo, 'tarif_layanan', $talentId, ['tarif_layanan' => ['chat' => '20000']], 'uji');
cek('admin bisa memasang tarif per layanan', $j['ok'] ?? false, json_encode($j));
cek('yang dipasang admin benar-benar tersimpan', tarif_talent($pdo, $talentId) === ['chat' => 20000],
    json_encode(tarif_talent($pdo, $talentId)));
cek('layanan lain ikut dibersihkan seperti di dashboard talent',
    !isset(tarif_talent($pdo, $talentId)['reminder']));

$j = talent_kontrol($pdo, 'tarif_layanan', $talentId, ['tarif_layanan' => ['chat' => '9']], 'uji');
cek('admin tidak bisa menembus batas bawah', ($j['ok'] ?? true) === false);
cek('tarif lama tidak ikut hilang waktu admin ditolak', tarif_talent($pdo, $talentId) === ['chat' => 20000]);

$j = talent_kontrol($pdo, 'tarif_layanan', $talentId, ['tarif_layanan' => 'bukan array'], 'uji');
cek('masukan yang bukan array tidak bikin galat', is_array($j));

$j = talent_kontrol($pdo, 'tarif_layanan', $talentId, [], 'uji');
cek('tanpa masukan sama sekali, semua kembali ikut tarif profil',
    ($j['ok'] ?? false) && tarif_talent($pdo, $talentId) === []);

echo "\n== Penjaga di kode ==\n";
$isiDash  = (string) @file_get_contents(__DIR__ . '/../dashboard-talent.php');
$isiIndex = (string) @file_get_contents(__DIR__ . '/../index.php');
$isiOrder = (string) @file_get_contents(__DIR__ . '/../includes/orders.php');
$isiAdmin = (string) @file_get_contents(__DIR__ . '/../admin/talent-aktif.php');
$isiApi   = (string) @file_get_contents(__DIR__ . '/../api/rute-customer.php');

cek('dashboard punya kolom tarif per layanan', strpos($isiDash, 'name="tarif[') !== false);
cek('dashboard memeriksa tarif sebelum menyimpan layanan',
    strpos($isiDash, 'periksa_tarif_layanan(') !== false
    && strpos($isiDash, 'periksa_tarif_layanan(') < strpos($isiDash, 'update_talent_services('));
cek('dashboard menyimpan tarifnya juga', strpos($isiDash, 'simpan_tarif_layanan(') !== false);
cek('dashboard mengirim data satuan ke layar', strpos($isiDash, 'tarifInfo') !== false);

/* Penjaga utama: create_order tidak boleh kembali membaca rate_per_hour
   mentah untuk layanan online. Kalau itu terjadi, tarif per layanan diam-diam
   berhenti dipakai dan tidak ada yang kelihatan rusak di layar. */
cek('create_order memakai tarif per layanan', strpos($isiOrder, 'tarif_berlaku(') !== false);
cek('create_order tidak lagi memakai tarif profil mentah untuk layanan online',
    strpos($isiOrder, ": (int) \$talent['rate_per_hour'];") === false);
cek('harga order dihitung dari satuan layanan', strpos($isiOrder, 'tarif_total(') !== false);

cek('beranda mengambil tarif sekali untuk semua talent', strpos($isiIndex, 'tarif_peta(') !== false);
cek('beranda mengirim tarif per layanan ke jendela pesanan', strpos($isiIndex, 'tarifModal') !== false);
cek('hitungan harga di jendela pesanan memakai satuan layanan', strpos($isiIndex, 'tarifKode.menit') !== false);
cek('jendela foto menampilkan rincian tarif', strpos($isiIndex, 'data-tarif-rinci') !== false);
cek('rincian tarif dipasang sebagai teks, bukan HTML', strpos($isiIndex, 'kanan.textContent = baris[1]') !== false);

cek('halaman admin punya form tarif per layanan', strpos($isiAdmin, 'name="tarif_layanan[') !== false);
cek('halaman admin meneruskan masukannya', strpos($isiAdmin, "'tarif_layanan' => \$_POST['tarif_layanan']") !== false);

cek('API mengirim tarif per layanan', strpos($isiApi, "'tarif_layanan'") !== false);
cek('API mengirim tarif termurah', strpos($isiApi, 'tarif_termurah_per_jam(') !== false);
cek('API mengirim tulisan tarif mulai yang sudah siap pakai', strpos($isiApi, "'tarif_mulai_teks'") !== false);
cek('beranda memakai tarif_mulai, bukan menghitung sendiri', strpos($isiIndex, 'tarif_mulai(') !== false);

/* Nama durasi harus tahu layanannya. Kalau ada yang mengembalikannya ke
   duration_label() polos, reminder kembali berbunyi "1 hari" padahal tarifnya
   ditulis per sesi, dan pembacanya bingung sendiri. */
$isiCust  = (string) @file_get_contents(__DIR__ . '/../dashboard-customer.php');
$isiOrdAd = (string) @file_get_contents(__DIR__ . '/../admin/order.php');
$isiDibuat = (string) @file_get_contents(__DIR__ . '/../pesanan-dibuat.php');
foreach ([
    'riwayat order customer' => $isiCust,
    'riwayat order talent'   => $isiDash,
    'halaman order admin'    => $isiOrdAd,
    'halaman pesanan dibuat' => $isiDibuat,
    'pesan WhatsApp order'   => $isiOrder,
] as $namaBerkas => $isiBerkas) {
    cek($namaBerkas . ' menamai durasi sesuai layanannya',
        strpos($isiBerkas, 'durasi_label(') !== false
        && preg_match('/(?<!_)\bduration_label\(\(int\)/', $isiBerkas) === 0);
}
cek('penamaan durasi di jendela pesanan ikut layanan yang dipilih',
    strpos($isiIndex, 'durationLabel(m, c)') !== false);
cek('jendela pesanan tahu panjang satu sesi tiap layanan',
    strpos($isiIndex, 'satuanMenit') !== false && strpos($isiIndex, 'pakaiSesi') !== false);
cek('hitungan di dashboard talent ikut penamaan sesi',
    strpos($isiDash, 'labelDurasi(pendek, info)') !== false);

echo "\n== Bersih-bersih ==\n";
$pdo->prepare('DELETE FROM orders WHERE talent_id = ?')->execute([$talentId]);
$pdo->prepare('DELETE FROM talents WHERE id = ?')->execute([$talentId]);
cek('baris tarif ikut terhapus waktu talentnya dihapus',
    (int) $pdo->query('SELECT COUNT(*) FROM talent_tarif_layanan WHERE talent_id = ' . $talentId)->fetchColumn() === 0);

echo "\n----------------------------------------\n";
echo "Lulus: $lulus   Gagal: $gagal\n";
echo "----------------------------------------\n\n";
if (PHP_SAPI === 'cli') { exit($gagal === 0 ? 0 : 1); }
