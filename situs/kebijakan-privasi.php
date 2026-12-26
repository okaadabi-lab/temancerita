<?php
/**
 * Kebijakan privasi.
 *
 * Bukan halaman basa-basi. Google Play menolak aplikasi tanpa alamat
 * kebijakan privasi yang bisa dibuka siapa saja tanpa login, dan isinya
 * dicocokkan dengan bagian Keamanan Data di Play Console. Kalau isinya tidak
 * cocok dengan apa yang benar-benar dikumpulkan aplikasi, itu alasan
 * penangguhan yang paling sering terjadi.
 */
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/seo.php';

$pdo = temancerita_db();

$page_title       = 'Kebijakan Privasi | TemanCerita';
$page_description = 'Data apa yang dikumpulkan TemanCerita, untuk apa dipakai, berapa lama disimpan, dan cara meminta penghapusan.';
$page_canonical   = rtrim(APP_URL, '/') . '/kebijakan-privasi.php';

require_once __DIR__ . '/includes/header.php';
?>
<?php require_once __DIR__ . '/includes/gaya-artikel.php'; ?>

<main class="container">
<article class="artikel">
    <nav class="remah"><a href="/">Beranda</a> &rsaquo; Kebijakan Privasi</nav>

    <h1>Kebijakan Privasi TemanCerita</h1>

    <p><strong>Berlaku sejak 21 September 2026, diperbarui 27 Desember 2026</strong> (penjelasan kepada siapa nomor WhatsApp customer diberikan). Berlaku untuk situs
    temanceritaa.com dan aplikasi TemanCerita di Android dan iOS.</p>

    <p>Aturan memakai layanan ada di <a href="/syarat-ketentuan.php">Syarat &amp; Ketentuan</a>.</p>

    <p>Halaman ini ditulis supaya bisa dimengerti tanpa bantuan pengacara.
    Kalau ada bagian yang tetap membingungkan, kirim pertanyaan ke
    <a href="mailto:<?= e(EMAIL_PUBLIK) ?>"><?= e(EMAIL_PUBLIK) ?></a> dan akan
    kami jawab.</p>

    <h2>Data yang kami kumpulkan</h2>

    <h3>Kalau kamu membuat akun customer</h3>
    <ul>
        <li>Nama panggilan yang kamu isi sendiri</li>
        <li>Alamat email</li>
        <li>Nomor WhatsApp</li>
        <li>Kata sandi, disimpan dalam bentuk acak satu arah. Kami tidak bisa
        membacanya, bahkan kami sendiri</li>
        <li>Riwayat pesanan dan penilaian yang kamu berikan</li>
        <li>Kalau kamu membayar lewat QRIS: tangkapan layar bukti bayar yang
        kamu unggah. Hanya admin yang bisa membukanya, dipakai untuk
        mencocokkan pembayaran dengan pesananmu</li>
    </ul>

    <h3>Yang kamu kirim di dalam aplikasi</h3>
    <ul>
        <li>Isi chat, pesan suara, dan foto yang kamu kirim ke talent atau
        customer. Foto dikecilkan dan data tersembunyinya (lokasi GPS, merek
        HP, waktu pemotretan) dibuang sebelum disimpan</li>
        <li>Panggilan suara dan video berjalan lewat Agora dan <strong>tidak
        direkam</strong>. Yang kami simpan hanya waktu mulai, waktu selesai,
        dan siapa yang menelepon</li>
        <li>Isi chat dan foto hanya bisa dibuka oleh kedua pihak di pesanan
        itu, dan oleh admin kalau ada laporan penyalahgunaan. Setiap kali admin
        membuka percakapan, alasannya dicatat</li>
    </ul>

    <h3>Kalau kamu masuk dengan Google</h3>
    <p>Kami hanya menerima tiga hal dari Google: nama, alamat email (beserta
    keterangan bahwa Google sudah memverifikasinya), dan nomor penanda akun
    Google-mu. Nomor penanda itu yang kami pakai untuk mengenalimu di
    kunjungan berikutnya. Kami tidak menerima kata sandi Google-mu, kontak,
    foto, atau isi Gmail dan Drive. Nomor WhatsApp tetap kamu isi sendiri
    setelah masuk pertama kali.</p>

    <h3>Kalau kamu masuk dengan Facebook</h3>
    <p>Kami hanya menerima nama, alamat email, dan nomor penanda akun
    Facebook-mu untuk aplikasi TemanCerita. Kami tidak menerima kata sandi,
    daftar teman, foto, atau postinganmu, dan tidak memposting apa pun atas
    namamu. Sambungannya bisa kamu putus di Facebook &rarr; Pengaturan &rarr;
    Aplikasi dan Situs Web.</p>

    <h3>Top contributor di profil talent</h3>
    <p>Kalau kamu termasuk 3 customer dengan belanja terbesar ke seorang talent
    bulan ini, namamu tampil tersamar (misalnya <i>Bu**i</i>) di profil talent
    itu, tanpa nominal belanja. Kamu bisa mematikannya kapan saja di menu Akun
    &rarr; Tampilkan aku di Top Contributor.</p>

    <h3>Kalau aplikasi mengalami galat</h3>
    <p>Aplikasi mengirim laporan galat (crash) ke server kami: pesan galat,
    bagian kode tempat galat terjadi, versi aplikasi, model HP dan versi
    Android, serta nomor akunmu kalau sedang masuk. Email, nomor HP, dan isi
    chat tidak ikut terkirim. Laporan dipakai untuk memperbaiki aplikasi dan
    dihapus setelah 90 hari.</p>

    <h3>Kalau kamu mendaftar sebagai talent</h3>
    <p>Semua yang di atas, ditambah umur, jenis kelamin, kota, hobi, bio, foto
    profil, tarif, dan jadwal yang kamu isi sendiri. Foto profil dan semua
    keterangan itu memang ditampilkan ke publik, karena itu isi halaman
    profilmu.</p>
    <p>Kalau kamu memilih verifikasi identitas, kami menyimpan foto KTP-mu.
    Bagian ini dijelaskan terpisah di bawah.</p>

    <h3>Yang dikumpulkan otomatis</h3>
    <ul>
        <li>Alamat IP dan jenis perangkat, dipakai untuk mencegah percobaan
        masuk paksa dan pendaftaran massal</li>
        <li>Waktu masuk terakhir dan perangkat yang dipakai, supaya kamu bisa
        tahu kalau ada yang masuk tanpa izin</li>
        <li>Token notifikasi perangkat, kalau kamu mengizinkan notifikasi di
        aplikasi</li>
        <li>Statistik kunjungan lewat Google Analytics di situs</li>
        <li>Dari mana kamu datang ke situs ini, misalnya Google atau Instagram,
        dan halaman pertama yang kamu buka. Disimpan di cookie paling lama 30
        hari, lalu dicatat di pesananmu kalau kamu memesan, supaya kami tahu
        kanal mana yang berguna. Isinya bukan nama atau identitasmu</li>
        <li>Penanda kunjungan dari Meta Pixel di situs, dipakai untuk mengukur
        iklan yang kami pasang di Instagram dan Facebook. Yang dikirim ke Meta
        adalah halaman yang kamu buka dan penanda perangkat. Email dan nomor HP,
        kalau ikut dikirim, selalu diacak dengan SHA-256 lebih dulu, jadi Meta
        tidak pernah menerima alamat aslimu</li>
    </ul>

    <h3>Yang tidak pernah kami kumpulkan</h3>
    <ul>
        <li>Rekaman panggilan suara atau video</li>
        <li>Lokasi persis. Kota diisi sendiri, tidak diambil dari GPS</li>
        <li>Daftar kontak. Mikrofon, kamera, dan galeri hanya dipakai saat kamu
        sendiri menelepon, video call, merekam pesan suara, atau memilih foto
        untuk dikirim</li>
        <li>Nomor kartu atau data rekening customer. Pembayaran ditangani
        di luar sistem kami</li>
    </ul>

    <h2>Untuk apa data dipakai</h2>
    <ul>
        <li>Menjalankan akun dan memproses pesanan</li>
        <li>Memberikan nama panggilan dan nomor WhatsApp-mu ke talent yang kamu pesan, sesudah pembayaran dikonfirmasi, supaya dia bisa menghubungimu untuk memulai sesi. Talent lain tidak menerimanya</li>
        <li>Menjalankan chat, pesan suara, foto, dan panggilan antara kamu dan
        talent di dalam aplikasi</li>
        <li>Mencegah pertukaran kontak pribadi di luar aplikasi: pesan berisi
        nomor HP, email, akun media sosial, atau tautan ditolak otomatis, dan
        percobaannya dicatat tanpa menyimpan isi pesannya</li>
        <li>Mengirim kode verifikasi dan kode reset kata sandi</li>
        <li>Mengirim notifikasi tentang pesanan dan penarikan saldo</li>
        <li>Menghitung level, diskon, dan bagi hasil</li>
        <li>Menangani laporan penyalahgunaan dan pelanggaran aturan</li>
    </ul>
    <p>Kami tidak menjual data ke siapa pun. Kami juga tidak memasang iklan
    pihak ketiga di dalam aplikasi.</p>

    <h2>Foto KTP untuk talent</h2>
    <p>Verifikasi identitas bersifat pilihan, bukan kewajiban. Talent tetap
    bisa aktif tanpa mengunggahnya.</p>
    <p>Kalau kamu mengunggahnya:</p>
    <ul>
        <li>Berkasnya disimpan di folder terkunci di luar area publik server.
        Tidak ada alamat yang bisa dibuka orang luar, sekalipun dia menebak
        nama berkasnya</li>
        <li>Hanya admin yang bisa melihatnya, dan setiap kali dibuka dicatat
        siapa yang membukanya dan kapan</li>
        <li>Nomor KTP tidak pernah disalin ke database. Yang tersimpan hanya
        berkas gambarnya dan status pemeriksaannya</li>
        <li>Kamu bisa meminta penghapusannya kapan saja. Tanda terverifikasi
        akan ikut hilang</li>
    </ul>

    <h2>Berapa lama disimpan</h2>
    <ul>
        <li><strong>Akun aktif:</strong> selama akunnya masih dipakai</li>
        <li><strong>Riwayat pesanan:</strong> lima tahun, untuk keperluan
        pembukuan dan penyelesaian sengketa</li>
        <li><strong>Isi chat, pesan suara, dan foto di chat:</strong> satu tahun
        setelah sesinya selesai, lalu dihapus otomatis. Kalau kamu menghapus
        akun, isi chat di semua pesananmu ikut dihapus paling lambat 7 hari.
        Satu pengecualian: chat pesanan yang sedang dilaporkan disimpan sampai
        laporannya selesai ditangani, karena itu bukti pemeriksaannya. Waktu
        kirim dan jumlah pesan tetap tercatat bersama riwayat pesanan</li>
        <li><strong>Foto KTP:</strong> sampai kamu meminta penghapusan, atau
        sampai akunnya dihapus</li>
        <li><strong>Catatan keamanan dan percobaan masuk:</strong> 90 hari</li>
        <li><strong>Akun yang ditolak saat seleksi:</strong> data pribadinya
        diarsipkan, dan yang disimpan permanen hanya sidik acak dari email dan
        nomor HP. Sidik itu tidak bisa dikembalikan jadi email atau nomor
        aslinya; gunanya hanya supaya orang yang sudah ditolak tidak mendaftar
        ulang berkali-kali dengan data yang sama</li>
    </ul>

    <h2>Hak kamu</h2>
    <p>Kamu berhak meminta:</p>
    <ul>
        <li>Salinan semua data yang kami punya tentang kamu</li>
        <li>Perbaikan data yang salah</li>
        <li>Penghapusan akun beserta datanya</li>
        <li>Penghapusan foto KTP saja, tanpa menghapus akun</li>
    </ul>
    <p>Kirim permintaan ke
    <a href="mailto:<?= e(EMAIL_PUBLIK) ?>"><?= e(EMAIL_PUBLIK) ?></a> dari
    alamat email yang terdaftar. Kami proses dalam 14 hari kerja.</p>
    <p><strong>Menghapus akun:</strong> buka menu <b>Akun &rsaquo; Hapus akun</b>
    di aplikasi, atau halaman <a href="/hapus-akun.php">temanceritaa.com/hapus-akun.php</a>
    dari browser mana pun. Akun dan data pribadinya dihapus paling lambat 7 hari.</p>
    <p>Satu pengecualian yang perlu kamu tahu: riwayat pesanan yang sudah
    dibayar tidak bisa dihapus sebelum lima tahun, karena itu catatan
    keuangan. Yang bisa dihapus adalah data pribadi yang menempel padanya.</p>

    <h2>Keamanan</h2>
    <ul>
        <li>Seluruh sambungan memakai HTTPS</li>
        <li>Kata sandi disimpan dengan bcrypt, tidak pernah dalam bentuk asli</li>
        <li>Token aplikasi disimpan sebagai sidik SHA-256, bukan apa adanya,
        jadi bocornya database tidak otomatis berarti bocornya akun</li>
        <li>Di HP, token disimpan di Keystore Android, bukan di berkas biasa</li>
        <li>Mengganti kata sandi otomatis mengeluarkan semua perangkat lain</li>
    </ul>
    <p>Tidak ada sistem yang kebal. Kalau terjadi kebocoran yang menyentuh
    datamu, kami akan memberitahu lewat email dalam 72 jam sejak kami
    mengetahuinya.</p>

    <h2>Anak di bawah umur</h2>
    <p>TemanCerita hanya untuk 18 tahun ke atas. Kami tidak menerima
    pendaftaran di bawah itu. Kalau kami menemukan akun milik anak di bawah
    umur, akunnya dihapus beserta datanya. Kalau kamu orang tua dan menemukan
    anakmu terdaftar, kirim email dan kami hapus tanpa perlu penjelasan
    panjang.</p>

    <h2>Layanan pihak ketiga</h2>
    <ul>
        <li><strong>Google Firebase Cloud Messaging</strong>, untuk mengirim
        notifikasi dan panggilan masuk. Yang dikirim ke sana hanya token
        perangkat, judul, dan isi notifikasi</li>
        <li><strong>Agora</strong>, untuk menyambungkan panggilan suara dan
        video. Suara dan gambar panggilan lewat server Agora secara langsung
        dan tidak direkam</li>
        <li><strong>Midtrans</strong>, kalau kamu membayar dengan QRIS
        otomatis. Midtrans menerima nomor pesanan dan nominal, bukan data
        kartu atau rekeningmu</li>
        <li><strong>Meta (Instagram dan Facebook)</strong>, untuk mengukur hasil
        iklan. Kami mengirim jenis kejadian (membuka situs, memesan, menghubungi
        CS) beserta penanda perangkat. Isi obrolanmu tidak pernah dikirim ke
        sana. Pelacakan ini bisa kamu matikan lewat pengaturan iklan di akun
        Meta-mu sendiri, atau lewat pemblokir iklan di peramban</li>
        <li><strong>Google Analytics</strong>, statistik kunjungan situs.
        Tidak dipakai di aplikasi</li>
        <li><strong>Google Sign-In</strong>, kalau kamu memilih masuk dengan
        Google. Google memberi tahu kami nama dan emailmu, dan mencatat bahwa
        kamu masuk ke TemanCerita. Sambungannya bisa kamu putus kapan saja di
        myaccount.google.com &rarr; Keamanan &rarr; Aplikasi pihak ketiga</li>
        <li><strong>Facebook Login (Meta)</strong>, kalau kamu memilih masuk
        dengan Facebook. Facebook memberi tahu kami nama dan emailmu, dan
        mencatat bahwa kamu masuk ke TemanCerita</li>
        <li><strong>Hostinger</strong>, tempat server dan database berada</li>
    </ul>

    <h2>Perubahan kebijakan</h2>
    <p>Kalau ada perubahan penting, kami beri tahu lewat email dan
    pemberitahuan di aplikasi paling lambat 14 hari sebelum berlaku.</p>

    <h2>Hubungi kami</h2>
    <p>
        Email: <a href="mailto:<?= e(EMAIL_PUBLIK) ?>"><?= e(EMAIL_PUBLIK) ?></a><br>
        Instagram: <a href="<?= e(IG_URL) ?>" rel="noopener">@<?= e(IG_HANDLE) ?></a><br>
        WhatsApp customer service: <a href="https://wa.me/<?= e(preg_replace('/\\D/', '', CS_WHATSAPP)) ?>">buka chat</a>
    </p>
</article>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
