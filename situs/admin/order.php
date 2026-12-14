<?php
/**
 * Admin - Order dan konfirmasi pembayaran.
 *
 * Order yang baru dibuat customer berstatus "menunggu pembayaran" dan TIDAK
 * tampil di dashboard talent. Setelah uangnya masuk ke admin lewat WhatsApp,
 * tandai di sini, baru talent melihatnya sebagai order masuk.
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin.php';
require_once __DIR__ . '/../includes/ulasan-ajak.php';
require_once __DIR__ . '/../includes/orders.php';
require_once __DIR__ . '/../includes/refund.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/link-bayar.php';
require_once __DIR__ . '/../includes/booking.php';

$pdo = temancerita_db();
require_admin_login();

$saring = (string) ($_GET['saring'] ?? 'belum');
if (!in_array($saring, ['belum', 'dibayar', 'selesai', 'tidak', 'batal', 'refund', 'semua'], true)) {
    $saring = 'belum';
}
/* Kolom refund ditambahkan otomatis sekali kalau belum ada (lihat refund_siap). */
$adaRefund = refund_siap($pdo);
$cari = trim((string) ($_GET['cari'] ?? ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $id = (int) ($_POST['id'] ?? 0);
    $aksi = (string) ($_POST['aksi'] ?? '');
    $admin = admin_nama_aktif();
    if ($aksi === 'dibayar') {
        $h = order_tandai_dibayar($pdo, $id);
        if ($h['success']) {
            security_log($pdo, 'admin_order_bayar', $admin, 'order #' . $id . ' dikonfirmasi dibayar');
            flash_set('success', 'Order #' . $id . ' dikonfirmasi dibayar. Sekarang tampil di dashboard talent.');
        } else {
            flash_set('error', implode(' ', $h['errors']));
        }
    } elseif ($aksi === 'potong_saldo') {
    /* Customer memilih bayar pakai saldo (30 Nov 2026): saldonya dipotong
       dan ordernya langsung dibayar, dalam satu transaksi. */
    require_once __DIR__ . '/../includes/dompet.php';
    $h = dompet_potong($pdo, $id, $admin);
    if ($h['ok']) {
        security_log($pdo, 'admin_order_saldo', $admin, 'order #' . $id . ' dibayar dari saldo ' . format_rupiah((int) $h['jumlah']));
        flash_set('success', 'Saldo customer dipotong ' . format_rupiah((int) $h['jumlah']) . '. Order #' . $id . ' dibayar dan sekarang tampil di dashboard talent.');
    } else {
        flash_set('error', (string) $h['error']);
    }
} elseif ($aksi === 'tidak') {
        $h = order_tandai_tidak_dibayar($pdo, $id);
        flash_set($h['success'] ? 'success' : 'error', $h['success'] ? 'Order #' . $id . ' ditandai tidak dibayar. Tidak dihitung sebagai pembatalan talent.' : implode(' ', $h['errors']));
    } elseif ($aksi === 'ganti') {
        /* Ganti talent di order yang sudah dibayar: talentnya berhalangan
           tapi tidak menekan Batalkan sendiri. */
        $h = order_ganti_talent($pdo, $id, (int) ($_POST['talent_baru'] ?? 0), $admin, !empty($_POST['kurangi_nyawa']));
        if ($h['success']) {
            $ketNyawa = is_array($h['nyawa']) && !empty($h['nyawa']['berkurang'])
                ? ' Talent lama kehilangan 1 nyawa, sisa ' . (int) $h['nyawa']['nyawa'] . (!empty($h['nyawa']['ditangguhkan']) ? ' (akunnya ditangguhkan).' : '.')
                : ' Nyawa talent lama tidak dikurangi.';
            security_log($pdo, 'admin_order_ganti', $admin, 'order #' . $id . ' diganti talentnya jadi #' . (int) $h['order_id'] . (!empty($_POST['kurangi_nyawa']) ? ', nyawa dikurangi' : ', tanpa hukuman'));
            flash_set('success', 'Talent order #' . $id . ' diganti. Order pengganti #' . (int) $h['order_id'] . ' sudah tampil di dashboard talent barunya.' . $ketNyawa . ' Kabari customernya lewat tombol Chat.');
        } else {
            flash_set('error', implode(' ', $h['errors']));
        }
    } elseif ($aksi === 'refund') {
        /* Uang customer dikembalikan. Alasan menentukan nyawa talent. */
        if (empty($_POST['sudah_transfer'])) {
            flash_set('error', 'Centang dulu bahwa uangnya sudah atau akan ditransfer balik ke customer.');
        } else {
            $h = order_refund($pdo, $id, (string) ($_POST['alasan'] ?? ''), (string) ($_POST['catatan'] ?? ''), $admin);
            if ($h['success']) {
                $ketNyawa = is_array($h['nyawa']) && !empty($h['nyawa']['berkurang'])
                    ? ' Talent kehilangan 1 nyawa, sisa ' . (int) $h['nyawa']['nyawa'] . (!empty($h['nyawa']['ditangguhkan']) ? ' (akunnya ditangguhkan).' : '.')
                    : ' Nyawa talent tidak berubah.';
                security_log($pdo, 'admin_order_refund', $admin, 'order #' . $id . ' direfund ' . format_rupiah($h['jumlah']) . ', alasan ' . (string) ($_POST['alasan'] ?? ''));
                flash_set('success', 'Refund order #' . $id . ' (' . format_rupiah($h['jumlah']) . ') tercatat.' . (!empty($h['ke_saldo']) ? ' Uangnya sudah kembali ke saldo customer, tidak perlu transfer.' : '') . $ketNyawa . ' Kabari customernya lewat tombol Chat.');
            } else {
                flash_set('error', implode(' ', $h['errors']));
            }
        }
    } elseif ($aksi === 'alihkan') {
        /* Order dibatalkan talent padahal customer sudah bayar: dibuatkan
           order pengganti untuk talent lain. Lihat order_alihkan(). */
        $h = order_alihkan($pdo, $id, (int) ($_POST['talent_baru'] ?? 0), $admin);
        if ($h['success']) {
            security_log($pdo, 'admin_order_alih', $admin, 'order #' . $id . ' dialihkan jadi #' . (int) $h['order_id']);
            flash_set('success', 'Order #' . $id . ' dialihkan. Order pengganti #' . (int) $h['order_id'] . ' sudah tampil di dashboard talent barunya. Kabari customernya lewat tombol Chat.');
        } else {
            flash_set('error', implode(' ', $h['errors']));
        }
    }
    redirect('order.php?saring=' . urlencode($saring) . ($cari !== '' ? '&cari=' . urlencode($cari) : ''));
}

$kedaluwarsa = order_kedaluwarsa_otomatis($pdo, 24);
try {
    booking_periksa_semua($pdo, 20);
} catch (Throwable $e) {
    error_log('[booking] periksa: ' . $e->getMessage());
}
$flash = flash_get();

$peta = [
    'belum'   => "o.status = 'awaiting_payment'",
    'dibayar' => "o.status = 'pending'",
    'selesai' => "o.status = 'completed'",
    'tidak'   => "o.status = 'expired'",
    'batal'   => "o.status = 'cancelled'" . ($adaRefund ? ' AND o.refund_pada IS NULL' : ''),
    'refund'  => $adaRefund ? 'o.refund_pada IS NOT NULL' : '1=0',
    'semua'   => '1=1',
];
$where = [$peta[$saring]];
$param = [];
if ($cari !== '') {
    $where[] = '(c.name LIKE ? OR c.phone LIKE ? OR t.name LIKE ? OR o.id = ?)';
    $k = '%' . $cari . '%';
    array_push($param, $k, $k, $k, (int) $cari);
}
/* Order yang sudah mengunggah bukti QRIS naik ke paling atas di saringan
   Menunggu pembayaran, karena itulah yang siap dikonfirmasi sekarang.
   Kalau kolomnya belum ada (migrasi belum dijalankan), urutan biasa. */
$urutBukti = '';
try {
    $pdo->query('SELECT bukti_bayar FROM orders LIMIT 0');
    $urutBukti = '(o.bukti_bayar IS NULL), ';
try {
    $pdo->query('SELECT bayar_saldo_pada FROM orders LIMIT 0');
    $urutBukti = '(o.bukti_bayar IS NULL AND o.bayar_saldo_pada IS NULL), ';
} catch (Throwable $eSaldo) {
}
} catch (Throwable $e) {
    $urutBukti = '';
}
/* Kolom pembatalan dan pengalihan (16 Nov 2026). Sebelum migrasinya
   dijalankan, halaman ini tetap jalan tanpa keterangan itu. */
$adaAlih = true;
try {
    $pdo->query('SELECT dibatalkan_oleh, dialihkan_ke, dialihkan_dari FROM orders LIMIT 0');
} catch (Throwable $e) {
    $adaAlih = false;
}
$perluAlih = 0;
$kandidatAlih = [];
$namaTalentOrder = [];
if ($adaAlih) {
    $perluAlih = (int) $pdo->query("SELECT COUNT(*) FROM orders WHERE status = 'cancelled' AND dibatalkan_oleh IN ('talent', 'admin') AND dialihkan_ke IS NULL" . ($adaRefund ? ' AND refund_pada IS NULL' : ''))->fetchColumn();
}
$stmt = $pdo->prepare(
    "SELECT o.*, c.name AS customer_name, c.phone AS customer_phone, c.email AS customer_email, c.tamu AS customer_tamu, t.name AS talent_name, t.photo_path,
            EXISTS(SELECT 1 FROM ratings r WHERE r.order_id = o.id) AS sudah_dinilai
       FROM orders o JOIN customers c ON c.id = o.customer_id JOIN talents t ON t.id = o.talent_id
      WHERE " . implode(' AND ', $where) . "
      ORDER BY " . ($saring === 'belum' ? $urutBukti : '') . ($saring === 'batal' && $adaAlih ? "(o.dibatalkan_oleh IS NOT NULL AND o.dialihkan_ke IS NULL) DESC, " : '') . "o.id DESC LIMIT 300"
);
$stmt->execute($param);
$daftar = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* Untuk tiap order yang perlu dialihkan: daftar talent pengganti yang sedang
   online dan membuka layanannya. Untuk yang sudah dialihkan: nama talent di
   order penggantinya, supaya keterangannya bisa dibaca tanpa membuka order lain. */
if ($adaAlih) {
    $idTerkait = [];
    foreach ($daftar as $o) {
        /* Kandidat pengganti dihitung untuk yang perlu dialihkan dan untuk
           order dibayar yang masih bisa diganti talentnya. */
        if (order_perlu_dialihkan($o) || $o['status'] === 'pending') {
            $kandidatAlih[(int) $o['id']] = order_kandidat_alih($pdo, $o);
        }
        foreach (['dialihkan_ke', 'dialihkan_dari'] as $kol) {
            if (!empty($o[$kol])) { $idTerkait[(int) $o[$kol]] = true; }
        }
    }
    if ($idTerkait) {
        $q = $pdo->query('SELECT o.id, t.name FROM orders o JOIN talents t ON t.id = o.talent_id WHERE o.id IN (' . implode(',', array_map('intval', array_keys($idTerkait))) . ')');
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $b) { $namaTalentOrder[(int) $b['id']] = (string) $b['name']; }
    }
}

