<?php
/**
 * Halaman penjelas untuk pencarian informasi, bukan halaman jualan.
 *
 * Orang yang mengetik "apa itu sleep call" atau "berapa tarif sleep call" di
 * Google sedang mencari penjelasan, bukan tombol pesan. Halaman ini menjawab
 * pertanyaan itu apa adanya, baru mengarahkan ke layanan di bagian bawah.
 * Pola ini yang membuat halaman bisa naik untuk kata kunci informasi, sesuatu
 * yang tidak bisa dicapai halaman depan karena isinya penawaran.
 */
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/seo.php';

$pdo = temancerita_db();

/** Pertanyaan khusus halaman ini. Dipakai untuk tampilan sekaligus penanda Google. */
$tanyaJawab = [
    [
        'tanya' => 'Apa itu sleep call?',
        'jawab' => 'Sleep call adalah panggilan suara yang dibiarkan tersambung sampai salah satu atau kedua orang tertidur. Isinya obrolan ringan menjelang tidur, kadang hanya suara napas dan keheningan. Yang dicari bukan percakapannya, tapi rasa ada yang menemani.',
    ],
    [
        'tanya' => 'Berapa tarif jasa sleep call di Indonesia?',
        'jawab' => 'Kisarannya luas, mulai sekitar Rp10.000 untuk tiga puluh menit sampai puluhan ribu per jam, tergantung siapa yang menemani dan berapa lama. Di TemanCerita setiap talent menentukan tarifnya sendiri mulai dari Rp20.000 per jam dan angkanya tertulis di profil masing-masing sebelum kamu memesan.',
    ],
    [
        'tanya' => 'Apakah jasa sleep call aman?',
        'jawab' => 'Bergantung pada tempat kamu memesannya. Yang perlu dipastikan: identitas talent diverifikasi, tarif tertulis sejak awal, pembayaran lewat platform dan bukan ke rekening pribadi, serta ada pihak yang bisa kamu hubungi kalau terjadi sesuatu. Hindari yang meminta transaksi di luar aplikasi.',
    ],
    [
        'tanya' => 'Apakah sleep call sama dengan konseling psikolog?',
        'jawab' => 'Tidak sama, dan tidak bisa saling menggantikan. Sleep call adalah layanan menemani, bukan penanganan kesehatan mental. Kalau yang kamu rasakan sudah mengganggu tidur, pekerjaan, atau hubungan dalam waktu lama, yang tepat adalah psikolog atau psikiater, bukan jasa teman ngobrol.',
    ],
];

$page_title = 'Apa Itu Sleep Call? Arti, Cara Kerja, dan Tarifnya | TemanCerita';
$page_description = 'Penjelasan sleep call: apa artinya, kenapa banyak yang memesan, kisaran tarif di Indonesia, dan hal yang perlu dicek supaya aman sebelum memesan.';
$page_jsonld = [
    seo_remah(['Beranda' => rtrim(APP_URL, '/') . '/', 'Apa Itu Sleep Call' => rtrim(APP_URL, '/') . '/apa-itu-sleep-call.php']),
    [
        '@context' => 'https://schema.org',
        '@type' => 'Article',
        'headline' => 'Apa Itu Sleep Call? Arti, Cara Kerja, dan Kisaran Tarifnya',
        'description' => $page_description,
        'inLanguage' => 'id-ID',
        'datePublished' => '2026-09-14',
        'dateModified' => '2026-09-14',
        'author' => ['@type' => 'Organization', 'name' => 'TemanCerita'],
        'publisher' => ['@id' => rtrim(APP_URL, '/') . '/#organisasi'],
        'mainEntityOfPage' => rtrim(APP_URL, '/') . '/apa-itu-sleep-call.php',
        'image' => rtrim(APP_URL, '/') . '/assets/img/favicon-512.png',
    ],
    [
        '@context' => 'https://schema.org',
        '@type' => 'FAQPage',
        'mainEntity' => array_map(static function (array $f): array {
            return [
                '@type' => 'Question',
                'name' => $f['tanya'],
                'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f['jawab']],
            ];
        }, $tanyaJawab),
    ],
];

require_once __DIR__ . '/includes/header.php';
?>
<?php require_once __DIR__ . '/includes/gaya-artikel.php'; ?>

