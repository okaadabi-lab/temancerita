<?php
/**
 * Admin - Tinjau contoh suara talent (11 Des 2026).
 *
 * Rekaman baru tidak tampil ke customer sampai disetujui di sini. Tolak
 * rekaman yang menyebut nomor kontak, akun media sosial, ajakan bertransaksi
 * atau bertemu di luar TemanCerita, isi tidak pantas, atau bukan suara
 * talent sendiri. Alasan penolakan dikirim ke talent.
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin.php';
require_once __DIR__ . '/../includes/contoh-suara.php';

$pdo = temancerita_db();
require_admin_login();
cs_siap($pdo);
$saya = admin_nama_aktif();

/* Putar rekaman (termasuk yang menunggu) hanya untuk admin yang masuk. */
if (isset($_GET['putar'])) {
    $st = $pdo->prepare("SELECT * FROM contoh_suara WHERE id = ? AND berkas IS NOT NULL");
    $st->execute([(int) $_GET['putar']]);
    $r = $st->fetch(PDO::FETCH_ASSOC);
    if (!$r) {
        http_response_code(404);
        exit;
    }
    cs_kirim_berkas($r);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $h = cs_tinjau($pdo, (int) ($_POST['id'] ?? 0), (string) ($_POST['aksi'] ?? ''), $saya, (string) ($_POST['alasan'] ?? ''), (string) ($_POST['catatan'] ?? ''));
    flash_set($h['ok'] ? 'success' : 'error', $h['ok'] ? (($_POST['aksi'] ?? '') === 'setujui' ? 'Disetujui. Contoh suara sudah tampil di profil talent.' : 'Ditolak. Talent sudah diberi tahu alasannya.') : (string) $h['pesan']);
    redirect('contoh-suara.php' . (($_POST['kembali'] ?? '') === 'riwayat' ? '?lihat=riwayat' : ''));
}

