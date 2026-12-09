<?php
/**
 * Undangan grup WhatsApp lewat email.
 * Dipakai saat WhatsApp admin kena batas/ban: talent diberi tahu lewat email
 * yang mereka pakai saat mendaftar. Email masuk antrean (email_outbox) lalu
 * dikirim bertahap supaya tidak melewati jatah harian Brevo dan tidak
 * mengganggu email OTP pengguna.
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin.php';
require_once __DIR__ . '/../includes/mailer.php';
require_once __DIR__ . '/../includes/security.php';

$pdo = temancerita_db();
require_admin_login();

const UNDANGAN_KEPERLUAN = 'undangan_wa';

$waLink = app_setting($pdo, 'wa_group_link', '');
$waNama = app_setting($pdo, 'wa_group_name', 'TemanCerita Batch 1');
$batasHarian = (int) app_setting($pdo, 'undangan_batas_harian', '250');
$batasTotal = (int) app_setting($pdo, 'email_batas_harian_total', '285');
$judulDefault = 'Terima kasih sudah daftar, ini link grup ' . $waNama;
$isiDefault = "Halo {nama},\n\n"
    . "Terima kasih sudah mendaftar jadi talent di TemanCerita. Kami senang kamu mau bergabung.\n\n"
    . "Langkah berikutnya cuma satu: masuk ke grup {grup}. Semua info seleksi dan pengumuman kami bagikan di sana.\n\n"
    . "{link}\n\n"
    . "Kalau kamu sudah ada di dalam grup, abaikan email ini.\n\n"
    . "Sampai ketemu di grup.\nTim TemanCerita";

$judul = app_setting($pdo, 'undangan_judul', $judulDefault);
$isi = app_setting($pdo, 'undangan_isi', $isiDefault);
$flash = flash_get();

/** Isi placeholder dan bungkus jadi HTML bertema TemanCerita. */
function undangan_render(string $judul, string $isi, string $nama, string $link, string $grup): array
{
    $ganti = ['{nama}' => $nama, '{link}' => $link, '{grup}' => $grup];
    $judulJadi = strtr($judul, $ganti);
    $teks = strtr($isi, $ganti);
    $paragraf = preg_split('/\n\s*\n/', $teks);
    $html = '';
    foreach ($paragraf as $p) {
        $p = trim($p);
        if ($p === '') { continue; }
        $p = htmlspecialchars($p, ENT_QUOTES, 'UTF-8');
        $p = preg_replace('~(https?://[^\s<]+)~', '<a href="$1" style="color:#8FB6FF;word-break:break-all">$1</a>', $p);
        $html .= '<p style="margin:0 0 14px;line-height:1.7;color:#E3ECFF">' . nl2br($p) . '</p>';
    }
    $tombol = $link !== ''
        ? '<p style="margin:22px 0 8px;text-align:center"><a href="' . htmlspecialchars($link, ENT_QUOTES, 'UTF-8') . '" style="display:inline-block;background:#4B7BEF;color:#FFFFFF;font-weight:bold;text-decoration:none;padding:14px 28px;border-radius:999px;font-size:15px">Gabung grup ' . htmlspecialchars($grup, ENT_QUOTES, 'UTF-8') . '</a></p>'
        : '';
    $bungkus = '<div style="font-family:Arial,Helvetica,sans-serif;background:#0F2D8A;padding:28px 16px"><div style="max-width:520px;margin:0 auto;background:#16357A;border-radius:16px;padding:30px 28px;color:#E3ECFF;font-size:15px">'
        . '<p style="margin:0 0 20px;font-size:22px;font-weight:bold;color:#fff">teman<span style="color:#7BA5E8">cerita</span></p>'
        . $html . $tombol
        . '<p style="margin:26px 0 0;color:#93AEE0;font-size:12.5px;line-height:1.6">Email ini dikirim ke alamat yang kamu pakai saat mendaftar di temanceritaa.com. Kalau kamu merasa tidak pernah mendaftar, abaikan saja.</p>'
        . '</div></div>';
    return ['judul' => $judulJadi, 'html' => $bungkus, 'teks' => $teks];
}

function undangan_terkirim_hari_ini(PDO $pdo): int
{
    try {
        return (int) $pdo->query("SELECT COUNT(*) FROM email_outbox WHERE keperluan = '" . UNDANGAN_KEPERLUAN . "' AND status = 'terkirim' AND terkirim_pada >= " . email_awal_kuota_sql())->fetchColumn();
    } catch (Throwable $e) { return 0; }
}

