<?php
/**
 * Uji halaman Admin > Talent Aktif.
 *
 * Tombol di panel admin itu bahaya kalau salah: satu klik bisa menghilangkan
 * talent dari situs. Jadi yang diuji di sini bukan cuma "apakah berubah",
 * tapi juga "apakah cuma baris itu yang berubah", karena kesalahan yang paling
 * merusak di halaman semacam ini adalah UPDATE yang lupa WHERE.
 *
 * Akun talent uji dibuat dan dihapus sendiri oleh berkas ini. Tidak ada satu
 * pun talent sungguhan yang disentuh, dan itu ikut diperiksa di akhir.
 *
 * Jalankan dari CLI:  php tests/uji-talent-aktif.php
 */
if (PHP_SAPI !== 'cli' && !defined('TC_UJI_HTTP')) { http_response_code(404); exit; }

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/services.php';
require_once __DIR__ . '/../includes/talent-kontrol.php';

$pdo = temancerita_db();
$lulus = 0; $gagal = 0;

function cek(string $nama, bool $benar, string $info = ''): void
{
    global $lulus, $gagal;
    if ($benar) { $lulus++; echo "  ok   $nama\n"; }
    else        { $gagal++; echo "  GAGAL $nama " . $info . "\n"; }
}

function isiBerkasUji(string $jalur): string
{
    return (string) @file_get_contents($jalur);
}

function ambil(PDO $pdo, int $id): array
{
    $s = $pdo->prepare('SELECT * FROM talents WHERE id = ?');
    $s->execute([$id]);
    return $s->fetch() ?: [];
}

/* ─────────────────────────────────────────────────────────────────────── */
echo "\n== 1. Berkas dan penjagaan halaman ==\n";

$halaman = __DIR__ . '/../admin/talent-aktif.php';
$logika  = __DIR__ . '/../includes/talent-kontrol.php';
cek('halaman admin/talent-aktif.php ada', is_file($halaman));
cek('berkas logika includes/talent-kontrol.php ada', is_file($logika));

$isiHal = (string) @file_get_contents($halaman);
$isiLog = (string) @file_get_contents($logika);

cek('halaman mewajibkan login admin', strpos($isiHal, 'require_admin_login()') !== false);
cek('halaman memakai CSRF pada POST', strpos($isiHal, 'csrf_require()') !== false);
cek('setiap formulir membawa token CSRF',
    substr_count($isiHal, 'csrf_field()') >= substr_count($isiHal, '<form') - 1,
    substr_count($isiHal, 'csrf_field()') . ' token untuk ' . substr_count($isiHal, '<form') . ' form');
cek('halaman tidak diindeks mesin pencari', strpos($isiHal, 'noindex') !== false);
cek('tindakan berbahaya minta konfirmasi dulu', substr_count($isiHal, 'onsubmit="return confirm(') >= 3);

/* Kueri yang menempel nilai langsung ke SQL adalah pintu masuk penyuntikan.
   Yang boleh ditempel cuma potongan yang sudah disaring lewat daftar tetap. */
cek('tidak ada nilai pencarian yang ditempel langsung ke SQL',
    !preg_match('/WHERE[^;]*\\$(cari|status|verif|layanan)\\b/i', $isiLog));
/* Setiap UPDATE wajib membatasi diri ke satu baris. UPDATE yang lupa WHERE
   akan mengubah seluruh tabel talent dalam satu klik tombol, dan tidak ada
   cara membatalkannya. Jadi yang diperiksa bukan jumlahnya, tapi isi tiap
   pernyataannya satu per satu. */
$potong = explode('UPDATE talents SET', $isiLog);
array_shift($potong);
$tanpaWhere = 0;
foreach ($potong as $p) {
    if (stripos(substr($p, 0, 200), 'WHERE id = ?') === false) { $tanpaWhere++; }
}
cek('setiap UPDATE talents dibatasi ke satu id',
    count($potong) >= 4 && $tanpaWhere === 0,
    count($potong) . ' pernyataan, ' . $tanpaWhere . ' tanpa where');

/* ─────────────────────────────────────────────────────────────────────── */
echo "\n== 1b. Semua berkas PHP benar-benar bisa dibaca PHP ==\n";

/*
 * Ini ada karena satu kejadian nyata: includes/talent-kontrol.php sempat
 * memakai const di dalam blok if, yang tidak sah di PHP. Halamannya tetap
 * membalas 200 karena pengunjung tanpa sesi dialihkan ke login sebelum
 * berkas itu sempat dimuat, jadi dari luar semuanya kelihatan sehat padahal
 * admin yang sudah masuk akan kena layar kosong.
 *
 * token_get_all dengan TOKEN_PARSE menguraikan berkas persis seperti PHP
 * melakukannya, tapi tanpa menjalankan satu baris pun isinya. Jadi galat
 * sintaks di halaman mana pun ketahuan di sini, termasuk di halaman yang
 * tidak bisa dibuka uji otomatis karena butuh login.
 */
$lipat = static function (string $dir): array {
    $keluar = [];
    $isi = @scandir($dir) ?: [];
    foreach ($isi as $n) {
        if ($n === '.' || $n === '..') { continue; }
        $penuh = $dir . '/' . $n;
        if (is_dir($penuh)) { continue; }
        if (substr($n, -4) === '.php') { $keluar[] = $penuh; }
    }
    return $keluar;
};

$berkasPhp = array_merge(
    $lipat(__DIR__ . '/../admin'),
    $lipat(__DIR__ . '/../includes'),
    $lipat(__DIR__ . '/../api'),
    $lipat(__DIR__ . '/..')
);

$rusak = [];
foreach ($berkasPhp as $b) {
    try {
        token_get_all((string) file_get_contents($b), TOKEN_PARSE);
    } catch (Throwable $t) {
        $rusak[] = basename(dirname($b)) . '/' . basename($b) . ' baris ' . $t->getLine();
    }
}
cek('tidak ada berkas PHP yang galat sintaks', $rusak === [], implode('; ', $rusak));
cek('jumlah berkas yang diperiksa masuk akal', count($berkasPhp) >= 60, count($berkasPhp) . ' berkas');

