<?php
/**
 * Pembayaran QRIS dinamis lewat Midtrans (11 Des 2026, keputusan oka).
 *
 * Menggantikan alur QRIS statis + unggah bukti + cek admin:
 *
 *   1. Saat customer membuka halaman bayar, server meminta Midtrans membuat
 *      QRIS untuk nominal persis order/isi saldo itu (Core API /v2/charge,
 *      payment_type qris). Satu transaksi Midtrans per order, dipakai ulang
 *      selama belum kedaluwarsa.
 *   2. Customer scan dari aplikasi bank/e-wallet mana pun.
 *   3. Midtrans mengirim notifikasi ke midtrans-notifikasi.php. Tanda
 *      tangannya diperiksa, lalu statusnya DITANYAKAN ULANG ke Midtrans
 *      (GET /v2/{order_id}/status). Hanya kalau Midtrans sendiri bilang
 *      settlement dan nominalnya cocok, order ditandai dibayar otomatis.
 *   4. Kalau notifikasi telat/hilang, halaman bayar yang sedang dibuka juga
 *      menanyakan status (paling sering tiap 8 detik per transaksi), jadi
 *      customer tidak pernah tertahan menunggu admin.
 *
 * Pengaturan (admin > Pembayaran QRIS):
 *   midtrans_aktif      '1' untuk menyalakan
 *   midtrans_server_key Server Key dari dashboard Midtrans
 *   midtrans_mode       'sandbox' atau 'production'
 */

declare(strict_types=1);

require_once __DIR__ . '/mailer.php';

const MIDTRANS_KADALUARSA_MENIT = 30;
const MIDTRANS_JEDA_CEK_DETIK = 8;

function midtrans_server_key(PDO $pdo): string
{
    return trim((string) app_setting($pdo, 'midtrans_server_key', ''));
}

function midtrans_produksi(PDO $pdo): bool
{
    return (string) app_setting($pdo, 'midtrans_mode', 'sandbox') === 'production';
}

/** Menyala kalau sakelarnya aktif dan Server Key sudah diisi. */
function midtrans_aktif(PDO $pdo): bool
{
    return (string) app_setting($pdo, 'midtrans_aktif', '0') === '1' && midtrans_server_key($pdo) !== '';
}

function midtrans_basis(PDO $pdo): string
{
    return midtrans_produksi($pdo) ? 'https://api.midtrans.com' : 'https://api.sandbox.midtrans.com';
}

function midtrans_siap_tabel(PDO $pdo): void
{
    static $siap = false;
    if ($siap) {
        return;
    }
    $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    $pdo->exec($mysql
        ? "CREATE TABLE IF NOT EXISTS midtrans_tx (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            jenis VARCHAR(10) NOT NULL,
            ref_id INT UNSIGNED NOT NULL,
            mt_order_id VARCHAR(50) NOT NULL,
            jumlah INT NOT NULL,
            transaction_id VARCHAR(64) NULL,
            qr_url VARCHAR(255) NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'pending',
            berlaku_sampai DATETIME NOT NULL,
            dicek_pada DATETIME NULL,
            dibayar_pada DATETIME NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_mt_order (mt_order_id),
            KEY ix_ref (jenis, ref_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        : "CREATE TABLE IF NOT EXISTS midtrans_tx (id INTEGER PRIMARY KEY AUTOINCREMENT, jenis TEXT NOT NULL, ref_id INTEGER NOT NULL,
            mt_order_id TEXT NOT NULL UNIQUE, jumlah INTEGER NOT NULL, transaction_id TEXT, qr_url TEXT, status TEXT NOT NULL DEFAULT 'pending',
            berlaku_sampai TEXT NOT NULL, dicek_pada TEXT, dibayar_pada TEXT, created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)");
    $siap = true;
}

/**
 * Panggil API Midtrans. Bisa diganti di tes lewat $GLOBALS['midtrans_http'].
 * @return array{kode:int, data:array}
 */
function midtrans_http(PDO $pdo, string $metode, string $jalur, ?array $isi = null): array
{
    if (isset($GLOBALS['midtrans_http']) && is_callable($GLOBALS['midtrans_http'])) {
        return ($GLOBALS['midtrans_http'])($metode, $jalur, $isi);
    }
    $ch = curl_init(midtrans_basis($pdo) . $jalur);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_CUSTOMREQUEST => $metode,
        CURLOPT_HTTPHEADER => [
            'Accept: application/json',
            'Content-Type: application/json',
            'Authorization: Basic ' . base64_encode(midtrans_server_key($pdo) . ':'),
        ],
    ]);
    if ($isi !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($isi, JSON_UNESCAPED_SLASHES));
    }
    $jawab = curl_exec($ch);
    $kode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $galat = curl_error($ch);
    curl_close($ch);
    if ($jawab === false) {
        error_log('[midtrans] ' . $metode . ' ' . $jalur . ' gagal: ' . $galat);
        return ['kode' => 0, 'data' => []];
    }
    $data = json_decode((string) $jawab, true);
    return ['kode' => $kode, 'data' => is_array($data) ? $data : []];
}

