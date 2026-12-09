<?php
/**
 * Admin > Talent Aktif.
 *
 * Halaman khusus untuk mengontrol talent yang sudah disetujui dan tampil di
 * situs. Sengaja dipisah dari halaman Talent yang isinya semua pendaftar,
 * karena dua pekerjaan itu berbeda: yang satu menyeleksi pendaftar baru, yang
 * satu mengurus orang yang sudah bekerja. Menggabungkannya berarti tiap kali
 * mau menonaktifkan satu talent harus menyaring dulu dari ratusan pendaftar.
 *
 * Semua tombol di sini mengubah data, jadi semuanya lewat POST dengan CSRF.
 * Tombol yang tidak bisa dibatalkan dengan mudah diberi konfirmasi dulu.
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin.php';
require_once __DIR__ . '/../includes/services.php';
require_once __DIR__ . '/../includes/orders.php';
require_once __DIR__ . '/../includes/saldo.php';
require_once __DIR__ . '/../includes/level.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/talent-kontrol.php';
require_once __DIR__ . '/../includes/nyawa.php';

$pdo = temancerita_db();
require_admin_login();

/* ─────────────────────────────────────────────────────────────────────────
   Tindakan

   Logika tiap tombol ada di includes/talent-kontrol.php, bukan di sini.
   Alasannya sederhana: kode yang hanya hidup di dalam handler POST sebuah
   halaman admin tidak bisa diuji tanpa memalsukan sesi login, dan tombol
   yang tidak pernah diuji adalah tombol yang cepat atau lambat mengubah
   baris yang salah. Halaman ini tinggal meneruskan dan menampilkan.
   ───────────────────────────────────────────────────────────────────────── */
/* Admin order boleh membuka halaman ini untuk mencari nomor WhatsApp talent
   yang perlu dihubungi soal order. Hanya lihat: semua tombol yang mengubah
   data talent disembunyikan, dan kirimannya ditolak di server. */
$hanyaLihat = admin_adalah_admin_order();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    if ($hanyaLihat) {
        flash_set('error', 'Akunmu hanya bisa melihat dan menghubungi talent di halaman ini.');
        redirect('talent-aktif.php' . (($_SERVER['QUERY_STRING'] ?? '') !== '' ? '?' . $_SERVER['QUERY_STRING'] : ''));
    }

    /* Kembali ke daftar yang sama (saringan dan halaman ikut). Dulu memakai
       'talent-aktif.php' . csrf_alamat_ulang(), yang menghasilkan alamat
       /admin/talent-aktif.php/admin/talent-aktif.php. Di alamat itu semua
       tautan menu ikut salah arah dan membuka halaman ini lagi (2 MB), jadi
       setiap tombol di sini membuat admin panel terasa macet sesudahnya. */
    $balik = 'talent-aktif.php' . (($_SERVER['QUERY_STRING'] ?? '') !== '' ? '?' . $_SERVER['QUERY_STRING'] : '');

    /* Menyembunyikan tombol saja tidak cukup. Tindakan yang menyentuh dokumen
       identitas ditolak juga di sisi server, supaya kiriman yang dibuat
       sendiri tanpa lewat tombol tetap mentok. */
    if (in_array((string) ($_POST['aksi'] ?? ''), ['verif', 'batal_verif'], true) && !admin_boleh_identitas()) {
        flash_set('error', 'Verifikasi KTP hanya bisa dilakukan pemilik.');
        redirect($balik);
    }

    $hasil = talent_kontrol(
        $pdo,
        (string) ($_POST['aksi'] ?? ''),
        (int) ($_POST['id'] ?? 0),
        [
            'tarif'         => $_POST['tarif'] ?? null,
            'tarif_layanan' => $_POST['tarif_layanan'] ?? null,
            'catatan'       => $_POST['catatan'] ?? null,
            'alasan'        => $_POST['alasan'] ?? null,
        ],
        admin_nama_aktif()
    );

    flash_set($hasil['jenis'], $hasil['pesan']);
    redirect($balik);
}

$flash = flash_get();

/* ─────────────────────────────────────────────────────────────────────────
   Saringan
   ───────────────────────────────────────────────────────────────────────── */