/* ─────────────────────────────────────────────────────────────────────── */
echo "\n== 2. Akun uji ==\n";

/* Sisa akun uji dari jalan sebelumnya dibersihkan lebih dulu.

   Suite ini pernah mati di tengah tiga kali, dan tiap kali akun ujinya
   tertinggal di database lalu bikin pemeriksaan pencarian gagal di jalan
   berikutnya, seolah-olah ada yang rusak padahal cuma sampah sisa. Dibereskan
   di awal, bukan cuma di akhir, supaya suite ini menyembuhkan dirinya sendiri.

   Syaratnya dua sekaligus, nama persis dan email berakhiran .test, supaya
   tidak mungkin kena talent sungguhan. */
/* Catatan offline date dari jalan sebelumnya (sebelum pembersihannya ikut
   menghapus penanda talent#ID) dibereskan juga. Namanya persis nama akun uji. */
$pdo->prepare("DELETE FROM security_log WHERE jenis LIKE 'offline\\_%' AND identitas LIKE ?")->execute(['talent#% Talent Uji Kontrol']);
$sisa = $pdo->prepare('DELETE FROM talents WHERE name = ? AND email LIKE ?');
$sisa->execute(['Talent Uji Kontrol', '%@temanceritaa.test']);
if ($sisa->rowCount() > 0) {
    echo '  (dibersihkan ' . $sisa->rowCount() . ' sisa akun uji dari jalan sebelumnya)' . PHP_EOL;
    $pdo->prepare('DELETE FROM security_log WHERE identitas = ?')->execute(['Talent Uji Kontrol']);
}

$tanda = 'uji-aktif-' . bin2hex(random_bytes(4)) . '@temanceritaa.test';
$pdo->prepare(
    'INSERT INTO talents (name, email, phone, password_hash, age, gender, city, minat, hobbies, bio,
     rate_text, rate_per_hour, services, is_approved, is_active, created_at, updated_at,
     applied_service, screening_status, ktp_status, offline_available, offline_rate_per_hour, is_verified, offline_verified)
     VALUES (?, ?, ?, ?, 24, ?, ?, ?, ?, ?, ?, ?, ?, 1, 1, NOW(), NOW(), ?, ?, ?, 0, 0, 0, 0)'
)->execute([
    'Talent Uji Kontrol', $tanda, '08' . random_int(1000000000, 1999999999),
    password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT),
    'P', 'Bandung', 'musik', 'uji otomatis', 'Akun uji, bukan orang sungguhan.',
    'Rp 25rb/jam', 25000, 'chat', 'online', 'lolos', 'belum',
]);
$id = (int) $pdo->lastInsertId();
cek('akun talent uji dibuat', $id > 0);

/* Talent tetangga dipakai sebagai saksi: kalau ada UPDATE yang lupa WHERE,
   baris ini ikut berubah dan ketahuan. */
$saksiId = (int) $pdo->query('SELECT id FROM talents WHERE is_approved = 1 AND id <> ' . $id . ' ORDER BY id LIMIT 1')->fetchColumn();
$saksiAwal = $saksiId ? ambil($pdo, $saksiId) : [];
cek('ada talent lain sebagai pembanding', $saksiId > 0);

$jumlahAwal = (int) $pdo->query('SELECT COUNT(*) FROM talents')->fetchColumn();

/* ─────────────────────────────────────────────────────────────────────── */
echo "\n== 3. Tombol libur dan online ==\n";

$h = talent_kontrol($pdo, 'libur', $id, [], 'uji');
cek('tombol libur berhasil', $h['ok'] === true, (string) $h['pesan']);
cek('status libur benar-benar tersimpan', (int) ambil($pdo, $id)['is_active'] === 0);
cek('pesannya menyebut nama talentnya', strpos($h['pesan'], 'Talent Uji Kontrol') !== false);

$h = talent_kontrol($pdo, 'online', $id, [], 'uji');
cek('tombol online berhasil', $h['ok'] === true, (string) $h['pesan']);
cek('status online benar-benar tersimpan', (int) ambil($pdo, $id)['is_active'] === 1);

/* ─────────────────────────────────────────────────────────────────────── */
echo "\n== 4. Tombol verifikasi (lencana dari KTP) ==\n";

/* Lencana di kartu berasal dari ktp_status, bukan is_verified (verifikasi
   email). Memasangnya harus lewat halaman Verifikasi identitas sambil melihat
   foto KTP, karena lencana itu sekaligus syarat offline date. Jadi tombol verif
   di sini menolak dan tidak mengubah apa pun. */
$h = talent_kontrol($pdo, 'verif', $id, [], 'uji');
cek('tombol tandai terverifikasi diarahkan ke halaman Verifikasi identitas',
    $h['ok'] === false && strpos($h['pesan'], 'Verifikasi identitas') !== false, (string) $h['pesan']);
$t4 = ambil($pdo, $id);
cek('verif tidak mengubah ktp_status maupun is_verified', $t4['ktp_status'] === 'belum' && (int) $t4['is_verified'] === 0);

$h = talent_kontrol($pdo, 'batal_verif', $id, [], 'uji');
cek('cabut verifikasi ditolak kalau memang belum terverifikasi', $h['ok'] === false, (string) $h['pesan']);

/* Talent yang sudah terverifikasi KTP dan terdaftar offline date: mencabut
   verifikasinya ikut menggugurkan pendaftaran offline date-nya. */
$pdo->prepare("UPDATE talents SET ktp_status = 'terverifikasi', offline_verified = 1, offline_available = 1, offline_rate_per_hour = 150000 WHERE id = ?")
    ->execute([$id]);
