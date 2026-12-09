<?php
/**
 * Membidik pencarian harga: "berapa tarif sleep call", "harga jasa sleep call",
 * "sleep call berapa duit". Orang yang mencari harga posisinya paling dekat ke
 * memesan, jadi halaman ini menjawab angkanya lebih dulu, baru menjelaskan
 * kenapa angkanya berbeda-beda.
 */
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/seo.php';

$pdo = temancerita_db();

$tanyaJawab = [
    [
        'tanya' => 'Berapa tarif jasa sleep call per jam?',
        'jawab' => 'Di pasaran Indonesia kisarannya sekitar Rp15.000 sampai Rp50.000 per jam, tergantung siapa yang menemani dan lewat suara atau video. Di TemanCerita talent menentukan tarifnya sendiri mulai dari Rp20.000 per jam, dan angkanya tertulis di profil sebelum kamu memesan.',
    ],
    [
        'tanya' => 'Kenapa tarif tiap orang berbeda?',
        'jawab' => 'Yang paling memengaruhi ada empat: jenis layanannya (chat paling murah, video call paling mahal), jam berapa sesinya (dini hari biasanya lebih mahal karena talent mengorbankan tidurnya), durasi total, dan pengalaman talent itu sendiri. Talent dengan rating bagus dan jam terbang tinggi wajar memasang tarif lebih tinggi.',
    ],
    [
        'tanya' => 'Apakah ada biaya tersembunyi?',
        'jawab' => 'Seharusnya tidak ada. Tarif yang tertulis di profil sudah harga akhir untuk durasi yang kamu pilih. Kalau ada penyedia yang menambah biaya setelah sesi berjalan, atau meminta uang tambahan agar sesinya diteruskan, itu tanda bahaya dan sebaiknya kamu hentikan.',
    ],
    [
        'tanya' => 'Tarif termurah pasti yang terbaik?',
        'jawab' => 'Tidak selalu. Tarif yang jauh di bawah pasaran kadang berarti talentnya baru mulai, dan itu tidak masalah. Tapi kalau harganya tidak masuk akal murah dari penyedia yang tidak jelas, biasanya ada yang ditukar, entah kualitasnya, keamanan datanya, atau ujungnya kamu diarahkan ke hal lain di luar layanan.',
    ],
];

$page_title = 'Tarif Jasa Sleep Call: Kisaran Harga dan Cara Menghitungnya | TemanCerita';
$page_description = 'Berapa tarif jasa sleep call di Indonesia? Kisaran harga per jam dan semalam, apa yang membuat tarifnya beda, dan tanda harga yang tidak wajar.';
$page_jsonld = seo_artikel(
    'Tarif Jasa Sleep Call: Kisaran Harga dan Cara Menghitungnya',
    'tarif-sleep-call.php',
    $page_description,
    'Tarif Sleep Call',
    $tanyaJawab
);

require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/gaya-artikel.php';
?>

