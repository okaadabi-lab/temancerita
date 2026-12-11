<?php
/**
 * Halaman setelah order dibuat.
 *
 * Dulu create-order.php langsung melempar browser ke wa.me lewat header
 * Location. Itu yang bikin tombol Lanjut ke WhatsApp terasa mati: ordernya
 * masuk ke database, tapi lompatan ke alamat luar itu bisa dibatalkan browser
 * dan pengunjung tertinggal di halaman yang sama tanpa satu pun pesan. Dari
 * sisi mereka kelihatan seperti tombolnya rusak.
 *
 * Sekarang tujuannya halaman sendiri. Pindah ke WhatsApp dilakukan dengan
 * menekan tautan, yaitu tindakan yang datang dari jari pengunjung, dan itu
 * tidak pernah dibatalkan browser mana pun. Kalau WhatsApp tetap tidak
 * terbuka, kode order dan pesannya ada di layar untuk disalin sendiri.
 */
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/orders.php';
require_once __DIR__ . '/includes/level-customer.php';
require_once __DIR__ . '/includes/bahasa.php';
require_once __DIR__ . '/includes/qris.php';
require_once __DIR__ . '/includes/midtrans.php';
require_once __DIR__ . '/includes/dompet.php';
require_once __DIR__ . '/includes/link-bayar.php';

$pdo = temancerita_db();

/* Sejak 13 Okt 2026 orang boleh memesan tanpa akun. Halaman ini karena itu
   melayani dua macam pemesan:

   1. Customer yang masuk, dikenali dari sesi customer seperti sebelumnya.
   2. Tamu, dikenali dari penanda tamu_customer_id yang ditaruh create-order.php
      ke sesinya sendiri. Penanda itu tidak pernah datang dari alamat halaman,
      jadi nomor order tetap tidak bisa ditebak orang lain.

   Dua-duanya diperiksa terhadap kolom customer_id di baris ordernya. */
$customer = current_customer($pdo);
$tamuId = (int) ($_SESSION['tamu_customer_id'] ?? 0);

/* Link bayar dari admin (5 Des 2026). Admin mengirim link halaman ini ke
pemesan tamu lewat WhatsApp, dengan token t. Token hanya cocok untuk order
itu dan pemesan tamunya (lihat includes/link-bayar.php), jadi customer bisa
membuka pesanannya dari HP atau browser mana pun lalu bayar QRIS sendiri. */
$tokenLink = (string) ($_GET['t'] ?? '');
if ($tokenLink !== '' && !$customer) {
$cidLink = link_bayar_cek($pdo, (int) ($_GET['id'] ?? 0), $tokenLink);
if ($cidLink !== null) {
$_SESSION['tamu_customer_id'] = $cidLink;
$tamuId = $cidLink;
}
}

if (!$customer && $tamuId > 0) {
    $st = $pdo->prepare('SELECT * FROM customers WHERE id = ? LIMIT 1');
    $st->execute([$tamuId]);
    $customer = $st->fetch() ?: null;
}

if (!$customer) {
    flash_set('error', 'Pesanan tidak ditemukan. Kalau kamu memesan sebagai tamu, buka lagi tautannya dari browser yang sama.');
    redirect('index.php#talents');
}

$orderId = (int) ($_GET['id'] ?? 0);
$stmt = $pdo->prepare('SELECT * FROM orders WHERE id = ? LIMIT 1');
$stmt->execute([$orderId]);
$order = $stmt->fetch();

/* Order orang lain tidak boleh terbuka hanya karena nomornya ditebak. */
if (!$order || (int) $order['customer_id'] !== (int) $customer['id']) {
    flash_set('error', 'Pesanan tidak ditemukan.');
    redirect(empty($_SESSION['customer_id']) ? 'index.php#talents' : 'dashboard-customer.php');
}

$pemesanTamu = (int) ($customer['tamu'] ?? 0) === 1;

