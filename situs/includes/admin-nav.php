<?php
/**
 * Bilah navigasi bersama untuk semua halaman admin.
 *
 * Pemakaian, setelah require_admin_login() dan $pdo tersedia:
 *   $navAktif = 'order';           // kunci halaman yang sedang dibuka
 *   require __DIR__ . '/../includes/admin-nav.php';
 *
 * Sejak 16 Nov 2026 bentuknya bilah samping di kiri, dikelompokkan menurut
 * pekerjaan: Harian, Rekrutmen, Pengaturan. Di layar sempit bilahnya
 * disembunyikan dan dibuka lewat tombol menu di pojok kiri atas.
 *
 * Menu yang sudah lama tidak dipakai dilepas dari sini atas permintaan
 * pemilik: Undang ke Grup WA, Google Sheets, Nomor kembar, Blokir
 * pendaftaran, Log email, dan Pengaturan email. Berkas halamannya tidak
 * dihapus, jadi alamatnya masih bisa dibuka langsung dan menunya bisa
 * dikembalikan dengan menambah satu baris di $navGrup.
 */
require_once __DIR__ . '/admin.php';
require_once __DIR__ . '/angkatan.php';
require_once __DIR__ . '/rekrut.php';

$navAktif = $navAktif ?? '';
/* Angka di menu dihitung dengan sembilan kueri COUNT, dan menu ini tampil di
   SETIAP halaman admin. Hasilnya disimpan 20 detik di berkas kecil supaya
   pindah-pindah halaman tidak menghitung ulang semuanya. Setiap tindakan
   admin (POST) menghapus simpanannya, jadi angka sesudah menekan tombol
   selalu baru. Lihat admin_nav_hitung_buang() di includes/admin.php. */
