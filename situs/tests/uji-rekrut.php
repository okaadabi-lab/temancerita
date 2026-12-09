<?php
/**
 * Uji alur rekrutmen Batch 2: tes 30 soal, keputusan HRD, jadwal interview,
 * dan peran HRD di admin panel.
 *
 * Talent uji, hasil tes uji, dan slot uji dibuat lalu dihapus lagi oleh
 * berkas ini. Email undangan dikirim ke alamat .test, yang oleh smtp_send()
 * memang tidak pernah dikirim sungguhan.
 *
 * Jalankan dari CLI:  php tests/uji-rekrut.php
 */
if (PHP_SAPI !== 'cli' && !defined('TC_UJI_HTTP')) { http_response_code(404); exit; }

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin.php';
require_once __DIR__ . '/../includes/mailer.php';
require_once __DIR__ . '/../includes/rekrut.php';

$pdo = temancerita_db();
$lulus = 0; $gagal = 0;

function cek(string $nama, bool $benar, string $info = ''): void
{
    global $lulus, $gagal;
    if ($benar) { $lulus++; echo "  ok   $nama\n"; }
    else        { $gagal++; echo "  GAGAL $nama " . $info . "\n"; }
}

/* ─────────────────────────────────────────────────────────────────────── */
echo "\n== 1. Bank soal Batch 2 ==\n";

cek('tepat 30 soal', tes2_jumlah_soal() === 30, (string) tes2_jumlah_soal());
$ids = array_column(TES2_SOAL, 'id');
cek('id soal unik', count(array_unique($ids)) === 30);
$semuaABCD = true; $kunciSah = true; $opsiUnik = true; $tanpaDash = true;
foreach (TES2_SOAL as $s) {
    if (array_keys($s['opsi']) !== ['a', 'b', 'c', 'd']) { $semuaABCD = false; }
    if (!isset($s['opsi'][$s['kunci']])) { $kunciSah = false; }
    if (count(array_unique($s['opsi'])) !== 4) { $opsiUnik = false; }
    foreach (array_merge([$s['teks']], array_values($s['opsi'])) as $t) {
        if (preg_match('/\x{2014}|\x{2013}| -- /u', $t)) { $tanpaDash = false; }
    }
}
cek('setiap soal punya opsi A, B, C, D', $semuaABCD);
cek('setiap kunci menunjuk opsi yang ada', $kunciSah);
cek('tidak ada dua opsi kembar dalam satu soal', $opsiUnik);
cek('tanpa em dash atau en dash', $tanpaDash);
$sebaran = array_count_values(array_column(TES2_SOAL, 'kunci'));
cek('kunci tersebar, tidak menumpuk di satu huruf', max($sebaran) <= 10, json_encode($sebaran));
$jebakan = 0;
foreach (TES2_SOAL as $s) { if (preg_match('/KECUALI|TIDAK|BUKAN|SALAH|PALING BURUK|Baca baik-baik|pukul|Rp/u', $s['teks'])) { $jebakan++; } }
cek('ada soal jebakan (kata negatif, hitungan, atau bacaan teliti)', $jebakan >= 8, (string) $jebakan);
cek('durasi 20 menit', TES2_DURASI_MENIT === 20);

