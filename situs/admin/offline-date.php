<?php
/**
 * Admin > Offline Date.
 *
 * Talent mendaftar offline date sendiri dari dashboard (KTP terverifikasi,
 * isi tarif, setujui empat aturan) dan langsung tampil di Rental Offline.
 * Karena tidak ada langkah persetujuan admin, halaman ini yang jadi tempat
 * memantau: siapa yang terdaftar, sejak kapan, tarifnya berapa, kenapa ada
 * yang tidak tampil, siapa yang bisa diajak mendaftar, dan jejak semua
 * kejadiannya. Akses juga bisa dicabut dan dipulihkan dari sini.
 *
 * Tab:
 *   terdaftar  semua yang terdaftar, termasuk yang dijeda atau tidak tampil
 *   dicabut    akses yang dicabut admin, lengkap dengan alasannya
 *   calon      KTP sudah terverifikasi tapi belum mendaftar
 *   riwayat    jejak daftar, atur, keluar, gugur, cabut, dan pulih
 *
 * Data diambil lewat includes/offline-admin.php. Tombol cabut dan pulihkan
 * lewat talent_kontrol(), fungsi yang sama dengan halaman Talent Aktif.
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/foto.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin.php';
require_once __DIR__ . '/../includes/services.php';
require_once __DIR__ . '/../includes/orders.php';
require_once __DIR__ . '/../includes/saldo.php';
require_once __DIR__ . '/../includes/level.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/talent-kontrol.php';
require_once __DIR__ . '/../includes/offline-admin.php';
require_once __DIR__ . '/../includes/rental-saring.php';

$pdo = temancerita_db();
require_admin_login();

$tab = (string) ($_GET['tab'] ?? 'terdaftar');
if (!isset(OFFLINE_ADMIN_TAB[$tab])) {
    $tab = 'terdaftar';
}

/* Hanya dua tindakan yang boleh dari halaman ini. Tindakan lain milik
   halaman Talent Aktif, dan tidak ikut terbuka di sini hanya karena
   talent_kontrol() menerimanya. */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $aksi = (string) ($_POST['aksi'] ?? '');
    $tabKembali = (string) ($_POST['tab'] ?? 'terdaftar');
    if (!isset(OFFLINE_ADMIN_TAB[$tabKembali])) {
        $tabKembali = 'terdaftar';
    }
    if (!in_array($aksi, ['offline_cabut', 'offline_pulihkan'], true)) {
        flash_set('error', 'Tindakan itu tidak tersedia di halaman ini.');
    } else {
        $hasil = talent_kontrol($pdo, $aksi, (int) ($_POST['id'] ?? 0), ['alasan' => $_POST['alasan'] ?? null], admin_nama_aktif());
        flash_set($hasil['jenis'], $hasil['pesan']);
    }
    redirect('offline-date.php?tab=' . rawurlencode($tabKembali));
}

$flash = flash_get();

$saring = [
    'cari'    => trim((string) ($_GET['cari'] ?? '')),
    'kota'    => trim((string) ($_GET['kota'] ?? '')),
    'keadaan' => (string) ($_GET['keadaan'] ?? ''),
    'gender'  => rental_saring_dari($_GET)['gender'],
    'umur'    => rental_saring_dari($_GET)['umur'],
    'urut'    => (string) ($_GET['urut'] ?? 'baru'),
    /* Akun uji disembunyikan dari daftar, sama seperti di angka ringkas.
       ?uji=1 memunculkannya, untuk memeriksa akun uji kalau perlu. */
    'uji'     => ($_GET['uji'] ?? '') === '1' ? '1' : '',
];
if (!isset(OFFLINE_ADMIN_URUT[$saring['urut']])) {
    $saring['urut'] = 'baru';
}
/* Saringan keadaan hanya berarti di tab Terdaftar. */
if ($tab !== 'terdaftar' || !isset(OFFLINE_ADMIN_KEADAAN[$saring['keadaan']])) {
    $saring['keadaan'] = '';
}
$talentRiwayat = max(0, (int) ($_GET['talent'] ?? 0));

$tanggal = offline_admin_tanggal_daftar($pdo);
$ringkas = offline_admin_ringkas($pdo, $tanggal);

$talent = [];
$statOrder = [];
$rating = [];
$riwayat = [];
$kotaPilihan = [];
$namaRiwayat = '';
if ($tab === 'riwayat') {
    $riwayat = offline_admin_riwayat($pdo, $talentRiwayat, ($_GET['ekspor'] ?? '') === 'xlsx' ? 2000 : 300);
    if ($talentRiwayat > 0) {
        $s = $pdo->prepare('SELECT name FROM talents WHERE id = ?');
        $s->execute([$talentRiwayat]);
        $namaRiwayat = (string) ($s->fetchColumn() ?: ($riwayat[0]['nama'] ?? ''));
    }
} else {
    $talent = offline_admin_daftar($pdo, $tab, $saring, $tanggal);
    $idSemua = array_map(static fn ($t) => (int) $t['id'], $talent);
    $statOrder = offline_admin_order($pdo, $idSemua);
    $rating = $idSemua ? get_rating_stats_bulk($pdo, $idSemua) : [];
    $kotaPilihan = offline_admin_kota($pdo, $tab, $saring['uji'] === '1');
}