$navSimpanan = admin_nav_hitung_berkas();
$navHitung = null;
$navMt = @filemtime($navSimpanan);
if ($navMt !== false && (time() - $navMt) < ADMIN_NAV_HITUNG_DETIK) {
    $navIsiSimpanan = json_decode((string) @file_get_contents($navSimpanan), true);
    if (is_array($navIsiSimpanan) && isset($navIsiSimpanan['order'])) {
        $navHitung = array_map('intval', $navIsiSimpanan);
    }
}
if ($navHitung === null) {
    $navHitung = [
        'identitas' => 0,'order' => 0, 'penarikan' => 0, 'tes' => 0, 'talent' => 0, 'aktif' => 0, 'offline' => 0, 'seleksi' => 0, 'interview' => 0];
    try {
        $navHitung['order'] = (int) $pdo->query("SELECT COUNT(*) FROM orders WHERE status = 'awaiting_payment'")->fetchColumn();
        $navHitung['penarikan'] = (int) $pdo->query("SELECT COUNT(*) FROM penarikan WHERE status = 'menunggu'")->fetchColumn();
        /* Angka di menu Talent dan Hasil Tes hanya menghitung Batch 2, supaya
           yang terlihat adalah pekerjaan baru, bukan sisa angkatan lama. */
        $navHitung['tes'] = (int) $pdo->query("SELECT COUNT(*) FROM tes_hasil h JOIN talents t ON t.id = h.talent_id WHERE h.status = 'selesai' AND h.versi = 1 AND " . angkatan_sql('baru', 't.created_at'))->fetchColumn();
        $navHitung['talent'] = (int) $pdo->query("SELECT COUNT(*) FROM talents WHERE is_approved = 0 AND arsip_pada IS NULL AND " . angkatan_sql('baru'))->fetchColumn();
        $navHitung['identitas'] = (int) $pdo->query("SELECT COUNT(*) FROM talents WHERE ktp_status = 'menunggu'")->fetchColumn();
        /* Yang ditunjukkan di menu Talent Aktif adalah jumlah yang sedang libur,
           bukan jumlah seluruh talent aktif. Angka yang tidak pernah berubah
           tidak berguna sebagai penanda; yang sedang libur itu yang perlu
           sesekali dilirik. */
        $navHitung['aktif'] = (int) $pdo->query("SELECT COUNT(*) FROM talents WHERE is_approved = 1 AND is_active = 0 AND arsip_pada IS NULL")->fetchColumn();
    } catch (Throwable $e) {
    }
    /* Order yang dicancel talent padahal sudah dibayar dan belum dialihkan ikut
       dihitung di angka Order, karena customernya sedang menunggu. */
    try {
        try {
            $navHitung['order'] += (int) $pdo->query("SELECT COUNT(*) FROM orders WHERE status = 'cancelled' AND dibatalkan_oleh IN ('talent', 'admin') AND dialihkan_ke IS NULL AND refund_pada IS NULL")->fetchColumn();
        } catch (Throwable $e) {
            /* kolom refund belum ada: hitungan lama */
            $navHitung['order'] += (int) $pdo->query("SELECT COUNT(*) FROM orders WHERE status = 'cancelled' AND dibatalkan_oleh IN ('talent', 'admin') AND dialihkan_ke IS NULL")->fetchColumn();
        }
    } catch (Throwable $e) {
    }

    /* Rekrutmen Batch 2: hasil tes yang menunggu keputusan HRD, dan interview hari ini. */
    try {
        $navHitung['seleksi'] = (int) $pdo->query("SELECT COUNT(*) FROM tes_hasil h JOIN talents t ON t.id = h.talent_id WHERE h.versi = " . TES2_VERSI . " AND h.status <> 'berjalan' AND h.keputusan = 'menunggu' AND t.is_approved = 0")->fetchColumn();
        $navHitung['interview'] = (int) $pdo->query("SELECT COUNT(*) FROM interview_slot WHERE DATE(mulai) = CURDATE() AND talent_id IS NOT NULL AND status = 'dipesan'")->fetchColumn();
    } catch (Throwable $e) {
    }

    /* Pendaftar offline date dalam 7 hari terakhir. Talent mendaftar sendiri
       tanpa persetujuan admin, jadi angka ini yang memberi tahu ada yang baru
       masuk. Dihitung terpisah supaya galat di sini tidak menghapus angka lain. */
    try {
        require_once __DIR__ . '/offline-admin.php';
        $navHitung['offline'] = offline_admin_jumlah_baru($pdo);
    } catch (Throwable $e) {
    }
    /* Contoh suara talent yang menunggu ditinjau (11 Des 2026). */
    try {
        require_once __DIR__ . '/contoh-suara.php';
        $navHitung['contohsuara'] = cs_jumlah_menunggu($pdo);
    } catch (Throwable $e) {
        $navHitung['contohsuara'] = 0;
    }
    /* Laporan pengguna yang belum diambil admin (10 Des 2026). */
    try {
        $navHitung['laporan'] = (int) $pdo->query("SELECT COUNT(*) FROM laporan_kasus WHERE status = 'baru'")->fetchColumn();
    } catch (Throwable $e) {
        $navHitung['laporan'] = 0;
    }
    /* Dompet Saldo (30 Nov 2026): isi saldo yang buktinya masuk dan order yang menunggu potong saldo. */
try {
    require_once __DIR__ . '/dompet.php';
    $navHitung['dompet'] = dompet_menunggu_jumlah($pdo);
} catch (Throwable $e) {
    $navHitung['dompet'] = 0;
}
$navSementara = $navSimpanan . '.' . getmypid() . '.tmp';
    if (@file_put_contents($navSementara, json_encode($navHitung)) !== false) {
        @rename($navSementara, $navSimpanan);
    }
}

if (isset($GLOBALS['__tc_waktu'])) {
    $GLOBALS['__tc_waktu']['menu'] = microtime(true) - (float) ($_SERVER['REQUEST_TIME_FLOAT'] ?? microtime(true));
}

