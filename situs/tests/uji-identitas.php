<?php
/**
 * Uji verifikasi identitas talent lewat KTP.
 *
 * Yang paling dijaga di sini bukan fiturnya, melainkan kerahasiaan berkasnya.
 * KTP adalah data pribadi, jadi uji ini memastikan foldernya benar-benar
 * tertutup dari luar dan penyalur gambarnya menolak siapa pun yang bukan admin.
 *
 * Jalankan dari CLI:  php tests/uji-identitas.php
 */
if (PHP_SAPI !== 'cli' && !defined('TC_UJI_HTTP')) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/identitas.php';

$lulus = 0;
$gagal = 0;

function cek(string $nama, bool $benar, string $info = ''): void
{
    global $lulus, $gagal;
    if ($benar) { $lulus++; echo '  ok   ' . $nama . "\n"; }
    else { $gagal++; echo '  GAGAL ' . $nama . ' ' . $info . "\n"; }
}

function ambil(string $jalur, bool $ikut = false): array
{
    static $simpan = [];
    $kunci = $jalur . ($ikut ? '|ikut' : '');
    if (isset($simpan[$kunci])) { return $simpan[$kunci]; }
    usleep(200000);
    $ch = curl_init(rtrim(APP_URL, '/') . $jalur);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => $ikut,
        CURLOPT_HEADER => true,
        CURLOPT_TIMEOUT => 20,
    ]);
    $mentah = (string) curl_exec($ch);
    $kode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $uk = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);
    $simpan[$kunci] = ['kode' => $kode, 'kepala' => substr($mentah, 0, $uk), 'badan' => substr($mentah, $uk)];
    return $simpan[$kunci];
}

$pdo = temancerita_db();

echo "\n== Berkas KTP tidak boleh bisa dibuka dari luar ==\n";
cek('folder berkas-identitas ada', is_dir(KTP_DIR));
cek('folder punya .htaccess', is_file(rtrim(KTP_DIR, '/') . '/.htaccess'));
$ht = (string) @file_get_contents(rtrim(KTP_DIR, '/') . '/.htaccess');
cek('.htaccess menolak semua akses', strpos($ht, 'Require all denied') !== false);
cek('.htaccess mematikan daftar isi folder', strpos($ht, 'Options -Indexes') !== false);
cek('.htaccess mematikan eksekusi PHP', strpos($ht, 'engine off') !== false);
foreach (['/berkas-identitas/', '/berkas-identitas/.htaccess', '/berkas-identitas/coba.jpg'] as $j) {
    $r = ambil($j);
    cek('ditolak dari luar: ' . $j, $r['kode'] === 403, 'kode ' . $r['kode']);
}
cek('KTP_DIR tidak berada di dalam assets/uploads', strpos(realpath(KTP_DIR) ?: KTP_DIR, 'uploads') === false);

echo "\n== Penyalur gambar hanya untuk admin ==\n";
$r = ambil('/admin/lihat-ktp.php?t=1');
cek('lihat-ktp.php menolak yang belum login', $r['kode'] === 302, 'kode ' . $r['kode']);
cek('dialihkan ke halaman masuk admin', stripos($r['kepala'], 'login') !== false);
$r = ambil('/admin/verifikasi-identitas.php');
cek('halaman verifikasi menolak yang belum login', $r['kode'] === 302, 'kode ' . $r['kode']);

echo "\n== Aturan status ==\n";
cek('status tak dikenal dianggap belum', ktp_status(['ktp_status' => 'ngawur']) === KTP_BELUM);
cek('null aman', ktp_status(null) === KTP_BELUM && ktp_terverifikasi(null) === false);
cek('hanya terverifikasi yang dianggap terverifikasi', ktp_terverifikasi(['ktp_status' => KTP_TERVERIFIKASI]) === true
    && ktp_terverifikasi(['ktp_status' => KTP_MENUNGGU]) === false
    && ktp_terverifikasi(['ktp_status' => KTP_DITOLAK]) === false);
cek('lencana kosong kalau belum terverifikasi', ktp_lencana(['ktp_status' => KTP_MENUNGGU]) === '');
cek('lencana berisi kalau sudah terverifikasi', strpos(ktp_lencana(['ktp_status' => KTP_TERVERIFIKASI]), 'Terverifikasi') !== false);
cek('semua label ada', ktp_label(KTP_BELUM) !== '' && ktp_label(KTP_MENUNGGU) !== '' && ktp_label(KTP_TERVERIFIKASI) !== '' && ktp_label(KTP_DITOLAK) !== '');

