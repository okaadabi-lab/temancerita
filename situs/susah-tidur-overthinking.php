<?php
/**
 * Membidik "susah tidur karena overthinking", "cara tidur saat pikiran ramai",
 * "overthinking malam hari". Topiknya menyentuh kesehatan, jadi isinya ditulis
 * hati-hati: saran yang memang lazim, batas yang jelas, dan arahan ke profesional
 * kalau polanya sudah menetap. Google menilai halaman seperti ini dari kehati-hatian,
 * bukan dari besarnya klaim.
 */
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/seo.php';

$pdo = temancerita_db();

$tanyaJawab = [
    [
        'tanya' => 'Kenapa pikiran jadi ramai justru saat mau tidur?',
        'jawab' => 'Karena sepanjang hari perhatianmu terpakai untuk hal lain. Begitu semuanya berhenti dan tidak ada yang mengalihkan, pikiran yang seharian tertunda akhirnya dapat giliran. Ini hal yang umum, bukan tanda ada yang salah denganmu.',
    ],
    [
        'tanya' => 'Apakah memaksakan diri tidur bisa membantu?',
        'jawab' => 'Biasanya tidak. Berbaring sambil gelisah malah melatih tubuhmu mengaitkan kasur dengan rasa cemas. Kalau sudah sekitar dua puluh menit belum tertidur, lebih baik bangun dulu, lakukan hal yang tenang di ruangan lain, dan kembali saat mengantuk.',
    ],
    [
        'tanya' => 'Apakah ngobrol sebelum tidur membantu?',
        'jawab' => 'Untuk sebagian orang, ya. Mengeluarkan isi kepala ke orang lain membuatnya berhenti berputar sendiri. Tapi ini bukan obat, dan tidak menggantikan penanganan kalau susah tidurnya sudah menetap berminggu-minggu.',
    ],
    [
        'tanya' => 'Kapan saya harus ke dokter atau psikolog?',
        'jawab' => 'Kalau susah tidurnya berlangsung lebih dari tiga minggu, terjadi hampir tiap malam, dan mulai mengganggu kegiatan siangmu. Itu tanda yang layak diperiksa, dan penanganannya ada. Menunda biasanya hanya membuat polanya makin sulit diputus.',
    ],
];

$page_title = 'Susah Tidur karena Overthinking: Apa yang Bisa Dilakukan | TemanCerita';
$page_description = 'Susah tidur karena pikiran ramai? Kenapa itu terjadi, cara yang biasanya membantu, dan kapan sebaiknya berhenti mencari tips lalu memeriksakan diri ke profesional.';
$page_jsonld = seo_artikel(
    'Susah Tidur karena Overthinking: Apa yang Bisa Dilakukan',
    'susah-tidur-overthinking.php',
    $page_description,
    'Susah Tidur karena Overthinking',
    $tanyaJawab,
    '2026-09-17'
);

require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/gaya-artikel.php';
?>

