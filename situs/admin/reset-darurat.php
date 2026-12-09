<?php
/**
 * Admin - Reset sandi darurat, tanpa email.
 *
 * Dipakai kalau jalur email sedang bermasalah, misalnya jatah harian penyedia
 * habis, sementara ada talent yang tidak bisa masuk. Admin membuat sandi
 * sementara di sini, lalu mengirimkannya sendiri lewat WhatsApp.
 *
 * Sandinya hanya ditampilkan satu kali, tepat setelah dibuat. Tidak disimpan
 * dalam bentuk terbaca di mana pun, dan tidak bisa dilihat lagi setelah
 * halaman berpindah. Setiap pembuatan dicatat di security_log.
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin.php';
require_once __DIR__ . '/../includes/security.php';

$pdo = temancerita_db();
require_admin_login();

$flash = flash_get();
$cari = trim((string) ($_GET['cari'] ?? ''));
$sandiBaru = null;
$talentBaru = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    if (($_POST['aksi'] ?? '') === 'buat') {
        $id = (int) ($_POST['talent_id'] ?? 0);
        $stmt = $pdo->prepare('SELECT id, name, email, phone FROM talents WHERE id = ?');
        $stmt->execute([$id]);
        $t = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$t) {
            flash_set('error', 'Talent tidak ditemukan.');
            redirect('reset-darurat.php');
        }
        $sandi = sandi_sementara();
        $upd = $pdo->prepare('UPDATE talents SET password_hash = ? WHERE id = ?');
        $upd->execute([password_hash($sandi, PASSWORD_DEFAULT), $id]);
        security_log($pdo, 'admin_reset_sandi', admin_nama_aktif(), 'talent id ' . $id . ' (' . $t['email'] . ')');
        $sandiBaru = $sandi;
        $talentBaru = $t;
    }
}

/**
 * Talent yang pernah meminta kode reset tapi tidak pernah berhasil menggantinya.
 * Dipakai untuk menyapu sisa korban galat di halaman reset password yang baru
 * saja diperbaiki, supaya tidak ada yang tertinggal diam-diam.
 */
$tersendat = [];
try {
    $tersendat = $pdo->query(
        "SELECT t.id, t.name, t.email, t.phone, t.photo_path,
                COUNT(o.id) AS permintaan, MAX(o.created_at) AS terakhir
           FROM otp_codes o
           JOIN talents t ON t.email = o.email COLLATE utf8mb4_unicode_ci
          WHERE o.purpose = 'reset' AND o.created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
          GROUP BY t.id, t.name, t.email, t.phone, t.photo_path
         HAVING SUM(o.used_at IS NOT NULL) = 0
          ORDER BY terakhir DESC
          LIMIT 200"
    )->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $tersendat = [];
}

