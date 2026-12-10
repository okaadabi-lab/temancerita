<?php
/**
 * Notifikasi order ke Telegram (16 Nov 2026).
 *
 * Bot buatan @BotFather mengabari satu chat atau grup admin tiap kali:
 *   - customer mengunggah bukti bayar,
 *   - admin mengonfirmasi pembayaran (talent resmi mendapat order),
 *   - talent menandai sesi selesai,
 *   - talent membatalkan order yang sudah dibayar,
 *   - admin mengalihkan order ke talent lain.
 *
 * Token dan chat id disimpan di app_settings dan ditempel pemilik lewat
 * admin, tidak pernah ditulis di berkas kode.
 *
 * Aturan paling penting: notifikasi TIDAK BOLEH menggagalkan atau menahan
 * alur order. Semua galat ditelan dan dicatat, dan batas waktunya pendek.
 */

function tg_token(PDO $pdo): string
{
    return trim((string) app_setting($pdo, 'telegram_token', ''));
}

function tg_chat(PDO $pdo): string
{
    return trim((string) app_setting($pdo, 'telegram_chat_id', ''));
}

function tg_aktif(PDO $pdo): bool
{
    try {
        return (string) app_setting($pdo, 'telegram_aktif', '0') === '1' && tg_token($pdo) !== '' && tg_chat($pdo) !== '';
    } catch (Throwable $e) {
        return false;
    }
}

function tg_token_sah(string $t): bool
{
    return preg_match('/^\d{6,12}:[A-Za-z0-9_\-]{30,60}$/', $t) === 1;
}

function tg_chat_sah(string $c): bool
{
    return preg_match('/^(-?\d{5,16}|@[A-Za-z0-9_]{5,32})$/', $c) === 1;
}

/**
 * Panggil Bot API. Uji otomatis mengganti pengirimnya lewat
 * $GLOBALS['tg_http_pengganti'] supaya tidak ada permintaan sungguhan.
 *
 * @return array{ok:bool, hasil:mixed, galat:string}
 */
function tg_api(string $token, string $metode, array $data, int $batasDetik = 4): array
{
    if (isset($GLOBALS['tg_http_pengganti']) && is_callable($GLOBALS['tg_http_pengganti'])) {
        return ($GLOBALS['tg_http_pengganti'])($metode, $data, $token);
    }
    if (function_exists('sesi_tanpa_kunci') && empty($GLOBALS['__tg_tanpa_kunci'])) {
        $GLOBALS['__tg_tanpa_kunci'] = true;
        try {
            return sesi_tanpa_kunci(static fn () => tg_api($token, $metode, $data, $batasDetik));
        } finally {
            unset($GLOBALS['__tg_tanpa_kunci']);
        }
    }
    $url = 'https://api.telegram.org/bot' . $token . '/' . $metode;
    $isi = http_build_query($data);
    $mentah = false;
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true, CURLOPT_POSTFIELDS => $isi, CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_TIMEOUT => $batasDetik,
        ]);
        $mentah = curl_exec($ch);
        $galat = $mentah === false ? curl_error($ch) : '';
        curl_close($ch);
        if ($mentah === false) {
            return ['ok' => false, 'hasil' => null, 'galat' => 'Tidak bisa menghubungi Telegram: ' . $galat];
        }
    } else {
        $ctx = stream_context_create(['http' => [
            'method' => 'POST', 'header' => "Content-Type: application/x-www-form-urlencoded\r\n",
            'content' => $isi, 'timeout' => $batasDetik, 'ignore_errors' => true,
        ]]);
        $mentah = @file_get_contents($url, false, $ctx);
        if ($mentah === false) {
            return ['ok' => false, 'hasil' => null, 'galat' => 'Tidak bisa menghubungi Telegram.'];
        }
    }
    $j = json_decode((string) $mentah, true);
    if (!is_array($j)) {
        return ['ok' => false, 'hasil' => null, 'galat' => 'Jawaban Telegram tidak terbaca.'];
    }
    return ['ok' => !empty($j['ok']), 'hasil' => $j['result'] ?? null, 'galat' => (string) ($j['description'] ?? '')];
}

/** Kirim satu pesan HTML ke chat admin. Tidak pernah melempar galat. */
function tg_kirim(PDO $pdo, string $html): bool
{
    try {
        if (!tg_aktif($pdo)) {
            return false;
        }
        $h = tg_api(tg_token($pdo), 'sendMessage', [
            'chat_id' => tg_chat($pdo), 'text' => $html, 'parse_mode' => 'HTML', 'disable_web_page_preview' => 'true',
        ]);
        if (!$h['ok']) {
            error_log('[telegram] gagal kirim: ' . $h['galat']);
        }
        return $h['ok'];
    } catch (Throwable $e) {
        error_log('[telegram] ' . $e->getMessage());
        return false;
    }
}

