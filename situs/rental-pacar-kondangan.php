<?php
/**
 * Membidik "rental pacar", "sewa pacar buat kondangan", "sewa teman ke acara".
 *
 * Halaman ini menegaskan aturan tempat umum berulang kali, bukan karena malas
 * cari kata lain, tapi karena itu satu-satunya aturan yang melindungi kedua
 * pihak sekaligus dan paling sering dicoba dilanggar.
 */
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
aplikasi_tolak_rental(); /* Aplikasi Android tidak memuat Rental Pacar Offline (8 Des 2026). */
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/seo.php';

$pdo = temancerita_db();

$tanyaJawab = [
    [
        'tanya' => 'Rental pacar untuk kondangan itu bagaimana?',
        'jawab' => 'Kamu memesan talent untuk menemanimu hadir di sebuah acara di tempat umum, misalnya kondangan, acara keluarga, atau reuni. Talent hadir sebagai teman yang menemani, dengan cerita yang kalian sepakati sebelumnya, dan sesinya berakhir saat acaranya selesai.',
    ],
    [
        'tanya' => 'Boleh ketemu di rumah atau hotel?',
        'jawab' => 'Tidak boleh, dan ini tidak bisa dinegosiasikan. Pertemuan hanya di tempat umum. Talent yang diminta bertemu di tempat pribadi diwajibkan menolak dan melapor ke admin, dan pesanannya dibatalkan.',
    ],
    [
        'tanya' => 'Berapa tarifnya?',
        'jawab' => 'Jauh lebih tinggi dari layanan online karena ada waktu tempuh, waktu persiapan, dan risiko yang ditanggung talent. Tarif ditentukan masing-masing talent per jam dengan minimal dua jam, dan biaya transportasi biasanya dibicarakan terpisah sejak awal.',
    ],
    [
        'tanya' => 'Apakah talent akan berpura-pura jadi pacar saya?',
        'jawab' => 'Sebatas hadir sebagai teman yang menemani dan cerita yang kalian sepakati bersama, ya. Tapi tidak ada kontak fisik yang tidak disetujui, tidak ada peran yang membuat talent tidak nyaman, dan talent berhak menghentikan sesi kalau situasinya berubah.',
    ],
];

$page_title = 'Rental Pacar untuk Kondangan: Aturan, Tarif, dan Amannya | TemanCerita';
$page_description = 'Sewa teman untuk menemani kondangan atau acara keluarga: cara kerjanya, aturan tempat umum, kisaran tarif, dan cara menyiapkan ceritanya supaya tidak canggung.';
$page_jsonld = seo_artikel(
    'Rental Pacar untuk Kondangan: Aturan, Tarif, dan Amannya',
    'rental-pacar-kondangan.php',
    $page_description,
    'Rental Pacar untuk Kondangan',
    $tanyaJawab
);

require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/gaya-artikel.php';
?>

