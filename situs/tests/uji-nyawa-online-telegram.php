<?php
/**
 * uji-nyawa-online-telegram.php
 *
 * Menjaga paket 16 November 2026:
 *
 *   A. Nyawa talent. Membatalkan order yang sudah dibayar mengurangi 1 nyawa,
 *      nyawa habis menangguhkan akun, 1 nyawa pulih tiap 30 hari bersih,
 *      penangguhan hanya dicabut admin.
 *   B. Status tampil: Online, Otomatis (ikut jam aktif), Offline. Talent
 *      yang ditangguhkan tidak bisa online lewat jalur mana pun.
 *   C. Pengalihan order yang dibatalkan talent ke talent lain.
 *   D. Notifikasi Telegram: isi pesan, tidak pernah mengganggu alur order.
 *   E. Penjaga sumber: tampilan, menu admin, migrasi.
 *
 * Semuanya dijalankan di atas SQLite di memori. Tidak ada database asli yang
 * disentuh dan tidak ada permintaan ke Telegram.
 *
 * Jalankan: php tests/uji-nyawa-online-telegram.php
 */

if (PHP_SAPI !== 'cli' && !defined('TC_UJI_HTTP')) {
    http_response_code(404);
    exit;
}

$akar  = dirname(__DIR__);
$lulus = 0;
$gagal = [];

function periksa(string $nama, bool $benar, string $pesan = ''): void
{
    global $lulus, $gagal;
    if ($benar) { $lulus++; return; }
    $gagal[] = $pesan !== '' ? "$nama -> $pesan" : $nama;
}
function aman(string $nama, callable $f)
{
    try {
        return $f();
    } catch (Throwable $e) {
        periksa($nama, false, get_class($e) . ': ' . $e->getMessage() . ' @' . basename($e->getFile()) . ':' . $e->getLine());
        return null;
    }
}

if (is_file($akar . '/includes/config.php')) {
    require_once $akar . '/includes/config.php';
}
foreach ([
    'APP_URL' => 'https://temanceritaa.com', 'APP_NAME' => 'TemanCerita',
    'ORDER_WHATSAPP' => '6280000000000', 'CS_WHATSAPP' => '6280000000000',
    'EMAIL_PUBLIK' => 'admin@temanceritaa.com', 'DAFTAR_PEPPER' => 'uji-pepper', 'DAFTAR_JEDA_BULAN' => 6,
] as $k => $v) {
    if (!defined($k)) { define($k, $v); }
}
date_default_timezone_set('Asia/Jakarta');
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['HTTP_USER_AGENT'] = 'uji';
$_SESSION = [];

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$pdo->sqliteCreateFunction('NOW', fn () => date('Y-m-d H:i:s'), 0);
$pdo->sqliteCreateFunction('CURDATE', fn () => date('Y-m-d'), 0);
$pdo->sqliteCreateFunction('GREATEST', fn (...$a) => max($a));
$pdo->sqliteCreateFunction('DATE_FORMAT', fn ($t, $f) => date(str_replace(['%Y', '%m', '%d'], ['Y', 'm', 'd'], (string) $f), strtotime((string) $t) ?: time()), 2);
$pdo->sqliteCreateFunction('YEAR', fn ($t) => (int) date('Y', strtotime((string) $t) ?: time()), 1);

