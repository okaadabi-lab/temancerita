<?php
/**
 * Admin > Blokir pendaftaran.
 *
 * Daftar orang yang dicegah mendaftar ulang setelah tidak lolos seleksi.
 *
 * Yang tersimpan di tabel ini bukan email dan nomor aslinya, melainkan sidik
 * jarinya. Itulah sebabnya halaman ini tidak bisa menampilkan daftar kontak
 * orang yang ditolak, dan memang tidak boleh bisa. Yang ditampilkan cuma
 * versi tersamar, cukup untuk mencocokkan kalau ada yang komplain.
 *
 * Untuk memastikan satu orang diblokir atau tidak, pakai kotak Cek di atas:
 * masukkan email atau nomornya, sistem menyidiknya lalu mencocokkan.
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin.php';
require_once __DIR__ . '/../includes/pendaftaran.php';

$pdo = temancerita_db();
require_admin_login();

$flash = flash_get();
$saring = (string) ($_GET['saring'] ?? 'aktif');
$hasilCek = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $aksi = (string) ($_POST['aksi'] ?? '');

    if ($aksi === 'cabut') {
        $id = (int) ($_POST['id'] ?? 0);
        $ok = blokir_cabut($pdo, $id, admin_nama_aktif());
        flash_set($ok ? 'success' : 'error', $ok ? 'Blokir dicabut. Orangnya boleh mendaftar lagi.' : 'Blokir itu sudah dicabut sebelumnya.');
        header('Location: blokir.php?saring=' . urlencode($saring));
        exit;
    }

    if ($aksi === 'pasang') {
        $em = trim((string) ($_POST['email'] ?? ''));
        $hp = trim((string) ($_POST['hp'] ?? ''));
        $tingkat = (string) ($_POST['tingkat'] ?? 'jeda');
        $catatan = trim((string) ($_POST['catatan'] ?? ''));
        if ($em === '' && $hp === '') {
            flash_set('error', 'Isi minimal salah satu, email atau nomor HP.');
        } else {
            $r = blokir_pasang($pdo, $em, $hp, $tingkat, 'manual', admin_nama_aktif(), $catatan);
            flash_set($r['ok'] ? 'success' : 'error', $r['pesan']);
        }
        header('Location: blokir.php');
        exit;
    }

    if ($aksi === 'cek') {
        $em = trim((string) ($_POST['cek_email'] ?? ''));
        $hp = trim((string) ($_POST['cek_hp'] ?? ''));
        $b = blokir_cek($pdo, $em, $hp);
        $hasilCek = [
            'diblokir' => $b !== null,
            'data' => $b,
            'petunjuk' => trim(
                ($em !== '' ? daftar_petunjuk('email', $em) : '') . ' ' .
                ($hp !== '' ? daftar_petunjuk('hp', $hp) : '')
            ),
        ];
    }
}

$kondisi = match ($saring) {
    'jeda' => "dicabut_pada IS NULL AND tingkat = 'jeda' AND sampai > CURDATE()",
    'permanen' => "dicabut_pada IS NULL AND tingkat = 'permanen'",
    'lewat' => "dicabut_pada IS NULL AND tingkat = 'jeda' AND sampai <= CURDATE()",
    'dicabut' => 'dicabut_pada IS NOT NULL',
    default => "dicabut_pada IS NULL AND (tingkat = 'permanen' OR sampai > CURDATE())",
};

$baris = $pdo->query("SELECT * FROM daftar_blokir WHERE $kondisi ORDER BY dibuat_pada DESC LIMIT 400")->fetchAll(PDO::FETCH_ASSOC);

$angka = [
    'aktif' => blokir_jumlah_aktif($pdo),
    'permanen' => (int) $pdo->query("SELECT COUNT(*) FROM daftar_blokir WHERE dicabut_pada IS NULL AND tingkat = 'permanen'")->fetchColumn(),
    'jeda' => (int) $pdo->query("SELECT COUNT(*) FROM daftar_blokir WHERE dicabut_pada IS NULL AND tingkat = 'jeda' AND sampai > CURDATE()")->fetchColumn(),
    'lewat' => (int) $pdo->query("SELECT COUNT(*) FROM daftar_blokir WHERE dicabut_pada IS NULL AND tingkat = 'jeda' AND sampai <= CURDATE()")->fetchColumn(),
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><meta name="robots" content="noindex">
<title>Blokir Pendaftaran | Admin TemanCerita</title>
<link rel="stylesheet" href="../assets/css/style.css?v=<?= (int) @filemtime(__DIR__ . '/../assets/css/style.css') ?>">
<style>
body{margin:0;background:#F5F7FC;}
.wrap{max-width:1180px;margin:0 auto;padding:26px 20px 70px;}
.judul h1{margin:0;font-size:25px;color:#0F2D8A;}
.kecil{color:#6B7280;font-size:12.5px;}
.kartu{background:#fff;border:1px solid #E5E9F5;border-radius:14px;padding:20px 22px;margin-bottom:16px;}
.angka-baris{display:grid;gap:12px;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));margin:18px 0 16px;}
.angka-kartu{background:#fff;border:1px solid #E5E9F5;border-radius:14px;padding:16px 18px;}
.angka-kartu b{display:block;font-size:24px;color:#0F2D8A;}
table{width:100%;border-collapse:collapse;font-size:13.5px;}
th,td{padding:10px 12px;border-bottom:1px solid #EEF1F8;text-align:left;vertical-align:top;}
th{font-size:12px;text-transform:uppercase;letter-spacing:.06em;color:#6B7280;}
.tanda{display:inline-block;padding:3px 9px;border-radius:999px;font-size:11.5px;font-weight:700;}
.merah{background:#FDE8E8;color:#B3261E;}
.kuning{background:#FFF4E0;color:#8A5300;}
.abu{background:#EEF1F8;color:#4B5563;}
.hijau{background:#D4F5EE;color:#0A7A61;}
.inp{padding:8px 11px;border:1px solid #D9DEEA;border-radius:8px;font-size:13px;font-family:inherit;}
.tab{display:inline-block;padding:7px 14px;border-radius:999px;border:1px solid #D9DEEA;background:#fff;color:#4B5563;text-decoration:none;font-size:13px;margin:0 6px 8px 0;}
.tab.aktif{background:#0F2D8A;border-color:#0F2D8A;color:#fff;}
.catatan-privasi{background:#FFFBF3;border:1px solid #E9C9A4;border-radius:12px;padding:14px 18px;margin-bottom:18px;color:#7A4A00;font-size:13.5px;line-height:1.7;}
.kotak-cek{background:#F0F5FF;border:1px solid #C9D9F5;border-radius:12px;padding:14px 18px;margin-top:12px;font-size:13.5px;line-height:1.7;}
</style>
</head>
<body>
<?php $navAktif = 'blokir'; require __DIR__ . '/../includes/admin-nav.php'; ?>
<div class="wrap">

    <div class="judul">
        <h1>Blokir pendaftaran</h1>
        <div class="kecil">Orang yang dicegah mendaftar ulang setelah tidak lolos seleksi.</div>
    </div>

    <?php if ($flash): ?><div class="alert alert-<?= e($flash["type"]) ?>"><?= e($flash["message"]) ?></div><?php endif; ?>

    <div class="catatan-privasi">
        <strong>Kenapa di sini tidak ada daftar email dan nomor.</strong><br>
        Yang disimpan cuma sidik jarinya, bukan datanya. Kalau database ini bocor, yang bocor tidak bisa dipakai untuk menghubungi atau menyebarkan nama orang yang pernah ditolak. Konsekuensinya, satu-satunya cara memastikan seseorang diblokir atau tidak adalah dengan memasukkan email atau nomornya di kotak Cek.
    </div>

    <div class="angka-baris">
        <div class="angka-kartu"><b><?= (int) $angka["aktif"] ?></b><span class="kecil">Sedang berlaku</span></div>
        <div class="angka-kartu"><b><?= (int) $angka["permanen"] ?></b><span class="kecil">Permanen</span></div>
        <div class="angka-kartu"><b><?= (int) $angka["jeda"] ?></b><span class="kecil">Masih dijeda</span></div>
        <div class="angka-kartu"><b><?= (int) $angka["lewat"] ?></b><span class="kecil">Jedanya sudah lewat</span></div>
    </div>
    <div class="kartu">
        <h3 style="margin:0 0 10px;font-size:16px;">Cek satu orang</h3>
        <div class="kecil" style="margin-bottom:10px;">Isi salah satu saja sudah cukup. Data yang kamu masukkan tidak disimpan.</div>
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="aksi" value="cek">
            <input class="inp" type="text" name="cek_email" placeholder="email" style="min-width:240px">
            <input class="inp" type="text" name="cek_hp" placeholder="08xxxxxxxxxx" style="min-width:180px">
            <button class="btn btn-sm" type="submit">Cek</button>
        </form>
        <?php if ($hasilCek !== null): ?>
            <div class="kotak-cek">
                <?php if ($hasilCek["diblokir"]): ?>
                    <strong style="color:#B3261E;">Diblokir.</strong>
                    <?= e($hasilCek["data"]["tingkat"] === "permanen" ? "Permanen" : "Dijeda sampai " . tanggal_indo((string) $hasilCek["data"]["sampai"])) ?>.
                    Sebab: <?= e($hasilCek["data"]["sebab"]) ?>. Dipasang <?= e(date("j M Y", strtotime((string) $hasilCek["data"]["dibuat_pada"]))) ?>
                    oleh <?= e((string) $hasilCek["data"]["oleh"]) ?>.
                    <?php if (!empty($hasilCek["data"]["catatan"])): ?><br>Catatan: <?= e((string) $hasilCek["data"]["catatan"]) ?><?php endif; ?>
                <?php else: ?>
                    <strong style="color:#0A7A61;">Tidak diblokir.</strong> Orang ini boleh mendaftar.
                <?php endif; ?>
                <div class="kecil" style="margin-top:6px;">Yang diperiksa: <?= e($hasilCek["petunjuk"]) ?></div>
            </div>
        <?php endif; ?>
    </div>

    <div class="kartu">
        <h3 style="margin:0 0 10px;font-size:16px;">Pasang blokir manual</h3>
        <div class="kecil" style="margin-bottom:10px;">Untuk kasus yang tidak lewat alur seleksi, misalnya orang yang bermasalah saat wawancara tapi akunnya sudah telanjur dihapus.</div>
        <form method="post" onsubmit="return confirm('Pasang blokir untuk data ini?');">
            <?= csrf_field() ?>
            <input type="hidden" name="aksi" value="pasang">
            <input class="inp" type="text" name="email" placeholder="email" style="min-width:230px">
            <input class="inp" type="text" name="hp" placeholder="08xxxxxxxxxx" style="min-width:170px">
            <select class="inp" name="tingkat">
                <option value="jeda">Jeda <?= (int) DAFTAR_JEDA_BULAN ?> bulan</option>
                <option value="permanen">Permanen</option>
            </select>
            <input class="inp" type="text" name="catatan" placeholder="catatan singkat (opsional)" style="min-width:240px">
            <button class="btn btn-sm btn-danger" type="submit">Pasang</button>
        </form>
    </div>

    <div style="margin:18px 0 10px;">
        <?php foreach ([
            "aktif" => "Sedang berlaku",
            "permanen" => "Permanen",
            "jeda" => "Masih dijeda",
            "lewat" => "Jedanya sudah lewat",
            "dicabut" => "Sudah dicabut",
        ] as $kunci => $label): ?>
            <a class="tab <?= $saring === $kunci ? "aktif" : "" ?>" href="?saring=<?= e($kunci) ?>"><?= e($label) ?></a>
        <?php endforeach; ?>
    </div>

    <div class="kartu">
        <?php if (!$baris): ?>
            <p class="kecil" style="margin:0;">Belum ada yang masuk daftar ini.</p>
        <?php else: ?>
        <table>
            <thead><tr><th>Petunjuk</th><th>Jenis</th><th>Tingkat</th><th>Sebab</th><th>Berlaku sampai</th><th>Dipasang</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($baris as $b): ?>
                <tr>
                    <td><code><?= e((string) $b["petunjuk"]) ?></code>
                        <?php if (!empty($b["catatan"])): ?><div class="kecil"><?= e((string) $b["catatan"]) ?></div><?php endif; ?></td>
                    <td class="kecil"><?= $b["jenis"] === "email" ? "Email" : "Nomor HP" ?></td>
                    <td>
                        <?php if ($b["tingkat"] === "permanen"): ?>
                            <span class="tanda merah">Permanen</span>
                        <?php elseif (!empty($b["sampai"]) && $b["sampai"] > date("Y-m-d")): ?>
                            <span class="tanda kuning">Dijeda</span>
                        <?php else: ?>
                            <span class="tanda abu">Jeda habis</span>
                        <?php endif; ?>
                        <?php if (!empty($b["dicabut_pada"])): ?><span class="tanda hijau">Dicabut</span><?php endif; ?>
                    </td>
                    <td class="kecil"><?= e((string) $b["sebab"]) ?></td>
                    <td class="kecil"><?= $b["sampai"] ? e(tanggal_indo((string) $b["sampai"])) : "tanpa batas" ?></td>
                    <td class="kecil"><?= e(date("j M Y", strtotime((string) $b["dibuat_pada"]))) ?><br><?= e((string) $b["oleh"]) ?></td>
                    <td>
                        <?php if (empty($b["dicabut_pada"])): ?>
                        <form method="post" onsubmit="return confirm('Cabut blokir ini? Orangnya langsung boleh mendaftar lagi.');">
                            <?= csrf_field() ?>
                            <input type="hidden" name="aksi" value="cabut">
                            <input type="hidden" name="id" value="<?= (int) $b["id"] ?>">
                            <input type="hidden" name="saring" value="<?= e($saring) ?>">
                            <button class="btn btn-sm btn-outline" type="submit">Cabut</button>
                        </form>
                        <?php else: ?>
                        <span class="kecil">oleh <?= e((string) $b["dicabut_oleh"]) ?></span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>

</div>
</body>
</html>
