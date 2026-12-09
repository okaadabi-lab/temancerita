<?php
/**
 * Admin - Penarikan saldo talent.
 *
 * Talent mengajukan lewat dashboard, admin mentransfer secara manual, lalu
 * menandainya di sini. Yang ditolak saldonya kembali tersedia untuk talent.
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin.php';
require_once __DIR__ . '/../includes/saldo.php';
require_once __DIR__ . '/../includes/security.php';

$pdo = temancerita_db();
require_admin_login();
require_admin_uang();

$saring = (string) ($_GET['saring'] ?? 'menunggu');
if (!in_array($saring, ['menunggu', 'dibayar', 'ditolak', 'semua'], true)) {
    $saring = 'menunggu';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'buka_kunci_rekening') {
    /* Membuka kunci rekening berarti uang talent bisa diarahkan ke rekening
       lain, jadi hanya pemilik yang boleh, dan alasannya wajib. */
    csrf_require();
    $talentIdRek = (int) ($_POST['talent_id'] ?? 0);
    if (!admin_adalah_pemilik()) {
        flash_set('error', 'Hanya pemilik yang bisa membuka kunci rekening talent.');
    } else {
        $admin = admin_nama_aktif();
        $hasil = rekening_buka_kunci($pdo, $talentIdRek, $admin, (string) ($_POST['alasan'] ?? ''));
        if ($hasil['ok']) {
            security_log($pdo, 'admin_buka_kunci_rekening', $admin, 'talent #' . $talentIdRek . ': ' . mb_substr(trim((string) ($_POST['alasan'] ?? '')), 0, 150));
            flash_set('success', 'Kunci rekening talent #' . $talentIdRek . ' dibuka. Talent sekarang bisa menyimpan rekening baru dari dashboard-nya.');
        } else {
            flash_set('error', (string) $hasil['error']);
        }
    }
    redirect('penarikan.php?saring=' . urlencode($saring) . '#rekening');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $id = (int) ($_POST['id'] ?? 0);
    $status = (string) ($_POST['status'] ?? '');
    $catatan = (string) ($_POST['catatan'] ?? '');
    $admin = admin_nama_aktif();
    $hasil = saldo_proses($pdo, $id, $status, $catatan, $admin);
    if ($hasil['ok']) {
        security_log($pdo, 'admin_penarikan', $admin, 'penarikan #' . $id . ' ' . $status);
        flash_set('success', $status === 'dibayar' ? 'Penarikan #' . $id . ' ditandai sudah dibayar.' : 'Penarikan #' . $id . ' ditolak, saldonya kembali ke talent.');
    } else {
        flash_set('error', (string) $hasil['error']);
    }
    redirect('penarikan.php?saring=' . urlencode($saring));
}

$flash = flash_get();

$where = $saring === 'semua' ? '' : 'WHERE p.status = ' . $pdo->quote($saring);
$daftar = $pdo->query(
    "SELECT p.*, t.name, t.email, t.phone, t.photo_path
       FROM penarikan p JOIN talents t ON t.id = p.talent_id
       $where
      ORDER BY (p.status = 'menunggu') DESC, p.id DESC LIMIT 300"
)->fetchAll(PDO::FETCH_ASSOC);

$cariRek = trim((string) ($_GET['cari'] ?? ''));
$sqlRek = "SELECT id, name, phone, photo_path, payout_metode, payout_nomor, payout_nama, payout_dikunci_pada
             FROM talents WHERE payout_dikunci_pada IS NOT NULL";
$argRek = [];
if ($cariRek !== '') {
    $sqlRek .= ' AND (name LIKE ? OR payout_nomor LIKE ? OR payout_nama LIKE ?)';
    $pola = '%' . $cariRek . '%';
    $argRek = [$pola, $pola, $pola];
}
$stRek = $pdo->prepare($sqlRek . ' ORDER BY payout_dikunci_pada DESC LIMIT 100');
$stRek->execute($argRek);
$daftarRekening = $stRek->fetchAll(PDO::FETCH_ASSOC);
$jumlahRekening = (int) $pdo->query('SELECT COUNT(*) FROM talents WHERE payout_dikunci_pada IS NOT NULL')->fetchColumn();
$jejakRekening = $pdo->query(
    'SELECT r.*, t.name FROM rekening_riwayat r JOIN talents t ON t.id = r.talent_id ORDER BY r.id DESC LIMIT 15'
)->fetchAll(PDO::FETCH_ASSOC);
$bisaBukaKunci = admin_adalah_pemilik();

