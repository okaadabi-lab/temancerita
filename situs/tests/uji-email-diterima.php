<?php
/**
 * uji-email-diterima.php
 *
 * Menjaga dua hal yang diputuskan 5 November 2026:
 *
 *   1. Talent Batch 2 yang lolos masuk ke grup talent yang sudah ada
 *      (grup Batch 1), bukan grup Batch 2 yang terpisah. Teknisnya:
 *      wa_group_link_batch2 kosong berarti "pakai wa_group_link".
 *   2. Talent yang diterima setelah interview dikirimi email "kamu diterima"
 *      berisi link grup itu.
 *
 * Yang paling mudah salah di sini bukan isi emailnya, tapi KAPAN emailnya
 * dikirim. "Sudah interview" bukan "diterima": setelah slot ditandai selesai,
 * HRD masih bisa menyatakan belum lolos wawancara. Jadi email penerimaan
 * harus menempel di tombol "Setujui jadi talent", bukan di tombol "Sudah
 * interview". Kalau sampai tertukar, orang yang akhirnya tidak lolos sudah
 * menerima email bahwa dia diterima, dan itu tidak bisa ditarik kembali.
 *
 * Isi email dan fungsi grupnya dijalankan sungguhan di sini, dengan
 * app_setting() dan smtp_send() diganti pengganti, jadi tidak perlu database
 * dan tidak ada email yang benar-benar terkirim.
 *
 * Jalankan: php tests/uji-email-diterima.php
 */

if (PHP_SAPI !== 'cli' && !defined('TC_UJI_HTTP')) {
    http_response_code(404);
    exit;
}

$akar  = dirname(__DIR__);
$lulus = 0;
$gagal = [];

function periksa(string $nama, bool $benar, string $pesan = ''): void
{
    global $lulus, $gagal;
    if ($benar) { $lulus++; return; }
    $gagal[] = $pesan !== '' ? "$nama -> $pesan" : $nama;
}

/* ── Pengganti dunia luar ───────────────────────────────────────────────── */

if (!defined('APP_URL')) { define('APP_URL', 'https://temanceritaa.com'); }

$GLOBALS['setelan'] = [];
$GLOBALS['terkirim'] = [];

if (!function_exists('app_setting')) {
    function app_setting(PDO $pdo, string $key, ?string $default = null): ?string
    {
        $v = $GLOBALS['setelan'][$key] ?? null;
        return ($v === null || $v === '') ? $default : $v;
    }
}
if (!function_exists('smtp_send')) {
    function smtp_send(PDO $pdo, string $ke, string $nama, string $judul, string $html, string $teks, string $keperluan): array
    {
        $GLOBALS['terkirim'][] = compact('ke', 'nama', 'judul', 'html', 'teks', 'keperluan');
        return ['ok' => true];
    }
}

require_once $akar . '/includes/rekrut.php';

/* PDO tidak dipakai oleh fungsi yang diuji, tapi tanda tangannya menuntutnya.
   SQLite in-memory dipakai supaya objeknya nyata, bukan null yang dipaksa. */
try {
    $pdo = new PDO('sqlite::memory:');
} catch (Throwable $e) {
    echo "uji-email-diterima: PDO sqlite tidak tersedia, uji dihentikan\n";
    exit(1);
}

/* ── 1. Grup: kosong berarti pakai grup Batch 1 ─────────────────────────── */

$GLOBALS['setelan'] = [
    'wa_group_link' => 'https://chat.whatsapp.com/LAMA123',
    'wa_group_name' => 'TemanCerita Batch 1',
];
periksa(
    'batch2 kosong -> link grup Batch 1 dipakai',
    rekrut_link_grup($pdo) === 'https://chat.whatsapp.com/LAMA123',
    rekrut_link_grup($pdo)
);
periksa(
    'batch2 kosong -> nama grup Batch 1 dipakai',
    rekrut_nama_grup($pdo) === 'TemanCerita Batch 1',
    rekrut_nama_grup($pdo)
);

/* Nama Batch 2 yang masih nyangkut di app_settings tidak boleh menang waktu
   linknya kosong. Kalau menang, talent diajak ke grup Batch 1 tapi dibilang
   namanya "TemanCerita Batch 2". */
$GLOBALS['setelan']['wa_group_name_batch2'] = 'TemanCerita Batch 2';
periksa(
    'nama batch2 yang nyangkut tidak dipakai kalau linknya kosong',
    rekrut_nama_grup($pdo) === 'TemanCerita Batch 1',
    rekrut_nama_grup($pdo)
);

