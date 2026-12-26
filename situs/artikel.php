<?php
/**
 * Ruang Baca: indeks semua artikel TemanCerita. Tujuannya dua: memudahkan pembaca
 * menemukan bacaan lain, dan memberi Google satu halaman yang menautkan semua artikel.
 */
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/seo.php';
require_once __DIR__ . '/includes/ceri.php';

$pdo = temancerita_db();
$dasar = rtrim(APP_URL, '/');

$kelompok = [
    'Buat kepala yang ramai' => [
        ['cara-berhenti-overthinking.php', 'Cara berhenti overthinking malam hari', 'Enam langkah sederhana saat Si Ruwet datang jam 2 pagi.', 'kaget'],
        ['susah-tidur-overthinking.php', 'Susah tidur karena overthinking', 'Kenapa pikiran justru ramai saat mau tidur, dan apa yang membantu.', 'mengantuk'],
        ['susah-tidur-padahal-capek.php', 'Susah tidur padahal capek', 'Badan remuk tapi mata melek? Ini penyebab yang paling sering.', 'mengantuk'],
        ['social-battery-habis.php', 'Social battery habis', 'Artinya, tanda-tandanya, dan cara ngecas lagi tanpa merasa bersalah.', 'mengedip'],
    ],
    'Soal hubungan & perasaan' => [
        ['kesepian-padahal-punya-teman.php', 'Kesepian padahal punya teman', 'Kesepian itu soal kualitas koneksi, bukan jumlah teman.', 'mendengarkan'],
        ['cara-curhat-tanpa-merasa-beban.php', 'Cara curhat tanpa merasa jadi beban', 'Cara mulai cerita ke teman dengan nyaman untuk dua pihak.', 'sayang'],
        ['homesick-anak-rantau.php', 'Homesick anak rantau', 'Cara menghadapi kangen rumah tanpa menutup diri.', 'sayang'],
        ['quarter-life-crisis.php', 'Quarter life crisis di usia 20-an', 'Merasa tertinggal? Tanda dan langkah kecil untuk melewatinya.', 'senang'],
    ],
    'Tentang layanan TemanCerita' => [
        ['teman-curhat-online.php', 'Teman curhat online', 'Cara kerja dan batasannya.', 'mendengarkan'],
        ['teman-ngobrol-online.php', 'Teman ngobrol online', 'Ngobrol santai tanpa harus kenal lama.', 'senang'],
        ['teman-ngobrol-malam.php', 'Teman ngobrol malam', 'Saat semua orang sudah tidur.', 'mengantuk'],
        ['jasa-sleep-call.php', 'Jasa sleep call 24 jam', 'Ditemani lewat telepon sampai tidur, mulai Rp20.000 per jam.', 'mengantuk'],
        ['apa-itu-sleep-call.php', 'Sleep call artinya apa', 'Arti, contoh, manfaat, dan cara melakukannya.', 'mengantuk'],
        ['tarif-sleep-call.php', 'Tarif sleep call', 'Berapa biayanya dan cara menghitungnya.', 'mengedip'],
        ['pacar-virtual.php', 'Pacar virtual', 'Apa itu dan batasannya.', 'sayang'],
        ['rental-pacar-kondangan.php', 'Teman ke kondangan', 'Ditemani ke acara keluarga atau kondangan.', 'melambai'],
        ['apakah-jasa-teman-ngobrol-aman.php', 'Apakah jasa teman ngobrol aman?', 'Hal yang perlu kamu cek sebelum memesan.', 'utama'],
    ],
];

$page_title = 'Bacaan soal Overthinking, Susah Tidur, dan Curhat';
$page_description = 'Kumpulan bacaan TemanCerita soal overthinking, susah tidur, social battery, kesepian, anak rantau, dan quarter life crisis. Ditulis santai, ditemani Ceri.';
$page_og_image = $dasar . ceri_aset('/assets/img/ceri/og-ruang-ceri.jpg');
$daftarLd = [];
$n = 1;
foreach ($kelompok as $isi) { foreach ($isi as $a) { $daftarLd[] = ['@type' => 'ListItem', 'position' => $n++, 'url' => $dasar . '/' . $a[0], 'name' => $a[1]]; } }
$page_jsonld = [
    seo_remah(['Beranda' => $dasar . '/', 'Bacaan' => $dasar . '/artikel.php']),
    ['@context' => 'https://schema.org', '@type' => 'ItemList', 'name' => 'Bacaan TemanCerita', 'itemListElement' => $daftarLd],
];

require_once __DIR__ . '/includes/header.php';
echo ceri_gaya();
?>
<main class="container">
<div class="ceri-wrap">
  <nav class="remah" style="font-size:13px;color:#EAF0FF;margin-bottom:6px"><a href="/" style="color:#C8DCFF;text-decoration:none">Beranda</a> &rsaquo; Bacaan</nav>
  <div class="ceri-kepala">
    <?= ceri_img('mengedip', 140, '', 'Ceri mengedip', false) ?>
    <h1>bacaan buat <em>jam 2 pagi</em></h1>
    <p>ditulis santai, tanpa menggurui. kalau kepalamu lagi ramai, mulai dari mana aja.</p>
  </div>
  <div style="color:#EAF0FF;font-size:15.5px;line-height:1.75;max-width:680px;margin:18px 0 0">
    <p style="margin:0 0 14px">Kepala paling berisik biasanya datang pas lampu udah dimatiin. Chat yang belum dibales, omongan tadi siang, rencana yang belum jalan, semuanya minta dipikirin bareng. Bacaan di sini dibuat buat jam-jam itu.</p>
    <p style="margin:0 0 14px">Kalau pikiranmu muter terus, mulai dari cara berhenti overthinking. Kalau badan capek tapi mata tetap melek, baca soal susah tidur padahal capek. Kalau yang berat justru ramai tapi tetap ngerasa sendirian, ada bacaan soal kesepian padahal punya teman.</p>
    <p style="margin:0">Semuanya info umum, bukan nasihat medis. Kalau yang kamu rasain udah berminggu-minggu dan ganggu tidur, kerja, atau kuliah, ngobrol sama dokter atau psikolog ya.</p>
  </div>
  <?php foreach ($kelompok as $judul => $isi): ?>
  <h2 style="font-size:19px;color:#fff;margin:30px 0 12px"><?= e($judul) ?></h2>
  <div class="ceri-menu" style="margin:0">
    <?php foreach ($isi as $a): ?>
    <a class="ceri-tombol" href="<?= e($a[0]) ?>"><?= ceri_img($a[3], 58, '', '') ?><div><b><?= e($a[1]) ?></b><span><?= e($a[2]) ?></span></div><i aria-hidden="true">›</i></a>
    <?php endforeach; ?>
  </div>
  <?php endforeach; ?>
  <h2 style="font-size:19px;color:#fff;margin:30px 0 12px">Main dulu di Ruang Ceri</h2>
  <?= ceri_alat() ?>
</div>
</main>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
