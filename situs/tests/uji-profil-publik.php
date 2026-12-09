<?php
/**
 * Uji profil publik talent dan tombol bagikan ke media sosial.
 *
 * Jalankan dari CLI:  php tests/uji-profil-publik.php
 * Membuat talent contoh, memeriksa halamannya lewat HTTP sungguhan (termasuk
 * rewrite /talent/{id}-{nama} di .htaccess), lalu menghapus semuanya.
 */
if (PHP_SAPI !== 'cli' && !defined('TC_UJI_HTTP')) {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/profil.php';

$lulus = 0; $gagal = 0;
function cek(string $nama, bool $benar, string $info = ''): void
{
    global $lulus, $gagal;
    if ($benar) { $lulus++; echo "  ok   $nama\n"; } else { $gagal++; echo "  GAGAL $nama $info\n"; }
}
function ambil_mentah(string $jalur): array
{
    usleep(100000);
    $ch = curl_init(rtrim(APP_URL, '/') . $jalur);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_FOLLOWLOCATION => false, CURLOPT_HEADER => true]);
    $mentah = (string) curl_exec($ch);
    $kode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $ukKepala = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);
    $kepala = substr($mentah, 0, $ukKepala);
    preg_match('/^location:\s*(.+)$/mi', $kepala, $m);
    return ['kode' => $kode, 'lokasi' => trim($m[1] ?? ''), 'badan' => substr($mentah, $ukKepala)];
}
$pdo = temancerita_db();

foreach ($pdo->query("SELECT id FROM talents WHERE email LIKE 'uji-profil-%@contoh.invalid'")->fetchAll(PDO::FETCH_COLUMN) as $sisa) {
    $pdo->prepare('DELETE FROM talents WHERE id = ?')->execute([$sisa]);
}

echo "\n== Alamat profil ==\n";
cek('nama jadi slug huruf kecil bertanda hubung', talent_slug('Rachel Anindita') === 'rachel-anindita');
cek('tanda baca dan spasi ganda dibuang', talent_slug('  Dimas  (Kak) D.  ') === 'dimas-kak-d');
cek('nama kosong tetap punya slug', talent_slug('!!!') === 'talent' && talent_slug('') === 'talent');
cek('slug dipotong paling panjang 40 huruf tanpa tanda hubung di ujung', strlen(talent_slug(str_repeat('ab ', 30))) <= 40 && substr(talent_slug(str_repeat('ab ', 30)), -1) !== '-');
$contoh = ['id' => 12, 'name' => 'Rachel Anindita'];
cek('jalur profil berbentuk /talent/{id}-{slug}', talent_jalur_profil($contoh) === '/talent/12-rachel-anindita');
cek('alamat tanpa sumber tidak membawa UTM', talent_url_profil($contoh) === rtrim(APP_URL, '/') . '/talent/12-rachel-anindita');
$u = talent_url_profil($contoh, 'instagram');
parse_str((string) parse_url($u, PHP_URL_QUERY), $q);
cek('alamat per platform membawa UTM lengkap', ($q['utm_source'] ?? '') === 'instagram' && ($q['utm_medium'] ?? '') === 'talent_share' && ($q['utm_campaign'] ?? '') === 'profil_talent' && ($q['utm_content'] ?? '') === 't12');
parse_str((string) parse_url(talent_url_profil($contoh, 'In<sta>gram!'), PHP_URL_QUERY), $q2);
cek('sumber aneh dibersihkan', ($q2['utm_source'] ?? '') === 'instagram');
cek('teks bagikan memuat nama depan dan tautan UTM', strpos(talent_teks_bagikan($contoh, 'tiktok'), 'Rachel') !== false && strpos(talent_teks_bagikan($contoh, 'tiktok'), 'utm_source=tiktok') !== false);

echo "\n== Siapa yang punya profil publik ==\n";
$fotoAda = (string) $pdo->query("SELECT photo_path FROM talents WHERE photo_path IS NOT NULL AND photo_path <> '' AND is_approved = 1 ORDER BY id LIMIT 1")->fetchColumn();
$email = 'uji-profil-' . bin2hex(random_bytes(5)) . '@contoh.invalid';
$pdo->prepare('INSERT INTO talents (name, email, phone, password_hash, age, gender, city, minat, hobbies, bio, rate_per_hour, services, is_approved, is_active, is_verified, applied_service, photo_path, created_at)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, 1, 1, ?, ?, NOW())')
    ->execute(['Profil Uji Otomatis', $email, '081299990000', password_hash(bin2hex(random_bytes(8)), PASSWORD_DEFAULT), 24, 'P', 'Kota Uji', 'musik', 'membaca, jalan pagi', "Baris bio pertama.\nBaris kedua.", 25000, 'chat,sleep_call', 'online', $fotoAda !== '' ? $fotoAda : null]);
