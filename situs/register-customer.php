<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/security.php';
require_once __DIR__ . '/includes/mailer.php';
require_once __DIR__ . '/includes/otp.php';

$pdo = temancerita_db();

if (current_customer($pdo)) {
    redirect('dashboard-customer.php');
}

$errors = [];
$old = ['name' => '', 'email' => '', 'phone' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $curiga = honeypot_check();
    if ($curiga !== null) {
        security_log($pdo, 'daftar_ditolak', (string) ($_POST['email'] ?? ''), $curiga);
        $errors[] = 'Pengiriman form tidak dikenali. Muat ulang halaman lalu coba lagi.';
    } elseif (ip_throttle_exceeded($pdo, 'daftar_customer', 5, 3600)) {
        security_log($pdo, 'daftar_dibatasi', (string) ($_POST['email'] ?? ''), 'lebih dari 5 pendaftaran per jam dari IP yang sama');
        $errors[] = 'Terlalu banyak pendaftaran dari jaringan ini. Coba lagi satu jam lagi.';
    } else {
        ip_throttle_hit($pdo, 'daftar_customer');
    }
    $old['name'] = $_POST['name'] ?? '';
    $old['email'] = $_POST['email'] ?? '';
    $old['phone'] = $_POST['phone'] ?? '';
    $password = $_POST['password'] ?? '';
    $passwordConfirm = $_POST['password_confirm'] ?? '';

    if ($password !== $passwordConfirm) {
        $errors[] = 'Konfirmasi password tidak sama.';
    }
    /* 15 Des 2026: persetujuan 18+ dan S&K wajib dicentang, bukan hanya
       kalimat di bawah tombol. */
    if (empty($_POST['setuju'])) {
        $errors[] = 'Centang dulu pernyataan 18 tahun ke atas dan persetujuan Syarat & Ketentuan serta Kebijakan Privasi.';
    }

    /* Akun hanya dibuat kalau tidak ada galat lain (dulu tetap dibuat walau
       konfirmasi sandi salah atau pendaftaran sedang dibatasi). */
    $result = empty($errors)
        ? register_customer($pdo, $old['name'], $old['email'], $old['phone'], $password)
        : ['success' => false, 'errors' => []];
    $errors = array_merge($errors, $result['errors']);
    if (empty($errors) && $result['success']) {
        security_log($pdo, 'setuju_daftar', 'customer:' . strtolower(trim((string) $old['email'])), 'daftar web, 18+, S&K, privasi');
    }

    if (empty($errors) && $result['success']) {
        $newId = (int) $pdo->lastInsertId();
            $otp = otp_send($pdo, 'customer', $newId, $old['email'], $old['name'], 'verify');
            if (!$otp['success']) {
                flash_set('error', 'Akun dibuat, tapi kode verifikasi gagal dikirim: ' . $otp['error'] . ' Coba kirim ulang di halaman berikutnya.');
            }
        if (!empty($otp['notice'])) {
            flash_set('success', $otp['notice']);
        }
            /* Pendaftaran berhasil. Dikirim dari server karena halaman ini langsung
       mengalihkan ke verifikasi, jadi tidak ada halaman yang sempat tampil
       untuk menjalankan pixel di browser. */
    try {
        require_once __DIR__ . '/includes/meta-pixel.php';
        pixel_capi_orang($pdo, 'CompleteRegistration', $old['email'], $old['phone'], [
            'content_name' => 'Akun customer',
        ], (string) ($result['customer_id'] ?? $old['email']));
    } catch (Throwable $tPixel) {
        // pendaftaran tetap jalan walau laporannya gagal
    }

    redirect('verify-otp.php?role=customer&email=' . urlencode($old['email']));
    }
}

$page_title = 'Daftar Customer | TemanCerita';
require_once __DIR__ . '/includes/header.php';
?>

<section class="auth-page">
    <div class="container-sm">
        <div class="form-card reveal visible">
            <div class="auth-switch">
                <a href="register-customer.php" class="active">Daftar Customer</a>
                <a href="register-talent.php">Daftar Talent</a>
            </div>
            <p class="form-title">Buat Akun Customer 💙</p>
            <p class="form-sub">Daftar untuk menyimpan profil dan mempermudah kamu terhubung dengan teman ngobrol.</p>

            <?php if ($errors): ?>
                <div class="alert alert-error">
                    <div>
                        <strong>Registrasi gagal:</strong>
                        <ul><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul>
                    </div>
                </div>
            <?php endif; ?>

            <?php $googleLabel = 'Daftar dengan Google'; require __DIR__ . '/includes/tombol-google.php'; ?>

            <form method="post" novalidate>
                <?= csrf_field() ?>
                <?= honeypot_field() ?>
                <div class="form-group">
                    <label>Nama Lengkap *</label>
                    <input type="text" name="name" value="<?= e($old['name']) ?>" placeholder="Nama kamu" required>
                </div>
                <div class="form-group">
                    <label>Email *</label>
                    <input type="email" name="email" value="<?= e($old['email']) ?>" placeholder="kamu@email.com" required>
                </div>
                <div class="form-group">
                    <label>Nomor WhatsApp *</label>
                    <input type="tel" name="phone" value="<?= e($old['phone']) ?>" placeholder="08xxxxxxxxxx" required>
                </div>
                <div class="form-row-2">
                    <div class="form-group">
                        <label>Password *</label>
                        <input type="password" name="password" placeholder="Minimal 8 karakter" required minlength="8">
                    </div>
                    <div class="form-group">
                        <label>Konfirmasi Password *</label>
                        <input type="password" name="password_confirm" placeholder="Ulangi password" required minlength="8">
                    </div>
                </div>
                <label style="display:flex;gap:10px;align-items:flex-start;font-size:13.5px;line-height:1.6;margin:4px 0 14px;cursor:pointer;">
                    <input type="checkbox" name="setuju" value="1" required style="width:18px;height:18px;margin-top:3px;flex:none;" <?= !empty($_POST['setuju']) ? 'checked' : '' ?>>
                    <span>Saya berusia <strong>18 tahun ke atas</strong> dan setuju dengan <a href="syarat-ketentuan.php" target="_blank" rel="noopener">Syarat &amp; Ketentuan</a> serta <a href="kebijakan-privasi.php" target="_blank" rel="noopener">Kebijakan Privasi</a> TemanCerita.</span>
                </label>
                <button type="submit" class="btn btn-primary btn-block btn-lg">Daftar Sekarang</button>
            </form>
            <p class="form-footer-link">Sudah punya akun? <a href="masuk.php">Masuk di sini</a></p>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
