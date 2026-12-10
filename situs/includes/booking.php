<?php
/**
 * TemanCerita - Booking terjadwal (10 Des 2026).
 *
 * Customer memesan sesi untuk jam tertentu, bukan "sekarang". Aturan yang
 * diputuskan pemilik:
 *
 *   1. Customer membayar saat mengajukan booking (alur bayar sama dengan
 *      order biasa: QRIS + bukti, atau saldo).
 *   2. Setelah pembayaran dikonfirmasi, talent punya 1 jam untuk menerima
 *      atau menolak. Batasnya tidak pernah melewati jam mulai booking.
 *   3. Ditolak talent atau tidak dijawab sampai batas: order dibatalkan dan
 *      uangnya masuk ke Dompet Saldo customer (bukan transfer).
 *   4. Customer tidak bisa membatalkan booking yang sudah dibayar.
 *
 * Status booking (kolom booking_status, di samping orders.status):
 *
 *   orders.status       booking_status   Tampil ke pengguna
 *   awaiting_payment    NULL             Menunggu pembayaran
 *   pending             menunggu         Menunggu konfirmasi talent
 *   pending             dikonfirmasi     Dikonfirmasi
 *   cancelled           ditolak          Ditolak talent, uang ke saldo
 *   cancelled           kedaluwarsa      Talent tidak menjawab, uang ke saldo
 *   expired             NULL             Tidak dibayar, slot dilepas
 *   cancelled           (lainnya)        Dibatalkan
 *   completed           dikonfirmasi     Selesai
 *
 * Anti-bentrok: semua pemeriksaan jadwal dilakukan di server dengan jam
 * server, di bawah kunci bernama per talent (GET_LOCK). Dua customer yang
 * menekan Pesan untuk slot yang sama pada detik yang sama diproses
 * bergantian, dan yang kedua ditolak.
 *
 * Slot dianggap terisi oleh:
 *   - booking yang belum dibayar, selama 30 menit sejak dibuat, atau selama
 *     customer sudah mengunggah bukti / memilih bayar pakai saldo (menunggu
 *     admin). Tanpa itu, slot dilepas supaya tidak ditahan orang iseng.
 *   - booking yang sudah dibayar dan menunggu konfirmasi atau dikonfirmasi.
 * Antar booking diberi jeda 10 menit.
 *
 * Kolom dibuat sendiri sekali (booking_siap), sama seperti refund_siap().
 */

require_once __DIR__ . '/orders.php';

const BOOKING_KONFIRMASI_MENIT = 60;
const BOOKING_TAHAN_BAYAR_MENIT = 30;
const BOOKING_MIN_MAJU_MENIT = 120;
const BOOKING_MAKS_HARI = 14;
const BOOKING_JEDA_MENIT = 10;
const BOOKING_LANGKAH_MENIT = 30;
const BOOKING_MAKS_DURASI = 480;
const BOOKING_BUKA_RUANG_MENIT = 10;
const BOOKING_INGAT_MENIT = 15;
/* Layanan yang punya jam mulai yang jelas. Pacar virtual, reminder, dan voice
   note berjalan berhari-hari atau tidak serentak; rental (offline) punya
   alurnya sendiri. */
const BOOKING_LAYANAN = ['chat', 'voice_call', 'video_call', 'sleep_call', 'mabar', 'test_kesetiaan'];

const BOOKING_STATUS_LABEL = [
    'menunggu'     => 'Menunggu konfirmasi talent',
    'dikonfirmasi' => 'Dikonfirmasi',
    'ditolak'      => 'Ditolak talent',
    'kedaluwarsa'  => 'Tidak dijawab talent',
];

function booking_mysql(PDO $pdo): bool
{
    return $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
}

