<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/booking.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/orders.php';
require_once __DIR__ . '/includes/level-customer.php';
require_once __DIR__ . '/includes/qris.php';
require_once __DIR__ . '/includes/dompet.php';
require_once __DIR__ . '/includes/tambahan.php';

$pdo = temancerita_db();
require_customer_login();
$customer = current_customer($pdo);
if (!$customer) {
    logout_customer();
    redirect('masuk.php');
}

$profileErrors = [];
$passwordErrors = [];
$ratingErrors = [];
$flash = flash_get();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $action = $_POST['action'] ?? '';

    if ($action === 'kontributor') {
        /* Tampil/sembunyi di Top Contributor profil talent (15 Des 2026). */
        require_once __DIR__ . '/includes/kontributor.php';
        kontributor_atur($pdo, (int) $customer['id'], !empty($_POST['tampil']));
        flash_set('success', !empty($_POST['tampil']) ? 'Namamu bisa tampil (tersamar) di Top Contributor.' : 'Namamu tidak akan tampil di Top Contributor.');
        redirect('dashboard-customer.php#profil');
    }

    if ($action === 'update_profile') {
        $result = update_customer_profile($pdo, (int) $customer['id'], $_POST['name'] ?? '', $_POST['phone'] ?? '');
        if ($result['success']) {
            flash_set('success', 'Profil berhasil diperbarui.');
            redirect('dashboard-customer.php');
        }
        $profileErrors = $result['errors'];
    } elseif ($action === 'update_password') {
        $result = update_customer_password(
            $pdo,
            (int) $customer['id'],
            $_POST['current_password'] ?? '',
            $_POST['new_password'] ?? '',
            $_POST['new_password_confirm'] ?? ''
        );
        if ($result['success']) {
            flash_set('success', 'Password berhasil diubah.');
            redirect('dashboard-customer.php');
        }
        $passwordErrors = $result['errors'];
    } elseif ($action === 'submit_rating') {
        $result = submit_rating(
            $pdo,
            (int) ($_POST['order_id'] ?? 0),
            (int) $customer['id'],
            (int) ($_POST['rating'] ?? 0),
            $_POST['comment'] ?? null
        );
        if ($result['success']) {
            flash_set('success', 'Terima kasih! Rating kamu berhasil dikirim.');
            redirect('dashboard-customer.php');
        }
        $ratingErrors = $result['errors'];
    }
    $customer = current_customer($pdo);
}

order_kedaluwarsa_otomatis($pdo, 24);
$orders = get_customer_orders($pdo, (int) $customer['id']);
$lvl = lvc_customer($pdo, (int) $customer['id']);
$stat = $lvl['stat'];
$tahunIni = (int) date('Y');

/* Yang masih perlu ditindak customer: bayar order, atau beri rating. */
$belumBayar = array_values(array_filter($orders, fn($o) => $o['status'] === 'awaiting_payment'));
/* QRIS menyala: order yang belum dibayar diarahkan ke halaman bayarnya sendiri,
   bukan langsung ke WhatsApp. (13 Nov 2026) */
$qrisNyala = qris_aktif($pdo);
/* Dompet Saldo (30 Nov 2026). */
$saldoKu = null;
try {
    if (dompet_boleh($customer) && dompet_siap($pdo)) {
        $saldoKu = dompet_ringkas($pdo, (int) $customer['id']);
    }
} catch (Throwable $eDompet) {
    $saldoKu = null;
}
$belumRating = array_values(array_filter($orders, fn($o) => $o['status'] === 'completed' && empty($o['rating_id'])));
$jumlahSemua = count($orders);
$jumlahSelesai = count(array_filter($orders, fn($o) => $o['status'] === 'completed'));
$jumlahDibayar = count(array_filter($orders, fn($o) => $o['status'] === 'pending'));
$hitungStatus = ['awaiting_payment' => count($belumBayar), 'pending' => $jumlahDibayar, 'completed' => $jumlahSelesai,
    'cancelled' => count(array_filter($orders, fn($o) => $o['status'] === 'cancelled')), 'expired' => count(array_filter($orders, fn($o) => $o['status'] === 'expired'))];

/* Talent yang terakhir ditemani, untuk tombol Pesan lagi. */
$terakhir = null;
foreach ($orders as $o) { if ($o['status'] === 'completed') { $terakhir = $o; break; } }

function dc_ikon(string $nama): string
{
    $peta = [
        'cari'    => '<circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/>',
        'bintang' => '<path d="M12 3l2.8 5.7 6.2.9-4.5 4.4 1.1 6.2L12 17.3 6.4 20.2l1.1-6.2L3 9.6l6.2-.9z"/>',
        'bayar'   => '<rect x="3" y="6" width="18" height="12" rx="2"/><path d="M3 10h18M7 15h3"/>',
        'cek'     => '<path d="M5 12l5 5L20 7"/>',
        'hadiah'  => '<path d="M20 12v9H4v-9M2 7h20v5H2zM12 22V7M12 7c-2-3-6-3-6-1s3 1 6 1zM12 7c2-3 6-3 6-1s-3 1-6 1z"/>',
        'jam'     => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
    ];
    return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($peta[$nama] ?? '') . '</svg>';
}

function dc_status(array $o): array
{
    if (!empty($o['jadwal_mulai'])) {
        $t = booking_tahap($o);
        return [[
            'bayar' => 'kuning', 'bukti_diperiksa' => 'kuning', 'menunggu_talent' => 'biru', 'dikonfirmasi' => 'biru',
            'ditolak' => 'redup', 'kedaluwarsa' => 'redup', 'dilepas' => 'redup', 'selesai' => 'hijau', 'dibatalkan' => 'redup',
        ][$t] ?? 'redup', booking_status_label($o)];
    }
    if (!empty($o['refund_pada'])) {
        return ['redup', 'Dana dikembalikan'];
    }
    return [
        'awaiting_payment' => ['kuning', 'Menunggu pembayaran'],
        'pending'          => ['biru', 'Dibayar, menunggu sesi'],
        'completed'        => ['hijau', 'Selesai'],
        'cancelled'        => ['redup', 'Dibatalkan'],
        'expired'          => ['redup', 'Tidak dibayar'],
    ][$o['status']] ?? ['redup', $o['status']];
}