/* Tamu yang sudah berkali-kali pesan diajak bikin akun dengan lebih tegas
(5 Des 2026). Dihitung dari nomor HP-nya, karena tiap pesanan tamu bisa
tercatat di baris customer yang berbeda. */
$jumlahPesanTamu = 0;
if ($pemesanTamu) {
try {
$hpTamu = trim((string) ($customer['phone'] ?? ''));
if ($hpTamu !== '') {
$stJ = $pdo->prepare('SELECT COUNT(*) FROM orders o JOIN customers c ON c.id = o.customer_id WHERE c.phone = ?');
$stJ->execute([$hpTamu]);
} else {
$stJ = $pdo->prepare('SELECT COUNT(*) FROM orders WHERE customer_id = ?');
$stJ->execute([(int) $customer['id']]);
}
$jumlahPesanTamu = (int) $stJ->fetchColumn();
} catch (Throwable $eJ) {
$jumlahPesanTamu = 0;
}
}

$t = $pdo->prepare('SELECT name, photo_path FROM talents WHERE id = ? LIMIT 1');
$t->execute([(int) $order['talent_id']]);
$talent = $t->fetch();
$namaTalent = $talent ? (string) $talent['name'] : 'talent';

$pesan = order_pesan_wa($order, $namaTalent, (string) $customer['name']);
/* Customer yang memakai situs versi Inggris mengirim pesan berbahasa Inggris,
   jadi dia tahu persis apa yang dikirimnya. Admin tetap bisa membacanya. */
if (bahasa_en()) {
    $pesan = bahasa_teks_baris($pesan);
}
$waUrl = 'https://wa.me/' . ORDER_WHATSAPP . '?text=' . rawurlencode($pesan);

/* Pembayaran QRIS statis (13 Nov 2026). Tampil hanya untuk order yang masih
   menunggu pembayaran. Setelah bukti diunggah, kotaknya berganti jadi
   keterangan "sedang dicek", dan pesan WhatsApp-nya ikut berganti jadi
   kabar sudah bayar, bukan permintaan cara bayar. */
$menungguBayar = (string) $order['status'] === 'awaiting_payment';
/* QRIS Midtrans (11 Des 2026): nominal sesuai pesanan, lunas otomatis. */
$otomatis = $menungguBayar && empty($order['bayar_saldo_pada']) && midtrans_aktif($pdo);
if ($otomatis) {
    midtrans_cek_ref($pdo, 'order', (int) $order['id']);
    $cekUlang = $pdo->prepare('SELECT * FROM orders WHERE id = ?');
    $cekUlang->execute([(int) $order['id']]);
    $order = $cekUlang->fetch() ?: $order;
    $menungguBayar = (string) $order['status'] === 'awaiting_payment';
    $otomatis = $menungguBayar;
}
$pakaiQris = $menungguBayar && !$otomatis && qris_aktif($pdo);
$sudahBukti = !empty($order['bukti_bayar']);
if ($pakaiQris && $sudahBukti) {
    $pesan = bukti_pesan_wa($order, $namaTalent, (string) $customer['name']);
    if (bahasa_en()) {
        $pesan = bahasa_teks_baris($pesan);
    }
    $waUrl = 'https://wa.me/' . ORDER_WHATSAPP . '?text=' . rawurlencode($pesan);
}
$merchantQris = qris_merchant($pdo);

/* Dompet Saldo (30 Nov 2026): customer yang masuk bisa membayar dari saldonya.
   Kalau dia sudah memilih bayar pakai saldo, QRIS disembunyikan dan pesan
   WhatsApp-nya berganti jadi kabar memilih saldo. */
$mintaSaldo = $menungguBayar && !empty($order['bayar_saldo_pada']);
$bisaSaldo = false;
$saldoKu = null;
try {
    $bisaSaldo = $menungguBayar && !$mintaSaldo && !$sudahBukti && dompet_boleh($customer) && dompet_siap($pdo);
    $saldoKu = $bisaSaldo ? dompet_ringkas($pdo, (int) $customer['id'], (int) $order['id']) : null;
} catch (Throwable $eDompet) {
    $bisaSaldo = false;
    $saldoKu = null;
}
if ($mintaSaldo) {
    $pakaiQris = false;
    $pesan = dompet_pesan_wa($order, $namaTalent, (string) $customer['name']);
    if (bahasa_en()) {
        $pesan = bahasa_teks_baris($pesan);
    }
    $waUrl = 'https://wa.me/' . ORDER_WHATSAPP . '?text=' . rawurlencode($pesan);
}
$flash = flash_get();