/** Transaksi yang masih bisa dibayar untuk order/isi saldo ini, atau null. */
function midtrans_tx_terbuka(PDO $pdo, string $jenis, int $refId, int $jumlah): ?array
{
    midtrans_siap_tabel($pdo);
    $st = $pdo->prepare("SELECT * FROM midtrans_tx WHERE jenis = ? AND ref_id = ? AND jumlah = ? AND status = 'pending' AND berlaku_sampai > ? ORDER BY id DESC LIMIT 1");
    $st->execute([$jenis, $refId, $jumlah, date('Y-m-d H:i:s', time() + 60)]);
    $t = $st->fetch(PDO::FETCH_ASSOC);
    return $t ?: null;
}

/**
 * QRIS untuk satu order ('order') atau isi saldo ('topup'). Memakai ulang
 * transaksi yang masih berlaku; kalau tidak ada, minta yang baru ke Midtrans.
 *
 * @return array{ok:bool, error:?string, tx?:array}
 */
function midtrans_qris(PDO $pdo, string $jenis, int $refId, int $jumlah, array $customer = []): array
{
    if (!midtrans_aktif($pdo)) {
        return ['ok' => false, 'error' => 'Pembayaran QRIS otomatis belum diaktifkan.'];
    }
    if ($jumlah < 1) {
        return ['ok' => false, 'error' => 'Nominal tidak valid.'];
    }
    $ada = midtrans_tx_terbuka($pdo, $jenis, $refId, $jumlah);
    if ($ada) {
        return ['ok' => true, 'error' => null, 'tx' => $ada];
    }
    /* Awalan uji- supaya transaksi situs uji dan situs asli tidak pernah
       bertabrakan nomor di akun Midtrans yang sama. */
    $awal = defined('TC_UJI_KUNCI') ? 'uji-' : 'tc-';
    $mtId = $awal . ($jenis === 'topup' ? 'isi' : 'ord') . $refId . '-' . substr(bin2hex(random_bytes(4)), 0, 6);
    $isi = [
        'payment_type' => 'qris',
        'transaction_details' => ['order_id' => $mtId, 'gross_amount' => $jumlah],
        'item_details' => [[
            'id' => ($jenis === 'topup' ? 'isi-saldo-' : 'order-') . $refId,
            'price' => $jumlah,
            'quantity' => 1,
            'name' => $jenis === 'topup' ? 'Isi saldo TemanCerita' : 'Sesi TemanCerita #' . $refId,
        ]],
        'qris' => ['acquirer' => 'gopay'],
        'custom_expiry' => ['expiry_duration' => MIDTRANS_KADALUARSA_MENIT, 'unit' => 'minute'],
    ];
    $nama = trim((string) ($customer['name'] ?? ''));
    $email = trim((string) ($customer['email'] ?? ''));
    if ($nama !== '' || $email !== '') {
        $isi['customer_details'] = array_filter(['first_name' => mb_substr($nama, 0, 50), 'email' => $email]);
    }
    $h = midtrans_http($pdo, 'POST', '/v2/charge', $isi);
    $d = $h['data'];
    $qr = '';
    foreach ((array) ($d['actions'] ?? []) as $aksi) {
        if (($aksi['name'] ?? '') === 'generate-qr-code') {
            $qr = (string) ($aksi['url'] ?? '');
        }
    }
    if ((string) ($d['status_code'] ?? '') !== '201' || $qr === '') {
        error_log('[midtrans] charge gagal: ' . json_encode($d));
        return ['ok' => false, 'error' => 'QRIS belum bisa dibuat. Coba lagi sebentar lagi.'];
    }
    $pdo->prepare('INSERT INTO midtrans_tx (jenis, ref_id, mt_order_id, jumlah, transaction_id, qr_url, status, berlaku_sampai, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
        ->execute([$jenis, $refId, $mtId, $jumlah, (string) ($d['transaction_id'] ?? ''), $qr, 'pending',
            date('Y-m-d H:i:s', time() + MIDTRANS_KADALUARSA_MENIT * 60), date('Y-m-d H:i:s')]);
    return ['ok' => true, 'error' => null, 'tx' => midtrans_tx_terbuka($pdo, $jenis, $refId, $jumlah)];
}

/** Kirim gambar QR transaksi ke browser/aplikasi (diambil dari Midtrans). */
function midtrans_kirim_gambar(PDO $pdo, array $tx): bool
{
    $url = (string) ($tx['qr_url'] ?? '');
    if (!preg_match('#^https://api(\.sandbox)?\.midtrans\.com/#', $url)) {
        return false;
    }
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_HTTPHEADER => ['Authorization: Basic ' . base64_encode(midtrans_server_key($pdo) . ':')],
    ]);
    $png = curl_exec($ch);
    $kode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if (!is_string($png) || $kode !== 200 || strncmp($png, "\x89PNG", 4) !== 0) {
        return false;
    }
    header('Content-Type: image/png');
    header('Cache-Control: private, max-age=120');
    header('Content-Length: ' . strlen($png));
    echo $png;
    return true;
}