$h = talent_kontrol($pdo, 'batal_verif', $id, [], 'uji');
$t4 = ambil($pdo, $id);
cek('tombol cabut verifikasi berhasil', $h['ok'] === true, (string) $h['pesan']);
cek('lencana KTP benar-benar dicabut', $t4['ktp_status'] === 'ditolak');
cek('pendaftaran offline date ikut gugur', (int) $t4['offline_verified'] === 0 && (int) $t4['offline_available'] === 0);
$pdo->prepare("UPDATE talents SET ktp_status = 'belum', ktp_alasan = NULL, ktp_diperiksa = NULL, ktp_oleh = NULL WHERE id = ?")
    ->execute([$id]);

/* ─────────────────────────────────────────────────────────────────────── */
echo "\n== 5. Ubah tarif, termasuk yang ditolak ==\n";

$h = talent_kontrol($pdo, 'tarif', $id, ['tarif' => 45000], 'uji');
cek('tarif wajar diterima', $h['ok'] === true, (string) $h['pesan']);
cek('tarif baru tersimpan', (int) ambil($pdo, $id)['rate_per_hour'] === 45000);

$h = talent_kontrol($pdo, 'tarif', $id, ['tarif' => 1000], 'uji');
cek('tarif terlalu kecil ditolak', $h['ok'] === false);
cek('tarif lama tidak ikut berubah saat ditolak', (int) ambil($pdo, $id)['rate_per_hour'] === 45000);

$h = talent_kontrol($pdo, 'tarif', $id, ['tarif' => 9999999], 'uji');
cek('tarif terlalu besar ditolak', $h['ok'] === false);
cek('tarif tetap utuh setelah dua penolakan', (int) ambil($pdo, $id)['rate_per_hour'] === 45000);

$h = talent_kontrol($pdo, 'tarif', $id, ['tarif' => 'seratus ribu'], 'uji');
cek('tarif bukan angka ditolak', $h['ok'] === false);

/* ─────────────────────────────────────────────────────────────────────── */
echo "\n== 6. Catatan internal ==\n";

$h = talent_kontrol($pdo, 'catatan', $id, ['catatan' => 'Sering telat balas chat.'], 'uji');
cek('catatan tersimpan', $h['ok'] === true && ambil($pdo, $id)['screening_note'] === 'Sering telat balas chat.');

$panjang = str_repeat('a', 800);
talent_kontrol($pdo, 'catatan', $id, ['catatan' => $panjang], 'uji');
cek('catatan kepanjangan dipotong, bukan bikin galat',
    mb_strlen((string) ambil($pdo, $id)['screening_note']) === 500,
    (string) mb_strlen((string) ambil($pdo, $id)['screening_note']));

talent_kontrol($pdo, 'catatan', $id, ['catatan' => ''], 'uji');
cek('catatan bisa dikosongkan lagi', ambil($pdo, $id)['screening_note'] === '');

/* ─────────────────────────────────────────────────────────────────────── */
echo "\n== 7. Tindakan dan sasaran yang tidak sah ==\n";

$h = talent_kontrol($pdo, 'hapus_semua', $id, [], 'uji');
cek('tindakan yang tidak dikenal ditolak', $h['ok'] === false);

$h = talent_kontrol($pdo, 'libur', 999999999, [], 'uji');
cek('id talent yang tidak ada ditolak', $h['ok'] === false);

$h = talent_kontrol($pdo, 'libur', 0, [], 'uji');
cek('id nol ditolak', $h['ok'] === false);

$h = talent_kontrol($pdo, 'libur', -5, [], 'uji');
cek('id negatif ditolak', $h['ok'] === false);

cek('tidak ada baris talent yang terhapus oleh tindakan apa pun',
    (int) $pdo->query('SELECT COUNT(*) FROM talents')->fetchColumn() === $jumlahAwal);

/* ─────────────────────────────────────────────────────────────────────── */
echo "\n== 8. Talent lain tidak ikut tersentuh ==\n";

if ($saksiId) {
    $saksiKini = ambil($pdo, $saksiId);
    $sama = true;
    foreach (['is_active', 'is_approved', 'is_verified', 'rate_per_hour', 'screening_note'] as $kolom) {
        if (($saksiAwal[$kolom] ?? null) !== ($saksiKini[$kolom] ?? null)) { $sama = false; }
    }
    cek('talent pembanding sama sekali tidak berubah', $sama);
}

/* ─────────────────────────────────────────────────────────────────────── */
echo "\n== 9. Cabut persetujuan ==\n";

$h = talent_kontrol($pdo, 'cabut', $id, [], 'uji');
cek('tombol cabut persetujuan berhasil', $h['ok'] === true, (string) $h['pesan']);
$stl = ambil($pdo, $id);
cek('persetujuan benar-benar dicabut', (int) $stl['is_approved'] === 0);
cek('sekaligus disetel tidak online', (int) $stl['is_active'] === 0);
cek('datanya tidak dihapus, hanya ditandai', !empty($stl['name']) && !empty($stl['email']));

$h = talent_kontrol($pdo, 'cabut', $id, [], 'uji');
cek('mencabut dua kali ditolak dengan sopan', $h['ok'] === false);

$h = talent_kontrol($pdo, 'online', $id, [], 'uji');
cek('yang sudah dicabut tidak bisa dionlinekan langsung', $h['ok'] === false, (string) $h['pesan']);
cek('statusnya tetap tidak online', (int) ambil($pdo, $id)['is_active'] === 0);

/* ─────────────────────────────────────────────────────────────────────── */
echo "\n== 10. Daftar dan saringan ==\n";

$pdo->prepare('UPDATE talents SET is_approved = 1, is_active = 1, is_verified = 1 WHERE id = ?')->execute([$id]);

$semua = talent_kontrol_daftar($pdo, []);
cek('daftar mengembalikan talent aktif', count($semua) > 0);
cek('talent uji ikut muncul di daftar',
    in_array($id, array_map(static fn ($t) => (int) $t['id'], $semua), true));

