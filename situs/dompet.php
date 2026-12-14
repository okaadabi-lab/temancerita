<?php
/**
 * Dompet Saldo customer (30 Nov 2026). Logikanya di includes/dompet.php.
 *
 * Halaman ini hanya untuk customer yang masuk. Tamu dialihkan ke halaman
 * daftar, karena saldo butuh akun untuk menyimpannya.
 */
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/security.php';
require_once __DIR__ . '/includes/qris.php';
require_once __DIR__ . '/includes/dompet.php';
require_once __DIR__ . '/includes/midtrans.php';

$pdo = temancerita_db();
require_customer_login();
$customer = current_customer($pdo);
if (!$customer) {
    logout_customer();
    redirect('masuk.php');
}
if (!dompet_boleh($customer)) {
    flash_set('error', 'Dompet saldo hanya untuk akun terdaftar. Daftar gratis dulu ya.');
    redirect('register-customer.php');
}
$cid = (int) $customer['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $aksi = (string) ($_POST['aksi'] ?? '');

    if ($aksi === 'buat') {
        $lain = preg_replace('/[^0-9]/', '', (string) ($_POST['nominal_lain'] ?? '')) ?? '';
        $nominal = $lain !== '' ? (int) $lain : (int) ($_POST['nominal'] ?? 0);
        $h = dompet_topup_buat($pdo, $customer, $nominal);
        flash_set($h['ok'] ? 'success' : 'error', $h['ok'] ? (midtrans_aktif($pdo) ? 'Tinggal bayar. Scan QRIS di bawah, saldo masuk otomatis.' : 'Tinggal bayar. Scan QRIS di bawah lalu unggah bukti bayarnya.') : (string) $h['error']);
    } elseif ($aksi === 'bukti') {
        $topupId = (int) ($_POST['topup_id'] ?? 0);
        if (ip_throttle_exceeded($pdo, 'bukti_qris', 20, 3600)) {
            security_log($pdo, 'bukti_dibatasi', (string) $customer['email'], 'lebih dari 20 unggahan bukti per jam (dompet)');
            flash_set('error', 'Terlalu banyak unggahan dari jaringan ini. Coba lagi sebentar lagi, atau kirim buktinya lewat WhatsApp.');
        } else {
            ip_throttle_hit($pdo, 'bukti_qris');
            $simpan = bukti_simpan_unggahan('bukti');
            if (!$simpan['ok']) {
                flash_set('error', (string) $simpan['error']);
            } else {
                $h = dompet_topup_bukti($pdo, $topupId, $cid, (string) $simpan['berkas']);
                if ($h['ok']) {
                    security_log($pdo, 'bukti_topup', (string) $customer['email'], 'isi saldo #' . $topupId);
                    flash_set('success', 'Bukti bayarmu sudah kami terima dan admin sedang dikabari. Saldo masuk begitu admin mencocokkannya dengan mutasi.');
                    /* Kabar ke admin dikirim setelah pengunjung dialihkan (8 Des 2026). */
                    redirect_lalu('dompet.php', static function () use ($pdo, $topupId): void {
                        dompet_kabari_admin_topup($pdo, $topupId);
                    });
                } else {
                    flash_set('error', (string) $h['error']);
                }
            }
        }
    } elseif ($aksi === 'batal') {
        $ok = dompet_topup_batal($pdo, (int) ($_POST['topup_id'] ?? 0), $cid);
        flash_set($ok ? 'success' : 'error', $ok ? 'Isi saldo dibatalkan.' : 'Isi saldo ini sudah diproses admin, tidak bisa dibatalkan lagi.');
    }
    redirect('dompet.php');
}

