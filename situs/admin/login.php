<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin.php';
require_once __DIR__ . '/../includes/mailer.php';
require_once __DIR__ . '/../includes/security.php';

$pdo = temancerita_db();

if (!empty($_SESSION['is_admin'])) {
    redirect(admin_halaman_awal());
}
unset($_SESSION['admin_otp_pending']);

/* Batas percobaan: 6 kali per 15 menit per IP. Setelah itu tunggu. */
const ADMIN_LOGIN_MAX = 6;
const ADMIN_LOGIN_WINDOW = 900;

$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $username = (string) ($_POST['username'] ?? '');
    $password = (string) ($_POST['password'] ?? '');

    if (ip_throttle_exceeded($pdo, 'admin_login', ADMIN_LOGIN_MAX, ADMIN_LOGIN_WINDOW)) {
        security_log($pdo, 'admin_login_blocked', $username, 'terlalu banyak percobaan');
        $error = 'Terlalu banyak percobaan. Tunggu 15 menit lalu coba lagi.';
    } elseif (authenticate_admin($username, $password, $pdo)) {
        /* authenticate_admin sudah menyetel is_admin dan meregenerasi sesi */
        $perangkat = perangkat_ringkas($_SERVER['HTTP_USER_AGENT'] ?? '');
        $_SESSION['admin_sidik'] = session_fingerprint();
        $_SESSION['admin_sesi_mulai'] = time();
        $_SESSION['admin_sesi_aktif'] = time();
        /* admin_nama sudah diisi authenticate_admin dari akunnya */
        $_SESSION['admin_perangkat'] = $perangkat;
        $_SESSION['admin_ip'] = client_ip();
        security_log($pdo, 'admin_login_ok', (string) ($_SESSION['admin_nama'] ?? $username), $perangkat);

        /* Kabar ke email pemilik. Kalau gagal terkirim, login tetap jalan. */
        $tujuan = app_setting($pdo, 'admin_otp_email', '');
        if ($tujuan !== '' && mail_is_configured($pdo)) {
            $waktu = date('d M Y H:i') . ' WIB';
            $html = '<div style="font-family:Arial,sans-serif;background:#0F2D8A;padding:28px"><div style="max-width:480px;margin:0 auto;background:#16357A;border-radius:14px;padding:28px;color:#fff">'
                . '<p style="margin:0 0 6px;font-size:20px;font-weight:bold">teman<span style="color:#7BA5E8">cerita</span></p>'
                . '<p style="margin:0 0 14px;color:#C7D7F5">Ada yang masuk ke admin panel.</p>'
                . '<table style="border-collapse:collapse;color:#fff;font-size:14px">'
                . '<tr><td style="padding:4px 14px 4px 0;color:#93AEE0">Username</td><td>' . htmlspecialchars($username, ENT_QUOTES, 'UTF-8') . '</td></tr>'
                . '<tr><td style="padding:4px 14px 4px 0;color:#93AEE0">Waktu</td><td>' . $waktu . '</td></tr>'
                . '<tr><td style="padding:4px 14px 4px 0;color:#93AEE0">Perangkat</td><td>' . htmlspecialchars($perangkat, ENT_QUOTES, 'UTF-8') . '</td></tr>'
                . '<tr><td style="padding:4px 14px 4px 0;color:#93AEE0">IP</td><td>' . htmlspecialchars(client_ip(), ENT_QUOTES, 'UTF-8') . '</td></tr>'
                . '</table>'
                . '<p style="margin:16px 0 0;color:#93AEE0;font-size:13px">Kalau ini bukan kamu, segera ganti password admin.</p>'
                . '</div></div>';
            $teks = "Ada yang masuk ke admin panel TemanCerita.\nUsername: $username\nWaktu: $waktu\nPerangkat: $perangkat\nIP: " . client_ip() . "\nKalau ini bukan kamu, segera ganti password admin.";
            /* Dikirim sesudah admin sudah diarahkan ke panel. Dulu dikirim
               sebelum redirect, jadi setiap login menunggu server email
               (bisa belasan detik) sebelum panelnya terbuka. */
            kerja_sesudah_respons(static function () use ($pdo, $tujuan, $perangkat, $waktu, $html, $teks): void {
                smtp_send($pdo, $tujuan, 'Admin TemanCerita', 'Admin panel dibuka: ' . $perangkat . ', ' . $waktu, $html, $teks, 'admin_login');
            });
        }
        redirect(admin_halaman_awal());
    } else {
        ip_throttle_hit($pdo, 'admin_login');
        security_log($pdo, 'admin_login_fail', $username, 'password salah, ' . perangkat_ringkas($_SERVER['HTTP_USER_AGENT'] ?? ''));
        $error = 'Username atau password admin salah.';
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Admin Login | TemanCerita</title>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:ital,opsz,wght@0,9..40,400;0,9..40,500;0,9..40,600;0,9..40,700&family=Playfair+Display:wght@700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/style.css?v=<?= (int) @filemtime(__DIR__ . '/../assets/css/style.css') ?>">
    <link rel="icon" type="image/png" href="../assets/img/favicon.png">
</head>
<body>
<section class="auth-page">
    <div class="container-sm">
        <div class="form-card reveal visible">
            <p class="form-title">Admin Panel 🔐</p>
            <p class="form-sub">Khusus tim TemanCerita. Setiap login dicatat: siapa, kapan, dari perangkat dan IP mana.</p>

            <?php if ($error): ?>
                <div class="alert alert-error"><div><?= e($error) ?></div></div>
            <?php endif; ?>

            <form method="post">
                <?= csrf_field() ?>
                <div class="form-group">
                    <label>Username</label>
                    <input type="text" name="username" required autofocus autocomplete="username">
                </div>
                <div class="form-group">
                    <label>Password</label>
                    <input type="password" name="password" required autocomplete="current-password">
                </div>
                <button type="submit" class="btn btn-primary btn-block">Masuk</button>
            </form>
            <p class="auth-switch" style="margin-top:18px"><a href="../index.php">&larr; Kembali ke beranda</a></p>
        </div>
    </div>
</section>
</body>
</html>