<main class="container">
<article class="artikel">
    <nav class="remah"><a href="/">Beranda</a> &rsaquo; Apa Itu Sleep Call</nav>

    <h1>Apa Itu Sleep Call? Arti, Cara Kerja, dan Kisaran Tarifnya</h1>

    <p class="intro">
        Istilah sleep call ramai dipakai anak muda Indonesia beberapa tahun terakhir, sampai
        muncul jasa berbayarnya. Halaman ini menjelaskan apa sebenarnya sleep call itu, kenapa
        orang mau membayar untuk ditemani tidur, berapa kisaran tarifnya, dan apa yang perlu
        kamu periksa dulu supaya tidak salah pilih tempat.
    </p>

    <h2>Arti sleep call</h2>
    <p>
        Sleep call adalah panggilan suara atau video yang sengaja dibiarkan tersambung sampai
        salah satu atau kedua orang tertidur. Awalnya kebiasaan ini muncul di pasangan yang
        berjauhan. Telepon tidak ditutup setelah obrolan selesai, dibiarkan saja sampai pagi,
        supaya ada rasa dekat walaupun kotanya berbeda.
    </p>
    <p>
        Dari situ istilahnya melebar. Sekarang sleep call juga dipakai untuk menyebut layanan
        berbayar: kamu memesan waktu seseorang untuk menemanimu lewat panggilan sampai tertidur.
        Isinya biasanya obrolan ringan, kadang cerita panjang, kadang malah lebih banyak diamnya.
        Yang dibeli sebenarnya bukan percakapan, tapi rasa ada yang menemani di jam-jam paling
        sepi.
    </p>

    <h2>Kenapa orang memesan sleep call</h2>
    <p>
        Alasannya jarang cuma satu. Dari yang paling sering kami dengar:
    </p>
    <ul>
        <li>Susah tidur kalau rumah terlalu sunyi, apalagi yang tinggal sendiri di kos atau perantauan.</li>
        <li>Baru pindah kota atau baru putus, dan belum punya orang yang bisa diajak ngobrol selarut itu.</li>
        <li>Ada yang mengganjal di kepala tapi tidak mau membebani teman atau keluarga.</li>
        <li>Jam kerjanya terbalik, misalnya shift malam, jadi lingkaran pertemanannya sudah tidur semua.</li>
        <li>Hubungan jarak jauh, dan sleep call jadi cara menutup hari bersama.</li>
    </ul>
    <p>
        Yang menarik, sebagian orang memesannya bukan karena ingin bercerita, melainkan supaya
        ada yang mendengarkan saat mereka berhenti bercerita. Diam berdua terasa berbeda dengan
        diam sendirian.
    </p>

    <h2>Bedanya dengan konseling psikolog</h2>
    <p>
        Ini yang paling sering tertukar, dan penting dijelaskan dengan jujur. Sleep call dan
        jasa teman ngobrol adalah layanan menemani. Orang yang menemanimu adalah pendengar,
        bukan tenaga kesehatan mental. Dia tidak mendiagnosis, tidak memberi terapi, dan tidak
        dilatih menangani gangguan psikologis.
    </p>

    <div class="kotak-catatan">
        <p>
            Kalau yang kamu rasakan sudah berlangsung lama dan mengganggu tidur, pekerjaan,
            atau hubungan dengan orang sekitar, yang kamu butuhkan psikolog atau psikiater,
            bukan jasa teman ngobrol. Keduanya bisa berjalan bersama, tapi satu tidak bisa
            menggantikan yang lain. Kalau kamu sedang punya pikiran untuk menyakiti diri
            sendiri, tolong hubungi tenaga profesional atau orang yang kamu percaya
            sekarang juga, jangan menundanya sampai malam.
        </p>
    </div>

    <h2>Kisaran tarif jasa sleep call di Indonesia</h2>
    <p>
        Harganya bervariasi karena pasarnya memang belum seragam. Dari pantauan kami di berbagai
        penyedia, kisarannya kira-kira begini:
    </p>
    <div class="kotak-tarif">
        <p><strong>Sleep call</strong> mulai sekitar Rp10.000 sampai Rp30.000 untuk tiga puluh menit sampai satu jam.</p>
        <p><strong>Teman chat harian</strong> biasanya dipatok per paket, misalnya belasan ribu untuk dua belas jam.</p>
        <p><strong>Pacar virtual</strong> dihitung harian, umumnya puluhan ribu per hari.</p>
        <p><strong>Menemani langsung di acara</strong> jauh lebih tinggi karena ada waktu tempuh dan risiko yang ditanggung talent.</p>
    </div>
    <p>
        Di TemanCerita tarifnya tidak kami samakan. Setiap talent menentukan sendiri mulai dari
        Rp20.000 per jam, dan angkanya tertulis di kartu profilnya, jadi kamu tahu harganya
        sebelum menekan tombol pesan. Rincian tiap paket ada di
        <a href="/#talents">daftar talent beserta tarifnya</a>.
    </p>

    <h2>Yang perlu dicek sebelum memesan</h2>
    <p>
        Karena layanan ini tumbuh cepat di media sosial, banyak yang membuka jasa hanya lewat
        akun pribadi tanpa aturan apa pun. Beberapa hal yang layak kamu periksa dulu:
    </p>
    <ul>
        <li><strong>Identitas talent diverifikasi atau tidak.</strong> Foto profil saja tidak cukup.</li>
        <li><strong>Tarif tertulis sejak awal.</strong> Harga yang baru disebut setelah sesi berjalan adalah tanda bahaya.</li>
        <li><strong>Pembayaran lewat platform, bukan ke rekening pribadi.</strong> Kalau uangnya langsung ke rekening orang, tidak ada yang bisa membantumu saat bermasalah.</li>
        <li><strong>Ada aturan yang jelas.</strong> Penyedia yang serius menuliskan apa yang boleh dan tidak boleh diminta.</li>
        <li><strong>Ada tempat mengadu.</strong> Pastikan ada admin atau customer service yang bisa dihubungi di luar talentnya sendiri.</li>
    </ul>
    <p>
        Dan satu lagi yang berlaku untuk siapa pun: jangan pernah mengirim data pribadi yang
        tidak diperlukan. Alamat rumah, foto kartu identitas, atau akun media sosial pribadi
        tidak dibutuhkan untuk sekadar ngobrol.
    </p>

    <h2>Cara kerjanya di TemanCerita</h2>
    <p>
        Alurnya sengaja dibuat pendek. Daftar sebagai customer, verifikasi email lewat kode yang
        kami kirim, lalu pilih talent yang menurutmu paling nyaman. Setiap profil menampilkan
        tarif, layanan yang dibuka, dan jam aktifnya, jadi kamu tidak perlu menebak. Setelah
        memesan, kamu diarahkan ke WhatsApp untuk memulai sesinya.
    </p>
    <p>
        Selain sleep call, layanan lain yang tersedia antara lain teman chat, voice call, video
        call, voice note, pacar virtual, teman main game, sampai pengingat harian. Semuanya
        layanan menemani, dengan batasan yang sama.
    </p>

    <h2>Pertanyaan yang sering muncul</h2>
    <?php foreach ($tanyaJawab as $tj): ?>
        <div class="tanya">
            <h3><?= e($tj['tanya']) ?></h3>
            <p><?= e($tj['jawab']) ?></p>
        </div>
    <?php endforeach; ?>

    <div class="ajakan">
        <h2>Mau coba ditemani malam ini?</h2>
        <p>
            Pilih sendiri siapa yang menemanimu, lihat tarifnya sebelum memesan,
            dan mulai sesinya dalam hitungan menit.
        </p>
        <a href="/#talents" class="btn btn-primary">Lihat Teman yang Tersedia</a>
        <a href="/#talents" class="btn btn-outline" style="margin-left:8px;">Lihat Talent &amp; Tarifnya</a>
    </div>
    <div class="baca-lagi">
        <h2>Baca juga</h2>
        <ul>
            <li><a href="tarif-sleep-call.php">Kisaran tarif jasa sleep call di Indonesia</a></li>
            <li><a href="teman-curhat-online.php">Teman curhat online dan bedanya dengan konseling</a></li>
            <li><a href="pacar-virtual.php">Pacar virtual: aturan mainnya dan tarifnya</a></li>
            <li><a href="rental-pacar-kondangan.php">Rental pacar untuk kondangan: aturan dan tarifnya</a></li>
            <li><a href="teman-ngobrol-malam.php">Teman ngobrol malam hari saat semua orang sudah tidur</a></li>
        </ul>
    </div>
</article>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
