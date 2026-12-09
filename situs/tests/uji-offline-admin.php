<?php
/**
 * Uji halaman admin Offline Date (admin/offline-date.php) dan datanya
 * (includes/offline-admin.php).
 *
 * Tiga lapis:
 *   1. Fungsi murni dengan data buatan: keadaan talent, hitungan ringkas,
 *      format riwayat, pesan ajakan, isi Excel.
 *   2. Database: talent contoh (akun uji, email @contoh.invalid) didaftarkan
 *      lewat fungsi sungguhan offline_daftar(), dijeda, diliburkan, dicabut,
 *      digugurkan lewat pencabutan KTP, lalu dibaca balik.
 *   3. Tampilan: halaman dirender di dalam proses ini dengan sesi admin
 *      sementara. Sengaja tidak lewat login HTTP, karena login admin yang
 *      berhasil mengirim email pemberitahuan ke pemilik.
 *
 * Isi halaman tidak pernah dicetak, hanya hasil pemeriksaannya, karena
 * halaman admin memuat data pribadi talent. Semua data contoh dihapus lagi.
 *
 * Jalankan dari CLI: php tests/uji-offline-admin.php
 */
if (PHP_SAPI !== 'cli' && !defined('TC_UJI_HTTP')) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/orders.php';
require_once __DIR__ . '/../includes/offline.php';
require_once __DIR__ . '/../includes/talent-kontrol.php';
require_once __DIR__ . '/../includes/offline-admin.php';
require_once __DIR__ . '/../includes/xlsx.php';

$lulus = 0;
$gagal = 0;
$laporan = [];

function cek(string $nama, bool $benar, string $info = ''): void
{
    global $lulus, $gagal, $laporan;
    if ($benar) { $lulus++; $laporan[] = '  ok     ' . $nama; }
    else { $gagal++; $laporan[] = '  GAGAL  ' . $nama . ($info !== '' ? '  [' . $info . ']' : ''); }
}

function bagian(string $judul): void
{
    global $laporan;
    $laporan[] = '';
    $laporan[] = '-- ' . $judul;
}

/** Render satu halaman di dalam proses ini, kumpulkan keluaran dan galatnya. */
function render_halaman(string $berkas, array $get = []): array
{
    $galat = [];
    set_error_handler(static function (int $no, string $pesan, string $file, int $baris) use (&$galat): bool {
        $galat[] = basename($file) . ':' . $baris . ' ' . $pesan;
        return true;
    });
    $getLama = $_GET;
    $_GET = $get;
    $_SERVER['REQUEST_METHOD'] = 'GET';
    ob_start();
    try {
        (static function (string $berkas): void {
            include $berkas;
        })($berkas);
    } catch (Throwable $e) {
        $galat[] = get_class($e) . ': ' . $e->getMessage() . ' @' . basename($e->getFile()) . ':' . $e->getLine();
    } finally {
        $html = (string) ob_get_clean();
        restore_error_handler();
        $_GET = $getLama;
    }
    return ['html' => $html, 'galat' => $galat];
}

/** Potongan HTML kartu talent tertentu di tab Terdaftar atau Dicabut. */
function kartu_talent(string $html, int $id): string
{
    $awal = strpos($html, 'id="talent-' . $id . '"');
    if ($awal === false) {
        return '';
    }
    $akhir = strpos($html, '<div class="kartu', $awal + 10);
    return substr($html, $awal, ($akhir === false ? strlen($html) : $akhir) - $awal);
}

/** Baris tabel yang memuat tautan profil talent tertentu. */
function baris_tabel(string $html, int $id): string
{
    $awal = strpos($html, 'href="/talent/' . $id . '"');
    if ($awal === false) {
        return '';
    }
    $mulai = strrpos(substr($html, 0, $awal), '<tr>');
    $akhir = strpos($html, '</tr>', $awal);
    return substr($html, (int) $mulai, ($akhir === false ? strlen($html) : $akhir) - (int) $mulai);
}

$tanpaGaris = static fn (string $s): bool => strpos($s, "\u{2014}") === false && strpos($s, "\u{2013}") === false && strpos($s, '--') === false;

/* ═════════════════════════════════════════════════════════════════════════
   1. Fungsi murni
   ═════════════════════════════════════════════════════════════════════════ */
bagian('Penanda dan catatan security_log');
cek('nomor talent dibaca dari penanda', offline_admin_id_dari_penanda('talent#123 Sari Dewi') === 123);
cek('penanda tanpa nama tetap terbaca', offline_admin_id_dari_penanda('talent#45') === 45 && offline_admin_id_dari_penanda('talent#45 ') === 45);
cek('penanda yang bukan talent bernilai 0', offline_admin_id_dari_penanda('admin') === 0 && offline_admin_id_dari_penanda('talent#12x Nama') === 0 && offline_admin_id_dari_penanda('') === 0);
cek('nama dibaca dari penanda', offline_admin_nama_dari_penanda('talent#9 Ayu Lestari') === 'Ayu Lestari' && offline_admin_nama_dari_penanda('talent#9') === '');
cek('jumlah aturan disetujui terbaca', offline_admin_aturan_disetujui('tarif 150000 per jam, setuju 4 aturan') === 4);
cek('catatan tanpa jumlah aturan bernilai null', offline_admin_aturan_disetujui('lain') === null);