echo "\n== 2. Penilaian ==\n";
$semuaBenar = []; foreach (TES2_SOAL as $s) { $semuaBenar[$s['id']] = $s['kunci']; }
cek('semua benar = 30', tes2_jumlah_benar($semuaBenar) === 30);
cek('semua benar = 100 persen', tes2_persen(30) === 100);
$salahSemua = []; foreach (TES2_SOAL as $s) { $salahSemua[$s['id']] = $s['kunci'] === 'a' ? 'b' : 'a'; }
cek('semua salah = 0', tes2_jumlah_benar($salahSemua) === 0);
cek('24 benar = 80 persen', tes2_persen(24) === 80);
$kotor = $semuaBenar + ['q99' => 'a', 'a1' => 'b']; $kotor['q01'] = 'z';
$bersih = tes2_bersihkan($kotor);
cek('jawaban asing dan huruf tidak sah dibuang', !isset($bersih['q99']) && !isset($bersih['a1']) && !isset($bersih['q01']) && count($bersih) === 29);
$u1 = array_column(tes2_soal_urut(101), 'id'); $u2 = array_column(tes2_soal_urut(101), 'id'); $u3 = array_column(tes2_soal_urut(202), 'id');
cek('urutan soal tetap untuk talent yang sama', $u1 === $u2);
cek('urutan soal beda antar talent', $u1 !== $u3);
cek('urutan acak tetap memuat 30 soal yang sama', count(array_intersect($u1, $ids)) === 30);
$r = tes2_rincian(['q02' => 'c', 'q03' => 'a']);
cek('rincian per soal untuk HRD berisi 30 baris', count($r) === 30);
$q02 = array_values(array_filter($r, fn ($x) => $x['teks'] === TES2_SOAL[1]['teks']))[0] ?? [];
cek('rincian menandai jawaban benar dan salah', !empty($q02['benar']) && empty($r[2]['benar']) && $r[0]['pilihan'] === '');

/* ─────────────────────────────────────────────────────────────────────── */
echo "\n== 3. Talent uji ==\n";
function talent_uji_r(PDO $pdo, string $label, string $dibuat): int
{
    $pdo->prepare(
        'INSERT INTO talents (name, email, phone, password_hash, age, gender, city, minat, hobbies, bio,
         rate_text, rate_per_hour, services, is_approved, is_active, created_at, updated_at,
         applied_service, screening_status, ktp_status, offline_available, offline_rate_per_hour, is_verified, offline_verified)
         VALUES (?, ?, ?, ?, 24, ?, ?, ?, ?, ?, ?, ?, ?, 0, 1, ?, NOW(), ?, ?, ?, 0, 0, 0, 0)'
    )->execute([
        'Talent Uji Rekrut ' . $label, 'uji-rekrut-' . bin2hex(random_bytes(4)) . '@temanceritaa.test',
        '08' . random_int(1000000000, 1999999999), password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT),
        'P', 'Bandung', 'musik', 'uji otomatis', 'Akun uji, bukan orang sungguhan.',
        'Rp 25rb/jam', 25000, 'chat', $dibuat, 'online', 'baru', 'belum',
    ]);
    return (int) $pdo->lastInsertId();
}
function ambil_t(PDO $pdo, int $id): array
{
    $s = $pdo->prepare('SELECT * FROM talents WHERE id = ?'); $s->execute([$id]); return $s->fetch(PDO::FETCH_ASSOC) ?: [];
}
$sekarang = date('Y-m-d H:i:s');
$A = talent_uji_r($pdo, 'A', $sekarang);
$B = talent_uji_r($pdo, 'B', $sekarang);
$C = talent_uji_r($pdo, 'C', $sekarang);
$L = talent_uji_r($pdo, 'Lama', '2026-09-01 10:00:00');
$semuaId = [$A, $B, $C, $L];
cek('4 talent uji dibuat', min($semuaId) > 0);

