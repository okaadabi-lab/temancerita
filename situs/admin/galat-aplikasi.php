<?php
/**
 * Admin - Galat aplikasi HP (15 Des 2026).
 *
 * Daftar crash/galat yang dilaporkan aplikasi. Galat yang sama digabung
 * dengan penghitung. Tandai "Selesai" setelah diperbaiki; kalau muncul lagi,
 * tandanya otomatis terbuka kembali. Pemilik saja.
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/mailer.php';
require_once __DIR__ . '/../includes/aplikasi-versi.php';

$pdo = temancerita_db();
require_admin_login();
require_admin_pemilik();
apl_galat_siap($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $id = (int) ($_POST['id'] ?? 0);
    $aksi = (string) ($_POST['aksi'] ?? '');
    if ($id > 0 && $aksi === 'selesai') {
        $pdo->prepare('UPDATE galat_aplikasi SET selesai = 1 WHERE id = ?')->execute([$id]);
    } elseif ($id > 0 && $aksi === 'hapus') {
        $pdo->prepare('DELETE FROM galat_aplikasi WHERE id = ?')->execute([$id]);
    }
    redirect('galat-aplikasi.php' . (!empty($_POST['semua']) ? '?semua=1' : ''));
}

$semua = !empty($_GET['semua']);
$daftar = $pdo->query('SELECT * FROM galat_aplikasi ' . ($semua ? '' : 'WHERE selesai = 0 ') . 'ORDER BY terakhir DESC LIMIT 200')->fetchAll(PDO::FETCH_ASSOC);
$ringkas = $pdo->query("SELECT COUNT(*) jenis, COALESCE(SUM(jumlah),0) total FROM galat_aplikasi WHERE selesai = 0 AND terakhir >= DATE_SUB(NOW(), INTERVAL 7 DAY)")->fetch(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><meta name="robots" content="noindex">
<title>Galat aplikasi | Admin TemanCerita</title>
<link rel="stylesheet" href="../assets/css/style.css?v=<?= (int) @filemtime(__DIR__ . '/../assets/css/style.css') ?>">
<style>
body{margin:0;background:#F5F7FC;}
.wrap{max-width:980px;margin:0 auto;padding:26px 20px 70px;}
h1{margin:0 0 4px;font-size:25px;color:#0F2D8A;}
.kecil{color:#6B7280;font-size:12.5px;line-height:1.6;}
.kartu{background:#fff;border:1px solid #E5E9F5;border-radius:14px;padding:16px 18px;margin:12px 0;}
.kartu.selesai{opacity:.55;}
.pesan{font-weight:700;color:#1F2A44;font-size:14px;word-break:break-word;}
.meta{font-size:12px;color:#6B7280;margin:6px 0;display:flex;gap:12px;flex-wrap:wrap;}
.jml{background:#FDE7E7;color:#8A1C1C;font-weight:700;border-radius:999px;padding:2px 9px;}
details pre{white-space:pre-wrap;word-break:break-all;background:#F3F6FD;border-radius:8px;padding:10px;font-size:11.5px;max-height:320px;overflow:auto;}
.aksi{display:flex;gap:6px;margin-top:8px;}
.aksi button{font-size:12px;padding:6px 10px;border-radius:8px;border:1px solid #D5DCEA;background:#fff;cursor:pointer;font-family:inherit;}
</style>
</head>
<body>
<?php $navAktif = 'galatapl'; require __DIR__ . '/../includes/admin-nav.php'; ?>
<div class="wrap">
    <h1>Galat aplikasi</h1>
    <div class="kecil">7 hari terakhir: <b><?= (int) $ringkas['jenis'] ?></b> jenis galat terbuka, terjadi <b><?= (int) $ringkas['total'] ?></b> kali. Galat yang sama digabung. Disimpan 90 hari.
        · <a href="?<?= $semua ? '' : 'semua=1' ?>"><?= $semua ? 'Sembunyikan yang selesai' : 'Tampilkan yang sudah selesai' ?></a></div>

    <?php if (!$daftar): ?>
        <div class="kartu kecil">Belum ada galat yang dilaporkan. Bagus.</div>
    <?php endif; ?>

    <?php foreach ($daftar as $g): ?>
        <div class="kartu <?= (int) $g['selesai'] === 1 ? 'selesai' : '' ?>">
            <div class="pesan"><?= e((string) $g['pesan']) ?></div>
            <div class="meta">
                <span class="jml"><?= (int) $g['jumlah'] ?>×</span>
                <span>Versi <?= e((string) $g['versi'] ?: '-') ?></span>
                <span><?= e((string) $g['perangkat'] ?: 'HP tidak diketahui') ?></span>
                <?php if ($g['akun_id']): ?><span><?= e((string) $g['peran']) ?> #<?= (int) $g['akun_id'] ?></span><?php endif; ?>
                <span>Pertama <?= e((string) $g['pertama']) ?></span>
                <span>Terakhir <?= e((string) $g['terakhir']) ?></span>
            </div>
            <?php if (trim((string) $g['tumpukan']) !== ''): ?>
                <details><summary class="kecil">Lihat tumpukan (untuk developer)</summary><pre><?= e((string) $g['tumpukan']) ?></pre></details>
            <?php endif; ?>
            <form method="post" class="aksi">
                <?= csrf_field() ?>
                <input type="hidden" name="id" value="<?= (int) $g['id'] ?>">
                <?php if ($semua): ?><input type="hidden" name="semua" value="1"><?php endif; ?>
                <?php if ((int) $g['selesai'] === 0): ?><button name="aksi" value="selesai">Tandai selesai</button><?php endif; ?>
                <button name="aksi" value="hapus" onclick="return confirm('Hapus catatan galat ini?')">Hapus</button>
            </form>
        </div>
    <?php endforeach; ?>
</div>
</body>
</html>
