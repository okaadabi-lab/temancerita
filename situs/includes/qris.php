<?php
/**
 * Pembayaran QRIS statis.
 *
 * Alurnya sengaja sederhana karena tidak ada payment gateway di belakangnya:
 *
 *   1. Customer memesan, ordernya tercatat "menunggu pembayaran".
 *   2. Di halaman pesanan tampil gambar QRIS dan nominal persis yang harus
 *      dibayar. Customer scan dari aplikasi bank atau e-wallet mana pun.
 *   3. Customer mengunggah tangkapan layar bukti bayarnya. Berkasnya masuk
 *      ke folder berkas-bukti yang ditutup .htaccess, nama acak, dan hanya
 *      bisa dilihat admin lewat admin/lihat-bukti.php.
 *   4. Admin mendapat email, mencocokkan dengan mutasi, lalu menekan
 *      "Sudah dibayar" seperti biasa. Baru saat itu talent melihat ordernya.
 *
 * Yang dijaga di sini:
 *   - Bukti hanya bisa diunggah untuk order milik sesi yang sedang membuka
 *     halaman (customer masuk atau tamu dari browser yang sama), dan hanya
 *     selama ordernya masih menunggu pembayaran.
 *   - Order yang sudah ada buktinya TIDAK ditutup otomatis setelah 24 jam
 *     dan tidak dikirimi pengingat. Orang yang sudah bayar tidak boleh
 *     diperlakukan seperti yang cuma tanya-tanya. (Lihat includes/orders.php.)
 *   - Gambar QRIS-nya sendiri hanya disajikan ke orang yang punya order,
 *     lewat qris-gambar.php, bukan dari alamat yang bisa ditebak.
 *
 * Pengaturannya di admin > Lainnya > Pembayaran QRIS: sakelar, nama merchant
 * yang muncul di aplikasi bank, NMID, dan gambar QRIS-nya.
 */

require_once __DIR__ . '/mailer.php';

const QRIS_DIR = __DIR__ . '/../berkas-qris';
const BUKTI_DIR = __DIR__ . '/../berkas-bukti';
const BUKTI_MAX_BYTES = 5 * 1024 * 1024; // tangkapan layar HP bisa 3-4 MB

/** Sakelar: QRIS menyala kalau diaktifkan DAN gambarnya ada di server. */
function qris_aktif(PDO $pdo): bool
{
    if ((string) app_setting($pdo, 'qris_aktif', '0') !== '1') {
        return false;
    }
    return qris_jalur_gambar($pdo) !== null;
}

/** Jalur berkas QRIS di server, atau null kalau belum ada. basename() supaya nama di pengaturan tidak bisa menunjuk ke luar folder. */
function qris_jalur_gambar(PDO $pdo): ?string
{
    $nama = basename((string) app_setting($pdo, 'qris_berkas', ''));
    if ($nama === '' || $nama === '.' || $nama === '..') {
        return null;
    }
    $p = rtrim(QRIS_DIR, '/') . '/' . $nama;
    return is_file($p) ? $p : null;
}

/** Nama merchant seperti yang akan dibaca customer di aplikasi banknya. */
function qris_merchant(PDO $pdo): string
{
    return trim((string) app_setting($pdo, 'qris_merchant', ''));
}

function qris_nmid(PDO $pdo): string
{
    return trim((string) app_setting($pdo, 'qris_nmid', ''));
}

/**
 * Admin mengganti gambar QRIS. Tipe diperiksa dari isi berkas, bukan dari
 * nama atau kata browser. Gambar lama dihapus supaya folder tidak menumpuk.
 *
 * @return array{ok:bool, berkas:?string, error:?string}
 */
function qris_simpan_gambar(string $kolom, ?string $berkasLama = null): array
{
    return qris_terima_gambar($kolom, QRIS_DIR, 2 * 1024 * 1024, $berkasLama);
}

/**
 * Customer mengunggah bukti bayar. Sama ketatnya dengan KTP: 5 MB, harus
 * gambar sungguhan (JPG/PNG/WEBP), nama acak 32 karakter.
 *
 * @return array{ok:bool, berkas:?string, error:?string}
 */
function bukti_simpan_unggahan(string $kolom): array
{
    return qris_terima_gambar($kolom, BUKTI_DIR, BUKTI_MAX_BYTES, null);
}

