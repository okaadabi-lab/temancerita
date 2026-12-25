<?php
/**
 * TemanCerita - Order & Rating
 *
 * Order merepresentasikan pemesanan sesi (layanan + durasi + harga berdasarkan
 * rate talent saat itu). Tidak ada pemrosesan pembayaran di sini -- transaksi
 * uang tetap dilakukan lewat admin (WhatsApp), order hanya mencatat kesepakatan
 * supaya rating bisa diverifikasi berasal dari sesi yang benar-benar terjadi.
 */

require_once __DIR__ . '/services.php';
require_once __DIR__ . '/tarif.php';
require_once __DIR__ . '/level.php';
require_once __DIR__ . '/level-customer.php';
require_once __DIR__ . '/offline.php';

/**
 * @param string $serviceType 'online' | 'offline'
 * @param string $serviceCode kode dari TC_LAYANAN untuk order online (chat, voice_call, ...)
 * @return array{success: bool, errors: string[], order_id: ?int}
 */
function create_order(PDO $pdo, int $customerId, int $talentId, int $durationMinutes, string $serviceType = 'online', string $serviceCode = 'chat', bool $booking = false): array
{
    $serviceType = $serviceType === 'offline' ? 'offline' : 'online';

    if ($serviceType === 'offline') {
        $serviceCode = 'offline';
    } else {
        $serviceCode = strtolower(trim($serviceCode));
        if (!service_valid($serviceCode)) {
            return ['success' => false, 'errors' => ['Jenis layanan tidak dikenal.'], 'order_id' => null];
        }
    }

    $allowedDurations = service_durations($serviceCode);
    if (!in_array($durationMinutes, $allowedDurations, true)) {
        return ['success' => false, 'errors' => ['Durasi tidak valid untuk layanan ini.'], 'order_id' => null];
    }

    /* arsip_pada IS NULL: talent yang sudah diarsipkan tidak bisa dipesan lagi
       walaupun tautan lamanya masih beredar. ktp_status ikut diambil karena
       rental pacar mensyaratkan KTP terverifikasi (includes/offline.php). */
    $stmt = $pdo->prepare('SELECT rate_per_hour, offline_available, offline_verified, offline_rate_per_hour, services, ktp_status FROM talents WHERE id = ? AND is_approved = 1 AND is_active = 1 AND arsip_pada IS NULL');
    $stmt->execute([$talentId]);
    $talent = $stmt->fetch();

    if (!$talent) {
        return ['success' => false, 'errors' => ['Talent tidak ditemukan atau sedang tidak aktif.'], 'order_id' => null];
    }

    /* Lapor & blokir (10 Des 2026): pasangan yang saling memblokir tidak
       bisa membuat order baru, dari aplikasi maupun website. */
    require_once __DIR__ . '/laporan.php';
    if (blokir_akun_ada($pdo, $customerId, $talentId)) {
        return ['success' => false, 'errors' => ['Kamu tidak bisa memesan talent ini.'], 'order_id' => null];
    }

    if ($serviceType === 'offline') {
        if (!offline_aktif($talent)) {
            return ['success' => false, 'errors' => ['Talent ini sedang tidak membuka rental pacar.'], 'order_id' => null];
        }
    } elseif (!in_array($serviceCode, talent_services($talent), true)) {
        return ['success' => false, 'errors' => ['Talent ini tidak membuka layanan ' . service_label($serviceCode, false) . '. Pilih layanan lain yang tersedia di profilnya.'], 'order_id' => null];
    }

    /* Tarif yang dipakai untuk order ini, dalam satuan layanannya sendiri.
       Layanan online memakai tarif khusus per layanan kalau talent sudah
       mengaturnya di dashboard, kalau belum ikut tarif per jam di profilnya
       dengan angka yang persis sama seperti sebelum fitur tarif per layanan
       ada. Offline punya tarif sendiri dan satuannya selalu per jam. */
    $tarifSatuan = $serviceType === 'offline'
        ? (int) $talent['offline_rate_per_hour']
        : tarif_berlaku(tarif_talent($pdo, $talentId), (int) $talent['rate_per_hour'], $serviceCode);

    if ($tarifSatuan <= 0) {
        return ['success' => false, 'errors' => ['Tarif talent belum diatur untuk layanan ini.'], 'order_id' => null];
    }

    /* Kolom rate_per_hour di baris order tetap disimpan per jam supaya riwayat
       lama dan baru setara waktu dibandingkan. Harga yang ditagih dihitung
       langsung dari satuan layanan, jadi layanan harian tidak kena pembulatan
       dua kali. */
    $rate = tarif_ke_per_jam($tarifSatuan, $serviceCode);
    /* Harga asli dari tarif talent. Potongan level customer diambil dari bagian
       TemanCerita, jadi bagian talent tetap dihitung dari harga asli. */
    $hargaAsli = tarif_total($tarifSatuan, $serviceCode, $durationMinutes);
    $diskon = lvc_diskon_untuk_order($pdo, $customerId);
    $total = lvc_harga_setelah_diskon($hargaAsli, $diskon);

    /* Kalau customer ini sudah punya order yang belum dibayar untuk talent dan
       layanan yang sama, jangan bikin baris baru. Tombol Pesan yang ditekan
       berkali-kali dulu bisa membuat belasan order kosong dalam semenit. */
    /* Booking terjadwal (includes/booking.php) selalu baris baru, karena jam
       mulainya bisa berbeda; order biasa yang menunggu bayar tidak dipakai
       ulang untuk booking, dan sebaliknya. */
    $ada = $pdo->prepare(
        "SELECT id FROM orders
          WHERE customer_id = ? AND talent_id = ? AND service_type = ? AND service_code = ? AND duration_minutes = ?
            AND status = 'awaiting_payment'" . (order_ada_kolom_jadwal($pdo) ? ' AND jadwal_mulai IS NULL' : '') . "
          ORDER BY id DESC LIMIT 1"
    );
    $ada->execute([$customerId, $talentId, $serviceType, $serviceCode, $durationMinutes]);
    $lama = $booking ? false : $ada->fetchColumn();
    if ($lama !== false) {
        return ['success' => true, 'errors' => [], 'order_id' => (int) $lama, 'dipakai_ulang' => true];
    }

    /* Persentase bagian talent dibekukan di baris order ini, dan dibekukan lagi
       saat admin mengonfirmasi pembayaran supaya yang berlaku adalah level
       talent pada saat uangnya benar-benar masuk. */
    $persen = level_persen_untuk_order($pdo, $talentId);

    $stmt = $pdo->prepare(
        'INSERT INTO orders (customer_id, talent_id, duration_minutes, rate_per_hour, total_price, harga_asli, diskon_persen, talent_persen, status, service_type, service_code)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([$customerId, $talentId, $durationMinutes, $rate, $total, $hargaAsli, $diskon, $persen, 'awaiting_payment', $serviceType, $serviceCode]);

    return ['success' => true, 'errors' => [], 'order_id' => (int) $pdo->lastInsertId(), 'dipakai_ulang' => false];
}

/** Kolom booking terjadwal sudah ada di tabel orders? (tanpa membuatnya) */
function order_ada_kolom_jadwal(PDO $pdo): bool
{
    static $ada = null;
    if ($ada === true) {
        return true;
    }
    try {
        $pdo->query('SELECT jadwal_mulai FROM orders LIMIT 0');
        return $ada = true;
    } catch (Throwable $e) {
        return false;
    }
}

/** Label layanan sebuah baris order (kompatibel dengan order lama tanpa service_code). */
function order_service_label(array $order, bool $withIcon = true): string
{
    if (($order['service_type'] ?? 'online') === 'offline') {
        return service_label('offline', $withIcon);
    }
    return service_label((string) ($order['service_code'] ?? 'chat'), $withIcon);
}

/** Order milik seorang customer, terbaru dulu, lengkap dengan info talent & status rating. */
function get_customer_orders(PDO $pdo, int $customerId): array
{
    $stmt = $pdo->prepare(
        'SELECT o.*, t.name AS talent_name, t.photo_path AS talent_photo,
                r.id AS rating_id, r.rating AS rating_value
         FROM orders o
         JOIN talents t ON t.id = o.talent_id
         LEFT JOIN ratings r ON r.order_id = o.id
         WHERE o.customer_id = ?
         ORDER BY o.created_at DESC'
    );
    $stmt->execute([$customerId]);
    return $stmt->fetchAll();
}

/** Order masuk untuk seorang talent, terbaru dulu, lengkap dengan info customer. */
function get_talent_orders(PDO $pdo, int $talentId): array
{
    $stmt = $pdo->prepare(
        'SELECT o.*, c.name AS customer_name, c.phone AS customer_phone,
                r.rating AS rating_value, r.comment AS rating_comment
         FROM orders o
         JOIN customers c ON c.id = o.customer_id
         LEFT JOIN ratings r ON r.order_id = o.id
         WHERE o.talent_id = ? AND o.status IN (\'pending\', \'completed\', \'cancelled\')
         ORDER BY o.created_at DESC'
    );
    $stmt->execute([$talentId]);
    return $stmt->fetchAll();
}

/** Label status order yang ramah dibaca. */
function order_status_label(string $status): string
{
    return [
        'awaiting_payment' => 'Menunggu pembayaran',
        'pending'          => 'Sudah dibayar, menunggu sesi',
        'completed'        => 'Selesai',
        'cancelled'        => 'Dibatalkan',
        'expired'          => 'Tidak dibayar',
    ][$status] ?? $status;
}

/**
 * Admin mengonfirmasi pembayaran. Baru setelah ini talent melihat ordernya.
 * Boleh dari status belum dibayar maupun yang sudah kedaluwarsa, untuk
 * customer yang bayarnya telat.
 *
 * @return array{success: bool, errors: string[]}
 */
function order_tandai_dibayar(PDO $pdo, int $orderId): array
{
    $stmt = $pdo->prepare('SELECT * FROM orders WHERE id = ?');
    $stmt->execute([$orderId]);
    $order = $stmt->fetch();
    if (!$order) {
        return ['success' => false, 'errors' => ['Order tidak ditemukan.']];
    }
    if (!in_array($order['status'], ['awaiting_payment', 'expired'], true)) {
        return ['success' => false, 'errors' => ['Order #' . $orderId . ' sudah berstatus ' . order_status_label((string) $order['status']) . '.']];
    }

    /* Booking terjadwal yang sudah dilepas (tidak dibayar 30 menit) hanya
       boleh dihidupkan lagi kalau slotnya belum diambil orang lain. */
    if (!empty($order['jadwal_mulai']) && $order['status'] === 'expired') {
        require_once __DIR__ . '/booking.php';
        if (booking_bentrok($pdo, (int) $order['talent_id'], strtotime((string) $order['jadwal_mulai']), strtotime((string) $order['jadwal_selesai']), $orderId)) {
            return ['success' => false, 'errors' => ['Slot booking #' . $orderId . ' sudah diambil customer lain. Kembalikan uangnya lewat Dompet Saldo (koreksi) atau minta customer memilih jam lain.']];
        }
    }

    $persen = level_persen_untuk_order($pdo, (int) $order['talent_id']);
    /* Bersyarat status lama: dua jalur bayar yang bersamaan (misalnya saldo
       dan QRIS Midtrans) hanya bisa menandai lunas sekali. Jalur yang kalah
       mendapat gagal, dan uang QRIS-nya diamankan ke saldo customer. */
    $up = $pdo->prepare("UPDATE orders SET status = 'pending', paid_at = NOW(), talent_persen = ? WHERE id = ? AND status IN ('awaiting_payment', 'expired')");
    $up->execute([$persen, $orderId]);
    if ($up->rowCount() !== 1) {
        return ['success' => false, 'errors' => ['Order #' . $orderId . ' baru saja dibayar lewat cara lain.']];
    }

    /* Booking terjadwal: buka jendela konfirmasi 1 jam untuk talent. Notifikasi
       "Booking baru" dikirim dari sana, jadi notifikasi order biasa dilewati. */
    if (!empty($order['jadwal_mulai'])) {
        require_once __DIR__ . '/booking.php';
        booking_setelah_dibayar($pdo, $orderId);
        try {
            require_once __DIR__ . '/meta-pixel.php';
            pixel_purchase($pdo, $orderId);
        } catch (Throwable $e) {
            error_log('[order] pixel gagal: ' . $e->getMessage());
        }
        order_kabari_telegram($pdo, 'dibayar', $orderId);
        return ['success' => true, 'errors' => []];
    }

    /* Inilah saat order jadi nyata buat talent, jadi ini juga saat yang tepat
       membunyikan HP-nya. Sebelum pembayaran dikonfirmasi, order belum tentu
       jadi, dan memberitahu terlalu dini malah bikin talent kecewa. */
    try {
        require_once __DIR__ . '/push.php';
        $namaCust = '';
        $cari = $pdo->prepare('SELECT name FROM customers WHERE id = ? LIMIT 1');
        $cari->execute([(int) $order['customer_id']]);
        $namaCust = (string) $cari->fetchColumn();
        push_order_dibayar($pdo, $order, $namaCust);
    } catch (Throwable $e) {
        error_log('[order] notifikasi gagal: ' . $e->getMessage());
    }

    /* Saat yang sama juga saat Purchase boleh dikirim ke Meta. Order yang baru
       dibuat belum tentu dibayar, jadi mengirimnya lebih awal akan membuat
       Meta mengejar orang yang suka menekan tombol Pesan tapi tidak pernah
       transfer.

       Kalau iklan belum dipasang, fungsinya langsung pulang tanpa melakukan
       apa pun. */
    try {
        require_once __DIR__ . '/meta-pixel.php';
        pixel_purchase($pdo, $orderId);
    } catch (Throwable $e) {
        error_log('[order] pixel gagal: ' . $e->getMessage());
    }

    /* Kabar ke grup admin di Telegram: talent mana yang baru dapat order. */
    order_kabari_telegram($pdo, 'dibayar', $orderId);

    return ['success' => true, 'errors' => []];
}

/** Notifikasi Telegram yang tidak pernah boleh mengganggu alur order. */
function order_kabari_telegram(PDO $pdo, string $jenis, int $orderId, array $tambahan = []): void
{
    try {
        require_once __DIR__ . '/telegram.php';
        tg_kabari_order($pdo, $jenis, $orderId, $tambahan);
    } catch (Throwable $e) {
        error_log('[order] telegram gagal: ' . $e->getMessage());
    }
}

/**
 * Admin menandai order tidak jadi dibayar. Tidak dihitung sebagai pembatalan
 * talent, jadi tidak mempengaruhi level siapa pun.
 *
 * @return array{success: bool, errors: string[]}
 */
function order_tandai_tidak_dibayar(PDO $pdo, int $orderId): array
{
    $stmt = $pdo->prepare("UPDATE orders SET status = 'expired' WHERE id = ? AND status = 'awaiting_payment'");
    $stmt->execute([$orderId]);
    if ($stmt->rowCount() !== 1) {
        return ['success' => false, 'errors' => ['Order ini sudah bukan berstatus menunggu pembayaran.']];
    }

    return ['success' => true, 'errors' => []];
}

/** Order yang tidak dibayar lebih dari sekian jam ditutup otomatis. */
function order_kedaluwarsa_otomatis(PDO $pdo, int $jam = 24): int
{
    /* Sejak 13 Nov 2026: order yang sudah mengunggah bukti bayar QRIS tidak
       ikut ditutup. Orangnya sudah bayar; menutup ordernya cuma karena admin
       belum sempat mengecek akan terasa seperti uangnya hilang.
       Kalau kolom bukti_bayar belum ada (migrasi belum dijalankan), dipakai
       aturan lama supaya penutupan otomatis tidak ikut mati. */
    try {
        /* 30 Nov 2026: order yang customernya memilih bayar pakai saldo juga
   tidak ditutup. Saldonya sudah ditahan; tinggal admin memotongnya.
   Kalau kolom dompet belum ada, dipakai aturan sebelumnya. */
try {
    $stmt = $pdo->prepare("UPDATE orders SET status = 'expired' WHERE status = 'awaiting_payment' AND bukti_bayar IS NULL AND bayar_saldo_pada IS NULL AND created_at < DATE_SUB(NOW(), INTERVAL ? HOUR)");
    $stmt->execute([max(1, $jam)]);
    return $stmt->rowCount();
} catch (Throwable $eSaldo) {
}
$stmt = $pdo->prepare("UPDATE orders SET status = 'expired' WHERE status = 'awaiting_payment' AND bukti_bayar IS NULL AND created_at < DATE_SUB(NOW(), INTERVAL ? HOUR)");
        $stmt->execute([max(1, $jam)]);
        return $stmt->rowCount();
    } catch (Throwable $e) {
        try {
            $stmt = $pdo->prepare("UPDATE orders SET status = 'expired' WHERE status = 'awaiting_payment' AND created_at < DATE_SUB(NOW(), INTERVAL ? HOUR)");
            $stmt->execute([max(1, $jam)]);
            return $stmt->rowCount();
        } catch (Throwable $e2) {
            return 0;
        }
    }
}

/** Isi pesan WhatsApp ke admin untuk membayar sebuah order. Dipakai saat pesan dan saat customer mau melanjutkan. */
function order_pesan_wa(array $order, string $talentName, string $customerName): string
{
    $labelLayanan = ($order['service_type'] ?? 'online') === 'offline'
        ? 'Rental Pacar Offline (ketemuan di tempat umum)'
        : service_label((string) ($order['service_code'] ?? 'chat'), false);

    return "Halo TemanCerita!\n\n"
        . "Saya ingin memesan sesi berikut:\n"
        . "Layanan: " . $labelLayanan . "\n"
        . "Kode Order: #" . (int) $order['id'] . "\n"
        . "Talent: " . $talentName . "\n"
        . "Durasi: " . durasi_label((int) $order['duration_minutes'], (string) ($order['service_code'] ?? 'chat')) . "\n"
        . ((int) ($order['diskon_persen'] ?? 0) > 0
            ? "Harga: " . format_rupiah((int) ($order['harga_asli'] ?? $order['total_price'])) . "\n"
              . "Potongan level " . (int) $order['diskon_persen'] . "%: -" . format_rupiah((int) ($order['harga_asli'] ?? $order['total_price']) - (int) $order['total_price']) . "\n"
            : '')
        . "Total: " . format_rupiah((int) $order['total_price']) . "\n\n"
        . "Nama saya: " . $customerName . "\n"
        . "Mohon bantu proses pemesanan ini. Terima kasih!";
}

/**
 * Talent menandai order miliknya sendiri sebagai selesai/batal.
 * @return array{success: bool, errors: string[]}
 */
function update_order_status(PDO $pdo, int $orderId, int $talentId, string $newStatus): array
{
    if (!in_array($newStatus, ['completed', 'cancelled'], true)) {
        return ['success' => false, 'errors' => ['Status tidak valid.']];
    }

    $stmt = $pdo->prepare('SELECT * FROM orders WHERE id = ? AND talent_id = ?');
    $stmt->execute([$orderId, $talentId]);
    $order = $stmt->fetch();

    if (!$order) {
        return ['success' => false, 'errors' => ['Order tidak ditemukan.']];
    }
    if ($order['status'] !== 'pending') {
        return ['success' => false, 'errors' => ['Order ini sudah tidak berstatus pending.']];
    }

    /* Booking terjadwal: yang belum dijawab ditolak lewat booking_jawab()
       (uang customer ke saldo, nyawa talent utuh), dan tidak bisa ditandai
       selesai sebelum jam mulainya. */
    if (!empty($order['jadwal_mulai'])) {
        require_once __DIR__ . '/booking.php';
        if (($order['booking_status'] ?? '') === 'menunggu') {
            if ($newStatus === 'completed') {
                return ['success' => false, 'errors' => ['Terima booking ini dulu sebelum menandainya selesai.']];
            }
            $j = booking_jawab($pdo, $orderId, $talentId, 'tolak', 'Talent membatalkan sebelum menerima.');
            return $j['ok'] ? ['success' => true, 'errors' => [], 'ajakan' => null, 'nyawa' => null] : ['success' => false, 'errors' => [$j['error']]];
        }
        if ($newStatus === 'completed' && strtotime((string) $order['jadwal_mulai']) > time()) {
            return ['success' => false, 'errors' => ['Booking ini belum dimulai. Tandai selesai setelah sesinya berjalan.']];
        }
    }

    /* Syarat status masih 'pending' ditaruh di UPDATE, bukan cuma di
       pemeriksaan di atas. Dengan begitu menandai selesai dua kali hanya
       mengubah baris sekali, dan ajakan menilai di bawah tidak mungkin
       terkirim dua kali ke orang yang sama. Tanpa ini perlu kolom penanda
       baru di database. */
    if ($newStatus === 'completed') {
        /* Potongan platform dikunci saat sesi selesai (13 Nov 2026).
           Biasanya persennya sudah dibekukan waktu admin mengonfirmasi
           pembayaran; yang di sini menutup order lama yang kolomnya masih
           kosong, supaya tidak ada satu pun order selesai yang saldonya
           dihitung dari angka cadangan. Persen yang sudah ada tidak diubah. */
        $persenKunci = $order['talent_persen'] !== null && $order['talent_persen'] !== ''
            ? (int) $order['talent_persen']
            : level_persen_untuk_order($pdo, $talentId);
        $stmt = $pdo->prepare("UPDATE orders SET status = ?, completed_at = CURRENT_TIMESTAMP, talent_persen = ? WHERE id = ? AND status = 'pending'");
        $stmt->execute([$newStatus, $persenKunci, $orderId]);
    } else {
        $stmt = $pdo->prepare("UPDATE orders SET status = ? WHERE id = ? AND status = 'pending'");
        $stmt->execute([$newStatus, $orderId]);
    }
    if ($stmt->rowCount() !== 1) {
        return ['success' => false, 'errors' => ['Order ini sudah tidak berstatus pending.']];
    }

    $ajakan = null;
    $nyawa = null;
    if ($newStatus === 'completed') {
        $ajakan = orders_ajak_menilai($pdo, $orderId);
        order_kabari_telegram($pdo, 'selesai', $orderId);
    } else {
        /* Order berstatus pending berarti customer SUDAH bayar, jadi ini
           pembatalan yang merugikan customer. Tiga hal terjadi: barisnya
           ditandai dibatalkan talent supaya admin tahu harus mengalihkannya,
           talent kehilangan satu nyawa, dan grup admin dikabari.
           Semuanya dibungkus supaya database yang belum dimigrasi tidak
           membuat pembatalannya sendiri gagal. */
        try {
            $pdo->prepare("UPDATE orders SET dibatalkan_oleh = 'talent', dibatalkan_pada = ? WHERE id = ?")
                ->execute([date('Y-m-d H:i:s'), $orderId]);
        } catch (Throwable $e) {
            error_log('[order] kolom pembatalan belum ada: ' . $e->getMessage());
        }
        try {
            require_once __DIR__ . '/nyawa.php';
            $nyawa = nyawa_kurangi($pdo, $talentId, $orderId);
        } catch (Throwable $e) {
            error_log('[order] nyawa gagal: ' . $e->getMessage());
        }
        order_kabari_telegram($pdo, 'batal', $orderId, is_array($nyawa) ? ['nyawa' => $nyawa['nyawa'], 'ditangguhkan' => $nyawa['ditangguhkan']] : []);
    }

    return ['success' => true, 'errors' => [], 'ajakan' => $ajakan, 'nyawa' => $nyawa];
}

/**
 * Order yang dibatalkan talent padahal sudah dibayar, dan belum dialihkan.
 * Inilah daftar kerja admin: customernya sudah keluar uang dan menunggu.
 */
function order_perlu_dialihkan(array $o): bool
{
    return ($o['status'] ?? '') === 'cancelled'
        && in_array((string) ($o['dibatalkan_oleh'] ?? ''), ['talent', 'admin'], true)
        && empty($o['dialihkan_ke'])
        /* Customer yang memilih uangnya kembali tidak perlu dialihkan lagi. */
        && empty($o['refund_pada']);
}

/**
 * Talent pengganti yang bisa menerima order ini: disetujui, sedang online,
 * tidak diarsipkan, bukan talent yang membatalkan, dan membuka layanannya.
 *
 * @return array<int, array{id:int, name:string}>
 */
function order_kandidat_alih(PDO $pdo, array $order): array
{
    $st = $pdo->prepare(
        'SELECT id, name, services, offline_available, offline_verified, offline_rate_per_hour, ktp_status
           FROM talents
          WHERE is_approved = 1 AND is_active = 1 AND arsip_pada IS NULL AND akun_uji = 0 AND id <> ?
          ORDER BY name'
    );
    $st->execute([(int) $order['talent_id']]);
    $hasil = [];
    $offline = ($order['service_type'] ?? 'online') === 'offline';
    $kode = (string) ($order['service_code'] ?? 'chat');
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $t) {
        if ($offline ? !offline_aktif($t) : !in_array($kode, talent_services($t), true)) {
            continue;
        }
        $hasil[] = ['id' => (int) $t['id'], 'name' => (string) $t['name']];
    }
    return $hasil;
}

/**
 * Ganti talent: admin memindahkan order yang SUDAH DIBAYAR dan masih
 * menunggu sesi ke talent lain, karena talent pertamanya berhalangan.
 * Dipakai saat talent mengabari admin (atau tidak merespons) tanpa menekan
 * Batalkan sendiri.
 *
 * $kurangiNyawa menentukan apakah ini dihitung kesalahan talent:
 *   true   sama seperti dia membatalkan sendiri, nyawanya berkurang 1.
 *   false  halangan yang bisa dimaklumi (sakit, darurat). Nyawa utuh dan
 *          tidak dihitung sebagai pembatalan di syarat level.
 *
 * Talent pengganti diperiksa DULU sebelum apa pun diubah, supaya salah pilih
 * tidak meninggalkan order dalam keadaan batal tanpa pengganti.
 *
 * @return array{success:bool, errors:string[], order_id:?int, nyawa:?array}
 */
function order_ganti_talent(PDO $pdo, int $orderId, int $talentBaruId, string $oleh = 'admin', bool $kurangiNyawa = true): array
{
    $st = $pdo->prepare('SELECT * FROM orders WHERE id = ?');
    $st->execute([$orderId]);
    $o = $st->fetch(PDO::FETCH_ASSOC);
    if (!$o) {
        return ['success' => false, 'errors' => ['Order tidak ditemukan.'], 'order_id' => null, 'nyawa' => null];
    }
    if ($o['status'] !== 'pending') {
        return ['success' => false, 'errors' => ['Ganti talent hanya untuk order yang sudah dibayar dan belum selesai. Order #' . $orderId . ' berstatus ' . order_status_label((string) $o['status']) . '.'], 'order_id' => null, 'nyawa' => null];
    }
    $boleh = false;
    foreach (order_kandidat_alih($pdo, $o) as $k) {
        if ($k['id'] === $talentBaruId) {
            $boleh = true;
            break;
        }
    }
    if (!$boleh) {
        return ['success' => false, 'errors' => ['Talent pengganti itu sedang tidak online atau tidak membuka layanan ini.'], 'order_id' => null, 'nyawa' => null];
    }

    $talentLama = (int) $o['talent_id'];
    try {
        $up = $pdo->prepare("UPDATE orders SET status = 'cancelled', dibatalkan_oleh = ?, dibatalkan_pada = ? WHERE id = ? AND status = 'pending'");
        $up->execute([$kurangiNyawa ? 'talent' : 'admin', date('Y-m-d H:i:s'), $orderId]);
    } catch (Throwable $e) {
        return ['success' => false, 'errors' => ['Fitur ganti talent belum aktif di database.'], 'order_id' => null, 'nyawa' => null];
    }
    if ($up->rowCount() !== 1) {
        return ['success' => false, 'errors' => ['Order ini baru saja berubah status. Muat ulang halamannya.'], 'order_id' => null, 'nyawa' => null];
    }

    $nyawa = null;
    if ($kurangiNyawa) {
        try {
            require_once __DIR__ . '/nyawa.php';
            $nyawa = nyawa_kurangi($pdo, $talentLama, $orderId);
        } catch (Throwable $e) {
            error_log('[order] nyawa gagal: ' . $e->getMessage());
        }
    }

    $h = order_alihkan($pdo, $orderId, $talentBaruId, $oleh);
    return ['success' => $h['success'], 'errors' => $h['errors'], 'order_id' => $h['order_id'], 'nyawa' => $nyawa];
}

/**
 * Admin mengalihkan order yang dibatalkan talent ke talent lain.
 *
 * Yang dibuat adalah order BARU untuk talent pengganti, dan order lama tetap
 * berstatus dibatalkan. Kalau baris lamanya yang dipindahkan, catatan
 * pembatalan talent pertama ikut hilang, padahal itu dipakai syarat level
 * dan riwayat nyawanya.
 *
 * Harga yang dibayar customer tidak berubah, karena uangnya sudah masuk.
 * Bagian talent dihitung dari level talent pengganti.
 *
 * @return array{success:bool, errors:string[], order_id:?int}
 */
function order_alihkan(PDO $pdo, int $orderId, int $talentBaruId, string $oleh = 'admin'): array
{
    $st = $pdo->prepare('SELECT * FROM orders WHERE id = ?');
    $st->execute([$orderId]);
    $o = $st->fetch(PDO::FETCH_ASSOC);
    if (!$o) {
        return ['success' => false, 'errors' => ['Order tidak ditemukan.'], 'order_id' => null];
    }
    if (!order_perlu_dialihkan($o)) {
        return ['success' => false, 'errors' => ['Order #' . $orderId . ' bukan order yang talentnya berhalangan, atau sudah dialihkan.'], 'order_id' => null];
    }
    $boleh = false;
    foreach (order_kandidat_alih($pdo, $o) as $k) {
        if ($k['id'] === $talentBaruId) {
            $boleh = true;
            break;
        }
    }
    if (!$boleh) {
        return ['success' => false, 'errors' => ['Talent pengganti itu sedang tidak online atau tidak membuka layanan ini.'], 'order_id' => null];
    }

    $persen = level_persen_untuk_order($pdo, $talentBaruId);
    $sekarang = date('Y-m-d H:i:s');
    $mulaiSendiri = !$pdo->inTransaction();
    if ($mulaiSendiri) {
        $pdo->beginTransaction();
    }
    try {
        /* Kunci dulu baris lamanya. Syarat dialihkan_ke IS NULL di UPDATE
           membuat dua admin yang menekan bersamaan hanya menghasilkan satu
           order pengganti. Angka 0 dipakai sebagai penanda sementara. */
        $kunci = $pdo->prepare("UPDATE orders SET dialihkan_ke = 0 WHERE id = ? AND status = 'cancelled' AND dialihkan_ke IS NULL");
        $kunci->execute([$orderId]);
        if ($kunci->rowCount() !== 1) {
            throw new RuntimeException('Order ini baru saja dialihkan admin lain.');
        }
        $pdo->prepare(
            'INSERT INTO orders (customer_id, talent_id, duration_minutes, rate_per_hour, total_price, harga_asli, diskon_persen, talent_persen, status, service_type, service_code, paid_at, dialihkan_dari)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            (int) $o['customer_id'], $talentBaruId, (int) $o['duration_minutes'], (int) $o['rate_per_hour'],
            (int) $o['total_price'], $o['harga_asli'] !== null ? (int) $o['harga_asli'] : null, (int) ($o['diskon_persen'] ?? 0),
            $persen, 'pending', (string) $o['service_type'], (string) $o['service_code'], $o['paid_at'] ?: $sekarang, $orderId,
        ]);
        $baru = (int) $pdo->lastInsertId();
        $pdo->prepare('UPDATE orders SET dialihkan_ke = ? WHERE id = ?')->execute([$baru, $orderId]);
        if ($mulaiSendiri) {
            $pdo->commit();
        }
    } catch (Throwable $e) {
        if ($mulaiSendiri && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['success' => false, 'errors' => [$e instanceof RuntimeException ? $e->getMessage() : 'Pengalihan gagal disimpan. Coba lagi.'], 'order_id' => null];
    }

    /* Tip/perpanjang untuk talent lama (12 Des 2026) kembali ke saldo customer. */
    try {
        if (is_file(__DIR__ . '/tambahan.php')) {
            require_once __DIR__ . '/tambahan.php';
            tambahan_kembalikan($pdo, $orderId, 'pengalihan');
        }
    } catch (Throwable $e) {
        error_log('[order] tambahan gagal dikembalikan: ' . $e->getMessage());
    }

    /* Talent pengganti dikabari seperti order yang baru dibayar. */
    try {
        require_once __DIR__ . '/push.php';
        $cari = $pdo->prepare('SELECT name FROM customers WHERE id = ? LIMIT 1');
        $cari->execute([(int) $o['customer_id']]);
        $o2 = $o;
        $o2['id'] = $baru;
        $o2['talent_id'] = $talentBaruId;
        push_order_dibayar($pdo, $o2, (string) $cari->fetchColumn());
    } catch (Throwable $e) {
        error_log('[order] notifikasi alih gagal: ' . $e->getMessage());
    }
    $nama = $pdo->prepare('SELECT name FROM talents WHERE id = ?');
    $nama->execute([(int) $o['talent_id']]);
    order_kabari_telegram($pdo, 'dialihkan', $baru, ['dari' => (string) $nama->fetchColumn(), 'order_lama' => $orderId]);

    return ['success' => true, 'errors' => [], 'order_id' => $baru];
}

/**
 * Mengirim ajakan menilai begitu sesi ditandai selesai.
 *
 * Gagal kirim tidak boleh menggagalkan penandaan selesai: uangnya talent
 * tergantung status ini, jadi email yang bermasalah tidak boleh menahan
 * sesuatu yang jauh lebih penting. Semua galat ditelan di sini dan cukup
 * dicatat; hasilnya dikembalikan supaya pemanggil bisa memberi tahu kalau
 * perlu dikabari lewat WhatsApp.
 *
 * @return array{ok: bool, lewat?: string, error?: string}|null
 */
function orders_ajak_menilai(PDO $pdo, int $orderId): ?array
{
    try {
        require_once __DIR__ . '/ulasan-ajak.php';
        $data = ulasan_data_order($pdo, $orderId);
        if (!$data) {
            return null;
        }
        return ulasan_kirim_ajakan($pdo, $data);
    } catch (Throwable $e) {
        error_log('[ulasan-ajak] order ' . $orderId . ': ' . $e->getMessage());
        return ['ok' => false, 'error' => $e->getMessage()];
    }
}

/**
 * Customer memberi rating untuk order miliknya yang sudah selesai.
 * Satu order hanya boleh punya satu rating (dijaga di sini + UNIQUE KEY di DB).
 *
 * @return array{success: bool, errors: string[]}
 */
function submit_rating(PDO $pdo, int $orderId, int $customerId, int $rating, ?string $comment): array
{
    if (!validate_rating_value($rating)) {
        return ['success' => false, 'errors' => ['Rating harus antara 1 sampai 5.']];
    }

    $stmt = $pdo->prepare('SELECT * FROM orders WHERE id = ? AND customer_id = ?');
    $stmt->execute([$orderId, $customerId]);
    $order = $stmt->fetch();

    if (!$order) {
        return ['success' => false, 'errors' => ['Order tidak ditemukan.']];
    }
    if ($order['status'] !== 'completed') {
        return ['success' => false, 'errors' => ['Order ini belum selesai, belum bisa diberi rating.']];
    }

    $stmt = $pdo->prepare('SELECT id FROM ratings WHERE order_id = ?');
    $stmt->execute([$orderId]);
    if ($stmt->fetch()) {
        return ['success' => false, 'errors' => ['Order ini sudah pernah diberi rating.']];
    }

    $comment = $comment !== null ? sanitize_text($comment) : null;
    if ($comment === '') {
        $comment = null;
    }

    $stmt = $pdo->prepare(
        'INSERT INTO ratings (order_id, customer_id, talent_id, rating, comment) VALUES (?, ?, ?, ?, ?)'
    );
    try {
        $stmt->execute([$orderId, $customerId, $order['talent_id'], $rating, $comment]);
    } catch (PDOException $e) {
        // UNIQUE KEY uq_ratings_order menjaga kondisi balapan (race condition):
        // dua request submit_rating() untuk order yang sama nyaris bersamaan.
        return ['success' => false, 'errors' => ['Order ini sudah pernah diberi rating.']];
    }

    return ['success' => true, 'errors' => []];
}

/** @return array{average: float, count: int} */
function get_talent_rating_stats(PDO $pdo, int $talentId): array
{
    $stmt = $pdo->prepare('SELECT AVG(rating) AS avg_rating, COUNT(*) AS total FROM ratings WHERE talent_id = ?');
    $stmt->execute([$talentId]);
    $row = $stmt->fetch();

    return [
        'average' => $row && $row['avg_rating'] !== null ? round((float) $row['avg_rating'], 1) : 0.0,
        'count' => $row ? (int) $row['total'] : 0,
    ];
}

/**
 * Label di kartu dan profil talent (25 Des 2026, keputusan oka):
 * "27 sesi selesai (3 ulasan)". Jumlah order dan jumlah ulasan sengaja
 * ditulis terpisah, jangan pernah menulis jumlah order sebagai ulasan.
 */
function label_sesi_ulasan(int $selesai, int $ulasan): string
{
    if ($selesai > 0) {
        return number_format($selesai, 0, ',', '.') . ' sesi selesai'
            . ($ulasan > 0 ? ' (' . number_format($ulasan, 0, ',', '.') . ' ulasan)' : '');
    }
    return $ulasan > 0 ? number_format($ulasan, 0, ',', '.') . ' ulasan' : 'Talent baru';
}

/** Ambil rating stats untuk banyak talent sekaligus (hindari N+1 query di listing). */
function get_rating_stats_bulk(PDO $pdo, array $talentIds): array
{
    if (!$talentIds) {
        return [];
    }
    $placeholders = implode(',', array_fill(0, count($talentIds), '?'));
    $stmt = $pdo->prepare(
        "SELECT talent_id, AVG(rating) AS avg_rating, COUNT(*) AS total
         FROM ratings WHERE talent_id IN ($placeholders) GROUP BY talent_id"
    );
    $stmt->execute($talentIds);
    $result = [];
    foreach ($stmt->fetchAll() as $row) {
        $result[(int) $row['talent_id']] = [
            'average' => round((float) $row['avg_rating'], 1),
            'count' => (int) $row['total'],
        ];
    }
    return $result;
}

// ── ORDER YANG BELUM DIBAYAR ─────────────────────────────────
//
// Order baru berstatus awaiting_payment. Sampai 19 Okt 2026 talent tidak
// melihatnya sama sekali, dan itu menciptakan lubang yang nyata: ada order
// masuk, customer sudah chat admin, tapi talentnya merasa tidak pernah
// dipesan. Yang terlihat olehnya cuma sepi.
//
// Sekarang dia melihatnya, tapi tanpa nama dan nomor customer. Dia tahu ada
// yang memesan dan tahu belum boleh mulai, sementara jalur pembayaran tetap
// satu pintu lewat admin.

/**
 * Order yang menunggu pembayaran untuk seorang talent.
 *
 * Identitas customer sengaja tidak ikut. Selama uangnya belum masuk, tidak ada
 * alasan talent perlu tahu siapa orangnya, dan menahannya menutup celah
 * janjian di luar platform.
 */
function get_talent_orders_menunggu(PDO $pdo, int $talentId): array
{
    $stmt = $pdo->prepare(
        "SELECT id, talent_id, duration_minutes, total_price, harga_asli, diskon_persen, talent_persen,
                status, service_type, service_code, created_at
           FROM orders
          WHERE talent_id = ? AND status = 'awaiting_payment'
          ORDER BY created_at DESC"
    );
    $stmt->execute([$talentId]);

    return $stmt->fetchAll();
}

/** Sisa jam sebelum order yang belum dibayar hangus otomatis. Nol berarti lewat. */
function order_sisa_jam(array $order, int $batasJam = 24): int
{
    $dibuat = strtotime((string) ($order['created_at'] ?? ''));
    if ($dibuat === false) {
        return 0;
    }

    return max(0, (int) ceil(($dibuat + $batasJam * 3600 - time()) / 3600));
}

/**
 * Order yang sudah lewat beberapa jam tapi belum ditandai lunas.
 *
 * Dipakai spanduk peringatan di panel admin. Yang dihitung hanya yang belum
 * hangus, karena yang sudah hangus tidak bisa ditindak lagi.
 */
function order_menggantung(PDO $pdo, int $jamMinimal = 2, int $batasJam = 24): array
{
    /* Batas waktunya dihitung di PHP, bukan dengan DATE_SUB milik MySQL.
       Query jadi portabel, bisa diuji di luar server, dan maksudnya tetap
       sama persis. */
    $sebelum = date('Y-m-d H:i:s', time() - max(0, $jamMinimal) * 3600);
    $sesudah = date('Y-m-d H:i:s', time() - max(1, $batasJam) * 3600);

    try {
        $stmt = $pdo->prepare(
            "SELECT o.id, o.created_at, o.total_price, o.service_type, o.service_code, o.duration_minutes,
                    t.name AS talent_name, c.name AS customer_name, c.phone AS customer_phone
               FROM orders o
               JOIN talents t ON t.id = o.talent_id
               JOIN customers c ON c.id = o.customer_id
              WHERE o.status = 'awaiting_payment'
                AND o.created_at < ?
                AND o.created_at > ?
              ORDER BY o.created_at ASC"
        );
        $stmt->execute([$sebelum, $sesudah]);

        return $stmt->fetchAll();
    } catch (Throwable $e) {
        return [];
    }
}

/**
 * Mengingatkan customer yang pesanannya belum dibayar, sekali saja per order.
 *
 * Dipanggil dari cron yang sudah ada. Yang diingatkan hanya yang punya alamat
 * email sungguhan; pemesan tamu tanpa email dilewati begitu saja, dan kolom
 * ingat_pada tetap diisi supaya tidak diperiksa ulang tiap lima menit.
 *
 * @return array{dikirim: int, dilewati: int}
 */
function order_ingatkan_customer(PDO $pdo, int $jamSetelah = 3, int $batasJam = 24, int $maks = 10): array
{
    $hasil = ['dikirim' => 0, 'dilewati' => 0];

    $sebelum = date('Y-m-d H:i:s', time() - max(1, $jamSetelah) * 3600);
    $sesudah = date('Y-m-d H:i:s', time() - max(2, $batasJam) * 3600);

    /* Order yang sudah mengunggah bukti QRIS tidak diingatkan bayar lagi
       (13 Nov 2026). Kalau kolom bukti_bayar belum ada karena migrasinya
       belum dijalankan, dicoba lagi tanpa syarat itu supaya pengingat untuk
       order lain tidak ikut berhenti. */
    $daftar = null;
    foreach (['AND o.bukti_bayar IS NULL AND o.bayar_saldo_pada IS NULL', 'AND o.bukti_bayar IS NULL', ''] as $syaratBukti) {
        try {
            $stmt = $pdo->prepare(
                "SELECT o.id, o.total_price, o.duration_minutes, o.service_type, o.service_code, o.created_at,
                        c.name AS customer_name, c.email AS customer_email, c.tamu AS customer_tamu,
                        t.name AS talent_name
                   FROM orders o
                   JOIN customers c ON c.id = o.customer_id
                   JOIN talents t ON t.id = o.talent_id
                  WHERE o.status = 'awaiting_payment'
                    AND o.ingat_pada IS NULL
                    {$syaratBukti}
                    AND o.created_at < ?
                    AND o.created_at > ?
                  ORDER BY o.created_at ASC
                  LIMIT ?"
            );
            $stmt->bindValue(1, $sebelum);
            $stmt->bindValue(2, $sesudah);
            $stmt->bindValue(3, max(1, $maks), PDO::PARAM_INT);
            $stmt->execute();
            $daftar = $stmt->fetchAll();
            break;
        } catch (Throwable $e) {
            continue;
        }
    }
    if ($daftar === null) {
        /* Kolom ingat_pada juga belum ada berarti migrasi lama belum
           dijalankan. Didiamkan supaya cron email yang sudah jalan tidak ikut mati. */
        return $hasil;
    }

    $tandai = $pdo->prepare('UPDATE orders SET ingat_pada = NOW() WHERE id = ?');

    foreach ($daftar as $o) {
        $email = trim((string) ($o['customer_email'] ?? ''));
        $tanpaEmail = $email === '' || str_ends_with($email, '@tamu.temanceritaa.com');

        if ($tanpaEmail || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $tandai->execute([(int) $o['id']]);
            $hasil['dilewati']++;
            continue;
        }

        $sisa = order_sisa_jam($o, $batasJam);
        $nama = explode(' ', trim((string) $o['customer_name']))[0] ?: 'kak';
        $judul = 'Pesanan #' . (int) $o['id'] . ' menunggu pembayaran';
        $layanan = order_service_label($o, false);
        $durasi = durasi_label((int) $o['duration_minutes'], (string) ($o['service_code'] ?? 'chat'));
        $total = format_rupiah((int) $o['total_price']);
        $wa = 'https://wa.me/' . ORDER_WHATSAPP;

        $teks = "Halo $nama,\n\n"
            . "Pesananmu di TemanCerita belum kami terima pembayarannya.\n\n"
            . 'Kode order: #' . (int) $o['id'] . "\n"
            . 'Talent: ' . $o['talent_name'] . "\n"
            . 'Layanan: ' . $layanan . ', ' . $durasi . "\n"
            . 'Total: ' . $total . "\n\n"
            . ($sisa > 0
                ? 'Pesanan ini otomatis ditutup kalau belum dibayar dalam ' . $sisa . " jam lagi.\n\n"
                : "Pesanan ini sudah hampir ditutup otomatis.\n\n")
            . "Lanjutkan lewat WhatsApp customer service: $wa\n\n"
            . "Kalau kamu sudah membayar, abaikan email ini. Admin kami sedang memeriksanya.\n\n"
            . "Salam,\nTemanCerita";

        $html = '<p>Halo ' . e($nama) . ',</p>'
            . '<p>Pesananmu di TemanCerita belum kami terima pembayarannya.</p>'
            . '<table cellpadding="6" style="border-collapse:collapse;font-size:14px">'
            . '<tr><td style="color:#6B7280">Kode order</td><td><b>#' . (int) $o['id'] . '</b></td></tr>'
            . '<tr><td style="color:#6B7280">Talent</td><td><b>' . e((string) $o['talent_name']) . '</b></td></tr>'
            . '<tr><td style="color:#6B7280">Layanan</td><td>' . e($layanan) . ', ' . e($durasi) . '</td></tr>'
            . '<tr><td style="color:#6B7280">Total</td><td><b>' . e($total) . '</b></td></tr>'
            . '</table>'
            . '<p>' . ($sisa > 0
                ? 'Pesanan ini otomatis ditutup kalau belum dibayar dalam <b>' . $sisa . ' jam</b> lagi.'
                : 'Pesanan ini sudah hampir ditutup otomatis.') . '</p>'
            . '<p><a href="' . e($wa) . '" style="display:inline-block;background:#1848CC;color:#fff;text-decoration:none;padding:12px 18px;border-radius:10px;font-weight:600">Lanjutkan lewat WhatsApp</a></p>'
            . '<p style="color:#6B7280;font-size:13px">Kalau kamu sudah membayar, abaikan email ini. Admin kami sedang memeriksanya.</p>';

        $kirim = smtp_send($pdo, $email, (string) $o['customer_name'], $judul, $html, $teks, 'order-ingat');
        $tandai->execute([(int) $o['id']]);

        if (($kirim['ok'] ?? false) === true) {
            $hasil['dikirim']++;
        } else {
            $hasil['dilewati']++;
        }
    }

    return $hasil;
}
