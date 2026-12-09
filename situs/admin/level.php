<?php
/**
 * Admin - Level bagi hasil talent.
 *
 * Mengatur nama, persentase, ambang omzet, rating minimal, dan batas pembatalan
 * tiap level. Perubahan langsung berlaku untuk perhitungan level, tapi TIDAK
 * mengubah order yang sudah ada, karena persen tiap order dibekukan saat dibuat.
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin.php';
require_once __DIR__ . '/../includes/level.php';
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
            if (!is_array($r)) {
                continue;
            }
            $baris[] = [
                'kode'       => $r['kode'] ?? '',
                'nama'       => $r['nama'] ?? '',
                'talent'     => $r['talent'] ?? 0,
                'omzet'      => preg_replace('/[^0-9]/', '', (string) ($r['omzet'] ?? '0')),
                'rating'     => str_replace(',', '.', (string) ($r['rating'] ?? '0')),
                'batal_maks' => $r['batal_maks'] ?? 100,
                'warna'      => $r['warna'] ?? '',
            ];
        }
        $galat = [];
        $urut = $baris;
        usort($urut, fn($a, $b) => (int) $a['omzet'] <=> (int) $b['omzet']);
        for ($i = 1; $i < count($urut); $i++) {
            if ((int) $urut[$i]['talent'] < (int) $urut[$i - 1]['talent']) {
                $galat[] = 'Persentase talent tidak boleh turun di level yang lebih tinggi (' . $urut[$i]['nama'] . ').';
            }
            if ((int) $urut[$i]['omzet'] === (int) $urut[$i - 1]['omzet']) {
                $galat[] = 'Dua level tidak boleh punya ambang omzet yang sama.';
            }
        }
        if ($galat) {
            flash_set('error', implode(' ', array_unique($galat)));
        } else {
            level_aturan_simpan($pdo, $baris);
            security_log($pdo, 'admin_ubah_level', admin_nama_aktif(), 'aturan level bagi hasil diubah');
            flash_set('success', 'Aturan level tersimpan dan langsung berlaku untuk perhitungan level. Order yang sudah ada tidak berubah.');
        }
        redirect('level.php');
    }

    if ($aksi === 'bawaan') {
        level_aturan_simpan($pdo, level_aturan_bawaan());
        security_log($pdo, 'admin_ubah_level', admin_nama_aktif(), 'aturan level dikembalikan ke bawaan');
        flash_set('success', 'Aturan level dikembalikan ke bawaan.');
        redirect('level.php');
    }
}

$flash = flash_get();
$aturan = level_aturan($pdo);
$sebaran = level_sebaran($pdo, $tahun);
$totalDisetujui = array_sum($sebaran);

$daftar = [];
$ids = $pdo->query('SELECT id, name, email, phone, photo_path FROM talents WHERE is_approved = 1 ORDER BY name')->fetchAll(PDO::FETCH_ASSOC);
$statPeta = level_statistik_banyak($pdo, array_column($ids, 'id'), $tahun);
foreach ($ids as $t) {
    $daftar[] = ['t' => $t, 'lv' => level_talent($pdo, (int) $t['id'], $tahun, $statPeta[(int) $t['id']] ?? null)];
}
usort($daftar, fn($a, $b) => $b['lv']['stat']['omzet'] <=> $a['lv']['stat']['omzet']);
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><meta name="robots" content="noindex">
<title>Level Bagi Hasil | Admin TemanCerita</title>
<link rel="stylesheet" href="../assets/css/style.css?v=<?= (int) @filemtime(__DIR__ . '/../assets/css/style.css') ?>">
<style>
body{margin:0;}
body{background:#F5F7FC;}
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
<?php $navAktif = 'level'; require __DIR__ . '/../includes/admin-nav.php'; ?>
<div class="wrap">
    <div class="judul">
        <div>
            <h1>Level bagi hasil</h1>
            <div class="kecil">Omzet dihitung per tahun kalender dan mulai dari nol tiap 1 Januari. Rating baru diperhitungkan setelah <?= LEVEL_MIN_ULASAN ?> ulasan.</div>
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap">
            <a class="btn btn-outline" href="tes-hasil.php">Hasil Tes</a>
        </div>
    </div>

    <?php if ($flash): ?><div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div><?php endif; ?>

    <div class="sebaran">
        <?php foreach ($aturan as $i => $a): ?>
            <div style="border-top-color:<?= e($a['warna']) ?>">
                <b><?= (int) $sebaran[$i] ?></b>
                <span><?= e($a['nama']) ?> · <?= (int) $a['talent'] ?>% · <?= $a['omzet'] > 0 ? e(format_rupiah($a['omzet'])) : 'awal' ?></span>
            </div>
        <?php endforeach; ?>
        <div><b><?= $totalDisetujui ?></b><span>talent disetujui, tahun <?= $tahun ?></span></div>
    </div>

    <div class="kartu">
        <h2>Aturan level</h2>
        <p class="kecil" style="margin:0 0 14px;line-height:1.6">Urutan level ditentukan dari ambang omzet terkecil ke terbesar. Level pertama selalu omzet 0. Persentase yang berlaku untuk tiap order dibekukan saat order dibuat, jadi mengubah angka di sini tidak mengubah riwayat pendapatan siapa pun.</p>
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="aksi" value="simpan">
            <div style="overflow-x:auto">
            <table>
                <thead><tr><th style="width:56px">Warna</th><th>Nama</th><th style="width:110px">Talent %</th><th style="width:170px">Ambang omzet (Rp)</th><th style="width:110px">Rating min.</th><th style="width:120px">Batal maks. %</th></tr></thead>
                <tbody>
                <?php foreach ($aturan as $i => $a): ?>
                    <tr>
                        <td><input type="color" name="level[<?= $i ?>][warna]" value="<?= e($a['warna']) ?>"><input type="hidden" name="level[<?= $i ?>][kode]" value="<?= e($a['kode']) ?>"></td>
                        <td><input type="text" name="level[<?= $i ?>][nama]" value="<?= e($a['nama']) ?>" maxlength="30" required></td>
                        <td><input type="number" name="level[<?= $i ?>][talent]" value="<?= (int) $a['talent'] ?>" min="1" max="100" required></td>
                        <td><input type="text" name="level[<?= $i ?>][omzet]" value="<?= (int) $a['omzet'] ?>" inputmode="numeric" <?= $i === 0 ? 'readonly style="background:#F3F6FD;color:#6B7280"' : 'required' ?>></td>
                        <td><input type="number" name="level[<?= $i ?>][rating]" value="<?= e(number_format($a['rating'], 1, '.', '')) ?>" min="0" max="5" step="0.1"></td>
                        <td><input type="number" name="level[<?= $i ?>][batal_maks]" value="<?= (int) $a['batal_maks'] ?>" min="0" max="100"></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            </div>
            <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:14px;align-items:center">
                <button class="btn btn-primary" type="submit">Simpan aturan</button>
                <span class="kecil">Rating 0 berarti tidak disyaratkan. Batal maks. 100 berarti tidak disyaratkan.</span>
            </div>
        </form>
        <form method="post" style="margin-top:10px" onsubmit="return confirm('Kembalikan semua angka ke bawaan (Silver 65, Gold 70, Platinum 75, Diamond 80, ambang 1 juta, 5 juta, 15 juta)?')">
            <?= csrf_field() ?>
            <input type="hidden" name="aksi" value="bawaan">
            <button class="btn btn-outline" type="submit" style="padding:6px 12px;font-size:13px">Kembalikan ke bawaan</button>
        </form>
    </div>

    <div class="kartu">
        <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:6px">
            <h2 style="margin:0">Level tiap talent, tahun <?= $tahun ?></h2>
            <form method="get" style="display:flex;gap:6px;align-items:center">
                <label class="kecil" for="tahun">Tahun</label>
                <input type="number" id="tahun" name="tahun" value="<?= $tahun ?>" min="2024" max="<?= (int) date('Y') + 1 ?>" style="width:90px">
                <button class="btn btn-outline" type="submit" style="padding:6px 12px;font-size:13px">Lihat</button>
            </form>
        </div>
        <?php if (!$daftar): ?>
            <p class="kecil">Belum ada talent yang disetujui.</p>
        <?php else: ?>
        <div style="overflow-x:auto">
        <table>
            <thead><tr><th>Talent</th><th>Level</th><th>Omzet <?= $tahun ?></th><th>Sesi</th><th>Batal</th><th>Rating</th><th>Ke level berikut</th></tr></thead>
            <tbody>
            <?php foreach ($daftar as $d): $t = $d['t']; $lv = $d['lv']; ?>
                <tr>
                    <td><div style="display:flex;gap:10px;align-items:center"><?= foto_talent($t, 36, '../') ?><div><b><?= e($t['name']) ?></b><br><span class="kecil"><?= e($t['email']) ?></span></div></div></td>
                    <td><span class="lencana" style="background:<?= e($lv['level']['warna']) ?>"><?= e($lv['level']['nama']) ?> · <?= (int) $lv['talent'] ?>%</span></td>
                    <td><b><?= e(format_rupiah($lv['stat']['omzet'])) ?></b></td>
                    <td><?= (int) $lv['stat']['sesi'] ?></td>
                    <td class="kecil"><?= (int) $lv['stat']['batal'] ?> (<?= e(number_format($lv['stat']['batal_persen'], 1, ',', '.')) ?>%)</td>
                    <td class="kecil"><?= $lv['stat']['ulasan'] > 0 ? e(number_format($lv['stat']['rating'], 1, ',', '.')) . ' dari ' . (int) $lv['stat']['ulasan'] : '-' ?></td>
                    <td class="kecil">
                        <?php if ($lv['berikut']): ?>
                            <span class="bar"><i style="width:<?= (int) $lv['progres'] ?>%"></i></span> kurang <?= e(format_rupiah($lv['kurang'])) ?>
                            <?php foreach ($lv['syarat'] as $s): if (!$s['ok'] && strpos($s['label'], 'Omzet') !== 0): ?><br><span style="color:#9A5B00">belum: <?= e($s['label']) ?> (<?= e($s['nilai']) ?>)</span><?php endif; endforeach; ?>
                        <?php else: ?>tertinggi<?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <?php endif; ?>
    </div>

    <div class="catatan">
        <b>Cara kerjanya.</b> Level tertinggi yang semua syaratnya terpenuhi itulah yang berlaku, dan tidak bisa loncat lewat level yang gagal. Talent yang belum disetujui melihat kartunya dalam keadaan terkunci. Kalau perlu menurunkan level seseorang karena pelanggaran, batalkan order yang bermasalah supaya tingkat pembatalannya naik, dan levelnya menyesuaikan otomatis.
    </div>
</div>
</body>
</html>