/** Kolom booking di tabel orders ada? Kalau belum, ditambahkan sekali. */
function booking_siap(PDO $pdo): bool
{
    static $siap = null;
    if ($siap !== null) {
        return $siap;
    }
    try {
        $pdo->query('SELECT jadwal_mulai, jadwal_selesai, booking_status, booking_batas, booking_dijawab_pada, booking_alasan, booking_ingat_pada FROM orders LIMIT 0');
        return $siap = true;
    } catch (Throwable $e) {
    }
    try {
        if (booking_mysql($pdo)) {
            $pdo->exec('ALTER TABLE orders
                ADD COLUMN IF NOT EXISTS jadwal_mulai DATETIME NULL,
                ADD COLUMN IF NOT EXISTS jadwal_selesai DATETIME NULL,
                ADD COLUMN IF NOT EXISTS booking_status VARCHAR(12) NULL,
                ADD COLUMN IF NOT EXISTS booking_batas DATETIME NULL,
                ADD COLUMN IF NOT EXISTS booking_dijawab_pada DATETIME NULL,
                ADD COLUMN IF NOT EXISTS booking_alasan VARCHAR(160) NULL,
                ADD COLUMN IF NOT EXISTS booking_ingat_pada DATETIME NULL,
                ADD INDEX IF NOT EXISTS idx_orders_jadwal (talent_id, jadwal_mulai),
                ADD INDEX IF NOT EXISTS idx_orders_booking (booking_status, booking_batas)');
        } else {
            foreach (['jadwal_mulai TEXT', 'jadwal_selesai TEXT', 'booking_status TEXT', 'booking_batas TEXT', 'booking_dijawab_pada TEXT', 'booking_alasan TEXT', 'booking_ingat_pada TEXT'] as $k) {
                try { $pdo->exec('ALTER TABLE orders ADD COLUMN ' . $k); } catch (Throwable $e) { }
            }
        }
        $pdo->query('SELECT jadwal_mulai FROM orders LIMIT 0');
        return $siap = true;
    } catch (Throwable $e) {
        error_log('[booking] kolom gagal ditambahkan: ' . $e->getMessage());
        return $siap = false;
    }
}

function booking_kini(): int
{
    return time();
}

/** "20.00 WIB" (jam server = WIB). */
function booking_jam(int $ts): string
{
    return date('H.i', $ts) . ' WIB';
}

/** Jam ruang ngobrol booking dibuka. */
function booking_ruang_buka(array $o): int
{
    return strtotime((string) $o['jadwal_mulai']) - BOOKING_BUKA_RUANG_MENIT * 60;
}

function booking_waktu(int $ts): string
{
    return date('Y-m-d H:i:s', $ts);
}

/** Order ini booking terjadwal? */
function booking_adalah(array $o): bool
{
    return !empty($o['jadwal_mulai']);
}

/** Layanan + durasi boleh dibooking? */
function booking_layanan_boleh(string $layanan, int $menit): bool
{
    return in_array($layanan, BOOKING_LAYANAN, true) && $menit > 0 && $menit <= BOOKING_MAKS_DURASI;
}

/**
 * Jendela [mulai, selesai] masuk jam aktif talent? Jam aktif yang lewat tengah
 * malam (20:00-02:00) dihitung milik hari mulainya. Talent yang belum mengisi
 * jam aktif dianggap bisa kapan saja.
 */
function booking_dalam_jam_aktif(array $jadwal, int $mulai, int $selesai): bool
{
    if (!$jadwal) {
        return true;
    }
    $hariIni = strtotime(date('Y-m-d 00:00:00', $mulai));
    foreach ([-1, 0] as $geser) {
        $hari = strtotime(($geser < 0 ? '-1 day' : '+0 day'), $hariIni);
        $n = (int) date('N', $hari);
        if (!isset($jadwal[$n])) {
            continue;
        }
        [$jm, $mm] = array_map('intval', explode(':', $jadwal[$n]['mulai']));
        [$js, $ms] = array_map('intval', explode(':', $jadwal[$n]['selesai']));
        $buka = $hari + $jm * 3600 + $mm * 60;
        $tutup = $hari + $js * 3600 + $ms * 60;
        if ($tutup <= $buka) {
            $tutup += 86400;
        }
        if ($mulai >= $buka && $selesai <= $tutup) {
            return true;
        }
    }
    return false;
}

/**
 * Pemeriksaan jadwal yang tidak butuh database: format, kelipatan 30 menit,
 * minimal 2 jam dari sekarang, maksimal 14 hari, dan jam aktif talent.
 *
 * @return array{ok:bool, error:?string, mulai?:int, selesai?:int}
 */
function booking_periksa_waktu(string $jadwal, int $menit, array $jamAktif, ?int $kini = null): array
{
    $kini = $kini ?? booking_kini();
    $jadwal = trim($jadwal);
    $d = DateTime::createFromFormat('!Y-m-d H:i', substr($jadwal, 0, 16));
    if (!$d || $d->format('Y-m-d H:i') !== substr($jadwal, 0, 16)) {
        return ['ok' => false, 'error' => 'Jam booking tidak terbaca. Pilih ulang tanggal dan jamnya.'];
    }
    $mulai = $d->getTimestamp();
    if (((int) $d->format('i')) % BOOKING_LANGKAH_MENIT !== 0) {
        return ['ok' => false, 'error' => 'Jam booking harus tepat di menit 00 atau 30.'];
    }
    if ($mulai < $kini + BOOKING_MIN_MAJU_MENIT * 60) {
        return ['ok' => false, 'error' => 'Booking minimal 2 jam dari sekarang. Untuk ngobrol sekarang, pilih Pesan sekarang.'];
    }
    if ($mulai > $kini + BOOKING_MAKS_HARI * 86400) {
        return ['ok' => false, 'error' => 'Booking paling jauh 14 hari dari sekarang.'];
    }
    $selesai = $mulai + $menit * 60;
    if (!booking_dalam_jam_aktif($jamAktif, $mulai, $selesai)) {
        return ['ok' => false, 'error' => 'Jam itu di luar jam aktif talent. Pilih jam lain.'];
    }
    return ['ok' => true, 'error' => null, 'mulai' => $mulai, 'selesai' => $selesai];
}

/**
 * Kondisi SQL "booking ini masih memegang slotnya" pada saat $kini.
 * Dipakai bersama oleh pemeriksaan bentrok dan daftar slot.
 */
function booking_sql_memegang(): string
{
    return "(
        (o.status = 'awaiting_payment' AND (o.created_at >= :tahan OR o.bukti_bayar IS NOT NULL OR o.bayar_saldo_pada IS NOT NULL))
        OR (o.status = 'pending' AND o.booking_status IN ('menunggu', 'dikonfirmasi'))
    )";
}

