<?php
/**
 * TemanCerita - Sesi di dalam aplikasi: chat, panggilan, dan jam sesi.
 *
 * Satu order yang sudah dibayar (status pending) punya satu ruang sesi.
 * Customer dan talent bisa saling kirim pesan di sana sejak order dibayar,
 * tetapi jam sesi baru berjalan ketika talent benar-benar mulai melayani:
 * saat talent mengirim pesan pertama, atau saat panggilan pertama diangkat.
 * Dengan begitu customer tidak kehilangan menit hanya karena talent telat
 * datang.
 *
 * Begitu jam habis, sesi ditutup otomatis: chat jadi hanya-baca, panggilan
 * yang sedang berjalan diakhiri, dan order ditandai selesai lewat
 * update_order_status() supaya bagi hasil talent dan ajakan menilai berjalan
 * persis seperti kalau talent menekan Selesai sendiri.
 *
 * Tidak ada server realtime. Aplikasi menanyakan keadaan sesi setiap
 * beberapa detik selama layar chat terbuka, dan setiap pertanyaan itu juga
 * menjalankan sesi_periksa(): menutup sesi yang waktunya habis, mengakhiri
 * panggilan yang tidak diangkat, dan memberi peringatan kalau talent lambat
 * membalas. Cron email memanggil sesi_periksa_semua() sebagai jaring kedua
 * untuk sesi yang tidak sedang dibuka siapa pun.
 */

declare(strict_types=1);

/** Layanan yang bisa ditelepon langsung di aplikasi, dan jenis panggilannya. */
const SESI_PANGGILAN = [
    'voice_call' => ['suara'],
    'sleep_call' => ['suara'],
    'mabar'      => ['suara'],
    'video_call' => ['video'],
];

/**
 * Isi ruang sesi mengikuti layanan yang dipesan (11 Des 2026, keputusan oka):
 * Chat hanya teks, Voice Note hanya pesan suara, Voice/Sleep Call hanya
 * telepon, Video Call hanya video. Layanan yang tidak ada di sini (mabar,
 * pacar virtual, reminder, test kesetiaan) tetap boleh teks dan pesan suara.
 */
const SESI_MODE_PESAN = [
    'chat'       => ['teks'],
    'voice_note' => ['vn'],
    'voice_call' => [],
    'sleep_call' => [],
    'video_call' => [],
];

/** Jenis pesan yang boleh dikirim di order ini: 'teks' dan/atau 'vn'. */
function sesi_mode_pesan(array $order): array
{
    return SESI_MODE_PESAN[(string) ($order['service_code'] ?? '')] ?? ['teks', 'vn'];
}

function sesi_boleh_teks(array $order): bool
{
    return in_array('teks', sesi_mode_pesan($order), true);
}

function sesi_boleh_vn(array $order): bool
{
    return in_array('vn', sesi_mode_pesan($order), true);
}

/** Kalimat penolakan kalau jenis pesan tidak cocok dengan layanan. */
function sesi_pesan_salah_mode(array $order, string $jenis): string
{
    $label = function_exists('service_label') ? service_label((string) ($order['service_code'] ?? '')) : 'ini';
    return $jenis === 'vn'
        ? 'Layanan ' . $label . ' tidak termasuk pesan suara.'
        : 'Layanan ' . $label . ' tidak termasuk chat teks.';
}

/**
 * Batas balasan talent, dalam menit: [peringatan ke talent, lapor ke admin].
 * Layanan yang tidak ada di sini tidak dipantau kecepatan balasnya, misalnya
 * reminder yang memang dikirim pada jam tertentu saja.
 */
const SESI_BATAS_BALAS = [
    'chat'           => [3, 5],
    'test_kesetiaan' => [3, 5],
    'voice_call'     => [3, 5],
    'video_call'     => [3, 5],
    'sleep_call'     => [3, 5],
    'mabar'          => [5, 10],
    'voice_note'     => [5, 10],
    'pacar_virtual'  => [15, 30],
];

const SESI_DERING_DETIK = 45;      // panggilan yang tidak diangkat selama ini dianggap tak terjawab
const SESI_PANJANG_PESAN = 1000;

