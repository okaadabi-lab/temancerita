<?php
/**
 * Admin > Asal order (26 Des 2026). Menjawab satu pertanyaan: kanal mana yang
 * benar-benar menghasilkan order. Khusus pemilik karena memuat nilai uang.
 * Datanya diisi includes/asal.php saat order dibuat.
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin.php';
require_once __DIR__ . '/../includes/asal.php';

$pdo = temancerita_db();
require_admin_login();
if (!admin_boleh_uang()) {
    redirect(admin_halaman_awal());
}

$hari = (int) ($_GET['hari'] ?? 30);
if (!in_array($hari, [7, 30, 90], true)) { $hari = 30; }
$mulai = ceri_sekarang()->modify('-' . ($hari - 1) . ' days')->format('Y-m-d');
$kanal = asal_rekap($pdo, $mulai);
$pintu = array_values(array_filter(asal_rekap($pdo, $mulai, 'asal_halaman'), static fn (array $r): bool => $r['asal'] !== ''));

/* Pengunjung per kanal di periode yang sama, supaya terlihat berapa persen yang jadi order. */
$kunjung = [];
try {
    $st = $pdo->prepare("SELECT sumber, SUM(unik) AS u FROM tc_kunjungan_harian WHERE tanggal >= ? AND sumber <> 'event' GROUP BY sumber");
    $st->execute([$mulai]);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $b) { $kunjung[(string) $b['sumber']] = (int) $b['u']; }
} catch (Throwable $e) {
}
$jml = ['dibuat' => 0, 'dibayar' => 0, 'baru' => 0, 'nilai' => 0];
foreach ($kanal as $r) { foreach ($jml as $k => $v) { $jml[$k] += $r[$k]; } }
$angka = static fn (int $n): string => number_format($n, 0, ',', '.');
$navAktif = 'asal';
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Asal order | Admin TemanCerita</title>
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=DM+Serif+Display&display=swap" rel="stylesheet">
<style>
:root{--biru:#0F2D8A;--garis:#E5E9F5;--teks:#1F2A44;--abu:#5B6A89;--latar:#F4F6FC;--hijau:#1E7A4F;}
*{box-sizing:border-box;}
body{margin:0;background:var(--latar);color:var(--teks);font-family:'DM Sans',system-ui,sans-serif;}
.bungkus{max-width:1080px;margin:0 auto;padding:22px 20px 70px;}
h1{font-family:'DM Serif Display',serif;font-size:28px;color:var(--biru);margin:0 0 4px;font-weight:400;}
h3{font-size:15px;margin:0 0 8px;}
.sub,.ket{color:var(--abu);font-size:13.5px;line-height:1.6;margin:0 0 16px;}
.ket{margin:10px 0 0;font-size:12.5px;}
.pilih{display:flex;gap:8px;flex-wrap:wrap;margin:0 0 14px;}
.pilih a{border:1px solid var(--garis);background:#fff;border-radius:999px;padding:8px 14px;font-size:13px;font-weight:600;color:#33415C;text-decoration:none;}
.pilih a.aktif{background:var(--biru);border-color:var(--biru);color:#fff;}
.angka{display:grid;gap:12px;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));margin-bottom:14px;}
.angka div,.kartu{background:#fff;border:1px solid var(--garis);border-radius:12px;padding:14px 16px;}
.angka b{display:block;font-size:24px;color:var(--biru);font-variant-numeric:tabular-nums;}
.angka span{font-size:12.5px;color:var(--abu);}
.kartu{margin-bottom:14px;}
.geser{overflow-x:auto;}
table{width:100%;border-collapse:collapse;font-size:13.5px;min-width:520px;}
th,td{text-align:left;padding:9px 10px;border-bottom:1px solid var(--garis);}
th{font-size:12px;color:var(--abu);}
td.k,th.k{text-align:right;font-variant-numeric:tabular-nums;}
</style>
</head>
<body>
<?php require __DIR__ . '/../includes/admin-nav.php'; ?>
<div class="bungkus">
    <h1>Asal order</h1>
    <p class="sub">Kanal terakhir yang membawa customer ke website sebelum dia memesan, paling lama <?= ASAL_HARI ?> hari ke belakang. Dicatat sejak 26 Desember 2026.</p>
    <nav class="pilih" aria-label="Periode">
        <?php foreach ([7 => '7 hari', 30 => '30 hari', 90 => '90 hari'] as $h => $l): ?>
        <a href="?hari=<?= $h ?>"<?= $h === $hari ? ' class="aktif" aria-current="page"' : '' ?>><?= $l ?></a>
        <?php endforeach; ?>
    </nav>
    <div class="angka">
        <div><b><?= $angka($jml['dibuat']) ?></b><span>Order dibuat</span></div>
        <div><b><?= $angka($jml['dibayar']) ?></b><span>Order dibayar</span></div>
        <div><b><?= $angka($jml['baru']) ?></b><span>Dari customer baru</span></div>
        <div><b><?= e(format_rupiah($jml['nilai'])) ?></b><span>Nilai order dibayar</span></div>
    </div>
    <div class="kartu">
        <h3>Per kanal</h3>
        <?php if (!$kanal): ?><p class="sub">Belum ada order di periode ini.</p><?php else: ?>
        <div class="geser"><table>
            <thead><tr><th>Kanal</th><th class="k">Pengunjung</th><th class="k">Dibuat</th><th class="k">Dibayar</th><th class="k">Customer baru</th><th class="k">Nilai dibayar</th></tr></thead>
            <tbody>
            <?php foreach ($kanal as $r): ?>
                <tr><td><b><?= e(asal_label($r['asal'])) ?></b></td><td class="k"><?= isset($kunjung[$r['asal']]) ? $angka($kunjung[$r['asal']]) : '-' ?></td><td class="k"><?= $angka($r['dibuat']) ?></td><td class="k"><b><?= $angka($r['dibayar']) ?></b></td><td class="k"><?= $angka($r['baru']) ?></td><td class="k"><?= e(format_rupiah($r['nilai'])) ?></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <p class="ket">"Buka langsung" berarti customer mengetik alamat, memakai bookmark, atau datang dari aplikasi yang tidak memberi tahu asalnya. "Sebelum dicatat" adalah order lama yang belum punya data asal.</p>
        <?php endif; ?>
    </div>
    <?php if ($pintu): ?>
    <div class="kartu">
        <h3>Halaman pertama yang dibuka</h3>
        <div class="geser"><table>
            <thead><tr><th>Halaman</th><th class="k">Dibuat</th><th class="k">Dibayar</th><th class="k">Nilai dibayar</th></tr></thead>
            <tbody>
            <?php foreach (array_slice($pintu, 0, 15) as $r): ?>
                <tr><td><?= e($r['asal'] === '/' ? 'Beranda' : $r['asal']) ?></td><td class="k"><?= $angka($r['dibuat']) ?></td><td class="k"><b><?= $angka($r['dibayar']) ?></b></td><td class="k"><?= e(format_rupiah($r['nilai'])) ?></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    </div>
    <?php endif; ?>
</div>
</body>
</html>