$pdo->exec("
CREATE TABLE app_settings (setting_key TEXT PRIMARY KEY, setting_value TEXT);
INSERT INTO app_settings VALUES ('telegram_aktif', '1'), ('telegram_token', '123456789:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA'), ('telegram_chat_id', '-1001234567890');
CREATE TABLE customers (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, email TEXT, phone TEXT DEFAULT '', password_hash TEXT DEFAULT 'x', tamu INTEGER DEFAULT 0, created_at TEXT DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE talents (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, email TEXT, phone TEXT, password_hash TEXT DEFAULT 'x',
    is_approved INTEGER DEFAULT 1, is_active INTEGER DEFAULT 0, arsip_pada TEXT, akun_uji INTEGER DEFAULT 0, rate_per_hour INTEGER DEFAULT 20000,
    services TEXT DEFAULT 'chat,sleep_call', availability TEXT, offline_available INTEGER DEFAULT 0, offline_verified INTEGER DEFAULT 0,
    offline_rate_per_hour INTEGER DEFAULT 0, ktp_status TEXT, photo_path TEXT, updated_at TEXT,
    nyawa INTEGER NOT NULL DEFAULT 3, nyawa_pulih_dari TEXT, ditangguhkan_pada TEXT, mode_online TEXT NOT NULL DEFAULT 'manual',
    created_at TEXT DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE orders (id INTEGER PRIMARY KEY AUTOINCREMENT, customer_id INTEGER, talent_id INTEGER, duration_minutes INTEGER DEFAULT 60,
    rate_per_hour INTEGER DEFAULT 0, total_price INTEGER, harga_asli INTEGER, diskon_persen INTEGER DEFAULT 0, talent_persen INTEGER,
    status TEXT, service_type TEXT DEFAULT 'online', service_code TEXT DEFAULT 'chat', created_at TEXT DEFAULT CURRENT_TIMESTAMP,
    paid_at TEXT, completed_at TEXT, bukti_bayar TEXT, bukti_diunggah TEXT, ingat_pada TEXT,
    dibatalkan_oleh TEXT, dibatalkan_pada TEXT, dialihkan_ke INTEGER, dialihkan_dari INTEGER);
CREATE TABLE nyawa_log (id INTEGER PRIMARY KEY AUTOINCREMENT, talent_id INTEGER, order_id INTEGER, perubahan INTEGER, sisa INTEGER, alasan TEXT, oleh TEXT, created_at TEXT);
CREATE TABLE ratings (id INTEGER PRIMARY KEY AUTOINCREMENT, order_id INTEGER, customer_id INTEGER, talent_id INTEGER, rating INTEGER, comment TEXT, created_at TEXT DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE security_log (id INTEGER PRIMARY KEY AUTOINCREMENT, jenis TEXT, identitas TEXT, ip TEXT, agen TEXT, keterangan TEXT);
CREATE TABLE email_log (id INTEGER PRIMARY KEY AUTOINCREMENT, tujuan TEXT, keperluan TEXT, judul TEXT, berhasil INTEGER, galat TEXT, created_at TEXT DEFAULT CURRENT_TIMESTAMP);
");

require_once $akar . '/includes/functions.php';
require_once $akar . '/includes/auth.php';
require_once $akar . '/includes/security.php';
require_once $akar . '/includes/mailer.php';
require_once $akar . '/includes/orders.php';
require_once $akar . '/includes/nyawa.php';
require_once $akar . '/includes/online.php';
require_once $akar . '/includes/telegram.php';
require_once $akar . '/includes/talent-kontrol.php';

$sumber = static fn (string $f): string => (string) @file_get_contents($akar . '/' . $f);

/* Pengganti Telegram: semua pesan ditampung, tidak ada yang keluar. */
$GLOBALS['tg_terkirim'] = [];
$GLOBALS['tg_mode'] = 'ok';
$GLOBALS['tg_http_pengganti'] = function (string $metode, array $data, string $token) {
    if ($GLOBALS['tg_mode'] === 'lempar') { throw new RuntimeException('jaringan putus'); }
    $GLOBALS['tg_terkirim'][] = ['metode' => $metode, 'data' => $data, 'token' => $token];
    return $GLOBALS['tg_mode'] === 'gagal'
        ? ['ok' => false, 'hasil' => null, 'galat' => 'chat not found']
        : ['ok' => true, 'hasil' => ['message_id' => 1], 'galat' => ''];
};
$tgAkhir = static fn (): string => (string) (end($GLOBALS['tg_terkirim'])['data']['text'] ?? '');

$pdo->exec("INSERT INTO customers (id, name, email, phone) VALUES (1, 'Rani <b>Pratiwi</b>', 'rani@contoh.id', '6281234567890')");
$pdo->exec("INSERT INTO talents (id, name, email, is_active) VALUES (1, 'Angelika', 'a@contoh.id', 1), (2, 'Bima', 'b@contoh.id', 1), (3, 'Citra', 'c@contoh.id', 0)");
$pdo->exec("UPDATE talents SET services = 'voice_call' WHERE id = 3");
$talent = static function (int $id) use ($pdo): array {
    $s = $pdo->prepare('SELECT * FROM talents WHERE id = ?'); $s->execute([$id]); return $s->fetch();
};
$order = static function (int $id) use ($pdo): array {
    $s = $pdo->prepare('SELECT * FROM orders WHERE id = ?'); $s->execute([$id]); return $s->fetch() ?: [];
};
$buatOrder = static function (int $talentId, string $status = 'pending') use ($pdo): int {
    $pdo->prepare("INSERT INTO orders (customer_id, talent_id, total_price, harga_asli, talent_persen, status, paid_at, service_code) VALUES (1, ?, 25000, 25000, 65, ?, ?, 'chat')")
        ->execute([$talentId, $status, $status === 'awaiting_payment' ? null : date('Y-m-d H:i:s')]);
    return (int) $pdo->lastInsertId();
};

// ═════════════════════════════════════════════════════════════
// A. NYAWA
// ═════════════════════════════════════════════════════════════
periksa('A1 kolom nyawa terdeteksi', nyawa_siap($pdo));
$s = nyawa_status($pdo, 1);
periksa('A2 talent baru bernyawa penuh dan tidak ditangguhkan', $s['nyawa'] === 3 && !$s['ditangguhkan'] && $s['pulih_berikut'] === null);

$o1 = $buatOrder(1);
$h = aman('A.batal 1', fn () => update_order_status($pdo, $o1, 1, 'cancelled'));
periksa('A3 membatalkan order yang sudah dibayar berhasil', $h && $h['success']);
periksa('A4 nyawa berkurang jadi 2', $h && ($h['nyawa']['berkurang'] ?? false) === true && $h['nyawa']['nyawa'] === 2 && (int) $talent(1)['nyawa'] === 2);
periksa('A5 order ditandai dibatalkan talent beserta waktunya', $order($o1)['dibatalkan_oleh'] === 'talent' && !empty($order($o1)['dibatalkan_pada']));
periksa('A6 talent belum ditangguhkan dan masih tampil', empty($talent(1)['ditangguhkan_pada']) && (int) $talent(1)['is_active'] === 1);
periksa('A7 riwayat nyawa mencatat order dan sisa', (function () use ($pdo, $o1) { $r = nyawa_riwayat($pdo, 1); return $r && (int) $r[0]['order_id'] === $o1 && (int) $r[0]['perubahan'] === -1 && (int) $r[0]['sisa'] === 2; })());
periksa('A8 tanggal pulih berikutnya 30 hari dari pembatalan', (function () use ($pdo) { $s = nyawa_status($pdo, 1); return $s['pulih_berikut'] !== null && abs(strtotime($s['pulih_berikut']) - (time() + 30 * 86400)) < 120; })());

/* Mematikan online dulu tidak menyelamatkan nyawa. */
online_setel($pdo, $talent(1), 'offline');
$o2 = $buatOrder(1);
$h = update_order_status($pdo, $o2, 1, 'cancelled');
periksa('A9 offline dulu lalu membatalkan tetap mengurangi nyawa', $h['nyawa']['nyawa'] === 1 && (int) $talent(1)['nyawa'] === 1);
online_setel($pdo, $talent(1), 'online');

$o3 = $buatOrder(1);
$h = update_order_status($pdo, $o3, 1, 'cancelled');
$t1 = $talent(1);
periksa('A10 pembatalan ketiga menghabiskan nyawa dan menangguhkan akun', $h['nyawa']['nyawa'] === 0 && $h['nyawa']['ditangguhkan'] === true && !empty($t1['ditangguhkan_pada']));
periksa('A11 talent yang ditangguhkan langsung hilang dari situs', (int) $t1['is_active'] === 0 && $t1['mode_online'] === 'manual');
periksa('A12 status melaporkan ditangguhkan', nyawa_status($pdo, 1)['ditangguhkan'] === true);

/* Menandai selesai dan order yang belum dibayar tidak menyentuh nyawa. */
$o4 = $buatOrder(2);
$h = update_order_status($pdo, $o4, 2, 'completed');
periksa('A13 menandai selesai tidak mengurangi nyawa', $h['success'] && $h['nyawa'] === null && (int) $talent(2)['nyawa'] === 3);
$o5 = $buatOrder(2, 'awaiting_payment');
$h = update_order_status($pdo, $o5, 2, 'cancelled');
periksa('A14 order yang belum dibayar tidak bisa dibatalkan talent, jadi nyawa aman', !$h['success'] && (int) $talent(2)['nyawa'] === 3);
order_tandai_tidak_dibayar($pdo, $o5);
periksa('A15 admin menandai tidak dibayar tidak mengurangi nyawa', (int) $talent(2)['nyawa'] === 3 && empty($order($o5)['dibatalkan_oleh']));
$h = update_order_status($pdo, $o1, 1, 'cancelled');
periksa('A16 membatalkan order yang sama dua kali ditolak dan nyawa tidak berkurang lagi', !$h['success'] && (int) $talent(1)['nyawa'] === 0);

/* Pulih 30 hari. */
$pdo->exec("UPDATE talents SET nyawa = 1, nyawa_pulih_dari = '" . date('Y-m-d H:i:s', time() - 29 * 86400) . "' WHERE id = 2");
periksa('A17 29 hari belum memulihkan apa pun', nyawa_status($pdo, 2)['nyawa'] === 1);
$pdo->exec("UPDATE talents SET nyawa_pulih_dari = '" . date('Y-m-d H:i:s', time() - 31 * 86400) . "' WHERE id = 2");
$s = nyawa_status($pdo, 2);
periksa('A18 lewat 30 hari bersih, 1 nyawa kembali', $s['nyawa'] === 2 && (int) $talent(2)['nyawa'] === 2);
periksa('A19 hitungan 30 hari berikutnya mulai dari jatuh tempo, bukan dari nol', $s['pulih_berikut'] !== null && abs(strtotime($s['pulih_berikut']) - (time() + 29 * 86400)) < 120, (string) $s['pulih_berikut']);
periksa('A20 memanggil lagi tidak memulihkan dua kali', nyawa_status($pdo, 2)['nyawa'] === 2);
$pdo->exec("UPDATE talents SET nyawa = 1, nyawa_pulih_dari = '" . date('Y-m-d H:i:s', time() - 200 * 86400) . "' WHERE id = 2");
$s = nyawa_status($pdo, 2);
periksa('A21 pemulihan berhenti di 3 walau sudah lama sekali', $s['nyawa'] === 3 && $s['pulih_berikut'] === null && $talent(2)['nyawa_pulih_dari'] === null);
$pdo->exec("UPDATE talents SET nyawa_pulih_dari = '" . date('Y-m-d H:i:s', time() - 400 * 86400) . "' WHERE id = 1");
periksa('A22 yang ditangguhkan TIDAK pulih sendiri', nyawa_status($pdo, 1)['nyawa'] === 0 && (int) $talent(1)['nyawa'] === 0);
/* Pembatalan sesudah pulih mengurangi angka yang berlaku hari ini. */
$pdo->exec("UPDATE talents SET nyawa = 2, nyawa_pulih_dari = '" . date('Y-m-d H:i:s', time() - 31 * 86400) . "' WHERE id = 2");
$o6 = $buatOrder(2);
$h = update_order_status($pdo, $o6, 2, 'cancelled');
periksa('A23 pemulihan yang jatuh tempo diterapkan dulu sebelum dikurangi (2 jadi 3 lalu 2)', $h['nyawa']['nyawa'] === 2, 'sisa ' . $h['nyawa']['nyawa']);
periksa('A24 tampilan hati: jumlah isi dan kosong benar', substr_count(nyawa_html(1), 'class="isi"') === 1 && substr_count(nyawa_html(1), 'class="kosong"') === 2);

// ═════════════════════════════════════════════════════════════
// B. STATUS TAMPIL
// ═════════════════════════════════════════════════════════════
$h = online_setel($pdo, $talent(1), 'online');
periksa('B1 talent ditangguhkan tidak bisa memilih Online', !$h['ok'] && (int) $talent(1)['is_active'] === 0 && str_contains($h['pesan'], 'ditangguhkan'));
$h = online_setel($pdo, $talent(1), 'otomatis');
periksa('B2 talent ditangguhkan tidak bisa memilih Otomatis', !$h['ok'] && $talent(1)['mode_online'] === 'manual');
periksa('B3 talent ditangguhkan tetap boleh memilih Offline', online_setel($pdo, $talent(1), 'offline')['ok']);
$h = talent_kontrol($pdo, 'online', 1, [], 'uji');
periksa('B4 admin pun tidak bisa mengonlinekan yang ditangguhkan tanpa memulihkan nyawa', !$h['ok'] && (int) $talent(1)['is_active'] === 0 && str_contains($h['pesan'], 'Pulihkan'));
$h = talent_kontrol($pdo, 'pulihkan_nyawa', 1, [], 'uji');
$t1 = $talent(1);
periksa('B5 admin memulihkan: nyawa 3, penangguhan dicabut', $h['ok'] && (int) $t1['nyawa'] === 3 && $t1['ditangguhkan_pada'] === null);
periksa('B6 memulihkan TIDAK menyalakan online, talent sendiri yang menyalakan', (int) $t1['is_active'] === 0);
periksa('B7 sesudah dipulihkan talent bisa online lagi', online_setel($pdo, $t1, 'online')['ok'] && (int) $talent(1)['is_active'] === 1);
periksa('B8 pemulihan tercatat di riwayat dengan nama adminnya', (function () use ($pdo) { foreach (nyawa_riwayat($pdo, 1, 20) as $r) { if ($r['alasan'] === 'Dipulihkan admin' && $r['oleh'] === 'uji') { return true; } } return false; })());

periksa('B9 pilihan asing ditolak', !online_setel($pdo, $talent(2), 'ngawur')['ok']);
online_setel($pdo, $talent(2), 'offline');
periksa('B10 Offline: tidak tampil, mode manual', (int) $talent(2)['is_active'] === 0 && online_mode($talent(2)) === 'offline');
$h = online_setel($pdo, $talent(2), 'otomatis');
periksa('B11 Otomatis ditolak kalau jam aktif belum diisi', !$h['ok'] && online_mode($talent(2)) === 'offline' && str_contains($h['pesan'], 'jam aktif'));


/* Jadwal yang mencakup "sekarang" dan yang tidak. */
$hariIni = (int) date('N');
$jamIni = (int) date('G');
$buatJadwal = static function (bool $kena) use ($hariIni, $jamIni): string {
    /* Yang tidak kena dipasang di hari lain sama sekali, supaya uji ini
       tidak bergantung pada jam berapa dijalankan (jadwal lewat tengah
       malam bisa merembes ke hari berikutnya). */
    $hari = $kena ? $hariIni : (($hariIni + 2) % 7) + 1;
    $h = availability_from_post(['hari_aktif' => [(string) $hari], 'mulai' => [$hari => $kena ? '00:00' : '10:00'], 'selesai' => [$hari => $kena ? '23:59' : '11:00']]);
    return (string) availability_to_json($h['jadwal']);
};
$pdo->prepare('UPDATE talents SET availability = ? WHERE id = 2')->execute([$buatJadwal(true)]);
$h = online_setel($pdo, $talent(2), 'otomatis');
periksa('B12 Otomatis di dalam jam aktif: langsung tampil', $h['ok'] && (int) $talent(2)['is_active'] === 1 && online_mode($talent(2)) === 'otomatis', $h['pesan'] . ' ' . $talent(2)['availability']);
$pdo->prepare('UPDATE talents SET availability = ? WHERE id = 2')->execute([$buatJadwal(false)]);
$n = online_sinkron_otomatis($pdo, true);
periksa('B13 sinkron menyembunyikan talent Otomatis di luar jam aktifnya', $n === 1 && (int) $talent(2)['is_active'] === 0 && online_mode($talent(2)) === 'otomatis', 'ubah ' . $n . ' jadwal ' . $talent(2)['availability'] . ' kini ' . date('N G:i'));
$pdo->prepare('UPDATE talents SET availability = ? WHERE id = 2')->execute([$buatJadwal(true)]);
periksa('B14 sinkron menampilkan lagi begitu masuk jam aktif', online_sinkron_otomatis($pdo, true) === 1 && (int) $talent(2)['is_active'] === 1);
periksa('B15 sinkron kedua tidak mengubah apa pun', online_sinkron_otomatis($pdo, true) === 0);
$pdo->exec('UPDATE talents SET availability = NULL WHERE id = 2');
periksa('B16 jadwal dikosongkan saat Otomatis: dihitung offline', online_sinkron_otomatis($pdo, true) === 1 && (int) $talent(2)['is_active'] === 0);
online_setel($pdo, $talent(1), 'online');
online_sinkron_otomatis($pdo, true);
periksa('B17 sinkron tidak menyentuh talent bermode manual', (int) $talent(1)['is_active'] === 1);
$pdo->prepare('UPDATE talents SET availability = ? WHERE id = 2')->execute([$buatJadwal(true)]);
online_sinkron_otomatis($pdo, true);
$h = talent_kontrol($pdo, 'libur', 2, [], 'uji');
online_sinkron_otomatis($pdo, true);
periksa('B18 admin meliburkan talent Otomatis: mode dilepas, sinkron tidak membaliknya', $h['ok'] && (int) $talent(2)['is_active'] === 0 && $talent(2)['mode_online'] === 'manual');
periksa('B19 sinkron tanpa paksa dibatasi sekali per menit', (function () use ($pdo) { online_sinkron_otomatis($pdo); return online_sinkron_otomatis($pdo) === -1; })());
@unlink($akar . '/cron/sinkron-online.tanda');
periksa('B20 pendaftar baru mulai dari Offline', str_contains($sumber('includes/auth.php'), "?, 0, 0, ?, \\'baru\\')"));
periksa('B21 kueri beranda tetap hanya menampilkan is_active = 1', str_contains($sumber('index.php'), 'is_approved = 1 AND is_active = 1'));
periksa('B22 create_order menolak talent yang tidak tampil', str_contains($sumber('includes/orders.php'), 'WHERE id = ? AND is_approved = 1 AND is_active = 1 AND arsip_pada IS NULL'));
periksa('B23 aplikasi HP lewat pintu yang sama (online_setel), bukan UPDATE langsung', str_contains($sumber('api/rute-talent-akun.php'), 'online_setel(') && !str_contains($sumber('api/rute-talent-akun.php'), "->execute([\$aktif ? 1 : 0, (int) \$sesi['akun']['id']])"));

// ═════════════════════════════════════════════════════════════
// C. PENGALIHAN ORDER
// ═════════════════════════════════════════════════════════════
online_setel($pdo, $talent(2), 'online');
$pdo->exec('UPDATE talents SET nyawa = 3, nyawa_pulih_dari = NULL WHERE id IN (1, 2)');
$oa = $buatOrder(1);
update_order_status($pdo, $oa, 1, 'cancelled');
periksa('C1 order yang dibatalkan talent terbaca perlu dialihkan', order_perlu_dialihkan($order($oa)));
periksa('C2 order selesai atau batal biasa tidak dianggap perlu dialihkan', !order_perlu_dialihkan($order($o4)) && !order_perlu_dialihkan(['status' => 'cancelled', 'dibatalkan_oleh' => null, 'dialihkan_ke' => null]));
$kd = order_kandidat_alih($pdo, $order($oa));
periksa('C3 kandidat pengganti: hanya yang online, bukan pembatal, dan membuka layanannya', count($kd) === 1 && $kd[0]['id'] === 2, json_encode($kd));
$h = order_alihkan($pdo, $oa, 1, 'uji');
periksa('C4 tidak bisa dialihkan ke talent yang membatalkan', !$h['success']);
$h = order_alihkan($pdo, $oa, 3, 'uji');
periksa('C5 tidak bisa dialihkan ke talent yang offline', !$h['success']);
$h = order_alihkan($pdo, $o4, 2, 'uji');
periksa('C6 order yang tidak dibatalkan talent tidak bisa dialihkan', !$h['success']);
$jumlahSebelum = (int) $pdo->query('SELECT COUNT(*) FROM orders')->fetchColumn();
$h = aman('C.alihkan', fn () => order_alihkan($pdo, $oa, 2, 'uji'));
$baru = ($h && $h['order_id']) ? $order((int) $h['order_id']) : ['talent_id' => 0, 'status' => '', 'total_price' => 0, 'customer_id' => 0, 'paid_at' => null, 'dialihkan_dari' => 0];
periksa('C7 pengalihan membuat order baru untuk talent pengganti', $h && $h['success'] && (int) $baru['talent_id'] === 2 && $baru['status'] === 'pending', json_encode($h));
periksa('C8 harga dan customer sama, tidak perlu bayar lagi', (int) $baru['total_price'] === 25000 && (int) $baru['customer_id'] === 1 && !empty($baru['paid_at']));
periksa('C9 order lama tetap batal dan menunjuk ke penggantinya', $h && $order($oa)['status'] === 'cancelled' && (int) $order($oa)['dialihkan_ke'] === (int) $h['order_id'] && (int) $baru['dialihkan_dari'] === $oa);
periksa('C10 persis satu baris baru', (int) $pdo->query('SELECT COUNT(*) FROM orders')->fetchColumn() === $jumlahSebelum + 1);
$h2 = order_alihkan($pdo, $oa, 2, 'uji');
periksa('C11 mengalihkan dua kali ditolak, tidak ada order ganda', !$h2['success'] && (int) $pdo->query('SELECT COUNT(*) FROM orders')->fetchColumn() === $jumlahSebelum + 1);
periksa('C12 nyawa talent pertama tetap berkurang walau ordernya sudah dialihkan', (int) $talent(1)['nyawa'] === 2);
periksa('C13 talent pengganti bisa menyelesaikan order barunya', $h && update_order_status($pdo, (int) $h['order_id'], 2, 'completed')['success']);
periksa('C14 order yang sudah dialihkan tidak lagi masuk daftar perlu dialihkan', !order_perlu_dialihkan($order($oa)));

/* Ganti talent oleh admin di order yang sudah dibayar. */
$pdo->exec('UPDATE talents SET nyawa = 3, nyawa_pulih_dari = NULL, ditangguhkan_pada = NULL WHERE id IN (1, 2)');
online_setel($pdo, $talent(1), 'online'); online_setel($pdo, $talent(2), 'online');
$og = $buatOrder(1);
$h = order_ganti_talent($pdo, $og, 3, 'uji', true);
periksa('C15 ganti talent ke yang offline ditolak dan order TIDAK ikut batal', !$h['success'] && $order($og)['status'] === 'pending' && (int) $talent(1)['nyawa'] === 3);
$h = order_ganti_talent($pdo, $og, 1, 'uji', true);
periksa('C16 ganti talent ke dirinya sendiri ditolak', !$h['success'] && $order($og)['status'] === 'pending');
$h = aman('C17', fn () => order_ganti_talent($pdo, $og, 2, 'uji', true));
periksa('C17 ganti talent dengan hukuman: order baru untuk pengganti, nyawa talent lama berkurang', $h && $h['success'] && (int) $order((int) $h['order_id'])['talent_id'] === 2 && $order((int) $h['order_id'])['status'] === 'pending' && (int) $talent(1)['nyawa'] === 2 && $order($og)['dibatalkan_oleh'] === 'talent');
periksa('C18 order lama batal dan tersambung ke penggantinya', $h && $order($og)['status'] === 'cancelled' && (int) $order($og)['dialihkan_ke'] === (int) $h['order_id']);
$oh = $buatOrder(1);
$h = aman('C19', fn () => order_ganti_talent($pdo, $oh, 2, 'uji', false));
periksa('C19 ganti talent tanpa hukuman: nyawa utuh, ditandai diganti admin', $h && $h['success'] && $h['nyawa'] === null && (int) $talent(1)['nyawa'] === 2 && $order($oh)['dibatalkan_oleh'] === 'admin');
periksa('C20 ganti tanpa hukuman tidak dihitung pembatalan di syarat level', (function () use ($pdo) { $a = level_statistik($pdo, 1); $n = (int) $pdo->query("SELECT COUNT(*) FROM orders WHERE talent_id = 1 AND status = 'cancelled'")->fetchColumn(); $adm = (int) $pdo->query("SELECT COUNT(*) FROM orders WHERE talent_id = 1 AND status = 'cancelled' AND dibatalkan_oleh = 'admin'")->fetchColumn(); return $adm >= 1 && (int) $a['batal'] === $n - $adm; })());
periksa('C21 order selesai tidak bisa diganti talentnya', !order_ganti_talent($pdo, $o4, 1, 'uji', true)['success'] && $order($o4)['status'] === 'completed');
$oi = $buatOrder(1, 'awaiting_payment');
periksa('C22 order yang belum dibayar tidak bisa diganti talentnya', !order_ganti_talent($pdo, $oi, 2, 'uji', true)['success'] && $order($oi)['status'] === 'awaiting_payment');
periksa('C23 admin order punya tombol Ganti talent dengan pilihan kurangi nyawa', str_contains($sumber('admin/order.php'), "'ganti'") && str_contains($sumber('admin/order.php'), 'name="kurangi_nyawa"') && str_contains($sumber('admin/order.php'), 'Ganti talent'));

// ═════════════════════════════════════════════════════════════
// D. TELEGRAM
// ═════════════════════════════════════════════════════════════
$adaPesan = static function (string ...$potongan): bool {
    foreach ($GLOBALS['tg_terkirim'] as $p) {
        $ok = true;
        foreach ($potongan as $q) { if (!str_contains((string) $p['data']['text'], $q)) { $ok = false; break; } }
        if ($ok) { return true; }
    }
    return false;
};
periksa('D1 pembatalan mengirim kabar ke Telegram', $adaPesan('dicancel talent'));
periksa('D2 pengalihan mengirim kabar dengan talent asal', $adaPesan('Order dialihkan', 'Dari Angelika'));
$GLOBALS['tg_terkirim'] = [];
$ob = $buatOrder(2, 'awaiting_payment');
$h = order_tandai_dibayar($pdo, $ob);
$teks = $tgAkhir();
periksa('D3 konfirmasi bayar mengabari talent mana yang dapat order', $h['success'] && str_contains($teks, 'Order dibayar') && str_contains($teks, 'Talent: <b>Bima</b>') && str_contains($teks, '#' . $ob), $teks);
periksa('D4 nama customer di-escape, tidak bisa menyisipkan HTML', str_contains($teks, 'Rani &lt;b&gt;Pratiwi&lt;/b&gt;') && !str_contains($teks, 'Rani <b>Pratiwi'));
periksa('D5 pesan dikirim ke chat yang disetel dengan mode HTML', (function () { $p = end($GLOBALS['tg_terkirim']); return $p && $p['metode'] === 'sendMessage' && $p['data']['chat_id'] === '-1001234567890' && $p['data']['parse_mode'] === 'HTML'; })());
periksa('D6 isi pesan memuat layanan dan nilai order', str_contains($teks, 'Rp25.000') && str_contains($teks, 'Chat'), $teks);
update_order_status($pdo, $ob, 2, 'completed');
periksa('D7 sesi selesai dikabarkan', str_contains($tgAkhir(), 'Sesi selesai'));
$oc = $buatOrder(2);
update_order_status($pdo, $oc, 2, 'cancelled');
periksa('D8 kabar pembatalan memuat sisa nyawa', str_contains($tgAkhir(), 'Sisa nyawa talent: 2 dari 3'), $tgAkhir());

/* Telegram bermasalah tidak boleh menggagalkan order. */
$GLOBALS['tg_mode'] = 'gagal';
$od = $buatOrder(2, 'awaiting_payment');
periksa('D9 Telegram menolak: konfirmasi bayar tetap berhasil', order_tandai_dibayar($pdo, $od)['success'] && $order($od)['status'] === 'pending');
$GLOBALS['tg_mode'] = 'lempar';
$oe = $buatOrder(2, 'awaiting_payment');
periksa('D10 Telegram melempar galat: konfirmasi bayar tetap berhasil', (bool) aman('D10', fn () => order_tandai_dibayar($pdo, $oe)['success']) && $order($oe)['status'] === 'pending');
periksa('D11 Telegram melempar galat: menandai selesai tetap berhasil', (bool) aman('D11', fn () => update_order_status($pdo, $oe, 2, 'completed')['success']));
$of = $buatOrder(2);
periksa('D12 Telegram melempar galat: pembatalan dan nyawa tetap tercatat', (bool) aman('D12', fn () => update_order_status($pdo, $of, 2, 'cancelled')['success']) && $order($of)['dibatalkan_oleh'] === 'talent' && (int) $talent(2)['nyawa'] === 1);
$GLOBALS['tg_mode'] = 'ok';
periksa('D13 token dan chat id divalidasi bentuknya', tg_token_sah('123456789:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA') && !tg_token_sah('bukan token') && !tg_token_sah('123:pendek')
    && tg_chat_sah('-1001234567890') && tg_chat_sah('@grup_admin') && !tg_chat_sah('abc') && !tg_chat_sah('12 34'));
periksa('D14 tanpa token atau chat id, notifikasi dianggap mati', str_contains($sumber('includes/telegram.php'), "=== '1' && tg_token(\$pdo) !== '' && tg_chat(\$pdo) !== ''"));
periksa('D15 semua jenis pesan punya judul sendiri', (function () { $o = ['id' => 9, 'talent_name' => 'A', 'customer_name' => 'B', 'duration_minutes' => 60, 'service_code' => 'chat', 'total_price' => 1000]; $j = []; foreach (['bukti', 'dibayar', 'selesai', 'batal', 'dialihkan'] as $k) { $j[] = explode('  #', tg_teks_order($k, $o))[0]; } return count(array_unique($j)) === 5; })());
periksa('D16 token tidak pernah ditulis di berkas kode', !preg_match('/\d{8,12}:[A-Za-z0-9_\-]{30,}/', $sumber('includes/telegram.php') . $sumber('admin/pengaturan-telegram.php')));

// ═════════════════════════════════════════════════════════════
// E. PENJAGA SUMBER
// ═════════════════════════════════════════════════════════════
$dt = $sumber('dashboard-talent.php');
periksa('E1 dashboard talent punya tiga pilihan status', str_contains($dt, 'value="online"') && str_contains($dt, 'value="otomatis"') && str_contains($dt, 'value="offline"') && str_contains($dt, "'setel_online'"));
periksa('E2 dashboard talent menampilkan nyawa dan memperingatkan sebelum membatalkan', str_contains($dt, 'nyawa_html(') && str_contains($dt, 'kehilangan 1 nyawa'));
periksa('E3 pilihan status dikunci saat ditangguhkan', str_contains($dt, 'class="dt-online dt-tangguh"'));
$css = $sumber('assets/css/hidup.css');
periksa('E4 teks kotak status di kepala dashboard tidak lagi putih di atas putih', str_contains($css, '.dt-atas .dt-online b') && str_contains($css, 'color: var(--h-tinta) !important'));
$hd = $sumber('includes/header.php');
periksa('E5 chip menu talent memakai foto profil, tameng hanya cadangan', str_contains($hd, 'nav-chip-foto') && str_contains($hd, "\$__nav_talent['photo_path']"));
periksa('E6 halaman publik menyinkronkan mode Otomatis', str_contains($hd, 'online_sinkron_otomatis($pdo)'));
$ao = $sumber('admin/order.php');
periksa('E7 admin order memberi keterangan dicancel talent dan akan dialihkan', str_contains($ao, 'DICANCEL TALENT') && str_contains($ao, 'order akan dialihkan ke talent lain') && str_contains($ao, "'alihkan'"));
periksa('E8 admin order tetap jalan sebelum migrasi (kolom diperiksa dulu)', str_contains($ao, '$adaAlih = false;'));
periksa('E9 admin talent aktif punya tombol pulihkan nyawa', str_contains($sumber('admin/talent-aktif.php'), 'pulihkan_nyawa'));
$nav = $sumber('includes/admin-nav.php');
$navMenu = substr($nav, (int) strpos($nav, '$navGrup = ['));
periksa('E10 menu admin berbentuk bilah samping kiri', str_contains($nav, 'position:fixed;left:0;top:0;bottom:0') && str_contains($nav, 'body{padding-left:252px;}'));
foreach (['wa-blast.php', 'google-sheets.php', 'hp-kembar.php', 'blokir.php', 'email-log.php', 'email-settings.php'] as $b) {
    periksa('E11 menu lama dilepas: ' . $b, !str_contains($navMenu, "'" . $b . "'"));
    periksa('E12 berkasnya tidak dihapus: ' . $b, is_file($akar . '/admin/' . $b));
}
foreach (['order.php', 'penarikan.php', 'talent-aktif.php', 'tes-hasil.php', 'pengaturan-qris.php', 'pengaturan-telegram.php', 'pengaturan-google.php', 'tim.php'] as $b) {
    periksa('E13 menu yang dipakai tetap ada: ' . $b, str_contains($navMenu, "'" . $b . "'"));
}
periksa('E14 menu uang tetap disembunyikan dari staf', str_contains($nav, "unset(\$navGrup['Harian']['penarikan']"));
$tg = $sumber('admin/pengaturan-telegram.php');
periksa('E15 pengaturan Telegram hanya pemilik dan token tidak ditampilkan balik', str_contains($tg, 'require_admin_pemilik();') && str_contains($tg, 'name="telegram_token" value=""') && str_contains($tg, 'csrf_require();'));
$sql = $sumber('sql/2026-11-16-nyawa-online-telegram.sql');
periksa('E16 migrasi aman dijalankan ulang dan tidak mengubah status talent lama', substr_count($sql, 'IF NOT EXISTS') >= 9 && !preg_match('/UPDATE\s+talents/i', $sql) && str_contains($sql, "('telegram_aktif', '0')"));
periksa('E17 bukti bayar QRIS ikut dikabarkan', str_contains($sumber('bayar-qris.php'), "order_kabari_telegram(\$pdo, 'bukti', \$orderId)"));
periksa('E18 customer melihat keterangan pengalihan', str_contains($sumber('dashboard-customer.php'), 'admin sedang mengalihkan pesanan ini ke talent lain'));

/* Sebelum migrasi: semua fungsi harus aman, tidak ada yang melempar. */
$lama = new PDO('sqlite::memory:');
$lama->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$lama->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$lama->exec("CREATE TABLE talents (id INTEGER PRIMARY KEY, name TEXT, is_active INTEGER DEFAULT 1, availability TEXT)");
$lama->exec("INSERT INTO talents (id, name) VALUES (1, 'Lama')");
periksa('E19 nyawa_siap salah di database yang belum dimigrasi (diperiksa lewat sumber: tembolok statis per proses)', str_contains($sumber('includes/nyawa.php'), '$siap = false;') && str_contains($sumber('includes/nyawa.php'), "if (!nyawa_siap(\$pdo)) {\n        return \$penuh;"));

// ── Hasil ────────────────────────────────────────────────────
$total = $lulus + count($gagal);
if ($gagal) {
    echo "uji-nyawa-online-telegram: " . count($gagal) . " dari $total GAGAL\n";
    foreach ($gagal as $g) { echo "  - $g\n"; }
    exit(1);
}
echo "uji-nyawa-online-telegram: $total pemeriksaan, semua lolos\n";
exit(0);
