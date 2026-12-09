<?php
/**
 * TemanCerita - Talent Batch 2 memilih jadwal interview.
 *
 * Hanya bisa dibuka talent yang tesnya dinyatakan lolos oleh HRD. Slot dibuat
 * HRD di admin > Jadwal Interview. Satu talent satu slot, dan jadwal bisa
 * diganti atau dibatalkan sampai 3 jam sebelum mulai. Interviewnya lewat video
 * call WhatsApp ke nomor yang ada di profil talent.
 */
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/mailer.php';
require_once __DIR__ . '/includes/rekrut.php';

$pdo = temancerita_db();
require_talent_login();
$talent = current_talent($pdo);
if (!$talent) {
    logout_talent();
    redirect('masuk.php');
}
$talentId = (int) $talent['id'];

if (!rekrut_boleh_pilih_jadwal($pdo, $talent)) {
    flash_set('error', 'Halaman jadwal interview terbuka setelah kamu dinyatakan lolos tes seleksi.');
    redirect('dashboard-talent.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $aksi = (string) ($_POST['aksi'] ?? '');
    if ($aksi === 'pilih') {
        $h = rekrut_pilih_slot($pdo, $talent, (int) ($_POST['slot'] ?? 0));
        $h['ok']
            ? flash_set('success', 'Jadwal tersimpan: ' . rekrut_label_waktu((string) $h['slot']['mulai']) . '. HRD akan video call WhatsApp ke nomormu di jam itu.')
            : flash_set('error', (string) $h['error']);
    } elseif ($aksi === 'batal') {
        $h = rekrut_batal_slot($pdo, $talentId);
        $h['ok'] ? flash_set('success', 'Jadwal dibatalkan. Pilih jam lain di bawah ya.') : flash_set('error', (string) $h['error']);
    }
    redirect('jadwal-interview.php');
}

$flash = flash_get();
$slotSaya = rekrut_slot_talent($pdo, $talentId);
$bolehUbah = $slotSaya ? rekrut_boleh_ubah($slotSaya) : true;
$kosong = rekrut_slot_kosong($pdo);
$perHari = [];
foreach ($kosong as $s) {
    $perHari[substr((string) $s['mulai'], 0, 10)][] = $s;
}

$page_title = 'Pilih Jadwal Interview | TemanCerita';
$page_noindex = true;
require_once __DIR__ . '/includes/header.php';
?>
<style>
.jw-wrap{max-width:820px;margin:0 auto;}
.jw-kartu{background:linear-gradient(160deg,#1D49AF 0%,#193E96 100%);border:1px solid var(--border);border-radius:18px;padding:24px 26px;margin-bottom:18px;}
.jw-kartu h2{margin:0 0 10px;font-size:22px;color:#FFF;}
.jw-kartu p{color:#EAF0FF;line-height:1.7;margin:0 0 10px;font-size:14.5px;}
.jw-pilihan{background:rgba(123,165,255,.12);border:1px solid rgba(123,165,255,.5);border-radius:14px;padding:16px 18px;margin:14px 0 4px;}
.jw-pilihan b{display:block;color:#FFF;font-size:19px;margin-bottom:4px;}
.jw-hari{margin:22px 0 10px;color:#FFF;font-size:16px;font-weight:700;}
.jw-jam{display:flex;flex-wrap:wrap;gap:10px;}
.jw-jam form{margin:0;}
.jw-jam button{background:#193E96;border:1px solid var(--border);color:#FFF;border-radius:12px;padding:11px 18px;font-size:15px;font-weight:600;font-family:inherit;cursor:pointer;font-variant-numeric:tabular-nums;}
.jw-jam button:hover{border-color:#7BA5FF;background:rgba(123,165,255,.16);}
.jw-kosong{color:#EAF0FF;background:#193E96;border:1px dashed var(--border);border-radius:14px;padding:22px;text-align:center;line-height:1.7;}
.jw-info{list-style:none;padding:0;margin:12px 0 0;}
.jw-info li{position:relative;padding:6px 0 6px 24px;color:#D8E4FA;font-size:14px;line-height:1.6;}
.jw-info li::before{content:"";position:absolute;left:6px;top:14px;width:7px;height:7px;border-radius:50%;background:#7BA5FF;}
</style>

<main class="container" style="padding:36px 0 60px;">
<div class="jw-wrap">
    <?php if ($flash): ?>
        <div class="alert alert-<?= e($flash['type']) ?>"><div><?= e($flash['message']) ?></div></div>
    <?php endif; ?>

    <div class="jw-kartu">
        <h2>Jadwal interview</h2>
        <p>Selamat, kamu lolos tes seleksi. Interviewnya lewat <b>video call WhatsApp</b> bersama HRD TemanCerita, sekitar 15 sampai 20 menit.</p>
        <ul class="jw-info">
            <li>HRD akan menelepon ke nomor <b><?= e((string) $talent['phone']) ?></b>. Kalau nomornya salah, perbaiki dulu di menu Profil di dashboard.</li>
            <li>Siapkan tempat yang tenang, sinyal yang stabil, dan pencahayaan yang cukup supaya wajahmu terlihat jelas.</li>
            <li>Jadwal bisa diganti atau dibatalkan paling lambat <?= REKRUT_BATAS_UBAH_JAM ?> jam sebelum mulai.</li>
        </ul>

        <?php if ($slotSaya): ?>
            <div class="jw-pilihan">
                <span style="color:#EAF0FF;font-size:13px">Jadwal kamu</span>
                <b><?= e(rekrut_label_waktu((string) $slotSaya['mulai'])) ?></b>
                <?php if ($slotSaya['status'] === 'selesai'): ?>
                    <span style="color:#EAF0FF;font-size:14px">Interview sudah selesai. Keputusan akhir akan muncul di dashboard.</span>
                <?php elseif ($slotSaya['status'] === 'tidak_hadir'): ?>
                    <span style="color:#FFD990;font-size:14px">Kamu tercatat tidak hadir di jadwal ini. Hubungi admin lewat WhatsApp kalau ingin dijadwalkan ulang.</span>
                <?php elseif ($bolehUbah): ?>
                    <form method="post" style="margin-top:10px" onsubmit="return confirm('Batalkan jadwal ini? Slotnya akan dibuka lagi untuk orang lain.');">
                        <?= csrf_field() ?>
                        <input type="hidden" name="aksi" value="batal">
                        <button type="submit" class="btn btn-ghost" style="font-size:13.5px">Batalkan jadwal</button>
                    </form>
                    <span style="color:#EAF0FF;font-size:13px;display:block;margin-top:8px">Mau ganti jam? Langsung pilih jam lain di bawah.</span>
                <?php else: ?>
                    <span style="color:#EAF0FF;font-size:14px">Jadwal kurang dari <?= REKRUT_BATAS_UBAH_JAM ?> jam lagi, jadi sudah tidak bisa diganti dari sini.</span>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>

    <?php if (!$slotSaya || ($slotSaya['status'] === 'dipesan' && $bolehUbah)): ?>
        <h3 style="color:#FFF;margin:26px 0 4px"><?= $slotSaya ? 'Ganti ke jam lain' : 'Pilih jam yang paling pas' ?></h3>
        <p style="color:#EAF0FF;margin:0 0 6px;font-size:14px">Semua jam dalam WIB. Satu jam hanya untuk satu orang, siapa cepat dia dapat.</p>
        <?php if (!$perHari): ?>
            <div class="jw-kosong">Jadwal untuk minggu ini sedang disiapkan HRD.<br>Cek lagi halaman ini besok, atau tunggu kabar di grup WhatsApp Batch 2.</div>
        <?php endif; ?>
        <?php foreach ($perHari as $tgl => $daftar): ?>
            <div class="jw-hari"><?= e(preg_replace('/ · .*$/', '', rekrut_label_waktu($tgl . ' 00:00:00'))) ?></div>
            <div class="jw-jam">
                <?php foreach ($daftar as $s): ?>
                    <form method="post" onsubmit="return confirm('Pilih <?= e(rekrut_label_waktu((string) $s['mulai'])) ?>?');">
                        <?= csrf_field() ?>
                        <input type="hidden" name="aksi" value="pilih">
                        <input type="hidden" name="slot" value="<?= (int) $s['id'] ?>">
                        <button type="submit"><?= e(date('H.i', strtotime((string) $s['mulai']))) ?></button>
                    </form>
                <?php endforeach; ?>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>

    <p style="margin-top:28px"><a href="dashboard-talent.php" class="btn btn-ghost">Kembali ke dashboard</a></p>
</div>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
