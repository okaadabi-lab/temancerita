<?php
/**
 * Membidik "susah tidur padahal capek", "capek tapi tidak bisa tidur", "begadang terus".
 * Bagian dari Ruang Ceri (rencana growth 90 hari, 30 Sep 2026).
 */
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/seo.php';
require_once __DIR__ . '/includes/ceri.php';

$pdo = temancerita_db();

$tanyaJawab = [
    ['tanya' => 'Kenapa saya justru segar di malam hari?', 'jawab' => 'Bisa karena jam biologis yang bergeser akibat sering begadang, atau karena malam adalah satu-satunya waktu yang terasa bebas. Menggeser jam bangun sedikit demi sedikit biasanya membantu.'],
    ['tanya' => 'Apakah tidur siang bikin susah tidur malam?', 'jawab' => 'Tidur siang yang terlalu lama atau terlalu sore bisa mengurangi rasa kantuk di malam hari. Kalau perlu, cukup 20 sampai 30 menit dan sebelum jam tiga sore.'],
    ['tanya' => 'Apakah mendengarkan suara orang bisa membantu tidur?', 'jawab' => 'Untuk sebagian orang, ya. Suara yang tenang dan obrolan pelan bisa membuat pikiran berhenti berputar. Itu sebabnya ada yang memilih sleep call. Tapi ini menemani, bukan mengobati gangguan tidur.'],
];

$page_title = 'Susah Tidur padahal Capek? Ini Penyebab dan Cara Mengatasinya | TemanCerita';
$page_description = 'Badan capek tapi mata tetap melek? Ini penyebab umum susah tidur padahal lelah, kebiasaan yang bisa dicoba malam ini, dan kapan sebaiknya periksa ke dokter.';
$page_jsonld = seo_artikel(
    'Susah Tidur padahal Capek: Kenapa Bisa dan Apa yang Bisa Dilakukan',
    'susah-tidur-padahal-capek.php',
    $page_description,
    'Susah Tidur padahal Capek',
    $tanyaJawab,
    '2026-09-30'
);

require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/gaya-artikel.php';
echo ceri_gaya();
?>

<main class="container">
<article class="artikel">
<nav class="remah"><a href="/">Beranda</a> &rsaquo; <a href="artikel.php">Bacaan</a> &rsaquo; Susah Tidur padahal Capek</nav>

<h1>Susah Tidur padahal Capek: Kenapa Bisa dan Apa yang Bisa Dilakukan</h1>

<p class="intro">Seharian penuh kegiatan, badan terasa remuk, tapi begitu rebahan mata justru terbuka lebar. Kondisi "capek tapi nggak bisa tidur" ini sangat umum, dan biasanya punya penyebab yang bisa dikenali.</p>

<div class="kotak-catatan"><p>Halaman ini bukan nasihat medis. TemanCerita menyediakan teman ngobrol, bukan layanan kesehatan. Kalau keluhannya menetap atau berat, yang tepat adalah dokter atau psikolog.</p></div>

<h2>Capek belum tentu mengantuk</h2>
<p>Lelah dan mengantuk adalah dua hal berbeda. Kamu bisa lelah secara fisik atau mental, tapi sistem di tubuh yang membuatmu mengantuk belum siap. Apalagi kalau tubuh masih dalam mode siaga karena stres: badan minta istirahat, tapi otak belum menurunkan gas.</p>
<h2>Penyebab yang paling sering</h2>
<ul>
<li><strong>Balas dendam waktu luang.</strong> Seharian tidak punya waktu untuk diri sendiri, jadi malam hari dipakai scroll atau nonton sampai larut.</li>
<li><strong>Stres dan pikiran yang belum selesai.</strong> Masalah yang belum tuntas ikut dibawa ke kasur.</li>
<li><strong>Kafein terlalu sore.</strong> Efek kopi atau teh bisa bertahan berjam-jam setelah diminum.</li>
<li><strong>Layar terang sampai menit terakhir.</strong> Cahaya dan isi konten sama-sama membuat otak tetap terjaga.</li>
<li><strong>Jam tidur yang berubah-ubah.</strong> Tubuh bingung kapan waktunya mengantuk.</li>
</ul>
<h2>Yang bisa dicoba malam ini</h2>
<ul>
<li>Buat jeda 30 menit sebelum tidur tanpa layar: redupkan lampu, cuci muka, siapkan baju besok.</li>
<li>Tulis hal yang masih mengganjal, lalu tutup bukunya.</li>
<li>Kalau sudah sekitar 20 menit di kasur belum tertidur, bangun sebentar dan lakukan hal tenang di tempat lain, lalu kembali saat mengantuk.</li>
<li>Tetapkan jam bangun yang sama setiap hari, termasuk akhir pekan.</li>
<li>Batasi kopi dan minuman berkafein setelah siang hari.</li>
</ul>
<?= ceri_catatan('ceri punya ritual lima menit: taruh hp di luar jangkauan tangan, tulis satu hal yang ngeganjel, napas pelan, sebut tiga hal kecil yang lumayan hari ini, terus bilang "udah cukup buat hari ini."', 'mengantuk') ?>
<h2>Kapan harus periksa ke dokter</h2>
<p>Kalau susah tidur terjadi hampir setiap malam selama lebih dari tiga minggu, membuatmu sulit beraktivitas di siang hari, atau disertai mendengkur keras dan napas terhenti saat tidur, sebaiknya periksakan ke dokter. Hindari memakai obat tidur tanpa resep.</p>
<p>Kalau yang bikin melek sebenarnya pikiran yang ramai, baca juga <a href="susah-tidur-overthinking.php">susah tidur karena overthinking</a>.</p>

<h2>Pertanyaan yang sering muncul</h2>
<?php foreach ($tanyaJawab as $tj): ?>
<div class="tanya">
<h3><?= e($tj['tanya']) ?></h3>
<p><?= e($tj['jawab']) ?></p>
</div>
<?php endforeach; ?>

<h2>Coba juga di Ruang Ceri</h2>
<?= ceri_alat() ?>

<div class="ajakan">
<h2>Kalau malam ini tetap melek</h2>
<p>Ada teman yang siap ngobrol pelan-pelan sampai kamu ngantuk. Ketiduran duluan juga nggak apa-apa.</p>
<a href="/?src=artikel#talents" class="btn btn-primary">Cari Teman Ngobrol</a>
<a href="/ceri" class="btn btn-outline" style="margin-left:8px;">Ke Ruang Ceri</a>
</div>

<div class="baca-lagi">
<h2>Baca juga</h2>
<ul>
<li><a href="susah-tidur-overthinking.php">Susah tidur karena overthinking</a></li>
<li><a href="apa-itu-sleep-call.php">Apa itu sleep call dan kenapa orang memesannya</a></li>
<li><a href="cara-berhenti-overthinking.php">Cara berhenti overthinking malam hari</a></li>
</ul>
</div>
</article>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
