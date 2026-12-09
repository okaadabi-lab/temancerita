<?php
/**
 * Admin - Hasil tes seleksi talent.
 *
 * Dua tampilan dalam satu file: daftar hasil (dengan saringan dan ekspor CSV)
 * dan halaman periksa satu talent (jawaban lengkap, penilaian esai, keputusan).
 * Nilai bagian A dan B sudah dihitung otomatis saat talent mengumpulkan,
 * di sini admin tinggal menilai empat esai dan memutuskan.
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin.php';
require_once __DIR__ . '/../includes/tes.php';
require_once __DIR__ . '/../includes/pendaftaran.php';
require_once __DIR__ . '/../includes/angkatan.php';

$pdo = temancerita_db();
require_admin_login();

/* ── Satu pintu ──────────────────────────────────────────────────────────
   Sampai 2 Nov 2026 ada dua menu yang sama-sama berisi hasil tes: Seleksi
   (tes versi 2, pilihan ganda) dan Hasil Tes (tes versi 1, ada esainya).
   Dua alur yang berbeda, tapi di menu kelihatan dobel dan orang bingung
   harus buka yang mana. Sekarang keduanya tinggal di halaman ini sebagai
   dua panel; seleksi.php jadi pengalih supaya tautan lama tidak mati.

   ?tes=b2  panel Batch 2    -> includes/tes-panel-b2.php (bekas seleksi.php)
   ?tes=a1  panel Angkatan 1 -> sisa berkas ini

   Bawaannya b2 karena di situ antrean kerjanya yang paling panjang. */
define('TC_ADMIN_TES', 1);
/* TES2_VERSI dipakai hitungan antrean di bawah; dulu berkas ini tidak
   pernah menyentuh tes versi 2 jadi tes2.php belum ikut dipanggil. */
require_once __DIR__ . '/../includes/tes2.php';
require_once __DIR__ . '/../includes/tes-sakelar.php';

$tesPintu = (string) ($_GET['tes'] ?? 'b2');
if (!in_array($tesPintu, ['b2', 'a1'], true)) {
    $tesPintu = 'b2';
}
/* Membuka satu talent untuk diperiksa (?id=) hanya ada di panel Angkatan 1,
   jadi alamat lama tes-hasil.php?id=123 tetap mendarat di tempat yang benar. */
if ((int) ($_GET['id'] ?? 0) > 0) {
    $tesPintu = 'a1';
}

/* Angka antrean kedua panel, dipakai sakelar di atas judul. Dibungkus try
   supaya galat di salah satu hitungan tidak menjatuhkan halamannya. */
$tesJumlahB2 = 0;
$tesJumlahA1 = 0;
try {
    $tesJumlahB2 = (int) $pdo->query(
        "SELECT COUNT(*) FROM tes_hasil h JOIN talents t ON t.id = h.talent_id
          WHERE h.versi = " . TES2_VERSI . " AND h.status <> 'berjalan'
            AND h.keputusan = 'menunggu' AND t.is_approved = 0"
    )->fetchColumn();
    /* Sengaja dibatasi ke pendaftar Batch 2 saja, persis seperti angka di menu
       (includes/admin-nav.php). Tes versi 1 milik Angkatan 1 jumlahnya 430-an
       dan itu arsip, bukan antrean kerja; kalau ikut dihitung, sakelarnya
       memberi kesan ada ratusan esai yang menunggu padahal tidak. */
    $tesJumlahA1 = (int) $pdo->query(
        "SELECT COUNT(*) FROM tes_hasil h JOIN talents t ON t.id = h.talent_id
          WHERE h.versi = 1 AND h.status = 'selesai' AND h.dinilai_pada IS NULL
            AND " . angkatan_sql('baru', 't.created_at')
    )->fetchColumn();
} catch (Throwable $e) {
}

if ($tesPintu === 'b2') {
    require __DIR__ . '/../includes/tes-panel-b2.php';
    exit;
}

$flash = flash_get();
$idPeriksa = (int) ($_GET['id'] ?? 0);
$saring = (string) ($_GET['saring'] ?? 'semua');
$cari = trim((string) ($_GET['cari'] ?? ''));
/* Hasil tes dipisah per angkatan pemiliknya. Batch 2 tampil lebih dulu. */
$angkatan = angkatan_pilih($_GET['angkatan'] ?? 'baru');
/* Mulai 11 Okt 2026 tes Batch 2 (versi 2, 30 soal pilihan ganda) diperiksa di
   halaman Seleksi. Halaman ini hanya menampilkan tes versi 1 (Angkatan 1). */

