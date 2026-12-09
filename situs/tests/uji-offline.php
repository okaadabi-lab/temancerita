<?php
/**
 * Uji offline date: pendaftaran khusus talent dengan KTP terverifikasi.
 *
 * Yang dijaga:
 *  - talent yang KTP-nya belum terverifikasi tidak bisa mendaftar, baik lewat
 *    fungsi maupun lewat kiriman formulir sungguhan ke dashboard;
 *  - yang terverifikasi bisa mendaftar dan langsung tampil di Rental Offline,
 *    beranda, profil publik, dan aplikasi;
 *  - verifikasi KTP yang hilang menggugurkan pendaftarannya dan menutup
 *    pemesanan offline saat itu juga;
 *  - pencabutan akses oleh admin tidak bisa ditembus dengan mendaftar ulang.
 *
 * Talent contoh dibuat dengan email @contoh.invalid dan dihapus di akhir,
 * termasuk jejaknya di security_log dan app_settings. Order contoh dibuat di
 * dalam transaksi yang dibatalkan, jadi tidak ada order yang tertinggal.
 *
 * Jalankan dari CLI:  php tests/uji-offline.php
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
require_once __DIR__ . '/../includes/offline.php';
require_once __DIR__ . '/../includes/talent-kontrol.php';
require_once __DIR__ . '/../includes/profil.php';

$lulus = 0;
$gagal = 0;

function cek(string $nama, bool $benar, string $info = ''): void
{
    global $lulus, $gagal;
    if ($benar) { $lulus++; echo '  ok   ' . $nama . "\n"; }
    else { $gagal++; echo '  GAGAL ' . $nama . ' ' . $info . "\n"; }
}

$pdo = temancerita_db();
$setujuSemua = array_fill_keys(array_keys(OFFLINE_ATURAN), '1');

echo "\n== 1. Aturan dasar ==\n";
cek('empat aturan wajib disetujui', count(OFFLINE_ATURAN) === 4);
cek('tanpa data dianggap belum disetujui', offline_status(null)['kode'] === 'belum_disetujui');
cek('belum disetujui tidak bisa daftar walau KTP terverifikasi',
    !offline_status(['is_approved' => 0, 'ktp_status' => 'terverifikasi'])['boleh_daftar']);
foreach (['belum', 'menunggu', 'ditolak'] as $k) {
    $s = offline_status(['is_approved' => 1, 'ktp_status' => $k]);
    cek('KTP ' . $k . ' tidak bisa daftar', $s['kode'] === 'ktp_' . $k && !$s['boleh_daftar']);
}
cek('KTP terverifikasi bisa daftar',
    offline_status(['is_approved' => 1, 'ktp_status' => 'terverifikasi', 'offline_verified' => 0])['boleh_daftar']);
cek('yang dicabut admin tidak bisa daftar walau KTP terverifikasi',
    offline_status(['is_approved' => 1, 'ktp_status' => 'terverifikasi', 'offline_verified' => 2])['kode'] === 'dicabut');
$contohAktif = ['is_approved' => 1, 'ktp_status' => 'terverifikasi', 'offline_verified' => 1, 'offline_available' => 1, 'offline_rate_per_hour' => 150000];
cek('terdaftar, menerima pesanan, bertarif, dan KTP terverifikasi = aktif',
    offline_aktif($contohAktif) && offline_status($contohAktif)['kode'] === 'aktif');
cek('KTP hilang = tidak aktif walau kolom offline masih menyala', !offline_aktif(['ktp_status' => 'menunggu'] + $contohAktif));
cek('dijeda = tidak aktif', !offline_aktif(['offline_available' => 0] + $contohAktif)
    && offline_status(['offline_available' => 0] + $contohAktif)['kode'] === 'jeda');
cek('tanpa tarif = tidak aktif', !offline_aktif(['offline_rate_per_hour' => 0] + $contohAktif));
cek('syarat SQL memuat KTP terverifikasi', strpos(offline_syarat_sql(), "ktp_status = 'terverifikasi'") !== false);
cek('syarat SQL hanya yang terdaftar, bukan yang dicabut', strpos(offline_syarat_sql(), 'offline_verified = 1') !== false);
cek('alias syarat SQL disaring', strpos(offline_syarat_sql("t'; DROP"), 'tDROP.offline_verified') === 0);
cek('tarif dibersihkan dari format rupiah',
    offline_tarif_bersih('Rp150.000') === 150000 && offline_tarif_bersih('') === 0 && offline_tarif_bersih('12345678901') === 0);
cek('batas bawah dan atas tarif dijaga',
    offline_tarif_salah(MIN_OFFLINE_RATE_PER_HOUR - 1) !== null && offline_tarif_salah(OFFLINE_TARIF_MAKS + 1) !== null
    && offline_tarif_salah(150000) === null);
cek('setiap alasan menolak punya kalimatnya sendiri',
    count(array_unique(array_map('offline_pesan_tolak', ['belum_disetujui', 'ktp_belum', 'ktp_menunggu', 'ktp_ditolak', 'dicabut']))) === 5);
cek('alasan pencabutan ikut dibacakan tanpa titik ganda',
    strpos(offline_pesan_tolak('dicabut', 'Ada laporan.'), 'Ada laporan') !== false
    && strpos(offline_pesan_tolak('dicabut', 'Ada laporan.'), '..') === false);

echo "\n== 2. Talent contoh ==\n";
$email = 'uji-offline-' . bin2hex(random_bytes(6)) . '@contoh.invalid';
$sandi = 'sandi-' . bin2hex(random_bytes(6));
$pdo->prepare(
    'INSERT INTO talents (name, email, phone, password_hash, age, gender, city, rate_per_hour, is_approved, is_active, is_verified)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, 1, 1)'
)->execute(['Talent Uji Offline', $email, '0812' . random_int(10000000, 99999999), password_hash($sandi, PASSWORD_DEFAULT), 25, 'P', 'Kota Uji', 50000]);
$id = (int) $pdo->lastInsertId();
cek('talent contoh dibuat', $id > 0);

$baca = static function () use ($pdo, $id): array {
    return offline_baca($pdo, $id) ?? [];
};
$toples = (string) tempnam(sys_get_temp_dir(), 'tc-uji-off');
$panggil = static function (string $jalur, ?array $isi = null) use ($toples): array {
    usleep(150000);
    $ch = curl_init(rtrim(APP_URL, '/') . $jalur);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 25,
        CURLOPT_COOKIEJAR => $toples, CURLOPT_COOKIEFILE => $toples,
    ]);
    if ($isi !== null) {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($isi));
    }
    $badan = (string) curl_exec($ch);
    $kode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ['kode' => $kode, 'badan' => $badan];
};
$token = static function (string $html): string {
    return preg_match('/name="csrf_token" value="([^"]+)"/', $html, $m) ? $m[1] : '';
};
/* Kirim formulir dashboard persis seperti browser: ambil token dari halaman,
   lalu POST. Yang diuji adalah penjagaan server, bukan tampilan. */
