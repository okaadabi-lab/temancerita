<?php
/**
 * Melengkapi nomor WhatsApp untuk akun yang dibuat lewat Google.
 *
 * Google memberi nama dan email, tapi tidak nomor HP. Padahal nomor itulah
 * yang dipakai admin untuk mengabari soal pembayaran dan jadwal. Jadi akun
 * tanpa nomor diarahkan ke sini, dan create-order.php menahan pesanan
 * sampai nomornya terisi.
 *
 * Aturan nomornya sama dengan formulir daftar biasa: harus nomor Indonesia
 * yang masuk akal, dan nomor yang sudah dipakai customer lain tetap boleh
 * tapi ditandai hp_kembar untuk dilihat admin di menu Nomor kembar.
 */
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';

$pdo = temancerita_db();
require_customer_login();
$customer = current_customer($pdo);
if (!$customer) {
    redirect('masuk.php');
}

$balik = (string) ($_POST['balik'] ?? $_GET['balik'] ?? '');
if ($balik !== '' && (!preg_match('~^[a-zA-Z0-9_\-/.?=&#]+$~', $balik) || str_contains($balik, '..') || str_starts_with($balik, '/') || str_contains($balik, '//'))) {
    $balik = '';
}
$tujuan = $balik !== '' ? $balik : 'dashboard-customer.php';

if (trim((string) $customer['phone']) !== '' && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect($tujuan);
}

$errors = [];
$old = ['name' => (string) $customer['name'], 'phone' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $old['name'] = sanitize_text((string) ($_POST['name'] ?? ''));
    $old['phone'] = (string) ($_POST['phone'] ?? '');
    $hp = normalize_id_phone($old['phone']);

    if (mb_strlen($old['name']) < 3) {
        $errors[] = 'Nama minimal 3 huruf.';
    }
    if ($hp === null) {
        $errors[] = 'Nomor WhatsApp tidak valid. Pakai format 08xxxxxxxxxx.';
    }

    if (!$errors) {
        $st = $pdo->prepare('SELECT 1 FROM customers WHERE phone = ? AND id <> ? LIMIT 1');
        $st->execute([$hp, (int) $customer['id']]);
        $kembar = $st->fetchColumn() !== false;

        try {
            $pdo->prepare('UPDATE customers SET name = ?, phone = ?, hp_kembar = GREATEST(hp_kembar, ?) WHERE id = ?')
                ->execute([$old['name'], $hp, $kembar ? 1 : 0, (int) $customer['id']]);
        } catch (PDOException $e) {
            /* Kolom hp_kembar belum ada di basis data lama. */
            $pdo->prepare('UPDATE customers SET name = ?, phone = ? WHERE id = ?')
                ->execute([$old['name'], $hp, (int) $customer['id']]);
        }

        flash_set('success', 'Nomor WhatsApp tersimpan. Akunmu siap dipakai.');
        redirect($tujuan);
    }
}

$page_title = 'Lengkapi akun | TemanCerita';
$page_noindex = true;
require_once __DIR__ . '/includes/header.php';
$flash = flash_get();
?>
<?php require __DIR__ . '/includes/gaya-masuk.php'; ?>

<section class="auth-page">
    <div class="container-sm">
        <div class="form-card reveal visible">
            <span class="masuk-lencana">Satu langkah lagi</span>
            <p class="form-title">Nomor WhatsApp kamu</p>
            <p class="form-sub">Admin memakai nomor ini untuk mengabari soal pembayaran dan jadwal sesi. Tidak kami tampilkan ke talent.</p>

            <?php if ($flash): ?>
                <div class="alert alert-<?= e($flash['type']) ?>"><div><?= e($flash['message']) ?></div></div>
            <?php endif; ?>
            <?php if ($errors): ?>
                <div class="alert alert-error"><div><ul><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul></div></div>
            <?php endif; ?>

            <form method="post" novalidate>
                <?= csrf_field() ?>
                <input type="hidden" name="balik" value="<?= e($balik) ?>">
                <div class="form-group">
                    <label>Email</label>
                    <input type="email" value="<?= e((string) $customer['email']) ?>" disabled>
                </div>
                <div class="form-group">
                    <label>Nama panggilan *</label>
                    <input type="text" name="name" value="<?= e($old['name']) ?>" maxlength="100" required>
                </div>
                <div class="form-group">
                    <label>Nomor WhatsApp *</label>
                    <input type="tel" name="phone" value="<?= e($old['phone']) ?>" placeholder="08xxxxxxxxxx" inputmode="tel" autocomplete="tel" required autofocus>
                </div>
                <button type="submit" class="btn btn-primary btn-block btn-lg">Simpan dan lanjut</button>
            </form>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
