<?php
/**
 * Uji tes seleksi talent: bank soal, penilaian otomatis, bendera merah,
 * batas waktu, dan alur database dari mulai sampai dinilai admin.
 * Bagian database dibungkus transaksi lalu di-rollback, aman di data produksi.
 *
 * Cara jalan: php tests/uji-tes-seleksi.php
 */
if (PHP_SAPI !== 'cli' && !defined('TC_UJI_HTTP')) { http_response_code(404); exit; }
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/tes.php';
$pdo = temancerita_db();

$lulus = 0; $gagal = 0;
function uji(string $nama, bool $kondisi, string $info = ''): void { global $lulus, $gagal; if ($kondisi) { $lulus++; echo "  OK   $nama\n"; } else { $gagal++; echo "  GAGAL $nama $info\n"; } }

echo "== 1. Sintaks ==\n";
// includes/tes.php sudah dimuat lewat require di atas, jadi dicek dari fungsinya.
uji('includes/tes.php termuat', function_exists('tes_nilai_a') && function_exists('tes_kumpulkan') && defined('TES_DURASI_MENIT'));
foreach (['tes-talent.php', 'admin/tes-hasil.php'] as $f) {
    $ok = false; $pesan = '';
    try { $ok = @opcache_compile_file(__DIR__ . '/../' . $f); } catch (Throwable $e) { $pesan = $e->getMessage(); }
    if ($ok === false) { $ok = (bool) @opcache_compile_file(__DIR__ . '/../' . $f); }
    uji("sintaks $f", $ok !== false, $pesan);
}

echo "== 2. Bank soal ==\n";
$idSemua = [];
foreach (tes_semua_soal() as $bagian => $daftar) {
    foreach ($daftar as $s) { $idSemua[] = $s['id']; }
}
uji('jumlah soal 15 + 10 + 4 = 29', tes_jumlah_soal() === 29 && count($idSemua) === 29);
uji('semua id unik', count(array_unique($idSemua)) === count($idSemua));
uji('cari soal ketemu', tes_cari_soal('a1')[0] === 'a' && tes_cari_soal('b3')[0] === 'b' && tes_cari_soal('c4')[0] === 'c');
uji('cari soal asing null', tes_cari_soal('z9') === null);

$aOk = true;
foreach (TES_SOAL_A as $s) {
    if (count($s['opsi']) < 3 || !isset($s['opsi'][$s['kunci']]) || trim($s['teks']) === '') { $aOk = false; }
}
uji('bagian A: kunci selalu ada di dalam opsinya', $aOk);
uji('bagian A: nilai penuh = ' . TES_MAKS_A, count(TES_SOAL_A) * TES_POIN_A === TES_MAKS_A);

$bOk = true; $bMaks = 0; $adaKritis = 0;
foreach (TES_SOAL_B as $s) {
    $poin = array_column($s['opsi'], 'poin');
    if (max($poin) !== 5 || min($poin) !== 0) { $bOk = false; }
    $bMaks += max($poin);
    if (!empty($s['kritis'])) { $adaKritis++; }
}
uji('bagian B: tiap soal punya satu opsi 5 dan satu opsi 0', $bOk);
uji('bagian B: nilai penuh = ' . TES_MAKS_B, $bMaks === TES_MAKS_B);
uji('bagian B: ada 5 soal kritis', $adaKritis === 5, (string) $adaKritis);

$cOk = true;
foreach (TES_SOAL_C as $s) {
    if (empty($s['rubrik']) || count($s['rubrik']) < 3 || (int) $s['maks'] < 100) { $cOk = false; }
}
uji('bagian C: tiap esai punya rubrik dan batas karakter', $cOk);
uji('bagian C: nilai penuh = ' . TES_MAKS_C, count(TES_SOAL_C) * 5 === TES_MAKS_C);
uji('total nilai = 100', TES_MAKS_A + TES_MAKS_B + TES_MAKS_C === TES_MAKS_TOTAL);

echo "== 3. Penilaian otomatis ==\n";
$sempurna = [];
foreach (TES_SOAL_A as $s) { $sempurna[$s['id']] = $s['kunci']; }
foreach (TES_SOAL_B as $s) {
    foreach ($s['opsi'] as $k => $o) { if ((int) $o['poin'] === 5) { $sempurna[$s['id']] = $k; break; } }
}
uji('jawaban sempurna A = ' . TES_MAKS_A, tes_nilai_a($sempurna) === TES_MAKS_A);
uji('jawaban sempurna B = ' . TES_MAKS_B, tes_nilai_b($sempurna) === TES_MAKS_B);
uji('kosong = 0', tes_nilai_a([]) === 0 && tes_nilai_b([]) === 0);