$siap = dompet_siap($pdo);
/* QRIS Midtrans (11 Des 2026): isi saldo lunas otomatis, tanpa unggah bukti. */
$otomatis = $siap && midtrans_aktif($pdo);
if ($otomatis) {
    $bukaDulu = dompet_topup_terbuka($pdo, $cid);
    if ($bukaDulu) {
        midtrans_cek_ref($pdo, 'topup', (int) $bukaDulu['id']);
    }
}
$ringkas = dompet_ringkas($pdo, $cid);
$terbuka = dompet_topup_terbuka($pdo, $cid);
$riwayat = dompet_riwayat($pdo, $cid, 40);
$riwayatIsi = dompet_topup_riwayat($pdo, $cid, 8);
$qrisNyala = qris_aktif($pdo);
$merchantQris = qris_merchant($pdo);
$flash = flash_get();

$jumlahDitahan = 0;
if ($siap && $ringkas['ditahan'] > 0) {
    $st = $pdo->prepare("SELECT id FROM orders WHERE customer_id = ? AND status = 'awaiting_payment' AND bayar_saldo_pada IS NOT NULL AND saldo_dipotong_pada IS NULL ORDER BY id");
    $st->execute([$cid]);
    $orderDitahan = $st->fetchAll(PDO::FETCH_COLUMN);
    $jumlahDitahan = count($orderDitahan);
}

$waIsi = '';
if ($terbuka) {
    $waIsi = 'https://wa.me/' . ORDER_WHATSAPP . '?text=' . rawurlencode('Halo admin TemanCerita, saya ' . trim((string) $customer['name'])
        . ' mau isi saldo ' . format_rupiah((int) $terbuka['nominal']) . ' (permintaan isi saldo #' . (int) $terbuka['id'] . ').'
        . (!empty($terbuka['bukti']) ? ' Bukti bayarnya sudah saya unggah di website, mohon dicek ya.' : ''));
}

