<?php
/**
 * Admin - Notifikasi Telegram.
 *
 * Tempat menempel token bot dari @BotFather dan chat id grup admin, plus
 * tombol kirim pesan percobaan. Hanya pemilik.
 *
 * Token tidak pernah ditampilkan kembali. Kotaknya selalu kosong; dibiarkan
 * kosong berarti token lama tetap dipakai. Sama dengan Client Secret Google.
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/mailer.php';
require_once __DIR__ . '/../includes/telegram.php';

$pdo = temancerita_db();
require_admin_login();
require_admin_pemilik();

$temuan = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $aksi = (string) ($_POST['aksi'] ?? 'simpan');

    if ($aksi === 'simpan') {
        $token = trim((string) ($_POST['telegram_token'] ?? ''));
        $chat = trim((string) ($_POST['telegram_chat_id'] ?? ''));
        $aktif = !empty($_POST['telegram_aktif']) ? '1' : '0';
        $galat = [];
        if ($token !== '' && !tg_token_sah($token)) {
            $galat[] = 'Token tidak dikenali. Bentuknya angka, titik dua, lalu deretan huruf dan angka, persis seperti yang dikirim BotFather.';
        }
        if ($chat !== '' && !tg_chat_sah($chat)) {
            $galat[] = 'Chat ID tidak dikenali. Untuk grup biasanya angka yang diawali tanda minus, misalnya -1001234567890.';
        }
        if ($galat) {
            flash_set('error', implode(' ', $galat));
            redirect('pengaturan-telegram.php');
        }
        if ($token !== '') {
            app_setting_save($pdo, 'telegram_token', $token);
        }
        app_setting_save($pdo, 'telegram_chat_id', $chat);
        $lengkap = $chat !== '' && ($token !== '' || tg_token($pdo) !== '');
        if ($aktif === '1' && !$lengkap) {
            $aktif = '0';
        }
        app_setting_save($pdo, 'telegram_aktif', $aktif);
        security_log($pdo, 'admin_ubah_telegram', admin_nama_aktif(), 'aktif=' . $aktif . ($token !== '' ? ', token diganti' : ''));
        flash_set('success', 'Tersimpan.' . ($token === '' ? ' Token lama tetap dipakai.' : '') . ($aktif === '1' ? ' Notifikasi menyala.' : ($lengkap ? ' Notifikasi masih dimatikan.' : ' Notifikasi belum bisa dinyalakan sebelum token dan Chat ID lengkap.')));
        redirect('pengaturan-telegram.php');
    }

    if ($aksi === 'uji') {
        $tok = tg_token($pdo);
        $chat = tg_chat($pdo);
        if ($tok === '' || $chat === '') {
            flash_set('error', 'Isi dan simpan token serta Chat ID dulu.');
        } else {
            $h = tg_api($tok, 'sendMessage', ['chat_id' => $chat, 'parse_mode' => 'HTML',
                'text' => "✅ <b>Bot TemanCerita tersambung</b>\nPesan percobaan dari admin panel. Notifikasi order akan masuk ke chat ini."], 8);
            flash_set($h['ok'] ? 'success' : 'error', $h['ok']
                ? 'Pesan percobaan terkirim. Cek Telegram.'
                : 'Gagal mengirim: ' . ($h['galat'] !== '' ? $h['galat'] : 'tidak ada jawaban dari Telegram') . '. Pastikan bot sudah dimasukkan ke grup dan Chat ID benar.');
        }
        redirect('pengaturan-telegram.php');
    }

    if ($aksi === 'cari_chat') {
        /* Membaca pesan terakhir yang diterima bot untuk menemukan Chat ID
           tanpa alat tambahan. Hasilnya hanya ditampilkan, tidak disimpan. */
        $tok = tg_token($pdo);
        if ($tok === '') {
            flash_set('error', 'Simpan tokennya dulu.');
            redirect('pengaturan-telegram.php');
        }
        $h = tg_api($tok, 'getUpdates', ['limit' => 30, 'timeout' => 0], 8);
        if (!$h['ok']) {
            flash_set('error', 'Tidak bisa membaca pesan bot: ' . $h['galat']);
            redirect('pengaturan-telegram.php');
        }
        foreach ((array) $h['hasil'] as $u) {
            $c = $u['message']['chat'] ?? $u['my_chat_member']['chat'] ?? $u['channel_post']['chat'] ?? null;
            if (is_array($c) && isset($c['id'])) {
                $temuan[(string) $c['id']] = trim((string) ($c['title'] ?? (($c['first_name'] ?? '') . ' ' . ($c['last_name'] ?? '')))) . ' (' . (string) ($c['type'] ?? '') . ')';
            }
        }
        if (!$temuan) {
            $flashLangsung = ['type' => 'error', 'message' => 'Belum ada chat yang terbaca. Masukkan bot ke grup admin, kirim satu pesan apa saja di grup itu (misalnya /start), lalu tekan tombol ini lagi.'];
        }
    }
}