$kirim = static function (array $isi) use ($panggil, $token): array {
    $h = $panggil('/dashboard-talent.php');
    return $panggil('/dashboard-talent.php', ['csrf_token' => $token($h['badan'])] + $isi);
};
/* Halaman publik diminta dengan penanda acak supaya tidak pernah dijawab
   salinan lama dari CDN. */
$publik = static function (string $jalur) use ($panggil): string {
    return $panggil($jalur . (strpos($jalur, '?') === false ? '?' : '&') . 'cb=' . bin2hex(random_bytes(4)))['badan'];
};
$api = static function (string $jalur): array {
    usleep(120000);
    $ch = curl_init(rtrim(APP_URL, '/') . '/api/' . ltrim($jalur, '/'));
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_HTTPHEADER => ['Accept: application/json', 'X-TC-App: 1.0.0'],
    ]);
    $json = json_decode((string) curl_exec($ch), true);
    curl_close($ch);
    return is_array($json) ? $json : [];
};
/* Bagian HTML satu kartu Rental Offline, dari penandanya sampai kartu berikutnya. */
$kartuOffline = static function (string $html) use ($id): string {
    $awal = strpos($html, 'id="offline-' . $id . '"');
    if ($awal === false) {
        return '';
    }
    $akhir = strpos($html, 'class="talent-card', $awal + 10);
    return substr($html, $awal, $akhir === false ? 4000 : $akhir - $awal);
};
$pesanOffline = static function () use ($pdo, $id): array {
    $cust = (int) $pdo->query('SELECT id FROM customers ORDER BY id LIMIT 1')->fetchColumn();
    if ($cust <= 0) {
        return ['success' => false, 'errors' => ['tidak ada customer contoh']];
    }
    $pdo->beginTransaction();
    try {
        return create_order($pdo, $cust, $id, 240, 'offline', 'chat');
    } finally {
        $pdo->rollBack();
    }
};