$onlineSaja = talent_kontrol_daftar($pdo, ['status' => 'online']);
cek('saringan online benar-benar menyaring',
    !array_filter($onlineSaja, static fn ($t) => (int) $t['is_active'] !== 1));

$liburSaja = talent_kontrol_daftar($pdo, ['status' => 'libur']);
cek('saringan libur benar-benar menyaring',
    !array_filter($liburSaja, static fn ($t) => (int) $t['is_active'] !== 0));

$verifSaja = talent_kontrol_daftar($pdo, ['verif' => 'ya']);
cek('saringan terverifikasi menyaring dari KTP, bukan verifikasi email',
    count($verifSaja) > 0 && !array_filter($verifSaja, static fn ($t) => ($t['ktp_status'] ?? '') !== 'terverifikasi'));
$belumVerif = talent_kontrol_daftar($pdo, ['verif' => 'belum']);
cek('saringan belum KTP tidak memuat yang terverifikasi',
    !array_filter($belumVerif, static fn ($t) => ($t['ktp_status'] ?? '') === 'terverifikasi'));
$offlineSaja = talent_kontrol_daftar($pdo, ['layanan' => 'offline']);
cek('saringan offline date hanya berisi yang terdaftar atau dicabut',
    !array_filter($offlineSaja, static fn ($t) => !in_array((int) $t['offline_verified'], [1, 2], true)));

$cariHasil = talent_kontrol_daftar($pdo, ['cari' => 'Talent Uji Kontrol']);
cek('pencarian nama menemukan talent uji', count($cariHasil) === 1 && (int) $cariHasil[0]['id'] === $id,
    count($cariHasil) . ' hasil');

$cariAneh = talent_kontrol_daftar($pdo, ['cari' => "' OR 1=1 -- "]);
cek('pencarian berisi kutip tidak membocorkan seluruh tabel', count($cariAneh) === 0, count($cariAneh) . ' hasil');

$urutNama = talent_kontrol_daftar($pdo, ['urut' => 'nama']);
$nama = array_map(static fn ($t) => (string) $t['name'], $urutNama);
$namaUrut = $nama; sort($namaUrut, SORT_FLAG_CASE | SORT_STRING);
cek('urutan nama benar-benar terurut', $nama === $namaUrut);

$urutNgawur = talent_kontrol_daftar($pdo, ['urut' => 'id; DROP TABLE talents']);
cek('pilihan urutan di luar daftar tidak dieksekusi', count($urutNgawur) === count($semua));
cek('tabel talents masih utuh setelah itu',
    (int) $pdo->query('SELECT COUNT(*) FROM talents')->fetchColumn() === $jumlahAwal);

/* ─────────────────────────────────────────────────────────────────────── */
echo "\n== 10b. Halaman memakai logika yang sama, bukan salinannya ==\n";

/*
 * Kalau halaman punya salinan logikanya sendiri, uji di berkas ini lulus
 * semua sementara tombol yang benar-benar diklik admin menjalankan kode lain
 * yang tidak pernah diuji. Dua salinan selalu berakhir berbeda.
 */
cek('halaman memuat berkas logika', strpos($isiHal, "includes/talent-kontrol.php'") !== false);
cek('tombol diproses lewat talent_kontrol()', strpos($isiHal, 'talent_kontrol(') !== false);
cek('daftar diambil lewat talent_kontrol_daftar()', strpos($isiHal, 'talent_kontrol_daftar(') !== false);
cek('ringkasan diambil lewat talent_kontrol_ringkas()', strpos($isiHal, 'talent_kontrol_ringkas(') !== false);
cek('statistik order diambil lewat talent_kontrol_order()', strpos($isiHal, 'talent_kontrol_order(') !== false);
cek('halaman tidak punya UPDATE talents sendiri', stripos($isiHal, 'UPDATE talents') === false);
cek('halaman tidak merakit WHERE-nya sendiri', stripos($isiHal, 'SELECT * FROM talents') === false);

/*
 * Uji otomatis tidak bisa masuk sebagai admin, jadi tampilan halaman tidak
 * pernah benar-benar dirender di sini. Yang bisa dilakukan: mengambil semua
 * kolom yang dibaca cetakannya lewat $t['...'], lalu memastikan kolom itu
 * memang ada di baris yang dikirim talent_kontrol_daftar(). Ini yang
 * menangkap salah nama kolom, penyebab layar kosong yang paling sering.
 */
preg_match_all('/\\$t\\[.([a-z_0-9]+).\\]/i', $isiHal, $kolomDipakai);
$kolom = array_values(array_unique($kolomDipakai[1]));
$contoh = talent_kontrol_daftar($pdo, ['cari' => 'Talent Uji Kontrol']);
$hilang = [];
if ($contoh) {
    foreach ($kolom as $k) {
        if (!array_key_exists($k, $contoh[0])) { $hilang[] = $k; }
    }
}
cek('semua kolom yang dibaca cetakan halaman memang ada di datanya',
    $contoh !== [] && $hilang === [], implode(', ', $hilang) ?: 'tidak ada baris contoh');
cek('jumlah kolom yang diperiksa masuk akal', count($kolom) >= 8, count($kolom) . ' kolom');

/* ─────────────────────────────────────────────────────────────────────── */
echo "\n== 11. Ringkasan dan statistik order ==\n";

$ringkas = talent_kontrol_ringkas($pdo);
cek('ringkasan punya keempat angka',
    isset($ringkas['total'], $ringkas['online'], $ringkas['libur'], $ringkas['terverifikasi']));
cek('online ditambah libur sama dengan total',
    $ringkas['online'] + $ringkas['libur'] === $ringkas['total'],
    $ringkas['online'] . ' + ' . $ringkas['libur'] . ' vs ' . $ringkas['total']);
