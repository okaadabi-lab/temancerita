<?php
/**
 * Admin - Pengaturan email.
 *
 * Dua jalur pengiriman:
 *  - Jalur utama  : mailbox Hostinger. Dipakai untuk kode verifikasi dan reset
 *                   password, yaitu email yang harus sampai saat itu juga.
 *  - Jalur massal : Brevo. Dipakai untuk kiriman banyak sekaligus seperti
 *                   undangan grup.
 *
 * Kalau salah satu bermasalah, jalur satunya dipakai otomatis sebagai cadangan.
 *
 * Sandi tidak pernah ditampilkan kembali di halaman ini. Kotaknya selalu kosong;
 * dibiarkan kosong berarti sandi yang lama tetap dipakai.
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

$hasilUji = null;

/** Daftar kolom yang bisa diisi untuk satu jalur. */
function es_kolom(string $awalan): array
{
    return [
        $awalan . 'host'      => ['Server SMTP', 'smtp.hostinger.com'],
        $awalan . 'port'      => ['Port', '465'],
        $awalan . 'user'      => ['Alamat pengirim', 'admin@temanceritaa.com'],
        $awalan . 'login'     => ['Username login (kosongkan kalau sama dengan alamat pengirim)', ''],
        $awalan . 'from_name' => ['Nama pengirim', 'TemanCerita'],
    ];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $aksi = $_POST['aksi'] ?? '';
    $awalan = ($_POST['jalur'] ?? '') === 'utama' ? MAIL_AWALAN_UTAMA : MAIL_AWALAN_MASSAL;

    if ($aksi === 'simpan') {
        foreach (array_keys(es_kolom($awalan)) as $kunci) {
            app_setting_save($pdo, $kunci, trim((string) ($_POST[$kunci] ?? '')));
        }
        $sandi = (string) ($_POST[$awalan . 'pass'] ?? '');
        if ($sandi !== '') {
            app_setting_save($pdo, $awalan . 'pass', $sandi);
        }
        security_log($pdo, 'admin_ubah_email', admin_nama_aktif(), 'jalur ' . mail_rute_nama($awalan) . ($sandi !== '' ? ' (sandi diganti)' : ''));
        flash_set('success', 'Pengaturan jalur ' . mail_rute_nama($awalan) . ' tersimpan.' . ($sandi === '' ? ' Sandi lama tetap dipakai.' : ''));
        redirect('email-settings.php');
    }

    if ($aksi === 'uji') {
        $tujuan = trim((string) ($_POST['tujuan'] ?? ''));
        if (!filter_var($tujuan, FILTER_VALIDATE_EMAIL)) {
            flash_set('error', 'Alamat tujuan uji belum benar.');
            redirect('email-settings.php');
        }
        $rute = mail_rute($pdo, $awalan);
        if (!$rute) {
            flash_set('error', 'Jalur ' . mail_rute_nama($awalan) . ' belum lengkap. Isi alamat pengirim dan sandinya dulu.');
            redirect('email-settings.php');
        }
        $waktu = date('d/m/Y H:i:s');
        $judul = 'Uji kirim TemanCerita (jalur ' . mail_rute_nama($awalan) . ')';
        $teks = "Ini email uji dari halaman admin TemanCerita.\n\nJalur: " . mail_rute_nama($awalan)
            . "\nServer: " . $rute['host'] . ':' . $rute['port']
            . "\nWaktu: " . $waktu . "\n\nKalau kamu menerima ini, jalur tersebut sudah bisa dipakai.";
        $html = '<div style="font-family:Arial,Helvetica,sans-serif;padding:24px;color:#1F2A44">'
            . '<p style="font-size:17px;font-weight:bold;margin:0 0 10px">Uji kirim berhasil</p>'
            . '<p style="margin:0 0 6px">Jalur <b>' . e(mail_rute_nama($awalan)) . '</b> sudah bisa dipakai.</p>'
            . '<p style="margin:0 0 6px;color:#6B7280;font-size:13px">Server: ' . e($rute['host'] . ':' . $rute['port']) . '</p>'
            . '<p style="margin:0;color:#6B7280;font-size:13px">Waktu: ' . e($waktu) . '</p></div>';

        $mulai = microtime(true);
        $kirim = smtp_send_sekali($pdo, $tujuan, 'Admin TemanCerita', $judul, $html, $teks, $rute);
        $lama = (int) round((microtime(true) - $mulai) * 1000);
        email_log_simpan($pdo, $tujuan, 'uji', $judul, !empty($kirim['ok']), 1, $lama, (string) ($kirim['error'] ?? ''), 'jalur ' . mail_rute_nama($awalan) . "\n" . (string) ($kirim['log'] ?? ''), mail_rute_nama($awalan));

        $hasilUji = [
            'ok'     => !empty($kirim['ok']),
            'jalur'  => mail_rute_nama($awalan),
            'tujuan' => $tujuan,
            'lama'   => $lama,
            'error'  => (string) ($kirim['error'] ?? ''),
            'log'    => (string) ($kirim['log'] ?? ''),
        ];
    }
}

