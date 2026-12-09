<?php
/**
 * Uji pengumuman "belum lolos" ke talent, tahap tes maupun wawancara.
 *
 * Aturannya: talent melihat pesan permintaan maaf hanya setelah admin menekan
 * tombol Umumkan untuk dia (kolom talents.tolak_*). Keputusan "Belum lolos"
 * di hasil tes saja tidak menampilkan apa pun. Uji ini memakai satu talent
 * contoh lewat HTTP sungguhan lalu menghapusnya.
 *
 * Jalankan dari CLI:  php tests/uji-tes-belum-lolos.php
 */
if (PHP_SAPI !== 'cli' && !defined('TC_UJI_HTTP')) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/tes.php';

$lulus = 0;
$gagal = 0;

function cek(string $nama, bool $benar, string $info = ''): void
{
    global $lulus, $gagal;
    if ($benar) { $lulus++; echo "  ok   $nama\n"; }
    else { $gagal++; echo "  GAGAL $nama $info\n"; }
}

function panggil(string $jalur, ?array $isi = null): array
{
    static $toples = null;
    if ($toples === null) {
        $toples = tempnam(sys_get_temp_dir(), 'tc-uji-bl-cookie');
    }
    $ch = curl_init(rtrim(APP_URL, '/') . $jalur);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT => 25,
        CURLOPT_COOKIEJAR => $toples,
        CURLOPT_COOKIEFILE => $toples,
    ]);
    if ($isi !== null) {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($isi));
    }
    $badan = (string) curl_exec($ch);
    $kode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ['kode' => $kode, 'badan' => $badan];
}

$pdo = temancerita_db();
$pesanTes = seleksi_pesan_tolak('tes');
$pesanWaw = seleksi_pesan_tolak('wawancara');
$judul = $pesanTes['judul'];

echo "\n== Aturan (tanpa HTTP) ==\n";
cek('fungsi seleksi ada', function_exists('seleksi_ditolak') && function_exists('seleksi_tolak') && function_exists('seleksi_batal_tolak'));
cek('pesan diawali permintaan maaf', str_starts_with($judul, 'Mohon maaf') && $pesanWaw['judul'] === $judul);
cek('pesan tahap tes dan wawancara berbeda isinya', $pesanTes['isi'] !== $pesanWaw['isi'] && strpos($pesanWaw['isi'], 'wawancara') !== false);
cek('pesan tidak menyebut angka', preg_match('/\d/', $pesanTes['isi'] . $pesanTes['tutup'] . $pesanWaw['isi']) !== 1);
cek('talent tanpa tolak_pada tidak ditolak', seleksi_ditolak(['tolak_tahap' => 'tes', 'tolak_pada' => null]) === false);
cek('talent dengan tahap asing tidak ditolak', seleksi_ditolak(['tolak_tahap' => 'lain', 'tolak_pada' => '2026-09-16 10:00:00']) === false);
cek('talent tahap tes ditolak', seleksi_ditolak(['tolak_tahap' => 'tes', 'tolak_pada' => '2026-09-16 10:00:00']) === true);
cek('talent tahap wawancara ditolak', seleksi_ditolak(['tolak_tahap' => 'wawancara', 'tolak_pada' => '2026-09-16 10:00:00']) === true);
cek('null aman', seleksi_ditolak(null) === false);
$u = seleksi_tolak($pdo, 0, 'tes', 'uji');
cek('talent tidak ada ditolak fungsi', $u['ok'] === false);
$u = seleksi_tolak($pdo, 1, 'entah', 'uji');
cek('tahap asing ditolak fungsi', $u['ok'] === false);
cek('tahap dari keputusan: tidak -> tes', tes_tahap_tolak('tidak') === 'tes');
cek('tahap dari keputusan: lulus dan cadangan -> wawancara', tes_tahap_tolak('lulus') === 'wawancara' && tes_tahap_tolak('cadangan') === 'wawancara');
cek('tahap dari keputusan: menunggu -> belum bisa', tes_tahap_tolak('menunggu') === null && tes_tahap_tolak('') === null);