echo "\n== 4. Mengerjakan tes ==\n";
cek('belum ada hasil sebelum mulai', tes2_hasil($pdo, $A) === null);
$langkah0 = rekrut_langkah_batch2($pdo, ambil_t($pdo, $A));
cek('dashboard: langkah pertama "Kerjakan tes seleksi" ke tes-batch2.php', ($langkah0[0]['url'] ?? '') === 'tes-batch2.php');
$grupLink = rekrut_link_grup($pdo);
$adaLink = false; foreach ($langkah0 as $x) { if ($grupLink !== '' && ($x['url'] ?? '') === $grupLink) { $adaLink = true; } }
cek('dashboard: link grup BELUM muncul sebelum tes', !$adaLink);
$m = tes2_mulai($pdo, $A);
cek('tes dimulai', $m['ok'] && $m['hasil']['status'] === 'berjalan' && (int) $m['hasil']['versi'] === 2);
cek('mulai lagi mengembalikan tes yang sama', (int) tes2_mulai($pdo, $A)['hasil']['id'] === (int) $m['hasil']['id']);
cek('sisa waktu sekitar 20 menit', tes2_sisa_detik($m['hasil']) > 1180 && tes2_sisa_detik($m['hasil']) <= 1200);
tes2_simpan_sementara($pdo, (int) $m['hasil']['id'], ['q01' => 'b', 'q02' => 'a']);
cek('simpan sementara tersimpan', tes2_hasil($pdo, $A)['jawaban_arr'] === ['q01' => 'b', 'q02' => 'a']);
cek('belum lengkap tanpa yakin tidak boleh dikumpulkan', tes2_boleh_kumpul(['q01' => 'b'], false, false)['boleh'] === false);
cek('boleh dikumpulkan kalau waktu habis', tes2_boleh_kumpul(['q01' => 'b'], true, false)['boleh'] === true);
$jawabA = $semuaBenar; foreach (array_slice($ids, 0, 6) as $i) { $jawabA[$i] = $semuaBenar[$i] === 'a' ? 'b' : 'a'; }
$k = tes2_kumpulkan($pdo, tes2_hasil($pdo, $A), $jawabA);
cek('dikumpulkan: 24 benar, 80 persen', $k['dikunci'] && $k['benar'] === 24 && $k['persen'] === 80);
$hA = tes2_hasil($pdo, $A);
cek('status langsung dinilai, keputusan menunggu HRD', $hA['status'] === 'dinilai' && $hA['keputusan'] === 'menunggu' && (int) $hA['nilai_a'] === 24);
cek('dikumpulkan dua kali tidak mengubah apa pun', tes2_kumpulkan($pdo, $hA, $semuaBenar)['dikunci'] === false && (int) tes2_hasil($pdo, $A)['nilai_a'] === 24);
cek('satu kali kesempatan: mulai lagi ditolak', tes2_mulai($pdo, $A)['ok'] === false);
$langkah1 = rekrut_langkah_batch2($pdo, ambil_t($pdo, $A));
$adaLink = false; foreach ($langkah1 as $x) { if ($grupLink !== '' && ($x['url'] ?? '') === $grupLink) { $adaLink = true; } }
cek('dashboard: link grup Batch 2 BELUM muncul selama menunggu keputusan HRD', !$adaLink);
cek('belum lolos: belum boleh gabung grup', !rekrut_boleh_gabung_grup($pdo, ambil_t($pdo, $A)));
cek('link grup Batch 2 sudah terpasang', $grupLink !== '' && strpos($grupLink, 'chat.whatsapp.com/') !== false);
cek('dashboard: menunggu hasil seleksi', (bool) array_filter($langkah1, fn ($x) => $x['judul'] === 'Menunggu hasil seleksi'));

/* Tes yang kehabisan waktu dikunci otomatis. */
tes2_mulai($pdo, $B);
$pdo->prepare('UPDATE tes_hasil SET mulai_pada = DATE_SUB(NOW(), INTERVAL 30 MINUTE) WHERE talent_id = ?')->execute([$B]);
$hB = tes2_hasil($pdo, $B);
cek('tes lewat batas waktu tidak boleh dikumpulkan biasa', !tes2_masih_boleh_kumpul($hB) && tes2_sisa_detik($hB) === 0);
tes2_kumpulkan($pdo, $hB, ['q01' => 'b'], true);
$hB = tes2_hasil($pdo, $B);
cek('dikunci dengan tanda waktu habis', (int) $hB['waktu_habis'] === 1 && $hB['status'] === 'dinilai');

