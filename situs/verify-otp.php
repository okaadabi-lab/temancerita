<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/mailer.php';
require_once __DIR__ . '/includes/otp.php';
require_once __DIR__ . '/includes/security.php';

$pdo = temancerita_db();

$email = sanitize_text((string) ($_GET['email'] ?? $_POST['email'] ?? ''));
$role = (($_GET['role'] ?? $_POST['role'] ?? 'customer') === 'talent') ? 'talent' : 'customer';
$table = $role === 'talent' ? 'talents' : 'customers';

$stmt = $pdo->prepare("SELECT id, name, email, is_verified FROM {$table} WHERE email = ?");
$stmt->execute([$email]);
$account = $stmt->fetch();

if (!$account) {
    flash_set('error', 'Akun tidak ditemukan. Silakan daftar dulu.');
    redirect($role === 'talent' ? 'register-talent.php' : 'register-customer.php');
}

if ((int) $account['is_verified'] === 1) {
    flash_set('success', 'Akunmu sudah terverifikasi. Silakan masuk.');
    redirect($role === 'talent' ? 'masuk.php' : 'masuk.php');
}

$errors = [];
$notice = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $action = $_POST['action'] ?? 'verify';

    if ($action === 'resend') {
        if (ip_throttle_exceeded($pdo, 'kirim_otp', 10, 3600)) {
            security_log($pdo, 'otp_dibatasi', (string) ($account['email'] ?? ''), 'lebih dari 10 permintaan kode per jam dari IP yang sama');
            $res = ['success' => false, 'error' => 'Terlalu banyak permintaan kode dari jaringan ini. Coba lagi satu jam lagi.'];
        } else {
            ip_throttle_hit($pdo, 'kirim_otp');
            $res = otp_send($pdo, $role, (int) $account['id'], $account['email'], $account['name'], 'verify');
        }
        if ($res['success']) {
            $notice = !empty($res['notice']) ? $res['notice'] : 'Kode baru sudah dikirim ke ' . $account['email'] . '.';
        } else {
            $errors[] = $res['error'];
        }
    } else {
        $code = preg_replace('/[^0-9]/', '', (string) ($_POST['code'] ?? ''));
        $res = otp_verify($pdo, $account['email'], 'verify', $code);
        if ($res['success']) {
            otp_mark_verified($pdo, $role, (int) $account['id']);
            flash_set('success', 'Akunmu berhasil diverifikasi. Silakan masuk.');
            redirect($role === 'talent' ? 'masuk.php' : 'masuk.php');
        }
        $errors[] = $res['error'];
    }
}

$page_title = 'Verifikasi Akun | TemanCerita';
$page_noindex = true; // halaman utilitas, tidak perlu masuk hasil pencarian
require_once __DIR__ . '/includes/header.php';
?>

<section class="auth-page">
    <div class="container-sm">
        <div class="form-card reveal visible">
            <p class="form-title">Verifikasi Email</p>
            <p class="form-sub">Kami mengirim kode 6 angka ke <strong><?= e($account['email']) ?></strong>. Masukkan kodenya di bawah untuk mengaktifkan akun.</p>

            <?php if ($notice): ?>
                <div class="alert alert-success"><div><?= e($notice) ?></div></div>
            <?php endif; ?>
            <?php if ($errors): ?>
                <div class="alert alert-error"><div><ul><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul></div></div>
            <?php endif; ?>

            <form method="post" novalidate>
                <?= csrf_field() ?>
                <input type="hidden" name="email" value="<?= e($account['email']) ?>">
                <input type="hidden" name="role" value="<?= e($role) ?>">
                <input type="hidden" name="action" value="verify">
                <div class="form-group">
                    <label>Kode Verifikasi *</label>
                    <input type="text" name="code" inputmode="numeric" pattern="[0-9]*" maxlength="6" placeholder="000000" required
                           style="letter-spacing:10px;text-align:center;font-size:24px;font-weight:bold">
                </div>
                <button type="submit" class="btn btn-primary btn-block btn-lg">Verifikasi Sekarang</button>
            </form>

            <form method="post" style="margin-top:12px">
                <?= csrf_field() ?>
                <input type="hidden" name="email" value="<?= e($account['email']) ?>">
                <input type="hidden" name="role" value="<?= e($role) ?>">
                <input type="hidden" name="action" value="resend">
                <button type="submit" class="btn btn-outline btn-block">Kirim Ulang Kode</button>
            </form>

            <p class="form-note" style="margin-top:14px">Kode berlaku 10 menit. Kalau tidak ada di kotak masuk, cek folder spam atau promosi.</p>
            <p class="form-footer-link"><a href="<?= $role === 'talent' ? 'masuk.php' : 'masuk.php' ?>">Kembali ke halaman masuk</a></p>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
