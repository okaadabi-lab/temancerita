<?php
/**
 * Uji pemisahan angkatan talent: Batch 2 (daftar mulai 5 Okt 2026) dan
 * Angkatan 1 (database lama).
 *
 * Yang paling dijaga di sini adalah tombol "Umumkan belum lolos". Tombol itu
 * mengirim kabar buruk ke banyak orang sekaligus, jadi diuji bahwa pendaftar
 * yang belum ikut tes, yang tesnya masih berjalan, dan yang diputuskan Lanjut
 * wawancara atau Cadangan tidak pernah ikut kena.
 *
 * Talent uji dibuat dan dihapus sendiri oleh berkas ini. Pengumuman massal
 * sungguhan hanya dijalankan kalau tidak ada satu pun talent sungguhan yang
 * akan ikut kena; kalau ada, bagian itu dilewati dan dicatat.
 *
 * Jalankan dari CLI:  php tests/uji-angkatan.php
 */
if (PHP_SAPI !== 'cli' && !defined('TC_UJI_HTTP')) { http_response_code(404); exit; }

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/angkatan.php';

$pdo = temancerita_db();
$lulus = 0; $gagal = 0;

function cek(string $nama, bool $benar, string $info = ''): void
{
    global $lulus, $gagal;
    if ($benar) { $lulus++; echo "  ok   $nama\n"; }
    else        { $gagal++; echo "  GAGAL $nama " . $info . "\n"; }
}

/* ─────────────────────────────────────────────────────────────────────── */
echo "\n== 1. Berkas dan sambungan ==\n";

$hIndex = (string) @file_get_contents(__DIR__ . '/../admin/index.php');
$hTes   = (string) @file_get_contents(__DIR__ . '/../admin/tes-hasil.php');
$hNav   = (string) @file_get_contents(__DIR__ . '/../includes/admin-nav.php');

cek('halaman Talent memuat angkatan.php', strpos($hIndex, "includes/angkatan.php") !== false);
cek('halaman Hasil Tes memuat angkatan.php', strpos($hTes, "includes/angkatan.php") !== false);
cek('menu admin memuat angkatan.php', strpos($hNav, "angkatan.php") !== false);
cek('halaman Talent menyaring daftar per angkatan', strpos($hIndex, "angkatan_sql(\$angkatan, 't.created_at')") !== false);
cek('halaman Talent punya tombol pindah angkatan', strpos($hIndex, 'angkatan_pilihan_html(') !== false);
cek('halaman Hasil Tes punya tombol pindah angkatan', strpos($hTes, 'angkatan_pilihan_html(') !== false);
cek('daftar Talent tidak lagi mengambil semua talent sekaligus',
    strpos($hIndex, "SELECT * FROM talents ORDER BY created_at ASC, id ASC") === false);
cek('pengumuman massal memakai versi yang aman', strpos($hTes, 'angkatan_tolak_massal(') !== false
    && strpos($hTes, 'seleksi_tolak_massal(') === false);
cek('angka menu Talent hanya Batch 2 yang menunggu', strpos($hNav, "is_approved = 0 AND arsip_pada IS NULL AND \" . angkatan_sql('baru')") !== false);
cek('angka menu Hasil Tes hanya Batch 2', strpos($hNav, "angkatan_sql('baru', 't.created_at')") !== false);
cek('tombol Keluarkan dari arsip minta konfirmasi',
    strpos($hIndex, "return confirm('Keluarkan ") !== false && strpos($hIndex, "dari arsip?');") !== false);
cek('aksi keluarkan dari arsip lewat POST bertoken CSRF',
    strpos($hIndex, "value=\"pulihkan_arsip\"") !== false && strpos($hIndex, 'csrf_require()') !== false);

/* ─────────────────────────────────────────────────────────────────────── */
echo "\n== 2. Fungsi dasar ==\n";

