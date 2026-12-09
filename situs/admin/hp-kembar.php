<?php
/**
 * Admin > Nomor kembar.
 *
 * Laporan talent yang nomor WhatsApp-nya dipakai lebih dari satu akun. Ini
 * data lama, dari masa sebelum nomor dijaga unik. Sebagian besar adalah orang
 * yang sama mendaftar berkali-kali dengan email berbeda.
 *
 * Tidak ada yang dihapus otomatis di sini, dan itu disengaja. Di beberapa grup,
 * yang mengerjakan tes justru akun yang didaftarkan belakangan. Kalau sistem
 * asal menyimpan akun tertua, hasil tesnya ikut hilang. Jadi setiap grup
 * ditampilkan apa adanya, lengkap dengan siapa yang punya hasil tes dan siapa
 * yang sudah disetujui, lalu kamu yang menekan tombolnya.
 *
 * Yang dibuang pun tidak benar-benar dihapus: akunnya dinonaktifkan dan
 * ditandai, jadi masih bisa dikembalikan kalau ternyata salah.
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

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    if ((string) ($_POST['aksi'] ?? '') === 'gabung') {
        $simpan = (int) ($_POST['simpan'] ?? 0);
        $buang = array_map('intval', (array) ($_POST['buang'] ?? []));
        $buang = array_values(array_filter($buang, fn($x) => $x > 0 && $x !== $simpan));

        if ($simpan <= 0 || !$buang) {
            flash_set('error', 'Pilih satu akun yang disimpan, dan minimal satu yang diarsipkan.');
        } else {
            $isi = implode(',', array_fill(0, count($buang), '?'));
            $stmt = $pdo->prepare(
                "UPDATE talents
                    SET is_active = 0, is_approved = 0, arsip_alasan = ?, arsip_pada = NOW()
                  WHERE id IN ($isi)"
            );
            $stmt->execute(array_merge(['nomor kembar, digabung ke #' . $simpan], $buang));
            flash_set('success', count($buang) . ' akun diarsipkan. Akun #' . $simpan . ' tetap aktif.');
        }
        header('Location: hp-kembar.php');
        exit;
    }
}

// Grup nomor yang dipakai lebih dari satu akun yang belum diarsipkan.
$baris = $pdo->query(
    "SELECT t.id, t.name, t.email, t.phone, t.is_approved, t.is_active, t.created_at,
            (SELECT COUNT(*) FROM tes_hasil h WHERE h.talent_id = t.id) AS jml_tes
       FROM talents t
       JOIN (
           SELECT phone FROM talents
            WHERE phone IS NOT NULL AND phone <> '' AND arsip_pada IS NULL
            GROUP BY phone HAVING COUNT(*) > 1
       ) d ON d.phone = t.phone
      WHERE t.arsip_pada IS NULL
      ORDER BY t.phone, t.id"
)->fetchAll(PDO::FETCH_ASSOC);

$grup = [];
foreach ($baris as $b) { $grup[(string) $b['phone']][] = $b; }

// Grup dengan nama persis sama hampir pasti orang yang sama. Yang namanya
// berbeda bisa jadi memang dua orang yang berbagi satu nomor, jadi ditaruh
// di bawah supaya tidak ikut diproses buru-buru.
$samaNama = [];
$bedaNama = [];
foreach ($grup as $hp => $g) {
    $nama = array_map(fn($x) => mb_strtolower(preg_replace('/\\s+/', ' ', trim((string) $x['name']))), $g);
    if (count(array_unique($nama)) === 1) { $samaNama[$hp] = $g; } else { $bedaNama[$hp] = $g; }
}

$totalAkun = count($baris);
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><meta name="robots" content="noindex">
<title>Nomor Kembar | Admin TemanCerita</title>
<link rel="stylesheet" href="../assets/css/style.css?v=<?= (int) @filemtime(__DIR__ . '/../assets/css/style.css') ?>">
<style>
body{margin:0;background:#F5F7FC;}
.wrap{max-width:1100px;margin:0 auto;padding:26px 20px 70px;}
.judul h1{margin:0;font-size:25px;color:#0F2D8A;}
.kecil{color:#6B7280;font-size:12.5px;}
.kartu{background:#fff;border:1px solid #E5E9F5;border-radius:14px;padding:18px 20px;margin-bottom:14px;}
.angka-baris{display:grid;gap:12px;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));margin:18px 0 16px;}
.angka-kartu{background:#fff;border:1px solid #E5E9F5;border-radius:14px;padding:16px 18px;}
.angka-kartu b{display:block;font-size:24px;color:#0F2D8A;}
.grup-kepala{display:flex;flex-wrap:wrap;gap:10px;align-items:center;justify-content:space-between;margin-bottom:10px;}
table{width:100%;border-collapse:collapse;font-size:13.5px;}
th,td{padding:8px 10px;border-bottom:1px solid #EEF1F8;text-align:left;}
th{font-size:11.5px;text-transform:uppercase;letter-spacing:.06em;color:#6B7280;}
.tanda{display:inline-block;padding:2px 8px;border-radius:999px;font-size:11px;font-weight:700;}
.hijau{background:#D4F5EE;color:#0A7A61;}
.biru{background:#E5EDFF;color:#1848CC;}
.abu{background:#EEF1F8;color:#6B7280;}
.catatan{background:#FFFBF3;border:1px solid #E9C9A4;border-radius:12px;padding:14px 18px;margin-bottom:18px;color:#7A4A00;font-size:13.5px;line-height:1.7;}
</style>
</head>
<body>
<?php $navAktif = 'hpkembar'; require __DIR__ . '/../includes/admin-nav.php'; ?>
<div class="wrap">

    <div class="judul">
        <h1>Nomor kembar</h1>
        <div class="kecil">Satu nomor WhatsApp dipakai lebih dari satu akun talent.</div>
    </div>

    <?php if ($flash): ?><div class="alert alert-<?= e($flash["type"]) ?>"><?= e($flash["message"]) ?></div><?php endif; ?>

    <div class="angka-baris">
        <div class="angka-kartu"><b><?= count($grup) ?></b><span class="kecil">Grup nomor</span></div>
        <div class="angka-kartu"><b><?= (int) $totalAkun ?></b><span class="kecil">Akun terlibat</span></div>
        <div class="angka-kartu"><b><?= count($samaNama) ?></b><span class="kecil">Nama persis sama</span></div>
        <div class="angka-kartu"><b><?= count($bedaNama) ?></b><span class="kecil">Nama berbeda</span></div>
    </div>

    <div class="catatan">
        <strong>Baca dulu sebelum menekan Gabung.</strong><br>
        Akun yang tidak kamu pilih akan diarsipkan, bukan dihapus. Profilnya hilang dari beranda dan tidak bisa dipakai masuk, tapi datanya masih ada kalau ternyata keputusannya keliru.<br>
        Perhatikan kolom <em>Hasil tes</em>. Di beberapa grup, yang mengerjakan tes justru akun yang didaftarkan belakangan. Simpan akun yang punya hasil tes, bukan yang paling tua.
    </div>
    <?php
    // Satu fungsi untuk menggambar satu grup, dipakai dua kali di bawah.
    $saranSimpan = static function (array $g): int {
        // Saran akun yang disimpan: yang sudah disetujui, kalau tidak ada yang
        // punya hasil tes, kalau tidak ada yang paling lama mendaftar.
        $saran = null;
        foreach ($g as $x) { if ((int) $x['is_approved'] === 1) { $saran = (int) $x['id']; break; } }
        if ($saran === null) { foreach ($g as $x) { if ((int) $x['jml_tes'] > 0) { $saran = (int) $x['id']; break; } } }
        if ($saran === null) { $saran = (int) $g[0]['id']; }
        return $saran;
    };
    ?>

    <?php foreach ([["Nama persis sama", $samaNama], ["Nama berbeda, periksa dulu", $bedaNama]] as [$judulBagian, $kumpulan]): ?>
        <?php if (!$kumpulan) { continue; } ?>
        <h2 style="font-size:17px;color:#0F2D8A;margin:24px 0 10px;"><?= e($judulBagian) ?> <span class="kecil">(<?= count($kumpulan) ?> grup)</span></h2>

        <?php foreach ($kumpulan as $hp => $g): ?>
            <?php $saran = $saranSimpan($g); ?>
            <div class="kartu">
                <form method="post" onsubmit="return confirm('Simpan satu akun, arsipkan sisanya. Lanjut?');">
                    <?= csrf_field() ?>
                    <input type="hidden" name="aksi" value="gabung">
                    <div class="grup-kepala">
                        <div><strong><?= e(daftar_petunjuk("hp", (string) $hp)) ?></strong>
                            <span class="kecil">· <?= count($g) ?> akun</span></div>
                        <button class="btn btn-sm btn-danger" type="submit">Gabung grup ini</button>
                    </div>
                    <table>
                        <thead><tr><th>Simpan</th><th>Nama</th><th>Email</th><th>Hasil tes</th><th>Status</th><th>Daftar</th></tr></thead>
                        <tbody>
                        <?php foreach ($g as $x): ?>
                            <tr>
                                <td>
                                    <input type="radio" name="simpan" value="<?= (int) $x["id"] ?>" <?= (int) $x["id"] === $saran ? "checked" : "" ?>>
                                    <input type="hidden" name="buang[]" value="<?= (int) $x["id"] ?>">
                                </td>
                                <td><?= e((string) $x["name"]) ?><div class="kecil">#<?= (int) $x["id"] ?></div></td>
                                <td class="kecil"><?= e((string) $x["email"]) ?></td>
                                <td><?= (int) $x["jml_tes"] > 0 ? '<span class="tanda biru">ada</span>' : '<span class="tanda abu">belum</span>' ?></td>
                                <td>
                                    <?php if ((int) $x["is_approved"] === 1): ?><span class="tanda hijau">disetujui</span><?php endif; ?>
                                    <?php if ((int) $x["is_active"] === 0): ?><span class="tanda abu">nonaktif</span><?php endif; ?>
                                </td>
                                <td class="kecil"><?= e(date("j M Y", strtotime((string) $x["created_at"]))) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                    <div class="kecil" style="margin-top:8px;">Yang dipilih disimpan. Sisanya diarsipkan.</div>
                </form>
            </div>
        <?php endforeach; ?>
    <?php endforeach; ?>

    <?php if (!$grup): ?>
        <div class="kartu"><p class="kecil" style="margin:0;">Tidak ada nomor kembar yang tersisa. Bersih.</p></div>
    <?php endif; ?>

</div>
</body>
</html>