$terburuk = [];
foreach (TES_SOAL_B as $s) {
    foreach ($s['opsi'] as $k => $o) { if ((int) $o['poin'] === 0) { $terburuk[$s['id']] = $k; break; } }
}
uji('jawaban terburuk B = 0', tes_nilai_b($terburuk) === 0);
uji('bendera merah muncul untuk semua soal kritis', count(tes_bendera_merah($terburuk)) === 5);
uji('jawaban sempurna tidak berbendera', tes_bendera_merah($sempurna) === []);

$salahSatu = $sempurna;
$salahSatu['a1'] = $salahSatu['a1'] === 'a' ? 'b' : 'a';
uji('satu salah mengurangi ' . TES_POIN_A . ' poin', tes_nilai_a($salahSatu) === TES_MAKS_A - TES_POIN_A);
uji('opsi asing diabaikan, bukan error', tes_nilai_a(['a1' => 'zz']) === 0 && tes_nilai_b(['b1' => 'zz']) === 0);

// Soal tidak kritis dengan jawaban 0 poin tidak boleh memicu bendera.
$hanyaB2 = ['b2' => ''];
foreach (TES_SOAL_B as $s) {
    if ($s['id'] === 'b2') { foreach ($s['opsi'] as $k => $o) { if ((int) $o['poin'] === 0) { $hanyaB2['b2'] = $k; } } }
}
uji('soal biasa berpoin 0 tidak memicu bendera', tes_bendera_merah($hanyaB2) === []);

echo "== 4. Pembersihan jawaban ==\n";
$mentah = [
    'a1' => 'a', 'a2' => 'zz', 'b1' => 'a',
    'c1' => "  halo   ini    jawaban  \n\n saya ",
    'c2' => str_repeat('x', 900),
    'c3' => '   ',
    'palsu' => 'abc',
];
$bersih = tes_bersihkan_jawaban($mentah);
uji('opsi sah disimpan', ($bersih['a1'] ?? '') === 'a' && ($bersih['b1'] ?? '') === 'a');
uji('opsi tidak sah dibuang', !isset($bersih['a2']));
uji('kunci di luar bank soal dibuang', !isset($bersih['palsu']));
uji('spasi berlebih dirapikan', ($bersih['c1'] ?? '') === 'halo ini jawaban saya', (string) ($bersih['c1'] ?? ''));
uji('esai dipotong sesuai batas', mb_strlen($bersih['c2'] ?? '') === 500);
uji('esai kosong tidak disimpan', !isset($bersih['c3']));
uji('hitung terjawab', tes_jumlah_terjawab($bersih) === 4, (string) tes_jumlah_terjawab($bersih));

echo "== 5. Acak opsi ==\n";
$kunciA1 = array_keys(TES_SOAL_A[0]['opsi']);
$u1 = tes_urutan_opsi('a1', $kunciA1, 77);
$u2 = tes_urutan_opsi('a1', $kunciA1, 77);
$u3 = tes_urutan_opsi('a1', $kunciA1, 78);
uji('urutan sama untuk talent yang sama', $u1 === $u2);
uji('isi urutan tetap lengkap', count($u1) === count($kunciA1) && array_diff($u1, $kunciA1) === []);
$beda = false;
for ($t = 1; $t <= 40; $t++) { if (tes_urutan_opsi('a1', $kunciA1, $t) !== $u1) { $beda = true; break; } }
uji('urutan berbeda antar talent', $beda);
uji('urutan berbeda antar soal', tes_urutan_opsi('a2', $kunciA1, 77) !== $u1 || tes_urutan_opsi('a3', $kunciA1, 77) !== $u1);

