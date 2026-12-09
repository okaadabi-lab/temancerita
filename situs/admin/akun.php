<?php
/**
 * Admin - Akun saya. Ganti sandi sendiri.
 * Akun baru dan akun yang sandinya direset diarahkan ke sini dan tidak bisa
 * membuka halaman lain sebelum mengganti sandinya.
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin.php';
require_once __DIR__ . '/../includes/security.php';

$pdo = temancerita_db();
require_admin_login();

$wajib = !empty($_SESSION['admin_harus_ganti']);
$idSaya = (int) ($_SESSION['admin_id'] ?? 0);
$galat = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    if ($idSaya <= 0) {
        $galat = 'Akun ini masih memakai sandi dari config.php. Buat akun pemilik di Tim Admin dulu, lalu masuk dengan akun itu.';
    } else {
        $h = admin_ganti_sandi_sendiri($pdo, $idSaya, (string) ($_POST['lama'] ?? ''), (string) ($_POST['baru'] ?? ''), (string) ($_POST['ulang'] ?? ''));
        if ($h['ok']) {
            $_SESSION['admin_harus_ganti'] = false;
            security_log($pdo, 'admin_ganti_sandi', admin_nama_aktif(), 'ganti sandi sendiri');
            flash_set('success', 'Sandi diganti. Mulai sekarang pakai sandi yang baru.');
            redirect(admin_halaman_awal());
        }
        $galat = (string) $h['error'];
    }
}

$flash = flash_get();
$navAktif = 'akun';
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><meta name="robots" content="noindex">
<title>Akun Saya | Admin TemanCerita</title>
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=DM+Serif+Display&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../assets/css/style.css?v=<?= (int) @filemtime(__DIR__ . '/../assets/css/style.css') ?>">
<style>
body{background:#F5F7FC;margin:0;}
.wrap{max-width:1180px;margin:0 auto;padding:26px 20px 70px;}
.judul{display:flex;flex-wrap:wrap;gap:12px;align-items:center;justify-content:space-between;margin-bottom:20px;}
.judul h1{margin:0;font-size:25px;color:#0F2D8A;}
.kecil{color:#6B7280;font-size:12.5px;}
.kartu{background:#fff;border:1px solid #E5E9F5;border-radius:14px;padding:20px 22px;margin-bottom:16px;}
.kartu h2{margin:0 0 6px;font-size:17px;color:#0F2D8A;}
.alert{padding:12px 16px;border-radius:12px;margin-bottom:16px;font-size:14px;}
.alert-success{background:#D3F2DD;color:#12633A;}.alert-error{background:#FBD5D5;color:#8A1C1C;}
label{display:block;font-size:13px;font-weight:600;color:#1F2A44;margin:12px 0 5px;}
input[type=text],input[type=password],select{width:100%;padding:10px 12px;border:1px solid #D5DCEA;border-radius:10px;font-size:14px;font-family:inherit;box-sizing:border-box;background:#fff;}
.baris{display:grid;grid-template-columns:1fr 1fr;gap:14px;}
@media(max-width:640px){.baris{grid-template-columns:1fr;}}
table{width:100%;border-collapse:collapse;font-size:13.5px;}
td,th{padding:10px 8px;border-bottom:1px solid #EEF1F8;text-align:left;vertical-align:middle;}
th{font-size:12px;text-transform:uppercase;letter-spacing:.4px;color:#6B7280;}
.tanda{display:inline-block;font-size:11.5px;padding:3px 9px;border-radius:999px;background:#EEF2FB;color:#33415C;white-space:nowrap;}
.tanda.hijau{background:#D3F2DD;color:#12633A;}.tanda.merah{background:#FBD5D5;color:#8A1C1C;}.tanda.biru{background:#DCE7FF;color:#1240A8;}.tanda.kuning{background:#FCEBCF;color:#9A5B00;}
.tombol-kecil{font-size:12px;padding:5px 10px;border-radius:8px;border:1px solid #D5DCEA;background:#fff;color:#33415C;cursor:pointer;font-family:inherit;}
.tombol-kecil:hover{background:#F3F6FD;}
.sandi-kotak{background:#EEF6FF;border:2px solid #1848CC;border-radius:14px;padding:18px 20px;margin-bottom:16px;}
.sandi{font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:28px;font-weight:700;color:#0F2D8A;letter-spacing:2px;}
.catatan{background:#FFF7E8;border:1px solid #E9C9A4;border-radius:12px;padding:14px 16px;font-size:13.5px;color:#9A5B00;line-height:1.7;}
</style>
</head>
<body>
<?php if (!$wajib) { require __DIR__ . '/../includes/admin-nav.php'; } ?>
<div class="wrap" style="max-width:560px">
    <div class="judul">
        <div>
            <h1><?= $wajib ? 'Ganti sandi dulu' : 'Akun saya' ?></h1>
            <div class="kecil">Masuk sebagai <b><?= e((string) ($_SESSION['admin_nama_lengkap'] ?? admin_nama_aktif())) ?></b> (<?= e(admin_nama_aktif()) ?>), peran <?= e(ADMIN_PERAN[admin_peran_aktif()] ?? '-') ?>.</div>
        </div>
    </div>

    <?php if ($wajib): ?><div class="alert alert-error">Sandi yang kamu pakai barusan cuma sandi sementara. Ganti dulu dengan sandi pilihanmu sendiri, baru halaman lain bisa dibuka.</div><?php endif; ?>
    <?php if ($flash): ?><div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div><?php endif; ?>
    <?php if ($galat): ?><div class="alert alert-error"><?= e($galat) ?></div><?php endif; ?>

    <div class="kartu">
        <h2>Ganti sandi</h2>
        <form method="post" autocomplete="off">
            <?= csrf_field() ?>
            <label for="lama">Sandi saat ini</label>
            <input type="password" id="lama" name="lama" required autocomplete="current-password">
            <label for="baru">Sandi baru</label>
            <input type="password" id="baru" name="baru" required minlength="10" autocomplete="new-password">
            <div class="kecil" style="margin-top:5px">Minimal 10 karakter. Pakai yang tidak kamu pakai di tempat lain.</div>
            <label for="ulang">Ulangi sandi baru</label>
            <input type="password" id="ulang" name="ulang" required minlength="10" autocomplete="new-password">
            <div style="margin-top:16px;display:flex;gap:10px;flex-wrap:wrap;align-items:center">
                <button class="btn btn-primary" type="submit">Simpan sandi baru</button>
                <?php if ($wajib): ?><a class="kecil" href="logout.php">Keluar saja</a><?php endif; ?>
            </div>
        </form>
    </div>
</div>
</body>
</html>