/* [berkas, label, angka, ikon] */
$navGrup = [
    'Ringkasan' => [
        'kpi' => ['kpi.php', 'KPI', 0, 'grafik'],
        'asal' => ['asal-order.php', 'Asal order', 0, 'pin'],
    ],
    'Harian' => [
        'order'     => ['order.php', 'Order', $navHitung['order'], 'order'],
        'dompet' => ['dompet.php', 'Dompet Saldo', $navHitung['dompet'] ?? 0, 'dompet'],
'penarikan' => ['penarikan.php', 'Penarikan Saldo', $navHitung['penarikan'], 'dompet'],
        'aktif'     => ['talent-aktif.php', 'Talent Aktif', $navHitung['aktif'], 'orang'],
        'offline'   => ['offline-date.php', 'Rental Pacar', $navHitung['offline'], 'pin'],
        'identitas' => ['verifikasi-identitas.php', 'Verifikasi KTP', $navHitung['identitas'] ?? 0, 'kartu'],
        'laporan'   => ['laporan.php', 'Laporan', $navHitung['laporan'] ?? 0, 'cek'],
        'contohsuara' => ['contoh-suara.php', 'Contoh suara', $navHitung['contohsuara'] ?? 0, 'cek'],
        'galeri'      => ['galeri-talent.php', 'Foto talent', 0, 'cek'],
    ],
    'Rekrutmen' => [
        'talent'    => ['index.php', 'Pendaftar Talent', $navHitung['talent'], 'daftar'],
        /* 3 Nov 2026: menu Seleksi dan Hasil Tes digabung. Angkanya dijumlah
           supaya satu menu ini mewakili seluruh antrean hasil tes. */
        'tes'       => ['tes-hasil.php', 'Hasil Tes', $navHitung['seleksi'] + $navHitung['tes'], 'cek'],
        'interview' => ['interview.php', 'Jadwal Interview', $navHitung['interview'], 'kalender'],
        'undangan'  => ['undangan-email.php', 'Undangan email', 0, 'surat'],
    ],
    'Pengaturan' => [
        'level'    => ['level.php', 'Level talent', 0, 'tangga'],
        'levelc'   => ['level-customer.php', 'Level customer', 0, 'tangga'],
        'reset'    => ['reset-darurat.php', 'Reset sandi darurat', 0, 'kunci'],
        'keamanan' => ['keamanan.php', 'Keamanan & login', 0, 'perisai'],
    ],
];
/* Situs uji (uji.temanceritaa.com) tidak pernah mengirim email sungguhan,
   jadi punya kotak surat sendiri. Di website asli konstanta ini tidak ada
   dan menu ini tidak muncul. */
if (defined('TC_LINGKUNGAN') && TC_LINGKUNGAN === 'uji') {
    $navGrup['Pengaturan']['emailuji'] = ['email-uji.php', 'Kotak surat uji', 0, 'surat'];
}
if (admin_adalah_pemilik()) {
    /* QRIS menentukan ke mana uang customer masuk, kunci Google menentukan
       siapa bisa masuk ke akun customer, dan token Telegram menentukan ke
       mana kabar order dikirim. Tiga-tiganya pemilik saja. */
    $navGrup['Pengaturan']['qris'] = ['pengaturan-qris.php', 'Pembayaran QRIS', 0, 'qr'];
    $navGrup['Pengaturan']['telegram'] = ['pengaturan-telegram.php', 'Notifikasi Telegram', 0, 'lonceng'];
    $navGrup['Pengaturan']['google'] = ['pengaturan-google.php', 'Masuk dengan Google', 0, 'kunci'];
    $navGrup['Pengaturan']['facebook'] = ['pengaturan-facebook.php', 'Masuk dengan Facebook', 0, 'kunci'];
    $navGrup['Pengaturan']['galatapl'] = ['galat-aplikasi.php', 'Galat aplikasi', 0, 'perisai'];
    $navGrup['Pengaturan']['aplikasi'] = ['pengaturan-aplikasi.php', 'Aplikasi HP (telepon & notif)', 0, 'kunci'];
    $navGrup['Pengaturan']['tim'] = ['tim.php', 'Tim admin', 0, 'tim'];
}

