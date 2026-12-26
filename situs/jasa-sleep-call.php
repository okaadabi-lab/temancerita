<?php
/**
 * Membidik pencarian transaksional: "jasa sleep call", "jasa sleep call murah",
 * "sleep call berbayar", "jasa teman tidur online".
 *
 * Bedanya dengan apa-itu-sleep-call.php dan tarif-sleep-call.php: dua halaman
 * itu menjawab pertanyaan orang yang belum tahu dan belum tentu memesan.
 * Halaman ini untuk orang yang sudah tahu mau apa dan tinggal cari tempatnya.
 * Jadi urutannya dibalik: layanan dan cara pesan dulu, penjelasan belakangan.
 */
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/seo.php';
require_once __DIR__ . '/includes/level-customer.php';

$pdo = temancerita_db();

/* Jumlah talent yang benar-benar tampil, dipakai di badan halaman supaya
   angkanya tidak pernah basi dan tidak pernah mengklaim lebih dari yang ada. */
$jumlahTalent = (int) $pdo->query(
    'SELECT COUNT(*) FROM talents
      WHERE is_approved = 1 AND is_active = 1 AND arsip_pada IS NULL AND akun_uji = 0'
)->fetchColumn();

$tanyaJawab = [
    [
        'tanya' => 'Apa itu jasa sleep call?',
        'jawab' => 'Jasa sleep call adalah layanan menemani kamu lewat telepon sampai tertidur. Teleponnya dibiarkan tersambung, biasanya sambil mengobrol pelan di awal lalu dibiarkan hening. Yang kamu bayar adalah waktu dan kehadiran orangnya, bukan hal lain.',
    ],
    [
        'tanya' => 'Berapa tarif jasa sleep call di TemanCerita?',
        'jawab' => 'Tarifnya ditentukan masing-masing talent, mulai dari Rp20.000 per jam, dan kebanyakan di bawah Rp35.000. Angkanya tertulis di kartu profil sebelum kamu memesan, dan tidak ada biaya tambahan di tengah sesi.',
    ],
    [
        'tanya' => 'Apakah harus daftar dulu sebelum memesan?',
        'jawab' => 'Tidak harus. Kamu bisa memesan sebagai tamu cukup dengan nama dan nomor WhatsApp. Kalau kamu mendaftar, pesananmu tercatat di riwayat dan belanjamu mengumpul untuk membuka potongan sampai ' . (int) lvc_diskon_tertinggi($pdo) . ' persen.',
    ],
    [
        'tanya' => 'Jam berapa saja bisa pesan sleep call?',
        'jawab' => 'Dua puluh empat jam, termasuk dini hari. Tiap talent menuliskan sendiri jam ketersediaannya di profil, dan banyak yang memang mengambil jam larut.',
    ],
    [
        'tanya' => 'Apakah aman dan privasinya terjaga?',
        'jawab' => 'Nomor WhatsApp-mu hanya diberikan ke talent yang kamu pesan, sesudah pembayaran dikonfirmasi, supaya dia bisa menghubungimu. Talent lain tidak menerimanya. Setiap talent melewati tes seleksi dan wawancara sebelum diterima, dan sebagian sudah terverifikasi identitasnya lewat KTP.',
    ],
    [
        'tanya' => 'Apa bedanya sleep call dengan teman curhat biasa?',
        'jawab' => 'Teman curhat fokus pada obrolannya, sleep call fokus pada menemani sampai kamu tidur. Banyak yang memesan keduanya sekaligus: ngobrol dulu sampai lega, lalu dibiarkan tersambung sampai mengantuk.',
    ],
];

$page_title = 'Jasa Sleep Call 24 Jam, Mulai Rp20.000 | TemanCerita';
$page_description = 'Jasa sleep call online yang ditemani sampai tidur, tersedia 24 jam termasuk dini hari. Pilih sendiri talentnya, mulai Rp20.000 per jam, bisa pesan tanpa daftar.';
$page_jsonld = seo_artikel(
    'Jasa Sleep Call Online 24 Jam',
    'jasa-sleep-call.php',
    $page_description,
    'Jasa Sleep Call',
    $tanyaJawab
);

require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/gaya-artikel.php';
?>