// ── AKSI ──────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $aksi = $_POST['aksi'] ?? '';

    if ($aksi === 'nilai') {
        $hasilId = (int) ($_POST['hasil_id'] ?? 0);
        $hasil = tes_nilai_admin(
            $pdo,
            $hasilId,
            tes_bersihkan_nilai_esai($_POST['esai'] ?? []),
            (string) ($_POST['keputusan'] ?? 'menunggu'),
            (string) ($_POST['catatan'] ?? ''),
            admin_nama_aktif()
        );
        if ($hasil['ok']) {
            flash_set('success', 'Penilaian tersimpan. Nilai akhir ' . $hasil['nilai_total'] . ' dari ' . TES_MAKS_TOTAL . '.');
        } else {
            flash_set('error', $hasil['error']);
        }
        redirect('tes-hasil.php?id=' . $hasilId);
    }

    if ($aksi === 'sakelar') {
        $mau = ($_POST['nilai'] ?? '0') === '1' ? '1' : '0';
        $st = $pdo->prepare('INSERT INTO app_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)');
        $st->execute(['tes_aktif', $mau]);
        flash_set('success', $mau === '1'
            ? 'Tes dibuka. Semua talent sekarang melihat tombol Kerjakan Tes di dashboard mereka.'
            : 'Tes ditutup. Kartu tes hilang dari dashboard talent dan halaman tesnya menolak dibuka.');
        redirect(angkatan_url('tes-hasil.php', $angkatan, ['tes' => 'a1']));
    }

    /* Mengumumkan belum lolos ke semua yang tidak diterima sekaligus.

       Sejak 5 Okt 2026 yang dipakai angkatan_tolak_massal(): hanya talent
       di angkatan yang sedang dibuka, yang sudah menyelesaikan tes, dan
       keputusannya bukan Lanjut wawancara atau Cadangan. Pendaftar baru yang
       belum sempat tes tidak pernah ikut kena.

       Tanpa ini, mengabari ratusan orang berarti menekan tombol ratusan kali,
       dan yang biasanya terjadi bukan admin yang rajin, tapi ratusan orang
       yang dibiarkan menggantung tanpa kabar. */
    if ($aksi === 'umumkan_massal') {
        $hasil = angkatan_tolak_massal($pdo, $angkatan, admin_nama_aktif(), true);
        security_log($pdo, 'seleksi', 'Pengumuman massal',
            $hasil['diubah'] . ' talent ' . ANGKATAN_LABEL[$angkatan] . ' diberi pengumuman belum lolos oleh ' . admin_nama_aktif());
        flash_set('success', $hasil['diubah'] > 0
            ? $hasil['diubah'] . ' talent sekarang melihat pengumuman belum lolos di dashboardnya.'
            : 'Tidak ada yang berubah. Tidak ada talent yang memenuhi syarat untuk diberi pengumuman.');
        redirect(angkatan_url('tes-hasil.php', $angkatan, ['tes' => 'a1']));
    }

    if ($aksi === 'umumkan') {
        $hasilId = (int) ($_POST['hasil_id'] ?? 0);
        $mau = ($_POST['nilai'] ?? '1') === '1';
        $bar = $pdo->prepare('SELECT talent_id, keputusan FROM tes_hasil WHERE id = ?');
        $bar->execute([$hasilId]);
        $bar = $bar->fetch(PDO::FETCH_ASSOC);
        if (!$bar) {
            $u = ['ok' => false, 'error' => 'Hasil tes tidak ditemukan.'];
        } elseif ($mau && tes_tahap_tolak((string) $bar['keputusan']) === null) {
            $u = ['ok' => false, 'error' => 'Keputusannya masih Menunggu. Tekan Periksa, pilih keputusan, simpan, baru umumkan.'];
        } elseif ($mau) {
            $u = seleksi_tolak($pdo, (int) $bar['talent_id'], (string) tes_tahap_tolak((string) $bar['keputusan']), admin_nama_aktif());
        } else {
            seleksi_batal_tolak($pdo, (int) $bar['talent_id']);
            $u = ['ok' => true];
        }
        if ($u['ok']) {
            flash_set('success', $mau
                ? 'Diumumkan. Talent ini sekarang melihat pesan belum lolos di dashboard dan halaman tesnya.'
                : 'Pengumuman ditarik. Talent ini tidak lagi melihat pesan belum lolos.');
        } else {
            flash_set('error', $u['error']);
        }
        if (($_POST['kembali'] ?? '') === 'periksa') {
            redirect('tes-hasil.php?id=' . $hasilId);
        }
        redirect(angkatan_url('tes-hasil.php', $angkatan, ['tes' => 'a1', 'saring' => $saring, 'cari' => $cari]) . '#h' . $hasilId);
    }

    if ($aksi === 'dichat') {
        $hasilId = (int) ($_POST['hasil_id'] ?? 0);
        $mau = ($_POST['nilai'] ?? '1') === '1';
        $siapa = admin_nama_aktif();
        if ($mau) {
            $pdo->prepare('UPDATE tes_hasil SET dichat_pada = NOW(), dichat_oleh = ? WHERE id = ?')->execute([$siapa, $hasilId]);
        } else {
            $pdo->prepare('UPDATE tes_hasil SET dichat_pada = NULL, dichat_oleh = NULL WHERE id = ?')->execute([$hasilId]);
        }
        flash_set('success', $mau ? 'Ditandai sudah dichat.' : 'Tanda sudah dichat dilepas.');
        redirect(angkatan_url('tes-hasil.php', $angkatan, ['tes' => 'a1', 'saring' => $saring, 'cari' => $cari]) . '#h' . $hasilId);
    }

    if ($aksi === 'reset') {
        $talentId = (int) ($_POST['talent_id'] ?? 0);
        $n = tes_reset($pdo, $talentId);
        flash_set($n ? 'success' : 'error', $n ? 'Hasil tes dihapus. Talent bisa mengerjakan ulang.' : 'Tidak ada hasil tes untuk talent ini.');
        redirect(angkatan_url('tes-hasil.php', $angkatan, ['tes' => 'a1']));
    }
}

// ── EKSPOR CSV ────────────────────────────────────────────────
if (isset($_GET['ekspor'])) {
    $baris = $pdo->query(
        'SELECT t.name, t.email, t.phone, t.city, t.age, t.gender, t.photo_path, t.tolak_tahap, t.tolak_pada, t.tolak_oleh, h.*
           FROM tes_hasil h JOIN talents t ON t.id = h.talent_id
          WHERE h.versi = 1 AND ' . angkatan_sql($angkatan, 't.created_at') . '
          ORDER BY h.nilai_total DESC, h.selesai_pada ASC'
    )->fetchAll(PDO::FETCH_ASSOC);

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="hasil-tes-talent-' . ($angkatan === 'lama' ? 'angkatan-1' : 'batch-2') . '-' . date('Y-m-d') . '.csv"');
    $keluar = fopen('php://output', 'w');
    fwrite($keluar, "\xEF\xBB\xBF"); // supaya Excel membaca huruf beraksen dengan benar
    fputcsv($keluar, ['Nama', 'Email', 'HP', 'Kota', 'Umur', 'Jenis kelamin', 'Foto', 'Mulai', 'Selesai', 'Nilai A', 'Nilai B', 'Nilai Esai', 'Total', 'Status', 'Keputusan', 'Bendera merah', 'Catatan admin', 'Sudah dichat', 'Waktu dichat', 'Dichat oleh', 'Belum lolos diumumkan']);
    foreach ($baris as $b) {
        $b = tes_baca($b);
        fputcsv($keluar, [
            $b['name'],
            $b['email'],
            $b['phone'],
            $b['city'],
            $b['age'],
            ($b['gender'] ?? '') === 'L' ? 'Laki-laki' : 'Perempuan',
            !empty($b['photo_path']) ? rtrim(APP_URL, '/') . '/' . ltrim((string) $b['photo_path'], '/') : '',
            $b['mulai_pada'],
            $b['selesai_pada'],
            $b['nilai_a'],
            $b['nilai_b'],
            tes_total_esai($b['nilai_esai_arr']),
            $b['nilai_total'],
            tes_status_label((string) $b['status']),
            tes_keputusan_label((string) $b['keputusan']),
            implode(' | ', (array) json_decode((string) $b['bendera'], true)),
            $b['catatan_admin'],
            empty($b['dichat_pada']) ? 'Belum' : 'Sudah',
            (string) ($b['dichat_pada'] ?? ''),
            (string) ($b['dichat_oleh'] ?? ''),
            (string) ($b['tolak_pada'] ?? ''),
        ]);
    }
    fclose($keluar);
    exit;
}

