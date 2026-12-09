<?php
/**
 * Nyawa talent (16 Nov 2026).
 *
 * Tiap talent punya 3 nyawa. Membatalkan order yang SUDAH DIBAYAR customer
 * mengurangi satu nyawa. Customer hanya bisa memesan talent yang sedang
 * online, jadi order yang sudah dibayar selalu berarti talent itu sendiri yang
 * menyatakan siap menerima order. Karena itu mematikan status online dulu
 * lalu membatalkan tidak menyelamatkan nyawanya.
 *
 * Nyawa habis: akun ditangguhkan. Profil hilang dari situs dan status online
 * tidak bisa dinyalakan sampai admin memulihkan.
 *
 * Pulih sendiri: 1 nyawa tiap 30 hari tanpa pembatalan, sampai penuh. Selama
 * ditangguhkan nyawa tidak pulih sendiri, itu keputusan admin.
 *
 * Semua fungsi di sini aman dipanggil sebelum migrasi SQL dijalankan: kalau
 * kolomnya belum ada, talent dianggap bernyawa penuh dan tidak ada yang
 * dikurangi, jadi pemasangan berkas lebih dulu daripada SQL tidak merusak
 * dashboard.
 */

const NYAWA_MAKS = 3;
const NYAWA_HARI_PULIH = 30;

/** Kolom nyawa sudah ada di database? Diperiksa sekali per permintaan. */
function nyawa_siap(PDO $pdo): bool
{
    static $siap = null;
    if ($siap === null) {
        try {
            $pdo->query('SELECT nyawa, nyawa_pulih_dari, ditangguhkan_pada, mode_online FROM talents LIMIT 0');
            $pdo->query('SELECT id FROM nyawa_log LIMIT 0');
            $siap = true;
        } catch (Throwable $e) {
            $siap = false;
        }
    }
    return $siap;
}

function nyawa_catat(PDO $pdo, int $talentId, ?int $orderId, int $perubahan, int $sisa, string $alasan, string $oleh = 'sistem'): void
{
    try {
        $pdo->prepare('INSERT INTO nyawa_log (talent_id, order_id, perubahan, sisa, alasan, oleh, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)')
            ->execute([$talentId, $orderId, $perubahan, $sisa, mb_substr($alasan, 0, 160), mb_substr($oleh, 0, 80), date('Y-m-d H:i:s')]);
    } catch (Throwable $e) {
        error_log('[nyawa] gagal mencatat: ' . $e->getMessage());
    }
}

/**
 * Keadaan nyawa seorang talent, sesudah pemulihan 30 harian diterapkan.
 *
 * @return array{nyawa:int, maks:int, ditangguhkan:bool, ditangguhkan_pada:?string, pulih_berikut:?string}
 */
function nyawa_status(PDO $pdo, int $talentId, ?int $kini = null): array
{
    $penuh = ['nyawa' => NYAWA_MAKS, 'maks' => NYAWA_MAKS, 'ditangguhkan' => false, 'ditangguhkan_pada' => null, 'pulih_berikut' => null];
    if (!nyawa_siap($pdo)) {
        return $penuh;
    }
    $st = $pdo->prepare('SELECT nyawa, nyawa_pulih_dari, ditangguhkan_pada FROM talents WHERE id = ?');
    $st->execute([$talentId]);
    $t = $st->fetch(PDO::FETCH_ASSOC);
    if (!$t) {
        return $penuh;
    }
    return nyawa_status_dari_baris($pdo, $talentId, $t, $kini);
}

/**
 * Keadaan nyawa banyak talent sekaligus, satu kueri. Dipakai halaman admin
 * Talent Aktif: dulu nyawa_status() dipanggil per kartu, jadi 170 talent
 * berarti 170 kueri tambahan setiap kali halamannya dibuka.
 *
 * @param int[] $ids
 * @return array<int, array> id talent => sama seperti nyawa_status()
 */
function nyawa_status_banyak(PDO $pdo, array $ids, ?int $kini = null): array
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn ($i) => $i > 0)));
    $hasil = [];
    $penuh = ['nyawa' => NYAWA_MAKS, 'maks' => NYAWA_MAKS, 'ditangguhkan' => false, 'ditangguhkan_pada' => null, 'pulih_berikut' => null];
    if (!$ids) {
        return $hasil;
    }
    if (!nyawa_siap($pdo)) {
        return array_fill_keys($ids, $penuh);
    }
    foreach (array_chunk($ids, 500) as $potong) {
        $st = $pdo->query('SELECT id, nyawa, nyawa_pulih_dari, ditangguhkan_pada FROM talents WHERE id IN (' . implode(',', $potong) . ')');
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $t) {
            $hasil[(int) $t['id']] = nyawa_status_dari_baris($pdo, (int) $t['id'], $t, $kini);
        }
    }
    foreach ($ids as $id) {
        $hasil[$id] = $hasil[$id] ?? $penuh;
    }
    return $hasil;
}