cek('pilihan kosong dianggap Batch 2', angkatan_pilih(null) === 'baru' && angkatan_pilih('') === 'baru');
cek('"lama" dibaca Angkatan 1', angkatan_pilih('lama') === 'lama');
cek('nilai aneh dari URL tetap Batch 2', angkatan_pilih("lama' OR 1=1 --") === 'baru' && angkatan_pilih(['lama']) === 'baru');
cek('SQL Batch 2 memakai >= tanggal mulai', angkatan_sql('baru', 't.created_at') === "t.created_at >= '2026-10-05 00:00:00'");
cek('SQL Angkatan 1 memakai < tanggal mulai', angkatan_sql('lama') === "created_at < '2026-10-05 00:00:00'");
$ditolak = false;
try { angkatan_sql('baru', 'created_at; DROP TABLE talents'); } catch (InvalidArgumentException $e) { $ditolak = true; }
cek('nama kolom yang mencurigakan ditolak', $ditolak);
cek('4 Okt 23.59 masuk Angkatan 1', angkatan_dari_tanggal('2026-10-04 23:59:59') === 'lama');
cek('5 Okt 00.00 masuk Batch 2', angkatan_dari_tanggal('2026-10-05 00:00:00') === 'baru');
cek('tanggal kosong dianggap Batch 2', angkatan_dari_tanggal(null) === 'baru');
cek('alamat Batch 2 polos', angkatan_url('index.php', 'baru') === 'index.php');
cek('alamat Angkatan 1 membawa penanda', angkatan_url('index.php', 'lama') === 'index.php?angkatan=lama');
cek('alamat membawa saringan dan membuang yang kosong',
    angkatan_url('tes-hasil.php', 'lama', ['saring' => 'belum', 'cari' => '']) === 'tes-hasil.php?angkatan=lama&saring=belum');
$html = angkatan_pilihan_html('lama', 'index.php', 'index.php?angkatan=lama', 3, 9, 'talent');
cek('tombol angkatan menandai yang aktif', substr_count($html, 'aria-current="page"') === 1 && strpos($html, 'Angkatan 1') !== false);
cek('tombol angkatan tidak memakai warna hijau', !preg_match('/#(12633A|22A05B|D3F2DD|0A7A61|D4F5EE)/i', $html));

/* ─────────────────────────────────────────────────────────────────────── */
echo "\n== 3. Angka per angkatan cocok dengan database ==\n";

$j = angkatan_jumlah_talent($pdo);
$total = (int) $pdo->query('SELECT COUNT(*) FROM talents')->fetchColumn();
cek('Batch 2 + Angkatan 1 = semua talent', $j['baru'] + $j['lama'] === $total, $j['baru'] . ' + ' . $j['lama'] . ' vs ' . $total);
$jt = angkatan_jumlah_tes($pdo);
/* Sejak 11 Okt angkatan_jumlah_tes() hanya menghitung tes lama (versi 1);
   tes Batch 2 yang baru dihitung di halaman Seleksi. */
$totalTes = (int) $pdo->query('SELECT COUNT(*) FROM tes_hasil h JOIN talents t ON t.id = h.talent_id WHERE h.versi = 1')->fetchColumn();
cek('hasil tes Batch 2 + Angkatan 1 = semua hasil tes', $jt['baru'] + $jt['lama'] === $totalTes);
$tampilAwal = (int) $pdo->query('SELECT COUNT(*) FROM talents WHERE is_approved = 1 AND is_active = 1 AND arsip_pada IS NULL')->fetchColumn();

/* ─────────────────────────────────────────────────────────────────────── */
echo "\n== 4. Talent uji ==\n";

function talent_uji(PDO $pdo, string $label, string $dibuat, ?string $arsip = null): int
{
    $pdo->prepare(
        'INSERT INTO talents (name, email, phone, password_hash, age, gender, city, minat, hobbies, bio,
         rate_text, rate_per_hour, services, is_approved, is_active, created_at, updated_at,
         applied_service, screening_status, ktp_status, offline_available, offline_rate_per_hour, is_verified, offline_verified,
         arsip_pada, arsip_alasan)
         VALUES (?, ?, ?, ?, 24, ?, ?, ?, ?, ?, ?, ?, ?, 0, 1, ?, NOW(), ?, ?, ?, 0, 0, 0, 0, ?, ?)'
    )->execute([
        'Talent Uji Angkatan ' . $label, 'uji-angkatan-' . bin2hex(random_bytes(4)) . '@temanceritaa.test',
        '08' . random_int(1000000000, 1999999999), password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT),
        'P', 'Bandung', 'musik', 'uji otomatis', 'Akun uji, bukan orang sungguhan.',
        'Rp 25rb/jam', 25000, 'chat', $dibuat, 'online', 'baru', 'belum',
        $arsip, $arsip ? 'Arsip uji otomatis' : null,
    ]);
    return (int) $pdo->lastInsertId();
}

function tes_uji(PDO $pdo, int $talentId, string $status, string $keputusan): void
{
    $pdo->prepare(
        "INSERT INTO tes_hasil (talent_id, mulai_pada, selesai_pada, jawaban, nilai_a, nilai_b, nilai_total, status, keputusan, created_at)
         VALUES (?, NOW(), " . ($status === 'berjalan' ? 'NULL' : 'NOW()') . ", '{}', 10, 10, 20, ?, ?, NOW())"
    )->execute([$talentId, $status, $keputusan]);
}