/* Menu yang isinya uang dan dokumen identitas disembunyikan dari staf dan HRD.
   Halamannya sendiri sudah dijaga require_admin_uang() dan
   require_admin_identitas(); yang di sini supaya menunya tidak menggoda untuk
   diklik, bukan sebagai pengaman utama. */
if (!admin_boleh_uang()) {
    unset($navGrup['Ringkasan']['asal'], $navGrup['Harian']['penarikan'], $navGrup['Pengaturan']['level'], $navGrup['Pengaturan']['levelc']);
}
if (!admin_boleh_identitas()) {
    unset($navGrup['Harian']['identitas']);
}
/* HRD hanya melihat menu rekrutmen, Admin order hanya menu Order. */
if (isset(ADMIN_PERAN_TERBATAS[admin_peran_aktif()])) {
    foreach ($navGrup as $navNamaGrup => $navIsi) {
        $navGrup[$navNamaGrup] = array_filter($navIsi, static fn ($m) => admin_halaman_boleh($m[0]));
    }
}
$navGrup = array_filter($navGrup);

$navIkon = [
    'grafik'   => '<path d="M5 19V11M12 19V5M19 19v-6M3 19.5h18"/>',
    'order'    => '<path d="M6 7h12l-1 12H7L6 7z"/><path d="M9 7a3 3 0 0 1 6 0"/>',
    'dompet'   => '<rect x="3" y="6" width="18" height="13" rx="2.5"/><path d="M16 12.5h2"/><path d="M3 10h18"/>',
    'orang'    => '<circle cx="12" cy="8.5" r="3.5"/><path d="M5 20c.8-3.6 3.5-5.5 7-5.5s6.200 1.900 7 5.500"/>',
    'pin'      => '<path d="M12 21s-6.500-5.600-6.500-10.500a6.500 6.500 0 0 1 13 0C18.500 15.400 12 21 12 21z"/><circle cx="12" cy="10.500" r="2.300"/>',
    'kartu'    => '<rect x="3" y="5.500" width="18" height="13" rx="2.500"/><circle cx="8.500" cy="11" r="2"/><path d="M13 10h5M13 13.500h5M5.500 16c.5-1.300 1.600-2 3-2s2.500.7 3 2"/>',
    'daftar'   => '<rect x="5" y="4" width="14" height="17" rx="2.500"/><path d="M9 9h6M9 13h6M9 17h3"/>',
    'cek'      => '<circle cx="12" cy="12" r="8.500"/><path d="M8.500 12.300l2.400 2.400 4.600-5"/>',
    'kalender' => '<rect x="4" y="5.500" width="16" height="14.500" rx="2.500"/><path d="M4 10h16M8.500 3.500v4M15.500 3.500v4"/>',
    'surat'    => '<rect x="3.500" y="6" width="17" height="12.500" rx="2.500"/><path d="M4.500 8l7.500 5.500L19.500 8"/>',
    'tangga'   => '<path d="M4 19h4v-4h4v-4h4V7h4"/>',
    'kunci'    => '<rect x="5.500" y="10.500" width="13" height="9.500" rx="2.500"/><path d="M8.500 10.500V8a3.500 3.500 0 0 1 7 0v2.500"/>',
    'perisai'  => '<path d="M12 3.500l7 2.700v5.300c0 4.300-2.900 7.400-7 9-4.100-1.600-7-4.700-7-9V6.200l7-2.700z"/>',
    'qr'       => '<rect x="4" y="4" width="6.500" height="6.500" rx="1"/><rect x="13.500" y="4" width="6.500" height="6.500" rx="1"/><rect x="4" y="13.500" width="6.500" height="6.500" rx="1"/><path d="M13.500 13.500h3v3h-3zM20 20h-2.500M20 13.500V16"/>',
    'lonceng'  => '<path d="M6.500 16.500V11a5.500 5.500 0 0 1 11 0v5.500l1.500 2h-14l1.500-2z"/><path d="M10.500 20.500a1.600 1.600 0 0 0 3 0"/>',
    'tim'      => '<circle cx="9" cy="9" r="3"/><circle cx="17" cy="10" r="2.300"/><path d="M3.500 19c.6-3 2.700-4.500 5.500-4.500s4.900 1.500 5.500 4.500M15.500 15c2.300 0 4 1.200 4.700 3.500"/>',
];
$navNamaLengkap = (string) ($_SESSION['admin_nama_lengkap'] ?? admin_nama_aktif());
?>
<style>
/* Bilah samping admin. Aturan body di sini sengaja ditaruh sesudah gaya
   halaman, supaya ruang untuk bilahnya tersedia tanpa mengubah tiap halaman. */
