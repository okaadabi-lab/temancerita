<?php
/**
 * Membidik "pacar virtual", "jasa pacar virtual", "sewa pacar online".
 *
 * Bagian tentang risiko emosional sengaja ditulis apa adanya. Layanan seperti
 * ini punya sisi yang tidak enak dibicarakan penjual, dan justru itu yang
 * dicari pembaca sebelum memutuskan.
 */
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/seo.php';

$pdo = temancerita_db();

$tanyaJawab = [
    [
        'tanya' => 'Apa itu pacar virtual?',
        'jawab' => 'Pacar virtual adalah layanan menemani harian lewat chat, di mana talent berperan memberi perhatian rutin seperti menyapa pagi, menanyakan kabar, dan mengingatkan makan. Sifatnya peran yang disepakati untuk jangka waktu tertentu, bukan hubungan sungguhan.',
    ],
    [
        'tanya' => 'Berapa tarif pacar virtual?',
        'jawab' => 'Umumnya dihitung harian atau paket mingguan, di pasaran sekitar puluhan ribu rupiah per hari. Di TemanCerita durasinya bisa dipilih dari dua belas jam sampai satu minggu, dan tarifnya ditentukan masing-masing talent.',
    ],
    [
        'tanya' => 'Apakah bisa berlanjut jadi hubungan sungguhan?',
        'jawab' => 'Layanan ini tidak dirancang untuk itu, dan talent memang diminta menjaga batas tersebut. Kalau salah satu pihak mulai merasa lebih, cara yang benar adalah menghentikan sesinya, bukan meneruskannya sambil berpura-pura masih layanan.',
    ],
    [
        'tanya' => 'Apa yang tidak termasuk dalam layanan ini?',
        'jawab' => 'Konten seksual dalam bentuk apa pun, foto pribadi di luar foto profil, pertemuan langsung, nomor pribadi talent, dan permintaan di luar aturan platform. Semua itu di luar layanan, berapa pun tambahan yang ditawarkan.',
    ],
];

$page_title = 'Pacar Virtual: Apa Itu, Aturan Mainnya, dan Tarifnya | TemanCerita';
$page_description = 'Pacar virtual itu apa, apa saja yang termasuk dan tidak, berapa tarifnya, dan hal yang perlu kamu sadari sebelum memesan supaya tidak terbawa perasaan.';
$page_jsonld = seo_artikel(
    'Pacar Virtual: Apa Itu, Aturan Mainnya, dan Tarifnya',
    'pacar-virtual.php',
    $page_description,
    'Pacar Virtual',
    $tanyaJawab
);

require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/gaya-artikel.php';
?>