echo "\n== 5. Keputusan HRD ==\n";
cek('belum lolos: belum boleh pilih jadwal', rekrut_boleh_pilih_jadwal($pdo, ambil_t($pdo, $A)) === false);
$p = rekrut_putuskan($pdo, (int) $hA['id'], 'lulus', 'uji otomatis');
cek('HRD menyatakan lolos', $p['ok'] && tes2_hasil($pdo, $A)['keputusan'] === 'lulus');
cek('email undangan tidak dikirim ke alamat .test', isset($p['email']) && empty($p['email']['ok']));
cek('lolos: boleh pilih jadwal', rekrut_boleh_pilih_jadwal($pdo, ambil_t($pdo, $A)));
cek('keputusan tercatat atas nama HRD', tes2_hasil($pdo, $A)['dinilai_oleh'] === 'uji otomatis');
$p = rekrut_putuskan($pdo, (int) $hB['id'], 'tidak', 'uji otomatis');
$tB = ambil_t($pdo, $B);
cek('HRD menyatakan tidak lolos: pesan belum lolos tahap tes', $p['ok'] && seleksi_ditolak($tB) && $tB['tolak_tahap'] === 'tes');
cek('tidak lolos: tidak ada langkah lanjutan di dashboard', rekrut_langkah_batch2($pdo, $tB) === []);
cek('tidak lolos: tidak boleh pilih jadwal', !rekrut_boleh_pilih_jadwal($pdo, $tB));
rekrut_putuskan($pdo, (int) $hB['id'], 'menunggu', 'uji otomatis');
cek('dibatalkan: pesan belum lolos dicabut', !seleksi_ditolak(ambil_t($pdo, $B)));
cek('keputusan aneh ditolak', rekrut_putuskan($pdo, (int) $hB['id'], 'hapus', 'x')['ok'] === false);
cek('hasil tes versi 1 tidak bisa diputuskan dari sini', rekrut_putuskan($pdo, 0, 'lulus', 'x')['ok'] === false);
$langkahL = rekrut_langkah_batch2($pdo, ambil_t($pdo, $A));
cek('dashboard lolos: ada tombol Pilih jadwal ke jadwal-interview.php', (bool) array_filter($langkahL, fn ($x) => $x['url'] === 'jadwal-interview.php' && $x['aksi'] === 'Pilih jadwal'));
cek('dashboard lolos: link grup Batch 2 muncul', (bool) array_filter($langkahL, fn ($x) => $x['url'] === $grupLink && $x['aksi'] === 'Gabung'));
cek('lolos: boleh gabung grup', rekrut_boleh_gabung_grup($pdo, ambil_t($pdo, $A)));
$isiU = rekrut_isi_undangan($pdo, ambil_t($pdo, $A));
cek('email undangan berisi link login dan tombol pilih jadwal', strpos($isiU['html'], '/masuk-talent') !== false && strpos($isiU['html'], 'Pilih jadwal interview') !== false);
cek('email undangan berisi link grup Batch 2 (html dan teks)', strpos($isiU['html'], htmlspecialchars($grupLink, ENT_QUOTES)) !== false && strpos($isiU['teks'], $grupLink) !== false);
cek('email undangan tanpa tanda pisah panjang', !preg_match('/\x{2014}|\x{2013}/u', $isiU['html'] . $isiU['teks'] . $isiU['judul']));
cek('talent yang keputusannya dibatalkan (menunggu) tidak boleh gabung grup', !rekrut_boleh_gabung_grup($pdo, ambil_t($pdo, $B)));

echo "\n== 6. Jadwal interview ==\n";
$hariUji = date('Y-m-d', strtotime('+3 days'));
$buat = rekrut_buat_slot($pdo, $hariUji, '07:03', '08:03', 20, 'uji otomatis');
cek('HRD membuat 3 slot 20 menit dari 07.03 sampai 08.03', $buat['ok'] && $buat['dibuat'] === 3, json_encode($buat));
cek('dibuat ulang: slot yang sama dilewati', rekrut_buat_slot($pdo, $hariUji, '07:03', '08:03', 20, 'uji')['dilewati'] === 3);
cek('jam selesai sebelum mulai ditolak', rekrut_buat_slot($pdo, $hariUji, '09:00', '08:00', 20, 'uji')['ok'] === false);
cek('tanggal lewat ditolak', rekrut_buat_slot($pdo, '2020-01-01', '09:00', '10:00', 20, 'uji')['ok'] === false);
cek('durasi tidak wajar ditolak', rekrut_buat_slot($pdo, $hariUji, '09:00', '10:00', 3, 'uji')['ok'] === false);
$st = $pdo->prepare("SELECT id FROM interview_slot WHERE mulai BETWEEN ? AND ? ORDER BY mulai");
$st->execute([$hariUji . ' 07:03:00', $hariUji . ' 07:43:00']);
$slotUji = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
cek('slot uji ada di daftar slot kosong', count(array_intersect($slotUji, array_map('intval', array_column(rekrut_slot_kosong($pdo), 'id')))) === 3);