$angka = $pdo->query(
    "SELECT
        SUM(status = 'menunggu') AS menunggu,
        COALESCE(SUM(CASE WHEN status = 'menunggu' THEN jumlah ELSE 0 END), 0) AS nilai_menunggu,
        SUM(status = 'dibayar') AS dibayar,
        COALESCE(SUM(CASE WHEN status = 'dibayar' THEN jumlah ELSE 0 END), 0) AS nilai_dibayar,
        COALESCE(SUM(CASE WHEN status = 'dibayar' AND diproses_pada >= DATE_FORMAT(NOW(), '%Y-%m-01') THEN jumlah ELSE 0 END), 0) AS nilai_bulan_ini
     FROM penarikan"
)->fetch(PDO::FETCH_ASSOC) ?: [];

/**
 * Rincian saldo talent untuk baris penarikan yang menunggu. Supaya waktu
 * menekan Sudah dibayar kamu bisa melihat sendiri bahwa jumlahnya berasal
 * dari bagian talent yang sudah dipotong, bukan dari harga sesi kotor.
 * Disimpan per talent supaya talent yang sama tidak dihitung dua kali.
 */
function pn_saldo(PDO $pdo, int $talentId): array
{
    static $cache = [];
    if (!isset($cache[$talentId])) {
        $cache[$talentId] = saldo_talent($pdo, $talentId);
    }
    return $cache[$talentId];
}