<main class="container">
<article class="artikel">
    <nav class="remah"><a href="/">Beranda</a> &rsaquo; Jasa Sleep Call</nav>

    <h1>Jasa Sleep Call Online 24 Jam</h1>

    <p class="intro">
        Kalau kamu sedang mencari jasa sleep call, intinya begini: kamu pilih orangnya, pilih
        durasinya, lalu ditemani lewat telepon sampai tertidur. Tarifnya mulai
        Rp20.000 per jam dan tertulis di profil sebelum kamu memesan. Bisa dipesan tanpa
        mendaftar, dan tersedia dini hari waktu memang paling sepi.
    </p>

    <p><a href="/#talents" class="btn btn-primary">Lihat Talent &amp; Tarifnya</a></p>

    <h2>Yang kamu dapat</h2>
    <div class="kotak-tarif">
        <p><strong>Ditemani sampai tidur.</strong> Telepon dibiarkan tersambung. Mau diajak ngobrol pelan dulu atau langsung hening, kamu yang menentukan.</p>
        <p><strong>Pilih sendiri orangnya.</strong> Tiap talent punya profil berisi umur, kota, jam aktif, layanan yang dilayani, dan tarifnya sendiri.</p>
        <p><strong>Harga tahu di muka.</strong> Total yang kamu bayar muncul sebelum pesanan dibuat. Tidak ada tambahan di tengah sesi.</p>
        <p><strong>Talentnya yang menghubungimu.</strong> Setelah pembayaran dikonfirmasi, talent yang kamu pesan mengirim pesan ke WhatsApp-mu. Nomormu tidak diberikan ke talent lain.</p>
    </div>

    <h2>Cara pesannya</h2>
    <ol>
        <li>Buka <a href="/#talents">daftar talent</a>, saring sesuai jenis layanan, umur, atau jam aktif.</li>
        <li>Buka profil yang kamu rasa cocok, cek tarif dan ulasannya.</li>
        <li>Tekan Pesan, pilih layanan dan durasi. Total biayanya langsung terlihat.</li>
        <li>Isi nama dan nomor WhatsApp. Mendaftar tidak wajib, tapi yang mendaftar dapat riwayat pesanan dan potongan bertingkat.</li>
        <li>Selesaikan pembayaran lewat admin, lalu sesinya dimulai sesuai jam yang kamu pilih.</li>
    </ol>

    <h2>Berapa tarifnya</h2>
    <p>
        Di TemanCerita talent menentukan tarifnya sendiri mulai dari Rp20.000 per jam, dan
        kebanyakan memasang di bawah Rp35.000. Voice
        call biasanya lebih tinggi dari chat, dan video call lebih tinggi lagi. Sesi dini hari
        sering dipatok lebih mahal, dan itu wajar karena talent mengorbankan tidurnya.
    </p>
    <p>
        Kalau kamu mau membandingkan dengan harga pasaran lebih dulu, rinciannya ada di
        <a href="tarif-sleep-call.php">halaman tarif sleep call</a>.
    </p>

    <h2>Siapa yang menemani</h2>
    <p>
        Saat ini ada <?= $jumlahTalent ?> talent aktif. Semuanya melewati tes seleksi dan
        wawancara sebelum diterima, bukan sekadar mendaftar lalu langsung tampil. Sebagian
        sudah terverifikasi identitasnya lewat KTP dan ditandai lencana di profilnya.
    </p>
    <p>
        Yang dilatih bukan kemampuan memberi nasihat, melainkan kemampuan mendengarkan tanpa
        menghakimi dan menjaga cerita orang tetap rahasia.
    </p>

    <h2>Kapan jasa sleep call masuk akal dipakai</h2>
    <ul>
        <li>Susah tidur karena kepala tidak berhenti berpikir, dan ditemani suara orang membuatnya mereda.</li>
        <li>Anak rantau yang kamarnya terlalu sepi, terutama di minggu-minggu pertama pindah.</li>
        <li>Habis mengalami sesuatu yang berat dan tidak ingin sendirian malam itu.</li>
        <li>Terbiasa ditemani sampai tidur lalu kehilangan kebiasaan itu.</li>
    </ul>
    <p>
        Satu hal yang perlu jujur disebut: jasa sleep call bukan pengganti bantuan profesional.
        Kalau susah tidurnya sudah berminggu-minggu dan mengganggu hari-harimu, yang kamu
        butuhkan dokter atau psikolog, bukan kami. Penjelasan lebih panjangnya ada di
        <a href="susah-tidur-overthinking.php">susah tidur karena overthinking</a>.
    </p>

    <h2>Pertanyaan yang sering masuk</h2>
    <?php foreach ($tanyaJawab as $tj): ?>
        <div class="tanya">
            <h3><?= e($tj['tanya']) ?></h3>
            <p><?= e($tj['jawab']) ?></p>
        </div>
    <?php endforeach; ?>

    <div class="ajakan">
        <h2>Mau mulai malam ini?</h2>
        <p>Pilih talent yang jam aktifnya cocok dengan jam tidurmu, lalu ambil durasi yang masuk akal dulu. Tidak perlu langsung lama.</p>
        <a href="/#talents" class="btn btn-primary">Lihat Talent &amp; Tarifnya</a>
    </div>

    <div class="baca-lagi">
        <h2>Baca juga</h2>
        <ul>
            <li><a href="apa-itu-sleep-call.php">Sleep call artinya apa, dan kenapa orang memesannya</a></li>
            <li><a href="teman-curhat-online.php">Jasa teman curhat online kalau yang kamu butuhkan didengerin</a></li>
            <li><a href="tarif-sleep-call.php">Tarif sleep call: kisaran harga di pasaran</a></li>
            <li><a href="teman-ngobrol-malam.php">Teman ngobrol malam hari saat semua orang sudah tidur</a></li>
            <li><a href="apakah-jasa-teman-ngobrol-aman.php">Apakah jasa teman ngobrol online aman</a></li>
        </ul>
    </div>
</article>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
