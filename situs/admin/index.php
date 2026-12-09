<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin.php';
require_once __DIR__ . '/../includes/saldo.php';
require_once __DIR__ . '/../includes/mailer.php';
require_once __DIR__ . '/../includes/services.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/offline.php';
require_once __DIR__ . '/../includes/angkatan.php';
require_once __DIR__ . '/../includes/orders.php';
require_once __DIR__ . '/../includes/foto.php';

$pdo = temancerita_db();
require_admin_login();
$riwayatLogin = admin_login_riwayat($pdo, 2);
$loginSebelumnya = null;
foreach ($riwayatLogin as $rl) {
    if ($rl['jenis'] === 'admin_login_ok' && strtotime($rl['created_at']) < (int) ($_SESSION['admin_sesi_mulai'] ?? time()) - 2) { $loginSebelumnya = $rl; break; }
}

$flash = flash_get();

/* Batch 2 (daftar mulai 5 Okt 2026) tampil lebih dulu. Angkatan 1 dibuka
   lewat tombol tersendiri. Formulir di halaman ini tidak punya atribut
   action, jadi pilihan angkatan di alamat ikut terbawa saat POST. */
$angkatan = angkatan_pilih($_GET['angkatan'] ?? 'baru');
/* Saringan, pencarian, dan halaman daftar talent dibaca dari alamat.
   Dulu semua pendaftar (600 lebih) dirender sekaligus lalu disaring di
   browser: HTML 2,9 MB, 1.800 formulir, dan 600 foto dalam satu halaman.
   Sekarang disaring di server dan ditampilkan 50 per halaman. */
const ADMIN_TALENT_PER_HAL = 50;
const ADMIN_TALENT_SARING = ['semua', 'menunggu', 'terverifikasi', 'baru', 'dihubungi', 'interview', 'dipakai', 'arsip-tes', 'arsip-tanpa'];
$saringTalent = in_array((string) ($_GET['saring'] ?? ''), ADMIN_TALENT_SARING, true) ? (string) $_GET['saring'] : 'semua';
$cariTalent = mb_substr(trim((string) ($_GET['cari'] ?? '')), 0, 80);
$halTalent = max(1, (int) ($_GET['hal'] ?? 1));
$kembali = angkatan_url('index.php', $angkatan, [
    'saring' => $saringTalent === 'semua' ? '' : $saringTalent,
    'cari'   => $cariTalent,
    'hal'    => $halTalent > 1 ? (string) $halTalent : '',
]);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $action = $_POST['action'] ?? '';
    $talentId = (int) ($_POST['talent_id'] ?? 0);

    /* HRD mengurus seleksi saja: tidak bisa menghapus akun, membuka atau
       menutup pendaftaran, atau mereset sandi orang lain. */
    if (admin_adalah_hrd() && in_array($action, ['delete', 'toggle_reg_talent', 'reset_password'], true)) {
        flash_set('error', 'Akun HRD tidak bisa melakukan tindakan itu. Minta pemilik atau staf.');
        redirect($kembali);
    }

    if ($action === 'toggle_reg_talent') {
        $skrg = app_setting($pdo, 'talent_reg_open', '1');
        $baru = $skrg === '1' ? '0' : '1';
        app_setting_save($pdo, 'talent_reg_open', $baru);
        flash_set('success', $baru === '1'
            ? 'Pendaftaran talent DIBUKA kembali.'
            : 'Pendaftaran talent DITUTUP. Pendaftaran customer tetap jalan.');
        redirect($kembali);
    }

    if ($action === 'set_screening') {
        $st = $_POST['screening_status'] ?? 'baru';
        if (!in_array($st, ['baru', 'dihubungi', 'interview'], true)) { $st = 'baru'; }
        $note = mb_substr(sanitize_text($_POST['screening_note'] ?? ''), 0, 500);
        $stmt = $pdo->prepare('UPDATE talents SET screening_status = ?, screening_note = ?, screening_updated = NOW() WHERE id = ?');
        $stmt->execute([$st, $note, $talentId]);
        flash_set('success', 'Status seleksi diperbarui.');
        redirect($kembali);
    }

    /* Offline date sekarang didaftarkan talent sendiri dari dashboard setelah
       KTP-nya terverifikasi (includes/offline.php). Tombol "Verifikasi offline"
       yang dulu ada di halaman ini sudah dilepas; pencabutan dan pemulihan
       akses ada di halaman Talent Aktif. Aksi lama tetap dijawab supaya
       halaman yang masih terbuka di tab lain tidak gagal diam-diam. */
    if ($action === 'toggle_offline_verified') {
        flash_set('error', 'Rental pacar sekarang didaftarkan talent sendiri setelah KTP-nya terverifikasi. Pencabutan akses ada di halaman Talent Aktif.');
        redirect($kembali);
    }



    if ($action === 'reset_password') {
        $resetId = (int) ($_POST['reset_id'] ?? 0);
        try {
            $stmt = $pdo->prepare("SELECT * FROM password_resets WHERE id = ? AND status = 'pending'");
            $stmt->execute([$resetId]);
            $req = $stmt->fetch();
            if (!$req) {
                flash_set('error', 'Permintaan reset tidak ditemukan atau sudah diproses.');
            } else {
                $table = $req['role'] === 'talent' ? 'talents' : 'customers';
                $temp = 'TC' . random_int(100000, 999999);
                $hash = password_hash($temp, PASSWORD_DEFAULT);
                $upd = $pdo->prepare("UPDATE {$table} SET password_hash = ? WHERE id = ?");
                $upd->execute([$hash, (int) $req['account_id']]);
                $pdo->prepare("UPDATE password_resets SET status = 'done', resolved_at = NOW() WHERE id = ?")->execute([$resetId]);
                flash_set('success', 'Password untuk ' . $req['email'] . ' sudah direset. Password sementara: ' . $temp . '. Kirim ke pemiliknya lewat WhatsApp, lalu minta segera diganti.');
            }
        } catch (Throwable $e) {
            flash_set('error', 'Gagal memproses reset password.');
        }
        redirect($kembali);
    }

    /* Mengeluarkan talent dari arsip. Angkatannya tetap, karena angkatan
       ditentukan tanggal daftar, bukan status arsip. */
    if ($action === 'pulihkan_arsip' && $talentId > 0) {
        if (angkatan_pulihkan_arsip($pdo, $talentId)) {
            security_log($pdo, 'talent_arsip', 'talent #' . $talentId, 'dipulihkan dari arsip oleh ' . admin_nama_aktif());
            flash_set('success', 'Talent dikeluarkan dari arsip. Dia tetap tercatat di Angkatan 1.');
        } else {
            flash_set('error', 'Talent itu tidak ada di arsip.');
        }
        redirect($kembali);
    }

    if ($talentId > 0) {
        try {
        switch ($action) {
            case 'approve':
                /* 26 Nov 2026: kelulusan talent wajib lewat persetujuan pemilik.
                   Selain pemilik, ajukan lolos dari Jadwal Interview. */
                if (!admin_adalah_pemilik()) {
                    flash_set('error', 'Kelulusan talent sekarang harus disetujui pemilik. Ajukan lolos lewat Jadwal Interview.');
                    break;
                }
                set_talent_approved($pdo, $talentId, true);
                flash_set('success', 'Talent disetujui dan sekarang tampil di halaman utama.');
                break;
            case 'reject':
                set_talent_approved($pdo, $talentId, false);
                flash_set('success', 'Status verifikasi talent dicabut.');
                break;
            case 'delete':
                if (talent_has_history($pdo, $talentId)) {
                            flash_set('error', 'Talent ini tidak bisa dihapus karena sudah punya riwayat order atau rating. Gunakan tombol Cabut supaya profilnya tidak tampil di halaman utama, tapi riwayatnya tetap tersimpan.');
                            break;
                        }
                        delete_talent($pdo, $talentId);
                flash_set('success', 'Akun talent dihapus.');
                break;
        }
        } catch (Throwable $e) {
            flash_set('error', 'Aksi gagal diproses. Tidak ada data yang berubah. Silakan coba lagi.');
        }
    }
    redirect($kembali);
}

