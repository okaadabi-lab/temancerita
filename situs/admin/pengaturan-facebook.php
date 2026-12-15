<?php
/**
 * Admin - Masuk dengan Facebook (aplikasi HP, 15 Des 2026).
 *
 * App ID dan App Secret dari developers.facebook.com. Secret tidak pernah
 * ditampilkan kembali; dibiarkan kosong berarti secret lama tetap dipakai.
 * Server memakai secret untuk memastikan token Facebook yang dikirim
 * aplikasi memang diterbitkan untuk app TemanCerita.
 *
 * App ID dan Client Token juga harus ditanam di aplikasi saat build
 * (GitHub: Settings -> Secrets and variables -> Actions -> Variables
 * TC_FB_APP_ID dan Secrets TC_FB_CLIENT_TOKEN).
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/masuk-sosial.php';

$pdo = temancerita_db();
require_admin_login();
require_admin_pemilik();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $id = trim((string) ($_POST['facebook_app_id'] ?? ''));
    $secret = trim((string) ($_POST['facebook_app_secret'] ?? ''));
    $aktif = !empty($_POST['facebook_aktif']) ? '1' : '0';

    $galat = [];
    if ($id !== '' && preg_match('/^[0-9]{5,25}$/', $id) !== 1) {
        $galat[] = 'App ID tidak dikenali. Isinya hanya angka.';
    }
    if ($secret !== '' && preg_match('/^[a-f0-9]{32}$/', $secret) !== 1) {
        $galat[] = 'App Secret tidak dikenali. Bentuknya 32 huruf/angka (0-9, a-f).';
    }
    if ($galat) {
        flash_set('error', implode(' ', $galat));
        redirect('pengaturan-facebook.php');
    }

    app_setting_save($pdo, 'facebook_app_id', $id);
    if ($secret !== '') {
        app_setting_save($pdo, 'facebook_app_secret', $secret);
    }
    $lengkap = $id !== '' && ($secret !== '' || trim((string) app_setting($pdo, 'facebook_app_secret', '')) !== '');
    if ($aktif === '1' && !$lengkap) {
        $aktif = '0';
    }
    app_setting_save($pdo, 'facebook_aktif', $aktif);
    if ($aktif === '1') {
        try { facebook_siap($pdo); } catch (Throwable $e) { error_log('[facebook] siap: ' . $e->getMessage()); }
    }

    security_log($pdo, 'admin_ubah_facebook', admin_nama_aktif(), 'aktif=' . $aktif . ($secret !== '' ? ', secret diganti' : ''));
    flash_set('success', 'Tersimpan.' . ($secret === '' ? ' Secret lama tetap dipakai.' : '') . ($aktif === '1' ? ' Tombol Facebook sekarang tampil di aplikasi (build yang sudah memuat App ID).' : ($lengkap ? ' Tombolnya masih disembunyikan.' : ' Tombolnya belum bisa dinyalakan sebelum App ID dan Secret lengkap.')));
    redirect('pengaturan-facebook.php');
}

$flash = flash_get();
$aktif = (string) app_setting($pdo, 'facebook_aktif', '0') === '1';
$id = facebook_app_id($pdo);
$adaSecret = facebook_app_secret($pdo) !== '';
$origin = rtrim(APP_URL, '/');
$jumlah = 0;
try {
    $jumlah = (int) $pdo->query('SELECT COUNT(*) FROM customers WHERE facebook_id IS NOT NULL')->fetchColumn();
} catch (Throwable $e) {
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><meta name="robots" content="noindex">
<title>Masuk dengan Facebook | Admin TemanCerita</title>
<link rel="stylesheet" href="../assets/css/style.css?v=<?= (int) @filemtime(__DIR__ . '/../assets/css/style.css') ?>">
<style>
body{margin:0;background:#F5F7FC;}
.wrap{max-width:860px;margin:0 auto;padding:26px 20px 70px;}
h1{margin:0 0 4px;font-size:25px;color:#0F2D8A;}
h2{font-size:17px;color:#0F2D8A;margin:0 0 10px;}
.kecil{color:#6B7280;font-size:12.5px;line-height:1.6;}
.kartu{background:#fff;border:1px solid #E5E9F5;border-radius:14px;padding:22px 24px;margin:16px 0;}
.alert{padding:12px 16px;border-radius:12px;margin:16px 0;font-size:14px;}
.alert-success{background:#DCE8FF;color:#10306F;}.alert-error{background:#FBD5D5;color:#8A1C1C;}
label{display:block;font-size:13px;font-weight:600;color:#33415C;margin:14px 0 6px;}
input[type=text],input[type=password]{width:100%;box-sizing:border-box;padding:10px 12px;border:1px solid #D5DCEA;border-radius:10px;font-size:14px;font-family:ui-monospace,Menlo,monospace;}
.saklar{display:flex;gap:10px;align-items:center;padding:12px 14px;border:1px solid #D5DCEA;border-radius:12px;font-weight:600;}
.saklar input{width:18px;height:18px;}
.salin{display:flex;gap:8px;align-items:center;margin:6px 0 2px;}
.salin code{flex:1;background:#F3F6FD;border:1px solid #E5E9F5;border-radius:8px;padding:9px 11px;font-size:13px;word-break:break-all;}
.salin button{font-size:12px;padding:8px 12px;border-radius:8px;border:1px solid #D5DCEA;background:#fff;cursor:pointer;font-family:inherit;}
ol{padding-left:20px;margin:0;}
ol li{margin-bottom:9px;font-size:14px;line-height:1.65;color:#33415C;}
.status{display:inline-block;font-size:12px;font-weight:700;padding:4px 11px;border-radius:999px;}
.status.nyala{background:#DCE8FF;color:#10306F;}.status.mati{background:#EEF1F8;color:#6B7280;}
</style>
</head>
<body>
<?php $navAktif = 'facebook'; require __DIR__ . '/../includes/admin-nav.php'; ?>
<div class="wrap">
    <h1>Masuk dengan Facebook</h1>
    <div class="kecil">Customer bisa masuk dan daftar di aplikasi HP memakai akun Facebook. Status: <span class="status <?= $aktif ? 'nyala' : 'mati' ?>"><?= $aktif ? 'MENYALA' : 'MATI' ?></span><?php if ($jumlah > 0): ?> · <?= $jumlah ?> akun customer sudah tersambung ke Facebook<?php endif; ?></div>

    <?php if ($flash): ?><div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div><?php endif; ?>

    <div class="kartu">
        <h2>Isian untuk developers.facebook.com</h2>
        <label>Package name (Google Play Package Name)</label>
        <div class="salin"><code>com.temanceritaa.app</code><button type="button" data-salin="com.temanceritaa.app">Salin</button></div>
        <label>Class name</label>
        <div class="salin"><code>com.temanceritaa.temancerita.MainActivity</code><button type="button" data-salin="com.temanceritaa.temancerita.MainActivity">Salin</button></div>
        <label>Key hash (kunci rilis TemanCerita)</label>
        <div class="salin"><code>opSH8Hu5nbl/2PN2OhcIkgdZj+Q=</code><button type="button" data-salin="opSH8Hu5nbl/2PN2OhcIkgdZj+Q=">Salin</button></div>
        <label>Privacy Policy URL</label>
        <div class="salin"><code><?= e($origin) ?>/kebijakan-privasi.php</code><button type="button" data-salin="<?= e($origin) ?>/kebijakan-privasi.php">Salin</button></div>
        <label>Terms of Service URL</label>
        <div class="salin"><code><?= e($origin) ?>/syarat-ketentuan.php</code><button type="button" data-salin="<?= e($origin) ?>/syarat-ketentuan.php">Salin</button></div>
        <label>User data deletion (Data Deletion Instructions URL)</label>
        <div class="salin"><code><?= e($origin) ?>/hapus-akun.php</code><button type="button" data-salin="<?= e($origin) ?>/hapus-akun.php">Salin</button></div>
        <p class="kecil" style="margin-top:10px">Kalau nanti aplikasinya rilis di Google Play dengan Play App Signing, tambahkan juga key hash dari Play Console → App integrity → App signing (SHA-1 diubah ke base64).</p>
    </div>

    <div class="kartu">
        <h2>Kunci dari Facebook</h2>
        <form method="post" autocomplete="off">
            <?= csrf_field() ?>
            <label for="fid">App ID</label>
            <input id="fid" type="text" name="facebook_app_id" value="<?= e($id) ?>" placeholder="1234567890123456" spellcheck="false">

            <label for="fsec">App Secret <?= $adaSecret ? '<span class="kecil">(sudah tersimpan, kosongkan kalau tidak diganti)</span>' : '' ?></label>
            <input id="fsec" type="password" name="facebook_app_secret" value="" autocomplete="new-password" placeholder="<?= $adaSecret ? '••••••••••••••••' : '32 karakter' ?>" spellcheck="false">

            <label class="saklar" style="margin-top:18px"><input type="checkbox" name="facebook_aktif" value="1" <?= $aktif ? 'checked' : '' ?>> Tampilkan tombol Facebook di aplikasi</label>

            <button type="submit" class="btn btn-primary" style="margin-top:18px">Simpan</button>
        </form>
    </div>

    <div class="kartu">
        <h2>Cara membuat kuncinya (sekali saja, sekitar 20 menit)</h2>
        <ol>
            <li>Buka <b>developers.facebook.com</b> → <b>My Apps</b> → <b>Create App</b>. Pilih kegunaan <b>Authenticate and request data from users with Facebook Login</b>. Nama app: <i>TemanCerita</i>.</li>
            <li>Di <b>Use cases → Facebook Login → Customize</b>, pastikan izin <i>email</i> dan <i>public_profile</i> aktif. Keduanya izin dasar, tidak perlu App Review.</li>
            <li><b>App settings → Basic</b>: isi Privacy Policy URL, Terms of Service URL, User data deletion, ikon, dan kategori. Tekan <b>+ Add platform → Android</b>, lalu isi package name, class name, dan key hash dari kotak di atas. Simpan.</li>
            <li>Masih di Basic: salin <b>App ID</b>, lalu tekan <b>Show</b> di App Secret dan salin. Tempel keduanya di formulir di atas.</li>
            <li><b>App settings → Advanced → Security</b>: salin <b>Client token</b>. Yang ini untuk build aplikasi, bukan untuk formulir ini.</li>
            <li>Di GitHub repo temancerita → <b>Settings → Secrets and variables → Actions</b>: tab <b>Variables</b> buat <code>TC_FB_APP_ID</code> berisi App ID; tab <b>Secrets</b> buat <code>TC_FB_CLIENT_TOKEN</code> berisi Client token. Lalu build ulang aplikasinya.</li>
            <li>Ubah mode app dari <b>Development</b> ke <b>Live</b> (tombol di bagian atas dashboard). Selama masih Development, hanya akun yang terdaftar sebagai tester yang bisa masuk.</li>
            <li>Centang sakelar di atas, Simpan, lalu coba masuk dari aplikasi dengan akun Facebook yang belum pernah daftar.</li>
        </ol>
        <p class="kecil" style="margin-top:12px">App Secret jangan dikirim lewat chat atau email ke siapa pun. Kalau pernah bocor, tekan Reset di halaman Basic, tempel yang baru di sini.</p>
    </div>
</div>
<script>
document.querySelectorAll('[data-salin]').forEach(function (b) {
    b.addEventListener('click', function () {
        var t = b.getAttribute('data-salin');
        if (navigator.clipboard) { navigator.clipboard.writeText(t).then(function () { b.textContent = 'Tersalin'; setTimeout(function () { b.textContent = 'Salin'; }, 1500); }); }
        else { window.prompt('Salin:', t); }
    });
});
</script>
</body>
</html>