/** Tanda tangan notifikasi: SHA512(order_id + status_code + gross_amount + ServerKey). */
function midtrans_tanda_sah(PDO $pdo, array $n): bool
{
    $harap = hash('sha512', (string) ($n['order_id'] ?? '') . (string) ($n['status_code'] ?? '') . (string) ($n['gross_amount'] ?? '') . midtrans_server_key($pdo));
    return hash_equals($harap, (string) ($n['signature_key'] ?? ''));
}

/** Status langsung dari Midtrans dianggap lunas? */
function midtrans_lunas(array $s): bool
{
    $status = (string) ($s['transaction_status'] ?? '');
    $fraud = strtolower((string) ($s['fraud_status'] ?? 'accept'));
    return in_array($status, ['settlement', 'capture'], true) && $fraud === 'accept';
}

/**
 * Tanya status satu transaksi ke Midtrans lalu terapkan hasilnya.
 * Aman dipanggil berkali-kali (dari notifikasi, halaman bayar, atau cron).
 *
 * @return string status transaksi setelah dicek: pending|dibayar|kedaluwarsa|gagal
 */
function midtrans_cek(PDO $pdo, array $tx, bool $paksa = false): string
{
    midtrans_siap_tabel($pdo);
    if ($tx['status'] !== 'pending') {
        return (string) $tx['status'];
    }
    if (!$paksa && !empty($tx['dicek_pada']) && strtotime((string) $tx['dicek_pada']) > time() - MIDTRANS_JEDA_CEK_DETIK) {
        return 'pending';
    }
    $pdo->prepare('UPDATE midtrans_tx SET dicek_pada = ? WHERE id = ?')->execute([date('Y-m-d H:i:s'), (int) $tx['id']]);
    $h = midtrans_http($pdo, 'GET', '/v2/' . rawurlencode((string) $tx['mt_order_id']) . '/status');
    $s = $h['data'];
    if ((string) ($s['order_id'] ?? '') !== (string) $tx['mt_order_id']) {
        return 'pending';
    }
    if (midtrans_lunas($s)) {
        if ((int) round((float) ($s['gross_amount'] ?? 0)) !== (int) $tx['jumlah']) {
            error_log('[midtrans] nominal tidak cocok untuk ' . $tx['mt_order_id']);
            return 'pending';
        }
        return midtrans_terapkan_lunas($pdo, $tx);
    }
    $status = (string) ($s['transaction_status'] ?? '');
    if (in_array($status, ['expire', 'cancel', 'deny', 'failure'], true)) {
        $baru = $status === 'expire' ? 'kedaluwarsa' : 'gagal';
        $pdo->prepare("UPDATE midtrans_tx SET status = ? WHERE id = ? AND status = 'pending'")->execute([$baru, (int) $tx['id']]);
        return $baru;
    }
    return 'pending';
}