$tA = ambil_t($pdo, $A);
$h = rekrut_pilih_slot($pdo, $tA, $slotUji[0]);
cek('talent lolos memilih slot', $h['ok'] && (int) $h['slot']['id'] === $slotUji[0] && $h['slot']['status'] === 'dipesan');
cek('slot yang sudah dipilih hilang dari daftar kosong', !in_array($slotUji[0], array_map('intval', array_column(rekrut_slot_kosong($pdo), 'id')), true));
$h = rekrut_pilih_slot($pdo, $tA, $slotUji[1]);
cek('talent mengganti ke slot lain', $h['ok'] && (int) $h['slot']['id'] === $slotUji[1]);
$lama = $pdo->query('SELECT talent_id, status FROM interview_slot WHERE id = ' . $slotUji[0])->fetch(PDO::FETCH_ASSOC);
cek('slot lama terbuka lagi setelah diganti', $lama['talent_id'] === null && $lama['status'] === 'buka');
cek('satu talent hanya punya satu slot', (int) $pdo->query('SELECT COUNT(*) FROM interview_slot WHERE talent_id = ' . $A)->fetchColumn() === 1);

/* Talent C lolos lalu berebut slot yang sudah dipakai A. */
tes2_mulai($pdo, $C); tes2_kumpulkan($pdo, tes2_hasil($pdo, $C), $semuaBenar);
rekrut_putuskan($pdo, (int) tes2_hasil($pdo, $C)['id'], 'lulus', 'uji otomatis', false);
$h = rekrut_pilih_slot($pdo, ambil_t($pdo, $C), $slotUji[1]);
cek('slot yang sudah diisi orang lain tidak bisa direbut', $h['ok'] === false);
cek('slot A tetap milik A', (int) $pdo->query('SELECT talent_id FROM interview_slot WHERE id = ' . $slotUji[1])->fetchColumn() === $A);
cek('talent yang tidak lolos tidak bisa memilih', rekrut_pilih_slot($pdo, ambil_t($pdo, $B), $slotUji[2])['ok'] === false);
cek('angkatan lama tidak bisa memilih', rekrut_pilih_slot($pdo, ambil_t($pdo, $L), $slotUji[2])['ok'] === false);
cek('jadwal 3 hari lagi masih boleh diubah', rekrut_boleh_ubah(rekrut_slot_talent($pdo, $A)));
cek('jadwal 2 jam lagi tidak boleh diubah', !rekrut_boleh_ubah(['status' => 'dipesan', 'mulai' => date('Y-m-d H:i:s', time() + 7200)]));
$langkahJ = rekrut_langkah_batch2($pdo, ambil_t($pdo, $A));
cek('dashboard menampilkan jadwal yang dipilih', (bool) array_filter($langkahJ, fn ($x) => strpos($x['judul'], 'Jadwal interview: ') === 0));
cek('slot terisi tidak bisa dihapus', rekrut_hapus_slot($pdo, $slotUji[1]) === false);
cek('HRD menandai sudah interview', rekrut_tandai_slot($pdo, $slotUji[1], 'selesai') && rekrut_slot_talent($pdo, $A)['status'] === 'selesai');
cek('setelah interview jadwal tidak bisa diubah talent', !rekrut_boleh_ubah(rekrut_slot_talent($pdo, $A)));
cek('aksi slot tidak dikenal ditolak', rekrut_tandai_slot($pdo, $slotUji[1], 'hapus_semua') === false);
cek('HRD melepas talent dari slot', rekrut_tandai_slot($pdo, $slotUji[1], 'lepas') && rekrut_slot_talent($pdo, $A) === null);
$h = rekrut_pilih_slot($pdo, ambil_t($pdo, $A), $slotUji[2]);
cek('talent bisa memilih lagi setelah dilepas', $h['ok']);
cek('batal sendiri berhasil', rekrut_batal_slot($pdo, $A)['ok'] && rekrut_slot_talent($pdo, $A) === null);
rekrut_pilih_slot($pdo, ambil_t($pdo, $A), $slotUji[2]);
rekrut_putuskan($pdo, (int) tes2_hasil($pdo, $A)['id'], 'tidak', 'uji otomatis');
cek('dinyatakan tidak lolos: slotnya otomatis dilepas', rekrut_slot_talent($pdo, $A) === null);
cek('slot kosong bisa dihapus', rekrut_hapus_slot($pdo, $slotUji[0]) === true);
cek('label waktu berbahasa Indonesia', preg_match('/^(Senin|Selasa|Rabu|Kamis|Jumat|Sabtu|Minggu), \d+ \w+ 20\d\d · 07\.23 WIB$/u', rekrut_label_waktu($hariUji . ' 07:23:00')) === 1, rekrut_label_waktu($hariUji . ' 07:23:00'));