function pn_wa(array $r, string $status): string
{
    $nomor = normalize_id_phone((string) ($r['phone'] ?? ''));
    if ($nomor === null) {
        return '';
    }
    $nama = explode(' ', trim((string) $r['name']))[0] ?: 'kak';
    $pesan = $status === 'dibayar'
        ? 'Halo ' . $nama . ', penarikan saldo ' . format_rupiah((int) $r['jumlah']) . ' sudah kami transfer ke ' . $r['metode'] . ' ' . $r['nomor'] . '. Cek ya, terima kasih sudah jadi bagian TemanCerita.'
        : 'Halo ' . $nama . ', ini dari tim TemanCerita soal pengajuan penarikan saldo ' . format_rupiah((int) $r['jumlah']) . ' kamu.';

    return 'https://wa.me/' . $nomor . '?text=' . rawurlencode($pesan);
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><meta name="robots" content="noindex">
<title>Penarikan Saldo | Admin TemanCerita</title>
<link rel="stylesheet" href="../assets/css/style.css?v=<?= (int) @filemtime(__DIR__ . '/../assets/css/style.css') ?>">
<style>
body{margin:0;}
body{background:#F5F7FC;}
.wrap{max-width:1100px;margin:0 auto;padding:26px 20px 70px;}
.judul{display:flex;flex-wrap:wrap;gap:12px;align-items:center;justify-content:space-between;margin-bottom:20px;}
.judul h1{margin:0;font-size:25px;color:#0F2D8A;}
.kecil{color:#6B7280;font-size:12.5px;}
.kartu{background:#fff;border:1px solid #E5E9F5;border-radius:14px;padding:20px 22px;margin-bottom:16px;}
.alert{padding:12px 16px;border-radius:12px;margin-bottom:16px;font-size:14px;}
.alert-success{background:#D3F2DD;color:#12633A;}.alert-error{background:#FBD5D5;color:#8A1C1C;}
.angka{display:grid;gap:12px;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));margin-bottom:16px;}
.angka div{background:#fff;border:1px solid #E5E9F5;border-radius:14px;padding:16px 18px;}
.angka b{display:block;font-size:22px;color:#0F2D8A;}
.angka.oranye b{color:#9A5B00;}
.angka span{font-size:12.5px;color:#6B7280;}
.saring{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:14px;}
.saring a{font-size:13px;padding:7px 13px;border-radius:999px;border:1px solid #D5DCEA;color:#33415C;text-decoration:none;background:#fff;}
.saring a.aktif{background:#0F2D8A;border-color:#0F2D8A;color:#fff;}
table{width:100%;border-collapse:collapse;font-size:13.5px;}
td,th{padding:10px 8px;border-bottom:1px solid #EEF1F8;text-align:left;vertical-align:top;}
th{font-size:12px;text-transform:uppercase;letter-spacing:.4px;color:#6B7280;}
.tanda{display:inline-block;font-size:11.5px;padding:3px 9px;border-radius:999px;background:#EEF2FB;color:#33415C;white-space:nowrap;}
.tanda.hijau{background:#D3F2DD;color:#12633A;}.tanda.kuning{background:#FCEBCF;color:#9A5B00;}.tanda.merah{background:#FBD5D5;color:#8A1C1C;}
.tujuan{font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:13px;}
.tombol-kecil{font-size:12px;padding:5px 10px;border-radius:8px;border:1px solid #D5DCEA;background:#fff;color:#33415C;cursor:pointer;font-family:inherit;text-decoration:none;display:inline-block;}
.tombol-hijau{font-size:12px;padding:6px 11px;border-radius:8px;border:1px solid #12633A;background:#12633A;color:#fff;cursor:pointer;font-family:inherit;font-weight:600;}
.tombol-merah{font-size:12px;padding:5px 10px;border-radius:8px;border:1px solid #E0837C;background:#fff;color:#8A1C1C;cursor:pointer;font-family:inherit;}
input[type=text]{padding:6px 9px;border:1px solid #D5DCEA;border-radius:8px;font-size:13px;font-family:inherit;width:100%;box-sizing:border-box;}
.baris-menunggu{background:#FFFBF3;}
</style>
</head>
<body>
<?php $navAktif = 'penarikan'; require __DIR__ . '/../includes/admin-nav.php'; ?>
<div class="wrap">
    <div class="judul">
        <div>
            <h1>Penarikan saldo</h1>
            <div class="kecil">Transfer manual dari rekening TemanCerita, lalu tandai di sini. Minimal penarikan <?= e(format_rupiah(SALDO_MIN_TARIK)) ?>.</div>
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap">
            <a class="btn btn-outline" href="level.php">Level Bagi Hasil</a>
        </div>
    </div>

    <?php if ($flash): ?><div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div><?php endif; ?>

    <div class="angka">
        <div class="<?= (int) ($angka['menunggu'] ?? 0) > 0 ? 'oranye' : '' ?>"><b><?= (int) ($angka['menunggu'] ?? 0) ?></b><span>Menunggu konfirmasi · <?= e(format_rupiah((int) ($angka['nilai_menunggu'] ?? 0))) ?></span></div>
        <div><b><?= e(format_rupiah((int) ($angka['nilai_bulan_ini'] ?? 0))) ?></b><span>Dibayar bulan ini</span></div>
        <div><b><?= e(format_rupiah((int) ($angka['nilai_dibayar'] ?? 0))) ?></b><span>Total dibayar, <?= (int) ($angka['dibayar'] ?? 0) ?> penarikan</span></div>
    </div>

    <div class="kartu">
        <div class="saring">
            <?php foreach (['menunggu' => 'Menunggu', 'dibayar' => 'Sudah dibayar', 'ditolak' => 'Ditolak', 'semua' => 'Semua'] as $k => $label): ?>
                <a class="<?= $saring === $k ? 'aktif' : '' ?>" href="penarikan.php?saring=<?= e($k) ?>"><?= e($label) ?></a>
            <?php endforeach; ?>
        </div>

        <?php if (!$daftar): ?>
            <p class="kecil">Tidak ada penarikan di saringan ini.</p>
        <?php else: ?>
        <div style="overflow-x:auto">
        <table>
            <thead><tr><th>#</th><th>Talent</th><th>Jumlah</th><th>Tujuan</th><th>Diajukan</th><th>Status</th><th style="width:260px">Tindakan</th></tr></thead>
            <tbody>
            <?php foreach ($daftar as $r): ?>
                <tr class="<?= $r['status'] === 'menunggu' ? 'baris-menunggu' : '' ?>">
                    <td class="kecil">#<?= (int) $r['id'] ?></td>
                    <td>
                        <div style="display:flex;gap:10px;align-items:center">
                            <?= foto_talent($r, 36, '../') ?>
                            <div><b><?= e($r['name']) ?></b><br><span class="kecil"><?= e($r['phone']) ?></span></div>
                        </div>
                    </td>
                    <td><b><?= e(format_rupiah((int) $r['jumlah'])) ?></b>
                        <?php if ($r['status'] === 'menunggu'): $sl = pn_saldo($pdo, (int) $r['talent_id']); ?>
                            <div class="kecil" style="margin-top:4px;line-height:1.55" title="Saldo dihitung dari order selesai, sudah dipotong bagian platform per order">
                                omzet <?= e(format_rupiah((int) $sl['omzet'])) ?> &minus; platform <?= e(format_rupiah((int) $sl['potongan'])) ?><br>
                                = bagian talent <?= e(format_rupiah((int) $sl['diperoleh'])) ?><?php if ((int) $sl['dibayar'] > 0): ?>, sudah ditarik <?= e(format_rupiah((int) $sl['dibayar'])) ?><?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </td>
                    <td><div><?= e($r['metode']) ?></div><div class="tujuan"><?= e($r['nomor']) ?></div><div class="kecil">a.n. <?= e($r['atas_nama']) ?></div></td>
                    <td class="kecil"><?= e(date('j M Y H:i', strtotime((string) $r['created_at']))) ?></td>
                    <td>
                        <span class="tanda <?= $r['status'] === 'dibayar' ? 'hijau' : ($r['status'] === 'menunggu' ? 'kuning' : 'merah') ?>"><?= e(saldo_status_label((string) $r['status'])) ?></span>
                        <?php if ($r['diproses_pada']): ?><div class="kecil" style="margin-top:4px"><?= e(date('j M H:i', strtotime((string) $r['diproses_pada']))) ?> · <?= e((string) $r['diproses_oleh']) ?></div><?php endif; ?>
                        <?php if (!empty($r['catatan_admin'])): ?><div class="kecil" style="margin-top:2px"><?= e($r['catatan_admin']) ?></div><?php endif; ?>
                    </td>
                    <td>
                        <?php if ($r['status'] === 'menunggu'): ?>
                            <form method="post" style="display:flex;flex-direction:column;gap:6px">
                                <?= csrf_field() ?>
                                <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                                <input type="text" name="catatan" placeholder="Catatan, opsional (misalnya nomor referensi transfer)">
                                <div style="display:flex;gap:6px;flex-wrap:wrap">
                                    <button type="submit" name="status" value="dibayar" class="tombol-hijau" onclick="return confirm('Sudah transfer <?= e(format_rupiah((int) $r['jumlah'])) ?> ke <?= e($r['metode'] . ' ' . $r['nomor']) ?>? Tandai dibayar.')">Sudah dibayar</button>
                                    <button type="submit" name="status" value="ditolak" class="tombol-merah" onclick="return confirm('Tolak penarikan ini? Saldonya kembali ke talent. Tulis alasannya di kotak catatan supaya talent tahu.')">Tolak</button>
                                    <?php $wa = pn_wa($r, 'menunggu'); if ($wa !== ''): ?><a class="tombol-kecil" href="<?= e($wa) ?>" target="_blank" rel="noopener">Chat</a><?php endif; ?>
                                </div>
                            </form>
                        <?php else: ?>
                            <?php $wa = pn_wa($r, (string) $r['status']); if ($wa !== '' && $r['status'] === 'dibayar'): ?><a class="tombol-kecil" href="<?= e($wa) ?>" target="_blank" rel="noopener">Kabari via WA</a><?php endif; ?>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <?php endif; ?>
    </div>

    <div class="kartu" id="rekening">
        <div class="judul" style="margin-bottom:12px">
            <div>
                <h2 style="margin:0;font-size:19px;color:#0F2D8A">Rekening pencairan talent</h2>
                <div class="kecil">Talent menyimpan rekening sekali, lalu terkunci. Semua penarikan otomatis ke rekening itu. <?= $jumlahRekening ?> talent sudah menyimpan.<?= $bisaBukaKunci ? '' : ' Membuka kunci hanya bisa dilakukan pemilik.' ?></div>
            </div>
            <form method="get" style="display:flex;gap:6px">
                <input type="hidden" name="saring" value="<?= e($saring) ?>">
                <input type="text" name="cari" value="<?= e($cariRek) ?>" placeholder="Cari nama atau nomor" style="width:220px">
                <button type="submit" class="tombol-kecil">Cari</button>
            </form>
        </div>
        <?php if (!$daftarRekening): ?>
            <p class="kecil"><?= $cariRek !== '' ? 'Tidak ada rekening yang cocok.' : 'Belum ada talent yang menyimpan rekening.' ?></p>
        <?php else: ?>
        <div style="overflow-x:auto">
        <table>
            <thead><tr><th>Talent</th><th>Rekening</th><th>Dikunci</th><?php if ($bisaBukaKunci): ?><th style="width:280px">Buka kunci</th><?php endif; ?></tr></thead>
            <tbody>
            <?php foreach ($daftarRekening as $t): ?>
                <tr>
                    <td><div style="display:flex;gap:10px;align-items:center"><?= foto_talent($t, 32, '../') ?><div><b><?= e($t['name']) ?></b><br><span class="kecil">#<?= (int) $t['id'] ?> · <?= e($t['phone']) ?></span></div></div></td>
                    <td><div><?= e($t['payout_metode']) ?></div><div class="tujuan"><?= e($t['payout_nomor']) ?></div><div class="kecil">a.n. <?= e($t['payout_nama']) ?></div></td>
                    <td class="kecil"><?= e(date('j M Y H:i', strtotime((string) $t['payout_dikunci_pada']))) ?></td>
                    <?php if ($bisaBukaKunci): ?>
                    <td>
                        <form method="post" style="display:flex;gap:6px" onsubmit="return confirm('Buka kunci rekening <?= e($t['name']) ?>? Talent bisa menyimpan rekening baru setelah ini. Data lama tetap tercatat.')">
                            <?= csrf_field() ?>
                            <input type="hidden" name="aksi" value="buka_kunci_rekening">
                            <input type="hidden" name="talent_id" value="<?= (int) $t['id'] ?>">
                            <input type="text" name="alasan" placeholder="Alasan, wajib" minlength="5" required>
                            <button type="submit" class="tombol-merah">Buka kunci</button>
                        </form>
                    </td>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <?php endif; ?>

        <?php if ($jejakRekening): ?>
            <h3 style="margin:22px 0 8px;font-size:15px;color:#0F2D8A">Jejak terakhir</h3>
            <table>
                <thead><tr><th>Waktu</th><th>Talent</th><th>Aksi</th><th>Rekening</th><th>Oleh</th></tr></thead>
                <tbody>
                <?php foreach ($jejakRekening as $j): ?>
                    <tr>
                        <td class="kecil"><?= e(date('j M Y H:i', strtotime((string) $j['created_at']))) ?></td>
                        <td><?= e($j['name']) ?></td>
                        <td><span class="tanda <?= $j['aksi'] === 'simpan' ? 'hijau' : 'kuning' ?>"><?= $j['aksi'] === 'simpan' ? 'Disimpan' : 'Kunci dibuka' ?></span><?php if (!empty($j['alasan'])): ?><div class="kecil" style="margin-top:3px"><?= e($j['alasan']) ?></div><?php endif; ?></td>
                        <td class="kecil"><?= e($j['metode'] . ' ' . $j['nomor']) ?><br>a.n. <?= e((string) $j['atas_nama']) ?></td>
                        <td class="kecil"><?= e($j['oleh']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>
</body>
</html>