// ── DATA ──────────────────────────────────────────────────────
$angka = $pdo->query(
    "SELECT
        COUNT(*) AS total,
        SUM(status = 'berjalan') AS berjalan,
        SUM(status = 'selesai') AS belum_dinilai,
        SUM(status = 'dinilai') AS sudah_dinilai,
        SUM(bendera IS NOT NULL AND bendera <> '[]' AND bendera <> '') AS berbendera,
        SUM(keputusan = 'lulus') AS lulus,
        SUM(keputusan = 'tidak') AS tidak,
        SUM(t.tolak_pada IS NOT NULL) AS diumumkan,
        SUM(dichat_pada IS NOT NULL) AS dichat,
        ROUND(AVG(NULLIF(nilai_total, 0))) AS rata
     FROM tes_hasil h JOIN talents t ON t.id = h.talent_id
     WHERE h.versi = 1 AND " . angkatan_sql($angkatan, 't.created_at')
)->fetch(PDO::FETCH_ASSOC);
$totalTalent = (int) $pdo->query('SELECT COUNT(*) FROM talents WHERE ' . angkatan_sql($angkatan))->fetchColumn();
$jumlahTesAngkatan = angkatan_jumlah_tes($pdo);
$tanpaFoto = (int) $pdo->query(
    "SELECT COUNT(*) FROM tes_hasil h JOIN talents t ON t.id = h.talent_id
      WHERE (t.photo_path IS NULL OR t.photo_path = '') AND h.versi = 1 AND " . angkatan_sql($angkatan, 't.created_at')
)->fetchColumn();

$periksa = null;
if ($idPeriksa) {
    $stmt = $pdo->prepare(
        'SELECT t.name, t.email, t.phone, t.city, t.gender, t.age, t.bio, t.photo_path, t.minat, t.is_approved, t.tolak_tahap, t.tolak_pada, t.tolak_oleh, h.*
           FROM tes_hasil h JOIN talents t ON t.id = h.talent_id
          WHERE h.id = ?'
    );
    $stmt->execute([$idPeriksa]);
    $baris = $stmt->fetch(PDO::FETCH_ASSOC);
    $periksa = $baris ? tes_baca($baris) : null;
    if (!$periksa) {
        flash_set('error', 'Hasil tes tidak ditemukan.');
        redirect(angkatan_url('tes-hasil.php', $angkatan, ['tes' => 'a1']));
    }
}

