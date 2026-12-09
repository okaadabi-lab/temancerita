<?php
/**
 * Akun (8 Des 2026).
 *
 * Halaman pusat untuk tab "Akun" di aplikasi Android: profil singkat, saldo,
 * pesanan, Ruang Ceri, bantuan, bahasa, keluar, dan hapus akun. Di web juga
 * bisa dibuka, tapi menu situs tetap jalan seperti biasa.
 */
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/ikon.php';

$pdo = temancerita_db();
$customer = current_customer($pdo);
$talent = current_talent($pdo);
$customerTerdaftar = $customer && (int) ($customer['tamu'] ?? 0) === 0;

$saldo = null;
if ($customerTerdaftar) {
    try {
        require_once __DIR__ . '/includes/dompet.php';
        $saldo = dompet_saldo_tampil($pdo, (int) $customer['id']);
    } catch (Throwable $e) {
        $saldo = null;
    }
}

$flash = flash_get();

$page_title = 'Akun | TemanCerita';
$page_description = 'Akun TemanCerita: pesanan, saldo, bantuan, dan pengaturan.';
$page_noindex = true;
$page_css = ['akun.css'];
require_once __DIR__ . '/includes/header.php';

$panah = '<svg class="akun-panah" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg>';
$gambar = static function (string $jalur): string {
    return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $jalur . '</svg>';
};
$ik = [
    'pesanan' => $gambar('<rect x="5" y="3.6" width="14" height="16.8" rx="2.4"/><path d="M8.6 8.4h6.8M8.6 12h6.8M8.6 15.6h4"/>'),
    'profil'  => $gambar('<circle cx="12" cy="8.2" r="3.6"/><path d="M4.8 20a7.2 7.2 0 0 1 14.4 0"/>'),
    'dompet'  => ikon('dompet'),
    'talent'  => ikon('perisai'),
    'ceri'    => $gambar('<path d="M12 20.2s-7.6-4.6-7.6-10.2A4.3 4.3 0 0 1 12 7.4 4.3 4.3 0 0 1 19.6 10c0 5.6-7.6 10.2-7.6 10.2Z"/>'),
    'baterai' => $gambar('<rect x="3.5" y="7.5" width="15" height="9" rx="2"/><path d="M20.5 10.5v3M6.5 10.5v3M9.5 10.5v3"/>'),
    'curhat'  => ikon('chat'),
    'komik'   => $gambar('<rect x="3.6" y="4.6" width="16.8" height="14.8" rx="2.2"/><path d="M12 4.6v14.8M3.6 12h8.4"/>'),
    'baca'    => $gambar('<path d="M4 5.5A2.5 2.5 0 0 1 6.5 3H20v15H6.5A2.5 2.5 0 0 0 4 20.5Z"/><path d="M4 20.5A2.5 2.5 0 0 1 6.5 18H20v3H6.5"/>'),
    'wa'      => $gambar('<path d="M20.5 11.8c0 3.9-3.8 7.1-8.5 7.1-.9 0-1.8-.12-2.7-.35L4.2 20.2l1.4-3.4a6.7 6.7 0 0 1-2.1-5c0-3.9 3.8-7.1 8.5-7.1s8.5 3.2 8.5 7.1Z"/><path d="M9 10.5h6M9 13.5h4"/>'),
    'aturan'  => ikon('perisai-kunci'),
    'tanya'   => $gambar('<circle cx="12" cy="12" r="8.2"/><path d="M9.6 9.4a2.5 2.5 0 0 1 4.8 1c0 1.7-2.4 2.1-2.4 3.6"/><path d="M12 17h.01"/>'),
    'privasi' => $gambar('<rect x="5" y="10.5" width="14" height="10" rx="2"/><path d="M8.5 10.5V8a3.5 3.5 0 0 1 7 0v2.5"/>'),
    'keluar'  => $gambar('<path d="M14 4.5h3.5A1.5 1.5 0 0 1 19 6v12a1.5 1.5 0 0 1-1.5 1.5H14"/><path d="M10 16.5 5.5 12 10 7.5M5.5 12H15"/>'),
    'hapus'   => $gambar('<path d="M4.5 7h15M9.5 7V4.8h5V7M6.5 7l.9 12.2a1.5 1.5 0 0 0 1.5 1.3h6.2a1.5 1.5 0 0 0 1.5-1.3L17.5 7"/>'),
    'gabung'  => ikon('dua-orang'),
];
$baris = static function (string $href, string $ikon, string $judul, string $ket = '', string $kelas = '', bool $luar = false) use ($panah): string {
    return '<a href="' . e($href) . '"' . ($kelas !== '' ? ' class="' . e($kelas) . '"' : '') . ($luar ? ' target="_blank" rel="noopener"' : '') . '>'
        . '<span class="akun-ik">' . $ikon . '</span><span class="akun-teks">' . e($judul) . ($ket !== '' ? '<small>' . e($ket) . '</small>' : '') . '</span>' . $panah . '</a>';
};
$namaTampil = $customer ? (string) $customer['name'] : ($talent ? (string) $talent['name'] : '');
$emailTampil = $customer ? (string) ($customer['email'] ?? '') : ($talent ? (string) ($talent['email'] ?? '') : '');
?>
<main class="container akun-bungkus">
<?php if ($flash): ?>
    <div class="<?= $flash['type'] === 'success' ? 'hapus-ok' : 'hapus-galat' ?>" style="margin-bottom:14px"><?= e($flash['message']) ?></div>
<?php endif; ?>

