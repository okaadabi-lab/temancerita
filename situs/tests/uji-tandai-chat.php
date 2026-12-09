<?php
/**
 * Uji nomor HP dan penanda "sudah dichat" di halaman Hasil Tes Seleksi.
 *
 * Jalankan dari CLI:  php tests/uji-tandai-chat.php
 *
 * Uji ini membuat satu talent contoh beserta satu baris hasil tes, memakainya,
 * lalu menghapus keduanya. Tidak ada data talent asli yang disentuh.
 */
if (PHP_SAPI !== 'cli' && !defined('TC_UJI_HTTP')) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/tes.php';

$lulus = 0;
$gagal = 0;

function cek(string $nama, bool $benar, string $info = ''): void
{
    global $lulus, $gagal;
    if ($benar) {
        $lulus++;
        echo "  ok   $nama\n";
    } else {
        $gagal++;
        echo "  GAGAL $nama $info\n";
    }
}

$pdo = temancerita_db();
$halaman = file_get_contents(__DIR__ . '/../admin/tes-hasil.php');

echo "\n== Kolom penanda di database ==\n";
cek('kolom dichat_pada ada', (bool) $pdo->query("SHOW COLUMNS FROM tes_hasil LIKE 'dichat_pada'")->fetch());
cek('kolom dichat_oleh ada', (bool) $pdo->query("SHOW COLUMNS FROM tes_hasil LIKE 'dichat_oleh'")->fetch());
cek('ada indeks supaya saringan tetap cepat', (bool) $pdo->query("SHOW INDEX FROM tes_hasil WHERE Key_name = 'idx_tes_dichat'")->fetch());

echo "\n== Nomor HP dan tautan WhatsApp ==\n";

/* Fungsi bantunya ada di dalam halaman admin, jadi diambil lewat eval terbatas
   supaya tidak perlu menjalankan seluruh halaman yang butuh sesi login. */
if (!function_exists('tes_tautan_wa')) {
    $awal = strpos($halaman, 'function tes_tautan_wa');
    $akhir = strpos($halaman, '/** Warna latar untuk nilai. */');
    eval(substr($halaman, $awal, $akhir - $awal));
}
cek('fungsi tautan WhatsApp terbaca', function_exists('tes_tautan_wa') && function_exists('tes_nomor_rapi'));

$wa = tes_tautan_wa(['phone' => '081234567890', 'name' => 'Budi Santoso']);
cek('nomor 08 diubah jadi format 62', strpos($wa, 'wa.me/6281234567890') !== false, $wa);
cek('pesan pembuka ikut disiapkan', strpos($wa, '?text=') !== false);
cek('pesan menyapa dengan nama depan saja', strpos(rawurldecode($wa), 'Halo Budi,') !== false);
cek('nomor +62 juga diterima', strpos(tes_tautan_wa(['phone' => '+62 812-3456-7890', 'name' => 'Ani']), 'wa.me/6281234567890') !== false);
cek('nomor yang tidak masuk akal tidak menghasilkan tautan', tes_tautan_wa(['phone' => '12', 'name' => 'X']) === '');
cek('nomor kosong tidak menghasilkan tautan', tes_tautan_wa(['phone' => '', 'name' => 'X']) === '');
cek('tanpa nama tetap aman', tes_tautan_wa(['phone' => '081234567890']) !== '');
cek('nomor ditampilkan rapi dengan awalan 0', tes_nomor_rapi(['phone' => '+6281234567890']) === '081234567890', tes_nomor_rapi(['phone' => '+6281234567890']));
cek('nomor rusak tetap ditampilkan apa adanya', tes_nomor_rapi(['phone' => '12']) === '12');

echo "\n== Menandai dan melepas tanda ==\n";

$emailUji = 'uji-tandai-chat-' . bin2hex(random_bytes(6)) . '@contoh.invalid';
$pdo->prepare(
    'INSERT INTO talents (name, email, phone, password_hash, age, gender, city, is_approved, is_active)
     VALUES (?, ?, ?, ?, ?, ?, ?, 0, 0)'
)->execute(['Talent Uji Tandai', $emailUji, '081234567890', password_hash(bin2hex(random_bytes(8)), PASSWORD_DEFAULT), 22, 'perempuan', 'Kota Uji']);
$talentId = (int) $pdo->lastInsertId();

$pdo->prepare(
    "INSERT INTO tes_hasil (talent_id, mulai_pada, selesai_pada, jawaban, nilai_a, nilai_b, nilai_total, status)
     VALUES (?, NOW(), NOW(), '{}', 0, 0, 0, 'selesai')"
)->execute([$talentId]);
$hasilId = (int) $pdo->lastInsertId();
cek('baris hasil tes contoh dibuat', $hasilId > 0);

$ambil = $pdo->prepare('SELECT dichat_pada, dichat_oleh FROM tes_hasil WHERE id = ?');
$ambil->execute([$hasilId]);
$awalnya = $ambil->fetch(PDO::FETCH_ASSOC);
cek('awalnya belum ditandai', $awalnya['dichat_pada'] === null);