cek('total ringkasan cocok dengan jumlah daftar tanpa saringan',
    $ringkas['total'] === count($semua), $ringkas['total'] . ' vs ' . count($semua));

$stat = talent_kontrol_order($pdo, [$id]);
cek('statistik order untuk talent tanpa order berupa daftar kosong', $stat === []);
cek('statistik order untuk daftar id kosong tidak bikin galat', talent_kontrol_order($pdo, []) === []);

cek('nomor 08 diubah jadi 62 untuk tautan WhatsApp', talent_kontrol_wa('081234567890') === '6281234567890');
cek('nomor yang sudah 62 dibiarkan', talent_kontrol_wa('6281234567890') === '6281234567890');
cek('spasi dan tanda hubung di nomor dibersihkan', talent_kontrol_wa('0812-3456-7890') === '6281234567890');

/* ─────────────────────────────────────────────────────────────────────── */
echo "\n== 12. Halaman lewat HTTP ==\n";

function ambilHal(string $jalur, string $metode = 'GET', array $badan = []): array
{
    usleep(150000);
    $ch = curl_init(rtrim(APP_URL, '/') . $jalur);
    $opsi = [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_FOLLOWLOCATION => true];
    if ($metode === 'POST') { $opsi[CURLOPT_POST] = true; $opsi[CURLOPT_POSTFIELDS] = http_build_query($badan); }
    curl_setopt_array($ch, $opsi);
    $b = (string) curl_exec($ch);
    $k = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ['kode' => $k, 'badan' => $b];
}

$r = ambilHal('/admin/talent-aktif.php');
cek('halaman tanpa login diarahkan ke login admin',
    strpos($r['badan'], 'Admin Login') !== false, 'kode ' . $r['kode']);
cek('halaman tidak membocorkan nama talent ke yang belum masuk',
    strpos($r['badan'], 'Talent Uji Kontrol') === false);

$idSebelum = ambil($pdo, $id);
$p = ambilHal('/admin/talent-aktif.php', 'POST', ['aksi' => 'cabut', 'id' => $id]);
cek('POST tanpa login diarahkan ke login admin', strpos($p['badan'], 'Admin Login') !== false);
cek('POST tanpa login tidak mengubah apa pun',
    (int) ambil($pdo, $id)['is_approved'] === (int) $idSebelum['is_approved']);

$p2 = ambilHal('/admin/talent-aktif.php', 'POST', ['aksi' => 'libur', 'id' => $id, 'csrf_token' => 'palsu']);
cek('POST dengan token CSRF palsu juga tidak mengubah apa pun',
    (int) ambil($pdo, $id)['is_active'] === (int) $idSebelum['is_active']);

cek('tidak ada galat PHP bocor ke halaman',
    !preg_match('/(Fatal error|Parse error|Warning:|Notice:)/', $r['badan'] . $p['badan']));

$nav = (string) @file_get_contents(__DIR__ . '/../includes/admin-nav.php');
cek('menu Talent Aktif terpasang di navigasi admin', strpos($nav, 'talent-aktif.php') !== false);

/* ─────────────────────────────────────────────────────────────────────── */
echo "\n== 12b. Siapa yang tampil di situs dan siapa yang berlencana ==\n";

/*
 * Bagian ini ada karena dua kolom pernah tertukar dan akibatnya mahal.
 *
 * is_verified itu verifikasi email waktu mendaftar. ktp_status itu yang
 * menentukan lencana Terverifikasi. Beranda dulu menyaring pakai is_verified,
 * jadi 169 talent yang sudah lolos seleksi tidak pernah muncul sama sekali,
 * dan tidak ada yang sadar karena dari luar situsnya kelihatan normal.
 */
$isiBeranda = isiBerkasUji(__DIR__ . "/../index.php");
$isiOffline = isiBerkasUji(__DIR__ . "/../rental-offline.php");

cek('beranda tidak lagi menyaring pakai is_verified',
    !preg_match('/WHERE[^"]*is_verified\s*=\s*1/i', $isiBeranda));
cek('beranda menyembunyikan talent yang diarsipkan',
    strpos($isiBeranda, "arsip_pada IS NULL") !== false);
cek('lencana di kartu dipasang dari ktp_status, bukan is_verified',
    strpos($isiBeranda, "ktp_terverifikasi(") !== false);

/* Rental Offline sengaja tetap ketat. Di sana orangnya bertemu langsung, jadi
   yang disyaratkan adalah KTP terverifikasi lewat offline_syarat_sql(), bukan
   is_verified yang cuma verifikasi email. Sampai 30 Sep 2026 halaman ini
   keliru memakai is_verified. */
cek('rental offline mensyaratkan KTP terverifikasi lewat offline_syarat_sql',
    strpos($isiOffline, 'offline_syarat_sql()') !== false
    && strpos(offline_syarat_sql(), "ktp_status = 'terverifikasi'") !== false
    && strpos(offline_syarat_sql(), 'offline_verified = 1') !== false);
cek('rental offline tidak lagi memakai is_verified', strpos($isiOffline, 'is_verified = 1') === false);

$mestinya = (int) $pdo->query(
    "SELECT COUNT(*) FROM talents WHERE is_approved = 1 AND is_active = 1 AND arsip_pada IS NULL AND akun_uji = 0"
)->fetchColumn();
$beranda = (string) (ambilHal('/')['badan'] ?? '');
$adaKartu = substr_count($beranda, 'id="talent-');
cek('jumlah kartu di beranda sama dengan jumlah talent aktif di database',
    $adaKartu === $mestinya, $adaKartu . ' kartu vs ' . $mestinya . ' baris');
cek('beranda menampilkan lebih dari sepuluh talent', $adaKartu > 10, (string) $adaKartu);