/* ─────────────────────────────────────────────────────────────────────────
   Unduh Excel. Isinya sama dengan yang sedang tampil (tab dan saringan yang
   sama). Setiap unduhan dicatat karena berkasnya memuat nomor HP dan email.
   ───────────────────────────────────────────────────────────────────────── */
if (($_GET['ekspor'] ?? '') === 'xlsx') {
    require_once __DIR__ . '/../includes/xlsx.php';
    $isi = $tab === 'riwayat'
        ? offline_admin_ekspor_riwayat($riwayat)
        : offline_admin_ekspor($tab, $talent, $statOrder, $rating);
    $namaFile = 'Offline-Date-' . str_replace(' ', '-', OFFLINE_ADMIN_TAB[$tab]) . '-TemanCerita-' . date('Y-m-d-Hi') . '.xlsx';
    $tmp = sys_get_temp_dir() . '/tc-' . bin2hex(random_bytes(6)) . '.xlsx';
    try {
        xl_write($tmp, $isi['sheet'], $isi['data'], $isi['lebar']);
    } catch (Throwable $e) {
        flash_set('error', 'Gagal membuat file Excel: ' . $e->getMessage());
        redirect('offline-date.php?tab=' . rawurlencode($tab));
    }
    security_log($pdo, 'offline_ekspor', admin_nama_aktif(), 'tab ' . $tab . ', ' . (count($isi['data']) - 1) . ' baris');
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $namaFile . '"');
    header('Content-Length: ' . filesize($tmp));
    header('Cache-Control: no-store');
    readfile($tmp);
    unlink($tmp);
    exit;
}

/** Alamat halaman ini dengan parameter tertentu diganti. */
$alamat = static function (array $ganti = []) use ($tab, $saring): string {
    $p = array_merge(['tab' => $tab], array_filter($saring, static fn ($v) => $v !== '' && $v !== 'baru'), $ganti);
    $p = array_filter($p, static fn ($v) => $v !== '' && $v !== null);
    return 'offline-date.php?' . http_build_query($p);
};

$jumlahTab = [
    'terdaftar' => $ringkas['terdaftar'],
    'dicabut'   => $ringkas['dicabut'],
    'calon'     => $ringkas['calon'],
];
$adaSaringan = $saring['cari'] !== '' || $saring['kota'] !== '' || $saring['keadaan'] !== '' || $saring['gender'] !== '' || $saring['umur'] !== '';

