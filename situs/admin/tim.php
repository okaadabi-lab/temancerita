<?php
/**
 * Admin - Tim admin. Hanya pemilik.
 * Buat akun untuk tiap karyawan, reset sandinya, atau matikan aksesnya.
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin.php';
require_once __DIR__ . '/../includes/security.php';

$pdo = temancerita_db();
require_admin_login();
require_admin_pemilik();
/* Peran "admin" (alur order saja) ditambahkan ke kolom database kalau belum. */
admin_pastikan_kolom_peran($pdo);

$sandiBaru = null;
$untuk = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $aksi = (string) ($_POST['aksi'] ?? '');
    $id = (int) ($_POST['id'] ?? 0);
    $saya = admin_nama_aktif();

    if ($aksi === 'buat') {
        $h = admin_buat($pdo, (string) ($_POST['username'] ?? ''), (string) ($_POST['nama'] ?? ''), (string) ($_POST['peran'] ?? 'staf'), $saya);
        if ($h['ok']) {
            security_log($pdo, 'admin_tim', $saya, 'buat akun admin ' . strtolower(trim((string) $_POST['username'])));
            $sandiBaru = $h['sandi'];
            $untuk = ['username' => strtolower(trim((string) $_POST['username'])), 'nama' => trim((string) $_POST['nama'])];
        } else {
            flash_set('error', (string) $h['error']);
            redirect('tim.php');
        }
    } elseif ($aksi === 'reset') {
        $st = $pdo->prepare('SELECT username, nama FROM admin_users WHERE id = ?');
        $st->execute([$id]);
        $akun = $st->fetch(PDO::FETCH_ASSOC);
        $sandi = $akun ? admin_reset_sandi($pdo, $id) : null;
        if ($sandi) {
            security_log($pdo, 'admin_tim', $saya, 'reset sandi admin ' . $akun['username']);
            $sandiBaru = $sandi;
            $untuk = $akun;
        } else {
            flash_set('error', 'Akun tidak ditemukan.');
            redirect('tim.php');
        }
    } elseif ($aksi === 'peran') {
        $peranBaru = (string) ($_POST['peran'] ?? '');
        $h = admin_set_peran($pdo, $id, $peranBaru, (int) ($_SESSION['admin_id'] ?? 0));
        if ($h['ok']) {
            security_log($pdo, 'admin_tim', $saya, 'ganti peran admin id ' . $id . ' jadi ' . $peranBaru);
            flash_set('success', 'Peran diganti jadi ' . (ADMIN_PERAN[$peranBaru] ?? $peranBaru) . '. Berlaku di halaman berikutnya yang dia buka.');
        } else {
            flash_set('error', (string) $h['error']);
        }
        redirect('tim.php');
    } elseif ($aksi === 'hapus') {
        $h = admin_hapus($pdo, $id, (int) ($_SESSION['admin_id'] ?? 0));
        if ($h['ok']) {
            security_log($pdo, 'admin_tim', $saya, 'hapus akun admin ' . $h['akun']['username'] . ' (' . $h['akun']['peran'] . ')');
            flash_set('success', 'Akun ' . $h['akun']['nama'] . ' dihapus. Orangnya tidak bisa masuk lagi.');
        } else {
            flash_set('error', (string) $h['error']);
        }
        redirect('tim.php');
    } elseif ($aksi === 'aktif' || $aksi === 'nonaktif') {
        if ($id === (int) ($_SESSION['admin_id'] ?? 0) && $aksi === 'nonaktif') {
            flash_set('error', 'Kamu tidak bisa menonaktifkan akunmu sendiri.');
        } else {
            $h = admin_set_aktif($pdo, $id, $aksi === 'aktif');
            if ($h['ok']) {
                security_log($pdo, 'admin_tim', $saya, ($aksi === 'aktif' ? 'aktifkan' : 'nonaktifkan') . ' admin id ' . $id);
                flash_set('success', $aksi === 'aktif' ? 'Akun diaktifkan lagi.' : 'Akun dinonaktifkan. Orangnya tidak bisa masuk sampai diaktifkan lagi.');
            } else {
                flash_set('error', (string) $h['error']);
            }
        }
        redirect('tim.php');
    }
}

