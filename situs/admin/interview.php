<?php
/**
 * Admin > Jadwal Interview.
 *
 * HRD membuat slot kosong (tanggal, jam mulai sampai jam selesai, durasi per
 * slot). Talent Batch 2 yang lolos tes memilih sendiri slotnya di website.
 * Dari sini HRD melihat siapa di jam berapa, membuka chat atau video call
 * WhatsApp, menandai selesai atau tidak hadir, lalu memutuskan hasil akhir:
 * setujui jadi talent, atau belum lolos wawancara.
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin.php';
require_once __DIR__ . '/../includes/mailer.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/rekrut.php';
require_once __DIR__ . '/../includes/foto.php';

$pdo = temancerita_db();
require_admin_login();

$lihat = (string) ($_GET['lihat'] ?? 'depan');
if (!in_array($lihat, ['depan', 'lewat'], true)) {
    $lihat = 'depan';
}
$kembali = 'interview.php' . ($lihat === 'lewat' ? '?lihat=lewat' : '');

/**
 * Mengirim email penerimaan dan mengembalikan satu kalimat untuk flash.
 *
 * Kalimatnya dibuat eksplisit karena kegagalan kirim email tidak boleh
 * diam-diam: HRD harus tahu kalau talent ini belum tahu dia diterima, supaya
 * bisa mengabari lewat WhatsApp.
 */