$idUji = (int) $pdo->lastInsertId();
$tUji = $pdo->query('SELECT * FROM talents WHERE id = ' . $idUji)->fetch(PDO::FETCH_ASSOC);
cek('talent contoh siap', $idUji > 0);
cek('talent yang tayang punya profil publik', talent_profil_publik($pdo, $idUji) !== null);
cek('id nol dan id yang tidak ada tidak punya profil', talent_profil_publik($pdo, 0) === null && talent_profil_publik($pdo, 999999999) === null);
$pdo->prepare('UPDATE talents SET is_active = 0 WHERE id = ?')->execute([$idUji]);
cek('talent yang libur tidak punya profil publik', talent_profil_publik($pdo, $idUji) === null);
$pdo->prepare('UPDATE talents SET is_active = 1, arsip_pada = NOW() WHERE id = ?')->execute([$idUji]);
cek('talent yang diarsip tidak punya profil publik', talent_profil_publik($pdo, $idUji) === null);
$r = ambil_mentah('/talent/' . $idUji . '-profil-uji-otomatis');
cek('profil talent yang diarsip membalas 404 lewat HTTP', $r['kode'] === 404, (string) $r['kode']);
cek('halaman 404 tidak membocorkan nama talent', strpos($r['badan'], 'Profil Uji Otomatis') === false);
$pdo->prepare('UPDATE talents SET arsip_pada = NULL WHERE id = ?')->execute([$idUji]);

echo "\n== Halaman profil lewat HTTP ==\n";
$benar = '/talent/' . $idUji . '-profil-uji-otomatis';
$r = ambil_mentah('/talent/' . $idUji);
cek('/talent/{id} dialihkan permanen ke alamat lengkap', $r['kode'] === 301 && $r['lokasi'] === $benar, $r['kode'] . ' ' . $r['lokasi']);
$r = ambil_mentah('/talent.php?id=' . $idUji . '&utm_source=instagram');
cek('talent.php?id= dialihkan dan penanda UTM ikut terbawa', $r['kode'] === 301 && $r['lokasi'] === $benar . '?utm_source=instagram', $r['kode'] . ' ' . $r['lokasi']);
$r = ambil_mentah('/talent/' . $idUji . '-nama-lama');
cek('nama lama di alamat dialihkan ke nama sekarang', $r['kode'] === 301 && $r['lokasi'] === $benar);
cek('alamat bukan angka membalas 404', ambil_mentah('/talent/abc')['kode'] === 404);
$h = ambil_mentah($benar);
$b = $h['badan'];
cek('alamat lengkap membalas 200', $h['kode'] === 200, (string) $h['kode']);
cek('judul memuat nama depan dan umur', preg_match('/<title>Profil, 24 [^<]*TemanCerita<\/title>/u', $b) === 1);
cek('kanonis menunjuk alamat lengkap tanpa UTM', strpos($b, '<link rel="canonical" href="' . rtrim(APP_URL, '/') . $benar . '">') !== false);
cek('tidak diindeks Google, tetap diikuti', strpos($b, 'noindex') !== false);
cek('tautan relatif dijangkarkan ke akar situs', strpos($b, '<base href="' . rtrim(APP_URL, '/') . '/">') !== false);
if ($fotoAda !== '') {
    cek('gambar pratinjau tautan memakai foto talent, alamat lengkap', preg_match('#<meta property="og:image" content="' . preg_quote(rtrim(APP_URL, '/'), '#') . '/assets/uploads/[^"]+">#', $b) === 1);
    cek('kartu X memakai gambar besar', strpos($b, 'summary_large_image') !== false);
}
cek('bio tampil lengkap dengan baris barunya', strpos($b, 'Baris bio pertama.<br />') !== false);
cek('layanan dan tarif per layanan tampil', strpos($b, 'profil-tarif-baris') !== false && strpos($b, 'Sleep Call') !== false && strpos($b, 'Rp25.000/jam') !== false);
cek('rental offline tidak tampil untuk talent yang belum diverifikasi offline', strpos($b, '<span>Rental Offline</span>') === false);
cek('tombol pesan membuka kartunya di beranda', strpos($b, 'href="/?talent=' . $idUji . '#talent-' . $idUji . '"') !== false);
cek('email dan nomor HP talent tidak bocor', strpos($b, $email) === false && strpos($b, '081299990000') === false);
cek('gaya profil dimuat, gaya beranda tidak', strpos($b, 'assets/css/profil.css') !== false && strpos($b, 'assets/css/beranda.css') === false);
cek('tidak ada peringatan PHP di halaman', preg_match('/(Warning|Notice|Deprecated|Fatal error)<\/b>:/', $b) === 0);