try {
    $r = $panggil('/login-talent.php');
    $r = $panggil('/login-talent.php', ['csrf_token' => $token($r['badan']), 'email' => $email, 'password' => $sandi]);
    cek('masuk sebagai talent contoh', $r['kode'] === 302, 'kode ' . $r['kode']);

    echo "\n== 3. KTP belum terverifikasi: tidak bisa mendaftar ==\n";
    $d = $panggil('/dashboard-talent.php');
    cek('dashboard terbuka', $d['kode'] === 200, 'kode ' . $d['kode']);
    cek('tab Offline Date ada', strpos($d['badan'], 'data-pane="offline"') !== false && strpos($d['badan'], 'id="pane-offline"') !== false);
    cek('kotak terkunci menjelaskan syarat KTP', strpos($d['badan'], 'Butuh KTP terverifikasi') !== false);
    cek('tidak ada formulir daftar sama sekali',
        strpos($d['badan'], 'value="offline_daftar"') === false && strpos($d['badan'], 'name="setuju[') === false);
    cek('ada tombol ke kartu unggah KTP', strpos($d['badan'], 'href="#identitas">Unggah KTP sekarang') !== false);
    cek('kartu identitas tidak ikut terkunci karena kotak offline', strpos($d['badan'], 'class="identitas-kunci"') === false);
    $kirim(['action' => 'offline_daftar', 'offline_rate_per_hour' => '150000', 'setuju' => $setujuSemua]);
    $t = $baca();
    cek('kiriman formulir buatan ditolak server', (int) $t['offline_verified'] === 0 && (int) $t['offline_available'] === 0);
    $h = offline_daftar($pdo, $id, '150000', $setujuSemua);
    cek('fungsi daftar menolak dengan alasan KTP', !$h['ok'] && strpos($h['pesan'], 'KTP') !== false, $h['pesan']);
    cek('order offline ditolak', empty($pesanOffline()['success']));

    ktp_ajukan($pdo, $id, 'berkas-uji-offline.jpg');
    $h = offline_daftar($pdo, $id, '150000', $setujuSemua);
    cek('KTP menunggu diperiksa: tetap ditolak', !$h['ok'] && offline_status($baca())['kode'] === 'ktp_menunggu', $h['pesan']);
    $d = $panggil('/dashboard-talent.php');
    cek('dashboard menjelaskan KTP sedang diperiksa', strpos($d['badan'], 'KTP kamu sedang diperiksa') !== false);

    echo "\n== 4. KTP terverifikasi: pendaftaran terbuka ==\n";
    ktp_putuskan($pdo, $id, true, '', 'uji-offline');
    cek('status jadi bisa mendaftar', offline_status($baca())['kode'] === 'bisa_daftar');
    $d = $panggil('/dashboard-talent.php');
    cek('formulir daftar muncul', strpos($d['badan'], 'value="offline_daftar"') !== false);
    cek('keempat aturan tampil sebagai centang wajib', substr_count($d['badan'], 'name="setuju[') === count(OFFLINE_ATURAN));
    cek('tab diberi penanda Baru selama bulan pertama',
        strpos($d['badan'], 'data-pane="offline">Offline Date<span class="pil">Baru</span>') !== false || time() >= strtotime('2026-11-01'));
    cek('langkah mendaftar muncul di daftar yang perlu dilakukan',
        strpos($d['badan'], 'Pendaftarannya sudah dibuka dan KTP kamu sudah terverifikasi.') !== false);
    cek('kepala dashboard menandai KTP terverifikasi', strpos($d['badan'], 'KTP terverifikasi</span>') !== false);

    $kurang = $setujuSemua;
    array_pop($kurang);
    $kirim(['action' => 'offline_daftar', 'offline_rate_per_hour' => '150000', 'setuju' => $kurang]);
    cek('aturan yang tidak dicentang semua ditolak', (int) $baca()['offline_verified'] === 0);
    $kirim(['action' => 'offline_daftar', 'offline_rate_per_hour' => '20000', 'setuju' => $setujuSemua]);
    cek('tarif di bawah minimum ditolak', (int) $baca()['offline_verified'] === 0);
    $kirim(['action' => 'offline_daftar', 'offline_rate_per_hour' => 'Rp175.000', 'setuju' => $setujuSemua]);
    $t = $baca();
    cek('pendaftaran lewat dashboard berhasil', (int) $t['offline_verified'] === 1 && (int) $t['offline_available'] === 1,
        json_encode([$t['offline_verified'] ?? null, $t['offline_available'] ?? null]));
    cek('tarif tersimpan bersih', (int) $t['offline_rate_per_hour'] === 175000, (string) ($t['offline_rate_per_hour'] ?? ''));
    cek('jenis pendaftaran ikut jadi both', ($t['applied_service'] ?? '') === 'both');
    cek('pendaftaran tercatat di security_log',
        (int) $pdo->query("SELECT COUNT(*) FROM security_log WHERE jenis = 'offline_daftar' AND identitas LIKE 'talent#" . $id . " %'")->fetchColumn() === 1);
    $d = $panggil('/dashboard-talent.php');
    cek('dashboard menampilkan status menerima pesanan',
        strpos($d['badan'], 'Menerima pesanan') !== false && strpos($d['badan'], 'value="update_offline"') !== false);
    cek('penanda Baru hilang setelah terdaftar', strpos($d['badan'], 'data-pane="offline">Offline Date<span class="pil">Baru</span>') === false);
    cek('mendaftar dua kali ditolak', !offline_daftar($pdo, $id, '150000', $setujuSemua)['ok']);

    echo "\n== 5. Tampil di situs dan aplikasi ==\n";
    $kartu = $kartuOffline($publik('/rental-offline.php'));
    cek('kartu talent muncul di Rental Offline', $kartu !== '');
    cek('kartunya berlencana KTP', strpos($kartu, 'lencana-verif') !== false);
    cek('tarif offline tampil di kartunya', strpos($kartu, format_rupiah(175000)) !== false);
    cek('kartu beranda ditandai bisa offline', (bool) preg_match('~id="talent-' . $id . '"[^>]*data-offline="1"~', $publik('/')));
    /* Diminta di alamat kanonisnya; /talent/{id} tanpa nama dialihkan 301. */
    cek('profil publik menautkan ke Rental Offline',
        strpos($publik(talent_jalur_profil($baca())), 'rental-offline.php#offline-' . $id) !== false);
    $det = $api('talent/' . $id);
    cek('aplikasi: detail talent menandai offline aktif',
        ($det['data']['talent']['offline_terverifikasi'] ?? null) === true && (int) ($det['data']['talent']['tarif_offline'] ?? 0) === 175000);
    cek('aplikasi: lencana terverifikasi berasal dari KTP', ($det['data']['talent']['terverifikasi'] ?? null) === true);
    $daftarApi = $api('talent?offline=1&batas=50');
    $idApi = array_map(static fn ($x) => (int) ($x['id'] ?? 0), $daftarApi['data']['talent'] ?? []);
    cek('aplikasi: saringan offline memuat talent contoh', in_array($id, $idApi, true));
    cek('aplikasi: saringan offline hanya berisi yang aktif offline',
        !array_filter($daftarApi['data']['talent'] ?? [], static fn ($x) => empty($x['offline'])));
    $o = $pesanOffline();
    cek('order offline diterima selama aktif', !empty($o['success']), implode('; ', $o['errors'] ?? []));

    echo "\n== 6. Jeda dan buka lagi ==\n";
    $kirim(['action' => 'update_offline', 'offline_rate_per_hour' => '175000']);
    $t = $baca();
    cek('jeda lewat dashboard', (int) $t['offline_available'] === 0 && (int) $t['offline_verified'] === 1);
    cek('yang dijeda hilang dari Rental Offline', $kartuOffline($publik('/rental-offline.php')) === '');
    cek('order offline ditolak selama jeda', empty($pesanOffline()['success']));
    $kirim(['action' => 'update_offline', 'offline_available' => '1', 'offline_rate_per_hour' => '10']);
    cek('buka lagi dengan tarif tidak sah ditolak', (int) $baca()['offline_available'] === 0);
    $kirim(['action' => 'update_offline', 'offline_available' => '1', 'offline_rate_per_hour' => '160000']);
    cek('buka lagi dengan tarif baru', offline_aktif($baca()) && (int) $baca()['offline_rate_per_hour'] === 160000);

    echo "\n== 7. Verifikasi KTP hilang ==\n";
    ktp_cabut($pdo, $id, 'Uji pencabutan KTP.', 'uji-offline');
    $t = $baca();
    cek('pendaftaran offline gugur', (int) $t['offline_verified'] === 0 && (int) $t['offline_available'] === 0);
    cek('hilang dari Rental Offline', $kartuOffline($publik('/rental-offline.php')) === '');
    cek('order offline ditolak', empty($pesanOffline()['success']));
    ktp_putuskan($pdo, $id, true, '', 'uji-offline');
    cek('setelah terverifikasi lagi harus mendaftar ulang', offline_status($baca())['kode'] === 'bisa_daftar');

    /* Lapis kedua: kalaupun kolom offline menyala tanpa lewat fungsi (misalnya
       diubah langsung di database), status KTP tetap diperiksa di setiap
       tempat yang menampilkan atau menerima pesanan. */
    $pdo->prepare("UPDATE talents SET offline_verified = 1, offline_available = 1, ktp_status = 'menunggu' WHERE id = ?")->execute([$id]);
    cek('kolom offline yang dinyalakan paksa tetap tertahan syarat KTP',
        $kartuOffline($publik('/rental-offline.php')) === '' && !offline_aktif($baca()) && empty($pesanOffline()['success']));
    $pdo->prepare("UPDATE talents SET ktp_status = 'terverifikasi' WHERE id = ?")->execute([$id]);
    cek('begitu KTP terverifikasi lagi, kembali tampil', offline_aktif($baca()) && $kartuOffline($publik('/rental-offline.php')) !== '');

    echo "\n== 8. Pencabutan akses oleh admin ==\n";
    $h = talent_kontrol($pdo, 'offline_cabut', $id, ['alasan' => '   '], 'uji-offline');
    cek('mencabut tanpa alasan ditolak', $h['ok'] === false && offline_aktif($baca()));
    $h = talent_kontrol($pdo, 'offline_cabut', $id, ['alasan' => 'Laporan customer sedang diperiksa'], 'uji-offline');
    $t = $baca();
    cek('pencabutan berhasil', $h['ok'] === true, $h['pesan']);
    cek('status jadi dicabut dan pesanan tertutup', (int) $t['offline_verified'] === 2 && (int) $t['offline_available'] === 0);
    cek('alasan dan pencabutnya tersimpan',
        (offline_info_cabut($pdo, $id)['alasan'] ?? '') === 'Laporan customer sedang diperiksa'
        && (offline_info_cabut($pdo, $id)['oleh'] ?? '') === 'uji-offline');
    cek('hilang dari Rental Offline', $kartuOffline($publik('/rental-offline.php')) === '');
    $kirim(['action' => 'offline_daftar', 'offline_rate_per_hour' => '150000', 'setuju' => $setujuSemua]);
    cek('daftar ulang lewat dashboard ditolak', (int) $baca()['offline_verified'] === 2);
    $d = $panggil('/dashboard-talent.php');
    cek('talent membaca alasannya di dashboard',
        strpos($d['badan'], 'Laporan customer sedang diperiksa') !== false && strpos($d['badan'], 'Akses offline date dinonaktifkan') !== false);
    cek('dashboard menyediakan jalur ke admin lewat WhatsApp',
        strpos($d['badan'], rawurlencode('Saya mau menanyakan akses offline date saya.')) !== false);
    ktp_cabut($pdo, $id, 'Uji.', 'uji-offline');
    cek('pencabutan KTP tidak menghapus pencabutan offline', (int) $baca()['offline_verified'] === 2);
    ktp_putuskan($pdo, $id, true, '', 'uji-offline');
    cek('KTP terverifikasi lagi tetap tidak membuka yang dicabut', offline_status($baca())['kode'] === 'dicabut');
    $h = talent_kontrol($pdo, 'offline_cabut', $id, ['alasan' => 'lagi'], 'uji-offline');
    cek('mencabut dua kali ditolak dengan sopan', $h['ok'] === false);
    $h = talent_kontrol($pdo, 'offline_pulihkan', $id, [], 'uji-offline');
    cek('akses dipulihkan', $h['ok'] === true && (int) $baca()['offline_verified'] === 0 && offline_info_cabut($pdo, $id) === null, $h['pesan']);
    cek('memulihkan dua kali ditolak', talent_kontrol($pdo, 'offline_pulihkan', $id, [], 'uji-offline')['ok'] === false);
    cek('setelah dipulihkan bisa mendaftar lagi', offline_status($baca())['boleh_daftar']);

    echo "\n== 9. Keluar sendiri ==\n";
    cek('mendaftar lagi', offline_daftar($pdo, $id, '150000', $setujuSemua)['ok']);
    $kirim(['action' => 'offline_keluar']);
    $t = $baca();
    cek('keluar lewat dashboard', (int) $t['offline_verified'] === 0 && (int) $t['offline_available'] === 0);
    cek('keluar dua kali ditolak', offline_keluar($pdo, $id)['ok'] === false);

    echo "\n== 10. Isi berkas ==\n";
    $isi = static fn (string $p): string => (string) file_get_contents(__DIR__ . '/../' . $p);
    cek('Rental Offline memakai syarat bersama', strpos($isi('rental-offline.php'), 'offline_syarat_sql()') !== false);
    cek('Rental Offline tidak lagi memakai verifikasi email', strpos($isi('rental-offline.php'), 'is_verified = 1') === false);
    cek('pemesanan memakai offline_aktif', strpos($isi('includes/orders.php'), 'offline_aktif($talent)') !== false);
    cek('pemesanan menolak talent yang diarsipkan', strpos($isi('includes/orders.php'), 'AND arsip_pada IS NULL') !== false);
    cek('beranda memakai offline_aktif', strpos($isi('index.php'), 'offline_aktif($t)') !== false);
    cek('profil publik memakai offline_aktif', strpos($isi('talent.php'), 'offline_aktif($t)') !== false);
    cek('aplikasi memakai syarat bersama',
        strpos($isi('api/rute-customer.php'), 'offline_syarat_sql()') !== false && strpos($isi('api/rute-customer.php'), 'offline_aktif($t)') !== false);
    cek('aplikasi tidak lagi menyebut verifikasi email sebagai terverifikasi', strpos($isi('api/rute-customer.php'), "'is_verified = 1'") === false);
    cek('ulasan di aplikasi disamarkan', strpos($isi('api/rute-customer.php'), 'ulasan_samarkan_nama(') !== false);
    cek('ketiga jalan hilangnya verifikasi KTP menggugurkan offline',
        substr_count($isi('includes/identitas.php'), 'ktp_gugurkan_offline($pdo, $talentId);') === 3);
    cek('tombol verifikasi offline manual sudah dilepas dari admin', strpos($isi('admin/index.php'), 'value="toggle_offline_verified"') === false);
    cek('dashboard memeriksa syarat lewat fungsi bersama, bukan tampilan',
        strpos($isi('dashboard-talent.php'), 'offline_daftar($pdo, (int) $talent[\'id\']') !== false);
} finally {
    echo "\n== 11. Bersih-bersih ==\n";
    @unlink($toples);
    $pdo->prepare('DELETE FROM login_attempts WHERE identifier = ?')->execute(['talent:' . $email]);
    $pdo->prepare('DELETE FROM security_log WHERE identitas LIKE ? OR identitas IN (?, ?)')
        ->execute(['talent#' . $id . ' %', 'Talent Uji Offline', $email]);
    $pdo->prepare('DELETE FROM app_settings WHERE setting_key = ?')->execute(['offline_cabut_' . $id]);
    $pdo->prepare('DELETE FROM ktp_akses_log WHERE talent_id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM talents WHERE id = ?')->execute([$id]);
    cek('talent contoh dihapus', (int) $pdo->query('SELECT COUNT(*) FROM talents WHERE id = ' . $id)->fetchColumn() === 0);
    cek('tidak ada jejak yang tertinggal',
        (int) $pdo->query("SELECT COUNT(*) FROM security_log WHERE identitas LIKE 'talent#" . $id . " %'")->fetchColumn() === 0
        && offline_info_cabut($pdo, $id) === null);
}

echo "\nHasil: " . $lulus . ' lulus, ' . $gagal . " gagal\n";
if (PHP_SAPI === 'cli') { exit($gagal > 0 ? 1 : 0); }