<main class="container">
<article class="artikel">
    <nav class="remah"><a href="/">Beranda</a> &rsaquo; Tarif Sleep Call</nav>

    <h1>Tarif Jasa Sleep Call: Kisaran Harga dan Cara Menghitungnya</h1>

    <p class="intro">
        Jawaban pendeknya: di Indonesia tarif sleep call berkisar Rp15.000 sampai Rp50.000 per
        jam. Rentangnya lebar karena layanan ini belum punya harga baku. Halaman ini merinci
        kisarannya per jenis layanan, menjelaskan apa yang membuat satu orang lebih mahal dari
        yang lain, dan menunjukkan tanda harga yang sebaiknya kamu hindari.
    </p>

    <h2>Kisaran harga di pasaran</h2>
    <div class="kotak-tarif">
        <p><strong>Sleep call singkat, 30 menit.</strong> Sekitar Rp10.000 sampai Rp20.000. Biasanya dipakai yang cuma butuh ditemani sebentar sebelum benar-benar mengantuk.</p>
        <p><strong>Sleep call satu jam.</strong> Sekitar Rp15.000 sampai Rp50.000, paling umum dipesan.</p>
        <p><strong>Sleep call semalam, empat sampai delapan jam.</strong> Umumnya dihitung paket, sekitar Rp60.000 sampai Rp200.000, tidak sekadar tarif per jam dikali jumlah jamnya.</p>
        <p><strong>Teman chat harian.</strong> Dipatok paket, misalnya belasan ribu untuk dua belas jam, karena balasannya tidak perlu langsung.</p>
        <p><strong>Video call.</strong> Biasanya satu setengah sampai dua kali tarif voice call, karena talent harus siap tampil.</p>
    </div>
    <p>
        Angka di atas adalah gambaran pasar secara umum, bukan harga resmi kami. Tarif di
        TemanCerita ditentukan masing-masing talent mulai dari
        <?= e(format_rupiah(MIN_RATE_PER_HOUR)) ?> per jam, dan bisa kamu lihat di kartu
        profilnya sebelum memesan. Rincian per paket ada di
        <a href="/#talents">daftar talent beserta tarifnya</a>.
    </p>

    <h2>Empat hal yang membuat tarifnya berbeda</h2>
    <h3>1. Jenis layanannya</h3>
    <p>
        Chat paling murah karena talent bisa membalas sambil mengerjakan hal lain. Voice call
        lebih mahal karena perhatiannya penuh. Video call paling mahal karena selain perhatian
        penuh, talent juga harus siap tampil dan tidak bisa sambil rebahan gelap-gelapan.
    </p>

    <h3>2. Jam sesinya</h3>
    <p>
        Sesi jam sepuluh malam dan sesi jam tiga dini hari itu beban yang berbeda. Yang kedua
        artinya talent mengorbankan tidurnya dan besoknya tetap harus kuliah atau kerja. Wajar
        kalau ada yang memasang tarif lebih tinggi untuk jam-jam itu.
    </p>

    <h3>3. Durasi total</h3>
    <p>
        Paket panjang biasanya lebih murah per jamnya dibanding memesan sejam-sejam. Kalau kamu
        memang berencana ditemani sampai tidur, memesan paket sekaligus umumnya lebih hemat
        daripada memperpanjang berkali-kali.
    </p>

    <h3>4. Pengalaman talent</h3>
    <p>
        Talent dengan banyak sesi selesai dan rating bagus biasanya memasang tarif lebih tinggi,
        dan itu masuk akal. Yang baru mulai sering memasang tarif rendah untuk mengumpulkan
        ulasan pertama. Keduanya sah, tinggal disesuaikan dengan yang kamu cari.
    </p>

    <h2>Contoh menghitung sebelum memesan</h2>
    <p>
        Misalnya kamu ingin ditemani voice call dari jam sebelas malam sampai jam satu dini hari,
        berarti dua jam. Talent yang kamu pilih memasang tarif Rp25.000 per jam. Totalnya
        Rp50.000, dan angka itu yang kamu bayar, bukan angka lain di tengah jalan.
    </p>
    <p>
        Yang sering bikin bengkak bukan tarifnya, tapi kebiasaan memperpanjang sedikit-sedikit.
        Kalau kamu tahu diri butuh waktu lama, lebih baik langsung ambil durasi panjang sejak
        awal.
    </p>

    <h2>Tanda harga yang sebaiknya dihindari</h2>
    <ul>
        <li><strong>Harga baru disebut setelah sesi berjalan.</strong> Tarif yang benar selalu diketahui sebelum kamu mulai.</li>
        <li><strong>Diminta transfer besar di muka untuk paket panjang.</strong> Apalagi kalau ke rekening pribadi, bukan ke platform.</li>
        <li><strong>Ada tambahan biaya yang tidak pernah disebut.</strong> Biaya admin dadakan, biaya perpanjangan otomatis, dan sejenisnya.</li>
        <li><strong>Murah sekali tapi identitasnya tidak jelas.</strong> Harga jauh di bawah pasar dari akun tanpa verifikasi biasanya ada yang ditukar.</li>
        <li><strong>Diarahkan keluar aplikasi supaya lebih murah.</strong> Begitu keluar, tidak ada yang bisa membantumu kalau terjadi apa-apa.</li>
    </ul>

    <div class="kotak-catatan">
        <p>
            Aturan sederhana yang jarang meleset: kalau harganya berubah setelah kamu terlanjur
            mulai, hentikan saja. Kerugian menghentikan sesi selalu lebih kecil daripada
            meneruskan sesuatu yang sejak awal sudah tidak jujur.
        </p>
    </div>

    <h2>Cara membayar yang aman</h2>
    <p>
        Bayar lewat platform, jangan ke rekening pribadi talent. Bukan karena talentnya pasti
        tidak bisa dipercaya, tapi karena kalau uang berpindah langsung, tidak ada catatan dan
        tidak ada pihak ketiga yang bisa menengahi saat ada masalah. Di TemanCerita pembayaran
        masuk ke platform dulu, baru dibagikan ke talent sesuai jadwal.
    </p>

    <h2>Pertanyaan yang sering muncul</h2>
    <?php foreach ($tanyaJawab as $tj): ?>
        <div class="tanya">
            <h3><?= e($tj['tanya']) ?></h3>
            <p><?= e($tj['jawab']) ?></p>
        </div>
    <?php endforeach; ?>

    <div class="ajakan">
        <h2>Lihat tarifnya langsung</h2>
        <p>Setiap talent menampilkan tarif dan jam aktifnya sendiri, jadi kamu tahu harganya sebelum memesan.</p>
        <a href="/#talents" class="btn btn-primary">Lihat Teman yang Tersedia</a>
        <a href="/#talents" class="btn btn-outline" style="margin-left:8px;">Lihat Talent &amp; Tarifnya</a>
    </div>

    <div class="baca-lagi">
        <h2>Baca juga</h2>
        <ul>
            <li><a href="apa-itu-sleep-call.php">Apa itu sleep call dan kenapa orang memesannya</a></li>
            <li><a href="teman-curhat-online.php">Teman curhat online dan bedanya dengan konseling</a></li>
            <li><a href="pacar-virtual.php">Pacar virtual: aturan mainnya dan tarifnya</a></li>
            <li><a href="apakah-jasa-teman-ngobrol-aman.php">Apakah jasa teman ngobrol online aman</a></li>
        </ul>
    </div>
</article>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
