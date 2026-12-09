<?php
/**
 * Panel Batch 2 di halaman Hasil Tes.
 *
 * Isinya dipindah apa adanya dari admin/seleksi.php (3 Nov 2026), waktu
 * Seleksi dan Hasil Tes digabung jadi satu menu. Logikanya tidak diubah;
 * yang berganti cuma alamat tujuan form dan tautan tab, dari seleksi.php
 * jadi tes-hasil.php?tes=b2, plus sakelar antar panel di atas judul.
 *
 * Tempat kerja HRD: melihat hasil tes 30 soal pendaftar Batch 2, membuka
 * jawaban per soal, lalu memutuskan Lolos atau Tidak lolos. Lolos langsung
 * mengirim email ajakan memilih jadwal interview di website. Tidak lolos
 * memunculkan pesan "belum lolos" di dashboard talent.
 *
 * Dipanggil dari admin/tes-hasil.php, yang sudah menyiapkan $pdo dan sudah
 * memanggil require_admin_login().
 */
if (!defined('TC_ADMIN_TES')) {
    http_response_code(404);
    exit;
}
/* Waktu panel ini masih berupa admin/seleksi.php, berkas itu memanggil
   mailer.php dan security.php. Keduanya sempat tidak ikut terbawa waktu
   dipindah ke sini (3 Nov 2026), dan akibatnya klik "Lolos" mati dengan
   "Call to undefined function app_setting()" di rekrut.php:58 — keputusannya
   tersimpan, tapi halamannya jadi "Server sedang sibuk".

   mailer.php   : app_setting(), rekrut_link_grup() memakainya
   security.php : security_log(), untuk jejak siapa memutuskan apa */
require_once __DIR__ . '/foto.php';
require_once __DIR__ . '/mailer.php';
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/rekrut.php';
require_once __DIR__ . '/angkatan.php';
require_once __DIR__ . '/tes-sakelar.php';

$tab = (string) ($_GET['tab'] ?? 'menunggu');
if (!in_array($tab, ['menunggu', 'lolos', 'tidak', 'berjalan', 'belum'], true)) {
    $tab = 'menunggu';
}
$cari = trim((string) ($_GET['cari'] ?? ''));
$kembali = 'tes-hasil.php?' . http_build_query(array_filter(['tes' => 'b2', 'tab' => $tab, 'cari' => $cari]));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $aksi = (string) ($_POST['aksi'] ?? '');
    $hasilId = (int) ($_POST['hasil_id'] ?? 0);
    $oleh = admin_nama_aktif();
    if (in_array($aksi, ['lulus', 'tidak', 'menunggu'], true)) {
        $h = rekrut_putuskan($pdo, $hasilId, $aksi, $oleh);
        if (!$h['ok']) {
            flash_set('error', (string) $h['error']);
        } else {
            security_log($pdo, 'seleksi_b2', 'hasil #' . $hasilId, 'keputusan ' . $aksi . ' oleh ' . $oleh);
            if ($aksi === 'lulus') {
                $em = $h['email'] ?? [];
                /* Keputusannya disimpan lebih dulu di rekrut_putuskan(), baru
                   emailnya dikirim. Jadi apa pun yang terjadi dengan email,
                   status lolosnya sudah aman. Itu yang ditegaskan di kalimat
                   pertama supaya HRD tidak mengklik berulang kali. */
                flash_set(!empty($em['ok']) || !empty($em['antre']) ? 'success' : 'error', !empty($em['ok'])
                    ? 'Lolos tersimpan. Email ajakan memilih jadwal interview sudah terkirim.'
                    : (!empty($em['antre'])
                        ? 'Lolos tersimpan. Emailnya belum bisa dikirim sekarang dan sudah masuk antrean; kalau dalam 15 menit talent belum menerima, kabari lewat tombol Chat WhatsApp.'
                        : 'Lolos tersimpan, tapi emailnya gagal terkirim (' . (string) ($em['error'] ?? 'tidak diketahui') . '). Ini tidak akan terkirim sendiri. Kabari talent lewat tombol Chat WhatsApp, dia tetap bisa memilih jadwal dari dashboardnya.'));
            } elseif ($aksi === 'tidak') {
                flash_set('success', 'Dinyatakan tidak lolos. Talent melihat pesan belum lolos di dashboardnya.');
            } else {
                flash_set('success', 'Keputusan dibatalkan, kembali ke Menunggu keputusan.');
            }
        }
    } elseif ($aksi === 'kirim_ulang') {
        $st = $pdo->prepare('SELECT t.name, t.email FROM tes_hasil h JOIN talents t ON t.id = h.talent_id WHERE h.id = ? AND h.versi = ? AND h.keputusan = ?');
        $st->execute([$hasilId, TES2_VERSI, 'lulus']);
        $b = $st->fetch(PDO::FETCH_ASSOC);
        if (!$b) {
            flash_set('error', 'Hanya talent yang sudah dinyatakan lolos yang bisa dikirimi ulang.');
        } else {
            $em = rekrut_kirim_undangan($pdo, $b);
            flash_set(!empty($em['ok']) || !empty($em['antre']) ? 'success' : 'error',
                !empty($em['ok']) ? 'Email terkirim ulang ke ' . $b['email'] . '.' : (!empty($em['antre']) ? 'Email masuk antrean.' : 'Email gagal: ' . (string) ($em['error'] ?? '')));
        }
    }
    redirect($kembali);
}

