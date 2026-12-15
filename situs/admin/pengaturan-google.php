<?php
/**
 * Admin - Masuk dengan Google.
 *
 * Tempat menempel Client ID dan Client Secret dari Google Cloud Console,
 * dan sakelar untuk menampilkan tombolnya. Hanya pemilik.
 *
 * Secret tidak pernah ditampilkan kembali. Kotaknya selalu kosong; dibiarkan
 * kosong berarti secret lama tetap dipakai. Sama dengan sandi SMTP di
 * Pengaturan email.
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/google.php';

$pdo = temancerita_db();
require_admin_login();
require_admin_pemilik();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $id = trim((string) ($_POST['google_client_id'] ?? ''));
    $secret = trim((string) ($_POST['google_client_secret'] ?? ''));
    $aktif = !empty($_POST['google_aktif']) ? '1' : '0';

    $galat = [];
    if ($id !== '' && preg_match('/^[0-9]+-[0-9a-z]+\.apps\.googleusercontent\.com$/', $id) !== 1) {
        $galat[] = 'Client ID tidak dikenali. Bentuknya angka-huruf yang diakhiri .apps.googleusercontent.com.';
    }
    if ($secret !== '' && preg_match('/^[A-Za-z0-9_\-]{20,80}$/', $secret) !== 1) {
        $galat[] = 'Client Secret tidak dikenali. Biasanya diawali GOCSPX- dan tanpa spasi.';
    }

    if ($galat) {
        flash_set('error', implode(' ', $galat));
        redirect('pengaturan-google.php');
    }

    app_setting_save($pdo, 'google_client_id', $id);
    if ($secret !== '') {
        app_setting_save($pdo, 'google_client_secret', $secret);
    }
    $lengkap = $id !== '' && ($secret !== '' || trim((string) app_setting($pdo, 'google_client_secret', '')) !== '');
    if ($aktif === '1' && !$lengkap) {
        $aktif = '0';
    }
    app_setting_save($pdo, 'google_aktif', $aktif);

    security_log($pdo, 'admin_ubah_google', admin_nama_aktif(), 'aktif=' . $aktif . ($secret !== '' ? ', secret diganti' : ''));
    flash_set('success', 'Tersimpan.' . ($secret === '' ? ' Secret lama tetap dipakai.' : '') . ($aktif === '1' ? ' Tombol Google sekarang tampil di halaman Masuk dan Daftar.' : ($lengkap ? ' Tombolnya masih disembunyikan.' : ' Tombolnya belum bisa dinyalakan sebelum Client ID dan Secret lengkap.')));
    redirect('pengaturan-google.php');
}

$flash = flash_get();
$aktif = (string) app_setting($pdo, 'google_aktif', '0') === '1';
$id = google_client_id($pdo);
$adaSecret = google_client_secret($pdo) !== '';
$redirectUri = google_redirect_uri();
$origin = rtrim(APP_URL, '/');

$jumlahGoogle = 0;
try {
    $jumlahGoogle = (int) $pdo->query('SELECT COUNT(*) FROM customers WHERE google_sub IS NOT NULL')->fetchColumn();
} catch (Throwable $e) {
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><meta name="robots" content="noindex">
<title>Masuk dengan Google | Admin TemanCerita</title>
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
<?php $navAktif = 'google'; require __DIR__ . '/../includes/admin-nav.php'; ?>
<div class="wrap">
    <h1>Masuk dengan Google</h1>
    <div class="kecil">Customer bisa masuk dan daftar memakai akun Google di website dan aplikasi HP, di samping email dan sandi yang sudah ada. Status: <span class="status <?= $aktif ? 'nyala' : 'mati' ?>"><?= $aktif ? 'MENYALA' : 'MATI' ?></span><?php if ($jumlahGoogle > 0): ?> · <?= $jumlahGoogle ?> akun customer sudah tersambung ke Google<?php endif; ?></div>

    <?php if ($flash): ?><div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div><?php endif; ?>

    <div class="kartu">
        <h2>Dua alamat ini yang ditempel di Google Cloud Console</h2>
        <label>Authorized JavaScript origins</label>
        <div class="salin"><code><?= e($origin) ?></code><button type="button" data-salin="<?= e($origin) ?>">Salin</button></div>
        <label>Authorized redirect URIs</label>
        <div class="salin"><code><?= e($redirectUri) ?></code><button type="button" data-salin="<?= e($redirectUri) ?>">Salin</button></div>
        <p class="kecil" style="margin-top:10px">Harus persis sama, termasuk https dan tanpa garis miring di akhir. Beda satu huruf saja, Google menolak dengan pesan <i>redirect_uri_mismatch</i>.</p>
    </div>

    <div class="kartu">
        <h2>Kunci dari Google</h2>
        <form method="post" autocomplete="off">
            <?= csrf_field() ?>
            <label for="cid">Client ID</label>
            <input id="cid" type="text" name="google_client_id" value="<?= e($id) ?>" placeholder="1234567890-abc...apps.googleusercontent.com" spellcheck="false">

            <label for="sec">Client Secret <?= $adaSecret ? '<span class="kecil">(sudah tersimpan, kosongkan kalau tidak diganti)</span>' : '' ?></label>
            <input id="sec" type="password" name="google_client_secret" value="" placeholder="<?= $adaSecret ? '••••••••••••••••' : 'GOCSPX-...' ?>" spellcheck="false">

            <label class="saklar" style="margin-top:18px"><input type="checkbox" name="google_aktif" value="1" <?= $aktif ? 'checked' : '' ?>> Tampilkan tombol Google di halaman Masuk dan Daftar</label>

            <button type="submit" class="btn btn-primary" style="margin-top:18px">Simpan</button>
            <?php if ($aktif): ?><a class="btn btn-outline" style="margin-top:18px;margin-left:8px" href="../masuk-google.php" target="_blank" rel="noopener">Coba masuk dengan Google</a><?php endif; ?>
        </form>
    </div>

    <div class="kartu">
        <h2>Untuk aplikasi HP (tombol Google di aplikasi Android)</h2>
        <p class="kecil">Aplikasi memakai Client ID web di atas, ditambah satu <b>OAuth client jenis Android</b> di proyek Google Cloud yang sama. Client Android tidak perlu ditempel di sini; cukup dibuat.</p>
        <ol>
            <li>Google Cloud Console → <b>Credentials → Create credentials → OAuth client ID</b>. Jenis: <b>Android</b>.</li>
            <li>Package name: <code>com.temanceritaa.app</code> (untuk aplikasi uji buat satu lagi dengan <code>com.temanceritaa.app.uji</code>).</li>
            <li>SHA-1 certificate fingerprint (kunci rilis TemanCerita):</li>
        </ol>
        <div class="salin"><code>A2:94:87:F0:7B:B9:9D:B9:7F:D8:F3:76:3A:17:08:92:07:59:8F:E4</code><button type="button" data-salin="A2:94:87:F0:7B:B9:9D:B9:7F:D8:F3:76:3A:17:08:92:07:59:8F:E4">Salin</button></div>
        <p class="kecil" style="margin-top:10px">Kalau nanti rilis di Google Play dengan Play App Signing, buat satu client Android lagi dengan SHA-1 dari Play Console → App integrity → App signing. Tanpa client Android yang cocok, tombol Google di aplikasi menampilkan galat dan tidak bisa masuk.</p>
    </div>

    <div class="kartu">
        <h2>Cara membuat kuncinya (sekali saja, sekitar 10 menit)</h2>
        <ol>
            <li>Buka <b>console.cloud.google.com</b>, masuk dengan akun Google bisnis TemanCerita. Buat proyek baru, misalnya <i>TemanCerita Web</i>.</li>
            <li>Menu <b>APIs &amp; Services &rarr; OAuth consent screen</b> (di versi baru namanya <b>Google Auth Platform &rarr; Branding</b>). Pilih <b>External</b>. Isi nama aplikasi <i>TemanCerita</i>, email dukungan, logo kalau mau, dan domain <i>temanceritaa.com</i>. Tautan kebijakan privasi: <code><?= e($origin) ?>/kebijakan-privasi.php</code>.</li>
            <li>Bagian <b>Data access / Scopes</b>: cukup <i>openid</i>, <i>email</i>, <i>profile</i>. Ketiganya scope dasar, tidak butuh verifikasi khusus dari Google.</li>
            <li>Bagian <b>Audience</b>: tekan <b>Publish app</b> supaya statusnya <i>In production</i>. Selama masih <i>Testing</i>, hanya email yang kamu daftarkan sebagai test user yang bisa masuk.</li>
            <li>Menu <b>Credentials &rarr; Create credentials &rarr; OAuth client ID</b>. Jenis: <b>Web application</b>. Tempel dua alamat di kotak atas halaman ini ke kolom yang namanya sama.</li>
            <li>Google menampilkan <b>Client ID</b> dan <b>Client Secret</b>. Tempel keduanya di formulir di atas, centang sakelarnya, Simpan.</li>
            <li>Tekan <b>Coba masuk dengan Google</b> dari browser lain atau mode samaran, pakai akun Google yang belum pernah daftar. Kamu harus sampai di halaman <i>Nomor WhatsApp kamu</i>.</li>
        </ol>
        <p class="kecil" style="margin-top:12px">Client Secret jangan dikirim lewat chat atau email ke siapa pun. Kalau pernah bocor, buat secret baru di halaman Credentials yang sama, tempel di sini, lalu hapus yang lama.</p>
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