bagian('Keadaan talent');
$dasar = [
    'id' => 1, 'is_approved' => 1, 'is_active' => 1, 'arsip_pada' => null, 'akun_uji' => 0,
    'ktp_status' => KTP_TERVERIFIKASI, 'offline_verified' => OFFLINE_TERDAFTAR, 'offline_available' => 1,
    'offline_rate_per_hour' => 150000,
];
$kode = static fn (array $ubah): string => offline_admin_keadaan(array_merge($dasar, $ubah))['kode'];
cek('semua syarat terpenuhi berarti tampil', $kode([]) === 'tampil' && offline_admin_keadaan($dasar)['tampil'] === true);
cek('akses dicabut', $kode(['offline_verified' => OFFLINE_DICABUT]) === 'dicabut');
cek('belum terdaftar', $kode(['offline_verified' => OFFLINE_BELUM]) === 'belum');
cek('persetujuan talent dicabut', $kode(['is_approved' => 0]) === 'tidak_disetujui');
cek('talent diarsipkan', $kode(['arsip_pada' => '2026-09-01 10:00:00']) === 'arsip');
cek('KTP tidak lagi terverifikasi', $kode(['ktp_status' => KTP_MENUNGGU]) === 'ktp');
cek('dijeda talent', $kode(['offline_available' => 0]) === 'jeda');
cek('tarif kosong dihitung jeda', $kode(['offline_rate_per_hour' => 0]) === 'jeda');
cek('talent libur', $kode(['is_active' => 0]) === 'libur');
cek('akun uji tidak tampil', $kode(['akun_uji' => 1]) === 'uji');
cek('jeda didahulukan dari libur', $kode(['offline_available' => 0, 'is_active' => 0]) === 'jeda');

/* Syarat "tampil" harus sama persis dengan kueri rental-offline.php. Semua
   kombinasi kolom yang menentukan dicoba satu per satu. */
$kolom = [
    'is_approved' => [0, 1], 'is_active' => [0, 1], 'arsip_pada' => [null, '2026-09-01 00:00:00'], 'akun_uji' => [0, 1],
    'ktp_status' => [KTP_TERVERIFIKASI, KTP_DITOLAK], 'offline_verified' => [0, 1, 2], 'offline_available' => [0, 1],
    'offline_rate_per_hour' => [0, 150000],
];
$kombinasi = [[]];
foreach ($kolom as $k => $pilihan) {
    $baru = [];
    foreach ($kombinasi as $c) {
        foreach ($pilihan as $v) {
            $baru[] = $c + [$k => $v];
        }
    }
    $kombinasi = $baru;
}
$selisih = 0;
foreach ($kombinasi as $c) {
    $publik = offline_aktif($c) && (int) $c['is_approved'] === 1 && (int) $c['is_active'] === 1
        && $c['arsip_pada'] === null && (int) $c['akun_uji'] === 0;
    if (offline_admin_keadaan($c)['tampil'] !== $publik) {
        $selisih++;
    }
}
cek('keadaan tampil sama dengan syarat Rental Offline di ' . count($kombinasi) . ' kombinasi', $selisih === 0, $selisih . ' selisih');

$adaPenjelasan = true;
foreach (['jeda', 'libur', 'arsip', 'tidak_disetujui', 'ktp', 'uji'] as $k) {
    $p = offline_admin_penjelasan($k);
    $adaPenjelasan = $adaPenjelasan && $p !== '' && $tanpaGaris($p);
}
cek('setiap keadaan tidak tampil punya penjelasan tanpa tanda pisah', $adaPenjelasan);
cek('keadaan tampil tidak diberi penjelasan', offline_admin_penjelasan('tampil') === '');

bagian('Hitungan ringkas');
$contoh = [
    array_merge($dasar, ['id' => 101, 'offline_rate_per_hour' => 100000]),
    array_merge($dasar, ['id' => 102, 'offline_rate_per_hour' => 200000]),
    array_merge($dasar, ['id' => 103, 'offline_available' => 0]),
    array_merge($dasar, ['id' => 104, 'is_active' => 0]),
    array_merge($dasar, ['id' => 105, 'arsip_pada' => '2026-09-01 00:00:00']),
    array_merge($dasar, ['id' => 106, 'offline_verified' => OFFLINE_DICABUT]),
    array_merge($dasar, ['id' => 107, 'akun_uji' => 1]),
    array_merge($dasar, ['id' => 108, 'offline_verified' => OFFLINE_BELUM]),
];
$h = offline_admin_hitung($contoh, [101 => ['baru' => true], 103 => ['baru' => true], 104 => ['baru' => false], 107 => ['baru' => true]]);
cek('terdaftar dihitung tanpa akun uji, dicabut, dan yang belum daftar', $h['terdaftar'] === 5, (string) $h['terdaftar']);
cek('tampil, jeda, dan tidak tampil terpisah', $h['tampil'] === 2 && $h['jeda'] === 1 && $h['lain'] === 2, $h['tampil'] . '/' . $h['jeda'] . '/' . $h['lain']);
cek('dicabut dihitung sendiri', $h['dicabut'] === 1);
cek('pendaftar baru tanpa akun uji', $h['baru'] === 2, (string) $h['baru']);
cek('tarif terendah, rata-rata, tertinggi dari yang tampil saja', $h['tarif_min'] === 100000 && $h['tarif_rata'] === 150000 && $h['tarif_maks'] === 200000);
$kosong = offline_admin_hitung([], []);
cek('tanpa data semua angka nol', array_sum($kosong) === 0);

