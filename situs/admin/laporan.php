<?php
/**
 * Admin - Antrean laporan pengguna (Trust & Safety, 10 Des 2026).
 *
 * Setiap kasus punya nomor (TC-K0001), PIC, status, dan jejak audit. Isi
 * percakapan tidak ditampilkan otomatis: admin menekan "Buka percakapan"
 * dan wajib menulis alasannya, lalu pembukaan itu tercatat di audit.
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin.php';
require_once __DIR__ . '/../includes/laporan.php';

$pdo = temancerita_db();
require_admin_login();
laporan_siap($pdo);
$saya = admin_nama_aktif();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $id = (int) ($_POST['id'] ?? 0);
    $aksi = (string) ($_POST['aksi'] ?? '');
    $catatan = trim((string) ($_POST['catatan'] ?? ''));
    $kini = date('Y-m-d H:i:s');
    if ($id > 0) {
        if ($aksi === 'ambil') {
            $pdo->prepare("UPDATE laporan_kasus SET pic = ?, status = IF(status = 'baru', 'ditangani', status), updated_at = ? WHERE id = ?")->execute([$saya, $kini, $id]);
            laporan_audit($pdo, $id, $saya, 'ambil', 'Menjadi PIC');
        } elseif ($aksi === 'status' && isset(LAPORAN_STATUS[$_POST['status'] ?? ''])) {
            if (in_array($_POST['status'], ['selesai', 'ditolak'], true) && $catatan === '') {
                flash_set('error', 'Tulis catatan keputusan sebelum menutup kasus.');
                redirect('laporan.php?id=' . $id);
            }
            $pdo->prepare('UPDATE laporan_kasus SET status = ?, pic = COALESCE(pic, ?), updated_at = ? WHERE id = ?')->execute([$_POST['status'], $saya, $kini, $id]);
            laporan_audit($pdo, $id, $saya, 'status_' . $_POST['status'], $catatan);
        } elseif ($aksi === 'catatan' && $catatan !== '') {
            laporan_audit($pdo, $id, $saya, 'catatan', $catatan);
            $pdo->prepare('UPDATE laporan_kasus SET updated_at = ? WHERE id = ?')->execute([$kini, $id]);
        } elseif ($aksi === 'buka_chat') {
            if (mb_strlen($catatan) < 10) {
                flash_set('error', 'Tulis alasan membuka percakapan (minimal 10 karakter).');
                redirect('laporan.php?id=' . $id);
            }
            laporan_audit($pdo, $id, $saya, 'buka_percakapan', $catatan);
            redirect('laporan.php?id=' . $id . '&chat=1');
        }
        flash_set('success', 'Tersimpan.');
    }
    redirect('laporan.php?id=' . $id);
}

$flash = flash_get();
$filter = (string) ($_GET['status'] ?? 'terbuka');
$id = (int) ($_GET['id'] ?? 0);

function lap_nama(PDO $pdo, string $peran, int $id): string
{
    $st = $pdo->prepare('SELECT name FROM ' . ($peran === 'talent' ? 'talents' : 'customers') . ' WHERE id = ?');
    $st->execute([$id]);
    return (string) ($st->fetchColumn() ?: ('#' . $id));
}

$kasus = null;
$audit = [];
$chat = [];
$riwayatTerlapor = 0;
if ($id > 0) {
    $st = $pdo->prepare('SELECT * FROM laporan_kasus WHERE id = ?');
    $st->execute([$id]);
    $kasus = $st->fetch(PDO::FETCH_ASSOC) ?: null;
    if ($kasus) {
        $st = $pdo->prepare('SELECT * FROM laporan_audit WHERE kasus_id = ? ORDER BY id DESC');
        $st->execute([$id]);
        $audit = $st->fetchAll(PDO::FETCH_ASSOC);
        $st = $pdo->prepare('SELECT COUNT(*) FROM laporan_kasus WHERE terlapor_peran = ? AND terlapor_id = ?');
        $st->execute([$kasus['terlapor_peran'], $kasus['terlapor_id']]);
        $riwayatTerlapor = (int) $st->fetchColumn();
        /* Isi chat hanya kalau baru saja dibuka dengan alasan tercatat. */
        $bolehChat = !empty($_GET['chat']) && $audit && $audit[0]['aksi'] === 'buka_percakapan' && $audit[0]['admin'] === $saya
            && strtotime($audit[0]['created_at']) > time() - 900;
        if ($bolehChat && $kasus['order_id']) {
            try {
                $st = $pdo->prepare('SELECT id, pengirim, jenis, teks, created_at FROM chat_pesan WHERE order_id = ? ORDER BY id DESC LIMIT 150');
                $st->execute([(int) $kasus['order_id']]);
                $chat = array_reverse($st->fetchAll(PDO::FETCH_ASSOC));
            } catch (Throwable $e) {
                $chat = [];
            }
        }
    }
}

