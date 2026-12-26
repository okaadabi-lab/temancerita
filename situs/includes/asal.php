<?php
/**
 * Asal order (26 Des 2026, keputusan Oka): dari kanal mana sebuah order datang.
 *
 * Cara kerjanya:
 *  1. Saat pengunjung datang dari luar (Google, Instagram, TikTok, ChatGPT, dst),
 *     namanya disimpan di cookie pertama-pihak `tc_asal` selama 30 hari, bersama
 *     halaman pertama yang dia buka. Datang lagi dari kanal lain = yang terakhir
 *     yang dipakai. Buka langsung atau pindah halaman di dalam situs tidak
 *     mengubah apa pun.
 *  2. Saat order dibuat, isinya disalin ke kolom orders.asal dan orders.asal_halaman.
 *
 * Isi cookie bukan identitas orang: hanya nama kanal, jalur halaman, dan tanggal.
 * Semua fungsi gagal dengan diam. Yang boleh hilang cuma catatannya, bukan ordernya.
 */
require_once __DIR__ . '/ceri.php';

const ASAL_COOKIE = 'tc_asal';
const ASAL_HARI   = 30;

/** Penanda ?src= antarhalaman kita sendiri dan nilai yang bukan kanal. */
const ASAL_BUKAN_KANAL = ['', 'internal', 'langsung', 'event', 'beranda', 'artikel', 'ruangceri', 'curhat', 'kuis', 'komik', 'salin'];

/** Halaman yang dibuka sebagai langkah masuk atau bayar, bukan pintu datang. */
const ASAL_REFERER_ABAIKAN = ['accounts.google', 'midtrans', 'facebook.com/dialog', 'm.facebook.com/dialog'];

/** Kanal dari kunjungan ini, atau '' kalau tidak ada yang perlu dicatat. */
function asal_kanal_sekarang(): string
{
    if (!isset($_GET['src']) && !isset($_GET['utm_source'])) {
        $ref = strtolower((string) ($_SERVER['HTTP_REFERER'] ?? ''));
        foreach (ASAL_REFERER_ABAIKAN as $a) {
            if ($ref !== '' && strpos($ref, $a) !== false) { return ''; }
        }
    }
    $s = ceri_sumber();
    return in_array($s, ASAL_BUKAN_KANAL, true) ? '' : $s;
}

/** Susun isi cookie: kanal|halaman|Ymd. */
function asal_susun(string $kanal, string $halaman, string $tanggal): string
{
    $kanal = substr((string) preg_replace('/[^a-z0-9_-]/', '', strtolower($kanal)), 0, 20);
    $halaman = substr((string) preg_replace('#[^A-Za-z0-9/_.-]#', '', $halaman), 0, 80);
    if (preg_match('#^/talent/\d+#', $halaman)) { $halaman = '/talent/*'; }
    return $kanal . '|' . ($halaman !== '' ? $halaman : '/') . '|' . $tanggal;
}

/** Baca isi cookie. Cookie bisa diubah pengunjung, jadi bentuknya diperiksa ketat. */
function asal_urai(string $isi): ?array
{
    if (!preg_match('#^([a-z0-9_-]{1,20})\|(/[A-Za-z0-9/_.*-]{0,80})\|(\d{8})$#D', $isi, $m)) { return null; }
    if (in_array($m[1], ASAL_BUKAN_KANAL, true)) { return null; }
    return ['kanal' => $m[1], 'halaman' => $m[2], 'tanggal' => $m[3]];
}

