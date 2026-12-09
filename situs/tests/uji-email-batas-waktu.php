<?php
/**
 * uji-email-batas-waktu.php
 *
 * Menjaga perbaikan 3 Nov 2026: klik "Lolos" di admin tidak boleh lagi
 * menjatuhkan halaman jadi "Server sedang sibuk".
 *
 * Kejadiannya begini. rekrut_putuskan() menyimpan keputusan ke database lebih
 * dulu, baru mengirim email undangan. Pengiriman emailnya sinkron: PHP
 * menunggu sampai server email menjawab. Batas waktunya 30 detik untuk
 * menyambung dan 40 detik untuk tiap baca, dan ada jalur cadangan yang dicoba
 * kalau jalur pertama gagal. Waktu server emailnya mulai menggantung, satu
 * klik bisa menahan PHP lebih dari seratus detik, lewat dari batas waktu PHP,
 * dan prosesnya mati di tengah.
 *
 * Yang dilihat HRD: halaman "Server sedang sibuk". Yang sebenarnya terjadi:
 * keputusannya sudah tersimpan, cuma emailnya yang gagal. HRD mengira
 * kliknya tidak masuk lalu mengklik lagi.
 *
 * Tidak perlu database: semuanya pemeriksaan struktur berkas dan perilaku
 * fungsi murni.
 *
 * Jalankan: php tests/uji-email-batas-waktu.php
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

$mailer = is_file($akar . '/includes/mailer.php') ? (string) file_get_contents($akar . '/includes/mailer.php') : '';
$panel  = is_file($akar . '/includes/tes-panel-b2.php') ? (string) file_get_contents($akar . '/includes/tes-panel-b2.php') : '';
$rekrut = is_file($akar . '/includes/rekrut.php') ? (string) file_get_contents($akar . '/includes/rekrut.php') : '';

periksa('includes/mailer.php ada', $mailer !== '');
periksa('includes/tes-panel-b2.php ada', $panel !== '');
periksa('includes/rekrut.php ada', $rekrut !== '');
if ($gagal !== []) {
    echo "Berkas belum lengkap:\n  " . implode("\n  ", $gagal) . "\n";
    exit(1);
}

/* ── 1. Batas waktu per percobaan ─────────────────────────────────────── */

periksa('ada fungsi batas waktu SMTP', strpos($mailer, 'function smtp_batas_detik') !== false);
periksa(
    'batas waktu web jauh lebih pendek daripada cron',
    (bool) preg_match("/PHP_SAPI === 'cli'\s*\n?\s*\?\s*\['sambung' => 30, 'baca' => 40\]\s*\n?\s*:\s*\['sambung' => 7,\s*'baca' => 10\]/", $mailer),
    'di web manusia sedang menunggu di depan tombol'
);
periksa(
    'angka 30 dan 40 tidak lagi ditulis langsung di stream_socket_client',
    strpos($mailer, "\$errstr, 30)") === false,
    'kalau masih, batas waktunya tidak ikut berubah di web'
);
periksa('waktu sambung diambil dari batas', strpos($mailer, "\$errstr, \$batas['sambung'])") !== false);
periksa('waktu baca diambil dari batas', strpos($mailer, "stream_set_timeout(\$fp, \$batas['baca'])") !== false);

/* ── 2. Anggaran waktu untuk seluruh percobaan ────────────────────────── */

periksa('ada anggaran waktu untuk seluruh pengiriman', strpos($mailer, '$anggaran') !== false);
periksa(
    'anggaran web 20 detik, cron 120 detik',
    (bool) preg_match("/\\\$anggaran = PHP_SAPI === 'cli' \? 120\.0 : 20\.0;/", $mailer)
);
periksa(
    'jalur cadangan dilewati kalau anggaran habis',
    (bool) preg_match('/microtime\(true\) - \$mulaiSemua\) > \$anggaran/', $mailer),
    'tanpa ini dua jalur yang sama-sama menggantung tetap bisa menghabiskan jatah PHP'
);

/* Hitungan kasar: skenario terburuk harus jauh di bawah batas waktu PHP.
   Hostinger memberi 60 detik untuk permintaan web. */
