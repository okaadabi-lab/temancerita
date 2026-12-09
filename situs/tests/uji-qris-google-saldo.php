<?php
/**
 * uji-qris-google-saldo.php
 *
 * Menjaga tiga hal dari paket 13 November 2026:
 *
 *   A. Potongan platform diambil saat sesi selesai, dan saldo yang bisa
 *      ditarik talent SUDAH bersih. Tidak boleh ada jalur di mana harga sesi
 *      kotor masuk ke saldo atau ke penarikan.
 *   B. Pembayaran QRIS statis: bukti hanya bisa dicatat oleh pemilik order
 *      yang masih menunggu pembayaran, berkasnya terkunci, order yang sudah
 *      ada buktinya tidak ditutup otomatis, dan gambar QRIS tidak terbuka
 *      untuk umum.
 *   C. Masuk dengan Google: state sekali pakai, PKCE, email wajib
 *      terverifikasi Google, dan aturan pencocokan akun (sambung, naikkan
 *      tamu, talent saja, akun baru lewat gerbang daftar yang sama, tolak
 *      kalau email sudah tersambung ke akun Google lain).
 *
 * Fungsi-fungsinya dijalankan sungguhan di atas SQLite di memori, dengan
 * fungsi MySQL yang dipakai (NOW, GREATEST, FIELD, ...) didaftarkan sebagai
 * pengganti. Tidak ada database asli yang disentuh, tidak ada email terkirim,
 * tidak ada permintaan ke Google.
 *
 * Jalankan: php tests/uji-qris-google-saldo.php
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

/** Menjalankan sesuatu yang mungkin melempar galat, supaya galat jadi kegagalan yang terbaca, bukan uji yang mati. */
function aman(string $nama, callable $f)
{
    try {
        return $f();
    } catch (Throwable $e) {
        periksa($nama, false, get_class($e) . ': ' . $e->getMessage() . ' @' . basename($e->getFile()) . ':' . $e->getLine());
        return null;
    }
}

/* pendaftaran.php memuat config.php sendiri. Di server berkas itu ada, jadi
   dimuat lebih dulu di sini supaya konstantanya tidak bentrok; di luar server
   konstanta pengganti di bawah yang dipakai. */
if (is_file($akar . '/includes/config.php')) {
    require_once $akar . '/includes/config.php';
}
foreach ([
    'APP_URL' => 'https://temanceritaa.com', 'APP_NAME' => 'TemanCerita',
    'ORDER_WHATSAPP' => '6280000000000', 'CS_WHATSAPP' => '6280000000000',
    'EMAIL_PUBLIK' => 'admin@temanceritaa.com', 'DAFTAR_PEPPER' => 'uji-pepper',
    'DAFTAR_JEDA_BULAN' => 6,
] as $k => $v) {
    if (!defined($k)) { define($k, $v); }
}
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['HTTP_USER_AGENT'] = 'uji';
$_SESSION = [];

// ── Database uji ─────────────────────────────────────────────
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$pdo->sqliteCreateFunction('NOW', fn () => date('Y-m-d H:i:s'), 0);
$pdo->sqliteCreateFunction('CURDATE', fn () => date('Y-m-d'), 0);
$pdo->sqliteCreateFunction('GREATEST', fn (...$a) => max($a));
$pdo->sqliteCreateFunction('FIELD', function ($v, ...$daftar) { $i = array_search($v, $daftar, false); return $i === false ? 0 : $i + 1; });
$pdo->sqliteCreateFunction('DATE_FORMAT', fn ($t, $f) => date(str_replace(['%Y', '%m', '%d'], ['Y', 'm', 'd'], (string) $f), strtotime((string) $t) ?: time()), 2);
$pdo->sqliteCreateFunction('YEAR', fn ($t) => (int) date('Y', strtotime((string) $t) ?: time()), 1);

