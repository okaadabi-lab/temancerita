<?php
/** Pembuatan, pengiriman, dan pemeriksaan kode OTP. */

/* otp_send() memakai smtp_send() dari mailer.php. Halaman web selama ini
   memuat mailer.php sendiri, tapi API aplikasi tidak, sehingga lupa sandi
   dan kirim ulang kode dari aplikasi gagal dengan "Call to undefined function
   smtp_send()" (tercatat di log sejak 21 Sep 2026). Dimuat di sini supaya
   setiap pemakai otp.php pasti bisa mengirim. */
require_once __DIR__ . '/mailer.php';
require_once __DIR__ . '/bahasa.php';

const OTP_TTL_MINUTES = 15;
const OTP_MAX_ATTEMPTS = 5;
const OTP_RESEND_COOLDOWN = 60;

function otp_generate_code(): string
{
    return str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
}

function otp_recent_send(PDO $pdo, string $email, string $purpose): ?int
{
    $stmt = $pdo->prepare("SELECT TIMESTAMPDIFF(SECOND, created_at, NOW()) AS elapsed FROM otp_codes WHERE email = ? AND purpose = ? ORDER BY id DESC LIMIT 1");
    $stmt->execute([$email, $purpose]);
    $row = $stmt->fetch();
    if (!$row) { return null; }
    $elapsed = (int) $row['elapsed']; // dihitung di sisi MySQL, kebal beda zona waktu
    return $elapsed < OTP_RESEND_COOLDOWN ? (OTP_RESEND_COOLDOWN - $elapsed) : null;
}

/** @return array{success: bool, error: string|null, debug: string|null} */
function otp_send(PDO $pdo, string $role, int $accountId, string $email, string $name, string $purpose): array
{
    $wait = otp_recent_send($pdo, $email, $purpose);
    if ($wait !== null) {
        return ['success' => false, 'error' => 'Kode baru bisa dikirim lagi dalam ' . $wait . ' detik.', 'debug' => null];
    }

    $code = otp_generate_code();
    $pdo->prepare("UPDATE otp_codes SET used_at = NOW() WHERE email = ? AND purpose = ? AND used_at IS NULL")
        ->execute([$email, $purpose]);

    $stmt = $pdo->prepare("INSERT INTO otp_codes (role, account_id, email, code_hash, purpose, expires_at)
                           VALUES (?, ?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL ? MINUTE))");
    $stmt->execute([$role, $accountId, $email, password_hash($code, PASSWORD_DEFAULT), $purpose, OTP_TTL_MINUTES]);

    [$judul, $text, $html] = otp_isi_email($purpose, $name, $code);

    $res = smtp_send($pdo, $email, $name, $judul, $html, $text, $purpose);
    if (!$res['ok'] && !empty($res['antre'])) {
        /* kode sudah tersimpan, emailnya menyusul dari antrean */
        return ['success' => true, 'error' => null, 'debug' => null, 'antre' => true,
                'notice' => 'Server email sedang padat. Kode kamu akan sampai dalam 2 sampai 10 menit. Cek juga folder spam.'];
    }
    if (!$res['ok']) {
        return ['success' => false, 'error' => $res['error'], 'debug' => $res['log']];
    }
    return ['success' => true, 'error' => null, 'debug' => null];
}

/**
 * Isi email kode: [judul, teks polos, HTML].
 *
 * Dipisah dari otp_send() supaya isi email bisa diuji tanpa mengirim apa pun
 * (tests/uji-bahasa.php memeriksa versi Inggrisnya).
 *
 * @return array{0: string, 1: string, 2: string}
 */