$batasPhpWeb = 60;
$terburukWeb = 20;   /* anggaran total di web */
periksa(
    'skenario terburuk di web masih di bawah batas waktu PHP',
    $terburukWeb < $batasPhpWeb * 0.6,
    "anggaran $terburukWeb detik vs batas $batasPhpWeb detik"
);
periksa(
    'cara lama memang melewati batas waktu PHP',
    (30 + 40) * 2 > $batasPhpWeb,
    'dua jalur x (30 sambung + 40 baca) = 140 detik, itu yang bikin halaman mati'
);

/* ── 3. Kegagalan permanen tidak dijanjikan "terkirim otomatis" ───────── */

periksa('ada daftar kegagalan permanen', strpos($mailer, '$permanen = [') !== false);
foreach (['authentication failed', 'invalid login', 'relay access denied', 'account suspended'] as $tanda) {
    periksa("kegagalan permanen \"$tanda\" dikenali", strpos($mailer, $tanda) !== false);
}
periksa(
    'kegagalan permanen mengembalikan false',
    (bool) preg_match('/foreach \(\$permanen as \$tanda\) \{\s*\n\s*if \(stripos\(\$gabung, \$tanda\) !== false\) \{ return false; \}/', $mailer),
    'sandi SMTP salah tidak akan sembuh sendiri, percuma diantrekan tujuh kali'
);
periksa(
    'kehabisan anggaran waktu tetap dianggap layak diulang',
    strpos($mailer, "stripos(\$gabung, 'tidak menjawab tepat waktu') !== false) { return true; }") !== false,
    'itu kegagalan sementara, bukan permanen'
);

/* ── 4. Antrean tidak diklaim kalau sebenarnya gagal ──────────────────── */

periksa(
    'email_outbox_tambah mengembalikan bool',
    (bool) preg_match('/function email_outbox_tambah\([^)]*\): bool/', $mailer),
    'dulu void dan menelan galatnya diam-diam'
);
periksa('kegagalan mengantrekan dicatat', strpos($mailer, "error_log('[email_outbox] gagal mengantrekan") !== false);
periksa(
    "status 'antre' hanya diberikan kalau benar-benar masuk tabel",
    (bool) preg_match("/if \(email_outbox_tambah\(.*?\)\) \{\s*\\\$hasil\['antre'\] = true;/s", $mailer),
    'kalau tidak, orang dijanjikan antrean yang isinya kosong'
);

/* ── 5. Pesan di layar jujur ──────────────────────────────────────────── */

periksa(
    'pesan menegaskan keputusannya sudah tersimpan',
    substr_count($panel, 'Lolos tersimpan') >= 3,
    'HRD mengklik berulang karena mengira kliknya tidak masuk'
);
periksa(
    'keputusan memang disimpan sebelum email dikirim',
    strpos($rekrut, "UPDATE tes_hasil SET keputusan = ?") < strpos($rekrut, 'rekrut_kirim_undangan('),
    'kalau urutannya terbalik, kalimat "tersimpan" jadi bohong'
);
periksa(
    'kegagalan email ditampilkan sebagai galat, bukan sukses',
    (bool) preg_match("/flash_set\(!empty\(\\\$em\['ok'\]\) \|\| !empty\(\\\$em\['antre'\]\) \? 'success' : 'error'/", $panel),
    'dulu kegagalan pun diberi warna sukses'
);
periksa(
    'pesan gagal tidak menjanjikan terkirim sendiri',
    strpos($panel, 'Ini tidak akan terkirim sendiri') !== false
);
periksa(
    'pesan gagal menunjukkan jalan keluar yang nyata',
    strpos($panel, 'Chat WhatsApp') !== false,
    'tombolnya memang ada di kartu yang sama'
);

/* ── Hasil ────────────────────────────────────────────────────────────── */

echo "\n";
if ($gagal === []) {
    echo "uji-email-batas-waktu: $lulus pemeriksaan, semua lolos\n";
    exit(0);
}
echo 'uji-email-batas-waktu: ' . count($gagal) . ' gagal dari ' . ($lulus + count($gagal)) . " pemeriksaan\n\n";
foreach ($gagal as $g) { echo "  x $g\n"; }
echo "\n";
exit(1);
