<?php
/**
 * Link bayar dari admin (5 Des 2026).
 *
 * Banyak customer langganan memesan lalu langsung chat admin dan bayar lewat
 * transfer. Dari admin > Order, tombol "Kirim link bayar" membuka WhatsApp ke
 * customer dengan template berisi link halaman pesanannya, supaya dia bayar
 * lewat QRIS dan mengunggah bukti sendiri.
 *
 * Pemesan tamu tidak punya akun. Biasanya halaman pesanan hanya terbuka di
 * browser yang dipakai memesan. Link dari admin karena itu membawa token:
 * HMAC dari nomor order dan nomor customer dengan kunci rahasia di server.
 * Token itu hanya membuka order itu saja, hanya untuk pemesan tamu, dan
 * tidak bisa ditebak dari nomor order. Customer yang punya akun tetap harus
 * masuk dulu seperti biasa.
 *
 * Kuncinya disimpan di includes/.kunci-link-bayar (folder includes ditutup
 * .htaccess) dan dibuat sendiri saat pertama dipakai.
 */

function link_bayar_kunci(): string
{
    static $kunci = null;
    if ($kunci !== null) {
        return $kunci;
    }
    $berkas = __DIR__ . '/.kunci-link-bayar';
    $isi = is_file($berkas) ? trim((string) @file_get_contents($berkas)) : '';
    if (strlen($isi) < 32) {
        $isi = bin2hex(random_bytes(32));
        @file_put_contents($berkas, $isi, LOCK_EX);
        @chmod($berkas, 0600);
    }
    return $kunci = $isi;
}

function link_bayar_token(int $orderId, int $customerId): string
{
    return substr(hash_hmac('sha256', 'bayar:' . $orderId . ':' . $customerId, link_bayar_kunci()), 0, 24);
}

/** Alamat halaman pesanan. Untuk pemesan tamu ditambah token. */
function link_bayar_url(array $o): string
{
    $url = 'https://temanceritaa.com/pesanan-dibuat.php?id=' . (int) $o['id'];
    if ((int) ($o['customer_tamu'] ?? 0) === 1) {
        $url .= '&t=' . link_bayar_token((int) $o['id'], (int) $o['customer_id']);
    }
    return $url . '#bayar';
}

/**
 * Memeriksa token dari alamat. Mengembalikan nomor customer kalau cocok,
 * hanya untuk pemesan tamu dan order yang masih ada.
 */
function link_bayar_cek(PDO $pdo, int $orderId, string $token): ?int
{
    if ($orderId <= 0 || preg_match('/^[a-f0-9]{24}$/', $token) !== 1) {
        return null;
    }
    $st = $pdo->prepare('SELECT o.customer_id, c.tamu FROM orders o JOIN customers c ON c.id = o.customer_id WHERE o.id = ? LIMIT 1');
    $st->execute([$orderId]);
    $baris = $st->fetch(PDO::FETCH_ASSOC);
    if (!$baris || (int) $baris['tamu'] !== 1) {
        return null;
    }
    $cid = (int) $baris['customer_id'];
    return hash_equals(link_bayar_token($orderId, $cid), $token) ? $cid : null;
}

/** Template pesan WhatsApp dari admin ke customer. */
function link_bayar_pesan(array $o): string
{
    $nama = explode(' ', trim((string) ($o['customer_name'] ?? '')))[0] ?: 'kak';
    $talent = (string) ($o['talent_name'] ?? 'talent');
    $layanan = function_exists('order_service_label') ? order_service_label($o, false) : 'Sesi';
    $harga = format_rupiah((int) ($o['total_price'] ?? 0));
    $tamu = (int) ($o['customer_tamu'] ?? 0) === 1;

    return 'Halo ' . $nama . '! Pesananmu #' . (int) $o['id'] . ' (' . $layanan . ' dengan ' . $talent . ', ' . $harga . ") sudah tercatat 🙌\n\n"
        . ($tamu
            ? "Biar langsung diproses, bayar lewat QRIS di link ini lalu unggah bukti bayarnya di halaman yang sama:\n"
            : "Biar langsung diproses, masuk ke akunmu lalu buka link ini. Bayar lewat QRIS atau pakai Dompet Saldo:\n")
        . link_bayar_url($o) . "\n\n"
        . 'Begitu buktinya masuk, pesananmu langsung kami teruskan ke ' . $talent . '.'
        . ($tamu ? "\n\nMau lebih praktis? Buat akun gratis di temanceritaa.com, lalu pakai Dompet Saldo. Isi Rp100.000 dapat bonus 5%, pesan berikutnya tinggal klik tanpa transfer." : '');
}