echo "\n== Akun uji pemilik ==\n";
cek('kolom akun_uji ada', (bool) $pdo->query("SHOW COLUMNS FROM talents LIKE 'akun_uji'")->fetch());
$pdo->prepare('UPDATE talents SET akun_uji = 1 WHERE id = ?')->execute([$idUji]);
$beranda = ambil_mentah('/?uji=' . time());
cek('akun uji tidak tampil di katalog beranda', strpos($beranda['badan'], 'id="talent-' . $idUji . '"') === false);
cek('profil akun uji tetap bisa dibuka untuk mencoba tombol bagikan', ambil_mentah($benar)['kode'] === 200);
cek('rental offline dan daftar talent di aplikasi menyaring akun uji', strpos(file_get_contents(__DIR__ . '/../rental-offline.php'), 'akun_uji = 0') !== false && strpos(file_get_contents(__DIR__ . '/../api/rute-customer.php'), "'akun_uji = 0'") !== false);
$pdo->prepare('UPDATE talents SET akun_uji = 0 WHERE id = ?')->execute([$idUji]);
$beranda2 = ambil_mentah('/?uji2=' . time());
cek('talent biasa tetap tampil di katalog', strpos($beranda2['badan'], 'id="talent-' . $idUji . '"') !== false);

echo "\n== Beranda menyambut tautan dari profil ==\n";
$idx = file_get_contents(__DIR__ . '/../index.php');
cek('beranda membaca ?talent= lalu membuka jendela pesan dari tombol kartunya', strpos($idx, '[?&]talent=') !== false && strpos($idx, "querySelector('.btn-chat')") !== false && strpos($idx, 'kf-sorot') !== false);
cek('kartu yang dituju diberi sorotan', strpos(file_get_contents(__DIR__ . '/../assets/css/beranda.css'), '.talent-card.kf-sorot') !== false);
cek('rewrite profil ada di .htaccess', strpos(file_get_contents(__DIR__ . '/../.htaccess'), 'RewriteRule ^talent/([0-9]+)') !== false);

echo "\n== Tombol bagikan di dashboard dan aplikasi ==\n";
$dash = file_get_contents(__DIR__ . '/../dashboard-talent.php');
cek('dashboard memuat profil.php', strpos($dash, "includes/profil.php") !== false);
cek('kartu bagikan ada dengan data JSON', strpos($dash, 'id="bagiProfil" data-bagi=') !== false);
foreach (['salin', 'instagram', 'tiktok', 'x', 'lainnya'] as $ke) {
    cek('tombol bagikan ' . $ke . ' ada', strpos($dash, 'data-bagi-ke="' . $ke . '"') !== false);
}
cek('talent yang belum tayang melihat penjelasan, bukan tombol', strpos($dash, 'if (!$profilPublik)') !== false);
cek('skrip bagikan dimuat', strpos($dash, 'assets/js/bagikan-profil.js') !== false);
$js = file_get_contents(__DIR__ . '/../assets/js/bagikan-profil.js');
cek('gambar Story dibuat 1080x1920 di browser', strpos($js, 'W = 1080, H = 1920') !== false && strpos($js, 'toBlob') !== false);
cek('X memakai intent resmi dengan teks dan tautan', strpos($js, 'twitter.com/intent/tweet?text=') !== false);
cek('HP yang mendukung mengirim gambar lewat lembar bagikan', strpos($js, 'navigator.canShare') !== false && strpos($js, 'files: [berkas]') !== false);
cek('tidak ada gambar yang diunggah ke server', strpos($js, 'fetch(') === false && strpos($js, 'XMLHttpRequest') === false);
$api = file_get_contents(__DIR__ . '/../api/rute-talent-akun.php');
cek('API dashboard mengirim tautan profil untuk aplikasi', strpos($api, "'profil_publik' =>") !== false && strpos($api, 'talent_url_profil(') !== false);

echo "\n== Bersih-bersih ==\n";
$pdo->prepare('DELETE FROM talents WHERE id = ?')->execute([$idUji]);
cek('data uji dihapus', (int) $pdo->query("SELECT COUNT(*) FROM talents WHERE email LIKE 'uji-profil-%@contoh.invalid'")->fetchColumn() === 0);

echo "\n----------------------------------------\n";
echo "Lulus: $lulus   Gagal: $gagal\n";
echo "----------------------------------------\n\n";
if (PHP_SAPI === 'cli') { exit($gagal === 0 ? 0 : 1); }