bagian('Kalimat riwayat');
cek('pendaftaran', offline_admin_keterangan('offline_daftar', 'tarif 150000 per jam, setuju 4 aturan') === 'Tarif Rp150.000 per jam, menyetujui 4 dari 4 aturan');
cek('jeda', offline_admin_keterangan('offline_atur', 'jeda, tarif 175000') === 'Menjeda pesanan, tarif Rp175.000 per jam');
cek('buka pesanan', offline_admin_keterangan('offline_atur', 'menerima pesanan, tarif 90000') === 'Membuka pesanan, tarif Rp90.000 per jam');
cek('keluar', offline_admin_keterangan('offline_keluar', 'keluar sendiri lewat dashboard') === 'Keluar sendiri lewat dashboard');
cek('gugur menyebut status KTP', strpos(offline_admin_keterangan('offline_gugur', 'status KTP sekarang ditolak, harus daftar ulang'), mb_strtolower(ktp_label(KTP_DITOLAK))) !== false);
cek('cabut menyebut admin dan alasan', offline_admin_keterangan('offline_cabut', 'oleh sari: ada laporan: perlu dicek') === 'Oleh sari. Alasan: ada laporan: perlu dicek');
cek('pulih menyebut admin', offline_admin_keterangan('offline_pulih', 'oleh sari') === 'Oleh sari');
cek('catatan yang tidak dikenal tetap utuh', offline_admin_keterangan('offline_atur', 'format lama') === 'format lama');
$semuaKalimat = '';
foreach (OFFLINE_ADMIN_KEJADIAN as $j => $label) {
    $semuaKalimat .= $label . ' ' . offline_admin_keterangan($j, '') . ' ';
}
cek('label dan kalimat riwayat tanpa tanda pisah', $tanpaGaris($semuaKalimat));

bagian('Pesan ajakan dan tanggal');
$ajak = offline_admin_pesan_ajakan(['name' => 'Putri Ayu Lestari']);
cek('pesan ajakan menyapa nama depan', strpos($ajak, 'Halo Putri,') === 0, mb_substr($ajak, 0, 30));
cek('pesan ajakan menjelaskan langkah daftar', strpos($ajak, 'tab Rental Pacar') !== false && strpos($ajak, 'temanceritaa.com') !== false);
cek('pesan ajakan tanpa tanda pisah', $tanpaGaris($ajak));
cek('pesan ajakan tetap rapi tanpa nama', strpos(offline_admin_pesan_ajakan(['name' => '']), 'Halo, ini admin') === 0);
cek('format waktu admin', offline_admin_waktu('2026-10-01 14:05:00') === '1 Okt 2026 14.05' && offline_admin_waktu('2026-12-25 08:00:00', false) === '25 Des 2026');
cek('waktu kosong atau rusak jadi teks kosong', offline_admin_waktu(null) === '' && offline_admin_waktu('') === '' && offline_admin_waktu('bukan tanggal') === '');
cek('talent tanpa foto ditandai', offline_admin_foto_kurang(['photo_path' => '']) === 0 && offline_admin_foto_kurang(['photo_path' => 'assets/uploads/tidak-ada-xyz.jpg']) === 0);
$pesanFoto = offline_admin_pesan_foto(['name' => 'Puspa Ayu']);
cek('pesan minta foto menyapa nama depan dan menunjuk tempat unggahnya', strpos($pesanFoto, 'Halo Puspa,') === 0 && strpos($pesanFoto, 'dashboard talent') !== false && $tanpaGaris($pesanFoto));

/* ═════════════════════════════════════════════════════════════════════════
   2. Database dan 3. Tampilan
   ═════════════════════════════════════════════════════════════════════════ */
$pdo = temancerita_db();
$dibuat = [];
$fotoUji = [];
$custId = 0;
$penanda = 'Uji Offline Admin ' . bin2hex(random_bytes(3));

$buat = static function (string $nama, string $ktp, int $aktif = 1, string $kota = 'Kota Uji Offline') use ($pdo, &$dibuat): int {
    $pdo->prepare(
        "INSERT INTO talents (name, email, phone, password_hash, age, gender, city, rate_per_hour, is_approved, is_active, is_verified,
            akun_uji, ktp_status, ktp_diperiksa, ktp_oleh, offline_verified, offline_available, offline_rate_per_hour, applied_service)
         VALUES (?, ?, ?, ?, 24, 'P', ?, 60000, 1, ?, 1, 1, ?, NOW(), 'uji-offline-admin', 0, 0, 0, 'online')"
    )->execute([
        $nama, 'uji-offline-admin-' . bin2hex(random_bytes(6)) . '@contoh.invalid', '0813' . random_int(10000000, 99999999),
        password_hash(bin2hex(random_bytes(8)), PASSWORD_DEFAULT), $kota, $aktif, $ktp,
    ]);
    $id = (int) $pdo->lastInsertId();
    $dibuat[] = $id;
    return $id;
};
$setuju = array_fill_keys(array_keys(OFFLINE_ATURAN), '1');

$_SESSION['is_admin'] = true;
$_SESSION['admin_nama'] = 'uji-offline-admin';
$_SESSION['admin_peran'] = 'pemilik';

