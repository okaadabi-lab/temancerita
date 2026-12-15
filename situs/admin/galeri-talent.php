<?php
/**
 * Admin - Foto tambahan talent (15 Des 2026).
 *
 * Talent boleh punya sampai 5 foto (foto utama + 4 tambahan). Foto tambahan
 * langsung tampil seperti foto utama, jadi halaman ini untuk memeriksa yang
 * terbaru dan menghapus yang melanggar (nomor HP, akun media sosial, foto
 * orang lain, tidak pantas).
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/galeri.php';

$pdo = temancerita_db();
require_admin_login();
galeri_siap($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $fotoId = (int) ($_POST['foto_id'] ?? 0);
    $st = $pdo->prepare('SELECT talent_id FROM talent_foto WHERE id = ?');
    $st->execute([$fotoId]);
    $talentId = (int) $st->fetchColumn();
    if ($talentId > 0 && galeri_hapus($pdo, $talentId, $fotoId)) {
        security_log($pdo, 'admin_hapus_foto_talent', admin_nama_aktif(), 'talent #' . $talentId . ' foto #' . $fotoId);
        try {
            require_once __DIR__ . '/../includes/push.php';
            push_kirim($pdo, 'talent', $talentId, 'Satu fotomu dihapus admin', 'Foto itu tidak sesuai aturan (misalnya memuat kontak, foto orang lain, atau tidak pantas). Pasang foto lain dari menu Profil.', ['jenis' => 'profil', 'tujuan' => 'profil']);
        } catch (Throwable $e) {
        }
        flash_set('success', 'Foto dihapus dan talent dikabari.');
    }
    redirect('galeri-talent.php');
}

$daftar = $pdo->query('SELECT f.id, f.jalur, f.dibuat_pada, t.id AS talent_id, t.name FROM talent_foto f JOIN talents t ON t.id = f.talent_id ORDER BY f.id DESC LIMIT 120')->fetchAll(PDO::FETCH_ASSOC);
$flash = flash_get();
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><meta name="robots" content="noindex">
<title>Foto talent | Admin TemanCerita</title>
<link rel="stylesheet" href="../assets/css/style.css?v=<?= (int) @filemtime(__DIR__ . '/../assets/css/style.css') ?>">
<style>
body{margin:0;background:#F5F7FC;}
.wrap{max-width:1100px;margin:0 auto;padding:26px 20px 70px;}
h1{margin:0 0 4px;font-size:25px;color:#0F2D8A;}
.kecil{color:#6B7280;font-size:12.5px;line-height:1.6;}
.kisi{display:grid;grid-template-columns:repeat(auto-fill,minmax(150px,1fr));gap:14px;margin-top:16px;}
.kisi figure{margin:0;background:#fff;border:1px solid #E5E9F5;border-radius:14px;overflow:hidden;}
.kisi img{width:100%;aspect-ratio:4/5;object-fit:cover;display:block;}
.kisi figcaption{padding:8px 10px;font-size:12px;color:#1F2A44;}
.kisi button{margin-top:6px;width:100%;font-size:12px;padding:6px;border-radius:8px;border:1px solid #F2B8B5;background:#FFF5F5;color:#9B1C1C;cursor:pointer;font-family:inherit;}
</style>
</head>
<body>
<?php $navAktif = 'galeri'; require __DIR__ . '/../includes/admin-nav.php'; ?>
<div class="wrap">
    <h1>Foto tambahan talent</h1>
    <div class="kecil">Foto terbaru di atas. Talent boleh punya sampai <?= GALERI_MAKS ?> foto termasuk foto utama. Hapus foto yang memuat kontak, akun media sosial, foto orang lain, atau tidak pantas; talent dikabari lewat notifikasi.</div>
    <?php if ($flash): ?><div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div><?php endif; ?>
    <?php if (!$daftar): ?><p class="kecil" style="margin-top:16px">Belum ada foto tambahan.</p><?php endif; ?>
    <div class="kisi">
        <?php foreach ($daftar as $f): ?>
            <figure>
                <a href="<?= e('/' . ltrim((string) $f['jalur'], '/')) ?>" target="_blank" rel="noopener"><img src="<?= e('/' . ltrim((string) $f['jalur'], '/')) ?>" alt="" loading="lazy"></a>
                <figcaption>
                    <b><?= e((string) $f['name']) ?></b> #<?= (int) $f['talent_id'] ?><br><?= e((string) $f['dibuat_pada']) ?>
                    <form method="post" onsubmit="return confirm('Hapus foto ini dari profil <?= e((string) $f['name']) ?>?')">
                        <?= csrf_field() ?><input type="hidden" name="foto_id" value="<?= (int) $f['id'] ?>">
                        <button>Hapus</button>
                    </form>
                </figcaption>
            </figure>
        <?php endforeach; ?>
    </div>
</div>
</body>
</html>
