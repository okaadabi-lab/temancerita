<?php
/**
 * Membidik "cara berhenti overthinking", "overthinking malam hari", "cara menghilangkan overthinking".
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
    ['tanya' => 'Apakah overthinking itu gangguan mental?', 'jawab' => 'Overthinking sendiri adalah pola pikir yang umum dialami siapa saja. Tapi kalau sangat sering, sulit dikendalikan, dan mengganggu hidup sehari-hari, bisa jadi bagian dari kecemasan yang perlu diperiksa profesional.'],
    ['tanya' => 'Berapa lama cara-cara ini mulai terasa?', 'jawab' => 'Menulis isi kepala dan latihan napas bisa terasa malam itu juga. Jadwal khawatir biasanya butuh beberapa hari sampai dua minggu untuk mulai jadi kebiasaan.'],
    ['tanya' => 'Apakah main HP membantu mengalihkan overthinking?', 'jawab' => 'Sering kali justru menambah bahan pikiran baru. Kalau butuh pengalihan, pilih yang tenang dan tidak memancing emosi, seperti membaca buku ringan atau audio yang menenangkan.'],
];

$page_title = 'Cara Berhenti Overthinking Malam Hari: 6 Langkah yang Bisa Dicoba | TemanCerita';
$page_description = 'Pikiran muter terus tiap mau tidur? Ini cara berhenti overthinking malam hari: pindahkan isi kepala, jadwalkan waktu khawatir, uji skenario terburuk, dan tahu kapan butuh bantuan.';
$page_jsonld = seo_artikel(
    'Cara Berhenti Overthinking Malam Hari (yang Bisa Dicoba Malam Ini)',
    'cara-berhenti-overthinking.php',
    $page_description,
    'Cara Berhenti Overthinking',
    $tanyaJawab,
    '2026-09-30'
);

require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/gaya-artikel.php';
echo ceri_gaya();
?>

<main class="container">
<article class="artikel">
<nav class="remah"><a href="/">Beranda</a> &rsaquo; <a href="artikel.php">Bacaan</a> &rsaquo; Cara Berhenti Overthinking</nav>

<h1>Cara Berhenti Overthinking Malam Hari (yang Bisa Dicoba Malam Ini)</h1>

<p class="intro">Lampu sudah dimatikan, tapi kepala justru menyalakan semuanya: obrolan kemarin, rencana besok, skenario yang belum tentu terjadi. Di komik Ceri, wujudnya kami sebut Si Ruwet. Kabar baiknya, overthinking bisa dilatih untuk mengecil. Berikut langkah sederhana yang bisa kamu coba malam ini juga.</p>

<div class="kotak-catatan"><p>Halaman ini bukan nasihat medis. TemanCerita menyediakan teman ngobrol, bukan layanan kesehatan. Kalau keluhannya menetap atau berat, yang tepat adalah dokter atau psikolog.</p></div>

<h2>Kenapa overthinking paling kencang di malam hari</h2>
<p>Siang hari perhatianmu habis untuk hal lain. Pikiran yang mengganjal tidak hilang, cuma antre. Begitu semuanya sepi dan tidak ada yang mengalihkan, antrean itu maju bersamaan. Ditambah badan yang lelah, kemampuan menimbang jadi turun, sehingga hal kecil terasa lebih besar dan lebih menakutkan daripada aslinya.</p>
<h2>1. Pindahkan isi kepala ke kertas</h2>
<p>Ambil kertas atau catatan di HP, lalu tulis semua yang berputar tanpa disusun dan tanpa dibaca ulang. Tujuannya bukan menyelesaikan masalah, tapi memindahkannya. Pikiran yang sudah tercatat cenderung berhenti menuntut untuk terus diingat, karena otak tahu "sudah ada yang pegang".</p>
<h2>2. Kasih jadwal khusus buat khawatir</h2>
<p>Kedengarannya aneh, tapi cara ini sering dipakai: tentukan 15 menit di sore hari sebagai "waktu khawatir". Kalau malamnya Si Ruwet datang, bilang ke diri sendiri, "ini masuk jadwal besok jam lima." Lama-lama otak belajar bahwa kasur bukan tempat rapat.</p>
<h2>3. Pisahkan yang bisa dikerjakan dan yang cuma bisa ditunggu</h2>
<p>Dari daftar yang kamu tulis, beri tanda pada hal yang bisa kamu lakukan sesuatu terhadapnya. Untuk yang bisa, tulis satu langkah kecil paling awal, misalnya "kirim email jam 9". Untuk yang tidak bisa dikendalikan, akui saja bahwa itu memang di luar tanganmu malam ini.</p>
<h2>4. Uji skenario terburuknya</h2>
<p>Overthinking hampir selalu memilih kemungkinan paling buruk. Coba tanya balik: buktinya apa? Kemungkinan lain apa saja? Kalau pun yang terburuk terjadi, apa yang akan kamu lakukan? Pertanyaan terakhir ini biasanya bikin masalahnya terasa lebih bisa dihadapi.</p>
<?= ceri_catatan('si ruwet paling suka skenario terburuk. waktu chat cuma dibaca, dia langsung bilang "pasti dia marah". padahal bisa aja orangnya ketiduran. coba tulis tiga kemungkinan lain, biasanya si ruwet mulai mengecil.', 'mendengarkan') ?>
<h2>5. Tenangkan badan dulu, baru kepala</h2>
<p>Kepala yang ramai sering menempel di badan yang tegang. Coba tarik napas empat hitungan, tahan empat, lalu buang pelan enam hitungan, ulangi beberapa kali. Setelah itu kendurkan otot dari bahu sampai kaki satu per satu. Badan yang tenang mengirim sinyal aman ke otak.</p>
<h2>6. Cerita ke orang lain</h2>
<p>Pikiran yang diucapkan ke orang lain berhenti berputar sendiri. Kadang yang dibutuhkan bukan nasihat, tapi didengarkan sampai selesai. Kalau belum siap cerita ke orang terdekat, kamu bisa menulisnya di <a href="kotak-curhat.php">kotak curhat anonim</a>, atau ngobrol dengan <a href="teman-ngobrol-malam.php">teman ngobrol malam</a> yang memang sengaja bangun di jam segitu.</p>
<h2>Kapan overthinking perlu dibicarakan ke profesional</h2>
<p>Kalau overthinking terjadi hampir setiap hari selama berminggu-minggu, mengganggu tidur dan kegiatanmu, atau disertai rasa cemas yang sulit dikendalikan, itu layak dibicarakan dengan psikolog atau dokter. Penanganannya ada dan terbukti membantu.</p>
<?= ceri_kotak_bantuan() ?>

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
<h2>Kalau malam ini Si Ruwet lagi rame</h2>
<p>Kadang yang paling membantu adalah ada yang dengerin. Pilih teman ngobrol yang jadwalnya malam.</p>
<a href="/?src=artikel#talents" class="btn btn-primary">Cari Teman Ngobrol</a>
<a href="/ceri" class="btn btn-outline" style="margin-left:8px;">Ke Ruang Ceri</a>
</div>

<div class="baca-lagi">
<h2>Baca juga</h2>
<ul>
<li><a href="susah-tidur-overthinking.php">Susah tidur karena overthinking: apa yang bisa dilakukan</a></li>
<li><a href="social-battery-habis.php">Social battery habis: artinya dan cara ngecas lagi</a></li>
<li><a href="cara-curhat-tanpa-merasa-beban.php">Cara curhat ke teman tanpa merasa jadi beban</a></li>
</ul>
</div>
</article>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
