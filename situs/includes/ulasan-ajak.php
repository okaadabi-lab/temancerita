<?php
/**
 * TemanCerita - Ajakan menilai setelah sesi selesai.
 *
 * Kenapa ini ada: per 11 Nov 2026 situs cuma punya 25 ulasan dari 14 talent,
 * padahal ordernya sudah ratusan. Bukan karena customer tidak puas, tapi
 * karena tidak ada yang pernah mengajak mereka menilai. Rating bintang di
 * beranda ikut menentukan talent mana yang dipesan, jadi ulasan yang sedikit
 * merugikan talent yang bagus.
 *
 * Dikirim tepat saat talent menandai sesinya selesai, selagi pengalamannya
 * masih hangat.
 *
 * Dua jalur, karena satu jalur tidak menjangkau semua orang:
 *
 *   email  - otomatis, untuk customer yang punya alamat sungguhan.
 *   WA     - tombol di admin > Order, untuk pemesan tamu yang alamat
 *            emailnya cuma penampung (@tamu.temanceritaa.com) dan untuk
 *            siapa pun yang emailnya gagal terkirim.
 *
 * Pengiriman dijaga sekali per order oleh update_order_status(): UPDATE-nya
 * bersyarat status masih 'pending', jadi menandai selesai dua kali tidak
 * mengirim email dua kali. Tidak perlu kolom penanda baru di database.
 */

require_once __DIR__ . '/mailer.php';

/** Alamat penampung pemesan tamu, bukan email sungguhan. */
const ULASAN_DOMAIN_TAMU = '@tamu.temanceritaa.com';

function ulasan_email_asli(?string $email): bool
{
    $e = strtolower(trim((string) $email));
    return $e !== '' && !str_ends_with($e, ULASAN_DOMAIN_TAMU) && str_contains($e, '@');
}

function ulasan_nama_depan(?string $nama): string
{
    $n = trim((string) $nama);
    return $n === '' ? 'kamu' : explode(' ', $n)[0];
}

/**
 * Isi ajakan menilai. Dipisah supaya bisa diuji tanpa mengirim apa pun.
 * @return array{nama: string, judul: string, html: string, teks: string}
 */
function ulasan_isi_ajakan(array $order): array
{
    $nama = trim((string) ($order['customer_name'] ?? ''));
    $panggil = ulasan_nama_depan($nama);
    $talent = trim((string) ($order['talent_name'] ?? '')) ?: 'talent kami';
    $situs = defined('APP_URL') ? rtrim((string) APP_URL, '/') : 'https://temanceritaa.com';
    $link = $situs . '/dashboard-customer.php#riwayat';
    $judul = 'Gimana sesimu bareng ' . $talent . '?';

    $teks = "Halo $panggil,\n\n"
        . "Sesi kamu bareng $talent barusan selesai. Gimana rasanya?\n\n"
        . "Kalau sempat, tinggalkan bintang dan sedikit cerita di sini:\n$link\n\n"
        . "Butuh satu menit saja. Ulasanmu dibaca calon customer lain waktu memilih "
        . "talent, dan buat $talent sendiri itu sangat berarti.\n\n"
        . "Kalau sesinya kurang enak, kami tetap mau tahu. Balas email ini saja, "
        . "yang baca tim kami langsung.\n\n"
        . "Terima kasih,\nTim TemanCerita";

    $html = '<div style="font-family:Arial,sans-serif;font-size:15px;line-height:1.65;color:#1F2A44;max-width:560px">'
        . '<p>Halo ' . htmlspecialchars($panggil, ENT_QUOTES) . ',</p>'
        . '<p>Sesi kamu bareng <b>' . htmlspecialchars($talent, ENT_QUOTES) . '</b> barusan selesai. Gimana rasanya?</p>'
        . '<p style="margin:22px 0"><a href="' . htmlspecialchars($link, ENT_QUOTES) . '" style="background:#0F2D8A;color:#fff;text-decoration:none;padding:12px 22px;border-radius:999px;font-weight:bold">Kasih bintang &amp; cerita</a></p>'
        . '<p>Butuh satu menit saja. Ulasanmu dibaca calon customer lain waktu memilih talent, '
        . 'dan buat ' . htmlspecialchars($talent, ENT_QUOTES) . ' sendiri itu sangat berarti.</p>'
        . '<p>Kalau sesinya kurang enak, kami tetap mau tahu. Balas email ini saja, yang baca tim kami langsung.</p>'
        . '<p>Terima kasih,<br>Tim TemanCerita</p></div>';

    return ['nama' => $nama, 'judul' => $judul, 'html' => $html, 'teks' => $teks];
}

/**
 * Mengirim ajakan menilai lewat email.
 *
 * @return array{ok: bool, lewat?: string, error?: string}
 *         lewat = 'tamu'  alamatnya penampung, bukan email sungguhan
 *         lewat = 'mati'  pengirim email tidak tersedia
 */
function ulasan_kirim_ajakan(PDO $pdo, array $order): array
{
    $email = (string) ($order['customer_email'] ?? '');
    if (!ulasan_email_asli($email)) {
        return ['ok' => false, 'lewat' => 'tamu'];
    }
    if (!function_exists('smtp_send')) {
        return ['ok' => false, 'lewat' => 'mati'];
    }
    $isi = ulasan_isi_ajakan($order);
    $h = smtp_send($pdo, $email, $isi['nama'], $isi['judul'], $isi['html'], $isi['teks'], 'ulasan');
    return ['ok' => !empty($h['ok']), 'error' => (string) ($h['error'] ?? '')];
}

/** Data order + customer + talent yang dibutuhkan isi ajakannya. */
function ulasan_data_order(PDO $pdo, int $orderId): ?array
{
    $st = $pdo->prepare(
        'SELECT o.id, c.name AS customer_name, c.email AS customer_email, c.phone AS customer_phone,
                t.name AS talent_name
           FROM orders o
           JOIN customers c ON c.id = o.customer_id
           JOIN talents t ON t.id = o.talent_id
          WHERE o.id = ?'
    );
    $st->execute([$orderId]);
    $r = $st->fetch();
    return $r ?: null;
}

/**
 * Pesan WhatsApp ajakan menilai, untuk tombol di admin > Order.
 * Dipakai buat pemesan tamu yang tidak punya email sungguhan.
 */
function ulasan_pesan_wa(array $order): string
{
    $panggil = ulasan_nama_depan((string) ($order['customer_name'] ?? ''));
    $talent = trim((string) ($order['talent_name'] ?? '')) ?: 'talent kami';
    $situs = defined('APP_URL') ? rtrim((string) APP_URL, '/') : 'https://temanceritaa.com';

    return 'Halo ' . $panggil . ', ini admin TemanCerita. Sesi kamu bareng ' . $talent
        . ' barusan selesai, gimana rasanya? Kalau sempat, kasih bintang dan sedikit cerita di '
        . $situs . ' ya, butuh satu menit saja. Ulasanmu dibaca calon customer lain waktu memilih talent. '
        . 'Kalau ada yang kurang enak, bilang ke aku langsung juga boleh.';
}
