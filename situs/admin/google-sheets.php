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

$kunci = app_setting($pdo, 'sheets_key', '');
if ($kunci === '') { $kunci = bin2hex(random_bytes(20)); app_setting_save($pdo, 'sheets_key', $kunci); }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    if (($_POST['action'] ?? '') === 'simpan_url') {
        $url = trim((string) ($_POST['sheets_url'] ?? ''));
        if ($url !== '' && !preg_match('#^https://docs\.google\.com/spreadsheets/#', $url)) {
            flash_set('error', 'Tempel link Google Sheets yang diawali https://docs.google.com/spreadsheets/');
        } else {
            app_setting_save($pdo, 'sheets_url', $url);
            flash_set('success', $url === '' ? 'Link dihapus.' : 'Link Google Sheets tersimpan. Tombol di admin panel sekarang membukanya.');
        }
        redirect('google-sheets.php');
    }
    if (($_POST['action'] ?? '') === 'ganti_kunci') {
        app_setting_save($pdo, 'sheets_key', bin2hex(random_bytes(20)));
        flash_set('success', 'Kunci baru dibuat. Salin ulang skrip di bawah ke Apps Script.');
        redirect('google-sheets.php');
    }
}
$sheetsUrl = app_setting($pdo, 'sheets_url', '');
$api = 'https://temanceritaa.com/admin/api-sheets.php?key=' . $kunci;

$skrip = <<<'JS'
/* ============================================================
   TemanCerita x Google Sheets
   Tempel seluruh isi ini di Extensions > Apps Script, lalu Simpan.
   Muat ulang Sheets, akan muncul menu "TemanCerita" di atas.
   ============================================================ */

const API = '__API__';
const NAMA_SHEET = 'Data Talent';

const KOLOM = [
  ['no', 'No'], ['id', 'ID'], ['status', 'Status Seleksi'], ['catatan', 'Catatan Admin'],
  ['nama', 'Nama Lengkap'], ['umur', 'Umur'], ['gender', 'Gender'], ['kota', 'Kota'],
  ['email', 'Email'], ['whatsapp', 'WhatsApp'], ['minat', 'Minat'], ['hobi', 'Hobi'],
  ['rate_online', 'Rate Online / Jam'], ['layanan', 'Layanan Dilamar'],
  ['offline_diminta', 'Rental Offline Diminta'], ['offline_verif', 'Rental Offline Diverifikasi'],
  ['rate_offline', 'Rate Offline / Jam'], ['disetujui', 'Disetujui'], ['akun_aktif', 'Akun Aktif'],
  ['email_terverif', 'Email Terverifikasi'], ['tanggal_daftar', 'Tanggal Daftar'], ['foto', 'Foto'], ['bio', 'Bio']
];
const PILIHAN_STATUS = ['Belum dihubungi', 'Sudah dichat, belum respon', 'Sudah diinterview'];

function onOpen() {
  SpreadsheetApp.getUi().createMenu('TemanCerita')
    .addItem('Tarik data terbaru dari website', 'tarikData')
    .addItem('Kirim semua perubahan ke website', 'kirimSemua')
    .addSeparator()
    .addItem('Pasang sinkron otomatis (sekali saja)', 'pasangTrigger')
    .addToUi();
}

function ambilSheet() {
  const ss = SpreadsheetApp.getActiveSpreadsheet();
  let sh = ss.getSheetByName(NAMA_SHEET);
  if (!sh) { sh = ss.insertSheet(NAMA_SHEET, 0); }
  return sh;
}

function tarikData() {
  const res = UrlFetchApp.fetch(API, { muteHttpExceptions: true });
  const j = JSON.parse(res.getContentText());
  if (!j.ok) { throw new Error('Website menolak: ' + (j.error || res.getResponseCode())); }

  const sh = ambilSheet();
  const header = KOLOM.map(k => k[1]);
  const baris = j.rows.map(r => KOLOM.map(k => r[k[0]] == null ? '' : r[k[0]]));

  sh.clearContents();
  sh.getRange(1, 1, 1, header.length).setValues([header])
    .setFontWeight('bold').setBackground('#0F2D8A').setFontColor('#FFFFFF');
  if (baris.length) { sh.getRange(2, 1, baris.length, header.length).setValues(baris); }
  sh.setFrozenRows(1);
  sh.setFrozenColumns(5);

  const kolStatus = 3, kolCatatan = 4;
  if (baris.length) {
    const rule = SpreadsheetApp.newDataValidation().requireValueInList(PILIHAN_STATUS, true).setAllowInvalid(false).build();
    sh.getRange(2, kolStatus, baris.length, 1).setDataValidation(rule);
    sh.getRange(2, kolCatatan, baris.length, 1).setBackground('#FFFBEA');
  }
  warnaiStatus(sh);
  const lebar = [40, 50, 190, 240, 200, 50, 90, 130, 240, 130, 110, 240, 120, 220, 110, 120, 120, 90, 90, 120, 130, 260, 400];
  lebar.forEach((w, i) => sh.setColumnWidth(i + 1, w));
  sh.getRange(1, 1, 1, 1).setNote('Terakhir ditarik: ' + j.diambil + ' WIB, ' + j.jumlah + ' talent');
}

