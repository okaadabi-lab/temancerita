<?php
/* Halaman informasi ketika pendaftaran talent sedang ditutup. */
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/mailer.php';
require_once __DIR__ . '/includes/auth.php';

$pdo = temancerita_db();
$jumlah = (int) $pdo->query('SELECT COUNT(*) FROM talents')->fetchColumn();
$pesan = app_setting($pdo, 'talent_reg_message', '');
$pageTitle = 'Pendaftaran Talent Ditutup Sementara | TemanCerita';
$page_noindex = true; // halaman utilitas, tidak perlu masuk hasil pencarian
require_once __DIR__ . '/includes/header.php';
?>
<section class="tutup-wrap">
    <div class="container">
        <div class="tutup-kartu">
            <span class="tutup-lencana">Pendaftaran ditutup sementara</span>
            <h1>Terima kasih, antrean kami penuh</h1>
            <p class="tutup-utama">
                Dalam beberapa hari terakhir ada <strong><?= number_format($jumlah, 0, ',', '.') ?> orang</strong> yang mendaftar jadi talent TemanCerita.
                Jumlahnya jauh melampaui yang kami siapkan.
            </p>
            <p>
                Supaya setiap pendaftar benar-benar kami baca dan wawancarai dengan layak, bukan sekadar diproses asal cepat,
                pendaftaran talent kami tutup dulu sampai antrean ini selesai.
            </p>
            <?php if ($pesan !== ''): ?>
                <p class="tutup-catatan"><?= e($pesan) ?></p>
            <?php endif; ?>

            <div class="tutup-kotak">
                <h3>Sudah pernah mendaftar?</h3>
                <p>Datamu aman dan masuk antrean. Tim kami menghubungi lewat WhatsApp sesuai urutan pendaftaran. Tidak perlu mendaftar ulang.</p>
                <a class="btn btn-outline" href="masuk.php">Masuk ke Akun Talent</a>
            </div>

            <div class="tutup-kotak">
                <h3>Mau pakai layanannya, bukan jadi talent?</h3>
                <p>Pendaftaran customer tetap dibuka seperti biasa. Kamu bisa langsung cari teman ngobrol atau sleep call sekarang.</p>
                <div class="tutup-tombol">
                    <a class="btn btn-primary" href="register-customer.php">Daftar Jadi Customer</a>
                    <a class="btn btn-outline" href="/#talents">Lihat Talent</a>
                </div>
            </div>

            <p class="tutup-kecil">
                Pembukaan gelombang berikutnya kami umumkan lewat Instagram
                <a href="<?= e(IG_URL) ?>" target="_blank" rel="noopener me">@<?= e(IG_HANDLE) ?></a>.
                Pantau terus ya.
            </p>
        </div>
    </div>
</section>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