function sesi_siap(PDO $pdo): bool
{
    static $siap = null;
    if ($siap !== null) {
        return $siap;
    }
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS sesi_order (
            order_id INT UNSIGNED NOT NULL PRIMARY KEY,
            mulai_pada DATETIME NULL,
            berakhir_pada DATETIME NULL,
            ditutup_pada DATETIME NULL,
            alasan_tutup VARCHAR(20) NULL,
            sisa5_dikirim TINYINT(1) NOT NULL DEFAULT 0,
            lambat_pesan_id INT UNSIGNED NULL,
            lambat_level TINYINT NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL,
            INDEX idx_terbuka (ditutup_pada, berakhir_pada)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS chat_pesan (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            order_id INT UNSIGNED NOT NULL,
            pengirim VARCHAR(10) NOT NULL,
            jenis VARCHAR(10) NOT NULL DEFAULT 'teks',
            teks VARCHAR(1200) NOT NULL,
            berkas VARCHAR(120) NULL,
            durasi SMALLINT UNSIGNED NULL,
            created_at DATETIME NOT NULL,
            dibaca_pada DATETIME NULL,
            INDEX idx_order (order_id, id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS chat_lambat (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            order_id INT UNSIGNED NOT NULL,
            talent_id INT UNSIGNED NOT NULL,
            pesan_id INT UNSIGNED NOT NULL,
            level TINYINT NOT NULL,
            created_at DATETIME NOT NULL,
            INDEX idx_talent (talent_id, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS panggilan (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            order_id INT UNSIGNED NOT NULL,
            jenis VARCHAR(10) NOT NULL,
            pemanggil VARCHAR(10) NOT NULL,
            status VARCHAR(15) NOT NULL,
            dibuat_pada DATETIME NOT NULL,
            diangkat_pada DATETIME NULL,
            selesai_pada DATETIME NULL,
            INDEX idx_order (order_id, id),
            INDEX idx_status (status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        /* Indikator mengetik (10 Des 2026). */
        if (!$pdo->query("SHOW COLUMNS FROM sesi_order LIKE 'mengetik_customer'")->fetch()) {
            $pdo->exec("ALTER TABLE sesi_order
                ADD COLUMN mengetik_customer DATETIME NULL,
                ADD COLUMN mengetik_talent DATETIME NULL,
                ADD COLUMN diakhiri_sisa_detik INT NULL");
        }
        /* Pesan suara (8 Des 2026): tabel yang dibuat sebelum fitur ini
           belum punya kolomnya. */
        $kolom = $pdo->query("SHOW COLUMNS FROM chat_pesan LIKE 'jenis'")->fetch();
        if (!$kolom) {
            $pdo->exec("ALTER TABLE chat_pesan
                ADD COLUMN jenis VARCHAR(10) NOT NULL DEFAULT 'teks' AFTER pengirim,
                ADD COLUMN berkas VARCHAR(120) NULL AFTER teks,
                ADD COLUMN durasi SMALLINT UNSIGNED NULL AFTER berkas");
        }
        return $siap = true;
    } catch (Throwable $e) {
        error_log('[sesi] siap: ' . $e->getMessage());
        return $siap = false;
    }
}

function sesi_kini(): string
{
    return date('Y-m-d H:i:s');
}

/** Order beserta nama kedua pihak, atau null. */
function sesi_order(PDO $pdo, int $orderId): ?array
{
    $st = $pdo->prepare(
        'SELECT o.*, t.name AS talent_name, t.photo_path AS talent_foto, c.name AS customer_name
           FROM orders o
           JOIN talents t ON t.id = o.talent_id
           JOIN customers c ON c.id = o.customer_id
          WHERE o.id = ? LIMIT 1'
    );
    $st->execute([$orderId]);
    $o = $st->fetch(PDO::FETCH_ASSOC);
    return $o ?: null;
}

/** Peran akun ini di order itu ('customer' / 'talent'), atau null kalau bukan miliknya. */
function sesi_peran_di(array $order, string $peran, int $userId): ?string
{
    if ($peran === 'customer' && (int) $order['customer_id'] === $userId) {
        return 'customer';
    }
    if ($peran === 'talent' && (int) $order['talent_id'] === $userId) {
        return 'talent';
    }
    return null;
}

/** Baris sesi_order; dibuat kalau belum ada. */
function sesi_baris(PDO $pdo, int $orderId): array
{
    $st = $pdo->prepare('SELECT * FROM sesi_order WHERE order_id = ? LIMIT 1');
    $st->execute([$orderId]);
    $s = $st->fetch(PDO::FETCH_ASSOC);
    if ($s) {
        return $s;
    }
    $pdo->prepare('INSERT IGNORE INTO sesi_order (order_id, created_at) VALUES (?, ?)')->execute([$orderId, sesi_kini()]);
    $st->execute([$orderId]);
    return (array) $st->fetch(PDO::FETCH_ASSOC);
}

/** Jenis panggilan yang dibolehkan untuk layanan order ini. */
function sesi_jenis_panggilan(array $order): array
{
    return SESI_PANGGILAN[(string) ($order['service_code'] ?? '')] ?? [];
}

/** Masih bisa chat/telepon? Order harus sudah dibayar dan sesinya belum ditutup. */
function sesi_terbuka(array $order, array $sesi): bool
{
    if (($order['status'] ?? '') !== 'pending' || !empty($sesi['ditutup_pada'])) {
        return false;
    }
    /* Booking terjadwal (10 Des 2026): ruangnya baru dibuka setelah talent
       menerima, mulai 10 menit sebelum jam booking. */
    if (!empty($order['jadwal_mulai'])) {
        require_once __DIR__ . '/booking.php';
        return booking_ruang_terbuka($order)['boleh'];
    }
    return true;
}

/** Kalimat untuk pengguna saat ruang ngobrol tidak bisa dipakai. */
function sesi_pesan_tertutup(array $order): string
{
    if (!empty($order['jadwal_mulai']) && ($order['status'] ?? '') === 'pending') {
        require_once __DIR__ . '/booking.php';
        $r = booking_ruang_terbuka($order);
        if (!$r['boleh']) {
            return (string) $r['pesan'];
        }
    }
    return 'Sesi ini sudah ditutup.';
}

/** Pesan sistem di dalam chat (jam mulai, sisa waktu, sesi ditutup). */
function sesi_pesan_sistem(PDO $pdo, int $orderId, string $teks): void
{
    $pdo->prepare('INSERT INTO chat_pesan (order_id, pengirim, teks, created_at) VALUES (?, ?, ?, ?)')
        ->execute([$orderId, 'sistem', $teks, sesi_kini()]);
}

function sesi_lama_teks(int $menit): string
{
    if ($menit >= 1440 && $menit % 1440 === 0) {
        return intdiv($menit, 1440) . ' hari';
    }
    if ($menit >= 60) {
        return intdiv($menit, 60) . ' jam' . ($menit % 60 ? ' ' . ($menit % 60) . ' menit' : '');
    }
    return $menit . ' menit';
}

/**
 * Mulai jam sesi kalau belum berjalan. Dipanggil saat talent membalas
 * pertama kali atau saat panggilan pertama diangkat.
 */
function sesi_mulai(PDO $pdo, array $order): void
{
    $menit = max(1, (int) $order['duration_minutes']);
    $kini = sesi_kini();
    $akhir = date('Y-m-d H:i:s', time() + $menit * 60);
    $up = $pdo->prepare('UPDATE sesi_order SET mulai_pada = ?, berakhir_pada = ? WHERE order_id = ? AND mulai_pada IS NULL AND ditutup_pada IS NULL');
    $up->execute([$kini, $akhir, (int) $order['id']]);
    if ($up->rowCount() === 1) {
        sesi_pesan_sistem($pdo, (int) $order['id'], 'Sesi dimulai. Durasi ' . sesi_lama_teks($menit) . ', berakhir pukul ' . date('H:i', strtotime($akhir)) . '.');
    }
}

/**
 * Tutup sesi. Kalau alasannya waktu habis, order ikut ditandai selesai.
 * Aman dipanggil berkali-kali: hanya panggilan pertama yang berpengaruh.
 */
function sesi_tutup(PDO $pdo, array $order, string $alasan): void
{
    $orderId = (int) $order['id'];
    $up = $pdo->prepare('UPDATE sesi_order SET ditutup_pada = ?, alasan_tutup = ? WHERE order_id = ? AND ditutup_pada IS NULL');
    $up->execute([sesi_kini(), $alasan, $orderId]);
    if ($up->rowCount() !== 1) {
        return;
    }
    $pdo->prepare("UPDATE panggilan SET status = 'selesai', selesai_pada = ? WHERE order_id = ? AND status IN ('berdering','aktif')")
        ->execute([sesi_kini(), $orderId]);

    $teks = [
        'waktu_habis'       => 'Waktu sesi habis. Chat dan panggilan ditutup otomatis. Terima kasih sudah cerita di TemanCerita.',
        'selesai'           => 'Sesi ditandai selesai. Chat sekarang hanya bisa dibaca.',
        'batal'             => 'Order ini dibatalkan. Chat ditutup.',
        'diakhiri_customer' => 'Customer mengakhiri sesi lebih awal. Chat sekarang hanya bisa dibaca.',
        'diakhiri_talent'   => 'Talent mengakhiri sesi lebih awal. Chat sekarang hanya bisa dibaca.',
        'diblokir'          => 'Sesi ditutup karena salah satu pihak memblokir. Admin akan meninjau kalau ada laporan.',
        'tidak_cocok'       => 'Customer merasa belum cocok dan mengakhiri sesi di 5 menit pertama. Uangnya dikembalikan ke Dompet Saldo customer. Nyawa talent tidak berkurang.',
    ][$alasan] ?? 'Sesi ditutup.';
    sesi_pesan_sistem($pdo, $orderId, $teks);

    if (in_array($alasan, ['waktu_habis', 'diakhiri_customer', 'diakhiri_talent'], true) && ($order['status'] ?? '') === 'pending') {
        try {
            require_once __DIR__ . '/orders.php';
            update_order_status($pdo, $orderId, (int) $order['talent_id'], 'completed');
        } catch (Throwable $e) {
            error_log('[sesi] gagal menyelesaikan order #' . $orderId . ': ' . $e->getMessage());
        }
        sesi_push($pdo, 'customer', (int) $order['customer_id'], 'Sesi selesai', 'Sesi dengan ' . $order['talent_name'] . ' sudah berakhir. Kasih rating yuk, biar talent makin semangat.', ['jenis' => 'sesi', 'tujuan' => 'order', 'order_id' => $orderId]);
    }
}

/** Kirim notifikasi tanpa pernah menggagalkan alur sesi. */
function sesi_push(PDO $pdo, string $peran, int $userId, string $judul, string $isi, array $data = []): void
{
    try {
        require_once __DIR__ . '/push.php';
        push_kirim($pdo, $peran, $userId, $judul, $isi, $data);
    } catch (Throwable $e) {
        error_log('[sesi] push: ' . $e->getMessage());
    }
}

function sesi_push_senyap(PDO $pdo, string $peran, int $userId, array $data): void
{
    try {
        require_once __DIR__ . '/push.php';
        push_senyap($pdo, $peran, $userId, $data);
    } catch (Throwable $e) {
        error_log('[sesi] push senyap: ' . $e->getMessage());
    }
}

function sesi_telegram(PDO $pdo, string $html): void
{
    try {
        require_once __DIR__ . '/mailer.php';
        require_once __DIR__ . '/telegram.php';
        tg_kirim($pdo, $html);
    } catch (Throwable $e) {
        error_log('[sesi] telegram: ' . $e->getMessage());
    }
}

/**
 * Pemeriksaan rutin satu sesi. Mengembalikan baris sesi terbaru.
 *
 * Urutannya penting: tutup dulu kalau waktunya habis, baru urus panggilan
 * dan peringatan, supaya sesi yang sudah lewat tidak memicu peringatan
 * lambat membalas.
 */
function sesi_periksa(PDO $pdo, array $order): array
{
    $orderId = (int) $order['id'];
    $sesi = sesi_baris($pdo, $orderId);
    $kini = time();

    if (empty($sesi['ditutup_pada'])) {
        $status = (string) $order['status'];
        if ($status === 'completed') {
            sesi_tutup($pdo, $order, 'selesai');
        } elseif ($status === 'cancelled' || $status === 'expired') {
            sesi_tutup($pdo, $order, 'batal');
        } elseif (!empty($sesi['berakhir_pada']) && strtotime((string) $sesi['berakhir_pada']) <= $kini) {
            sesi_tutup($pdo, $order, 'waktu_habis');
        } elseif (!empty($sesi['berakhir_pada']) && !(int) $sesi['sisa5_dikirim']
            && (int) $order['duration_minutes'] >= 20
            && strtotime((string) $sesi['berakhir_pada']) - $kini <= 300) {
            $up = $pdo->prepare('UPDATE sesi_order SET sisa5_dikirim = 1 WHERE order_id = ? AND sisa5_dikirim = 0');
            $up->execute([$orderId]);
            if ($up->rowCount() === 1) {
                sesi_pesan_sistem($pdo, $orderId, 'Sisa waktu sesi 5 menit lagi.');
            }
        }
    }

    /* Panggilan berdering yang tidak diangkat. */
    $pdo->prepare("UPDATE panggilan SET status = 'tak_dijawab', selesai_pada = ? WHERE order_id = ? AND status = 'berdering' AND dibuat_pada < ?")
        ->execute([sesi_kini(), $orderId, date('Y-m-d H:i:s', $kini - SESI_DERING_DETIK)]);

    $sesi = sesi_baris($pdo, $orderId);
    if (sesi_terbuka($order, $sesi)) {
        sesi_periksa_lambat($pdo, $order, $sesi);
        $sesi = sesi_baris($pdo, $orderId);
    }
    return $sesi;
}

/**
 * Pesan customer pertama yang belum dibalas talent, atau null.
 * "Belum dibalas" berarti tidak ada pesan talent sesudahnya.
 */
function sesi_pesan_menunggu(PDO $pdo, int $orderId): ?array
{
    $st = $pdo->prepare(
        "SELECT id, created_at FROM chat_pesan
          WHERE order_id = ? AND pengirim = 'customer'
            AND id > COALESCE((SELECT MAX(id) FROM chat_pesan WHERE order_id = ? AND pengirim = 'talent'), 0)
          ORDER BY id ASC LIMIT 1"
    );
    $st->execute([$orderId, $orderId]);
    $r = $st->fetch(PDO::FETCH_ASSOC);
    return $r ?: null;
}

/** Sedang ada panggilan aktif? Selama telepon berjalan, chat wajar sepi. */
function sesi_panggilan_aktif(PDO $pdo, int $orderId): ?array
{
    $st = $pdo->prepare("SELECT * FROM panggilan WHERE order_id = ? AND status IN ('berdering','aktif') ORDER BY id DESC LIMIT 1");
    $st->execute([$orderId]);
    $p = $st->fetch(PDO::FETCH_ASSOC);
    return $p ?: null;
}

function sesi_periksa_lambat(PDO $pdo, array $order, array $sesi): void
{
    $batas = SESI_BATAS_BALAS[(string) ($order['service_code'] ?? '')] ?? null;
    if ($batas === null) {
        return;
    }
    $p = sesi_panggilan_aktif($pdo, (int) $order['id']);
    if ($p && $p['status'] === 'aktif') {
        return;
    }
    $tunggu = sesi_pesan_menunggu($pdo, (int) $order['id']);
    if ($tunggu === null) {
        return;
    }
    $menit = (time() - strtotime((string) $tunggu['created_at'])) / 60;
    $pesanId = (int) $tunggu['id'];
    $levelLama = (int) $sesi['lambat_pesan_id'] === $pesanId ? (int) $sesi['lambat_level'] : 0;
    $level = $menit >= $batas[1] ? 2 : ($menit >= $batas[0] ? 1 : 0);
    if ($level <= $levelLama) {
        return;
    }

    $up = $pdo->prepare('UPDATE sesi_order SET lambat_pesan_id = ?, lambat_level = ? WHERE order_id = ? AND (lambat_pesan_id IS NULL OR lambat_pesan_id <> ? OR lambat_level < ?)');
    $up->execute([$pesanId, $level, (int) $order['id'], $pesanId, $level]);
    if ($up->rowCount() !== 1) {
        return;
    }
    $pdo->prepare('INSERT INTO chat_lambat (order_id, talent_id, pesan_id, level, created_at) VALUES (?, ?, ?, ?, ?)')
        ->execute([(int) $order['id'], (int) $order['talent_id'], $pesanId, $level, sesi_kini()]);

    $nama = (string) $order['customer_name'];
    if ($level === 1) {
        sesi_push($pdo, 'talent', (int) $order['talent_id'], 'Customer menunggu balasan',
            $nama . ' sudah menunggu ' . $batas[0] . ' menit. Balas sekarang ya, sebelum dilaporkan ke admin.',
            ['jenis' => 'chat', 'tujuan' => 'chat', 'order_id' => (int) $order['id']]);
    } else {
        sesi_push($pdo, 'talent', (int) $order['talent_id'], 'Kamu lambat membalas',
            $nama . ' menunggu ' . $batas[1] . ' menit tanpa balasan. Admin sudah dikabari.',
            ['jenis' => 'chat', 'tujuan' => 'chat', 'order_id' => (int) $order['id']]);
        sesi_telegram($pdo, "⏳ <b>Talent lambat membalas</b>  #" . (int) $order['id']
            . "\nTalent: <b>" . htmlspecialchars((string) $order['talent_name'], ENT_QUOTES) . '</b>'
            . "\nCustomer: " . htmlspecialchars($nama, ENT_QUOTES)
            . "\nCustomer menunggu " . $batas[1] . ' menit tanpa balasan di chat aplikasi.');
    }
}

/** Jaring kedua untuk cron: sesi terbuka yang waktunya habis atau perlu peringatan. */
function sesi_periksa_semua(PDO $pdo, int $maks = 50): int
{
    if (!sesi_siap($pdo)) {
        return 0;
    }
    $st = $pdo->prepare(
        "SELECT s.order_id FROM sesi_order s JOIN orders o ON o.id = s.order_id
          WHERE s.ditutup_pada IS NULL AND (o.status <> 'pending' OR s.berakhir_pada IS NOT NULL OR s.created_at > ?)
          ORDER BY s.order_id LIMIT " . (int) $maks
    );
    $st->execute([date('Y-m-d H:i:s', time() - 7 * 86400)]);
    $n = 0;
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $id) {
        $o = sesi_order($pdo, (int) $id);
        if ($o) {
            sesi_periksa($pdo, $o);
            $n++;
        }
    }
    return $n;
}

/**
 * Simpan pesan. Mengembalikan ['ok'=>bool, 'pesan'=>string?, 'id'=>int?].
 * Nomor HP, tautan, dan akun media sosial ditolak: transaksi dan obrolan
 * harus tetap di aplikasi supaya customer dan talent sama-sama terlindungi.
 */
/**
 * Catat percobaan berbagi kontak. Pada percobaan ke-3 di order yang sama,
 * admin dikabari lewat Telegram supaya bisa ditindak. Isi pesannya tidak
 * ikut dicatat, cukup jenisnya.
 */
function sesi_catat_kontak(PDO $pdo, array $order, string $dari, string $jenis): void
{
    try {
        require_once __DIR__ . '/security.php';
        $identitas = 'order:' . (int) $order['id'] . ':' . $dari;
        security_log($pdo, 'kontak_chat', $identitas, 'Mencoba berbagi kontak (' . $jenis . ')');
        $st = $pdo->prepare("SELECT COUNT(*) FROM security_log WHERE jenis = 'kontak_chat' AND identitas = ?");
        $st->execute([$identitas]);
        if ((int) $st->fetchColumn() === 3) {
            $nama = $dari === 'talent' ? (string) ($order['talent_name'] ?? 'Talent') : (string) ($order['customer_name'] ?? 'Customer');
            sesi_telegram($pdo, '⚠️ <b>Berbagi kontak di chat</b>' . "\n"
                . htmlspecialchars($nama, ENT_QUOTES) . ' (' . $dari . ') sudah 3 kali mencoba mengirim nomor/email/akun di order #' . (int) $order['id'] . '.');
        }
    } catch (Throwable $e) {
        error_log('[sesi] catat kontak: ' . $e->getMessage());
    }
}

function sesi_kirim_pesan(PDO $pdo, array $order, string $dari, string $teks): array
{
    $teks = trim(preg_replace("/\r\n?/", "\n", $teks));
    $teks = preg_replace("/\n{3,}/", "\n\n", $teks);
    if (!sesi_boleh_teks($order)) {
        return ['ok' => false, 'pesan' => sesi_pesan_salah_mode($order, 'teks')];
    }
    if ($teks === '') {
        return ['ok' => false, 'pesan' => 'Pesannya masih kosong.'];
    }
    if (mb_strlen($teks) > SESI_PANJANG_PESAN) {
        return ['ok' => false, 'pesan' => 'Pesannya terlalu panjang. Maksimal ' . SESI_PANJANG_PESAN . ' karakter.'];
    }
    require_once __DIR__ . '/status.php';
    require_once __DIR__ . '/kontak.php';
    $jenisKontak = kontak_terlarang($teks);
    if ($jenisKontak === null && status_teks_bermasalah($teks)) {
        $jenisKontak = 'lainnya';
    }
    if ($jenisKontak === null) {
        $st = $pdo->prepare("SELECT teks FROM chat_pesan WHERE order_id = ? AND pengirim = ? AND created_at >= ? ORDER BY id DESC LIMIT 4");
        $st->execute([(int) $order['id'], $dari, date('Y-m-d H:i:s', time() - 900)]);
        $sebelumnya = array_reverse(array_map('strval', $st->fetchAll(PDO::FETCH_COLUMN)));
        if (kontak_nomor_terpecah($sebelumnya, $teks)) {
            $jenisKontak = 'nomor_terpecah';
        }
    }
    if ($jenisKontak !== null) {
        sesi_catat_kontak($pdo, $order, $dari, $jenisKontak);
        return ['ok' => false, 'pesan' => KONTAK_PESAN_TOLAK];
    }
    $sesi = sesi_periksa($pdo, $order);
    if (!sesi_terbuka($order, $sesi)) {
        return ['ok' => false, 'pesan' => sesi_pesan_tertutup($order)];
    }
    if (sesi_terblokir($pdo, $order)) {
        return ['ok' => false, 'pesan' => 'Kamu tidak bisa mengirim pesan ke akun ini.'];
    }
    $pdo->prepare("UPDATE sesi_order SET mengetik_{$dari} = NULL WHERE order_id = ?")->execute([(int) $order['id']]);
    $pdo->prepare('INSERT INTO chat_pesan (order_id, pengirim, teks, created_at) VALUES (?, ?, ?, ?)')
        ->execute([(int) $order['id'], $dari, $teks, sesi_kini()]);
    $id = (int) $pdo->lastInsertId();
    sesi_setelah_kirim($pdo, $order, $sesi, $dari, $id, $teks);
    return ['ok' => true, 'id' => $id];
}

/** Jam sesi dan notifikasi setelah satu pesan tersimpan. */
function sesi_setelah_kirim(PDO $pdo, array $order, array $sesi, string $dari, int $id, string $teks): void
{
    if ($dari === 'talent' && empty($sesi['mulai_pada'])) {
        sesi_mulai($pdo, $order);
    }

    /* Notifikasi pesan baru. Pesan beruntun dalam satu menit tidak perlu
       membunyikan HP berkali-kali, jadi hanya pesan pertama yang dikirimi push. */
    $sebelum = $pdo->prepare('SELECT COUNT(*) FROM chat_pesan WHERE order_id = ? AND pengirim = ? AND id < ? AND created_at > ?');
    $sebelum->execute([(int) $order['id'], $dari, $id, date('Y-m-d H:i:s', time() - 60)]);
    if ((int) $sebelum->fetchColumn() === 0) {
        $ke = $dari === 'talent' ? 'customer' : 'talent';
        $nama = $dari === 'talent' ? (string) $order['talent_name'] : (string) $order['customer_name'];
        sesi_push($pdo, $ke, (int) $order[$ke . '_id'], $nama, mb_strimwidth($teks, 0, 120, '…'),
            ['jenis' => 'chat', 'tujuan' => 'chat', 'order_id' => (int) $order['id']]);
    }
}

/* ── Pesan suara ───────────────────────────────────────────────────────── */

const SESI_SUARA_MAKS_DETIK = 180;
const SESI_SUARA_MAKS_BYTE = 4 * 1024 * 1024;

/**
 * Folder pesan suara, di luar public_html supaya tidak bisa dibuka lewat
 * alamat langsung. Berkasnya hanya keluar lewat API setelah dipastikan
 * yang meminta adalah customer atau talent order itu.
 */
function sesi_folder_suara(): string
{
    $dir = dirname(__DIR__, 2) . '/suara-chat';
    if (!is_dir($dir)) {
        @mkdir($dir, 0750, true);
    }
    return $dir;
}

/** Simpan pesan suara (AAC dalam wadah MP4/M4A dari aplikasi). */
function sesi_kirim_suara(PDO $pdo, array $order, string $dari, array $f, int $durasi): array
{
    if (!sesi_boleh_vn($order)) {
        return ['ok' => false, 'pesan' => sesi_pesan_salah_mode($order, 'vn')];
    }
    if (($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string) ($f['tmp_name'] ?? ''))) {
        return ['ok' => false, 'pesan' => 'Pesan suara gagal terkirim. Coba lagi.'];
    }
    $ukuran = (int) ($f['size'] ?? 0);
    if ($ukuran < 200 || $ukuran > SESI_SUARA_MAKS_BYTE) {
        return ['ok' => false, 'pesan' => 'Pesan suara terlalu panjang. Maksimal 3 menit.'];
    }
    $kepala = (string) file_get_contents((string) $f['tmp_name'], false, null, 0, 12);
    if (substr($kepala, 4, 4) !== 'ftyp') {
        return ['ok' => false, 'pesan' => 'Format pesan suara tidak dikenali.'];
    }
    $sesi = sesi_periksa($pdo, $order);
    if (!sesi_terbuka($order, $sesi)) {
        return ['ok' => false, 'pesan' => sesi_pesan_tertutup($order)];
    }
    if (sesi_terblokir($pdo, $order)) {
        return ['ok' => false, 'pesan' => 'Kamu tidak bisa mengirim pesan ke akun ini.'];
    }
    $durasi = max(1, min(SESI_SUARA_MAKS_DETIK, $durasi));
    $nama = (int) $order['id'] . '_' . bin2hex(random_bytes(12)) . '.m4a';
    $dir = sesi_folder_suara();
    if (!is_dir($dir) || !move_uploaded_file((string) $f['tmp_name'], $dir . '/' . $nama)) {
        return ['ok' => false, 'pesan' => 'Pesan suara gagal disimpan. Coba lagi.'];
    }
    @chmod($dir . '/' . $nama, 0640);
    $teks = '🎤 Pesan suara (' . intdiv($durasi, 60) . ':' . str_pad((string) ($durasi % 60), 2, '0', STR_PAD_LEFT) . ')';
    $pdo->prepare("INSERT INTO chat_pesan (order_id, pengirim, jenis, teks, berkas, durasi, created_at) VALUES (?, ?, 'suara', ?, ?, ?, ?)")
        ->execute([(int) $order['id'], $dari, $teks, $nama, $durasi, sesi_kini()]);
    $id = (int) $pdo->lastInsertId();
    sesi_setelah_kirim($pdo, $order, $sesi, $dari, $id, $teks);
    return ['ok' => true, 'id' => $id];
}

/* ── Kirim gambar (14 Des 2026) ────────────────────────────────────────── */

const SESI_GAMBAR_MAKS_BYTE = 12 * 1024 * 1024;
const SESI_GAMBAR_SISI = 1600;

/** Gambar boleh dikirim di layanan yang membolehkan chat teks. */
function sesi_boleh_gambar(array $order): bool
{
    return sesi_boleh_teks($order);
}

/**
 * Folder gambar chat, di luar public_html seperti pesan suara. Kalau ternyata
 * berada di bawah folder web (situs uji), akses langsung ditolak lewat .htaccess.
 */
function sesi_folder_gambar(): string
{
    $dir = dirname(__DIR__, 2) . '/gambar-chat';
    if (!is_dir($dir)) {
        @mkdir($dir, 0750, true);
    }
    if (is_dir($dir) && !is_file($dir . '/.htaccess')) {
        @file_put_contents($dir . '/.htaccess', "Require all denied\nDeny from all\n");
    }
    return $dir;
}

/**
 * Simpan gambar dari chat. Gambar selalu dikodekan ulang jadi JPEG, dikecilkan
 * ke 1600 px, dan diputar sesuai EXIF, sehingga lokasi GPS, merek HP, dan
 * metadata lain ikut terbuang. Berkas yang bukan gambar asli ditolak.
 */
function sesi_kirim_gambar(PDO $pdo, array $order, string $dari, array $f): array
{
    if (!sesi_boleh_gambar($order)) {
        $label = function_exists('service_label') ? service_label((string) ($order['service_code'] ?? '')) : 'ini';
        return ['ok' => false, 'pesan' => 'Layanan ' . $label . ' tidak termasuk kirim gambar.'];
    }
    $tmp = (string) ($f['tmp_name'] ?? '');
    if (($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($tmp)) {
        return ['ok' => false, 'pesan' => 'Gambar gagal terkirim. Coba lagi.'];
    }
    $ukuran = (int) ($f['size'] ?? 0);
    if ($ukuran < 100 || $ukuran > SESI_GAMBAR_MAKS_BYTE) {
        return ['ok' => false, 'pesan' => 'Gambar terlalu besar. Maksimal 12 MB.'];
    }
    $sesi = sesi_periksa($pdo, $order);
    if (!sesi_terbuka($order, $sesi)) {
        return ['ok' => false, 'pesan' => sesi_pesan_tertutup($order)];
    }
    if (sesi_terblokir($pdo, $order)) {
        return ['ok' => false, 'pesan' => 'Kamu tidak bisa mengirim pesan ke akun ini.'];
    }
    $jpeg = sesi_olah_gambar($tmp);
    if ($jpeg === null) {
        return ['ok' => false, 'pesan' => 'Berkas ini bukan gambar yang didukung. Kirim JPG, PNG, atau WEBP.'];
    }
    $nama = (int) $order['id'] . '_' . bin2hex(random_bytes(12)) . '.jpg';
    $dir = sesi_folder_gambar();
    if (!is_dir($dir) || @file_put_contents($dir . '/' . $nama, $jpeg) === false) {
        return ['ok' => false, 'pesan' => 'Gambar gagal disimpan. Coba lagi.'];
    }
    @chmod($dir . '/' . $nama, 0640);
    $teks = '📷 Foto';
    $pdo->prepare("UPDATE sesi_order SET mengetik_{$dari} = NULL WHERE order_id = ?")->execute([(int) $order['id']]);
    $pdo->prepare("INSERT INTO chat_pesan (order_id, pengirim, jenis, teks, berkas, created_at) VALUES (?, ?, 'gambar', ?, ?, ?)")
        ->execute([(int) $order['id'], $dari, $teks, $nama, sesi_kini()]);
    $id = (int) $pdo->lastInsertId();
    sesi_setelah_kirim($pdo, $order, $sesi, $dari, $id, $teks);
    return ['ok' => true, 'id' => $id];
}

/** Baca gambar unggahan dan hasilkan JPEG bersih, atau null kalau bukan gambar. */
function sesi_olah_gambar(string $jalur): ?string
{
    if (!function_exists('imagecreatetruecolor')) {
        return null;
    }
    $info = @getimagesize($jalur);
    $tipe = $info[2] ?? 0;
    if (!in_array($tipe, [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
        return null;
    }
    // Tolak gambar raksasa sebelum dibuka, supaya memori server tidak habis.
    if ((int) $info[0] * (int) $info[1] > 40000000) {
        return null;
    }
    $src = match ($tipe) {
        IMAGETYPE_JPEG => @imagecreatefromjpeg($jalur),
        IMAGETYPE_PNG  => @imagecreatefrompng($jalur),
        default        => @imagecreatefromwebp($jalur),
    };
    if (!$src) {
        return null;
    }
    if ($tipe === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
        $exif = @exif_read_data($jalur);
        $o = (int) ($exif['Orientation'] ?? 1);
        if ($o === 3) { $src = imagerotate($src, 180, 0); }
        elseif ($o === 6) { $src = imagerotate($src, -90, 0); }
        elseif ($o === 8) { $src = imagerotate($src, 90, 0); }
    }
    $w = imagesx($src);
    $h = imagesy($src);
    $s = min(1, SESI_GAMBAR_SISI / max($w, $h));
    $nw = max(1, (int) round($w * $s));
    $nh = max(1, (int) round($h * $s));
    $dst = imagecreatetruecolor($nw, $nh);
    imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
    imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
    ob_start();
    imagejpeg($dst, null, 82);
    $hasil = (string) ob_get_clean();
    imagedestroy($src);
    imagedestroy($dst);
    return $hasil !== '' ? $hasil : null;
}

/* ── Panggilan ─────────────────────────────────────────────────────────── */

function sesi_agora_siap(PDO $pdo): bool
{
    require_once __DIR__ . '/mailer.php';
    return preg_match('/^[a-f0-9]{32}$/', (string) app_setting($pdo, 'agora_app_id', '')) === 1
        && preg_match('/^[a-f0-9]{32}$/', (string) app_setting($pdo, 'agora_app_cert', '')) === 1;
}

/** uid Agora tetap per peran: customer 1, talent 2. Saluran unik per order. */
function sesi_agora_uid(string $peran): int
{
    return $peran === 'talent' ? 2 : 1;
}

function sesi_agora_saluran(int $orderId): string
{
    return 'tco' . $orderId;
}

/**
 * Token Agora yang kedaluwarsa tepat saat sesi berakhir. Jadi walaupun
 * aplikasinya diakali, server Agora sendiri yang memutus panggilan begitu
 * waktu sesi habis. Sesi yang belum mulai diberi batas sesuai durasi order.
 */
function sesi_agora_token(PDO $pdo, array $order, array $sesi, string $peran): array
{
    require_once __DIR__ . '/mailer.php';
    require_once __DIR__ . '/agora/RtcTokenBuilder2.php';
    $appId = (string) app_setting($pdo, 'agora_app_id', '');
    $cert = (string) app_setting($pdo, 'agora_app_cert', '');
    $akhir = !empty($sesi['berakhir_pada'])
        ? strtotime((string) $sesi['berakhir_pada'])
        : time() + max(1, (int) $order['duration_minutes']) * 60;
    $detik = max(30, min(86400, $akhir - time() + 15));
    $saluran = sesi_agora_saluran((int) $order['id']);
    $uid = sesi_agora_uid($peran);
    return [
        'app_id'  => $appId,
        'saluran' => $saluran,
        'uid'     => $uid,
        'token'   => RtcTokenBuilder2::buildTokenWithUid($appId, $cert, $saluran, $uid, RtcTokenBuilder2::ROLE_PUBLISHER, $detik, $detik),
        'berlaku_detik' => $detik,
    ];
}

/** Mulai panggilan. Mengembalikan ['ok'=>..., 'pesan'=>..., 'panggilan'=>row]. */
function sesi_panggil(PDO $pdo, array $order, string $dari, string $jenis): array
{
    if (!in_array($jenis, sesi_jenis_panggilan($order), true)) {
        return ['ok' => false, 'pesan' => 'Layanan ini tidak termasuk panggilan ' . ($jenis === 'video' ? 'video' : 'suara') . '.'];
    }
    if (!sesi_agora_siap($pdo)) {
        return ['ok' => false, 'pesan' => 'Fitur telepon belum diaktifkan admin. Coba lagi nanti.'];
    }
    $sesi = sesi_periksa($pdo, $order);
    if (!sesi_terbuka($order, $sesi)) {
        return ['ok' => false, 'pesan' => sesi_pesan_tertutup($order)];
    }
    if (sesi_terblokir($pdo, $order)) {
        return ['ok' => false, 'pesan' => 'Kamu tidak bisa menelepon akun ini.'];
    }
    $ada = sesi_panggilan_aktif($pdo, (int) $order['id']);
    if ($ada) {
        return ['ok' => true, 'panggilan' => $ada];
    }
    $pdo->prepare("INSERT INTO panggilan (order_id, jenis, pemanggil, status, dibuat_pada) VALUES (?, ?, ?, 'berdering', ?)")
        ->execute([(int) $order['id'], $jenis, $dari, sesi_kini()]);
    $id = (int) $pdo->lastInsertId();

    $ke = $dari === 'talent' ? 'customer' : 'talent';
    $nama = $dari === 'talent' ? (string) $order['talent_name'] : (string) $order['customer_name'];
    sesi_push($pdo, $ke, (int) $order[$ke . '_id'],
        ($jenis === 'video' ? 'Video call' : 'Telepon') . ' masuk',
        $nama . ' menelepon kamu. Buka untuk mengangkat.',
        ['jenis' => 'panggilan', 'tujuan' => 'panggilan', 'order_id' => (int) $order['id'], 'panggilan_id' => $id, 'jenis_panggilan' => $jenis,
         'nama' => $nama, 'dibuat' => time()]);

    $st = $pdo->prepare('SELECT * FROM panggilan WHERE id = ?');
    $st->execute([$id]);
    return ['ok' => true, 'panggilan' => $st->fetch(PDO::FETCH_ASSOC)];
}

/** Ubah status panggilan oleh salah satu pihak: terima / tolak / akhiri. */
function sesi_panggilan_aksi(PDO $pdo, array $order, string $oleh, int $panggilanId, string $aksi): array
{
    $st = $pdo->prepare('SELECT * FROM panggilan WHERE id = ? AND order_id = ? LIMIT 1');
    $st->execute([$panggilanId, (int) $order['id']]);
    $p = $st->fetch(PDO::FETCH_ASSOC);
    if (!$p) {
        return ['ok' => false, 'pesan' => 'Panggilan tidak ditemukan.'];
    }
    $kini = sesi_kini();
    if ($aksi === 'terima') {
        if ($p['pemanggil'] === $oleh) {
            return ['ok' => false, 'pesan' => 'Kamu sendiri yang menelepon.'];
        }
        $up = $pdo->prepare("UPDATE panggilan SET status = 'aktif', diangkat_pada = ? WHERE id = ? AND status = 'berdering'");
        $up->execute([$kini, $panggilanId]);
        if ($up->rowCount() !== 1) {
            return ['ok' => false, 'pesan' => 'Panggilan ini sudah berakhir.'];
        }
        $sesi = sesi_baris($pdo, (int) $order['id']);
        if (empty($sesi['mulai_pada'])) {
            sesi_mulai($pdo, $order);
        }
        sesi_pesan_sistem($pdo, (int) $order['id'], ($p['jenis'] === 'video' ? 'Video call' : 'Telepon') . ' tersambung.');
    } elseif ($aksi === 'tolak') {
        $pdo->prepare("UPDATE panggilan SET status = 'ditolak', selesai_pada = ? WHERE id = ? AND status = 'berdering'")
            ->execute([$kini, $panggilanId]);
    } elseif ($aksi === 'akhiri') {
        $status = $p['status'] === 'berdering' ? 'dibatalkan' : 'selesai';
        $up = $pdo->prepare("UPDATE panggilan SET status = ?, selesai_pada = ? WHERE id = ? AND status IN ('berdering','aktif')");
        $up->execute([$status, $kini, $panggilanId]);
        /* Penelepon membatalkan sebelum diangkat: matikan layar dering di HP lawan. */
        if ($up->rowCount() === 1 && $status === 'dibatalkan') {
            $ke = $p['pemanggil'] === 'talent' ? 'customer' : 'talent';
            sesi_push_senyap($pdo, $ke, (int) $order[$ke . '_id'], ['jenis' => 'panggilan_batal', 'order_id' => (int) $order['id'], 'panggilan_id' => $panggilanId]);
        }
        if ($up->rowCount() === 1 && $p['status'] === 'aktif') {
            $menit = max(1, (int) round((time() - strtotime((string) $p['diangkat_pada'])) / 60));
            sesi_pesan_sistem($pdo, (int) $order['id'], ($p['jenis'] === 'video' ? 'Video call' : 'Telepon') . ' berakhir · ' . $menit . ' menit.');
        }
    } else {
        return ['ok' => false, 'pesan' => 'Aksi tidak dikenal.'];
    }
    $st->execute([$panggilanId, (int) $order['id']]);
    return ['ok' => true, 'panggilan' => $st->fetch(PDO::FETCH_ASSOC)];
}

/* ── Blokir, mengetik, akhiri lebih awal (10 Des 2026) ─────────────────── */

function sesi_terblokir(PDO $pdo, array $order): bool
{
    require_once __DIR__ . '/laporan.php';
    return blokir_akun_ada($pdo, (int) $order['customer_id'], (int) $order['talent_id']);
}

/** Tandai pihak ini sedang mengetik. Dianggap berhenti setelah 6 detik tanpa sinyal baru. */
function sesi_mengetik(PDO $pdo, array $order, string $peran): void
{
    $kolom = $peran === 'talent' ? 'mengetik_talent' : 'mengetik_customer';
    $pdo->prepare("UPDATE sesi_order SET {$kolom} = ? WHERE order_id = ? AND ditutup_pada IS NULL")
        ->execute([sesi_kini(), (int) $order['id']]);
}

function sesi_lawan_mengetik(array $sesi, string $peran): bool
{
    $kolom = $peran === 'talent' ? 'mengetik_customer' : 'mengetik_talent';
    return !empty($sesi[$kolom]) && strtotime((string) $sesi[$kolom]) >= time() - 6;
}

/**
 * Akhiri sesi lebih awal oleh customer atau talent. Order ditandai selesai
 * seperti biasa. Sisa waktunya dicatat; kalau talent yang mengakhiri
 * dengan sisa lebih dari 10 menit, admin dikabari supaya bisa dicek.
 */
function sesi_akhiri_awal(PDO $pdo, array $order, string $oleh): array
{
    $sesi = sesi_periksa($pdo, $order);
    if (!sesi_terbuka($order, $sesi)) {
        return ['ok' => false, 'pesan' => sesi_pesan_tertutup($order)];
    }
    $sisa = !empty($sesi['berakhir_pada']) ? max(0, strtotime((string) $sesi['berakhir_pada']) - time()) : ((int) $order['duration_minutes']) * 60;
    $pdo->prepare('UPDATE sesi_order SET diakhiri_sisa_detik = ? WHERE order_id = ?')->execute([$sisa, (int) $order['id']]);
    sesi_tutup($pdo, $order, $oleh === 'talent' ? 'diakhiri_talent' : 'diakhiri_customer');

    if ($oleh === 'talent' && $sisa > 600) {
        sesi_telegram($pdo, '⚠️ <b>Talent mengakhiri sesi lebih awal</b>  #' . (int) $order['id']
            . "
Talent: <b>" . htmlspecialchars((string) $order['talent_name'], ENT_QUOTES) . '</b>'
            . "
Sisa waktu: " . intdiv($sisa, 60) . ' menit');
    }
    $lawan = $oleh === 'talent' ? 'customer' : 'talent';
    sesi_push($pdo, $lawan, (int) $order[$lawan . '_id'], 'Sesi diakhiri',
        ($oleh === 'talent' ? (string) $order['talent_name'] : (string) $order['customer_name']) . ' mengakhiri sesi lebih awal.',
        ['jenis' => 'chat', 'tujuan' => 'chat', 'order_id' => (int) $order['id']]);
    return ['ok' => true];
}