echo "\n== Isi berkas ==\n";
$dash = (string) file_get_contents(__DIR__ . '/../dashboard-talent.php');
$tesP = (string) file_get_contents(__DIR__ . '/../tes-talent.php');
$adm = (string) file_get_contents(__DIR__ . '/../admin/tes-hasil.php');
$idx = (string) file_get_contents(__DIR__ . '/../admin/index.php');
cek('dashboard memakai seleksi_ditolak', strpos($dash, 'seleksi_ditolak($talent)') !== false && strpos($dash, 'class="kartu tes-belum"') !== false);
cek('halaman tes memakai seleksi_ditolak', strpos($tesP, 'seleksi_ditolak($talent)') !== false);
cek('hasil tes: tombol Umumkan di bawah Periksa', preg_match('/Periksa<\/a>\s*<\?php \$tahapB = tes_tahap_tolak/', $adm) === 1);
cek('hasil tes: tahap diambil dari keputusan', strpos($adm, "seleksi_tolak(\$pdo, (int) \$bar['talent_id'], (string) tes_tahap_tolak(") !== false);
cek('hasil tes: label tombol beda untuk tahap wawancara', strpos($adm, "'Umumkan belum lolos' : 'Umumkan belum lolos wawancara'") !== false);
cek('hasil tes: sakelar global sudah tidak ada', strpos($adm, 'tes_umumkan_belum_lolos') === false && strpos($adm, 'Pesan belum lolos:') === false);
cek('halaman Talent: tidak ada tombol belum lolos (hanya di Hasil Tes)', strpos($idx, 'tolak_wawancara') === false && strpos($idx, 'Umumkan belum lolos') === false);

echo "\n== Alur HTTP sungguhan ==\n";
/* Sisa akun uji dari jalan sebelumnya dibersihkan dulu. Kalau suite ini mati
   di tengah, akunnya tertinggal dan jalan berikutnya bisa gagal karena
   keadaan sisa, bukan karena ada yang rusak. Syaratnya dua sekaligus, nama
   persis dan email berakhiran .invalid, supaya tidak mungkin kena talent
   sungguhan. */
$sisaBl = $pdo->prepare('DELETE FROM talents WHERE name = ? AND email LIKE ?');
$sisaBl->execute(['Talent Uji Pengumuman', '%@contoh.invalid']);
if ($sisaBl->rowCount() > 0) {
    echo '  (dibersihkan ' . $sisaBl->rowCount() . ' sisa akun uji)' . PHP_EOL;
}

$emailUji = 'uji-bl-' . bin2hex(random_bytes(6)) . '@contoh.invalid';
$sandi = 'sandi-uji-' . bin2hex(random_bytes(4));
$pdo->prepare(
    'INSERT INTO talents (name, email, phone, password_hash, age, gender, city, is_approved, is_active, is_verified)
     VALUES (?, ?, ?, ?, ?, ?, ?, 0, 1, 1)'
)->execute(['Talent Uji Pengumuman', $emailUji, '081200000003', password_hash($sandi, PASSWORD_DEFAULT), 24, 'perempuan', 'Kota Uji']);
$talentId = (int) $pdo->lastInsertId();
/* Suite ini menguji tes Angkatan 1 (tes-talent.php). Sejak 11 Okt 2026 pendaftar
   Batch 2 dialihkan ke tes-batch2.php, jadi akun ujinya dibuat sebagai Angkatan 1. */
$pdo->prepare("UPDATE talents SET created_at = '2026-09-01 10:00:00' WHERE id = ?")->execute([$talentId]);
cek('talent contoh dibuat', $talentId > 0);

