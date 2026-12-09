<?php
/**
 * Admin > Verifikasi identitas. Antrean talent yang mengunggah KTP beserta
 * tombol terima dan tolak.
 *
 * Fotonya tidak pernah disalurkan lewat alamat biasa. Satu-satunya pintu adalah
 * lihat-ktp.php yang memeriksa sesi admin dan mencatat jejak siapa melihat apa.
 * Verifikasi di sini tidak menentukan talent boleh tampil atau tidak; yang
 * menentukan tetap tombol Setujui di halaman Talent.
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin.php';
require_once __DIR__ . '/../includes/identitas.php';
require_once __DIR__ . '/../includes/foto.php';

$pdo = temancerita_db();
require_admin_login();
require_admin_identitas();

$flash = flash_get();
$saring = (string) ($_GET['saring'] ?? 'menunggu');
$cari = trim((string) ($_GET['cari'] ?? ''));
$kembali = 'verifikasi-identitas.php?' . http_build_query(['saring' => $saring, 'cari' => $cari]);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $aksi = $_POST['aksi'] ?? '';
    $talentId = (int) ($_POST['talent_id'] ?? 0);

    if ($aksi === 'terima' || $aksi === 'tolak') {
        $terima = $aksi === 'terima';
        $u = ktp_putuskan($pdo, $talentId, $terima, (string) ($_POST['alasan'] ?? ''), admin_nama_aktif());
        if ($u['ok']) {
            ktp_catat_akses($pdo, $talentId, admin_nama_aktif(), $terima ? 'terima' : 'tolak');
            flash_set('success', $terima
                ? 'Diverifikasi. Lencana terverifikasi sekarang tampil di kartu talent ini.'
                : 'Ditolak. Talent bisa mengunggah ulang setelah memperbaiki yang kamu sebutkan.');
        } else {
            flash_set('error', $u['error']);
        }
        redirect($kembali);
    }

    if ($aksi === 'cabut') {
        ktp_cabut($pdo, $talentId, (string) ($_POST['alasan'] ?? ''), admin_nama_aktif());
        ktp_catat_akses($pdo, $talentId, admin_nama_aktif(), 'cabut');
        flash_set('success', 'Verifikasi dicabut. Lencananya hilang dari kartu talent.');
        redirect($kembali);
    }

    if ($aksi === 'hapus_berkas') {
        $s = $pdo->prepare('SELECT ktp_berkas FROM talents WHERE id = ?');
        $s->execute([$talentId]);
        ktp_hapus_berkas((string) $s->fetchColumn());
        $pdo->prepare('UPDATE talents SET ktp_berkas = NULL WHERE id = ?')->execute([$talentId]);
        ktp_catat_akses($pdo, $talentId, admin_nama_aktif(), 'hapus_berkas');
        flash_set('success', 'Foto KTP dihapus dari server. Status verifikasinya tidak berubah.');
        redirect($kembali);
    }
}

$angka = $pdo->query(
    "SELECT
        SUM(ktp_status = 'menunggu')      AS menunggu,
        SUM(ktp_status = 'terverifikasi') AS terverifikasi,
        SUM(ktp_status = 'ditolak')       AS ditolak,
        SUM(ktp_status = 'belum')         AS belum
     FROM talents"
)->fetch(PDO::FETCH_ASSOC);

$where = [];
$args = [];
if (in_array($saring, ['menunggu', 'terverifikasi', 'ditolak', 'belum'], true)) {
    $where[] = 'ktp_status = ?';
    $args[] = $saring;
}
if ($cari !== '') {
    $where[] = '(name LIKE ? OR email LIKE ? OR phone LIKE ?)';
    $k = '%' . $cari . '%';
    array_push($args, $k, $k, $k);
}
$sql = 'SELECT id, name, email, phone, city, age, gender, photo_path, is_approved,
               ktp_berkas, ktp_status, ktp_diunggah, ktp_diperiksa, ktp_oleh, ktp_alasan
          FROM talents';
if ($where) { $sql .= ' WHERE ' . implode(' AND ', $where); }
$sql .= " ORDER BY FIELD(ktp_status, 'menunggu', 'ditolak', 'terverifikasi', 'belum'), ktp_diunggah DESC, id ASC LIMIT 300";
$st = $pdo->prepare($sql);
$st->execute($args);
$daftar = $st->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><meta name="robots" content="noindex">
<title>Verifikasi Identitas | Admin TemanCerita</title>
<link rel="stylesheet" href="../assets/css/style.css?v=<?= (int) @filemtime(__DIR__ . '/../assets/css/style.css') ?>">
<style>
body{margin:0;background:#F5F7FC;}
.wrap{max-width:1180px;margin:0 auto;padding:26px 20px 70px;}
.judul{display:flex;flex-wrap:wrap;gap:12px;align-items:center;justify-content:space-between;margin-bottom:6px;}
.judul h1{margin:0;font-size:25px;color:#0F2D8A;}
.kecil{color:#6B7280;font-size:12.5px;}
.kartu{background:#fff;border:1px solid #E5E9F5;border-radius:14px;padding:20px 22px;margin-bottom:16px;}
.angka-baris{display:grid;gap:12px;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));margin:18px 0 16px;}
.angka-kartu{background:#fff;border:1px solid #E5E9F5;border-radius:14px;padding:16px 18px;}
.angka-kartu b{display:block;font-size:24px;color:#0F2D8A;line-height:1.2;}
.angka-kartu.hijau b{color:#12633A;}.angka-kartu.oranye b{color:#9A5B00;}.angka-kartu.merah b{color:#B3261E;}
.alert{padding:12px 16px;border-radius:10px;margin-bottom:14px;font-size:14px;}
.alert-success{background:#E7F7EE;border:1px solid #A8DCC0;color:#12633A;}
.alert-error{background:#FDECEA;border:1px solid #F0B4B4;color:#A12626;}
.saring{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:14px;}
.saring a{padding:7px 14px;border-radius:999px;border:1px solid #D9DEEA;color:#3A4664;text-decoration:none;font-size:13.5px;background:#fff;}
.saring a.aktif{background:#0F2D8A;color:#fff;border-color:#0F2D8A;}
.baris{display:flex;gap:16px;padding:18px 0;border-top:1px solid #EEF1F8;flex-wrap:wrap;}
.baris:first-child{border-top:0;}
.ava{width:60px;height:60px;border-radius:14px;object-fit:cover;flex:0 0 60px;background:#E7ECFA;display:flex;align-items:center;justify-content:center;color:#0F2D8A;font-weight:700;font-size:20px;}
.isi{flex:1;min-width:220px;}
.isi b{display:block;color:#111827;font-size:15.5px;}
.tanda{display:inline-block;font-size:11.5px;font-weight:700;padding:3px 9px;border-radius:999px;margin-left:6px;vertical-align:middle;}
.t-menunggu{background:#FFF4E2;color:#9A5B00;}
.t-terverifikasi{background:#E7F7EE;color:#12633A;}
.t-ditolak{background:#FDECEA;color:#A12626;}
.t-belum{background:#EEF1F8;color:#5A6683;}
.t-tampil{background:#E7ECFA;color:#0F2D8A;}
.aksi{display:flex;gap:8px;flex-wrap:wrap;align-items:flex-start;}
.pratinjau{width:132px;height:84px;border-radius:10px;border:1px solid #D9DEEA;object-fit:cover;background:#F1F4FB;display:block;}
.tombol-kecil{padding:7px 13px;border-radius:9px;border:1px solid #D9DEEA;background:#fff;color:#3A4664;font-size:13px;cursor:pointer;font-family:inherit;text-decoration:none;display:inline-block;}
.tombol-kecil:hover{border-color:#0F2D8A;color:#0F2D8A;}
.tombol-terima{background:#12633A;border-color:#12633A;color:#fff;}
.tombol-tolak{background:#fff;border-color:#E9A9A4;color:#B3261E;}
.catatan-privasi{background:#FFFBF3;border:1px solid #E9C9A4;border-radius:12px;padding:14px 18px;margin-bottom:18px;color:#7A4A00;font-size:13.5px;line-height:1.7;}
form.sejajar{display:inline;}
.alasan{width:100%;max-width:320px;padding:7px 10px;border:1px solid #D9DEEA;border-radius:8px;font-size:13px;font-family:inherit;margin-bottom:6px;}
</style>
</head>
<body>
<?php $navAktif = 'identitas'; require __DIR__ . '/../includes/admin-nav.php'; ?>
<div class="wrap">

    <div class="judul">
        <div>
            <h1>Verifikasi identitas</h1>
            <div class="kecil">Talent mengunggah KTP dari dashboardnya. Yang kamu terima di sini mendapat lencana Terverifikasi di kartunya.</div>
        </div>
    </div>

    <?php if ($flash): ?><div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div><?php endif; ?>

    <div class="catatan-privasi">
        <b>KTP itu data pribadi.</b> Fotonya disimpan di folder yang tertutup dari luar dan hanya bisa dibuka dari halaman ini.
        Setiap kali kamu membukanya, tercatat siapa dan kapan. Jangan mengunduh, memotret layar, atau meneruskan foto KTP ke siapa pun,
        termasuk ke sesama admin lewat chat. Kalau sebuah berkas sudah tidak diperlukan, tekan Hapus foto supaya hilang dari server.
    </div>

    <div class="angka-baris">
        <div class="angka-kartu oranye"><b><?= (int) $angka['menunggu'] ?></b><span class="kecil">Menunggu diperiksa</span></div>
        <div class="angka-kartu hijau"><b><?= (int) $angka['terverifikasi'] ?></b><span class="kecil">Terverifikasi</span></div>
        <div class="angka-kartu merah"><b><?= (int) $angka['ditolak'] ?></b><span class="kecil">Ditolak</span></div>
        <div class="angka-kartu"><b><?= (int) $angka['belum'] ?></b><span class="kecil">Belum mengunggah</span></div>
    </div>

    <div class="kartu">
        <div class="saring">
            <?php foreach (['menunggu' => 'Menunggu diperiksa', 'terverifikasi' => 'Terverifikasi', 'ditolak' => 'Ditolak', 'belum' => 'Belum mengunggah', 'semua' => 'Semua'] as $k => $label): ?>
                <a class="<?= $saring === $k ? 'aktif' : '' ?>" href="?<?= e(http_build_query(['saring' => $k, 'cari' => $cari])) ?>"><?= e($label) ?></a>
            <?php endforeach; ?>
        </div>

        <form method="get" style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:6px;">
            <input type="hidden" name="saring" value="<?= e($saring) ?>">
            <input type="text" name="cari" value="<?= e($cari) ?>" placeholder="Cari nama, email, atau nomor HP" class="alasan" style="max-width:360px;margin:0;">
            <button class="tombol-kecil" type="submit">Cari</button>
            <?php if ($cari !== ''): ?><a class="tombol-kecil" href="?saring=<?= e($saring) ?>">Bersihkan</a><?php endif; ?>
        </form>
    </div>

    <div class="kartu">
        <?php if (!$daftar): ?>
            <p class="kecil" style="margin:0;">Tidak ada talent pada saringan ini.</p>
        <?php else: ?>
            <?php foreach ($daftar as $t): $s = ktp_status($t); ?>
                <div class="baris" id="t<?= (int) $t['id'] ?>">
                    <?php if (!empty($t['photo_path'])): ?>
                        <?= foto_admin_img((string) $t['photo_path'], 'Foto ' . (string) ($t['name'] ?? ''), 48, '../', '', 'ava') ?>
                    <?php else: ?>
                        <div class="ava"><?= e(mb_strtoupper(mb_substr((string) $t['name'], 0, 1))) ?></div>
                    <?php endif; ?>

                    <div class="isi">
                        <b>
                            <?= e((string) $t['name']) ?>
                            <span class="tanda t-<?= e($s) ?>"><?= e(ktp_label($s)) ?></span>
                            <?php if ((int) $t['is_approved'] === 1): ?><span class="tanda t-tampil">tampil di beranda</span><?php endif; ?>
                        </b>
                        <div class="kecil" style="margin-top:3px;">
                            <?= (int) $t['age'] ?> th · <?= ($t['gender'] ?? '') === 'L' ? 'L' : 'P' ?> · <?= e((string) $t['city']) ?> · <?= e((string) $t['email']) ?>
                        </div>
                        <div class="kecil" style="margin-top:3px;">
                            <?php if (!empty($t['ktp_diunggah'])): ?>
                                Diunggah <?= e(date('j M Y H:i', strtotime((string) $t['ktp_diunggah']))) ?>
                            <?php endif; ?>
                            <?php if (!empty($t['ktp_diperiksa'])): ?>
                                · Diperiksa <?= e(date('j M Y H:i', strtotime((string) $t['ktp_diperiksa']))) ?><?= !empty($t['ktp_oleh']) ? ' oleh ' . e((string) $t['ktp_oleh']) : '' ?>
                            <?php endif; ?>
                            <?php if (empty($t['ktp_berkas']) && $s !== KTP_BELUM): ?>
                                · <span style="color:#9A5B00;">fotonya sudah dihapus dari server</span>
                            <?php endif; ?>
                        </div>
                        <?php if ($s === KTP_DITOLAK && !empty($t['ktp_alasan'])): ?>
                            <div class="kecil" style="margin-top:5px;color:#A12626;">Alasan ditolak: <?= e((string) $t['ktp_alasan']) ?></div>
                        <?php endif; ?>
                    </div>

                    <div class="aksi">
                        <?php if (!empty($t['ktp_berkas'])): ?>
                            <a href="lihat-ktp.php?t=<?= (int) $t['id'] ?>" target="_blank" rel="noopener" title="Buka foto KTP di tab baru">
                                <img class="pratinjau" loading="lazy" decoding="async" src="lihat-ktp.php?t=<?= (int) $t['id'] ?>" alt="Foto KTP">
                            </a>
                        <?php endif; ?>

                        <?php if ($s === KTP_MENUNGGU || $s === KTP_DITOLAK): ?>
                            <div>
                                <form method="post" class="sejajar" onsubmit="return confirm('Sudah yakin fotonya cocok dengan data talent ini?');">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="aksi" value="terima">
                                    <input type="hidden" name="talent_id" value="<?= (int) $t['id'] ?>">
                                    <button class="tombol-kecil tombol-terima" type="submit">Terima, beri lencana</button>
                                </form>
                                <form method="post" style="margin-top:8px;">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="aksi" value="tolak">
                                    <input type="hidden" name="talent_id" value="<?= (int) $t['id'] ?>">
                                    <input class="alasan" type="text" name="alasan" maxlength="255" placeholder="Alasan ditolak, misalnya fotonya buram">
                                    <button class="tombol-kecil tombol-tolak" type="submit">Tolak</button>
                                </form>
                            </div>
                        <?php elseif ($s === KTP_TERVERIFIKASI): ?>
                            <form method="post" onsubmit="return confirm('Cabut verifikasi talent ini? Lencananya langsung hilang dari kartunya.');">
                                <?= csrf_field() ?>
                                <input type="hidden" name="aksi" value="cabut">
                                <input type="hidden" name="talent_id" value="<?= (int) $t['id'] ?>">
                                <input class="alasan" type="text" name="alasan" maxlength="255" placeholder="Alasan mencabut (opsional)">
                                <button class="tombol-kecil tombol-tolak" type="submit">Cabut verifikasi</button>
                            </form>
                        <?php endif; ?>

                        <?php if (!empty($t['ktp_berkas'])): ?>
                            <form method="post" onsubmit="return confirm('Hapus foto KTP dari server? Status verifikasinya tetap, tapi fotonya tidak bisa dilihat lagi.');">
                                <?= csrf_field() ?>
                                <input type="hidden" name="aksi" value="hapus_berkas">
                                <input type="hidden" name="talent_id" value="<?= (int) $t['id'] ?>">
                                <button class="tombol-kecil" type="submit">Hapus foto</button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
            <p class="kecil" style="margin-top:14px;">Menampilkan <?= count($daftar) ?> baris.</p>
        <?php endif; ?>
    </div>

</div>
</body>
</html>