$labelLayanan = ($order['service_type'] ?? 'online') === 'offline'
    ? 'Rental Pacar'
    : service_label((string) ($order['service_code'] ?? 'chat'), false);

require_once __DIR__ . '/includes/seo.php';
$page_title = 'Pesanan Dibuat | TemanCerita';
$page_description = 'Pesanan kamu sudah tercatat. Lanjutkan ke WhatsApp untuk menyelesaikan pembayaran.';
$page_noindex = true;
require_once __DIR__ . '/includes/header.php';
?>

<style>
.pd-bungkus{max-width:560px;margin:0 auto;padding:60px 0 80px}
.pd-kartu{background:#152348;border:1px solid #2B3D69;border-radius:20px;padding:30px 26px}
.pd-tanda{width:58px;height:58px;border-radius:50%;background:rgba(143,182,255,.16);display:flex;align-items:center;justify-content:center;margin-bottom:18px}
/* Centangnya biru, bukan hijau. Hijau di wajah situs sudah dibuang, dan
   pengecualiannya khusus tombol WhatsApp karena itu warna WhatsApp sendiri,
   bukan untuk ikon sukses. */
.pd-tanda svg{width:30px;height:30px;stroke:#C8DCFF;fill:none;stroke-width:2.4;stroke-linecap:round;stroke-linejoin:round}
.pd-kartu h1{font-size:27px;margin:0 0 8px}
.pd-sub{color:#EAF0FF;font-size:15px;line-height:1.6;margin:0 0 22px}
.pd-rincian{border-top:1px solid #2B3D69;border-bottom:1px solid #2B3D69;padding:4px 0;margin-bottom:22px}
.pd-baris{display:flex;justify-content:space-between;gap:16px;padding:11px 0;font-size:14px}
.pd-baris + .pd-baris{border-top:1px solid rgba(43, 61, 105, 0.6)}
.pd-baris span{color:#EAF0FF}
.pd-baris b{color:#fff;font-weight:600;text-align:right}
.pd-baris.total b{font-size:17px}
/* Tombolnya dibuat besar dan penuh. Ini satu-satunya hal yang perlu ditekan
   di halaman ini, jadi tidak ada gunanya dibuat kecil. */
.pd-wa{display:flex;align-items:center;justify-content:center;gap:9px;width:100%;background:#FF6F91;color:#06361C;border:0;border-radius:999px;padding:15px 20px;font-family:inherit;font-size:16px;font-weight:700;text-decoration:none;transition:background .18s ease}
.pd-wa:hover{background:#FF6F91}
.pd-wa svg{width:20px;height:20px;fill:currentColor}
.pd-bantu{margin:16px 0 0;font-size:13px;color:#EAF0FF;line-height:1.65;text-align:center}
.pd-salin{margin-top:22px;border-top:1px solid #2B3D69;padding-top:18px}
.pd-salin summary{cursor:pointer;font-size:13.5px;color:#EAF0FF;font-weight:600}
.pd-salin textarea{width:100%;margin-top:12px;min-height:150px;background:#131E40;border:1px solid #2B3D69;border-radius:12px;color:#fff;padding:12px 14px;font-family:inherit;font-size:13px;line-height:1.6;resize:vertical}
.pd-lain{display:flex;gap:10px;flex-wrap:wrap;margin-top:22px;justify-content:center}
.pd-lain a{font-size:13px;color:#C8DCFF;text-decoration:none;border:1px solid #2B3D69;border-radius:999px;padding:8px 16px}
.pd-lain a:hover{border-color:#739BDE}
.pd-alert{border-radius:12px;padding:12px 15px;font-size:14px;line-height:1.6;margin-bottom:18px}
.pd-alert.success{background:rgba(143,182,255,.16);border:1px solid #739BDE;color:#E6EEFF}
.pd-alert.error{background:rgba(255,107,107,.14);border:1px solid #E06A6A;color:#FFE1E1}
/* Kotak QRIS: latar putih karena kode QR butuh kontras penuh supaya
   kamera HP cepat menangkapnya. Selebihnya tetap biru TemanCerita. */
.qr-kotak{background:#fff;border-radius:18px;padding:18px 18px 14px;text-align:center;margin:0 0 16px}
.qr-kotak img{display:block;width:100%;max-width:300px;height:auto;margin:0 auto}
.qr-kotak small{display:block;margin-top:8px;color:#4B5875;font-size:12px;line-height:1.5}
.qr-label{display:inline-block;font-size:11.5px;font-weight:800;letter-spacing:.6px;color:#0D152E;background:#E6EEFF;border-radius:999px;padding:4px 11px;margin-bottom:12px}
.qr-nominal{display:flex;align-items:center;justify-content:space-between;gap:12px;background:#131E40;border:1px solid #2B3D69;border-radius:14px;padding:14px 16px;margin-bottom:12px}
.qr-nominal span{display:block;font-size:12px;color:#EAF0FF}
.qr-nominal b{display:block;font-size:24px;color:#fff;letter-spacing:.2px}
.qr-salin{background:transparent;border:1px solid #739BDE;color:#DCE7FF;border-radius:999px;padding:8px 14px;font-family:inherit;font-size:13px;font-weight:600;cursor:pointer;white-space:nowrap}
.qr-salin:hover{background:rgba(115, 155, 222,.2)}
.qr-langkah{margin:0 0 18px;padding:0;list-style:none;counter-reset:l}
.qr-langkah li{counter-increment:l;position:relative;padding:0 0 10px 34px;font-size:14px;color:#EAF0FF;line-height:1.6}
.qr-langkah li::before{content:counter(l);position:absolute;left:0;top:1px;width:23px;height:23px;border-radius:50%;background:rgba(143,182,255,.18);color:#DCE7FF;font-size:12px;font-weight:800;display:flex;align-items:center;justify-content:center}
.qr-langkah b{color:#fff}
.qr-unggah{border:1px dashed #739BDE;border-radius:14px;padding:16px;margin-bottom:6px}
.qr-unggah label{display:block;font-size:14px;font-weight:700;color:#fff;margin-bottom:4px}
.qr-unggah p{margin:0 0 12px;font-size:12.5px;color:#EAF0FF;line-height:1.55}
.qr-unggah input[type=file]{display:block;width:100%;background:transparent;border:0;padding:0;border-radius:0;font-family:inherit;font-size:13px;color:#EAF0FF;margin-bottom:14px}
.qr-unggah input[type=file]::file-selector-button{background:#152348;border:1px solid #739BDE;color:#DCE7FF;border-radius:999px;padding:8px 14px;margin-right:10px;font-family:inherit;font-weight:600;cursor:pointer}
.qr-kirim{width:100%;background:#fff;color:#0D152E;border:0;border-radius:999px;padding:13px 18px;font-family:inherit;font-size:15px;font-weight:800;cursor:pointer}
.qr-kirim:hover{background:#E6EEFF}
.qr-sudah{display:flex;gap:12px;align-items:flex-start;background:rgba(143,182,255,.12);border:1px solid #739BDE;border-radius:14px;padding:14px 16px;margin-bottom:16px}
.qr-sudah svg{flex:0 0 22px;width:22px;height:22px;stroke:#C8DCFF;fill:none;stroke-width:2.4;stroke-linecap:round;stroke-linejoin:round;margin-top:2px}
.qr-sudah b{display:block;color:#fff;font-size:15px;margin-bottom:3px}
.qr-sudah span{font-size:13.5px;color:#EAF0FF;line-height:1.6}
.qr-ulang summary{cursor:pointer;font-size:13px;color:#C8DCFF;margin:0 0 12px}
.pd-atau{display:flex;align-items:center;gap:12px;margin:20px 0 14px;color:#EAF0FF;font-size:12.5px}
.pd-atau::before,.pd-atau::after{content:"";flex:1;height:1px;background:#2B3D69}
.pd-wa.sekunder{background:transparent;color:#DCE7FF;border:1px solid #739BDE}
/* Dompet Saldo (30 Nov 2026) */
.sd-kotak{background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.18);border-radius:16px;padding:16px;margin:0 0 16px}
.sd-atas{display:flex;justify-content:space-between;align-items:baseline;gap:12px;margin-bottom:12px}
.sd-atas span{font-size:13px;color:#EAF0FF}
.sd-atas b{font-size:20px;color:#fff}
.sd-bayar{width:100%;background:#fff;color:#0F2D8A;border:0;border-radius:999px;padding:14px 18px;font-family:inherit;font-size:15.5px;font-weight:800;cursor:pointer}
.sd-bayar:hover{background:#E6EEFF}
.sd-kotak small{display:block;margin-top:10px;font-size:12.5px;color:#EAF0FF;line-height:1.55}
.sd-kotak small a{color:#fff;font-weight:700}
.sd-tahan b{display:block;color:#fff;font-size:15px;margin-bottom:4px}
.sd-tahan span{display:block;font-size:13.5px;color:#EAF0FF;line-height:1.6}
.sd-lepas{margin-top:10px;background:none;border:0;padding:0;color:#C8DCFF;font-family:inherit;font-size:13px;text-decoration:underline;cursor:pointer}
.pd-wa.sekunder:hover{background:rgba(115, 155, 222,.18)}
/* 5 Des 2026: saat QRIS aktif dan bukti belum dikirim, WhatsApp jadi jalur
cadangan berupa tautan kecil, supaya customer bayar lewat QRIS dulu. */
.pd-wa.kecil{display:block;width:auto;background:transparent!important;border:0;color:#C8DCFF;font-size:13.5px;font-weight:600;text-decoration:underline;text-underline-offset:3px;padding:6px 0;margin:18px auto 0;text-align:center}
.pd-wa.kecil svg{display:none}
.pd-untung{margin:0 0 18px;padding:0;list-style:none}
.pd-untung li{position:relative;padding:0 0 9px 26px;font-size:14px;color:#EAF0FF;line-height:1.6}
.pd-untung li::before{content:"\2713";position:absolute;left:0;top:0;color:#C8DCFF;font-weight:800}
.pd-untung b{color:#fff}
.qr-simpan{display:inline-block;margin-top:10px;background:#0F2D8A;color:#fff!important;border-radius:999px;padding:9px 16px;font-size:13.5px;font-weight:700;text-decoration:none}
</style>

<div class="container pd-bungkus">
    <div class="pd-kartu">
        <div class="pd-tanda"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12l5 5L20 7"/></svg></div>
        <h1>Pesanan kamu sudah tercatat</h1>
        <?php if ($mintaSaldo): ?>
<p class="pd-sub">Kamu memilih bayar pakai saldo. Saldonya sudah ditahan untuk pesanan ini, admin tinggal memotongnya lalu pesananmu langsung diteruskan ke <?= e($namaTalent) ?>.</p>
<?php elseif ($pakaiQris && $sudahBukti): ?>
            <p class="pd-sub">Bukti bayarmu sudah kami terima. Admin mencocokkannya dengan mutasi, lalu pesananmu diteruskan ke <?= e($namaTalent) ?>.</p>
        <?php elseif ($otomatis): ?>
            <p class="pd-sub">Tinggal bayar. Scan QRIS di bawah dari aplikasi bank atau e-wallet mana pun. Begitu uangnya masuk, pesananmu langsung diteruskan ke <?= e($namaTalent) ?>, tanpa perlu unggah bukti.</p>
        <?php elseif ($pakaiQris): ?>
            <p class="pd-sub">Tinggal bayar. Scan QRIS di bawah dari aplikasi bank atau e-wallet mana pun, lalu unggah bukti bayarnya di sini.</p>
        <?php elseif (!$menungguBayar): ?>
            <p class="pd-sub">Pembayaran pesanan ini sudah kami proses. Lihat statusnya di dashboard.</p>
        <?php else: ?>
            <p class="pd-sub">Tinggal satu langkah. Tekan tombol di bawah untuk lanjut ke WhatsApp Customer Service, pesanannya sudah kami tuliskan jadi kamu tinggal kirim.</p>
        <?php endif; ?>

        <?php if ($flash): ?>
            <div class="pd-alert <?= $flash['type'] === 'success' ? 'success' : 'error' ?>"><?= e($flash['message']) ?></div>
        <?php endif; ?>

        <div class="pd-rincian">
            <div class="pd-baris"><span>Kode Order</span><b>#<?= (int) $order['id'] ?></b></div>
            <div class="pd-baris"><span>Talent</span><b><?= e($namaTalent) ?></b></div>
            <div class="pd-baris"><span>Layanan</span><b><?= e($labelLayanan) ?></b></div>
            <div class="pd-baris"><span>Durasi</span><b><?= e(durasi_label((int) $order['duration_minutes'], (string) ($order['service_code'] ?? 'chat'))) ?></b></div>
            <div class="pd-baris total"><span>Total</span><b><?= e(format_rupiah((int) $order['total_price'])) ?></b></div>
        </div>
<?php /* Dompet Saldo (30 Nov 2026): bayar dari saldo untuk customer yang masuk. */ ?>
<?php if ($mintaSaldo): ?>
<div id="bayar"></div>
<div class="sd-kotak sd-tahan">
<b>Dibayar pakai saldo</b>
<span><?= e(format_rupiah((int) $order['total_price'])) ?> dari saldomu sudah ditahan untuk pesanan ini. Biasanya dipotong admin dalam beberapa menit pada jam aktif.</span>
<form method="post" action="bayar-saldo.php" onsubmit="return confirm('Lepas saldo dan pilih cara bayar lain?')">
<?= csrf_field() ?>
<input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>">
<input type="hidden" name="aksi" value="batal">
<button type="submit" class="sd-lepas">Batalkan, bayar dengan cara lain</button>
</form>
</div>
<?php elseif ($bisaSaldo && $saldoKu !== null): $saldoCukup = $saldoKu['tersedia'] >= (int) $order['total_price']; ?>
<div id="bayar"></div>
<div class="sd-kotak">
<div class="sd-atas"><span>Saldo kamu</span><b><?= e(format_rupiah($saldoKu['tersedia'])) ?></b></div>
<?php if ($saldoCukup): ?>
<form method="post" action="bayar-saldo.php">
<?= csrf_field() ?>
<input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>">
<button type="submit" class="sd-bayar">Bayar pakai Saldo · <?= e(format_rupiah((int) $order['total_price'])) ?></button>
</form>
<small>Saldomu langsung ditahan untuk pesanan ini. Sisa saldo nanti <?= e(format_rupiah($saldoKu['tersedia'] - (int) $order['total_price'])) ?>.</small>
<?php else: ?>
<small>Saldomu kurang <?= e(format_rupiah((int) $order['total_price'] - $saldoKu['tersedia'])) ?> untuk pesanan ini. <a href="dompet.php">Isi saldo</a>, isi Rp100.000 ke atas dapat bonus 5%.</small>
<?php endif; ?>
</div>
<div class="pd-atau"><?= ($pakaiQris || $otomatis) ? 'atau bayar pakai QRIS' : 'atau' ?></div>
<?php endif; ?>

        <?php if ($otomatis): ?>
            <?php if (!$bisaSaldo): ?><div id="bayar"></div><?php endif; ?>
                <div class="qr-kotak">
                    <span class="qr-label">QRIS</span>
                    <img src="midtrans-qr.php?jenis=order&amp;id=<?= (int) $order['id'] ?>" alt="Kode QRIS untuk membayar pesanan #<?= (int) $order['id'] ?>" width="300" height="300" loading="eager">
                    <small>Kode ini khusus pesanan #<?= (int) $order['id'] ?> dan berlaku 30 menit.</small>
                </div>
                <div class="qr-nominal">
                    <div><span>Total bayar</span><b><?= e(format_rupiah((int) $order['total_price'])) ?></b></div>
                </div>
                <ol class="qr-langkah">
                    <li>Buka aplikasi bank atau e-wallet (BCA, BRI, GoPay, OVO, DANA, ShopeePay, dan lainnya), pilih <b>Scan QRIS</b>.</li>
                    <li>Arahkan ke kode di atas. Nominalnya sudah terisi otomatis.</li>
                    <li>Selesai. Pembayaran dicek otomatis dan halaman ini berganti sendiri begitu uangnya masuk, tanpa perlu unggah bukti.</li>
                </ol>
                <p class="qr-tunggu" id="qrTunggu" aria-live="polite">Menunggu pembayaran…</p>
            <script>
            (function () {
                var tanya = function () {
                    fetch('midtrans-qr.php?jenis=order&id=<?= (int) $order['id'] ?>&status=1', {credentials: 'same-origin', cache: 'no-store'})
                        .then(function (r) { return r.json(); })
                        .then(function (d) { if (d && d.lunas) { location.reload(); } else { setTimeout(tanya, 5000); } })
                        .catch(function () { setTimeout(tanya, 8000); });
                };
                setTimeout(tanya, 5000);
            })();
            </script>
        <?php endif; ?>

        <?php if ($pakaiQris): ?>
            <?php if (!$mintaSaldo && !$bisaSaldo): ?><div id="bayar"></div><?php endif; ?>
            <?php if ($sudahBukti): ?>
                <div class="qr-sudah">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12l5 5L20 7"/></svg>
                    <div><b>Bukti bayar terkirim</b><span>Diunggah <?= e(date('j M Y, H:i', strtotime((string) $order['bukti_diunggah']))) ?>. Biasanya dicek dalam beberapa menit pada jam aktif. Kalau mau lebih cepat, kabari admin lewat WhatsApp di bawah.</span></div>
                </div>
                <details class="qr-ulang">
                    <summary>Salah kirim gambar? Unggah ulang buktinya</summary>
            <?php endif; ?>

            <?php if (!$sudahBukti): ?>
                <div class="qr-kotak">
                    <span class="qr-label">QRIS</span>
                    <img src="qris-gambar.php?o=<?= (int) $order['id'] ?>" alt="Kode QRIS untuk membayar pesanan #<?= (int) $order['id'] ?>" width="300" height="300" loading="eager">
<?php if (tc_aplikasi()): ?><a class="qr-simpan" href="qris-gambar.php?o=<?= (int) $order['id'] ?>&amp;unduh=1" download>Simpan QRIS ke galeri</a><?php endif; ?>
                    <?php if ($merchantQris !== ''): ?><small>Nama yang muncul di aplikasimu: <b><?= e($merchantQris) ?></b>. Itu memang akun pembayaran kami.</small><?php endif; ?>
                </div>

                <div class="qr-nominal">
                    <div><span>Bayar persis</span><b id="nominalQris"><?= e(format_rupiah((int) $order['total_price'])) ?></b></div>
                    <button type="button" class="qr-salin" data-salin="<?= (int) $order['total_price'] ?>">Salin angka</button>
                </div>

                <ol class="qr-langkah">
                    <li>Buka aplikasi bank atau e-wallet (BCA, BRI, GoPay, OVO, DANA, ShopeePay, dan lainnya), pilih <b>Scan QRIS</b>.</li>
                    <li>Arahkan ke kode di atas. Kalau kamu membuka halaman ini di HP yang sama, simpan dulu gambarnya (tekan lama) lalu pilih dari galeri.</li>
                    <li>Ketik nominal <b>persis <?= e(format_rupiah((int) $order['total_price'])) ?></b>, jangan dibulatkan. Nominal itu yang kami pakai untuk mencocokkan pembayaranmu.</li>
                    <li>Simpan tangkapan layar bukti bayarnya, lalu unggah di bawah.</li>
                </ol>
            <?php endif; ?>

                <form class="qr-unggah" method="post" action="bayar-qris.php" enctype="multipart/form-data">
                    <?= csrf_field() ?>
                    <input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>">
                    <label for="bukti"><?= $sudahBukti ? 'Unggah bukti yang benar' : 'Unggah bukti bayar' ?></label>
                    <p>Tangkapan layar dari aplikasi, JPG atau PNG, maksimal 5 MB. Yang penting terlihat nominal dan jamnya.</p>
                    <input id="bukti" type="file" name="bukti" accept="image/png,image/jpeg,image/webp" required>
                    <button type="submit" class="qr-kirim">Kirim bukti bayar</button>
                </form>

            <?php if ($sudahBukti): ?>
                </details>
            <?php endif; ?>

            <?php if ($sudahBukti): ?><div class="pd-atau">kabari admin</div><?php endif; ?>
        <?php endif; ?>

        <a class="pd-wa<?= (($pakaiQris || $otomatis) && !$sudahBukti) ? ' kecil' : '' ?><?= (($pakaiQris || $otomatis) || $mintaSaldo || ($saldoKu !== null && $saldoKu['tersedia'] >= (int) $order['total_price'])) ? ' sekunder' : '' ?>" href="<?= e($waUrl) ?>" target="_blank" rel="noopener">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2a10 10 0 0 0-8.6 15l-1.3 4.7 4.8-1.3A10 10 0 1 0 12 2zm5.6 14c-.2.6-1.2 1.2-1.7 1.2-.4 0-1 .1-3.2-.9-2.7-1.2-4.4-4-4.5-4.2-.1-.2-1-1.4-1-2.7 0-1.3.6-1.9.9-2.2.2-.2.5-.3.7-.3h.5c.2 0 .4 0 .6.5l.8 2c.1.2.1.4 0 .6l-.3.4-.4.4c-.1.1-.3.3-.1.6.2.3.8 1.3 1.7 2.1 1.1 1 2.1 1.3 2.4 1.4.2.1.4.1.6-.1l.8-.9c.2-.2.4-.2.6-.1l2 .9c.2.1.4.2.4.4s0 .7-.1 1z"/></svg>
            <?= ($pakaiQris || $otomatis) ? ($sudahBukti ? 'Kabari admin di WhatsApp' : 'Ada kendala bayar? Chat admin') : ($mintaSaldo ? 'Kabari admin di WhatsApp' : 'Lanjut ke WhatsApp') ?>
        </a>

        <?php if (!(($pakaiQris || $otomatis) && !$sudahBukti)): ?>
<p class="pd-bantu">Tombolnya membuka WhatsApp di tab baru. Kalau tidak terbuka, salin pesannya di bawah lalu kirim sendiri ke <b><?= e(ORDER_WHATSAPP) ?></b>.</p>
<?php endif; ?>

        <details class="pd-salin">
            <summary>Salin pesannya sendiri</summary>
            <textarea readonly onclick="this.select()"><?= e($pesan) ?></textarea>
        </details>
    </div>

    <?php if ($pemesanTamu): ?>
        <div class="pd-kartu" style="margin-top:16px">
            <h2 style="font-size:17px;margin:0 0 8px"><?= $jumlahPesanTamu >= 2 ? 'Sudah ' . $jumlahPesanTamu . ' kali pesan, saatnya punya akun' : 'Mau pesanan berikutnya lebih gampang?' ?></h2>
            <p class="pd-sub" style="margin-bottom:16px">Daftar pakai email yang sama, pesanan ini ikut terbawa ke akunmu. Setelah itu kamu bisa melihat riwayat pesanan, memberi ulasan, dan mengumpulkan belanja untuk membuka potongan sampai <?= (int) lvc_diskon_tertinggi($pdo) ?> persen.</p>
            <?php if ($jumlahPesanTamu >= 2): ?>
<ul class="pd-untung">
<li><b>Bayar pakai Dompet Saldo.</b> Isi sekali, pesan berikutnya tinggal klik tanpa transfer dan kirim bukti. Isi Rp100.000 ke atas dapat bonus 5%.</li>
<li><b>Potongan sampai <?= (int) lvc_diskon_tertinggi($pdo) ?>%</b> yang terbuka makin sering kamu pesan.</li>
<li><b>Tidak perlu isi data lagi.</b> Riwayat pesanan dan talent favoritmu tersimpan.</li>
</ul>
<?php endif; ?>
<a class="btn btn-primary btn-block" href="register-customer.php">Buat akun, gratis</a>
        </div>
    <?php endif; ?>

    <div class="pd-lain">
        <?php if (!$pemesanTamu): ?><a href="dashboard-customer.php">Lihat pesanan saya</a><?php endif; ?>
        <a href="/#talents">Cari talent lain</a>
    </div>
</div>

<?php if ($pakaiQris): ?>
<script>
/* Menyalin nominal tanpa titik ribuan, karena kolom nominal di aplikasi bank
   menolak titik. Tulisannya berubah sebentar supaya orang tahu sudah tersalin. */
document.querySelectorAll('.qr-salin').forEach(function (b) {
    b.addEventListener('click', function () {
        var angka = b.getAttribute('data-salin');
        var selesai = function () { var asli = b.textContent; b.textContent = 'Tersalin'; setTimeout(function () { b.textContent = asli; }, 1600); };
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(angka).then(selesai, function () { window.prompt('Salin angka ini:', angka); });
        } else {
            window.prompt('Salin angka ini:', angka);
        }
    });
});
</script>
<?php endif; ?>
<script src="assets/js/kirim-bukti.js?v=<?= (int) @filemtime(__DIR__ . '/assets/js/kirim-bukti.js') ?>" defer></script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
