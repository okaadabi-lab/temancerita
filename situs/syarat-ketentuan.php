<?php
/**
 * Syarat & Ketentuan (15 Des 2026). Isi disetujui oka 15 Des 2026:
 * refund tidak cocok maks 5 menit ke Dompet Saldo (1x per 24 jam),
 * larangan bertemu/berhubungan di luar aplikasi, pesanan tak dibayar batal otomatis.
 *
 * Ditulis dari aturan yang SUDAH berjalan di kode (booking, refund, saldo,
 * tip, filter kontak, nyawa talent), bukan aturan baru. Kalau aturan di
 * kode berubah, halaman ini ikut diubah di commit yang sama.
 *
 * Dibutuhkan Google Play dan Facebook Login (kolom Terms of Service URL),
 * dan ditautkan dari form daftar aplikasi dan website.
 */
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/seo.php';

$pdo = temancerita_db();

$page_title       = 'Syarat & Ketentuan | TemanCerita';
$page_description = 'Aturan memakai TemanCerita: akun 18+, pemesanan, pembayaran, pembatalan dan refund, Dompet Saldo, aturan selama sesi, dan sanksi.';
$page_canonical   = rtrim(APP_URL, '/') . '/syarat-ketentuan.php';

require_once __DIR__ . '/includes/header.php';
?>
<?php require_once __DIR__ . '/includes/gaya-artikel.php'; ?>

