<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/security.php';
require_once __DIR__ . '/includes/mailer.php';
require_once __DIR__ . '/includes/otp.php';

$pdo = temancerita_db();

/* Pendaftaran talent bisa ditutup sementara dari admin panel. */
require_once __DIR__ . '/includes/mailer.php';
if (app_setting($pdo, 'talent_reg_open', '1') !== '1') {
    redirect('daftar-talent-tutup.php');
}

if (current_talent($pdo)) {
    redirect('dashboard-talent.php');
}

$errors = [];
$old = ['name' => '', 'email' => '', 'phone' => '', 'age' => '', 'gender' => '', 'city' => '', 'minat' => '', 'hobbies' => '', 'bio' => '', 'rate_per_hour' => '', 'applied_service' => 'online'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $curiga = honeypot_check();
    if ($curiga !== null) {
        security_log($pdo, 'daftar_ditolak', (string) ($_POST['email'] ?? ''), $curiga);
        $errors[] = 'Pengiriman form tidak dikenali. Muat ulang halaman lalu coba lagi.';
    } elseif (ip_throttle_exceeded($pdo, 'daftar_talent', 5, 3600)) {
        security_log($pdo, 'daftar_dibatasi', (string) ($_POST['email'] ?? ''), 'lebih dari 5 pendaftaran per jam dari IP yang sama');
        $errors[] = 'Terlalu banyak pendaftaran dari jaringan ini. Coba lagi satu jam lagi.';
    } else {
        ip_throttle_hit($pdo, 'daftar_talent');
    }
    foreach (array_keys($old) as $key) {
        $old[$key] = $_POST[$key] ?? '';
    }
    $password = $_POST['password'] ?? '';
    $passwordConfirm = $_POST['password_confirm'] ?? '';

    if ($password !== $passwordConfirm) {
        $errors[] = 'Konfirmasi password tidak sama.';
    }

    $upload = handle_photo_upload('photo');
    if (!$upload['ok']) {
        $errors[] = $upload['error'];
    } elseif (empty($upload['path'])) {
        $errors[] = 'Foto profil wajib diunggah. Pakai foto wajah yang jelas supaya customer percaya.';
    }

    if (empty($errors)) {
        $result = register_talent($pdo, array_merge($old, ['password' => $password]), $upload['path']);
        if ($result['success']) {
            $newId = (int) $pdo->lastInsertId();
            $otp = otp_send($pdo, 'talent', $newId, $old['email'], $old['name'], 'verify');
            if (!$otp['success']) {
                flash_set('error', 'Akun dibuat, tapi kode verifikasi gagal dikirim: ' . $otp['error'] . ' Coba kirim ulang di halaman berikutnya.');
            }
        if (!empty($otp['notice'])) {
            flash_set('success', $otp['notice']);
        }
            redirect('verify-otp.php?role=talent&email=' . urlencode($old['email']));
        }
        $errors = array_merge($errors, $result['errors']);
    }
}

$page_title = 'Daftar Talent | TemanCerita';
require_once __DIR__ . '/includes/header.php';
?>

