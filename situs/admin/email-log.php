<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin.php';
require_once __DIR__ . '/../includes/mailer.php';

$pdo = temancerita_db();
require_admin_login();

$flash = flash_get();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    if (($_POST['action'] ?? '') === 'kirim_ulang') {
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        require_once __DIR__ . '/../includes/otp.php';
        $peran = null; $akun = 0; $nama = '';
        foreach ([['customers', 'customer'], ['talents', 'talent']] as $t) {
            $q = $pdo->prepare('SELECT id, name FROM ' . $t[0] . ' WHERE email = ?');
            $q->execute([$email]);
            if ($r = $q->fetch()) { $peran = $t[1]; $akun = (int) $r['id']; $nama = $r['name']; break; }
        }
        if (!$peran) {
            flash_set('error', 'Email itu tidak terdaftar sebagai customer maupun talent.');
        } else {
            $pdo->prepare('UPDATE otp_codes SET used_at = NOW() WHERE email = ? AND used_at IS NULL')->execute([$email]);
            $res = otp_send($pdo, $peran, $akun, $email, $nama, 'verify');
            flash_set($res['success'] ? 'success' : 'error', $res['success']
                ? 'Kode baru sudah dikirim ke ' . $email
                : 'Masih gagal: ' . $res['error']);
        }
        redirect('email-log.php');
    }

    if (($_POST['action'] ?? '') === 'verifikasi_manual') {
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $ketemu = false;
        foreach (['customers', 'talents'] as $t) {
            $u = $pdo->prepare('UPDATE ' . $t . ' SET is_verified = 1 WHERE email = ?');
            $u->execute([$email]);
            if ($u->rowCount() > 0) { $ketemu = true; }
        }
        flash_set($ketemu ? 'success' : 'error', $ketemu
            ? 'Akun ' . $email . ' sudah ditandai terverifikasi. User bisa langsung login.'
            : 'Email itu tidak ditemukan, atau memang sudah terverifikasi.');
        redirect('email-log.php');
    }

    if (($_POST['action'] ?? '') === 'proses_antrean') {
        set_time_limit(300);
        $r = email_outbox_proses($pdo, 8);
        flash_set('success', 'Antrean diproses: ' . $r['terkirim'] . ' terkirim, ' . $r['gagal'] . ' ditunda, ' . $r['menyerah'] . ' menyerah.');
        redirect('email-log.php');
    }
}