function tg_e(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Baris order beserta nama customer dan talent, untuk isi pesan. */
function tg_data_order(PDO $pdo, int $orderId): ?array
{
    $st = $pdo->prepare(
        'SELECT o.*, c.name AS customer_name, t.name AS talent_name
           FROM orders o JOIN customers c ON c.id = o.customer_id JOIN talents t ON t.id = o.talent_id
          WHERE o.id = ?'
    );
    $st->execute([$orderId]);
    $o = $st->fetch(PDO::FETCH_ASSOC);
    return $o ?: null;
}

/**
 * Susun teks notifikasi. Dipisah dari pengirimannya supaya bisa diuji.
 * $jenis: bukti | dibayar | selesai | batal | dialihkan
 */
function tg_teks_order(string $jenis, array $o, array $tambahan = []): string
{
    $judul = [
        'bukti'     => '🧾 <b>Bukti bayar masuk</b>',
        'dibayar'   => '✅ <b>Order dibayar</b>',
        'selesai'   => '🏁 <b>Sesi selesai</b>',
        'batal'     => '⚠️ <b>Order dicancel talent</b>',
        'ganti'     => '🔁 <b>Talent diganti admin</b>',
        'dialihkan' => '🔁 <b>Order dialihkan</b>',
        'refund'    => '↩️ <b>Order direfund</b>',
        'booking_ditolak'     => '📅 <b>Booking ditolak talent</b>',
        'booking_kedaluwarsa' => '📅 <b>Booking tidak dijawab talent</b>',
'saldo' => '👛 <b>Bayar pakai saldo</b>',
    ][$jenis] ?? '<b>Order</b>';

    $layanan = function_exists('order_service_label') ? order_service_label($o, false) : (string) ($o['service_code'] ?? '');
    $durasi = function_exists('durasi_label')
        ? durasi_label((int) $o['duration_minutes'], (string) ($o['service_code'] ?? 'chat'))
        : ((int) $o['duration_minutes']) . ' menit';
    $harga = function_exists('format_rupiah') ? format_rupiah((int) $o['total_price']) : 'Rp' . number_format((int) $o['total_price'], 0, ',', '.');

    $baris = [
        $judul . '  #' . (int) $o['id'],
        'Talent: <b>' . tg_e((string) $o['talent_name']) . '</b>',
        'Customer: ' . tg_e((string) $o['customer_name']),
        'Layanan: ' . tg_e($layanan) . ' · ' . tg_e($durasi),
        'Nilai: ' . tg_e($harga),
    ];
    if ($jenis === 'bukti') {
        $baris[] = 'Cek mutasi, lalu konfirmasi di admin.';
    } elseif ($jenis === 'dibayar') {
        $baris[] = tg_e((string) $o['talent_name']) . ' mendapat order ini.';
    } elseif ($jenis === 'batal') {
        if (isset($tambahan['nyawa'])) {
            $baris[] = 'Sisa nyawa talent: ' . (int) $tambahan['nyawa'] . ' dari 3' . (!empty($tambahan['ditangguhkan']) ? ' (akun DITANGGUHKAN)' : '');
        }
        $baris[] = 'Customer sudah bayar. Alihkan ke talent lain dari admin.';
    } elseif ($jenis === 'refund') {
        $baris[] = 'Alasan: ' . tg_e((string) ($tambahan['alasan'] ?? '-'));
        if (isset($tambahan['nyawa']) && $tambahan['nyawa'] !== null) {
            $baris[] = 'Sisa nyawa talent: ' . (int) $tambahan['nyawa'] . ' dari 3';
        }
        $baris[] = 'Dicatat oleh ' . tg_e((string) ($tambahan['oleh'] ?? '-')) . '. Uang customer dikembalikan.';
    } elseif ($jenis === 'booking_ditolak' || $jenis === 'booking_kedaluwarsa') {
        if (!empty($o['jadwal_mulai'])) {
            $baris[] = 'Jadwal: ' . tg_e(date('j M H:i', strtotime((string) $o['jadwal_mulai'])));
        }
        $baris[] = 'Alasan: ' . tg_e((string) ($tambahan['alasan'] ?? '-'));
        $baris[] = 'Uang customer otomatis masuk ke Dompet Saldo. Tidak perlu transfer.';
    } elseif ($jenis === 'saldo') {
$baris[] = 'Saldo customer sudah ditahan. Tekan Potong saldo di admin.';
} elseif ($jenis === 'dialihkan') {
        $baris[] = 'Dari ' . tg_e((string) ($tambahan['dari'] ?? '-')) . ' (order #' . (int) ($tambahan['order_lama'] ?? 0) . ')';
    }
    $baris[] = rtrim((string) (defined('APP_URL') ? APP_URL : ''), '/') . '/admin/order.php';
    return implode("\n", $baris);
}

/** Kabari admin soal satu order. Tidak pernah melempar galat. */
function tg_kabari_order(PDO $pdo, string $jenis, int $orderId, array $tambahan = []): bool
{
    try {
        if (!tg_aktif($pdo)) {
            return false;
        }
        $o = tg_data_order($pdo, $orderId);
        if (!$o) {
            return false;
        }
        return tg_kirim($pdo, tg_teks_order($jenis, $o, $tambahan));
    } catch (Throwable $e) {
        error_log('[telegram] ' . $e->getMessage());
        return false;
    }
}