$daftar = [];
if (!$periksa) {
    $where = ['h.versi = 1', angkatan_sql($angkatan, 't.created_at')];
    $param = [];
    if ($saring === 'belum') {
        $where[] = "h.status = 'selesai'";
    } elseif ($saring === 'dinilai') {
        $where[] = "h.status = 'dinilai'";
    } elseif ($saring === 'berjalan') {
        $where[] = "h.status = 'berjalan'";
    } elseif ($saring === 'bendera') {
        $where[] = "h.bendera IS NOT NULL AND h.bendera <> '[]' AND h.bendera <> ''";
    } elseif ($saring === 'dichat') {
        $where[] = 'h.dichat_pada IS NOT NULL';
    } elseif ($saring === 'belum_dichat') {
        $where[] = 'h.dichat_pada IS NULL';
    } elseif (in_array($saring, ['lulus', 'cadangan', 'tidak'], true)) {
        $where[] = 'h.keputusan = ?';
        $param[] = $saring;
    }
    if ($cari !== '') {
        $where[] = '(t.name LIKE ? OR t.email LIKE ? OR t.phone LIKE ?)';
        $k = '%' . $cari . '%';
        array_push($param, $k, $k, $k);
    }
    $sql = 'SELECT t.name, t.email, t.phone, t.city, t.age, t.gender, t.photo_path, t.tolak_tahap, t.tolak_pada, t.tolak_oleh, h.*
              FROM tes_hasil h JOIN talents t ON t.id = h.talent_id'
        . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
        . ' ORDER BY (h.status = \'selesai\') DESC, h.nilai_total DESC, h.selesai_pada ASC LIMIT 500';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($param);
    $daftar = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Foto talent. Kalau ada fotonya, ditampilkan bulat dan bisa diklik untuk
 * membuka ukuran penuh di tab baru. Kalau tidak ada, dipakai lingkaran
 * berinisial supaya barisnya tetap rapi dan tetap kelihatan siapa yang
 * belum mengunggah foto.
 */
function tes_foto(array $b, int $ukuran = 48): string
{
    return foto_talent($b, $ukuran, '../');
}

/**
 * Tautan chat WhatsApp ke nomor talent, lengkap dengan sapaan pembuka.
 * Mengembalikan string kosong kalau nomornya tidak bisa dibaca, supaya
 * tombolnya tidak muncul dan admin tahu nomor itu perlu diperbaiki dulu.
 */
function tes_tautan_wa(array $b): string
{
    $nomor = normalize_id_phone((string) ($b['phone'] ?? ''));
    if ($nomor === null) {
        return '';
    }

    $nama = trim((string) ($b['name'] ?? ''));
    $panggil = $nama !== '' ? explode(' ', $nama)[0] : 'kak';
    $pesan = 'Halo ' . $panggil . ', ini dari tim TemanCerita. Terima kasih sudah mengerjakan tes seleksinya ya.';

    return 'https://wa.me/' . $nomor . '?text=' . rawurlencode($pesan);
}

/** Nomor HP dirapikan jadi 08xx supaya enak dibaca dan disalin. */
function tes_nomor_rapi(array $b): string
{
    $nomor = normalize_id_phone((string) ($b['phone'] ?? ''));
    if ($nomor === null) {
        return trim((string) ($b['phone'] ?? ''));
    }

    return '0' . substr($nomor, 2);
}

/** Warna latar untuk nilai. */
function tes_warna(int $nilai): string
{
    if ($nilai >= 85) {
        return 'hijau';
    }
    if ($nilai >= TES_NILAI_LULUS) {
        return 'biru';
    }
    if ($nilai >= 60) {
        return 'oranye';
    }
    return 'merah';
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><meta name="robots" content="noindex">
<title>Hasil Tes &middot; Angkatan 1 | Admin TemanCerita</title>
<link rel="stylesheet" href="../assets/css/style.css?v=<?= (int) @filemtime(__DIR__ . '/../assets/css/style.css') ?>">
<style>
body{margin:0;}
body{background:#F5F7FC;}
.wrap{max-width:1180px;margin:0 auto;padding:26px 20px 70px;}
.judul{display:flex;flex-wrap:wrap;gap:12px;align-items:center;justify-content:space-between;margin-bottom:20px;}
.judul h1{margin:0;font-size:25px;color:#0F2D8A;}
.kecil{color:#6B7280;font-size:12.5px;}
.kartu{background:#fff;border:1px solid #E5E9F5;border-radius:14px;padding:20px 22px;margin-bottom:16px;}
.kartu h2{margin:0 0 10px;font-size:17px;color:#0F2D8A;}
.angka-baris{display:grid;gap:12px;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));margin-bottom:16px;}
.angka-kartu{background:#fff;border:1px solid #E5E9F5;border-radius:14px;padding:16px 18px;}
.angka-kartu b{display:block;font-size:24px;color:#0F2D8A;line-height:1.2;}
.angka-kartu.hijau b{color:#12633A;}.angka-kartu.oranye b{color:#9A5B00;}.angka-kartu.merah b{color:#B3261E;}
.alert{padding:12px 16px;border-radius:12px;margin-bottom:16px;font-size:14px;}
.alert-success{background:#D3F2DD;color:#12633A;}.alert-error{background:#FBD5D5;color:#8A1C1C;}
.saring{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:14px;}
.saring a{font-size:13px;padding:7px 13px;border-radius:999px;border:1px solid #D5DCEA;color:#33415C;text-decoration:none;background:#fff;}
.saring a.aktif{background:#0F2D8A;border-color:#0F2D8A;color:#fff;}
table{width:100%;border-collapse:collapse;font-size:13.5px;}
td,th{padding:10px 8px;border-bottom:1px solid #EEF1F8;text-align:left;vertical-align:middle;}
th{font-size:12px;text-transform:uppercase;letter-spacing:.4px;color:#6B7280;}
.nilai{display:inline-block;min-width:42px;text-align:center;font-weight:700;padding:4px 8px;border-radius:8px;}
.nilai.hijau{background:#D3F2DD;color:#12633A;}
.nilai.biru{background:#DCE7FF;color:#1240A8;}
.nilai.oranye{background:#FCEBCF;color:#9A5B00;}
.nilai.merah{background:#FBD5D5;color:#8A1C1C;}
.tanda{display:inline-block;font-size:11.5px;padding:3px 9px;border-radius:999px;background:#EEF2FB;color:#33415C;}
.tanda.merah{background:#FBD5D5;color:#8A1C1C;}
.tanda.hijau{background:#D3F2DD;color:#12633A;}
.tanda.oranye{background:#FCEBCF;color:#9A5B00;}
.tombol-kecil{font-size:12px;padding:5px 10px;border-radius:8px;border:1px solid #D5DCEA;background:#fff;color:#33415C;cursor:pointer;font-family:inherit;text-decoration:none;display:inline-block;}
.tombol-kecil:hover{background:#F3F6FD;}
.tombol-wa{font-size:12px;padding:5px 11px;border-radius:8px;border:1px solid #1EA34F;background:#1EA34F;color:#fff;cursor:pointer;font-family:inherit;font-weight:600;}
.tombol-wa:hover{background:#17843F;border-color:#17843F;}
.soal-baris{border:1px solid #E5E9F5;border-radius:12px;padding:14px 16px;margin-bottom:10px;}
.soal-baris.salah{border-color:#F3C2BE;background:#FFF7F7;}
.soal-baris.bahaya{border-color:#E0837C;background:#FFF1F0;}
.soal-baris .tanya{font-size:14px;color:#1F2A44;margin-bottom:8px;line-height:1.55;}
.soal-baris .jawab{font-size:13.5px;color:#33415C;line-height:1.6;}
.soal-baris .jawab b{color:#0F2D8A;}
.esai-isi{background:#F8FAFF;border:1px solid #E5E9F5;border-radius:10px;padding:12px 14px;font-size:14px;line-height:1.7;color:#1F2A44;white-space:pre-wrap;margin:8px 0;}
.rubrik{font-size:12px;color:#6B7280;line-height:1.6;margin-bottom:8px;}
.skor{display:flex;gap:6px;flex-wrap:wrap;align-items:center;}
.skor label{display:flex;gap:4px;align-items:center;font-size:13px;border:1px solid #D5DCEA;border-radius:8px;padding:5px 10px;cursor:pointer;}
.skor input{accent-color:#0F2D8A;}
.pilih{display:flex;gap:14px;flex-wrap:wrap;font-size:14px;margin:8px 0 4px;}
.pilih label{display:flex;gap:6px;align-items:center;cursor:pointer;}
textarea{width:100%;padding:10px 12px;border:1px solid #D5DCEA;border-radius:10px;font-size:14px;font-family:inherit;min-height:90px;line-height:1.6;}
input[type=text]{padding:9px 12px;border:1px solid #D5DCEA;border-radius:10px;font-size:14px;font-family:inherit;}
.bendera-kotak{background:#FFF1F0;border:1px solid #E0837C;border-radius:12px;padding:14px 16px;margin-bottom:14px;}
.bendera-kotak b{color:#8A1C1C;}
.bendera-kotak ul{margin:8px 0 0;padding-left:18px;color:#8A1C1C;font-size:13.5px;line-height:1.7;}
.btn-danger{color:#B3261E;border-color:#E9A9A4;}
</style>
<?= tes_sakelar_css() ?>
</head>
<body>
<?php $navAktif = 'tes'; require __DIR__ . '/../includes/admin-nav.php'; ?>
<div class="wrap">

<?php if ($periksa): ?>
    <?php
    $jawaban = $periksa['jawaban_arr'];
    $nilaiEsai = $periksa['nilai_esai_arr'];
    $bendera = (array) json_decode((string) $periksa['bendera'], true);
    $esaiSudah = tes_esai_lengkap($nilaiEsai);
    $totalSekarang = (int) $periksa['nilai_a'] + (int) $periksa['nilai_b'] + tes_total_esai($nilaiEsai);
    ?>
    <div class="judul">
        <div style="display:flex;gap:16px;align-items:center;">
            <?= tes_foto($periksa, 88) ?>
            <div>
                <h1><?= e($periksa['name']) ?></h1>
                <div class="kecil">
                    <?= (int) $periksa['age'] ?> tahun · <?= ($periksa['gender'] ?? '') === 'L' ? 'Laki-laki' : 'Perempuan' ?>
                    · <?= e((string) $periksa['city']) ?> · minat <?= e((string) $periksa['minat']) ?>
                </div>
                <div class="kecil">
                    <?= e($periksa['email']) ?> · <?= e(tes_nomor_rapi($periksa)) ?>
                    · dikumpulkan <?= e($periksa['selesai_pada'] ? date('j M Y H:i', strtotime((string) $periksa['selesai_pada'])) : 'belum') ?>
                    <?= !empty($periksa['waktu_habis']) ? ' · terkunci karena waktu habis' : '' ?>
                </div>
                <?php if (empty($periksa['photo_path'])): ?>
                    <div class="kecil" style="color:#9A5B00;">Belum mengunggah foto.</div>
                <?php endif; ?>
            </div>
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
            <?php $waPeriksa = tes_tautan_wa($periksa); ?>
            <?php if (!empty($periksa['dichat_pada'])): ?>
                <div style="text-align:right;">
                    <span class="tanda hijau">sudah dichat</span>
                    <div class="kecil"><?= e(date('j M H:i', strtotime((string) $periksa['dichat_pada']))) ?><?= !empty($periksa['dichat_oleh']) ? ' · ' . e((string) $periksa['dichat_oleh']) : '' ?></div>
                </div>
                <?php if ($waPeriksa !== ''): ?><a class="btn btn-outline" href="<?= e($waPeriksa) ?>" target="_blank" rel="noopener">Chat lagi</a><?php endif; ?>
                <form method="post" style="display:inline">
                    <?= csrf_field() ?>
                    <input type="hidden" name="aksi" value="dichat">
                    <input type="hidden" name="hasil_id" value="<?= (int) $periksa['id'] ?>">
                    <input type="hidden" name="nilai" value="0">
                    <button class="btn btn-outline" type="submit">Lepas tanda</button>
                </form>
            <?php elseif ($waPeriksa !== ''): ?>
                <form method="post" style="display:inline" onsubmit="window.open('<?= e($waPeriksa) ?>', '_blank', 'noopener');">
                    <?= csrf_field() ?>
                    <input type="hidden" name="aksi" value="dichat">
                    <input type="hidden" name="hasil_id" value="<?= (int) $periksa['id'] ?>">
                    <input type="hidden" name="nilai" value="1">
                    <button class="btn btn-primary" type="submit">Chat WA</button>
                </form>
            <?php endif; ?>
            <?php $tahapP = tes_tahap_tolak((string) $periksa['keputusan']); ?>
            <?php if (!empty($periksa['tolak_pada']) || $tahapP !== null): ?>
                <?php if (!empty($periksa['tolak_pada'])): ?>
                    <div style="text-align:right;">
                        <span class="tanda merah">belum lolos <?= e(seleksi_tahap_label((string) $periksa['tolak_tahap'])) ?>, sudah diberi tahu</span>
                        <div class="kecil"><?= e(date('j M H:i', strtotime((string) $periksa['tolak_pada']))) ?><?= !empty($periksa['tolak_oleh']) ? ' · ' . e((string) $periksa['tolak_oleh']) : '' ?></div>
                    </div>
                    <form method="post" style="display:inline" onsubmit="return confirm('Tarik pengumuman? Pesan belum lolos hilang dari dashboard talent ini.');">
                        <?= csrf_field() ?>
                        <input type="hidden" name="aksi" value="umumkan">
                        <input type="hidden" name="hasil_id" value="<?= (int) $periksa['id'] ?>">
                        <input type="hidden" name="nilai" value="0">
                        <input type="hidden" name="kembali" value="periksa">
                        <button class="btn btn-outline" type="submit">Tarik pengumuman</button>
                    </form>
                <?php else: ?>
                    <form method="post" style="display:inline" onsubmit="return confirm('Umumkan ke <?= e(addslashes((string) $periksa['name'])) ?> bahwa dia belum lolos <?= e(seleksi_tahap_label($tahapP)) ?>? Pesannya langsung tampil di dashboard dan halaman tesnya.');">
                        <?= csrf_field() ?>
                        <input type="hidden" name="aksi" value="umumkan">
                        <input type="hidden" name="hasil_id" value="<?= (int) $periksa['id'] ?>">
                        <input type="hidden" name="nilai" value="1">
                        <input type="hidden" name="kembali" value="periksa">
                        <button class="btn btn-outline btn-danger" type="submit"><?= $tahapP === 'tes' ? 'Umumkan belum lolos' : 'Umumkan belum lolos wawancara' ?></button>
                    </form>
                <?php endif; ?>
            <?php endif; ?>
            <a class="btn btn-outline" href="tes-hasil.php?tes=a1">Kembali ke daftar</a>
        </div>
    </div>

    <?php if ($flash): ?><div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div><?php endif; ?>

    <div class="angka-baris">
        <div class="angka-kartu"><b><?= (int) $periksa['nilai_a'] ?> / <?= TES_MAKS_A ?></b><span class="kecil">Bagian A, pemahaman</span></div>
        <div class="angka-kartu"><b><?= (int) $periksa['nilai_b'] ?> / <?= TES_MAKS_B ?></b><span class="kecil">Bagian B, studi kasus</span></div>
        <div class="angka-kartu"><b><?= tes_total_esai($nilaiEsai) ?> / <?= TES_MAKS_C ?></b><span class="kecil">Bagian C, esai<?= $esaiSudah ? '' : ' (belum lengkap)' ?></span></div>
        <div class="angka-kartu <?= tes_warna($totalSekarang) === 'merah' ? 'merah' : (tes_warna($totalSekarang) === 'oranye' ? 'oranye' : 'hijau') ?>">
            <b><?= $totalSekarang ?> / <?= TES_MAKS_TOTAL ?></b><span class="kecil"><?= e(tes_saran($totalSekarang, $bendera, $esaiSudah)) ?></span>
        </div>
    </div>

    <?php if ($bendera): ?>
        <div class="bendera-kotak">
            <b>Jawaban yang perlu ditinjau</b>
            <div class="kecil" style="color:#8A1C1C;margin-top:4px;">Soal berikut menyangkut keselamatan customer atau talent, dan dijawab dengan pilihan paling berisiko.</div>
            <ul><?php foreach ($bendera as $b): ?><li><?= e($b) ?></li><?php endforeach; ?></ul>
        </div>
    <?php endif; ?>

    <div class="kartu">
        <h2>Bagian A. Pemahaman layanan dan aturan</h2>
        <?php foreach (TES_SOAL_A as $i => $soal): ?>
            <?php
            $pilih = (string) ($jawaban[$soal['id']] ?? '');
            $benar = $pilih !== '' && $pilih === $soal['kunci'];
            ?>
            <div class="soal-baris<?= $benar ? '' : ' salah' ?>">
                <div class="tanya"><b><?= $i + 1 ?>.</b> <?= e($soal['teks']) ?></div>
                <div class="jawab">
                    Jawaban: <b><?= $pilih === '' ? 'tidak dijawab' : e($soal['opsi'][$pilih]) ?></b>
                    <?= $benar ? '<span class="tanda hijau">benar</span>' : '<span class="tanda merah">salah</span>' ?>
                    <?php if (!$benar): ?>
                        <br><span class="kecil">Kunci: <?= e($soal['opsi'][$soal['kunci']]) ?></span>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <div class="kartu">
        <h2>Bagian B. Studi kasus</h2>
        <?php foreach (TES_SOAL_B as $i => $soal): ?>
            <?php
            $pilih = (string) ($jawaban[$soal['id']] ?? '');
            $poin = $pilih !== '' && isset($soal['opsi'][$pilih]) ? (int) $soal['opsi'][$pilih]['poin'] : 0;
            $bahaya = !empty($soal['kritis']) && $pilih !== '' && $poin === 0;
            ?>
            <div class="soal-baris<?= $bahaya ? ' bahaya' : ($poin <= 1 ? ' salah' : '') ?>">
                <div class="tanya">
                    <b><?= $i + 1 ?>.</b> <?= e($soal['teks']) ?>
                    <?= !empty($soal['kritis']) ? ' <span class="tanda oranye">soal kritis</span>' : '' ?>
                </div>
                <div class="jawab">
                    Jawaban: <b><?= $pilih === '' ? 'tidak dijawab' : e($soal['opsi'][$pilih]['teks']) ?></b>
                    <span class="tanda<?= $poin >= 5 ? ' hijau' : ($poin === 0 ? ' merah' : ' oranye') ?>"><?= $poin ?> dari 5</span>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="aksi" value="nilai">
        <input type="hidden" name="hasil_id" value="<?= (int) $periksa['id'] ?>">

        <div class="kartu">
            <h2>Bagian C. Esai singkat, dinilai manual</h2>
            <?php foreach (TES_SOAL_C as $i => $soal): ?>
                <?php $isi = trim((string) ($jawaban[$soal['id']] ?? '')); ?>
                <div class="soal-baris">
                    <div class="tanya"><b><?= count(TES_SOAL_A) + count(TES_SOAL_B) + $i + 1 ?>.</b> <?= e($soal['teks']) ?></div>
                    <div class="esai-isi"><?= $isi === '' ? '(tidak dijawab)' : e($isi) ?></div>
                    <div class="rubrik"><?= e(implode('  ·  ', $soal['rubrik'])) ?></div>
                    <div class="skor">
                        <span class="kecil" style="margin-right:4px;">Nilai:</span>
                        <?php for ($n = 0; $n <= 5; $n++): ?>
                            <label>
                                <input type="radio" name="esai[<?= e($soal['id']) ?>]" value="<?= $n ?>"<?= (isset($nilaiEsai[$soal['id']]) && (int) $nilaiEsai[$soal['id']] === $n) ? ' checked' : '' ?>>
                                <?= $n ?>
                            </label>
                        <?php endfor; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="kartu">
            <h2>Keputusan</h2>
            <div class="pilih">
                <?php foreach (['menunggu', 'lulus', 'cadangan', 'tidak'] as $k): ?>
                    <label>
                        <input type="radio" name="keputusan" value="<?= e($k) ?>"<?= $periksa['keputusan'] === $k ? ' checked' : '' ?>>
                        <?= e(tes_keputusan_label($k)) ?>
                    </label>
                <?php endforeach; ?>
            </div>
            <label class="kecil" style="display:block;margin:12px 0 6px;">Catatan untuk pewawancara</label>
            <textarea name="catatan" placeholder="Misalnya: jawaban esai hangat, tapi soal batasan masih ragu. Gali lagi di blok D."><?= e((string) $periksa['catatan_admin']) ?></textarea>
            <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:14px;align-items:center;">
                <button class="btn btn-primary" type="submit">Simpan penilaian</button>
                <?php if ($periksa['dinilai_oleh']): ?>
                    <span class="kecil">Terakhir dinilai <?= e($periksa['dinilai_oleh']) ?> pada <?= e(date('j M Y H:i', strtotime((string) $periksa['dinilai_pada']))) ?></span>
                <?php endif; ?>
            </div>
        </div>
    </form>

    <form method="post" onsubmit="return confirm('Hapus hasil tes ini? Talent akan bisa mengerjakan ulang dari nol dan jawaban lamanya hilang.');">
        <?= csrf_field() ?>
        <input type="hidden" name="aksi" value="reset">
        <input type="hidden" name="talent_id" value="<?= (int) $periksa['talent_id'] ?>">
        <button class="btn btn-outline btn-danger" type="submit">Beri kesempatan mengulang</button>
        <span class="kecil">Pakai ini kalau tesnya terputus karena masalah teknis.</span>
    </form>

<?php else: ?>

    <?= tes_sakelar_html('a1', $tesJumlahB2, $tesJumlahA1) ?>

    <div class="judul">
        <div>
            <h1>Hasil Tes</h1>
            <div class="kecil">Tes lama Angkatan 1. Bagian A dan B dinilai otomatis. Esai dinilai di sini, lalu ambil keputusan siapa yang lanjut wawancara.</div>
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap">
            <a class="btn btn-outline" href="<?= e(angkatan_url('tes-hasil.php', $angkatan, ['tes' => 'a1', 'ekspor' => 1])) ?>">Unduh CSV <?= e(ANGKATAN_LABEL[$angkatan]) ?></a>
        </div>
    </div>

    <?php if ($flash): ?><div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div><?php endif; ?>

    <?= angkatan_pilihan_html($angkatan, 'tes-hasil.php?tes=a1', 'tes-hasil.php?tes=a1&angkatan=lama', $jumlahTesAngkatan['baru'], $jumlahTesAngkatan['lama'], 'hasil tes') ?>

    <?php $tesTerbuka = tes_dibuka($pdo); ?>
    <div class="kartu" style="display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap;border-color:<?= $tesTerbuka ? '#A8DCC0' : '#E9C9A4' ?>;background:<?= $tesTerbuka ? '#F2FBF6' : '#FFFBF3' ?>;">
        <div>
            <h2 style="margin:0 0 4px;color:<?= $tesTerbuka ? '#12633A' : '#9A5B00' ?>;">
                Tes seleksi sedang <?= $tesTerbuka ? 'TERBUKA' : 'TERTUTUP' ?>
            </h2>
            <div class="kecil">
                <?= $tesTerbuka
                    ? 'Semua talent melihat kartu Kerjakan Tes di dashboard mereka dan bisa mulai kapan saja.'
                    : 'Kartu tes disembunyikan dari dashboard talent, dan halaman tesnya menolak dibuka.' ?>
            </div>
        </div>
        <form method="post" onsubmit="return confirm('<?= $tesTerbuka ? 'Tutup tes sekarang? Talent yang sedang mengerjakan akan terlempar keluar dan jawabannya berhenti di titik terakhir tersimpan.' : 'Buka tes untuk semua talent sekarang?' ?>');">
            <?= csrf_field() ?>
            <input type="hidden" name="aksi" value="sakelar">
            <input type="hidden" name="nilai" value="<?= $tesTerbuka ? '0' : '1' ?>">
            <button class="btn <?= $tesTerbuka ? 'btn-outline btn-danger' : 'btn-primary' ?>" type="submit">
                <?= $tesTerbuka ? 'Tutup tes' : 'Buka tes untuk semua talent' ?>
            </button>
        </form>

        <?php
        /* Hitung dulu berapa yang akan kena, supaya angkanya kelihatan sebelum
           tombolnya ditekan. Mengabari ratusan orang itu tidak bisa dibatalkan
           dengan satu klik, jadi jangan sampai ditekan sambil menebak. */
        $belumDikabari = angkatan_tolak_massal($pdo, $angkatan, '', false)['jumlah'];
        ?>
        <?php if ($belumDikabari > 0): ?>
        <form method="post" onsubmit="return confirm('Umumkan belum lolos ke <?= (int) $belumDikabari ?> talent <?= e(ANGKATAN_LABEL[$angkatan]) ?> sekaligus? Pesannya langsung tampil di dashboard mereka.')" style="margin-top:10px">
            <?= csrf_field() ?>
            <input type="hidden" name="aksi" value="umumkan_massal">
            <button class="btn btn-outline" type="submit">
                Umumkan belum lolos ke <?= (int) $belumDikabari ?> talent <?= e(ANGKATAN_LABEL[$angkatan]) ?>
            </button>
            <div class="kecil" style="margin-top:6px">
                Yang kena: talent <?= e(ANGKATAN_LABEL[$angkatan]) ?> yang sudah menyelesaikan tes, belum disetujui,
                belum diarsip, dan belum pernah dikabari. Yang keputusannya Lanjut wawancara atau Cadangan,
                dan yang belum ikut tes, tidak pernah ikut kena.
            </div>
        </form>
        <?php endif; ?>
    </div>

    <div class="angka-baris">
        <div class="angka-kartu"><b><?= (int) $angka['total'] ?></b><span class="kecil">Sudah mengerjakan dari <?= $totalTalent ?> talent</span></div>
        <div class="angka-kartu oranye"><b><?= (int) $angka['belum_dinilai'] ?></b><span class="kecil">Menunggu penilaian esai</span></div>
        <div class="angka-kartu"><b><?= (int) $angka['sudah_dinilai'] ?></b><span class="kecil">Sudah dinilai penuh</span></div>
        <div class="angka-kartu merah"><b><?= (int) $angka['berbendera'] ?></b><span class="kecil">Ada jawaban berisiko</span></div>
        <div class="angka-kartu hijau"><b><?= (int) $angka['lulus'] ?></b><span class="kecil">Lanjut wawancara</span></div>
        <div class="angka-kartu"><b><?= (int) $angka['diumumkan'] ?></b><span class="kecil">Sudah diberi tahu belum lolos</span></div>
        <div class="angka-kartu"><b><?= (int) $angka['dichat'] ?></b><span class="kecil">Sudah dichat dari <?= (int) $angka['total'] ?></span></div>
        <div class="angka-kartu<?= $tanpaFoto ? ' oranye' : '' ?>"><b><?= $tanpaFoto ?></b><span class="kecil">Belum ada foto</span></div>
        <div class="angka-kartu"><b><?= $angka['rata'] !== null ? (int) $angka['rata'] : 0 ?></b><span class="kecil">Nilai rata-rata</span></div>
    </div>

    <div class="kartu">
        <div class="saring">
            <?php
            $tab = [
                'semua' => 'Semua',
                'belum' => 'Menunggu penilaian',
                'dinilai' => 'Sudah dinilai',
                'bendera' => 'Perlu ditinjau',
                'lulus' => 'Lanjut wawancara',
                'cadangan' => 'Cadangan',
                'tidak' => 'Belum lolos',
                'berjalan' => 'Sedang dikerjakan',
                'belum_dichat' => 'Belum dichat',
                'dichat' => 'Sudah dichat',
            ];
            foreach ($tab as $k => $label):
                $url = angkatan_url('tes-hasil.php', $angkatan, ['tes' => 'a1', 'saring' => $k, 'cari' => $cari]);
            ?>
                <a class="<?= $saring === $k ? 'aktif' : '' ?>" href="<?= e($url) ?>"><?= e($label) ?></a>
            <?php endforeach; ?>
        </div>

        <form method="get" style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:14px;">
            <input type="hidden" name="saring" value="<?= e($saring) ?>">
            <?php if ($angkatan === 'lama'): ?><input type="hidden" name="angkatan" value="lama"><?php endif; ?>
            <input type="text" name="cari" value="<?= e($cari) ?>" placeholder="Cari nama, email, atau nomor HP" style="flex:1;min-width:220px;">
            <button class="btn btn-outline" type="submit">Cari</button>
            <?php if ($cari !== ''): ?><a class="btn btn-outline" href="<?= e(angkatan_url('tes-hasil.php', $angkatan, ['tes' => 'a1', 'saring' => $saring])) ?>">Bersihkan</a><?php endif; ?>
        </form>

        <?php if (!$daftar): ?>
            <p class="kecil"><?= ($angkatan === 'baru' && $jumlahTesAngkatan['baru'] === 0)
                ? 'Tes ' . e(ANGKATAN_LABEL['baru']) . ' sekarang 30 soal pilihan ganda dan diperiksa di menu Seleksi. Hasil tes angkatan lama ada di tombol ' . e(ANGKATAN_LABEL['lama']) . ' di atas.'
                : 'Belum ada hasil untuk saringan ini.' ?></p>
        <?php else: ?>
        <div style="overflow-x:auto;">
        <table>
            <thead>
            <tr>
                <th style="width:64px;">Foto</th><th>Nama</th><th style="width:150px;">Nomor HP</th><th>Kota</th><th>A</th><th>B</th><th>Esai</th><th>Total</th>
                <th>Status</th><th>Keputusan</th><th style="width:190px;">Chat</th><th></th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($daftar as $b): ?>
                <?php
                $b = tes_baca($b);
                $bend = (array) json_decode((string) $b['bendera'], true);
                $esai = tes_total_esai($b['nilai_esai_arr']);
                $total = (int) $b['nilai_a'] + (int) $b['nilai_b'] + $esai;
                $wa = tes_tautan_wa($b);
                $sudahChat = !empty($b['dichat_pada']);
                ?>
                <tr id="h<?= (int) $b['id'] ?>"<?= $sudahChat ? ' style="background:#F6FBF8;"' : '' ?>>
                    <td><?= tes_foto($b, 48) ?></td>
                    <td>
                        <b><?= e($b['name']) ?></b><br>
                        <span class="kecil"><?= (int) $b['age'] ?> th · <?= ($b['gender'] ?? '') === 'L' ? 'L' : 'P' ?> · <?= e($b['email']) ?></span>
                        <?= $bend ? ' <span class="tanda merah">perlu ditinjau</span>' : '' ?>
                        <?= !empty($b['waktu_habis']) ? ' <span class="tanda oranye">waktu habis</span>' : '' ?>
                        <?= empty($b['photo_path']) ? ' <span class="tanda oranye">tanpa foto</span>' : '' ?>
                    </td>
                    <td>
                        <span class="kecil" style="font-family:ui-monospace,SFMono-Regular,Menlo,monospace;"><?= e(tes_nomor_rapi($b)) ?></span>
                        <?= $wa === '' ? '<br><span class="tanda merah">nomor tidak valid</span>' : '' ?>
                    </td>
                    <td class="kecil"><?= e((string) $b['city']) ?></td>
                    <td><?= (int) $b['nilai_a'] ?></td>
                    <td><?= (int) $b['nilai_b'] ?></td>
                    <td><?= tes_esai_lengkap($b['nilai_esai_arr']) ? $esai : '-' ?></td>
                    <td><span class="nilai <?= tes_warna($total) ?>"><?= $total ?></span></td>
                    <td class="kecil"><?= e(tes_status_label((string) $b['status'])) ?></td>
                    <td class="kecil"><?= e(tes_keputusan_label((string) $b['keputusan'])) ?></td>
                    <td>
                        <?php if ($sudahChat): ?>
                            <span class="tanda hijau">sudah dichat</span>
                            <div class="kecil" style="margin-top:3px;">
                                <?= e(date('j M H:i', strtotime((string) $b['dichat_pada']))) ?><?= !empty($b['dichat_oleh']) ? ' · ' . e((string) $b['dichat_oleh']) : '' ?>
                            </div>
                            <div style="display:flex;gap:6px;flex-wrap:wrap;margin-top:5px;">
                                <?php if ($wa !== ''): ?><a class="tombol-kecil" href="<?= e($wa) ?>" target="_blank" rel="noopener">Chat lagi</a><?php endif; ?>
                                <form method="post" style="display:inline">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="aksi" value="dichat">
                                    <input type="hidden" name="hasil_id" value="<?= (int) $b['id'] ?>">
                                    <input type="hidden" name="nilai" value="0">
                                    <button class="tombol-kecil" type="submit">Batal</button>
                                </form>
                            </div>
                        <?php else: ?>
                            <div style="display:flex;gap:6px;flex-wrap:wrap;align-items:center;">
                                <?php if ($wa !== ''): ?>
                                    <form method="post" style="display:inline" onsubmit="window.open('<?= e($wa) ?>', '_blank', 'noopener');">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="aksi" value="dichat">
                                        <input type="hidden" name="hasil_id" value="<?= (int) $b['id'] ?>">
                                        <input type="hidden" name="nilai" value="1">
                                        <button class="tombol-wa" type="submit">Chat WA</button>
                                    </form>
                                <?php endif; ?>
                                <form method="post" style="display:inline">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="aksi" value="dichat">
                                    <input type="hidden" name="hasil_id" value="<?= (int) $b['id'] ?>">
                                    <input type="hidden" name="nilai" value="1">
                                    <button class="tombol-kecil" type="submit" title="Tandai saja tanpa membuka WhatsApp">Tandai</button>
                                </form>
                            </div>
                        <?php endif; ?>
                    </td>
                    <td style="white-space:nowrap;">
                        <a class="btn btn-outline" style="padding:6px 12px;font-size:13px;" href="tes-hasil.php?id=<?= (int) $b['id'] ?>">Periksa</a>
                        <?php $tahapB = tes_tahap_tolak((string) $b['keputusan']); ?>
                        <?php if (!empty($b['tolak_pada']) || $tahapB !== null): ?>
                            <?php if (!empty($b['tolak_pada'])): ?>
                                <div style="margin-top:6px;">
                                    <span class="tanda merah">belum lolos <?= e(seleksi_tahap_label((string) $b['tolak_tahap'])) ?>, sudah diberi tahu</span>
                                    <div class="kecil" style="margin-top:3px;"><?= e(date('j M H:i', strtotime((string) $b['tolak_pada']))) ?><?= !empty($b['tolak_oleh']) ? ' · ' . e((string) $b['tolak_oleh']) : '' ?></div>
                                    <form method="post" style="display:inline" onsubmit="return confirm('Tarik pengumuman? Pesan belum lolos hilang dari dashboard talent ini.');">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="aksi" value="umumkan">
                                        <input type="hidden" name="hasil_id" value="<?= (int) $b['id'] ?>">
                                        <input type="hidden" name="nilai" value="0">
                                        <button class="tombol-kecil" type="submit">Tarik</button>
                                    </form>
                                </div>
                            <?php else: ?>
                                <form method="post" style="margin-top:6px;" onsubmit="return confirm('Umumkan ke <?= e(addslashes((string) $b['name'])) ?> bahwa dia belum lolos <?= e(seleksi_tahap_label($tahapB)) ?>? Pesannya langsung tampil di dashboard dan halaman tesnya.');">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="aksi" value="umumkan">
                                    <input type="hidden" name="hasil_id" value="<?= (int) $b['id'] ?>">
                                    <input type="hidden" name="nilai" value="1">
                                    <button class="btn btn-outline btn-danger" style="padding:6px 12px;font-size:13px;" type="submit"><?= $tahapB === 'tes' ? 'Umumkan belum lolos' : 'Umumkan belum lolos wawancara' ?></button>
                                </form>
                            <?php endif; ?>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <p class="kecil" style="margin-top:12px;">Menampilkan <?= count($daftar) ?> baris. Nilai total sudah termasuk esai untuk yang sudah dinilai.</p>
        <?php endif; ?>
    </div>

<?php endif; ?>

</div>
</body>
</html>
