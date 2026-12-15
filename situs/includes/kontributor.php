<?php
/**
 * Top contributor bulanan di profil talent (15 Des 2026).
 *
 * Keputusan oka: 3 customer dengan TOTAL BELANJA terbesar ke talent itu
 * pada bulan berjalan (WIB). Total = pesanan yang dibayar dan tidak
 * dibatalkan/direfund + tip + perpanjang sesi pada pesanan yang tidak
 * dibatalkan. Nama disamarkan (Bu**i), nominal tidak pernah ditampilkan.
 * Customer bisa menyembunyikan diri lewat customers.sembunyi_kontributor.
 *
 * Tanpa cache: kuerinya hanya menyentuh pesanan satu talent dalam satu
 * bulan (indeks talent_id), dan customer yang baru menyembunyikan diri
 * langsung hilang dari profil.
 */

const KONTRIBUTOR_JUMLAH = 3;

/** Kolom sembunyi_kontributor di customers, dibuat saat pertama dipakai. */
function kontributor_siap(PDO $pdo): bool
{
    static $siap = null;
    if ($siap !== null) { return $siap; }
    try {
        $pdo->query('SELECT sembunyi_kontributor FROM customers LIMIT 0');
        return $siap = true;
    } catch (Throwable $e) {
    }
    try {
        $pdo->exec('ALTER TABLE customers ADD COLUMN sembunyi_kontributor TINYINT(1) NOT NULL DEFAULT 0');
        return $siap = true;
    } catch (Throwable $e) {
        error_log('[kontributor] kolom gagal: ' . $e->getMessage());
        return $siap = false;
    }
}

/**
 * Samarkan nama: huruf pertama dua, tengah bintang, huruf terakhir.
 * "Budi" -> "Bu*i", "Budi Santoso" -> "Bu*******o", "Al" -> "A*".
 */
function kontributor_samar(string $nama): string
{
    $nama = trim(preg_replace('/\s+/u', ' ', $nama) ?? '');
    $n = mb_strlen($nama);
    if ($n === 0) { return 'Anonim'; }
    if ($n <= 2) { return mb_substr($nama, 0, 1) . '*'; }
    if ($n === 3) { return mb_substr($nama, 0, 1) . '*' . mb_substr($nama, -1); }
    $tengah = min($n - 3, 8);
    return mb_substr($nama, 0, 2) . str_repeat('*', $tengah) . mb_substr($nama, -1);
}

/** Rentang bulan berjalan (WIB): [awal, awal bulan depan). */
function kontributor_bulan(?int $waktu = null): array
{
    $t = $waktu ?? time();
    $awal = date('Y-m-01 00:00:00', $t);
    $depan = date('Y-m-01 00:00:00', strtotime('+1 month', strtotime($awal)));
    return [$awal, $depan];
}

/**
 * Top contributor talent ini bulan ini.
 *
 * @return list<array{peringkat:int, nama:string}>
 */
function kontributor_top(PDO $pdo, int $talentId, ?int $waktu = null): array
{
    if ($talentId <= 0 || !kontributor_siap($pdo)) {
        return [];
    }
    [$awal, $depan] = kontributor_bulan($waktu);
    $adaTambahan = true;
    try {
        $pdo->query('SELECT id FROM order_tambahan LIMIT 0');
    } catch (Throwable $e) {
        $adaTambahan = false;
    }

    $sqlTambahan = $adaTambahan
        ? "UNION ALL
           SELECT a.customer_id, a.jumlah AS nilai
             FROM order_tambahan a JOIN orders o2 ON o2.id = a.order_id
            WHERE a.talent_id = ? AND a.created_at >= ? AND a.created_at < ?
              AND o2.status IN ('pending', 'completed')"
        : '';
    $st = $pdo->prepare(
        "SELECT x.customer_id, SUM(x.nilai) AS total, c.name, c.sembunyi_kontributor
           FROM (
                SELECT o.customer_id, o.total_price AS nilai
                  FROM orders o
                 WHERE o.talent_id = ? AND o.paid_at >= ? AND o.paid_at < ?
                   AND o.status IN ('pending', 'completed')
                $sqlTambahan
           ) x
           JOIN customers c ON c.id = x.customer_id
          GROUP BY x.customer_id, c.name, c.sembunyi_kontributor
          ORDER BY total DESC, x.customer_id ASC
          LIMIT 20"
    );
    $param = [$talentId, $awal, $depan];
    if ($adaTambahan) {
        array_push($param, $talentId, $awal, $depan);
    }
    $st->execute($param);

    $isi = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $b) {
        if ((int) $b['sembunyi_kontributor'] === 1 || (int) $b['total'] <= 0) {
            continue;
        }
        $isi[] = ['peringkat' => count($isi) + 1, 'nama' => kontributor_samar((string) $b['name'])];
        if (count($isi) >= KONTRIBUTOR_JUMLAH) {
            break;
        }
    }

    return $isi;
}

/** Ubah pilihan tampil/sembunyi customer. */
function kontributor_atur(PDO $pdo, int $customerId, bool $tampil): bool
{
    if (!kontributor_siap($pdo)) {
        return false;
    }
    $pdo->prepare('UPDATE customers SET sembunyi_kontributor = ? WHERE id = ?')->execute([$tampil ? 0 : 1, $customerId]);
    return true;
}
