<?php
/**
 * TemanCerita - Refund order (19 Nov 2026).
 *
 * Refund berarti uang customer dikembalikan. Sistem tidak memindahkan uang
 * sendiri: admin mentransfer balik ke customer (DANA, GoPay, rekening), lalu
 * mencatatnya di sini. Catatan ini yang mengubah status order, saldo talent,
 * omzet, dan nyawa talent.
 *
 * Dua alasan, dua akibat berbeda untuk talent:
 *   tidak_cocok  Ngobrolnya tidak cocok. Bukan kesalahan talent: nyawa utuh
 *                dan tidak dihitung sebagai pembatalan di syarat level.
 *   berhalangan  Talent berhalangan atau tidak datang. Nyawa talent berkurang
 *                1 dan dihitung sebagai pembatalan talent.
 *
 * Order yang bisa direfund:
 *   - sudah dibayar, menunggu sesi (pending)
 *   - sudah selesai (completed): bagian talent dari order ini hilang dari
 *     saldonya, karena ordernya tidak lagi dihitung selesai.
 *   - dicancel talent dan belum dialihkan: customer memilih uangnya kembali
 *     daripada diganti talent lain. Nyawa talent sudah dikurangi waktu dia
 *     membatalkan, jadi tidak dikurangi lagi.
 *
 * Status order setelah refund adalah 'cancelled', supaya semua hitungan lama
 * (saldo talent hanya dari order selesai, omzet hanya dari order dibayar)
 * otomatis benar tanpa diubah. Penandanya kolom refund_pada.
 */

require_once __DIR__ . '/orders.php';

const REFUND_ALASAN = [
    'tidak_cocok' => ['label' => 'Ngobrolnya tidak cocok', 'ket' => 'nyawa talent tidak berkurang', 'nyawa' => false],
    'berhalangan' => ['label' => 'Talent berhalangan', 'ket' => 'nyawa talent berkurang 1', 'nyawa' => true],
];

/**
 * Kolom refund ada di tabel orders? Kalau belum, ditambahkan sekali (MariaDB
 * ADD COLUMN IF NOT EXISTS), jadi tidak perlu menjalankan SQL manual.
 */
function refund_siap(PDO $pdo): bool
{
    static $siap = null;
    if ($siap !== null) {
        return $siap;
    }
    try {
        $pdo->query('SELECT refund_pada, refund_alasan, refund_oleh, refund_jumlah, refund_catatan FROM orders LIMIT 0');
        return $siap = true;
    } catch (Throwable $e) {
    }
    try {
        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
            $pdo->exec('ALTER TABLE orders
                ADD COLUMN IF NOT EXISTS refund_pada DATETIME NULL,
                ADD COLUMN IF NOT EXISTS refund_alasan VARCHAR(20) NULL,
                ADD COLUMN IF NOT EXISTS refund_oleh VARCHAR(60) NULL,
                ADD COLUMN IF NOT EXISTS refund_jumlah INT UNSIGNED NULL,
                ADD COLUMN IF NOT EXISTS refund_catatan VARCHAR(255) NULL');
        } else {
            foreach (['refund_pada TEXT', 'refund_alasan TEXT', 'refund_oleh TEXT', 'refund_jumlah INTEGER', 'refund_catatan TEXT'] as $kolom) {
                try { $pdo->exec('ALTER TABLE orders ADD COLUMN ' . $kolom); } catch (Throwable $e) { }
            }
        }
        $pdo->query('SELECT refund_pada FROM orders LIMIT 0');
        return $siap = true;
    } catch (Throwable $e) {
        error_log('[refund] kolom gagal ditambahkan: ' . $e->getMessage());
        return $siap = false;
    }
}

/** Order ini sudah direfund? */
function order_sudah_refund(array $o): bool
{
    return !empty($o['refund_pada']);
}

/** Order ini boleh direfund sekarang? */
function order_bisa_refund(array $o): bool
{
    if (order_sudah_refund($o)) {
        return false;
    }
    $status = (string) ($o['status'] ?? '');
    return $status === 'pending' || $status === 'completed' || order_perlu_dialihkan($o);
}

/** Order ini dicancel talent sebelumnya (nyawanya sudah dihitung waktu itu)? */
function order_refund_dari_batal(array $o): bool
{
    return ($o['status'] ?? '') === 'cancelled';
}

/**
 * Catat refund. Uangnya sudah (atau segera) ditransfer admin ke customer.
 *
 * @return array{success:bool, errors:string[], nyawa:?array, jumlah:int}
 */