function otp_isi_email(string $purpose, string $name, string $code): array
{
    $judul = $purpose === 'reset' ? 'Kode reset password TemanCerita' : 'Kode verifikasi akun TemanCerita';
    $intro = $purpose === 'reset'
        ? 'Kami menerima permintaan reset password untuk akunmu.'
        : 'Terima kasih sudah mendaftar di TemanCerita. Satu langkah lagi untuk mengaktifkan akunmu.';

    /* Sapaan memuat nama orang, jadi versi Inggrisnya dirangkai di sini,
       bukan lewat kamus pola yang bisa ikut mengubah tulisan orang. */
    $halo = 'Halo';
    if (bahasa_en()) {
        $halo = 'Hi';
        $intro = bahasa_teks($intro);
    }

    $text = $halo . ' ' . $name . ",\n\n" . $intro . "\n\nKode kamu: " . $code
        . "\n\nKode ini berlaku " . OTP_TTL_MINUTES . " menit dan hanya bisa dipakai sekali."
        . "\nKalau kamu tidak merasa melakukan ini, abaikan saja email ini.\n\nTemanCerita\ntemanceritaa.com";

    $html = '<div style="font-family:Arial,Helvetica,sans-serif;background:#0F2D8A;padding:32px">'
        . '<div style="max-width:520px;margin:0 auto;background:#16357A;border:1px solid #2A4FA8;border-radius:16px;padding:32px;color:#FFFFFF">'
        . '<img src="https://temanceritaa.com/assets/img/logo-tc.png" width="56" height="56" alt="tc" style="display:block;width:56px;height:56px;border-radius:14px;margin:0 0 14px">'
        . '<p style="margin:0 0 6px;font-size:22px;font-weight:bold">teman<span style="color:#7BA5E8">cerita</span></p>'
        . '<p style="margin:0 0 22px;color:#C7D7F5;font-size:15px">' . $halo . ' ' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . ', ' . $intro . '</p>'
        . '<div style="background:#0F2D8A;border:1px solid #4A7FD8;border-radius:12px;padding:22px;text-align:center;margin-bottom:22px">'
        . '<p style="margin:0 0 8px;color:#93AEE0;font-size:13px;letter-spacing:1px">KODE KAMU</p>'
        . '<p style="margin:0;font-size:38px;font-weight:bold;letter-spacing:10px;color:#FFFFFF">' . $code . '</p>'
        . '</div>'
        . '<p style="margin:0 0 8px;color:#C7D7F5;font-size:14px">Kode ini berlaku ' . OTP_TTL_MINUTES . ' menit dan hanya bisa dipakai sekali.</p>'
        . '<p style="margin:0;color:#93AEE0;font-size:13px">Kalau kamu tidak merasa melakukan ini, abaikan saja email ini.</p>'
        . '</div></div>';

    /* Yang mendaftar atau lupa sandi lewat situs versi Inggris menerima email
       berbahasa Inggris. Dari aplikasi dan halaman talent, bahasa_en() selalu
       false, jadi emailnya tetap bahasa Indonesia. */
    if (bahasa_en()) {
        $judul = bahasa_teks($judul);
        $text = bahasa_teks_baris($text);
        $html = bahasa_html($html);
    }

    return [$judul, $text, $html];
}

/** @return array{success: bool, error: string|null, account_id: int|null, role: string|null} */
function otp_verify(PDO $pdo, string $email, string $purpose, string $inputCode): array
{
    $stmt = $pdo->prepare("SELECT *, (expires_at < NOW()) AS sudah_lewat FROM otp_codes WHERE email = ? AND purpose = ? AND used_at IS NULL ORDER BY id DESC LIMIT 1");
    $stmt->execute([$email, $purpose]);
    $row = $stmt->fetch();

    if (!$row) {
        return ['success' => false, 'error' => 'Kode tidak ditemukan. Minta kode baru dulu.', 'account_id' => null, 'role' => null];
    }
    if ((int) $row['sudah_lewat'] === 1) { // dibandingkan di sisi MySQL, bukan strtotime()
        return ['success' => false, 'error' => 'Kode sudah kedaluwarsa. Minta kode baru.', 'account_id' => null, 'role' => null];
    }
    if ((int) $row['attempts'] >= OTP_MAX_ATTEMPTS) {
        return ['success' => false, 'error' => 'Terlalu banyak percobaan. Minta kode baru.', 'account_id' => null, 'role' => null];
    }

    $pdo->prepare("UPDATE otp_codes SET attempts = attempts + 1 WHERE id = ?")->execute([(int) $row['id']]);

    if (!password_verify(trim($inputCode), $row['code_hash'])) {
        $sisa = OTP_MAX_ATTEMPTS - ((int) $row['attempts'] + 1);
        return ['success' => false, 'error' => 'Kode salah. Sisa percobaan: ' . max(0, $sisa) . '.', 'account_id' => null, 'role' => null];
    }

    $pdo->prepare("UPDATE otp_codes SET used_at = NOW() WHERE id = ?")->execute([(int) $row['id']]);
    return ['success' => true, 'error' => null, 'account_id' => (int) $row['account_id'], 'role' => $row['role']];
}

function otp_mark_verified(PDO $pdo, string $role, int $accountId): void
{
    $table = $role === 'talent' ? 'talents' : 'customers';
    $pdo->prepare("UPDATE {$table} SET is_verified = 1 WHERE id = ?")->execute([$accountId]);
}
