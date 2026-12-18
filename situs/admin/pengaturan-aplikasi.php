<?php
/**
 * Admin - Kunci aplikasi HP: telepon (Agora) dan notifikasi (Firebase).
 *
 * Kunci rahasia ditempel di sini oleh pemilik, disimpan di app_settings, dan
 * tidak pernah ditampilkan kembali. Kotaknya selalu kosong; dibiarkan kosong
 * berarti kunci lama tetap dipakai. Sama dengan halaman Notifikasi Telegram.
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/mailer.php';
require_once __DIR__ . '/../includes/push.php';
require_once __DIR__ . '/../includes/aplikasi-versi.php';

$pdo = temancerita_db();
require_admin_login();
require_admin_pemilik();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $aksi = (string) ($_POST['aksi'] ?? '');

    if ($aksi === 'agora') {
        $id = strtolower(trim((string) ($_POST['agora_app_id'] ?? '')));
        $cert = strtolower(trim((string) ($_POST['agora_app_cert'] ?? '')));
        $galat = [];
        if ($id !== '' && !preg_match('/^[a-f0-9]{32}$/', $id)) {
            $galat[] = 'App ID tidak dikenali. Bentuknya 32 huruf/angka (0-9, a-f).';
        }
        if ($cert !== '' && !preg_match('/^[a-f0-9]{32}$/', $cert)) {
            $galat[] = 'App Certificate tidak dikenali. Bentuknya 32 huruf/angka (0-9, a-f).';
        }
        if ($galat) {
            flash_set('error', implode(' ', $galat));
            redirect('pengaturan-aplikasi.php');
        }
        if ($id !== '') {
            app_setting_save($pdo, 'agora_app_id', $id);
        }
        if ($cert !== '') {
            app_setting_save($pdo, 'agora_app_cert', $cert);
        }
        security_log($pdo, 'admin_ubah_agora', admin_nama_aktif(), ($id !== '' ? 'app id diganti' : '') . ($cert !== '' ? ' certificate diganti' : ''));
        flash_set('success', 'Kunci Agora tersimpan.');
        redirect('pengaturan-aplikasi.php');
    }

    if ($aksi === 'fcm') {
        $mentah = trim((string) ($_POST['fcm_json'] ?? ''));
        if (!empty($_FILES['fcm_berkas']['tmp_name']) && is_uploaded_file((string) $_FILES['fcm_berkas']['tmp_name'])) {
            $mentah = trim((string) file_get_contents((string) $_FILES['fcm_berkas']['tmp_name']));
        }
        if ($mentah === '') {
            flash_set('error', 'Pilih berkas JSON kunci akun layanan dulu.');
            redirect('pengaturan-aplikasi.php');
        }
        $sa = json_decode($mentah, true);
        if (!is_array($sa) || ($sa['type'] ?? '') !== 'service_account' || empty($sa['private_key']) || empty($sa['client_email']) || empty($sa['project_id'])) {
            flash_set('error', 'Berkas itu bukan kunci akun layanan Firebase. Ambil dari Project settings → Service accounts → Generate new private key.');
            redirect('pengaturan-aplikasi.php');
        }
        if (!openssl_pkey_get_private((string) $sa['private_key'])) {
            flash_set('error', 'Kunci di dalam berkas itu rusak atau terpotong.');
            redirect('pengaturan-aplikasi.php');
        }
        $ringkas = json_encode([
            'type' => 'service_account',
            'project_id' => $sa['project_id'],
            'client_email' => $sa['client_email'],
            'private_key' => $sa['private_key'],
        ]);
        app_setting_save($pdo, 'fcm_service_account', (string) $ringkas);
        $uji = push_fcm_akses(json_decode((string) $ringkas, true));
        security_log($pdo, 'admin_ubah_fcm', admin_nama_aktif(), 'project=' . $sa['project_id']);
        flash_set($uji !== '' ? 'success' : 'error', $uji !== ''
            ? 'Kunci Firebase tersimpan dan berhasil terhubung ke Google. Notifikasi aplikasi siap.'
            : 'Kunci tersimpan, tetapi Google menolaknya. Pastikan berkasnya dari project ' . e((string) $sa['project_id']) . ' dan belum dihapus.');
        redirect('pengaturan-aplikasi.php');
    }

    if ($aksi === 'versi') {
        $min = trim((string) ($_POST['apl_versi_minimal'] ?? ''));
        $baru = trim((string) ($_POST['apl_versi_terbaru'] ?? ''));
        $link = trim((string) ($_POST['apl_link_unduh'] ?? ''));
        $galat = [];
        foreach ([[$min, 'Versi minimal'], [$baru, 'Versi terbaru']] as [$v, $nama]) {
            if ($v !== '' && !apl_versi_valid($v)) {
                $galat[] = $nama . ' harus berbentuk angka.angka.angka, misalnya 2.8.0.';
            }
        }
        if ($min !== '' && $baru !== '' && apl_versi_valid($min) && apl_versi_valid($baru) && version_compare($min, $baru, '>')) {
            $galat[] = 'Versi minimal tidak boleh lebih tinggi dari versi terbaru.';
        }
        if ($link !== '' && preg_match('~^https://[^\s<>"]+$~', $link) !== 1) {
            $galat[] = 'Link unduh harus diawali https://';
        }
        if ($galat) {
            flash_set('error', implode(' ', $galat));
            redirect('pengaturan-aplikasi.php');
        }
        app_setting_save($pdo, 'apl_versi_minimal', $min);
        app_setting_save($pdo, 'apl_versi_terbaru', $baru);
        app_setting_save($pdo, 'apl_link_unduh', $link);
        security_log($pdo, 'admin_ubah_versi_apl', admin_nama_aktif(), 'minimal=' . ($min ?: '-') . ' terbaru=' . ($baru ?: '-'));
        flash_set('success', 'Pengaturan versi tersimpan.' . ($min !== '' ? ' Aplikasi di bawah ' . $min . ' sekarang wajib update.' : ''));
        redirect('pengaturan-aplikasi.php');
    }

    /* Email akun aplikasi yang melihat menu Panel Admin (18 Des 2026). */
    if ($aksi === 'email_admin') {
        $daftar = apl_email_admin_rapikan((string) ($_POST['apl_email_admin'] ?? ''));
        app_setting_save($pdo, 'apl_email_admin', implode(', ', $daftar));
        security_log($pdo, 'admin_ubah_email_admin_apl', admin_nama_aktif(), count($daftar) . ' email');
        flash_set('success', 'Daftar email Panel Admin tersimpan.');
        redirect('pengaturan-aplikasi.php');
    }

    if ($aksi === 'uji_agora') {
        require_once __DIR__ . '/../includes/sesi.php';
        if (!sesi_agora_siap($pdo)) {
            flash_set('error', 'Isi App ID dan App Certificate dulu.');
        } else {
            require_once __DIR__ . '/../includes/agora/RtcTokenBuilder2.php';
            $t = RtcTokenBuilder2::buildTokenWithUid((string) app_setting($pdo, 'agora_app_id'), (string) app_setting($pdo, 'agora_app_cert'), 'uji', 1, 1, 60, 60);
            flash_set(str_starts_with($t, '007') ? 'success' : 'error', str_starts_with($t, '007')
                ? 'Token Agora berhasil dibuat. Server siap melayani telepon di aplikasi.'
                : 'Token gagal dibuat. Periksa lagi App ID dan Certificate.');
        }
        redirect('pengaturan-aplikasi.php');
    }
}