$flash = flash_get();

/* Angka ringkas di atas, dihitung dari semua pendaftar Batch 2. */
$b2 = angkatan_sql('baru', 't.created_at');
$angka = $pdo->query(
    "SELECT
        SUM(h.id IS NULL) AS belum,
        SUM(h.status = 'berjalan') AS berjalan,
        SUM(h.status <> 'berjalan' AND h.keputusan = 'menunggu') AS menunggu,
        SUM(h.status <> 'berjalan' AND h.keputusan = 'lulus') AS lolos,
        SUM(h.status <> 'berjalan' AND h.keputusan = 'tidak') AS tidak
     FROM talents t
     LEFT JOIN tes_hasil h ON h.talent_id = t.id AND h.versi = " . TES2_VERSI . "
     WHERE $b2 AND t.is_approved = 0 AND COALESCE(t.akun_uji, 0) = 0"
)->fetch(PDO::FETCH_ASSOC);
$lolosTanpaJadwal = (int) $pdo->query(
    "SELECT COUNT(*) FROM tes_hasil h JOIN talents t ON t.id = h.talent_id
      LEFT JOIN interview_slot s ON s.talent_id = t.id
      WHERE h.versi = " . TES2_VERSI . " AND h.keputusan = 'lulus' AND t.is_approved = 0 AND s.id IS NULL AND $b2"
)->fetchColumn();

$syarat = ["$b2", 't.is_approved = 0', 'COALESCE(t.akun_uji, 0) = 0'];
$nilai = [];
if ($tab === 'belum') {
    $syarat[] = 'h.id IS NULL';
} elseif ($tab === 'berjalan') {
    $syarat[] = "h.status = 'berjalan'";
} else {
    $syarat[] = "h.status <> 'berjalan'";
    $syarat[] = 'h.keputusan = ?';
    $nilai[] = ['menunggu' => 'menunggu', 'lolos' => 'lulus', 'tidak' => 'tidak'][$tab];
}
if ($cari !== '') {
    $syarat[] = '(t.name LIKE ? OR t.email LIKE ? OR t.phone LIKE ? OR t.city LIKE ?)';
    $k = '%' . $cari . '%';
    array_push($nilai, $k, $k, $k, $k);
}
$urut = in_array($tab, ['belum', 'berjalan'], true) ? 't.created_at DESC' : ($tab === 'menunggu' ? 'h.selesai_pada ASC' : 'h.dinilai_pada DESC');
$st = $pdo->prepare(
    'SELECT t.id AS tid, t.name, t.email, t.phone, t.city, t.age, t.gender, t.photo_path, t.created_at AS daftar, t.tolak_pada,
            h.id AS hid, h.status, h.keputusan, h.nilai_a, h.nilai_total, h.jawaban, h.selesai_pada, h.mulai_pada, h.waktu_habis,
            h.dinilai_oleh, h.dinilai_pada, h.dichat_pada,
            s.mulai AS jadwal, s.status AS jadwal_status
       FROM talents t
       LEFT JOIN tes_hasil h ON h.talent_id = t.id AND h.versi = ' . TES2_VERSI . '
       LEFT JOIN interview_slot s ON s.talent_id = t.id
      WHERE ' . implode(' AND ', $syarat) . '
      ORDER BY ' . $urut . ' LIMIT 300'
);
$st->execute($nilai);
$daftar = $st->fetchAll(PDO::FETCH_ASSOC);

