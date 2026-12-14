<?php
/**
 * Mood harian (12 Des 2026).
 *
 * Satu catatan per akun per hari: skor 1 sampai 5 dan catatan pendek
 * opsional. Mengisi lagi di hari yang sama menimpa catatan hari itu.
 * Catatan ini pribadi: hanya pemilik akun yang bisa membacanya, talent dan
 * admin tidak ditampilkan apa pun. Dihapus saat pemilik meminta hapus akun.
 */

declare(strict_types=1);

const MOOD_LABEL = [
    1 => 'Berat banget',
    2 => 'Kurang baik',
    3 => 'Biasa saja',
    4 => 'Baik',
    5 => 'Senang sekali',
];
const MOOD_CATATAN_MAKS = 300;

function mood_siap(PDO $pdo): bool
{
    static $siap = [];
    $k = spl_object_id($pdo);
    if (isset($siap[$k])) {
        return $siap[$k];
    }
    try {
        $pdo->query('SELECT id FROM mood_harian LIMIT 0');
        return $siap[$k] = true;
    } catch (Throwable $e) {
    }
    try {
        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
            $pdo->exec("CREATE TABLE IF NOT EXISTS mood_harian (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                peran VARCHAR(10) NOT NULL,
                akun_id INT UNSIGNED NOT NULL,
                tanggal DATE NOT NULL,
                skor TINYINT UNSIGNED NOT NULL,
                catatan VARCHAR(300) NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                UNIQUE KEY uq_mood_hari (peran, akun_id, tanggal)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        } else {
            $pdo->exec('CREATE TABLE IF NOT EXISTS mood_harian (id INTEGER PRIMARY KEY AUTOINCREMENT, peran TEXT NOT NULL, akun_id INTEGER NOT NULL,
                tanggal TEXT NOT NULL, skor INTEGER NOT NULL, catatan TEXT NULL, created_at TEXT NOT NULL, updated_at TEXT NOT NULL,
                UNIQUE (peran, akun_id, tanggal))');
        }
        return $siap[$k] = true;
    } catch (Throwable $e) {
        error_log('[mood] tabel gagal dibuat: ' . $e->getMessage());
        return $siap[$k] = false;
    }
}

/**
 * Simpan mood hari ini (menimpa kalau sudah ada).
 *
 * @return array{ok:bool, error:?string}
 */
function mood_simpan(PDO $pdo, string $peran, int $akunId, int $skor, string $catatan = '', ?string $tanggal = null): array
{
    if (!isset(MOOD_LABEL[$skor])) {
        return ['ok' => false, 'error' => 'Pilih salah satu dari lima mood.'];
    }
    if (!mood_siap($pdo)) {
        return ['ok' => false, 'error' => 'Mood tracker sedang disiapkan. Coba lagi sebentar.'];
    }
    $catatan = trim(preg_replace('/\s+/u', ' ', $catatan) ?? '');
    $catatan = $catatan === '' ? null : mb_substr($catatan, 0, MOOD_CATATAN_MAKS);
    $tanggal = $tanggal ?? date('Y-m-d');
    $kini = date('Y-m-d H:i:s');
    $up = $pdo->prepare('UPDATE mood_harian SET skor = ?, catatan = ?, updated_at = ? WHERE peran = ? AND akun_id = ? AND tanggal = ?');
    $up->execute([$skor, $catatan, $kini, $peran, $akunId, $tanggal]);
    if ($up->rowCount() === 0) {
        try {
            $pdo->prepare('INSERT INTO mood_harian (peran, akun_id, tanggal, skor, catatan, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?)')
                ->execute([$peran, $akunId, $tanggal, $skor, $catatan, $kini, $kini]);
        } catch (PDOException $e) {
            /* Dua ketukan bersamaan: baris hari ini baru saja dibuat. */
            $up->execute([$skor, $catatan, $kini, $peran, $akunId, $tanggal]);
        }
    }
    return ['ok' => true, 'error' => null];
}

/** Catatan mood $hari hari terakhir, terbaru dulu. */
function mood_riwayat(PDO $pdo, string $peran, int $akunId, int $hari = 30): array
{
    if (!mood_siap($pdo)) {
        return [];
    }
    $hari = max(1, min(366, $hari));
    $st = $pdo->prepare('SELECT tanggal, skor, catatan FROM mood_harian WHERE peran = ? AND akun_id = ? AND tanggal >= ? ORDER BY tanggal DESC');
    $st->execute([$peran, $akunId, date('Y-m-d', strtotime('-' . ($hari - 1) . ' days'))]);
    return array_map(static fn ($r) => [
        'tanggal' => (string) $r['tanggal'],
        'skor'    => (int) $r['skor'],
        'label'   => MOOD_LABEL[(int) $r['skor']] ?? '',
        'catatan' => $r['catatan'] !== null ? (string) $r['catatan'] : null,
    ], $st->fetchAll(PDO::FETCH_ASSOC));
}

/**
 * Ringkasan untuk kartu: rata-rata, beruntun (hari berturut-turut sampai
 * hari ini atau kemarin), dan mood yang paling sering.
 */
function mood_ringkas(array $riwayat): array
{
    if (!$riwayat) {
        return ['rata' => null, 'beruntun' => 0, 'tersering' => null, 'jumlah' => 0];
    }
    $skor = array_column($riwayat, 'skor');
    $hitung = array_count_values($skor);
    arsort($hitung);
    $ada = array_flip(array_column($riwayat, 'tanggal'));
    $hari = isset($ada[date('Y-m-d')]) ? time() : strtotime('-1 day');
    $beruntun = 0;
    while (isset($ada[date('Y-m-d', $hari)])) {
        $beruntun++;
        $hari = strtotime('-1 day', $hari);
    }
    return [
        'rata'      => round(array_sum($skor) / count($skor), 1),
        'beruntun'  => $beruntun,
        'tersering' => (int) array_key_first($hitung),
        'jumlah'    => count($skor),
    ];
}

function mood_hapus_akun(PDO $pdo, string $peran, int $akunId): void
{
    try {
        $pdo->prepare('DELETE FROM mood_harian WHERE peran = ? AND akun_id = ?')->execute([$peran, $akunId]);
    } catch (Throwable $e) {
    }
}