$where = $filter === 'semua' ? '1=1' : ($filter === 'terbuka' ? "status IN ('baru','ditangani')" : 'status = ' . $pdo->quote($filter));
$daftar = $pdo->query("SELECT * FROM laporan_kasus WHERE $where ORDER BY (status = 'baru') DESC, id DESC LIMIT 200")->fetchAll(PDO::FETCH_ASSOC);
$hitung = $pdo->query("SELECT status, COUNT(*) n FROM laporan_kasus GROUP BY status")->fetchAll(PDO::FETCH_KEY_PAIR);
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><meta name="robots" content="noindex">
<title>Laporan | Admin TemanCerita</title>
<link rel="stylesheet" href="../assets/css/style.css?v=<?= (int) @filemtime(__DIR__ . '/../assets/css/style.css') ?>">
<style>
body{margin:0;background:#F5F7FC;}
.wrap{max-width:1100px;margin:0 auto;padding:26px 20px 70px;}
h1{margin:0 0 4px;font-size:25px;color:#0F2D8A;}
.kecil{color:#6B7280;font-size:12.5px;line-height:1.6;}
.kartu{background:#fff;border:1px solid #E5E9F5;border-radius:14px;padding:18px 20px;margin:14px 0;}
.alert{padding:12px 16px;border-radius:12px;margin:16px 0;font-size:14px;}
.alert-success{background:#DCE8FF;color:#10306F;}.alert-error{background:#FBD5D5;color:#8A1C1C;}
table{width:100%;border-collapse:collapse;font-size:13.5px;}
th,td{text-align:left;padding:9px 8px;border-bottom:1px solid #EEF1F8;vertical-align:top;}
th{font-size:12px;color:#6B7280;font-weight:600;}
.lencana{display:inline-block;font-size:11.5px;font-weight:700;padding:3px 9px;border-radius:999px;background:#EEF1F8;color:#33415C;}
.lencana.baru{background:#FDE2E2;color:#9B1C1C;}.lencana.ditangani{background:#FEF3C7;color:#8A5A00;}.lencana.selesai{background:#DCFCE7;color:#166534;}
.tab{display:flex;gap:8px;flex-wrap:wrap;margin:14px 0;}
.tab a{padding:7px 14px;border-radius:999px;background:#fff;border:1px solid #E5E9F5;color:#33415C;text-decoration:none;font-size:13px;font-weight:600;}
.tab a.aktif{background:#0F2D8A;color:#fff;border-color:#0F2D8A;}
textarea,select{width:100%;box-sizing:border-box;padding:9px 11px;border:1px solid #D5DCEA;border-radius:10px;font:inherit;font-size:14px;}
.grid{display:grid;grid-template-columns:1fr 1fr;gap:14px;}
@media(max-width:800px){.grid{grid-template-columns:1fr;}}
.chat p{margin:4px 0;font-size:13.5px;}
.chat b{color:#0F2D8A;}
</style>
</head>
<body>
<?php $navAktif = 'laporan'; require __DIR__ . '/../includes/admin-nav.php'; ?>
<div class="wrap">
<h1>Laporan pengguna</h1>
<div class="kecil">Laporan dari chat, telepon, dan profil di aplikasi. Ambil kasus untuk menjadi PIC, tutup dengan catatan keputusan.</div>
<?php if ($flash): ?><div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div><?php endif; ?>

<?php if ($kasus): ?>
    <p><a href="laporan.php">&larr; Semua laporan</a></p>
    <div class="kartu">
        <h2 style="margin:0 0 6px;color:#0F2D8A"><?= e(laporan_kode((int) $kasus['id'])) ?> <span class="lencana <?= e($kasus['status']) ?>"><?= e(LAPORAN_STATUS[$kasus['status']] ?? $kasus['status']) ?></span></h2>
        <div class="grid">
            <div>
                <p><b>Alasan:</b> <?= e(LAPORAN_ALASAN[$kasus['alasan']] ?? $kasus['alasan']) ?></p>
                <p><b>Pelapor:</b> <?= e($kasus['pelapor_peran']) ?> · <?= e(lap_nama($pdo, $kasus['pelapor_peran'], (int) $kasus['pelapor_id'])) ?> (#<?= (int) $kasus['pelapor_id'] ?>)</p>
                <p><b>Terlapor:</b> <?= e($kasus['terlapor_peran']) ?> · <?= e(lap_nama($pdo, $kasus['terlapor_peran'], (int) $kasus['terlapor_id'])) ?> (#<?= (int) $kasus['terlapor_id'] ?>) · dilaporkan <?= $riwayatTerlapor ?>x total</p>
                <p><b>Sumber:</b> <?= e($kasus['sumber']) ?><?= $kasus['order_id'] ? ' · order #' . (int) $kasus['order_id'] : '' ?></p>
                <p><b>PIC:</b> <?= e($kasus['pic'] ?: 'belum ada') ?> · dibuat <?= e($kasus['created_at']) ?></p>
                <?php if (trim((string) $kasus['keterangan']) !== ''): ?><p><b>Keterangan pelapor:</b><br><?= nl2br(e($kasus['keterangan'])) ?></p><?php endif; ?>
            </div>
            <div>
                <?php if ($kasus['pic'] !== $saya): ?>
                <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $kasus['id'] ?>"><input type="hidden" name="aksi" value="ambil"><button class="btn btn-primary" type="submit">Ambil kasus (jadi PIC)</button></form>
                <?php endif; ?>
                <form method="post" style="margin-top:12px"><?= csrf_field() ?>
                    <input type="hidden" name="id" value="<?= (int) $kasus['id'] ?>"><input type="hidden" name="aksi" value="status">
                    <select name="status"><?php foreach (LAPORAN_STATUS as $k => $l): ?><option value="<?= e($k) ?>" <?= $k === $kasus['status'] ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
                    <textarea name="catatan" rows="3" placeholder="Catatan keputusan / tindakan (wajib saat Selesai/Ditolak)" style="margin-top:8px"></textarea>
                    <button class="btn btn-outline" type="submit" style="margin-top:8px">Simpan status</button>
                </form>
                <?php if ($kasus['order_id']): ?>
                <form method="post" style="margin-top:12px"><?= csrf_field() ?>
                    <input type="hidden" name="id" value="<?= (int) $kasus['id'] ?>"><input type="hidden" name="aksi" value="buka_chat">
                    <textarea name="catatan" rows="2" placeholder="Alasan membuka isi percakapan (tercatat di audit)"></textarea>
                    <button class="btn btn-outline" type="submit" style="margin-top:8px">Buka percakapan</button>
                </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <?php if ($chat): ?>
    <div class="kartu chat">
        <h3 style="margin-top:0">Percakapan order #<?= (int) $kasus['order_id'] ?> <span class="kecil">(akses tercatat atas nama <?= e($saya) ?>)</span></h3>
        <?php foreach ($chat as $c): ?>
            <p><span class="kecil"><?= e(substr($c['created_at'], 5, 11)) ?></span> <b><?= e($c['pengirim']) ?>:</b> <?php if (($c['jenis'] ?? 'teks') === 'suara'): ?><i>[pesan suara]</i><?php elseif (($c['jenis'] ?? '') === 'gambar'): ?><br><a href="gambar-chat.php?k=<?= (int) $kasus['id'] ?>&amp;p=<?= (int) $c['id'] ?>" target="_blank" rel="noopener"><img src="gambar-chat.php?k=<?= (int) $kasus['id'] ?>&amp;p=<?= (int) $c['id'] ?>" alt="Gambar dari chat" style="max-width:220px;max-height:220px;border-radius:8px;margin-top:4px"></a><?php else: ?><?= e($c['teks']) ?><?php endif; ?></p>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
    <div class="kartu">
        <h3 style="margin-top:0">Jejak audit</h3>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $kasus['id'] ?>"><input type="hidden" name="aksi" value="catatan">
            <textarea name="catatan" rows="2" placeholder="Tambah catatan (misal: sudah menghubungi talent via WA)"></textarea>
            <button class="btn btn-outline" type="submit" style="margin-top:8px">Tambah catatan</button>
        </form>
        <table style="margin-top:12px"><tr><th>Waktu</th><th>Oleh</th><th>Aksi</th><th>Catatan</th></tr>
        <?php foreach ($audit as $a): ?><tr><td><?= e($a['created_at']) ?></td><td><?= e($a['admin']) ?></td><td><?= e($a['aksi']) ?></td><td><?= nl2br(e($a['catatan'])) ?></td></tr><?php endforeach; ?>
        <?php if (!$audit): ?><tr><td colspan="4" class="kecil">Belum ada tindakan.</td></tr><?php endif; ?>
        </table>
    </div>
<?php else: ?>
    <div class="tab">
        <?php foreach (['terbuka' => 'Terbuka (' . (($hitung['baru'] ?? 0) + ($hitung['ditangani'] ?? 0)) . ')', 'selesai' => 'Selesai', 'ditolak' => 'Ditolak', 'semua' => 'Semua'] as $k => $l): ?>
            <a href="?status=<?= e($k) ?>" class="<?= $filter === $k ? 'aktif' : '' ?>"><?= e($l) ?></a>
        <?php endforeach; ?>
    </div>
    <div class="kartu" style="padding:6px 10px">
        <table>
            <tr><th>Kasus</th><th>Alasan</th><th>Terlapor</th><th>Sumber</th><th>Status</th><th>PIC</th><th>Masuk</th></tr>
            <?php foreach ($daftar as $k): ?>
            <tr onclick="location='?id=<?= (int) $k['id'] ?>'" style="cursor:pointer">
                <td><a href="?id=<?= (int) $k['id'] ?>"><b><?= e(laporan_kode((int) $k['id'])) ?></b></a></td>
                <td><?= e(LAPORAN_ALASAN[$k['alasan']] ?? $k['alasan']) ?></td>
                <td><?= e($k['terlapor_peran']) ?> · <?= e(lap_nama($pdo, $k['terlapor_peran'], (int) $k['terlapor_id'])) ?></td>
                <td><?= e($k['sumber']) ?><?= $k['order_id'] ? ' #' . (int) $k['order_id'] : '' ?></td>
                <td><span class="lencana <?= e($k['status']) ?>"><?= e(LAPORAN_STATUS[$k['status']] ?? $k['status']) ?></span></td>
                <td><?= e($k['pic'] ?: '-') ?></td>
                <td class="kecil"><?= e($k['created_at']) ?></td>
            </tr>
            <?php endforeach; ?>
            <?php if (!$daftar): ?><tr><td colspan="7" class="kecil">Tidak ada laporan.</td></tr><?php endif; ?>
        </table>
    </div>
<?php endif; ?>
</div>
</body>
</html>