/* Dibungkus function_exists supaya aman kalau suatu hari panel ini ikut
   dipanggil dari tempat lain yang sudah memuatnya. */
if (!function_exists('sel_wa')) {
function sel_wa(string $hp): string
{
    $n = function_exists('normalize_id_phone') ? normalize_id_phone($hp) : preg_replace('/\D/', '', $hp);
    return $n ? 'https://wa.me/' . $n : '';
}
}

$navAktif = 'tes';
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Hasil Tes &middot; Batch 2 | Admin TemanCerita</title>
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
.tab{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:14px;}
.tab a{display:inline-flex;gap:7px;align-items:center;text-decoration:none;color:#33415C;background:#fff;border:1px solid var(--garis);border-radius:999px;padding:8px 14px;font-size:13.5px;font-weight:600;}
.tab a.aktif{background:var(--biru);border-color:var(--biru);color:#fff;}
.tab a b{background:#EEF2FB;color:var(--biru);border-radius:999px;padding:0 8px;font-size:12px;}
.tab a.aktif b{background:#fff;}
.cari{display:flex;gap:8px;margin-bottom:16px;}
.cari input{flex:1;border:1px solid var(--garis);border-radius:10px;padding:10px 12px;font-family:inherit;font-size:14px;}
.cari button,.tbl{border:1px solid var(--garis);background:#fff;color:var(--teks);border-radius:9px;padding:8px 14px;font-family:inherit;font-size:13px;font-weight:600;cursor:pointer;text-decoration:none;display:inline-flex;align-items:center;gap:6px;}
.tbl-utama{background:var(--biru);border-color:var(--biru);color:#fff;}
.tbl-merah{background:#FBE0E5;border-color:#E9B7C1;color:#8A2038;}
.kartu{background:#fff;border:1px solid var(--garis);border-radius:14px;padding:16px;margin-bottom:12px;}
.atas{display:flex;gap:14px;align-items:flex-start;flex-wrap:wrap;}
.nama{font-size:16.5px;font-weight:700;margin:0;}
.meta{font-size:12.5px;color:var(--abu);margin:3px 0 0;}
.skor{min-width:150px;text-align:right;}
.skor b{font-size:26px;display:block;line-height:1.1;}
.skor span{font-size:12px;color:var(--abu);}
.s-tinggi{color:#0F2D8A;} .s-sedang{color:#9A5B00;} .s-rendah{color:#8A2038;}
.tanda{display:inline-block;padding:2px 9px;border-radius:999px;font-size:11px;font-weight:700;margin-left:6px;}
.t-lolos{background:#DCE8FF;color:#1E4BD0;} .t-tidak{background:#FBE0E5;color:#8A2038;} .t-tunggu{background:#FFF1D6;color:#7A5A00;} .t-abu{background:#EEF1F8;color:#6B7A99;}
.aksi{display:flex;gap:8px;flex-wrap:wrap;margin-top:12px;padding-top:12px;border-top:1px solid var(--garis);}
details{margin-top:10px;}
details summary{cursor:pointer;color:var(--biru2);font-size:13px;font-weight:600;}
.rinci{margin-top:10px;display:grid;gap:8px;}
.rinci div{border:1px solid var(--garis);border-radius:10px;padding:10px 12px;font-size:13px;line-height:1.55;}
.rinci .salah{border-color:#E9B7C1;background:#FFF7F8;}
.rinci .benar{border-color:#C9D8FA;background:#F7F9FF;}
.rinci small{display:block;color:var(--abu);margin-top:4px;}
.kosong{background:#fff;border:1px dashed var(--garis);border-radius:14px;padding:40px 20px;text-align:center;color:var(--abu);}
.foto{width:56px;height:56px;border-radius:12px;object-fit:cover;background:#E8EDF9;}
</style>
<?= tes_sakelar_css() ?>
</head>
<body>
<?php require __DIR__ . '/../includes/admin-nav.php'; ?>
<div class="bungkus">
    <?= tes_sakelar_html('b2', (int) ($angka['menunggu'] ?? 0), $tesJumlahA1) ?>
    <h1>Hasil Tes</h1>
    <p class="sub">Hasil tes 30 soal pendaftar <?= e(ANGKATAN_LABEL['baru']) ?> (daftar mulai <?= e(ANGKATAN_BATCH2_TANGGAL) ?>). Nilainya otomatis, keputusannya di tangan HRD.
        <b>Lolos</b> langsung mengirim email ajakan memilih jadwal interview. <b>Tidak lolos</b> memunculkan pesan belum lolos di dashboard talent.
        <?php if ($lolosTanpaJadwal > 0): ?><br><b><?= $lolosTanpaJadwal ?></b> talent yang lolos belum memilih jadwal.<?php endif; ?></p>

    <?php if ($flash): ?><div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div><?php endif; ?>

    <nav class="tab">
        <?php foreach (['menunggu' => 'Menunggu keputusan', 'lolos' => 'Lolos', 'tidak' => 'Tidak lolos', 'berjalan' => 'Sedang mengerjakan', 'belum' => 'Belum tes'] as $k => $lbl): ?>
            <a class="<?= $tab === $k ? 'aktif' : '' ?>" href="tes-hasil.php?tes=b2&amp;tab=<?= e($k) ?>"><?= e($lbl) ?> <b><?= (int) ($angka[$k] ?? 0) ?></b></a>
        <?php endforeach; ?>
        <a href="interview.php">Jadwal interview</a>
    </nav>

    <form class="cari" method="get">
        <input type="hidden" name="tes" value="b2">
        <input type="hidden" name="tab" value="<?= e($tab) ?>">
        <input type="text" name="cari" value="<?= e($cari) ?>" placeholder="Cari nama, email, nomor HP, atau kota">
        <button type="submit">Cari</button>
    </form>

    <?php if (!$daftar): ?>
        <div class="kosong">Tidak ada talent di bagian ini<?= $cari !== '' ? ' untuk pencarian itu' : '' ?>.</div>
    <?php endif; ?>

    <?php foreach ($daftar as $b):
        $wa = sel_wa((string) $b['phone']);
        $benar = (int) $b['nilai_a'];
        $kelas = $benar >= 24 ? 's-tinggi' : ($benar >= 18 ? 's-sedang' : 's-rendah');
    ?>
    <div class="kartu">
        <div class="atas">
            <?php if (!empty($b['photo_path'])): ?>
                <a href="<?= e('/' . ltrim((string) $b['photo_path'], '/')) ?>" target="_blank" rel="noopener"><?= foto_admin_img((string) $b['photo_path'], 'Foto ' . (string) ($b['name'] ?? ''), 56, '/', '', 'foto') ?></a>
            <?php else: ?>
                <div class="foto"></div>
            <?php endif; ?>
            <div style="flex:1;min-width:220px">
                <p class="nama"><?= e((string) $b['name']) ?>
                    <?php if ($b['hid'] && $b['status'] !== 'berjalan'): ?>
                        <?php if ($b['keputusan'] === 'lulus'): ?><span class="tanda t-lolos">Lolos</span>
                        <?php elseif ($b['keputusan'] === 'tidak'): ?><span class="tanda t-tidak">Tidak lolos</span>
                        <?php else: ?><span class="tanda t-tunggu">Menunggu keputusan</span><?php endif; ?>
                    <?php endif; ?>
                    <?php if (!empty($b['waktu_habis'])): ?><span class="tanda t-abu">waktu habis</span><?php endif; ?>
                </p>
                <p class="meta"><?= (int) $b['age'] ?> th · <?= e(($b['gender'] ?? '') === 'L' ? 'Laki-laki' : 'Perempuan') ?> · <?= e((string) $b['city']) ?> · daftar <?= e(date('j M Y', strtotime((string) $b['daftar']))) ?></p>
                <p class="meta"><?= e((string) $b['email']) ?> · <?= e((string) $b['phone']) ?></p>
                <?php if (!empty($b['jadwal'])): ?>
                    <p class="meta"><b>Jadwal interview:</b> <?= e(rekrut_label_waktu((string) $b['jadwal'])) ?> (<?= e(REKRUT_STATUS_SLOT[$b['jadwal_status']] ?? $b['jadwal_status']) ?>)</p>
                <?php elseif ($b['keputusan'] === 'lulus'): ?>
                    <p class="meta"><b>Belum memilih jadwal interview.</b><?= !empty($b['dichat_pada']) ? ' Email terkirim ' . e(date('j M H:i', strtotime((string) $b['dichat_pada']))) . '.' : '' ?></p>
                <?php endif; ?>
                <?php if (!empty($b['dinilai_oleh']) && $b['keputusan'] !== 'menunggu'): ?>
                    <p class="meta">Diputuskan <?= e((string) $b['dinilai_oleh']) ?>, <?= e(date('j M H:i', strtotime((string) $b['dinilai_pada']))) ?></p>
                <?php endif; ?>
            </div>
            <?php if ($b['hid'] && $b['status'] !== 'berjalan'): ?>
                <div class="skor">
                    <b class="<?= $kelas ?>"><?= $benar ?>/<?= tes2_jumlah_soal() ?></b>
                    <span>benar · <?= (int) $b['nilai_total'] ?>%<br>selesai <?= e(date('j M H:i', strtotime((string) $b['selesai_pada']))) ?></span>
                </div>
            <?php elseif ($b['hid']): ?>
                <div class="skor"><span>mulai <?= e(date('j M H:i', strtotime((string) $b['mulai_pada']))) ?></span></div>
            <?php endif; ?>
        </div>

        <?php if ($b['hid'] && $b['status'] !== 'berjalan'): ?>
            <details>
                <summary>Lihat jawaban per soal</summary>
                <div class="rinci">
                    <?php foreach (tes2_rincian((array) json_decode((string) $b['jawaban'], true)) as $r): ?>
                        <div class="<?= $r['benar'] ? 'benar' : 'salah' ?>">
                            <b><?= (int) $r['no'] ?>. <?= $r['benar'] ? 'Benar' : 'Salah' ?></b> · <?= e($r['teks']) ?>
                            <small>Jawaban: <?= $r['pilihan'] !== '' ? e($r['pilihan']) : '(kosong)' ?><?php if (!$r['benar']): ?><br>Kunci: <?= e($r['kunci']) ?><?php endif; ?></small>
                        </div>
                    <?php endforeach; ?>
                </div>
            </details>
        <?php endif; ?>

        <div class="aksi">
            <?php if ($wa !== ''): ?><a class="tbl" href="<?= e($wa) ?>" target="_blank" rel="noopener">Chat WhatsApp</a><?php endif; ?>
            <?php if ($b['hid'] && $b['status'] !== 'berjalan'): ?>
                <?php if ($b['keputusan'] !== 'lulus'): ?>
                    <form method="post" onsubmit="return confirm('Nyatakan <?= e(addslashes((string) $b['name'])) ?> LOLOS dan kirim email ajakan memilih jadwal interview?');">
                        <?= csrf_field() ?><input type="hidden" name="aksi" value="lulus"><input type="hidden" name="hasil_id" value="<?= (int) $b['hid'] ?>">
                        <button class="tbl tbl-utama" type="submit">Lolos, kirim email jadwal</button>
                    </form>
                <?php else: ?>
                    <form method="post">
                        <?= csrf_field() ?><input type="hidden" name="aksi" value="kirim_ulang"><input type="hidden" name="hasil_id" value="<?= (int) $b['hid'] ?>">
                        <button class="tbl" type="submit">Kirim ulang email</button>
                    </form>
                <?php endif; ?>
                <?php if ($b['keputusan'] !== 'tidak'): ?>
                    <form method="post" onsubmit="return confirm('Nyatakan <?= e(addslashes((string) $b['name'])) ?> TIDAK LOLOS? Pesan belum lolos langsung tampil di dashboardnya.');">
                        <?= csrf_field() ?><input type="hidden" name="aksi" value="tidak"><input type="hidden" name="hasil_id" value="<?= (int) $b['hid'] ?>">
                        <button class="tbl tbl-merah" type="submit">Tidak lolos</button>
                    </form>
                <?php endif; ?>
                <?php if ($b['keputusan'] !== 'menunggu'): ?>
                    <form method="post" onsubmit="return confirm('Batalkan keputusan dan kembalikan ke Menunggu keputusan?');">
                        <?= csrf_field() ?><input type="hidden" name="aksi" value="menunggu"><input type="hidden" name="hasil_id" value="<?= (int) $b['hid'] ?>">
                        <button class="tbl" type="submit">Batalkan keputusan</button>
                    </form>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
    <?php endforeach; ?>
</div>
</body>
</html>