$flash = flash_get();
$adaAgoraId = preg_match('/^[a-f0-9]{32}$/', (string) app_setting($pdo, 'agora_app_id', '')) === 1;
$adaAgoraCert = preg_match('/^[a-f0-9]{32}$/', (string) app_setting($pdo, 'agora_app_cert', '')) === 1;
$sa = json_decode((string) app_setting($pdo, 'fcm_service_account', ''), true);
$adaFcm = is_array($sa) && !empty($sa['client_email']);
$vMin = trim((string) app_setting($pdo, 'apl_versi_minimal', ''));
$vBaru = trim((string) app_setting($pdo, 'apl_versi_terbaru', ''));
$vLink = trim((string) app_setting($pdo, 'apl_link_unduh', ''));
$emailAdmin = implode(', ', apl_email_admin($pdo));
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><meta name="robots" content="noindex">
<title>Aplikasi HP | Admin TemanCerita</title>
<link rel="stylesheet" href="../assets/css/style.css?v=<?= (int) @filemtime(__DIR__ . '/../assets/css/style.css') ?>">
<style>
body{margin:0;background:#F5F7FC;}
.wrap{max-width:860px;margin:0 auto;padding:26px 20px 70px;}
h1{margin:0 0 4px;font-size:25px;color:#0F2D8A;}
h2{font-size:17px;color:#0F2D8A;margin:0 0 10px;display:flex;gap:10px;align-items:center;}
.kecil{color:#6B7280;font-size:12.5px;line-height:1.6;}
.kartu{background:#fff;border:1px solid #E5E9F5;border-radius:14px;padding:22px 24px;margin:16px 0;}
.alert{padding:12px 16px;border-radius:12px;margin:16px 0;font-size:14px;}
.alert-success{background:#DCE8FF;color:#10306F;}.alert-error{background:#FBD5D5;color:#8A1C1C;}
label{display:block;font-size:13px;font-weight:600;color:#33415C;margin:14px 0 6px;}
input[type=text],input[type=password]{width:100%;box-sizing:border-box;padding:10px 12px;border:1px solid #D5DCEA;border-radius:10px;font-size:14px;font-family:ui-monospace,Menlo,monospace;}
input[type=file]{font-size:14px;}
ol{padding-left:20px;margin:0;}
ol li{margin-bottom:8px;font-size:14px;line-height:1.65;color:#33415C;}
.status{display:inline-block;font-size:11.5px;font-weight:700;padding:3px 10px;border-radius:999px;}
.status.nyala{background:#DCE8FF;color:#10306F;}.status.mati{background:#EEF1F8;color:#6B7280;}
.baris-tombol{display:flex;gap:8px;flex-wrap:wrap;margin-top:16px;}
</style>
</head>
<body>
<?php $navAktif = 'aplikasi'; require __DIR__ . '/../includes/admin-nav.php'; ?>
<div class="wrap">
    <h1>Aplikasi HP</h1>
    <div class="kecil">Kunci untuk telepon di dalam aplikasi (Agora), notifikasi HP (Firebase), dan versi aplikasi. Kunci tidak pernah ditampilkan lagi setelah disimpan.</div>

    <?php if ($flash): ?><div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div><?php endif; ?>

    <div class="kartu">
        <h2>Telepon &amp; video call (Agora) <span class="status <?= $adaAgoraId && $adaAgoraCert ? 'nyala' : 'mati' ?>"><?= $adaAgoraId && $adaAgoraCert ? 'SIAP' : 'BELUM' ?></span></h2>
        <form method="post" autocomplete="off">
            <?= csrf_field() ?>
            <input type="hidden" name="aksi" value="agora">
            <label for="aid">App ID <?= $adaAgoraId ? '<span class="kecil">(sudah tersimpan, kosongkan kalau tidak diganti)</span>' : '' ?></label>
            <input id="aid" type="text" name="agora_app_id" value="" placeholder="<?= $adaAgoraId ? '••••••••••••••••' : '32 karakter dari Agora Console' ?>" spellcheck="false">
            <label for="acert">App Certificate <?= $adaAgoraCert ? '<span class="kecil">(sudah tersimpan, kosongkan kalau tidak diganti)</span>' : '' ?></label>
            <input id="acert" type="password" name="agora_app_cert" value="" autocomplete="new-password" placeholder="<?= $adaAgoraCert ? '••••••••••••••••' : 'klik Reveal di Agora Console, salin, tempel' ?>" spellcheck="false">
            <div class="baris-tombol"><button type="submit" class="btn btn-primary">Simpan</button></div>
        </form>
        <form method="post" class="baris-tombol"><?= csrf_field() ?><input type="hidden" name="aksi" value="uji_agora"><button type="submit" class="btn btn-outline">Uji buat token</button></form>
        <p class="kecil" style="margin-top:12px">Ambil di console.agora.io → Home → Project details. Token yang dibuat server berakhir tepat saat waktu sesi habis, jadi telepon putus sendiri walaupun aplikasinya diakali.</p>
    </div>

    <div class="kartu">
        <h2>Notifikasi HP (Firebase) <span class="status <?= $adaFcm ? 'nyala' : 'mati' ?>"><?= $adaFcm ? 'SIAP' : 'BELUM' ?></span></h2>
        <?php if ($adaFcm): ?><p class="kecil">Terpasang: <?= e((string) $sa['client_email']) ?></p><?php endif; ?>
        <form method="post" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <input type="hidden" name="aksi" value="fcm">
            <label for="fb">Berkas kunci akun layanan (.json)</label>
            <input id="fb" type="file" name="fcm_berkas" accept="application/json,.json">
            <div class="baris-tombol"><button type="submit" class="btn btn-primary"><?= $adaFcm ? 'Ganti kunci' : 'Pasang kunci' ?></button></div>
        </form>
        <ol style="margin-top:16px">
            <li>Buka console.firebase.google.com → project <b>TemanCerita</b> → ikon gerigi → <b>Project settings</b>.</li>
            <li>Tab <b>Service accounts</b> → tombol <b>Generate new private key</b> → <b>Generate key</b>. Berkas .json terunduh.</li>
            <li>Pilih berkas itu di kotak atas, tekan Pasang kunci. Setelah terpasang, hapus berkasnya dari komputer.</li>
        </ol>
    </div>

    <div class="kartu">
        <h2>Versi aplikasi &amp; anjuran update</h2>
        <form method="post" autocomplete="off">
            <?= csrf_field() ?>
            <input type="hidden" name="aksi" value="versi">
            <label for="vmin">Versi minimal (wajib update di bawah ini)</label>
            <input id="vmin" type="text" name="apl_versi_minimal" value="<?= e($vMin) ?>" placeholder="kosong = tidak ada paksaan" spellcheck="false">
            <label for="vbaru">Versi terbaru (anjuran update, bisa dilewati)</label>
            <input id="vbaru" type="text" name="apl_versi_terbaru" value="<?= e($vBaru) ?>" placeholder="misalnya 2.8.0" spellcheck="false">
            <label for="vlink">Link unduh APK (untuk aplikasi di luar Play Store)</label>
            <input id="vlink" type="text" name="apl_link_unduh" value="<?= e($vLink) ?>" placeholder="kosong = beranda temanceritaa.com" spellcheck="false">
            <div class="baris-tombol"><button type="submit" class="btn btn-primary">Simpan</button></div>
        </form>
        <p class="kecil" style="margin-top:12px">Isi <b>versi terbaru</b> setiap merilis versi baru. Isi <b>versi minimal</b> hanya kalau versi lama rusak atau berbahaya: semua HP dengan versi di bawahnya tidak bisa memakai aplikasi sampai update. Aplikasi dari Google Play selalu diarahkan ke halaman Play Store.</p>
    </div>

    <div class="kartu">
        <h2>Menu Panel Admin di aplikasi</h2>
        <form method="post" autocomplete="off">
            <?= csrf_field() ?>
            <input type="hidden" name="aksi" value="email_admin">
            <label for="eadm">Email akun aplikasi yang melihat menu Panel Admin (pisahkan dengan koma)</label>
            <input id="eadm" type="text" name="apl_email_admin" value="<?= e($emailAdmin) ?>" placeholder="misalnya pemilik@gmail.com, hrd@gmail.com" spellcheck="false">
            <div class="baris-tombol"><button type="submit" class="btn btn-primary">Simpan</button></div>
        </form>
        <p class="kecil" style="margin-top:12px">Akun customer atau talent dengan email di atas mendapat menu <b>Panel Admin</b> di tab Akun. Menu itu hanya membuka halaman admin ini di browser; tetap perlu masuk dengan username dan sandi admin masing-masing, jadi peran Pemilik, Staf, Admin order, dan HRD tetap berlaku.</p>
    </div>
</div>
<script>var a=document.querySelector('.alert');if(a){a.scrollIntoView({block:'center'});}</script>
</body>
</html>