<main class="container">
<article class="artikel">
    <nav class="remah"><a href="/">Beranda</a> &rsaquo; Pacar Virtual</nav>

    <h1>Pacar Virtual: Apa Itu, Aturan Mainnya, dan Tarifnya</h1>

    <p class="intro">
        Pacar virtual adalah layanan menemani harian lewat chat, dengan peran yang disepakati
        untuk jangka waktu tertentu. Bukan hubungan sungguhan, bukan juga sekadar balas chat
        seadanya. Halaman ini menjelaskan apa saja yang termasuk, apa yang tidak, berapa
        tarifnya, dan satu hal yang jarang dibahas penjual: risikonya kalau kamu terlalu
        menikmati.
    </p>

    <h2>Apa yang biasanya termasuk</h2>
    <p>
        Yang membedakan pacar virtual dengan layanan chat biasa adalah rutinitasnya. Bukan
        menunggu kamu mulai bicara, tapi ada perhatian yang datang lebih dulu.
    </p>
    <ul>
        <li>Sapaan pagi dan ucapan selamat malam setiap hari selama masa pemesanan.</li>
        <li>Menanyakan kabar di tengah hari, termasuk menanyakan hal yang kemarin kamu ceritakan.</li>
        <li>Mengingatkan makan, minum obat, atau jadwal yang kamu titipkan.</li>
        <li>Menemani obrolan ringan saat kamu senggang, tanpa harus ada topik penting.</li>
        <li>Mendengarkan kalau ada yang ingin kamu ceritakan.</li>
    </ul>

    <h2>Apa yang tidak termasuk</h2>
    <p>
        Bagian ini sama pentingnya, dan berlaku mutlak, berapa pun tambahan yang ditawarkan.
    </p>
    <ul>
        <li>Konten seksual dalam bentuk apa pun, baik teks, suara, maupun gambar.</li>
        <li>Foto pribadi di luar foto profil yang sudah ada di akun.</li>
        <li>Pertemuan langsung. Kalau kamu ingin ditemani secara fisik di acara, itu layanan berbeda dengan aturan sendiri.</li>
        <li>Nomor pribadi, akun media sosial pribadi, atau data pribadi talent.</li>
        <li>Meneruskan hubungan di luar platform.</li>
    </ul>
    <p>
        Talent yang benar akan menolak permintaan seperti ini dengan sopan lalu melaporkannya ke
        admin. Kalau kamu menemukan penyedia yang mengizinkannya, itu bukan tanda layanannya
        lebih lengkap, itu tanda tidak ada yang mengawasi.
    </p>

    <h2>Kenapa orang memesannya</h2>
    <p>
        Alasannya lebih beragam dari yang orang kira. Ada yang sedang sangat sibuk dan tahu
        dirinya tidak punya waktu untuk hubungan sungguhan, tapi tetap ingin ada yang menanyakan
        sudah makan atau belum. Ada yang baru putus dan belum siap sendirian, tapi juga belum
        siap memulai apa pun. Ada yang tinggal jauh dari keluarga dan rindu rutinitas kecil
        semacam itu. Ada juga yang sekadar penasaran ingin mencoba.
    </p>
    <p>
        Yang jarang diakui: sebagian orang memesannya untuk berlatih. Berlatih membuka
        percakapan, berlatih menanggapi, berlatih tidak menghilang saat obrolan mulai serius.
        Untuk yang memang kesulitan di wilayah itu, ini bukan alasan yang memalukan.
    </p>

    <h2>Hal yang perlu kamu sadari sejak awal</h2>
    <p>
        Perhatian yang datang rutin itu terasa nyata, karena memang nyata dilakukan. Bedanya
        cuma satu: ada batas waktunya, dan batas itu sudah disepakati sejak awal. Sebagian orang
        lupa bagian ini dan mulai memperlakukannya seperti hubungan sungguhan, lalu kecewa saat
        masa pemesanan habis.
    </p>
    <div class="kotak-catatan">
        <p>
            Kalau kamu mulai menunggu balasannya dengan cemas, merasa cemburu, atau sedih
            memikirkan sesinya akan berakhir, itu tandanya sudah waktunya berhenti dan istirahat
            sebentar. Bukan karena perasaanmu salah, tapi karena layanan ini memang bukan tempat
            perasaan seperti itu bisa ditampung dengan adil untuk kedua pihak.
        </p>
    </div>

    <h2>Berapa tarifnya</h2>
    <div class="kotak-tarif">
        <p><strong>Paket harian.</strong> Di pasaran umumnya puluhan ribu rupiah per hari, mencakup sapaan rutin dan balasan chat sepanjang hari.</p>
        <p><strong>Paket mingguan.</strong> Biasanya lebih hemat per harinya dibanding memesan harian berulang kali.</p>
        <p><strong>Di TemanCerita</strong> durasinya bisa dipilih dari dua belas jam, sehari, tiga hari, sampai satu minggu, dan tarifnya ditentukan masing-masing talent mulai dari <?= e(format_rupiah(MIN_RATE_PER_HOUR)) ?> per jam.</p>
    </div>
    <p>
        Perbandingan lengkap dengan layanan lain ada di
        <a href="/#talents">daftar talent beserta tarifnya</a>, dan penjelasan kenapa tarif tiap orang
        berbeda ada di <a href="tarif-sleep-call.php">halaman kisaran tarif</a>.
    </p>

    <h2>Pertanyaan yang sering muncul</h2>
    <?php foreach ($tanyaJawab as $tj): ?>
        <div class="tanya">
            <h3><?= e($tj['tanya']) ?></h3>
            <p><?= e($tj['jawab']) ?></p>
        </div>
    <?php endforeach; ?>

    <div class="ajakan">
        <h2>Mau coba dulu?</h2>
        <p>Pilih durasi paling pendek untuk mencoba, lihat cocok atau tidak, baru lanjut kalau memang nyaman.</p>
        <a href="/#talents" class="btn btn-primary">Lihat Talent yang Tersedia</a>
        <a href="/#talents" class="btn btn-outline" style="margin-left:8px;">Lihat Talent &amp; Tarifnya</a>
    </div>

    <div class="baca-lagi">
        <h2>Baca juga</h2>
        <ul>
            <li><a href="apa-itu-sleep-call.php">Apa itu sleep call dan kenapa orang memesannya</a></li>
            <li><a href="teman-curhat-online.php">Teman curhat online dan bedanya dengan konseling</a></li>
            <li><a href="rental-pacar-kondangan.php">Rental pacar untuk kondangan: aturan dan tarifnya</a></li>
            <li><a href="apakah-jasa-teman-ngobrol-aman.php">Apakah jasa teman ngobrol online aman</a></li>
        </ul>
    </div>
</article>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