body{padding-left:252px;}
.an{position:fixed;left:0;top:0;bottom:0;width:252px;background:#0F2D8A;color:#fff;font-family:'DM Sans',system-ui,sans-serif;display:flex;flex-direction:column;z-index:60;box-sizing:border-box;}
.an-merek{display:block;font-family:'DM Serif Display',serif;font-size:21px;color:#fff;text-decoration:none;padding:20px 20px 14px;white-space:nowrap;}
.an-merek span{color:#8FB4FF;}
.an-merek small{display:block;font-family:'DM Sans',sans-serif;font-size:10.5px;font-weight:700;letter-spacing:1.4px;color:#93AEE0;margin-top:2px;}
.an-gulir{flex:1;overflow-y:auto;padding:2px 12px 12px;scrollbar-width:thin;scrollbar-color:rgba(255,255,255,.25) transparent;}
.an-grup{font-size:10.5px;font-weight:700;letter-spacing:1.2px;text-transform:uppercase;color:#93AEE0;padding:16px 10px 6px;}
.an-gulir a{display:flex;align-items:center;gap:11px;color:#D5E1F8;text-decoration:none;font-size:14px;font-weight:600;padding:9px 10px;border-radius:10px;margin-bottom:2px;line-height:1.25;}
.an-gulir a svg{width:19px;height:19px;flex:0 0 19px;fill:none;stroke:currentColor;stroke-width:1.700;stroke-linecap:round;stroke-linejoin:round;opacity:.9;}
.an-gulir a span.an-label{flex:1;min-width:0;}
.an-gulir a:hover{background:rgba(255,255,255,.09);color:#fff;}
.an-gulir a.aktif{background:#fff;color:#0F2D8A;}
.an-angka{display:inline-block;min-width:20px;padding:1px 7px;border-radius:999px;background:#F5A524;color:#3A2600;font-size:11px;font-weight:800;text-align:center;line-height:1.6;}
.an-gulir a.aktif .an-angka{background:#0F2D8A;color:#fff;}
.an-kaki{border-top:1px solid rgba(255,255,255,.14);padding:12px;display:flex;align-items:center;gap:8px;}
.an-siapa{flex:1;min-width:0;display:flex;align-items:center;gap:9px;color:#C7D7F5;text-decoration:none;padding:6px;border-radius:10px;}
.an-siapa:hover,.an-siapa.aktif{background:rgba(255,255,255,.09);}
.an-siapa i{width:32px;height:32px;flex:0 0 32px;border-radius:50%;background:#4B7BEF;color:#fff;display:inline-flex;align-items:center;justify-content:center;font-style:normal;font-weight:800;font-size:13px;}
.an-siapa span{min-width:0;}
.an-siapa b{display:block;color:#fff;font-size:13px;font-weight:600;line-height:1.2;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;}
.an-siapa small{display:block;font-size:11px;color:#93AEE0;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;}
.an-keluar{color:#C7D7F5;text-decoration:none;font-size:12.5px;font-weight:600;padding:8px 11px;border-radius:9px;border:1px solid rgba(255,255,255,.2);white-space:nowrap;}
.an-keluar:hover{background:rgba(255,107,107,.2);color:#fff;border-color:rgba(255,107,107,.5);}
.an-atas{display:none;}
.an-tirai{display:none;}
@media(max-width:920px){
    body{padding-left:0;padding-top:54px;}
    .an{transform:translateX(-100%);transition:transform .22s ease;width:272px;box-shadow:0 0 40px rgba(0,0,0,.35);}
    body.an-buka .an{transform:none;}
    .an-atas{display:flex;position:fixed;top:0;left:0;right:0;height:54px;background:#0F2D8A;color:#fff;align-items:center;gap:12px;padding:0 14px;z-index:55;font-family:'DM Sans',system-ui,sans-serif;}
    .an-atas button{width:38px;height:38px;border-radius:10px;border:1px solid rgba(255,255,255,.25);background:transparent;color:#fff;font-size:19px;line-height:1;cursor:pointer;}
    .an-atas b{font-family:'DM Serif Display',serif;font-size:18px;font-weight:400;}
    .an-atas b span{color:#8FB4FF;}
    body.an-buka .an-tirai{display:block;position:fixed;inset:0;background:rgba(5,15,50,.5);z-index:58;}
}
@media print{body{padding-left:0 !important;padding-top:0 !important;}.an,.an-atas,.an-tirai{display:none !important;}}
</style>
<div class="an-atas"><button type="button" id="anTombol" aria-label="Buka menu" aria-controls="anBilah" aria-expanded="false">&#9776;</button><b>teman<span>cerita</span></b></div>
<div class="an-tirai" id="anTirai"></div>
<nav class="an" id="anBilah" aria-label="Menu admin">
    <a class="an-merek" href="<?= e(admin_halaman_awal()) ?>">teman<span>cerita</span><small>ADMIN</small></a>
    <div class="an-gulir">
        <?php /* Nama variabel diberi awalan nav supaya tidak menimpa variabel halaman yang memuat berkas ini. */ ?>
        <?php foreach ($navGrup as $navNamaGrup => $navIsi): ?>
            <div class="an-grup"><?= e($navNamaGrup) ?></div>
            <?php foreach ($navIsi as $navK => [$navUrl, $navLabel, $navJumlah, $navGambar]): ?>
                <a class="<?= $navAktif === $navK ? 'aktif' : '' ?>" href="<?= e($navUrl) ?>"<?= $navAktif === $navK ? ' aria-current="page"' : '' ?>><svg viewBox="0 0 24 24" aria-hidden="true"><?= $navIkon[$navGambar] ?? '' ?></svg><span class="an-label"><?= e($navLabel) ?></span><?php if ($navJumlah > 0): ?><span class="an-angka"><?= (int) $navJumlah ?></span><?php endif; ?></a>
            <?php endforeach; ?>
        <?php endforeach; ?>
    </div>
    <div class="an-kaki">
        <a class="an-siapa<?= $navAktif === 'akun' ? ' aktif' : '' ?>" href="akun.php" title="Akun saya, ganti sandi">
            <i><?= e(mb_strtoupper(mb_substr($navNamaLengkap, 0, 1))) ?></i>
            <span><b><?= e($navNamaLengkap) ?></b><small><?= e(ADMIN_PERAN[admin_peran_aktif()] ?? 'Admin') ?> · <?= e(admin_nama_aktif()) ?></small></span>
        </a>
        <a class="an-keluar" href="logout.php">Keluar</a>
    </div>
</nav>
<script>
(function () {
    var t = document.getElementById('anTombol'), tirai = document.getElementById('anTirai');
    function setel(buka) { document.body.classList.toggle('an-buka', buka); if (t) { t.setAttribute('aria-expanded', buka ? 'true' : 'false'); } }
    if (t) { t.addEventListener('click', function () { setel(!document.body.classList.contains('an-buka')); }); }
    if (tirai) { tirai.addEventListener('click', function () { setel(false); }); }
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') { setel(false); } });
    /* Menu yang aktif digulir ke tengah supaya tidak tersembunyi di bawah. */
    var a = document.querySelector('.an-gulir a.aktif'); if (a && a.scrollIntoView) { a.scrollIntoView({ block: 'center' }); }
})();
</script>
