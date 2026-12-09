<?php
/**
 * Hapus akun (8 Des 2026).
 *
 * Google Play mewajibkan aplikasi yang punya pendaftaran akun menyediakan
 * cara menghapus akun dari dalam aplikasi, ditambah alamat web yang bisa
 * dibuka tanpa aplikasi. Halaman ini melayani keduanya:
 *
 * - Sedang masuk (customer terdaftar atau talent): ajukan penghapusan dengan
 *   mengetik HAPUS. Permintaannya tercatat, admin dikabari lewat Telegram,
 *   lalu semua sesi di perangkat ini dikeluarkan.
 * - Tidak masuk: isi email akun. Admin memastikan pemiliknya lewat email itu
 *   sebelum menghapus.
 *
 * Penghapusannya dikerjakan admin dalam 7 hari: data pribadi (nama, email,
 * nomor WhatsApp, foto, KTP) dihapus, catatan transaksi yang sudah dibayar
 * disimpan tanpa data pribadi sesuai kebijakan privasi.
 */
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';

$pdo = temancerita_db();

/** Tabel permintaan dibuat sendiri saat pertama dipakai. */
function hapus_akun_siap(PDO $pdo): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS hapus_akun (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        peran VARCHAR(20) NOT NULL,
        akun_id INT UNSIGNED NULL,
        email VARCHAR(190) NOT NULL DEFAULT '',
        nama VARCHAR(190) NOT NULL DEFAULT '',
        alasan VARCHAR(500) NOT NULL DEFAULT '',
        dari VARCHAR(20) NOT NULL DEFAULT 'web',
        status VARCHAR(20) NOT NULL DEFAULT 'baru',
        ip VARCHAR(64) NOT NULL DEFAULT '',
        created_at DATETIME NOT NULL,
        diproses_pada DATETIME NULL,
        INDEX (status), INDEX (email)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

$customer = current_customer($pdo);
$talent = current_talent($pdo);
$customerTerdaftar = $customer && (int) ($customer['tamu'] ?? 0) === 0;
$masuk = $customerTerdaftar || $talent;

$saldo = 0;
if ($customerTerdaftar) {
    try {
        require_once __DIR__ . '/includes/dompet.php';
        $saldo = (int) dompet_saldo_tampil($pdo, (int) $customer['id']);
    } catch (Throwable $e) {
        $saldo = 0;
    }
}

$galat = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $alasan = mb_substr(sanitize_text((string) ($_POST['alasan'] ?? '')), 0, 500);
    $dari = tc_aplikasi() ? 'aplikasi' : 'web';
    $ip = substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 64);

    if (trim((string) ($_POST['situs'] ?? '')) !== '') {
        /* Kolom jebakan terisi: robot. Pura-pura berhasil. */
        redirect('hapus-akun.php?terkirim=1');
    }

    if ($masuk) {
        if (strtoupper(trim((string) ($_POST['konfirmasi'] ?? ''))) !== 'HAPUS' || empty($_POST['paham'])) {
            $galat = 'Centang pernyataannya dan ketik HAPUS (huruf besar) untuk melanjutkan.';
        }
    } else {
        $emailMinta = strtolower(trim((string) ($_POST['email'] ?? '')));
        if (!validate_email($emailMinta)) {
            $galat = 'Tulis alamat email yang dipakai untuk akun TemanCerita.';
        }
    }

    if ($galat === '') {
        try {
            hapus_akun_siap($pdo);
            /* Batas sederhana: paling banyak 5 permintaan per IP per jam. */
            $st = $pdo->prepare('SELECT COUNT(*) FROM hapus_akun WHERE ip = ? AND created_at > ?');
            $st->execute([$ip, date('Y-m-d H:i:s', time() - 3600)]);
            if ((int) $st->fetchColumn() >= 5) {
                $galat = 'Terlalu banyak permintaan. Coba lagi satu jam lagi, atau hubungi Customer Service.';
            }
        } catch (Throwable $e) {
            $galat = 'Permintaan belum bisa dicatat. Coba lagi sebentar, atau hubungi Customer Service.';
        }
    }

    if ($galat === '') {
        $baris = [];
        if ($customerTerdaftar) {
            $baris[] = ['customer', (int) $customer['id'], (string) ($customer['email'] ?? ''), (string) $customer['name']];
        }
        if ($talent) {
            $baris[] = ['talent', (int) $talent['id'], (string) ($talent['email'] ?? ''), (string) $talent['name']];
        }
        if (!$masuk) {
            $baris[] = ['belum_dicek', null, $emailMinta, ''];
        }
        $ins = $pdo->prepare('INSERT INTO hapus_akun (peran, akun_id, email, nama, alasan, dari, ip, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
        foreach ($baris as [$peran, $id, $email, $nama]) {
            $ins->execute([$peran, $id, $email, $nama, $alasan, $dari, $ip, date('Y-m-d H:i:s')]);
        }

        try {
            require_once __DIR__ . '/includes/telegram.php';
            $teks = "🗑 <b>Permintaan hapus akun</b>\n";
            foreach ($baris as [$peran, $id, $email, $nama]) {
                $teks .= '• ' . tg_e($peran) . ($id ? ' #' . (int) $id : '') . ($nama !== '' ? ' ' . tg_e($nama) : '') . ' (' . tg_e($email) . ")\n";
            }
            $teks .= 'Dari: ' . tg_e($dari) . ($alasan !== '' ? "\nAlasan: " . tg_e($alasan) : '') . "\nProses dalam 7 hari.";
            tg_kirim($pdo, $teks);
        } catch (Throwable $e) {
            error_log('[hapus-akun] telegram: ' . $e->getMessage());
        }

        if ($masuk) {
            logout_semua();
        }
        redirect('hapus-akun.php?terkirim=1');
    }
}