$pdo->exec("
CREATE TABLE app_settings (setting_key TEXT PRIMARY KEY, setting_value TEXT);
INSERT INTO app_settings VALUES ('qris_aktif', '0'), ('qris_berkas', 'qris-tc.png'), ('qris_merchant', 'SLEEPCALLIN, BKS UTARA'),
    ('google_client_id', '123-abc.apps.googleusercontent.com'), ('google_client_secret', 'GOCSPX-rahasia-uji-123456'), ('google_aktif', '0');
CREATE TABLE customers (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, email TEXT UNIQUE, email_norm TEXT, phone TEXT NOT NULL DEFAULT '',
    password_hash TEXT NOT NULL, is_verified INTEGER DEFAULT 0, tamu INTEGER DEFAULT 0, hp_kembar INTEGER DEFAULT 0,
    google_sub TEXT UNIQUE, google_terhubung TEXT, created_at TEXT DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE talents (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, email TEXT UNIQUE, email_norm TEXT, phone TEXT, password_hash TEXT,
    is_approved INTEGER DEFAULT 0, is_active INTEGER DEFAULT 1, payout_metode TEXT, payout_nomor TEXT, payout_nama TEXT, payout_dikunci_pada TEXT,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE orders (id INTEGER PRIMARY KEY AUTOINCREMENT, customer_id INTEGER, talent_id INTEGER, duration_minutes INTEGER DEFAULT 60,
    rate_per_hour INTEGER DEFAULT 0, total_price INTEGER, harga_asli INTEGER, diskon_persen INTEGER DEFAULT 0, talent_persen INTEGER,
    status TEXT, service_type TEXT DEFAULT 'online', service_code TEXT DEFAULT 'chat', created_at TEXT DEFAULT CURRENT_TIMESTAMP,
    paid_at TEXT, completed_at TEXT, bukti_bayar TEXT, bukti_diunggah TEXT, ingat_pada TEXT);
CREATE TABLE penarikan (id INTEGER PRIMARY KEY AUTOINCREMENT, talent_id INTEGER, jumlah INTEGER, metode TEXT, nomor TEXT, atas_nama TEXT,
    status TEXT, created_at TEXT, catatan_admin TEXT, diproses_oleh TEXT, diproses_pada TEXT);
CREATE TABLE ratings (id INTEGER PRIMARY KEY AUTOINCREMENT, order_id INTEGER, customer_id INTEGER, talent_id INTEGER, rating INTEGER, comment TEXT, created_at TEXT DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE daftar_blokir (id INTEGER PRIMARY KEY AUTOINCREMENT, sidik TEXT, tingkat TEXT, sampai TEXT, dicabut_pada TEXT);
CREATE TABLE security_log (id INTEGER PRIMARY KEY AUTOINCREMENT, jenis TEXT, identitas TEXT, ip TEXT, agen TEXT, keterangan TEXT);
CREATE TABLE email_log (id INTEGER PRIMARY KEY AUTOINCREMENT, tujuan TEXT, keperluan TEXT, judul TEXT, berhasil INTEGER, galat TEXT, created_at TEXT DEFAULT CURRENT_TIMESTAMP);
");

require_once $akar . '/includes/functions.php';
require_once $akar . '/includes/auth.php';
require_once $akar . '/includes/security.php';
require_once $akar . '/includes/orders.php';
require_once $akar . '/includes/saldo.php';
require_once $akar . '/includes/qris.php';
require_once $akar . '/includes/google.php';

$sumber = static fn (string $f): string => (string) @file_get_contents($akar . '/' . $f);

// ═════════════════════════════════════════════════════════════
// A. POTONGAN PLATFORM DAN SALDO
// ═════════════════════════════════════════════════════════════
$pdo->exec("INSERT INTO talents (id, name, email, phone, password_hash, is_approved) VALUES (1, 'Talent Satu', 't1@contoh.id', '6281111', 'x', 1)");
$pdo->exec("INSERT INTO customers (id, name, email, phone, password_hash, is_verified) VALUES (1, 'Cust Satu', 'c1@contoh.id', '6282222', 'x', 1)");
$pdo->exec("INSERT INTO orders (customer_id, talent_id, total_price, harga_asli, talent_persen, status) VALUES
    (1, 1, 100000, 100000, 65, 'completed'),
    (1, 1, 180000, 200000, 80, 'completed'),
    (1, 1,  50000, NULL,   NULL, 'completed'),
    (1, 1, 999000, 999000, 65, 'pending'),
    (1, 1, 888000, 888000, 65, 'cancelled'),
    (1, 1, 777000, 777000, NULL, 'awaiting_payment')");

$s = aman('A.saldo_talent jalan', fn () => saldo_talent($pdo, 1));
if ($s) {
    periksa('A1 omzet = harga sesi order selesai saja (harga asli dipakai, bukan harga setelah diskon customer)', $s['omzet'] === 350000, 'omzet ' . $s['omzet']);
    periksa('A2 bagian talent dihitung per order dengan persen yang dikunci: 65% + 80% + cadangan 65%', $s['diperoleh'] === 65000 + 160000 + 32500, 'diperoleh ' . $s['diperoleh']);
    periksa('A3 potongan platform = omzet - bagian talent', $s['potongan'] === 350000 - 257500, 'potongan ' . $s['potongan']);
    periksa('A4 order pending, batal, dan belum dibayar tidak ikut saldo', $s['sesi'] === 3, 'sesi ' . $s['sesi']);
    periksa('A5 saldo yang bisa ditarik TIDAK PERNAH memakai harga kotor', $s['tersedia'] === 257500 && $s['tersedia'] < $s['omzet'], 'tersedia ' . $s['tersedia']);
}

$pdo->exec("INSERT INTO penarikan (talent_id, jumlah, status, created_at) VALUES (1, 50000, 'dibayar', '2026-11-01'), (1, 7500, 'ditolak', '2026-11-02')");
$s = aman('A.saldo setelah tarik', fn () => saldo_talent($pdo, 1));
if ($s) {
    periksa('A6 penarikan dibayar mengurangi saldo bersih, yang ditolak tidak', $s['tersedia'] === 257500 - 50000, 'tersedia ' . $s['tersedia']);
}

// pengajuan penarikan memakai saldo bersih
$pdo->exec("UPDATE talents SET payout_metode = 'BCA', payout_nomor = '1234567890', payout_nama = 'Talent Satu', payout_dikunci_pada = '2026-10-01' WHERE id = 1");
$talent1 = $pdo->query('SELECT * FROM talents WHERE id = 1')->fetch();
$h = aman('A.ajukan lebih dari saldo bersih', fn () => saldo_ajukan($pdo, $talent1, 250000));
periksa('A7 mengajukan sebesar harga kotor ditolak, karena saldonya sudah bersih', $h !== null && !$h['ok'] && str_contains((string) $h['error'], 'tidak cukup'), json_encode($h));
$h = aman('A.ajukan pas', fn () => saldo_ajukan($pdo, $talent1, 207500));
periksa('A8 mengajukan pas sebesar saldo bersih diterima', $h !== null && $h['ok'], json_encode($h));
$jumlahTercatat = (int) $pdo->query("SELECT jumlah FROM penarikan WHERE status = 'menunggu' ORDER BY id DESC LIMIT 1")->fetchColumn();
periksa('A9 jumlah yang dicatat untuk ditransfer = jumlah yang diajukan, tidak dipotong lagi', $jumlahTercatat === 207500, (string) $jumlahTercatat);
$s = saldo_talent($pdo, 1);
periksa('A10 pengajuan menunggu ikut menahan saldo supaya tidak bisa diminta dua kali', $s['tersedia'] === 0, 'tersedia ' . $s['tersedia']);

// update_order_status mengunci persen saat selesai
$pdo->exec("INSERT INTO orders (id, customer_id, talent_id, total_price, harga_asli, talent_persen, status) VALUES (50, 1, 1, 40000, 40000, NULL, 'pending')");
$h = aman('A.tandai selesai', fn () => update_order_status($pdo, 50, 1, 'completed'));
periksa('A11 menandai selesai berhasil', is_array($h) && $h['success'] === true, json_encode($h));
$persen50 = $pdo->query('SELECT talent_persen FROM orders WHERE id = 50')->fetchColumn();
periksa('A12 persen bagian talent DIKUNCI ke baris order saat selesai (tidak lagi kosong)', $persen50 !== null && (int) $persen50 >= 1 && (int) $persen50 <= 100, var_export($persen50, true));
$s = saldo_talent($pdo, 1);
periksa('A13 sesi baru masuk saldo sebesar bagian talent, bukan harga penuh', $s['diperoleh'] === 257500 + (int) round(40000 * (int) $persen50 / 100), 'diperoleh ' . $s['diperoleh']);

$pdo->exec("INSERT INTO orders (id, customer_id, talent_id, total_price, harga_asli, talent_persen, status) VALUES (51, 1, 1, 40000, 40000, 80, 'pending')");
aman('A.tandai selesai 51', fn () => update_order_status($pdo, 51, 1, 'completed'));
periksa('A14 persen yang sudah dibekukan saat dibayar tidak diubah saat selesai', (int) $pdo->query('SELECT talent_persen FROM orders WHERE id = 51')->fetchColumn() === 80);
$h2 = aman('A.tandai selesai dua kali', fn () => update_order_status($pdo, 51, 1, 'completed'));
periksa('A15 menandai selesai dua kali tidak mengubah apa pun lagi', is_array($h2) && $h2['success'] === false);

$srcSaldo = $sumber('includes/saldo.php');
periksa('A16 rumus saldo membaca talent_persen per order', str_contains($srcSaldo, 'COALESCE(talent_persen, " . SALDO_PERSEN_CADANGAN . ")'));
periksa('A17 saldo_proses (admin bayar) tidak menghitung ulang jumlah, jadi tidak ada potongan kedua', !preg_match('/function saldo_proses.*?(talent_persen|total_price|harga_asli)/s', substr($srcSaldo, (int) strpos($srcSaldo, 'function saldo_proses'), 1500)));
$srcDash = $sumber('dashboard-talent.php');
periksa('A18 dashboard talent menulis jelas saldo sudah dipotong', str_contains($srcDash, 'sudah dipotong bagian platform'));
periksa('A19 rincian omzet, bagian platform, dan bagianmu tampil di kartu saldo', str_contains($srcDash, 'saldo-rincian') && str_contains($srcDash, "\$saldo['potongan']"));
periksa('A20 angka besar di daftar order adalah bagian talent, bukan harga kotor',
    (bool) preg_match('/<b><\?= e\(format_rupiah\(level_bagian_talent\(\$o/', $srcDash));
periksa('A21 admin penarikan menampilkan rincian omzet dan potongan', str_contains($sumber('admin/penarikan.php'), 'pn_saldo('));

// ═════════════════════════════════════════════════════════════
// B. QRIS STATIS
// ═════════════════════════════════════════════════════════════
periksa('B1 sakelar mati -> QRIS tidak tampil', qris_aktif($pdo) === false);

/* app_setting() menyimpan cache statis dari bacaan pertama, jadi semua
   pengaturan uji sudah diisi saat tabel dibuat di atas. */
$jalurQris = aman('B.jalur gambar', fn () => qris_jalur_gambar($pdo));
periksa('B2 gambar QRIS dari paket ada di berkas-qris', is_string($jalurQris) && is_file($jalurQris), var_export($jalurQris, true));
if (is_string($jalurQris)) {
    $info = @getimagesize($jalurQris);
    periksa('B3 gambar QRIS benar-benar PNG yang bisa dibaca, minimal 400px', is_array($info) && $info[2] === IMAGETYPE_PNG && $info[0] >= 400 && $info[0] === $info[1], json_encode($info));
}
periksa('B4 folder berkas-qris tertutup dari web', str_contains($sumber('berkas-qris/.htaccess'), 'Require all denied'));
periksa('B5 folder berkas-bukti tertutup dari web', str_contains($sumber('berkas-bukti/.htaccess'), 'Require all denied'));
$ht = $sumber('.htaccess');
periksa('B6 .htaccess utama memblokir berkas-bukti dan berkas-qris sebagai lapisan kedua', str_contains($ht, 'RewriteRule ^berkas-bukti/ - [F,L]') && str_contains($ht, 'RewriteRule ^berkas-qris/ - [F,L]'));

/* basename() melindungi dari nama berkas yang menunjuk ke luar folder. */
periksa('B7 nama berkas QRIS dibersihkan dengan basename', str_contains($sumber('includes/qris.php'), "basename((string) app_setting(\$pdo, 'qris_berkas'"));

// bukti_catat
$pdo->exec("INSERT INTO customers (id, name, email, phone, password_hash) VALUES (2, 'Orang Lain', 'c2@contoh.id', '6283333', 'x')");
$pdo->exec("INSERT INTO orders (id, customer_id, talent_id, total_price, harga_asli, status) VALUES (100, 1, 1, 75000, 75000, 'awaiting_payment'), (101, 1, 1, 75000, 75000, 'pending')");
@mkdir(BUKTI_DIR, 0700, true);
$buat = static function (string $nama): string { file_put_contents(rtrim(BUKTI_DIR, '/') . '/' . $nama, 'uji'); return $nama; };

$f1 = $buat('uji-' . bin2hex(random_bytes(6)) . '.jpg');
$h = aman('B.catat oleh orang lain', fn () => bukti_catat($pdo, 100, 2, $f1));
periksa('B8 orang lain tidak bisa menempelkan bukti ke order yang bukan miliknya', $h !== null && !$h['ok']);
$srcQ = $sumber('includes/qris.php');
periksa('B8b pemilik diperiksa dua lapis: di SELECT awal DAN di UPDATE-nya sendiri',
    str_contains($srcQ, "SELECT bukti_bayar FROM orders WHERE id = ? AND customer_id = ?")
    && str_contains($srcQ, "WHERE id = ? AND customer_id = ? AND status = 'awaiting_payment'"));
periksa('B9 order tetap tanpa bukti setelah percobaan orang lain', $pdo->query('SELECT bukti_bayar FROM orders WHERE id = 100')->fetchColumn() === null);

$h = aman('B.catat order sudah dibayar', fn () => bukti_catat($pdo, 101, 1, $f1));
periksa('B10 order yang sudah dibayar tidak menerima bukti', $h !== null && !$h['ok']);
periksa('B11 berkas yang ditolak dihapus dari server, tidak menumpuk', !is_file(rtrim(BUKTI_DIR, '/') . '/' . $f1));

$f2 = $buat('uji-' . bin2hex(random_bytes(6)) . '.jpg');
$h = aman('B.catat sah', fn () => bukti_catat($pdo, 100, 1, $f2));
periksa('B12 pemilik order yang menunggu pembayaran bisa mengunggah bukti', $h !== null && $h['ok']);
$baris = $pdo->query('SELECT bukti_bayar, bukti_diunggah, status FROM orders WHERE id = 100')->fetch();
periksa('B13 bukti dan waktunya tercatat, status tetap menunggu sampai admin cek', $baris['bukti_bayar'] === $f2 && $baris['bukti_diunggah'] !== null && $baris['status'] === 'awaiting_payment', json_encode($baris));

$f3 = $buat('uji-' . bin2hex(random_bytes(6)) . '.jpg');
$h = aman('B.catat ulang', fn () => bukti_catat($pdo, 100, 1, $f3));
periksa('B14 unggah ulang mengganti bukti lama', $h !== null && $h['ok'] && $pdo->query('SELECT bukti_bayar FROM orders WHERE id = 100')->fetchColumn() === $f3);
periksa('B15 berkas bukti lama dihapus saat diganti', !is_file(rtrim(BUKTI_DIR, '/') . '/' . $f2));
@unlink(rtrim(BUKTI_DIR, '/') . '/' . $f3);

// penerimaan berkas: bukan gambar ditolak sebelum disimpan
$tmp = tempnam(sys_get_temp_dir(), 'bukti');
file_put_contents($tmp, '<?php echo "bukan gambar"; ?>');
$_FILES['bukti'] = ['name' => 'a.jpg', 'type' => 'image/jpeg', 'tmp_name' => $tmp, 'error' => UPLOAD_ERR_OK, 'size' => filesize($tmp)];
$h = bukti_simpan_unggahan('bukti');
periksa('B16 berkas yang bukan gambar ditolak walau namanya .jpg', !$h['ok'] && str_contains((string) $h['error'], 'bukan gambar'));
$_FILES['bukti']['size'] = 6 * 1024 * 1024;
$h = bukti_simpan_unggahan('bukti');
periksa('B17 berkas di atas 5 MB ditolak', !$h['ok'] && str_contains((string) $h['error'], 'maksimal 5 MB'));
$_FILES['bukti'] = ['error' => UPLOAD_ERR_NO_FILE];
$h = bukti_simpan_unggahan('bukti');
periksa('B18 tanpa berkas ditolak dengan pesan jelas', !$h['ok'] && str_contains((string) $h['error'], 'Belum ada berkas'));
@unlink($tmp);
unset($_FILES['bukti']);

// email ke admin
$isi = bukti_isi_email_admin(['id' => 100, 'total_price' => 75000], 'A"B <script>', 'T&T');
periksa('B19 email admin menyebut nomor order dan nominal', str_contains($isi['judul'], '#100') && str_contains($isi['judul'], '75.000'));
periksa('B20 email admin menaut ke order di admin', str_contains($isi['html'], '/admin/order.php?saring=belum&amp;cari=100'));
periksa('B21 nama berbahaya di email admin di-escape', str_contains($isi['html'], '&lt;script&gt;') && !str_contains($isi['html'], '<script>') && str_contains($isi['html'], 'T&amp;T'));

// order dengan bukti tidak ditutup otomatis dan tidak diingatkan
$srcOrders = $sumber('includes/orders.php');
periksa('B22 penutupan otomatis 24 jam melewatkan order yang sudah ada buktinya', str_contains($srcOrders, "status = 'awaiting_payment' AND bukti_bayar IS NULL AND created_at < DATE_SUB"));
periksa('B23 penutupan otomatis tetap jalan kalau migrasi belum dijalankan (ada cadangan tanpa kolom bukti)',
    substr_count($srcOrders, "UPDATE orders SET status = 'expired' WHERE status = 'awaiting_payment' AND created_at < DATE_SUB") === 1);
periksa('B24 pengingat bayar tidak dikirim ke yang sudah mengunggah bukti', str_contains($srcOrders, "['AND o.bukti_bayar IS NULL', '']"));

// halaman
$srcBayar = $sumber('bayar-qris.php');
periksa('B25 bayar-qris hanya POST dan memeriksa CSRF', str_contains($srcBayar, "!== 'POST'") && str_contains($srcBayar, 'csrf_require();'));
periksa('B26 bayar-qris memakai customer dari sesi, bukan dari isian formulir', str_contains($srcBayar, "current_customer(\$pdo)") && str_contains($srcBayar, "\$_SESSION['tamu_customer_id']") && !str_contains($srcBayar, "\$_POST['customer_id']"));
periksa('B27 bayar-qris membatasi unggahan per IP', str_contains($srcBayar, "ip_throttle_exceeded(\$pdo, 'bukti_qris'"));
$srcGambar = $sumber('qris-gambar.php');
periksa('B28 gambar QRIS hanya untuk admin atau pemilik order yang menunggu bayar', str_contains($srcGambar, "\$_SESSION['is_admin']") && str_contains($srcGambar, "status = 'awaiting_payment'"));
$srcLihat = $sumber('admin/lihat-bukti.php');
periksa('B29 bukti bayar hanya dibuka admin yang masuk, dan tercatat', str_contains($srcLihat, 'require_admin_login();') && str_contains($srcLihat, "security_log(\$pdo, 'admin_lihat_bukti'"));
periksa('B30 HRD tidak bisa membuka bukti bayar (tidak ada di daftar halaman HRD)', (bool) preg_match('/const ADMIN_HALAMAN_HRD = \[[^\]]*\];/', $sumber('includes/admin.php'), $mHrd) && !str_contains($mHrd[0], "'lihat-bukti.php'"));
$srcPengQ = $sumber('admin/pengaturan-qris.php');
periksa('B31 pengaturan QRIS hanya untuk pemilik', str_contains($srcPengQ, 'require_admin_pemilik();'));
periksa('B32 sakelar QRIS tidak bisa menyala tanpa gambar', str_contains($srcPengQ, "qris_jalur_gambar(\$pdo) === null"));
$srcPesan = $sumber('pesanan-dibuat.php');
periksa('B33 halaman pesanan: formulir bukti ke bayar-qris.php dengan CSRF dan multipart',
    str_contains($srcPesan, 'action="bayar-qris.php" enctype="multipart/form-data"') && (bool) preg_match('/action="bayar-qris\.php".{0,200}csrf_field/s', $srcPesan));
periksa('B34 halaman pesanan: QRIS hanya untuk order yang masih menunggu bayar', str_contains($srcPesan, "\$pakaiQris = \$menungguBayar && qris_aktif(\$pdo);"));
periksa('B35 halaman pesanan: nominal ditulis dan diminta persis', str_contains($srcPesan, 'Bayar persis') && str_contains($srcPesan, 'jangan dibulatkan'));
periksa('B36 halaman pesanan: tombol WhatsApp tetap ada sebagai jalur cadangan', str_contains($srcPesan, 'class="pd-wa'));
$srcOrderAdm = $sumber('admin/order.php');
periksa('B37 admin Order: tanda BUKTI MASUK dan tautan lihat bukti', str_contains($srcOrderAdm, 'BUKTI MASUK') && str_contains($srcOrderAdm, 'lihat-bukti.php?o='));
periksa('B38 admin Order: yang ada buktinya naik ke atas', str_contains($srcOrderAdm, "'(o.bukti_bayar IS NULL), '"));
$sql = $sumber('sql/2026-11-13-qris-dan-google.sql');
periksa('B39 migrasi menambah kolom bukti dan aman diulang', str_contains($sql, 'ADD COLUMN IF NOT EXISTS bukti_bayar') && str_contains($sql, 'INSERT IGNORE INTO app_settings'));

// ═════════════════════════════════════════════════════════════
// C. MASUK DENGAN GOOGLE
// ═════════════════════════════════════════════════════════════
periksa('C1 Google mati selama sakelarnya mati, walau kuncinya sudah lengkap', google_aktif($pdo) === false);
$srcG = $sumber('includes/google.php');
$badanAktif = substr($srcG, (int) strpos($srcG, 'function google_aktif'), 400);
periksa('C1b google_aktif mensyaratkan sakelar, Client ID, DAN Secret',
    str_contains($badanAktif, "app_setting(\$pdo, 'google_aktif', '0') === '1'") && str_contains($badanAktif, "&& google_client_id(\$pdo) !== ''") && str_contains($badanAktif, "&& google_client_secret(\$pdo) !== ''"));

// periksa profil
$p = google_periksa_profil(['sub' => '1234567890', 'email' => 'Baru@Gmail.com', 'email_verified' => true, 'name' => 'Nama Baru']);
periksa('C2 profil sah diterima, email dikecilkan', $p['ok'] && $p['profil']['email'] === 'baru@gmail.com' && $p['profil']['sub'] === '1234567890');
$p = google_periksa_profil(['sub' => '1234567890', 'email' => 'a@b.co', 'email_verified' => false]);
periksa('C3 email yang belum diverifikasi Google DITOLAK', !$p['ok']);
$p = google_periksa_profil(['sub' => '1234567890', 'email' => 'a@b.co']);
periksa('C4 tanpa keterangan verifikasi dianggap belum terverifikasi', !$p['ok']);
$p = google_periksa_profil(['sub' => '1234567890', 'email' => 'a@b.co', 'email_verified' => 'true']);
periksa('C5 email_verified berbentuk teks "true" diterima', $p['ok']);
$p = google_periksa_profil(['sub' => "12'; DROP", 'email' => 'a@b.co', 'email_verified' => true]);
periksa('C6 sub yang aneh ditolak', !$p['ok']);
$p = google_periksa_profil(['sub' => '99', 'email' => 'bukan-email', 'email_verified' => true]);
periksa('C7 email tidak sah ditolak', !$p['ok']);
$p = google_periksa_profil(['sub' => '99', 'email' => 'x@y.id', 'email_verified' => true, 'name' => '']);
periksa('C8 tanpa nama, nama diambil dari email', $p['ok'] && $p['profil']['nama'] === 'X');

// state + PKCE
$url = aman('C.mulai', fn () => google_mulai($pdo, 'dashboard-customer.php'));
$simpan = $_SESSION['google_oauth'] ?? [];
periksa('C9 state dan verifier disimpan di sesi', !empty($simpan['state']) && !empty($simpan['verifier']) && strlen($simpan['state']) >= 40);
if (is_string($url)) {
    parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
    periksa('C10 alamat izin ke accounts.google.com dengan Client ID dari pengaturan', str_starts_with($url, 'https://accounts.google.com/') && ($q['client_id'] ?? '') === '123-abc.apps.googleusercontent.com');
    periksa('C11 redirect_uri persis https://temanceritaa.com/masuk-google.php', ($q['redirect_uri'] ?? '') === 'https://temanceritaa.com/masuk-google.php');
    periksa('C12 PKCE S256: challenge = SHA-256 dari verifier', ($q['code_challenge_method'] ?? '') === 'S256' && ($q['code_challenge'] ?? '') === google_b64url(hash('sha256', (string) $simpan['verifier'], true)));
    periksa('C13 hanya meminta openid email profile', ($q['scope'] ?? '') === 'openid email profile');
    periksa('C14 state di alamat sama dengan yang di sesi', ($q['state'] ?? '') === $simpan['state']);
}
$cek = google_ambil_state('salah');
periksa('C15 state yang tidak cocok ditolak', !$cek['ok']);
periksa('C16 state dihapus dari sesi setelah dicoba sekali, walau gagal', !isset($_SESSION['google_oauth']));
google_mulai($pdo, 'x.php');
$stateBenar = $_SESSION['google_oauth']['state'];
$cek = google_ambil_state($stateBenar);
periksa('C17 state yang cocok diterima dan membawa halaman tujuan', $cek['ok'] && $cek['balik'] === 'x.php');
$cek2 = google_ambil_state($stateBenar);
periksa('C18 state yang sama tidak bisa dipakai dua kali', !$cek2['ok']);
google_mulai($pdo, '');
$_SESSION['google_oauth']['dibuat'] = time() - 700;
$cek = google_ambil_state($_SESSION['google_oauth']['state']);
periksa('C19 state yang lebih dari 10 menit ditolak', !$cek['ok']);

// tukar code dengan HTTP pengganti
$GLOBALS['google_http_pengganti'] = function ($m, $u, $form, $h) {
    if (str_contains($u, 'token')) {
        return $form['code'] === 'baik'
            ? ['status' => 200, 'body' => json_encode(['access_token' => 'tok']), 'error' => '']
            : ['status' => 400, 'body' => '{"error":"invalid_grant"}', 'error' => ''];
    }
    return ['status' => 200, 'body' => json_encode(['sub' => '777', 'email' => 'tukar@gmail.com', 'email_verified' => true, 'name' => 'Tukar']), 'error' => ''];
};
$t = google_tukar_profil($pdo, 'buruk', 'v');
periksa('C20 code yang ditolak Google berakhir dengan pesan, bukan galat', !$t['ok'] && $t['error'] !== null);
$t = google_tukar_profil($pdo, 'baik', 'v');
periksa('C21 code sah menghasilkan profil yang sudah diperiksa', $t['ok'] && $t['profil']['sub'] === '777');
unset($GLOBALS['google_http_pengganti']);

// pencocokan akun
$pdo->exec("INSERT INTO customers (id, name, email, phone, password_hash, is_verified) VALUES (10, 'Lama', 'lama@gmail.com', '6285555', 'hash-lama', 0)");
$h = aman('C.sambung', fn () => google_cocokkan_akun($pdo, ['sub' => 'G-LAMA', 'email' => 'lama@gmail.com', 'nama' => 'Lama Google']));
periksa('C22 akun email lama disambung ke Google, bukan dibuat baru', $h && $h['ok'] && $h['customer_id'] === 10 && $h['cara'] === 'disambung', json_encode($h));
$baris = $pdo->query('SELECT google_sub, is_verified, password_hash, name FROM customers WHERE id = 10')->fetch();
periksa('C23 sandi lama tidak diubah saat disambung, email ditandai terverifikasi', $baris['google_sub'] === 'G-LAMA' && (int) $baris['is_verified'] === 1 && $baris['password_hash'] === 'hash-lama' && $baris['name'] === 'Lama');

$h = google_cocokkan_akun($pdo, ['sub' => 'G-LAMA', 'email' => 'email-diganti@gmail.com', 'nama' => 'Lama']);
periksa('C24 kunjungan berikutnya dikenali dari google_sub walau email Google-nya sudah diganti', $h['ok'] && $h['customer_id'] === 10 && $h['cara'] === 'tersambung');

$h = google_cocokkan_akun($pdo, ['sub' => 'G-LAIN', 'email' => 'lama@gmail.com', 'nama' => 'Penyusup']);
periksa('C25 email yang sudah tersambung ke akun Google LAIN ditolak, tidak ditimpa', !$h['ok'] && $pdo->query('SELECT google_sub FROM customers WHERE id = 10')->fetchColumn() === 'G-LAMA');

$pdo->exec("INSERT INTO customers (id, name, email, phone, password_hash, tamu) VALUES (11, 'Tamu', 'tamu@gmail.com', '6286666', '', 1)");
$pdo->exec("INSERT INTO orders (customer_id, talent_id, total_price, status) VALUES (11, 1, 30000, 'completed')");
$h = google_cocokkan_akun($pdo, ['sub' => 'G-TAMU', 'email' => 'tamu@gmail.com', 'nama' => 'Tamu Jadi Akun']);
$baris = $pdo->query('SELECT tamu, google_sub, password_hash FROM customers WHERE id = 11')->fetch();
periksa('C26 baris tamu dinaikkan jadi akun penuh', $h['ok'] && $h['customer_id'] === 11 && (int) $baris['tamu'] === 0 && $baris['google_sub'] === 'G-TAMU');
periksa('C27 riwayat pesanan tamu ikut terbawa', (int) $pdo->query('SELECT COUNT(*) FROM orders WHERE customer_id = 11')->fetchColumn() === 1);
periksa('C28 baris tamu yang dinaikkan diberi sandi acak, bukan kosong', strlen((string) $baris['password_hash']) >= 50 && password_get_info((string) $baris['password_hash'])['algo'] !== null);
periksa('C29 tamu punya nomor HP, jadi tidak diminta melengkapi', $h['perlu_hp'] === false);

$pdo->exec("INSERT INTO talents (id, name, email, password_hash) VALUES (20, 'Talent Dua', 'talent2@gmail.com', 'x')");
$h = google_cocokkan_akun($pdo, ['sub' => 'G-T2', 'email' => 'talent2@gmail.com', 'nama' => 'Talent Dua']);
periksa('C30 email talent saja: masuk sebagai talent, tidak dibuatkan customer', $h['ok'] && $h['talent_id'] === 20 && $h['customer_id'] === null
    && (int) $pdo->query("SELECT COUNT(*) FROM customers WHERE email = 'talent2@gmail.com'")->fetchColumn() === 0);

$jumlahSebelum = (int) $pdo->query('SELECT COUNT(*) FROM customers')->fetchColumn();
$h = google_cocokkan_akun($pdo, ['sub' => 'G-BARU', 'email' => 'baru.sekali@gmail.com', 'nama' => 'Baru Sekali']);
$baris = $h['ok'] ? $pdo->query('SELECT * FROM customers WHERE id = ' . (int) $h['customer_id'])->fetch() : [];
periksa('C31 email baru: akun customer dibuat', $h['ok'] && $h['baru'] && (int) $pdo->query('SELECT COUNT(*) FROM customers')->fetchColumn() === $jumlahSebelum + 1);
periksa('C32 akun baru langsung terverifikasi (Google sudah memverifikasi email)', (int) ($baris['is_verified'] ?? 0) === 1 && (int) ($baris['tamu'] ?? 1) === 0);
periksa('C33 akun baru diminta mengisi nomor WhatsApp', $h['perlu_hp'] === true && ($baris['phone'] ?? 'x') === '');
periksa('C34 email_norm akun baru diisi (gmail tanpa titik), jadi pemeriksaan email kembar tetap jalan', ($baris['email_norm'] ?? '') === 'barusekali@gmail.com');

$h = google_cocokkan_akun($pdo, ['sub' => 'G-BARU2', 'email' => 'b.a.r.u.sekali@gmail.com', 'nama' => 'Kembar']);
periksa('C35 email Gmail yang sama dengan titik berbeda tidak bisa membuat akun kedua', !$h['ok']);

$pdo->prepare("INSERT INTO daftar_blokir (sidik, tingkat, sampai) VALUES (?, 'permanen', NULL)")->execute([daftar_sidik('email', 'diblokir@gmail.com')]);
$h = google_cocokkan_akun($pdo, ['sub' => 'G-BLOK', 'email' => 'diblokir@gmail.com', 'nama' => 'Diblokir']);
periksa('C36 email yang diblokir permanen tidak bisa daftar lewat Google', !$h['ok'] && (int) $pdo->query("SELECT COUNT(*) FROM customers WHERE email = 'diblokir@gmail.com'")->fetchColumn() === 0);

// customer + talent dengan email sama: dua sesi
$pdo->exec("INSERT INTO talents (id, name, email, password_hash) VALUES (21, 'Dua Peran', 'dua@gmail.com', 'x')");
$pdo->exec("INSERT INTO customers (id, name, email, phone, password_hash) VALUES (30, 'Dua Peran', 'dua@gmail.com', '6287777', 'x')");
$h = google_cocokkan_akun($pdo, ['sub' => 'G-DUA', 'email' => 'dua@gmail.com', 'nama' => 'Dua']);
$_SESSION = [];
google_buka_sesi($h);
periksa('C37 email yang punya dua peran membuka sesi customer dan talent sekaligus', ($_SESSION['customer_id'] ?? 0) === 30 && ($_SESSION['talent_id'] ?? 0) === 21);
$_SESSION = ['customer_id' => 999, 'talent_id' => 998];
google_buka_sesi(['customer_id' => 10, 'talent_id' => null]);
periksa('C38 sesi lama dibersihkan dulu, tidak ada peran nyangkut dari orang sebelumnya', ($_SESSION['customer_id'] ?? 0) === 10 && !isset($_SESSION['talent_id']));

// masuk sandi untuk akun Google
$pdo->exec("CREATE TABLE login_attempts (id INTEGER PRIMARY KEY AUTOINCREMENT, identifier TEXT, ip_address TEXT, attempted_at TEXT)");
$h = aman('C.sandi akun google', fn () => masuk_satu_pintu($pdo, 'baru.sekali@gmail.com', 'apa saja'));
periksa('C39 akun Google yang dicoba masuk pakai sandi diarahkan ke tombol Google', is_array($h) && !$h['success'] && str_contains(implode(' ', $h['errors']), 'dibuat lewat Google'));
$h = aman('C.sandi akun biasa', fn () => masuk_satu_pintu($pdo, 'tidak-ada@contoh.id', 'apa saja'));
periksa('C40 akun biasa tetap mendapat pesan sandi salah yang biasa', is_array($h) && !$h['success'] && implode(' ', $h['errors']) === 'Email atau sandi salah.');

// halaman
$srcMG = $sumber('masuk-google.php');
periksa('C41 masuk-google memeriksa state sebelum menukar code', strpos($srcMG, 'google_ambil_state(') < strpos($srcMG, 'google_tukar_profil('));
periksa('C42 masuk-google membatasi percobaan per IP', str_contains($srcMG, "ip_throttle_exceeded(\$pdo, 'masuk_google'"));
periksa('C43 halaman tujuan setelah masuk hanya jalur lokal (tidak bisa dipakai melempar ke situs lain)', str_contains($srcMG, "str_contains(\$b, '//')") && str_contains($srcMG, "str_starts_with(\$b, '/')"));
periksa('C44 akun tanpa nomor diarahkan ke lengkapi-akun', str_contains($srcMG, "redirect('lengkapi-akun.php'"));
$srcCO = $sumber('create-order.php');
periksa('C45 pesanan ditahan kalau akun belum punya nomor WhatsApp', str_contains($srcCO, "trim((string) (\$customer['phone'] ?? '')) === ''") && str_contains($srcCO, 'lengkapi-akun.php'));
$srcLA = $sumber('lengkapi-akun.php');
periksa('C46 lengkapi-akun wajib masuk dan memeriksa CSRF', str_contains($srcLA, 'require_customer_login();') && str_contains($srcLA, 'csrf_require();'));
periksa('C47 lengkapi-akun memakai aturan nomor yang sama dengan daftar biasa', str_contains($srcLA, 'normalize_id_phone('));
$srcPG = $sumber('admin/pengaturan-google.php');
periksa('C48 pengaturan Google hanya untuk pemilik', str_contains($srcPG, 'require_admin_pemilik();'));
periksa('C49 Client Secret tidak pernah ditampilkan kembali', str_contains($srcPG, 'name="google_client_secret" value=""'));
periksa('C50 tombol Google tidak tampil sebelum diaktifkan', str_contains($sumber('includes/tombol-google.php'), "if (!google_aktif(\$pdo)) {\n    return;"));
periksa('C51 tombol Google ada di halaman Masuk dan Daftar', str_contains($sumber('masuk.php'), 'tombol-google.php') && str_contains($sumber('register-customer.php'), 'tombol-google.php'));
periksa('C52 migrasi menambah google_sub unik', str_contains($sql, 'ADD COLUMN IF NOT EXISTS google_sub') && str_contains($sql, 'UNIQUE INDEX IF NOT EXISTS uq_customers_google_sub'));
periksa('C53 Google dimatikan bawaan di migrasi sampai Client ID diisi', str_contains($sql, "('google_aktif',  '0')"));
periksa('C54 kebijakan privasi menyebut data dari Google dan bukti bayar', str_contains($sumber('kebijakan-privasi.php'), 'Kalau kamu masuk dengan Google') && str_contains($sumber('kebijakan-privasi.php'), 'bukti bayar'));

// ── Hasil ────────────────────────────────────────────────────
$total = $lulus + count($gagal);
if ($gagal) {
    echo "uji-qris-google-saldo: " . count($gagal) . " dari $total GAGAL\n";
    foreach ($gagal as $g) { echo "  - $g\n"; }
    exit(1);
}
echo "uji-qris-google-saldo: $total pemeriksaan, semua lolos\n";
exit(0);
