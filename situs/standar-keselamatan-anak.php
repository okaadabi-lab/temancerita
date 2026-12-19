<?php
/**
 * Standar keselamatan anak (19 Des 2026).
 *
 * Wajib untuk Google Play: aplikasi kategori sosial harus punya halaman
 * publik tentang pencegahan eksploitasi dan pelecehan seksual anak (CSAE),
 * yang bisa dibuka siapa saja tanpa login dan bukan PDF. Isinya harus sesuai
 * dengan yang benar-benar dilakukan aplikasi: batas usia 18+, tombol Laporkan
 * dengan alasan "Pengguna di bawah umur", blokir, dan peninjauan oleh admin.
 */
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/seo.php';

$pdo = temancerita_db();

$page_title       = 'Standar Keselamatan Anak | TemanCerita';
$page_description = 'Kebijakan TemanCerita melawan eksploitasi dan pelecehan seksual anak (CSAE): larangan, batas usia, cara melapor, dan tindakan kami.';
$page_canonical   = rtrim(APP_URL, '/') . '/standar-keselamatan-anak.php';

require_once __DIR__ . '/includes/header.php';
?>
<?php require_once __DIR__ . '/includes/gaya-artikel.php'; ?>

<main class="container">
<article class="artikel">
    <nav class="remah"><a href="/">Beranda</a> &rsaquo; Standar Keselamatan Anak</nav>
    <h1>Standar Keselamatan Anak TemanCerita</h1>

    <p><strong>Berlaku sejak 19 Desember 2026.</strong> Berlaku untuk situs
    temanceritaa.com dan aplikasi TemanCerita (Android dan iOS).</p>

    <p>TemanCerita tidak menoleransi eksploitasi dan pelecehan seksual anak
    (<em>child sexual abuse and exploitation</em>, CSAE) dalam bentuk apa pun,
    termasuk materi pelecehan seksual anak (<em>child sexual abuse
    material</em>, CSAM). Halaman ini menjelaskan apa yang dilarang, bagaimana
    kami mencegahnya, cara melapor, dan apa yang kami lakukan setelah ada
    laporan.</p>

    <h2>Hanya untuk 18 tahun ke atas</h2>
    <ul>
        <li>Setiap customer dan talent wajib berusia 18 tahun ke atas, dan
        harus menyatakannya saat mendaftar.</li>
        <li>Talent melewati proses pendaftaran dan peninjauan oleh tim kami
        sebelum bisa dipesan.</li>
        <li>Akun yang kami ketahui milik anak di bawah 18 tahun langsung
        ditutup dan datanya dihapus.</li>
    </ul>

    <h2>Yang dilarang</h2>
    <ul>
        <li>Membuat, mengirim, meminta, menyimpan, atau menyebarkan materi
        seksual yang melibatkan anak, termasuk gambar buatan, kartun, atau
        hasil AI.</li>
        <li>Mendekati, membujuk, atau membangun hubungan dengan anak untuk
        tujuan seksual (<em>grooming</em>), termasuk mengajak pindah ke
        aplikasi atau kontak lain.</li>
        <li>Percakapan seksual dengan atau tentang anak, termasuk permainan
        peran (<em>roleplay</em>) yang menggambarkan anak.</li>
        <li>Memeras atau mengancam anak, termasuk sekstorsi.</li>
        <li>Menawarkan, mencari, atau memfasilitasi perdagangan atau
        eksploitasi anak.</li>
    </ul>
    <p>Pelanggaran berarti akun ditutup permanen dan dapat kami laporkan ke
    pihak berwenang.</p>

    <h2>Cara kami mencegah</h2>
    <ul>
        <li>Batas usia 18+ dan peninjauan talent sebelum aktif.</li>
        <li>Chat hanya bisa dilakukan di dalam pesanan, dan pesan yang
        berisi nomor HP, akun media sosial, atau ajakan pindah ke luar
        aplikasi ditolak otomatis.</li>
        <li>Setiap pengguna bisa memblokir pengguna lain kapan saja.</li>
        <li>Laporan dengan alasan anak di bawah umur atau konten seksual
        ditandai darurat dan langsung dikirim ke tim admin untuk ditinjau
        lebih dulu.</li>
    </ul>

    <h2>Cara melapor</h2>
    <ul>
        <li><strong>Di aplikasi:</strong> buka profil, chat, atau pesanan,
        ketuk <strong>Laporkan</strong>, lalu pilih <strong>Pengguna di bawah
        umur</strong> atau <strong>Konten seksual atau tidak pantas</strong>.
        Kamu bisa sekaligus memblokir orang tersebut.</li>
        <li><strong>Lewat email:</strong> kirim ke
        <a href="mailto:<?= e(EMAIL_PUBLIK) ?>"><?= e(EMAIL_PUBLIK) ?></a>
        dengan judul "Keselamatan Anak". Sebutkan nama akun atau nomor
        pesanan jika ada. Jangan melampirkan atau meneruskan materi
        pelecehan anak; cukup jelaskan di mana kamu melihatnya.</li>
        <li>Orang tua atau wali yang menemukan anaknya terdaftar bisa
        mengirim email yang sama, dan akunnya kami tutup.</li>
    </ul>

    <h2>Yang kami lakukan setelah ada laporan</h2>
    <ul>
        <li>Laporan keselamatan anak ditinjau lebih dulu dari laporan
        lain.</li>
        <li>Akun yang terbukti melanggar ditutup permanen.</li>
        <li>Bukti yang diperlukan untuk penegakan hukum disimpan dengan akses
        terbatas, dan materinya dihapus dari layanan.</li>
        <li>Materi pelecehan seksual anak dan dugaan eksploitasi anak kami
        laporkan ke pihak berwenang di Indonesia, yaitu Kepolisian Negara
        Republik Indonesia (Direktorat Tindak Pidana Siber Bareskrim Polri)
        dan Kementerian Pemberdayaan Perempuan dan Perlindungan Anak, serta
        ke lembaga internasional yang relevan bila diperlukan.</li>
        <li>Kami bekerja sama dengan permintaan resmi aparat penegak hukum
        sesuai peraturan yang berlaku.</li>
    </ul>

    <h2>Kepatuhan hukum</h2>
    <p>TemanCerita mematuhi hukum perlindungan anak yang berlaku, termasuk
    Undang-Undang Perlindungan Anak, Undang-Undang Pornografi, dan
    Undang-Undang Informasi dan Transaksi Elektronik di Indonesia, serta
    kebijakan keselamatan anak Google Play.</p>

    <h2>Kontak keselamatan anak</h2>
    <p>Pertanyaan tentang standar ini dan cara kami mencegah CSAM bisa
    dikirim ke
    <a href="mailto:<?= e(EMAIL_PUBLIK) ?>"><?= e(EMAIL_PUBLIK) ?></a>.</p>

    <p>Lihat juga <a href="/syarat-ketentuan.php">Syarat &amp; Ketentuan</a>
    dan <a href="/kebijakan-privasi.php">Kebijakan Privasi</a>.</p>
</article>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
