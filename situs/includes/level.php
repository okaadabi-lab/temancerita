<?php
/**
 * Level bagi hasil talent.
 *
 * Aturannya sederhana dan sengaja dibuat bisa diubah admin tanpa menyentuh kode:
 *  - Omzet dihitung dari order yang selesai dalam TAHUN BERJALAN (1 Januari sampai
 *    31 Desember). Tiap 1 Januari hitungannya mulai dari nol lagi.
 *  - Omzet berarti harga yang dibayar customer, bukan bagian talent.
 *  - Naik level butuh omzet DAN mutu: rating minimal dan tingkat pembatalan maksimal.
 *  - Rating baru diperhitungkan setelah minimal 3 ulasan, supaya talent baru tidak
 *    tertahan cuma karena customernya belum ada yang sempat memberi bintang.
 *  - Persentase yang berlaku untuk sebuah order dibekukan ke baris order saat order
 *    dibuat (kolom talent_persen), jadi riwayat pendapatan tidak berubah ketika
 *    talent naik atau turun level belakangan.
 *
 * Fitur ini terkunci untuk talent yang belum disetujui. Kartunya tetap tampil di
 * dashboard supaya mereka tahu ada yang menunggu, tapi hitungannya belum jalan.
 */

const LEVEL_KUNCI_SETELAN = 'level_aturan';
const LEVEL_MIN_ULASAN = 3;

/** Aturan bawaan, dipakai kalau admin belum pernah mengubahnya. */
function level_aturan_bawaan(): array
{
    return [
        ['kode' => 'silver',   'nama' => 'Silver',   'talent' => 65, 'omzet' => 0,        'rating' => 0,   'batal_maks' => 100, 'warna' => '#C0C8D8'],
        ['kode' => 'gold',     'nama' => 'Gold',     'talent' => 70, 'omzet' => 1000000,  'rating' => 4.3, 'batal_maks' => 15,  'warna' => '#F5C542'],
        ['kode' => 'platinum', 'nama' => 'Platinum', 'talent' => 75, 'omzet' => 5000000,  'rating' => 4.5, 'batal_maks' => 10,  'warna' => '#9FD8E8'],
        ['kode' => 'diamond',  'nama' => 'Diamond',  'talent' => 80, 'omzet' => 15000000, 'rating' => 4.7, 'batal_maks' => 5,   'warna' => '#B9A5FF'],
    ];
}

/**
 * Membersihkan aturan dari admin supaya bentuknya selalu bisa dipercaya:
 * urut dari omzet terkecil, level pertama selalu omzet 0, angka dalam batas wajar.
 */
function level_aturan_bersihkan(array $mentah): array
{
    $bawaan = level_aturan_bawaan();
    $hasil = [];
    foreach ($mentah as $i => $r) {
        if (!is_array($r)) {
            continue;
        }
        $dasar = $bawaan[$i] ?? $bawaan[count($bawaan) - 1];
        $nama = trim((string) ($r['nama'] ?? $dasar['nama']));
        $hasil[] = [
            'kode'       => preg_replace('/[^a-z0-9_]/', '', strtolower((string) ($r['kode'] ?? $dasar['kode']))) ?: $dasar['kode'],
            'nama'       => $nama !== '' ? mb_substr($nama, 0, 30) : $dasar['nama'],
            'talent'     => max(1, min(100, (int) ($r['talent'] ?? $dasar['talent']))),
            'omzet'      => max(0, (int) ($r['omzet'] ?? $dasar['omzet'])),
            'rating'     => max(0, min(5, round((float) ($r['rating'] ?? $dasar['rating']), 1))),
            'batal_maks' => max(0, min(100, (int) ($r['batal_maks'] ?? $dasar['batal_maks']))),
            'warna'      => preg_match('/^#[0-9A-Fa-f]{6}$/', (string) ($r['warna'] ?? '')) ? strtoupper((string) $r['warna']) : $dasar['warna'],
        ];
    }
    if (count($hasil) < 2) {
        return $bawaan;
    }
    usort($hasil, fn($a, $b) => $a['omzet'] <=> $b['omzet']);
    $hasil[0]['omzet'] = 0;

    return array_values($hasil);
}

