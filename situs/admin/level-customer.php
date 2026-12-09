<?php
/**
 * Admin - Level customer.
 * Mengatur nama, potongan, ambang belanja, dan manfaat tiap level. Perubahan
 * berlaku untuk order baru; order yang sudah ada tidak berubah karena potongan
 * dibekukan di baris order saat dibuat.
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin.php';
require_once __DIR__ . '/../includes/level-customer.php';
require_once __DIR__ . '/../includes/security.php';

$pdo = temancerita_db();
require_admin_login();
require_admin_uang();

$tahun = (int) ($_GET['tahun'] ?? date('Y'));
if ($tahun < 2024 || $tahun > (int) date('Y') + 1) {
    $tahun = (int) date('Y');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $aksi = $_POST['aksi'] ?? '';
    if ($aksi === 'simpan') {
        $baris = [];
        foreach ((array) ($_POST['level'] ?? []) as $r) {
            if (!is_array($r)) { continue; }
            $baris[] = [
                'kode'    => $r['kode'] ?? '',
                'nama'    => $r['nama'] ?? '',
                'diskon'  => $r['diskon'] ?? 0,
                'belanja' => preg_replace('/[^0-9]/', '', (string) ($r['belanja'] ?? '0')),
                'warna'   => $r['warna'] ?? '',
                'manfaat' => $r['manfaat'] ?? '',
            ];
        }
        $galat = [];
        $urut = $baris;
        usort($urut, fn($a, $b) => (int) $a['belanja'] <=> (int) $b['belanja']);
        for ($i = 1; $i < count($urut); $i++) {
            if ((int) $urut[$i]['diskon'] < (int) $urut[$i - 1]['diskon']) { $galat[] = 'Potongan tidak boleh turun di level yang lebih tinggi (' . $urut[$i]['nama'] . ').'; }
            if ((int) $urut[$i]['belanja'] === (int) $urut[$i - 1]['belanja']) { $galat[] = 'Dua level tidak boleh punya ambang belanja yang sama.'; }
        }
        if ($galat) {
            flash_set('error', implode(' ', array_unique($galat)));
        } else {
            lvc_aturan_simpan($pdo, $baris);
            security_log($pdo, 'admin_ubah_level_customer', admin_nama_aktif(), 'aturan level customer diubah');
            flash_set('success', 'Aturan level customer tersimpan dan berlaku untuk order baru. Order yang sudah ada tidak berubah.');
        }
        redirect('level-customer.php');
    }
    if ($aksi === 'bawaan') {
        lvc_aturan_simpan($pdo, lvc_aturan_bawaan());
        security_log($pdo, 'admin_ubah_level_customer', admin_nama_aktif(), 'aturan level customer dikembalikan ke bawaan');
        flash_set('success', 'Aturan level customer dikembalikan ke bawaan.');
        redirect('level-customer.php');
    }
}

$flash = flash_get();
$aturan = lvc_aturan($pdo);
$sebaran = lvc_sebaran($pdo, $tahun);
$daftar = [];
$semuaCustomer = $pdo->query('SELECT id, name, email, phone, created_at FROM customers ORDER BY name')->fetchAll(PDO::FETCH_ASSOC);
$statPeta = lvc_statistik_banyak($pdo, array_column($semuaCustomer, 'id'), $tahun);
foreach ($semuaCustomer as $c) {
    $daftar[] = ['c' => $c, 'lv' => lvc_customer($pdo, (int) $c['id'], $tahun, $statPeta[(int) $c['id']] ?? null)];
}
usort($daftar, fn($a, $b) => $b['lv']['stat']['belanja'] <=> $a['lv']['stat']['belanja']);
$totalHemat = 0;
foreach ($daftar as $d) { $totalHemat += $d['lv']['stat']['hemat']; }
$navAktif = 'levelc';
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><meta name="robots" content="noindex">
<title>Level Customer | Admin TemanCerita</title>
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=DM+Serif+Display&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../assets/css/style.css?v=<?= (int) @filemtime(__DIR__ . '/../assets/css/style.css') ?>">
<style>
body{background:#F5F7FC;margin:0;}
.wrap{max-width:1100px;margin:0 auto;padding:26px 20px 70px;}
.judul{display:flex;flex-wrap:wrap;gap:12px;align-items:center;justify-content:space-between;margin-bottom:20px;}
.judul h1{margin:0;font-size:25px;color:#0F2D8A;}
.kecil{color:#6B7280;font-size:12.5px;}
.kartu{background:#fff;border:1px solid #E5E9F5;border-radius:14px;padding:20px 22px;margin-bottom:16px;}
.kartu h2{margin:0 0 6px;font-size:17px;color:#0F2D8A;}
.alert{padding:12px 16px;border-radius:12px;margin-bottom:16px;font-size:14px;}
.alert-success{background:#D3F2DD;color:#12633A;}.alert-error{background:#FBD5D5;color:#8A1C1C;}
table{width:100%;border-collapse:collapse;font-size:13.5px;}
td,th{padding:10px 8px;border-bottom:1px solid #EEF1F8;text-align:left;vertical-align:middle;}
th{font-size:12px;text-transform:uppercase;letter-spacing:.4px;color:#6B7280;}
input[type=text],input[type=number]{padding:8px 10px;border:1px solid #D5DCEA;border-radius:8px;font-size:14px;font-family:inherit;width:100%;box-sizing:border-box;}
input[type=color]{width:42px;height:34px;border:1px solid #D5DCEA;border-radius:8px;padding:2px;background:#fff;}
.sebaran{display:grid;gap:12px;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));margin-bottom:16px;}
.sebaran div{background:#fff;border:1px solid #E5E9F5;border-radius:14px;padding:16px 18px;border-top:4px solid #ccc;}
.sebaran b{display:block;font-size:24px;color:#0F2D8A;}
.sebaran span{font-size:12.5px;color:#6B7280;}
.lencana{display:inline-block;padding:3px 10px;border-radius:999px;font-size:11.5px;font-weight:700;color:#fff;white-space:nowrap;}
.bar{height:8px;background:#EEF1F8;border-radius:999px;overflow:hidden;width:120px;display:inline-block;vertical-align:middle;}
.bar i{display:block;height:100%;background:#4A7FD8;}
.catatan{background:#FFF7E8;border:1px solid #E9C9A4;border-radius:12px;padding:14px 16px;font-size:13.5px;color:#9A5B00;line-height:1.7;}
</style>
</head>
<body>
<?php require __DIR__ . '/../includes/admin-nav.php'; ?>
<div class="wrap">
    <div class="judul">
        <div>
            <h1>Level customer</h1>
            <div class="kecil">Belanja dihitung per tahun kalender dari sesi yang selesai. Potongan diambil dari bagian TemanCerita, bagian talent tidak terpengaruh.</div>
        </div>
        <a class="btn btn-outline" href="level.php">Level talent</a>
    </div>

    <?php if ($flash): ?><div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div><?php endif; ?>

    <div class="sebaran">
        <?php foreach ($aturan as $i => $a): ?>
            <div style="border-top-color:<?= e($a['warna']) ?>"><b><?= (int) $sebaran[$i] ?></b><span><?= e($a['nama']) ?> · potongan <?= (int) $a['diskon'] ?>% · <?= $a['belanja'] > 0 ? e(format_rupiah($a['belanja'])) : 'awal' ?></span></div>
        <?php endforeach; ?>
        <div><b><?= e(format_rupiah($totalHemat)) ?></b><span>total potongan yang diberikan tahun <?= $tahun ?></span></div>
    </div>

    <div class="kartu">
        <h2>Aturan level</h2>
        <p class="kecil" style="margin:0 0 14px;line-height:1.6">Urutan level dari ambang belanja terkecil ke terbesar. Level pertama selalu belanja 0. Potongan maksimal 50%. Manfaat adalah teks yang dibaca customer di dashboardnya.</p>
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="aksi" value="simpan">
            <div style="overflow-x:auto">
            <table>
                <thead><tr><th style="width:56px">Warna</th><th style="width:150px">Nama</th><th style="width:100px">Potongan %</th><th style="width:170px">Ambang belanja (Rp)</th><th>Manfaat (dibaca customer)</th></tr></thead>
                <tbody>
                <?php foreach ($aturan as $i => $a): ?>
                    <tr>
                        <td><input type="color" name="level[<?= $i ?>][warna]" value="<?= e($a['warna']) ?>"><input type="hidden" name="level[<?= $i ?>][kode]" value="<?= e($a['kode']) ?>"></td>
                        <td><input type="text" name="level[<?= $i ?>][nama]" value="<?= e($a['nama']) ?>" maxlength="30" required></td>
                        <td><input type="number" name="level[<?= $i ?>][diskon]" value="<?= (int) $a['diskon'] ?>" min="0" max="50" required></td>
                        <td><input type="text" name="level[<?= $i ?>][belanja]" value="<?= (int) $a['belanja'] ?>" inputmode="numeric" <?= $i === 0 ? 'readonly style="background:#F3F6FD;color:#6B7280"' : 'required' ?>></td>
                        <td><input type="text" name="level[<?= $i ?>][manfaat]" value="<?= e($a['manfaat']) ?>" maxlength="120"></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            </div>
            <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:14px;align-items:center">
                <button class="btn btn-primary" type="submit">Simpan aturan</button>
                <span class="kecil">Potongan 0 berarti level itu tidak dapat potongan.</span>
            </div>
        </form>
        <form method="post" style="margin-top:10px" onsubmit="return confirm('Kembalikan ke bawaan (Reguler 0%, Setia 3% di 500 ribu, VIP 5% di 2 juta, Prestige 7% di 5 juta)?')">
            <?= csrf_field() ?>
            <input type="hidden" name="aksi" value="bawaan">
            <button class="btn btn-outline" type="submit" style="padding:6px 12px;font-size:13px">Kembalikan ke bawaan</button>
        </form>
    </div>

    <div class="kartu">
        <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:6px">
            <h2 style="margin:0">Level tiap customer, tahun <?= $tahun ?></h2>
            <form method="get" style="display:flex;gap:6px;align-items:center">
                <label class="kecil" for="tahun">Tahun</label>
                <input type="number" id="tahun" name="tahun" value="<?= $tahun ?>" min="2024" max="<?= (int) date('Y') + 1 ?>" style="width:90px">
                <button class="btn btn-outline" type="submit" style="padding:6px 12px;font-size:13px">Lihat</button>
            </form>
        </div>
        <?php if (!$daftar): ?>
            <p class="kecil">Belum ada customer.</p>
        <?php else: ?>
        <div style="overflow-x:auto">
        <table>
            <thead><tr><th>Customer</th><th>Level</th><th>Belanja <?= $tahun ?></th><th>Sesi</th><th>Hemat</th><th>Talent favorit</th><th>Ke level berikut</th></tr></thead>
            <tbody>
            <?php foreach ($daftar as $d): $c = $d['c']; $lv = $d['lv']; ?>
                <tr>
                    <td><b><?= e($c['name']) ?></b><br><span class="kecil"><?= e($c['phone']) ?> · <?= e($c['email']) ?></span></td>
                    <td><span class="lencana" style="background:<?= e($lv['level']['warna']) ?>"><?= e($lv['level']['nama']) ?> · <?= (int) $lv['diskon'] ?>%</span></td>
                    <td><b><?= e(format_rupiah($lv['stat']['belanja'])) ?></b></td>
                    <td><?= (int) $lv['stat']['sesi'] ?></td>
                    <td class="kecil"><?= e(format_rupiah($lv['stat']['hemat'])) ?></td>
                    <td class="kecil"><?= $lv['stat']['favorit'] ? e($lv['stat']['favorit']['name']) . ' (' . (int) $lv['stat']['favorit']['n'] . 'x)' : '-' ?></td>
                    <td class="kecil"><?php if ($lv['berikut']): ?><span class="bar"><i style="width:<?= (int) $lv['progres'] ?>%"></i></span> kurang <?= e(format_rupiah($lv['kurang'])) ?><?php else: ?>tertinggi<?php endif; ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <?php endif; ?>
    </div>

    <div class="catatan">
        <b>Cara kerjanya.</b> Saat customer memesan, harga asli dari tarif talent dihitung dulu, lalu potongan levelnya dikurangkan dan dibulatkan ke bawah ke kelipatan Rp500. Yang dibayar customer adalah harga setelah potongan. Bagian talent tetap dihitung dari harga asli, jadi promosi ini sepenuhnya ditanggung TemanCerita. Angka harga asli, potongan, dan persen talent semuanya dibekukan di tiap order saat dibuat.
    </div>
</div>
</body>
</html>