/** Semua email berhasil hari ini, untuk semua keperluan. Ini yang dihitung penyedia. */
function email_total_hari_ini(PDO $pdo): int
{
    try {
        return (int) $pdo->query("SELECT COUNT(*) FROM email_log WHERE berhasil = 1 AND created_at >= " . email_awal_kuota_sql())->fetchColumn();
    } catch (Throwable $e) { return 0; }
}

/**
 * Talent yang belum punya undangan berstatus antre atau terkirim.
 * COLLATE dipakai karena kolom talents.email dan email_outbox.tujuan
 * dibuat dengan collation berbeda, tanpa itu MySQL menolak perbandingannya.
 * email_outbox dipakai sebagai sumber kebenaran supaya antrean yang pernah
 * dibatalkan bisa diantrekan lagi, tanpa risiko mengirim dua kali.
 */
function undangan_sql_belum(string $cakupan): string
{
    $sql = "SELECT t.id, t.name, t.email FROM talents t
            WHERE NOT EXISTS (SELECT 1 FROM email_outbox o WHERE o.tujuan = t.email COLLATE utf8mb4_unicode_ci AND o.keperluan = '" . UNDANGAN_KEPERLUAN . "' AND o.status IN ('antre', 'terkirim'))";
    if ($cakupan === 'belum') {
        $sql .= " AND t.wa_invited_at IS NULL";
    }
    /* dari pendaftar terbaru ke terlama: yang lama dicicil tim lewat WhatsApp */
    return $sql . " ORDER BY t.created_at DESC, t.id DESC";
}

