<?php
/**
 * Admin - Dompet Saldo customer (30 Nov 2026). Logikanya di includes/dompet.php.
 *
 * Yang dikerjakan di sini:
 * - Isi saldo yang buktinya sudah masuk: cocokkan dengan mutasi, Terima atau Tolak.
 * - Order yang customernya memilih bayar pakai saldo: tautan ke halaman Order,
 *   tempat tombol Potong saldo berada.
 * - Daftar saldo customer dan riwayat mutasi terbaru.
 * - Koreksi manual, khusus pemilik.
 *
 * Pemilik, staf, dan Admin order boleh membuka halaman ini, karena isi saldo
 * itu pembayaran customer, sama seperti konfirmasi order.
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/qris.php';
require_once __DIR__ . '/../includes/orders.php';
require_once __DIR__ . '/../includes/dompet.php';

$pdo = temancerita_db();
require_admin_login();
$siap = dompet_siap($pdo);
$admin = admin_nama_aktif();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $aksi = (string) ($_POST['aksi'] ?? '');
    $id = (int) ($_POST['id'] ?? 0);
    if ($aksi === 'terima') {
        $h = dompet_topup_terima($pdo, $id, $admin);
        if ($h['ok']) {
            security_log($pdo, 'admin_dompet_terima', $admin, 'isi saldo #' . $id . ' ' . format_rupiah((int) $h['nominal']) . ((int) $h['bonus'] > 0 ? ' + bonus ' . format_rupiah((int) $h['bonus']) : ''));
            dompet_kabari_customer_topup($pdo, $id);
            flash_set('success', 'Isi saldo #' . $id . ' diterima. ' . format_rupiah((int) $h['nominal'] + (int) $h['bonus']) . ' masuk ke saldo customer' . ((int) $h['bonus'] > 0 ? ' (termasuk bonus ' . format_rupiah((int) $h['bonus']) . ')' : '') . '.');
        } else {
            flash_set('error', (string) $h['error']);
        }
    } elseif ($aksi === 'tolak') {
        $h = dompet_topup_tolak($pdo, $id, (string) ($_POST['alasan'] ?? ''), $admin);
        if ($h['ok']) {
            security_log($pdo, 'admin_dompet_tolak', $admin, 'isi saldo #' . $id . ' ditolak');
            dompet_kabari_customer_topup($pdo, $id);
            flash_set('success', 'Isi saldo #' . $id . ' ditolak. Saldo customer tidak berubah.');
        } else {
            flash_set('error', (string) $h['error']);
        }
    } elseif ($aksi === 'koreksi') {
        if (!admin_adalah_pemilik()) {
            flash_set('error', 'Koreksi saldo hanya untuk pemilik.');
        } else {
            $jumlah = (int) preg_replace('/[^0-9\-]/', '', (string) ($_POST['jumlah'] ?? '0'));
            $h = dompet_koreksi($pdo, (int) ($_POST['customer_id'] ?? 0), $jumlah, (string) ($_POST['alasan'] ?? ''), $admin);
            if ($h['ok']) {
                security_log($pdo, 'admin_dompet_koreksi', $admin, 'customer #' . (int) $_POST['customer_id'] . ' ' . ($jumlah > 0 ? '+' : '') . $jumlah);
                flash_set('success', 'Koreksi saldo tercatat.');
            } else {
                flash_set('error', (string) $h['error']);
            }
        }
    }
    redirect('dompet.php');
}

$flash = flash_get();
$topupMenunggu = [];
$orderSaldo = [];
$daftarSaldo = [];
$mutasiBaru = [];
$total = ['saldo' => 0, 'customer' => 0];
if ($siap) {
    $topupMenunggu = $pdo->query("SELECT t.*, c.name AS customer_name, c.phone AS customer_phone, c.email AS customer_email
        FROM dompet_topup t JOIN customers c ON c.id = t.customer_id
        WHERE t.status IN ('menunggu_cek', 'menunggu_bayar')
        ORDER BY (t.status = 'menunggu_cek') DESC, t.id DESC LIMIT 100")->fetchAll(PDO::FETCH_ASSOC);
    $orderSaldo = $pdo->query("SELECT o.id, o.total_price, o.bayar_saldo_pada, c.name AS customer_name, t.name AS talent_name
        FROM orders o JOIN customers c ON c.id = o.customer_id JOIN talents t ON t.id = o.talent_id
        WHERE o.status = 'awaiting_payment' AND o.bayar_saldo_pada IS NOT NULL AND o.saldo_dipotong_pada IS NULL
        ORDER BY o.id")->fetchAll(PDO::FETCH_ASSOC);
    $daftarSaldo = $pdo->query('SELECT c.id, c.name, c.phone, c.email, SUM(m.jumlah) AS saldo, MAX(m.created_at) AS terakhir
        FROM dompet_mutasi m JOIN customers c ON c.id = m.customer_id
        GROUP BY c.id, c.name, c.phone, c.email HAVING SUM(m.jumlah) <> 0
        ORDER BY saldo DESC LIMIT 200')->fetchAll(PDO::FETCH_ASSOC);
    foreach ($daftarSaldo as $b) {
        $total['saldo'] += (int) $b['saldo'];
        $total['customer']++;
    }
    $mutasiBaru = $pdo->query('SELECT m.*, c.name AS customer_name FROM dompet_mutasi m JOIN customers c ON c.id = m.customer_id ORDER BY m.id DESC LIMIT 60')->fetchAll(PDO::FETCH_ASSOC);
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><meta name="robots" content="noindex">
<title>Dompet Saldo | Admin TemanCerita</title>
<link rel="stylesheet" href="../assets/css/style.css?v=<?= (int) @filemtime(__DIR__ . '/../assets/css/style.css') ?>">
<style>
body{margin:0;background:#F5F7FC;}
.wrap{max-width:1140px;margin:0 auto;padding:26px 20px 70px;}
.judul h1{margin:0;font-size:25px;color:#0F2D8A;}
.kecil{color:#6B7280;font-size:12.5px;}
.kartu{background:#fff;border:1px solid #E5E9F5;border-radius:14px;padding:20px 22px;margin-bottom:16px;}
.kartu h2{margin:0 0 4px;font-size:17px;color:#0F2D8A;}
.alert{padding:12px 16px;border-radius:12px;margin-bottom:16px;font-size:14px;}
.alert-success{background:#D3F2DD;color:#12633A;}.alert-error{background:#FBD5D5;color:#8A1C1C;}
.angka{display:grid;gap:12px;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));margin:16px 0;}
.angka div{background:#fff;border:1px solid #E5E9F5;border-radius:14px;padding:14px 16px;}
.angka b{display:block;font-size:22px;color:#0F2D8A;}
.angka div.oranye b{color:#9A5B00;}
.angka span{font-size:12.5px;color:#6B7280;}
table{width:100%;border-collapse:collapse;font-size:13.5px;}
td,th{padding:10px 8px;border-bottom:1px solid #EEF1F8;text-align:left;vertical-align:top;}
th{font-size:12px;text-transform:uppercase;letter-spacing:.4px;color:#6B7280;}
.tanda{display:inline-block;font-size:11.5px;padding:3px 9px;border-radius:999px;background:#EEF2FB;color:#33415C;white-space:nowrap;}
.tanda.kuning{background:#FCEBCF;color:#9A5B00;}.tanda.biru{background:#DCE8FF;color:#10306F;font-weight:700;text-decoration:none;}
.tombol-hijau{font-size:12px;padding:6px 11px;border-radius:8px;border:1px solid #12633A;background:#12633A;color:#fff;cursor:pointer;font-family:inherit;font-weight:600;}
.tombol-kecil{font-size:12px;padding:5px 10px;border-radius:8px;border:1px solid #D5DCEA;background:#fff;color:#33415C;cursor:pointer;font-family:inherit;text-decoration:none;display:inline-block;}
.tombol-merah{background:#B3261E;color:#fff;border:0;border-radius:8px;padding:7px 12px;font-size:12.5px;font-weight:600;cursor:pointer;font-family:inherit;}
.baris-cek{background:#F2F6FF;}
.tolak summary{list-style:none;cursor:pointer;display:inline-block;}
.tolak summary::-webkit-details-marker{display:none;}
.tolak form{display:flex;flex-direction:column;gap:6px;margin-top:6px;max-width:240px;}
input[type=text],input[type=number]{padding:8px 10px;border:1px solid #D5DCEA;border-radius:9px;font-size:13.5px;font-family:inherit;}
.masuk{color:#12633A;font-weight:700;}.keluar{color:#33415C;font-weight:700;}
.form-koreksi{display:grid;gap:8px;grid-template-columns:140px 160px 1fr auto;align-items:center;}
@media(max-width:760px){.form-koreksi{grid-template-columns:1fr;}}
.catatan{background:#FFF7E8;border:1px solid #E9C9A4;border-radius:12px;padding:14px 16px;font-size:13.5px;color:#9A5B00;line-height:1.7;}
</style>
</head>
<body>
<?php $navAktif = 'dompet'; require __DIR__ . '/../includes/admin-nav.php'; ?>
<div class="wrap">
    <div class="judul">
        <h1>Dompet Saldo</h1>
        <div class="kecil">Saldo customer hanya untuk membayar order dan tidak bisa dicairkan. Isi <?= e(format_rupiah(DOMPET_BONUS_MIN)) ?> ke atas dapat bonus <?= DOMPET_BONUS_PERSEN ?>%.</div>
    </div>

    <?php if ($flash): ?><div class="alert alert-<?= e($flash['type']) ?>" style="margin-top:14px"><?= e($flash['message']) ?></div><?php endif; ?>
    <?php if (!$siap): ?><div class="alert alert-error" style="margin-top:14px">Tabel dompet belum bisa dibuat di database. Cek log galat server.</div><?php endif; ?>

    <div class="angka">
        <?php $nCek = count(array_filter($topupMenunggu, static fn ($t) => $t['status'] === 'menunggu_cek')); ?>
        <div class="<?= $nCek ? 'oranye' : '' ?>"><b><?= $nCek ?></b><span>Isi saldo menunggu dicek</span></div>
        <div class="<?= $orderSaldo ? 'oranye' : '' ?>"><b><?= count($orderSaldo) ?></b><span>Order menunggu potong saldo</span></div>
        <?php if (admin_boleh_uang()): ?>
            <div><b><?= e(format_rupiah($total['saldo'])) ?></b><span>Total saldo di <?= (int) $total['customer'] ?> customer</span></div>
        <?php endif; ?>
    </div>

    <?php if ($orderSaldo): ?>
        <div class="kartu">
            <h2>Order yang dibayar pakai saldo</h2>
            <p class="kecil" style="margin:0 0 10px">Saldonya sudah ditahan. Tekan <b>Potong saldo</b> di halaman Order, ordernya langsung dianggap dibayar dan muncul di dashboard talent.</p>
            <table>
                <thead><tr><th>#</th><th>Customer</th><th>Talent</th><th>Harga</th><th>Dipilih</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($orderSaldo as $o): ?>
                    <tr>
                        <td class="kecil">#<?= (int) $o['id'] ?></td>
                        <td><?= e($o['customer_name']) ?></td>
                        <td><?= e($o['talent_name']) ?></td>
                        <td><b><?= e(format_rupiah((int) $o['total_price'])) ?></b></td>
                        <td class="kecil"><?= e(date('j M H:i', strtotime((string) $o['bayar_saldo_pada']))) ?></td>
                        <td><a class="tombol-kecil" href="order.php?saring=belum&amp;cari=<?= (int) $o['id'] ?>">Buka di Order</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>

    <div class="kartu">
        <h2>Isi saldo yang belum diproses</h2>
        <p class="kecil" style="margin:0 0 10px">Buka buktinya, cocokkan nominal dan jamnya dengan mutasi, lalu tekan Terima. Saldo baru bertambah setelah Terima ditekan.</p>
        <?php if (!$topupMenunggu): ?>
            <p class="kecil">Tidak ada isi saldo yang menunggu.</p>
        <?php else: ?>
            <div style="overflow-x:auto">
            <table>
                <thead><tr><th>#</th><th>Customer</th><th>Nominal</th><th>Masuk ke saldo</th><th>Dibuat</th><th>Status</th><th style="width:220px">Tindakan</th></tr></thead>
                <tbody>
                <?php foreach ($topupMenunggu as $t): $cek = $t['status'] === 'menunggu_cek'; ?>
                    <tr class="<?= $cek ? 'baris-cek' : '' ?>">
                        <td class="kecil">#<?= (int) $t['id'] ?></td>
                        <td><b><?= e($t['customer_name']) ?></b><br><span class="kecil"><?= e($t['customer_phone']) ?></span></td>
                        <td><b><?= e(format_rupiah((int) $t['nominal'])) ?></b></td>
                        <td><?= e(format_rupiah((int) $t['nominal'] + (int) $t['bonus'])) ?><?php if ((int) $t['bonus'] > 0): ?><br><span class="kecil">bonus <?= e(format_rupiah((int) $t['bonus'])) ?></span><?php endif; ?></td>
                        <td class="kecil"><?= e(date('j M H:i', strtotime((string) $t['created_at']))) ?></td>
                        <td>
                            <span class="tanda <?= $cek ? '' : 'kuning' ?>"><?= e(DOMPET_TOPUP_STATUS[$t['status']]) ?></span>
                            <?php if (!empty($t['bukti'])): ?><br><a class="tanda biru" style="margin-top:6px" href="lihat-bukti-topup.php?t=<?= (int) $t['id'] ?>" target="_blank" rel="noopener">BUKTI MASUK</a><?php endif; ?>
                        </td>
                        <td>
                            <div style="display:flex;gap:6px;flex-wrap:wrap">
                                <form method="post" onsubmit="return confirm('Uang <?= e(format_rupiah((int) $t['nominal'])) ?> dari <?= e(addslashes((string) $t['customer_name'])) ?> sudah masuk<?= !empty($t['bukti']) ? ' dan cocok dengan buktinya' : '' ?>? Saldo customer langsung bertambah <?= e(format_rupiah((int) $t['nominal'] + (int) $t['bonus'])) ?>.')">
                                    <?= csrf_field() ?><input type="hidden" name="aksi" value="terima"><input type="hidden" name="id" value="<?= (int) $t['id'] ?>">
                                    <button type="submit" class="tombol-hijau">Terima</button>
                                </form>
                                <details class="tolak">
                                    <summary class="tombol-kecil">Tolak</summary>
                                    <form method="post">
                                        <?= csrf_field() ?><input type="hidden" name="aksi" value="tolak"><input type="hidden" name="id" value="<?= (int) $t['id'] ?>">
                                        <input type="text" name="alasan" maxlength="255" required placeholder="Alasan, dibaca customer">
                                        <button type="submit" class="tombol-merah">Tolak isi saldo</button>
                                    </form>
                                </details>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            </div>
        <?php endif; ?>
    </div>

    <?php if (admin_adalah_pemilik()): ?>
        <div class="kartu">
            <h2>Koreksi saldo</h2>
            <p class="kecil" style="margin:0 0 10px">Untuk isi saldo yang dibayar di luar website, atau membetulkan salah catat. Pakai tanda minus untuk mengurangi. Tercatat di riwayat customer dan log keamanan.</p>
            <form method="post" class="form-koreksi" onsubmit="return confirm('Catat koreksi saldo ini?')">
                <?= csrf_field() ?><input type="hidden" name="aksi" value="koreksi">
                <input type="number" name="customer_id" min="1" required placeholder="ID customer">
                <input type="text" name="jumlah" required placeholder="Jumlah, misal 50000">
                <input type="text" name="alasan" maxlength="255" required placeholder="Alasan">
                <button type="submit" class="tombol-hijau">Catat</button>
            </form>
        </div>
    <?php endif; ?>

    <?php if (admin_boleh_uang()): ?>
        <div class="kartu">
            <h2>Saldo customer</h2>
            <?php if (!$daftarSaldo): ?>
                <p class="kecil">Belum ada customer yang punya saldo.</p>
            <?php else: ?>
                <div style="overflow-x:auto">
                <table>
                    <thead><tr><th>ID</th><th>Customer</th><th>Saldo</th><th>Terakhir berubah</th></tr></thead>
                    <tbody>
                    <?php foreach ($daftarSaldo as $b): ?>
                        <tr><td class="kecil">#<?= (int) $b['id'] ?></td><td><b><?= e($b['name']) ?></b><br><span class="kecil"><?= e($b['phone']) ?></span></td><td><b><?= e(format_rupiah((int) $b['saldo'])) ?></b></td><td class="kecil"><?= e(date('j M Y H:i', strtotime((string) $b['terakhir']))) ?></td></tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <div class="kartu">
        <h2>Mutasi terbaru</h2>
        <?php if (!$mutasiBaru): ?>
            <p class="kecil">Belum ada mutasi.</p>
        <?php else: ?>
            <div style="overflow-x:auto">
            <table>
                <thead><tr><th>Waktu</th><th>Customer</th><th>Keterangan</th><th>Jumlah</th><th>Oleh</th></tr></thead>
                <tbody>
                <?php foreach ($mutasiBaru as $m): $j = (int) $m['jumlah']; ?>
                    <tr><td class="kecil"><?= e(date('j M H:i', strtotime((string) $m['created_at']))) ?></td><td><?= e($m['customer_name']) ?> <span class="kecil">#<?= (int) $m['customer_id'] ?></span></td><td><?= e(dompet_keterangan($m)) ?></td><td class="<?= $j >= 0 ? 'masuk' : 'keluar' ?>"><?= $j >= 0 ? '+' : '−' ?><?= e(format_rupiah(abs($j))) ?></td><td class="kecil"><?= e((string) ($m['oleh'] ?? '')) ?></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            </div>
        <?php endif; ?>
    </div>

    <div class="catatan">
        <b>Isi saldo.</b> Customer memilih nominal di halaman Dompet, membayar ke QRIS yang sama dengan order, lalu mengunggah bukti. Barisnya muncul di atas dengan tanda <b>BUKTI MASUK</b>. Cocokkan dengan mutasi, lalu tekan Terima. Kalau uangnya tidak ada, tekan Tolak dan tulis alasannya; customer mendapat email.<br><br>
        <b>Bayar pakai saldo.</b> Di halaman pesanan, customer menekan Bayar pakai Saldo. Saldonya langsung ditahan, dan ordernya muncul di halaman Order dengan tanda <b>SALDO</b>. Tekan <b>Potong saldo</b>: saldonya dipotong dan ordernya otomatis dianggap dibayar, sama seperti Sudah dibayar. Order bersaldo tidak ditutup otomatis setelah 24 jam.<br><br>
        <b>Refund.</b> Order yang dibayar pakai saldo, kalau direfund, uangnya kembali ke saldo customer secara otomatis. Tidak perlu transfer.
    </div>
</div>
</body>
</html>
