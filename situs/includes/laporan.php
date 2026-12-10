<?php
/**
 * TemanCerita - Lapor dan blokir antar pengguna (Trust & Safety, 10 Des 2026).
 *
 * Customer dan talent bisa saling melapor dan memblokir dari chat, telepon,
 * atau profil. Setiap laporan menjadi satu kasus bernomor (TC-K0001) yang
 * ditangani admin: diberi PIC, status, catatan, dan setiap tindakan admin
 * dicatat di jejak audit.
 *
 * Blokir berlaku dua arah untuk kontak baru: kalau salah satu memblokir,
 * customer tidak bisa memesan talent itu lagi, keduanya tidak bisa saling
 * mengirim pesan atau menelepon di sesi mana pun, dan talent itu hilang dari
 * daftar pencarian customer yang memblokirnya.
 *
 * Isi percakapan tidak ikut tersalin ke kasus. Admin yang perlu membacanya
 * harus membuka percakapan dari halaman kasus, dan pembukaan itu tercatat di
 * audit dengan alasannya.
 */

declare(strict_types=1);

const LAPORAN_ALASAN = [
    'pelecehan'  => 'Pelecehan atau kata-kata kasar',
    'seksual'    => 'Konten seksual atau tidak pantas',
    'luar_app'   => 'Mengajak transaksi atau kontak di luar aplikasi',
    'penipuan'   => 'Penipuan atau minta uang',
    'tidak_hadir'=> 'Tidak membalas / tidak hadir di sesi',
    'anak'       => 'Pengguna di bawah umur',
    'lainnya'    => 'Lainnya',
];

const LAPORAN_STATUS = [
    'baru'      => 'Baru',
    'ditangani' => 'Sedang ditangani',
    'selesai'   => 'Selesai',
    'ditolak'   => 'Ditolak',
];

