<?php
/**
 * Uji pengaman pengumpulan tes seleksi.
 *
 * Latar: tiga talent tesnya terkunci setelah menjawab satu soal, dalam 13
 * sampai 26 detik, tanpa waktu habis. Formulirnya terkirim tanpa mereka
 * benar-benar bermaksud mengumpulkan. Uji ini memastikan hal itu tidak bisa
 * terjadi lagi, lewat HTTP sungguhan dengan cookie dan token CSRF seperti
 * browser, memakai satu talent contoh yang dihapus di akhir.
 *
 * Jalankan dari CLI:  php tests/uji-tes-kumpul.php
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
        $toples = tempnam(sys_get_temp_dir(), 'tc-uji-tes-cookie');
    }
    $ch = curl_init(rtrim(APP_URL, '/') . $jalur);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT => 25,
        CURLOPT_COOKIEJAR => $toples,
        CURLOPT_COOKIEFILE => $toples,
        CURLOPT_HEADER => true,
    ]);
    if ($isi !== null) {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($isi));
    }
    $mentah = (string) curl_exec($ch);
    $kode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $ukuranKepala = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);
    $kepala = substr($mentah, 0, $ukuranKepala);
    $badan = substr($mentah, $ukuranKepala);
    $lokasi = preg_match('/^Location:\s*(.+)$/mi', $kepala, $m) === 1 ? trim($m[1]) : '';
    return ['kode' => $kode, 'badan' => $badan, 'lokasi' => $lokasi];
}

function token_dari(string $badan): string
{
    return preg_match('/name="csrf_token" value="([^"]+)"/', $badan, $m) === 1 ? $m[1] : '';
}

/** Jawaban lengkap untuk semua soal, dipakai untuk kasus "semua terisi". */
function jawaban_lengkap(): array
{
    $j = [];
    foreach (TES_SOAL_A as $s) { $j[$s['id']] = $s['kunci']; }
    foreach (TES_SOAL_B as $s) { $j[$s['id']] = array_key_first($s['opsi']); }
    foreach (TES_SOAL_C as $s) { $j[$s['id']] = 'Jawaban esai contoh untuk pengujian otomatis.'; }
    return $j;
}

$pdo = temancerita_db();

echo "\n== Aturan boleh kumpul (tanpa HTTP) ==\n";
cek('fungsi tes_boleh_kumpul ada', function_exists('tes_boleh_kumpul'));
$p = tes_boleh_kumpul([], false, false);
cek('kosong semua, tidak yakin, waktu masih ada -> tidak boleh', $p['boleh'] === false && $p['kurang'] === tes_jumlah_soal(), json_encode($p));
$p = tes_boleh_kumpul(['a1' => 'a'], false, false);
cek('satu soal terjawab tanpa yakin -> tidak boleh, kurang ' . (tes_jumlah_soal() - 1), $p['boleh'] === false && $p['kurang'] === tes_jumlah_soal() - 1, json_encode($p));
$p = tes_boleh_kumpul(['a1' => 'a'], false, true);
cek('satu soal terjawab tapi yakin -> boleh', $p['boleh'] === true);
$p = tes_boleh_kumpul(['a1' => 'a'], true, false);
cek('waktu habis -> boleh walau tidak lengkap dan tidak yakin', $p['boleh'] === true);
$p = tes_boleh_kumpul(jawaban_lengkap(), false, false);
cek('semua terisi -> boleh tanpa perlu yakin', $p['boleh'] === true && $p['kurang'] === 0, json_encode($p));

echo "\n== Isi halaman tes ==\n";
$src = (string) file_get_contents(__DIR__ . '/../tes-talent.php');
cek('tombol kumpulkan bukan lagi tombol submit', strpos($src, 'type="button" class="btn btn-primary" id="tombolKirim"') !== false);
preg_match('/id="formTes".*?<\/form>/s', $src, $mSrc);
cek('tidak ada tombol submit di dalam formulir tes', isset($mSrc[0]) && strpos($mSrc[0], 'type="submit"') === false);
cek('ada kolom tersembunyi yakin', strpos($src, 'name="yakin" id="yakinKumpul" value="0"') !== false);
cek('kotak Kumpulkan tidak lagi menempel di bawah layar', strpos($src, '.tes-kirim{position:sticky') === false);
cek('Enter di pilihan jawaban dicegah mengirim formulir', strpos($src, "ev.key === 'Enter' && ev.target.tagName !== 'TEXTAREA'") !== false);
cek('submit event ditahan kecuali lewat kirim()', strpos($src, "if (!dikirim) { ev.preventDefault(); }") !== false);
cek('kotak konfirmasi di halaman menyebut soal yang kosong', strpos($src, 'Masih ada \' + kosong.length + \' soal yang kosong') !== false);
cek('pilihan utama di kotak konfirmasi adalah lanjut mengisi', strpos($src, "'Lanjut isi soal yang kosong'") !== false);
cek('server memakai tes_boleh_kumpul', strpos($src, 'tes_boleh_kumpul($jawaban, $habis') !== false);
cek('nomor soal menyebut total', strpos($src, 'Soal <?= $nomor ?> dari <?= $totalSoal ?>') !== false);
cek('aturan pembuka menjelaskan gulir ke bawah', strpos($src, 'Gulir ke bawah untuk soal berikutnya') !== false);