/** Booking lain milik talent yang bertabrakan dengan [mulai, selesai] plus jeda. */
function booking_bentrok(PDO $pdo, int $talentId, int $mulai, int $selesai, int $kecuali = 0, ?int $kini = null): ?array
{
    $kini = $kini ?? booking_kini();
    $jeda = BOOKING_JEDA_MENIT * 60;
    $st = $pdo->prepare(
        'SELECT o.id, o.jadwal_mulai, o.jadwal_selesai FROM orders o
          WHERE o.talent_id = :t AND o.id <> :k AND o.jadwal_mulai IS NOT NULL
            AND o.jadwal_mulai < :akhir AND o.jadwal_selesai > :awal
            AND ' . booking_sql_memegang() . '
          LIMIT 1'
    );
    $st->execute([
        ':t' => $talentId, ':k' => $kecuali,
        ':akhir' => booking_waktu($selesai + $jeda), ':awal' => booking_waktu($mulai - $jeda),
        ':tahan' => booking_waktu($kini - BOOKING_TAHAN_BAYAR_MENIT * 60),
    ]);
    $r = $st->fetch(PDO::FETCH_ASSOC);
    return $r ?: null;
}

/**
 * Jam mulai yang masih bisa dipesan pada satu tanggal, untuk layanan dan
 * durasi tertentu. Server yang menghitung supaya aplikasi dan website
 * menampilkan pilihan yang sama dan tidak pernah menawarkan slot terisi.
 *
 * @return string[] daftar 'HH:MM'
 */
function booking_slot_tersedia(PDO $pdo, array $talent, string $tanggal, int $menit, ?int $kini = null): array
{
    $kini = $kini ?? booking_kini();
    if (!booking_siap($pdo) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
        return [];
    }
    $awalHari = strtotime($tanggal . ' 00:00:00');
    if ($awalHari === false) {
        return [];
    }
    $jamAktif = availability_parse($talent['availability'] ?? null);

    $st = $pdo->prepare(
        'SELECT o.jadwal_mulai, o.jadwal_selesai FROM orders o
          WHERE o.talent_id = :t AND o.jadwal_mulai IS NOT NULL
            AND o.jadwal_mulai < :akhir AND o.jadwal_selesai > :awal
            AND ' . booking_sql_memegang()
    );
    $st->execute([
        ':t' => (int) $talent['id'],
        ':akhir' => booking_waktu($awalHari + 86400 + $menit * 60 + BOOKING_JEDA_MENIT * 60),
        ':awal' => booking_waktu($awalHari - BOOKING_JEDA_MENIT * 60),
        ':tahan' => booking_waktu($kini - BOOKING_TAHAN_BAYAR_MENIT * 60),
    ]);
    $terisi = array_map(static fn (array $r): array => [strtotime((string) $r['jadwal_mulai']), strtotime((string) $r['jadwal_selesai'])], $st->fetchAll(PDO::FETCH_ASSOC));

    $hasil = [];
    $jeda = BOOKING_JEDA_MENIT * 60;
    for ($m = $awalHari; $m < $awalHari + 86400; $m += BOOKING_LANGKAH_MENIT * 60) {
        $cek = booking_periksa_waktu(date('Y-m-d H:i', $m), $menit, $jamAktif, $kini);
        if (!$cek['ok']) {
            continue;
        }
        $s = $m + $menit * 60;
        foreach ($terisi as [$a, $b]) {
            if ($a < $s + $jeda && $b > $m - $jeda) {
                continue 2;
            }
        }
        $hasil[] = date('H:i', $m);
    }
    return $hasil;
}

/**
 * Buat booking. Semua pemeriksaan order biasa tetap lewat create_order();
 * fungsi ini menambahkan pemeriksaan jadwal di bawah kunci per talent.
 *
 * @return array{success:bool, errors:string[], order_id:?int}
 */