$angka = $pdo->query(
    "SELECT
        SUM(status = 'awaiting_payment') AS belum,
        SUM(status = 'pending') AS dibayar,
        SUM(status = 'completed') AS selesai,
        SUM(status = 'expired') AS tidak,
        SUM(status = 'cancelled'" . ($adaRefund ? ' AND refund_pada IS NULL' : '') . ") AS batal,
        " . ($adaRefund ? 'SUM(refund_pada IS NOT NULL)' : '0') . " AS refund,
        COALESCE(SUM(CASE WHEN status IN ('pending','completed') AND paid_at >= DATE_FORMAT(NOW(), '%Y-%m-01') THEN total_price ELSE 0 END), 0) AS omzet_bulan
     FROM orders"
)->fetch(PDO::FETCH_ASSOC) ?: [];

function od_wa(array $o): string
{
    $nomor = normalize_id_phone((string) ($o['customer_phone'] ?? ''));
    if ($nomor === null) {
        return '';
    }
    $nama = explode(' ', trim((string) $o['customer_name']))[0] ?: 'kak';
    $pesan = 'Halo ' . $nama . ', ini admin TemanCerita soal order #' . (int) $o['id'] . ' (' . order_service_label($o, false) . ' dengan ' . $o['talent_name'] . ', ' . format_rupiah((int) $o['total_price']) . ').';

    return 'https://wa.me/' . $nomor . '?text=' . rawurlencode($pesan);
}