$dibuka = tes_dibuka($pdo);
if (!$dibuka) {
    echo "\n  (tes sedang ditutup admin, bagian HTTP dilewati)\n";
} else {
    echo "\n== Alur HTTP sungguhan ==\n";
    $emailUji = 'uji-tes-' . bin2hex(random_bytes(6)) . '@contoh.invalid';
    $sandi = 'sandi-uji-' . bin2hex(random_bytes(4));
    $pdo->prepare(
        'INSERT INTO talents (name, email, phone, password_hash, age, gender, city, is_approved, is_active, is_verified)
         VALUES (?, ?, ?, ?, ?, ?, ?, 0, 1, 1)'
    )->execute(['Talent Uji Tes', $emailUji, '081200000001', password_hash($sandi, PASSWORD_DEFAULT), 23, 'perempuan', 'Kota Uji']);
    $talentId = (int) $pdo->lastInsertId();
/* Suite ini menguji tes Angkatan 1 (tes-talent.php). Sejak 11 Okt 2026 pendaftar
   Batch 2 dialihkan ke tes-batch2.php, jadi akun ujinya dibuat sebagai Angkatan 1. */
$pdo->prepare("UPDATE talents SET created_at = '2026-09-01 10:00:00' WHERE id = ?")->execute([$talentId]);
    cek('talent contoh dibuat', $talentId > 0);

    try {
        $r = panggil('/login-talent.php');
        $tok = token_dari($r['badan']);
        cek('halaman masuk talent terbuka', $r['kode'] === 200 && $tok !== '');
        $r = panggil('/login-talent.php', ['csrf_token' => $tok, 'email' => $emailUji, 'password' => $sandi]);
        cek('masuk berhasil (dialihkan)', $r['kode'] === 302, 'status ' . $r['kode']);

        $r = panggil('/tes-talent.php');
        cek('layar pembuka tes terbuka', $r['kode'] === 200 && strpos($r['badan'], 'Mulai tes sekarang') !== false, 'status ' . $r['kode']);
        cek('layar pembuka menyebut tombol Kumpulkan ada di paling bawah', strpos($r['badan'], 'Tombol Kumpulkan ada di paling bawah') !== false);
        $tok = token_dari($r['badan']);
        $r = panggil('/tes-talent.php', ['csrf_token' => $tok, 'aksi' => 'mulai']);
        cek('mulai tes dialihkan ke layar kerja', $r['kode'] === 302 && strpos($r['lokasi'], 'kerja=1') !== false, $r['kode'] . ' ' . $r['lokasi']);

        $r = panggil('/tes-talent.php?kerja=1');
        $badan = $r['badan'];
        cek('layar kerja terbuka', $r['kode'] === 200 && strpos($badan, 'id="formTes"') !== false);
        cek('semua soal tampil dengan nomor dari total', substr_count($badan, 'dari ' . tes_jumlah_soal() . '</div>') === tes_jumlah_soal(), (string) substr_count($badan, 'dari ' . tes_jumlah_soal() . '</div>'));
        cek('tidak ada tombol submit di formulir', preg_match('/<form method="post" id="formTes".*?<\/form>/s', $badan, $mf) === 1 && strpos($mf[0], 'type="submit"') === false);
        cek('kotak konfirmasi ada di halaman', strpos($badan, 'id="dialogKumpul"') !== false);
        cek('petunjuk gulir ke bawah tampil', strpos($badan, 'gulir ke bawah untuk soal berikutnya') !== false);
        $tok = token_dari($badan);

        /* Kasus yang terjadi: formulir terkirim setelah satu soal, tanpa lewat kotak konfirmasi. */
        $r = panggil('/tes-talent.php', ['csrf_token' => $tok, 'aksi' => 'kumpulkan', 'j' => ['a1' => 'a']]);
        cek('kiriman satu soal tanpa yakin: tidak dialihkan ke halaman selesai', $r['kode'] === 200, 'status ' . $r['kode'] . ' ' . $r['lokasi']);
        cek('halaman menjelaskan jawaban tersimpan tapi belum dikumpulkan', strpos($r['badan'], 'belum dikumpulkan karena masih ada ' . (tes_jumlah_soal() - 1) . ' soal yang kosong') !== false);
        cek('layar kerja tetap tampil, bukan layar selesai', strpos($r['badan'], 'id="formTes"') !== false && strpos($r['badan'], 'Jawaban kamu sudah masuk') === false);
        $baris = tes_hasil_talent($pdo, $talentId);
        cek('di database tes masih berjalan', $baris !== null && $baris['status'] === 'berjalan', (string) ($baris['status'] ?? 'null'));
        $jw = json_decode((string) $baris['jawaban'], true) ?: [];
        cek('jawaban soal pertama tetap tersimpan', ($jw['a1'] ?? '') === 'a');
        cek('jawaban yang dipilih tampil terpilih lagi di layar kerja', preg_match('/name="j\[a1\]" value="a" checked/', $r['badan']) === 1);

        /* Kiriman dengan bidang yakin tapi nilainya bukan 1 juga ditolak. */
        $tok = token_dari($r['badan']);
        $r = panggil('/tes-talent.php', ['csrf_token' => $tok, 'aksi' => 'kumpulkan', 'yakin' => '0', 'j' => ['a1' => 'a']]);
        $baris = tes_hasil_talent($pdo, $talentId);
        cek('yakin=0 tetap tidak mengunci', $r['kode'] === 200 && $baris['status'] === 'berjalan');

        /* Kalau talent memang memilih "Tetap kumpulkan", kirimannya diterima. */
        $tok = token_dari($r['badan']);
        $r = panggil('/tes-talent.php', ['csrf_token' => $tok, 'aksi' => 'kumpulkan', 'yakin' => '1', 'j' => ['a1' => 'a']]);
        cek('dengan yakin=1 dialihkan ke halaman selesai', $r['kode'] === 302 && strpos($r['lokasi'], 'selesai=1') !== false, $r['kode'] . ' ' . $r['lokasi']);
        $baris = tes_hasil_talent($pdo, $talentId);
        cek('di database tes selesai tanpa tanda waktu habis', $baris['status'] === 'selesai' && (int) $baris['waktu_habis'] === 0);
        $r = panggil('/tes-talent.php?selesai=1');
        cek('halaman selesai tampil', strpos($r['badan'], 'Jawaban kamu sudah masuk') !== false);

        /* Semua terisi: tidak perlu yakin. */
        tes_reset($pdo, $talentId);
        $r = panggil('/tes-talent.php');
        $tok = token_dari($r['badan']);
        panggil('/tes-talent.php', ['csrf_token' => $tok, 'aksi' => 'mulai']);
        $r = panggil('/tes-talent.php?kerja=1');
        $tok = token_dari($r['badan']);
        $r = panggil('/tes-talent.php', ['csrf_token' => $tok, 'aksi' => 'kumpulkan', 'j' => jawaban_lengkap()]);
        $baris = tes_hasil_talent($pdo, $talentId);
        cek('semua soal terisi tanpa yakin: langsung diterima', $r['kode'] === 302 && $baris['status'] === 'selesai', $r['kode'] . ' ' . $baris['status']);
        cek('nilai bagian A penuh karena memakai kunci', (int) $baris['nilai_a'] === TES_MAKS_A, (string) $baris['nilai_a']);

        /* Waktu habis: kiriman tidak lengkap tetap diterima, ditandai waktu habis. */
        tes_reset($pdo, $talentId);
        $r = panggil('/tes-talent.php');
        $tok = token_dari($r['badan']);
        panggil('/tes-talent.php', ['csrf_token' => $tok, 'aksi' => 'mulai']);
        $pdo->prepare('UPDATE tes_hasil SET mulai_pada = DATE_SUB(NOW(), INTERVAL ? SECOND) WHERE talent_id = ?')
            ->execute([TES_DURASI_MENIT * 60 + 30, $talentId]);
        $r = panggil('/tes-talent.php?kerja=1');
        $tok = token_dari($r['badan']);
        cek('dalam masa toleransi layar kerja masih terbuka', $tok !== '' && strpos($r['badan'], 'id="formTes"') !== false);
        $r = panggil('/tes-talent.php', ['csrf_token' => $tok, 'aksi' => 'kumpulkan', 'j' => ['a1' => 'a']]);
        $baris = tes_hasil_talent($pdo, $talentId);
        cek('waktu habis: kiriman satu soal tanpa yakin diterima', $r['kode'] === 302 && $baris['status'] === 'selesai', $r['kode'] . ' ' . $baris['status']);
        cek('ditandai waktu habis', (int) $baris['waktu_habis'] === 1);

        /* Setelah selesai, kiriman lagi ditolak. */
        $r = panggil('/tes-talent.php');
        $tok = token_dari($r['badan']);
        $r = panggil('/tes-talent.php', ['csrf_token' => $tok, 'aksi' => 'kumpulkan', 'yakin' => '1', 'j' => jawaban_lengkap()]);
        $baris = tes_hasil_talent($pdo, $talentId);
        $jw = json_decode((string) $baris['jawaban'], true) ?: [];
        cek('tes yang sudah selesai tidak bisa ditimpa', count($jw) === 1 && $r['kode'] === 200);
    } finally {
        $pdo->prepare('DELETE FROM tes_hasil WHERE talent_id = ?')->execute([$talentId]);
        $pdo->prepare('DELETE FROM talents WHERE id = ?')->execute([$talentId]);
        $pdo->prepare('DELETE FROM login_attempts WHERE identifier = ?')->execute(['talent:' . $emailUji]);
        $sisa = (int) $pdo->query('SELECT COUNT(*) FROM talents WHERE id = ' . $talentId)->fetchColumn();
        cek('talent contoh dan hasilnya dihapus', $sisa === 0);
    }
}

echo "\nHasil: $lulus lulus, $gagal gagal\n";
if (PHP_SAPI === 'cli') {
    exit($gagal > 0 ? 1 : 0);
}