$id = [];
$dibuatBaru = '2026-10-05 09:00:00';
$dibuatLama = '2026-09-01 09:00:00';
try {
    $id['baru_tanpa_tes'] = talent_uji($pdo, 'B2 tanpa tes', $dibuatBaru);
    $id['baru_selesai']   = talent_uji($pdo, 'B2 selesai', $dibuatBaru);
    $id['baru_dinilai']   = talent_uji($pdo, 'B2 dinilai tidak', $dibuatBaru);
    $id['baru_lulus']     = talent_uji($pdo, 'B2 lulus', $dibuatBaru);
    $id['baru_cadangan']  = talent_uji($pdo, 'B2 cadangan', $dibuatBaru);
    $id['baru_berjalan']  = talent_uji($pdo, 'B2 berjalan', $dibuatBaru);
    $id['lama_selesai']   = talent_uji($pdo, 'A1 selesai', $dibuatLama);
    $id['lama_arsip']     = talent_uji($pdo, 'A1 arsip', $dibuatLama, '2026-10-05 12:00:00');
    tes_uji($pdo, $id['baru_selesai'], 'selesai', 'menunggu');
    tes_uji($pdo, $id['baru_dinilai'], 'dinilai', 'tidak');
    tes_uji($pdo, $id['baru_lulus'], 'dinilai', 'lulus');
    tes_uji($pdo, $id['baru_cadangan'], 'dinilai', 'cadangan');
    tes_uji($pdo, $id['baru_berjalan'], 'berjalan', 'menunggu');
    tes_uji($pdo, $id['lama_selesai'], 'selesai', 'menunggu');
    tes_uji($pdo, $id['lama_arsip'], 'selesai', 'menunggu');
    cek('8 talent uji dan 7 hasil tes uji dibuat', count(array_filter($id)) === 8);
} catch (Throwable $e) {
    cek('talent uji dibuat', false, $e->getMessage());
}
$daftarId = implode(',', array_map('intval', $id)) ?: '0';

/* ─────────────────────────────────────────────────────────────────────── */
echo "\n== 5. Siapa yang masuk angkatan mana ==\n";

$di = function (string $angkatan) use ($pdo, $daftarId): array {
    return array_map('intval', $pdo->query('SELECT id FROM talents WHERE id IN (' . $daftarId . ') AND ' . angkatan_sql($angkatan))->fetchAll(PDO::FETCH_COLUMN));
};
$b2 = $di('baru'); $a1 = $di('lama');
cek('6 talent uji tanggal 5 Okt masuk Batch 2', count($b2) === 6, implode(',', $b2));
cek('2 talent uji tanggal 1 Sep masuk Angkatan 1', count($a1) === 2 && in_array($id['lama_arsip'], $a1, true));
cek('tidak ada talent yang masuk dua angkatan', !array_intersect($b2, $a1));

/* ─────────────────────────────────────────────────────────────────────── */
echo "\n== 6. Pengumuman belum lolos hanya untuk yang pantas ==\n";

$calon = function (string $angkatan) use ($pdo, $daftarId): array {
    return array_map('intval', $pdo->query(
        'SELECT id FROM talents WHERE id IN (' . $daftarId . ') AND ' . angkatan_syarat_tolak_massal($angkatan)
    )->fetchAll(PDO::FETCH_COLUMN));
};
$cB2 = $calon('baru'); sort($cB2);
$harap = [$id['baru_selesai'], $id['baru_dinilai']]; sort($harap);
cek('Batch 2: yang kena cuma yang tesnya selesai dan tidak lulus', $cB2 === $harap, implode(',', $cB2));
cek('pendaftar yang belum ikut tes tidak ikut kena', !in_array($id['baru_tanpa_tes'], $cB2, true));
cek('yang tesnya masih berjalan tidak ikut kena', !in_array($id['baru_berjalan'], $cB2, true));
cek('keputusan Lanjut wawancara tidak ikut kena', !in_array($id['baru_lulus'], $cB2, true));
cek('keputusan Cadangan tidak ikut kena', !in_array($id['baru_cadangan'], $cB2, true));
$cA1 = $calon('lama');
cek('Angkatan 1: hanya yang belum diarsip', $cA1 === [$id['lama_selesai']], implode(',', $cA1));
cek('menekan tombol di Batch 2 tidak menyentuh Angkatan 1', !in_array($id['lama_selesai'], $cB2, true));