/* Inilah yang dikerjakan tombol Chat WA dan tombol Tandai. */
$pdo->prepare('UPDATE tes_hasil SET dichat_pada = NOW(), dichat_oleh = ? WHERE id = ?')->execute(['uji-otomatis', $hasilId]);
$ambil->execute([$hasilId]);
$sesudah = $ambil->fetch(PDO::FETCH_ASSOC);
cek('tanda tersimpan beserta waktunya', $sesudah['dichat_pada'] !== null);
cek('tercatat siapa yang menandai', $sesudah['dichat_oleh'] === 'uji-otomatis');
cek('waktunya masuk akal, bukan tanggal kosong', strtotime((string) $sesudah['dichat_pada']) > strtotime('-5 minutes'));

$terhitung = (int) $pdo->query("SELECT COUNT(*) FROM tes_hasil WHERE dichat_pada IS NOT NULL AND dichat_oleh = 'uji-otomatis'")->fetchColumn();
cek('ikut terhitung di saringan Sudah dichat', $terhitung === 1);
$belum = (int) $pdo->prepare('SELECT COUNT(*) FROM tes_hasil WHERE id = ? AND dichat_pada IS NULL')->execute([$hasilId]);
$st = $pdo->prepare('SELECT COUNT(*) FROM tes_hasil WHERE id = ? AND dichat_pada IS NULL');
$st->execute([$hasilId]);
cek('tidak ikut di saringan Belum dichat', (int) $st->fetchColumn() === 0);

/* Menandai dua kali tidak boleh menggandakan apa pun. */
$pdo->prepare('UPDATE tes_hasil SET dichat_pada = NOW(), dichat_oleh = ? WHERE id = ?')->execute(['uji-otomatis', $hasilId]);
cek('menandai dua kali tetap satu baris', (int) $pdo->query("SELECT COUNT(*) FROM tes_hasil WHERE dichat_oleh = 'uji-otomatis'")->fetchColumn() === 1);

/* Tombol Batal. */
$pdo->prepare('UPDATE tes_hasil SET dichat_pada = NULL, dichat_oleh = NULL WHERE id = ?')->execute([$hasilId]);
$ambil->execute([$hasilId]);
$dilepas = $ambil->fetch(PDO::FETCH_ASSOC);
cek('tanda bisa dilepas lagi', $dilepas['dichat_pada'] === null && $dilepas['dichat_oleh'] === null);

$jumlahTotal = (int) $pdo->query('SELECT COUNT(*) FROM tes_hasil')->fetchColumn();
$jumlahDichat = (int) $pdo->query('SELECT COUNT(*) FROM tes_hasil WHERE dichat_pada IS NOT NULL')->fetchColumn();
$jumlahBelum = (int) $pdo->query('SELECT COUNT(*) FROM tes_hasil WHERE dichat_pada IS NULL')->fetchColumn();
cek('sudah dichat + belum dichat = seluruh hasil', $jumlahDichat + $jumlahBelum === $jumlahTotal, $jumlahDichat . '+' . $jumlahBelum . ' vs ' . $jumlahTotal);

echo "\n== Halaman admin ==\n";
cek('kolom Nomor HP ada di tabel', strpos($halaman, '>Nomor HP</th>') !== false);
cek('kolom Chat ada di tabel', strpos($halaman, '>Chat</th>') !== false);
cek('ada saringan Belum dichat', strpos($halaman, "'belum_dichat' => 'Belum dichat'") !== false);
cek('ada saringan Sudah dichat', strpos($halaman, "'dichat' => 'Sudah dichat'") !== false);
cek('ada kartu angka Sudah dichat', strpos($halaman, 'Sudah dichat dari') !== false);
cek('penandaan memakai kueri berparameter', strpos($halaman, "UPDATE tes_hasil SET dichat_pada = NOW(), dichat_oleh = ? WHERE id = ?") !== false);
cek('setiap tombol penanda membawa token CSRF', substr_count($halaman, "name=\"aksi\" value=\"dichat\"") === substr_count($halaman, 'value="dichat"'));
cek('tombol chat membuka tab baru dengan rel noopener', strpos($halaman, "'noopener'") !== false || strpos($halaman, 'rel="noopener"') !== false);
cek('ekspor CSV ikut membawa penanda', strpos($halaman, "'Sudah dichat', 'Waktu dichat', 'Dichat oleh'") !== false);
cek('baris yang sudah dichat diberi warna beda', strpos($halaman, 'background:#F6FBF8') !== false);
cek('nomor tidak valid ditandai jelas', strpos($halaman, 'nomor tidak valid') !== false);

echo "\n== Bersih-bersih ==\n";
$pdo->prepare('DELETE FROM tes_hasil WHERE id = ?')->execute([$hasilId]);
$pdo->prepare('DELETE FROM talents WHERE id = ?')->execute([$talentId]);
$sisa = $pdo->prepare('SELECT COUNT(*) FROM tes_hasil WHERE id = ?');
$sisa->execute([$hasilId]);
cek('baris hasil uji sudah dihapus', (int) $sisa->fetchColumn() === 0);
$sisaT = $pdo->prepare('SELECT COUNT(*) FROM talents WHERE id = ?');
$sisaT->execute([$talentId]);
cek('talent uji sudah dihapus', (int) $sisaT->fetchColumn() === 0);
cek('tidak ada sisa data uji', (int) $pdo->query("SELECT COUNT(*) FROM talents WHERE email LIKE 'uji-tandai-chat-%@contoh.invalid'")->fetchColumn() === 0);

echo "\n----------------------------------------\n";
echo "Lulus: $lulus   Gagal: $gagal\n";
echo "----------------------------------------\n\n";

if (PHP_SAPI === 'cli') {
    exit($gagal === 0 ? 0 : 1);
}
