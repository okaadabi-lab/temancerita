<?php
/**
 * Refund "ngobrolnya tidak cocok" oleh customer sendiri (15 Des 2026).
 *
 * Keputusan oka:
 *   - Customer boleh minta refund karena tidak cocok selama sesi baru
 *     berjalan paling lama 5 menit.
 *   - Uangnya kembali ke Dompet Saldo customer (apa pun cara bayarnya),
 *     langsung, tanpa menunggu admin.
 *   - Paling banyak 1 kali per hari (24 jam) per customer. Lebih dari itu
 *     tombolnya tidak tersedia; customer bisa menghubungi CS.
 *
 * Akibatnya sama dengan refund "tidak_cocok" dari admin (includes/refund.php):
 * order jadi cancelled, dibatalkan_oleh = 'refund', nyawa talent TIDAK
 * berkurang dan tidak dihitung pembatalan talent. Tip dan perpanjang sesi
 * ikut kembali ke saldo.
 */

require_once __DIR__ . '/sesi.php';
require_once __DIR__ . '/refund.php';
require_once __DIR__ . '/dompet.php';

const TIDAK_COCOK_DETIK = 300;     // 5 menit pertama sesi
const TIDAK_COCOK_JEDA  = 86400;   // 1 kali per 24 jam per customer
const TIDAK_COCOK_OLEH  = 'customer (tidak cocok)';

/**
 * Boleh menekan "Tidak cocok" sekarang?
 *
 * @return array{boleh:bool, sisa_detik:int, pesan:string}
 */
function tc_status(PDO $pdo, array $order, array $sesi, array $customer): array
{
    $tidak = static fn (string $pesan) => ['boleh' => false, 'sisa_detik' => 0, 'pesan' => $pesan];

    if (!sesi_terbuka($order, $sesi) || !empty($order['refund_pada'])) {
        return $tidak('');
    }
    if (empty($sesi['mulai_pada'])) {
        return $tidak('');
    }
    $sisa = TIDAK_COCOK_DETIK - (time() - (int) strtotime((string) $sesi['mulai_pada']));
    if ($sisa <= 0) {
        return $tidak('');
    }
    if (!dompet_boleh($customer)) {
        return $tidak('Refund cepat butuh akun terdaftar. Hubungi customer service ya.');
    }
    if (tc_terakhir($pdo, (int) $customer['id']) !== null) {
        return $tidak('Refund "tidak cocok" sudah kamu pakai dalam 24 jam terakhir. Kalau ada masalah, hubungi customer service.');
    }
    return ['boleh' => true, 'sisa_detik' => $sisa, 'pesan' => ''];
}

/** Waktu refund "tidak cocok" oleh customer ini dalam 24 jam terakhir, atau null. */
function tc_terakhir(PDO $pdo, int $customerId): ?string
{
    if (!refund_siap($pdo)) {
        return null;
    }
    $st = $pdo->prepare("SELECT MAX(refund_pada) FROM orders WHERE customer_id = ? AND refund_alasan = 'tidak_cocok' AND refund_oleh = ? AND refund_pada >= ?");
    $st->execute([$customerId, TIDAK_COCOK_OLEH, date('Y-m-d H:i:s', time() - TIDAK_COCOK_JEDA)]);
    $v = $st->fetchColumn();
    return $v ? (string) $v : null;
}

/**
 * Jalankan refund "tidak cocok": order dibatalkan, uang ke saldo, sesi ditutup.
 *
 * @return array{ok:bool, pesan:string, jumlah:int}
 */
function tc_jalankan(PDO $pdo, array $order, array $customer, string $catatan = ''): array
{
    $gagal = static fn (string $p) => ['ok' => false, 'pesan' => $p, 'jumlah' => 0];
    if (!refund_siap($pdo) || !dompet_siap($pdo)) {
        return $gagal('Fitur ini belum aktif. Hubungi customer service ya.');
    }
    $orderId = (int) $order['id'];
    $customerId = (int) $customer['id'];
    if ((int) $order['customer_id'] !== $customerId) {
        return $gagal('Pesanan ini bukan milikmu.');
    }

    $jumlah = (int) $order['total_price'];
    $catatan = mb_substr(trim(preg_replace('/\s+/u', ' ', $catatan) ?? ''), 0, 200);

    $h = dompet_transaksi($pdo, function () use ($pdo, $order, $customer, $orderId, $customerId, $jumlah, $catatan) {
        /* Kunci customer dulu supaya dua tekanan bersamaan (dua HP, dua
           pesanan) tidak sama-sama lolos batas 1x per 24 jam. */
        dompet_kunci_customer($pdo, $customerId);
        $sesi = sesi_baris($pdo, $orderId);
        $st = tc_status($pdo, $order, $sesi, $customer);
        if (!$st['boleh']) {
            throw new DomainException($st['pesan'] !== '' ? $st['pesan'] : 'Waktu 5 menit untuk refund "tidak cocok" sudah lewat.');
        }
        $kini = date('Y-m-d H:i:s');
        $up = $pdo->prepare(
            "UPDATE orders SET status = 'cancelled', dibatalkan_oleh = 'refund', dibatalkan_pada = ?,
                    refund_pada = ?, refund_alasan = 'tidak_cocok', refund_oleh = ?, refund_jumlah = ?, refund_catatan = ?
              WHERE id = ? AND status = 'pending' AND refund_pada IS NULL"
        );
        $up->execute([$kini, $kini, TIDAK_COCOK_OLEH, $jumlah, $catatan !== '' ? $catatan : 'Ditekan customer di 5 menit pertama sesi', $orderId]);
        if ($up->rowCount() !== 1) {
            throw new DomainException('Pesanan ini baru saja berubah. Muat ulang lalu coba lagi.');
        }
        /* Uang kembali ke saldo apa pun cara bayarnya. Kunci refund:ID sama
           dengan refund lain, jadi tidak mungkin masuk dua kali. */
        dompet_catat($pdo, $customerId, 'refund', $jumlah, ['order_id' => $orderId, 'kunci' => 'refund:' . $orderId, 'oleh' => TIDAK_COCOK_OLEH]);
        return ['ok' => true];
    });
    if (empty($h['ok'])) {
        return $gagal((string) ($h['error'] ?? 'Gagal. Coba lagi sebentar lagi.'));
    }

    try {
        if (is_file(__DIR__ . '/tambahan.php')) {
            require_once __DIR__ . '/tambahan.php';
            tambahan_kembalikan($pdo, $orderId, TIDAK_COCOK_OLEH);
        }
    } catch (Throwable $e) {
        error_log('[tidak cocok] tambahan gagal: ' . $e->getMessage());
    }

    $order['status'] = 'cancelled';
    sesi_tutup($pdo, $order, 'tidak_cocok');
    sesi_push($pdo, 'talent', (int) $order['talent_id'], 'Sesi diakhiri customer',
        'Customer merasa belum cocok dan mengakhiri sesi. Tidak apa-apa, nyawamu tidak berkurang.',
        ['jenis' => 'chat', 'tujuan' => 'chat', 'order_id' => $orderId]);
    try {
        order_kabari_telegram($pdo, 'refund', $orderId, ['alasan' => 'Tidak cocok (ditekan customer, ke saldo)', 'nyawa' => null, 'oleh' => TIDAK_COCOK_OLEH]);
    } catch (Throwable $e) {
        error_log('[tidak cocok] telegram: ' . $e->getMessage());
    }
    return ['ok' => true, 'pesan' => 'Sesi diakhiri. Rp' . number_format($jumlah, 0, ',', '.') . ' sudah kembali ke Dompet Saldo kamu.', 'jumlah' => $jumlah];
}