function laporan_siap(PDO $pdo): bool
{
    static $siap = null;
    if ($siap !== null) {
        return $siap;
    }
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS laporan_kasus (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            pelapor_peran VARCHAR(10) NOT NULL,
            pelapor_id INT UNSIGNED NOT NULL,
            terlapor_peran VARCHAR(10) NOT NULL,
            terlapor_id INT UNSIGNED NOT NULL,
            order_id INT UNSIGNED NULL,
            sumber VARCHAR(12) NOT NULL,
            alasan VARCHAR(20) NOT NULL,
            keterangan VARCHAR(1000) NOT NULL DEFAULT '',
            status VARCHAR(12) NOT NULL DEFAULT 'baru',
            pic VARCHAR(80) NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            INDEX idx_status (status, id),
            INDEX idx_terlapor (terlapor_peran, terlapor_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS laporan_audit (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            kasus_id INT UNSIGNED NOT NULL,
            admin VARCHAR(80) NOT NULL,
            aksi VARCHAR(30) NOT NULL,
            catatan VARCHAR(1000) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL,
            INDEX idx_kasus (kasus_id, id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS blokir_pengguna (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            customer_id INT UNSIGNED NOT NULL,
            talent_id INT UNSIGNED NOT NULL,
            oleh VARCHAR(10) NOT NULL,
            created_at DATETIME NOT NULL,
            UNIQUE KEY uniq_pasangan (customer_id, talent_id, oleh),
            INDEX idx_talent (talent_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        return $siap = true;
    } catch (Throwable $e) {
        error_log('[laporan] siap: ' . $e->getMessage());
        return $siap = false;
    }
}

function laporan_kode(int $id): string
{
    return 'TC-K' . str_pad((string) $id, 4, '0', STR_PAD_LEFT);
}

/**
 * Apakah customer dan talent ini saling terblokir (oleh siapa pun)?
 * Dipakai sebelum order, pesan, dan panggilan.
 */
function blokir_akun_ada(PDO $pdo, int $customerId, int $talentId): bool
{
    if (!laporan_siap($pdo)) {
        return false;
    }
    $st = $pdo->prepare('SELECT 1 FROM blokir_pengguna WHERE customer_id = ? AND talent_id = ? LIMIT 1');
    $st->execute([$customerId, $talentId]);
    return (bool) $st->fetchColumn();
}

/** Daftar talent yang diblokir customer ini (atau yang memblokirnya). */
function blokir_akun_talent_untuk_customer(PDO $pdo, int $customerId): array
{
    if (!laporan_siap($pdo)) {
        return [];
    }
    $st = $pdo->prepare('SELECT DISTINCT talent_id FROM blokir_pengguna WHERE customer_id = ?');
    $st->execute([$customerId]);
    return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
}

/** Pasangan customer-talent dari peran pelaku dan lawannya. */
function blokir_akun_pasangan(string $peran, int $saya, int $lawan): array
{
    return $peran === 'talent' ? [$lawan, $saya] : [$saya, $lawan];
}

function blokir_akun_pasang(PDO $pdo, string $peran, int $saya, int $lawan): void
{
    laporan_siap($pdo);
    [$c, $t] = blokir_akun_pasangan($peran, $saya, $lawan);
    $pdo->prepare('INSERT IGNORE INTO blokir_pengguna (customer_id, talent_id, oleh, created_at) VALUES (?, ?, ?, ?)')
        ->execute([$c, $t, $peran, date('Y-m-d H:i:s')]);

    /* Sesi yang sedang berjalan di antara keduanya ikut ditutup: setelah
       memblokir, orang tidak boleh dipaksa tetap mengobrol. */
    try {
        require_once __DIR__ . '/sesi.php';
        if (sesi_siap($pdo)) {
            $st = $pdo->prepare("SELECT id FROM orders WHERE customer_id = ? AND talent_id = ? AND status = 'pending'");
            $st->execute([$c, $t]);
            foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $oid) {
                $o = sesi_order($pdo, (int) $oid);
                if ($o) {
                    sesi_baris($pdo, (int) $oid);
                    sesi_tutup($pdo, $o, 'diblokir');
                }
            }
        }
    } catch (Throwable $e) {
        error_log('[laporan] tutup sesi saat blokir: ' . $e->getMessage());
    }
}

/** Hanya membuka blokir yang dipasang oleh pihak ini sendiri. */
function blokir_akun_lepas(PDO $pdo, string $peran, int $saya, int $lawan): void
{
    laporan_siap($pdo);
    [$c, $t] = blokir_akun_pasangan($peran, $saya, $lawan);
    $pdo->prepare('DELETE FROM blokir_pengguna WHERE customer_id = ? AND talent_id = ? AND oleh = ?')->execute([$c, $t, $peran]);
}

/** Daftar akun yang diblokir oleh pengguna ini (untuk layar pengaturan). */
function blokir_akun_daftar(PDO $pdo, string $peran, int $saya): array
{
    if (!laporan_siap($pdo)) {
        return [];
    }
    if ($peran === 'talent') {
        $st = $pdo->prepare("SELECT b.customer_id AS id, c.name AS nama, b.created_at FROM blokir_pengguna b JOIN customers c ON c.id = b.customer_id WHERE b.talent_id = ? AND b.oleh = 'talent' ORDER BY b.id DESC");
    } else {
        $st = $pdo->prepare("SELECT b.talent_id AS id, t.name AS nama, b.created_at FROM blokir_pengguna b JOIN talents t ON t.id = b.talent_id WHERE b.customer_id = ? AND b.oleh = 'customer' ORDER BY b.id DESC");
    }
    $st->execute([$saya]);
    return $st->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Buat laporan. Mengembalikan ['ok'=>true,'kode'=>..] atau ['ok'=>false,'pesan'=>..].
 * Laporan yang sama (pelapor, terlapor, order) dalam 24 jam digabung, supaya
 * tombol yang ditekan berkali-kali tidak membanjiri antrean admin.
 */
function laporan_buat(PDO $pdo, string $peran, int $pelapor, int $terlapor, ?int $orderId, string $sumber, string $alasan, string $keterangan): array
{
    if (!laporan_siap($pdo)) {
        return ['ok' => false, 'pesan' => 'Fitur laporan sedang disiapkan. Coba lagi sebentar.'];
    }
    if (!isset(LAPORAN_ALASAN[$alasan])) {
        return ['ok' => false, 'pesan' => 'Pilih alasan laporan.'];
    }
    if (!in_array($sumber, ['chat', 'panggilan', 'profil'], true)) {
        $sumber = 'profil';
    }
    $keterangan = mb_substr(trim($keterangan), 0, 1000);
    $lawanPeran = $peran === 'talent' ? 'customer' : 'talent';

    $cek = $pdo->prepare('SELECT id FROM laporan_kasus WHERE pelapor_peran = ? AND pelapor_id = ? AND terlapor_id = ? AND terlapor_peran = ? AND (order_id <=> ?) AND created_at > ? LIMIT 1');
    $cek->execute([$peran, $pelapor, $terlapor, $lawanPeran, $orderId, date('Y-m-d H:i:s', time() - 86400)]);
    $lama = $cek->fetchColumn();
    if ($lama) {
        if ($keterangan !== '') {
            $pdo->prepare('INSERT INTO laporan_audit (kasus_id, admin, aksi, catatan, created_at) VALUES (?, ?, ?, ?, ?)')
                ->execute([(int) $lama, $peran . '#' . $pelapor, 'tambahan_pelapor', $keterangan, date('Y-m-d H:i:s')]);
        }
        return ['ok' => true, 'kode' => laporan_kode((int) $lama), 'gabung' => true];
    }

    $kini = date('Y-m-d H:i:s');
    $pdo->prepare('INSERT INTO laporan_kasus (pelapor_peran, pelapor_id, terlapor_peran, terlapor_id, order_id, sumber, alasan, keterangan, status, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
        ->execute([$peran, $pelapor, $lawanPeran, $terlapor, $orderId, $sumber, $alasan, $keterangan, 'baru', $kini, $kini]);
    $id = (int) $pdo->lastInsertId();
    $kode = laporan_kode($id);

    try {
        require_once __DIR__ . '/mailer.php';
        require_once __DIR__ . '/telegram.php';
        $darurat = in_array($alasan, ['anak', 'seksual', 'penipuan'], true) ? '🚨' : '🚩';
        tg_kirim($pdo, $darurat . ' <b>Laporan baru ' . $kode . '</b>'
            . "\nAlasan: " . htmlspecialchars(LAPORAN_ALASAN[$alasan], ENT_QUOTES)
            . "\nDari " . $peran . ' #' . $pelapor . ' terhadap ' . $lawanPeran . ' #' . $terlapor
            . ($orderId ? "\nOrder #" . $orderId : '')
            . "\nSumber: " . $sumber
            . "\nBuka panel admin → Laporan.");
    } catch (Throwable $e) {
        error_log('[laporan] telegram: ' . $e->getMessage());
    }
    return ['ok' => true, 'kode' => $kode];
}

function laporan_audit(PDO $pdo, int $kasusId, string $admin, string $aksi, string $catatan = ''): void
{
    $pdo->prepare('INSERT INTO laporan_audit (kasus_id, admin, aksi, catatan, created_at) VALUES (?, ?, ?, ?, ?)')
        ->execute([$kasusId, $admin, $aksi, mb_substr($catatan, 0, 1000), date('Y-m-d H:i:s')]);
}