/* ---------- proses antrean lewat fetch() dari halaman ini ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'proses') {
    csrf_require();
    header('Content-Type: application/json');
    $hariIni = undangan_terkirim_hari_ini($pdo);
    $totalHariIni = email_total_hari_ini($pdo);
    $sisaJatah = min($batasHarian - $hariIni, $batasTotal - $totalHariIni);
    if ($sisaJatah <= 0) {
        $alasan = $hariIni >= $batasHarian
            ? 'Jatah undangan hari ini (' . $batasHarian . ') sudah terpakai. Lanjut lagi besok, antrean tidak hilang.'
            : 'Kuota email hari ini hampir habis (' . $totalHariIni . ' dari ' . $batasTotal . '). Sisanya disimpan untuk kode OTP pengguna. Lanjut besok.';
        echo json_encode(['ok' => true, 'berhenti' => true, 'alasan' => $alasan, 'hari_ini' => $hariIni, 'total_hari_ini' => $totalHariIni]);
        exit;
    }
    @set_time_limit(90);
    $hasil = email_outbox_proses($pdo, min(5, $sisaJatah));
    $ringkas = $pdo->query("SELECT SUM(status='antre') a, SUM(status='terkirim') t, SUM(status='menyerah') m FROM email_outbox WHERE keperluan = '" . UNDANGAN_KEPERLUAN . "'")->fetch();
    echo json_encode([
        'ok' => true,
        'berhenti' => (int) ($ringkas['a'] ?? 0) === 0 || $hasil['diproses'] === 0,
        'alasan' => (int) ($ringkas['a'] ?? 0) === 0 ? 'Semua undangan sudah terkirim.' : ($hasil['diproses'] === 0 ? 'Sisa antrean sedang menunggu jadwal coba ulang (server email sempat menolak). Coba lagi beberapa menit lagi.' : ''),
        'diproses' => $hasil['diproses'], 'terkirim' => $hasil['terkirim'], 'gagal' => $hasil['gagal'],
        'antre' => (int) ($ringkas['a'] ?? 0), 'total_terkirim' => (int) ($ringkas['t'] ?? 0), 'menyerah' => (int) ($ringkas['m'] ?? 0),
        'hari_ini' => undangan_terkirim_hari_ini($pdo),
        'total_hari_ini' => email_total_hari_ini($pdo),
    ]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $action = $_POST['action'] ?? '';

    if ($action === 'simpan_template') {
        $j = trim((string) ($_POST['judul'] ?? ''));
        $i = trim(str_replace("\r", '', (string) ($_POST['isi'] ?? '')));
        $b = max(20, min(2000, (int) ($_POST['batas_harian'] ?? 250)));
        if ($j === '' || $i === '') {
            flash_set('error', 'Judul dan isi email tidak boleh kosong.');
        } elseif (strpos($i, '{link}') === false) {
            flash_set('error', 'Isi email harus memuat {link} supaya tautan grupnya ikut terkirim.');
        } else {
            app_setting_save($pdo, 'undangan_judul', $j);
            app_setting_save($pdo, 'undangan_isi', $i);
            app_setting_save($pdo, 'undangan_batas_harian', (string) $b);
            flash_set('success', 'Template undangan disimpan.');
        }
        redirect('undangan-email.php');
    }

    if ($action === 'kirim_tes') {
        $tujuan = app_setting($pdo, 'admin_otp_email', '') ?: app_setting($pdo, 'smtp_user', '');
        $r = undangan_render($judul, $isi, 'Oka (contoh)', $waLink, $waNama);
        $h = smtp_send($pdo, $tujuan, 'Admin TemanCerita', $r['judul'], $r['html'], $r['teks'], 'undangan_tes');
        flash_set(!empty($h['ok']) ? 'success' : 'error', !empty($h['ok']) ? 'Email tes terkirim ke ' . $tujuan . '. Cek inbox (atau spam) lalu lihat tampilannya.' : 'Email tes gagal: ' . ($h['error'] ?? 'tidak diketahui'));
        redirect('undangan-email.php');
    }

    if ($action === 'antrekan') {
        if ($waLink === '') {
            flash_set('error', 'Tautan grup WhatsApp belum diatur (wa_group_link).');
            redirect('undangan-email.php');
        }
        $cakupan = ($_POST['cakupan'] ?? 'belum') === 'semua' ? 'semua' : 'belum';
        $daftar = $pdo->query(undangan_sql_belum($cakupan))->fetchAll();
        $n = 0;
        $ins = $pdo->prepare("INSERT INTO email_outbox (tujuan, nama, judul, isi_html, isi_teks, keperluan, status, percobaan, coba_lagi_pada, error_terakhir) VALUES (?, ?, ?, ?, ?, ?, 'antre', 0, NOW(), '')");
        $tandai = $pdo->prepare('UPDATE talents SET undangan_email_at = NOW() WHERE id = ?');
        foreach ($daftar as $t) {
            if (!validate_email($t['email'])) { continue; }
            $r = undangan_render($judul, $isi, trim(explode(' ', trim($t['name']))[0] ?: $t['name']), $waLink, $waNama);
            $ins->execute([$t['email'], $t['name'], $r['judul'], $r['html'], $r['teks'], UNDANGAN_KEPERLUAN]);
            $tandai->execute([(int) $t['id']]);
            $n++;
        }
        security_log($pdo, 'undangan_email_antre', admin_nama_aktif(), $n . ' undangan dimasukkan ke antrean (' . $cakupan . ')');
        flash_set('success', $n . ' undangan masuk antrean. Tekan "Mulai kirim" di bawah, biarkan halaman ini terbuka sampai selesai.');
        redirect('undangan-email.php');
    }

    if ($action === 'kosongkan_antrean') {
        $pdo->exec("UPDATE email_outbox SET status = 'batal' WHERE keperluan = '" . UNDANGAN_KEPERLUAN . "' AND status = 'antre'");
        flash_set('success', 'Antrean undangan yang belum terkirim dibatalkan. Talent itu bisa diantrekan lagi nanti.');
        redirect('undangan-email.php');
    }
}

$totalTalent = (int) $pdo->query('SELECT COUNT(*) FROM talents')->fetchColumn();
$belumWa = (int) $pdo->query('SELECT COUNT(*) FROM (' . undangan_sql_belum('belum') . ') x')->fetchColumn();
$belumEmail = (int) $pdo->query('SELECT COUNT(*) FROM (' . undangan_sql_belum('semua') . ') x')->fetchColumn();
$totalHariIni = email_total_hari_ini($pdo);
$antrean = $pdo->query("SELECT SUM(status='antre') a, SUM(status='terkirim') t, SUM(status='menyerah') m, SUM(status='batal') b, SUM(status='batal' AND error_terakhir LIKE 'dilewati%') lw FROM email_outbox WHERE keperluan = '" . UNDANGAN_KEPERLUAN . "'")->fetch();
$hariIni = undangan_terkirim_hari_ini($pdo);
$gagalTerakhir = $pdo->query("SELECT tujuan, error_terakhir, percobaan, coba_lagi_pada FROM email_outbox WHERE keperluan = '" . UNDANGAN_KEPERLUAN . "' AND status IN ('menyerah') ORDER BY id DESC LIMIT 10")->fetchAll();
$pratinjau = undangan_render($judul, $isi, 'Nama Talent', $waLink ?: 'https://chat.whatsapp.com/....', $waNama);
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><meta name="robots" content="noindex">
<title>Undangan Email | Admin TemanCerita</title>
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
.angka-baris{display:grid;gap:12px;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));margin-bottom:16px;}
.angka-kartu{background:#fff;border:1px solid #E5E9F5;border-radius:14px;padding:16px 18px;}
.angka-kartu b{display:block;font-size:24px;color:#0F2D8A;line-height:1.2;}
.angka-kartu.hijau b{color:#12633A;}.angka-kartu.oranye b{color:#9A5B00;}.angka-kartu.merah b{color:#B3261E;}
.alert{padding:12px 16px;border-radius:12px;margin-bottom:16px;font-size:14px;}
.alert-success{background:#D3F2DD;color:#12633A;}.alert-error{background:#FBD5D5;color:#8A1C1C;}
label.l{display:block;font-size:13px;font-weight:600;color:#33415C;margin:12px 0 6px;}
input[type=text],input[type=number],textarea{width:100%;padding:10px 12px;border:1px solid #D5DCEA;border-radius:10px;font-size:14px;font-family:inherit;}
textarea{min-height:260px;line-height:1.6;}
.dua{display:grid;gap:16px;grid-template-columns:1fr;}
@media(min-width:900px){.dua{grid-template-columns:1.1fr .9fr;}}
.pratinjau{border:1px solid #E5E9F5;border-radius:12px;overflow:hidden;}
.tombol-baris{display:flex;gap:10px;flex-wrap:wrap;align-items:center;margin-top:12px;}
.progress{height:14px;background:#EEF2FB;border-radius:999px;overflow:hidden;margin:12px 0 6px;}
.progress i{display:block;height:100%;background:linear-gradient(90deg,#1848CC,#4A7FD8);width:0;transition:width .4s;}
#logKirim{font-size:12.5px;color:#33415C;max-height:180px;overflow:auto;background:#F8FAFF;border:1px solid #E5E9F5;border-radius:10px;padding:10px 12px;margin-top:10px;white-space:pre-line;}
.pilih{display:flex;gap:14px;flex-wrap:wrap;font-size:14px;margin:8px 0 4px;}
.pilih label{display:flex;gap:6px;align-items:center;cursor:pointer;}
table{width:100%;border-collapse:collapse;font-size:13px;}
td,th{padding:8px 6px;border-bottom:1px solid #EEF1F8;text-align:left;vertical-align:top;}
.btn-danger{color:#B3261E;border-color:#E9A9A4;}
</style>
</head>
<body>
<?php $navAktif = 'undangan'; require __DIR__ . '/../includes/admin-nav.php'; ?>
<div class="wrap">
    <div class="judul">
        <div><h1>Undangan grup lewat email</h1><div class="kecil">Untuk talent yang belum bisa dihubungi lewat WhatsApp. Email dikirim bertahap supaya aman dari batas harian.</div></div>
        <div style="display:flex;gap:8px;flex-wrap:wrap"><a class="btn btn-outline" href="wa-blast.php">Undangan WA</a><a class="btn btn-outline" href="email-log.php">Log Email</a></div>
    </div>
    <?php if ($flash): ?><div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div><?php endif; ?>

    <div class="angka-baris">
        <div class="angka-kartu"><b><?= $totalTalent ?></b><span class="kecil">Talent terdaftar</span></div>
        <div class="angka-kartu hijau"><b><?= (int) ($antrean['t'] ?? 0) ?></b><span class="kecil">Undangan terkirim</span></div>
        <div class="angka-kartu oranye"><b><?= (int) ($antrean['a'] ?? 0) ?></b><span class="kecil">Masih antre</span></div>
        <div class="angka-kartu <?= (int) ($antrean['m'] ?? 0) > 0 ? 'merah' : '' ?>"><b><?= (int) ($antrean['m'] ?? 0) ?></b><span class="kecil">Gagal permanen</span></div>
        <div class="angka-kartu"><b><?= (int) ($antrean['lw'] ?? 0) ?></b><span class="kecil">Dilewati, sudah diundang lewat WA</span></div>
        <div class="angka-kartu"><b><?= $hariIni ?> / <?= $batasHarian ?></b><span class="kecil">Undangan periode ini / jatah</span></div>
        <div class="angka-kartu <?= $totalHariIni >= $batasTotal ? 'merah' : '' ?>"><b><?= $totalHariIni ?> / <?= $batasTotal ?></b><span class="kecil">Semua email periode ini / batas aman</span></div>
    </div>

    <div class="kartu">
        <h2>1. Isi email</h2>
        <p class="kecil" style="margin:0 0 4px">Pakai {nama} untuk nama depan talent, {link} untuk tautan grup, {grup} untuk nama grup. Tautan grup saat ini: <strong><?= $waLink !== '' ? e($waLink) : 'BELUM DIATUR' ?></strong></p>
        <div class="dua">
            <form method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="simpan_template">
                <label class="l">Judul email</label>
                <input type="text" name="judul" value="<?= e($judul) ?>" maxlength="180" required>
                <label class="l">Isi email</label>
                <textarea name="isi" required><?= e($isi) ?></textarea>
                <label class="l">Jatah kirim per hari</label>
                <input type="number" name="batas_harian" value="<?= $batasHarian ?>" min="20" max="2000" style="max-width:160px">
                <p class="kecil" style="margin:6px 0 0">Brevo paket gratis membatasi 300 email per hari untuk semua keperluan, termasuk kode OTP pengguna yang rata-rata 25 sampai 30 per hari. Angka 250 menyisakan ruang aman. Pengiriman juga otomatis berhenti kalau total email hari ini sudah menyentuh <?= $batasTotal ?>.</p>
                <div class="tombol-baris">
                    <button type="submit" class="btn btn-primary">Simpan Template</button>
                    <button type="button" class="btn btn-outline" onclick="if(confirm('Kirim email contoh ke alamat admin?')){document.getElementById('formTes').submit();}">Kirim tes ke email saya</button>
                </div>
            </form>
            <div>
                <label class="l">Pratinjau</label>
                <div class="pratinjau"><?= $pratinjau['html'] ?></div>
                <p class="kecil" style="margin:8px 0 0">Judul: <?= e($pratinjau['judul']) ?></p>
            </div>
        </div>
        <form method="post" id="formTes"><?= csrf_field() ?><input type="hidden" name="action" value="kirim_tes"></form>
    </div>

    <div class="kartu">
        <h2>2. Masukkan ke antrean</h2>
        <p class="kecil" style="margin:0 0 6px">Setiap talent hanya diantrekan sekali. Urutan kirim dari pendaftar terbaru ke terlama, karena pendaftar awal dicicil tim lewat WhatsApp.</p>
        <form method="post" onsubmit="return confirm('Masukkan undangan ke antrean untuk talent yang dipilih? Email belum terkirim sampai kamu menekan Mulai kirim.')">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="antrekan">
            <div class="pilih">
                <label><input type="radio" name="cakupan" value="belum" checked> Hanya yang belum ditandai diundang lewat WA (<?= $belumWa ?> orang)</label>
                <label><input type="radio" name="cakupan" value="semua"> Semua yang belum pernah dapat email undangan (<?= $belumEmail ?> orang)</label>
            </div>
            <div class="tombol-baris">
                <button type="submit" class="btn btn-primary" <?= $waLink === '' ? 'disabled' : '' ?>>Masukkan ke Antrean</button>
                <?php if ((int) ($antrean['a'] ?? 0) > 0): ?>
                    <button type="submit" form="formKosong" class="btn btn-outline btn-danger" onclick="return confirm('Batalkan semua undangan yang masih antre?')">Batalkan antrean</button>
                <?php endif; ?>
            </div>
        </form>
        <form method="post" id="formKosong"><?= csrf_field() ?><input type="hidden" name="action" value="kosongkan_antrean"></form>
    </div>

    <div class="kartu">
        <h2>3. Kirim</h2>
        <p class="kecil" style="margin:0 0 6px">Antrean berjalan sendiri: setiap ada pengunjung situs, beberapa email ikut terkirim, dan otomatis berhenti begitu jatah harian tersentuh lalu lanjut lagi besok. Sebelum tiap email dikirim, sistem mengecek dulu: kalau talent itu sudah ditandai diundang lewat WhatsApp di halaman Undangan WA, emailnya dilewati supaya tidak dobel. Tombol di bawah hanya untuk mempercepat kalau kamu sedang ingin menunggui prosesnya.</p>
        <div class="tombol-baris">
            <button type="button" class="btn btn-primary" id="btnMulai" <?= (int) ($antrean['a'] ?? 0) === 0 ? 'disabled' : '' ?>>Mulai kirim</button>
            <button type="button" class="btn btn-outline" id="btnStop" style="display:none">Berhenti</button>
            <span class="kecil" id="statusKirim"><?= (int) ($antrean['a'] ?? 0) === 0 ? 'Tidak ada antrean.' : (int) ($antrean['a'] ?? 0) . ' email menunggu dikirim.' ?></span>
        </div>
        <div class="progress"><i id="barKirim"></i></div>
        <div class="kecil"><span id="angkaKirim"><?= (int) ($antrean['t'] ?? 0) ?></span> terkirim &middot; <span id="angkaAntre"><?= (int) ($antrean['a'] ?? 0) ?></span> antre &middot; undangan hari ini <span id="angkaHari"><?= $hariIni ?></span>/<?= $batasHarian ?> &middot; semua email hari ini <span id="angkaTotal"><?= $totalHariIni ?></span>/<?= $batasTotal ?></div>
        <div id="logKirim"></div>
    </div>

    <?php if ($gagalTerakhir): ?>
    <div class="kartu">
        <h2>Gagal permanen (10 terakhir)</h2>
        <table><thead><tr><th>Email</th><th>Alasan</th><th>Percobaan</th></tr></thead><tbody>
        <?php foreach ($gagalTerakhir as $g): ?><tr><td><?= e($g['tujuan']) ?></td><td><?= e($g['error_terakhir']) ?></td><td><?= (int) $g['percobaan'] ?></td></tr><?php endforeach; ?>
        </tbody></table>
    </div>
    <?php endif; ?>
</div>
<script>
(function () {
    var CSRF = <?= json_encode(csrf_token()) ?>;
    var btn = document.getElementById('btnMulai'), stop = document.getElementById('btnStop');
    var status = document.getElementById('statusKirim'), bar = document.getElementById('barKirim'), log = document.getElementById('logKirim');
    var nKirim = document.getElementById('angkaKirim'), nAntre = document.getElementById('angkaAntre'), nHari = document.getElementById('angkaHari');
    var jalan = false, totalAwal = 0;
    function tulis(s) { log.textContent = new Date().toLocaleTimeString('id-ID') + '  ' + s + '\n' + log.textContent; }
    function putaran() {
        if (!jalan) return;
        var fd = new FormData(); fd.append('csrf_token', CSRF); fd.append('action', 'proses');
        fetch('undangan-email.php', { method: 'POST', body: fd, credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (!d.ok) { tulis('Gagal memproses.'); selesai(); return; }
                if (typeof d.total_terkirim !== 'undefined') {
                    nKirim.textContent = d.total_terkirim; nAntre.textContent = d.antre; nHari.textContent = d.hari_ini;
                    var nTotal = document.getElementById('angkaTotal');
                    if (nTotal && typeof d.total_hari_ini !== 'undefined') nTotal.textContent = d.total_hari_ini;
                    if (totalAwal === 0) totalAwal = d.total_terkirim + d.antre;
                    bar.style.width = totalAwal > 0 ? Math.round(d.total_terkirim / totalAwal * 100) + '%' : '0';
                    tulis('Putaran: ' + d.terkirim + ' terkirim, ' + d.gagal + ' ditunda, sisa antre ' + d.antre + '.');
                }
                if (d.berhenti) { status.textContent = d.alasan || 'Selesai.'; tulis(d.alasan || 'Selesai.'); selesai(); return; }
                status.textContent = 'Mengirim... sisa ' + d.antre + ' email.';
                setTimeout(putaran, 1500);
            })
            .catch(function () { tulis('Koneksi terputus, coba lagi.'); selesai(); });
    }
    function selesai() { jalan = false; btn.style.display = ''; stop.style.display = 'none'; }
    btn.addEventListener('click', function () {
        jalan = true; btn.style.display = 'none'; stop.style.display = ''; status.textContent = 'Mengirim...'; tulis('Mulai.'); putaran();
    });
    stop.addEventListener('click', function () { jalan = false; status.textContent = 'Dihentikan. Sisa antrean tetap tersimpan.'; selesai(); });
})();
</script>
</body>
</html>
