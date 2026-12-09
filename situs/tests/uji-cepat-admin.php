<?php
/**
 * Uji perbaikan "admin panel lemot" (pasang51, 18 Nov 2026).
 *
 * Yang diuji:
 *  A. Versi borongan (satu kueri untuk banyak baris) memberi hasil yang SAMA
 *     persis dengan versi lama per baris: level talent, level customer, nyawa.
 *  B. Jumlah kueri versi borongan tetap kecil walau datanya ratusan baris.
 *  C. Kunci sesi: setelah dilepas, flash tetap tampil sekali, flash_set dan
 *     token CSRF membuka sesi lagi, dan sesi_tanpa_kunci() mengembalikan sesi.
 *  D. Simpanan angka menu admin: dibaca dari berkas selama 20 detik, dibuang
 *     oleh admin_nav_hitung_buang().
 *
 * Memakai SQLite di memori dengan tabel seperlunya, tidak menyentuh database
 * asli. Jalankan: php tests/uji-cepat-admin.php
 */
if (PHP_SAPI !== 'cli' && !defined('TC_UJI_HTTP')) {
    http_response_code(404);
    exit;
}
error_reporting(E_ALL);
date_default_timezone_set('Asia/Jakarta');
/* Keluaran ditahan di buffer supaya header belum terkirim saat uji sesi. */
ob_start();

$lulus = 0; $gagal = 0;
function cek(string $nama, bool $benar, string $info = ''): void
{
    global $lulus, $gagal;
    if ($benar) { $lulus++; echo "  ok    $nama\n"; }
    else { $gagal++; echo "  GAGAL $nama $info\n"; }
}

/* PDO penghitung kueri. */
class UjiStmt extends PDOStatement
{
    protected function __construct() {}
    public function execute(?array $params = null): bool { UjiPdo::$n++; return parent::execute($params); }
}
class UjiPdo extends PDO
{
    public static int $n = 0;
    public function __construct(string $dsn)
    {
        parent::__construct($dsn);
        $this->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $this->setAttribute(PDO::ATTR_STATEMENT_CLASS, [UjiStmt::class]);
    }
    #[\ReturnTypeWillChange]
    public function query(string $q, ?int $mode = null, mixed ...$args)
    {
        self::$n++;
        return $mode === null ? parent::query($q) : parent::query($q, $mode, ...$args);
    }
    #[\ReturnTypeWillChange]
    public function exec(string $q) { self::$n++; return parent::exec($q); }
}

$pdo = new UjiPdo('sqlite::memory:');
function temancerita_db(): PDO { global $pdo; return $pdo; }

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/level.php';
require_once __DIR__ . '/../includes/level-customer.php';
require_once __DIR__ . '/../includes/nyawa.php';

$pdo->exec("CREATE TABLE app_settings (setting_key TEXT PRIMARY KEY, setting_value TEXT)");
$pdo->exec("CREATE TABLE talents (id INTEGER PRIMARY KEY, name TEXT, photo_path TEXT, city TEXT, is_approved INT DEFAULT 1,
            nyawa INT DEFAULT 3, nyawa_pulih_dari TEXT, ditangguhkan_pada TEXT, mode_online TEXT DEFAULT 'manual')");
$pdo->exec("CREATE TABLE customers (id INTEGER PRIMARY KEY, name TEXT, email TEXT, phone TEXT, created_at TEXT, tamu INT DEFAULT 0)");
$pdo->exec("CREATE TABLE orders (id INTEGER PRIMARY KEY, customer_id INT, talent_id INT, status TEXT, total_price INT, harga_asli INT,
            created_at TEXT, completed_at TEXT, dibatalkan_oleh TEXT)");
$pdo->exec("CREATE TABLE ratings (id INTEGER PRIMARY KEY, talent_id INT, customer_id INT, order_id INT, rating INT)");
$pdo->exec("CREATE TABLE nyawa_log (id INTEGER PRIMARY KEY, talent_id INT, order_id INT, perubahan INT, sisa INT, alasan TEXT, oleh TEXT, created_at TEXT)");