/** Aturan yang sedang berlaku, dari app_settings atau bawaan. */
function level_aturan(PDO $pdo): array
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }
    $mentah = null;
    try {
        $st = $pdo->prepare('SELECT setting_value FROM app_settings WHERE setting_key = ?');
        $st->execute([LEVEL_KUNCI_SETELAN]);
        $isi = $st->fetchColumn();
        if ($isi !== false && $isi !== null && $isi !== '') {
            $mentah = json_decode((string) $isi, true);
        }
    } catch (Throwable $e) {
        $mentah = null;
    }
    $cache = is_array($mentah) ? level_aturan_bersihkan($mentah) : level_aturan_bawaan();

    return $cache;
}

function level_aturan_simpan(PDO $pdo, array $aturan): array
{
    $bersih = level_aturan_bersihkan($aturan);
    $st = $pdo->prepare('INSERT INTO app_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)');
    $st->execute([LEVEL_KUNCI_SETELAN, json_encode($bersih, JSON_UNESCAPED_UNICODE)]);

    return $bersih;
}

/**
 * Angka mentah seorang talent pada satu tahun.
 *
 * @return array{tahun:int, omzet:int, sesi:int, batal:int, batal_persen:float, rating:float, ulasan:int}
 */
function level_statistik(PDO $pdo, int $talentId, ?int $tahun = null): array
{
    $tahun = $tahun ?? (int) date('Y');
    $awal = $tahun . '-01-01 00:00:00';
    $akhir = ($tahun + 1) . '-01-01 00:00:00';

    /* Refund karena ngobrol tidak cocok (dibatalkan_oleh = 'refund', 19 Nov
       2026) juga bukan pembatalan talent.
       Order yang talentnya diganti admin TANPA hukuman (dibatalkan_oleh =
       'admin') tidak dihitung sebagai pembatalan talent. Kolomnya baru ada
       sejak 16 Nov 2026, jadi kueri lama dipakai kalau belum dimigrasi. */
    $kueri = static fn (string $batal): string =>
        "SELECT
            COALESCE(SUM(CASE WHEN status = 'completed' THEN COALESCE(harga_asli, total_price) ELSE 0 END), 0) AS omzet,
            SUM(status = 'completed') AS sesi,
            SUM(" . $batal . ") AS batal
         FROM orders
         WHERE talent_id = ?
           AND COALESCE(completed_at, created_at) >= ? AND COALESCE(completed_at, created_at) < ?";
    try {
        $st = $pdo->prepare($kueri("status = 'cancelled' AND COALESCE(dibatalkan_oleh, 'talent') NOT IN ('admin', 'refund')"));
        $st->execute([$talentId, $awal, $akhir]);
    } catch (Throwable $e) {
        $st = $pdo->prepare($kueri("status = 'cancelled'"));
        $st->execute([$talentId, $awal, $akhir]);
    }
    $o = $st->fetch(PDO::FETCH_ASSOC) ?: [];

    $rt = $pdo->prepare('SELECT COUNT(*) AS n, COALESCE(AVG(rating), 0) AS rata FROM ratings WHERE talent_id = ?');
    $rt->execute([$talentId]);
    $r = $rt->fetch(PDO::FETCH_ASSOC) ?: [];

    $sesi = (int) ($o['sesi'] ?? 0);
    $batal = (int) ($o['batal'] ?? 0);
    $dasar = $sesi + $batal;

    return [
        'tahun'        => $tahun,
        'omzet'        => (int) ($o['omzet'] ?? 0),
        'sesi'         => $sesi,
        'batal'        => $batal,
        'batal_persen' => $dasar > 0 ? round($batal / $dasar * 100, 1) : 0.0,
        'rating'       => round((float) ($r['rata'] ?? 0), 2),
        'ulasan'       => (int) ($r['n'] ?? 0),
    ];
}

/**
 * level_statistik() untuk banyak talent sekaligus: dua kueri GROUP BY, bukan
 * dua kueri per talent. Halaman admin Level dulu menjalankan sekitar empat
 * kueri per talent (sebaran plus daftar), jadi 170 talent berarti hampir 700
 * kueri ke tabel orders setiap kali halamannya dibuka.
 *
 * @param int[] $ids
 * @return array<int, array> id talent => sama seperti level_statistik()
 */