/* ── 2. Grup: kalau diisi, Batch 2 menang ───────────────────────────────── */

$GLOBALS['setelan']['wa_group_link_batch2'] = 'https://chat.whatsapp.com/BARU456';
periksa(
    'batch2 diisi -> link batch2 menang',
    rekrut_link_grup($pdo) === 'https://chat.whatsapp.com/BARU456',
    rekrut_link_grup($pdo)
);
periksa(
    'batch2 diisi -> nama batch2 menang',
    rekrut_nama_grup($pdo) === 'TemanCerita Batch 2',
    rekrut_nama_grup($pdo)
);
/* Spasi di awal atau akhir link adalah kesalahan tempel yang biasa. */
$GLOBALS['setelan']['wa_group_link_batch2'] = '   ';
periksa(
    'link batch2 isi spasi dianggap kosong',
    rekrut_link_grup($pdo) === 'https://chat.whatsapp.com/LAMA123',
    rekrut_link_grup($pdo)
);

/* ── 3. Isi email penerimaan ────────────────────────────────────────────── */

$GLOBALS['setelan'] = [
    'wa_group_link' => 'https://chat.whatsapp.com/LAMA123',
    'wa_group_name' => 'TemanCerita Batch 1',
];
$talent = ['id' => 7, 'name' => 'Celly Anindya', 'email' => 'celly@contoh.test'];
$isi = rekrut_isi_diterima($pdo, $talent);

periksa('judul email menyebut diterima', stripos($isi['judul'], 'diterima') !== false, $isi['judul']);
periksa('dipanggil nama depan saja', strpos($isi['teks'], 'Halo Celly,') === 0, substr($isi['teks'], 0, 20));
foreach (['teks', 'html'] as $bentuk) {
    periksa("[$bentuk] menyebut resmi diterima", stripos($isi[$bentuk], 'resmi diterima') !== false);
    periksa("[$bentuk] memuat link grup", strpos($isi[$bentuk], 'https://chat.whatsapp.com/LAMA123') !== false);
    periksa("[$bentuk] menyebut nama grupnya", strpos($isi[$bentuk], 'TemanCerita Batch 1') !== false);
    periksa("[$bentuk] menyebut profil sudah tampil", stripos($isi[$bentuk], 'tampil di website') !== false);
    periksa("[$bentuk] mengarahkan ke halaman masuk", strpos($isi[$bentuk], 'https://temanceritaa.com/masuk') !== false);
    periksa("[$bentuk] mengingatkan isi rekening", stripos($isi[$bentuk], 'rekening') !== false);
    /* Tidak boleh menyuruh memilih jadwal interview: interviewnya sudah lewat. */
    periksa("[$bentuk] tidak lagi menyuruh pilih jadwal interview", stripos($isi[$bentuk], 'pilih jadwal') === false);
}
periksa('html tidak bocor tag mentah ke teks', strpos($isi['teks'], '<div') === false);
periksa('nama dengan tanda kutip tidak merusak html', (function ($pdo) {
    $i = rekrut_isi_diterima($pdo, ['id' => 8, 'name' => 'A"B <b>', 'email' => 'x@contoh.test']);
    return strpos($i['html'], '<b>') === false || strpos($i['html'], 'A&quot;B') !== false;
})($pdo));

/* Kalau grupnya belum diatur sama sekali, emailnya tidak boleh memuat tombol
   grup yang kosong. */
$GLOBALS['setelan'] = [];
$isiTanpaGrup = rekrut_isi_diterima($pdo, $talent);
periksa('tanpa grup: tidak ada link whatsapp kosong', strpos($isiTanpaGrup['html'], 'chat.whatsapp.com') === false);
periksa('tanpa grup: dijanjikan menyusul', stripos($isiTanpaGrup['teks'], 'menyusul') !== false);

/* ── 3b. Siapa yang berhak melihat link grup ────────────────────────────── */

/*
 * Keputusan 6 Nov 2026: link grup hanya untuk yang sudah RESMI jadi talent.
 * Sebelumnya yang baru lolos tes juga sudah bisa masuk, akibatnya grup berisi
 * orang yang akhirnya tidak diterima dan harus dikeluarkan satu-satu.
 *
 * Ini yang paling mudah bocor lagi tanpa sengaja, karena link grupnya dipakai
 * di empat tempat: dashboard talent aktif, langkah dashboard Batch 2, email
 * undangan interview, dan email penerimaan. Dua tempat pertama dan email
 * undangan TIDAK boleh membawanya.
 */