/** Inti penerimaan gambar yang dipakai dua fungsi di atas. */
function qris_terima_gambar(string $kolom, string $folder, int $maksBytes, ?string $berkasLama): array
{
    if (empty($_FILES[$kolom]) || (int) $_FILES[$kolom]['error'] === UPLOAD_ERR_NO_FILE) {
        return ['ok' => false, 'berkas' => null, 'error' => 'Belum ada berkas yang dipilih.'];
    }
    $f = $_FILES[$kolom];
    if ((int) $f['error'] !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'berkas' => null, 'error' => 'Unggahan gagal, coba ulangi. (kode ' . (int) $f['error'] . ')'];
    }
    if ((int) $f['size'] > $maksBytes) {
        return ['ok' => false, 'berkas' => null, 'error' => 'Ukuran berkas maksimal ' . (int) round($maksBytes / 1048576) . ' MB. Kecilkan dulu gambarnya.'];
    }
    $info = @getimagesize((string) $f['tmp_name']);
    if ($info === false) {
        return ['ok' => false, 'berkas' => null, 'error' => 'Berkasnya bukan gambar yang bisa dibaca. Kirim tangkapan layar JPG atau PNG.'];
    }
    $boleh = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];
    if (!isset($boleh[$info[2]])) {
        return ['ok' => false, 'berkas' => null, 'error' => 'Format harus JPG, PNG, atau WEBP.'];
    }
    if (!is_dir($folder)) {
        @mkdir($folder, 0700, true);
    }
    $nama = bin2hex(random_bytes(16)) . '.' . $boleh[$info[2]];
    $tujuan = rtrim($folder, '/') . '/' . $nama;
    if (!move_uploaded_file((string) $f['tmp_name'], $tujuan)) {
        return ['ok' => false, 'berkas' => null, 'error' => 'Gagal menyimpan berkas di server.'];
    }
    @chmod($tujuan, 0600);
    if ($berkasLama) {
        $lama = rtrim($folder, '/') . '/' . basename($berkasLama);
        if (is_file($lama)) {
            @unlink($lama);
        }
    }
    return ['ok' => true, 'berkas' => $nama, 'error' => null];
}

/** Jalur bukti bayar di server, atau null. */
function bukti_jalur(?string $berkas): ?string
{
    if (!$berkas) {
        return null;
    }
    $p = rtrim(BUKTI_DIR, '/') . '/' . basename($berkas);
    return is_file($p) ? $p : null;
}

/**
 * Mencatat bukti ke baris order. Hanya berhasil kalau ordernya milik
 * customer ini DAN masih menunggu pembayaran, diperiksa di satu UPDATE
 * supaya tidak ada celah antara "cek dulu" dan "simpan".
 *
 * Mengunggah ulang diperbolehkan (salah kirim gambar itu wajar); berkas
 * lama dihapus supaya admin hanya melihat yang terakhir.
 *
 * @return array{ok:bool, error:?string}
 */