function order_refund(PDO $pdo, int $orderId, string $alasan, string $catatan, string $oleh): array
{
    $gagal = static fn (string $pesan): array => ['success' => false, 'errors' => [$pesan], 'nyawa' => null, 'jumlah' => 0];

    if (!refund_siap($pdo)) {
        return $gagal('Fitur refund belum aktif di database.');
    }
    $st = $pdo->prepare('SELECT * FROM orders WHERE id = ?');
    $st->execute([$orderId]);
    $o = $st->fetch(PDO::FETCH_ASSOC);
    if (!$o) {
        return $gagal('Order tidak ditemukan.');
    }
    if (order_sudah_refund($o)) {
        return $gagal('Order #' . $orderId . ' sudah direfund sebelumnya.');
    }
    if (!order_bisa_refund($o)) {
        return $gagal('Refund hanya untuk order yang sudah dibayar. Order #' . $orderId . ' berstatus ' . order_status_label((string) $o['status']) . '.');
    }
    $dariBatal = order_refund_dari_batal($o);
    if ($dariBatal) {
        /* Talent sudah membatalkan sendiri dan nyawanya sudah dikurangi saat itu. */
        $alasan = 'berhalangan';
    }
    if (!isset(REFUND_ALASAN[$alasan])) {
        return $gagal('Pilih alasan refund: ngobrolnya tidak cocok, atau talent berhalangan.');
    }
    $catatan = mb_substr(trim(preg_replace('/\s+/u', ' ', $catatan) ?? ''), 0, 255);
    $jumlah = (int) $o['total_price'];
    $sekarang = date('Y-m-d H:i:s');

    if ($dariBatal) {
        $up = $pdo->prepare(
            "UPDATE orders SET refund_pada = ?, refund_alasan = ?, refund_oleh = ?, refund_jumlah = ?, refund_catatan = ?
              WHERE id = ? AND status = 'cancelled' AND refund_pada IS NULL AND dialihkan_ke IS NULL"
        );
        $up->execute([$sekarang, $alasan, mb_substr($oleh, 0, 60), $jumlah, $catatan, $orderId]);
    } else {
        /* tidak_cocok dicatat dibatalkan_oleh = 'refund' supaya tidak dihitung
           pembatalan talent di syarat level. berhalangan dicatat 'talent'. */
        $up = $pdo->prepare(
            "UPDATE orders SET status = 'cancelled', dibatalkan_oleh = ?, dibatalkan_pada = ?,
                    refund_pada = ?, refund_alasan = ?, refund_oleh = ?, refund_jumlah = ?, refund_catatan = ?
              WHERE id = ? AND status = ? AND refund_pada IS NULL"
        );
        $up->execute([
            REFUND_ALASAN[$alasan]['nyawa'] ? 'talent' : 'refund', $sekarang,
            $sekarang, $alasan, mb_substr($oleh, 0, 60), $jumlah, $catatan,
            $orderId, (string) $o['status'],
        ]);
    }
    if ($up->rowCount() !== 1) {
        return $gagal('Order ini baru saja berubah. Muat ulang halamannya lalu coba lagi.');
    }

    $nyawa = null;
    if (!$dariBatal && REFUND_ALASAN[$alasan]['nyawa']) {
        try {
            require_once __DIR__ . '/nyawa.php';
            $nyawa = nyawa_kurangi($pdo, (int) $o['talent_id'], $orderId);
        } catch (Throwable $e) {
            error_log('[refund] nyawa gagal: ' . $e->getMessage());
        }
    }

    /* Order yang dibayar pakai saldo: uangnya otomatis kembali ke saldo
   customer, tidak perlu ditransfer (30 Nov 2026). */
$keSaldo = null;
try {
    require_once __DIR__ . '/dompet.php';
    $keSaldo = dompet_kembalikan_refund($pdo, $orderId, $oleh);
} catch (Throwable $e) {
    error_log('[refund] saldo gagal: ' . $e->getMessage());
}
/* Tip dan perpanjang sesi (12 Des 2026) ikut kembali ke saldo customer. */
try {
    if (is_file(__DIR__ . '/tambahan.php')) {
        require_once __DIR__ . '/tambahan.php';
        tambahan_kembalikan($pdo, $orderId, $oleh);
    }
} catch (Throwable $e) {
    error_log('[refund] tambahan gagal: ' . $e->getMessage());
}

order_kabari_telegram($pdo, 'refund', $orderId, [
        'alasan' => REFUND_ALASAN[$alasan]['label'],
        'nyawa'  => is_array($nyawa) && !empty($nyawa['berkurang']) ? (int) $nyawa['nyawa'] : null,
        'oleh'   => $oleh,
    ]);

    return ['success' => true, 'errors' => [], 'nyawa' => $nyawa, 'jumlah' => $jumlah, 'ke_saldo' => $keSaldo];
}

/** Kalimat ringkas untuk kolom status di admin. */
function refund_keterangan(array $o): string
{
    $alasan = REFUND_ALASAN[(string) ($o['refund_alasan'] ?? '')]['label'] ?? 'Refund';
    $jumlah = (int) ($o['refund_jumlah'] ?? $o['total_price'] ?? 0);
    if (($o['refund_alasan'] ?? '') === 'booking') {
        /* Booking terjadwal yang ditolak / tidak dijawab talent (includes/booking.php). */
        $alasan = 'Booking ' . (($o['booking_status'] ?? '') === 'ditolak' ? 'ditolak talent' : 'tidak dijawab talent');
    }
    $keSaldo = !empty($o['saldo_dipotong_pada']) || ($o['refund_alasan'] ?? '') === 'booking';
    $teks = format_rupiah($jumlah) . ($keSaldo ? ' dikembalikan ke saldo customer. ' : ' dikembalikan ke customer. ') . $alasan;
    if (!empty($o['refund_pada'])) {
        $teks .= ', ' . date('j M H:i', strtotime((string) $o['refund_pada']));
    }
    if (!empty($o['refund_oleh'])) {
        $teks .= ' oleh ' . $o['refund_oleh'];
    }
    $teks .= '.';
    if (!empty($o['refund_catatan'])) {
        $teks .= ' Catatan: ' . $o['refund_catatan'];
    }
    return $teks;
}