function warnaiStatus(sh) {
  const rng = sh.getRange('C2:C');
  const rules = [
    [PILIHAN_STATUS[0], '#FBD5D5'],
    [PILIHAN_STATUS[1], '#FFF0C2'],
    [PILIHAN_STATUS[2], '#D3F2DD']
  ].map(p => SpreadsheetApp.newConditionalFormatRule().whenTextEqualTo(p[0]).setBackground(p[1]).setRanges([rng]).build());
  sh.setConditionalFormatRules(rules);
}

function kirimBaris(daftar) {
  const res = UrlFetchApp.fetch(API, {
    method: 'post', contentType: 'application/json',
    payload: JSON.stringify({ rows: daftar }), muteHttpExceptions: true
  });
  const j = JSON.parse(res.getContentText());
  if (!j.ok) { throw new Error('Gagal simpan: ' + (j.error || res.getResponseCode())); }
  return j.diperbarui;
}

function kirimSemua() {
  const sh = ambilSheet();
  const last = sh.getLastRow();
  if (last < 2) { return; }
  const nilai = sh.getRange(2, 2, last - 1, 3).getValues();
  const daftar = nilai.filter(r => r[0]).map(r => ({ id: r[0], status: r[1], catatan: r[2] }));
  const n = kirimBaris(daftar);
  SpreadsheetApp.getActiveSpreadsheet().toast(n + ' talent diperbarui di website', 'TemanCerita', 5);
}

function saatEdit(e) {
  if (!e || !e.range) { return; }
  const sh = e.range.getSheet();
  if (sh.getName() !== NAMA_SHEET) { return; }
  const kol = e.range.getColumn(), brs = e.range.getRow();
  if (brs < 2 || (kol !== 3 && kol !== 4)) { return; }
  const id = sh.getRange(brs, 2).getValue();
  const status = sh.getRange(brs, 3).getValue();
  const catatan = sh.getRange(brs, 4).getValue();
  if (!id) { return; }
  kirimBaris([{ id: id, status: status, catatan: catatan }]);
  sh.getRange(brs, 1).setNote('Tersimpan ke website ' + new Date().toLocaleTimeString('id-ID'));
}