echo "== 6. Nilai esai dan saran ==\n";
uji('nilai esai dijepit 0 sampai 5', tes_bersihkan_nilai_esai(['c1' => '9', 'c2' => '-3', 'c3' => '4']) === ['c1' => 5, 'c2' => 0, 'c3' => 4]);
$esaiKosong = tes_bersihkan_nilai_esai(['c1' => '', 'c2' => null]);
uji('esai kosong tidak dihitung', $esaiKosong === []);
uji('total esai maksimal ' . TES_MAKS_C, tes_total_esai(['c1' => 5, 'c2' => 5, 'c3' => 5, 'c4' => 5]) === TES_MAKS_C);
uji('esai belum lengkap terdeteksi', !tes_esai_lengkap(['c1' => 5, 'c2' => 5]));
uji('esai lengkap terdeteksi', tes_esai_lengkap(['c1' => 0, 'c2' => 0, 'c3' => 0, 'c4' => 0]));
uji('saran: bendera menang atas nilai tinggi', tes_saran(95, ['b3: x'], true) === 'Perlu ditinjau, ada jawaban berisiko');
uji('saran: esai belum dinilai', tes_saran(70, [], false) === 'Menunggu penilaian esai');
uji('saran: nilai tinggi', tes_saran(90, [], true) === 'Sangat layak lanjut ke wawancara');
uji('saran: pas di ambang lulus', tes_saran(TES_NILAI_LULUS, [], true) === 'Layak lanjut ke wawancara');
uji('saran: cadangan', tes_saran(65, [], true) === 'Cadangan');
uji('saran: belum memenuhi', tes_saran(40, [], true) === 'Belum memenuhi');

echo "== 7. Batas waktu ==\n";
$mulai = '2026-09-14 10:00:00';
$hasilPalsu = ['mulai_pada' => $mulai];
uji('baru mulai, sisa penuh', tes_sisa_detik($hasilPalsu, new DateTimeImmutable('2026-09-14 10:00:00')) === TES_DURASI_MENIT * 60);
uji('lewat 10 menit', tes_sisa_detik($hasilPalsu, new DateTimeImmutable('2026-09-14 10:10:00')) === 20 * 60);
uji('lewat batas, sisa 0', tes_sisa_detik($hasilPalsu, new DateTimeImmutable('2026-09-14 10:45:00')) === 0);
uji('masih boleh kumpul tepat di batas', tes_masih_boleh_kumpul($hasilPalsu, new DateTimeImmutable('2026-09-14 10:30:00')));
uji('kelonggaran ' . TES_TOLERANSI_DETIK . ' detik dihormati', tes_masih_boleh_kumpul($hasilPalsu, new DateTimeImmutable('2026-09-14 10:31:30')));
uji('lewat kelonggaran ditolak', !tes_masih_boleh_kumpul($hasilPalsu, new DateTimeImmutable('2026-09-14 10:33:00')));

echo "== 8. Label ==\n";
uji('label status', tes_status_label('selesai') === 'Menunggu penilaian esai' && tes_status_label('dinilai') === 'Sudah dinilai');
uji('label keputusan', tes_keputusan_label('lulus') === 'Lanjut wawancara' && tes_keputusan_label('tidak') === 'Belum lolos');
uji('label tidak dikenal apa adanya', tes_status_label('xyz') === 'xyz');