/** Inti perhitungan nyawa dari satu baris talents (nyawa, nyawa_pulih_dari, ditangguhkan_pada). */
function nyawa_status_dari_baris(PDO $pdo, int $talentId, array $t, ?int $kini = null): array
{
    $kini = $kini ?? time();
    $nyawa = max(0, min(NYAWA_MAKS, (int) $t['nyawa']));
    $tangguh = $t['ditangguhkan_pada'] !== null && $t['ditangguhkan_pada'] !== '';
    $dari = $t['nyawa_pulih_dari'] ? strtotime((string) $t['nyawa_pulih_dari']) : false;

    if (!$tangguh && $nyawa < NYAWA_MAKS && $dari !== false) {
        $periode = NYAWA_HARI_PULIH * 86400;
        $tambah = (int) floor(($kini - $dari) / $periode);
        if ($tambah > 0) {
            $baru = min(NYAWA_MAKS, $nyawa + $tambah);
            $dipakai = $baru - $nyawa;
            $dariBaru = $baru >= NYAWA_MAKS ? null : date('Y-m-d H:i:s', $dari + $dipakai * $periode);
            /* Syarat nyawa = nilai lama: dua permintaan bersamaan tidak
               memulihkan dua kali. */
            $up = $pdo->prepare('UPDATE talents SET nyawa = ?, nyawa_pulih_dari = ? WHERE id = ? AND nyawa = ?');
            $up->execute([$baru, $dariBaru, $talentId, $nyawa]);
            if ($up->rowCount() === 1) {
                nyawa_catat($pdo, $talentId, null, $dipakai, $baru, NYAWA_HARI_PULIH . ' hari tanpa pembatalan');
            }
            $nyawa = $baru;
            $dari = $dariBaru ? strtotime($dariBaru) : false;
        }
    }

    return [
        'nyawa' => $nyawa,
        'maks' => NYAWA_MAKS,
        'ditangguhkan' => $tangguh,
        'ditangguhkan_pada' => $tangguh ? (string) $t['ditangguhkan_pada'] : null,
        'pulih_berikut' => (!$tangguh && $nyawa < NYAWA_MAKS && $dari !== false)
            ? date('Y-m-d H:i:s', $dari + NYAWA_HARI_PULIH * 86400) : null,
    ];
}

/**
 * Kurangi satu nyawa karena talent membatalkan order yang sudah dibayar.
 * Nyawa habis berarti akun langsung ditangguhkan dan disembunyikan.
 *
 * @return array{berkurang:bool, nyawa:int, ditangguhkan:bool}
 */
function nyawa_kurangi(PDO $pdo, int $talentId, int $orderId): array
{
    if (!nyawa_siap($pdo)) {
        return ['berkurang' => false, 'nyawa' => NYAWA_MAKS, 'ditangguhkan' => false];
    }
    /* Terapkan dulu pemulihan yang sudah jatuh tempo, supaya yang dikurangi
       adalah angka yang sebenarnya berlaku hari ini. */
    $kini = nyawa_status($pdo, $talentId);
    if ($kini['ditangguhkan']) {
        return ['berkurang' => false, 'nyawa' => 0, 'ditangguhkan' => true];
    }

    $sekarang = date('Y-m-d H:i:s');
    $pdo->prepare('UPDATE talents SET nyawa = CASE WHEN nyawa > 0 THEN nyawa - 1 ELSE 0 END, nyawa_pulih_dari = ? WHERE id = ?')
        ->execute([$sekarang, $talentId]);
    $st = $pdo->prepare('SELECT nyawa FROM talents WHERE id = ?');
    $st->execute([$talentId]);
    $sisa = max(0, (int) $st->fetchColumn());
    nyawa_catat($pdo, $talentId, $orderId, -1, $sisa, 'Membatalkan order #' . $orderId . ' yang sudah dibayar', 'talent');

    $tangguh = false;
    if ($sisa <= 0) {
        $pdo->prepare("UPDATE talents SET ditangguhkan_pada = ?, is_active = 0, mode_online = 'manual' WHERE id = ?")
            ->execute([$sekarang, $talentId]);
        nyawa_catat($pdo, $talentId, $orderId, 0, 0, 'Nyawa habis, akun ditangguhkan');
        $tangguh = true;
    }

    return ['berkurang' => true, 'nyawa' => $sisa, 'ditangguhkan' => $tangguh];
}

/**
 * Admin memulihkan nyawa jadi penuh dan mencabut penangguhan. Status online
 * tidak ikut dinyalakan: talent sendiri yang menyalakannya lagi, karena hanya
 * dia yang tahu kapan benar-benar siap.
 */
function nyawa_pulihkan(PDO $pdo, int $talentId, string $oleh): bool
{
    if (!nyawa_siap($pdo)) {
        return false;
    }
    $st = $pdo->prepare('UPDATE talents SET nyawa = ?, nyawa_pulih_dari = NULL, ditangguhkan_pada = NULL WHERE id = ?');
    $st->execute([NYAWA_MAKS, $talentId]);
    nyawa_catat($pdo, $talentId, null, NYAWA_MAKS, NYAWA_MAKS, 'Dipulihkan admin', $oleh);
    return true;
}

/** Riwayat nyawa terbaru seorang talent. */
function nyawa_riwayat(PDO $pdo, int $talentId, int $batas = 10): array
{
    if (!nyawa_siap($pdo)) {
        return [];
    }
    $st = $pdo->prepare('SELECT * FROM nyawa_log WHERE talent_id = ? ORDER BY id DESC LIMIT ' . max(1, min(50, $batas)));
    $st->execute([$talentId]);
    return $st->fetchAll(PDO::FETCH_ASSOC);
}

/** Tiga hati untuk tampilan. Hati kosong memakai kelas sendiri supaya bisa diredupkan. */
function nyawa_html(int $nyawa, int $maks = NYAWA_MAKS): string
{
    $h = '<span class="nyawa-hati" role="img" aria-label="' . $nyawa . ' dari ' . $maks . ' nyawa">';
    for ($i = 1; $i <= $maks; $i++) {
        $h .= '<svg class="' . ($i <= $nyawa ? 'isi' : 'kosong') . '" viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><path d="M12 21.35l-1.45-1.32C5.4 15.36 2 12.28 2 8.5 2 5.42 4.42 3 7.5 3c1.74 0 3.41.81 4.5 2.09C13.09 3.81 14.76 3 16.5 3 19.58 3 22 5.42 22 8.5c0 3.78-3.4 6.86-8.55 11.54L12 21.35z"/></svg>';
    }
    return $h . '</span>';
}
