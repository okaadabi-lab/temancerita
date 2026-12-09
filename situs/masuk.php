<?php
/**
 * Satu pintu masuk untuk customer dan talent.
 *
 * Sebelum ini ada dua halaman terpisah dan sesinya saling meniadakan: masuk
 * sebagai talent otomatis mengeluarkan sesi customer, dan sebaliknya. Orang
 * yang memakai email sama untuk dua peran jadi tidak pernah bisa memesan
 * talent lain tanpa keluar dulu.
 *
 * Sekarang sandi yang sama dicoba ke dua tabel sekaligus. Peran mana pun yang
 * cocok dibukakan sesinya, dan yang punya dua peran mendapat pemilih dashboard
 * di menu atas. Yang cuma punya satu peran tidak merasakan perubahan apa pun.
 */
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/google.php';

$pdo = temancerita_db();

$peranAktif = peran_sesi();
if ($peranAktif) {
    redirect(masuk_tujuan($peranAktif));
}

$errors = [];
$old = ['email' => ''];
$flash = flash_get();

/* Halaman yang tadi dia tuju, supaya setelah masuk dia kembali ke sana.
   Hanya jalur lokal yang diterima, jadi tautan ini tidak bisa dipakai
   melempar orang ke situs lain. */
$tujuanBalik = (string) ($_POST['balik'] ?? $_GET['balik'] ?? '');
if ($tujuanBalik !== '' && (!preg_match('~^[a-zA-Z0-9_\-/.]+$~', $tujuanBalik) || str_contains($tujuanBalik, '..') || str_starts_with($tujuanBalik, '/'))) {
    $tujuanBalik = '';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $old['email'] = $_POST['email'] ?? '';
    $password = (string) ($_POST['password'] ?? '');

    $hasil = masuk_satu_pintu($pdo, (string) $old['email'], $password);
    if ($hasil['success']) {
        redirect($tujuanBalik !== '' ? $tujuanBalik : masuk_tujuan($hasil['peran']));
    }
    $errors = $hasil['errors'];
}

$page_title = 'Masuk | TemanCerita';
$page_noindex = true; // halaman utilitas, tidak perlu masuk hasil pencarian
require_once __DIR__ . '/includes/header.php';
?>
<?php require __DIR__ . '/includes/gaya-masuk.php'; ?>

<section class="auth-page">
    <div class="container-sm">
        <div class="form-card reveal visible">
            <span class="masuk-lencana">Masuk</span>
            <p class="form-title">Selamat Datang Kembali 👋</p>
            <p class="form-sub"><?= google_aktif($pdo) && !tc_aplikasi() ? 'Masuk pakai akun Google, atau email dan sandi kamu seperti biasa.' : 'Masuk pakai email dan sandi kamu seperti biasa.' ?></p>

            <?php if ($flash): ?>
                <div class="alert alert-<?= e($flash['type']) ?>"><div><?= e($flash['message']) ?></div></div>
            <?php endif; ?>

            <?php if ($errors): ?>
                <div class="alert alert-error">
                    <div><ul><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul></div>
                </div>
            <?php endif; ?>

            <?php $googleBalik = $tujuanBalik; $googleLabel = 'Masuk dengan Google'; require __DIR__ . '/includes/tombol-google.php'; ?>

            <form method="post" novalidate>
                <?= csrf_field() ?>
                <input type="hidden" name="balik" value="<?= e($tujuanBalik) ?>">
                <div class="form-group">
                    <label>Email *</label>
                    <input type="email" name="email" value="<?= e((string) $old['email']) ?>" placeholder="kamu@email.com" required autofocus>
                </div>
                <div class="form-group">
                    <label>Sandi *</label>
                    <input type="password" name="password" placeholder="Sandi kamu" required>
                </div>
                <button type="submit" class="btn btn-primary btn-block btn-lg">Masuk</button>
            </form>
            <p class="form-footer-link"><a href="forgot-password.php?role=customer">Lupa sandi?</a></p>
            <p class="form-footer-link">Belum punya akun? <a href="register-customer.php">Daftar di sini</a></p>
            <p class="form-footer-link" style="opacity:.8">Mau pesan cepat tanpa akun? Pilih talentnya di <a href="index.php#talents">halaman depan</a>, lalu pesan sebagai tamu.</p>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