/* Pengumuman sungguhan hanya dijalankan kalau tidak ada orang sungguhan yang ikut kena. */
$orangSungguhan = (int) $pdo->query(
    'SELECT COUNT(*) FROM talents WHERE id NOT IN (' . $daftarId . ') AND ' . angkatan_syarat_tolak_massal('baru')
)->fetchColumn();
if ($orangSungguhan === 0) {
    $h = angkatan_tolak_massal($pdo, 'baru', 'uji otomatis', false);
    cek('hitungan tombol sama dengan calon', $h['jumlah'] === count($harap) && $h['diubah'] === 0, json_encode($h));
    $h = angkatan_tolak_massal($pdo, 'baru', 'uji otomatis', true);
    cek('pengumuman massal mengubah tepat 2 talent uji', $h['diubah'] === 2, json_encode($h));
    $r = $pdo->query('SELECT id, tolak_tahap, tolak_oleh, tolak_pada IS NOT NULL AS ada FROM talents WHERE id IN (' . $daftarId . ')')->fetchAll(PDO::FETCH_ASSOC);
    $kena = array_map('intval', array_column(array_filter($r, fn ($b) => (int) $b['ada'] === 1), 'id')); sort($kena);
    cek('yang tercatat diumumkan memang 2 talent itu', $kena === $harap, implode(',', $kena));
    $satu = array_values(array_filter($r, fn ($b) => (int) $b['id'] === $id['baru_selesai']))[0] ?? [];
    cek('tahap dan nama admin tersimpan', ($satu['tolak_tahap'] ?? '') === 'tes' && ($satu['tolak_oleh'] ?? '') === 'uji otomatis');
    $h = angkatan_tolak_massal($pdo, 'baru', 'uji otomatis', true);
    cek('ditekan dua kali tidak mengabari ulang', $h['diubah'] === 0 && $h['jumlah'] === 0, json_encode($h));
} else {
    echo "  (dilewati) ada $orangSungguhan talent sungguhan yang memenuhi syarat, pengumuman sungguhan tidak dijalankan\n";
}

/* ─────────────────────────────────────────────────────────────────────── */
echo "\n== 7. Keluarkan dari arsip ==\n";

cek('talent berarsip bisa dikeluarkan', angkatan_pulihkan_arsip($pdo, $id['lama_arsip']) === true);
$r = $pdo->query('SELECT arsip_pada, arsip_alasan, created_at FROM talents WHERE id = ' . (int) $id['lama_arsip'])->fetch(PDO::FETCH_ASSOC);
cek('tanda arsip dan alasannya terhapus', $r && $r['arsip_pada'] === null && $r['arsip_alasan'] === null);
cek('angkatannya tetap Angkatan 1', $r && angkatan_dari_tanggal($r['created_at']) === 'lama');
cek('dikeluarkan dua kali ditolak dengan sopan', angkatan_pulihkan_arsip($pdo, $id['lama_arsip']) === false);
cek('id nol dan negatif ditolak', angkatan_pulihkan_arsip($pdo, 0) === false && angkatan_pulihkan_arsip($pdo, -3) === false);
cek('talent yang tidak berarsip tidak tersentuh', angkatan_pulihkan_arsip($pdo, $id['baru_selesai']) === false);

/* ─────────────────────────────────────────────────────────────────────── */
echo "\n== 8. Bersih-bersih ==\n";

$pdo->exec('DELETE FROM tes_hasil WHERE talent_id IN (' . $daftarId . ')');
$pdo->exec('DELETE FROM talents WHERE id IN (' . $daftarId . ')');
cek('semua talent uji terhapus', (int) $pdo->query('SELECT COUNT(*) FROM talents WHERE id IN (' . $daftarId . ')')->fetchColumn() === 0);
cek('tidak ada hasil tes uji yang tertinggal', (int) $pdo->query('SELECT COUNT(*) FROM tes_hasil WHERE talent_id IN (' . $daftarId . ')')->fetchColumn() === 0);
cek('jumlah talent kembali seperti semula', (int) $pdo->query('SELECT COUNT(*) FROM talents')->fetchColumn() === $total);
cek('talent yang tampil di website tidak berubah',
    (int) $pdo->query('SELECT COUNT(*) FROM talents WHERE is_approved = 1 AND is_active = 1 AND arsip_pada IS NULL')->fetchColumn() === $tampilAwal);

echo "\nHasil: $lulus lulus, $gagal gagal\n";