$berlencana = (int) $pdo->query(
    "SELECT COUNT(*) FROM talents WHERE ktp_status = 'terverifikasi'
       AND is_approved = 1 AND is_active = 1 AND arsip_pada IS NULL"
)->fetchColumn();
/* Dihitung dari kartunya saja. Tombol saringan "Hanya yang terverifikasi" di
   atas daftar juga memakai data-verif="1", dan kalau ikut terhitung angkanya
   selalu meleset satu. */
preg_match_all('/class="talent-card[^>]*data-verif="1"/', $beranda, $kartuVerif);
cek('kartu berlencana jumlahnya sama dengan yang lolos KTP',
    count($kartuVerif[0]) === $berlencana,
    count($kartuVerif[0]) . ' vs ' . $berlencana);
cek('lencana tidak diberikan ke semua orang',
    $berlencana < $mestinya, $berlencana . ' dari ' . $mestinya);

/* ─────────────────────────────────────────────────────────────────────── */
echo "\n== 12c. Kartu talent yang diringkas ==\n";

$isiTajam = isiBerkasUji(__DIR__ . "/../assets/css/tajam.css");

/* Sejak beranda dirombak (24 Sep 2026), bio tidak lagi ada di kartu. Kartu
   cuma memuat foto, nama, kota, dan tarif; bio dibaca di jendela foto, dibawa
   lewat data-bio pada tombol fotonya. */
cek('bio dibawa tombol foto ke jendela, bukan ditulis di kartu',
    strpos($beranda, 'data-bio="') !== false && strpos($beranda, 'class="t-bio"') === false);
cek('jendela foto punya tempat untuk bio',
    strpos($beranda, 'id="fotoBio"') !== false);

/* Tombolnya harus keluar dalam keadaan tersembunyi. JavaScript yang
   memunculkannya, dan hanya kalau bionya memang terpotong. Kalau HTML-nya
   sudah menampilkan tombol, bio pendek pun dapat tombol yang tidak membuka
   apa-apa. */
preg_match_all('/<button[^>]*id="fotoBioLagi"[^>]*>/', $beranda, $tombolBio);
$tanpaHidden = array_values(array_filter($tombolBio[0], static fn ($b) => strpos($b, 'hidden') === false));
cek('tombol Selengkapnya bio keluar dalam keadaan tersembunyi',
    $tombolBio[0] !== [] && $tanpaHidden === [],
    count($tanpaHidden) . ' tombol tanpa hidden');

/* Pemotongan bio dilakukan CSS, bukan PHP. Kalau teksnya dipotong di server,
   tombol Selengkapnya tidak punya apa-apa untuk dibuka, dan mesin pencari
   cuma melihat separuh isinya. */
$bioTerpanjang = (string) $pdo->query(
    "SELECT bio FROM talents WHERE is_approved = 1 AND is_active = 1 AND arsip_pada IS NULL
       AND bio IS NOT NULL AND bio <> '' ORDER BY CHAR_LENGTH(bio) DESC LIMIT 1"
)->fetchColumn();
cek('bio terpanjang tetap utuh di HTML, tidak dipotong server',
    $bioTerpanjang === '' || strpos($beranda, htmlspecialchars(mb_substr($bioTerpanjang, 0, 60), ENT_QUOTES, 'UTF-8')) !== false,
    mb_strlen($bioTerpanjang) . ' karakter');

cek('bio dipotong tiga baris lewat CSS',
    preg_match('/\.t-bio\s*\{[^}]*line-clamp:\s*3/s', $isiTajam) === 1);
cek('kelas terbuka melepas pemotongan',
    preg_match('/\.t-bio\.terbuka\s*\{[^}]*line-clamp:\s*none/s', $isiTajam) === 1);
cek('jam aktif ikut dipotong supaya tidak mendorong tombol turun',
    preg_match('/\.t-jam\s*\{[^}]*line-clamp:\s*2/s', $isiTajam) === 1);
cek('nama dibatasi satu baris',
    strpos($isiTajam, 'flex-wrap: nowrap') !== false);

/* Kolomnya harus cukup sempit supaya empat kartu muat sebaris di desktop.
   Ini inti permintaannya: lebih banyak orang kelihatan tanpa menggulir. */
preg_match('/\.talent-grid\s*\{[^}]*minmax\((\d+)px/s', $isiTajam, $mGrid);
cek('lebar kolom kartu diperkecil', isset($mGrid[1]) && (int) $mGrid[1] <= 230,
    ($mGrid[1] ?? '?') . 'px');

/* Tarif dan tombol sempat saling menabrak setelah kartunya dipersempit:
   tarif termahal butuh 107 piksel, tombolnya 155, ruang yang ada 219. Kaki
   kartu sekarang boleh membungkus, jadi tombolnya turun ke baris sendiri
   daripada menindih harganya. */
/* Ada lebih dari satu blok .talent-bottom di berkas itu, dan yang menang
   adalah yang terakhir. Sempat diperiksa dengan preg_match yang cuma
   mengambil blok pertama, lalu dilaporkan gagal padahal aturannya ada. */
preg_match_all('/\\.talent-bottom\\s*\\{[^}]*\\}/s', $isiTajam, $mKaki);
$kaki = implode(' ', $mKaki[0] ?? []);
cek('kaki kartu boleh membungkus supaya tarif tidak tertindih',
    strpos($kaki, 'flex-wrap: wrap') !== false,
    count($mKaki[0] ?? []) . ' blok diperiksa');
cek('tombol melar mengisi barisnya sendiri',
    preg_match('/\\.btn-chat\\s*\\{[^}]*flex:\\s*1 1 auto/s', $isiTajam) === 1);

/* Kata "Talent" dibuang dari saringan gender. Yang disaring memang talent,
   jadi mengulanginya di tiap tombol cuma menambah panjang tanpa arti. */
cek('saringan gender tidak lagi mengulang kata Talent',
    strpos($isiBeranda, 'Talent Perempuan') === false
    && strpos($isiBeranda, 'Talent Laki-laki') === false);