$flash = $flashLangsung ?? flash_get();
$aktif = (string) app_setting($pdo, 'telegram_aktif', '0') === '1';
$adaToken = tg_token($pdo) !== '';
$chat = tg_chat($pdo);
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><meta name="robots" content="noindex">
<title>Notifikasi Telegram | Admin TemanCerita</title>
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
ol{padding-left:20px;margin:0;}
ol li{margin-bottom:9px;font-size:14px;line-height:1.65;color:#33415C;}
.status{display:inline-block;font-size:12px;font-weight:700;padding:4px 11px;border-radius:999px;}
.status.nyala{background:#DCE8FF;color:#10306F;}.status.mati{background:#EEF1F8;color:#6B7280;}
.baris-tombol{display:flex;gap:8px;flex-wrap:wrap;margin-top:18px;}
.temuan{list-style:none;padding:0;margin:10px 0 0;}
.temuan li{display:flex;gap:10px;align-items:center;justify-content:space-between;border:1px solid #E5E9F5;border-radius:10px;padding:9px 12px;margin-bottom:6px;font-size:14px;}
.temuan code{background:#F3F6FD;padding:3px 8px;border-radius:6px;}
.temuan button{font-size:12px;padding:6px 12px;border-radius:8px;border:1px solid #D5DCEA;background:#fff;cursor:pointer;font-family:inherit;}
.contoh{background:#F3F6FD;border:1px solid #E5E9F5;border-radius:12px;padding:12px 14px;font-size:13.5px;line-height:1.7;color:#1F2A44;white-space:pre-line;}
</style>
</head>
<body>
<?php $navAktif = 'telegram'; require __DIR__ . '/../includes/admin-nav.php'; ?>
<div class="wrap">
    <h1>Notifikasi Telegram</h1>
    <div class="kecil">Bot mengabari grup admin tiap ada bukti bayar masuk, order dibayar (talent mana yang dapat), sesi selesai, order dicancel talent, dan order dialihkan. Status: <span class="status <?= $aktif ? 'nyala' : 'mati' ?>"><?= $aktif ? 'MENYALA' : 'MATI' ?></span></div>

    <?php if ($flash): ?><div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div><?php endif; ?>

    <?php if ($temuan): ?>
    <div class="kartu">
        <h2>Chat yang terbaca oleh bot</h2>
        <p class="kecil">Tekan Pakai pada grup admin, lalu Simpan di formulir bawah.</p>
        <ul class="temuan">
            <?php foreach ($temuan as $idChat => $nama): ?>
                <li><span><b><?= e($nama) ?></b> <code><?= e($idChat) ?></code></span><button type="button" data-pakai="<?= e($idChat) ?>">Pakai</button></li>
            <?php endforeach; ?>
        </ul>
    </div>
    <?php endif; ?>

    <div class="kartu">
        <h2>Kunci bot</h2>
        <form method="post" autocomplete="off">
            <?= csrf_field() ?>
            <input type="hidden" name="aksi" value="simpan">
            <label for="tok">Token bot <?= $adaToken ? '<span class="kecil">(sudah tersimpan, kosongkan kalau tidak diganti)</span>' : '' ?></label>
            <input id="tok" type="password" name="telegram_token" value="" autocomplete="new-password" placeholder="<?= $adaToken ? '••••••••••••••••' : '1234567890:AA...' ?>" spellcheck="false">

            <label for="cid">Chat ID grup admin</label>
            <input id="cid" type="text" name="telegram_chat_id" value="<?= e($chat) ?>" placeholder="-1001234567890" spellcheck="false">

            <label class="saklar" style="margin-top:18px"><input type="checkbox" name="telegram_aktif" value="1" <?= $aktif ? 'checked' : '' ?>> Kirim notifikasi order ke Telegram</label>
            <div class="baris-tombol"><button type="submit" class="btn btn-primary">Simpan</button></div>
        </form>
        <div class="baris-tombol">
            <form method="post"><?= csrf_field() ?><input type="hidden" name="aksi" value="cari_chat"><button type="submit" class="btn btn-outline">Cari Chat ID otomatis</button></form>
            <form method="post"><?= csrf_field() ?><input type="hidden" name="aksi" value="uji"><button type="submit" class="btn btn-outline">Kirim pesan percobaan</button></form>
        </div>
    </div>

    <div class="kartu">
        <h2>Cara membuat botnya (sekali saja, sekitar 5 menit)</h2>
        <ol>
            <li>Buka Telegram, cari <b>@BotFather</b> (yang bercentang biru), tekan Start.</li>
            <li>Kirim <b>/newbot</b>. Isi nama bot, misalnya <i>TemanCerita Order</i>, lalu username yang berakhiran <i>bot</i>, misalnya <i>temancerita_order_bot</i>.</li>
            <li>BotFather membalas dengan <b>token</b>. Tempel di kotak Token bot di atas, lalu Simpan.</li>
            <li>Buat grup Telegram untuk admin (atau pakai yang sudah ada), lalu <b>tambahkan bot itu sebagai anggota</b>.</li>
            <li>Kirim satu pesan di grup itu, misalnya <b>/start</b>.</li>
            <li>Kembali ke sini, tekan <b>Cari Chat ID otomatis</b>, tekan Pakai pada nama grupnya, centang sakelar, Simpan.</li>
            <li>Tekan <b>Kirim pesan percobaan</b>. Kalau pesannya muncul di grup, selesai.</li>
        </ol>
        <p class="kecil" style="margin-top:12px">Token bot jangan dikirim lewat chat ke siapa pun. Kalau pernah bocor, kirim /revoke ke BotFather, lalu tempel token barunya di sini.</p>
    </div>

    <div class="kartu">
        <h2>Contoh pesan yang masuk</h2>
        <div class="contoh">✅ <b>Order dibayar</b>  #412
Talent: <b>Angelika</b>
Customer: Rani
Layanan: Sleep Call · 1 jam
Nilai: Rp25.000
Angelika mendapat order ini.</div>
    </div>
</div>
<script>
document.querySelectorAll('[data-pakai]').forEach(function (b) {
    b.addEventListener('click', function () {
        document.getElementById('cid').value = b.getAttribute('data-pakai');
        document.getElementById('cid').focus();
        b.textContent = 'Terisi';
    });
});
</script>
</body>
</html>