function booking_buat(PDO $pdo, array $customer, int $talentId, int $menit, string $layanan, string $jadwal): array
{
    $gagal = static fn (string $p): array => ['success' => false, 'errors' => [$p], 'order_id' => null];
    if (!booking_siap($pdo)) {
        return $gagal('Booking terjadwal belum aktif.');
    }
    require_once __DIR__ . '/dompet.php';
    if (!dompet_boleh($customer)) {
        return $gagal('Booking terjadwal hanya untuk akun yang sudah masuk, karena refund-nya masuk ke Dompet Saldo.');
    }
    $layanan = strtolower(trim($layanan));
    if (!booking_layanan_boleh($layanan, $menit)) {
        return $gagal('Layanan ini belum bisa dibooking untuk jam tertentu. Pilih Pesan sekarang.');
    }

    /* Kunci per talent memakai GET_LOCK MySQL, bukan transaksi: create_order()
       bisa memicu CREATE/ALTER TABLE sekali jalan (laporan, level), dan DDL
       di MySQL selalu menutup transaksi yang sedang berjalan. Kunci bernama
       tetap dipegang sampai dilepas, jadi pemeriksaan bentrok dan penyimpanan
       jam booking tidak bisa diselip proses lain. */
    if (!booking_kunci($pdo, $talentId)) {
        return $gagal('Banyak yang sedang memesan talent ini. Coba lagi beberapa detik lagi.');
    }
    try {
        $st = $pdo->prepare('SELECT id, availability FROM talents WHERE id = ?');
        $st->execute([$talentId]);
        $talent = $st->fetch(PDO::FETCH_ASSOC);
        if (!$talent) {
            throw new DomainException('Talent tidak ditemukan atau sedang tidak aktif.');
        }
        $w = booking_periksa_waktu($jadwal, $menit, availability_parse($talent['availability'] ?? null));
        if (!$w['ok']) {
            throw new DomainException((string) $w['error']);
        }
        if (booking_bentrok($pdo, $talentId, $w['mulai'], $w['selesai'])) {
            throw new DomainException('Jam itu baru saja diambil customer lain. Pilih jam lain.');
        }
        $cid = (int) $customer['id'];
        $dobel = $pdo->prepare("SELECT o.id FROM orders o
            WHERE o.customer_id = :c AND o.jadwal_mulai IS NOT NULL AND o.jadwal_mulai < :akhir AND o.jadwal_selesai > :awal
              AND " . booking_sql_memegang() . ' LIMIT 1');
        $dobel->execute([':c' => $cid, ':akhir' => booking_waktu($w['selesai']), ':awal' => booking_waktu($w['mulai']),
            ':tahan' => booking_waktu(booking_kini() - BOOKING_TAHAN_BAYAR_MENIT * 60)]);
        if ($dobel->fetchColumn() !== false) {
            throw new DomainException('Kamu sudah punya booking lain di jam yang sama.');
        }

        $h = create_order($pdo, $cid, $talentId, $menit, 'online', $layanan, true);
        if (empty($h['success'])) {
            throw new DomainException($h['errors'][0] ?? 'Booking gagal dibuat.');
        }
        $id = (int) $h['order_id'];
        try {
            /* created_at ditulis ulang dengan jam PHP (WIB): batas tahan slot
               30 menit dihitung dari kolom ini, dan zona jam sesi MySQL
               belum tentu WIB. */
            $pdo->prepare('UPDATE orders SET jadwal_mulai = ?, jadwal_selesai = ?, created_at = ? WHERE id = ?')
                ->execute([booking_waktu($w['mulai']), booking_waktu($w['selesai']), booking_waktu(booking_kini()), $id]);
        } catch (Throwable $e) {
            /* Jangan tinggalkan order "sekarang" yang tidak diminta customer. */
            $pdo->prepare("UPDATE orders SET status = 'expired' WHERE id = ? AND status = 'awaiting_payment'")->execute([$id]);
            throw $e;
        }
        return ['success' => true, 'errors' => [], 'order_id' => $id];
    } catch (DomainException $e) {
        return $gagal($e->getMessage());
    } catch (Throwable $e) {
        error_log('[booking] buat: ' . $e->getMessage());
        return $gagal('Booking gagal dibuat. Coba lagi sebentar.');
    } finally {
        booking_lepas($pdo, $talentId);
    }
}

/** Kunci bernama per talent (MySQL). Database lain (uji SQLite) tidak dikunci. */
function booking_kunci(PDO $pdo, int $talentId): bool
{
    if (!booking_mysql($pdo)) {
        return true;
    }
    $st = $pdo->prepare('SELECT GET_LOCK(?, 8)');
    $st->execute(['tc_booking_talent_' . $talentId]);
    return (int) $st->fetchColumn() === 1;
}

function booking_lepas(PDO $pdo, int $talentId): void
{
    if (!booking_mysql($pdo)) {
        return;
    }
    try {
        $pdo->prepare('SELECT RELEASE_LOCK(?)')->execute(['tc_booking_talent_' . $talentId]);
    } catch (Throwable $e) {
    }
}

/**
 * Dipanggil order_tandai_dibayar() untuk order booking. Membuka jendela
 * konfirmasi talent: 1 jam, tidak melewati jam mulai. Booking yang dibayar
 * ketika jam mulainya sudah lewat langsung dikembalikan ke saldo.
 */
function booking_setelah_dibayar(PDO $pdo, int $orderId): void
{
    if (!booking_siap($pdo)) {
        return;
    }
    $o = booking_ambil($pdo, $orderId);
    if (!$o || !booking_adalah($o) || $o['status'] !== 'pending' || !empty($o['booking_status'])) {
        return;
    }
    $kini = booking_kini();
    $mulai = strtotime((string) $o['jadwal_mulai']);
    if ($mulai <= $kini + 5 * 60) {
        booking_tutup($pdo, $o, 'kedaluwarsa', 'Pembayaran dikonfirmasi setelah jam booking lewat.', 'sistem');
        return;
    }
    $batas = min($kini + BOOKING_KONFIRMASI_MENIT * 60, $mulai);
    $pdo->prepare("UPDATE orders SET booking_status = 'menunggu', booking_batas = ? WHERE id = ? AND booking_status IS NULL")
        ->execute([booking_waktu($batas), $orderId]);
    booking_push($pdo, 'talent', (int) $o['talent_id'], 'Booking baru, jawab dalam 1 jam',
        booking_nama($pdo, 'customer', (int) $o['customer_id']) . ' booking ' . booking_ringkas($o) . '. Terima atau tolak sebelum pukul ' . booking_jam($batas) . '.', $orderId);
}

function booking_ambil(PDO $pdo, int $orderId): ?array
{
    $st = $pdo->prepare('SELECT * FROM orders WHERE id = ?');
    $st->execute([$orderId]);
    $o = $st->fetch(PDO::FETCH_ASSOC);
    return $o ?: null;
}

/** "Sab 13 Des, 20:00-21:00 (Voice call)" */
function booking_ringkas(array $o): string
{
    $hari = ['', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'];
    $bulan = ['', 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    $m = strtotime((string) $o['jadwal_mulai']);
    $s = strtotime((string) $o['jadwal_selesai']);
    return $hari[(int) date('N', $m)] . ' ' . date('j', $m) . ' ' . $bulan[(int) date('n', $m)] . ', ' . date('H.i', $m) . '-' . date('H.i', $s)
        . ' (' . order_service_label($o, false) . ')';
}

function booking_nama(PDO $pdo, string $peran, int $id): string
{
    $st = $pdo->prepare('SELECT name FROM ' . ($peran === 'talent' ? 'talents' : 'customers') . ' WHERE id = ?');
    $st->execute([$id]);
    $n = (string) $st->fetchColumn();
    return $n !== '' ? $n : ($peran === 'talent' ? 'Talent' : 'Customer');
}

function booking_push(PDO $pdo, string $peran, int $userId, string $judul, string $isi, int $orderId): void
{
    try {
        require_once __DIR__ . '/push.php';
        push_kirim($pdo, $peran, $userId, $judul, $isi, ['jenis' => 'booking', 'tujuan' => 'order', 'order_id' => $orderId]);
    } catch (Throwable $e) {
        error_log('[booking] push: ' . $e->getMessage());
    }
}

/**
 * Talent menerima atau menolak booking.
 *
 * @return array{ok:bool, error:?string, booking_status?:string}
 */
function booking_jawab(PDO $pdo, int $orderId, int $talentId, string $aksi, string $alasan = ''): array
{
    if (!booking_siap($pdo)) {
        return ['ok' => false, 'error' => 'Booking terjadwal belum aktif.'];
    }
    $o = booking_ambil($pdo, $orderId);
    if (!$o || (int) $o['talent_id'] !== $talentId || !booking_adalah($o)) {
        return ['ok' => false, 'error' => 'Booking tidak ditemukan.'];
    }
    if ($o['status'] !== 'pending' || $o['booking_status'] !== 'menunggu') {
        return ['ok' => false, 'error' => 'Booking ini sudah tidak menunggu jawabanmu.'];
    }
    if (strtotime((string) $o['booking_batas']) < booking_kini()) {
        booking_tutup($pdo, $o, 'kedaluwarsa', 'Talent tidak menjawab sampai batas waktu.', 'sistem');
        return ['ok' => false, 'error' => 'Batas waktu menjawab sudah lewat. Booking ini dibatalkan dan uang customer dikembalikan ke saldonya.'];
    }
    if ($aksi === 'terima') {
        $up = $pdo->prepare("UPDATE orders SET booking_status = 'dikonfirmasi', booking_dijawab_pada = ? WHERE id = ? AND status = 'pending' AND booking_status = 'menunggu'");
        $up->execute([booking_waktu(booking_kini()), $orderId]);
        if ($up->rowCount() !== 1) {
            return ['ok' => false, 'error' => 'Booking ini baru saja berubah. Muat ulang.'];
        }
        booking_push($pdo, 'customer', (int) $o['customer_id'], 'Booking dikonfirmasi',
            booking_nama($pdo, 'talent', $talentId) . ' menerima booking ' . booking_ringkas($o) . '. Ruang ngobrol dibuka pukul ' . booking_jam(booking_ruang_buka($o)) . '.', $orderId);
        return ['ok' => true, 'error' => null, 'booking_status' => 'dikonfirmasi'];
    }
    if ($aksi === 'tolak') {
        $alasan = mb_substr(trim(preg_replace('/\s+/u', ' ', $alasan) ?? ''), 0, 160);
        $h = booking_tutup($pdo, $o, 'ditolak', $alasan !== '' ? $alasan : 'Talent tidak bisa di jam itu.', 'talent');
        return $h['ok'] ? ['ok' => true, 'error' => null, 'booking_status' => 'ditolak'] : $h;
    }
    return ['ok' => false, 'error' => 'Pilih terima atau tolak.'];
}

/**
 * Batalkan booking yang sudah dibayar (ditolak / kedaluwarsa) dan kembalikan
 * uangnya ke Dompet Saldo customer, dalam satu transaksi. Kunci refund:ID
 * di dompet_mutasi menjamin uangnya tidak pernah masuk dua kali.
 * Tidak mengurangi nyawa talent: menolak booking adalah hak talent.
 *
 * @return array{ok:bool, error:?string}
 */
function booking_tutup(PDO $pdo, array $o, string $jadi, string $alasan, string $oleh): array
{
    require_once __DIR__ . '/dompet.php';
    require_once __DIR__ . '/refund.php';
    if (!dompet_siap($pdo) || !refund_siap($pdo)) {
        return ['ok' => false, 'error' => 'Dompet saldo belum aktif, booking tidak bisa dikembalikan otomatis.'];
    }
    $id = (int) $o['id'];
    $jumlah = (int) $o['total_price'];
    $kini = booking_waktu(booking_kini());
    $h = dompet_transaksi($pdo, function () use ($pdo, $o, $id, $jumlah, $kini, $jadi, $alasan, $oleh) {
        $up = $pdo->prepare("UPDATE orders SET status = 'cancelled', dibatalkan_oleh = 'booking', dibatalkan_pada = ?,
                booking_status = ?, booking_dijawab_pada = ?, booking_alasan = ?,
                refund_pada = ?, refund_alasan = 'booking', refund_oleh = ?, refund_jumlah = ?, refund_catatan = ?
              WHERE id = ? AND status = 'pending' AND refund_pada IS NULL AND (booking_status IS NULL OR booking_status = 'menunggu')");
        $up->execute([$kini, $jadi, $kini, mb_substr($alasan, 0, 160), $kini, mb_substr($oleh, 0, 60), $jumlah,
            mb_substr('Booking ' . (BOOKING_STATUS_LABEL[$jadi] ?? $jadi) . ': ' . $alasan, 0, 255), $id]);
        if ($up->rowCount() !== 1) {
            throw new DomainException('Booking ini baru saja berubah. Muat ulang.');
        }
        dompet_kunci_customer($pdo, (int) $o['customer_id']);
        dompet_catat($pdo, (int) $o['customer_id'], 'refund', $jumlah, ['order_id' => $id, 'kunci' => 'refund:' . $id, 'oleh' => $oleh === 'talent' ? 'booking ditolak' : 'booking kedaluwarsa']);
        return ['ok' => true, 'error' => null];
    });
    if (empty($h['ok'])) {
        return ['ok' => false, 'error' => (string) ($h['error'] ?? 'Booking gagal dibatalkan.')];
    }
    $rp = format_rupiah($jumlah);
    $namaT = booking_nama($pdo, 'talent', (int) $o['talent_id']);
    $judul = $jadi === 'ditolak' ? 'Booking ditolak talent' : 'Booking tidak dijawab talent';
    booking_push($pdo, 'customer', (int) $o['customer_id'], $judul,
        $namaT . ($jadi === 'ditolak' ? ' tidak bisa di ' : ' tidak menjawab booking ') . booking_ringkas($o) . '. ' . $rp . ' sudah masuk ke saldomu, bisa langsung dipakai pesan lagi.', $id);
    if ($jadi === 'kedaluwarsa') {
        booking_push($pdo, 'talent', (int) $o['talent_id'], 'Booking terlewat',
            'Booking ' . booking_ringkas($o) . ' dibatalkan karena tidak dijawab dalam 1 jam.', $id);
    }
    order_kabari_telegram($pdo, 'booking_' . $jadi, $id, ['alasan' => $alasan]);
    return ['ok' => true, 'error' => null];
}

/**
 * Pekerjaan berkala (cron 5 menit + saat halaman/aplikasi dibuka):
 *   - booking belum dibayar yang lewat 30 menit tanpa bukti/saldo: dilepas
 *   - booking menunggu konfirmasi yang lewat batas: dikembalikan ke saldo
 *   - booking dikonfirmasi yang mulai 15 menit lagi: diingatkan ke keduanya
 *
 * @return array{dilepas:int, kedaluwarsa:int, diingatkan:int}
 */
function booking_periksa_semua(PDO $pdo, int $maks = 50): array
{
    $hasil = ['dilepas' => 0, 'kedaluwarsa' => 0, 'diingatkan' => 0];
    if (!booking_siap($pdo)) {
        return $hasil;
    }
    $kini = booking_kini();

    $up = $pdo->prepare("UPDATE orders SET status = 'expired'
        WHERE status = 'awaiting_payment' AND jadwal_mulai IS NOT NULL
          AND created_at < ? AND bukti_bayar IS NULL AND bayar_saldo_pada IS NULL");
    $up->execute([booking_waktu($kini - BOOKING_TAHAN_BAYAR_MENIT * 60)]);
    $hasil['dilepas'] = $up->rowCount();

    $st = $pdo->prepare("SELECT * FROM orders WHERE status = 'pending' AND booking_status = 'menunggu' AND booking_batas < ? ORDER BY id LIMIT " . max(1, $maks));
    $st->execute([booking_waktu($kini)]);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $o) {
        if (booking_tutup($pdo, $o, 'kedaluwarsa', 'Talent tidak menjawab dalam 1 jam.', 'sistem')['ok']) {
            $hasil['kedaluwarsa']++;
        }
    }

    $st = $pdo->prepare("SELECT * FROM orders WHERE status = 'pending' AND booking_status = 'dikonfirmasi'
        AND booking_ingat_pada IS NULL AND jadwal_mulai <= ? AND jadwal_mulai > ? ORDER BY id LIMIT " . max(1, $maks));
    $st->execute([booking_waktu($kini + BOOKING_INGAT_MENIT * 60), booking_waktu($kini - 30 * 60)]);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $o) {
        $tandai = $pdo->prepare('UPDATE orders SET booking_ingat_pada = ? WHERE id = ? AND booking_ingat_pada IS NULL');
        $tandai->execute([booking_waktu($kini), (int) $o['id']]);
        if ($tandai->rowCount() !== 1) {
            continue;
        }
        /* Pengingat H-15: ruang baru dibuka H-10, jadi jangan bilang sudah
           terbuka. Contoh: "Sesi mulai pukul 20.00 WIB. Ruang ngobrol dibuka
           pukul 19.50 WIB." */
        $isi = 'Sesi mulai pukul ' . booking_jam(strtotime((string) $o['jadwal_mulai'])) . '. Ruang ngobrol dibuka pukul ' . booking_jam(booking_ruang_buka($o)) . '.';
        booking_push($pdo, 'customer', (int) $o['customer_id'], 'Booking dengan ' . booking_nama($pdo, 'talent', (int) $o['talent_id']) . ' sebentar lagi', $isi, (int) $o['id']);
        booking_push($pdo, 'talent', (int) $o['talent_id'], 'Booking dengan ' . booking_nama($pdo, 'customer', (int) $o['customer_id']) . ' sebentar lagi', $isi, (int) $o['id']);
        $hasil['diingatkan']++;
    }
    return $hasil;
}

/**
 * Ruang ngobrol booking boleh dipakai sekarang? Order biasa selalu boleh.
 *
 * @return array{boleh:bool, pesan:?string}
 */
function booking_ruang_terbuka(array $o, ?int $kini = null): array
{
    if (!booking_adalah($o)) {
        return ['boleh' => true, 'pesan' => null];
    }
    $kini = $kini ?? booking_kini();
    if (($o['booking_status'] ?? '') !== 'dikonfirmasi') {
        return ['boleh' => false, 'pesan' => 'Booking ini belum dikonfirmasi talent.'];
    }
    $mulai = strtotime((string) $o['jadwal_mulai']);
    if ($kini < $mulai - BOOKING_BUKA_RUANG_MENIT * 60) {
        return ['boleh' => false, 'pesan' => 'Sesi mulai pukul ' . booking_jam($mulai) . '. Ruang ngobrol dibuka pukul ' . booking_jam($mulai - BOOKING_BUKA_RUANG_MENIT * 60) . '.'];
    }
    return ['boleh' => true, 'pesan' => null];
}

/** Label status untuk pengguna, untuk order biasa maupun booking. */
function booking_status_label(array $o): string
{
    if (!booking_adalah($o)) {
        return order_status_label((string) $o['status']);
    }
    $b = (string) ($o['booking_status'] ?? '');
    switch ((string) $o['status']) {
        case 'awaiting_payment':
            return booking_tahap($o) === 'bukti_diperiksa' ? 'Bukti sedang diperiksa' : 'Menunggu pembayaran';
        case 'expired':
            return 'Tidak dibayar, slot dilepas';
        case 'completed':
            return 'Selesai';
        case 'pending':
            return BOOKING_STATUS_LABEL[$b] ?? 'Menunggu konfirmasi talent';
        case 'cancelled':
            return $b === 'ditolak' ? 'Ditolak talent, uang ke saldo' : ($b === 'kedaluwarsa' ? 'Tidak dijawab talent, uang ke saldo' : 'Dibatalkan');
    }
    return order_status_label((string) $o['status']);
}

/**
 * Tahap booking dari sisi customer, satu kata:
 *   bayar            belum bayar dan belum kirim bukti
 *   bukti_diperiksa  bukti QRIS terkirim / memilih saldo, admin belum memeriksa
 *   menunggu_talent  pembayaran sah, talent belum menjawab
 *   dikonfirmasi     talent menerima
 *   ditolak | kedaluwarsa  uang kembali ke Dompet Saldo
 *   dilepas          tidak dibayar, slot dilepas
 *   selesai | dibatalkan
 */
function booking_tahap(array $o): string
{
    $b = (string) ($o['booking_status'] ?? '');
    switch ((string) $o['status']) {
        case 'awaiting_payment':
            return (!empty($o['bukti_bayar']) || !empty($o['bayar_saldo_pada'])) ? 'bukti_diperiksa' : 'bayar';
        case 'expired':
            return 'dilepas';
        case 'completed':
            return 'selesai';
        case 'pending':
            return $b === 'dikonfirmasi' ? 'dikonfirmasi' : 'menunggu_talent';
        case 'cancelled':
            return in_array($b, ['ditolak', 'kedaluwarsa'], true) ? $b : 'dibatalkan';
    }
    return 'dibatalkan';
}

/** Bagian "booking" di JSON order untuk aplikasi. null untuk order biasa. */
function booking_api(array $o): ?array
{
    if (!booking_adalah($o)) {
        return null;
    }
    return [
        'mulai'        => date('c', strtotime((string) $o['jadwal_mulai'])),
        'selesai'      => date('c', strtotime((string) $o['jadwal_selesai'])),
        'ringkas'      => booking_ringkas($o),
        'status'       => (string) ($o['booking_status'] ?? ''),
        'status_label' => booking_status_label($o),
        'batas_jawab'  => !empty($o['booking_batas']) ? date('c', strtotime((string) $o['booking_batas'])) : null,
        'alasan'       => (string) ($o['booking_alasan'] ?? ''),
        'ruang'        => booking_ruang_terbuka($o),
        'ruang_buka'   => date('c', booking_ruang_buka($o)),
        'tahap'        => booking_tahap($o),
        /* Pengembalian ke Dompet Saldo (ditolak / tidak dijawab). */
        'refund'       => (($o['refund_alasan'] ?? '') === 'booking' && !empty($o['refund_pada'])) ? [
            'jumlah'  => (int) ($o['refund_jumlah'] ?? $o['total_price']),
            'ke'      => 'saldo',
            'pada'    => date('c', strtotime((string) $o['refund_pada'])),
        ] : null,
    ];
}

/**
 * Booking yang menunggu jawaban talent, tenggat terdekat dulu. Dipakai di
 * bagian paling atas dashboard talent (aplikasi dan website).
 */
function booking_perlu_jawab(PDO $pdo, int $talentId): array
{
    if (!booking_siap($pdo)) {
        return [];
    }
    $st = $pdo->prepare("SELECT o.*, c.name AS customer_name FROM orders o JOIN customers c ON c.id = o.customer_id
        WHERE o.talent_id = ? AND o.status = 'pending' AND o.booking_status = 'menunggu'
        ORDER BY o.booking_batas ASC, o.id ASC");
    $st->execute([$talentId]);
    return $st->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Booking customer yang masih berjalan, atau yang baru saja berakhir
 * (ditolak / tidak dijawab dalam 7 hari terakhir, supaya status uangnya
 * terlihat). Jam mulai terdekat dulu.
 */
function booking_customer_aktif(PDO $pdo, int $customerId): array
{
    if (!booking_siap($pdo)) {
        return [];
    }
    $st = $pdo->prepare("SELECT o.*, t.name AS talent_name, t.photo_path AS talent_photo FROM orders o JOIN talents t ON t.id = o.talent_id
        WHERE o.customer_id = ? AND o.jadwal_mulai IS NOT NULL AND (
            o.status IN ('awaiting_payment', 'pending')
            OR (o.status = 'cancelled' AND o.booking_status IN ('ditolak', 'kedaluwarsa') AND o.booking_dijawab_pada >= ?)
        )
        ORDER BY (o.status = 'cancelled') ASC, o.jadwal_mulai ASC");
    $st->execute([$customerId, booking_waktu(booking_kini() - 7 * 86400)]);
    return $st->fetchAll(PDO::FETCH_ASSOC);
}

/** Urutkan daftar order: booking yang perlu dijawab talent paling atas, sisanya tetap. */
function booking_urut_talent(array $orders): array
{
    $atas = [];
    $bawah = [];
    foreach ($orders as $o) {
        if (($o['status'] ?? '') === 'pending' && ($o['booking_status'] ?? '') === 'menunggu') {
            $atas[] = $o;
        } else {
            $bawah[] = $o;
        }
    }
    usort($atas, static fn ($a, $b) => strcmp((string) $a['booking_batas'], (string) $b['booking_batas']));
    return array_merge($atas, $bawah);
}