echo "\n== 7. Peran HRD ==\n";
cek('peran HRD terdaftar', isset(ADMIN_PERAN['hrd']));
$enum = (string) $pdo->query("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'admin_users' AND COLUMN_NAME = 'peran'")->fetchColumn();
cek('kolom peran di database menerima hrd', strpos($enum, "'hrd'") !== false, $enum);
$_SESSION['admin_peran'] = 'hrd';
cek('HRD boleh membuka Seleksi, Jadwal Interview, Talent, Hasil Tes, Akun', admin_halaman_boleh('seleksi.php') && admin_halaman_boleh('interview.php') && admin_halaman_boleh('index.php') && admin_halaman_boleh('tes-hasil.php') && admin_halaman_boleh('akun.php'));
cek('HRD tidak boleh membuka Order, Penarikan, Tim, Talent Aktif', !admin_halaman_boleh('order.php') && !admin_halaman_boleh('penarikan.php') && !admin_halaman_boleh('tim.php') && !admin_halaman_boleh('talent-aktif.php'));
$_SESSION['admin_peran'] = 'staf';
cek('staf tetap boleh membuka semua halaman operasional', admin_halaman_boleh('order.php') && admin_halaman_boleh('seleksi.php'));
unset($_SESSION['admin_peran']);
$auth = (string) @file_get_contents(__DIR__ . '/../includes/auth.php');
cek('pembatas HRD terpasang di require_admin_login', strpos($auth, "admin_halaman_boleh(basename(") !== false);
$idx = (string) @file_get_contents(__DIR__ . '/../admin/index.php');
cek('HRD tidak bisa menghapus talent atau menutup pendaftaran', strpos($idx, "admin_adalah_hrd() && in_array(\$action, ['delete', 'toggle_reg_talent', 'reset_password'], true)") !== false);
$tim = (string) @file_get_contents(__DIR__ . '/../admin/tim.php');
cek('pilihan peran HRD ada di halaman Tim admin', strpos($tim, 'value="hrd"') !== false);
$nav = (string) @file_get_contents(__DIR__ . '/../includes/admin-nav.php');
/* 3 Nov 2026: menu Seleksi digabung ke Hasil Tes, jadi 'seleksi.php' memang
   sudah tidak ada lagi di navigasi. Yang dijaga sekarang: satu menu Hasil Tes
   yang angkanya menjumlahkan kedua antrean, dan Seleksi benar-benar hilang
   supaya tidak ada dua pintu untuk hal yang sama. */
cek('menu Hasil Tes dan Jadwal Interview ada di navigasi', strpos($nav, "'tes-hasil.php'") !== false && strpos($nav, "'interview.php'") !== false);
cek('menu Seleksi sudah tidak berdiri sendiri', strpos($nav, "['seleksi.php'") === false);
cek('angka menu Hasil Tes menjumlahkan kedua antrean', strpos($nav, "\$navHitung['seleksi'] + \$navHitung['tes']") !== false);

