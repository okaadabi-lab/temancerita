<?php
/**
 * Membidik "quarter life crisis", "quarter life crisis adalah", "merasa tertinggal umur 20an".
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
    ['tanya' => 'Umur berapa quarter life crisis biasanya terjadi?', 'jawab' => 'Paling sering disebut di rentang pertengahan 20-an sampai awal 30-an, tapi waktunya berbeda-beda untuk setiap orang.'],
    ['tanya' => 'Apakah quarter life crisis bisa dicegah?', 'jawab' => 'Tidak selalu, dan tidak harus. Masa bingung ini sering jadi titik penting untuk mengenal diri. Yang bisa dilakukan adalah menjalaninya dengan dukungan yang cukup.'],
    ['tanya' => 'Apakah wajar kalau belum tahu passion?', 'jawab' => 'Sangat wajar. Minat sering ditemukan lewat mencoba, bukan lewat berpikir. Langkah kecil yang konsisten lebih membantu daripada menunggu yakin seratus persen.'],
];

$page_title = 'Quarter Life Crisis: Tanda dan Cara Melewatinya di Usia 20-an | TemanCerita';
$page_description = 'Merasa tertinggal, bingung arah, dan sibuk membandingkan diri di usia 20-an? Kenali tanda quarter life crisis dan langkah kecil untuk melewatinya.';
$page_jsonld = seo_artikel(
    'Quarter Life Crisis: Tanda-tanda dan Cara Melewatinya di Usia 20-an',
    'quarter-life-crisis.php',
    $page_description,
    'Quarter Life Crisis',
    $tanyaJawab,
    '2026-09-30'
);

require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/gaya-artikel.php';
echo ceri_gaya();
?>

<main class="container">
<article class="artikel">
<nav class="remah"><a href="/">Beranda</a> &rsaquo; <a href="artikel.php">Bacaan</a> &rsaquo; Quarter Life Crisis</nav>

<h1>Quarter Life Crisis: Tanda-tanda dan Cara Melewatinya di Usia 20-an</h1>

<p class="intro">Teman sudah menikah, ada yang naik jabatan, ada yang sudah punya rumah. Sementara kamu masih bertanya-tanya sebenarnya mau ke mana. Perasaan tertinggal ini sering disebut quarter life crisis, dan banyak sekali orang seusiamu yang sedang mengalaminya.</p>

<div class="kotak-catatan"><p>Halaman ini bukan nasihat medis. TemanCerita menyediakan teman ngobrol, bukan layanan kesehatan. Kalau keluhannya menetap atau berat, yang tepat adalah dokter atau psikolog.</p></div>

<h2>Apa itu quarter life crisis?</h2>
<p>Quarter life crisis adalah istilah populer untuk masa bingung dan cemas yang sering muncul di usia 20-an sampai awal 30-an. Isinya pertanyaan besar soal karier, hubungan, keuangan, dan tujuan hidup, yang datang bersamaan dengan perasaan bahwa semua orang lain sudah tahu jawabannya. Istilah ini bukan diagnosis, tapi rasanya nyata.</p>
<h2>Tanda-tandanya</h2>
<ul>
<li>Sering membandingkan pencapaian dengan teman seangkatan.</li>
<li>Ragu dengan pilihan kuliah atau pekerjaan yang sudah dijalani.</li>
<li>Merasa harus segera "jadi sesuatu", tapi tidak tahu apa.</li>
<li>Takut salah langkah sampai akhirnya tidak melangkah sama sekali.</li>
</ul>
<h2>Kenapa sekarang terasa lebih berat</h2>
<p>Media sosial membuat kita melihat puncak hidup orang lain setiap hari, tanpa melihat proses dan kegagalannya. Pilihan hidup juga semakin banyak, sehingga rasa takut salah pilih ikut membesar. Wajar kalau kepala terasa penuh.</p>
<?= ceri_catatan('timeline orang lain bukan deadline kamu. "belum" itu bukan berarti "nggak akan".', 'mendengarkan') ?>
<h2>Langkah kecil untuk melewatinya</h2>
<ul>
<li><strong>Kecilkan jangka waktunya.</strong> Daripada memikirkan hidup sepuluh tahun lagi, tentukan satu hal yang ingin dicoba dalam 90 hari.</li>
<li><strong>Ukur dari dirimu sendiri.</strong> Bandingkan kamu hari ini dengan kamu setahun lalu, bukan dengan orang lain.</li>
<li><strong>Coba dalam ukuran kecil.</strong> Penasaran dengan bidang baru? Ikut kelas singkat atau proyek kecil sebelum mengambil keputusan besar.</li>
<li><strong>Kurangi asupan perbandingan.</strong> Bisukan sementara akun yang membuatmu merasa tertinggal.</li>
<li><strong>Ceritakan kebingunganmu.</strong> Sering kali, kebingungan terasa lebih kecil setelah diucapkan ke orang lain.</li>
</ul>
<h2>Kapan perlu bicara dengan profesional</h2>
<p>Kalau kecemasan tentang masa depan membuatmu sulit tidur, sulit bekerja, atau kamu merasa tidak berharga hampir setiap hari, itu saatnya bicara dengan psikolog. Konselor karier juga bisa membantu kalau kebingungan utamanya soal arah pekerjaan.</p>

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
<h2>Lagi bingung arah dan pengen cerita</h2>
<p>Kadang yang dibutuhkan bukan jawaban, tapi seseorang yang dengerin kebingunganmu sampai selesai.</p>
<a href="/?src=artikel#talents" class="btn btn-primary">Cari Teman Ngobrol</a>
<a href="/ceri" class="btn btn-outline" style="margin-left:8px;">Ke Ruang Ceri</a>
</div>

<div class="baca-lagi">
<h2>Baca juga</h2>
<ul>
<li><a href="cara-berhenti-overthinking.php">Cara berhenti overthinking malam hari</a></li>
<li><a href="kesepian-padahal-punya-teman.php">Merasa kesepian padahal punya teman</a></li>
<li><a href="cara-curhat-tanpa-merasa-beban.php">Cara curhat ke teman tanpa merasa jadi beban</a></li>
</ul>
</div>
</article>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