function level_statistik_banyak(PDO $pdo, array $ids, ?int $tahun = null): array
{
    $tahun = $tahun ?? (int) date('Y');
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn ($i) => $i > 0)));
    $hasil = [];
    foreach ($ids as $id) {
        $hasil[$id] = ['tahun' => $tahun, 'omzet' => 0, 'sesi' => 0, 'batal' => 0, 'batal_persen' => 0.0, 'rating' => 0.0, 'ulasan' => 0];
    }
    if (!$ids) {
        return $hasil;
    }
    $awal = $tahun . '-01-01 00:00:00';
    $akhir = ($tahun + 1) . '-01-01 00:00:00';
    $kueri = static fn (string $batal, string $daftar): string =>
        "SELECT talent_id,
            COALESCE(SUM(CASE WHEN status = 'completed' THEN COALESCE(harga_asli, total_price) ELSE 0 END), 0) AS omzet,
            SUM(status = 'completed') AS sesi,
            SUM(" . $batal . ") AS batal
         FROM orders
         WHERE talent_id IN (" . $daftar . ")
           AND COALESCE(completed_at, created_at) >= ? AND COALESCE(completed_at, created_at) < ?
         GROUP BY talent_id";
    foreach (array_chunk($ids, 500) as $potong) {
        $daftar = implode(',', $potong);
        try {
            $st = $pdo->prepare($kueri("status = 'cancelled' AND COALESCE(dibatalkan_oleh, 'talent') NOT IN ('admin', 'refund')", $daftar));
            $st->execute([$awal, $akhir]);
        } catch (Throwable $e) {
            $st = $pdo->prepare($kueri("status = 'cancelled'", $daftar));
            $st->execute([$awal, $akhir]);
        }
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $o) {
            $id = (int) $o['talent_id'];
            $sesi = (int) $o['sesi'];
            $batal = (int) $o['batal'];
            $dasar = $sesi + $batal;
            $hasil[$id]['omzet'] = (int) $o['omzet'];
            $hasil[$id]['sesi'] = $sesi;
            $hasil[$id]['batal'] = $batal;
            $hasil[$id]['batal_persen'] = $dasar > 0 ? round($batal / $dasar * 100, 1) : 0.0;
        }
        $rt = $pdo->query('SELECT talent_id, COUNT(*) AS n, COALESCE(AVG(rating), 0) AS rata FROM ratings WHERE talent_id IN (' . $daftar . ') GROUP BY talent_id');
        foreach ($rt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $id = (int) $r['talent_id'];
            $hasil[$id]['rating'] = round((float) $r['rata'], 2);
            $hasil[$id]['ulasan'] = (int) $r['n'];
        }
    }
    return $hasil;
}

/**
 * Memeriksa satu level terhadap angka talent.
 *
 * @return array{lolos:bool, syarat:list<array{label:string, ok:bool, nilai:string}>}
 */
function level_periksa(array $level, array $stat): array
{
    $syarat = [];

    $okOmzet = $stat['omzet'] >= $level['omzet'];
    $syarat[] = ['label' => 'Omzet tahun ini ' . format_rupiah($level['omzet']), 'ok' => $okOmzet, 'nilai' => format_rupiah($stat['omzet'])];

    if ($level['rating'] > 0) {
        /* Rating baru dipakai kalau ulasannya sudah cukup untuk dipercaya. */
        $cukup = $stat['ulasan'] >= LEVEL_MIN_ULASAN;
        $okRating = !$cukup || $stat['rating'] >= $level['rating'];
        $syarat[] = [
            'label' => 'Rating minimal ' . number_format($level['rating'], 1, ',', '.'),
            'ok'    => $okRating,
            'nilai' => $cukup ? number_format($stat['rating'], 1, ',', '.') : 'belum ' . LEVEL_MIN_ULASAN . ' ulasan, dianggap lolos',
        ];
    }

    if ($level['batal_maks'] < 100) {
        $okBatal = $stat['batal_persen'] <= $level['batal_maks'];
        $syarat[] = [
            'label' => 'Pembatalan maksimal ' . $level['batal_maks'] . '%',
            'ok'    => $okBatal,
            'nilai' => number_format($stat['batal_persen'], 1, ',', '.') . '%',
        ];
    }

    $lolos = true;
    foreach ($syarat as $s) {
        if (!$s['ok']) {
            $lolos = false;
            break;
        }
    }

    return ['lolos' => $lolos, 'syarat' => $syarat];
}