$terkirim = !empty($_GET['terkirim']);

$page_title = 'Hapus Akun | TemanCerita';
$page_description = 'Ajukan penghapusan akun TemanCerita beserta data pribadinya.';
$page_css = ['akun.css'];
require_once __DIR__ . '/includes/header.php';
?>
<main class="container">
<div class="hapus-kartu">
<?php if ($terkirim): ?>
    <h1>Permintaan diterima</h1>
    <div class="hapus-ok">Permintaan penghapusan akun sudah kami catat. Akun dan data pribadinya dihapus paling lambat <b>7 hari</b>. Kalau permintaan ini dikirim tanpa masuk, kami kirim email konfirmasi ke alamat akunnya dulu sebelum menghapus.</div>
    <p style="margin-top:16px">Berubah pikiran? Hubungi <a href="https://wa.me/<?= e(CS_WHATSAPP) ?>" target="_blank" rel="noopener" style="color:#C8DCFF">Customer Service</a> sebelum 7 hari.</p>
    <a class="btn btn-outline" href="/" style="margin-top:6px">Kembali ke beranda</a>
<?php else: ?>
    <h1>Hapus akun</h1>
    <p>Yang akan dihapus:</p>
    <ul>
        <li>Akun dan data pribadi: nama, email, nomor WhatsApp, foto profil, dan foto KTP (kalau ada)</li>
        <li>Ulasan yang kamu tulis dilepas dari namamu</li>
        <li>Sisa Dompet Saldo ikut hangus</li>
    </ul>
    <p>Riwayat transaksi yang sudah dibayar tetap disimpan sampai lima tahun sebagai catatan keuangan, tanpa data pribadi yang menempel padanya. Penghapusan diproses paling lambat 7 hari.</p>

    <?php if ($galat !== ''): ?><div class="hapus-galat"><?= e($galat) ?></div><?php endif; ?>

    <?php if ($saldo > 0): ?>
        <div class="hapus-galat">Saldomu masih <b><?= e(format_rupiah($saldo)) ?></b>. Pakai dulu untuk pesanan, karena sisa saldo hangus setelah akun dihapus.</div>
    <?php endif; ?>

    <form method="post" action="hapus-akun.php">
        <?= csrf_field() ?>
        <div style="position:absolute;left:-9999px" aria-hidden="true"><input type="text" name="situs" tabindex="-1" autocomplete="off"></div>
        <?php if ($masuk): ?>
            <p style="margin:0">Akun: <b><?= e($customerTerdaftar ? (string) $customer['email'] : (string) $talent['email']) ?></b><?= $customerTerdaftar && $talent ? ' (akun customer dan talent)' : '' ?></p>
            <label for="alasan">Alasan (boleh dikosongkan)</label>
            <textarea id="alasan" name="alasan" rows="3" maxlength="500" placeholder="Biar kami bisa memperbaiki layanan"></textarea>
            <label class="hapus-cek"><input type="checkbox" name="paham" value="1" required> Saya paham akun saya dihapus permanen dan tidak bisa dikembalikan.</label>
            <label for="konfirmasi">Ketik <b>HAPUS</b> untuk konfirmasi</label>
            <input id="konfirmasi" type="text" name="konfirmasi" autocomplete="off" autocapitalize="characters" required>
        <?php else: ?>
            <p style="margin:0">Kamu belum masuk. <a href="masuk.php" style="color:#C8DCFF">Masuk dulu</a> supaya permintaannya langsung tercatat untuk akunmu, atau isi email akun di bawah.</p>
            <label for="email">Email akun TemanCerita</label>
            <input id="email" type="email" name="email" autocomplete="email" required>
            <label for="alasan">Alasan (boleh dikosongkan)</label>
            <textarea id="alasan" name="alasan" rows="3" maxlength="500"></textarea>
        <?php endif; ?>
        <button type="submit" class="hapus-tombol">Ajukan penghapusan akun</button>
    </form>
<?php endif; ?>
</div>
</main>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