try {
    bagian('Data talent contoh');
    $ringkasAwal = offline_admin_ringkas($pdo);
    $baruAwal = offline_admin_jumlah_baru($pdo);

    $idA = $buat($penanda . ' Aktif <i>x</i>', KTP_TERVERIFIKASI);
    $idB = $buat($penanda . ' Jeda', KTP_TERVERIFIKASI);
    $idC = $buat($penanda . ' Libur', KTP_TERVERIFIKASI);
    $idD = $buat($penanda . ' Dicabut', KTP_TERVERIFIKASI);
    $idE = $buat($penanda . ' Calon', KTP_TERVERIFIKASI, 1, 'Kota Uji Lain');
    $idF = $buat($penanda . ' Menunggu KTP', KTP_MENUNGGU);
    $idG = $buat($penanda . ' Gugur', KTP_TERVERIFIKASI);

    $hA = offline_daftar($pdo, $idA, '175.000', $setuju);
    $hB = offline_daftar($pdo, $idB, '250000', $setuju);
    $hC = offline_daftar($pdo, $idC, '150000', $setuju);
    $hD = offline_daftar($pdo, $idD, '200000', $setuju);
    $hG = offline_daftar($pdo, $idG, '120000', $setuju);
    cek('lima talent contoh mendaftar lewat offline_daftar()', $hA['ok'] && $hB['ok'] && $hC['ok'] && $hD['ok'] && $hG['ok']);
    /* Foto contoh: B kecil (300 piksel), C cukup besar (1000 piksel), A tanpa foto. */
    $buatGambar = static function (int $w, int $h) use (&$fotoUji): string {
        $nama = 'assets/uploads/uji-offline-admin-' . bin2hex(random_bytes(4)) . '.jpg';
        $g = imagecreatetruecolor($w, $h);
        imagefill($g, 0, 0, imagecolorallocate($g, 40, 80, 160));
        imagejpeg($g, dirname(__DIR__) . '/' . $nama, 80);
        imagedestroy($g);
        $fotoUji[] = $nama;
        return $nama;
    };
    if (function_exists('imagecreatetruecolor')) {
        $pdo->prepare('UPDATE talents SET photo_path = ? WHERE id = ?')->execute([$buatGambar(300, 375), $idB]);
        $pdo->prepare('UPDATE talents SET photo_path = ? WHERE id = ?')->execute([$buatGambar(1000, 1250), $idC]);
    }
    $jB = offline_atur($pdo, $idB, false, '250000');
    $pdo->prepare('UPDATE talents SET is_active = 0 WHERE id = ?')->execute([$idC]);
    $cD = talent_kontrol($pdo, 'offline_cabut', $idD, ['alasan' => 'Uji admin <b>alasan</b> pencabutan'], 'uji-offline-admin');
    cek('jeda dan pencabutan berhasil', $jB['ok'] && $cD['jenis'] === 'success');

    bagian('Gugur karena KTP dicatat');
    ktp_cabut($pdo, $idG, 'uji offline admin', 'uji-offline-admin');
    $g = offline_baca($pdo, $idG);
    cek('pendaftaran gugur saat KTP dicabut', (int) $g['offline_verified'] === OFFLINE_BELUM);
    $rG = offline_admin_riwayat($pdo, $idG);
    cek('kejadian gugur tercatat di riwayat', ($rG[0]['jenis'] ?? '') === 'offline_gugur' && strpos($rG[0]['keterangan'], mb_strtolower(ktp_label(KTP_DITOLAK))) !== false, $rG[0]['keterangan'] ?? 'kosong');
    ktp_cabut($pdo, $idG, 'uji offline admin', 'uji-offline-admin');
    cek('pencabutan KTP kedua tidak mencatat gugur lagi', count(array_filter(offline_admin_riwayat($pdo, $idG), static fn ($r) => $r['jenis'] === 'offline_gugur')) === 1);

    bagian('Tanggal daftar dan riwayat');
    $tgl = offline_admin_tanggal_daftar($pdo);
    cek('tanggal daftar terbaca dari security_log', !empty($tgl[$idA]['pada']) && $tgl[$idA]['aturan'] === count(OFFLINE_ATURAN));
    cek('pendaftar hari ini ditandai baru', !empty($tgl[$idA]['baru']));
    $rA = offline_admin_riwayat($pdo, $idA);
    cek('riwayat satu talent hanya berisi talent itu', $rA !== [] && count(array_filter($rA, static fn ($r) => $r['talent_id'] !== $idA)) === 0);
    cek('riwayat pendaftaran memakai kalimat admin', ($rA[0]['label'] ?? '') === 'Mendaftar' && ($rA[0]['keterangan'] ?? '') === 'Tarif Rp175.000 per jam, menyetujui 4 dari 4 aturan', $rA[0]['keterangan'] ?? '');
    $rB = offline_admin_riwayat($pdo, $idB);
    cek('riwayat jeda terbaru di atas', ($rB[0]['jenis'] ?? '') === 'offline_atur' && strpos($rB[0]['keterangan'], 'Menjeda pesanan') === 0);
    $rD = offline_admin_riwayat($pdo, $idD);
    cek('riwayat pencabutan menyebut admin dan alasan', ($rD[0]['jenis'] ?? '') === 'offline_cabut' && strpos($rD[0]['keterangan'], 'Oleh uji-offline-admin. Alasan: Uji admin') === 0);
    $semua = offline_admin_riwayat($pdo, 0, 2000);
    $jenisSah = true;
    foreach ($semua as $r) {
        $jenisSah = $jenisSah && isset(OFFLINE_ADMIN_KEJADIAN[$r['jenis']]);
    }
    cek('riwayat umum hanya berisi kejadian offline date', $semua !== [] && $jenisSah);

    bagian('Daftar per tab');
    $cari = ['cari' => $penanda, 'uji' => true];
    $terdaftar = offline_admin_daftar($pdo, 'terdaftar', $cari);
    $idTerdaftar = array_map(static fn ($t) => (int) $t['id'], $terdaftar);
    sort($idTerdaftar);
    $harap = [$idA, $idB, $idC];
    sort($harap);
    cek('tab Terdaftar memuat yang terdaftar saja', $idTerdaftar === $harap, implode(',', $idTerdaftar));
    $keadaanPer = [];
    foreach ($terdaftar as $t) {
        $keadaanPer[(int) $t['id']] = $t['_keadaan']['kode'];
    }
    cek('keadaan per talent terbaca', ($keadaanPer[$idA] ?? '') === 'uji' && ($keadaanPer[$idB] ?? '') === 'jeda' && ($keadaanPer[$idC] ?? '') === 'libur');
    cek('akun uji tersembunyi tanpa saringan uji', offline_admin_daftar($pdo, 'terdaftar', ['cari' => $penanda]) === []);
    $jeda = offline_admin_daftar($pdo, 'terdaftar', $cari + ['keadaan' => 'jeda']);
    cek('saringan keadaan jeda', count($jeda) === 1 && (int) $jeda[0]['id'] === $idB);
    $lain = array_map(static fn ($t) => (int) $t['id'], offline_admin_daftar($pdo, 'terdaftar', $cari + ['keadaan' => 'lain']));
    sort($lain);
    $harapLain = [$idA, $idC];
    sort($harapLain);
    cek('saringan terdaftar tidak tampil', $lain === $harapLain);
    $urutTarif = array_map(static fn ($t) => (int) $t['id'], offline_admin_daftar($pdo, 'terdaftar', $cari + ['urut' => 'tarif_tinggi']));
    cek('urutan tarif tertinggi', $urutTarif === [$idB, $idA, $idC], implode(',', $urutTarif));
    $urutRendah = array_map(static fn ($t) => (int) $t['id'], offline_admin_daftar($pdo, 'terdaftar', $cari + ['urut' => 'tarif_rendah']));
    cek('urutan tarif terendah', $urutRendah === [$idC, $idA, $idB], implode(',', $urutRendah));
    cek('tanda persen di kotak cari dibaca apa adanya', offline_admin_daftar($pdo, 'terdaftar', ['cari' => '%' . $penanda, 'uji' => true]) === []);

    $dicabut = offline_admin_daftar($pdo, 'dicabut', $cari);
    cek('tab Dicabut memuat talent yang dicabut beserta alasannya',
        count($dicabut) === 1 && (int) $dicabut[0]['id'] === $idD && strpos((string) ($dicabut[0]['_cabut']['alasan'] ?? ''), 'Uji admin') === 0
        && ($dicabut[0]['_cabut']['oleh'] ?? '') === 'uji-offline-admin');
    $calon = array_map(static fn ($t) => (int) $t['id'], offline_admin_daftar($pdo, 'calon', $cari));
    cek('tab Siap daftar memuat KTP terverifikasi yang belum daftar, bukan yang KTP-nya menunggu', in_array($idE, $calon, true) && !in_array($idF, $calon, true) && !in_array($idA, $calon, true));
    cek('talent yang KTP-nya dicabut tidak masuk Siap daftar', !in_array($idG, $calon, true));
    $kota = offline_admin_daftar($pdo, 'calon', $cari + ['kota' => 'Kota Uji Lain']);
    cek('saringan kota', count($kota) === 1 && (int) $kota[0]['id'] === $idE);
    $pilihanKota = offline_admin_kota($pdo, 'terdaftar', true);
    cek('pilihan kota menghitung talent per kota', ($pilihanKota['Kota Uji Offline'] ?? 0) >= 3);
    cek('pilihan kota tanpa akun uji tidak memuat kota contoh', !isset(offline_admin_kota($pdo, 'calon')['Kota Uji Lain']));

    bagian('Angka ringkas tetap jujur');
    $ringkasAkhir = offline_admin_ringkas($pdo);
    $samaAwal = true;
    foreach (['terdaftar', 'tampil', 'jeda', 'lain', 'dicabut', 'baru', 'calon'] as $k) {
        $samaAwal = $samaAwal && $ringkasAwal[$k] === $ringkasAkhir[$k];
    }
    cek('akun uji tidak ikut terhitung di angka ringkas', $samaAwal);
    cek('angka KTP menunggu sama dengan angka menu Verifikasi KTP',
        $ringkasAkhir['ktp_menunggu'] === (int) $pdo->query("SELECT COUNT(*) FROM talents WHERE ktp_status = 'menunggu'")->fetchColumn());
    cek('angka tampil sama dengan isi halaman Rental Offline', $ringkasAkhir['tampil'] === offline_jumlah_aktif($pdo), $ringkasAkhir['tampil'] . ' lawan ' . offline_jumlah_aktif($pdo));
    cek('angka menu tidak ikut menghitung akun uji', offline_admin_jumlah_baru($pdo) === $baruAwal);
    cek('isi tab Terdaftar sama dengan angkanya', count(offline_admin_daftar($pdo, 'terdaftar')) === $ringkasAkhir['terdaftar']);
    cek('isi tab Siap daftar sama dengan angkanya', count(offline_admin_daftar($pdo, 'calon')) === $ringkasAkhir['calon']);
    cek('isi tab Dicabut sama dengan angkanya', count(offline_admin_daftar($pdo, 'dicabut')) === $ringkasAkhir['dicabut']);

    bagian('Order offline dan rating');
    $pdo->prepare('INSERT INTO customers (name, email, phone, password_hash, is_verified, created_at) VALUES (?, ?, ?, ?, 1, NOW())')
        ->execute(['Customer ' . $penanda, 'uji-offline-admin-' . bin2hex(random_bytes(6)) . '@contoh.invalid', '0812' . random_int(10000000, 99999999), password_hash(bin2hex(random_bytes(8)), PASSWORD_DEFAULT)]);
    $custId = (int) $pdo->lastInsertId();
    $ins = $pdo->prepare(
        "INSERT INTO orders (customer_id, talent_id, duration_minutes, rate_per_hour, total_price, harga_asli, diskon_persen, talent_persen, status, created_at, service_type, service_code)
         VALUES (?, ?, 60, 175000, 175000, 175000, 0, 65, ?, NOW(), ?, ?)"
    );
    $ins->execute([$custId, $idA, 'completed', 'offline', 'offline']);
    $orderSelesai = (int) $pdo->lastInsertId();
    $ins->execute([$custId, $idA, 'awaiting_payment', 'offline', 'offline']);
    $ins->execute([$custId, $idA, 'completed', 'online', 'chat']);
    $pdo->prepare('INSERT INTO ratings (order_id, customer_id, talent_id, rating, comment, created_at) VALUES (?, ?, ?, 4, ?, NOW())')
        ->execute([$orderSelesai, $custId, $idA, 'uji offline admin']);
    $o = offline_admin_order($pdo, [$idA, $idB]);
    cek('order offline dihitung, order online tidak', ($o[$idA]['semua'] ?? 0) === 2 && $o[$idA]['selesai'] === 1 && $o[$idA]['menunggu'] === 1 && $o[$idA]['berjalan'] === 0);
    cek('talent tanpa order tidak muncul di statistik', !isset($o[$idB]));
    cek('statistik order kosong untuk daftar kosong', offline_admin_order($pdo, []) === []);

    bagian('Isi Excel');
    $statE = offline_admin_order($pdo, [$idA, $idB, $idC]);
    $ratingE = get_rating_stats_bulk($pdo, [$idA, $idB, $idC]);
    $ek = offline_admin_ekspor('terdaftar', offline_admin_daftar($pdo, 'terdaftar', $cari + ['urut' => 'tarif_tinggi']), $statE, $ratingE);
    $judul = array_map(static fn ($c) => $c['v'], $ek['data'][0]);
    cek('Excel Terdaftar punya kolom penting', in_array('Tarif Offline / Jam', $judul, true) && in_array('Terdaftar Sejak', $judul, true) && in_array('WhatsApp', $judul, true) && !in_array('Alasan', $judul, true));
    cek('jumlah lebar kolom sama dengan jumlah judul', count($ek['lebar']) === count($judul));
    $barisA = $ek['data'][2] ?? [];
    $kolomJudul = array_flip($judul);
    cek('baris Excel berisi data talent', ($barisA[$kolomJudul['Nama']]['v'] ?? '') === $penanda . ' Aktif <i>x</i>' && ($barisA[$kolomJudul['Tarif Offline / Jam']]['v'] ?? 0) === 175000);
    cek('tarif di Excel berupa angka rupiah', ($barisA[$kolomJudul['Tarif Offline / Jam']]['s'] ?? 0) === 6 && !empty($barisA[$kolomJudul['Tarif Offline / Jam']]['n']));
    cek('nomor HP di Excel tetap teks supaya angka 0 di depan tidak hilang', empty($barisA[$kolomJudul['WhatsApp']]['n']) && strpos((string) $barisA[$kolomJudul['WhatsApp']]['v'], '0813') === 0);
    cek('order dan rating ikut di Excel', ($barisA[$kolomJudul['Order Offline']]['v'] ?? 0) === 2 && ($barisA[$kolomJudul['Rating']]['v'] ?? '') === '4,0');
    $ekD = offline_admin_ekspor('dicabut', $dicabut);
    $judulD = array_map(static fn ($c) => $c['v'], $ekD['data'][0]);
    cek('Excel Dicabut memuat alasan', in_array('Alasan', $judulD, true) && strpos((string) $ekD['data'][1][array_search('Alasan', $judulD, true)]['v'], 'Uji admin') === 0);
    $ekC = offline_admin_ekspor('calon', offline_admin_daftar($pdo, 'calon', $cari));
    cek('Excel Siap daftar memuat KTP diverifikasi', in_array('KTP Diverifikasi', array_map(static fn ($c) => $c['v'], $ekC['data'][0]), true) && count($ekC['data']) >= 2);
    $ekR = offline_admin_ekspor_riwayat(offline_admin_riwayat($pdo, $idD));
    cek('Excel Riwayat memuat kejadian', count($ekR['data']) >= 3 && $ekR['data'][1][3]['v'] === 'Dicabut admin');
    $tmp = sys_get_temp_dir() . '/uji-offline-admin-' . bin2hex(random_bytes(4)) . '.xlsx';
    xl_write($tmp, $ek['sheet'], $ek['data'], $ek['lebar']);
    $zipSah = false;
    if (class_exists('ZipArchive')) {
        $z = new ZipArchive();
        if ($z->open($tmp) === true) {
            $lembar = (string) $z->getFromName('xl/worksheets/sheet1.xml');
            $zipSah = strpos($lembar, 'Uji Offline Admin') !== false && strpos($lembar, '&lt;i&gt;') !== false;
            $z->close();
        }
    } else {
        $zipSah = filesize($tmp) > 500 && substr((string) file_get_contents($tmp), 0, 2) === 'PK';
    }
    @unlink($tmp);
    cek('berkas Excel terbentuk dan nama aman di XML', $zipSah);

    bagian('Tampilan halaman Offline Date');
    $r = render_halaman(__DIR__ . '/../admin/offline-date.php', ['cari' => $penanda, 'uji' => '1']);
    cek('tab Terdaftar dirender tanpa galat', $r['galat'] === [], implode(' | ', array_slice($r['galat'], 0, 3)));
    $html = $r['html'];
    cek('menu admin punya Offline Date dan sedang aktif', (bool) preg_match('/<a class="aktif" href="offline-date\.php">Offline Date/', $html));
    cek('tujuh angka ringkas tampil', substr_count($html, 'class="angka-kartu') === 7);
    cek('empat tab tampil', substr_count($html, 'href="offline-date.php?tab=') >= 4 && strpos($html, '>Riwayat') !== false);
    cek('empat aturan ditampilkan', strpos($html, e(OFFLINE_ATURAN['umum'])) !== false);
    $kA = kartu_talent($html, $idA);
    $kB = kartu_talent($html, $idB);
    $kC = kartu_talent($html, $idC);
    cek('kartu ketiga talent terdaftar ada', $kA !== '' && $kB !== '' && $kC !== '');
    cek('nama talent di-escape', strpos($kA, 'Aktif &lt;i&gt;x&lt;/i&gt;') !== false && strpos($html, 'Aktif <i>x</i>') === false);
    cek('tarif offline dan tarif online tampil', strpos($kA, 'Rp175.000') !== false && strpos($kA, 'online Rp60.000/jam') !== false);
    cek('tanggal daftar dan aturan yang disetujui tampil', strpos($kA, 'Terdaftar sejak') !== false && strpos($kA, 'menyetujui 4 dari 4 aturan') !== false);
    cek('penanda pendaftar baru', strpos($kA, '>Baru<') !== false);
    cek('order offline dan rating tampil', (bool) preg_match('/<b>2<\/b>Order offline/', $kA) && strpos($kA, '<b>4.0 (1)</b>Rating') !== false);
    cek('keadaan jeda dan penjelasannya', strpos($kB, 'Dijeda talent') !== false && strpos($kB, e(offline_admin_penjelasan('jeda'))) !== false);
    cek('keadaan libur dan penjelasannya', strpos($kC, 'Talent sedang libur') !== false && strpos($kC, 'dionlinekan dari halaman Talent Aktif') !== false);
    cek('talent tanpa foto diberi tahu', strpos($kA, 'Belum ada foto profil') !== false);
    cek('foto yang terlalu kecil diberi tahu ukurannya', strpos($kB, 'Foto profilnya cuma 300 piksel') !== false);
    cek('ada tautan WA untuk minta foto baru dengan pesan terisi', strpos($kB, 'Minta foto baru lewat WA') !== false && strpos($kB, '?text=Halo%20Uji') !== false);
    cek('foto yang cukup besar tidak diberi catatan', $kC !== '' && strpos($kC, 'catatan-foto') === false);
    cek('formulir cabut meminta alasan dan membawa tab', strpos($kA, 'value="offline_cabut"') !== false && strpos($kA, 'name="alasan"') !== false
        && strpos($kA, 'required') !== false && strpos($kA, 'name="tab" value="terdaftar"') !== false && strpos($kA, 'name="csrf_token"') !== false);
    cek('tautan WhatsApp, profil, riwayat, dan order', strpos($kA, 'https://wa.me/62813') !== false && strpos($kA, 'href="/talent/' . $idA . '"') !== false
        && strpos($kA, 'tab=riwayat&amp;talent=' . $idA) !== false && strpos($kA, 'order.php?saring=semua') !== false);
    cek('tidak ada tombol aksi lain dari Talent Aktif', strpos($html, 'value="libur"') === false && strpos($html, 'value="cabut"') === false && strpos($html, 'value="batal_verif"') === false);
    cek('tombol Unduh Excel tersedia', strpos($html, 'ekspor=xlsx') !== false);

    $r2 = render_halaman(__DIR__ . '/../admin/offline-date.php', ['cari' => $penanda, 'uji' => '1', 'keadaan' => 'jeda']);
    cek('saringan keadaan dirender tanpa galat dan hanya memuat yang dijeda',
        $r2['galat'] === [] && kartu_talent($r2['html'], $idB) !== '' && kartu_talent($r2['html'], $idA) === '');

    $r3 = render_halaman(__DIR__ . '/../admin/offline-date.php', ['tab' => 'dicabut', 'cari' => $penanda, 'uji' => '1']);
    $kD = kartu_talent($r3['html'], $idD);
    cek('tab Dicabut dirender tanpa galat', $r3['galat'] === [], implode(' | ', array_slice($r3['galat'], 0, 3)));
    cek('kartu dicabut menampilkan alasan yang di-escape dan pencabutnya',
        strpos($kD, 'Uji admin &lt;b&gt;alasan&lt;/b&gt; pencabutan') !== false && strpos($kD, 'uji-offline-admin') !== false);
    cek('kartu dicabut punya tombol pulihkan, bukan formulir cabut', strpos($kD, 'value="offline_pulihkan"') !== false && strpos($kD, 'value="offline_cabut"') === false);

    $r4 = render_halaman(__DIR__ . '/../admin/offline-date.php', ['tab' => 'calon', 'cari' => $penanda, 'uji' => '1']);
    $bE = baris_tabel($r4['html'], $idE);
    cek('tab Siap daftar dirender tanpa galat', $r4['galat'] === [], implode(' | ', array_slice($r4['galat'], 0, 3)));
    cek('baris calon punya tombol ajak lewat WA dengan pesan terisi', $bE !== '' && strpos($bE, 'Ajak lewat WA') !== false && strpos($bE, '?text=Halo%20Uji') !== false);
    cek('talent yang KTP-nya menunggu tidak ada di Siap daftar', baris_tabel($r4['html'], $idF) === '');

    $r5 = render_halaman(__DIR__ . '/../admin/offline-date.php', ['tab' => 'riwayat', 'talent' => (string) $idD]);
    cek('tab Riwayat satu talent dirender tanpa galat', $r5['galat'] === [], implode(' | ', array_slice($r5['galat'], 0, 3)));
    cek('riwayat menampilkan pencabutan dan pendaftaran talent itu',
        strpos($r5['html'], 'Dicabut admin</span>') !== false && strpos($r5['html'], 'Mendaftar</span>') !== false && strpos($r5['html'], $penanda . ' Dicabut') !== false);
    $r6 = render_halaman(__DIR__ . '/../admin/offline-date.php', ['tab' => 'riwayat']);
    cek('tab Riwayat semua talent dirender tanpa galat', $r6['galat'] === [] && strpos($r6['html'], '<table class="tabel">') !== false);

    $r7 = render_halaman(__DIR__ . '/../admin/offline-date.php', ['tab' => 'tidak-ada', 'urut' => 'aneh', 'keadaan' => '<x-uji>', 'cari' => '"><x-uji>', 'kota' => '<x-uji>']);
    cek('parameter aneh tidak membuat galat', $r7['galat'] === [], implode(' | ', array_slice($r7['galat'], 0, 3)));
    cek('isian berbahaya tidak dipantulkan mentah', strpos($r7['html'], '<x-uji>') === false && strpos($r7['html'], '&quot;&gt;&lt;x-uji&gt;') !== false);
    $r8 = render_halaman(__DIR__ . '/../admin/offline-date.php', ['cari' => $penanda]);
    cek('tanpa uji=1 akun uji tidak tampil', $r8['galat'] === [] && kartu_talent($r8['html'], $idA) === '');

    bagian('Halaman lain yang ikut berubah');
    $rT = render_halaman(__DIR__ . '/../admin/talent-aktif.php', ['cari' => $penanda]);
    cek('Talent Aktif dirender tanpa galat dengan talent yang punya rating', $rT['galat'] === [], implode(' | ', array_slice($rT['galat'], 0, 3)));
    cek('rating di Talent Aktif terbaca benar (bukan 0.0)', strpos($rT['html'], '<b>4.0 (1)</b>Rating') !== false);
    cek('angka Rental Offline di Talent Aktif menuju halaman Offline Date', strpos($rT['html'], 'href="offline-date.php"') !== false);
    $rI = render_halaman(__DIR__ . '/../admin/index.php', []);
    cek('halaman Talent memuat menu Offline Date tanpa galat', $rI['galat'] === [] && strpos($rI['html'], 'href="offline-date.php"') !== false, implode(' | ', array_slice($rI['galat'], 0, 3)));
} catch (Throwable $e) {
    cek('uji berjalan sampai selesai', false, get_class($e) . ': ' . $e->getMessage() . ' @' . basename($e->getFile()) . ':' . $e->getLine());
} finally {
    bagian('Bersih-bersih');
    if ($custId > 0) {
        $pdo->prepare('DELETE FROM ratings WHERE customer_id = ?')->execute([$custId]);
        $pdo->prepare('DELETE FROM orders WHERE customer_id = ?')->execute([$custId]);
        $pdo->prepare('DELETE FROM customers WHERE id = ?')->execute([$custId]);
    }
    foreach ($dibuat as $idHapus) {
        $pdo->prepare('DELETE FROM app_settings WHERE setting_key = ?')->execute(['offline_cabut_' . $idHapus]);
        $pdo->prepare('DELETE FROM security_log WHERE identitas LIKE ?')->execute(['talent#' . $idHapus . ' %']);
        $pdo->prepare('DELETE FROM ktp_akses_log WHERE talent_id = ?')->execute([$idHapus]);
        $pdo->prepare('DELETE FROM talents WHERE id = ?')->execute([$idHapus]);
    }
    foreach ($fotoUji as $nama) {
        foreach (glob(dirname(__DIR__) . '/assets/uploads/kecil/' . pathinfo($nama, PATHINFO_FILENAME) . '-*.webp') ?: [] as $salinan) {
            @unlink($salinan);
        }
        @unlink(dirname(__DIR__) . '/' . $nama);
    }
    cek('foto contoh dihapus', count(array_filter($fotoUji, static fn ($n) => is_file(dirname(__DIR__) . '/' . $n))) === 0);
    $sisa = $dibuat ? (int) $pdo->query('SELECT COUNT(*) FROM talents WHERE id IN (' . implode(',', array_map('intval', $dibuat)) . ')')->fetchColumn() : 0;
    $sisaLog = 0;
    foreach ($dibuat as $idHapus) {
        $s = $pdo->prepare('SELECT COUNT(*) FROM security_log WHERE identitas LIKE ?');
        $s->execute(['talent#' . $idHapus . ' %']);
        $sisaLog += (int) $s->fetchColumn();
    }
    $sisaOrder = $custId > 0 ? (int) $pdo->query('SELECT COUNT(*) FROM orders WHERE customer_id = ' . (int) $custId)->fetchColumn() : 0;
    cek('talent, order, rating, dan catatan contoh terhapus', $sisa === 0 && $sisaLog === 0 && $sisaOrder === 0, $sisa . '/' . $sisaLog . '/' . $sisaOrder);
    $_SESSION = [];
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
    cek('sesi admin sementara dihancurkan', empty($_SESSION['is_admin']));
}

if (PHP_SAPI !== 'cli' && !headers_sent()) {
    header('Content-Type: text/plain; charset=utf-8');
}
echo "\n== Halaman admin Offline Date ==" . implode("\n", $laporan) . "\n";
echo "\nHasil: " . $lulus . ' lulus, ' . $gagal . " gagal\n";
if (PHP_SAPI === 'cli') { exit($gagal > 0 ? 1 : 0); }