<section class="auth-page">
    <div class="container-sm">
        <div class="form-card reveal visible">
            <div class="auth-switch">
                <a href="register-customer.php">Daftar Customer</a>
                <a href="register-talent.php" class="active">Daftar Talent</a>
            </div>
            <p class="form-title">Jadi Talent TemanCerita 🌟</p>
            <p class="form-sub">Isi profil kamu. Setelah diverifikasi tim kami, profilmu akan tampil di halaman utama.</p>

            <?php if ($errors): ?>
                <div class="alert alert-error">
                    <div><strong>Registrasi gagal:</strong><ul><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul></div>
                </div>
            <?php endif; ?>

            <form method="post" enctype="multipart/form-data" novalidate>
                <?= csrf_field() ?>
                <?= honeypot_field() ?>
                <div class="form-group" style="text-align:center">
                    <label>Foto Profil *</label>
                    <div class="upload-area" onclick="document.getElementById('photoInput').click()">
                        <input type="file" id="photoInput" name="photo" accept="image/png,image/jpeg,image/webp" required data-preview-target="photoPreview" data-text-target="uploadText">
                        <img id="photoPreview" class="upload-preview" alt="Preview">
                        <div id="uploadText">
                            <div style="font-size:28px">📷</div>
                            <p>Wajib: klik untuk upload foto wajah (JPG/PNG/WEBP, maks 2MB)</p>
                        </div>
                    </div>
                </div>

                <div class="form-row-2">
                    <div class="form-group">
                        <label>Nama Lengkap *</label>
                        <input type="text" name="name" value="<?= e($old['name']) ?>" placeholder="Nama kamu" required>
                    </div>
                    <div class="form-group">
                        <label>Umur *</label>
                        <input type="number" name="age" value="<?= e($old['age']) ?>" placeholder="22" min="18" max="60" required>
                    </div>
                </div>
                <div class="form-row-2">
                    <div class="form-group">
                        <label>Jenis Kelamin *</label>
                        <select name="gender" required>
                            <option value="">-- Pilih jenis kelamin --</option>
                            <?php foreach (GENDER_LABELS as $val => $label): ?>
                                <option value="<?= e($val) ?>" <?= $old['gender'] === $val ? 'selected' : '' ?>><?= e($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Kota *</label>
                        <input type="text" name="city" value="<?= e($old['city']) ?>" placeholder="Jakarta" required>
                    </div>
                </div>
                <div class="form-row-2">
                    <div class="form-group">
                        <label>Nomor WhatsApp *</label>
                        <input type="tel" name="phone" value="<?= e($old['phone']) ?>" placeholder="08xxxxxxxxxx" required>
                    </div>
                    <div class="form-group">
                        <label>Rate per Jam (Rp) *</label>
                        <input type="number" name="rate_per_hour" value="<?= e($old['rate_per_hour']) ?>" placeholder="20000" min="20000" step="1" inputmode="numeric" pattern="[0-9]*" required oninput="this.value = this.value.replace(/[^0-9]/g, '')">
                        <p class="form-note" style="margin-top:6px">Minimal Rp20.000/jam. Hanya angka, tanpa titik/koma/simbol.</p>
                    </div>
                </div>
                <div class="form-group">
                    <label>Kamu mendaftar untuk layanan apa? *</label>
                    <div class="pilih-layanan">
                        <label class="pilih-kartu">
                            <input type="radio" name="applied_service" value="online"<?= ($old['applied_service'] ?? 'online') === 'both' ? '' : ' checked' ?>>
                            <span class="pilih-isi">
                                <span class="pilih-judul">Ngobrol &amp; Sleep Call</span>
                                <span class="pilih-ket">Menemani lewat chat dan panggilan suara. Semua dikerjakan dari rumah.</span>
                            </span>
                        </label>
                        <label class="pilih-kartu">
                            <input type="radio" name="applied_service" value="both"<?= ($old['applied_service'] ?? 'online') === 'both' ? ' checked' : '' ?>>
                            <span class="pilih-isi">
                                <span class="pilih-judul">Ngobrol, Sleep Call &amp; Rental Pacar Offline</span>
                                <span class="pilih-ket">Termasuk menemani customer secara langsung di tempat umum.</span>
                                <span class="pilih-tanda">Perlu verifikasi lanjutan</span>
                            </span>
                        </label>
                    </div>
                    <p class="form-note" style="margin-top:8px">Kalau kamu memilih rental pacar offline, akun kamu tetap bisa dipakai untuk ngobrol dan sleep call setelah disetujui. Fitur offline baru terbuka setelah KTP kamu terverifikasi di dashboard.</p>
                </div>
                <div class="form-group">
                    <label>Email *</label>
                    <input type="email" name="email" value="<?= e($old['email']) ?>" placeholder="kamu@email.com" required>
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
                <div class="form-group">
                    <label>Minat Utama *</label>
                    <select name="minat" required>
                        <option value="">-- Pilih minat utamamu --</option>
                        <?php foreach (MINAT_LABELS as $val => $label): ?>
                            <option value="<?= e($val) ?>" <?= $old['minat'] === $val ? 'selected' : '' ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Hobi & Kesukaan (pisah dengan koma) *</label>
                    <input type="text" name="hobbies" value="<?= e($old['hobbies']) ?>" placeholder="Contoh: Nonton anime, masak, hiking, baca novel" required>
                </div>
                <div class="form-group">
                    <label>Ceritain dirimu singkat *</label>
                    <textarea name="bio" placeholder="Contoh: Halo! Aku orang yang supel dan suka ngobrol soal apapun..." required><?= e($old['bio']) ?></textarea>
                </div>
                <button type="submit" class="btn btn-primary btn-block btn-lg">Daftar Jadi Talent</button>
                <p class="form-note">Pendaftaran akan diverifikasi tim TemanCerita dalam 3×24 jam</p>
            </form>
            <p class="form-footer-link">Sudah punya akun talent? <a href="masuk.php">Masuk di sini</a></p>
            <p class="form-footer-link">Ada pertanyaan seputar pendaftaran? <a href="https://wa.me/<?= e(TALENT_WHATSAPP) ?>?text=Halo%20TemanCerita!%20Saya%20mau%20tanya%20soal%20pendaftaran%20talent" target="_blank" rel="noopener">Chat tim rekrutmen</a></p>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