/** Tandai lunas sekali saja, lalu jalankan alur yang dulu ditekan admin. */
function midtrans_terapkan_lunas(PDO $pdo, array $tx): string
{
    $up = $pdo->prepare("UPDATE midtrans_tx SET status = 'dibayar', dibayar_pada = ? WHERE id = ? AND status = 'pending'");
    $up->execute([date('Y-m-d H:i:s'), (int) $tx['id']]);
    if ($up->rowCount() !== 1) {
        return 'dibayar';
    }
    $oleh = 'midtrans';
    try {
        if ($tx['jenis'] === 'topup') {
            require_once __DIR__ . '/dompet.php';
            $h = dompet_topup_terima($pdo, (int) $tx['ref_id'], $oleh);
            if (!empty($h['ok'])) {
                dompet_kabari_customer_topup($pdo, (int) $tx['ref_id']);
            } else {
                /* Contoh: permintaan isi saldonya sudah ditolak/kedaluwarsa,
                   atau sudah diterima lewat QRIS lain. Uangnya sungguh masuk,
                   jadi tetap dijadikan saldo. */
                error_log('[midtrans] isi saldo #' . $tx['ref_id'] . ': ' . ($h['error'] ?? ''));
                midtrans_amankan_ke_saldo($pdo, $tx, (string) ($h['error'] ?? ''));
            }
        } else {
            require_once __DIR__ . '/orders.php';
            $h = order_tandai_dibayar($pdo, (int) $tx['ref_id']);
            if (empty($h['success'])) {
                /* Contoh: order sudah dibatalkan/kedaluwarsa saat uang masuk.
                   Uangnya tidak boleh hilang: masuk ke Dompet Saldo customer. */
                midtrans_amankan_ke_saldo($pdo, $tx, implode(' ', (array) ($h['errors'] ?? [])));
            }
        }
    } catch (Throwable $e) {
        error_log('[midtrans] terapkan lunas ' . $tx['mt_order_id'] . ': ' . $e->getMessage());
        /* Uang sudah masuk tapi penerapannya gagal di tengah jalan. Kalau
           order/isi saldonya masih menunggu bayar, amankan uangnya ke saldo
           supaya tidak hilang. Kunci mt:ID mencegah tercatat dua kali. */
        try {
            $tabel = $tx['jenis'] === 'topup' ? 'dompet_topup' : 'orders';
            $st = $pdo->prepare('SELECT status FROM ' . $tabel . ' WHERE id = ?');
            $st->execute([(int) $tx['ref_id']]);
            $status = (string) $st->fetchColumn();
            $belum = $tx['jenis'] === 'topup' ? $status !== 'diterima' : in_array($status, ['awaiting_payment', 'expired', ''], true);
            if ($belum) {
                midtrans_amankan_ke_saldo($pdo, $tx, $e->getMessage());
            }
        } catch (Throwable $e2) {
            error_log('[midtrans] PERLU DITANGANI ADMIN: uang ' . $tx['mt_order_id'] . ' sebesar ' . $tx['jumlah'] . ' belum tercatat: ' . $e2->getMessage());
        }
    }
    return 'dibayar';
}