$page_title = 'Dompet Saldo | TemanCerita';
$page_noindex = true;
require_once __DIR__ . '/includes/header.php';
?>
<style>
.dp{--garis:#E3E9F7;--redup:#5B6785;--teks:#0E1A3D;--navy:#0F2D8A;}
.dp-bungkus{max-width:640px;margin:0 auto;padding:40px 0 80px;}
.dp-kartu{background:#fff;border:0;border-radius:22px;padding:24px 22px;margin-bottom:18px;color:var(--teks);box-shadow:0 22px 44px -22px rgba(3,8,30,.75),0 3px 10px rgba(3,8,30,.18);}
.dp-kartu h2{font-family:'DM Serif Display',serif;font-size:21px;color:var(--teks);margin:0 0 6px;font-weight:400;}
.dp-ket{font-size:13.5px;color:var(--redup);line-height:1.6;margin:0 0 16px;}
.dp-saldo{background:linear-gradient(140deg,#2347B8 0%,#16348F 55%,#0B2270 100%);border:1px solid rgba(160,190,255,.28);color:#fff;position:relative;overflow:hidden;padding:26px 24px;margin-bottom:26px;box-shadow:0 26px 46px -28px rgba(3,8,30,.95),0 0 0 6px rgba(120,160,255,.07);animation:dpApung 5s ease-in-out infinite;}
@keyframes dpApung{0%,100%{transform:translateY(0)}50%{transform:translateY(-4px)}}
@media (prefers-reduced-motion:reduce){.dp-saldo{animation:none}}
.dp-saldo::after{content:"";position:absolute;width:220px;height:220px;border-radius:50%;background:radial-gradient(circle,rgba(143,182,255,.28) 0%,transparent 70%);top:-90px;right:-60px;}
.dp-saldo small{display:block;font-size:12px;letter-spacing:.6px;text-transform:uppercase;color:#C8D7FF;font-weight:700;}
.dp-angka{display:block;font-size:36px;font-weight:800;letter-spacing:-.5px;margin:6px 0 4px;line-height:1.1;color:#fff;}
.dp-saldo p{margin:0;font-size:13px;color:#DCE6FF;line-height:1.6;position:relative;z-index:1;}
.dp-saldo .dp-tahan{margin-top:10px;background:rgba(255,255,255,.1);border-radius:12px;padding:9px 12px;}
.dp-saldo a{color:#fff;}
.dp-alert{border-radius:12px;padding:12px 15px;font-size:14px;line-height:1.6;margin-bottom:16px;}
.dp-alert.success{background:#E7EFFF;border:1px solid #B9CCF5;color:#0F2D8A;}
.dp-alert.error{background:#FDECEC;border:1px solid #F1B5B5;color:#8A1C1C;}
.dp-pilih{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px;margin-bottom:12px;}
.dp-pilih label{position:relative;display:block;cursor:pointer;}
.dp-pilih input{position:absolute;opacity:0;pointer-events:none;}
.dp-pilih span{display:block;border:1.5px solid var(--garis);border-radius:14px;padding:14px 14px 12px;transition:border-color .15s,background .15s;}
.dp-pilih b{display:block;font-size:17px;color:var(--teks);}
.dp-pilih em{display:block;font-style:normal;font-size:12px;color:var(--redup);margin-top:2px;}
.dp-pilih em.bonus{color:#9A5B00;font-weight:700;}
.dp-pilih input:checked + span{border-color:var(--navy);background:#EEF3FF;box-shadow:0 0 0 3px rgba(15,45,138,.12);}
.dp-pilih input:focus-visible + span{outline:2px solid var(--navy);outline-offset:2px;}
.dp-lain{display:flex;align-items:center;gap:8px;border:1.5px solid var(--garis);border-radius:14px;padding:4px 6px 4px 14px;margin-bottom:8px;}
.dp-lain span{font-weight:700;color:var(--redup);}
.dp-lain input{flex:1;border:0 !important;padding:10px 6px !important;font-size:16px !important;font-family:inherit;outline:none;background:transparent !important;min-width:0;}
.dp-catatan{font-size:12.5px;color:var(--redup);line-height:1.6;margin:0 0 16px;}
.dp-tombol{display:flex;align-items:center;justify-content:center;width:100%;background:var(--navy);color:#fff;border:0;border-radius:999px;padding:14px 18px;font-family:inherit;font-size:15.5px;font-weight:700;cursor:pointer;text-decoration:none;}
.dp-tombol:hover{background:#0B2270;color:#fff;}
.dp-tombol.garis{background:transparent;color:var(--navy);border:1.5px solid #B9CCF5;}
.dp-tombol.garis:hover{background:#EEF3FF;}
.dp-tombol.kecil{width:auto;display:inline-flex;padding:9px 16px;font-size:13.5px;}
.qr-kotak{border:1px solid var(--garis);border-radius:18px;padding:16px;text-align:center;margin:0 0 14px;}
.qr-kotak img{display:block;width:100%;max-width:280px;height:auto;margin:0 auto;}
.qr-kotak small{display:block;margin-top:8px;color:var(--redup);font-size:12px;line-height:1.5;}
.qr-nominal{display:flex;align-items:center;justify-content:space-between;gap:12px;background:#F3F6FD;border-radius:14px;padding:14px 16px;margin-bottom:14px;}
.qr-nominal span{display:block;font-size:12px;color:var(--redup);}
.qr-nominal b{display:block;font-size:24px;color:var(--teks);}
.qr-salin{background:#fff;border:1px solid #B9CCF5;color:var(--navy);border-radius:999px;padding:8px 14px;font-family:inherit;font-size:13px;font-weight:700;cursor:pointer;white-space:nowrap;}
.qr-langkah{margin:0 0 16px;padding:0;list-style:none;counter-reset:l;}
.qr-langkah li{counter-increment:l;position:relative;padding:0 0 9px 32px;font-size:14px;line-height:1.6;color:#33415C;}
.qr-langkah li::before{content:counter(l);position:absolute;left:0;top:1px;width:22px;height:22px;border-radius:50%;background:#E7EFFF;color:var(--navy);font-size:12px;font-weight:800;display:flex;align-items:center;justify-content:center;}
.qr-unggah{border:1.5px dashed #B9CCF5;border-radius:14px;padding:16px;margin-bottom:12px;}
.qr-unggah label{display:block;font-weight:700;margin-bottom:4px;color:var(--teks);}
.qr-unggah p{margin:0 0 12px;font-size:12.5px;color:var(--redup);line-height:1.55;}
.qr-unggah input[type=file]{display:block;width:100%;margin-bottom:12px;font-size:13px;color:#33415C;background:transparent !important;border:0 !important;padding:0 !important;}
.dp-sudah{display:flex;gap:12px;align-items:flex-start;background:#EEF3FF;border-radius:14px;padding:14px 16px;margin-bottom:14px;}
.dp-sudah svg{flex:0 0 22px;width:22px;height:22px;stroke:var(--navy);fill:none;stroke-width:2.4;stroke-linecap:round;stroke-linejoin:round;margin-top:2px;}
.dp-sudah b{display:block;font-size:15px;margin-bottom:2px;}
.dp-sudah span{font-size:13.5px;color:#33415C;line-height:1.6;}
.dp-aksi{display:flex;gap:10px;flex-wrap:wrap;align-items:center;justify-content:space-between;margin-top:6px;}
.dp-batal{background:none;border:0;color:#8A1C1C;font-family:inherit;font-size:13px;font-weight:600;cursor:pointer;padding:6px 0;text-decoration:underline;}
.dp-baris{display:flex;justify-content:space-between;align-items:center;gap:12px;padding:14px 0;border-top:1px solid var(--garis);font-size:14px;}
.dp-baris > div{min-width:0;}
.dp-baris > div > b{display:block;font-size:15px;}
.dp-baris:first-of-type{border-top:0;}
.dp-baris small{display:block;font-size:12px;color:var(--redup);margin-top:2px;}
.dp-baris b{white-space:nowrap;}
.dp-baris b.masuk{color:#12633A;}
.dp-baris b.keluar{color:#33415C;}
.dp-tanda{flex:0 0 auto;align-self:center;display:inline-flex;align-items:center;gap:6px;font-size:12px;font-weight:700;line-height:1;border-radius:999px;padding:7px 12px;background:#EEF2FB;color:#33415C;white-space:nowrap;box-shadow:0 4px 12px -6px rgba(15,45,138,.35);}
.dp-tanda::before{content:'';width:7px;height:7px;border-radius:50%;background:currentColor;opacity:.85;}
.dp-tanda.kuning{background:#FCEBCF;color:#9A5B00;}.dp-tanda.hijau{background:#D3F2DD;color:#12633A;}.dp-tanda.merah{background:#FBD5D5;color:#8A1C1C;}
.dp-kosong{font-size:14px;color:var(--redup);margin:0;}
.dp-kembali{display:inline-block;margin-bottom:14px;font-size:13.5px;color:#DCE7FF;text-decoration:none;}
details.dp-ulang summary{cursor:pointer;font-size:13px;color:var(--navy);font-weight:600;margin-bottom:12px;}
.qr-simpan{display:inline-block;margin-top:10px;background:#0F2D8A;color:#fff!important;border-radius:999px;padding:9px 16px;font-size:13.5px;font-weight:700;text-decoration:none}
</style>

<div class="container dp dp-bungkus">
    <a class="dp-kembali" href="dashboard-customer.php">&larr; Kembali ke dashboard</a>

    <?php if ($flash): ?>
        <div class="dp-alert <?= $flash['type'] === 'success' ? 'success' : 'error' ?>"><?= e($flash['message']) ?></div>
    <?php endif; ?>

    <div class="dp-kartu dp-saldo">
        <small>Saldo kamu</small>
        <span class="dp-angka"><?= e(format_rupiah($ringkas['tersedia'])) ?></span>
        <p>Bisa langsung dipakai untuk membayar pesanan. Pilih <b>Bayar pakai Saldo</b> di halaman pesanan.</p>
        <?php if ($ringkas['ditahan'] > 0): ?>
            <p class="dp-tahan"><?= e(format_rupiah($ringkas['ditahan'])) ?> sedang ditahan untuk <?= $jumlahDitahan ?> pesanan<?php if (!empty($orderDitahan)): ?> (<?php foreach ($orderDitahan as $i => $oid): ?><?= $i ? ', ' : '' ?><a href="pesanan-dibuat.php?id=<?= (int) $oid ?>">#<?= (int) $oid ?></a><?php endforeach; ?>)<?php endif; ?> yang menunggu dipotong admin.</p>
        <?php endif; ?>
    </div>

    <?php if (!$siap): ?>
        <div class="dp-kartu"><p class="dp-kosong">Dompet saldo sedang disiapkan. Coba buka lagi beberapa menit lagi.</p></div>
    <?php elseif ($terbuka): $nominal = (int) $terbuka['nominal']; $bonus = (int) $terbuka['bonus']; $sudahBukti = !empty($terbuka['bukti']); ?>
        <div class="dp-kartu" id="bayar">
            <h2>Isi saldo <?= e(format_rupiah($nominal)) ?></h2>
            <p class="dp-ket"><?= $bonus > 0 ? 'Saldo yang masuk nanti ' . e(format_rupiah($nominal + $bonus)) . ', sudah termasuk bonus ' . DOMPET_BONUS_PERSEN . '%.' : 'Saldo yang masuk nanti ' . e(format_rupiah($nominal)) . '.' ?></p>

            <?php if ($sudahBukti): ?>
                <div class="dp-sudah">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12l5 5L20 7"/></svg>
                    <div><b>Bukti bayar terkirim</b><span>Diunggah <?= e(date('j M Y, H:i', strtotime((string) $terbuka['bukti_diunggah']))) ?>. Biasanya dicek dalam beberapa menit pada jam aktif. Saldo masuk begitu admin mencocokkannya.</span></div>
                </div>
            <?php endif; ?>

            <?php if ($otomatis): ?>
                <div class="qr-kotak">
                    <img src="midtrans-qr.php?jenis=topup&amp;id=<?= (int) $terbuka['id'] ?>" alt="Kode QRIS untuk isi saldo" width="280" height="280" loading="eager">
                    <small>Kode ini khusus isi saldo ini dan berlaku 30 menit.</small>
                </div>
                <div class="qr-nominal">
                    <div><span>Total bayar</span><b><?= e(format_rupiah($nominal)) ?></b></div>
                </div>
                <ol class="qr-langkah">
                    <li>Buka aplikasi bank atau e-wallet, pilih <b>Scan QRIS</b>. Nominalnya sudah terisi otomatis.</li>
                    <li>Selesai. Saldo masuk otomatis begitu uangnya diterima, tanpa unggah bukti. Halaman ini berganti sendiri.</li>
                </ol>
                <script>
                (function () {
                    var tanya = function () {
                        fetch('midtrans-qr.php?jenis=topup&id=<?= (int) $terbuka['id'] ?>&status=1', {credentials: 'same-origin', cache: 'no-store'})
                            .then(function (r) { return r.json(); })
                            .then(function (d) { if (d && d.lunas) { location.reload(); } else { setTimeout(tanya, 5000); } })
                            .catch(function () { setTimeout(tanya, 8000); });
                    };
                    setTimeout(tanya, 5000);
                })();
                </script>
            <?php elseif ($qrisNyala): ?>
                <?php if ($sudahBukti): ?><details class="dp-ulang"><summary>Salah kirim gambar? Unggah ulang buktinya</summary><?php endif; ?>
                <?php if (!$sudahBukti): ?>
                    <div class="qr-kotak">
                        <img src="qris-gambar.php?t=<?= (int) $terbuka['id'] ?>" alt="Kode QRIS untuk isi saldo" width="280" height="280" loading="eager">
                        <?php if (tc_aplikasi()): ?><a class="qr-simpan" href="qris-gambar.php?t=<?= (int) $terbuka['id'] ?>&amp;unduh=1" download>Simpan QRIS ke galeri</a><?php endif; ?>
                        <?php if ($merchantQris !== ''): ?><small>Nama yang muncul di aplikasimu: <b><?= e($merchantQris) ?></b>. Itu memang akun pembayaran kami.</small><?php endif; ?>
                    </div>
                    <div class="qr-nominal">
                        <div><span>Bayar persis</span><b><?= e(format_rupiah($nominal)) ?></b></div>
                        <button type="button" class="qr-salin" data-salin="<?= $nominal ?>">Salin angka</button>
                    </div>
                    <ol class="qr-langkah">
                        <li>Buka aplikasi bank atau e-wallet, pilih <b>Scan QRIS</b>. Kalau halaman ini dibuka di HP yang sama, simpan dulu gambarnya lalu pilih dari galeri.</li>
                        <li>Ketik nominal <b>persis <?= e(format_rupiah($nominal)) ?></b>, jangan dibulatkan.</li>
                        <li>Simpan tangkapan layar bukti bayarnya, lalu unggah di bawah.</li>
                    </ol>
                <?php endif; ?>
                <form class="qr-unggah" method="post" enctype="multipart/form-data">
                    <?= csrf_field() ?>
                    <input type="hidden" name="aksi" value="bukti">
                    <input type="hidden" name="topup_id" value="<?= (int) $terbuka['id'] ?>">
                    <label for="bukti"><?= $sudahBukti ? 'Unggah bukti yang benar' : 'Unggah bukti bayar' ?></label>
                    <p>Tangkapan layar dari aplikasi, JPG atau PNG, maksimal 5 MB. Yang penting terlihat nominal dan jamnya.</p>
                    <input id="bukti" type="file" name="bukti" accept="image/png,image/jpeg,image/webp" required>
                    <button type="submit" class="dp-tombol">Kirim bukti bayar</button>
                </form>
                <?php if ($sudahBukti): ?></details><?php endif; ?>
            <?php else: ?>
                <p class="dp-ket">Pembayaran QRIS sedang tidak aktif. Kirim pesan ke admin lewat WhatsApp untuk cara bayarnya. Saldo masuk setelah admin menerima pembayaranmu.</p>
            <?php endif; ?>

            <div class="dp-aksi">
                <a class="dp-tombol garis kecil" href="<?= e($waIsi) ?>" target="_blank" rel="noopener"><?= $sudahBukti ? 'Kabari admin di WhatsApp' : 'Tanya admin di WhatsApp' ?></a>
                <form method="post" onsubmit="return confirm('Batalkan isi saldo <?= e(format_rupiah($nominal)) ?>?<?= $sudahBukti ? ' Kalau kamu sudah membayar, jangan dibatalkan, tunggu admin mengeceknya.' : '' ?>')">
                    <?= csrf_field() ?>
                    <input type="hidden" name="aksi" value="batal">
                    <input type="hidden" name="topup_id" value="<?= (int) $terbuka['id'] ?>">
                    <button type="submit" class="dp-batal">Batalkan isi saldo</button>
                </form>
            </div>
        </div>
    <?php else: ?>
        <div class="dp-kartu">
            <h2>Isi saldo</h2>
            <p class="dp-ket">Isi sekali, pakai berkali-kali. Isi <?= e(format_rupiah(DOMPET_BONUS_MIN)) ?> ke atas dapat bonus <?= DOMPET_BONUS_PERSEN ?>%.</p>
            <form method="post" id="formIsi">
                <?= csrf_field() ?>
                <input type="hidden" name="aksi" value="buat">
                <div class="dp-pilih" role="radiogroup" aria-label="Pilih nominal">
                    <?php foreach (DOMPET_PILIHAN as $i => $n): $b = dompet_bonus($n); ?>
                        <label>
                            <input type="radio" name="nominal" value="<?= $n ?>"<?= $i === 1 ? ' checked' : '' ?>>
                            <span><b><?= e(format_rupiah($n)) ?></b><?php if ($b > 0): ?><em class="bonus">+ bonus <?= e(format_rupiah($b)) ?></em><?php else: ?><em>tanpa bonus</em><?php endif; ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
                <div class="dp-lain">
                    <span>Rp</span>
                    <input type="text" name="nominal_lain" id="nominalLain" inputmode="numeric" autocomplete="off" placeholder="Nominal lain, minimal <?= number_format(DOMPET_MIN_TOPUP, 0, ',', '.') ?>" aria-label="Nominal lain">
                </div>
                <p class="dp-catatan" id="infoBonus">Saldo hanya untuk membayar pesanan di TemanCerita dan tidak bisa dicairkan. Kalau pesanan yang dibayar saldo direfund, uangnya kembali ke saldo.</p>
                <button type="submit" class="dp-tombol">Lanjut bayar</button>
            </form>
        </div>
    <?php endif; ?>

    <div class="dp-kartu">
        <h2>Riwayat saldo</h2>
        <?php if (!$riwayat): ?>
            <p class="dp-kosong">Belum ada transaksi. Isi saldo pertamamu di atas.</p>
        <?php else: ?>
            <?php foreach ($riwayat as $m): $jml = (int) $m['jumlah']; ?>
                <div class="dp-baris">
                    <div><?= e(dompet_keterangan($m)) ?><small><?= e(date('j M Y, H:i', strtotime((string) $m['created_at']))) ?></small></div>
                    <b class="<?= $jml >= 0 ? 'masuk' : 'keluar' ?>"><?= $jml >= 0 ? '+' : '−' ?><?= e(format_rupiah(abs($jml))) ?></b>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <?php $isiLama = array_values(array_filter($riwayatIsi, static fn ($t) => !in_array($t['status'], ['menunggu_bayar', 'menunggu_cek'], true))); ?>
    <?php if ($isiLama): ?>
        <div class="dp-kartu">
            <h2>Permintaan isi saldo</h2>
            <?php foreach ($isiLama as $t): ?>
                <div class="dp-baris">
                    <div><b><?= e(format_rupiah((int) $t['nominal'])) ?><?= (int) $t['bonus'] > 0 && $t['status'] === 'diterima' ? ' + bonus ' . e(format_rupiah((int) $t['bonus'])) : '' ?></b>
                        <small><?= e(date('j M Y, H:i', strtotime((string) $t['created_at']))) ?><?= $t['status'] === 'ditolak' && !empty($t['catatan_admin']) ? ' · ' . e((string) $t['catatan_admin']) : '' ?></small></div>
                    <span class="dp-tanda <?= ['diterima' => 'hijau', 'ditolak' => 'merah'][$t['status']] ?? '' ?>"><?= e(DOMPET_TOPUP_STATUS[$t['status']] ?? $t['status']) ?></span>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<script>
(function () {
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
    var lain = document.getElementById('nominalLain');
    if (!lain) { return; }
    var radios = document.querySelectorAll('#formIsi input[name=nominal]');
    var info = document.getElementById('infoBonus');
    var asli = info.textContent;
    var rp = function (n) { return 'Rp' + n.toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.'); };
    lain.addEventListener('input', function () {
        var n = parseInt(lain.value.replace(/[^0-9]/g, ''), 10) || 0;
        lain.value = n ? n.toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.') : '';
        radios.forEach(function (r) { r.checked = false; });
        if (!n) { info.textContent = asli; return; }
        if (n < <?= DOMPET_MIN_TOPUP ?>) { info.textContent = 'Minimal ' + rp(<?= DOMPET_MIN_TOPUP ?>) + '.'; return; }
        var bonus = n >= <?= DOMPET_BONUS_MIN ?> ? Math.floor(n * <?= DOMPET_BONUS_PERSEN ?> / 100) : 0;
        info.textContent = bonus ? 'Saldo yang masuk ' + rp(n + bonus) + ', termasuk bonus ' + rp(bonus) + '.' : 'Saldo yang masuk ' + rp(n) + '. Isi ' + rp(<?= DOMPET_BONUS_MIN ?>) + ' ke atas dapat bonus <?= DOMPET_BONUS_PERSEN ?>%.';
    });
    radios.forEach(function (r) { r.addEventListener('change', function () { lain.value = ''; info.textContent = asli; }); });
})();
</script>
<script src="assets/js/kirim-bukti.js?v=<?= (int) @filemtime(__DIR__ . '/assets/js/kirim-bukti.js') ?>" defer></script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