/** Dipanggil header.php sebelum keluaran pertama. */
function asal_catat(): void
{
    try {
        if (PHP_SAPI === 'cli' || headers_sent() || ($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET' || ceri_bot()) { return; }
        $kanal = asal_kanal_sekarang();
        if ($kanal === '') { return; }
        $jalur = (string) (parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/');
        $isi = asal_susun($kanal, $jalur, ceri_sekarang()->format('Ymd'));
        setcookie(ASAL_COOKIE, $isi, [
            'expires'  => time() + ASAL_HARI * 86400,
            'path'     => '/',
            'secure'   => true,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        $_COOKIE[ASAL_COOKIE] = $isi;
    } catch (Throwable $e) {
        // diam
    }
}

/** Tambah kolom asal di tabel orders sekali saja. */
function asal_siap(PDO $pdo): bool
{
    static $siap = null;
    if ($siap !== null) { return $siap; }
    try {
        $pdo->query('SELECT asal, asal_halaman FROM orders LIMIT 0');
        return $siap = true;
    } catch (Throwable $e) {
    }
    foreach (['asal VARCHAR(20) NULL', 'asal_halaman VARCHAR(120) NULL'] as $k) {
        try { $pdo->exec('ALTER TABLE orders ADD COLUMN ' . $k); } catch (Throwable $e) { }
    }
    try {
        $pdo->query('SELECT asal, asal_halaman FROM orders LIMIT 0');
        return $siap = true;
    } catch (Throwable $e) {
        return $siap = false;
    }
}

/**
 * Simpan asal ke order yang baru dibuat. $paksa diisi 'aplikasi' untuk order dari
 * aplikasi HP. Order yang sudah punya catatan asal tidak ditimpa.
 */
function asal_simpan(PDO $pdo, int $orderId, string $paksa = ''): bool
{
    try {
        if ($orderId < 1 || !asal_siap($pdo)) { return false; }
        $a = $paksa !== ''
            ? ['kanal' => $paksa, 'halaman' => null]
            : (asal_urai((string) ($_COOKIE[ASAL_COOKIE] ?? '')) ?? ['kanal' => 'langsung', 'halaman' => null]);
        $st = $pdo->prepare('UPDATE orders SET asal = ?, asal_halaman = ? WHERE id = ? AND asal IS NULL');
        $st->execute([$a['kanal'], $a['halaman'], $orderId]);
        return $st->rowCount() > 0;
    } catch (Throwable $e) {
        return false;
    }
}

/** Nama kanal yang enak dibaca di panel. */
function asal_label(?string $kanal): string
{
    $kanal = (string) $kanal;
    if ($kanal === '') { return 'Sebelum dicatat'; }
    $nama = [
        'google' => 'Google', 'search' => 'Mesin pencari lain', 'instagram' => 'Instagram', 'bio' => 'Link bio',
        'tiktok' => 'TikTok', 'youtube' => 'YouTube', 'facebook' => 'Facebook', 'whatsapp' => 'WhatsApp',
        'chatgptcom' => 'ChatGPT', 'x' => 'X (Twitter)', 'threads' => 'Threads', 'linktree' => 'Linktree',
        'lain' => 'Situs lain', 'langsung' => 'Buka langsung', 'aplikasi' => 'Aplikasi HP',
    ];
    if (isset($nama[$kanal])) { return $nama[$kanal]; }
    if (strpos($kanal, 'ads_') === 0) { return 'Iklan (' . substr($kanal, 4) . ')'; }
    return $kanal;
}

/**
 * Rekap order per kanal sejak $mulai (Y-m-d). 'dibayar' = pending atau completed.
 * 'baru' = order dibayar pertama dari customer itu, jadi terlihat kanal mana yang
 * membawa orang baru dan mana yang cuma dipakai pelanggan lama.
 *
 * @return array<int, array{asal:string, dibuat:int, dibayar:int, baru:int, nilai:int}>
 */
function asal_rekap(PDO $pdo, string $mulai, string $kolom = 'asal'): array
{
    if (!asal_siap($pdo)) { return []; }
    $kolom = $kolom === 'asal_halaman' ? 'asal_halaman' : 'asal';
    $st = $pdo->prepare(
        "SELECT COALESCE(o.$kolom, '') AS asal,
                COUNT(*) AS dibuat,
                SUM(CASE WHEN o.status IN ('pending', 'completed') THEN 1 ELSE 0 END) AS dibayar,
                SUM(CASE WHEN o.status IN ('pending', 'completed') AND NOT EXISTS (
                        SELECT 1 FROM orders l WHERE l.customer_id = o.customer_id AND l.id < o.id AND l.status IN ('pending', 'completed')
                    ) THEN 1 ELSE 0 END) AS baru,
                SUM(CASE WHEN o.status IN ('pending', 'completed') THEN o.total_price ELSE 0 END) AS nilai
           FROM orders o
          WHERE o.created_at >= ?
          GROUP BY COALESCE(o.$kolom, '')
          ORDER BY dibayar DESC, dibuat DESC"
    );
    $st->execute([$mulai . ' 00:00:00']);
    return array_map(static fn (array $r): array => [
        'asal' => (string) $r['asal'], 'dibuat' => (int) $r['dibuat'], 'dibayar' => (int) $r['dibayar'],
        'baru' => (int) $r['baru'], 'nilai' => (int) $r['nilai'],
    ], $st->fetchAll(PDO::FETCH_ASSOC));
}