<main class="container">
<article class="artikel">
    <nav class="remah"><a href="/">Beranda</a> &rsaquo; Syarat &amp; Ketentuan</nav>

    <h1>Syarat &amp; Ketentuan TemanCerita</h1>

    <p><strong>Berlaku sejak 15 Desember 2026.</strong> Berlaku untuk situs
    temanceritaa.com dan aplikasi TemanCerita. Dengan membuat akun atau
    memesan, kamu setuju dengan aturan di halaman ini dan dengan
    <a href="/kebijakan-privasi.php">Kebijakan Privasi</a>.</p>

    <h2>1. Apa itu TemanCerita</h2>
    <p>TemanCerita mempertemukan kamu dengan talent untuk ngobrol lewat chat,
    telepon, video call, sleep call, atau main game bareng. Talent adalah
    orang sungguhan yang sudah lolos seleksi kami.</p>
    <ul>
        <li>TemanCerita <strong>bukan layanan psikolog, konseling, atau
        medis</strong>. Talent bukan tenaga profesional. Obrolan dengan talent
        tidak menggantikan bantuan dokter atau psikolog.</li>
        <li>Kalau kamu dalam bahaya atau berpikir untuk menyakiti diri sendiri,
        hubungi layanan darurat <strong>112</strong> atau orang terdekat yang
        bisa datang sekarang.</li>
        <li>TemanCerita <strong>bukan layanan seksual</strong> dalam bentuk
        apa pun.</li>
    </ul>

    <h2>2. Akun</h2>
    <ul>
        <li>Kamu harus berusia <strong>18 tahun ke atas</strong>. Akun milik
        orang di bawah 18 tahun dihapus begitu kami ketahui.</li>
        <li>Isi data yang benar. Satu orang satu akun.</li>
        <li>Kamu bertanggung jawab atas semua yang terjadi lewat akunmu. Jaga
        kata sandi, dan jangan pinjamkan akun ke orang lain.</li>
        <li>Kalau kamu masuk dengan Google atau Facebook, akun TemanCerita
        tersambung ke email akun itu. Nomor WhatsApp tetap wajib diisi sebelum
        memesan.</li>
        <li>Kamu bisa menghapus akun kapan saja lewat menu <b>Akun &rsaquo;
        Hapus akun</b> atau <a href="/hapus-akun.php">halaman hapus akun</a>.</li>
    </ul>

    <h2>3. Pemesanan dan pembayaran</h2>
    <ul>
        <li>Harga tampil di profil talent sebelum kamu memesan. Harga yang
        tercatat di pesananmu adalah harga yang berlaku saat itu.</li>
        <li>Pesanan baru sah setelah dibayar. Pembayaran lewat QRIS atau Dompet
        Saldo. Pesanan yang tidak dibayar sampai batas waktunya
        <strong>dibatalkan otomatis</strong>.</li>
        <li><strong>Booking terjadwal:</strong> talent punya waktu
        maksimal 1 jam untuk menerima. Kalau talent menolak atau tidak menjawab,
        uangmu kembali utuh ke Dompet Saldo secara otomatis. Ruang ngobrol
        dibuka 10 menit sebelum jadwal mulai.</li>
        <li>Waktu sesi dihitung sejak sesi dimulai. Sesi selesai saat waktunya
        habis, walaupun belum dipakai penuh.</li>
    </ul>

    <h2>4. Pembatalan dan refund</h2>
    <ul>
        <li>Pesanan yang <strong>sudah dibayar tidak bisa dibatalkan
        sepihak oleh customer</strong>. Kalau ada kendala, hubungi customer
        service.</li>
        <li>Kalau talent membatalkan, tidak datang, atau berhalangan, kamu
        bisa memilih dialihkan ke talent lain atau uangmu dikembalikan.</li>
        <li>Pesanan yang dibayar dengan Dompet Saldo dikembalikan ke Dompet
        Saldo. Pesanan yang dibayar dengan QRIS dikembalikan ke Dompet Saldo
        atau ditransfer balik oleh admin ke e-wallet atau rekeningmu.</li>
        <li><strong>Tidak cocok?</strong> Selama sesi baru berjalan paling
        lama <strong>5 menit</strong>, kamu bisa menekan <b>Tidak cocok</b> di
        ruang ngobrol. Sesi langsung selesai dan seluruh pembayaran kembali ke
        <strong>Dompet Saldo</strong>, apa pun cara bayarnya. Fasilitas ini
        bisa dipakai <strong>1 kali per 24 jam</strong>. Lewat dari 5 menit,
        sesi dianggap berjalan dan tidak bisa direfund dengan alasan tidak
        cocok.</li>
        <li>Tidak ada refund untuk sesi yang berakhir karena customer
        melanggar aturan di bagian 6.</li>
    </ul>

    <h2>5. Dompet Saldo, tip, dan perpanjang sesi</h2>
    <ul>
        <li>Saldo hanya untuk membayar di TemanCerita dan <strong>tidak bisa
        dicairkan</strong> jadi uang tunai.</li>
        <li>Tip bisa diberikan selama sesi berjalan sampai 7 hari setelah sesi
        selesai. Seluruh tip masuk ke talent.</li>
        <li>Sesi yang sedang berjalan bisa diperpanjang dan dibayar dari
        saldo. Tip dan perpanjangan pada pesanan yang kemudian dibatalkan
        kembali ke saldo.</li>
    </ul>

    <h2>5a. Top contributor</h2>
    <p>Profil talent menampilkan 3 customer dengan total belanja terbesar ke
    talent itu pada bulan berjalan (pesanan, tip, dan perpanjang sesi; pesanan
    yang direfund tidak dihitung). Namamu ditampilkan tersamar, misalnya
    <i>Bu**i</i>. Kalau tidak mau tampil, matikan <b>Tampilkan aku di Top
    Contributor</b> di menu Akun.</p>

    <h2>6. Aturan selama sesi</h2>
    <p>Berlaku untuk customer dan talent:</p>
    <ul>
        <li><strong>Dilarang bertukar kontak pribadi</strong>: nomor HP, email,
        akun media sosial, atau ajakan pindah ke aplikasi lain. Pesan seperti
        itu ditolak otomatis dan percobaannya dicatat.</li>
        <li>Dilarang konten seksual, pelecehan, ancaman, ujaran kebencian,
        pemerasan, dan penipuan.</li>
        <li>Dilarang merekam atau menyebarkan isi chat, suara, atau video
        lawan bicara tanpa izinnya.</li>
        <li><strong>Dilarang mengajak atau menerima ajakan bertemu langsung,
        atau berhubungan di luar aplikasi TemanCerita</strong>, baik saat sesi
        maupun sesudahnya.</li>
        <li>Dilarang membahas atau merencanakan hal yang melanggar hukum.</li>
        <li>Kalau lawan bicaramu melanggar, pakai tombol <b>Laporkan</b> atau
        <b>Blokir</b> di aplikasi. Admin memeriksa setiap laporan.</li>
    </ul>

    <h2>7. Sanksi</h2>
    <p>Tergantung beratnya pelanggaran, kami bisa memberi peringatan,
    mengakhiri sesi, menangguhkan akun, atau menutup akun secara permanen.
    Pelanggaran yang melanggar hukum dapat kami teruskan ke pihak berwajib.
    Talent yang membatalkan pesanan yang sudah dibayar dikenai pengurangan
    nyawa sesuai panduan talent.</p>

    <h2>8. Talent</h2>
    <p>Talent tunduk pada halaman ini ditambah
    <a href="/panduan-talent.php">Panduan Talent</a> yang mengatur seleksi,
    bagi hasil, nyawa, dan penarikan saldo.</p>

    <h2>9. Batas tanggung jawab</h2>
    <ul>
        <li>Pendapat dan saran talent adalah pendapat pribadi talent, bukan
        nasihat profesional dari TemanCerita.</li>
        <li>Kami berusaha agar layanan selalu berjalan, tetapi gangguan
        jaringan, server, atau layanan pihak ketiga (misalnya pembayaran dan
        telepon) bisa terjadi. Kalau sesimu terganggu karena masalah di sisi
        kami, hubungi customer service.</li>
        <li>Kami tidak bertanggung jawab atas kerugian karena kamu membagikan
        data pribadi atau bertransaksi di luar TemanCerita.</li>
    </ul>

    <h2>10. Perubahan aturan</h2>
    <p>Kalau ada perubahan penting, kami beri tahu lewat email dan
    pemberitahuan di aplikasi paling lambat 14 hari sebelum berlaku. Ketentuan
    ini tunduk pada hukum Republik Indonesia.</p>

    <h2>Hubungi kami</h2>
    <p>
        Email: <a href="mailto:<?= e(EMAIL_PUBLIK) ?>"><?= e(EMAIL_PUBLIK) ?></a><br>
        Instagram: <a href="<?= e(IG_URL) ?>" rel="noopener">@<?= e(IG_HANDLE) ?></a><br>
        WhatsApp customer service: <a href="https://wa.me/<?= e(preg_replace('/\\D/', '', CS_WHATSAPP)) ?>">buka chat</a>
    </p>
</article>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