function bukti_catat(PDO $pdo, int $orderId, int $customerId, string $berkas): array
{
    $st = $pdo->prepare('SELECT bukti_bayar FROM orders WHERE id = ? AND customer_id = ? LIMIT 1');
    $st->execute([$orderId, $customerId]);
    $lama = $st->fetchColumn();
    if ($lama === false) {
        return ['ok' => false, 'error' => 'Pesanan tidak ditemukan.'];
    }

    $up = $pdo->prepare("UPDATE orders SET bukti_bayar = ?, bukti_diunggah = CURRENT_TIMESTAMP
                          WHERE id = ? AND customer_id = ? AND status = 'awaiting_payment'");
    $up->execute([$berkas, $orderId, $customerId]);
    if ($up->rowCount() !== 1) {
        $p = bukti_jalur($berkas);
        if ($p) {
            @unlink($p);
        }
        return ['ok' => false, 'error' => 'Pesanan ini sudah tidak menunggu pembayaran, buktinya tidak diperlukan lagi.'];
    }

    if ($lama) {
        $p = bukti_jalur((string) $lama);
        if ($p) {
            @unlink($p);
        }
    }
    return ['ok' => true, 'error' => null];
}

/** Judul dan isi email ke admin begitu bukti masuk. Dipisah supaya bisa diuji tanpa kirim. */
function bukti_isi_email_admin(array $order, string $namaCustomer, string $namaTalent): array
{
    $id = (int) ($order['id'] ?? 0);
    $total = format_rupiah((int) ($order['total_price'] ?? 0));
    $judul = 'Bukti bayar QRIS masuk: order #' . $id . ' ' . $total;
    $tautan = rtrim(APP_URL, '/') . '/admin/order.php?saring=belum&cari=' . $id;

    $teks = "Ada bukti pembayaran QRIS yang baru diunggah.\n\n"
        . "Order     : #{$id}\n"
        . "Customer  : {$namaCustomer}\n"
        . "Talent    : {$namaTalent}\n"
        . "Nominal   : {$total}\n\n"
        . "Cocokkan dengan mutasi, lalu tekan Sudah dibayar di admin:\n{$tautan}\n\n"
        . "Talent belum melihat ordernya sampai kamu menekan tombol itu.";

    $html = '<div style="font-family:DM Sans,Segoe UI,Arial,sans-serif;max-width:520px;margin:0 auto;color:#1F2A44">'
        . '<p style="font-size:15px">Ada bukti pembayaran QRIS yang baru diunggah.</p>'
        . '<table style="border-collapse:collapse;font-size:14px;margin:10px 0 18px">'
        . '<tr><td style="padding:4px 14px 4px 0;color:#6B7280">Order</td><td><b>#' . $id . '</b></td></tr>'
        . '<tr><td style="padding:4px 14px 4px 0;color:#6B7280">Customer</td><td>' . e($namaCustomer) . '</td></tr>'
        . '<tr><td style="padding:4px 14px 4px 0;color:#6B7280">Talent</td><td>' . e($namaTalent) . '</td></tr>'
        . '<tr><td style="padding:4px 14px 4px 0;color:#6B7280">Nominal</td><td><b>' . e($total) . '</b></td></tr>'
        . '</table>'
        . '<p><a href="' . e($tautan) . '" style="display:inline-block;background:#0F2D8A;color:#fff;text-decoration:none;padding:11px 20px;border-radius:999px;font-weight:700">Buka order di admin</a></p>'
        . '<p style="font-size:13px;color:#6B7280">Cocokkan dengan mutasi dulu, lalu tekan <b>Sudah dibayar</b>. Talent belum melihat ordernya sampai tombol itu ditekan.</p>'
        . '</div>';

    return ['judul' => $judul, 'html' => $html, 'teks' => $teks];
}

/**
 * Kirim kabar ke admin. Alamatnya dari pengaturan jalur email utama (alamat
 * pengirim mailbox Hostinger), cadangannya EMAIL_PUBLIK. Galat apa pun
 * ditangkap: email yang gagal tidak boleh membatalkan unggahan bukti.
 */
function bukti_kabari_admin(PDO $pdo, int $orderId): bool
{
    try {
        $st = $pdo->prepare('SELECT o.*, c.name AS customer_name, t.name AS talent_name
                               FROM orders o JOIN customers c ON c.id = o.customer_id JOIN talents t ON t.id = o.talent_id
                              WHERE o.id = ? LIMIT 1');
        $st->execute([$orderId]);
        $o = $st->fetch(PDO::FETCH_ASSOC);
        if (!$o) {
            return false;
        }
        $tujuan = trim((string) app_setting($pdo, MAIL_AWALAN_UTAMA . 'user', ''));
        if ($tujuan === '' || !filter_var($tujuan, FILTER_VALIDATE_EMAIL)) {
            $tujuan = defined('EMAIL_PUBLIK') ? (string) EMAIL_PUBLIK : '';
        }
        if ($tujuan === '') {
            return false;
        }
        $isi = bukti_isi_email_admin($o, (string) $o['customer_name'], (string) $o['talent_name']);
        $h = smtp_send($pdo, $tujuan, 'Admin TemanCerita', $isi['judul'], $isi['html'], $isi['teks'], 'bukti-qris');
        return (bool) ($h['ok'] ?? false);
    } catch (Throwable $e) {
        error_log('[qris] kabar admin gagal: ' . $e->getMessage());
        return false;
    }
}

/** Pesan WhatsApp ke admin setelah bukti diunggah, sebagai jalur susulan. */
function bukti_pesan_wa(array $order, string $namaTalent, string $namaCustomer): string
{
    return 'Halo admin TemanCerita, saya ' . trim($namaCustomer) . ' sudah bayar lewat QRIS untuk order #' . (int) ($order['id'] ?? 0)
        . ' (' . $namaTalent . ', ' . format_rupiah((int) ($order['total_price'] ?? 0)) . '). Buktinya sudah saya unggah di website, mohon dicek ya.';
}