echo "== 9. Alur database ==\n";
$t = $pdo->query('SELECT id FROM talents ORDER BY id LIMIT 1')->fetch(PDO::FETCH_ASSOC);
if (!$t) {
    uji('ada talent untuk diuji', false, 'tabel talents kosong');
} else {
    $tid = (int) $t['id'];
    $sebelum = (int) $pdo->query('SELECT COUNT(*) FROM tes_hasil')->fetchColumn();
    $pdo->beginTransaction();
    try {
        $pdo->prepare('DELETE FROM tes_hasil WHERE talent_id = ?')->execute([$tid]);

        $m = tes_mulai($pdo, $tid);
        uji('mulai tes berhasil', $m['ok'] && $m['hasil']['status'] === 'berjalan');
        $hasilId = (int) $m['hasil']['id'];

        $m2 = tes_mulai($pdo, $tid);
        uji('mulai dua kali tidak membuat baris baru', $m2['ok'] && (int) $m2['hasil']['id'] === $hasilId);
        uji('hanya satu baris per talent', (int) $pdo->query('SELECT COUNT(*) FROM tes_hasil WHERE talent_id = ' . $tid)->fetchColumn() === 1);

        tes_simpan_sementara($pdo, $hasilId, ['a1' => $sempurna['a1'], 'c1' => 'draf jawaban']);
        $lagi = tes_baca((array) tes_hasil_talent($pdo, $tid));
        uji('simpan sementara tidak mengunci', $lagi['status'] === 'berjalan' && ($lagi['jawaban_arr']['c1'] ?? '') === 'draf jawaban');

        $kirim = tes_kumpulkan($pdo, $lagi, $sempurna, false);
        uji('kumpulkan menghitung A dan B', $kirim['nilai_a'] === TES_MAKS_A && $kirim['nilai_b'] === TES_MAKS_B);
        $sesudahKirim = tes_baca((array) tes_hasil_talent($pdo, $tid));
        uji('status jadi selesai', $sesudahKirim['status'] === 'selesai' && $sesudahKirim['selesai_pada'] !== null);
        uji('nilai total sementara = 80', (int) $sesudahKirim['nilai_total'] === TES_MAKS_A + TES_MAKS_B);

        tes_simpan_sementara($pdo, $hasilId, ['a1' => 'x']);
        $dicoba = tes_baca((array) tes_hasil_talent($pdo, $tid));
        uji('setelah dikumpulkan jawaban tidak bisa diubah', ($dicoba['jawaban_arr']['a2'] ?? '') === ($sempurna['a2'] ?? ''));

        $nilai = tes_nilai_admin($pdo, $hasilId, ['c1' => 5, 'c2' => 4, 'c3' => 5, 'c4' => 4], 'lulus', 'Bagus, lanjut wawancara.', 'uji');
        uji('penilaian admin tersimpan', $nilai['ok'] && $nilai['nilai_total'] === 80 + 18, (string) ($nilai['nilai_total'] ?? 0));
        $final = tes_baca((array) tes_hasil_talent($pdo, $tid));
        uji('status jadi dinilai', $final['status'] === 'dinilai' && $final['keputusan'] === 'lulus');
        uji('catatan admin tersimpan', $final['catatan_admin'] === 'Bagus, lanjut wawancara.');

        $separuh = tes_nilai_admin($pdo, $hasilId, ['c1' => 5, 'c2' => 4], 'menunggu', '', 'uji');
        uji('esai belum lengkap kembali ke status selesai', $separuh['ok'] && $separuh['status'] === 'selesai');

        $salahKeputusan = tes_nilai_admin($pdo, $hasilId, ['c1' => 5], 'entah', '', 'uji');
        uji('keputusan tidak dikenal ditolak', !$salahKeputusan['ok']);

        uji('reset menghapus hasil', tes_reset($pdo, $tid) === 1 && tes_hasil_talent($pdo, $tid) === null);

        $m3 = tes_mulai($pdo, $tid);
        uji('setelah reset bisa mulai lagi', $m3['ok'] && $m3['hasil']['status'] === 'berjalan');
        tes_kumpulkan($pdo, $m3['hasil'], [], true);
        $kosong = tes_baca((array) tes_hasil_talent($pdo, $tid));
        uji('kumpul kosong tercatat sebagai waktu habis', (int) $kosong['waktu_habis'] === 1 && (int) $kosong['nilai_total'] === 0);
        $tolak = tes_mulai($pdo, $tid);
        uji('tidak bisa mengulang tanpa reset', !$tolak['ok']);
    } catch (Throwable $e) {
        uji('tanpa exception', false, $e->getMessage());
    }
    $pdo->rollBack();
    $sesudah = (int) $pdo->query('SELECT COUNT(*) FROM tes_hasil')->fetchColumn();
    uji('rollback bersih, jumlah baris sama', $sebelum === $sesudah, "$sebelum vs $sesudah");
}

echo "== 10. HTTP halaman ==\n";
function ambil(string $path): array {
    $ctx = stream_context_create(['http' => ['method' => 'GET', 'follow_location' => 0, 'ignore_errors' => true, 'timeout' => 20, 'header' => "User-Agent: uji-internal\r\n"]]);
    $body = @file_get_contents(APP_URL . '/' . $path, false, $ctx);
    $status = 0; foreach ($http_response_header ?? [] as $hd) { if (preg_match('~^HTTP/\S+\s+(\d+)~', $hd, $m)) { $status = (int) $m[1]; } }
    return [$status, (string) $body];
}
[$s] = ambil('tes-talent.php'); uji('tes talent tanpa login -> 302', $s === 302, (string) $s);
[$s] = ambil('admin/tes-hasil.php'); uji('hasil tes tanpa login admin -> 302', $s === 302, (string) $s);
[$s] = ambil('tests/uji-tes-seleksi.php'); uji('berkas uji tidak bisa dibuka dari web', $s === 403 || $s === 404, (string) $s);
[$s, $b] = ambil('dashboard-talent.php'); uji('dashboard talent tetap 302', $s === 302, (string) $s);

echo "\nHASIL: $lulus lulus, $gagal gagal\n";