mt_srand(51);
$tahun = (int) date('Y');
$jumlahTalent = 180; $jumlahCustomer = 600;
for ($i = 1; $i <= $jumlahTalent; $i++) {
    $ny = mt_rand(0, 3);
    $pulih = $ny < 3 && mt_rand(0, 1) ? date('Y-m-d H:i:s', time() - mt_rand(1, 95) * 86400) : null;
    $tangguh = $ny === 0 && mt_rand(0, 1) ? date('Y-m-d H:i:s', time() - 86400) : null;
    $pdo->prepare('INSERT INTO talents (id, name, photo_path, city, nyawa, nyawa_pulih_dari, ditangguhkan_pada) VALUES (?, ?, ?, ?, ?, ?, ?)')
        ->execute([$i, 'Talent ' . $i, 'assets/uploads/t' . $i . '.jpg', 'Kota ' . ($i % 7), $ny, $pulih, $tangguh]);
}
for ($i = 1; $i <= $jumlahCustomer; $i++) {
    $pdo->prepare('INSERT INTO customers (id, name, email, phone, created_at, tamu) VALUES (?, ?, ?, ?, ?, ?)')
        ->execute([$i, 'Customer ' . $i, "c$i@contoh.invalid", '0812' . $i, date('Y-m-d H:i:s', time() - $i * 3600), $i % 3 === 0 ? 1 : 0]);
}
$statusPilih = ['completed', 'completed', 'completed', 'cancelled', 'awaiting_payment', 'paid', 'pending'];
$oleh = [null, 'talent', 'admin'];
for ($i = 1; $i <= 2500; $i++) {
    $st = $statusPilih[mt_rand(0, 6)];
    $tahunOrder = mt_rand(0, 4) === 0 ? $tahun - 1 : $tahun;
    $dibuat = sprintf('%d-%02d-%02d %02d:%02d:00', $tahunOrder, mt_rand(1, 11), mt_rand(1, 28), mt_rand(0, 23), mt_rand(0, 59));
    $harga = mt_rand(2, 20) * 10000;
    $asli = mt_rand(0, 2) ? $harga : (int) ($harga * 1.1);
    $pdo->prepare('INSERT INTO orders (customer_id, talent_id, status, total_price, harga_asli, created_at, completed_at, dibatalkan_oleh) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
        ->execute([mt_rand(1, (int) ($jumlahCustomer * 0.6)), mt_rand(1, $jumlahTalent), $st, $harga, mt_rand(0, 3) ? $asli : null, $dibuat,
                   $st === 'completed' ? $dibuat : null, $st === 'cancelled' ? $oleh[mt_rand(0, 2)] : null]);
}
for ($i = 1; $i <= 900; $i++) {
    $pdo->prepare('INSERT INTO ratings (talent_id, customer_id, order_id, rating) VALUES (?, ?, ?, ?)')
        ->execute([mt_rand(1, $jumlahTalent), mt_rand(1, $jumlahCustomer), $i, mt_rand(1, 5)]);
}

echo "A. Level talent: borongan sama dengan per talent\n";
$ids = range(1, $jumlahTalent);
UjiPdo::$n = 0;
$peta = level_statistik_banyak($pdo, $ids, $tahun);
$kueriBorong = UjiPdo::$n;
$beda = [];
UjiPdo::$n = 0;
foreach ($ids as $id) {
    $lama = level_statistik($pdo, $id, $tahun);
    if ($lama != $peta[$id]) { $beda[] = $id; }
}
$kueriLama = UjiPdo::$n;
cek('statistik 180 talent identik', !$beda, 'beda di: ' . implode(',', array_slice($beda, 0, 5)));
cek("kueri borongan kecil ($kueriBorong vs lama $kueriLama)", $kueriBorong <= 3 && $kueriLama >= 2 * $jumlahTalent);
$lvLama = level_talent($pdo, 7, $tahun);
$lvBaru = level_talent($pdo, 7, $tahun, $peta[7]);
cek('level_talent dengan stat titipan = tanpa titipan', $lvLama == $lvBaru);
cek('talent tanpa order tetap punya baris nol', isset(level_statistik_banyak($pdo, [999], $tahun)[999]) && level_statistik_banyak($pdo, [999], $tahun)[999]['omzet'] === 0);
cek('daftar kosong aman', level_statistik_banyak($pdo, [], $tahun) === []);
UjiPdo::$n = 0;
$sebaran = level_sebaran($pdo, $tahun);
cek('level_sebaran memakai sedikit kueri (' . UjiPdo::$n . ')', UjiPdo::$n <= 6);
cek('level_sebaran menghitung semua talent', array_sum($sebaran) === $jumlahTalent);

echo "B. Level customer: borongan sama dengan per customer\n";
$cids = range(1, $jumlahCustomer);
UjiPdo::$n = 0;
$petaC = lvc_statistik_banyak($pdo, $cids, $tahun);
$kueriBorongC = UjiPdo::$n;
$bedaC = [];
UjiPdo::$n = 0;
foreach ($cids as $id) {
    $lama = lvc_statistik($pdo, $id, $tahun);
    $baru = $petaC[$id];
    $fl = $lama['favorit']; $fb = $baru['favorit'];
    unset($lama['favorit'], $baru['favorit']);
    $samaFav = ($fl === null && $fb === null) || ($fl !== null && $fb !== null && (int) $fl['id'] === (int) $fb['id'] && (int) $fl['n'] === (int) $fb['n']);
    if ($lama != $baru || !$samaFav) { $bedaC[] = $id; }
}
$kueriLamaC = UjiPdo::$n;
cek('statistik 600 customer identik (termasuk talent favorit)', !$bedaC, 'beda di: ' . implode(',', array_slice($bedaC, 0, 5)));
cek("kueri borongan kecil ($kueriBorongC vs lama $kueriLamaC)", $kueriBorongC <= 3 * (int) ceil($jumlahCustomer / 500) && $kueriLamaC >= 3 * $jumlahCustomer);
cek('lvc_customer dengan stat titipan = tanpa titipan', lvc_customer($pdo, 5, $tahun) == lvc_customer($pdo, 5, $tahun, lvc_statistik($pdo, 5, $tahun)));
UjiPdo::$n = 0;
$sebC = lvc_sebaran($pdo, $tahun);
cek('lvc_sebaran memakai sedikit kueri (' . UjiPdo::$n . ')', UjiPdo::$n <= 8);
cek('lvc_sebaran menghitung semua customer', array_sum($sebC) === $jumlahCustomer);

echo "C. Nyawa: borongan sama dengan per talent, pemulihan tetap tercatat sekali\n";
$salinan = $pdo->query('SELECT id, nyawa, nyawa_pulih_dari, ditangguhkan_pada FROM talents')->fetchAll();
$kini = time();
UjiPdo::$n = 0;
$petaN = nyawa_status_banyak($pdo, $ids, $kini);
$kueriN = UjiPdo::$n;
$logSesudahBorong = (int) $pdo->query('SELECT COUNT(*) FROM nyawa_log')->fetchColumn();
cek('ada talent yang pulih (data uji mencakup kasus pemulihan)', $logSesudahBorong > 0);
$bedaN = [];
foreach ($ids as $id) {
    if (nyawa_status($pdo, $id, $kini) != $petaN[$id]) { $bedaN[] = $id; }
}
cek('nyawa 180 talent identik', !$bedaN, 'beda di: ' . implode(',', array_slice($bedaN, 0, 5)));
cek('pemulihan tidak tercatat dua kali', (int) $pdo->query('SELECT COUNT(*) FROM nyawa_log')->fetchColumn() === $logSesudahBorong);
cek("kueri nyawa borongan: 1 baca + tulis pemulihan saja ($kueriN)", $kueriN <= 3 + 2 * $logSesudahBorong);
/* Bandingkan dengan perhitungan lama pada salinan data awal. */
$pdo->exec('DELETE FROM nyawa_log');
foreach ($salinan as $r) {
    $pdo->prepare('UPDATE talents SET nyawa = ?, nyawa_pulih_dari = ?, ditangguhkan_pada = ? WHERE id = ?')->execute([$r['nyawa'], $r['nyawa_pulih_dari'], $r['ditangguhkan_pada'], $r['id']]);
}
$lamaN = [];
foreach ($ids as $id) { $lamaN[$id] = nyawa_status($pdo, $id, $kini); }
cek('borongan dari data awal = per talent dari data awal', $lamaN == $petaN);
cek('id tak dikenal dapat nyawa penuh', nyawa_status_banyak($pdo, [99999], $kini)[99999]['nyawa'] === NYAWA_MAKS);

echo "D. Kunci sesi\n";
$dirSesi = sys_get_temp_dir() . '/uji-sesi-' . getmypid();
@mkdir($dirSesi, 0700, true);
ini_set('session.save_path', $dirSesi);
ini_set('session.use_cookies', '0');
ini_set('session.use_only_cookies', '0');
ini_set('session.cache_limiter', '');
session_id('ujicepat' . getmypid());
@session_start();
cek('sesi aktif di awal', session_status() === PHP_SESSION_ACTIVE);
$_SESSION['is_admin'] = true;
flash_set('success', 'Tersimpan.');
$token = csrf_token();
sesi_lepas_kunci();
cek('kunci dilepas', session_status() !== PHP_SESSION_ACTIVE);
cek('isi sesi tetap terbaca sesudah dilepas', !empty($_SESSION['is_admin']));
$f = flash_get();
cek('flash tampil sesudah kunci dilepas', is_array($f) && ($f['message'] ?? '') === 'Tersimpan.');
cek('flash hanya sekali', flash_get() === null);
cek('token CSRF tetap sama', csrf_token() === $token && csrf_verify($token));
/* Sesi berikutnya (permintaan baru) tidak boleh melihat flash lama lagi. */
@session_start();
cek('flash sudah terhapus dari berkas sesi', empty($_SESSION['flash']));
session_write_close();
flash_set('error', 'Gagal.');
cek('flash_set membuka sesi lagi', session_status() === PHP_SESSION_ACTIVE);
session_write_close();
@session_start();
cek('flash_set sesudah dilepas benar-benar tersimpan', ($_SESSION['flash']['message'] ?? '') === 'Gagal.');
$hasil = sesi_tanpa_kunci(static fn () => session_status() === PHP_SESSION_ACTIVE ? 'terkunci' : 'bebas');
cek('pekerjaan jaringan berjalan tanpa kunci sesi', $hasil === 'bebas');
cek('sesi dibuka lagi sesudahnya', session_status() === PHP_SESSION_ACTIVE);
session_write_close();
@session_start();
unset($_SESSION['csrf_token']);
session_write_close();
$t2 = csrf_token();
cek('token CSRF baru dibuat dan disimpan walau sesi sedang dilepas', strlen($t2) === 64 && session_status() === PHP_SESSION_ACTIVE);
session_write_close();
@session_start();
cek('token baru ada di berkas sesi', ($_SESSION['csrf_token'] ?? '') === $t2);
session_destroy();
array_map('unlink', glob($dirSesi . '/*') ?: []);
@rmdir($dirSesi);

echo "E. Simpanan angka menu admin\n";
$berkas = admin_nav_hitung_berkas();
cek('berkas simpanan di folder cron (terkunci .htaccess)', str_ends_with($berkas, '/cron/nav-hitung.json'));
cek('masa simpan 20 detik', ADMIN_NAV_HITUNG_DETIK === 20);
$dirCron = dirname($berkas);
$adaDir = is_dir($dirCron);
if ($adaDir && is_writable($dirCron)) {
    file_put_contents($berkas, '{"order":1}');
    admin_nav_hitung_buang();
    cek('admin_nav_hitung_buang menghapus simpanan', !is_file($berkas));
} else {
    cek('folder cron tidak bisa ditulis di sini, uji hapus dilewati', true);
}
admin_nav_hitung_buang();
cek('membuang simpanan yang tidak ada tidak galat', true);


echo "F. Foto kecil di daftar admin (foto_talent)\n";
$akar = dirname(__DIR__);
$dirUji = $akar . '/assets/uploads';
@mkdir($dirUji, 0755, true);
$namaUji = 'uji-cepat-' . getmypid() . '.jpg';
$jalurUji = 'assets/uploads/' . $namaUji;
$adaGd = function_exists('imagecreatetruecolor') && function_exists('imagejpeg') && function_exists('imagewebp');
if ($adaGd) {
    $g = imagecreatetruecolor(900, 1200);
    imagefill($g, 0, 0, imagecolorallocate($g, 40, 90, 200));
    imagejpeg($g, $akar . '/' . $jalurUji, 90);
    imagedestroy($g);
    $html = foto_talent(['name' => 'Uji', 'photo_path' => $jalurUji], 48, '../');
    cek('src memakai salinan kecil WebP', (bool) preg_match('#<img src="\.\./assets/uploads/kecil/[^"]+-160\.webp"#', $html), $html);
    cek('tautan tetap ke foto asli', strpos($html, 'href="../' . $jalurUji . '"') !== false);
    cek('ukuran gambar ditulis (tidak melompat saat dimuat)', strpos($html, 'width="48" height="48"') !== false);
    $kecil = $akar . '/assets/uploads/kecil/' . pathinfo($namaUji, PATHINFO_FILENAME) . '-160.webp';
    cek('salinan kecil jauh lebih ringan dari asli', is_file($kecil) && filesize($kecil) < filesize($akar . '/' . $jalurUji));
    $besar = foto_talent(['name' => 'Uji', 'photo_path' => $jalurUji], 200, '../');
    cek('tampilan besar (>160 px) tetap memakai foto asli', strpos($besar, '<img src="../' . $jalurUji . '"') !== false);
    @unlink($kecil);
    @unlink($akar . '/' . $jalurUji);
} else {
    $html = foto_talent(['name' => 'Uji', 'photo_path' => 'assets/uploads/tidak-ada.jpg'], 48, '../');
    cek('tanpa GD: tetap tampil memakai jalur asli', strpos($html, 'src="../assets/uploads/tidak-ada.jpg"') !== false);
}
$tanpa = foto_talent(['name' => 'Budi Santoso', 'photo_path' => ''], 48);
cek('tanpa foto: inisial tetap tampil', strpos($tanpa, '>BS</span>') !== false);


echo "G. Halaman admin yang dulu berat\n";
$src = static fn (string $f): string => (string) file_get_contents(dirname(__DIR__) . '/' . $f);
cek('talent aktif tidak lagi mengarah ke alamat ganda sesudah tombol', !str_contains($src('admin/talent-aktif.php'), "redirect('talent-aktif.php' . csrf_alamat_ulang())"));
cek('alamat berekor (PATH_INFO) diarahkan ke alamat bersih', str_contains($src('includes/auth.php'), "\$_SERVER['PATH_INFO']"));
cek('daftar talent di halaman depan admin dibatasi 50 per halaman', str_contains($src('admin/index.php'), 'const ADMIN_TALENT_PER_HAL = 50;'));
cek('talent aktif dibatasi 40 kartu per halaman', str_contains($src('admin/talent-aktif.php'), 'const TALENT_AKTIF_PER_HAL = 40;'));
cek('daftar customer tidak lagi memakai subkueri per baris', !str_contains($src('admin/index.php'), '(SELECT COUNT(*) FROM orders o WHERE o.customer_id = c.id)'));
cek('email login admin dikirim sesudah halaman terbuka', str_contains($src('admin/login.php'), 'kerja_sesudah_respons('));
cek('antrean email di beranda melepas kunci sesi dan paham LiteSpeed', str_contains($src('includes/mailer.php'), 'litespeed_finish_request') && str_contains($src('includes/mailer.php'), 'session_write_close'));
cek('foto rental pacar di admin memakai salinan kecil', substr_count($src('admin/offline-date.php'), 'foto_admin(') === 2);
cek('kunci sesi dilepas untuk halaman admin GET', str_contains($src('includes/auth.php'), 'sesi_lepas_kunci();'));


echo "H. Rapatkan HTML admin\n";
$contoh = "<div>\n        <strong>Nama</strong> <span>(24 th)</span>\n\n\n    </div>\n<textarea name=\"c\">\n   baris satu\n      baris dua</textarea>\n  <pre>\n  a\n    b</pre>\n<script>\n  var x = `\n    tetap`;\n</script>\n   <p>akhir</p>";
$rapat = admin_rapatkan_html($contoh);
cek('indentasi dan baris kosong hilang', strpos($rapat, "<div>\n<strong>Nama</strong> <span>(24 th)</span>\n</div>") !== false, json_encode($rapat));
cek('spasi antarkata tetap ada', strpos($rapat, '</strong> <span>') !== false);
cek('isi textarea utuh', strpos($rapat, "<textarea name=\"c\">\n   baris satu\n      baris dua</textarea>") !== false);
cek('isi pre utuh', strpos($rapat, "<pre>\n  a\n    b</pre>") !== false);
cek('isi script utuh', strpos($rapat, "<script>\n  var x = `\n    tetap`;\n</script>") !== false);
cek('lebih kecil', strlen($rapat) < strlen($contoh));
cek('kosong tetap kosong', admin_rapatkan_html('') === '');
$besar = str_repeat("            <td>\n                <span>isi</span>\n            </td>\n", 2000);
cek('daftar besar menyusut lebih dari 40%', strlen(admin_rapatkan_html($besar)) < 0.6 * strlen($besar));

echo "\nHasil: $lulus lulus, $gagal gagal\n";
ob_end_flush();
exit($gagal ? 1 : 0);