cek('saringan gender tetap ada', strpos($isiBeranda, '>Perempuan</button>') !== false
    && strpos($isiBeranda, '>Laki-laki</button>') !== false);

/* ─────────────────────────────────────────────────────────────────────── */
echo "\n== 12d. Urutan talent di beranda ==\n";

require_once __DIR__ . '/../includes/talent-urut.php';
require_once __DIR__ . '/../includes/orders.php';

cek('kolom unggulan ada di database', (static function (PDO $pdo) {
    $q = $pdo->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS
                          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME IN (?, ?)");
    $q->execute(['talents', 'unggulan', 'unggulan_pada']);
    return (int) $q->fetchColumn() === 2;
})($pdo));
cek('migrasi unggulan aman dijalankan ulang', urut_siapkan_kolom($pdo) === []);

/* Penilaian profil tidak boleh menyentuh apa pun soal penampilan. Yang dinilai
   cuma hal yang bisa diperbaiki sendiri oleh talentnya. */
$isiUrut = isiBerkasUji(__DIR__ . '/../includes/talent-urut.php');
$kataTerlarang = ['cantik', 'ganteng', 'menarik secara', 'wajah', 'paras', 'body', 'bodi'];
$ketemu = array_values(array_filter($kataTerlarang, static fn ($k) => stripos($isiUrut, $k) !== false));
cek('penilaian profil tidak memakai ukuran penampilan', $ketemu === [], implode(', ', $ketemu));

$contohLengkap = [
    'id' => 1, 'photo_path' => '/a.jpg', 'bio' => str_repeat('a', 80), 'hobbies' => 'musik',
    'city' => 'Bandung', 'age' => 22, 'availability' => '{"sen":"19-22"}',
    'services' => 'chat,voice_call,sleep_call', 'ktp_status' => 'terverifikasi',
];
$contohKosong = ['id' => 2, 'photo_path' => '', 'bio' => '', 'hobbies' => '', 'city' => '', 'age' => 0,
    'availability' => '', 'services' => '', 'ktp_status' => 'belum'];

cek('profil lengkap dapat nilai tinggi', urut_skor_profil($contohLengkap) >= 90,
    (string) urut_skor_profil($contohLengkap));
cek('profil kosong dapat nilai nol', urut_skor_profil($contohKosong) === 0,
    (string) urut_skor_profil($contohKosong));
cek('foto paling menentukan di antara isian profil',
    urut_skor_profil(['photo_path' => '/a.jpg']) > urut_skor_profil(['hobbies' => 'musik', 'city' => 'Bandung', 'age' => 22]));
cek('nilai profil tidak pernah lewat seratus', urut_skor_profil($contohLengkap) <= 100);

/* Talent baru tidak boleh dihukum karena belum punya order. Kalau diberi nol,
   dia tidak akan pernah naik, karena tidak pernah kelihatan, dan tidak pernah
   kelihatan karena tidak punya order. */
cek('talent yang belum punya order diberi nilai tengah', urut_skor_performa(0, 0, 0) === 50);
cek('order selesai menaikkan nilai', urut_skor_performa(5, 0, 0) > urut_skor_performa(1, 0, 0));
cek('rating bagus menaikkan nilai', urut_skor_performa(3, 5.0, 4) > urut_skor_performa(3, 2.0, 4));
cek('nilai performa tidak pernah lewat seratus', urut_skor_performa(99, 5.0, 99) <= 100);

/* ── Urutan menyeluruh ── */
$semuaUrut = $pdo->query(
    "SELECT * FROM talents WHERE is_approved = 1 AND is_active = 1 AND arsip_pada IS NULL"
)->fetchAll();
$idUrut = array_map(static fn ($x) => (int) $x['id'], $semuaUrut);
$statUji = talent_kontrol_order($pdo, $idUrut);
$ratUji  = $idUrut ? get_rating_stats_bulk($pdo, $idUrut) : [];

$hariIni  = urut_talent($semuaUrut, $statUji, $ratUji, '2026-01-01');
$besok    = urut_talent($semuaUrut, $statUji, $ratUji, '2026-01-02');
$ulangi   = urut_talent($semuaUrut, $statUji, $ratUji, '2026-01-01');

$idHariIni = array_map(static fn ($x) => (int) $x['id'], $hariIni);
$idBesok   = array_map(static fn ($x) => (int) $x['id'], $besok);

cek('jumlah talent tidak berubah setelah diurutkan', count($hariIni) === count($semuaUrut),
    count($hariIni) . ' vs ' . count($semuaUrut));
cek('tidak ada talent yang hilang atau muncul dua kali',
    count(array_unique($idHariIni)) === count($semuaUrut));
cek('benih yang sama menghasilkan urutan yang sama',
    $idHariIni === array_map(static fn ($x) => (int) $x['id'], $ulangi));

/* Kalau urutannya tidak berganti tiap hari, 150 orang di bawah tidak pernah
   muncul di layar pertama, tidak pernah dapat order, lalu berhenti. */
$berganti = 0;
foreach ($idHariIni as $n => $x) { if ($x !== ($idBesok[$n] ?? null)) { $berganti++; } }
cek('urutan benar-benar bergilir tiap hari', count($semuaUrut) < 8 || $berganti > count($semuaUrut) / 3,
    $berganti . ' dari ' . count($semuaUrut) . ' berganti posisi');

if (count($hariIni) >= 16) {
    $skorSemua = array_map(static fn ($x) => (int) $x['_skor'], $hariIni);
    $rata8Atas  = array_sum(array_slice($skorSemua, 0, 8)) / 8;
    $rata8Bawah = array_sum(array_slice($skorSemua, -8)) / 8;
    cek('delapan teratas nilainya lebih tinggi dari delapan terbawah',
        $rata8Atas > $rata8Bawah, round($rata8Atas, 1) . ' vs ' . round($rata8Bawah, 1));
}