echo "\n== Alur keputusan admin ==\n";
$emailUji = 'uji-ktp-' . bin2hex(random_bytes(6)) . '@contoh.invalid';
$pdo->prepare(
    'INSERT INTO talents (name, email, phone, password_hash, age, gender, city, rate_per_hour, is_approved, is_active, is_verified)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, 1, 1)'
)->execute(['Talent Uji KTP', $emailUji, '081200000009', password_hash(bin2hex(random_bytes(8)), PASSWORD_DEFAULT), 24, 'P', 'Kota Uji', 50000]);
$talentId = (int) $pdo->lastInsertId();
cek('talent contoh dibuat', $talentId > 0);

try {
    $baca = function () use ($pdo, $talentId) {
        $s = $pdo->prepare('SELECT * FROM talents WHERE id = ?');
        $s->execute([$talentId]);
        return $s->fetch(PDO::FETCH_ASSOC);
    };

    cek('talent baru berstatus belum', ktp_status($baca()) === KTP_BELUM);
    $u = ktp_putuskan($pdo, $talentId, true, '', 'uji-admin');
    cek('tidak bisa diverifikasi sebelum mengunggah', $u['ok'] === false, (string) ($u['error'] ?? ''));

    ktp_ajukan($pdo, $talentId, 'berkas-palsu-uji.jpg');
    $t = $baca();
    cek('setelah mengajukan, status jadi menunggu', ktp_status($t) === KTP_MENUNGGU);
    cek('waktu unggah tercatat', !empty($t['ktp_diunggah']));

    $u = ktp_putuskan($pdo, $talentId, false, '   ', 'uji-admin');
    cek('menolak tanpa alasan ditolak sistem', $u['ok'] === false);
    $u = ktp_putuskan($pdo, $talentId, false, 'Fotonya buram, tulisannya tidak terbaca.', 'uji-admin');
    $t = $baca();
    cek('penolakan dengan alasan diterima', $u['ok'] === true && ktp_status($t) === KTP_DITOLAK);
    cek('alasan tersimpan', strpos((string) $t['ktp_alasan'], 'buram') !== false);
    cek('nama pemeriksa tercatat', (string) $t['ktp_oleh'] === 'uji-admin');
    cek('yang ditolak tidak dapat lencana', ktp_lencana($t) === '');

    $u = ktp_putuskan($pdo, $talentId, true, '', 'uji-admin');
    $t = $baca();
    cek('yang ditolak boleh diterima setelah unggah ulang', $u['ok'] === true && ktp_status($t) === KTP_TERVERIFIKASI);
    cek('alasan dibersihkan saat diterima', $t['ktp_alasan'] === null);
    cek('yang terverifikasi dapat lencana', strpos(ktp_lencana($t), 'Terverifikasi') !== false);

    echo "\n== Lencana dan saringan di beranda ==\n";
    $r = ambil('/?cb=' . time(), true);
    cek('beranda terbuka', $r['kode'] === 200, 'kode ' . $r['kode']);
    cek('tombol saringan terverifikasi ada', strpos($r['badan'], 'class="verif-tab"') !== false);
    cek('baris saringan lama sudah dibuang', strpos($r['badan'], 'verifTabs') === false);
    /* Yang dijaga di sini: saklar terverifikasi bukan salah satu pilihan gender,
       melainkan tambahan yang bisa digabung. Kalau dia jadi pilihan, memilih
       terverifikasi ikut mematikan pilihan gender dan orang harus memilih ulang.

       Dulu diperiksa dari jumlah tombol bertulisan "Semua Talent". Waktu tiap
       baris saringan diberi label sendiri, tulisan tombolnya dipendekkan jadi
       "Semua" saja dan pemeriksaan itu merah padahal tidak ada yang rusak.
       Sekarang yang diperiksa strukturnya, bukan tulisannya. */
    $posGender = strpos($r['badan'], 'id="genderTabs"');
    $blokGender = $posGender === false
        ? ''
        : substr($r['badan'], $posGender, (int) strpos($r['badan'], '</div>', $posGender) - $posGender);
    cek('deretan gender ketemu', $blokGender !== '');
    cek('hanya ada satu tombol pelepas saringan di baris gender',
        substr_count($blokGender, 'data-gender="all"') === 1,
        'ada ' . substr_count($blokGender, 'data-gender="all"'));
    cek('saklar terverifikasi bukan salah satu pilihan gender',
        strpos($blokGender, 'class="verif-tab"') !== false
        && preg_match('/class="verif-tab"[^>]*data-gender=/', $blokGender) === 0);
    cek('saringan terverifikasi menempel di baris gender', preg_match('~id="genderTabs"(?:(?!</div>).)*verif-tab~s', $r['badan']) === 1);
    cek('nama talent dibungkus span sendiri', strpos($r['badan'], 'class="talent-nama"') !== false);
    cek('tombol hanya terverifikasi ada', strpos($r['badan'], 'data-verif="1"') !== false);
    cek('talent contoh tampil dengan penanda terverifikasi', strpos($r['badan'], 'talent-' . $talentId) !== false);
    cek('lencana muncul di beranda', strpos($r['badan'], 'lencana-verif') !== false);

    ktp_cabut($pdo, $talentId, 'Uji pencabutan.', 'uji-admin');
    $t = $baca();
    cek('verifikasi bisa dicabut', ktp_status($t) === KTP_DITOLAK && ktp_lencana($t) === '');

    echo "\n== Jejak akses tercatat ==\n";
    $sebelum = (int) $pdo->query('SELECT COUNT(*) FROM ktp_akses_log')->fetchColumn();
    ktp_catat_akses($pdo, $talentId, 'uji-admin', 'lihat');
    $sesudah = (int) $pdo->query('SELECT COUNT(*) FROM ktp_akses_log')->fetchColumn();
    cek('pencatatan akses benar-benar masuk tabel', $sesudah === $sebelum + 1, $sebelum . ' -> ' . $sesudah);
    $baris = $pdo->query('SELECT * FROM ktp_akses_log ORDER BY id DESC LIMIT 1')->fetch(PDO::FETCH_ASSOC);
    cek('jejak memuat siapa, siapa yang dilihat, dan aksinya', (int) $baris['talent_id'] === $talentId && $baris['admin_nama'] === 'uji-admin' && $baris['aksi'] === 'lihat');
    $pdo->prepare('DELETE FROM ktp_akses_log WHERE talent_id = ?')->execute([$talentId]);

    echo "\n== Isi berkas ==\n";
    $dash = (string) file_get_contents(__DIR__ . '/../dashboard-talent.php');
    $idx = (string) file_get_contents(__DIR__ . '/../index.php');
    $adm = (string) file_get_contents(__DIR__ . '/../admin/verifikasi-identitas.php');
    cek('dashboard talent punya kartu unggah', strpos($dash, 'id="identitas"') !== false && strpos($dash, "value=\"unggah_ktp\"") !== false);
    cek('formulir unggah memakai multipart', strpos($dash, 'enctype="multipart/form-data" class="identitas-form"') !== false);
    /* Sejak beranda dirombak (24 Sep 2026) kartunya memakai lencana centang
       kecil di atas foto, bukan lencana bertulisan. Yang dijaga: status
       terverifikasinya tetap dibaca lewat fungsi identitas bersama, bukan
       dibaca langsung dari kolom. */
    cek('beranda menentukan lencana lewat ktp_terverifikasi', strpos($idx, 'ktp_terverifikasi($t)') !== false && strpos($idx, 'kf-verif') !== false);
    cek('admin memakai penyalur gambar, bukan alamat langsung', strpos($adm, 'lihat-ktp.php?t=') !== false && strpos($adm, 'berkas-identitas/') === false);
    cek('verifikasi tidak menyentuh is_approved', strpos($adm, 'is_approved =') === false);

    echo "\n== Terkunci sampai akunnya disetujui ==\n";
    cek('server menolak unggahan dari akun yang belum disetujui', strpos($dash, "if ((int) \$talent['is_approved'] !== 1) {") !== false);
    cek('penolakannya sebelum berkas diproses', strpos($dash, "if ((int) \$talent['is_approved'] !== 1) {") < strpos($dash, "ktp_simpan_unggahan('ktp'"));
    cek('ada kotak terkunci di tampilan', strpos($dash, 'identitas-kunci') !== false);
    cek('formulir unggah hanya untuk yang disetujui', strpos($dash, '<?php if (!$disetujui): ?>' . "\n" . '                <?php /* Belum disetujui: tidak ada formulir sama sekali. */ ?>') !== false);

    /* Buktikan lewat HTTP: talent yang belum disetujui tidak melihat formulirnya,
       yang sudah disetujui melihatnya. Dipakai satu talent yang sama supaya yang
       diuji benar-benar pengaruh is_approved, bukan perbedaan lain. */
    $sandiUji = 'sandi-' . bin2hex(random_bytes(5));
    $pdo->prepare('UPDATE talents SET password_hash = ?, is_approved = 0, ktp_status = ?, ktp_berkas = NULL WHERE id = ?')
        ->execute([password_hash($sandiUji, PASSWORD_DEFAULT), KTP_BELUM, $talentId]);

    $toples = tempnam(sys_get_temp_dir(), 'tc-uji-ktp');
    $panggil = function (string $jalur, ?array $isi = null) use ($toples): array {
        $ch = curl_init(rtrim(APP_URL, '/') . $jalur);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 20,
            CURLOPT_COOKIEJAR => $toples, CURLOPT_COOKIEFILE => $toples,
        ]);
        if ($isi !== null) { curl_setopt($ch, CURLOPT_POST, true); curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($isi)); }
        $badan = (string) curl_exec($ch);
        $kode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return ['kode' => $kode, 'badan' => $badan];
    };

    $r = $panggil('/login-talent.php');
    preg_match('/name="csrf_token" value="([^"]+)"/', $r['badan'], $m);
    $r = $panggil('/login-talent.php', ['csrf_token' => $m[1] ?? '', 'email' => $emailUji, 'password' => $sandiUji]);
    cek('masuk sebagai talent contoh', $r['kode'] === 302, 'kode ' . $r['kode']);

    $r = $panggil('/dashboard-talent.php');
    cek('belum disetujui: kartu identitas tetap terlihat', strpos($r['badan'], 'id="identitas"') !== false);
    cek('belum disetujui: kotak terkunci tampil', strpos($r['badan'], 'class="identitas-kunci"') !== false);
    cek('belum disetujui: alasan terkuncinya dijelaskan', strpos($r['badan'], 'Terbuka setelah akunmu disetujui') !== false);
    cek('belum disetujui: tidak ada kolom unggah berkas', strpos($r['badan'], 'name="ktp"') === false);
    cek('belum disetujui: kiriman unggah ditolak server', (function () use ($panggil, $pdo, $talentId) {
        $h = $panggil('/dashboard-talent.php');
        preg_match('/name="csrf_token" value="([^"]+)"/', $h['badan'], $mm);
        $panggil('/dashboard-talent.php', ['csrf_token' => $mm[1] ?? '', 'action' => 'unggah_ktp']);
        $s = $pdo->prepare('SELECT ktp_status FROM talents WHERE id = ?');
        $s->execute([$talentId]);
        return (string) $s->fetchColumn() === KTP_BELUM;
    })());

    $pdo->prepare('UPDATE talents SET is_approved = 1 WHERE id = ?')->execute([$talentId]);
    $r = $panggil('/dashboard-talent.php');
    cek('sudah disetujui: kolom unggah berkas muncul', strpos($r['badan'], 'name="ktp"') !== false);
    cek('sudah disetujui: kotak terkunci hilang', strpos($r['badan'], 'class="identitas-kunci"') === false);
    @unlink($toples);
    $pdo->prepare('DELETE FROM login_attempts WHERE identifier = ?')->execute(['talent:' . $emailUji]);
} finally {
    $pdo->prepare('DELETE FROM ktp_akses_log WHERE talent_id = ?')->execute([$talentId]);
    $pdo->prepare('DELETE FROM talents WHERE id = ?')->execute([$talentId]);
    $sisa = (int) $pdo->query('SELECT COUNT(*) FROM talents WHERE id = ' . $talentId)->fetchColumn();
    cek('talent contoh dihapus', $sisa === 0);
}

echo "\nHasil: " . $lulus . ' lulus, ' . $gagal . " gagal\n";
if (PHP_SAPI === 'cli') { exit($gagal > 0 ? 1 : 0); }