$GLOBALS['setelan'] = ['wa_group_link' => 'https://chat.whatsapp.com/LAMA123'];

/**
 * Pembungkus. rekrut_boleh_gabung_grup() harus bisa dijawab cuma dari kolom
 * is_approved, tanpa menyentuh database. Kalau suatu saat syaratnya diganti
 * jadi sesuatu yang perlu query (misalnya dikembalikan ke
 * rekrut_boleh_pilih_jadwal yang memanggil tes2_hasil), di sini dia akan
 * melempar PDOException dan uji ini mati tanpa pesan. Jadi galatnya ditangkap
 * dan dilaporkan sebagai kegagalan yang bisa dibaca.
 */
function boleh_gabung($pdo, array $talent)
{
    try {
        return rekrut_boleh_gabung_grup($pdo, $talent);
    } catch (Throwable $e) {
        return 'GALAT: ' . $e->getMessage();
    }
}

periksa(
    'syaratnya bisa dijawab tanpa menyentuh database',
    is_bool(boleh_gabung($pdo, ['id' => 1, 'is_approved' => 1])),
    (string) boleh_gabung($pdo, ['id' => 1, 'is_approved' => 1])
);
periksa(
    'yang sudah jadi talent boleh melihat link grup',
    boleh_gabung($pdo, ['id' => 1, 'is_approved' => 1]) === true,
    'syaratnya tidak lagi memakai is_approved'
);
periksa(
    'yang belum jadi talent tidak boleh melihat link grup',
    boleh_gabung($pdo, ['id' => 1, 'is_approved' => 0]) === false,
    'yang baru lolos tes masih bisa masuk grup'
);
periksa(
    'kolom is_approved hilang dianggap belum jadi talent',
    boleh_gabung($pdo, ['id' => 1]) === false
);
$GLOBALS['setelan'] = [];
periksa(
    'tanpa link tersimpan, tidak ada yang boleh gabung',
    boleh_gabung($pdo, ['id' => 1, 'is_approved' => 1]) === false
);

/* Email undangan interview dikirim waktu orang baru lolos tes, jadi tidak
   boleh membawa link grup sama sekali. */
$GLOBALS['setelan'] = [
    'wa_group_link' => 'https://chat.whatsapp.com/LAMA123',
    'wa_group_name' => 'TemanCerita Talent',
];
$isiUndangan = rekrut_isi_undangan($pdo, ['id' => 9, 'name' => 'Rina', 'email' => 'rina@contoh.test']);
foreach (['teks', 'html'] as $bentuk) {
    periksa(
        "[undangan $bentuk] tidak memuat link grup",
        strpos($isiUndangan[$bentuk], 'chat.whatsapp.com') === false,
        'undangan interview masih membocorkan link grup'
    );
    periksa(
        "[undangan $bentuk] menjelaskan linknya menyusul setelah diterima",
        stripos($isiUndangan[$bentuk], 'setelah kamu resmi diterima') !== false
    );
    periksa(
        "[undangan $bentuk] masih mengajak pilih jadwal interview",
        stripos($isiUndangan[$bentuk], 'pilih jadwal') !== false,
        'inti undangannya hilang'
    );
}

/* Langkah dashboard untuk Batch 2 yang belum disetujui tidak boleh punya
   tombol dengan alamat chat.whatsapp.com. Dibaca dari berkasnya, karena
   menjalankannya butuh database. */
$posLangkah = strpos($rek ?? '', '');
$isiRek = (string) @file_get_contents($akar . '/includes/rekrut.php');
$posFn = strpos($isiRek, 'function rekrut_langkah_batch2');
$blokLangkah = $posFn !== false ? substr($isiRek, $posFn) : '';
periksa('fungsi rekrut_langkah_batch2 ketemu', $blokLangkah !== '');
periksa(
    'langkah Batch 2 tidak memakai rekrut_link_grup() sebagai url',
    strpos($blokLangkah, "'url' => rekrut_link_grup(") === false,
    'talent yang belum disetujui masih diberi tombol Gabung'
);
periksa(
    'langkah Batch 2 tetap menjelaskan soal grup',
    strpos($blokLangkah, 'Grup WhatsApp talent') !== false,
    'talent tidak diberi tahu grupnya ada dan kapan dapat linknya'
);

/* Dashboard tidak boleh menyiapkan link grup untuk talent Batch 2 yang belum
   disetujui, walaupun variabelnya kebetulan tidak dipakai. */