<main class="container">
<article class="artikel">
    <nav class="remah"><a href="/">Beranda</a> &rsaquo; Rental Pacar untuk Kondangan</nav>

    <h1>Rental Pacar untuk Kondangan: Aturan, Tarif, dan Amannya</h1>

    <p class="intro">
        Datang sendirian ke kondangan itu bukan masalah, sampai pertanyaan yang sama diulang
        oleh sepuluh orang berbeda dalam dua jam. Dari situ muncul layanan menyewa teman untuk
        menemani acara. Halaman ini menjelaskan cara kerjanya, aturan yang tidak bisa ditawar,
        kisaran tarifnya, dan cara menyiapkannya supaya tidak canggung.
    </p>

    <h2>Kenapa orang menyewa teman untuk acara</h2>
    <p>
        Hampir selalu bukan karena ingin pamer. Yang paling sering terjadi justru ingin
        menghindari percakapan yang melelahkan: kapan nikah, kok masih sendiri, dulu yang itu ke
        mana. Ditanya sekali tidak apa-apa. Ditanya berkali-kali di acara yang harus kamu hadiri
        karena keluarga, itu yang membuat orang malas datang sama sekali.
    </p>
    <p>
        Alasan lain yang juga sering: ada acara kantor yang mengharuskan bawa pasangan, reuni
        yang sudah terlanjur dijanjikan akan datang berdua, atau sekadar tidak ingin duduk
        sendirian selama tiga jam di meja yang isinya orang tidak dikenal.
    </p>

    <h2>Aturan yang tidak bisa ditawar</h2>
    <p>
        Satu aturan yang menentukan segalanya: <strong>pertemuan hanya di tempat umum.</strong>
        Kondangan, resepsi, acara keluarga, kafe, restoran, reuni, acara kantor. Bukan rumah,
        bukan kos, bukan hotel, bukan tempat yang sepi.
    </p>
    <p>
        Aturan ini bukan formalitas. Dia melindungi dua pihak sekaligus. Talent terlindungi dari
        situasi yang tidak bisa dia tinggalkan, dan kamu sebagai customer terlindungi dari
        tuduhan yang tidak perlu. Talent yang diminta bertemu di tempat pribadi wajib menolak
        dan melapor, dan pesanannya dibatalkan tanpa perdebatan.
    </p>
    <p>
        Selain itu: tidak ada kontak fisik yang tidak disetujui lebih dulu, tidak ada peran yang
        membuat talent tidak nyaman, dan talent berhak menghentikan sesi kalau situasinya
        berubah dari yang disepakati.
    </p>

    <h2>Menyiapkan ceritanya supaya tidak canggung</h2>
    <p>
        Bagian ini yang paling sering dilewatkan, padahal paling menentukan. Yang membuat
        canggung bukan orangnya, tapi cerita yang tidak nyambung saat ditanya orang lain.
        Sebelum hari H, sepakati beberapa hal sederhana:
    </p>
    <ol>
        <li><strong>Kalian kenal dari mana.</strong> Pilih yang masuk akal dan gampang diingat, misalnya teman satu komunitas atau kenalan dari teman kantor.</li>
        <li><strong>Sudah berapa lama.</strong> Angka yang sama-sama kalian ingat, jangan terlalu detail.</li>
        <li><strong>Panggilan.</strong> Sepakati mau memanggil apa, supaya tidak terdengar kaku.</li>
        <li><strong>Apa yang boleh dan tidak boleh diceritakan</strong> tentang diri kalian masing-masing.</li>
        <li><strong>Kode berhenti.</strong> Satu kalimat biasa yang artinya "aku mau keluar sebentar", supaya siapa pun bisa menarik diri tanpa membuat keributan.</li>
    </ol>
    <p>
        Obrolan persiapan ini biasanya cukup lima belas menit lewat chat, dan hasilnya jauh
        lebih terasa daripada persiapan apa pun yang lain.
    </p>

    <h2>Kisaran tarif</h2>
    <div class="kotak-tarif">
        <p><strong>Tarif per jam jauh di atas layanan online</strong>, karena talent mengorbankan waktu tempuh, waktu persiapan, dan menanggung risiko yang tidak ada di layanan daring.</p>
        <p><strong>Minimal dua jam</strong>, karena acara seperti kondangan jarang selesai lebih cepat dari itu.</p>
        <p><strong>Transportasi dibicarakan terpisah</strong> dan disepakati sebelum berangkat, bukan setelah acara selesai.</p>
        <p><strong>Di TemanCerita</strong> layanan ini hanya terbuka untuk talent yang identitasnya sudah dicocokkan dengan KTP, bukan semua talent.</p>
    </div>
    <p>
        Rincian dan syaratnya ada di <a href="rental-offline.php">halaman rental offline</a>.
    </p>

    <h2>Keamanan untuk kedua pihak</h2>
    <p>
        Kalau kamu customer: pesan lewat platform, jangan lewat kesepakatan pribadi. Kalau
        terjadi sesuatu, ada pihak yang bisa dimintai pertanggungjawaban. Jangan meminta talent
        melakukan hal di luar yang disepakati, termasuk memperpanjang acara ke tempat lain.
    </p>
    <p>
        Kalau kamu talent: selalu beri tahu satu orang yang kamu percaya ke mana kamu pergi, jam
        berapa, dan dengan siapa. Bawa ongkos pulang sendiri, jangan bergantung pada customer.
        Dan kalau di tengah acara ada yang membuatmu tidak nyaman, berhenti itu selalu boleh.
    </p>

    <div class="kotak-catatan">
        <p>
            Kalau ada penyedia yang bersedia mengatur pertemuan di tempat pribadi, itu bukan
            layanan yang sama dengan yang dijelaskan di halaman ini, dan sebaiknya kamu
            tinggalkan. Aturan tempat umum adalah pembeda antara layanan menemani dengan hal
            lain.
        </p>
    </div>

    <h2>Pertanyaan yang sering muncul</h2>
    <?php foreach ($tanyaJawab as $tj): ?>
        <div class="tanya">
            <h3><?= e($tj['tanya']) ?></h3>
            <p><?= e($tj['jawab']) ?></p>
        </div>
    <?php endforeach; ?>

    <div class="ajakan">
        <h2>Ada acara yang harus dihadiri?</h2>
        <p>Lihat syarat dan ketentuan lengkapnya dulu, baru tentukan tanggal dan talentnya.</p>
        <a href="rental-offline.php" class="btn btn-primary">Lihat Rental Pacar</a>
        <a href="/#talents" class="btn btn-outline" style="margin-left:8px;">Lihat Talent</a>
    </div>

    <div class="baca-lagi">
        <h2>Baca juga</h2>
        <ul>
            <li><a href="apa-itu-sleep-call.php">Apa itu sleep call dan kenapa orang memesannya</a></li>
            <li><a href="pacar-virtual.php">Pacar virtual: aturan mainnya dan tarifnya</a></li>
            <li><a href="teman-curhat-online.php">Teman curhat online dan bedanya dengan konseling</a></li>
            <li><a href="teman-ngobrol-online.php">Teman ngobrol online: cara cari, tarif, dan cara kerjanya</a></li>
        </ul>
    </div>
</article>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