/* Unggulan pilihan admin harus selalu di depan, apa pun nilainya. */
$palsu = [
    ['id' => 901, 'unggulan' => 0, 'photo_path' => '/a.jpg', 'bio' => str_repeat('a', 80), 'hobbies' => 'x', 'city' => 'B', 'age' => 20, 'availability' => 'x', 'services' => 'chat,voice_call', 'ktp_status' => 'terverifikasi'],
    ['id' => 902, 'unggulan' => 1, 'photo_path' => '', 'bio' => '', 'hobbies' => '', 'city' => '', 'age' => 0, 'availability' => '', 'services' => '', 'ktp_status' => 'belum'],
    ['id' => 903, 'unggulan' => 0, 'photo_path' => '/b.jpg', 'bio' => str_repeat('b', 80), 'hobbies' => 'y', 'city' => 'C', 'age' => 21, 'availability' => 'y', 'services' => 'chat', 'ktp_status' => 'belum'],
];
$hasilPalsu = urut_talent($palsu, [], [], '2026-01-01');
cek('unggulan tetap paling depan walau profilnya paling kosong',
    (int) $hasilPalsu[0]['id'] === 902, (string) $hasilPalsu[0]['id']);

/* Sejak 28 Okt 2026 lapis teratas bukan lagi unggulan, melainkan talent dengan
   ulasan terbanyak. Unggulan turun satu tingkat, tetap di atas sisanya.
   Rinciannya diuji di tests/uji-urutan-laris.php; yang dikunci di sini cuma
   urutan lapisnya, supaya tidak diam-diam terbalik lagi suatu hari. */
$hasilUlasan = urut_talent($palsu, [], [903 => ['average' => 5.0, 'count' => 4]], '2026-01-01');
cek('talent dengan ulasan terbanyak mendahului unggulan',
    (int) $hasilUlasan[0]['id'] === 903, (string) $hasilUlasan[0]['id']);
cek('unggulan tepat di belakangnya, bukan ikut turun ke bawah',
    (int) $hasilUlasan[1]['id'] === 902, (string) $hasilUlasan[1]['id']);

/* Order banyak tanpa ulasan tidak menaikkan siapa pun ke lapis teratas. */
$hasilTanpaUlasan = urut_talent($palsu, [903 => ['selesai' => 9, 'berjalan' => 1]], [], '2026-01-01');
cek('order banyak tanpa ulasan tidak mendahului unggulan',
    (int) $hasilTanpaUlasan[0]['id'] === 902, (string) $hasilTanpaUlasan[0]['id']);

/* ── Tombol di panel admin ── */
cek('tindakan unggulkan dikenal', in_array('unggulkan', talent_kontrol_aksi(), true));
cek('tindakan lepas unggulan dikenal', in_array('lepas_unggulan', talent_kontrol_aksi(), true));
cek('halaman admin punya tombol jadikan unggulan', strpos($isiHal, 'value="unggulkan"') !== false);
cek('halaman admin punya tombol lepas unggulan', strpos($isiHal, 'value="lepas_unggulan"') !== false);
cek('ringkasan admin menghitung unggulan', isset(talent_kontrol_ringkas($pdo)['unggulan']));

/* ── Widget chat ── */
$isiChat = isiBerkasUji(__DIR__ . '/../_chat.js');
cek('widget chat menawarkan chat langsung ke admin',
    strpos($isiChat, 'Chat langsung sama admin') !== false);
cek('pilihan itu ada sejak layar pertama, bukan setelah beberapa topik',
    strpos($isiChat, 'Chat langsung sama admin') < strpos($isiChat, 'layanan: {'));

/* ─────────────────────────────────────────────────────────────────────── */
echo "\n== 13. Bersih-bersih ==\n";

$pdo->prepare('DELETE FROM security_log WHERE identitas = ?')->execute(['Talent Uji Kontrol']);
/* Kejadian offline date (termasuk gugur karena KTP dicabut) dicatat dengan
   penanda talent#ID, jadi ikut dihapus lewat nomor talentnya. */
$idUjiLog = $pdo->prepare('SELECT id FROM talents WHERE email = ?');
$idUjiLog->execute([$tanda]);
foreach ($idUjiLog->fetchAll(PDO::FETCH_COLUMN) as $idLog) {
    $pdo->prepare('DELETE FROM security_log WHERE identitas LIKE ?')->execute(['talent#' . (int) $idLog . ' %']);
}
$pdo->prepare('DELETE FROM talents WHERE email = ?')->execute([$tanda]);
cek('catatan offline date akun uji ikut terhapus', (int) $pdo->query("SELECT COUNT(*) FROM security_log WHERE jenis LIKE 'offline\\_%' AND identitas LIKE 'talent#% Talent Uji Kontrol'")->fetchColumn() === 0);

cek('akun talent uji sudah dihapus',
    (int) $pdo->query('SELECT COUNT(*) FROM talents WHERE email = ' . $pdo->quote($tanda))->fetchColumn() === 0);
cek('jumlah talent kembali seperti sebelum uji',
    (int) $pdo->query('SELECT COUNT(*) FROM talents')->fetchColumn() === $jumlahAwal - 1,
    'sekarang ' . $pdo->query('SELECT COUNT(*) FROM talents')->fetchColumn() . ', sebelum uji ' . ($jumlahAwal - 1));

if ($saksiId) {
    $saksiAkhir = ambil($pdo, $saksiId);
    $sama = true;
    foreach (['is_active', 'is_approved', 'is_verified', 'rate_per_hour', 'screening_note'] as $kolom) {
        if (($saksiAwal[$kolom] ?? null) !== ($saksiAkhir[$kolom] ?? null)) { $sama = false; }
    }
    cek('talent pembanding tetap utuh sampai akhir uji', $sama);
}

echo "\nHasil: $lulus lulus, $gagal gagal\n";
exit($gagal > 0 ? 1 : 0);