$flash = flash_get();
$rute = [
    MAIL_AWALAN_UTAMA  => mail_rute($pdo, MAIL_AWALAN_UTAMA),
    MAIL_AWALAN_MASSAL => mail_rute($pdo, MAIL_AWALAN_MASSAL),
];

$pakaiHariIni = [];
try {
    foreach ($pdo->query("SELECT rute, COUNT(*) AS n FROM email_log WHERE berhasil = 1 AND created_at >= " . email_awal_kuota_sql() . " GROUP BY rute") as $r) {
        $pakaiHariIni[$r['rute']] = (int) $r['n'];
    }
} catch (Throwable $e) {
    $pakaiHariIni = [];
}

$judulJalur = [
    MAIL_AWALAN_UTAMA  => ['Jalur utama', 'Kode verifikasi dan reset password lewat sini. Pakai mailbox Hostinger supaya tidak ikut kehabisan jatah saat undangan massal jalan.'],
    MAIL_AWALAN_MASSAL => ['Jalur massal', 'Undangan grup dan kiriman banyak sekaligus lewat sini. Sekarang memakai Brevo, jatah gratisnya 300 email per hari.'],
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><meta name="robots" content="noindex">
<title>Pengaturan Email | Admin TemanCerita</title>
<link rel="stylesheet" href="../assets/css/style.css?v=<?= (int) @filemtime(__DIR__ . '/../assets/css/style.css') ?>">
<style>
body{margin:0;}
body{background:#F5F7FC;}
.wrap{max-width:940px;margin:0 auto;padding:26px 20px 70px;}
.judul{display:flex;flex-wrap:wrap;gap:12px;align-items:center;justify-content:space-between;margin-bottom:20px;}
.judul h1{margin:0;font-size:25px;color:#0F2D8A;}
.kecil{color:#6B7280;font-size:12.5px;}
.kartu{background:#fff;border:1px solid #E5E9F5;border-radius:14px;padding:20px 22px;margin-bottom:16px;}
.kartu h2{margin:0 0 4px;font-size:18px;color:#0F2D8A;}
.alert{padding:12px 16px;border-radius:12px;margin-bottom:16px;font-size:14px;}
.alert-success{background:#D3F2DD;color:#12633A;}.alert-error{background:#FBD5D5;color:#8A1C1C;}
label{display:block;font-size:13px;font-weight:600;color:#1F2A44;margin:12px 0 5px;}
input[type=text],input[type=password],input[type=email],input[type=number]{width:100%;padding:10px 12px;border:1px solid #D5DCEA;border-radius:10px;font-size:14px;font-family:inherit;box-sizing:border-box;}
.baris{display:grid;grid-template-columns:1fr 1fr;gap:14px;}
@media(max-width:640px){.baris{grid-template-columns:1fr;}}
.lencana{display:inline-block;padding:3px 10px;border-radius:999px;font-size:11.5px;font-weight:700;letter-spacing:.3px;}
.hidup{background:#D3F2DD;color:#12633A;}.mati{background:#FBE3D5;color:#93400F;}
.log{background:#0F1729;color:#C7D7F5;border-radius:10px;padding:14px;font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:12px;white-space:pre-wrap;max-height:280px;overflow:auto;margin-top:10px;}
.catatan{background:#FFF7E8;border:1px solid #E9C9A4;border-radius:12px;padding:14px 16px;font-size:13.5px;color:#9A5B00;line-height:1.7;}
</style>
</head>
<body>
<?php $navAktif = 'email'; require __DIR__ . '/../includes/admin-nav.php'; ?>
<div class="wrap">
    <div class="judul">
        <div>
            <h1>Pengaturan email</h1>
            <div class="kecil">Dua jalur terpisah supaya kode reset tidak pernah lagi tertahan gara-gara undangan massal menghabiskan jatah.</div>
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap">
            <a class="btn btn-outline" href="email-log.php">Log Email</a>
        </div>
    </div>

    <?php if ($flash): ?><div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div><?php endif; ?>

    <?php if ($hasilUji): ?>
        <div class="alert alert-<?= $hasilUji['ok'] ? 'success' : 'error' ?>">
            <?php if ($hasilUji['ok']): ?>
                Email uji lewat jalur <?= e($hasilUji['jalur']) ?> berhasil dikirim ke <?= e($hasilUji['tujuan']) ?> dalam <?= (int) $hasilUji['lama'] ?> ms. Cek kotak masuk, termasuk folder spam.
            <?php else: ?>
                Gagal kirim lewat jalur <?= e($hasilUji['jalur']) ?>: <?= e($hasilUji['error']) ?>
            <?php endif; ?>
        </div>
        <?php if ($hasilUji['log'] !== ''): ?>
            <div class="kartu">
                <h2>Percakapan dengan server email</h2>
                <div class="kecil">Sandi tidak ikut tercatat, bagian itu diganti tulisan disembunyikan.</div>
                <div class="log"><?= e($hasilUji['log']) ?></div>
            </div>
        <?php endif; ?>
    <?php endif; ?>

    <?php foreach ([MAIL_AWALAN_UTAMA, MAIL_AWALAN_MASSAL] as $awalan): ?>
        <?php $aktif = $rute[$awalan] !== null; ?>
        <div class="kartu">
            <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
                <h2><?= e($judulJalur[$awalan][0]) ?></h2>
                <span class="lencana <?= $aktif ? 'hidup' : 'mati' ?>"><?= $aktif ? 'AKTIF' : 'BELUM DIISI' ?></span>
                <span class="kecil">terkirim hari ini: <?= (int) ($pakaiHariIni[mail_rute_nama($awalan)] ?? 0) ?></span>
            </div>
            <p class="kecil" style="margin:6px 0 0;line-height:1.7;"><?= e($judulJalur[$awalan][1]) ?></p>

            <form method="post" autocomplete="off">
                <?= csrf_field() ?>
                <input type="hidden" name="aksi" value="simpan">
                <input type="hidden" name="jalur" value="<?= $awalan === MAIL_AWALAN_UTAMA ? 'utama' : 'massal' ?>">
                <div class="baris">
                    <?php foreach (es_kolom($awalan) as $kunci => $info): ?>
                        <div<?= strpos($kunci, 'login') !== false ? ' style="grid-column:1/-1"' : '' ?>>
                            <label for="<?= e($kunci) ?>"><?= e($info[0]) ?></label>
                            <input type="text" id="<?= e($kunci) ?>" name="<?= e($kunci) ?>"
                                   value="<?= e((string) app_setting($pdo, $kunci, '')) ?>"
                                   placeholder="<?= e($info[1]) ?>" autocomplete="off">
                        </div>
                    <?php endforeach; ?>
                    <div style="grid-column:1/-1">
                        <label for="<?= e($awalan) ?>pass">Sandi email <?= $aktif ? '(sudah terisi, kosongkan kalau tidak diganti)' : '(belum diisi)' ?></label>
                        <input type="password" id="<?= e($awalan) ?>pass" name="<?= e($awalan) ?>pass" value="" placeholder="<?= $aktif ? 'biarkan kosong untuk memakai sandi yang sekarang' : 'tempel sandi mailbox di sini' ?>" autocomplete="new-password">
                        <div class="kecil" style="margin-top:5px;">Sandi tidak pernah ditampilkan lagi setelah disimpan, dan tidak ikut tercatat di log pengiriman.</div>
                    </div>
                </div>
                <div style="margin-top:16px;display:flex;gap:10px;flex-wrap:wrap;align-items:center;">
                    <button class="btn btn-primary" type="submit">Simpan jalur <?= e(mail_rute_nama($awalan)) ?></button>
                </div>
            </form>

            <form method="post" style="margin-top:14px;padding-top:14px;border-top:1px dashed #E5E9F5;display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end;">
                <?= csrf_field() ?>
                <input type="hidden" name="aksi" value="uji">
                <input type="hidden" name="jalur" value="<?= $awalan === MAIL_AWALAN_UTAMA ? 'utama' : 'massal' ?>">
                <div style="flex:1;min-width:240px;">
                    <label for="tujuan-<?= e($awalan) ?>" style="margin-top:0">Kirim email uji ke</label>
                    <input type="email" id="tujuan-<?= e($awalan) ?>" name="tujuan" value="<?= e((string) app_setting($pdo, $awalan . 'user', '')) ?>" placeholder="alamat tujuan uji">
                </div>
                <button class="btn btn-outline" type="submit" <?= $aktif ? '' : 'disabled' ?>>Kirim uji</button>
            </form>
        </div>
    <?php endforeach; ?>

    <div class="catatan">
        <b>Cara mengisi jalur utama.</b> Di hPanel buka Email, pilih kotak surat admin@temanceritaa.com, atur sandinya di sana, lalu tempel sandi yang sama ke kotak di atas. Server diisi smtp.hostinger.com, port 465, alamat pengirim admin@temanceritaa.com, username login dikosongkan saja. Setelah tersimpan, tekan Kirim uji dan pastikan emailnya benar-benar masuk sebelum dianggap beres.
    </div>
</div>
</body>
</html>
