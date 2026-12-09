<?php
/**
 * Admin - Pengaturan pembayaran QRIS.
 *
 * Sakelar, gambar QRIS, nama merchant, dan NMID. Hanya pemilik, karena yang
 * diatur di sini menentukan ke rekening mana uang customer masuk.
 *
 * Gambar baru diperiksa dari isinya (harus JPG/PNG/WEBP sungguhan), dan
 * pratinjaunya langsung tampil di sebelah formulir. Setelah mengganti,
 * scan pratinjau itu sekali dari HP sendiri sebelum menyalakan sakelar.
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/qris.php';

$pdo = temancerita_db();
require_admin_login();
require_admin_pemilik();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $aksi = (string) ($_POST['aksi'] ?? '');
    $admin = admin_nama_aktif();

    if ($aksi === 'simpan') {
        $merchant = mb_substr(trim((string) ($_POST['qris_merchant'] ?? '')), 0, 80);
        $nmid = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) ($_POST['qris_nmid'] ?? '')) ?? '');
        $aktif = !empty($_POST['qris_aktif']) ? '1' : '0';

        app_setting_save($pdo, 'qris_merchant', $merchant);
        app_setting_save($pdo, 'qris_nmid', mb_substr($nmid, 0, 30));

        $pesan = 'Pengaturan QRIS tersimpan.';
        if (!empty($_FILES['qris_gambar']) && (int) $_FILES['qris_gambar']['error'] !== UPLOAD_ERR_NO_FILE) {
            $lama = (string) app_setting($pdo, 'qris_berkas', '');
            $h = qris_simpan_gambar('qris_gambar', $lama !== '' ? $lama : null);
            if ($h['ok']) {
                app_setting_save($pdo, 'qris_berkas', (string) $h['berkas']);
                $pesan .= ' Gambar QRIS diganti.';
            } else {
                flash_set('error', 'Gambar QRIS tidak disimpan: ' . $h['error']);
                redirect('pengaturan-qris.php');
            }
        }

        /* Sakelar baru boleh menyala kalau gambarnya benar-benar ada. Kalau
           tidak, customer akan melihat kotak bayar tanpa QR. */
        if ($aktif === '1' && qris_jalur_gambar($pdo) === null) {
            $aktif = '0';
            $pesan .= ' Sakelar tetap mati karena gambar QRIS belum ada.';
        }
        app_setting_save($pdo, 'qris_aktif', $aktif);

        security_log($pdo, 'admin_ubah_qris', $admin, 'aktif=' . $aktif . ', merchant=' . $merchant);
        flash_set('success', $pesan);
        redirect('pengaturan-qris.php');
    }
}

$flash = flash_get();
$aktif = (string) app_setting($pdo, 'qris_aktif', '0') === '1';
$adaGambar = qris_jalur_gambar($pdo) !== null;
$merchant = qris_merchant($pdo);
$nmid = qris_nmid($pdo);