/** Uang masuk untuk order yang sudah tidak bisa dibayar: jadikan saldo. */
function midtrans_amankan_ke_saldo(PDO $pdo, array $tx, string $alasan): void
{
    require_once __DIR__ . '/dompet.php';
    $topup = $tx['jenis'] === 'topup';
    $st = $pdo->prepare('SELECT customer_id FROM ' . ($topup ? 'dompet_topup' : 'orders') . ' WHERE id = ?');
    $st->execute([(int) $tx['ref_id']]);
    $cid = (int) $st->fetchColumn();
    if ($cid <= 0 || !dompet_siap($pdo)) {
        error_log('[midtrans] uang ' . ($topup ? 'isi saldo' : 'order') . ' #' . $tx['ref_id'] . ' perlu ditangani admin: ' . $alasan);
        return;
    }
    $kunci = 'mt:' . $tx['mt_order_id'];
    $ada = $pdo->prepare('SELECT 1 FROM dompet_mutasi WHERE kunci = ? LIMIT 1');
    $ada->execute([$kunci]);
    if ($ada->fetchColumn()) {
        return;
    }
    dompet_catat($pdo, $cid, $topup ? 'topup' : 'refund', (int) $tx['jumlah'], [
        'order_id' => $topup ? null : (int) $tx['ref_id'], 'topup_id' => $topup ? (int) $tx['ref_id'] : null,
        'kunci' => $kunci, 'oleh' => 'midtrans',
        'catatan' => $topup ? 'Pembayaran QRIS isi saldo diterima' : 'Pembayaran QRIS masuk setelah pesanan tidak aktif, dikembalikan ke saldo',
    ]);
}

/** Proses notifikasi dari Midtrans. @return int kode HTTP untuk dijawab */
function midtrans_proses_notifikasi(PDO $pdo, array $n): int
{
    if (!midtrans_aktif($pdo) || !midtrans_tanda_sah($pdo, $n)) {
        return 403;
    }
    midtrans_siap_tabel($pdo);
    $st = $pdo->prepare('SELECT * FROM midtrans_tx WHERE mt_order_id = ? LIMIT 1');
    $st->execute([(string) ($n['order_id'] ?? '')]);
    $tx = $st->fetch(PDO::FETCH_ASSOC);
    if (!$tx) {
        /* Transaksi milik situs lain di akun yang sama (asli vs uji). */
        return 200;
    }
    midtrans_cek($pdo, $tx, true);
    return 200;
}

/** Halaman bayar yang sedang dibuka: cek transaksi terbuka untuk ref ini. */
function midtrans_cek_ref(PDO $pdo, string $jenis, int $refId): void
{
    if (!midtrans_aktif($pdo)) {
        return;
    }
    try {
        midtrans_siap_tabel($pdo);
        $st = $pdo->prepare("SELECT * FROM midtrans_tx WHERE jenis = ? AND ref_id = ? AND status = 'pending' ORDER BY id DESC LIMIT 3");
        $st->execute([$jenis, $refId]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $tx) {
            midtrans_cek($pdo, $tx);
        }
    } catch (Throwable $e) {
        error_log('[midtrans] cek ref: ' . $e->getMessage());
    }
}

/** Jaring terakhir untuk cron: cek semua transaksi pending 2 jam terakhir. */
function midtrans_cek_semua(PDO $pdo, int $maks = 30): int
{
    if (!midtrans_aktif($pdo)) {
        return 0;
    }
    midtrans_siap_tabel($pdo);
    $st = $pdo->prepare("SELECT * FROM midtrans_tx WHERE status = 'pending' AND created_at > ? ORDER BY id LIMIT " . (int) $maks);
    $st->execute([date('Y-m-d H:i:s', time() - 7200)]);
    $n = 0;
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $tx) {
        if (midtrans_cek($pdo, $tx, true) === 'dibayar') {
            $n++;
        }
    }
    return $n;
}