/**
 * Tombol WhatsApp khusus mengajak menilai.
 *
 * Muncul hanya untuk order yang sudah selesai dan belum dinilai. Pemesan
 * tamu tidak punya email sungguhan jadi ajakan otomatisnya terlewat; ini
 * jalur susulannya, dan buat customer biasa berguna kalau emailnya gagal.
 */
function od_wa_ulasan(array $o): string
{
    if ((string) ($o['status'] ?? '') !== 'completed' || !empty($o['sudah_dinilai'])) {
        return '';
    }
    $nomor = normalize_id_phone((string) ($o['customer_phone'] ?? ''));
    if ($nomor === null) {
        return '';
    }
    return 'https://wa.me/' . $nomor . '?text=' . rawurlencode(ulasan_pesan_wa($o));
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><meta name="robots" content="noindex">
<title>Order | Admin TemanCerita</title>
<link rel="stylesheet" href="../assets/css/style.css?v=<?= (int) @filemtime(__DIR__ . '/../assets/css/style.css') ?>">
<style>
body{margin:0;}
body{background:#F5F7FC;}
.wrap{max-width:1140px;margin:0 auto;padding:26px 20px 70px;}
.judul{display:flex;flex-wrap:wrap;gap:12px;align-items:center;justify-content:space-between;margin-bottom:20px;}
.judul h1{margin:0;font-size:25px;color:#0F2D8A;}
.kecil{color:#6B7280;font-size:12.5px;}
.kartu{background:#fff;border:1px solid #E5E9F5;border-radius:14px;padding:20px 22px;margin-bottom:16px;}
.alert{padding:12px 16px;border-radius:12px;margin-bottom:16px;font-size:14px;}
.alert-success{background:#D3F2DD;color:#12633A;}.alert-error{background:#FBD5D5;color:#8A1C1C;}
.angka{display:grid;gap:12px;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));margin-bottom:16px;}
.angka div{background:#fff;border:1px solid #E5E9F5;border-radius:14px;padding:14px 16px;}
.angka b{display:block;font-size:22px;color:#0F2D8A;}
.angka div.oranye b{color:#9A5B00;}
.angka span{font-size:12.5px;color:#6B7280;}
.saring{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:14px;}
.saring a{font-size:13px;padding:7px 13px;border-radius:999px;border:1px solid #D5DCEA;color:#33415C;text-decoration:none;background:#fff;}
.saring a.aktif{background:#0F2D8A;border-color:#0F2D8A;color:#fff;}
input[type=text]{padding:9px 12px;border:1px solid #D5DCEA;border-radius:10px;font-size:14px;font-family:inherit;}
table{width:100%;border-collapse:collapse;font-size:13.5px;}
td,th{padding:10px 8px;border-bottom:1px solid #EEF1F8;text-align:left;vertical-align:top;}
th{font-size:12px;text-transform:uppercase;letter-spacing:.4px;color:#6B7280;}
.tanda{display:inline-block;font-size:11.5px;padding:3px 9px;border-radius:999px;background:#EEF2FB;color:#33415C;white-space:nowrap;}
.tanda.hijau{background:#D3F2DD;color:#12633A;}.tanda.kuning{background:#FCEBCF;color:#9A5B00;}.tanda.merah{background:#FBD5D5;color:#8A1C1C;}.tanda.biru{background:#DCE7FF;color:#1240A8;}
.tombol-kecil{font-size:12px;padding:5px 10px;border-radius:8px;border:1px solid #D5DCEA;background:#fff;color:#33415C;cursor:pointer;font-family:inherit;text-decoration:none;display:inline-block;}
/* Minta ulasan dibedakan warnanya supaya kelihatan di antara tombol Chat yang
   putih semua. Biru tua di atas biru muda, kontrasnya 8,6:1. */
.tombol-ulasan{background:#DCE8FF;border-color:#A9C4F4;color:#10306F;font-weight:600;}
.tombol-ulasan:hover{background:#C9DCFF;}
.tombol-hijau{font-size:12px;padding:6px 11px;border-radius:8px;border:1px solid #12633A;background:#12633A;color:#fff;cursor:pointer;font-family:inherit;font-weight:600;}
.tombol-abu{font-size:12px;padding:5px 10px;border-radius:8px;border:1px solid #D5DCEA;background:#fff;color:#6B7280;cursor:pointer;font-family:inherit;}
.baris-belum{background:#FFFBF3;}
/* Bukti QRIS masuk: biru tua di atas biru muda (8,6:1), sama dengan tombol
   Minta ulasan, supaya mata langsung tertuju ke baris yang siap dikonfirmasi. */
.tanda.bukti{margin-top:6px;background:#DCE8FF;color:#10306F;font-weight:700;text-decoration:none;}
.tanda.bukti:hover{background:#C9DCFF;}
.baris-bukti{background:#F2F6FF;}
.tanda.alih{background:#FBD5D5;color:#8A1C1C;font-weight:800;}
.tanda.alih-ok{background:#DCE8FF;color:#10306F;}
.baris-alih{background:#FFF4F4;}
.ket-alih{display:block;margin-top:5px;font-size:12px;line-height:1.5;color:#8A1C1C;max-width:210px;}
.ket-alih.ok{color:#33415C;}
.form-alih{display:flex;gap:6px;flex-wrap:wrap;width:100%;}
.form-alih select{flex:1;min-width:120px;padding:6px 8px;border:1px solid #D5DCEA;border-radius:8px;font-size:12.5px;font-family:inherit;}
.tanda.saldo{background:#D3F2DD;color:#0F5132;font-weight:800;}
.tanda.refund{background:#EDE3FF;color:#4A1D96;font-weight:800;}
.ket-alih.refund{color:#4A1D96;}
.tombol-refund{color:#8A1C1C !important;border-color:#E0837C !important;}
.form-refund{display:flex;flex-direction:column;gap:6px;width:100%;margin-top:6px;max-width:260px;}
.form-refund input[type=text]{padding:6px 8px;border:1px solid #D5DCEA;border-radius:8px;font-size:12.5px;font-family:inherit;}
.pilih-alasan{display:block;font-size:12.5px;line-height:1.4;}
.tombol-merah{background:#B3261E;color:#fff;border:0;border-radius:8px;padding:7px 12px;font-size:12.5px;font-weight:600;cursor:pointer;font-family:inherit;}
.ganti-talent{width:100%;}
.ganti-talent summary{list-style:none;cursor:pointer;display:inline-block;}
.ganti-talent summary::-webkit-details-marker{display:none;}
.ganti-talent[open] summary{margin-bottom:6px;}
.cek-nyawa{display:flex;align-items:center;gap:6px;width:100%;font-size:12px;color:#33415C;font-weight:500;margin:0;}
.cek-nyawa input{width:15px;height:15px;}
.peringatan-alih{background:#FFF1F1;border:1px solid #F1B5B5;color:#8A1C1C;border-radius:12px;padding:12px 16px;margin:14px 0;font-size:14px;line-height:1.6;}
.peringatan-alih a{color:#8A1C1C;font-weight:700;}
.catatan{background:#FFF7E8;border:1px solid #E9C9A4;border-radius:12px;padding:14px 16px;font-size:13.5px;color:#9A5B00;line-height:1.7;}
</style>
</head>
<body>
<?php $navAktif = 'order'; require __DIR__ . '/../includes/admin-nav.php'; ?>
<div class="wrap">
    <div class="judul">
        <div>
            <h1>Order</h1>
            <div class="kecil">Talent hanya melihat order yang sudah kamu konfirmasi dibayar. Yang tidak dibayar dalam 24 jam ditutup otomatis<?= $kedaluwarsa ? ' (' . $kedaluwarsa . ' baru saja ditutup)' : '' ?>.</div>
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap">
            <?php if (admin_halaman_boleh('penarikan.php') && admin_boleh_uang()): ?><a class="btn btn-outline" href="penarikan.php">Penarikan Saldo</a><?php endif; ?>
        </div>
    </div>

    <?php if ($flash): ?><div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div><?php endif; ?>

    <?php if ($perluAlih > 0): ?>
        <div class="peringatan-alih"><b><?= $perluAlih ?> order talentnya berhalangan dan belum dialihkan.</b> Customernya sudah bayar dan sedang menunggu. <a href="order.php?saring=batal">Lihat dan alihkan ke talent lain</a>.</div>
    <?php endif; ?>

    <div class="angka">
        <div class="<?= (int) ($angka['belum'] ?? 0) > 0 ? 'oranye' : '' ?>"><b><?= (int) ($angka['belum'] ?? 0) ?></b><span>Menunggu pembayaran</span></div>
        <div><b><?= (int) ($angka['dibayar'] ?? 0) ?></b><span>Dibayar, menunggu sesi</span></div>
        <div><b><?= (int) ($angka['selesai'] ?? 0) ?></b><span>Selesai</span></div>
        <div><b><?= (int) ($angka['tidak'] ?? 0) ?></b><span>Tidak dibayar</span></div>
        <?php if (admin_boleh_uang()): ?>
            <?php /* Omzet adalah angka tingkat usaha, bukan alat kerja harian.
                     Staf tetap melihat nilai tiap order, karena tanpa itu dia
                     tidak bisa mengonfirmasi pembayaran. */ ?>
            <div><b><?= e(format_rupiah((int) ($angka['omzet_bulan'] ?? 0))) ?></b><span>Omzet dibayar bulan ini</span></div>
        <?php endif; ?>
    </div>

    <div class="kartu">
        <div class="saring">
            <?php foreach (['belum' => 'Menunggu pembayaran', 'dibayar' => 'Sudah dibayar', 'selesai' => 'Selesai', 'tidak' => 'Tidak dibayar', 'batal' => 'Dibatalkan talent', 'refund' => 'Refund (' . (int) ($angka['refund'] ?? 0) . ')', 'semua' => 'Semua'] as $k => $label): ?>
                <a class="<?= $saring === $k ? 'aktif' : '' ?>" href="order.php?saring=<?= e($k) ?><?= $cari !== '' ? '&cari=' . urlencode($cari) : '' ?>"><?= e($label) ?></a>
            <?php endforeach; ?>
        </div>
        <form method="get" style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:14px">
            <input type="hidden" name="saring" value="<?= e($saring) ?>">
            <input type="text" name="cari" value="<?= e($cari) ?>" placeholder="Cari nama customer, nomor HP, nama talent, atau nomor order" style="flex:1;min-width:260px">
            <button class="btn btn-outline" type="submit">Cari</button>
        </form>

        <?php if (!$daftar): ?>
            <p class="kecil">Tidak ada order di saringan ini.</p>
        <?php else: ?>
        <div style="overflow-x:auto">
        <table>
            <thead><tr><th>#</th><th>Customer</th><th>Talent</th><th>Layanan</th><th>Harga</th><th>Dibuat</th><th>Status</th><th style="width:230px">Tindakan</th></tr></thead>
            <tbody>
            <?php foreach ($daftar as $o): ?>
                <?php $perlu = $adaAlih && order_perlu_dialihkan($o); ?>
                <tr class="<?= $perlu ? 'baris-alih' : ($o['status'] === 'awaiting_payment' ? ((!empty($o['bukti_bayar']) || !empty($o['bayar_saldo_pada'])) ? 'baris-bukti' : 'baris-belum') : '') ?>">
                    <td class="kecil">#<?= (int) $o['id'] ?></td>
                    <td><b><?= e($o['customer_name']) ?></b><?php if ((int) ($o['customer_tamu'] ?? 0) === 1): ?> <span class="tanda kuning" style="font-size:10.5px">TAMU</span><?php endif; ?><br><span class="kecil"><?= e($o['customer_phone']) ?></span></td>
                    <td><div style="display:flex;gap:8px;align-items:center"><?= foto_talent(['name' => $o['talent_name'], 'photo_path' => $o['photo_path']], 30, '../') ?><span><?= e($o['talent_name']) ?></span></div></td>
                    <td class="kecil"><?= e(order_service_label($o, false)) ?><br><?= e(durasi_label((int) $o['duration_minutes'], (string) ($o['service_code'] ?? 'chat'))) ?></td>
                    <td><b><?= e(format_rupiah((int) $o['total_price'])) ?></b><?php if ((int) ($o['diskon_persen'] ?? 0) > 0): ?><br><span class="kecil">harga asli <?= e(format_rupiah((int) $o['harga_asli'])) ?>, potongan <?= (int) $o['diskon_persen'] ?>%</span><?php endif; ?><?php if ($o['talent_persen'] !== null && admin_boleh_uang()): ?><br><span class="kecil">talent <?= (int) $o['talent_persen'] ?>% dari harga asli</span><?php endif; ?></td>
                    <td class="kecil"><?= e(date('j M H:i', strtotime((string) $o['created_at']))) ?><?php if (!empty($o['paid_at'])): ?><br>bayar <?= e(date('j M H:i', strtotime((string) $o['paid_at']))) ?><?php endif; ?></td>
                    <td><span class="tanda <?= ['awaiting_payment' => 'kuning', 'pending' => 'biru', 'completed' => 'hijau', 'cancelled' => 'merah', 'expired' => ''][$o['status']] ?? '' ?>"><?= e(booking_status_label($o)) ?></span><?php if (!empty($o['jadwal_mulai'])): ?><br><small>📅 <?= e(booking_ringkas($o)) ?></small><?php endif; ?>
                        <?php if ($adaRefund && order_sudah_refund($o)): ?>
                            <br><span class="tanda refund">REFUND</span>
                            <span class="ket-alih refund"><?= e(refund_keterangan($o)) ?></span>
                        <?php endif; ?>
                        <?php if ($perlu): ?>
                            <br><span class="tanda alih"><?= ($o['dibatalkan_oleh'] ?? '') === 'admin' ? 'TALENT BERHALANGAN' : 'DICANCEL TALENT' ?></span>
                            <span class="ket-alih"><?= ($o['dibatalkan_oleh'] ?? '') === 'admin' ? e($o['talent_name']) . ' berhalangan' : 'Order dicancel ' . e($o['talent_name']) ?><?= !empty($o['dibatalkan_pada']) ? ' pada ' . e(date('j M H:i', strtotime((string) $o['dibatalkan_pada']))) : '' ?>. Customer sudah bayar, order akan dialihkan ke talent lain.</span>
                        <?php elseif ($adaAlih && !empty($o['dialihkan_ke'])): ?>
                            <br><span class="tanda alih-ok">DIALIHKAN</span>
                            <span class="ket-alih ok">Dicancel <?= e($o['talent_name']) ?>, sudah dialihkan ke <?= e($namaTalentOrder[(int) $o['dialihkan_ke']] ?? 'talent lain') ?> (order #<?= (int) $o['dialihkan_ke'] ?>).</span>
                        <?php elseif ($adaAlih && !empty($o['dialihkan_dari'])): ?>
                            <span class="ket-alih ok">Pengganti order #<?= (int) $o['dialihkan_dari'] ?> yang dicancel <?= e($namaTalentOrder[(int) $o['dialihkan_dari']] ?? 'talent sebelumnya') ?>.</span>
                        <?php endif; ?>
                        <?php if (!empty($o['bayar_saldo_pada'])): ?>
<br><span class="tanda saldo"><?= !empty($o['saldo_dipotong_pada']) ? 'DIBAYAR SALDO' : 'SALDO' ?></span>
<?php if (empty($o['saldo_dipotong_pada']) && $o['status'] === 'awaiting_payment'): ?><span class="ket-alih ok">Customer memilih bayar pakai saldo, saldonya sudah ditahan. Tekan Potong saldo.</span><?php endif; ?>
<?php endif; ?>
<?php if (!empty($o['bukti_bayar'])): ?>
                            <br><a class="tanda bukti" href="lihat-bukti.php?o=<?= (int) $o['id'] ?>" target="_blank" rel="noopener" title="Diunggah <?= e(date('j M H:i', strtotime((string) $o['bukti_diunggah']))) ?>"><?= $o['status'] === 'awaiting_payment' ? 'BUKTI MASUK' : 'lihat bukti' ?></a>
                        <?php endif; ?>
                    </td>
                    <td>
                        <div style="display:flex;gap:6px;flex-wrap:wrap">
                        <?php $mintaSaldo = !empty($o['bayar_saldo_pada']) && empty($o['saldo_dipotong_pada']) && $o['status'] === 'awaiting_payment'; ?>
<?php if ($mintaSaldo): ?>
<form method="post" style="display:inline" onsubmit="return confirm('Potong saldo customer <?= e(format_rupiah((int) $o['total_price'])) ?> untuk order #<?= (int) $o['id'] ?>? Setelah ini order dianggap dibayar dan talent melihatnya.')">
<?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $o['id'] ?>"><input type="hidden" name="aksi" value="potong_saldo">
<button type="submit" class="tombol-hijau">Potong saldo</button>
</form>
<?php endif; ?>
<?php if (!$mintaSaldo && in_array($o['status'], ['awaiting_payment', 'expired'], true)): ?>
                            <form method="post" style="display:inline" onsubmit="return confirm('Uang untuk order #<?= (int) $o['id'] ?> (<?= e(format_rupiah((int) $o['total_price'])) ?>) sudah masuk<?= !empty($o['bukti_bayar']) ? ' dan cocok dengan bukti yang diunggah' : '' ?>? Setelah ini talent melihat ordernya.')">
                                <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $o['id'] ?>"><input type="hidden" name="aksi" value="dibayar">
                                <button type="submit" class="tombol-hijau">Sudah dibayar</button>
                            </form>
                        <?php endif; ?>
                        <?php if ($o['status'] === 'awaiting_payment'): ?>
                            <form method="post" style="display:inline">
                                <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $o['id'] ?>"><input type="hidden" name="aksi" value="tidak">
                                <button type="submit" class="tombol-abu">Tidak dibayar</button>
                            </form>
                        <?php endif; ?>
                        <?php if ($perlu): $kd = $kandidatAlih[(int) $o['id']] ?? []; ?>
                            <?php if ($kd): ?>
                            <form method="post" class="form-alih" onsubmit="return confirm('Alihkan order #<?= (int) $o['id'] ?> ke talent yang dipilih? Pastikan talentnya sudah bersedia.')">
                                <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $o['id'] ?>"><input type="hidden" name="aksi" value="alihkan">
                                <select name="talent_baru" required aria-label="Talent pengganti">
                                    <option value="">Pilih talent pengganti</option>
                                    <?php foreach ($kd as $k): ?><option value="<?= (int) $k['id'] ?>"><?= e($k['name']) ?></option><?php endforeach; ?>
                                </select>
                                <button type="submit" class="tombol-hijau">Alihkan</button>
                            </form>
                            <?php else: ?>
                                <span class="kecil">Belum ada talent online yang membuka layanan ini.</span>
                            <?php endif; ?>
                        <?php endif; ?>
                        <?php if ($adaAlih && $o['status'] === 'pending'): $kg = $kandidatAlih[(int) $o['id']] ?? []; ?>
                            <details class="ganti-talent">
                                <summary class="tombol-kecil">Ganti talent</summary>
                                <?php if ($kg): ?>
                                <form method="post" class="form-alih" onsubmit="return confirm('Ganti talent order #<?= (int) $o['id'] ?>? Order <?= e(addslashes((string) $o['talent_name'])) ?> dibatalkan dan dibuatkan order baru untuk talent pengganti. Pastikan penggantinya sudah bersedia.')">
                                    <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $o['id'] ?>"><input type="hidden" name="aksi" value="ganti">
                                    <select name="talent_baru" required aria-label="Talent pengganti">
                                        <option value="">Pilih talent pengganti</option>
                                        <?php foreach ($kg as $k): ?><option value="<?= (int) $k['id'] ?>"><?= e($k['name']) ?></option><?php endforeach; ?>
                                    </select>
                                    <label class="cek-nyawa"><input type="checkbox" name="kurangi_nyawa" value="1" checked> Kurangi 1 nyawa <?= e($o['talent_name']) ?></label>
                                    <button type="submit" class="tombol-hijau">Ganti</button>
                                </form>
                                <?php else: ?>
                                    <span class="kecil">Belum ada talent online lain yang membuka layanan ini.</span>
                                <?php endif; ?>
                            </details>
                        <?php endif; ?>
                        <?php if ($adaRefund && order_bisa_refund($o)): $dariBatal = order_refund_dari_batal($o); ?>
                            <details class="ganti-talent refund-box">
                                <summary class="tombol-kecil tombol-refund">Refund</summary>
                                <form method="post" class="form-refund" onsubmit="return confirm('Catat refund order #<?= (int) $o['id'] ?>: <?= e(format_rupiah((int) $o['total_price'])) ?> dikembalikan ke <?= e(addslashes((string) $o['customer_name'])) ?>?<?= $o['status'] === 'completed' ? ' Bagian talent dari order ini ikut keluar dari saldonya.' : '' ?> Ordernya jadi batal dan tidak bisa dikembalikan.')">
                                    <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $o['id'] ?>"><input type="hidden" name="aksi" value="refund">
                                    <?php if ($dariBatal): ?>
                                        <input type="hidden" name="alasan" value="berhalangan">
                                        <span class="kecil">Customer memilih uangnya kembali daripada diganti talent lain. Nyawa <?= e($o['talent_name']) ?> sudah dikurangi waktu membatalkan, tidak dikurangi lagi.</span>
                                    <?php else: ?>
                                        <span class="kecil"><b>Alasan refund</b></span>
                                        <?php foreach (REFUND_ALASAN as $kunciAlasan => $al): ?>
                                            <label class="pilih-alasan"><input type="radio" name="alasan" value="<?= e($kunciAlasan) ?>" required> <?= e($al['label']) ?> <span class="kecil">(<?= e($al['ket']) ?>)</span></label>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                    <input type="text" name="catatan" maxlength="255" placeholder="Catatan, misalnya: transfer DANA 0812xxxx">
                                    <?php if (!empty($o['saldo_dipotong_pada'])): ?>
<input type="hidden" name="sudah_transfer" value="1">
<span class="kecil" style="color:#12633A">Dibayar pakai saldo: <?= e(format_rupiah((int) $o['total_price'])) ?> otomatis kembali ke saldo customer, tidak perlu transfer.</span>
<?php else: ?>
<label class="cek-nyawa"><input type="checkbox" name="sudah_transfer" value="1" required> Uang <?= e(format_rupiah((int) $o['total_price'])) ?> sudah/akan saya transfer balik ke customer</label>
<?php endif; ?>
                                    <?php if ($o['status'] === 'completed'): ?><span class="kecil" style="color:#8A1C1C">Order ini sudah selesai: bagian talent ikut keluar dari saldonya.</span><?php endif; ?>
                                    <button type="submit" class="tombol-merah">Catat refund</button>
                                </form>
                            </details>
                        <?php endif; ?>
                        <?php if ($o['status'] === 'awaiting_payment' && empty($o['bukti_bayar']) && !$mintaSaldo && ($nomorLb = normalize_id_phone((string) ($o['customer_phone'] ?? ''))) !== null): ?><a class="tombol-kecil tombol-ulasan" href="<?= e('https://wa.me/' . $nomorLb . '?text=' . rawurlencode(link_bayar_pesan($o))) ?>" target="_blank" rel="noopener" title="Kirim link halaman pesanan ke customer supaya dia bayar QRIS dan unggah bukti sendiri">Kirim link bayar</a><?php endif; ?>
<?php $wa = od_wa($o); if ($wa !== ''): ?><a class="tombol-kecil" href="<?= e($wa) ?>" target="_blank" rel="noopener">Chat</a><?php endif; ?>
                        <?php $waU = od_wa_ulasan($o); if ($waU !== ''): ?><a class="tombol-kecil tombol-ulasan" href="<?= e($waU) ?>" target="_blank" rel="noopener" title="Ajak customer memberi rating lewat WhatsApp">Minta ulasan</a><?php endif; ?>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <p class="kecil" style="margin-top:10px">Menampilkan <?= count($daftar) ?> baris.</p>
        <?php endif; ?>
    </div>

    <div class="catatan">
        <b>Ganti talent.</b> Kalau talent berhalangan mengambil order yang sudah dibayar (sakit, tidak merespons, atau mengabari lewat chat), buka saringan <b>Sudah dibayar</b>, tekan <b>Ganti talent</b> di barisnya, pilih pengganti yang sedang online, lalu tekan Ganti. Centang <i>Kurangi 1 nyawa</i> kalau ini kelalaian talentnya; lepas centangnya untuk halangan yang bisa dimaklumi, supaya nyawa dan syarat levelnya tidak kena.<br><br>
        <b>Order dicancel talent.</b> Talent yang membatalkan order yang sudah dibayar kehilangan 1 dari 3 nyawa, dan barisnya muncul merah di saringan <b>Dibatalkan talent</b> dengan tanda <b>DICANCEL TALENT</b>. Pilih talent pengganti yang sedang online lalu tekan Alihkan: sistem membuat order baru untuk talent itu dengan harga yang sama, dan order lamanya tetap tercatat batal. Kabari customernya lewat tombol Chat. Nyawa talent dipulihkan dari halaman Talent Aktif.<br><br>
        <b>Refund.</b> Kalau uang customer harus dikembalikan, transfer dulu uangnya (DANA, GoPay, atau rekening customer), lalu tekan <b>Refund</b> di baris ordernya. Pilih alasannya: <i>Ngobrolnya tidak cocok</i> tidak mengurangi nyawa talent dan tidak dihitung pembatalan, sedangkan <i>Talent berhalangan</i> mengurangi 1 nyawa. Order yang sudah selesai juga bisa direfund, dan bagian talentnya ikut keluar dari saldo. Semua refund tercatat di saringan <b>Refund</b>.<br><br>
        <b>Bayar pakai saldo.</b> Baris bertanda <b>SALDO</b> berarti customer memilih bayar dari Dompet Saldo dan saldonya sudah ditahan. Tekan <b>Potong saldo</b>, ordernya langsung dibayar. Kalau nanti direfund, uangnya otomatis kembali ke saldo customer. Isi saldo diproses di menu <a href="dompet.php">Dompet Saldo</a>.<br><br>
<b>Kirim link bayar.</b> Customer langganan sering langsung chat admin dan minta cara bayar. Di saringan Menunggu pembayaran, tekan <b>Kirim link bayar</b> di barisnya: WhatsApp terbuka dengan pesan berisi link halaman pesanannya. Pemesan tamu bisa membuka link itu dari HP mana pun tanpa login, bayar QRIS, lalu unggah buktinya sendiri, jadi barisnya otomatis jadi BUKTI MASUK. Customer yang punya akun diminta masuk dulu, lalu bisa bayar QRIS atau pakai saldo.<br><br>
<b>Bukti QRIS.</b> Kalau pembayaran QRIS menyala, customer membayar ke QRIS dan mengunggah tangkapan layarnya. Barisnya jadi biru dengan tanda <b>BUKTI MASUK</b> dan naik ke paling atas. Buka buktinya, cocokkan nominal dan jamnya dengan mutasi, lalu tekan Sudah dibayar. Order yang sudah ada buktinya tidak ditutup otomatis.<br><br>
        <b>Alurnya sekarang.</b> Customer menekan Pesan, ordernya tercatat sebagai menunggu pembayaran, lalu dia diarahkan ke WhatsApp admin. Kalau dia cuma tanya-tanya, biarkan saja, dalam 24 jam ordernya tertutup sendiri dan talent tidak pernah melihatnya. Kalau dia benar-benar bayar, tekan Sudah dibayar, dan saat itu juga ordernya muncul di dashboard talent sebagai order masuk. Menekan Pesan berkali-kali untuk talent dan layanan yang sama tidak lagi membuat order baru, cukup satu.
    </div>
</div>
</body>
</html>