$st = $pdo->query("SELECT COUNT(*) FROM orders WHERE status = 'awaiting_payment' AND bukti_bayar IS NOT NULL");
$menungguCek = $st ? (int) $st->fetchColumn() : 0;
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><meta name="robots" content="noindex">
<title>Pembayaran QRIS | Admin TemanCerita</title>
<link rel="stylesheet" href="../assets/css/style.css?v=<?= (int) @filemtime(__DIR__ . '/../assets/css/style.css') ?>">
<style>
body{margin:0;background:#F5F7FC;}
.wrap{max-width:900px;margin:0 auto;padding:26px 20px 70px;}
h1{margin:0 0 4px;font-size:25px;color:#0F2D8A;}
.kecil{color:#6B7280;font-size:12.5px;line-height:1.6;}
.kartu{background:#fff;border:1px solid #E5E9F5;border-radius:14px;padding:22px 24px;margin:16px 0;}
.alert{padding:12px 16px;border-radius:12px;margin:16px 0;font-size:14px;}
.alert-success{background:#DCE8FF;color:#10306F;}.alert-error{background:#FBD5D5;color:#8A1C1C;}
.dua{display:grid;grid-template-columns:240px 1fr;gap:26px;align-items:start;}
@media(max-width:700px){.dua{grid-template-columns:1fr;}}
.qr{background:#fff;border:1px solid #E5E9F5;border-radius:12px;padding:12px;text-align:center;}
.qr img{width:100%;height:auto;display:block;}
.qr .kosong{padding:60px 10px;color:#9AA3B5;font-size:13px;}
label{display:block;font-size:13px;font-weight:600;color:#33415C;margin:14px 0 6px;}
input[type=text]{width:100%;box-sizing:border-box;padding:10px 12px;border:1px solid #D5DCEA;border-radius:10px;font-size:14px;font-family:inherit;}
.saklar{display:flex;gap:10px;align-items:center;padding:12px 14px;border:1px solid #D5DCEA;border-radius:12px;margin-top:6px;}
.saklar input{width:18px;height:18px;}
.status{display:inline-block;font-size:12px;font-weight:700;padding:4px 11px;border-radius:999px;}
.status.nyala{background:#DCE8FF;color:#10306F;}.status.mati{background:#EEF1F8;color:#6B7280;}
.catatan{background:#FFF7E8;border:1px solid #E9C9A4;border-radius:12px;padding:14px 16px;font-size:13.5px;color:#7A4A00;line-height:1.7;}
</style>
</head>
<body>
<?php $navAktif = 'qris'; require __DIR__ . '/../includes/admin-nav.php'; ?>
<div class="wrap">
    <h1>Pembayaran QRIS</h1>
    <div class="kecil">Customer melihat QRIS ini di halaman pesanannya, membayar nominal yang tertera, lalu mengunggah bukti. Kamu tinggal mencocokkan dengan mutasi dan menekan <b>Sudah dibayar</b> di menu Order.</div>

    <?php if ($flash): ?><div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div><?php endif; ?>

    <div class="kartu">
        <div class="dua">
            <div class="qr">
                <?php if ($adaGambar): ?>
                    <img src="../qris-gambar.php?v=<?= e(substr(md5((string) app_setting($pdo, 'qris_berkas', '')), 0, 8)) ?>" alt="QRIS yang sedang dipakai">
                <?php else: ?>
                    <div class="kosong">Belum ada gambar QRIS</div>
                <?php endif; ?>
                <div class="kecil" style="margin-top:8px">Status: <span class="status <?= $aktif ? 'nyala' : 'mati' ?>"><?= $aktif ? 'MENYALA' : 'MATI' ?></span></div>
            </div>
            <form method="post" enctype="multipart/form-data">
                <?= csrf_field() ?>
                <input type="hidden" name="aksi" value="simpan">
                <label class="saklar"><input type="checkbox" name="qris_aktif" value="1" <?= $aktif ? 'checked' : '' ?>> Tampilkan pembayaran QRIS ke customer</label>

                <label for="m">Nama merchant (persis seperti yang muncul di aplikasi bank saat scan)</label>
                <input id="m" type="text" name="qris_merchant" value="<?= e($merchant) ?>" maxlength="80" placeholder="SLEEPCALLIN, BKS UTARA">
                <div class="kecil">Ditulis di halaman bayar supaya customer tidak kaget nama yang muncul bukan "TemanCerita".</div>

                <label for="n">NMID</label>
                <input id="n" type="text" name="qris_nmid" value="<?= e($nmid) ?>" maxlength="30" placeholder="ID1024...">

                <label for="g">Ganti gambar QRIS (JPG/PNG, maks 2 MB)</label>
                <input id="g" type="file" name="qris_gambar" accept="image/png,image/jpeg,image/webp">
                <div class="kecil">Paling bagus kode QR-nya saja dengan latar putih. Gambar cetakan lengkap dari penyedia juga bisa.</div>

                <button type="submit" class="btn btn-primary" style="margin-top:18px">Simpan</button>
            </form>
        </div>
    </div>

    <?php if ($menungguCek > 0): ?>
        <div class="alert alert-success"><b><?= $menungguCek ?> order</b> sudah mengunggah bukti dan menunggu kamu cek. <a href="order.php?saring=belum" style="color:#10306F;font-weight:700">Buka Order</a></div>
    <?php endif; ?>

    <div class="catatan">
        <b>Kenapa nominalnya harus persis.</b> QRIS ini statis, jadi semua pembayaran masuk ke satu tempat tanpa keterangan order. Yang membedakan satu order dengan yang lain cuma nominal, jam, dan bukti yang diunggah. Halaman bayar menulis nominalnya besar-besar dan meminta customer tidak membulatkan.
        <br><br><b>Order yang sudah mengunggah bukti tidak ditutup otomatis</b> setelah 24 jam dan tidak dikirimi pengingat bayar, karena orangnya sudah bayar. Order seperti ini tetap muncul di saringan Menunggu pembayaran dengan tanda <b>BUKTI MASUK</b>.
    </div>
</div>
</body>
</html>