$dash = (string) @file_get_contents($akar . '/dashboard-talent.php');
periksa('dashboard-talent.php terbaca', $dash !== '');
periksa(
    'dashboard mengosongkan link grup untuk Batch 2 yang belum disetujui',
    strpos($dash, '$waBatch2) {' . "\n" . '    $waLink = ' . "''" . ';') !== false,
    'variabel link grup masih diisi di jalur talent yang belum berhak'
);
/* Diperiksa variabelnya, bukan cuma ada-tidaknya app_setting() di berkas:
   app_setting($pdo, 'wa_group_link', '') juga muncul di jalur Angkatan 1,
   jadi mencari string itu saja tetap lolos walaupun grup talent aktif
   dikembalikan ke konstanta. */
periksa(
    'grup talent aktif diambil dari pengaturan, bukan cuma konstanta',
    strpos($dash, "\$grupAktif = trim((string) app_setting(\$pdo, 'wa_group_link', ''));") !== false,
    'link grup punya dua sumber; suatu saat yang satu diganti dan yang lain tidak'
);
periksa(
    'konstanta config masih dipakai sebagai cadangan',
    strpos($dash, "defined('GRUP_TALENT_AKTIF')") !== false
);

/* ── 4. Pengirimannya memakai keperluan yang benar ──────────────────────── */

$GLOBALS['setelan'] = ['wa_group_link' => 'https://chat.whatsapp.com/LAMA123'];
$GLOBALS['terkirim'] = [];
$h = rekrut_kirim_diterima($pdo, $talent);
periksa('rekrut_kirim_diterima mengirim satu email', count($GLOBALS['terkirim']) === 1, (string) count($GLOBALS['terkirim']));
periksa('hasilnya ok', !empty($h['ok']));
if ($GLOBALS['terkirim'] !== []) {
    $k = $GLOBALS['terkirim'][0];
    periksa('dikirim ke alamat talent', $k['ke'] === 'celly@contoh.test', $k['ke']);
    /* Penandanya dipakai untuk mencegah kiriman dobel, jadi harus 'diterima'.
       Kalau diganti, rekrut_sudah_dikabari_diterima() tidak akan pernah
       menemukan apa pun dan semua orang bisa dikirimi dua kali. */
    periksa('keperluannya "diterima"', $k['keperluan'] === 'diterima', $k['keperluan']);
}

/* ── 5. Penjaga kiriman dobel membaca penanda yang sama ─────────────────── */

$rek = (string) @file_get_contents($akar . '/includes/rekrut.php');
periksa(
    'penjaga dobel mencari keperluan diterima di email_log',
    preg_match("/function rekrut_sudah_dikabari_diterima.*?keperluan LIKE 'diterima%'/s", $rek) === 1,
    'penandanya tidak cocok dengan yang dipakai saat mengirim'
);
periksa(
    'penjaga dobel hanya menghitung kiriman yang berhasil',
    preg_match('/function rekrut_sudah_dikabari_diterima.*?berhasil = 1/s', $rek) === 1,
    'kiriman yang gagal ikut dihitung, tombol kirim ulang jadi tidak berguna'
);

/* ── 6. Kapan emailnya dikirim: setujui, BUKAN selesai ──────────────────── */

$iv = (string) @file_get_contents($akar . '/admin/interview.php');
periksa('admin/interview.php terbaca', $iv !== '');

$posSetujui = strpos($iv, "elseif (\$aksi === 'setujui')");
$posTandai  = strpos($iv, "in_array(\$aksi, ['selesai', 'tidak_hadir', 'dipesan', 'lepas'], true)");
periksa('cabang setujui ada', $posSetujui !== false);
periksa('cabang tandai slot ada', $posTandai !== false);

if ($posSetujui !== false) {
    $akhirSetujui = strpos($iv, '} else {', $posSetujui);
    $blokSetujui = $akhirSetujui !== false ? substr($iv, $posSetujui, $akhirSetujui - $posSetujui) : '';
    periksa('blok setujui bisa dipotong', $blokSetujui !== '');
    periksa(
        'email penerimaan dikirim di cabang setujui',
        strpos($blokSetujui, 'kabari_diterima(') !== false,
        'tombol Setujui tidak mengirim email apa pun'
    );
    periksa(
        'setujui tetap menyetujui talentnya',
        strpos($blokSetujui, 'set_talent_approved(') !== false
    );
}
if ($posTandai !== false) {
    $akhirTandai = strpos($iv, 'security_log', $posTandai);
    $blokTandai = $akhirTandai !== false ? substr($iv, $posTandai, $akhirTandai - $posTandai) : '';
    periksa(
        'menandai "sudah interview" TIDAK mengirim email penerimaan',
        strpos($blokTandai, 'kabari_diterima(') === false && strpos($blokTandai, 'rekrut_kirim_diterima(') === false,
        'orang yang nanti tidak lolos wawancara sudah dikabari diterima'
    );
}
/* Cabang "belum lolos wawancara" juga tidak boleh mengirimnya. */
$posTolak = strpos($iv, "seleksi_tolak(\$pdo, \$tid, 'wawancara'");
periksa('cabang belum lolos wawancara ada', $posTolak !== false);
if ($posTolak !== false) {
    $blokTolak = substr($iv, $posTolak, 600);
    periksa(
        'cabang belum lolos tidak mengirim email penerimaan',
        strpos($blokTolak, 'kabari_diterima(') === false,
        'yang tidak lolos justru dikabari diterima'
    );
}

