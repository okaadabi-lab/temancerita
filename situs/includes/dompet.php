<?php
/**
 * Dompet Saldo customer (30 Nov 2026).
 *
 * Saldo milik customer yang sudah masuk (bukan tamu), hanya untuk membayar
 * order. Tidak bisa dicairkan jadi uang tunai.
 *
 * Alurnya:
 *
 * 1. Isi saldo. Customer memilih nominal (25rb, 50rb, 100rb, 200rb, atau
 *    isi sendiri minimal 20rb), membayar ke QRIS yang sama dengan order,
 *    lalu mengunggah bukti. Admin mencocokkan dengan mutasi dan menekan
 *    Terima di admin > Dompet Saldo. Baru saat itu saldonya bertambah.
 *    Isi saldo 100rb ke atas dapat bonus 5%, dicatat sebagai baris bonus
 *    tersendiri supaya terlihat jelas di riwayat.
 *
 * 2. Bayar pakai saldo. Di halaman pesanan, customer menekan Bayar pakai
 *    Saldo. Saldonya langsung DITAHAN (tidak bisa dipakai order lain), dan
 *    order muncul di admin dengan tanda SALDO. Admin menekan Potong saldo:
 *    saldonya dipotong dan order langsung dianggap dibayar, sama persis
 *    seperti menekan Sudah dibayar.
 *
 * 3. Refund order yang dibayar pakai saldo dikembalikan ke saldo, bukan
 *    ditransfer.
 *
 * Saldo tidak disimpan sebagai angka di satu kolom. Saldo = jumlah semua
 * baris di dompet_mutasi (masuk positif, keluar negatif). Setiap rupiah
 * jadi punya asal-usul, dan saldo tidak bisa "bergeser" karena satu UPDATE
 * yang salah. Kolom kunci yang UNIQUE (misalnya bayar:123, topup:45)
 * menjamin satu kejadian tidak pernah tercatat dua kali, sekalipun tombolnya
 * ditekan dua kali bersamaan.
 *
 * Tabel dan kolomnya dibuat sendiri sekali (dompet_siap), sama seperti
 * refund_siap(), jadi tidak perlu menjalankan SQL manual.
 */

const DOMPET_MIN_TOPUP = 20000;
const DOMPET_MAX_TOPUP = 5000000;
const DOMPET_PILIHAN = [25000, 50000, 100000, 200000];
const DOMPET_BONUS_MIN = 100000;
const DOMPET_BONUS_PERSEN = 5;

const DOMPET_JENIS = [
    'topup' => 'Isi saldo',
    'bonus' => 'Bonus isi saldo',
    'bayar' => 'Bayar order',
    'refund' => 'Refund order',
    'koreksi' => 'Koreksi admin',
    'tip' => 'Tip untuk talent',
    'perpanjang' => 'Perpanjang sesi',
    'apple' => 'Isi saldo lewat App Store',
    'apple_tarik' => 'Pembelian App Store dikembalikan',
];

const DOMPET_TOPUP_STATUS = [
    'menunggu_bayar' => 'Menunggu pembayaran',
    'menunggu_cek' => 'Bukti terkirim, sedang dicek',
    'diterima' => 'Masuk ke saldo',
    'ditolak' => 'Ditolak',
    'dibatalkan' => 'Dibatalkan',
];

function dompet_mysql(PDO $pdo): bool
{
    return $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
}