$navAktif = 'offline';
$page_title = 'Rental Pacar | Admin TemanCerita';
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= e($page_title) ?></title>
<link rel="icon" href="/assets/img/favicon-32.png">
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<style>
:root{--biru:#0F2D8A;--biru2:#4A7FD8;--garis:#E5E9F5;--teks:#1F2A44;--abu:#6B7A99;--latar:#F4F6FC;}
*{box-sizing:border-box;}
body{margin:0;background:var(--latar);color:var(--teks);font-family:'DM Sans',system-ui,sans-serif;}
.bungkus{max-width:1180px;margin:0 auto;padding:22px 20px 70px;}
h1{font-size:22px;margin:0 0 4px;}
.sub{color:var(--abu);font-size:13.5px;margin:0 0 20px;line-height:1.6;max-width:820px;}
a{color:var(--biru2);}

.alert{padding:12px 16px;border-radius:10px;margin-bottom:16px;font-size:14px;}
.alert-success{background:#DCE8FF;color:#163A9E;}
.alert-error{background:#FBE0E5;color:#8A2038;}

.angka-baris{display:grid;gap:12px;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));margin-bottom:12px;}
.angka-kartu{background:#fff;border:1px solid var(--garis);border-radius:12px;padding:14px 16px;text-decoration:none;color:inherit;display:block;transition:border-color .15s,box-shadow .15s;}
a.angka-kartu:hover{border-color:#C9D6F2;box-shadow:0 4px 14px rgba(15,45,138,.07);}
.angka-kartu b{display:block;font-size:24px;line-height:1.2;}
.angka-kartu span{font-size:12.5px;color:var(--abu);}
.angka-kartu.aktif{border-color:var(--biru2);box-shadow:inset 0 0 0 1px var(--biru2);}
.tarif-ringkas{font-size:13px;color:var(--abu);margin:0 0 18px;}
.tarif-ringkas b{color:var(--teks);}

.tab-baris{display:flex;gap:4px;border-bottom:1px solid var(--garis);margin:0 0 16px;overflow-x:auto;scrollbar-width:none;}
.tab-baris::-webkit-scrollbar{display:none;}
.tab-baris a{padding:10px 14px;font-size:14px;font-weight:600;color:var(--abu);text-decoration:none;border-bottom:2px solid transparent;margin-bottom:-1px;white-space:nowrap;display:inline-flex;align-items:center;gap:7px;}
.tab-baris a:hover{color:var(--teks);}
.tab-baris a.aktif{color:var(--biru);border-bottom-color:var(--biru);}
.tab-baris small{font-size:11px;font-weight:700;background:#EEF1F8;color:var(--abu);border-radius:999px;padding:1px 7px;}
.tab-baris a.aktif small{background:#DCE8FF;color:#1E4BD0;}

.saring{background:#fff;border:1px solid var(--garis);border-radius:12px;padding:14px 16px;margin-bottom:14px;
  display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end;}
.saring label{display:block;font-size:11.5px;color:var(--abu);margin-bottom:4px;font-weight:600;}
.saring input[type=text],.saring select{border:1px solid var(--garis);border-radius:8px;padding:8px 10px;
  font-family:inherit;font-size:13.5px;background:#fff;color:var(--teks);min-width:150px;max-width:100%;}
.saring button{background:var(--biru);color:#fff;border:none;border-radius:8px;padding:9px 18px;
  font-family:inherit;font-size:13.5px;font-weight:600;cursor:pointer;}
.saring a.bersih{font-size:13px;color:var(--abu);text-decoration:none;padding:9px 4px;}
.saring .unduh{margin-left:auto;}

.baris-info{display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin:0 0 12px;}
.baris-info p{margin:0;font-size:13.5px;color:var(--abu);}

.kartu{background:#fff;border:1px solid var(--garis);border-radius:14px;padding:16px;margin-bottom:12px;}
.kartu.redup{background:#FAFBFE;border-style:dashed;}
.atas{display:flex;gap:14px;align-items:flex-start;flex-wrap:wrap;}
.foto{width:58px;height:58px;border-radius:12px;object-fit:cover;background:#E8EDF9;flex-shrink:0;}
.foto-kosong{display:flex;align-items:center;justify-content:center;color:var(--biru2);font-weight:800;font-size:22px;}
.nama{font-size:16.5px;font-weight:700;margin:0;display:flex;align-items:center;gap:8px;flex-wrap:wrap;}
.nama a{color:inherit;text-decoration:none;}
.nama a:hover{text-decoration:underline;}
.meta{font-size:12.5px;color:var(--abu);margin:3px 0 0;line-height:1.5;word-break:break-word;}
.harga{text-align:right;min-width:130px;margin-left:auto;}
.harga b{display:block;font-size:18px;font-weight:800;}

.tanda{display:inline-flex;align-items:center;gap:4px;padding:2px 9px;border-radius:999px;
  font-size:11px;font-weight:700;white-space:nowrap;}
.t-tampil{background:#DCE8FF;color:#1E4BD0;}
.t-jeda{background:#FFF1D6;color:#7A5A00;}
.t-lain{background:#EEF1F8;color:#6B7A99;}
.t-dicabut{background:#FBE0E5;color:#8A2038;}
.t-verif{background:#EEF3FF;color:#0F2D8A;border:1px solid #D5E0FA;}
.t-baru{background:#0F2D8A;color:#fff;}

.angka-mini{display:flex;gap:18px;flex-wrap:wrap;margin:12px 0 0;padding-top:12px;border-top:1px solid var(--garis);}
.angka-mini div{font-size:12.5px;color:var(--abu);}
.angka-mini b{display:block;font-size:15px;color:var(--teks);}

.catatan{margin-top:10px;border-radius:8px;padding:9px 12px;font-size:12.5px;line-height:1.55;}
.catatan-kuning{background:#FFFBF0;border:1px solid #F0E2BF;color:#7A5A00;}
.catatan-merah{background:#FFF5F7;border:1px solid #F1CBD3;color:#8A2038;}
.catatan-abu{background:#F6F8FC;border:1px solid var(--garis);color:var(--abu);}
.catatan-foto a{color:#7A5A00;font-weight:700;margin-left:4px;white-space:nowrap;}

.tombol-baris{display:flex;gap:8px;flex-wrap:wrap;margin-top:12px;}
.tbl{border:1px solid var(--garis);background:#fff;color:var(--teks);border-radius:8px;
  padding:7px 13px;font-family:inherit;font-size:12.5px;font-weight:600;cursor:pointer;
  text-decoration:none;display:inline-flex;align-items:center;gap:5px;white-space:nowrap;}
.tbl:hover{background:#F3F6FD;}
.tbl-utama{background:var(--biru);border-color:var(--biru);color:#fff;}
.tbl-utama:hover{background:#0C2470;}
.tbl-merah{background:#FBE0E5;border-color:#E9B7C1;color:#8A2038;}
form.sebaris{display:inline;}

details.lanjut{margin-top:10px;}
details.lanjut summary{cursor:pointer;font-size:12.5px;color:var(--biru2);font-weight:600;list-style:none;}
details.lanjut summary::-webkit-details-marker{display:none;}
details.lanjut .isi{margin-top:10px;padding-top:10px;border-top:1px dashed var(--garis);}
details.lanjut input[type=text]{border:1px solid var(--garis);border-radius:8px;padding:7px 10px;font-family:inherit;font-size:13px;width:100%;}
details.lanjut label{display:block;font-size:11.5px;color:var(--abu);margin-bottom:4px;font-weight:600;}
.form-cabut{display:flex;gap:8px;align-items:flex-end;flex-wrap:wrap;}
.form-cabut > div{flex:1;min-width:220px;}

.aturan{background:#fff;border:1px solid var(--garis);border-radius:12px;padding:12px 16px;margin:0 0 16px;}
.aturan summary{cursor:pointer;font-size:13px;font-weight:600;color:var(--teks);}
.aturan ol{margin:10px 0 2px;padding-left:20px;font-size:13px;color:var(--teks);line-height:1.6;}

.kosong{background:#fff;border:1px dashed var(--garis);border-radius:14px;padding:40px 20px;text-align:center;color:var(--abu);font-size:14px;line-height:1.6;}
.kosong b{color:var(--teks);}

.gulir{overflow-x:auto;background:#fff;border:1px solid var(--garis);border-radius:14px;}
table.tabel{width:100%;border-collapse:collapse;font-size:13px;}
.tabel th{text-align:left;font-size:11.5px;color:var(--abu);font-weight:700;text-transform:uppercase;letter-spacing:.03em;
  padding:11px 14px;border-bottom:1px solid var(--garis);background:#FAFBFE;white-space:nowrap;}
.tabel td{padding:11px 14px;border-bottom:1px solid #EEF1F8;vertical-align:middle;}
.tabel tr:last-child td{border-bottom:none;}
.tabel .orang{display:flex;align-items:center;gap:10px;min-width:180px;}
.tabel .orang img,.tabel .orang .foto-kecil{width:36px;height:36px;border-radius:9px;object-fit:cover;background:#E8EDF9;flex-shrink:0;}
.tabel .foto-kecil{display:flex;align-items:center;justify-content:center;color:var(--biru2);font-weight:800;}
.tabel .orang a{color:var(--teks);font-weight:600;text-decoration:none;}
.tabel .orang a:hover{text-decoration:underline;}
.tabel .kecil{font-size:12px;color:var(--abu);}
.tabel .nowrap{white-space:nowrap;}

@media(max-width:640px){
  .bungkus{padding:18px 14px 60px;}
  .harga{text-align:left;margin-left:0;min-width:0;flex-basis:100%;}
  .harga b{display:inline;margin-right:6px;}
  .harga .meta{display:inline;}
  .harga .meta + .meta::before{content:" \00B7  ";}
  .saring{padding:12px;}
  .saring > div{flex:1 1 100%;}
  .saring input[type=text],.saring select{width:100%;min-width:0;}
  .saring .unduh{margin-left:0;}
  /* Di HP tabel jadi tumpukan kartu, supaya tidak perlu digeser ke samping. */
  .gulir{border:none;background:transparent;overflow:visible;}
  table.tabel,.tabel tbody,.tabel tr,.tabel td{display:block;width:100%;}
  .tabel thead{display:none;}
  .tabel tr{background:#fff;border:1px solid var(--garis);border-radius:12px;padding:10px 14px;margin-bottom:10px;}
  .tabel td,.tabel tr:last-child td{border:none;padding:3px 0;}
  .tabel td.nowrap{white-space:normal;}
  .tabel td[data-label]::before{content:attr(data-label) ": ";font-size:12px;color:var(--abu);}
  .tabel td.aksi{padding-top:8px;}
  .tabel td.waktu{font-size:12px;color:var(--abu);}
}
</style>
</head>
<body>
<?php require __DIR__ . '/../includes/admin-nav.php'; ?>

<div class="bungkus">
  <h1>Rental Pacar</h1>
  <p class="sub">
    Talent mendaftar sendiri dari dashboard setelah KTP-nya terverifikasi, lalu langsung tampil di
    <a href="/rental-offline.php" target="_blank" rel="noopener">Rental Pacar</a> tanpa menunggu persetujuan.
    Di sini kamu bisa melihat siapa saja yang terdaftar, sejak kapan, tarifnya berapa, mengajak talent yang
    sudah memenuhi syarat, dan mencabut akses kalau ada masalah.
  </p>

  <?php if ($flash): ?>
    <div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
  <?php endif; ?>

  <div class="angka-baris">
    <a class="angka-kartu<?= $tab === 'terdaftar' && $saring['keadaan'] === 'tampil' ? ' aktif' : '' ?>" href="offline-date.php?tab=terdaftar&amp;keadaan=tampil">
      <b style="color:#1E4BD0"><?= (int) $ringkas['tampil'] ?></b><span>Tampil di Rental Pacar</span>
    </a>
    <a class="angka-kartu<?= $tab === 'terdaftar' && $saring['keadaan'] === 'jeda' ? ' aktif' : '' ?>" href="offline-date.php?tab=terdaftar&amp;keadaan=jeda">
      <b style="color:#7A5A00"><?= (int) $ringkas['jeda'] ?></b><span>Dijeda talent</span>
    </a>
    <a class="angka-kartu<?= $tab === 'terdaftar' && $saring['keadaan'] === 'lain' ? ' aktif' : '' ?>" href="offline-date.php?tab=terdaftar&amp;keadaan=lain">
      <b style="color:#6B7A99"><?= (int) $ringkas['lain'] ?></b><span>Terdaftar, tidak tampil</span>
    </a>
    <a class="angka-kartu" href="offline-date.php?tab=terdaftar">
      <b><?= (int) $ringkas['baru'] ?></b><span>Daftar <?= (int) OFFLINE_ADMIN_HARI_BARU ?> hari terakhir</span>
    </a>
    <a class="angka-kartu<?= $tab === 'dicabut' ? ' aktif' : '' ?>" href="offline-date.php?tab=dicabut">
      <b style="color:#8A2038"><?= (int) $ringkas['dicabut'] ?></b><span>Dicabut admin</span>
    </a>
    <a class="angka-kartu<?= $tab === 'calon' ? ' aktif' : '' ?>" href="offline-date.php?tab=calon">
      <b style="color:#0F2D8A"><?= (int) $ringkas['calon'] ?></b><span>KTP terverifikasi, belum daftar</span>
    </a>
    <a class="angka-kartu" href="verifikasi-identitas.php">
      <b style="color:#7A5A00"><?= (int) $ringkas['ktp_menunggu'] ?></b><span>KTP menunggu diperiksa</span>
    </a>
  </div>

  <?php if ($ringkas['tampil'] > 0): ?>
    <p class="tarif-ringkas">
      Tarif offline yang sedang tampil: terendah <b><?= e(format_rupiah($ringkas['tarif_min'])) ?></b>,
      rata-rata <b><?= e(format_rupiah($ringkas['tarif_rata'])) ?></b>,
      tertinggi <b><?= e(format_rupiah($ringkas['tarif_maks'])) ?></b> per jam.
    </p>
  <?php else: ?>
    <p class="tarif-ringkas">Belum ada talent yang tampil di Rental Pacar, jadi halaman itu masih menampilkan keterangan kosong.</p>
  <?php endif; ?>

  <nav class="tab-baris" aria-label="Bagian">
    <?php foreach (OFFLINE_ADMIN_TAB as $kunci => $label): ?>
      <a class="<?= $tab === $kunci ? 'aktif' : '' ?>" href="offline-date.php?tab=<?= e($kunci) ?>">
        <?= e($label) ?><?php if (isset($jumlahTab[$kunci])): ?><small><?= (int) $jumlahTab[$kunci] ?></small><?php endif; ?>
      </a>
    <?php endforeach; ?>
  </nav>

<?php if ($tab === 'riwayat'): ?>

  <div class="baris-info">
    <p>
      <?php if ($talentRiwayat > 0): ?>
        Riwayat <strong><?= e($namaRiwayat !== '' ? $namaRiwayat : 'talent #' . $talentRiwayat) ?></strong>,
        <?= count($riwayat) ?> kejadian. <a href="offline-date.php?tab=riwayat">Tampilkan semua talent</a>
      <?php else: ?>
        <?= count($riwayat) ?> kejadian terakhir: pendaftaran, perubahan tarif atau jeda, keluar, gugur karena KTP, pencabutan, dan pemulihan.
      <?php endif; ?>
    </p>
    <?php if ($riwayat): ?>
      <a class="tbl" href="<?= e($alamat(['talent' => $talentRiwayat ?: '', 'ekspor' => 'xlsx'])) ?>">Unduh Excel</a>
    <?php endif; ?>
  </div>

  <?php if (!$riwayat): ?>
    <div class="kosong">Belum ada kejadian rental pacar yang tercatat<?= $talentRiwayat > 0 ? ' untuk talent ini' : '' ?>.</div>
  <?php else: ?>
    <div class="gulir">
      <table class="tabel">
        <thead><tr><th>Waktu</th><th>Talent</th><th>Kejadian</th><th>Keterangan</th></tr></thead>
        <tbody>
        <?php foreach ($riwayat as $r):
            $kelas = [
                'offline_daftar' => 't-tampil', 'offline_atur' => 't-lain', 'offline_keluar' => 't-lain',
                'offline_gugur' => 't-jeda', 'offline_cabut' => 't-dicabut', 'offline_pulih' => 't-verif',
            ][$r['jenis']] ?? 't-lain';
        ?>
          <tr>
            <td class="nowrap waktu"><?= e(offline_admin_waktu($r['pada'])) ?></td>
            <td class="nowrap">
              <?php if ($r['talent_id'] > 0): ?>
                <a href="offline-date.php?tab=riwayat&amp;talent=<?= (int) $r['talent_id'] ?>"><?= e($r['nama'] !== '' ? $r['nama'] : 'Talent #' . $r['talent_id']) ?></a>
                <span class="kecil">#<?= (int) $r['talent_id'] ?></span>
              <?php else: ?>
                <?= e($r['nama']) ?>
              <?php endif; ?>
            </td>
            <td class="nowrap"><span class="tanda <?= e($kelas) ?>"><?= e($r['label']) ?></span></td>
            <td><?= e($r['keterangan']) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>

<?php else: ?>

  <form class="saring" method="get">
    <input type="hidden" name="tab" value="<?= e($tab) ?>">
    <div>
      <label for="s-cari">Cari</label>
      <input type="text" id="s-cari" name="cari" value="<?= e($saring['cari']) ?>" placeholder="Nama, kota, nomor, email">
    </div>
    <div>
      <label for="s-kota">Kota</label>
      <select id="s-kota" name="kota">
        <option value="">Semua kota</option>
        <?php foreach ($kotaPilihan as $kota => $n): ?>
          <option value="<?= e($kota) ?>" <?= $saring['kota'] === $kota ? 'selected' : '' ?>><?= e($kota) ?> (<?= (int) $n ?>)</option>
        <?php endforeach; ?>
        <?php if ($saring['kota'] !== '' && !isset($kotaPilihan[$saring['kota']])): ?>
          <option value="<?= e($saring['kota']) ?>" selected><?= e($saring['kota']) ?></option>
        <?php endif; ?>
      </select>
    </div>
    <div>
      <label for="s-gender">Kelamin</label>
      <select id="s-gender" name="gender">
        <option value="">Semua</option>
        <?php foreach (RENTAL_GENDER as $kunci => $label): ?>
          <option value="<?= e($kunci) ?>" <?= $saring['gender'] === $kunci ? 'selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label for="s-umur">Umur</label>
      <select id="s-umur" name="umur">
        <option value="">Semua umur</option>
        <?php foreach (RENTAL_UMUR as $kunci => $k): ?>
          <option value="<?= e($kunci) ?>" <?= $saring['umur'] === $kunci ? 'selected' : '' ?>><?= e($k['label']) ?> tahun</option>
        <?php endforeach; ?>
      </select>
    </div>
    <?php if ($tab === 'terdaftar'): ?>
      <div>
        <label for="s-keadaan">Keadaan</label>
        <select id="s-keadaan" name="keadaan">
          <option value="">Semua</option>
          <?php foreach (OFFLINE_ADMIN_KEADAAN as $kunci => $label): ?>
            <option value="<?= e($kunci) ?>" <?= $saring['keadaan'] === $kunci ? 'selected' : '' ?>><?= e($label) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    <?php endif; ?>
    <div>
      <label for="s-urut">Urutkan</label>
      <select id="s-urut" name="urut">
        <?php foreach (OFFLINE_ADMIN_URUT as $kunci => $label): ?>
          <option value="<?= e($kunci) ?>" <?= $saring['urut'] === $kunci ? 'selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <button type="submit">Terapkan</button>
    <?php if ($adaSaringan || $saring['urut'] !== 'baru'): ?>
      <a class="bersih" href="offline-date.php?tab=<?= e($tab) ?>">Bersihkan</a>
    <?php endif; ?>
    <?php if ($talent): ?>
      <a class="tbl unduh" href="<?= e($alamat(['ekspor' => 'xlsx'])) ?>">Unduh Excel</a>
    <?php endif; ?>
  </form>

  <?php if ($tab === 'terdaftar'): ?>
    <details class="aturan">
      <summary>Empat aturan yang disetujui talent saat mendaftar</summary>
      <ol>
        <?php foreach (OFFLINE_ATURAN as $kalimat): ?>
          <li><?= e($kalimat) ?></li>
        <?php endforeach; ?>
      </ol>
    </details>
  <?php endif; ?>

  <?php if ($talent): ?>
    <div class="baris-info">
      <p>
        Menampilkan <strong><?= count($talent) ?></strong> talent<?= $adaSaringan ? ' dari hasil saringan' : '' ?>.
        <?php if ($tab === 'calon'): ?>
          Tombol Ajak lewat WA membuka WhatsApp dengan pesan ajakan yang sudah terisi. Pesannya bisa diubah dulu sebelum dikirim.
        <?php endif; ?>
      </p>
    </div>
  <?php endif; ?>

  <?php if (!$talent): ?>
    <div class="kosong">
      <?php if ($adaSaringan): ?>
        Tidak ada talent yang cocok dengan saringan itu. <a href="offline-date.php?tab=<?= e($tab) ?>">Bersihkan saringan</a>
      <?php elseif ($tab === 'terdaftar'): ?>
        <b>Belum ada talent yang mendaftar rental pacar.</b><br>
        <?php if ($ringkas['calon'] > 0): ?>
          Ada <?= (int) $ringkas['calon'] ?> talent yang KTP-nya sudah terverifikasi dan bisa langsung mendaftar.
          <a href="offline-date.php?tab=calon">Lihat dan ajak mereka lewat WhatsApp</a>.
        <?php else: ?>
          Talent baru bisa mendaftar setelah KTP-nya terverifikasi di halaman <a href="verifikasi-identitas.php">Verifikasi KTP</a>.
        <?php endif; ?>
      <?php elseif ($tab === 'dicabut'): ?>
        Tidak ada akses rental pacar yang sedang dicabut.
      <?php else: ?>
        Semua talent yang KTP-nya terverifikasi sudah mendaftar rental pacar.
      <?php endif; ?>
    </div>
  <?php endif; ?>

  <?php if ($tab === 'calon' && $talent): ?>
    <div class="gulir">
      <table class="tabel">
        <thead><tr><th>Talent</th><th>Kota</th><th>Status</th><th>KTP diverifikasi</th><th>Tarif online</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($talent as $t):
            $id = (int) $t['id'];
            $wa = talent_kontrol_wa((string) $t['phone']);
        ?>
          <tr>
            <td>
              <div class="orang">
                <?php if (!empty($t['photo_path'])): ?>
                  <img src="<?= e(foto_admin((string) $t['photo_path'], '/')) ?>" alt="" width="36" height="36" loading="lazy" decoding="async">
                <?php else: ?>
                  <span class="foto-kecil"><?= e(mb_strtoupper(mb_substr((string) $t['name'], 0, 1))) ?></span>
                <?php endif; ?>
                <div>
                  <a href="/talent/<?= $id ?>" target="_blank" rel="noopener"><?= e($t['name']) ?></a>
                  <div class="kecil"><?= (int) $t['age'] ?> tahun, <?= e($t['gender'] === 'P' ? 'Perempuan' : 'Laki-laki') ?> &middot; <?= e($t['phone']) ?></div>
                </div>
              </div>
            </td>
            <td data-label="Kota"><?= e($t['city']) ?></td>
            <td data-label="Status"><span class="tanda <?= (int) $t['is_active'] === 1 ? 't-tampil' : 't-lain' ?>"><?= (int) $t['is_active'] === 1 ? 'Online' : 'Libur' ?></span></td>
            <td class="nowrap" data-label="KTP diverifikasi"><?= e(offline_admin_waktu($t['ktp_diperiksa'] ?? null, false) ?: '-') ?></td>
            <td class="nowrap" data-label="Tarif online"><?= e(format_rupiah((int) $t['rate_per_hour'])) ?>/jam</td>
            <td class="nowrap aksi">
              <a class="tbl tbl-utama" href="https://wa.me/<?= e($wa) ?>?text=<?= e(rawurlencode(offline_admin_pesan_ajakan($t))) ?>" target="_blank" rel="noopener">Ajak lewat WA</a>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>

  <?php if ($tab !== 'calon'): ?>
    <?php foreach ($talent as $t):
        $id = (int) $t['id'];
        $k = $t['_keadaan'];
        $daftar = $t['_daftar'];
        $o = $statOrder[$id] ?? ['semua' => 0, 'selesai' => 0, 'berjalan' => 0, 'menunggu' => 0, 'terakhir' => null];
        $r = $rating[$id] ?? ['average' => 0, 'count' => 0];
        $wa = talent_kontrol_wa((string) $t['phone']);
        $kelasTanda = ['tampil' => 't-tampil', 'jeda' => 't-jeda', 'dicabut' => 't-dicabut'][$k['kode']] ?? 't-lain';
        $penjelasan = offline_admin_penjelasan($k['kode']);
    ?>
      <div class="kartu<?= $k['tampil'] ? '' : ' redup' ?>" id="talent-<?= $id ?>">
        <div class="atas">
          <?php if (!empty($t['photo_path'])): ?>
            <img class="foto" src="<?= e(foto_admin((string) $t['photo_path'], '/')) ?>" alt="" width="58" height="58" loading="lazy" decoding="async">
          <?php else: ?>
            <div class="foto foto-kosong"><?= e(mb_strtoupper(mb_substr((string) $t['name'], 0, 1))) ?></div>
          <?php endif; ?>

          <div style="flex:1;min-width:220px">
            <p class="nama">
              <a href="/talent/<?= $id ?>" target="_blank" rel="noopener"><?= e($t['name']) ?></a>
              <span class="tanda <?= e($kelasTanda) ?>"><?= e($k['label']) ?></span>
              <?php if ($tab === 'terdaftar' && !empty($daftar['baru'])): ?><span class="tanda t-baru">Baru</span><?php endif; ?>
              <?php if (ktp_terverifikasi($t)): ?><span class="tanda t-verif">KTP terverifikasi</span><?php endif; ?>
            </p>
            <p class="meta">
              <?= e($t['city']) ?> &middot; <?= (int) $t['age'] ?> tahun &middot;
              <?= e($t['gender'] === 'P' ? 'Perempuan' : 'Laki-laki') ?> &middot;
              <?= e($t['phone']) ?> &middot; <?= e($t['email']) ?>
            </p>
            <p class="meta">
              <?php if ($daftar): ?>
                <?= $tab === 'dicabut' ? 'Terakhir mendaftar' : 'Terdaftar sejak' ?> <strong><?= e(offline_admin_waktu($daftar['pada'])) ?></strong>
                <?php if ($daftar['aturan'] !== null): ?>&middot; menyetujui <?= (int) $daftar['aturan'] ?> dari <?= count(OFFLINE_ATURAN) ?> aturan<?php endif; ?>
              <?php else: ?>
                Tanggal daftar tidak tercatat
              <?php endif; ?>
              <?php if (!empty($t['ktp_diperiksa'])): ?>
                &middot; KTP diverifikasi <?= e(offline_admin_waktu($t['ktp_diperiksa'], false)) ?><?= !empty($t['ktp_oleh']) ? ' oleh ' . e((string) $t['ktp_oleh']) : '' ?>
              <?php endif; ?>
            </p>
          </div>

          <div class="harga">
            <b><?= e(format_rupiah((int) $t['offline_rate_per_hour'])) ?></b>
            <div class="meta">per jam offline</div>
            <div class="meta">online <?= e(format_rupiah((int) $t['rate_per_hour'])) ?>/jam</div>
          </div>
        </div>

        <div class="angka-mini">
          <div><b><?= (int) $o['semua'] ?></b>Order offline</div>
          <div><b><?= (int) $o['selesai'] ?></b>Selesai</div>
          <div><b><?= (int) $o['berjalan'] ?></b>Berjalan</div>
          <div><b><?= (int) $o['menunggu'] ?></b>Menunggu bayar</div>
          <div><b><?= (int) $r['count'] > 0 ? e(number_format((float) $r['average'], 1)) . ' (' . (int) $r['count'] . ')' : '-' ?></b>Rating</div>
          <div><b><?= $o['terakhir'] ? e(offline_admin_waktu($o['terakhir'], false)) : '-' ?></b>Order offline terakhir</div>
        </div>

        <?php if ($k['kode'] === 'dicabut'): ?>
          <?php $c = $t['_cabut'] ?? []; ?>
          <div class="catatan catatan-merah">
            Dicabut<?= !empty($c['oleh']) ? ' oleh <strong>' . e((string) $c['oleh']) . '</strong>' : '' ?><?= !empty($c['pada']) ? ' pada ' . e(offline_admin_waktu((string) $c['pada'])) : '' ?>.
            <?php if (!empty($c['alasan'])): ?>Alasan: <?= e((string) $c['alasan']) ?>.<?php endif; ?>
            Talent membaca alasan ini di dashboardnya dan tidak bisa mendaftar lagi sampai aksesnya dipulihkan.
          </div>
        <?php elseif ($penjelasan !== ''): ?>
          <div class="catatan <?= $k['kode'] === 'jeda' ? 'catatan-kuning' : 'catatan-abu' ?>"><?= e($penjelasan) ?></div>
        <?php endif; ?>

        <?php $fotoKurang = $k['kode'] !== 'dicabut' ? offline_admin_foto_kurang($t) : null; ?>
        <?php if ($fotoKurang !== null): ?>
          <div class="catatan catatan-kuning catatan-foto">
            <?php if ($fotoKurang === 0): ?>
              Belum ada foto profil, jadi kartunya di Rental Pacar cuma menampilkan inisial.
            <?php else: ?>
              Foto profilnya cuma <?= (int) $fotoKurang ?> piksel, jadi tampak kurang tajam di kartu Rental Pacar yang besar.
              Idealnya minimal <?= (int) OFFLINE_ADMIN_FOTO_MIN ?> piksel.
            <?php endif; ?>
            <a href="https://wa.me/<?= e($wa) ?>?text=<?= e(rawurlencode(offline_admin_pesan_foto($t))) ?>" target="_blank" rel="noopener">Minta foto baru lewat WA</a>
          </div>
        <?php endif; ?>

        <div class="tombol-baris">
          <a class="tbl" href="https://wa.me/<?= e($wa) ?>" target="_blank" rel="noopener">Chat WhatsApp</a>
          <a class="tbl" href="/talent/<?= $id ?>" target="_blank" rel="noopener">Lihat profil</a>
          <?php if (!empty($t['ktp_berkas'])): ?>
            <a class="tbl" href="lihat-ktp.php?t=<?= $id ?>" target="_blank" rel="noopener" title="Setiap pembukaan KTP tercatat di log">Lihat KTP</a>
          <?php endif; ?>
          <a class="tbl" href="offline-date.php?tab=riwayat&amp;talent=<?= $id ?>">Riwayat</a>
          <a class="tbl" href="order.php?saring=semua&amp;cari=<?= e(rawurlencode((string) $t['name'])) ?>">Order dia</a>
          <?php if ($k['kode'] === 'dicabut'): ?>
            <form class="sebaris" method="post">
              <?= csrf_field() ?>
              <input type="hidden" name="aksi" value="offline_pulihkan">
              <input type="hidden" name="id" value="<?= $id ?>">
              <input type="hidden" name="tab" value="<?= e($tab) ?>">
              <button class="tbl tbl-utama" type="submit">Pulihkan akses</button>
            </form>
          <?php endif; ?>
        </div>

        <?php if ($k['kode'] !== 'dicabut'): ?>
          <details class="lanjut">
            <summary>Cabut akses rental pacar</summary>
            <div class="isi">
              <form method="post" class="form-cabut" onsubmit="return confirm('Cabut akses rental pacar <?= e(addslashes((string) $t['name'])) ?>?\n\nDia hilang dari halaman Rental Pacar dan tidak bisa mendaftar lagi sampai kamu memulihkannya.')">
                <?= csrf_field() ?>
                <input type="hidden" name="aksi" value="offline_cabut">
                <input type="hidden" name="id" value="<?= $id ?>">
                <input type="hidden" name="tab" value="<?= e($tab) ?>">
                <div>
                  <label for="alasan-<?= $id ?>">Alasan pencabutan (dibaca talent di dashboardnya)</label>
                  <input type="text" id="alasan-<?= $id ?>" name="alasan" maxlength="200" required placeholder="Contoh: ada laporan customer yang sedang diperiksa">
                </div>
                <button class="tbl tbl-merah" type="submit">Cabut akses</button>
              </form>
            </div>
          </details>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
  <?php endif; ?>

<?php endif; ?>
</div>
</body>
</html>