$hasil = [];
if ($cari !== '') {
    $stmt = $pdo->prepare(
        'SELECT id, name, email, phone, city, is_approved FROM talents
          WHERE name LIKE ? OR email LIKE ? OR phone LIKE ?
          ORDER BY name LIMIT 25'
    );
    $k = '%' . $cari . '%';
    $stmt->execute([$k, $k, $k]);
    $hasil = $stmt->fetchAll(PDO::FETCH_ASSOC);
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><meta name="robots" content="noindex">
<title>Reset Sandi Darurat | Admin TemanCerita</title>
<link rel="stylesheet" href="../assets/css/style.css?v=<?= (int) @filemtime(__DIR__ . '/../assets/css/style.css') ?>">
<style>
body{margin:0;}
body{background:#F5F7FC;}
.wrap{max-width:880px;margin:0 auto;padding:26px 20px 70px;}
.judul{display:flex;flex-wrap:wrap;gap:12px;align-items:center;justify-content:space-between;margin-bottom:20px;}
.judul h1{margin:0;font-size:25px;color:#0F2D8A;}
.kecil{color:#6B7280;font-size:12.5px;}
.kartu{background:#fff;border:1px solid #E5E9F5;border-radius:14px;padding:20px 22px;margin-bottom:16px;}
.kartu h2{margin:0 0 10px;font-size:17px;color:#0F2D8A;}
.alert{padding:12px 16px;border-radius:12px;margin-bottom:16px;font-size:14px;}
.alert-success{background:#D3F2DD;color:#12633A;}.alert-error{background:#FBD5D5;color:#8A1C1C;}
input[type=text]{padding:10px 12px;border:1px solid #D5DCEA;border-radius:10px;font-size:14px;font-family:inherit;}
table{width:100%;border-collapse:collapse;font-size:13.5px;}
td,th{padding:10px 8px;border-bottom:1px solid #EEF1F8;text-align:left;vertical-align:middle;}
th{font-size:12px;text-transform:uppercase;letter-spacing:.4px;color:#6B7280;}
.sandi-kotak{background:#EEF6FF;border:2px solid #1848CC;border-radius:14px;padding:20px 22px;margin-bottom:16px;}
.sandi{font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:30px;font-weight:700;color:#0F2D8A;letter-spacing:2px;}
.pesan{background:#F8FAFF;border:1px solid #E5E9F5;border-radius:10px;padding:12px 14px;font-size:13.5px;line-height:1.7;color:#1F2A44;white-space:pre-wrap;margin-top:12px;}
.peringatan{background:#FFF7E8;border:1px solid #E9C9A4;border-radius:12px;padding:14px 16px;font-size:13.5px;color:#9A5B00;line-height:1.7;}
</style>
</head>
<body>
<?php $navAktif = 'reset'; require __DIR__ . '/../includes/admin-nav.php'; ?>
<div class="wrap">
    <div class="judul">
        <div>
            <h1>Reset sandi darurat</h1>
            <div class="kecil">Untuk talent yang tidak bisa masuk saat email sedang bermasalah. Sandinya dikirim sendiri lewat WhatsApp.</div>
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap">
            <a class="btn btn-outline" href="email-log.php">Log Email</a>
        </div>
    </div>

    <?php if ($flash): ?><div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div><?php endif; ?>

    <?php if ($sandiBaru && $talentBaru): ?>
        <div class="sandi-kotak">
            <div class="kecil" style="color:#1240A8;font-weight:600;">SANDI SEMENTARA UNTUK <?= e(strtoupper($talentBaru['name'])) ?></div>
            <div class="sandi"><?= e($sandiBaru) ?></div>
            <div class="kecil" style="margin-top:6px;">Sandi lama sudah tidak berlaku. Angka ini hanya muncul sekali, begitu halaman berpindah tidak bisa dilihat lagi.</div>
            <div class="pesan">Halo <?= e($talentBaru['name']) ?>, ini dari tim TemanCerita.

Kami sudah buatkan sandi sementara untuk akun kamu karena email kode reset sedang bermasalah.

Email: <?= e($talentBaru['email']) ?>

Sandi sementara: <?= e($sandiBaru) ?>

Cara pakainya: buka temanceritaa.com, tekan Masuk, pilih tab Masuk Talent, lalu isi dengan email dan sandi di atas.

Begitu berhasil masuk, langsung ganti sandinya lewat tab Profil dan Akun ya, supaya akunmu aman.</div>
            <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:12px;align-items:center;">
                <button class="btn btn-primary" type="button" onclick="salinPesan(this)">Salin pesan WhatsApp</button>
                <a class="btn btn-outline" href="https://wa.me/<?= e(preg_replace('/[^0-9]/', '', normalize_id_phone((string) $talentBaru['phone']) ?? '')) ?>" target="_blank" rel="noopener">Buka chat WhatsApp</a>
                <span class="kecil"><?= e($talentBaru['phone']) ?></span>
            </div>
        </div>
        <script>
        function salinPesan(tombol) {
            var teks = document.querySelector('.pesan').innerText;
            navigator.clipboard.writeText(teks).then(function () {
                var asli = tombol.textContent;
                tombol.textContent = 'Tersalin';
                setTimeout(function () { tombol.textContent = asli; }, 1800);
            });
        }
        </script>
    <?php endif; ?>

    <?php if ($tersendat): ?>
    <div class="kartu">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:6px">
            <h2 style="margin:0">Belum berhasil ganti password (<?= count($tersendat) ?>)</h2>
            <span class="kecil">7 hari terakhir</span>
        </div>
        <p class="kecil" style="margin:0 0 12px;line-height:1.7">Mereka sudah meminta kode reset tapi tidak pernah sampai selesai. Sekarang halamannya sudah diperbaiki, jadi kebanyakan tinggal mencoba lagi sendiri. Yang tidak merespons, langsung buatkan sandi sementara dari sini.</p>
        <div style="overflow-x:auto">
        <table>
            <thead><tr><th>Talent</th><th>Nomor HP</th><th>Minta kode</th><th style="width:210px">Tindakan</th></tr></thead>
            <tbody>
            <?php foreach ($tersendat as $t): $waT = normalize_id_phone((string) $t['phone']); ?>
                <tr>
                    <td><div style="display:flex;gap:10px;align-items:center"><?= foto_talent($t, 34, '../') ?><div><b><?= e($t['name']) ?></b><br><span class="kecil"><?= e($t['email']) ?></span></div></div></td>
                    <td class="kecil"><?= e((string) $t['phone']) ?></td>
                    <td class="kecil"><?= (int) $t['permintaan'] ?>x<br><?= e(date('j M H:i', strtotime((string) $t['terakhir']))) ?></td>
                    <td>
                        <div style="display:flex;gap:6px;flex-wrap:wrap">
                            <form method="post" onsubmit="return confirm('Buat sandi sementara untuk <?= e(addslashes($t['name'])) ?>? Sandi lamanya langsung tidak berlaku.');">
                                <?= csrf_field() ?>
                                <input type="hidden" name="aksi" value="buat">
                                <input type="hidden" name="talent_id" value="<?= (int) $t['id'] ?>">
                                <button class="btn btn-outline" style="padding:6px 12px;font-size:13px" type="submit">Buat sandi</button>
                            </form>
                            <?php if ($waT !== null): ?>
                                <a class="btn btn-outline" style="padding:6px 12px;font-size:13px" target="_blank" rel="noopener" href="https://wa.me/<?= e($waT) ?>?text=<?= rawurlencode('Halo ' . explode(' ', trim((string) $t['name']))[0] . ', ini tim TemanCerita. Lupa password sudah bisa dipakai lagi, silakan coba sekali lagi di temanceritaa.com. Kalau masih belum bisa, balas chat ini ya, nanti kami bantu.') ?>">Chat</a>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    </div>
    <?php endif; ?>

    <div class="kartu">
        <h2>Cari talent</h2>
        <form method="get" style="display:flex;gap:8px;flex-wrap:wrap;">
            <input type="text" name="cari" value="<?= e($cari) ?>" placeholder="Nama, email, atau nomor HP" style="flex:1;min-width:240px;" autofocus>
            <button class="btn btn-primary" type="submit">Cari</button>
        </form>

        <?php if ($cari !== '' && !$hasil): ?>
            <p class="kecil" style="margin-top:14px;">Tidak ada talent yang cocok. Coba potongan nama atau alamat emailnya saja.</p>
        <?php elseif ($hasil): ?>
            <div style="overflow-x:auto;margin-top:14px;">
            <table>
                <thead><tr><th>Nama</th><th>Kota</th><th>HP</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($hasil as $t): ?>
                    <tr>
                        <td><b><?= e($t['name']) ?></b><br><span class="kecil"><?= e($t['email']) ?></span></td>
                        <td class="kecil"><?= e((string) $t['city']) ?></td>
                        <td class="kecil"><?= e((string) $t['phone']) ?></td>
                        <td>
                            <form method="post" onsubmit="return confirm('Buat sandi sementara untuk <?= e(addslashes($t['name'])) ?>? Sandi lamanya langsung tidak berlaku.');">
                                <?= csrf_field() ?>
                                <input type="hidden" name="aksi" value="buat">
                                <input type="hidden" name="talent_id" value="<?= (int) $t['id'] ?>">
                                <button class="btn btn-outline" style="padding:6px 12px;font-size:13px;" type="submit">Buat sandi</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            </div>
        <?php endif; ?>
    </div>

    <div class="peringatan">
        <b>Pakai ini seperlunya saja.</b> Setiap pembuatan sandi tercatat di log keamanan lengkap dengan siapa yang membuat dan untuk siapa. Pastikan kamu benar-benar yakin orang yang meminta adalah pemilik akunnya, misalnya dengan mencocokkan nomor WhatsApp yang menghubungi dengan nomor yang terdaftar. Kalau ragu, minta dia menunggu sampai jalur email pulih.
    </div>
</div>
</body>
</html>