/** Tabel dan kolom dompet ada? Kalau belum, dibuat sekali. */
function dompet_siap(PDO $pdo): bool
{
    static $siap = [];
    $k = spl_object_id($pdo);
    if (isset($siap[$k])) {
        return $siap[$k];
    }
    try {
        $pdo->query('SELECT id FROM dompet_mutasi LIMIT 0');
        $pdo->query('SELECT id FROM dompet_topup LIMIT 0');
        $pdo->query('SELECT bayar_saldo_pada, saldo_dipotong_pada, saldo_dipotong_oleh FROM orders LIMIT 0');
        return $siap[$k] = true;
    } catch (Throwable $e) {
    }
    try {
        if (dompet_mysql($pdo)) {
            $pdo->exec("CREATE TABLE IF NOT EXISTS dompet_mutasi (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                customer_id INT UNSIGNED NOT NULL,
                jenis VARCHAR(12) NOT NULL,
                jumlah INT NOT NULL,
                order_id INT UNSIGNED NULL,
                topup_id INT UNSIGNED NULL,
                kunci VARCHAR(40) NULL,
                catatan VARCHAR(255) NULL,
                oleh VARCHAR(60) NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uq_dompet_kunci (kunci),
                KEY idx_dompet_customer (customer_id, id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
            $pdo->exec("CREATE TABLE IF NOT EXISTS dompet_topup (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                customer_id INT UNSIGNED NOT NULL,
                nominal INT UNSIGNED NOT NULL,
                bonus INT UNSIGNED NOT NULL DEFAULT 0,
                status VARCHAR(16) NOT NULL DEFAULT 'menunggu_bayar',
                bukti VARCHAR(80) NULL,
                bukti_diunggah DATETIME NULL,
                catatan_admin VARCHAR(255) NULL,
                diproses_oleh VARCHAR(60) NULL,
                diproses_pada DATETIME NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                KEY idx_topup_status (status, id),
                KEY idx_topup_customer (customer_id, id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
            $pdo->exec('ALTER TABLE orders
                ADD COLUMN IF NOT EXISTS bayar_saldo_pada DATETIME NULL,
                ADD COLUMN IF NOT EXISTS saldo_dipotong_pada DATETIME NULL,
                ADD COLUMN IF NOT EXISTS saldo_dipotong_oleh VARCHAR(60) NULL');
        } else {
            $pdo->exec('CREATE TABLE IF NOT EXISTS dompet_mutasi (id INTEGER PRIMARY KEY AUTOINCREMENT, customer_id INTEGER NOT NULL, jenis TEXT NOT NULL,
                jumlah INTEGER NOT NULL, order_id INTEGER NULL, topup_id INTEGER NULL, kunci TEXT NULL UNIQUE, catatan TEXT NULL, oleh TEXT NULL,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)');
            $pdo->exec("CREATE TABLE IF NOT EXISTS dompet_topup (id INTEGER PRIMARY KEY AUTOINCREMENT, customer_id INTEGER NOT NULL, nominal INTEGER NOT NULL,
                bonus INTEGER NOT NULL DEFAULT 0, status TEXT NOT NULL DEFAULT 'menunggu_bayar', bukti TEXT NULL, bukti_diunggah TEXT NULL,
                catatan_admin TEXT NULL, diproses_oleh TEXT NULL, diproses_pada TEXT NULL, created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)");
            foreach (['bayar_saldo_pada TEXT', 'saldo_dipotong_pada TEXT', 'saldo_dipotong_oleh TEXT'] as $kolom) {
                try { $pdo->exec('ALTER TABLE orders ADD COLUMN ' . $kolom); } catch (Throwable $e) { }
            }
        }
        $pdo->query('SELECT id FROM dompet_mutasi LIMIT 0');
        $pdo->query('SELECT bayar_saldo_pada FROM orders LIMIT 0');
        return $siap[$k] = true;
    } catch (Throwable $e) {
        error_log('[dompet] tabel gagal dibuat: ' . $e->getMessage());
        return $siap[$k] = false;
    }
}

/** Customer ini boleh memakai dompet? Tamu tidak, karena tidak punya akun untuk menyimpan saldo. */
function dompet_boleh(?array $customer): bool
{
    return $customer !== null && (int) ($customer['id'] ?? 0) > 0 && (int) ($customer['tamu'] ?? 0) === 0;
}

/** Bonus untuk nominal isi saldo tertentu. */
function dompet_bonus(int $nominal): int
{
    return $nominal >= DOMPET_BONUS_MIN ? intdiv($nominal * DOMPET_BONUS_PERSEN, 100) : 0;
}

/**
 * saldo    = semua mutasi dijumlah
 * ditahan  = order yang sudah dipilih "bayar pakai saldo" tapi belum dipotong admin
 * tersedia = saldo - ditahan, yang boleh dipakai untuk order baru
 *
 * @return array{saldo:int, ditahan:int, tersedia:int}
 */
function dompet_ringkas(PDO $pdo, int $customerId, int $kecualiOrder = 0): array
{
    if (!dompet_siap($pdo) || $customerId <= 0) {
        return ['saldo' => 0, 'ditahan' => 0, 'tersedia' => 0];
    }
    $st = $pdo->prepare('SELECT COALESCE(SUM(jumlah), 0) FROM dompet_mutasi WHERE customer_id = ?');
    $st->execute([$customerId]);
    $saldo = (int) $st->fetchColumn();

    $st = $pdo->prepare("SELECT COALESCE(SUM(total_price), 0) FROM orders
        WHERE customer_id = ? AND status = 'awaiting_payment' AND bayar_saldo_pada IS NOT NULL AND saldo_dipotong_pada IS NULL AND id <> ?");
    $st->execute([$customerId, $kecualiOrder]);
    $ditahan = (int) $st->fetchColumn();

    return ['saldo' => $saldo, 'ditahan' => $ditahan, 'tersedia' => max(0, $saldo - $ditahan)];
}

/** Saldo tersedia untuk tampilan ringkas (navbar). Tidak pernah melempar galat. */
function dompet_saldo_tampil(PDO $pdo, int $customerId): ?int
{
    try {
        return dompet_ringkas($pdo, $customerId)['tersedia'];
    } catch (Throwable $e) {
        return null;
    }
}

/** Kunci baris customer selama transaksi, supaya dua permintaan bersamaan tidak sama-sama lolos. */
function dompet_kunci_customer(PDO $pdo, int $customerId): void
{
    if (dompet_mysql($pdo)) {
        $st = $pdo->prepare('SELECT id FROM customers WHERE id = ? FOR UPDATE');
        $st->execute([$customerId]);
    }
}

/** Mencatat satu mutasi. Kunci yang sama ditolak database, jadi dipanggil di dalam transaksi. */
function dompet_catat(PDO $pdo, int $customerId, string $jenis, int $jumlah, array $lain = []): int
{
    if (!isset(DOMPET_JENIS[$jenis])) {
        throw new InvalidArgumentException('Jenis mutasi tidak dikenal.');
    }
    $pdo->prepare('INSERT INTO dompet_mutasi (customer_id, jenis, jumlah, order_id, topup_id, kunci, catatan, oleh, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
        ->execute([
            $customerId, $jenis, $jumlah,
            $lain['order_id'] ?? null, $lain['topup_id'] ?? null, $lain['kunci'] ?? null,
            isset($lain['catatan']) ? mb_substr((string) $lain['catatan'], 0, 255) : null,
            isset($lain['oleh']) ? mb_substr((string) $lain['oleh'], 0, 60) : null,
            date('Y-m-d H:i:s'),
        ]);
    return (int) $pdo->lastInsertId();
}

/** Menjalankan $kerja di dalam transaksi. Galat apa pun dibatalkan dan dikembalikan sebagai pesan. */
function dompet_transaksi(PDO $pdo, callable $kerja): array
{
    $mulai = !$pdo->inTransaction();
    if ($mulai) {
        $pdo->beginTransaction();
    }
    try {
        $hasil = $kerja();
        if ($mulai) {
            $pdo->commit();
        }
        return $hasil;
    } catch (Throwable $e) {
        if ($mulai && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($e instanceof DomainException) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
        error_log('[dompet] ' . $e->getMessage());
        return ['ok' => false, 'error' => 'Gagal menyimpan. Coba lagi sebentar lagi.'];
    }
}

// ── ISI SALDO ─────────────────────────────────────────────────

/** Isi saldo yang masih terbuka (belum diterima, ditolak, atau dibatalkan). */
function dompet_topup_terbuka(PDO $pdo, int $customerId): ?array
{
    if (!dompet_siap($pdo)) {
        return null;
    }
    $st = $pdo->prepare("SELECT * FROM dompet_topup WHERE customer_id = ? AND status IN ('menunggu_bayar', 'menunggu_cek') ORDER BY id DESC LIMIT 1");
    $st->execute([$customerId]);
    return $st->fetch(PDO::FETCH_ASSOC) ?: null;
}

/**
 * Customer membuat permintaan isi saldo. Satu customer hanya boleh punya
 * satu permintaan terbuka, supaya admin tidak bingung mencocokkan.
 *
 * @return array{ok:bool, error:?string, id:?int}
 */
function dompet_topup_buat(PDO $pdo, array $customer, int $nominal): array
{
    if (!dompet_boleh($customer)) {
        return ['ok' => false, 'error' => 'Masuk ke akunmu dulu untuk mengisi saldo.', 'id' => null];
    }
    if (!dompet_siap($pdo)) {
        return ['ok' => false, 'error' => 'Dompet saldo sedang tidak tersedia.', 'id' => null];
    }
    if ($nominal < DOMPET_MIN_TOPUP) {
        return ['ok' => false, 'error' => 'Isi saldo minimal ' . format_rupiah(DOMPET_MIN_TOPUP) . '.', 'id' => null];
    }
    if ($nominal > DOMPET_MAX_TOPUP) {
        return ['ok' => false, 'error' => 'Isi saldo maksimal ' . format_rupiah(DOMPET_MAX_TOPUP) . ' sekali isi.', 'id' => null];
    }
    $cid = (int) $customer['id'];
    $h = dompet_transaksi($pdo, function () use ($pdo, $cid, $nominal) {
        dompet_kunci_customer($pdo, $cid);
        if (dompet_topup_terbuka($pdo, $cid)) {
            throw new DomainException('Masih ada isi saldo yang belum selesai. Selesaikan atau batalkan dulu yang itu.');
        }
        $pdo->prepare('INSERT INTO dompet_topup (customer_id, nominal, bonus, status, created_at) VALUES (?, ?, ?, ?, ?)')
            ->execute([$cid, $nominal, dompet_bonus($nominal), 'menunggu_bayar', date('Y-m-d H:i:s')]);
        return ['ok' => true, 'error' => null, 'id' => (int) $pdo->lastInsertId()];
    });
    return $h + ['id' => null];
}

/**
 * Mencatat bukti bayar isi saldo. Unggah ulang boleh selama belum diproses;
 * berkas lama dihapus supaya admin hanya melihat yang terakhir.
 *
 * @return array{ok:bool, error:?string}
 */
function dompet_topup_bukti(PDO $pdo, int $topupId, int $customerId, string $berkas): array
{
    $st = $pdo->prepare('SELECT bukti FROM dompet_topup WHERE id = ? AND customer_id = ? LIMIT 1');
    $st->execute([$topupId, $customerId]);
    $lama = $st->fetchColumn();
    if ($lama === false) {
        return ['ok' => false, 'error' => 'Permintaan isi saldo tidak ditemukan.'];
    }
    $up = $pdo->prepare("UPDATE dompet_topup SET bukti = ?, bukti_diunggah = ?, status = 'menunggu_cek'
        WHERE id = ? AND customer_id = ? AND status IN ('menunggu_bayar', 'menunggu_cek')");
    $up->execute([$berkas, date('Y-m-d H:i:s'), $topupId, $customerId]);
    if ($up->rowCount() !== 1) {
        dompet_hapus_berkas($berkas);
        return ['ok' => false, 'error' => 'Isi saldo ini sudah diproses, buktinya tidak diperlukan lagi.'];
    }
    if ($lama) {
        dompet_hapus_berkas((string) $lama);
    }
    return ['ok' => true, 'error' => null];
}

function dompet_hapus_berkas(?string $berkas): void
{
    if ($berkas && function_exists('bukti_jalur')) {
        $p = bukti_jalur($berkas);
        if ($p) {
            @unlink($p);
        }
    }
}

/** Customer membatalkan permintaannya sendiri selama belum diproses admin. */
function dompet_topup_batal(PDO $pdo, int $topupId, int $customerId): bool
{
    $st = $pdo->prepare("UPDATE dompet_topup SET status = 'dibatalkan', diproses_pada = ?, diproses_oleh = 'customer'
        WHERE id = ? AND customer_id = ? AND status IN ('menunggu_bayar', 'menunggu_cek')");
    $st->execute([date('Y-m-d H:i:s'), $topupId, $customerId]);
    return $st->rowCount() === 1;
}

/**
 * Admin menerima isi saldo: nominal (dan bonusnya) masuk ke saldo.
 * Status dan mutasi berubah di satu transaksi.
 *
 * @return array{ok:bool, error:?string, nominal?:int, bonus?:int, customer_id?:int}
 */
function dompet_topup_terima(PDO $pdo, int $topupId, string $admin): array
{
    if (!dompet_siap($pdo)) {
        return ['ok' => false, 'error' => 'Dompet saldo belum aktif di database.'];
    }
    return dompet_transaksi($pdo, function () use ($pdo, $topupId, $admin) {
        $st = $pdo->prepare('SELECT * FROM dompet_topup WHERE id = ?' . (dompet_mysql($pdo) ? ' FOR UPDATE' : ''));
        $st->execute([$topupId]);
        $t = $st->fetch(PDO::FETCH_ASSOC);
        if (!$t) {
            throw new DomainException('Isi saldo tidak ditemukan.');
        }
        if (!in_array($t['status'], ['menunggu_bayar', 'menunggu_cek'], true)) {
            throw new DomainException('Isi saldo #' . $topupId . ' sudah berstatus ' . (DOMPET_TOPUP_STATUS[$t['status']] ?? $t['status']) . '.');
        }
        $pdo->prepare("UPDATE dompet_topup SET status = 'diterima', diproses_oleh = ?, diproses_pada = ? WHERE id = ?")
            ->execute([mb_substr($admin, 0, 60), date('Y-m-d H:i:s'), $topupId]);
        $cid = (int) $t['customer_id'];
        dompet_catat($pdo, $cid, 'topup', (int) $t['nominal'], ['topup_id' => $topupId, 'kunci' => 'topup:' . $topupId, 'oleh' => $admin]);
        if ((int) $t['bonus'] > 0) {
            dompet_catat($pdo, $cid, 'bonus', (int) $t['bonus'], [
                'topup_id' => $topupId, 'kunci' => 'bonus:' . $topupId, 'oleh' => $admin,
                'catatan' => 'Bonus ' . DOMPET_BONUS_PERSEN . '% isi saldo ' . format_rupiah((int) $t['nominal']),
            ]);
        }
        return ['ok' => true, 'error' => null, 'nominal' => (int) $t['nominal'], 'bonus' => (int) $t['bonus'], 'customer_id' => $cid];
    });
}

/** Admin menolak isi saldo (misalnya uangnya tidak ada di mutasi). Saldo tidak berubah. */
function dompet_topup_tolak(PDO $pdo, int $topupId, string $alasan, string $admin): array
{
    $alasan = mb_substr(trim(preg_replace('/\s+/u', ' ', $alasan) ?? ''), 0, 255);
    if (mb_strlen($alasan) < 5) {
        return ['ok' => false, 'error' => 'Tulis alasan penolakan, minimal 5 huruf. Alasannya ikut terlihat oleh customer.'];
    }
    $st = $pdo->prepare("UPDATE dompet_topup SET status = 'ditolak', catatan_admin = ?, diproses_oleh = ?, diproses_pada = ?
        WHERE id = ? AND status IN ('menunggu_bayar', 'menunggu_cek')");
    $st->execute([$alasan, mb_substr($admin, 0, 60), date('Y-m-d H:i:s'), $topupId]);
    if ($st->rowCount() !== 1) {
        return ['ok' => false, 'error' => 'Isi saldo ini sudah diproses atau tidak ditemukan.'];
    }
    return ['ok' => true, 'error' => null];
}

// ── BAYAR ORDER PAKAI SALDO ───────────────────────────────────

/**
 * Customer memilih bayar pakai saldo. Saldonya ditahan untuk order ini.
 *
 * @return array{ok:bool, error:?string}
 */
function dompet_minta_bayar(PDO $pdo, array $customer, int $orderId): array
{
    if (!dompet_boleh($customer)) {
        return ['ok' => false, 'error' => 'Bayar pakai saldo hanya untuk akun yang sudah masuk.'];
    }
    if (!dompet_siap($pdo)) {
        return ['ok' => false, 'error' => 'Dompet saldo sedang tidak tersedia.'];
    }
    $cid = (int) $customer['id'];
    return dompet_transaksi($pdo, function () use ($pdo, $cid, $orderId) {
        dompet_kunci_customer($pdo, $cid);
        $st = $pdo->prepare('SELECT * FROM orders WHERE id = ? AND customer_id = ?');
        $st->execute([$orderId, $cid]);
        $o = $st->fetch(PDO::FETCH_ASSOC);
        if (!$o) {
            throw new DomainException('Pesanan tidak ditemukan.');
        }
        if ($o['status'] !== 'awaiting_payment') {
            throw new DomainException('Pesanan ini sudah tidak menunggu pembayaran.');
        }
        if (!empty($o['bayar_saldo_pada'])) {
            return ['ok' => true, 'error' => null];
        }
        if (!empty($o['bukti_bayar'])) {
            throw new DomainException('Kamu sudah mengunggah bukti bayar QRIS untuk pesanan ini. Tunggu admin mengeceknya, saldomu tidak dipakai.');
        }
        $r = dompet_ringkas($pdo, $cid, $orderId);
        $harga = (int) $o['total_price'];
        if ($r['tersedia'] < $harga) {
            throw new DomainException('Saldo kamu ' . format_rupiah($r['tersedia']) . ', kurang ' . format_rupiah($harga - $r['tersedia']) . ' untuk pesanan ini. Isi saldo dulu atau bayar pakai QRIS.');
        }
        $up = $pdo->prepare("UPDATE orders SET bayar_saldo_pada = ? WHERE id = ? AND customer_id = ? AND status = 'awaiting_payment' AND bayar_saldo_pada IS NULL");
        $up->execute([date('Y-m-d H:i:s'), $orderId, $cid]);
        if ($up->rowCount() !== 1) {
            throw new DomainException('Pesanan ini baru saja berubah. Muat ulang halamannya.');
        }
        return ['ok' => true, 'error' => null];
    });
}

/** Customer berubah pikiran sebelum admin memotong: saldonya dilepas lagi. */
function dompet_batal_bayar(PDO $pdo, int $customerId, int $orderId): bool
{
    if (!dompet_siap($pdo)) {
        return false;
    }
    $st = $pdo->prepare("UPDATE orders SET bayar_saldo_pada = NULL
        WHERE id = ? AND customer_id = ? AND status = 'awaiting_payment' AND bayar_saldo_pada IS NOT NULL AND saldo_dipotong_pada IS NULL");
    $st->execute([$orderId, $customerId]);
    return $st->rowCount() === 1;
}

/**
 * Admin memotong saldo untuk order yang dipilih "bayar pakai saldo".
 * Pemotongan, penandaan, dan konfirmasi pembayaran terjadi di satu
 * transaksi: kalau satu gagal, semuanya batal dan saldo utuh.
 *
 * @return array{ok:bool, error:?string, jumlah?:int}
 */
function dompet_potong(PDO $pdo, int $orderId, string $admin): array
{
    if (!dompet_siap($pdo)) {
        return ['ok' => false, 'error' => 'Dompet saldo belum aktif di database.'];
    }
    return dompet_transaksi($pdo, function () use ($pdo, $orderId, $admin) {
        $st = $pdo->prepare('SELECT * FROM orders WHERE id = ?' . (dompet_mysql($pdo) ? ' FOR UPDATE' : ''));
        $st->execute([$orderId]);
        $o = $st->fetch(PDO::FETCH_ASSOC);
        if (!$o) {
            throw new DomainException('Order tidak ditemukan.');
        }
        if (empty($o['bayar_saldo_pada'])) {
            throw new DomainException('Customer order #' . $orderId . ' tidak memilih bayar pakai saldo.');
        }
        if (!empty($o['saldo_dipotong_pada'])) {
            throw new DomainException('Saldo untuk order #' . $orderId . ' sudah dipotong sebelumnya.');
        }
        if ($o['status'] !== 'awaiting_payment') {
            throw new DomainException('Order #' . $orderId . ' sudah tidak menunggu pembayaran.');
        }
        $cid = (int) $o['customer_id'];
        dompet_kunci_customer($pdo, $cid);
        $harga = (int) $o['total_price'];
        $r = dompet_ringkas($pdo, $cid, $orderId);
        if ($r['tersedia'] < $harga) {
            throw new DomainException('Saldo customer tinggal ' . format_rupiah($r['tersedia']) . ', tidak cukup untuk ' . format_rupiah($harga) . '. Minta customer membayar dengan cara lain.');
        }
        dompet_catat($pdo, $cid, 'bayar', -$harga, ['order_id' => $orderId, 'kunci' => 'bayar:' . $orderId, 'oleh' => $admin]);
        $pdo->prepare('UPDATE orders SET saldo_dipotong_pada = ?, saldo_dipotong_oleh = ? WHERE id = ?')
            ->execute([date('Y-m-d H:i:s'), mb_substr($admin, 0, 60), $orderId]);
        $h = order_tandai_dibayar($pdo, $orderId);
        if (!$h['success']) {
            throw new DomainException(implode(' ', $h['errors']));
        }
        return ['ok' => true, 'error' => null, 'jumlah' => $harga];
    });
}

/**
 * Order ini dibayar pakai saldo? Order pengganti (dialihkan dari order lain)
 * ikut dihitung dibayar saldo kalau order asalnya dibayar saldo.
 */
function dompet_order_dari_saldo(PDO $pdo, array $o): bool
{
    for ($i = 0; $i < 5; $i++) {
        if (!empty($o['saldo_dipotong_pada'])) {
            return true;
        }
        $asal = (int) ($o['dialihkan_dari'] ?? 0);
        if ($asal <= 0) {
            return false;
        }
        $st = $pdo->prepare('SELECT * FROM orders WHERE id = ?');
        $st->execute([$asal]);
        $o = $st->fetch(PDO::FETCH_ASSOC);
        if (!$o) {
            return false;
        }
    }
    return false;
}

/**
 * Refund order yang dibayar saldo: uangnya kembali ke saldo. Dipanggil dari
 * order_refund() setelah statusnya berubah. Kunci refund:ID membuat refund
 * yang sama tidak pernah masuk dua kali.
 */
function dompet_kembalikan_refund(PDO $pdo, int $orderId, string $oleh): ?int
{
    if (!dompet_siap($pdo)) {
        return null;
    }
    $st = $pdo->prepare('SELECT * FROM orders WHERE id = ?');
    $st->execute([$orderId]);
    $o = $st->fetch(PDO::FETCH_ASSOC);
    if (!$o || empty($o['refund_pada']) || !dompet_order_dari_saldo($pdo, $o)) {
        return null;
    }
    $jumlah = (int) ($o['refund_jumlah'] ?? $o['total_price']);
    try {
        dompet_catat($pdo, (int) $o['customer_id'], 'refund', $jumlah, ['order_id' => $orderId, 'kunci' => 'refund:' . $orderId, 'oleh' => $oleh]);
        return $jumlah;
    } catch (PDOException $e) {
        /* Kunci sudah ada: refund ini sudah pernah dikembalikan. */
        return null;
    }
}

/**
 * Koreksi manual oleh pemilik (misalnya isi saldo yang dibayar lewat
 * WhatsApp, atau salah catat). Saldo tidak boleh jadi minus.
 */
function dompet_koreksi(PDO $pdo, int $customerId, int $jumlah, string $alasan, string $admin): array
{
    $alasan = mb_substr(trim(preg_replace('/\s+/u', ' ', $alasan) ?? ''), 0, 255);
    if ($jumlah === 0) {
        return ['ok' => false, 'error' => 'Isi jumlahnya. Pakai tanda minus untuk mengurangi.'];
    }
    if (abs($jumlah) > DOMPET_MAX_TOPUP) {
        return ['ok' => false, 'error' => 'Koreksi maksimal ' . format_rupiah(DOMPET_MAX_TOPUP) . ' sekali catat.'];
    }
    if (mb_strlen($alasan) < 5) {
        return ['ok' => false, 'error' => 'Tulis alasan koreksi, minimal 5 huruf. Ini tercatat di riwayat customer.'];
    }
    if (!dompet_siap($pdo)) {
        return ['ok' => false, 'error' => 'Dompet saldo belum aktif di database.'];
    }
    return dompet_transaksi($pdo, function () use ($pdo, $customerId, $jumlah, $alasan, $admin) {
        $st = $pdo->prepare('SELECT id, tamu FROM customers WHERE id = ?');
        $st->execute([$customerId]);
        $c = $st->fetch(PDO::FETCH_ASSOC);
        if (!$c) {
            throw new DomainException('Customer tidak ditemukan.');
        }
        if ((int) $c['tamu'] === 1) {
            throw new DomainException('Customer ini pemesan tamu, tidak punya dompet.');
        }
        dompet_kunci_customer($pdo, $customerId);
        if ($jumlah < 0) {
            $r = dompet_ringkas($pdo, $customerId);
            if ($r['tersedia'] + $jumlah < 0) {
                throw new DomainException('Saldo tersedia customer ' . format_rupiah($r['tersedia']) . ', tidak bisa dikurangi ' . format_rupiah(-$jumlah) . '.');
            }
        }
        dompet_catat($pdo, $customerId, 'koreksi', $jumlah, ['catatan' => $alasan, 'oleh' => $admin]);
        return ['ok' => true, 'error' => null];
    });
}

function dompet_riwayat(PDO $pdo, int $customerId, int $limit = 30): array
{
    if (!dompet_siap($pdo)) {
        return [];
    }
    $limit = max(1, min(200, $limit));
    $st = $pdo->prepare('SELECT * FROM dompet_mutasi WHERE customer_id = ? ORDER BY id DESC LIMIT ' . $limit);
    $st->execute([$customerId]);
    return $st->fetchAll(PDO::FETCH_ASSOC);
}

function dompet_topup_riwayat(PDO $pdo, int $customerId, int $limit = 10): array
{
    if (!dompet_siap($pdo)) {
        return [];
    }
    $limit = max(1, min(100, $limit));
    $st = $pdo->prepare('SELECT * FROM dompet_topup WHERE customer_id = ? ORDER BY id DESC LIMIT ' . $limit);
    $st->execute([$customerId]);
    return $st->fetchAll(PDO::FETCH_ASSOC);
}

/** Jumlah isi saldo yang buktinya sudah masuk dan menunggu admin. Untuk angka di menu admin. */
function dompet_menunggu_jumlah(PDO $pdo): int
{
    try {
        return (int) $pdo->query("SELECT COUNT(*) FROM dompet_topup WHERE status = 'menunggu_cek'")->fetchColumn()
            + (int) $pdo->query("SELECT COUNT(*) FROM orders WHERE status = 'awaiting_payment' AND bayar_saldo_pada IS NOT NULL AND saldo_dipotong_pada IS NULL")->fetchColumn();
    } catch (Throwable $e) {
        return 0;
    }
}

/** Keterangan satu baris mutasi untuk riwayat customer. */
function dompet_keterangan(array $m): string
{
    $label = DOMPET_JENIS[$m['jenis']] ?? $m['jenis'];
    if (!empty($m['order_id'])) {
        $label .= ' #' . (int) $m['order_id'];
    }
    if (!empty($m['catatan']) && in_array($m['jenis'], ['koreksi'], true)) {
        $label .= ': ' . $m['catatan'];
    }
    return $label;
}

/** Pesan WhatsApp ke admin setelah memilih bayar pakai saldo. */
function dompet_pesan_wa(array $order, string $namaTalent, string $namaCustomer): string
{
    return 'Halo admin TemanCerita, saya ' . trim($namaCustomer) . ' memilih bayar pakai saldo untuk order #' . (int) ($order['id'] ?? 0)
        . ' (' . $namaTalent . ', ' . format_rupiah((int) ($order['total_price'] ?? 0)) . '). Mohon dipotong dari saldo saya ya.';
}

/** Email ke admin: ada bukti isi saldo baru. Gagal kirim tidak mengganggu apa pun. */
function dompet_kabari_admin_topup(PDO $pdo, int $topupId): bool
{
    try {
        $st = $pdo->prepare('SELECT t.*, c.name AS customer_name FROM dompet_topup t JOIN customers c ON c.id = t.customer_id WHERE t.id = ?');
        $st->execute([$topupId]);
        $t = $st->fetch(PDO::FETCH_ASSOC);
        if (!$t || !function_exists('smtp_send')) {
            return false;
        }
        $tujuan = trim((string) app_setting($pdo, MAIL_AWALAN_UTAMA . 'user', ''));
        if ($tujuan === '' || !filter_var($tujuan, FILTER_VALIDATE_EMAIL)) {
            $tujuan = defined('EMAIL_PUBLIK') ? (string) EMAIL_PUBLIK : '';
        }
        if ($tujuan === '') {
            return false;
        }
        $nominal = format_rupiah((int) $t['nominal']);
        $tautan = rtrim(APP_URL, '/') . '/admin/dompet.php';
        $judul = 'Bukti isi saldo masuk: ' . $nominal . ' dari ' . $t['customer_name'];
        $teks = "Ada bukti isi saldo yang baru diunggah.\n\nCustomer : {$t['customer_name']}\nNominal  : {$nominal}\n\n"
            . "Cocokkan dengan mutasi, lalu tekan Terima di admin:\n{$tautan}\n\nSaldo customer baru bertambah setelah kamu menekan Terima.";
        $html = '<div style="font-family:DM Sans,Segoe UI,Arial,sans-serif;max-width:520px;margin:0 auto;color:#1F2A44">'
            . '<p style="font-size:15px">Ada bukti isi saldo yang baru diunggah.</p>'
            . '<p style="font-size:14px">Customer: <b>' . e((string) $t['customer_name']) . '</b><br>Nominal: <b>' . e($nominal) . '</b></p>'
            . '<p><a href="' . e($tautan) . '" style="display:inline-block;background:#0F2D8A;color:#fff;text-decoration:none;padding:11px 20px;border-radius:999px;font-weight:700">Buka Dompet Saldo di admin</a></p>'
            . '<p style="font-size:13px;color:#6B7280">Cocokkan dengan mutasi dulu. Saldo customer baru bertambah setelah kamu menekan <b>Terima</b>.</p></div>';
        $h = smtp_send($pdo, $tujuan, 'Admin TemanCerita', $judul, $html, $teks, 'dompet-topup');
        return (bool) ($h['ok'] ?? false);
    } catch (Throwable $e) {
        error_log('[dompet] kabar admin gagal: ' . $e->getMessage());
        return false;
    }
}

/** Email ke customer: isi saldo diterima atau ditolak. Hanya untuk email sungguhan. */
function dompet_kabari_customer_topup(PDO $pdo, int $topupId): bool
{
    try {
        $st = $pdo->prepare('SELECT t.*, c.name AS customer_name, c.email FROM dompet_topup t JOIN customers c ON c.id = t.customer_id WHERE t.id = ?');
        $st->execute([$topupId]);
        $t = $st->fetch(PDO::FETCH_ASSOC);
        if (!$t || !function_exists('smtp_send')) {
            return false;
        }
        $email = trim((string) $t['email']);
        if ($email === '' || str_ends_with($email, '@tamu.temanceritaa.com') || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return false;
        }
        $nama = explode(' ', trim((string) $t['customer_name']))[0] ?: 'kak';
        $tautan = rtrim(APP_URL, '/') . '/dompet.php';
        if ($t['status'] === 'diterima') {
            $masuk = (int) $t['nominal'] + (int) $t['bonus'];
            $judul = 'Saldo ' . format_rupiah($masuk) . ' sudah masuk';
            $isi = 'Isi saldo ' . format_rupiah((int) $t['nominal']) . ' sudah kami terima'
                . ((int) $t['bonus'] > 0 ? ', ditambah bonus ' . format_rupiah((int) $t['bonus']) : '')
                . '. Saldonya bisa langsung dipakai untuk memesan.';
        } elseif ($t['status'] === 'ditolak') {
            $judul = 'Isi saldo ' . format_rupiah((int) $t['nominal']) . ' belum bisa kami terima';
            $isi = 'Alasannya: ' . (string) $t['catatan_admin'] . '. Kalau kamu merasa sudah membayar, balas lewat WhatsApp admin dan sertakan bukti bayarnya.';
        } else {
            return false;
        }
        $teks = "Halo $nama,\n\n$isi\n\nLihat saldomu: $tautan\n\nSalam,\nTemanCerita";
        $html = '<p>Halo ' . e($nama) . ',</p><p>' . e($isi) . '</p>'
            . '<p><a href="' . e($tautan) . '" style="display:inline-block;background:#0F2D8A;color:#fff;text-decoration:none;padding:12px 18px;border-radius:10px;font-weight:600">Lihat saldo</a></p>';
        $h = smtp_send($pdo, $email, (string) $t['customer_name'], $judul, $html, $teks, 'dompet-kabar');
        return (bool) ($h['ok'] ?? false);
    } catch (Throwable $e) {
        error_log('[dompet] kabar customer gagal: ' . $e->getMessage());
        return false;
    }
}