/* Batch 2 diurutkan dari pendaftar terbaru supaya yang baru masuk langsung
   kelihatan. Angkatan 1 tetap dari pendaftar pertama seperti sebelumnya. */
$talents = $pdo->query(
    'SELECT t.*, EXISTS (SELECT 1 FROM tes_hasil h WHERE h.talent_id = t.id) AS ada_tes
       FROM talents t
      WHERE ' . angkatan_sql($angkatan, 't.created_at') . '
      ORDER BY ' . ($angkatan === 'baru' ? 't.created_at DESC, t.id DESC' : 't.created_at ASC, t.id ASC')
)->fetchAll();
$jumlahAngkatan = angkatan_jumlah_talent($pdo);
$hitungArsip = ['dipakai' => 0, 'arsip-tes' => 0, 'arsip-tanpa' => 0];
foreach ($talents as $tA) {
    $hitungArsip[empty($tA['arsip_pada']) ? 'dipakai' : ((int) $tA['ada_tes'] ? 'arsip-tes' : 'arsip-tanpa')]++;
}
$customerCount = (int) $pdo->query('SELECT COUNT(*) AS c FROM customers')->fetch()['c'];
$resetRequests = [];
try {
    $resetRequests = $pdo->query("SELECT * FROM password_resets WHERE status = 'pending' ORDER BY created_at DESC")->fetchAll();
} catch (Throwable $e) {
    $resetRequests = [];
}
/* Daftar customer di halaman depan admin.

   Dulu semua customer diambil sekaligus, dan jumlah order tiap customer
   dihitung dengan subkueri per baris. Karena order tamu juga membuat baris
   customer, daftarnya terus membengkak dan halaman yang paling sering dibuka
   ini ikut melambat. Sekarang jumlah order dihitung sekali (GROUP BY), dan
   yang dirender 200 customer terbaru; sisanya lewat tautan "tampilkan semua". */
$customerSemua = ($_GET['pelanggan'] ?? '') === 'semua';
$customerBatas = $customerSemua ? 100000 : 200;
$customers = [];
try {
    $customers = $pdo->query(
        'SELECT c.id, c.name, c.email, c.phone, c.created_at, c.tamu, COALESCE(j.n, 0) AS order_count
           FROM customers c
           LEFT JOIN (SELECT customer_id, COUNT(*) AS n FROM orders GROUP BY customer_id) j ON j.customer_id = c.id
          ORDER BY c.created_at DESC, c.id DESC
          LIMIT ' . (int) $customerBatas
    )->fetchAll();
} catch (Throwable $e) {
    $customers = $pdo->query('SELECT * FROM customers ORDER BY created_at DESC LIMIT ' . (int) $customerBatas)->fetchAll();
    foreach ($customers as $ci => $crow) { $customers[$ci]['order_count'] = null; }
}
$pendingCount = 0;
foreach ($talents as $t) {
    if (!$t['is_approved']) {
        $pendingCount++;
    }
}