function pasangTrigger() {
  ScriptApp.getProjectTriggers().forEach(t => ScriptApp.deleteTrigger(t));
  const ss = SpreadsheetApp.getActiveSpreadsheet();
  ScriptApp.newTrigger('saatEdit').forSpreadsheet(ss).onEdit().create();
  ScriptApp.newTrigger('tarikData').timeBased().everyMinutes(10).create();
  tarikData();
  SpreadsheetApp.getUi().alert('Sinkron otomatis aktif. Data ditarik tiap 10 menit, dan setiap kamu ubah kolom Status atau Catatan langsung tersimpan ke website.');
}
JS;
$skrip = str_replace('__API__', $api, $skrip);
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Hubungkan Google Sheets | Admin TemanCerita</title>
<link rel="stylesheet" href="../assets/css/style.css?v=<?= (int) @filemtime(__DIR__ . '/../assets/css/style.css') ?>">
<style>
body{margin:0;}
body{background:#F5F7FC;}
.wrap{max-width:960px;margin:0 auto;padding:28px 20px 60px;}
.judul{display:flex;flex-wrap:wrap;gap:12px;align-items:center;justify-content:space-between;margin-bottom:22px;}
.judul h1{margin:0;font-size:26px;color:#0F2D8A;}
.kartu{background:#fff;border:1px solid #E5E9F5;border-radius:14px;padding:22px 24px;margin-bottom:18px;}
.kartu h2{margin:0 0 10px;font-size:18px;color:#0F2D8A;}
.kartu p,.kartu li{font-size:14px;line-height:1.7;color:#33415C;}
.kartu ol{padding-left:22px;margin:8px 0 0;}
.kartu li{margin-bottom:6px;}
.kecil{color:#6B7280;font-size:12.5px;}
textarea{width:100%;min-height:260px;font-family:ui-monospace,Menlo,Consolas,monospace;font-size:12px;line-height:1.5;padding:14px;border:1px solid #D5DCEA;border-radius:12px;background:#0F172A;color:#E2E8F0;resize:vertical;}
.baris{display:flex;gap:10px;flex-wrap:wrap;align-items:center;margin-top:12px;}
.baris input[type=url]{flex:1 1 320px;padding:10px 12px;border:1px solid #D5DCEA;border-radius:10px;font-size:14px;}
.alert{padding:12px 16px;border-radius:12px;margin-bottom:18px;font-size:14px;}
.alert-success{background:#D3F2DD;color:#12633A;}
.alert-error{background:#FBD5D5;color:#8A1C1C;}
code{background:#EEF2FB;padding:2px 6px;border-radius:6px;font-size:13px;}
</style>
</head>
<body>
<?php $navAktif = 'sheets'; require __DIR__ . '/../includes/admin-nav.php'; ?>
<div class="wrap">
    <div class="judul">
        <div>
            <h1>Hubungkan Google Sheets</h1>
            <div class="kecil">Data talent tersinkron dua arah. Ubah status dan catatan di Sheets, langsung tersimpan ke website.</div>
        </div>
    </div>

    <?php if ($flash): ?><div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div><?php endif; ?>

    <div class="kartu">
        <h2>Langkah 1. Buat Google Sheets baru</h2>
        <p>Buka <a href="https://sheets.new" target="_blank" rel="noopener">sheets.new</a>, beri nama misalnya <strong>Seleksi Talent TemanCerita</strong>.</p>
    </div>

    <div class="kartu">
        <h2>Langkah 2. Tempel skrip ini</h2>
        <p>Di Sheets, klik menu <strong>Extensions</strong> lalu <strong>Apps Script</strong>. Hapus isi editor, tempel seluruh kode di bawah, klik ikon simpan.</p>
        <textarea readonly onclick="this.select()"><?= e($skrip) ?></textarea>
        <div class="baris">
            <button type="button" class="btn btn-primary" onclick="const t=document.querySelector('textarea');t.select();document.execCommand('copy');this.innerText='Tersalin';setTimeout(()=>this.innerText='Salin Skrip',2000)">Salin Skrip</button>
            <form method="post" style="margin:0" onsubmit="return confirm('Kunci lama akan berhenti bekerja. Kamu perlu tempel ulang skrip ke Apps Script. Lanjut?')">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="ganti_kunci">
                <button type="submit" class="btn btn-outline">Buat Kunci Baru</button>
            </form>
            <span class="kecil">Skrip ini berisi kunci rahasia. Jangan bagikan ke orang lain.</span>
        </div>
    </div>

    <div class="kartu">
        <h2>Langkah 3. Aktifkan</h2>
        <ol>
            <li>Kembali ke tab Sheets, muat ulang halamannya. Akan muncul menu <strong>TemanCerita</strong> di sebelah menu Help.</li>
            <li>Klik <strong>TemanCerita</strong> lalu <strong>Pasang sinkron otomatis</strong>. Google akan minta izin sekali, pilih akun kamu, klik Advanced lalu Go to project, lalu Allow.</li>
            <li>Selesai. Data langsung terisi, ditarik ulang tiap 10 menit, dan setiap kamu ubah kolom <strong>Status Seleksi</strong> atau <strong>Catatan Admin</strong> langsung tersimpan ke website.</li>
        </ol>
        <p class="kecil" style="margin-top:10px">Kolom lain hanya untuk dibaca. Kalau kamu ubah nama atau nomor di Sheets, perubahannya akan tertimpa saat data ditarik ulang. Ubah data seperti itu tetap lewat website.</p>
    </div>

    <div class="kartu">
        <h2>Langkah 4. Simpan link Sheets di sini</h2>
        <p>Supaya tombol <strong>Buka Google Sheets</strong> di admin panel langsung membuka file yang benar.</p>
        <form method="post" class="baris">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="simpan_url">
            <input type="url" name="sheets_url" value="<?= e($sheetsUrl) ?>" placeholder="https://docs.google.com/spreadsheets/d/...">
            <button type="submit" class="btn btn-primary">Simpan Link</button>
            <?php if ($sheetsUrl): ?><a class="btn btn-outline" href="<?= e($sheetsUrl) ?>" target="_blank" rel="noopener">Buka Sheets</a><?php endif; ?>
        </form>
    </div>
</div>
</body>
</html>
