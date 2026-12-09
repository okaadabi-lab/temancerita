<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin.php';
require_once __DIR__ . '/../includes/mailer.php';
require_once __DIR__ . '/../includes/security.php';

$pdo = temancerita_db();
require_admin_login();
$flash = flash_get();

$riwayat = admin_login_riwayat($pdo, 30);
$filter = $_GET['f'] ?? 'semua';
$where = '';
if ($filter === 'admin') { $where = "WHERE jenis LIKE 'admin_%'"; }
if ($filter === 'bot') { $where = "WHERE jenis IN ('daftar_ditolak','daftar_dibatasi','otp_dibatasi')"; }
$rows = $pdo->query('SELECT * FROM security_log ' . $where . ' ORDER BY id DESC LIMIT 150')->fetchAll();

$ringkas = $pdo->query("SELECT
  SUM(created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR) AND jenis = 'admin_login_ok') AS masuk_ok,
  SUM(created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR) AND jenis IN ('admin_login_fail','admin_otp_wrong','admin_login_blocked')) AS masuk_gagal,
  SUM(created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR) AND jenis IN ('daftar_ditolak','daftar_dibatasi')) AS bot,
  SUM(created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR) AND jenis = 'otp_dibatasi') AS otp
  FROM security_log")->fetch();

$label = [
  'admin_login_ok' => ['Admin masuk', 'ok'], 'admin_password_ok' => ['Password benar, kode dikirim', 'info'],
  'admin_login_fail' => ['Password admin salah', 'no'], 'admin_otp_wrong' => ['Kode admin salah', 'no'], 'admin_pengaturan_dihapus' => ['Pengaturan dihapus', 'info'],
  'admin_otp_locked' => ['Kode salah 5x, dikunci', 'no'], 'admin_login_blocked' => ['Diblokir, terlalu banyak coba', 'no'],
  'admin_otp_send_fail' => ['Kode gagal dikirim', 'no'], 'admin_otp_email_diubah' => ['Email kode diubah', 'info'],
  'daftar_ditolak' => ['Pendaftaran ditolak (bot)', 'no'], 'daftar_dibatasi' => ['Pendaftaran dibatasi (IP)', 'no'],
  'otp_dibatasi' => ['Permintaan kode dibatasi', 'no'],
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><meta name="robots" content="noindex">
<title>Keamanan | Admin TemanCerita</title>
<link rel="stylesheet" href="../assets/css/style.css?v=<?= (int) @filemtime(__DIR__ . '/../assets/css/style.css') ?>">
<style>
body{margin:0;}
body{background:#F5F7FC;}
.wrap{max-width:1100px;margin:0 auto;padding:26px 20px 70px;}
.judul{display:flex;flex-wrap:wrap;gap:12px;align-items:center;justify-content:space-between;margin-bottom:20px;}
.judul h1{margin:0;font-size:25px;color:#0F2D8A;}
.kecil{color:#6B7280;font-size:12.5px;}
.kartu{background:#fff;border:1px solid #E5E9F5;border-radius:14px;padding:20px 22px;margin-bottom:16px;}
.kartu h2{margin:0 0 8px;font-size:17px;color:#0F2D8A;}
.angka-baris{display:grid;gap:12px;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));margin-bottom:16px;}
.angka-kartu{background:#fff;border:1px solid #E5E9F5;border-radius:14px;padding:16px 18px;}
.angka-kartu b{display:block;font-size:24px;color:#0F2D8A;line-height:1.2;}
.angka-kartu.merah b{color:#B3261E;}.angka-kartu.hijau b{color:#12633A;}
.tab{display:flex;gap:8px;margin-bottom:14px;flex-wrap:wrap;}
.tab a{padding:8px 16px;border-radius:999px;border:1px solid #D5DCEA;color:#33415C;text-decoration:none;font-size:13px;background:#fff;}
.tab a.aktif{background:#0F2D8A;border-color:#0F2D8A;color:#fff;}
table{width:100%;border-collapse:collapse;background:#fff;border:1px solid #E5E9F5;border-radius:14px;overflow:hidden;font-size:13px;}
th{background:#0F2D8A;color:#fff;text-align:left;padding:11px 10px;font-size:12px;}
td{padding:10px;border-bottom:1px solid #EEF1F8;vertical-align:top;}
.tanda{display:inline-block;padding:3px 10px;border-radius:999px;font-size:11px;font-weight:700;}
.ok{background:#D3F2DD;color:#12633A;}.no{background:#FBD5D5;color:#8A1C1C;}.info{background:#EEF2FB;color:#0F2D8A;}
table{margin-bottom:4px;}
.alert{padding:12px 16px;border-radius:12px;margin-bottom:16px;font-size:14px;}
.alert-success{background:#D3F2DD;color:#12633A;}.alert-error{background:#FBD5D5;color:#8A1C1C;}
ul.cek{margin:8px 0 0;padding-left:20px;font-size:13.5px;line-height:1.8;color:#33415C;}
</style>
</head>
<body>
<?php $navAktif = 'keamanan'; require __DIR__ . '/../includes/admin-nav.php'; ?>
<div class="wrap">
    <div class="judul">
        <div><h1>Keamanan</h1><div class="kecil">Siapa yang mencoba masuk, dari mana, dan apa yang ditolak sistem.</div></div>
    </div>
    <?php if ($flash): ?><div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div><?php endif; ?>

    <div class="angka-baris">
        <div class="angka-kartu hijau"><b><?= (int) $ringkas['masuk_ok'] ?></b><span class="kecil">Admin masuk, 24 jam</span></div>
        <div class="angka-kartu <?= (int) $ringkas['masuk_gagal'] > 0 ? 'merah' : '' ?>"><b><?= (int) $ringkas['masuk_gagal'] ?></b><span class="kecil">Percobaan masuk gagal</span></div>
        <div class="angka-kartu <?= (int) $ringkas['bot'] > 0 ? 'merah' : '' ?>"><b><?= (int) $ringkas['bot'] ?></b><span class="kecil">Pendaftaran ditolak (bot)</span></div>
        <div class="angka-kartu"><b><?= (int) $ringkas['otp'] ?></b><span class="kecil">Permintaan kode dibatasi</span></div>
    </div>

    <div class="kartu">
        <h2>Siapa yang masuk admin panel</h2>
        <p class="kecil" style="margin:0 0 12px">30 login terakhir, berhasil maupun gagal. Setiap login juga dikabarkan ke email pemilik.</p>
        <table>
            <thead><tr><th style="width:150px">Waktu</th><th style="width:170px">Hasil</th><th style="width:140px">Username</th><th style="width:150px">IP</th><th>Perangkat</th></tr></thead>
            <tbody>
            <?php if (!$riwayat): ?><tr><td colspan="5" style="text-align:center;padding:28px;color:#6B7280">Belum ada catatan login.</td></tr><?php endif; ?>
            <?php foreach ($riwayat as $r): $lb = $label[$r['jenis']] ?? [$r['jenis'], 'info']; ?>
                <tr>
                    <td class="kecil"><?= date('d M Y H:i:s', strtotime($r['created_at'])) ?></td>
                    <td><span class="tanda <?= e($lb[1]) ?>"><?= e($lb[0]) ?></span></td>
                    <td><?= e($r['identitas']) ?></td>
                    <td class="kecil"><?= e($r['ip']) ?></td>
                    <td class="kecil"><?= e(perangkat_ringkas($r['agen'])) ?><br><span style="color:#9AA3B8"><?= e(mb_substr((string) $r['agen'], 0, 80)) ?></span></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <div class="kartu">
        <h2>Yang sudah aktif</h2>
        <ul class="cek">
            <li>Login admin dengan password, maksimal 6 percobaan per 15 menit per IP. Setiap login dicatat (siapa, kapan, perangkat, IP) dan dikabarkan ke email pemilik.</li>
            <li>Sesi admin putus otomatis setelah 60 menit tidak aktif atau 8 jam total, dan ditolak kalau berpindah perangkat.</li>
            <li>Pendaftaran: kolom umpan anti bot, form yang dikirim kurang dari 3 detik ditolak, maksimal 5 pendaftaran per jam per IP.</li>
            <li>Permintaan kode verifikasi: maksimal 10 per jam per IP.</li>
            <li>Header HSTS, CSP, Permissions-Policy, X-Frame-Options, nosniff. Versi PHP disembunyikan.</li>
            <li>Folder includes, sql, tests, tools, file README dan file tersembunyi tidak bisa diakses dari luar.</li>
            <li>Foto upload dicek isinya (bukan cuma ekstensi), nama acak, folder upload tidak bisa menjalankan skrip.</li>
        </ul>
    </div>

    <div class="tab">
        <a href="?f=semua" class="<?= $filter === 'semua' ? 'aktif' : '' ?>">Semua</a>
        <a href="?f=admin" class="<?= $filter === 'admin' ? 'aktif' : '' ?>">Login admin</a>
        <a href="?f=bot" class="<?= $filter === 'bot' ? 'aktif' : '' ?>">Ditolak / dibatasi</a>
    </div>
    <table>
        <thead><tr><th style="width:130px">Waktu</th><th style="width:210px">Kejadian</th><th>Identitas</th><th style="width:130px">IP</th><th>Keterangan</th></tr></thead>
        <tbody>
        <?php if (!$rows): ?><tr><td colspan="5" style="text-align:center;padding:36px;color:#6B7280">Belum ada catatan.</td></tr><?php endif; ?>
        <?php foreach ($rows as $r): $lb = $label[$r['jenis']] ?? [$r['jenis'], 'info']; ?>
            <tr>
                <td class="kecil"><?= date('d M H:i:s', strtotime($r['created_at'])) ?></td>
                <td><span class="tanda <?= e($lb[1]) ?>"><?= e($lb[0]) ?></span></td>
                <td><?= e($r['identitas']) ?></td>
                <td class="kecil"><?= e($r['ip']) ?></td>
                <td class="kecil"><?= e($r['keterangan']) ?><?php if ($r['agen']): ?><br><span style="color:#9AA3B8"><?= e(mb_substr($r['agen'], 0, 70)) ?></span><?php endif; ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
</body>
</html>