$flash = flash_get();
$daftar = admin_daftar($pdo);
$navAktif = 'tim';
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><meta name="robots" content="noindex">
<title>Tim Admin | Admin TemanCerita</title>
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
.ganti-peran select{font-size:13px;padding:5px 8px;border:1px solid #D5DCEA;border-radius:8px;background:#fff;font-family:inherit;}
</style>
</head>
<body>
<?php require __DIR__ . '/../includes/admin-nav.php'; ?>
<div class="wrap">
    <div class="judul">
        <div>
            <h1>Tim admin</h1>
            <div class="kecil">Tiap orang punya akun dan sandinya sendiri. Semua tindakan di admin tercatat atas nama akun yang dipakai.</div>
        </div>
    </div>

    <?php if ($flash): ?><div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div><?php endif; ?>

    <?php if ($sandiBaru && $untuk): ?>
        <div class="sandi-kotak">
            <div class="kecil" style="color:#1240A8;font-weight:600">SANDI SEMENTARA UNTUK <?= e(mb_strtoupper($untuk['nama'])) ?> (<?= e($untuk['username']) ?>)</div>
            <div class="sandi"><?= e($sandiBaru) ?></div>
            <div class="kecil" style="margin-top:6px">Hanya muncul sekali. Kirim ke orangnya lewat jalur pribadi. Begitu dia masuk, dia dipaksa mengganti sandi ini sebelum bisa membuka halaman lain.</div>
            <div class="kecil" style="margin-top:8px">Alamat masuk: <b><?= e(rtrim(APP_URL, '/')) ?>/admin/login.php</b> · Username: <b><?= e($untuk['username']) ?></b></div>
        </div>
    <?php endif; ?>

    <div class="kartu">
        <h2>Tambah akun</h2>
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="aksi" value="buat">
            <div class="baris">
                <div><label for="nama">Nama orangnya</label><input type="text" id="nama" name="nama" maxlength="60" required placeholder="misalnya Rina"></div>
                <div><label for="username">Username untuk masuk</label><input type="text" id="username" name="username" maxlength="30" required placeholder="huruf kecil, misalnya rina" pattern="[a-z0-9._-]{3,30}"></div>
            </div>
            <div class="baris">
                <div>
                    <label for="peran">Peran</label>
                    <select id="peran" name="peran">
                        <?php foreach (ADMIN_PERAN_KET as $kunciPeran => $ketPeran): ?>
                            <option value="<?= e($kunciPeran) ?>"><?= e($ketPeran) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div style="display:flex;align-items:flex-end"><button class="btn btn-primary" type="submit">Buat akun dan sandi sementara</button></div>
            </div>
        </form>
    </div>

    <div class="kartu">
        <h2>Daftar akun</h2>
        <div style="overflow-x:auto">
        <table>
            <thead><tr><th>Nama</th><th>Username</th><th>Peran</th><th>Status</th><th>Terakhir masuk</th><th style="width:220px">Tindakan</th></tr></thead>
            <tbody>
            <?php foreach ($daftar as $a): $saya = (int) $a['id'] === (int) ($_SESSION['admin_id'] ?? 0); ?>
                <tr>
                    <td><b><?= e($a['nama']) ?></b><?= $saya ? ' <span class="kecil">(kamu)</span>' : '' ?></td>
                    <td class="kecil"><?= e($a['username']) ?></td>
                    <td>
                        <?php if ($saya): ?>
                            <span class="tanda <?= $a['peran'] === 'pemilik' ? 'biru' : '' ?>"><?= e(ADMIN_PERAN[$a['peran']] ?? $a['peran']) ?></span>
                        <?php else: ?>
                            <form method="post" class="ganti-peran">
                                <?= csrf_field() ?><input type="hidden" name="aksi" value="peran"><input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
                                <select name="peran" aria-label="Peran <?= e($a['nama']) ?>" onchange="if (confirm('Ganti peran <?= e(addslashes($a['nama'])) ?> jadi ' + this.options[this.selectedIndex].text + '?')) { this.form.submit(); } else { this.value = this.dataset.awal; }" data-awal="<?= e($a['peran']) ?>">
                                    <?php foreach (ADMIN_PERAN as $kunciPeran => $labelPeran): ?>
                                        <option value="<?= e($kunciPeran) ?>"<?= $a['peran'] === $kunciPeran ? ' selected' : '' ?>><?= e($labelPeran) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </form>
                        <?php endif; ?>
                    </td>
                    <td>
                        <span class="tanda <?= (int) $a['aktif'] === 1 ? 'hijau' : 'merah' ?>"><?= (int) $a['aktif'] === 1 ? 'Aktif' : 'Nonaktif' ?></span>
                        <?php if ((int) $a['harus_ganti'] === 1): ?><span class="tanda kuning">belum ganti sandi</span><?php endif; ?>
                    </td>
                    <td class="kecil"><?= $a['terakhir_masuk'] ? e(date('j M Y H:i', strtotime((string) $a['terakhir_masuk']))) : 'belum pernah' ?></td>
                    <td>
                        <div style="display:flex;gap:6px;flex-wrap:wrap">
                            <form method="post" style="display:inline" onsubmit="return confirm('Buat sandi sementara baru untuk <?= e(addslashes($a['nama'])) ?>? Sandi lamanya langsung tidak berlaku.')">
                                <?= csrf_field() ?><input type="hidden" name="aksi" value="reset"><input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
                                <button type="submit" class="tombol-kecil">Reset sandi</button>
                            </form>
                            <?php if (!$saya): ?>
                                <form method="post" style="display:inline">
                                    <?= csrf_field() ?><input type="hidden" name="aksi" value="<?= (int) $a['aktif'] === 1 ? 'nonaktif' : 'aktif' ?>"><input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
                                    <button type="submit" class="tombol-kecil" style="<?= (int) $a['aktif'] === 1 ? 'color:#8A1C1C;border-color:#E0837C' : '' ?>"><?= (int) $a['aktif'] === 1 ? 'Nonaktifkan' : 'Aktifkan' ?></button>
                                </form>
                                <form method="post" style="display:inline" onsubmit="return confirm('Hapus akun <?= e(addslashes($a['nama'])) ?> (<?= e(addslashes($a['username'])) ?>) untuk selamanya? Orangnya tidak bisa masuk lagi dan akun ini tidak bisa dikembalikan. Kalau cuma sementara, pakai Nonaktifkan.')">
                                    <?= csrf_field() ?><input type="hidden" name="aksi" value="hapus"><input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
                                    <button type="submit" class="tombol-kecil" style="background:#FBE0E5;color:#8A1C1C;border-color:#E0837C">Hapus</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    </div>

    <div class="catatan">
        <b>Kalau ada karyawan yang keluar,</b> tekan Nonaktifkan (bisa diaktifkan lagi) atau Hapus (permanen), jangan bagikan sandi baru ke semua orang. <b>Admin order</b> hanya bisa membuka halaman Order (konfirmasi pembayaran, bukti transfer, alihkan dan ganti talent, refund) dan melihat Talent Aktif untuk menghubungi talent, tanpa bisa mengubah apa pun di sana. Penghasilan, penarikan, KTP, data talent, dan pengaturan tidak terlihat. Sandi bersama yang lama sudah tidak berlaku lagi untuk masuk, yang berlaku hanya akun per orang di daftar ini.
    </div>
</div>
</body>
</html>