$cari    = trim((string) ($_GET['cari'] ?? ''));
$status  = (string) ($_GET['status'] ?? '');
$verif   = (string) ($_GET['verif'] ?? '');
$unggul  = (string) ($_GET['unggulan'] ?? '');
$layanan = (string) ($_GET['layanan'] ?? '');
$urut    = (string) ($_GET['urut'] ?? 'baru');

$talent = talent_kontrol_daftar($pdo, [
    'cari'    => $cari,
    'status'  => $status,
    'verif'    => $verif,
    'unggulan' => $unggul,
    'layanan' => $layanan,
    'urut'    => $urut,
]);

/* 40 kartu per halaman. Dulu semua talent aktif (240 lebih) dirender
   sekaligus: HTML 2 MB dengan ratusan formulir. Angka order, tarif, rating,
   dan nyawa cukup diambil untuk kartu yang tampil. */
const TALENT_AKTIF_PER_HAL = 40;
$jumlahCocok = count($talent);
$jumlahHal = max(1, (int) ceil($jumlahCocok / TALENT_AKTIF_PER_HAL));
$hal = min(max(1, (int) ($_GET['hal'] ?? 1)), $jumlahHal);
$awal = ($hal - 1) * TALENT_AKTIF_PER_HAL;
$talent = array_slice($talent, $awal, TALENT_AKTIF_PER_HAL);
$urlHal = static function (int $h): string {
    $q = $_GET;
    unset($q['hal']);
    if ($h > 1) {
        $q['hal'] = $h;
    }
    return 'talent-aktif.php' . ($q ? '?' . http_build_query($q) : '');
};

$idSemua = array_map(static fn ($t) => (int) $t['id'], $talent);

/* Order dan penilaian diambil sekali untuk semua talent sekaligus. Kalau
   diambil per baris, satu halaman dengan 170 talent berarti 340 kueri. */
$statOrder = talent_kontrol_order($pdo, $idSemua);

/* Tarif khusus per layanan semua talent di halaman ini, satu query. */
require_once __DIR__ . '/../includes/tarif.php';
require_once __DIR__ . '/../includes/foto.php';
$tarifPeta = tarif_peta($pdo, $idSemua);
$rating    = $idSemua ? get_rating_stats_bulk($pdo, $idSemua) : [];
/* Nyawa semua talent di halaman ini, satu kueri (dulu satu kueri per kartu). */
$nyawaPeta = nyawa_status_banyak($pdo, $idSemua);

/* Angka ringkas di atas halaman. Dihitung dari seluruh talent aktif, bukan
   dari hasil saringan, supaya angkanya tidak berubah-ubah saat menyaring. */
$ringkas = talent_kontrol_ringkas($pdo);

$navAktif = 'aktif';
$page_title = 'Talent Aktif | Admin TemanCerita';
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
.sub{color:var(--abu);font-size:13.5px;margin:0 0 20px;line-height:1.6;}