echo "\n== 8. Halaman ==\n";
foreach (['tes-batch2.php', 'jadwal-interview.php', 'admin/tes-hasil.php', 'admin/interview.php'] as $f) {
    $isi = (string) @file_get_contents(__DIR__ . '/../' . $f);
    cek("$f ada dan memakai CSRF", $isi !== '' && strpos($isi, 'csrf_require()') !== false);
}
/* Panel Batch 2 sekarang berupa include, bukan halaman sendiri. CSRF-nya ikut
   pindah ke sana, jadi tetap harus ada. */
$panelB2 = (string) @file_get_contents(__DIR__ . '/../includes/tes-panel-b2.php');
cek('includes/tes-panel-b2.php ada dan memakai CSRF', $panelB2 !== '' && strpos($panelB2, 'csrf_require()') !== false);
cek('panel Batch 2 tidak bisa dibuka langsung dari web', strpos($panelB2, "defined('TC_ADMIN_TES')") !== false || strpos($panelB2, "!defined('TC_ADMIN_TES')") !== false);
foreach (['admin/seleksi.php', 'admin/tes-hasil.php', 'admin/interview.php'] as $f) {
    cek("$f mewajibkan login admin", strpos((string) @file_get_contents(__DIR__ . '/../' . $f), 'require_admin_login()') !== false);
}
$sel = (string) @file_get_contents(__DIR__ . '/../admin/seleksi.php');
cek('admin/seleksi.php jadi pengalih ke Hasil Tes', strpos($sel, "Location: tes-hasil.php?") !== false && strpos($sel, '301') !== false);
cek('pengalih ikut membawa tab dan kata pencarian', strpos($sel, "\$bawa['tab']") !== false && strpos($sel, "\$bawa['cari']") !== false);
foreach (['tes-batch2.php', 'jadwal-interview.php'] as $f) {
    cek("$f mewajibkan login talent", strpos((string) @file_get_contents(__DIR__ . '/../' . $f), 'require_talent_login()') !== false);
}
$tt = (string) @file_get_contents(__DIR__ . '/../tes-talent.php');
cek('tes-talent.php mengalihkan Batch 2 ke tes-batch2.php', strpos($tt, "redirect('tes-batch2.php')") !== false);
$hijau = false;
foreach (['tes-batch2.php', 'jadwal-interview.php', 'admin/seleksi.php', 'admin/interview.php'] as $f) {
    if (preg_match('/#(12633A|22A05B|D3F2DD|0A7A61|D4F5EE|3DDC84|2ECC71)/i', (string) @file_get_contents(__DIR__ . '/../' . $f))) { $hijau = true; }
}
cek('halaman baru tanpa warna hijau', !$hijau);

echo "\n== 9. Bersih-bersih ==\n";
$daftarId = implode(',', $semuaId);
$pdo->exec("DELETE FROM interview_slot WHERE talent_id IN ($daftarId)");
$pdo->exec("DELETE FROM interview_slot WHERE dibuat_oleh IN ('uji otomatis', 'uji') AND talent_id IS NULL");
$pdo->exec("DELETE FROM tes_hasil WHERE talent_id IN ($daftarId)");
$pdo->exec("DELETE FROM talents WHERE id IN ($daftarId)");
cek('talent uji terhapus', (int) $pdo->query("SELECT COUNT(*) FROM talents WHERE id IN ($daftarId)")->fetchColumn() === 0);
cek('hasil tes uji terhapus', (int) $pdo->query("SELECT COUNT(*) FROM tes_hasil WHERE talent_id IN ($daftarId)")->fetchColumn() === 0);
cek('slot uji terhapus', (int) $pdo->query("SELECT COUNT(*) FROM interview_slot WHERE dibuat_oleh IN ('uji otomatis', 'uji')")->fetchColumn() === 0);

echo "\nHasil: $lulus lulus, $gagal gagal\n";