$flash = flash_get();
$lihat = ($_GET['lihat'] ?? '') === 'riwayat' ? 'riwayat' : 'antre';
$daftar = $pdo->query(
    $lihat === 'antre'
        ? "SELECT c.*, t.name AS talent_nama, t.photo_path FROM contoh_suara c JOIN talents t ON t.id = c.talent_id WHERE c.status = 'menunggu' ORDER BY c.id ASC LIMIT 100"
        : "SELECT c.*, t.name AS talent_nama, t.photo_path FROM contoh_suara c JOIN talents t ON t.id = c.talent_id WHERE c.status <> 'menunggu' ORDER BY c.id DESC LIMIT 200"
)->fetchAll(PDO::FETCH_ASSOC);
$label = ['menunggu' => 'Menunggu', 'disetujui' => 'Tampil di profil', 'ditolak' => 'Ditolak', 'diganti' => 'Diganti versi baru', 'ditarik' => 'Ditarik talent'];
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><meta name="robots" content="noindex">
<title>Contoh suara | Admin TemanCerita</title>
<link rel="stylesheet" href="../assets/css/style.css?v=<?= (int) @filemtime(__DIR__ . '/../assets/css/style.css') ?>">
<style>
body{margin:0;background:#F5F7FC;}
.wrap{max-width:1100px;margin:0 auto;padding:26px 20px 70px;}
h1{margin:0 0 4px;font-size:25px;color:#0F2D8A;}
.kecil{color:#6B7280;font-size:12.5px;line-height:1.6;}
.kartu{background:#fff;border:1px solid #E5E9F5;border-radius:14px;padding:16px 18px;margin:12px 0;}
.alert{padding:12px 16px;border-radius:12px;margin:16px 0;font-size:14px;}
.alert-success{background:#DCE8FF;color:#10306F;}.alert-error{background:#FBD5D5;color:#8A1C1C;}
.tab{display:flex;gap:8px;flex-wrap:wrap;margin:14px 0;}
.tab a{padding:7px 14px;border-radius:999px;background:#fff;border:1px solid #E5E9F5;color:#33415C;text-decoration:none;font-size:13px;font-weight:600;}
.tab a.aktif{background:#0F2D8A;color:#fff;border-color:#0F2D8A;}
.baris{display:grid;grid-template-columns:1.1fr 1.4fr 1.6fr;gap:16px;align-items:start;}
@media(max-width:860px){.baris{grid-template-columns:1fr;}}
select,input[type=text]{width:100%;box-sizing:border-box;padding:8px 10px;border:1px solid #D5DCEA;border-radius:10px;font:inherit;font-size:13.5px;margin:4px 0;}
.lencana{display:inline-block;font-size:11.5px;font-weight:700;padding:3px 9px;border-radius:999px;background:#EEF1F8;color:#33415C;}
.lencana.disetujui{background:#DCFCE7;color:#166534;}.lencana.ditolak{background:#FDE2E2;color:#9B1C1C;}
.aturan{background:#FFF8E6;border:1px solid #F5D78E;border-radius:12px;padding:10px 14px;font-size:13px;color:#5C4400;margin:12px 0;}
audio{width:100%;}
</style>
</head>
<body>
<?php $navAktif = 'contohsuara'; require __DIR__ . '/../includes/admin-nav.php'; ?>
<div class="wrap">
<h1>Contoh suara talent</h1>
<div class="kecil">Rekaman perkenalan 15-30 detik dari aplikasi, maksimal 3 per talent. Belum tampil ke customer sampai disetujui. Rekaman yang sudah disetujui tetap tampil sampai ditarik talent.</div>
<?php if ($flash): ?><div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div><?php endif; ?>
<div class="aturan"><b>Tolak kalau ada:</b> nomor HP/WhatsApp atau kontak pribadi, akun media sosial, ajakan bertransaksi atau bertemu di luar TemanCerita, isi tidak pantas/seksual, atau bukan suara talent sendiri. Dengarkan sampai habis sebelum menyetujui.</div>
<div class="tab">
    <a href="contoh-suara.php" class="<?= $lihat === 'antre' ? 'aktif' : '' ?>">Menunggu (<?= cs_jumlah_menunggu($pdo) ?>)</a>
    <a href="?lihat=riwayat" class="<?= $lihat === 'riwayat' ? 'aktif' : '' ?>">Riwayat</a>
</div>
<?php foreach ($daftar as $r): ?>
    <div class="kartu baris">
        <div>
            <b><?= e($r['talent_nama']) ?></b> <span class="kecil">#<?= (int) $r['talent_id'] ?></span>
            <div class="kecil">Rekaman #<?= (int) $r['id'] ?> · <?= (int) $r['durasi'] ?> detik · dikirim <?= e(date('j M H:i', strtotime((string) $r['dibuat_pada']))) ?></div>
            <span class="lencana <?= e($r['status']) ?>"><?= e($label[$r['status']] ?? $r['status']) ?></span>
            <?php if ($r['ditinjau_oleh']): ?><div class="kecil">oleh <?= e($r['ditinjau_oleh']) ?>, <?= e(date('j M H:i', strtotime((string) $r['ditinjau_pada']))) ?></div><?php endif; ?>
            <?php if ($r['alasan']): ?><div class="kecil">Alasan: <?= e(CONTOH_SUARA_ALASAN[$r['alasan']] ?? $r['alasan']) ?><?= $r['catatan'] ? ' · ' . e($r['catatan']) : '' ?></div><?php endif; ?>
        </div>
        <div>
            <?php if (!empty($r['berkas'])): ?>
                <audio controls preload="none" src="contoh-suara.php?putar=<?= (int) $r['id'] ?>"></audio>
            <?php else: ?>
                <div class="kecil">Berkas sudah dihapus.</div>
            <?php endif; ?>
        </div>
        <div>
            <?php if ($r['status'] === 'menunggu'): ?>
                <form method="post" style="display:inline">
                    <?= csrf_field() ?>
                    <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                    <input type="hidden" name="aksi" value="setujui">
                    <button type="submit" class="btn btn-primary" style="font-size:13px;padding:8px 14px">Setujui</button>
                </form>
                <form method="post" style="margin-top:8px">
                    <?= csrf_field() ?>
                    <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                    <input type="hidden" name="aksi" value="tolak">
                    <select name="alasan" required>
                        <option value="">Pilih alasan penolakan</option>
                        <?php foreach (CONTOH_SUARA_ALASAN as $k => $v): ?><option value="<?= e($k) ?>"><?= e($v) ?></option><?php endforeach; ?>
                    </select>
                    <input type="text" name="catatan" maxlength="255" placeholder="Catatan untuk talent (wajib kalau alasan lain)">
                    <button type="submit" class="btn btn-outline" style="font-size:13px;padding:7px 14px;border-color:#B3261E;color:#B3261E">Tolak</button>
                </form>
            <?php endif; ?>
        </div>
    </div>
<?php endforeach; ?>
<?php if (!$daftar): ?><div class="kartu kecil"><?= $lihat === 'antre' ? 'Tidak ada rekaman yang menunggu.' : 'Belum ada riwayat.' ?></div><?php endif; ?>
</div>
</body>
</html>