<main class="container">
<article class="artikel">
    <nav class="remah"><a href="/">Beranda</a> &rsaquo; Susah Tidur karena Overthinking</nav>

    <h1>Susah Tidur karena Overthinking: Apa yang Bisa Dilakukan</h1>

    <p class="intro">
        Badan capek, mata perih, tapi begitu kepala menyentuh bantal pikiran malah menyala.
        Percakapan tiga hari lalu diputar ulang. Hal yang belum selesai muncul satu per satu.
        Halaman ini menjelaskan kenapa itu terjadi dan apa yang biasanya membantu, termasuk
        kapan sebaiknya kamu berhenti membaca tips dan mulai memeriksakan diri.
    </p>

    <div class="kotak-catatan">
        <p>
            Halaman ini bukan nasihat medis. TemanCerita menyediakan teman ngobrol, bukan
            layanan kesehatan. Untuk susah tidur yang sudah menetap, yang tepat adalah dokter
            atau psikolog.
        </p>
    </div>

    <h2>Kenapa pikiran justru ramai saat semuanya sepi</h2>
    <p>
        Sepanjang hari perhatianmu terpakai habis untuk hal lain: pekerjaan, perjalanan, suara
        orang, layar. Pikiran yang mengganggu tidak hilang, cuma mengantre. Malam hari antrean
        itu akhirnya dapat giliran, dan karena menumpuk, datangnya sering sekaligus.
    </p>
    <p>
        Jadi ini bukan tanda kamu kurang bersyukur atau kurang kuat. Ini cara kerja perhatian
        yang biasa saja. Menyadari itu sendiri kadang sudah mengurangi separuh bebannya, karena
        kamu berhenti marah pada diri sendiri karena tidak bisa tidur.
    </p>

    <h2>Yang biasanya membantu</h2>
    <p>
        <strong>Keluarkan dari kepala ke tempat lain.</strong> Ambil ponsel atau kertas, tulis
        apa saja yang berputar, tanpa disusun rapi dan tanpa dibaca ulang. Tujuannya bukan
        menyelesaikan, cuma memindahkan. Pikiran yang sudah tercatat cenderung berhenti menuntut
        diingat terus.
    </p>
    <p>
        <strong>Jangan memaksa berbaring.</strong> Kalau sekitar dua puluh menit belum tertidur,
        bangun. Pindah ke ruangan lain, lakukan sesuatu yang tenang dengan lampu redup, dan
        kembali ke kasur saat sudah mengantuk. Berbaring sambil gelisah berjam-jam justru
        melatih tubuhmu mengaitkan kasur dengan cemas, dan itu yang bikin polanya awet.
    </p>
    <p>
        <strong>Beri jeda dari layar.</strong> Bukan karena cahaya birunya saja, tapi karena
        isinya. Membuka media sosial menjelang tidur berarti memasukkan bahan baru ke kepala
        yang sedang kamu coba tenangkan.
    </p>
    <p>
        <strong>Tetapkan jam bangun, bukan jam tidur.</strong> Jam tidur sulit diperintah, jam
        bangun bisa. Bangun di jam yang sama tiap hari, termasuk akhir pekan, lama-lama menarik
        jam tidurmu ikut teratur.
    </p>

    <h2>Kalau yang dibutuhkan sebenarnya orang lain</h2>
    <p>
        Ada malam ketika semua teknik di atas terasa hambar, karena yang mengganjal bukan soal
        rutinitas melainkan soal ada yang ingin diceritakan. Bercerita ke orang lain membuat
        pikiran berhenti berputar sendiri di dalam kepala, dan untuk sebagian orang itu jauh
        lebih efektif daripada menghitung domba.
    </p>
    <p>
        Masalahnya, jam segitu jarang ada yang bisa dihubungi. Itu sebabnya sebagian orang
        memesan <a href="teman-ngobrol-malam.php">teman ngobrol malam</a> atau
        <a href="apa-itu-sleep-call.php">sleep call</a>, yaitu sesi yang sengaja dibiarkan
        berjalan sampai tertidur. Perlu dikatakan jujur: ini menemani, bukan mengobati. Kalau
        akar masalahnya gangguan tidur atau kecemasan, yang menyembuhkan tetap penanganan
        profesional.
    </p>

    <h2>Kapan berhenti mencari tips dan mulai memeriksakan diri</h2>
    <p>
        Ada garis yang cukup jelas. Kalau susah tidurnya berlangsung lebih dari tiga minggu,
        terjadi hampir tiap malam, dan sudah mengganggu kegiatanmu di siang hari, itu bukan lagi
        soal kebiasaan. Itu layak diperiksa ke dokter atau psikolog, dan penanganannya ada serta
        terbukti.
    </p>
    <p>
        Segera cari bantuan, tanpa menunggu tiga minggu, kalau muncul pikiran untuk menyakiti
        diri sendiri, kalau kamu merasa tidak berharga hampir sepanjang hari, atau kalau kamu
        mulai memakai alkohol atau obat untuk bisa tidur. Bicara ke orang yang kamu percaya
        malam itu juga, atau hubungi layanan kesehatan terdekat.
    </p>

    <h2>Pertanyaan yang sering muncul</h2>
    <?php foreach ($tanyaJawab as $tj): ?>
        <div class="tanya">
            <h3><?= e($tj['tanya']) ?></h3>
            <p><?= e($tj['jawab']) ?></p>
        </div>
    <?php endforeach; ?>

    <div class="ajakan">
        <h2>Kalau malam ini butuh ditemani</h2>
        <p>Ada yang jadwalnya memang malam. Lihat profilnya dulu, mulai kalau memang perlu.</p>
        <a href="/#talents" class="btn btn-primary">Cari Teman Ngobrol</a>
        <a href="/#talents" class="btn btn-outline" style="margin-left:8px;">Lihat Talent &amp; Tarifnya</a>
    </div>

    <div class="baca-lagi">
        <h2>Baca juga</h2>
        <ul>
            <li><a href="teman-ngobrol-malam.php">Teman ngobrol malam hari saat semua orang sudah tidur</a></li>
            <li><a href="apa-itu-sleep-call.php">Apa itu sleep call dan kenapa orang memesannya</a></li>
            <li><a href="teman-curhat-online.php">Teman curhat online: cara kerja dan batasannya</a></li>
        </ul>
    </div>
</article>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