function kabari_diterima(PDO $pdo, int $talentId): string
{
    $st = $pdo->prepare('SELECT id, name, email FROM talents WHERE id = ?');
    $st->execute([$talentId]);
    $t = $st->fetch();
    if (!$t || trim((string) $t['email']) === '') {
        return 'Email penerimaan tidak dikirim karena alamat emailnya kosong.';
    }
    if (rekrut_sudah_dikabari_diterima($pdo, (string) $t['email'])) {
        return 'Email penerimaan tidak dikirim lagi karena sudah pernah terkirim ke alamat ini.';
    }
    $h = rekrut_kirim_diterima($pdo, $t);
    if (!empty($h['ok'])) {
        return 'Email penerimaan sudah terkirim beserta link grup WhatsApp talent.';
    }
    if (!empty($h['antre'])) {
        return 'Email penerimaannya belum bisa dikirim sekarang dan sudah masuk antrean.';
    }
    return 'Email penerimaannya GAGAL terkirim (' . (string) ($h['error'] ?? 'sebab tidak diketahui')
        . '). Ini tidak terkirim sendiri, kabari dia lewat WhatsApp.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $aksi = (string) ($_POST['aksi'] ?? '');
    $slotId = (int) ($_POST['slot'] ?? 0);
    $oleh = admin_nama_aktif();
    if ($aksi === 'buat') {
        $h = rekrut_buat_slot($pdo, (string) ($_POST['tanggal'] ?? ''), (string) ($_POST['jam_mulai'] ?? ''), (string) ($_POST['jam_selesai'] ?? ''), (int) ($_POST['durasi'] ?? REKRUT_DURASI_DEFAULT), $oleh);
        if ($h['ok']) {
            flash_set('success', $h['dibuat'] . ' slot dibuat' . ($h['dilewati'] ? ', ' . $h['dilewati'] . ' dilewati karena jamnya sudah ada' : '') . '.');
        } else {
            flash_set('error', (string) $h['error']);
        }
    } elseif ($aksi === 'hapus') {
        rekrut_hapus_slot($pdo, $slotId)
            ? flash_set('success', 'Slot kosong dihapus.')
            : flash_set('error', 'Slot itu sudah dipilih talent, jadi tidak bisa dihapus. Lepaskan dulu kalau memang perlu.');
    } elseif (in_array($aksi, ['selesai', 'tidak_hadir', 'dipesan', 'lepas'], true)) {
        rekrut_tandai_slot($pdo, $slotId, $aksi)
            ? flash_set('success', ['selesai' => 'Ditandai sudah interview.', 'tidak_hadir' => 'Ditandai tidak hadir.', 'dipesan' => 'Status dikembalikan ke terjadwal.', 'lepas' => 'Talent dilepas dari slot ini. Dia bisa memilih jadwal lain di website.'][$aksi])
            : flash_set('error', 'Slot tidak ditemukan atau belum ada talentnya.');
        security_log($pdo, 'interview', 'slot #' . $slotId, $aksi . ' oleh ' . $oleh);
    } elseif ($aksi === 'kabari_massal') {
        /* Yang sudah disetujui sebelum email penerimaan ada belum pernah
           dikabari. Tombol ini menyusulkan ke mereka. Yang sudah pernah
           terkirim dilewati, jadi aman diklik berkali-kali. */
        set_time_limit(300);
        $daftar = $pdo->query("SELECT DISTINCT t.id, t.name, t.email
                                 FROM interview_slot s JOIN talents t ON t.id = s.talent_id
                                WHERE s.status = 'selesai' AND t.is_approved = 1 AND t.email <> ''
                                ORDER BY t.id")->fetchAll();
        $kirim = 0; $lewat = 0; $gagal = 0;
        foreach ($daftar as $t) {
            if (rekrut_sudah_dikabari_diterima($pdo, (string) $t['email'])) { $lewat++; continue; }
            $h = rekrut_kirim_diterima($pdo, $t);
            if (!empty($h['ok'])) { $kirim++; } else { $gagal++; }
            usleep(800000);
        }
        security_log($pdo, 'interview', 'email diterima massal', "terkirim $kirim, dilewati $lewat, gagal $gagal oleh " . $oleh);
        flash_set($gagal === 0 ? 'success' : 'error',
            "Email diterima: $kirim terkirim, $lewat dilewati (sudah pernah dikirim), $gagal gagal.");
    } elseif ($aksi === 'kabari_satu') {
        $st = $pdo->prepare('SELECT t.id, t.name, t.email FROM interview_slot s JOIN talents t ON t.id = s.talent_id WHERE s.id = ?');
        $st->execute([$slotId]);
        $t = $st->fetch();
        if (!$t) {
            flash_set('error', 'Slot atau talent tidak ditemukan.');
        } else {
            $h = rekrut_kirim_diterima($pdo, $t);
            security_log($pdo, 'interview', 'talent #' . (int) $t['id'], 'email diterima dikirim ulang oleh ' . $oleh);
            flash_set(!empty($h['ok']) ? 'success' : 'error', !empty($h['ok'])
                ? 'Email penerimaan terkirim ke ' . $t['email'] . '.'
                : 'Email penerimaan gagal terkirim (' . (string) ($h['error'] ?? 'sebab tidak diketahui') . '). Kabari lewat WhatsApp.');
        }
    } elseif (in_array($aksi, ['setujui', 'pemilik_setujui', 'pemilik_kembalikan', 'ucapan'], true)) {
        /* 26 Nov 2026: kelulusan dua langkah. HRD menekan "Ajukan lolos", tapi
           kandidat BELUM lolos sampai pemilik menyetujui. Baru setelah pemilik
           setuju, talent tampil di website dan email penerimaan dikirim. Sesudah
           itu HRD mengirim ucapan selamat lewat WhatsApp beserta link Panduan
           Talent. Pemilik yang menekan Setujui langsung dianggap sudah
           menyetujui. Aksi "tolak" (belum lolos) tetap ditangani cabang lama. */
        $st = $pdo->prepare('SELECT s.id, s.talent_id, s.usul_lolos_pada, s.disetujui_pemilik_pada, t.name, t.phone, t.is_approved, t.tolak_pada
                               FROM interview_slot s JOIN talents t ON t.id = s.talent_id WHERE s.id = ?');
        $st->execute([$slotId]);
        $baris = $st->fetch(PDO::FETCH_ASSOC) ?: [];
        $tid = (int) ($baris['talent_id'] ?? 0);
        $pemilik = admin_adalah_pemilik();
        $namaKandidat = (string) ($baris['name'] ?? '');
        if ($tid <= 0) {
            flash_set('error', 'Slot atau talent tidak ditemukan.');
        } elseif ($aksi === 'ucapan') {
            if ((int) $baris['is_approved'] !== 1) {
/* 30 Nov 2026: talent yang lolos sebelum alur persetujuan pemilik (sebelum 23 Nov)
   juga boleh dikirimi ucapan dan Panduan Talent, atas permintaan pemilik. */
                /* 27 Nov 2026: talent yang diloloskan sebelum alur persetujuan pemilik
                   (sebelum 23 Nov) tidak ikut skema ucapan ini. */
                flash_set('error', 'Ucapan selamat hanya untuk kandidat yang sudah lolos.');
            } else {
                $waUcapan = iv_wa((string) $baris['phone']);
                if ($waUcapan === '') {
                    flash_set('error', 'Nomor WhatsApp ' . $namaKandidat . ' tidak valid. Kirim ucapan dan link panduannya secara manual.');
                } else {
                    $pdo->prepare('UPDATE interview_slot SET ucapan_dikirim_pada = NOW(), ucapan_dikirim_oleh = ? WHERE id = ?')->execute([mb_substr($oleh, 0, 60), $slotId]);
                    security_log($pdo, 'interview', 'talent #' . $tid, 'ucapan selamat dan panduan dikirim oleh ' . $oleh);
                    $linkPanduan = rtrim(defined('APP_URL') ? (string) APP_URL : 'https://temanceritaa.com', '/') . '/panduan-talent.php';
                    $teksUcapan = 'Halo ' . $namaKandidat . "! 🎉\n\n"
                        . "Selamat, kamu resmi lolos seleksi dan sekarang jadi bagian dari Talent TemanCerita.\n\n"
                        . "Sebelum mulai menerima order, baca dulu Panduan Talent di link ini (masuk pakai akun talent kamu):\n"
                        . $linkPanduan . "\n\n"
                        . "Lengkapi foto, layanan, tarif, dan rekening di dashboard, lalu pilih status Online kalau sudah siap menerima order. "
                        . "Kalau ada pertanyaan, hubungi admin di WhatsApp 0877-9834-4147.\n\n"
                        . "Selamat bergabung! 💙";
                    redirect($waUcapan . '?text=' . rawurlencode($teksUcapan));
                }
            }
        } elseif ((int) $baris['is_approved'] === 1) {
            flash_set('error', $namaKandidat . ' sudah disetujui sebelumnya.');
        } elseif (!empty($baris['tolak_pada'])) {
            flash_set('error', $namaKandidat . ' sudah dinyatakan belum lolos.');
        } elseif ($aksi === 'pemilik_kembalikan') {
            if (!$pemilik) {
                flash_set('error', 'Hanya pemilik yang bisa mengembalikan usulan.');
            } else {
                $pdo->prepare('UPDATE interview_slot SET usul_lolos_pada = NULL, usul_lolos_oleh = NULL WHERE id = ?')->execute([$slotId]);
                security_log($pdo, 'interview', 'talent #' . $tid, 'usulan lolos dikembalikan ke HRD oleh ' . $oleh);
                flash_set('success', 'Usulan lolos ' . $namaKandidat . ' dikembalikan ke HRD. Statusnya kembali belum diputuskan.');
            }
        } elseif (!$pemilik) {
            /* HRD (dan peran lain selain pemilik) hanya bisa mengajukan. */
            if ($aksi !== 'setujui') {
                flash_set('error', 'Hanya pemilik yang bisa menyetujui kelulusan.');
            } elseif (!empty($baris['usul_lolos_pada'])) {
                flash_set('error', $namaKandidat . ' sudah diajukan dan sedang menunggu persetujuan pemilik.');
            } else {
                $pdo->prepare("UPDATE interview_slot SET usul_lolos_pada = NOW(), usul_lolos_oleh = ?, status = 'selesai' WHERE id = ?")->execute([mb_substr($oleh, 0, 60), $slotId]);
                security_log($pdo, 'interview', 'talent #' . $tid, 'diajukan lolos oleh ' . $oleh);
                flash_set('success', $namaKandidat . ' diajukan lolos. Statusnya BELUM lolos sampai pemilik menyetujui.');
            }
        } else {
            /* Pemilik: menyetujui usulan HRD, atau langsung menyetujui sendiri. */
            set_talent_approved($pdo, $tid, true);
            $pdo->prepare("UPDATE interview_slot SET status = 'selesai', disetujui_pemilik_pada = NOW(),
                                  usul_lolos_pada = COALESCE(usul_lolos_pada, NOW()), usul_lolos_oleh = COALESCE(usul_lolos_oleh, ?)
                            WHERE id = ?")->execute([mb_substr($oleh, 0, 60), $slotId]);
            security_log($pdo, 'interview', 'talent #' . $tid, 'kelulusan disetujui pemilik ' . $oleh);
            flash_set('success', $namaKandidat . ' disetujui jadi talent dan sekarang tampil di website. ' . kabari_diterima($pdo, $tid) . ' HRD tinggal mengirim ucapan selamat dan Panduan Talent lewat WhatsApp.');
        }
    } elseif (in_array($aksi, ['setujui', 'tolak'], true)) {
        $st = $pdo->prepare('SELECT talent_id FROM interview_slot WHERE id = ?');
        $st->execute([$slotId]);
        $tid = (int) $st->fetchColumn();
        if ($tid <= 0) {
            flash_set('error', 'Slot tidak ditemukan.');
        } elseif ($aksi === 'setujui') {
            set_talent_approved($pdo, $tid, true);
            $pdo->prepare("UPDATE interview_slot SET status = 'selesai' WHERE id = ?")->execute([$slotId]);
            security_log($pdo, 'interview', 'talent #' . $tid, 'disetujui setelah interview oleh ' . $oleh);
            /* Email penerimaan dikirim di sini, bukan waktu slot ditandai
               "sudah interview". Selesai interview belum berarti diterima:
               setelah itu HRD masih bisa menyatakan belum lolos. Tombol ini
               satu-satunya titik di mana keputusan "diterima" benar-benar
               diambil, dan dia memang cuma ada untuk slot yang sudah
               diinterview. */
            flash_set('success', 'Talent disetujui dan sekarang tampil di website. ' . kabari_diterima($pdo, $tid));
        } else {
            seleksi_tolak($pdo, $tid, 'wawancara', $oleh);
            $pdo->prepare("UPDATE interview_slot SET status = 'selesai' WHERE id = ? AND status = 'dipesan'")->execute([$slotId]);
            security_log($pdo, 'interview', 'talent #' . $tid, 'belum lolos wawancara oleh ' . $oleh);
            flash_set('success', 'Talent dinyatakan belum lolos wawancara. Pesannya tampil di dashboard dia.');
        }
    }
    redirect($kembali);
}

$flash = flash_get();
$sql = 'SELECT s.*, t.name, t.phone, t.email, t.city, t.age, t.photo_path, t.is_approved, t.tolak_pada, t.tolak_tahap
          FROM interview_slot s LEFT JOIN talents t ON t.id = s.talent_id
         WHERE ' . ($lihat === 'lewat'
            ? 's.mulai < DATE_SUB(NOW(), INTERVAL 1 HOUR) AND s.talent_id IS NOT NULL ORDER BY s.mulai DESC LIMIT 200'
            : 's.mulai >= DATE_SUB(NOW(), INTERVAL 1 HOUR) ORDER BY s.mulai ASC LIMIT 400');
$slot = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
$perHari = [];
foreach ($slot as $s) {
    $perHari[substr((string) $s['mulai'], 0, 10)][] = $s;
}
$ringkas = $pdo->query(
    "SELECT SUM(mulai >= NOW() AND talent_id IS NULL) AS kosong,
            SUM(mulai >= NOW() AND talent_id IS NOT NULL) AS terisi,
            SUM(DATE(mulai) = CURDATE() AND talent_id IS NOT NULL) AS hari_ini
       FROM interview_slot"
)->fetch(PDO::FETCH_ASSOC);

function iv_wa(string $hp): string
{
    $n = function_exists('normalize_id_phone') ? normalize_id_phone($hp) : preg_replace('/\D/', '', $hp);
    return $n ? 'https://wa.me/' . $n : '';
}

$navAktif = 'interview';
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Jadwal Interview | Admin TemanCerita</title>
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=DM+Serif+Display&display=swap" rel="stylesheet">
<style>
:root{--biru:#0F2D8A;--biru2:#4A7FD8;--garis:#E5E9F5;--teks:#1F2A44;--abu:#6B7A99;--latar:#F4F6FC;}
*{box-sizing:border-box;}
body{margin:0;background:var(--latar);color:var(--teks);font-family:'DM Sans',system-ui,sans-serif;}
.bungkus{max-width:1180px;margin:0 auto;padding:22px 20px 70px;}
h1{font-family:'DM Serif Display',serif;font-size:28px;color:var(--biru);margin:0 0 4px;font-weight:400;}
.sub{color:var(--abu);font-size:13.5px;margin:0 0 18px;line-height:1.6;}
.alert{padding:12px 16px;border-radius:10px;margin-bottom:16px;font-size:14px;}
.alert-success{background:#DCE8FF;color:#0F2D8A;}
.alert-error{background:#FBE0E5;color:#8A2038;}
.angka{display:grid;gap:12px;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));margin-bottom:16px;}
.angka div{background:#fff;border:1px solid var(--garis);border-radius:12px;padding:14px 16px;}
.angka b{display:block;font-size:24px;color:var(--biru);}
.angka span{font-size:12.5px;color:var(--abu);}
.buat{background:#fff;border:1px solid var(--garis);border-radius:14px;padding:16px;margin-bottom:18px;display:flex;gap:12px;flex-wrap:wrap;align-items:flex-end;}
.buat label{display:block;font-size:11.5px;color:var(--abu);font-weight:600;margin-bottom:4px;}
.buat input,.buat select{border:1px solid var(--garis);border-radius:8px;padding:8px 10px;font-family:inherit;font-size:14px;}
.tbl{border:1px solid var(--garis);background:#fff;color:var(--teks);border-radius:9px;padding:7px 12px;font-family:inherit;font-size:12.5px;font-weight:600;cursor:pointer;text-decoration:none;display:inline-flex;align-items:center;}
.tbl-utama{background:var(--biru);border-color:var(--biru);color:#fff;}
.susulan{display:flex;gap:14px;flex-wrap:wrap;align-items:center;justify-content:space-between;background:#FFF8E6;border:1px solid #E8C96A;border-radius:14px;padding:16px 18px;margin-bottom:18px;}
.susulan b{color:#6B4A05;}
.susulan form{margin:0;}
.kecil-susulan{font-size:12.5px;color:#6B5A2E;margin-top:5px;line-height:1.55;max-width:720px;}
.tbl-merah{background:#FBE0E5;border-color:#E9B7C1;color:#8A2038;}
.tab{display:flex;gap:8px;margin-bottom:14px;}
.tab a{text-decoration:none;color:#33415C;background:#fff;border:1px solid var(--garis);border-radius:999px;padding:8px 14px;font-size:13.5px;font-weight:600;}
.tab a.aktif{background:var(--biru);border-color:var(--biru);color:#fff;}
.hari{margin:22px 0 10px;font-weight:700;color:var(--biru);font-size:16px;}
.slot{background:#fff;border:1px solid var(--garis);border-radius:12px;padding:12px 14px;margin-bottom:8px;display:flex;gap:14px;align-items:center;flex-wrap:wrap;}
.slot.kosong{background:#FAFBFE;border-style:dashed;}
.jam{font-size:18px;font-weight:700;min-width:70px;font-variant-numeric:tabular-nums;}
.isi{flex:1;min-width:220px;font-size:13.5px;}
.isi small{display:block;color:var(--abu);}
.tanda{display:inline-block;padding:2px 9px;border-radius:999px;font-size:11px;font-weight:700;margin-left:6px;}
.t-isi{background:#DCE8FF;color:#1E4BD0;} .t-tunggu{background:#FFF1D6;color:#8A5A00;} .tbl-hijau{background:#1E7A4F;border-color:#1E7A4F;color:#fff;} .antre{background:#FFF8E6;border:1px solid #E8C96A;border-radius:14px;padding:14px 18px;margin-bottom:16px;font-size:14px;} .antre.hijau{background:#EAF6EF;border-color:#A6D9BC;} .antre-baris{display:flex;gap:12px;align-items:center;justify-content:space-between;flex-wrap:wrap;padding:10px 0 2px;border-top:1px solid rgba(0,0,0,.07);margin-top:10px;font-size:13.5px;}
/* 30 Nov 2026: foto kandidat di antrean persetujuan pemilik. Klik fotonya untuk ukuran penuh. */
.antre-orang{display:flex;gap:12px;align-items:center;min-width:0;}
.antre-foto{display:block;flex:0 0 auto;line-height:0;}
.antre-lewat summary{cursor:pointer;list-style:none;}
.antre-lewat summary::-webkit-details-marker{display:none;}
.antre-buka{display:inline-block;margin-left:6px;font-size:12.5px;font-weight:700;text-decoration:underline;}
.antre-lewat[open] .antre-buka{display:none;}
.antre-foto img{border-radius:14px;object-fit:cover;box-shadow:0 2px 8px rgba(15,45,138,.15);}
a.antre-foto:hover img{outline:2px solid #0F2D8A;outline-offset:2px;} .antre-baris small{display:block;color:var(--abu);} .antre-baris form{margin:0;} .t-sel{background:#EEF1F8;color:#33415C;} .t-th{background:#FBE0E5;color:#8A2038;}
.aksi{display:flex;gap:6px;flex-wrap:wrap;}
.aksi form{margin:0;}
.foto{width:42px;height:42px;border-radius:10px;object-fit:cover;background:#E8EDF9;}
.kosong-semua{background:#fff;border:1px dashed var(--garis);border-radius:14px;padding:36px;text-align:center;color:var(--abu);}
</style>
</head>
<body>
<?php require __DIR__ . '/../includes/admin-nav.php'; ?>
<div class="bungkus">
    <h1>Jadwal Interview</h1>
    <p class="sub">Buat slot kosong di sini. Talent Batch 2 yang lolos tes memilih sendiri jamnya di website, satu slot untuk satu orang.
        Interview lewat <b>video call WhatsApp</b> ke nomor talent. Talent bisa mengganti jadwal sampai <?= REKRUT_BATAS_UBAH_JAM ?> jam sebelum mulai.</p>

    <?php
    /* 26 Nov 2026: antrean kelulusan dua langkah. Ditaruh paling atas supaya
       tidak tertimbun di tab "Sudah lewat" setelah jam interviewnya lewat. */
    $antreLolos = [];
    $antreUcapan = [];
    try {
        $antreLolos = $pdo->query("SELECT s.id, s.usul_lolos_oleh, s.usul_lolos_pada, t.name, t.city, t.age, t.photo_path
                                     FROM interview_slot s JOIN talents t ON t.id = s.talent_id
                                    WHERE s.usul_lolos_pada IS NOT NULL AND t.is_approved = 0 AND t.tolak_pada IS NULL
                                    ORDER BY s.usul_lolos_pada")->fetchAll(PDO::FETCH_ASSOC);
        $antreUcapan = $pdo->query("SELECT s.id, s.disetujui_pemilik_pada, t.name, t.photo_path
                                      FROM interview_slot s JOIN talents t ON t.id = s.talent_id
                                     WHERE s.disetujui_pemilik_pada IS NOT NULL AND s.ucapan_dikirim_pada IS NULL AND t.is_approved = 1
                                     ORDER BY s.disetujui_pemilik_pada")->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
    }
    ?>
    <?php if ($antreLolos): ?>
        <div class="antre">
            <b><?= count($antreLolos) ?> kandidat diajukan lolos oleh HRD, <?= admin_adalah_pemilik() ? 'menunggu persetujuanmu' : 'menunggu persetujuan pemilik' ?>.</b>
            <?php foreach ($antreLolos as $a): ?>
                <div class="antre-baris">
                    <span class="antre-orang"><?php if (!empty($a['photo_path'])): ?><a class="antre-foto" href="../<?= e((string) $a['photo_path']) ?>" target="_blank" rel="noopener" title="Lihat foto ukuran penuh"><?= foto_talent(['name' => (string) $a['name'], 'photo_path' => (string) $a['photo_path']], 64, '../') ?></a><?php else: ?><span class="antre-foto"><?= foto_talent(['name' => (string) $a['name'], 'photo_path' => null], 64, '../') ?></span><?php endif; ?><span><b><?= e((string) $a['name']) ?></b><small><?= (int) $a['age'] ?> th · <?= e((string) $a['city']) ?> · diajukan <?= e((string) ($a['usul_lolos_oleh'] ?? '')) ?>, <?= e(date('j M H.i', strtotime((string) $a['usul_lolos_pada']))) ?></small></span></span>
                    <?php if (admin_adalah_pemilik()): ?>
                        <span class="aksi">
                            <form method="post" onsubmit="return confirm('Setujui <?= e(addslashes((string) $a['name'])) ?> jadi talent? Profilnya langsung tampil di website dan email penerimaan dikirim.');"><?= csrf_field() ?><input type="hidden" name="aksi" value="pemilik_setujui"><input type="hidden" name="slot" value="<?= (int) $a['id'] ?>"><button class="tbl tbl-hijau" type="submit">Setujui</button></form>
                            <?php /* 30 Nov 2026: pemilik memutuskan langsung, Setujui atau Tolak. Tolak = belum lolos wawancara. */ ?><form method="post" onsubmit="return confirm('Tolak <?= e(addslashes((string) $a['name'])) ?>? Dia dinyatakan belum lolos wawancara, dan pesannya tampil di dashboard dia.');"><?= csrf_field() ?><input type="hidden" name="aksi" value="tolak"><input type="hidden" name="slot" value="<?= (int) $a['id'] ?>"><button class="tbl tbl-merah" type="submit">Tolak</button></form>
                        </span>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    <?php
/* 30 Nov 2026: talent yang lolos sebelum alur persetujuan pemilik dan belum
   pernah dikirimi ucapan + Panduan Talent. Satu baris per talent (slot terakhirnya). */
$antreTerlewat = [];
try {
    $antreTerlewat = $pdo->query("SELECT s.id, s.mulai, t.name, t.photo_path
                                    FROM interview_slot s JOIN talents t ON t.id = s.talent_id
                                   WHERE t.is_approved = 1 AND s.disetujui_pemilik_pada IS NULL AND s.ucapan_dikirim_pada IS NULL
                                     AND s.id = (SELECT MAX(s2.id) FROM interview_slot s2 WHERE s2.talent_id = s.talent_id)
                                     AND NOT EXISTS (SELECT 1 FROM interview_slot s3 WHERE s3.talent_id = s.talent_id
                                                     AND (s3.ucapan_dikirim_pada IS NOT NULL OR s3.disetujui_pemilik_pada IS NOT NULL))
                                   ORDER BY s.mulai DESC")->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $antreTerlewat = [];
}
?>
<?php /* 30 Nov 2026: kirim ucapan + panduan itu tugas HRD, jadi kotak ini tampil di akun HRD (dan staf), bukan di akun pemilik. */ ?>
<?php if ($antreTerlewat && !admin_adalah_pemilik()): ?>
<details class="antre hijau antre-lewat">
<summary><b><?= count($antreTerlewat) ?> talent yang lolos sebelum alur persetujuan pemilik belum dikirimi ucapan selamat dan Panduan Talent.</b> <span class="antre-buka">Lihat daftar</span></summary>
<?php foreach ($antreTerlewat as $a): ?>
<div class="antre-baris">
<span class="antre-orang"><?php if (!empty($a['photo_path'])): ?><a class="antre-foto" href="../<?= e((string) $a['photo_path']) ?>" target="_blank" rel="noopener" title="Lihat foto ukuran penuh"><?= foto_talent(['name' => (string) $a['name'], 'photo_path' => (string) $a['photo_path']], 48, '../') ?></a><?php else: ?><span class="antre-foto"><?= foto_talent(['name' => (string) $a['name'], 'photo_path' => null], 48, '../') ?></span><?php endif; ?><span><b><?= e((string) $a['name']) ?></b><small><?= !empty($a['mulai']) ? 'interview ' . e(date('j M H.i', strtotime((string) $a['mulai']))) : 'sudah lolos' ?></small></span></span>
<form method="post" target="_blank" onsubmit="setTimeout(function () { location.reload(); }, 1500);"><?= csrf_field() ?><input type="hidden" name="aksi" value="ucapan"><input type="hidden" name="slot" value="<?= (int) $a['id'] ?>"><button class="tbl tbl-hijau" type="submit">Kirim ucapan selamat + panduan</button></form>
</div>
<?php endforeach; ?>
</details>
<?php endif; ?>
<?php if ($antreUcapan && !admin_adalah_pemilik()): ?>
        <div class="antre hijau">
            <b><?= count($antreUcapan) ?> talent sudah disetujui pemilik. Kirimi ucapan selamat dan link Panduan Talent lewat WhatsApp.</b>
            <?php foreach ($antreUcapan as $a): ?>
                <div class="antre-baris">
                    <span class="antre-orang"><?php if (!empty($a['photo_path'])): ?><a class="antre-foto" href="../<?= e((string) $a['photo_path']) ?>" target="_blank" rel="noopener" title="Lihat foto ukuran penuh"><?= foto_talent(['name' => (string) $a['name'], 'photo_path' => (string) $a['photo_path']], 48, '../') ?></a><?php else: ?><span class="antre-foto"><?= foto_talent(['name' => (string) $a['name'], 'photo_path' => null], 48, '../') ?></span><?php endif; ?><span><b><?= e((string) $a['name']) ?></b><small>disetujui <?= e(date('j M H.i', strtotime((string) $a['disetujui_pemilik_pada']))) ?></small></span></span>
                    <form method="post" target="_blank" onsubmit="setTimeout(function () { location.reload(); }, 1500);"><?= csrf_field() ?><input type="hidden" name="aksi" value="ucapan"><input type="hidden" name="slot" value="<?= (int) $a['id'] ?>"><button class="tbl tbl-hijau" type="submit">Kirim ucapan selamat + panduan</button></form>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    <?php if ($flash): ?><div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div><?php endif; ?>

    <div class="angka">
        <div><b><?= (int) ($ringkas['hari_ini'] ?? 0) ?></b><span>Interview hari ini</span></div>
        <div><b><?= (int) ($ringkas['terisi'] ?? 0) ?></b><span>Slot terisi ke depan</span></div>
        <div><b><?= (int) ($ringkas['kosong'] ?? 0) ?></b><span>Slot kosong ke depan</span></div>
    </div>

    <form class="buat" method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="aksi" value="buat">
        <div><label>Tanggal</label><input type="date" name="tanggal" required min="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d', strtotime('+1 day')) ?>"></div>
        <div><label>Jam mulai</label><input type="time" name="jam_mulai" required value="10:00"></div>
        <div><label>Jam selesai</label><input type="time" name="jam_selesai" required value="16:00"></div>
        <div><label>Per slot</label>
            <select name="durasi">
                <?php foreach ([15, 20, 30, 45, 60] as $d): ?><option value="<?= $d ?>"<?= $d === REKRUT_DURASI_DEFAULT ? ' selected' : '' ?>><?= $d ?> menit</option><?php endforeach; ?>
            </select></div>
        <button class="tbl tbl-utama" type="submit" style="padding:9px 16px;font-size:13.5px">Buat slot</button>
    </form>

    <nav class="tab">
        <a class="<?= $lihat === 'depan' ? 'aktif' : '' ?>" href="interview.php">Hari ini dan ke depan</a>
        <a class="<?= $lihat === 'lewat' ? 'aktif' : '' ?>" href="interview.php?lihat=lewat">Sudah lewat</a>
        <a href="tes-hasil.php?tes=b2&amp;tab=lolos">Talent yang lolos tes</a>
    </nav>

    <?php
    /* Susulan email penerimaan. Talent yang sudah disetujui sebelum email ini
       ada tidak pernah dikabari, dan tidak ada gunanya menyuruh HRD mengingat
       siapa saja. Jumlahnya dihitung di sini supaya panelnya hanya muncul
       kalau memang ada yang perlu disusulkan. */
    $belumDikabari = [];
    foreach ($pdo->query("SELECT DISTINCT t.email, t.name
                            FROM interview_slot s JOIN talents t ON t.id = s.talent_id
                           WHERE s.status = 'selesai' AND t.is_approved = 1 AND t.email <> ''
                           ORDER BY t.id") as $cal) {
        if (!rekrut_sudah_dikabari_diterima($pdo, (string) $cal['email'])) {
            $belumDikabari[] = (string) $cal['name'];
        }
    }
    ?>
    <?php if ($belumDikabari !== []): ?>
        <div class="susulan">
            <div>
                <b><?= count($belumDikabari) ?> talent sudah diterima tapi belum pernah dikabari lewat email.</b>
                <div class="kecil-susulan">
                    <?= e(implode(', ', array_slice($belumDikabari, 0, 8))) ?><?= count($belumDikabari) > 8 ? ', dan ' . (count($belumDikabari) - 8) . ' lainnya' : '' ?>.
                    Emailnya berisi kabar diterima dan link grup WhatsApp talent. Yang sudah pernah dikirim otomatis dilewati.
                </div>
            </div>
            <form method="post" onsubmit="return confirm('Kirim email penerimaan ke <?= count($belumDikabari) ?> talent? Jeda 0,8 detik per kiriman.');">
                <?= csrf_field() ?>
                <input type="hidden" name="aksi" value="kabari_massal">
                <button class="tbl tbl-utama" type="submit" style="padding:9px 16px;font-size:13.5px">Kirim email diterima</button>
            </form>
        </div>
    <?php endif; ?>

    <?php if (!$perHari): ?>
        <div class="kosong-semua"><?= $lihat === 'lewat' ? 'Belum ada interview yang sudah lewat.' : 'Belum ada slot. Buat slot di atas supaya talent yang lolos bisa memilih jadwal.' ?></div>
    <?php endif; ?>

    <?php foreach ($perHari as $tgl => $daftar): ?>
        <div class="hari"><?= e(preg_replace('/ · .*$/', '', rekrut_label_waktu($tgl . ' 00:00:00'))) ?></div>
        <?php foreach ($daftar as $s): $ada = !empty($s['talent_id']); $wa = $ada ? iv_wa((string) $s['phone']) : ''; ?>
            <div class="slot<?= $ada ? '' : ' kosong' ?>">
                <div class="jam"><?= e(date('H.i', strtotime((string) $s['mulai']))) ?></div>
                <?php if ($ada): ?>
                    <?php if (!empty($s['photo_path'])): ?><?= foto_admin_img((string) $s['photo_path'], 'Foto ' . (string) ($s['name'] ?? ''), 44, '/', '', 'foto') ?><?php endif; ?>
                    <div class="isi">
                        <b><?= e((string) $s['name']) ?></b>
                        <?php if ($s['status'] === 'selesai'): ?><span class="tanda t-sel">Sudah interview</span>
                        <?php elseif ($s['status'] === 'tidak_hadir'): ?><span class="tanda t-th">Tidak hadir</span>
                        <?php else: ?><span class="tanda t-isi">Terjadwal</span><?php endif; ?>
                        <?php if ((int) $s['is_approved'] === 1): ?><span class="tanda t-isi">Disetujui</span><?php endif; ?>
                        <?php if (!empty($s['tolak_pada']) && $s['tolak_tahap'] === 'wawancara'): ?><span class="tanda t-th">Belum lolos wawancara</span><?php endif; ?>
                        <small><?= (int) $s['age'] ?> th · <?= e((string) $s['city']) ?> · <?= e((string) $s['phone']) ?> · <?= (int) $s['durasi_menit'] ?> menit</small>
                    </div>
                    <div class="aksi">
                        <?php if ($wa !== ''): ?><a class="tbl tbl-utama" href="<?= e($wa) ?>" target="_blank" rel="noopener">Buka WhatsApp</a><?php endif; ?>
                        <?php if ($s['status'] === 'dipesan'): ?>
                            <form method="post"><?= csrf_field() ?><input type="hidden" name="aksi" value="selesai"><input type="hidden" name="slot" value="<?= (int) $s['id'] ?>"><button class="tbl" type="submit">Sudah interview</button></form>
                            <form method="post"><?= csrf_field() ?><input type="hidden" name="aksi" value="tidak_hadir"><input type="hidden" name="slot" value="<?= (int) $s['id'] ?>"><button class="tbl" type="submit">Tidak hadir</button></form>
                            <form method="post" onsubmit="return confirm('Lepaskan talent dari slot ini? Dia perlu memilih jadwal lagi.');"><?= csrf_field() ?><input type="hidden" name="aksi" value="lepas"><input type="hidden" name="slot" value="<?= (int) $s['id'] ?>"><button class="tbl" type="submit">Lepas</button></form>
                        <?php elseif ($s['status'] === 'tidak_hadir'): ?>
                            <form method="post" onsubmit="return confirm('Lepaskan supaya dia bisa memilih jadwal baru?');"><?= csrf_field() ?><input type="hidden" name="aksi" value="lepas"><input type="hidden" name="slot" value="<?= (int) $s['id'] ?>"><button class="tbl" type="submit">Beri jadwal ulang</button></form>
                        <?php endif; ?>
                        <?php if ((int) $s['is_approved'] !== 1 && !empty($s['usul_lolos_pada']) && empty($s['tolak_pada'])): ?>
                            <span class="tanda t-tunggu">Diajukan lolos<?= !empty($s['usul_lolos_oleh']) ? ' oleh ' . e((string) $s['usul_lolos_oleh']) : '' ?>, menunggu persetujuan pemilik</span>
                            <?php if (admin_adalah_pemilik()): ?>
                                <form method="post" onsubmit="return confirm('Setujui <?= e(addslashes((string) $s['name'])) ?> jadi talent? Profilnya langsung tampil di website dan email penerimaan dikirim.');"><?= csrf_field() ?><input type="hidden" name="aksi" value="pemilik_setujui"><input type="hidden" name="slot" value="<?= (int) $s['id'] ?>"><button class="tbl tbl-hijau" type="submit">Setujui</button></form>
                                <?php /* 30 Nov 2026: pemilik memutuskan langsung, Setujui atau Tolak. Tolak = belum lolos wawancara. */ ?><form method="post" onsubmit="return confirm('Tolak <?= e(addslashes((string) $s['name'])) ?>? Dia dinyatakan belum lolos wawancara, dan pesannya tampil di dashboard dia.');"><?= csrf_field() ?><input type="hidden" name="aksi" value="tolak"><input type="hidden" name="slot" value="<?= (int) $s['id'] ?>"><button class="tbl tbl-merah" type="submit">Tolak</button></form>
                            <?php endif; ?>
                        <?php elseif ((int) $s['is_approved'] !== 1 && empty($s['tolak_pada']) && $s['status'] !== 'tidak_hadir'): ?>
                            <form method="post" onsubmit="return confirm('<?= admin_adalah_pemilik() ? 'Setujui ' . e(addslashes((string) $s['name'])) . ' jadi talent? Profilnya langsung tampil di website.' : 'Ajukan ' . e(addslashes((string) $s['name'])) . ' lolos? Dia BELUM lolos sampai pemilik menyetujui.' ?>');"><?= csrf_field() ?><input type="hidden" name="aksi" value="setujui"><input type="hidden" name="slot" value="<?= (int) $s['id'] ?>"><button class="tbl tbl-utama" type="submit"><?= admin_adalah_pemilik() ? 'Setujui jadi talent' : 'Ajukan lolos' ?></button></form>
                            <form method="post" onsubmit="return confirm('Nyatakan <?= e(addslashes((string) $s['name'])) ?> belum lolos wawancara?');"><?= csrf_field() ?><input type="hidden" name="aksi" value="tolak"><input type="hidden" name="slot" value="<?= (int) $s['id'] ?>"><button class="tbl tbl-merah" type="submit">Belum lolos</button></form>
                        <?php elseif ((int) $s['is_approved'] === 1): ?>
                            <?php if (true): /* 30 Nov 2026: semua talent yang sudah lolos boleh dikirimi ucapan + panduan, termasuk yang lolos sebelum 23 Nov */ ?><form method="post" target="_blank" onsubmit="setTimeout(function () { location.reload(); }, 1500);"><?= csrf_field() ?><input type="hidden" name="aksi" value="ucapan"><input type="hidden" name="slot" value="<?= (int) $s['id'] ?>"><button class="tbl tbl-hijau" type="submit"><?= !empty($s['ucapan_dikirim_pada']) ? 'Kirim ulang ucapan + panduan' : 'Kirim ucapan selamat + panduan' ?></button></form>
                            <?php if (!empty($s['ucapan_dikirim_pada'])): ?><span class="tanda t-sel">Ucapan terkirim <?= e(date('j M H.i', strtotime((string) $s['ucapan_dikirim_pada']))) ?></span><?php endif; ?><?php endif; ?>
                            <?php /* Sudah diterima. Tombol ini untuk kasus emailnya gagal
                                      terkirim atau talent bilang tidak menerima apa pun. */ ?>
                            <form method="post" onsubmit="return confirm('Kirim ulang email penerimaan ke <?= e(addslashes((string) $s['name'])) ?>?');"><?= csrf_field() ?><input type="hidden" name="aksi" value="kabari_satu"><input type="hidden" name="slot" value="<?= (int) $s['id'] ?>"><button class="tbl" type="submit">Kirim ulang email diterima</button></form>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <div class="isi"><small>Kosong · <?= (int) $s['durasi_menit'] ?> menit</small></div>
                    <div class="aksi">
                        <form method="post"><?= csrf_field() ?><input type="hidden" name="aksi" value="hapus"><input type="hidden" name="slot" value="<?= (int) $s['id'] ?>"><button class="tbl" type="submit">Hapus</button></form>
                    </div>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    <?php endforeach; ?>
</div>
</body>
</html>