<?php if ($customer || $talent): ?>
    <div class="akun-kepala">
        <div class="akun-avatar">
            <?php if ($talent && !$customer && !empty($talent['photo_path'])): ?>
                <img src="<?= e((string) $talent['photo_path']) ?>" alt="" width="56" height="56">
            <?php else: ?>
                <?= e(initials($namaTampil)) ?>
            <?php endif; ?>
        </div>
        <div style="min-width:0">
            <p class="akun-nama"><?= e($namaTampil) ?></p>
            <?php if ($emailTampil !== '' && !($customer && (int) ($customer['tamu'] ?? 0) === 1)): ?><p class="akun-email"><?= e($emailTampil) ?></p><?php endif; ?>
        </div>
    </div>

    <?php if ($saldo !== null): ?>
        <a class="akun-saldo" href="dompet.php">
            <div><span>Dompet Saldo</span><b><?= e(format_rupiah($saldo)) ?></b></div>
            <em>Isi saldo</em>
        </a>
    <?php endif; ?>

    <?php if ($customer && (int) ($customer['tamu'] ?? 0) === 1): ?>
        <div class="akun-tamu">
            <h1>Simpan pesananmu di akun</h1>
            <p>Kamu memesan sebagai tamu. Buat akun gratis supaya riwayat pesanan, Dompet Saldo, dan potongan level bisa dipakai.</p>
            <div class="akun-aksi"><a class="btn btn-primary" href="register-customer.php">Buat akun</a><a class="btn btn-outline" href="masuk.php">Masuk</a></div>
        </div>
    <?php endif; ?>

    <p class="akun-judul">Akun saya</p>
    <div class="akun-grup">
        <?php if ($customerTerdaftar): ?>
            <?= $baris('dashboard-customer.php#order', $ik['pesanan'], 'Pesanan saya', 'Status, pembayaran, dan riwayat') ?>
            <?= $baris('dompet.php', $ik['dompet'], 'Dompet Saldo', 'Isi saldo, bonus 5% untuk Rp100.000 ke atas') ?>
            <?= $baris('dashboard-customer.php#profil', $ik['profil'], 'Profil & sandi', 'Nama, nomor WhatsApp, ganti sandi') ?>
        <?php elseif ($customer): ?>
            <?= $baris('dashboard-customer.php#order', $ik['pesanan'], 'Pesanan saya') ?>
        <?php endif; ?>
        <?php if ($talent): ?>
            <?= $baris('dashboard-talent.php', $ik['talent'], 'Dashboard talent', 'Order masuk, jadwal, saldo talent') ?>
        <?php endif; ?>
    </div>
<?php else: ?>
    <div class="akun-tamu">
        <h1>Masuk ke TemanCerita</h1>
        <p>Masuk untuk melihat pesanan, memakai Dompet Saldo, dan mengumpulkan potongan sampai 15%.</p>
        <div class="akun-aksi"><a class="btn btn-primary" href="masuk.php">Masuk</a><a class="btn btn-outline" href="register-customer.php">Daftar</a></div>
    </div>
<?php endif; ?>

    <p class="akun-judul">Ruang Ceri</p>
    <div class="akun-grup">
        <?= $baris('/ceri', $ik['ceri'], 'Ruang Ceri', 'Tempat santai buat kepala yang lagi ramai') ?>
        <?= $baris('cek-social-battery.php', $ik['baterai'], 'Cek social battery') ?>
        <?= $baris('kotak-curhat.php', $ik['curhat'], 'Curhat anonim ke Ceri') ?>
        <?= $baris('komik-ceri.php', $ik['komik'], 'Komik Ceri & Si Ruwet') ?>
        <?= $baris('artikel.php', $ik['baca'], 'Bacaan buat jam 2 pagi') ?>
    </div>

    <p class="akun-judul">Bantuan</p>
    <div class="akun-grup">
        <?= $baris('https://wa.me/' . CS_WHATSAPP . '?text=' . rawurlencode('Halo TemanCerita, saya butuh bantuan dari aplikasi.'), $ik['wa'], 'Chat Customer Service', 'Lewat WhatsApp', '', true) ?>
        <?= $baris('/#aturan', $ik['aturan'], 'Aturan main') ?>
        <?= $baris('/#faq', $ik['tanya'], 'Tanya jawab') ?>
        <?= $baris('kebijakan-privasi.php', $ik['privasi'], 'Kebijakan privasi') ?>
        <?php if (!$talent): ?>
            <?= $baris('register-talent.php', $ik['gabung'], 'Jadi talent', 'Tarif dan jam aktif kamu yang atur') ?>
        <?php endif; ?>
        <?php $tombolBahasa = function_exists('bahasa_tombol') ? bahasa_tombol('menu') : ''; if ($tombolBahasa !== ''): ?>
            <div class="akun-bahasa"><span>Bahasa</span><?= $tombolBahasa ?></div>
        <?php endif; ?>
    </div>

<?php if ($customer || $talent): ?>
    <p class="akun-judul">Lainnya</p>
    <div class="akun-grup">
        <?= $baris($customer && $talent ? 'logout.php' : ($talent ? 'logout.php?as=talent' : 'logout.php?as=customer'), $ik['keluar'], 'Keluar') ?>
        <?php if ($customerTerdaftar || $talent): ?>
            <?= $baris('hapus-akun.php', $ik['hapus'], 'Hapus akun', 'Ajukan penghapusan akun dan data pribadi', 'bahaya') ?>
        <?php endif; ?>
    </div>
<?php endif; ?>

    <p class="akun-versi">TemanCerita<?= tc_aplikasi_versi() !== '' ? ' · versi ' . e(tc_aplikasi_versi()) : '' ?></p>
</main>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