$cariKecil = mb_strtolower($cariTalent);
$talentCocok = array_values(array_filter($talents, static function (array $t) use ($saringTalent, $cariKecil): bool {
    $sk = (string) ($t['screening_status'] ?? 'baru');
    $sk = in_array($sk, ['baru', 'dihubungi', 'interview'], true) ? $sk : 'baru';
    $arsip = empty($t['arsip_pada']) ? 'dipakai' : ((int) $t['ada_tes'] ? 'arsip-tes' : 'arsip-tanpa');
    $cocok = match ($saringTalent) {
        'semua'         => true,
        'menunggu'      => !$t['is_approved'],
        'terverifikasi' => (bool) $t['is_approved'],
        'baru', 'dihubungi', 'interview' => $sk === $saringTalent,
        default         => $arsip === $saringTalent,
    };
    if ($cocok && $cariKecil !== '') {
        $teks = mb_strtolower($t['name'] . ' ' . $t['email'] . ' ' . $t['phone'] . ' ' . $t['city']);
        $cocok = mb_strpos($teks, $cariKecil) !== false;
    }
    return $cocok;
}));
$jumlahHalTalent = max(1, (int) ceil(count($talentCocok) / ADMIN_TALENT_PER_HAL));
$halTalent = min($halTalent, $jumlahHalTalent);
$awalTalent = ($halTalent - 1) * ADMIN_TALENT_PER_HAL;
$talentHalaman = array_slice($talentCocok, $awalTalent, ADMIN_TALENT_PER_HAL);
/* Alamat daftar talent dengan saringan sekarang, ditimpa sebagian. */
$urlTalent = static function (array $ubah) use ($angkatan, $saringTalent, $cariTalent): string {
    $p = array_merge(['saring' => $saringTalent, 'cari' => $cariTalent, 'hal' => '1'], $ubah);
    return angkatan_url('index.php', $angkatan, [
        'saring' => $p['saring'] === 'semua' ? '' : $p['saring'],
        'cari'   => $p['cari'],
        'hal'    => (int) $p['hal'] > 1 ? (string) (int) $p['hal'] : '',
    ]) . '#daftar-talent';
};
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex">
    <title><?= e(ANGKATAN_LABEL[$angkatan]) ?> | Talent | Admin TemanCerita</title>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:ital,opsz,wght@0,9..40,400;0,9..40,500;0,9..40,600;0,9..40,700;1,9..40,400&family=DM+Serif+Display:ital@0;1&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/style.css?v=<?= (int) @filemtime(__DIR__ . '/../assets/css/style.css') ?>">
    <style>
    body{background:#F5F7FC;margin:0;}
    .wrap{max-width:1180px;margin:0 auto;padding:22px 20px 70px;}
    .kepala{display:flex;align-items:flex-start;justify-content:space-between;gap:16px;flex-wrap:wrap;margin-bottom:16px;}
    .kepala h1{margin:0 0 4px;font-size:26px;color:#0F2D8A;font-family:'DM Serif Display',serif;}
    .kecil{color:#6B7280;font-size:12.5px;}
    .peringatan-gantung{background:rgba(245,165,36,.12);border:1px solid rgba(245,165,36,.5);border-radius:14px;padding:16px 18px;margin-bottom:18px;font-size:14px;line-height:1.65;color:#FFE3B3}
.peringatan-gantung b{color:#FFD990;display:block;margin-bottom:4px}
.gantung-daftar{margin-top:10px;font-size:13px;display:grid;gap:5px}
.gantung-daftar a{color:#8FB6FF;font-weight:700;text-decoration:none}
.angka{display:grid;gap:12px;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));margin-bottom:16px;}
    .angka a,.angka div{background:#fff;border:1px solid #E5E9F5;border-radius:14px;padding:14px 16px;text-decoration:none;color:inherit;display:block;}
    .angka a:hover{border-color:#8FB6FF;}
    .angka b{display:block;font-size:22px;color:#0F2D8A;line-height:1.1;}
    .angka .oranye b{color:#9A5B00;}
    .angka span{font-size:12.5px;color:#6B7280;}
    .alat{display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-bottom:12px;}
    .saring{display:flex;gap:6px;flex-wrap:wrap;}
    .saring button{font-size:12.5px;padding:7px 12px;border-radius:999px;border:1px solid #D5DCEA;background:#fff;color:#33415C;cursor:pointer;font-family:inherit;}
    .saring button.aktif{background:#0F2D8A;border-color:#0F2D8A;color:#fff;}
    .saring a{font-size:12.5px;padding:7px 12px;border-radius:999px;border:1px solid #D5DCEA;background:#fff;color:#33415C;text-decoration:none;}
    .saring a.aktif{background:#0F2D8A;border-color:#0F2D8A;color:#fff;}
    .cari-form{flex:1;min-width:240px;display:flex;gap:6px;}
    .cari-form .cari{flex:1;min-width:0;}
    .cari-form .cari-tombol{font-size:13px;padding:8px 14px;}
    .halaman-talent{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin:-6px 0 18px;}
    .hal-nav{display:flex;gap:4px;flex-wrap:wrap;align-items:center;}
    .hal-nav a,.hal-nav span{min-width:34px;text-align:center;padding:6px 10px;border-radius:8px;font-size:13px;border:1px solid #D5DCEA;background:#fff;color:#33415C;text-decoration:none;}
    .hal-nav .hal-ini{background:#0F2D8A;border-color:#0F2D8A;color:#fff;font-weight:600;}
    .hal-nav .hal-jeda{border:0;background:none;min-width:0;padding:6px 2px;}
    .cari{flex:1;min-width:220px;padding:9px 12px;border:1px solid #D5DCEA;border-radius:10px;font-size:14px;font-family:inherit;}
    .kartu{background:#fff;border:1px solid #E5E9F5;border-radius:14px;padding:0;margin-bottom:16px;overflow:hidden;}
    .kartu-judul{padding:14px 18px;border-bottom:1px solid #EEF1F8;display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;}
    .kartu-judul h2{margin:0;font-size:16px;color:#0F2D8A;}
    .sel-kolom{vertical-align:top;width:190px;min-width:190px;}
    .admin-table{font-size:13px;width:100%;border-collapse:collapse;}
    .admin-table th,.admin-table td{padding:11px 10px;border-bottom:1px solid #EEF1F8;vertical-align:middle;text-align:left;}
    .admin-table th{font-size:11.5px;text-transform:uppercase;letter-spacing:.4px;color:#6B7280;background:#FAFBFE;position:sticky;top:0;z-index:2;}
    .admin-table th:last-child,.admin-table td:last-child{position:sticky;right:0;background:#FFFFFF;box-shadow:-8px 0 14px -8px rgba(15,45,138,.18);z-index:3;width:104px;min-width:104px;}
    .admin-table th:last-child{background:#FAFBFE;z-index:4;}
    .admin-table td:last-child .admin-actions{display:flex;flex-direction:column;gap:6px;}
    .admin-table td:last-child .btn{width:100%;font-size:12px;padding:7px 8px;white-space:nowrap;}
    .admin-table th:nth-child(4),.admin-table td:nth-child(4){min-width:190px;max-width:215px;overflow-wrap:anywhere;}
    .admin-table th:nth-child(3),.admin-table td:nth-child(3){min-width:130px;max-width:170px;}
    .admin-table th:nth-child(5),.admin-table td:nth-child(5){min-width:100px;max-width:130px;}
    .admin-table th:nth-child(1),.admin-table td:nth-child(1){width:38px;min-width:38px;padding-left:10px;padding-right:4px;}
    .admin-table th:nth-child(2),.admin-table td:nth-child(2){width:58px;min-width:58px;padding-left:4px;padding-right:4px;}
    .admin-table th:nth-child(8),.admin-table td:nth-child(8){width:80px;min-width:80px;font-size:12px;}
    .admin-table td:last-child .btn-danger,.admin-table td:last-child .btn-outline{color:#B3261E;border-color:#E9A9A4;}
    .admin-table td:last-child .btn-danger:hover,.admin-table td:last-child .btn-outline:hover{background:#FDECEA;border-color:#B3261E;color:#8C1D18;}
    .admin-table-wrap{overflow-x:auto;max-height:78vh;overflow-y:auto;}
    .tanda{display:inline-block;font-size:11px;font-weight:700;padding:3px 9px;border-radius:999px;line-height:1.4;white-space:nowrap;}
    .tanda.hijau{background:#D3F2DD;color:#12633A;}.tanda.kuning{background:#FCEBCF;color:#9A5B00;}.tanda.abu{background:#EEF2FB;color:#6B7280;}.tanda.teal{background:#D4F5EE;color:#0A7A61;}
    .sel-tanda{display:inline-block;font-size:11px;font-weight:700;padding:3px 9px;border-radius:999px;line-height:1.3;margin-bottom:6px;}
    .sel-baru{background:#FBD5D5;color:#8A1C1C;}
    .sel-dihubungi{background:#FFF0C2;color:#7A5200;}
    .sel-interview{background:#D3F2DD;color:#12633A;}
    .sel-off-ok{background:#D3F2DD;color:#12633A;}
    .sel-off-tunggu{background:#FBD5D5;color:#8A1C1C;}
    .sel-form{display:flex;flex-wrap:wrap;gap:6px;align-items:center;margin-top:4px;}
    .sel-form select,.sel-form input[type=text]{font-size:11.5px;padding:5px 7px;border-radius:8px;border:1px solid #D5DCEA;width:100%;max-width:100%;}
    .sel-form .btn{font-size:12px;padding:6px 12px;}
    tr:has(.sel-baru) .adm-no{box-shadow:inset 4px 0 0 #E05252;}
    tr:has(.sel-dihubungi) .adm-no{box-shadow:inset 4px 0 0 #E0A020;}
    tr:has(.sel-interview) .adm-no{box-shadow:inset 4px 0 0 #22A05B;}
    details.lipat{background:#fff;border:1px solid #E5E9F5;border-radius:14px;margin-bottom:16px;}
    details.lipat summary{list-style:none;cursor:pointer;padding:14px 18px;font-weight:600;color:#0F2D8A;font-size:15px;display:flex;justify-content:space-between;align-items:center;}
    details.lipat summary::-webkit-details-marker{display:none;}
    details.lipat summary::after{content:'+';font-size:20px;color:#93AEE0;}
    details.lipat[open] summary::after{content:'\2212';}
    details.lipat .isi{padding:0 18px 18px;}
    .tersembunyi{display:none !important;}
    .h1-angkatan{font-family:'DM Sans',sans-serif;font-size:13px;font-weight:700;color:#fff;background:#0F2D8A;padding:3px 11px;border-radius:999px;vertical-align:middle;margin-left:6px;}
    .ket-angkatan{background:#F7F9FF;border:1px solid #DCE5FA;border-radius:12px;padding:11px 14px;font-size:13px;color:#33415C;margin:-4px 0 16px;line-height:1.55;}
    .tanda.arsip{background:#EEF2FB;color:#33415C;border:1px dashed #B8C4DE;}
    .tanda.tes{background:#E3ECFF;color:#1848CC;}
    .tanda.tanpa-tes{background:#FFF4E0;color:#8A5300;}
    tr.baris-arsip td{background:#FBFCFE;}
    .saring .pemisah{width:1px;background:#D5DCEA;margin:2px 4px;}
    </style>
</head>
<body>
<?php $navAktif = 'talent'; require __DIR__ . '/../includes/admin-nav.php'; ?>
<?php
$regOpen = app_setting($pdo, 'talent_reg_open', '1') === '1';
$sheetsUrl = app_setting($pdo, 'sheets_url', '');
$terverifikasi = count($talents) - $pendingCount;
$tesBelum = 0; try { $tesBelum = (int) $pdo->query("SELECT COUNT(*) FROM tes_hasil h JOIN talents t ON t.id = h.talent_id WHERE h.status = 'selesai' AND " . angkatan_sql($angkatan, 't.created_at'))->fetchColumn(); } catch (Throwable $eTes) {}
$odBelum = 0; try { $odBelum = (int) $pdo->query("SELECT COUNT(*) FROM orders WHERE status = 'awaiting_payment'")->fetchColumn(); } catch (Throwable $eOd) {}
/* Order yang sudah lewat dua jam tapi belum ditandai lunas. Ini yang dulu
   diam-diam hangus setelah 24 jam tanpa ada yang menyadarinya. */
$odGantung = !admin_adalah_hrd() ? order_menggantung($pdo, 2) : [];
$pnMenunggu = saldo_menunggu_jumlah($pdo);
$seleksiHitung = ['baru' => 0, 'dihubungi' => 0, 'interview' => 0];
foreach ($talents as $tt) { $skk = $tt['screening_status'] ?? 'baru'; if (isset($seleksiHitung[$skk])) { $seleksiHitung[$skk]++; } }
?>
<div class="wrap">
    <div class="kepala">
        <div>
            <h1>Talent <span class="h1-angkatan"><?= e(ANGKATAN_LABEL[$angkatan]) ?></span></h1>
            <div class="kecil"><?= count($talents) ?> terdaftar · <?= $terverifikasi ?> terverifikasi · <?= $pendingCount ?> menunggu · <?= $customerCount ?> customer<?php if ($loginSebelumnya): ?> · login sebelumnya <?= date('d M H:i', strtotime($loginSebelumnya['created_at'])) ?> dari IP <?= e($loginSebelumnya['ip']) ?><?php endif; ?></div>
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
            <?php if ($sheetsUrl): ?><a href="<?= e($sheetsUrl) ?>" target="_blank" rel="noopener" class="btn btn-outline" style="font-size:13px;padding:8px 14px">Buka Google Sheets</a><?php endif; ?>
            <?php if (!admin_adalah_hrd()): ?><form method="post" style="display:inline-block" onsubmit="return confirm(<?= $regOpen ? "'Tutup pendaftaran talent? Pendaftaran customer tetap jalan.'" : "'Buka lagi pendaftaran talent?'" ?>)">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="toggle_reg_talent">
                <button type="submit" class="btn <?= $regOpen ? 'btn-outline' : 'btn-primary' ?>" style="font-size:13px;padding:8px 14px;<?= $regOpen ? 'border-color:#B3261E;color:#B3261E' : '' ?>">
                    <?= $regOpen ? 'Tutup pendaftaran talent' : 'Buka pendaftaran talent' ?>
                </button>
            </form><?php endif; ?>
        </div>
    </div>

    <?= angkatan_pilihan_html($angkatan, 'index.php', 'index.php?angkatan=lama', $jumlahAngkatan['baru'], $jumlahAngkatan['lama'], 'talent') ?>
    <?php if ($angkatan === 'lama'): ?>
        <div class="ket-angkatan">
            Ini database lama: semua yang mendaftar sebelum <?= e(ANGKATAN_BATCH2_TANGGAL) ?>.
            <?= (int) $hitungArsip['dipakai'] ?> masih dipakai (kebanyakan talent yang sudah disetujui),
            <?= (int) $hitungArsip['arsip-tes'] ?> diarsip dan sudah ikut tes,
            <?= (int) $hitungArsip['arsip-tanpa'] ?> diarsip dan belum pernah ikut tes.
            Arsip tidak menghapus apa pun. Tombol Keluarkan dari arsip ada di kolom Aksi.
        </div>
    <?php endif; ?>

    <?php if ($odGantung): ?>
        <div class="peringatan-gantung">
            <b><?= count($odGantung) ?> order sudah lebih dari 2 jam belum ditandai lunas.</b>
            Kalau tidak ditindak, ordernya hangus sendiri 24 jam setelah dibuat dan talentnya tidak pernah tahu ada yang memesan.
            <div class="gantung-daftar">
                <?php foreach (array_slice($odGantung, 0, 6) as $og): $sisa = order_sisa_jam($og); ?>
                    <div>
                        <a href="order.php?saring=belum">#<?= (int) $og['id'] ?></a>
                        <?= e((string) $og['customer_name']) ?> ke <?= e((string) $og['talent_name']) ?>,
                        <?= e(format_rupiah((int) $og['total_price'])) ?>,
                        dibuat <?= e(date('j M H:i', strtotime((string) $og['created_at']))) ?>,
                        <?= $sisa > 0 ? 'hangus ' . $sisa . ' jam lagi' : 'sudah lewat batas' ?>
                    </div>
                <?php endforeach; ?>
                <?php if (count($odGantung) > 6): ?><div>dan <?= count($odGantung) - 6 ?> lagi di halaman Order.</div><?php endif; ?>
            </div>
        </div>
    <?php endif; ?>

    <div class="angka">
        <?php if (!admin_adalah_hrd()): ?>
        <a href="order.php" class="<?= $odBelum ? 'oranye' : '' ?>"><b><?= $odBelum ?></b><span>Order menunggu pembayaran</span></a>
        <?php if (admin_boleh_uang()): ?>
            <a href="penarikan.php" class="<?= $pnMenunggu ? 'oranye' : '' ?>"><b><?= $pnMenunggu ?></b><span>Penarikan menunggu konfirmasi</span></a>
        <?php endif; ?>
        <?php endif; ?>
        <a href="<?= e(angkatan_url('tes-hasil.php', $angkatan, ['saring' => 'belum'])) ?>" class="<?= $tesBelum ? 'oranye' : '' ?>"><b><?= $tesBelum ?></b><span>Tes <?= e(ANGKATAN_LABEL[$angkatan]) ?> menunggu penilaian esai</span></a>
        <div><b><?= $seleksiHitung['baru'] ?></b><span>Talent belum dihubungi</span></div>
        <div><b><?= $seleksiHitung['interview'] ?></b><span>Sudah diinterview</span></div>
    </div>


        <?php if ($flash): ?>
            <div class="alert alert-<?= e($flash['type']) ?>" style="padding:12px 16px;border-radius:12px;margin-bottom:14px;font-size:14px"><div><?= e($flash['message']) ?></div></div>
        <?php endif; ?>

        <div class="alat" id="daftar-talent">
            <div class="saring" id="saringTalent">
                <?php
                $chip = [
                    'semua'         => 'Semua (' . count($talents) . ')',
                    'menunggu'      => 'Menunggu verifikasi (' . $pendingCount . ')',
                    'terverifikasi' => 'Terverifikasi (' . $terverifikasi . ')',
                    'baru'          => 'Belum dihubungi (' . $seleksiHitung['baru'] . ')',
                    'dihubungi'     => 'Sudah dichat (' . $seleksiHitung['dihubungi'] . ')',
                    'interview'     => 'Sudah diinterview (' . $seleksiHitung['interview'] . ')',
                ];
                foreach ($chip as $kunci => $label): ?>
                    <a href="<?= e($urlTalent(['saring' => $kunci])) ?>"<?= $saringTalent === $kunci ? ' class="aktif" aria-current="true"' : '' ?>><?= e($label) ?></a>
                <?php endforeach; ?>
                <?php if ($angkatan === 'lama'): ?>
                    <span class="pemisah" aria-hidden="true"></span>
                    <?php foreach (['dipakai' => 'Masih dipakai', 'arsip-tes' => 'Arsip, sudah tes', 'arsip-tanpa' => 'Arsip, belum tes'] as $kunci => $label): ?>
                        <a href="<?= e($urlTalent(['saring' => $kunci])) ?>"<?= $saringTalent === $kunci ? ' class="aktif" aria-current="true"' : '' ?>><?= e($label) ?> (<?= (int) $hitungArsip[$kunci] ?>)</a>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
            <form method="get" action="index.php#daftar-talent" class="cari-form" role="search">
                <?php if ($angkatan === 'lama'): ?><input type="hidden" name="angkatan" value="lama"><?php endif; ?>
                <?php if ($saringTalent !== 'semua'): ?><input type="hidden" name="saring" value="<?= e($saringTalent) ?>"><?php endif; ?>
                <input type="search" name="cari" class="cari" id="cariTalent" value="<?= e($cariTalent) ?>" placeholder="Cari nama, email, nomor HP, atau kota">
                <button type="submit" class="btn btn-outline cari-tombol">Cari</button>
            </form>
        </div>

        <div class="kartu">
        <div class="admin-table-wrap">
            <table class="admin-table" id="tabelTalent">
                <thead>
                    <tr>
                        <th style="width:48px">No</th>
                        <th style="width:64px">Foto</th>
                        <th>Talent</th>
                        <th>Kontak</th>
                        <th>Minat / Kota</th>
                        <th>Status</th>
                        <th style="width:180px">Seleksi</th>
                        <th>Daftar</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (!$talents): ?>
                    <tr><td colspan="9" style="text-align:center;color:var(--text3);padding:32px;"><?= $angkatan === 'baru' ? 'Belum ada pendaftar ' . e(ANGKATAN_LABEL['baru']) . '.' : 'Belum ada talent yang daftar.' ?></td></tr>
                <?php elseif (!$talentHalaman): ?>
                    <tr><td colspan="9" style="text-align:center;color:var(--text3);padding:32px;">Tidak ada talent yang cocok. <a href="<?= e($urlTalent(['saring' => 'semua', 'cari' => ''])) ?>">Hapus saringan</a></td></tr>
                <?php endif; ?>
                <?php $no = $awalTalent; foreach ($talentHalaman as $t): $no++; $skData = $t['screening_status'] ?? 'baru'; $kelArsip = empty($t['arsip_pada']) ? 'dipakai' : ((int) $t['ada_tes'] ? 'arsip-tes' : 'arsip-tanpa'); ?>
                    <tr<?= $kelArsip !== 'dipakai' ? ' class="baris-arsip"' : '' ?> data-arsip="<?= e($kelArsip) ?>" data-verif="<?= $t['is_approved'] ? 'terverifikasi' : 'menunggu' ?>" data-seleksi="<?= e(in_array($skData, ['baru','dihubungi','interview'], true) ? $skData : 'baru') ?>" data-teks="<?= e(mb_strtolower($t['name'] . ' ' . $t['email'] . ' ' . $t['phone'] . ' ' . $t['city'])) ?>">
                        <td class="adm-no" style="color:var(--text3);font-variant-numeric:tabular-nums"><?= (int) $no ?></td>
                            <td><?php if (!empty($t['photo_path'])): ?><a href="../<?= e($t['photo_path']) ?>" target="_blank" rel="noopener" title="Lihat foto ukuran penuh"><?= foto_admin_img((string) $t['photo_path'], 'Foto ' . (string) $t['name'], 52, '../', 'object-fit:cover;border-radius:10px;display:block') ?></a><?php else: ?><span style="width:52px;height:52px;border-radius:10px;display:flex;align-items:center;justify-content:center;font-weight:600;font-size:14px;color:#fff;background:<?= e(avatar_color($t['email'])) ?>"><?= e(initials($t['name'])) ?></span><?php endif; ?></td>
                            <td><strong><?= e($t['name']) ?></strong> <span style="color:var(--text3)">(<?= (int) $t['age'] ?> th)</span></td>
                        <td><?= e($t['email']) ?><br><span style="color:var(--text3)"><?= e($t['phone']) ?></span></td>
                        <td><?= e(MINAT_LABELS[$t['minat']] ?? $t['minat']) ?><br><span style="color:var(--text3)"><?= e($t['city']) ?></span><?php if ($t['is_approved']): ?><br><small style="color:#1848CC;font-size:11px;line-height:1.4">Buka: <?= e(implode(', ', array_map(fn($c) => service_label($c, false), talent_services($t)))) ?></small><?php endif; ?></td>
                        <td>
                            <div style="display:flex;flex-direction:column;gap:5px;align-items:flex-start">
                            <?php if ($t['is_approved']): ?>
                                <span class="tanda hijau">Disetujui</span>
                            <?php else: ?>
                                <span class="tanda kuning">Menunggu</span>
                            <?php endif; ?>
                            <span class="tanda <?= $t['is_active'] ? 'teal' : 'abu' ?>"><?= $t['is_active'] ? 'Online' : 'Offline' ?></span>
                            <?php if (offline_aktif($t)): ?><span class="tanda" style="background:#1E4BD0;color:#fff">Rental pacar</span><?php endif; ?>
                            <span class="tanda <?= (int) $t['ada_tes'] ? 'tes' : 'tanpa-tes' ?>"><?= (int) $t['ada_tes'] ? 'Sudah tes' : 'Belum tes' ?></span>
                            <?php if (!empty($t['arsip_pada'])): ?><span class="tanda arsip" title="<?= e((string) ($t['arsip_alasan'] ?? '')) ?>">Arsip</span><?php endif; ?>
                            </div>
                        </td>
                        <?php
                            $sk = $t['screening_status'] ?? 'baru';
                            $skLabel = ['baru' => 'Belum dihubungi', 'dihubungi' => 'Sudah dichat, belum respon', 'interview' => 'Sudah diinterview'];
                            if (!isset($skLabel[$sk])) { $sk = 'baru'; }
                        ?>
                        <td class="sel-kolom">
                            <span class="sel-tanda sel-<?= e($sk) ?>"><?= e($skLabel[$sk]) ?></span>
                            <form method="post" class="sel-form">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="set_screening">
                                <input type="hidden" name="talent_id" value="<?= (int) $t['id'] ?>">
                                <select name="screening_status" onchange="this.form.submit()">
                                    <option value="baru"<?= $sk === 'baru' ? ' selected' : '' ?>>Belum dihubungi</option>
                                    <option value="dihubungi"<?= $sk === 'dihubungi' ? ' selected' : '' ?>>Sudah dichat, belum respon</option>
                                    <option value="interview"<?= $sk === 'interview' ? ' selected' : '' ?>>Sudah diinterview</option>
                                </select>
                                <input type="text" name="screening_note" value="<?= e($t['screening_note'] ?? '') ?>" placeholder="Catatan singkat" maxlength="500">
                                <button type="submit" class="btn btn-outline">Simpan</button>
                            </form>
                            <?php $offKode = offline_status($t)['kode']; ?>
                            <?php if (in_array($offKode, ['aktif', 'jeda', 'dicabut'], true)): ?>
                                <div class="sel-form">
                                    <span class="sel-tanda <?= $offKode === 'dicabut' ? 'sel-off-tunggu' : 'sel-off-ok' ?>"><?= $offKode === 'aktif' ? 'Rental pacar aktif' : ($offKode === 'jeda' ? 'Rental pacar dijeda' : 'Rental pacar dicabut') ?></span>
                                    <a class="btn btn-outline" href="talent-aktif.php?cari=<?= e(rawurlencode((string) $t['email'])) ?>">Atur di Talent Aktif</a>
                                </div>
                            <?php endif; ?>
                        </td>
                        <td><?= date('d M Y', strtotime($t['created_at'])) ?></td>
                        <td>
                            <div class="admin-actions">
                                <?php if (!$t['is_approved']): ?>
                                    <form method="post" onsubmit="return true;">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="talent_id" value="<?= (int) $t['id'] ?>">
                                        <input type="hidden" name="action" value="approve">
                                        <button type="submit" class="btn btn-primary">Setujui</button>
                                    </form>
                                <?php else: ?>
                                    <form method="post">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="talent_id" value="<?= (int) $t['id'] ?>">
                                        <input type="hidden" name="action" value="reject">
                                        <button type="submit" class="btn btn-outline">Cabut</button>
                                    </form>
                                <?php endif; ?>
                                <?php if (!empty($t['arsip_pada'])): ?>
                                    <form method="post" onsubmit="return confirm('Keluarkan <?= e(addslashes((string) $t['name'])) ?> dari arsip?');">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="talent_id" value="<?= (int) $t['id'] ?>">
                                        <input type="hidden" name="action" value="pulihkan_arsip">
                                        <button type="submit" class="btn btn-outline" style="color:#0F2D8A;border-color:#B8C4DE">Keluarkan dari arsip</button>
                                    </form>
                                <?php endif; ?>
                                <?php if (!admin_adalah_hrd()): ?>
                                <form method="post" onsubmit="return confirm('Yakin hapus akun talent ini? Tindakan tidak bisa dibatalkan.');">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="talent_id" value="<?= (int) $t['id'] ?>">
                                    <input type="hidden" name="action" value="delete">
                                    <button type="submit" class="btn btn-danger">Hapus</button>
                                </form>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        </div>
        <div class="halaman-talent" id="ketTalent">
            <span class="kecil">
                <?php if ($talentCocok): ?>Menampilkan <?= $awalTalent + 1 ?>–<?= $awalTalent + count($talentHalaman) ?> dari <?= count($talentCocok) ?> talent<?= count($talentCocok) !== count($talents) ? ' (disaring dari ' . count($talents) . ')' : '' ?>.<?php endif; ?>
            </span>
            <?php if ($jumlahHalTalent > 1): ?>
            <nav class="hal-nav" aria-label="Halaman daftar talent">
                <?php if ($halTalent > 1): ?><a href="<?= e($urlTalent(['hal' => $halTalent - 1])) ?>" rel="prev">‹ Sebelumnya</a><?php endif; ?>
                <?php
                $halTampil = array_unique(array_filter([1, $halTalent - 2, $halTalent - 1, $halTalent, $halTalent + 1, $halTalent + 2, $jumlahHalTalent], static fn ($h) => $h >= 1 && $h <= $jumlahHalTalent));
                sort($halTampil);
                $halSebelum = 0;
                foreach ($halTampil as $h):
                    if ($h - $halSebelum > 1): ?><span class="hal-jeda">…</span><?php endif;
                    $halSebelum = $h; ?>
                    <?php if ($h === $halTalent): ?><span class="hal-ini" aria-current="page"><?= $h ?></span><?php else: ?><a href="<?= e($urlTalent(['hal' => $h])) ?>"><?= $h ?></a><?php endif; ?>
                <?php endforeach; ?>
                <?php if ($halTalent < $jumlahHalTalent): ?><a href="<?= e($urlTalent(['hal' => $halTalent + 1])) ?>" rel="next">Berikutnya ›</a><?php endif; ?>
            </nav>
            <?php endif; ?>
        </div>

<details class="lipat"<?= $resetRequests ? ' open' : '' ?>>
    <summary>Permintaan reset password<?= $resetRequests ? ' (' . count($resetRequests) . ' menunggu)' : '' ?></summary>
    <div class="isi">
        <p style="margin:0 0 12px;color:#6B7280;font-size:13.5px">Cocokkan kode di bawah dengan kode yang dikirim pengguna lewat WhatsApp sebelum menekan Reset. Untuk talent yang emailnya bermasalah, pakai Reset sandi darurat di menu Lainnya.</p>
        <div class="admin-table-wrap" style="max-height:none">
            <table class="admin-table">
                <thead>
                    <tr>
                        <th style="width:110px">Kode</th>
                        <th>Email</th>
                        <th style="width:110px">Tipe</th>
                        <th style="width:150px">Diminta</th>
                        <th style="width:130px">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$resetRequests): ?>
                        <tr><td colspan="5" style="text-align:center;color:var(--text3);padding:28px;">Tidak ada permintaan reset yang menunggu.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($resetRequests as $rq): ?>
                        <tr>
                            <td><strong style="letter-spacing:1px"><?= e($rq['code']) ?></strong></td>
                            <td><?= e($rq['email']) ?></td>
                            <td><?= $rq['role'] === 'talent' ? 'Talent' : 'Customer' ?></td>
                            <td><?= e(date('d M Y H:i', strtotime($rq['created_at']))) ?></td>
                            <td>
                                <form method="post" onsubmit="return confirm('Reset password akun ini? Password lama tidak bisa dipakai lagi.');">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="reset_password">
                                    <input type="hidden" name="reset_id" value="<?= (int) $rq['id'] ?>">
                                    <button type="submit" class="btn btn-primary">Reset</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</details>

<details class="lipat" id="customer"<?= $customerSemua ? ' open' : '' ?>>
    <summary>Customer terdaftar (<?= (int) $customerCount ?>)</summary>
    <div class="isi">
        <p style="margin:0 0 12px;color:#6B7280;font-size:13.5px">Data hanya bisa dilihat. Jumlah order menghitung semua status, termasuk yang tidak dibayar.<?php if (!$customerSemua && $customerCount > count($customers)): ?> Yang tampil <?= count($customers) ?> customer terbaru. <a href="?<?= e(http_build_query(array_merge($_GET, ['pelanggan' => 'semua']))) ?>#customer">Tampilkan semua <?= (int) $customerCount ?></a><?php endif; ?></p>
        <div class="admin-table-wrap" style="max-height:60vh">
            <table class="admin-table">
                <thead>
                    <tr>
                        <th style="width:48px">No</th>
                        <th>Nama</th>
                        <th>Email</th>
                        <th>WhatsApp</th>
                        <th>Bergabung</th>
                        <th style="width:90px">Order</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$customers): ?>
                        <tr><td colspan="6" style="text-align:center;color:var(--text3);padding:32px;">Belum ada customer yang daftar.</td></tr>
                    <?php endif; ?>
                    <?php $cno = 0; foreach ($customers as $c): $cno++; ?>
                        <tr>
                            <td style="color:var(--text3);font-variant-numeric:tabular-nums"><?= (int) $cno ?></td>
                            <td><strong><?= e($c['name']) ?></strong><?php if ((int) ($c['tamu'] ?? 0) === 1): ?> <span style="font-size:11px;font-weight:700;color:#F5A524;border:1px solid rgba(245,165,36,.5);border-radius:999px;padding:1px 7px;vertical-align:middle">TAMU</span><?php endif; ?></td>
                            <?php /* Email bayangan tamu tidak enak dibaca dan tidak ada gunanya
                                     ditampilkan, jadi yang muncul tanda hubung. */ ?>
                            <td><?= str_ends_with((string) $c['email'], '@tamu.temanceritaa.com') ? '-' : e($c['email']) ?></td>
                            <td><?= e($c['phone']) ?></td>
                            <td><?= e(date('d M Y', strtotime($c['created_at']))) ?></td>
                            <td><?= $c['order_count'] === null ? '-' : (int) $c['order_count'] ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</details>
</div>
<script>
/* Tombol silang di kotak cari langsung menghapus pencarian. */
(function () {
    var cari = document.getElementById('cariTalent');
    if (cari) {
        cari.addEventListener('search', function () { if (cari.value === '') { cari.form.submit(); } });
    }
})();
</script>
</body>
</html>