/**
 * Level yang berlaku untuk seorang talent sekarang, plus jarak ke level berikutnya.
 *
 * Level tertinggi yang SEMUA syaratnya terpenuhi itulah yang berlaku. Kalau ada
 * level di tengah yang gagal syarat mutunya, level di atasnya juga tidak dihitung,
 * jadi tidak mungkin loncat lewat level yang gagal.
 */
function level_talent(PDO $pdo, int $talentId, ?int $tahun = null, ?array $stat = null): array
{
    $aturan = level_aturan($pdo);
    $stat = $stat ?? level_statistik($pdo, $talentId, $tahun);

    $sekarang = 0;
    $periksaTiap = [];
    foreach ($aturan as $i => $lv) {
        $p = level_periksa($lv, $stat);
        $periksaTiap[$i] = $p;
        if ($i === 0 || $p['lolos']) {
            if ($i === 0 || $sekarang === $i - 1) {
                $sekarang = $i;
            }
        }
    }

    $berikut = $aturan[$sekarang + 1] ?? null;
    $kurang = $berikut ? max(0, $berikut['omzet'] - $stat['omzet']) : 0;
    $rentang = $berikut ? max(1, $berikut['omzet'] - $aturan[$sekarang]['omzet']) : 1;
    $persen = $berikut ? (int) round(min(100, max(0, ($stat['omzet'] - $aturan[$sekarang]['omzet']) / $rentang * 100))) : 100;

    return [
        'indeks'      => $sekarang,
        'level'       => $aturan[$sekarang],
        'berikut'     => $berikut,
        'syarat'      => $berikut ? $periksaTiap[$sekarang + 1]['syarat'] : [],
        'kurang'      => $kurang,
        'progres'     => $persen,
        'stat'        => $stat,
        'aturan'      => $aturan,
        'talent'      => $aturan[$sekarang]['talent'],
        'platform'    => 100 - $aturan[$sekarang]['talent'],
    ];
}

/** Persentase bagian talent untuk order baru, dibekukan saat order dibuat. */
function level_persen_untuk_order(PDO $pdo, int $talentId): int
{
    try {
        return (int) level_talent($pdo, $talentId)['talent'];
    } catch (Throwable $e) {
        return (int) level_aturan_bawaan()[0]['talent'];
    }
}

/** Bagian talent dari satu order, memakai persen yang dibekukan di baris order. */
function level_bagian_talent(array $order, int $persenCadangan = 65): int
{
    $persen = isset($order['talent_persen']) && $order['talent_persen'] !== null ? (int) $order['talent_persen'] : $persenCadangan;

    /* Bagian talent dari harga asli. Potongan level customer ditanggung TemanCerita. */
    $dasar = isset($order['harga_asli']) && $order['harga_asli'] !== null ? (int) $order['harga_asli'] : (int) ($order['total_price'] ?? 0);

    return (int) round($dasar * $persen / 100);
}

/** Ringkasan jumlah talent di tiap level tahun ini, untuk halaman admin. */
function level_sebaran(PDO $pdo, ?int $tahun = null): array
{
    $aturan = level_aturan($pdo);
    $sebaran = array_fill(0, count($aturan), 0);
    $ids = array_map('intval', $pdo->query('SELECT id FROM talents WHERE is_approved = 1')->fetchAll(PDO::FETCH_COLUMN));
    $statPeta = level_statistik_banyak($pdo, $ids, $tahun);
    foreach ($ids as $id) {
        $sebaran[level_talent($pdo, $id, $tahun, $statPeta[$id] ?? null)['indeks']]++;
    }

    return $sebaran;
}