/* ── 7. Rantai require di interview.php ─────────────────────────────────── */

/* Pelajaran dari regresi "server sedang sibuk": fungsi yang ada tapi belum
   dimuat tidak terlihat oleh php -l, dan jalurnya cuma kebuka waktu POST. */
foreach ([
    'mailer.php'   => 'app_setting',
    'rekrut.php'   => 'rekrut_kirim_diterima',
    'security.php' => 'security_log',
] as $berkas => $fn) {
    periksa(
        "interview.php me-require $berkas",
        strpos($iv, "require_once __DIR__ . '/../includes/" . $berkas . "'") !== false,
        "memanggil $fn() tanpa memuatnya; halaman 500 saat POST"
    );
}
periksa(
    'mailer.php dimuat sebelum rekrut.php di interview.php',
    (int) strpos($iv, "includes/mailer.php") < (int) strpos($iv, "includes/rekrut.php")
);

/* ── 8. Aksi massal dan kirim ulang ─────────────────────────────────────── */

periksa('ada aksi kirim massal', strpos($iv, "\$aksi === 'kabari_massal'") !== false);
periksa('ada aksi kirim ulang per talent', strpos($iv, "\$aksi === 'kabari_satu'") !== false);
$posMassal = strpos($iv, "\$aksi === 'kabari_massal'");
if ($posMassal !== false) {
    $blokMassal = substr($iv, $posMassal, 1400);
    periksa(
        'kirim massal melewati yang sudah pernah dikirim',
        strpos($blokMassal, 'rekrut_sudah_dikabari_diterima(') !== false,
        'aman diklik dua kali tidak terjamin, orang bisa dapat email dobel'
    );
    periksa(
        'kirim massal hanya menyasar yang sudah selesai interview',
        strpos($blokMassal, "s.status = 'selesai'") !== false,
        'yang belum interview ikut dikabari diterima'
    );
    periksa(
        'kirim massal hanya menyasar yang sudah disetujui',
        strpos($blokMassal, 't.is_approved = 1') !== false,
        'yang belum disetujui ikut dikabari diterima'
    );
    periksa(
        'kirim massal diberi jeda antar kiriman',
        strpos($blokMassal, 'usleep(') !== false,
        'tanpa jeda, kiriman banyak kena ratelimit Hostinger'
    );
}
periksa(
    'aksi massal dan kirim ulang dijaga CSRF',
    substr_count($iv, 'csrf_require()') >= 1 && strpos($iv, 'name="aksi" value="kabari_massal"') !== false
);

/* ── 9. Halaman admin punya tempat mengatur grup Batch 2 ────────────────── */

$wb = (string) @file_get_contents($akar . '/admin/wa-blast.php');
periksa('admin/wa-blast.php terbaca', $wb !== '');
periksa('ada form simpan grup Batch 2', strpos($wb, "simpan_link_batch2") !== false);
periksa('link Batch 2 divalidasi harus chat.whatsapp.com', strpos($wb, 'chat\\.whatsapp\\.com') !== false);
periksa(
    'dijelaskan kosong berarti pakai grup Batch 1',
    stripos($wb, 'pakai grup Batch 1') !== false,
    'tidak jelas apa artinya mengosongkan kolomnya'
);

/* ── Hasil ─────────────────────────────────────────────────────────────── */

echo "\n";
if ($gagal === []) {
    echo "uji-email-diterima: $lulus pemeriksaan, semua lolos\n";
    exit(0);
}
echo 'uji-email-diterima: ' . count($gagal) . ' gagal dari ' . ($lulus + count($gagal)) . " pemeriksaan\n\n";
foreach ($gagal as $g) { echo "  x $g\n"; }
echo "\n";
exit(1);