$page_title = 'Dashboard Customer | TemanCerita';
$page_noindex = true; // halaman utilitas, tidak perlu masuk hasil pencarian
require_once __DIR__ . '/includes/header.php';
?>
<style>
.dt{--kartu:#FFFFFF;--garis:#E3E9F7;--redup:#66728F;--teks2:#45526E;--hijau:#7FB0FF;--kuning:#F5A524;}
.dt .container{max-width:1080px;}
.dt-atas{background:linear-gradient(180deg,#FFFFFF 0%,#FFFFFF 100%);border-bottom:1px solid var(--garis);padding:44px 0 26px;}
.dt-atas .container{display:flex;align-items:center;justify-content:space-between;gap:18px;flex-wrap:wrap;}
.dt-identitas{display:flex;align-items:center;gap:16px;min-width:0;}
.dt-ava{width:70px;height:70px;border-radius:22px;flex:0 0 70px;display:flex;align-items:center;justify-content:center;font-family:'DM Serif Display',serif;font-size:26px;color:#0E1A3D;box-shadow:0 8px 24px rgba(23, 43, 99, 0.07);}
.dt-nama{font-family:'DM Serif Display',serif;font-size:26px;color:#0E1A3D;margin:0 0 6px;line-height:1.1;}
.dt-chips{display:flex;flex-wrap:wrap;gap:6px;align-items:center;}
.chip{display:inline-flex;align-items:center;gap:6px;font-size:12px;font-weight:600;padding:4px 10px;border-radius:999px;border:1px solid var(--garis);color:var(--teks2);background:rgba(47, 98, 232, 0.036);}
.chip i{width:7px;height:7px;border-radius:50%;background:currentColor;display:inline-block;}
.chip svg{width:13px;height:13px;flex:0 0 13px;}
.chip.hijau{color:#45526E;border-color:rgba(107,149,255,.40);background:rgba(107,149,255,.14);}
.chip.kuning{color:#A66A00;border-color:rgba(245,165,36,.45);background:rgba(245,165,36,.12);}
.chip.biru{color:#45526E;border-color:rgba(143,182,255,.5);background:rgba(143,182,255,.12);}
.chip.redup{color:var(--redup);}
.dt-tombol{display:inline-flex;align-items:center;gap:7px;font-size:13px;font-weight:600;padding:9px 15px;border-radius:999px;border:1px solid var(--garis);color:#0E1A3D;background:transparent;text-decoration:none;cursor:pointer;font-family:inherit;white-space:nowrap;}
.dt-tombol svg{width:15px;height:15px;}
.dt-tombol:hover{background:rgba(47, 98, 232, 0.054);}
.dt-tombol.utama{background:#FFF;color:#0F2D8A;border-color:#FFF;}
.dt-tombol.utama:hover{background:#EEF3FF;}
.dt-tombol.kecil{padding:7px 12px;font-size:12.5px;}
.dt-tombol.wa{background:#4B7BEF;border-color:#4B7BEF;color:#FFF;}
.dt-tombol.wa:hover{background:#3A69DE;}
.dt-body{padding:22px 0 70px;}
.dt-body .alert{margin-bottom:16px;}
.kartu{background:var(--kartu);border:1px solid var(--garis);border-radius:18px;padding:20px 22px;}
.kartu h3{font-family:'DM Serif Display',serif;font-size:19px;color:#0E1A3D;margin:0 0 4px;}
.kartu .ket{font-size:13.5px;color:var(--redup);margin:0 0 14px;line-height:1.6;}
.kartu .ket a{color:#2F62E8;}
.grid2{display:grid;gap:16px;grid-template-columns:repeat(2,minmax(0,1fr));}
.grid2 > .lebar{grid-column:1 / -1;}
@media(max-width:820px){.grid2{grid-template-columns:1fr;}}
.langkah{margin-bottom:16px;padding:6px 22px;}
.langkah-judul{display:flex;align-items:center;justify-content:space-between;padding:12px 0 6px;}
.langkah-judul h3{margin:0;}
.langkah-baris{display:flex;align-items:center;gap:14px;padding:13px 0;border-top:1px solid var(--garis);}
.langkah-ikon{width:40px;height:40px;border-radius:12px;flex:0 0 40px;display:flex;align-items:center;justify-content:center;background:rgba(47, 98, 232, 0.054);}
.langkah-ikon svg{width:20px;height:20px;}
.langkah-isi{flex:1;min-width:0;}
.langkah-isi b{display:block;color:#0E1A3D;font-size:14.5px;font-weight:600;margin-bottom:2px;}
.langkah-isi p{margin:0;font-size:13px;color:var(--redup);line-height:1.55;}
@media(max-width:560px){.langkah-baris{flex-wrap:wrap;}.langkah-isi{flex-basis:calc(100% - 54px);}.langkah-baris .dt-tombol{margin-left:54px;}}
.stat{display:grid;gap:12px;grid-template-columns:repeat(4,minmax(0,1fr));margin-bottom:16px;}
.stat-kotak{background:var(--kartu);border:1px solid var(--garis);border-radius:16px;padding:16px 18px;min-width:0;}
.stat-kotak small{display:block;font-size:11.5px;letter-spacing:.4px;text-transform:uppercase;color:var(--redup);font-weight:600;margin-bottom:6px;}
.stat-kotak b{display:block;font-size:24px;color:#0E1A3D;line-height:1.1;font-weight:700;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;}
.stat-kotak b.uang{font-size:19px;}
.stat-kotak span{display:block;font-size:12.5px;color:var(--teks2);margin-top:5px;}
@media(max-width:820px){.stat{grid-template-columns:repeat(2,minmax(0,1fr));}}
.level{margin-bottom:18px;background:linear-gradient(135deg,#FFFFFF 0%,#FFFFFF 60%,#FFFFFF 100%);}
.level-atas{display:flex;justify-content:space-between;align-items:flex-start;gap:16px;flex-wrap:wrap;}
.level-label{font-size:11.5px;letter-spacing:.5px;text-transform:uppercase;color:var(--redup);font-weight:600;margin-bottom:6px;}
.level-nama{display:flex;align-items:center;gap:10px;font-family:'DM Serif Display',serif;font-size:28px;color:#0E1A3D;line-height:1;}
.level-nama i{width:14px;height:14px;border-radius:50%;display:inline-block;box-shadow:0 0 0 4px rgba(255,255,255,.08);}
.level-bagi{text-align:right;}
.level-bagi b{display:block;font-size:30px;color:#0E1A3D;font-weight:800;line-height:1;}
.level-bagi span{font-size:12px;color:var(--redup);}
.level-bar{height:12px;background:rgba(47, 98, 232, 0.06);border-radius:999px;overflow:hidden;margin:18px 0 10px;border:1px solid rgba(30, 60, 140, 0.072);}
.level-bar i{display:block;height:100%;border-radius:999px;background:linear-gradient(90deg,#4A7FD8,#8FB6FF);}
.level-baris{display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;font-size:13.5px;color:var(--teks2);}
.level-baris b{color:#0E1A3D;}
.tangga{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:8px;margin-top:18px;}
.tangga div{border:1px solid var(--garis);border-radius:12px;padding:10px 12px;background:rgba(47, 98, 232, 0.042);min-width:0;}
.tangga div.aktif{border-color:#8FB6FF;background:rgba(143,182,255,.12);}
.tangga div.lewat{opacity:.75;}
.tangga small{display:block;font-size:11px;color:var(--redup);text-transform:uppercase;letter-spacing:.3px;}
.tangga b{display:block;font-size:17px;color:#0E1A3D;margin:2px 0;}
.tangga span{display:block;font-size:11.5px;color:var(--teks2);line-height:1.5;}
.level-catatan{font-size:12px;color:var(--redup);margin:14px 0 0;line-height:1.6;}
@media(max-width:640px){.tangga{grid-template-columns:repeat(2,minmax(0,1fr));}.level-bagi{text-align:left;}}
.dt-tab{position:sticky;top:64px;z-index:5;background:linear-gradient(180deg,#FFFFFF 80%,rgba(255, 255, 255, 0));padding:6px 0 12px;margin-bottom:6px;}
.dt-tab-isi{display:flex;gap:6px;overflow-x:auto;scrollbar-width:none;background:var(--kartu);border:1px solid var(--garis);border-radius:999px;padding:5px;}
.dt-tab-isi::-webkit-scrollbar{display:none;}
.dt-tab-isi button{flex:0 0 auto;font-family:inherit;font-size:13.5px;font-weight:600;padding:9px 16px;border-radius:999px;border:none;background:transparent;color:var(--teks2);cursor:pointer;white-space:nowrap;display:inline-flex;align-items:center;gap:6px;}
.dt-tab-isi button.aktif{background:#FFF;color:#0F2D8A;}
.dt-tab-isi button:hover:not(.aktif){background:rgba(47, 98, 232, 0.054);color:#0E1A3D;}
.pil{display:inline-block;background:var(--kuning);color:#3A2600;font-size:11px;font-weight:800;padding:2px 8px;border-radius:999px;vertical-align:middle;}
.dt-pane{display:none;}
.dt-pane.aktif{display:block;animation:dtMuncul .18s ease-out;}
@keyframes dtMuncul{from{opacity:0;transform:translateY(4px)}to{opacity:1;transform:none}}
.fav{display:flex;gap:14px;align-items:center;}
.fav-ava{width:64px;height:64px;border-radius:18px;overflow:hidden;flex:0 0 64px;display:flex;align-items:center;justify-content:center;color:#0E1A3D;font-weight:700;font-size:20px;}
.fav-ava img{width:100%;height:100%;object-fit:cover;}
.fav h4{margin:0 0 3px;font-size:17px;color:#0E1A3D;}
.fav small{color:var(--redup);font-size:12.5px;display:block;}
.order-filter{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:14px;}
.order-filter button{font-size:12.5px;padding:6px 13px;border-radius:999px;border:1px solid var(--garis);background:transparent;color:var(--teks2);cursor:pointer;font-family:inherit;}
.order-filter button.aktif{background:#4A7FD8;border-color:#4A7FD8;color:#FFF;}
.o-baris{display:flex;justify-content:space-between;gap:14px;padding:14px 0;border-top:1px solid var(--garis);flex-wrap:wrap;}
.o-baris:first-child{border-top:none;}
.o-alih{display:inline-block;margin-top:4px;color:#8A4B00;background:#FFF4E0;border-radius:8px;padding:3px 8px;}
.o-baris.perlu{box-shadow:inset 3px 0 0 var(--kuning);padding-left:12px;}
.o-info{flex:1;min-width:220px;display:flex;gap:12px;align-items:flex-start;}
.o-ava{width:44px;height:44px;border-radius:12px;overflow:hidden;flex:0 0 44px;display:flex;align-items:center;justify-content:center;color:#0E1A3D;font-weight:700;font-size:15px;}
.o-ava img{width:100%;height:100%;object-fit:cover;}
.o-info strong{display:block;color:#0E1A3D;font-size:14.5px;margin-bottom:3px;}
.o-meta{font-size:13px;color:var(--teks2);line-height:1.6;}
.o-meta small{color:var(--redup);}
.o-layanan{display:inline-block;font-size:11.5px;font-weight:600;background:#EEF3FF;border:1px solid #4A7FD8;color:#0E1A3D;padding:2px 9px;border-radius:999px;margin-right:6px;}
.o-uang{text-align:right;min-width:160px;}
.o-uang b{display:block;color:#0E1A3D;font-size:16px;}
.o-uang small{display:block;font-size:12px;color:#45526E;}
.o-uang s{color:var(--redup);font-size:12px;font-weight:400;margin-right:6px;}
.o-aksi{display:flex;gap:8px;align-items:center;flex-wrap:wrap;justify-content:flex-end;margin-top:8px;}
@media(max-width:640px){.o-uang{text-align:left;}.o-aksi{justify-content:flex-start;}}
.rating-kotak{flex-basis:100%;background:rgba(47, 98, 232, 0.048);border:1px dashed rgba(143,182,255,.45);border-radius:12px;padding:12px 14px;margin-top:4px;}
.tb-kotak{flex-basis:100%;margin-top:4px;border:1px solid var(--garis);border-radius:12px;background:#FFF;}
.tb-kotak summary{cursor:pointer;list-style:none;padding:10px 14px;font-size:13.5px;font-weight:700;color:#0F2D8A;display:flex;align-items:center;gap:8px;}
.tb-kotak summary::-webkit-details-marker{display:none;}
.tb-kotak summary small{font-weight:600;color:var(--teks2);margin-left:auto;}
.tb-isi{padding:0 14px 12px;display:grid;gap:12px;}
.tb-isi form{display:flex;flex-wrap:wrap;gap:6px;align-items:center;}
.tb-isi .tb-judul{flex-basis:100%;font-size:12.5px;color:var(--teks2);font-weight:600;}
.tb-isi button.tb-pil{font-family:inherit;font-size:13px;font-weight:700;padding:8px 12px;border-radius:999px;border:1px solid #D5DCEA;background:#F6F8FD;color:#0E1A3D;cursor:pointer;}
.tb-isi button.tb-pil:hover{background:#0F2D8A;color:#FFF;border-color:#0F2D8A;}
.tb-isi input[type=text]{flex:1 1 140px;padding:8px 11px;border-radius:9px;border:1px solid #D5DCEA;font-size:13px;font-family:inherit;}
.tb-isi .tb-ket{flex-basis:100%;font-size:12px;color:var(--teks2);}
.rating-kotak p{margin:0 0 6px;font-size:13px;color:var(--teks2);font-weight:600;}
.star-picker{display:flex;gap:4px;margin-bottom:8px;}
.star-btn{background:none;border:none;font-size:26px;line-height:1;color:#3E5FAD;cursor:pointer;padding:0 2px;transition:transform .1s;}
.star-btn.selected,.star-btn:hover{color:#A66A00;transform:scale(1.1);}
.rating-kotak input[type=text]{width:100%;padding:9px 11px;border-radius:9px;border:1px solid #D5DCEA;font-size:13.5px;font-family:inherit;margin-bottom:8px;}
.kosong{font-size:14px;color:var(--redup);margin:0;line-height:1.6;}
.info-baris{display:flex;justify-content:space-between;gap:12px;padding:10px 0;border-bottom:1px solid var(--garis);font-size:14px;}
.info-baris span:first-child{color:var(--redup);}
.info-baris span:last-child{color:#0E1A3D;text-align:right;word-break:break-all;}
details.tips{border:1px solid var(--garis);border-radius:16px;padding:0 20px;background:var(--kartu);}
details.tips summary{cursor:pointer;list-style:none;padding:16px 0;font-weight:600;color:#0E1A3D;font-size:14.5px;display:flex;justify-content:space-between;align-items:center;}
details.tips summary::-webkit-details-marker{display:none;}
details.tips summary::after{content:'+';font-size:20px;color:var(--redup);}
details.tips[open] summary::after{content:'\2212';}
details.tips ul{margin:0 0 16px;padding-left:18px;font-size:13.5px;color:var(--teks2);line-height:1.7;}
</style>

<div class="dt">
<header class="dt-atas">
    <div class="container">
        <div class="dt-identitas">
            <div class="dt-ava" style="background:<?= e(avatar_color($customer['email'])) ?>"><?= e(initials($customer['name'])) ?></div>
            <div style="min-width:0">
                <h1 class="dt-nama"><?= e($customer['name']) ?></h1>
                <div class="dt-chips">
                    <span class="chip" style="color:#FFF;border-color:<?= e($lvl['level']['warna']) ?>"><i style="background:<?= e($lvl['level']['warna']) ?>"></i>Level <?= e($lvl['level']['nama']) ?><?= $lvl['diskon'] > 0 ? ' · potongan ' . (int) $lvl['diskon'] . '%' : '' ?></span>
                    <span class="chip redup"><?= dc_ikon('jam') ?>Customer sejak <?= date('M Y', strtotime($customer['created_at'])) ?></span>
                    <?php if ((int) ($customer['is_verified'] ?? 1) === 1): ?><span class="chip hijau"><?= dc_ikon('cek') ?>Email terverifikasi</span><?php endif; ?>
                </div>
            </div>
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
            <a class="dt-tombol utama" href="/#talents"><?= dc_ikon('cari') ?>Cari teman ngobrol</a>
        </div>
    </div>
</header>

<section class="dt-body">
    <div class="container">
        <?php if ($flash): ?>
            <div class="alert alert-<?= e($flash['type']) ?>"><div><?= e($flash['message']) ?></div></div>
        <?php endif; ?>

        <?php if ($belumBayar || $belumRating): ?>
        <div class="kartu langkah">
            <div class="langkah-judul"><h3>Yang perlu kamu lakukan</h3></div>
            <?php foreach ($belumBayar as $o): ?>
                <div class="langkah-baris">
                    <div class="langkah-ikon" style="color:#A66A00"><?= dc_ikon('bayar') ?></div>
                    <div class="langkah-isi">
                        <b>Selesaikan pembayaran order #<?= (int) $o['id'] ?> dengan <?= e($o['talent_name']) ?></b>
                        <?php if ($qrisNyala && !empty($o['bukti_bayar'])): ?>
                            <p>Bukti bayar sudah kamu unggah. Admin sedang mencocokkannya, ordernya tidak akan ditutup selama dicek.</p>
<?php elseif (!empty($o['bayar_saldo_pada'])): ?>
<p>Kamu memilih bayar pakai saldo. Saldonya sudah ditahan, admin tinggal memotongnya. Ordernya tidak akan ditutup.</p>
                        <?php else: ?>
                            <p><?= e(order_service_label($o, false)) ?> · <?= e(durasi_label((int) $o['duration_minutes'], (string) ($o['service_code'] ?? 'chat'))) ?> · <?= e(format_rupiah((int) $o['total_price'])) ?>. Kalau tidak dibayar dalam 24 jam, ordernya tertutup sendiri.</p>
                        <?php endif; ?>
                    </div>
                    <?php if ($qrisNyala && !empty($o['bukti_bayar'])): ?>
                        <a class="dt-tombol kecil" href="pesanan-dibuat.php?id=<?= (int) $o['id'] ?>#bayar">Lihat</a>
<?php elseif (!empty($o['bayar_saldo_pada'])): ?>
<a class="dt-tombol kecil" href="pesanan-dibuat.php?id=<?= (int) $o['id'] ?>#bayar">Lihat</a>
                    <?php elseif ($qrisNyala): ?>
                        <a class="dt-tombol kecil utama" href="pesanan-dibuat.php?id=<?= (int) $o['id'] ?>#bayar">Bayar pakai QRIS</a>
                    <?php else: ?>
                        <a class="dt-tombol kecil wa" target="_blank" rel="noopener" href="https://wa.me/<?= e(ORDER_WHATSAPP) ?>?text=<?= rawurlencode(order_pesan_wa($o, (string) $o['talent_name'], (string) $customer['name'])) ?>">Bayar lewat WhatsApp</a>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
            <?php foreach (array_slice($belumRating, 0, 3) as $o): ?>
                <div class="langkah-baris">
                    <div class="langkah-ikon" style="color:#A66A00"><?= dc_ikon('bintang') ?></div>
                    <div class="langkah-isi">
                        <b>Beri rating untuk <?= e($o['talent_name']) ?></b>
                        <p>Sesi <?= e(order_service_label($o, false)) ?> pada <?= e(date('j M', strtotime((string) ($o['completed_at'] ?? $o['created_at'])))) ?> sudah selesai. Ratingmu membantu talent yang baik lebih mudah ditemukan.</p>
                    </div>
                    <a class="dt-tombol kecil js-ke-tab" data-pane="order" href="#order">Beri rating</a>
                </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <div class="stat">
            <div class="stat-kotak">
                <small>Sesi selesai</small>
                <b><?= (int) $jumlahSelesai ?></b>
                <span><?= (int) $stat['sesi'] ?> di tahun <?= $tahunIni ?></span>
            </div>
            <div class="stat-kotak">
                <small>Belanja tahun ini</small>
                <b class="uang"><?= e(format_rupiah($stat['belanja'])) ?></b>
                <span>menentukan level kamu</span>
            </div>
            <div class="stat-kotak">
                <small>Hemat berkat level</small>
                <b class="uang"><?= e(format_rupiah($stat['hemat'])) ?></b>
                <span><?= $lvl['diskon'] > 0 ? 'potongan ' . (int) $lvl['diskon'] . '% di tiap order' : 'naik level untuk dapat potongan' ?></span>
            </div>
            <div class="stat-kotak">
                <small>Paling sering ditemani</small>
                <b style="font-size:17px"><?= $stat['favorit'] ? e($stat['favorit']['name']) : '–' ?></b>
                <span><?= $stat['favorit'] ? (int) $stat['favorit']['n'] . ' sesi bersama' : 'belum ada sesi selesai' ?></span>
            </div>
        </div>

        <!-- ===================== LEVEL ===================== -->
        <div class="kartu level">
            <div class="level-atas">
                <div>
                    <div class="level-label">Level kamu · tahun <?= $tahunIni ?></div>
                    <div class="level-nama"><i style="background:<?= e($lvl['level']['warna']) ?>"></i><?= e($lvl['level']['nama']) ?></div>
                </div>
                <div class="level-bagi">
                    <b><?= (int) $lvl['diskon'] ?>%</b>
                    <span>potongan di tiap order</span>
                </div>
            </div>
            <?php if ($lvl['berikut']): ?>
                <div class="level-bar"><i style="width:<?= (int) $lvl['progres'] ?>%"></i></div>
                <div class="level-baris">
                    <span>Belanja <?= $tahunIni ?>: <b><?= e(format_rupiah($stat['belanja'])) ?></b></span>
                    <span>Kurang <b><?= e(format_rupiah($lvl['kurang'])) ?></b> lagi ke <?= e($lvl['berikut']['nama']) ?> (potongan <?= (int) $lvl['berikut']['diskon'] ?>%)</span>
                </div>
            <?php else: ?>
                <div class="level-bar"><i style="width:100%"></i></div>
                <div class="level-baris"><span>Belanja <?= $tahunIni ?>: <b><?= e(format_rupiah($stat['belanja'])) ?></b></span><span>Kamu di level tertinggi. Terima kasih sudah jadi bagian TemanCerita.</span></div>
            <?php endif; ?>
            <div class="tangga">
                <?php foreach ($lvl['aturan'] as $i => $a): ?>
                    <div class="<?= $i === $lvl['indeks'] ? 'aktif' : ($i < $lvl['indeks'] ? 'lewat' : '') ?>">
                        <small><?= e($a['nama']) ?></small>
                        <b><?= (int) $a['diskon'] ?>%</b>
                        <span><?= $a['belanja'] > 0 ? 'belanja ' . e(format_rupiah($a['belanja'])) : 'mulai dari sini' ?></span>
                        <span style="color:var(--redup);margin-top:3px"><?= e($a['manfaat']) ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
            <p class="level-catatan">Belanja dihitung dari sesi yang selesai dalam tahun ini dan mulai dari nol lagi tiap 1 Januari. Potongan langsung terpotong saat kamu memesan, tanpa kode apa pun. Tarif talent tidak berubah, potongannya ditanggung TemanCerita.</p>
        </div>

        <div class="dt-tab" id="dtTabs">
            <div class="dt-tab-isi">
                <button type="button" class="aktif" data-pane="beranda">Beranda</button>
                <button type="button" data-pane="order">Order<?php if ($belumBayar): ?><span class="pil"><?= count($belumBayar) ?></span><?php endif; ?></button>
                <button type="button" data-pane="profil">Profil &amp; Akun</button>
            </div>
        </div>

        <!-- ===================== BERANDA ===================== -->
        <div class="dt-pane aktif" id="pane-beranda">
            <div class="grid2">
                <div class="kartu">
                    <h3>Pesan lagi</h3>
                    <?php if ($terakhir): ?>
                        <p class="ket">Talent yang terakhir menemanimu.</p>
                        <div class="fav">
                            <div class="fav-ava" style="background:<?= e(avatar_color((string) $terakhir['talent_name'])) ?>">
                                <?php if (!empty($terakhir['talent_photo'])): ?><img src="<?= e($terakhir['talent_photo']) ?>" alt=""><?php else: ?><?= e(initials((string) $terakhir['talent_name'])) ?><?php endif; ?>
                            </div>
                            <div style="min-width:0">
                                <h4><?= e($terakhir['talent_name']) ?></h4>
                                <small><?= e(order_service_label($terakhir, false)) ?> · <?= e(date('j M Y', strtotime((string) ($terakhir['completed_at'] ?? $terakhir['created_at'])))) ?></small>
                                <a class="dt-tombol kecil utama" style="margin-top:10px" href="/#talent-<?= (int) $terakhir['talent_id'] ?>">Pesan lagi</a>
                            </div>
                        </div>
                    <?php else: ?>
                        <p class="kosong">Belum ada sesi yang selesai. Begitu ada, talent terakhirmu muncul di sini supaya gampang dipesan lagi.</p>
                        <a class="dt-tombol kecil utama" style="margin-top:12px" href="/#talents">Lihat semua talent</a>
                    <?php endif; ?>
                </div>

                <div class="kartu">
                    <h3>Ringkasan order</h3>
                    <p class="ket">Semua order kamu, dari yang menunggu pembayaran sampai yang selesai.</p>
                    <div class="info-baris"><span>Menunggu pembayaran</span><span><?= (int) $hitungStatus['awaiting_payment'] ?></span></div>
                    <div class="info-baris"><span>Dibayar, menunggu sesi</span><span><?= (int) $hitungStatus['pending'] ?></span></div>
                    <div class="info-baris"><span>Selesai</span><span><?= (int) $hitungStatus['completed'] ?></span></div>
                    <div class="info-baris" style="border-bottom:none"><span>Belum diberi rating</span><span><?= count($belumRating) ?></span></div>
                    <a class="dt-tombol kecil js-ke-tab" data-pane="order" href="#order" style="margin-top:12px">Lihat semua order</a>
                </div>

                <?php if ($saldoKu !== null): ?>
<div class="kartu lebar">
<h3>Dompet Saldo</h3>
<p class="ket">Isi sekali, bayar pesanan berikutnya tanpa transfer lagi. Isi Rp100.000 ke atas dapat bonus 5%. Saldo hanya untuk membayar pesanan.</p>
<div class="info-baris"><span>Saldo tersedia</span><span><b><?= e(format_rupiah($saldoKu['tersedia'])) ?></b></span></div>
<?php if ($saldoKu['ditahan'] > 0): ?><div class="info-baris"><span>Ditahan untuk pesanan</span><span><?= e(format_rupiah($saldoKu['ditahan'])) ?></span></div><?php endif; ?>
<div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:14px"><a class="dt-tombol kecil utama" href="dompet.php">Isi saldo</a><a class="dt-tombol kecil" href="dompet.php">Riwayat saldo</a></div>
</div>
<?php endif; ?>
<details class="tips lebar">
                    <summary>Cara kerja pemesanan di TemanCerita</summary>
                    <ul>
                        <li>Pilih talent di beranda, tentukan layanan dan durasinya, tekan Pesan. Kamu langsung diarahkan ke WhatsApp admin dengan rincian ordernya.</li>
                        <li>Bayar ke admin lewat WhatsApp. Begitu dikonfirmasi, talent menerima ordermu dan sesi bisa dimulai.</li>
                        <li>Order yang tidak dibayar dalam 24 jam tertutup sendiri. Tidak apa-apa kalau cuma mau tanya-tanya dulu.</li>
                        <li>Setelah sesi selesai, beri rating. Rating kamu membantu talent yang baik lebih mudah ditemukan orang lain.</li>
                        <li>Semua pembayaran lewat admin TemanCerita, jangan pernah transfer langsung ke talent. Itu untuk melindungi kamu.</li>
                    </ul>
                </details>
            </div>
        </div>

        <!-- ===================== ORDER ===================== -->
        <div class="dt-pane" id="pane-order">
            <div class="kartu">
                <h3>Riwayat order</h3>
                <p class="ket">Order yang menunggu pembayaran punya tombol untuk melanjutkan ke WhatsApp. Order yang selesai bisa langsung kamu beri rating di sini.</p>
                <?php if ($ratingErrors): ?>
                    <div class="alert alert-error"><div><ul><?php foreach ($ratingErrors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul></div></div>
                <?php endif; ?>
                <?php if (!$orders): ?>
                    <p class="kosong">Belum ada order. Yuk <a href="/#talents" style="color:#2F62E8">cari teman ngobrol</a>.</p>
                <?php else: ?>
                    <div class="order-filter" id="orderFilter">
                        <button type="button" class="aktif" data-status="all">Semua (<?= $jumlahSemua ?>)</button>
                        <?php if ($hitungStatus['awaiting_payment']): ?><button type="button" data-status="awaiting_payment">Menunggu pembayaran (<?= (int) $hitungStatus['awaiting_payment'] ?>)</button><?php endif; ?>
                        <?php if ($hitungStatus['pending']): ?><button type="button" data-status="pending">Dibayar (<?= (int) $hitungStatus['pending'] ?>)</button><?php endif; ?>
                        <button type="button" data-status="completed">Selesai (<?= (int) $hitungStatus['completed'] ?>)</button>
                        <?php if ($hitungStatus['expired'] || $hitungStatus['cancelled']): ?><button type="button" data-status="lainnya">Tidak jadi (<?= (int) $hitungStatus['expired'] + (int) $hitungStatus['cancelled'] ?>)</button><?php endif; ?>
                    </div>
                    <div id="orderList">
                        <?php foreach ($orders as $o): [$warnaSt, $labelSt] = dc_status($o); $perlu = $o['status'] === 'awaiting_payment' || ($o['status'] === 'completed' && empty($o['rating_id'])); ?>
                            <div class="o-baris <?= $perlu ? 'perlu' : '' ?>" data-status="<?= in_array($o['status'], ['expired', 'cancelled'], true) ? 'lainnya' : e($o['status']) ?>">
                                <div class="o-info">
                                    <div class="o-ava" style="background:<?= e(avatar_color((string) $o['talent_name'])) ?>">
                                        <?php if (!empty($o['talent_photo'])): ?><img src="<?= e($o['talent_photo']) ?>" alt=""><?php else: ?><?= e(initials((string) $o['talent_name'])) ?><?php endif; ?>
                                    </div>
                                    <div style="min-width:0">
                                        <strong><?= e($o['talent_name']) ?> <span class="chip <?= e($warnaSt) ?>" style="margin-left:6px;font-size:11px;padding:2px 8px"><?= e($labelSt) ?></span></strong>
                                        <div class="o-meta">
                                            <span class="o-layanan"><?= e(order_service_label($o)) ?></span><?= e(durasi_label((int) $o['duration_minutes'], (string) ($o['service_code'] ?? 'chat'))) ?>
                                            <br><small>#<?= (int) $o['id'] ?> · <?= date('d M Y H:i', strtotime($o['created_at'])) ?><?php if ($o['status'] === 'completed' && !empty($o['completed_at'])): ?> · selesai <?= date('d M H:i', strtotime($o['completed_at'])) ?><?php endif; ?></small>
                                            <?php if (!empty($o['jadwal_mulai'])): $tahapB = booking_tahap($o); ?>
                                                <br><b>📅 <?= e(booking_ringkas($o)) ?></b>
                                                <br><small><?php
                                                    if ($tahapB === 'bukti_diperiksa') { echo 'Bukti bayar sedang diperiksa admin. Slot jam ini tetap ditahan untukmu.'; }
                                                    elseif ($tahapB === 'bayar') { echo 'Bayar dulu supaya jam ini tidak dilepas (30 menit sejak pesanan dibuat).'; }
                                                    elseif ($tahapB === 'menunggu_talent') { echo 'Talent menjawab paling lambat pukul ' . e(booking_jam(strtotime((string) $o['booking_batas']))) . '. Kalau ditolak atau tidak dijawab, uangmu otomatis masuk ke Dompet Saldo.'; }
                                                    elseif ($tahapB === 'dikonfirmasi') { echo 'Dikonfirmasi talent. Ruang ngobrol dibuka pukul ' . e(booking_jam(booking_ruang_buka($o))) . '.'; }
                                                    elseif ($tahapB === 'ditolak' || $tahapB === 'kedaluwarsa') { echo e(format_rupiah((int) ($o['refund_jumlah'] ?? $o['total_price']))) . ' sudah masuk ke Dompet Saldo.' . (!empty($o['booking_alasan']) && $tahapB === 'ditolak' ? ' Alasan talent: ' . e((string) $o['booking_alasan']) : ''); }
                                                    elseif ($tahapB === 'dilepas') { echo 'Tidak dibayar, jam ini sudah dilepas.'; }
                                                ?></small>
                                            <?php endif; ?>
                                            <?php if (order_perlu_dialihkan($o)): ?><br><small class="o-alih">Talent berhalangan. Pembayaranmu aman, admin sedang mengalihkan pesanan ini ke talent lain.</small>
                                            <?php elseif (!empty($o['dialihkan_ke'])): ?><br><small class="o-alih">Talent berhalangan, pesananmu sudah dialihkan ke talent lain (lihat order nomor <?= (int) $o['dialihkan_ke'] ?>).</small>
                                            <?php elseif (!empty($o['dialihkan_dari'])): ?><br><small class="o-alih">Pengganti order nomor <?= (int) $o['dialihkan_dari'] ?>. Sudah dibayar, tidak perlu bayar lagi.</small><?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                                <div class="o-uang">
                                    <b><?php if ((int) ($o['diskon_persen'] ?? 0) > 0): ?><s><?= e(format_rupiah((int) ($o['harga_asli'] ?? $o['total_price']))) ?></s><?php endif; ?><?= e(format_rupiah((int) $o['total_price'])) ?></b>
                                    <?php if ((int) ($o['diskon_persen'] ?? 0) > 0): ?><small>hemat <?= (int) $o['diskon_persen'] ?>% dari level kamu</small><?php endif; ?>
                                    <div class="o-aksi">
                                        <?php if ($o['status'] === 'awaiting_payment'): ?>
                                            <?php if ($qrisNyala && !empty($o['bukti_bayar'])): ?>
                                                <a class="dt-tombol kecil" href="pesanan-dibuat.php?id=<?= (int) $o['id'] ?>#bayar">Bukti terkirim, sedang dicek</a>
<?php elseif (!empty($o['bayar_saldo_pada'])): ?>
<a class="dt-tombol kecil" href="pesanan-dibuat.php?id=<?= (int) $o['id'] ?>#bayar">Bayar pakai saldo, menunggu admin</a>
                                            <?php elseif ($qrisNyala): ?>
                                                <a class="dt-tombol kecil utama" href="pesanan-dibuat.php?id=<?= (int) $o['id'] ?>#bayar">Bayar pakai QRIS</a>
                                            <?php else: ?>
                                                <a class="dt-tombol kecil wa" target="_blank" rel="noopener" href="https://wa.me/<?= e(ORDER_WHATSAPP) ?>?text=<?= rawurlencode(order_pesan_wa($o, (string) $o['talent_name'], (string) $customer['name'])) ?>">Lanjutkan ke WhatsApp</a>
                                            <?php endif; ?>
                                        <?php elseif ($o['status'] === 'completed' && !empty($o['rating_id'])): ?>
                                            <span class="stars-static"><?= render_stars((float) $o['rating_value']) ?></span>
                                        <?php elseif ($o['status'] === 'completed'): ?>
                                            <a class="dt-tombol kecil" href="/#talent-<?= (int) $o['talent_id'] ?>">Pesan lagi</a>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <?php
                                $tbPj = ($o['status'] === 'pending' && ($o['service_type'] ?? 'online') !== 'offline') ? tambahan_cek_perpanjang($pdo, $o) : ['boleh' => false];
                                $tbTip = ($o['service_type'] ?? 'online') !== 'offline' ? tambahan_cek_tip($o) : ['boleh' => false];
                                if ($tbPj['boleh'] || $tbTip['boleh']):
                                    $tbSaldo = dompet_ringkas($pdo, (int) $customer['id'])['tersedia'];
                                    $tbSudah = tambahan_tip_total($pdo, (int) $o['id']);
                                ?>
                                    <details class="tb-kotak"<?= $tbPj['boleh'] ? ' open' : '' ?>>
                                        <summary>💝 <?= $tbPj['boleh'] ? 'Perpanjang sesi atau beri tip' : 'Beri tip untuk ' . e($o['talent_name']) ?><small>Saldo <?= e(format_rupiah($tbSaldo)) ?></small></summary>
                                        <div class="tb-isi">
                                            <?php if ($tbPj['boleh']): ?>
                                                <form method="post" action="tambahan-aksi.php">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="aksi" value="perpanjang">
                                                    <input type="hidden" name="order_id" value="<?= (int) $o['id'] ?>">
                                                    <span class="tb-judul">Masih seru? Tambah waktu, langsung dipotong dari saldo:</span>
                                                    <?php foreach ($tbPj['pilihan'] as [$m, $hg]): ?>
                                                        <button class="tb-pil" type="submit" name="menit" value="<?= (int) $m ?>" onclick="return confirm('Perpanjang <?= (int) $m ?> menit seharga <?= e(format_rupiah((int) $hg)) ?> dari saldo?')">+<?= (int) $m ?> menit · <?= e(format_rupiah((int) $hg)) ?></button>
                                                    <?php endforeach; ?>
                                                </form>
                                            <?php endif; ?>
                                            <?php if ($tbTip['boleh']): ?>
                                                <form method="post" action="tambahan-aksi.php">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="aksi" value="tip">
                                                    <input type="hidden" name="order_id" value="<?= (int) $o['id'] ?>">
                                                    <span class="tb-judul">Beri tip<?= $tbSudah > 0 ? ' (sudah ' . e(format_rupiah($tbSudah)) . ')' : '' ?>. <?= (int) TAMBAHAN_TIP_PERSEN_TALENT ?>% untuk talent:</span>
                                                    <input type="text" name="pesan" maxlength="200" placeholder="Pesan singkat, opsional">
                                                    <?php foreach (TAMBAHAN_TIP_PILIHAN as $nTip): ?>
                                                        <button class="tb-pil" type="submit" name="jumlah" value="<?= (int) $nTip ?>" onclick="return confirm('Kirim tip <?= e(format_rupiah((int) $nTip)) ?> dari saldo?')"><?= e(format_rupiah((int) $nTip)) ?></button>
                                                    <?php endforeach; ?>
                                                    <span class="tb-ket">Saldo kurang? <a href="dompet.php">Isi saldo dulu</a>.</span>
                                                </form>
                                            <?php endif; ?>
                                        </div>
                                    </details>
                                <?php endif; ?>
                                <?php if ($o['status'] === 'completed' && empty($o['rating_id'])): ?>
                                    <div class="rating-kotak">
                                        <p>Bagaimana sesimu bersama <?= e($o['talent_name']) ?>?</p>
                                        <form method="post" class="rating-form">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="submit_rating">
                                            <input type="hidden" name="order_id" value="<?= (int) $o['id'] ?>">
                                            <input type="hidden" name="rating" class="rating-value-input" value="0">
                                            <div class="star-picker" data-order="<?= (int) $o['id'] ?>">
                                                <?php for ($i = 1; $i <= 5; $i++): ?><button type="button" class="star-btn" data-value="<?= $i ?>" aria-label="<?= $i ?> bintang">★</button><?php endfor; ?>
                                            </div>
                                            <input type="text" name="comment" maxlength="500" placeholder="Komentar singkat, opsional">
                                            <button type="submit" class="dt-tombol kecil utama">Kirim rating</button>
                                        </form>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                        <p id="orderKosong" class="kosong" style="display:none;padding:12px 0">Tidak ada order dengan status ini.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- ===================== PROFIL & AKUN ===================== -->
        <div class="dt-pane" id="pane-profil">
            <div class="grid2">
                <div class="kartu">
                    <h3>Profil</h3>
                    <p class="ket">Nama dan nomor ini dipakai admin saat mengonfirmasi pembayaran dan menghubungkanmu dengan talent.</p>
                    <?php if ($profileErrors): ?>
                        <div class="alert alert-error"><div><ul><?php foreach ($profileErrors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul></div></div>
                    <?php endif; ?>
                    <form method="post">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="update_profile">
                        <div class="form-group"><label>Nama lengkap</label><input type="text" name="name" value="<?= e($customer['name']) ?>" required></div>
                        <div class="form-group"><label>Nomor WhatsApp</label><input type="tel" name="phone" value="<?= e($customer['phone']) ?>" required></div>
                        <div class="info-baris" style="border-bottom:none;padding:4px 0 14px"><span>Email</span><span><?= e($customer['email']) ?></span></div>
                        <button type="submit" class="btn btn-primary">Simpan profil</button>
                    </form>
                </div>

                <?php require_once __DIR__ . '/includes/kontributor.php'; kontributor_siap($pdo); $tampilKontrib = (int) ($customer['sembunyi_kontributor'] ?? 0) === 0; ?>
                <div class="kartu">
                    <h3>Top Contributor</h3>
                    <p class="ket">Profil talent menampilkan 3 customer dengan belanja terbesar bulan ini. Namamu tampil tersamar (misalnya Bu**i), tanpa nominal.</p>
                    <form method="post">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="kontributor">
                        <label style="display:flex;gap:10px;align-items:center;margin:6px 0 14px;cursor:pointer"><input type="checkbox" name="tampil" value="1" <?= $tampilKontrib ? 'checked' : '' ?> style="width:18px;height:18px"> Tampilkan aku di Top Contributor</label>
                        <button type="submit" class="btn btn-primary">Simpan</button>
                    </form>
                </div>

                <div class="kartu">
                    <h3>Ganti password</h3>
                    <p class="ket">Minimal 8 karakter.</p>
                    <?php if ($passwordErrors): ?>
                        <div class="alert alert-error"><div><ul><?php foreach ($passwordErrors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul></div></div>
                    <?php endif; ?>
                    <form method="post">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="update_password">
                        <div class="form-group"><label>Password saat ini</label><input type="password" name="current_password" required autocomplete="current-password"></div>
                        <div class="form-group"><label>Password baru</label><input type="password" name="new_password" minlength="8" required autocomplete="new-password"></div>
                        <div class="form-group"><label>Ulangi password baru</label><input type="password" name="new_password_confirm" minlength="8" required autocomplete="new-password"></div>
                        <button type="submit" class="btn btn-outline btn-block">Ganti password</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</section>
</div>

<script>
(function () {
    var bar = document.getElementById('dtTabs');
    var panes = document.querySelectorAll('.dt-pane');
    function bukaTab(nama, simpanHash) {
        if (!document.getElementById('pane-' + nama)) { nama = 'beranda'; }
        bar.querySelectorAll('button').forEach(function (b) { b.classList.toggle('aktif', b.dataset.pane === nama); });
        panes.forEach(function (p) { p.classList.toggle('aktif', p.id === 'pane-' + nama); });
        if (simpanHash) { history.replaceState(null, '', '#' + nama); }
    }
    bar.addEventListener('click', function (e) { var btn = e.target.closest('button'); if (btn) bukaTab(btn.dataset.pane, true); });
    document.querySelectorAll('.js-ke-tab').forEach(function (a) {
        a.addEventListener('click', function (e) { e.preventDefault(); bukaTab(a.dataset.pane, true); window.scrollTo({ top: bar.offsetTop - 70, behavior: 'smooth' }); });
    });
    bukaTab((location.hash || '#beranda').replace('#', ''), false);
    window.addEventListener('hashchange', function () { bukaTab((location.hash || '#beranda').replace('#', ''), false); });

    var filter = document.getElementById('orderFilter');
    if (filter) {
        filter.addEventListener('click', function (e) {
            var btn = e.target.closest('button'); if (!btn) return;
            filter.querySelectorAll('button').forEach(function (b) { b.classList.toggle('aktif', b === btn); });
            var st = btn.dataset.status, n = 0;
            document.querySelectorAll('#orderList .o-baris').forEach(function (row) {
                var tampil = st === 'all' || row.dataset.status === st;
                row.style.display = tampil ? '' : 'none'; if (tampil) n++;
            });
            var kosong = document.getElementById('orderKosong'); if (kosong) kosong.style.display = n === 0 ? '' : 'none';
        });
    }

    document.querySelectorAll('.star-picker').forEach(function (picker) {
        var form = picker.closest('form');
        var input = form.querySelector('.rating-value-input');
        var buttons = picker.querySelectorAll('.star-btn');
        function paint(v) { buttons.forEach(function (b) { b.classList.toggle('selected', parseInt(b.dataset.value, 10) <= v); }); }
        buttons.forEach(function (btn) { btn.addEventListener('click', function () { input.value = btn.dataset.value; paint(parseInt(btn.dataset.value, 10)); }); });
        form.addEventListener('submit', function (e) { if (parseInt(input.value, 10) < 1) { e.preventDefault(); alert('Pilih dulu 1 sampai 5 bintang.'); } });
    });
})();
</script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