$filter = $_GET['f'] ?? 'semua';
$where = $filter === 'gagal' ? 'WHERE berhasil = 0' : ($filter === 'sukses' ? 'WHERE berhasil = 1' : '');
$rows = $pdo->query('SELECT * FROM email_log ' . $where . ' ORDER BY id DESC LIMIT 100')->fetchAll();
$ring = email_log_ringkasan($pdo);
$antrean = email_outbox_ringkasan($pdo);
$cronKey = app_setting($pdo, 'cron_key', '');
$gagal24 = $ring['total_24j'] - $ring['sukses_24j'];
$persen = $ring['total_24j'] > 0 ? round($ring['sukses_24j'] / $ring['total_24j'] * 100) : 100;
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Log Pengiriman Email | Admin TemanCerita</title>
<link rel="stylesheet" href="../assets/css/style.css?v=<?= (int) @filemtime(__DIR__ . '/../assets/css/style.css') ?>">
<style>
body{margin:0;}
body{background:#F5F7FC;}
.wrap{max-width:1180px;margin:0 auto;padding:28px 20px 60px;}
.judul{display:flex;flex-wrap:wrap;gap:12px;align-items:center;justify-content:space-between;margin-bottom:22px;}
.judul h1{margin:0;font-size:26px;color:#0F2D8A;}
.kartu-baris{display:grid;gap:14px;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));margin-bottom:22px;}
.kartu{background:#fff;border:1px solid #E5E9F5;border-radius:14px;padding:18px 20px;}
.kartu .angka{font-size:26px;font-weight:700;color:#0F2D8A;line-height:1.2;}
.kartu .label{font-size:12.5px;color:#6B7280;margin-top:4px;}
.kartu.buruk .angka{color:#B3261E;}
.kartu.baik .angka{color:#12633A;}
.tab{display:flex;gap:8px;margin-bottom:16px;flex-wrap:wrap;}
.tab a{padding:8px 16px;border-radius:999px;border:1px solid #D5DCEA;color:#33415C;text-decoration:none;font-size:13px;background:#fff;}
.tab a.aktif{background:#0F2D8A;border-color:#0F2D8A;color:#fff;}
table{width:100%;border-collapse:collapse;background:#fff;border:1px solid #E5E9F5;border-radius:14px;overflow:hidden;font-size:13px;}
th{background:#0F2D8A;color:#fff;text-align:left;padding:12px 10px;font-size:12px;}
td{padding:11px 10px;border-bottom:1px solid #EEF1F8;vertical-align:top;}
.tanda{display:inline-block;padding:3px 10px;border-radius:999px;font-size:11px;font-weight:700;}
.ok{background:#D3F2DD;color:#12633A;}
.no{background:#FBD5D5;color:#8A1C1C;}
.kecil{color:#6B7280;font-size:12px;}
details summary{cursor:pointer;color:#0F2D8A;font-size:12px;}
pre{white-space:pre-wrap;word-break:break-word;background:#0F172A;color:#CBD5E1;padding:12px;border-radius:10px;font-size:11.5px;margin:8px 0 0;max-height:280px;overflow:auto;}
.kirim{display:flex;gap:8px;flex-wrap:wrap;align-items:center;background:#fff;border:1px solid #E5E9F5;border-radius:14px;padding:16px 18px;margin-bottom:22px;}
.kirim input{flex:1 1 260px;padding:10px 12px;border:1px solid #D5DCEA;border-radius:10px;font-size:14px;}
.alert{padding:12px 16px;border-radius:12px;margin-bottom:18px;font-size:14px;}
.alert-success{background:#D3F2DD;color:#12633A;}
.alert-error{background:#FBD5D5;color:#8A1C1C;}
</style>
</head>
<body>
<?php $navAktif = 'emaillog'; require __DIR__ . '/../includes/admin-nav.php'; ?>
<div class="wrap">
    <div class="judul">
        <div>
            <h1>Log Pengiriman Email</h1>
            <div class="kecil">Setiap kode verifikasi yang dikirim tercatat di sini, termasuk percakapan dengan server email kalau gagal.</div>
        </div>
        <a class="btn btn-outline" href="email-settings.php">Pengaturan Email</a>
    </div>

    <?php if ($flash): ?>
        <div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
    <?php endif; ?>

    <div class="kartu-baris">
        <div class="kartu"><div class="angka"><?= (int) $ring['total_24j'] ?></div><div class="label">Dikirim 24 jam terakhir</div></div>
        <div class="kartu baik"><div class="angka"><?= (int) $ring['sukses_24j'] ?></div><div class="label">Berhasil 24 jam terakhir</div></div>
        <div class="kartu <?= $gagal24 > 0 ? 'buruk' : '' ?>"><div class="angka"><?= (int) $gagal24 ?></div><div class="label">Gagal 24 jam terakhir</div></div>
        <div class="kartu"><div class="angka"><?= (int) $persen ?>%</div><div class="label">Tingkat keberhasilan</div></div>
        <div class="kartu"><div class="angka"><?= (int) $ring['total_1j'] ?></div><div class="label">Dikirim 1 jam terakhir</div></div>
        <div class="kartu <?= $antrean['antre'] > 0 ? 'buruk' : 'baik' ?>"><div class="angka"><?= (int) $antrean['antre'] ?></div><div class="label">Sedang mengantre</div></div>
    </div>

    <div class="kirim" style="background:#FFF7E6;border-color:#F5D08A">
        <div style="flex:1 1 320px">
            <strong>Antrean kirim ulang otomatis.</strong>
            <div class="kecil" style="margin-top:4px">Email yang ditolak server karena batas kirim masuk antrean dan dicoba lagi tiap beberapa menit. Antrean berjalan sendiri saat ada pengunjung, atau bisa dipaksa jalan sekarang.</div>
        </div>
        <form method="post" style="margin:0">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="proses_antrean">
            <button type="submit" class="btn btn-primary">Proses Antrean Sekarang</button>
        </form>
    </div>

    <form method="post" class="kirim">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="verifikasi_manual">
        <input type="email" name="email" placeholder="Tandai akun ini terverifikasi tanpa kode" required>
        <button type="submit" class="btn btn-outline">Verifikasi Manual</button>
        <span class="kecil">Untuk user yang sudah kamu pastikan asli lewat WhatsApp tapi emailnya bermasalah.</span>
    </form>

    <form method="post" class="kirim">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="kirim_ulang">
        <input type="email" name="email" placeholder="Kirim ulang kode ke alamat email user" required>
        <button type="submit" class="btn btn-primary">Kirim Ulang Kode</button>
        <span class="kecil">Dipakai kalau ada user yang mengeluh kodenya tidak masuk.</span>
    </form>

    <div class="tab">
        <a href="?f=semua" class="<?= $filter === 'semua' ? 'aktif' : '' ?>">Semua</a>
        <a href="?f=gagal" class="<?= $filter === 'gagal' ? 'aktif' : '' ?>">Hanya yang gagal</a>
        <a href="?f=sukses" class="<?= $filter === 'sukses' ? 'aktif' : '' ?>">Hanya yang berhasil</a>
    </div>

    <table>
        <thead>
            <tr>
                <th style="width:132px">Waktu</th>
                <th style="width:90px">Hasil</th>
                <th>Tujuan</th>
                <th style="width:82px">Keperluan</th>
                <th style="width:72px">Jalur</th>
                <th style="width:70px">Percobaan</th>
                <th style="width:74px">Lama</th>
                <th>Keterangan</th>
            </tr>
        </thead>
        <tbody>
        <?php if (!$rows): ?>
            <tr><td colspan="8" style="text-align:center;padding:40px;color:#6B7280">Belum ada catatan pengiriman.</td></tr>
        <?php endif; ?>
        <?php foreach ($rows as $r): ?>
            <tr>
                <td class="kecil"><?= date('d M H:i:s', strtotime($r['created_at'])) ?></td>
                <td><span class="tanda <?= $r['berhasil'] ? 'ok' : 'no' ?>"><?= $r['berhasil'] ? 'Terkirim' : 'Gagal' ?></span></td>
                <td><?= e($r['tujuan']) ?></td>
                <td class="kecil"><?= e($r['keperluan'] ?: '-') ?></td>
                <td class="kecil"><?= e($r['rute'] ?? 'massal') ?></td>
                <td style="text-align:center"><?= (int) $r['percobaan'] ?>x</td>
                <td class="kecil"><?= number_format($r['lama_ms'] / 1000, 1) ?>s</td>
                <td>
                    <?= e($r['pesan_error'] ?: 'Tidak ada masalah') ?>
                    <?php if (!empty($r['percakapan'])): ?>
                        <details><summary>Lihat percakapan server</summary><pre><?= e($r['percakapan']) ?></pre></details>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
</body>
</html>