.alert{padding:12px 16px;border-radius:10px;margin-bottom:16px;font-size:14px;}
.alert-success{background:#D3F2DD;color:#12633A;}
.alert-error{background:#FBE0E5;color:#8A2038;}

.angka-baris{display:grid;gap:12px;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));margin-bottom:18px;}
.angka-kartu{background:#fff;border:1px solid var(--garis);border-radius:12px;padding:14px 16px;}
.angka-kartu b{display:block;font-size:24px;line-height:1.2;}
.angka-kartu span{font-size:12.5px;color:var(--abu);}
.tbl-unggulan-aktif{background:#8A6D1F;border-color:#8A6D1F;color:#fff;}
.lencana-unggulan{display:inline-flex;align-items:center;gap:4px;font-size:11px;font-weight:700;
  padding:2px 8px;border-radius:999px;background:#FDF3D6;color:#7A5E15;border:1px solid #E8D28A;margin-left:6px;}

.saring{background:#fff;border:1px solid var(--garis);border-radius:12px;padding:14px 16px;margin-bottom:18px;
        display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end;}
.saring label{display:block;font-size:11.5px;color:var(--abu);margin-bottom:4px;font-weight:600;}
.saring input[type=text],.saring select{border:1px solid var(--garis);border-radius:8px;padding:8px 10px;
        font-family:inherit;font-size:13.5px;background:#fff;color:var(--teks);min-width:150px;}
.saring button{background:var(--biru);color:#fff;border:none;border-radius:8px;padding:9px 18px;
        font-family:inherit;font-size:13.5px;font-weight:600;cursor:pointer;}
.saring a.bersih{font-size:13px;color:var(--abu);text-decoration:none;padding:9px 4px;}

.kartu{background:#fff;border:1px solid var(--garis);border-radius:14px;padding:16px;margin-bottom:12px;}
.kartu.libur{background:#FAFBFE;border-style:dashed;}
.atas{display:flex;gap:14px;align-items:flex-start;flex-wrap:wrap;}
.foto{width:58px;height:58px;border-radius:12px;object-fit:cover;background:#E8EDF9;flex-shrink:0;}
.foto-kosong{display:flex;align-items:center;justify-content:center;color:var(--biru2);font-weight:800;font-size:22px;}
.nama{font-size:16.5px;font-weight:700;margin:0;display:flex;align-items:center;gap:8px;flex-wrap:wrap;}
.meta{font-size:12.5px;color:var(--abu);margin:3px 0 0;}

.tanda{display:inline-flex;align-items:center;gap:4px;padding:2px 9px;border-radius:999px;
       font-size:11px;font-weight:700;white-space:nowrap;}
.t-online{background:#D3F2DD;color:#12633A;}
.t-libur{background:#EEF1F8;color:#6B7A99;}
.t-verif{background:#DCE8FF;color:#1E4BD0;}
.t-offline{background:#FFF1D6;color:#7A5A00;}

.angka-mini{display:flex;gap:18px;flex-wrap:wrap;margin:12px 0 0;padding-top:12px;border-top:1px solid var(--garis);}
.angka-mini div{font-size:12.5px;color:var(--abu);}
.angka-mini b{display:block;font-size:15px;color:var(--teks);}

.tombol-baris{display:flex;gap:8px;flex-wrap:wrap;margin-top:12px;}
.tbl{border:1px solid var(--garis);background:#fff;color:var(--teks);border-radius:8px;
     padding:7px 13px;font-family:inherit;font-size:12.5px;font-weight:600;cursor:pointer;
     text-decoration:none;display:inline-flex;align-items:center;gap:5px;}
.tbl:hover{background:#F3F6FD;}
.tbl-utama{background:var(--biru);border-color:var(--biru);color:#fff;}
.tbl-utama:hover{background:#0C2470;}
.tbl-kuning{background:#FFF1D6;border-color:#E8CC8F;color:#7A5A00;}
.tbl-merah{background:#FBE0E5;border-color:#E9B7C1;color:#8A2038;}
.tbl-hijau{background:#D3F2DD;border-color:#A8DCC0;color:#12633A;}

details.lanjut{margin-top:10px;}
details.lanjut summary{cursor:pointer;font-size:12.5px;color:var(--biru2);font-weight:600;list-style:none;}
details.lanjut summary::-webkit-details-marker{display:none;}
details.lanjut .isi{margin-top:10px;padding-top:10px;border-top:1px dashed var(--garis);
     display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end;}
details.lanjut input[type=number],details.lanjut input[type=text]{border:1px solid var(--garis);
     border-radius:8px;padding:7px 10px;font-family:inherit;font-size:13px;}
details.lanjut label{display:block;font-size:11.5px;color:var(--abu);margin-bottom:4px;font-weight:600;}

/* Tarif per layanan. Satu kolom kecil per layanan yang dibuka talent, bukan
   satu form panjang, supaya tetap muat di dalam kartu yang sudah ada. */
.tl-form{flex:1 1 100%;margin-top:4px;}
.tl-judul{font-size:11.5px;font-weight:700;color:var(--abu);margin-bottom:8px;text-transform:uppercase;letter-spacing:.04em;}
.tl-judul span{text-transform:none;letter-spacing:0;font-weight:500;}
.tl-grid{display:grid;gap:8px;grid-template-columns:repeat(auto-fill,minmax(150px,1fr));margin-bottom:10px;}
details.lanjut .tl-sel{display:flex;align-items:center;gap:5px;margin:0;font-size:11.5px;}
.tl-sel span{flex:1 1 auto;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;}
details.lanjut .tl-sel input{width:78px;text-align:right;}
.tl-sel small{color:var(--abu);font-size:11px;}

.kosong{background:#fff;border:1px dashed var(--garis);border-radius:14px;padding:44px 20px;text-align:center;color:var(--abu);}
.catatan-ada{margin-top:10px;background:#FFFBF0;border:1px solid #F0E2BF;border-radius:8px;
     padding:9px 12px;font-size:12.5px;color:#7A5A00;}
form.sebaris{display:inline;}
.tanda.t-tangguh{background:#FBD5D5;color:#8A1C1C;font-weight:800;}
.tanda.t-nyawa{background:#FFE8EC;color:#B3264A;}
.hal-nav{display:flex;gap:4px;flex-wrap:wrap;align-items:center;margin:0 0 16px;}
.hal-nav a,.hal-nav span{min-width:34px;text-align:center;padding:6px 10px;border-radius:8px;font-size:13px;border:1px solid var(--garis);background:#fff;color:var(--teks);text-decoration:none;}
.hal-nav .hal-ini{background:var(--biru);border-color:var(--biru);color:#fff;font-weight:600;}
.hal-nav .hal-jeda{border:0;background:none;min-width:0;padding:6px 2px;}
</style>
</head>
<body>
<?php require __DIR__ . '/../includes/admin-nav.php'; ?>

<div class="bungkus">
    <h1>Talent Aktif</h1>
    <p class="sub">
        Semua talent yang sudah disetujui dan tampil di situs. Dari sini kamu bisa
        meliburkan, mengembalikan online, mengubah tarif, mencabut verifikasi KTP,
        mengatur akses rental pacar, dan mencabut persetujuan tanpa perlu mencari
        dari daftar semua pendaftar.
    </p>

    <?php if ($flash): ?>
        <div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
    <?php endif; ?>

    <div class="angka-baris">
        <div class="angka-kartu"><b><?= (int) $ringkas['total'] ?></b><span>Talent aktif</span></div>
        <div class="angka-kartu"><b style="color:#12633A"><?= (int) $ringkas['online'] ?></b><span>Sedang online</span></div>
        <div class="angka-kartu"><b style="color:#6B7A99"><?= (int) $ringkas['libur'] ?></b><span>Sedang libur</span></div>
        <div class="angka-kartu"><b style="color:#1E4BD0"><?= (int) $ringkas['terverifikasi'] ?></b><span>KTP terverifikasi</span></div>
        <a class="angka-kartu" <?= $hanyaLihat ? '' : 'href="offline-date.php" ' ?>style="text-decoration:none;color:inherit" title="Talent yang tampil di halaman Rental Pacar"><b style="color:#1E4BD0"><?= (int) ($ringkas['offline'] ?? 0) ?></b><span>Tampil di Rental Pacar</span></a>
    <div class="angka-kartu"><b style="color:#8A6D1F"><?= (int) ($ringkas['unggulan'] ?? 0) ?></b><span>Unggulan di beranda</span></div>
    </div>

    <form class="saring" method="get">
        <div>
            <label>Cari</label>
            <input type="text" name="cari" value="<?= e($cari) ?>" placeholder="Nama, kota, nomor, email">
        </div>
        <div>
            <label>Status</label>
            <select name="status">
                <option value="">Semua</option>
                <option value="online" <?= $status === 'online' ? 'selected' : '' ?>>Sedang online</option>
                <option value="libur"  <?= $status === 'libur'  ? 'selected' : '' ?>>Sedang libur</option>
            </select>
        </div>
        <div>
            <label>Verifikasi</label>
            <select name="verif">
                <option value="">Semua</option>
                <option value="ya"    <?= $verif === 'ya'    ? 'selected' : '' ?>>KTP terverifikasi</option>
                <option value="belum" <?= $verif === 'belum' ? 'selected' : '' ?>>Belum KTP</option>
            </select>
        </div>
        <div>
            <label>Unggulan</label>
            <select name="unggulan">
                <option value="">Semua</option>
                <option value="ya" <?= $unggul === 'ya' ? 'selected' : '' ?>>Unggulan saja</option>
            </select>
        </div>
        <div>
            <label>Layanan</label>
            <select name="layanan">
                <option value="">Semua</option>
                <?php foreach (['chat','voice','video','sleep','mabar','voicenote','pacar','reminder'] as $kode): ?>
                    <?php if (!service_valid($kode)) { continue; } ?>
                    <option value="<?= e($kode) ?>" <?= $layanan === $kode ? 'selected' : '' ?>><?= e(service_label($kode)) ?></option>
                <?php endforeach; ?>
                <option value="offline" <?= $layanan === 'offline' ? 'selected' : '' ?>>Rental pacar (terdaftar)</option>
            </select>
        </div>
        <div>
            <label>Urutkan</label>
            <select name="urut">
                <option value="baru"  <?= $urut === 'baru'  ? 'selected' : '' ?>>Terbaru</option>
                <option value="nama"  <?= $urut === 'nama'  ? 'selected' : '' ?>>Nama A-Z</option>
                <option value="tarif" <?= $urut === 'tarif' ? 'selected' : '' ?>>Tarif tertinggi</option>
                <option value="kota"  <?= $urut === 'kota'  ? 'selected' : '' ?>>Kota</option>
            </select>
        </div>
        <button type="submit">Terapkan</button>
        <a class="bersih" href="talent-aktif.php">Bersihkan</a>
    </form>

    <p class="sub" style="margin-bottom:14px">
        <?php if ($jumlahHal > 1): ?>
        Menampilkan <strong><?= $awal + 1 ?>–<?= $awal + count($talent) ?></strong> dari <strong><?= $jumlahCocok ?></strong> talent<?= ($cari !== '' || $status !== '' || $verif !== '' || $layanan !== '' || $unggul !== '') ? ' hasil saringan' : '' ?>.
        <?php else: ?>
        Menampilkan <strong><?= count($talent) ?></strong> talent<?= ($cari !== '' || $status !== '' || $verif !== '' || $layanan !== '' || $unggul !== '') ? ' dari hasil saringan' : '' ?>.
        <?php endif; ?>
    </p>
    <?php
    $navHalaman = '';
    if ($jumlahHal > 1) {
        $daftarHal = array_unique(array_filter([1, $hal - 2, $hal - 1, $hal, $hal + 1, $hal + 2, $jumlahHal], static fn ($h) => $h >= 1 && $h <= $jumlahHal));
        sort($daftarHal);
        $navHalaman .= '<nav class="hal-nav" aria-label="Halaman daftar talent">';
        if ($hal > 1) {
            $navHalaman .= '<a href="' . e($urlHal($hal - 1)) . '" rel="prev">‹ Sebelumnya</a>';
        }
        $sebelum = 0;
        foreach ($daftarHal as $h) {
            if ($h - $sebelum > 1) {
                $navHalaman .= '<span class="hal-jeda">…</span>';
            }
            $sebelum = $h;
            $navHalaman .= $h === $hal
                ? '<span class="hal-ini" aria-current="page">' . $h . '</span>'
                : '<a href="' . e($urlHal($h)) . '">' . $h . '</a>';
        }
        if ($hal < $jumlahHal) {
            $navHalaman .= '<a href="' . e($urlHal($hal + 1)) . '" rel="next">Berikutnya ›</a>';
        }
        $navHalaman .= '</nav>';
    }
    echo $navHalaman;
    ?>

    <?php if (!$talent): ?>
        <div class="kosong">Tidak ada talent yang cocok dengan saringan itu.</div>
    <?php endif; ?>

    <?php foreach ($talent as $t):
        $id     = (int) $t['id'];
        $online = (int) $t['is_active'] === 1;
        $vf     = ktp_terverifikasi($t);
        $offKode = offline_status($t)['kode'];
        $o      = $statOrder[$id] ?? ['semua' => 0, 'selesai' => 0, 'berjalan' => 0, 'terakhir' => null];
        $r      = $rating[$id] ?? ['average' => 0, 'count' => 0];
        $wa     = talent_kontrol_wa((string) $t['phone']);
        $ny     = $nyawaPeta[$id] ?? nyawa_status($pdo, $id);
    ?>
    <div class="kartu<?= $online ? '' : ' libur' ?>">
        <div class="atas">
            <?php if (!empty($t['photo_path'])): ?>
                <?= foto_admin_img((string) $t['photo_path'], 'Foto ' . (string) ($t['name'] ?? ''), 56, '/', '', 'foto')  ?>
            <?php else: ?>
                <div class="foto foto-kosong"><?= e(mb_strtoupper(mb_substr((string) $t['name'], 0, 1))) ?></div>
            <?php endif; ?>

            <div style="flex:1;min-width:220px">
                <p class="nama">
                    <?= e($t['name']) ?>
                    <span class="tanda <?= $online ? 't-online' : 't-libur' ?>"><?= $online ? 'Online' : 'Libur' ?><?= (string) ($t['mode_online'] ?? '') === 'otomatis' ? ' (otomatis)' : '' ?></span>
                    <?php if ($ny['ditangguhkan']): ?><span class="tanda t-tangguh">DITANGGUHKAN, nyawa habis</span>
                    <?php elseif ($ny['nyawa'] < NYAWA_MAKS): ?><span class="tanda t-nyawa" title="Berkurang tiap membatalkan order yang sudah dibayar">Nyawa <?= (int) $ny['nyawa'] ?>/<?= NYAWA_MAKS ?></span><?php endif; ?>
                    <?php if ((int) ($t['unggulan'] ?? 0) === 1): ?><span class="lencana-unggulan">&#9733; Unggulan</span><?php endif; ?>
                    <?php if ($vf): ?><span class="tanda t-verif">KTP terverifikasi</span><?php endif; ?>
                    <?php if ($offKode === 'aktif'): ?><span class="tanda t-offline">Rental pacar</span><?php elseif ($offKode === 'jeda'): ?><span class="tanda t-offline">Rental pacar dijeda</span><?php elseif ($offKode === 'dicabut'): ?><span class="tanda t-libur">Offline dicabut</span><?php endif; ?>
                </p>
                <p class="meta">
                    <?= e($t['city']) ?> &middot; <?= (int) $t['age'] ?> tahun &middot;
                    <?= e($t['gender'] === 'P' ? 'Perempuan' : 'Laki-laki') ?> &middot;
                    <?= e($t['phone']) ?>
                </p>
                <p class="meta"><?= e(implode(', ', array_map('service_label', talent_services($t)))) ?></p>
            </div>

            <div style="text-align:right;min-width:120px">
                <div style="font-size:18px;font-weight:800"><?= e(format_rupiah((int) $t['rate_per_hour'])) ?></div>
                <div class="meta">per jam</div>
            </div>
        </div>

        <div class="angka-mini">
            <div><b><?= (int) $o['semua'] ?></b>Total order</div>
            <div><b><?= (int) $o['selesai'] ?></b>Selesai</div>
            <div><b><?= (int) $o['berjalan'] ?></b>Berjalan</div>
            <div><b><?= $r['count'] > 0 ? number_format((float) $r['average'], 1) . ' (' . (int) $r['count'] . ')' : '-' ?></b>Rating</div>
            <div><b><?= $o['terakhir'] ? e(date('d M Y', strtotime((string) $o['terakhir']))) : '-' ?></b>Order terakhir</div>
        </div>

        <?php if (!empty($t['screening_note'])): ?>
            <div class="catatan-ada"><strong>Catatan admin:</strong> <?= e($t['screening_note']) ?></div>
        <?php endif; ?>

        <div class="tombol-baris">
            <?php if (!$hanyaLihat): ?>
            <?php /* Tombol yang menentukan siapa yang tampil paling depan di
                     beranda. Sengaja ditaruh paling kiri, karena ini yang
                     paling sering dipakai setelah kartunya dibaca. */ ?>
            <?php if ((int) ($t['unggulan'] ?? 0) === 1): ?>
                <form class="sebaris" method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="aksi" value="lepas_unggulan">
                    <input type="hidden" name="id" value="<?= $id ?>">
                    <button class="tbl tbl-unggulan-aktif" type="submit">&#9733; Lepas Unggulan</button>
                </form>
            <?php else: ?>
                <form class="sebaris" method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="aksi" value="unggulkan">
                    <input type="hidden" name="id" value="<?= $id ?>">
                    <button class="tbl" type="submit">&#9734; Jadikan Unggulan</button>
                </form>
            <?php endif; ?>

            <?php if ($ny['ditangguhkan'] || $ny['nyawa'] < NYAWA_MAKS): ?>
                <form class="sebaris" method="post" onsubmit="return confirm('Pulihkan nyawa <?= e(addslashes($t['name'])) ?> jadi <?= NYAWA_MAKS ?>?<?= $ny['ditangguhkan'] ? ' Penangguhannya ikut dicabut.' : '' ?>')">
                    <?= csrf_field() ?>
                    <input type="hidden" name="aksi" value="pulihkan_nyawa">
                    <input type="hidden" name="id" value="<?= $id ?>">
                    <button class="tbl tbl-hijau" type="submit">Pulihkan nyawa</button>
                </form>
            <?php endif; ?>

            <?php if ($online): ?>
                <form class="sebaris" method="post" onsubmit="return confirm('Liburkan <?= e(addslashes($t['name'])) ?>? Profilnya hilang dari situs sampai dionlinekan lagi.')">
                    <?= csrf_field() ?>
                    <input type="hidden" name="aksi" value="libur">
                    <input type="hidden" name="id" value="<?= $id ?>">
                    <button class="tbl tbl-kuning" type="submit">Setel Libur</button>
                </form>
            <?php else: ?>
                <form class="sebaris" method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="aksi" value="online">
                    <input type="hidden" name="id" value="<?= $id ?>">
                    <button class="tbl tbl-hijau" type="submit">Onlinekan Lagi</button>
                </form>
            <?php endif; ?>

            <?php /* Tombol yang menyentuh dokumen identitas hanya untuk pemilik.
                     Lencana terverifikasi tetap terlihat semua peran, karena itu
                     yang mereka butuhkan untuk bekerja. */ ?>
            <?php if (admin_boleh_identitas()): ?>
                <?php if ($vf): ?>
                    <form class="sebaris" method="post" onsubmit="return confirm('Cabut verifikasi KTP <?= e(addslashes($t['name'])) ?>?\n\nLencananya hilang dan pendaftaran rental pacar-nya ikut gugur.')">
                        <?= csrf_field() ?>
                        <input type="hidden" name="aksi" value="batal_verif">
                        <input type="hidden" name="id" value="<?= $id ?>">
                        <button class="tbl" type="submit">Cabut Verifikasi KTP</button>
                    </form>
                <?php elseif (ktp_status($t) === KTP_MENUNGGU): ?>
                    <a class="tbl tbl-utama" href="verifikasi-identitas.php">Periksa KTP</a>
                <?php endif; ?>
            <?php endif; ?>

            <?php endif; ?>
            <a class="tbl" href="https://wa.me/<?= e($wa) ?>" target="_blank" rel="noopener">Chat WhatsApp</a>
            <a class="tbl" href="/talent/<?= $id ?>" target="_blank" rel="noopener">Lihat di Situs</a>
            <a class="tbl" href="order.php?cari=<?= e(rawurlencode((string) $t['name'])) ?>">Order Dia</a>

            <?php if (!$hanyaLihat): ?>
            <form class="sebaris" method="post" onsubmit="return confirm('Cabut persetujuan <?= e(addslashes($t['name'])) ?>?\n\nDia langsung hilang dari situs dan tidak bisa menerima order. Datanya tetap tersimpan dan bisa disetujui lagi dari halaman Talent.')">
                <?= csrf_field() ?>
                <input type="hidden" name="aksi" value="cabut">
                <input type="hidden" name="id" value="<?= $id ?>">
                <button class="tbl tbl-merah" type="submit">Cabut Persetujuan</button>
            </form>
            <?php endif; ?>
        </div>

        <?php if (!$hanyaLihat): ?>
        <details class="lanjut">
            <summary>Ubah tarif dan catatan</summary>
            <div class="isi">
                <form method="post" style="display:flex;gap:8px;align-items:flex-end">
                    <?= csrf_field() ?>
                    <input type="hidden" name="aksi" value="tarif">
                    <input type="hidden" name="id" value="<?= $id ?>">
                    <div>
                        <label>Tarif per jam (Rp)</label>
                        <input type="number" name="tarif" value="<?= (int) $t['rate_per_hour'] ?>" min="5000" max="1000000" step="1000" required>
                    </div>
                    <button class="tbl tbl-utama" type="submit">Simpan Tarif</button>
                </form>

                <form method="post" class="tl-form">
                    <?= csrf_field() ?>
                    <input type="hidden" name="aksi" value="tarif_layanan">
                    <input type="hidden" name="id" value="<?= $id ?>">
                    <div class="tl-judul">Tarif per layanan <span>kosong berarti ikut tarif profil di atas</span></div>
                    <div class="tl-grid">
                        <?php foreach (talent_services($t) as $kodeL): ?>
                            <?php
                                $nilaiL = $tarifPeta[$id][$kodeL] ?? null;
                                [$minL, $maxL] = tarif_batas($kodeL);
                            ?>
                            <label class="tl-sel">
                                <span title="<?= e(service_label($kodeL, false)) ?>"><?= e(service_label($kodeL, false)) ?></span>
                                <input type="number" name="tarif_layanan[<?= e($kodeL) ?>]"
                                       value="<?= $nilaiL !== null ? (int) $nilaiL : '' ?>"
                                       placeholder="<?= (int) tarif_dari_per_jam((int) $t['rate_per_hour'], $kodeL) ?>"
                                       min="<?= (int) $minL ?>" max="<?= (int) $maxL ?>" step="1" inputmode="numeric">
                                <small>/<?= e(tarif_satuan($kodeL)) ?></small>
                            </label>
                        <?php endforeach; ?>
                    </div>
                    <button class="tbl" type="submit">Simpan Tarif Layanan</button>
                </form>

                <form method="post" style="display:flex;gap:8px;align-items:flex-end;flex:1;min-width:280px">
                    <?= csrf_field() ?>
                    <input type="hidden" name="aksi" value="catatan">
                    <input type="hidden" name="id" value="<?= $id ?>">
                    <div style="flex:1">
                        <label>Catatan internal (tidak dilihat talent maupun customer)</label>
                        <input type="text" name="catatan" value="<?= e((string) ($t['screening_note'] ?? '')) ?>" maxlength="500" style="width:100%">
                    </div>
                    <button class="tbl tbl-utama" type="submit">Simpan Catatan</button>
                </form>
            </div>
        </details>

        <?php if (in_array($offKode, ['aktif', 'jeda', 'dicabut'], true)): ?>
        <details class="lanjut"<?= $offKode === 'dicabut' ? ' open' : '' ?>>
            <summary>Rental pacar: <?= $offKode === 'aktif' ? 'aktif, tarif ' . e(format_rupiah((int) $t['offline_rate_per_hour'])) . ' per jam' : ($offKode === 'jeda' ? 'dijeda oleh talent' : 'akses dicabut') ?></summary>
            <div class="isi">
                <?php if ($offKode === 'dicabut'): ?>
                    <?php $infoCabut = offline_info_cabut($pdo, $id); ?>
                    <p class="meta" style="margin:0 0 10px">Dicabut<?= !empty($infoCabut['oleh']) ? ' oleh ' . e((string) $infoCabut['oleh']) : '' ?><?= !empty($infoCabut['pada']) ? ' pada ' . e(date('d M Y H:i', strtotime((string) $infoCabut['pada']))) : '' ?><?= !empty($infoCabut['alasan']) ? '. Alasan: ' . e((string) $infoCabut['alasan']) : '' ?></p>
                    <form method="post" class="sebaris">
                        <?= csrf_field() ?>
                        <input type="hidden" name="aksi" value="offline_pulihkan">
                        <input type="hidden" name="id" value="<?= $id ?>">
                        <button class="tbl tbl-utama" type="submit">Pulihkan Akses Rental Pacar</button>
                    </form>
                <?php else: ?>
                    <form method="post" style="display:flex;gap:8px;align-items:flex-end;flex:1;min-width:280px" onsubmit="return confirm('Cabut akses rental pacar <?= e(addslashes($t['name'])) ?>?\n\nDia hilang dari halaman Rental Pacar dan tidak bisa mendaftar lagi sampai kamu memulihkannya.')">
                        <?= csrf_field() ?>
                        <input type="hidden" name="aksi" value="offline_cabut">
                        <input type="hidden" name="id" value="<?= $id ?>">
                        <div style="flex:1">
                            <label>Alasan pencabutan (dibaca talent di dashboardnya)</label>
                            <input type="text" name="alasan" maxlength="200" required style="width:100%" placeholder="Contoh: ada laporan customer yang sedang diperiksa">
                        </div>
                        <button class="tbl tbl-merah" type="submit">Cabut Akses Rental Pacar</button>
                    </form>
                <?php endif; ?>
            </div>
        </details>
        <?php endif; ?>
        <?php endif; ?>
    </div>
    <?php endforeach; ?>
    <?= $navHalaman ?>
</div>
</body>
</html>