try {
    $pdo->prepare(
        'INSERT INTO tes_hasil (talent_id, mulai_pada, selesai_pada, jawaban, nilai_a, nilai_b, nilai_total, status, keputusan, created_at)
         VALUES (?, DATE_SUB(NOW(), INTERVAL 40 MINUTE), DATE_SUB(NOW(), INTERVAL 12 MINUTE), ?, 10, 20, 30, \'dinilai\', \'tidak\', NOW())'
    )->execute([$talentId, '{"a1":"a"}']);
    $hasilId = (int) $pdo->lastInsertId();

    $r = panggil('/login-talent.php');
    preg_match('/name="csrf_token" value="([^"]+)"/', $r['badan'], $m);
    $r = panggil('/login-talent.php', ['csrf_token' => $m[1] ?? '', 'email' => $emailUji, 'password' => $sandi]);
    cek('masuk sebagai talent contoh', $r['kode'] === 302, 'status ' . $r['kode']);

    /* Keputusan "tidak" saja: belum ada yang tampil. */
    $r = panggil('/dashboard-talent.php');
    cek('dashboard terbuka', $r['kode'] === 200, 'status ' . $r['kode']);
    cek('belum diumumkan: dashboard tanpa pesan', strpos($r['badan'], $judul) === false && strpos($r['badan'], 'class="kartu tes-belum"') === false);
    $posBl = stripos($r['badan'], 'Belum lolos');
    cek('belum diumumkan: dashboard tidak menyebut keputusan', $posBl === false, $posBl === false ? '' : 'konteks: ' . preg_replace('/\s+/', ' ', substr($r['badan'], max(0, $posBl - 120), 240)));
    if (tes_dibuka($pdo)) {
        $r = panggil('/tes-talent.php');
        cek('belum diumumkan: halaman tes tampil "sudah masuk" biasa', $r['kode'] === 200 && strpos($r['badan'], 'Jawaban kamu sudah masuk') !== false && strpos($r['badan'], $judul) === false);
    }

    /* Admin menekan Umumkan (tahap tes). */
    $u = seleksi_tolak($pdo, $talentId, 'tes', 'uji-admin');
    cek('umumkan tahap tes berhasil', $u['ok'] === true);
    $r = panggil('/dashboard-talent.php');
    cek('diumumkan: dashboard menampilkan judul pesan', strpos($r['badan'], $judul) !== false);
    cek('diumumkan: isi tahap tes yang tampil', strpos($r['badan'], e($pesanTes['isi'])) !== false && strpos($r['badan'], e($pesanTes['tutup'])) !== false);
    cek('diumumkan: kotaknya di atas daftar langkah', strpos($r['badan'], 'kartu tes-belum') < strpos($r['badan'], 'kartu langkah'));
    cek('diumumkan: peringatan "akunmu belum disetujui" disembunyikan', strpos($r['badan'], 'Akunmu belum disetujui') === false);
    cek('nilai tidak pernah ditampilkan ke talent', strpos($r['badan'], '30 dari 100') === false);
    if (tes_dibuka($pdo)) {
        $r = panggil('/tes-talent.php');
        cek('diumumkan: halaman tes menampilkan pesan yang sama', $r['kode'] === 200 && strpos($r['badan'], $judul) !== false && strpos($r['badan'], 'Jawaban kamu sudah masuk') === false);
    }

    /* Admin menarik pengumuman. */
    seleksi_batal_tolak($pdo, $talentId);
    $r = panggil('/dashboard-talent.php');
    cek('ditarik: dashboard tanpa pesan lagi', strpos($r['badan'], $judul) === false);

    /* Keputusan diubah ke lulus setelah diumumkan: pengumuman tahap tes ikut dicabut. */
    seleksi_tolak($pdo, $talentId, 'tes', 'uji-admin');
    $n = tes_nilai_admin($pdo, $hasilId, ['c1' => 3, 'c2' => 3, 'c3' => 3, 'c4' => 3], 'lulus', '', 'uji-admin');
    $tal = $pdo->query('SELECT tolak_tahap, tolak_pada FROM talents WHERE id = ' . $talentId)->fetch(PDO::FETCH_ASSOC);
    cek('keputusan diubah ke lulus: pengumuman tahap tes dicabut otomatis', $n['ok'] === true && empty($tal['tolak_pada']));
    $r = panggil('/dashboard-talent.php');
    cek('setelah lulus: dashboard tanpa pesan', strpos($r['badan'], $judul) === false);

    /* Tahap wawancara: tidak bergantung pada hasil tes. */
    $u = seleksi_tolak($pdo, $talentId, 'wawancara', 'uji-admin');
    $r = panggil('/dashboard-talent.php');
    cek('wawancara: dashboard menampilkan pesan', $u['ok'] === true && strpos($r['badan'], $judul) !== false);
    cek('wawancara: isi yang tampil versi wawancara', strpos($r['badan'], e($pesanWaw['isi'])) !== false && strpos($r['badan'], e($pesanTes['isi'])) === false);
    $n = tes_nilai_admin($pdo, $hasilId, ['c1' => 3, 'c2' => 3, 'c3' => 3, 'c4' => 3], 'cadangan', '', 'uji-admin');
    $tal = $pdo->query('SELECT tolak_tahap, tolak_pada FROM talents WHERE id = ' . $talentId)->fetch(PDO::FETCH_ASSOC);
    cek('mengubah keputusan tes tidak menyentuh pengumuman wawancara', $tal['tolak_tahap'] === 'wawancara' && !empty($tal['tolak_pada']));
    seleksi_batal_tolak($pdo, $talentId);
    $r = panggil('/dashboard-talent.php');
    cek('wawancara ditarik: dashboard bersih', strpos($r['badan'], $judul) === false);
} finally {
    $pdo->prepare('DELETE FROM tes_hasil WHERE talent_id = ?')->execute([$talentId]);
    $pdo->prepare('DELETE FROM talents WHERE id = ?')->execute([$talentId]);
    $pdo->prepare('DELETE FROM login_attempts WHERE identifier = ?')->execute(['talent:' . $emailUji]);
    $sisa = (int) $pdo->query('SELECT COUNT(*) FROM talents WHERE id = ' . $talentId)->fetchColumn();
    cek('talent contoh dan hasilnya dihapus', $sisa === 0);
}

echo "\n:: Pengumuman massal dan dashboard setelah diterima ::\n";

require_once __DIR__ . '/../includes/seleksi.php';

cek('fungsi pengumuman massal tersedia', function_exists('seleksi_tolak_massal'));

/* Menghitung dulu tanpa mengubah apa pun. Tombol yang mengabari ratusan orang
   tidak boleh ditekan sambil menebak berapa yang kena. */
$sebelumTolak = (int) $pdo->query('SELECT COUNT(*) FROM talents WHERE tolak_pada IS NOT NULL')->fetchColumn();
$intip = seleksi_tolak_massal($pdo, 'tes', 'uji', false);
$sesudahIntip = (int) $pdo->query('SELECT COUNT(*) FROM talents WHERE tolak_pada IS NOT NULL')->fetchColumn();

cek('menghitung dulu tidak mengubah satu baris pun', $sebelumTolak === $sesudahIntip,
    $sebelumTolak . ' jadi ' . $sesudahIntip);
cek('angka yang dihitung masuk akal', isset($intip['jumlah']) && $intip['jumlah'] >= 0);
cek('menghitung tidak melaporkan ada yang diubah', ($intip['diubah'] ?? -1) === 0);

/* Yang sudah diterima tidak boleh ikut kena, apa pun keadaannya. */
$syaratMassal = (int) $pdo->query(
    "SELECT COUNT(*) FROM talents WHERE is_approved = 1 AND arsip_pada IS NULL AND tolak_pada IS NULL"
)->fetchColumn();
$totalSasaran = (int) $pdo->query(
    "SELECT COUNT(*) FROM talents WHERE is_approved = 0 AND arsip_pada IS NULL AND tolak_pada IS NULL"
)->fetchColumn();
cek('yang dihitung persis yang belum disetujui dan belum dikabari',
    $intip['jumlah'] === $totalSasaran, $intip['jumlah'] . ' vs ' . $totalSasaran);
cek('talent yang sudah diterima tidak masuk hitungan',
    $syaratMassal === 0 || $intip['jumlah'] !== $syaratMassal + $totalSasaran);

cek('tahap yang tidak dikenal ditolak',
    seleksi_tolak_massal($pdo, 'ngarang', 'uji', true)['jumlah'] === 0);

/* ── Isi berkas ── */
$isiDash = (string) @file_get_contents(__DIR__ . '/../dashboard-talent.php');
$isiCfg  = (string) @file_get_contents(__DIR__ . '/../includes/config.php');
$isiAdm  = (string) @file_get_contents(__DIR__ . '/../admin/tes-hasil.php');

cek('tautan grup talent aktif ada di config', strpos($isiCfg, "define('GRUP_TALENT_AKTIF'") !== false);
cek('tautannya benar-benar terisi', defined('GRUP_TALENT_AKTIF') && GRUP_TALENT_AKTIF !== '');
cek('tautannya menunjuk undangan grup WhatsApp',
    defined('GRUP_TALENT_AKTIF') && strpos(GRUP_TALENT_AKTIF, 'chat.whatsapp.com') !== false);

/* Talent yang sudah diterima tidak boleh lagi melihat langkah tes. Langkah
   yang tidak bisa dikerjakan lagi cuma bikin dashboard terasa belum beres. */
preg_match('/if \\(\\$disetujui\\) \\{(.*?)\\n\\} else \\{/s', $isiDash, $cabang);
$cabangDiterima = $cabang[1] ?? '';
cek('cabang untuk yang sudah diterima ada', $cabangDiterima !== '');
cek('yang sudah diterima tidak lagi melihat langkah tes',
    strpos($cabangDiterima, 'tesBuka') === false && strpos($cabangDiterima, 'tes-talent.php') === false);
cek('yang sudah diterima diajak gabung grup talent aktif',
    strpos($cabangDiterima, 'GRUP_TALENT_AKTIF') !== false);
cek('grup lama hanya untuk yang belum disetujui',
    strpos($cabangDiterima, '$waLink') === false);

cek('tombol pengumuman massal ada di halaman Hasil Tes',
    strpos($isiAdm, 'value="umumkan_massal"') !== false);
cek('tombol massal minta konfirmasi dulu',
    preg_match('/umumkan_massal/', $isiAdm) === 1 && strpos($isiAdm, 'Umumkan belum lolos ke') !== false);
cek('jumlahnya ditampilkan sebelum tombolnya ditekan',
    strpos($isiAdm, '$belumDikabari') !== false);
/* Diperiksa di dalam formulirnya, bukan di seluruh berkas. Nama aksinya juga
   muncul di penangan POST di bagian atas berkas, jadi membandingkan posisi
   kemunculan pertama selalu meleset. */
preg_match('/<form[^>]*>(?:(?!<\\/form>).)*umumkan_massal(?:(?!<\\/form>).)*<\\/form>/s', $isiAdm, $formMassal);
$fm = $formMassal[0] ?? '';
cek('formulir pengumuman massal ketemu', $fm !== '');
cek('formulir massal memakai CSRF', strpos($fm, 'csrf_field()') !== false);
cek('formulir massal dikirim lewat POST', stripos($fm, 'method="post"') !== false);
cek('formulir massal minta konfirmasi dulu', strpos($fm, 'confirm(') !== false);


/* ── Tombol grup baru dibedakan dengan warna ──────────────────────────────

   Talent yang sudah diterima pernah dikirimi link grup pendaftar. Kalau
   tombol grup yang baru bentuknya sama persis dengan yang dulu, mereka
   mengira itu link lama dan tidak mengkliknya. Warnanya dibedakan supaya
   tidak perlu ada yang menjelaskan satu per satu. */

echo "\n== Tombol grup baru dibedakan warnanya ==\n";

cek('langkah grup baru ditandai hijau', strpos($cabangDiterima, "'hijau'") !== false);
cek('langkah grup baru diberi label Grup baru', strpos($cabangDiterima, "'baru'") !== false);

/* Hijau khusus untuk link yang baru. Kalau dipakai di lebih dari satu
   langkah, warnanya berhenti berarti apa-apa. */
cek('hijau cuma dipakai untuk satu langkah',
    substr_count($isiDash, "'hijau'   => true") === 1,
    substr_count($isiDash, "'hijau'   => true") . ' langkah');

cek('tombol dirender dengan kelas hijau', strpos($isiDash, "!empty(\$l['hijau']) ? 'hijau'") !== false);
cek('kelas .dt-tombol.hijau punya aturan warnanya', strpos($isiDash, '.dt-tombol.hijau{') !== false);
cek('label Grup baru punya aturan tampilannya', strpos($isiDash, '.langkah-baru{') !== false);
cek('ikon langkahnya ikut hijau', strpos($isiDash, "!empty(\$l['hijau']) ? '#3DDC84'") !== false);

/* Isi terang dengan tulisan gelap, pola yang sama dengan tombol utama.
   Tulisan putih di atas hijau terang kontrasnya terlalu tipis untuk
   huruf sekecil ini. */
preg_match('/\.dt-tombol\.hijau\{([^}]*)\}/', $isiDash, $mHijau);
$aturanHijau = $mHijau[1] ?? '';
cek('tombol hijau berisi penuh, bukan cuma garis', strpos($aturanHijau, 'background:#3DDC84') !== false, $aturanHijau);
cek('tulisan di tombol hijau berwarna gelap', strpos($aturanHijau, 'color:#06361C') !== false, $aturanHijau);
cek('tombol hijau tidak memakai tulisan putih', stripos($aturanHijau, 'color:#FFF') === false, $aturanHijau);

/* Tombol putih tetap dipakai di tempat lain. Kalau semua tombol ikut hijau,
   yang baru tidak lagi menonjol. */
cek('tombol putih lama tidak ikut diubah', strpos($isiDash, '.dt-tombol.utama{background:#FFF') !== false);

echo "\nHasil: $lulus lulus, $gagal gagal\n";
if (PHP_SAPI === 'cli') {
    exit($gagal > 0 ? 1 : 0);
}
