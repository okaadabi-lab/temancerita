<?php
/**
 * Level customer.
 *
 * Pasangan dari level talent, tapi arahnya kebalikan: makin banyak customer
 * belanja dalam setahun, makin besar potongan harga yang dia dapat.
 *
 *  - Belanja dihitung dari order yang SELESAI dalam tahun kalender berjalan,
 *    memakai harga yang benar-benar dia bayar. Tiap 1 Januari mulai dari nol.
 *  - Potongan diambil dari bagian TemanCerita, bukan dari bagian talent.
 *    Talent tetap menerima persennya dari harga asli, jadi promosi ke customer
 *    tidak pernah mengurangi pendapatan talent.
 *  - Potongan yang berlaku dibekukan ke baris order saat order dibuat (kolom
 *    harga_asli dan diskon_persen), jadi riwayat tidak berubah ketika levelnya
 *    berubah belakangan.
 *
 * Semua angka bisa diubah admin di halaman Level customer.
 */

const LVC_KUNCI_SETELAN = 'level_customer_aturan';

function lvc_aturan_bawaan(): array
{
    return [
        ['kode' => 'reguler',  'nama' => 'Reguler',  'diskon' => 0, 'belanja' => 0,       'warna' => '#93AEE0', 'manfaat' => 'Akses semua layanan dan talent'],
        ['kode' => 'setia',    'nama' => 'Setia',    'diskon' => 3, 'belanja' => 500000,  'warna' => '#4A7FD8', 'manfaat' => 'Potongan 3% di tiap order'],
        ['kode' => 'vip',      'nama' => 'VIP',      'diskon' => 5, 'belanja' => 2000000, 'warna' => '#9B7DFF', 'manfaat' => 'Potongan 5% dan prioritas konfirmasi admin'],
        ['kode' => 'prestige', 'nama' => 'Prestige', 'diskon' => 7, 'belanja' => 5000000, 'warna' => '#F5C542', 'manfaat' => 'Potongan 7%, prioritas konfirmasi, dan akses lebih dulu ke talent baru'],
    ];
}

function lvc_aturan_bersihkan(array $mentah): array
{
    $bawaan = lvc_aturan_bawaan();
    $hasil = [];
    foreach ($mentah as $i => $r) {
        if (!is_array($r)) {
            continue;
        }
        $dasar = $bawaan[$i] ?? $bawaan[count($bawaan) - 1];
        $nama = trim((string) ($r['nama'] ?? $dasar['nama']));
        $manfaat = trim(preg_replace('/\s+/', ' ', (string) ($r['manfaat'] ?? $dasar['manfaat'])));
        $hasil[] = [
            'kode'    => preg_replace('/[^a-z0-9_]/', '', strtolower((string) ($r['kode'] ?? $dasar['kode']))) ?: $dasar['kode'],
            'nama'    => $nama !== '' ? mb_substr($nama, 0, 30) : $dasar['nama'],
            'diskon'  => max(0, min(50, (int) ($r['diskon'] ?? $dasar['diskon']))),
            'belanja' => max(0, (int) ($r['belanja'] ?? $dasar['belanja'])),
            'warna'   => preg_match('/^#[0-9A-Fa-f]{6}$/', (string) ($r['warna'] ?? '')) ? strtoupper((string) $r['warna']) : $dasar['warna'],
            'manfaat' => $manfaat !== '' ? mb_substr($manfaat, 0, 120) : $dasar['manfaat'],
        ];
    }
    if (count($hasil) < 2) {
        return $bawaan;
    }
    usort($hasil, fn($a, $b) => $a['belanja'] <=> $b['belanja']);
    $hasil[0]['belanja'] = 0;

    return array_values($hasil);
}

function lvc_aturan(PDO $pdo): array
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }
    $mentah = null;
    try {
        $st = $pdo->prepare('SELECT setting_value FROM app_settings WHERE setting_key = ?');
        $st->execute([LVC_KUNCI_SETELAN]);
        $isi = $st->fetchColumn();
        if ($isi !== false && $isi !== null && $isi !== '') {
            $mentah = json_decode((string) $isi, true);
        }
    } catch (Throwable $e) {
        $mentah = null;
    }
    $cache = is_array($mentah) ? lvc_aturan_bersihkan($mentah) : lvc_aturan_bawaan();

    return $cache;
}

function lvc_aturan_simpan(PDO $pdo, array $aturan): array
{
    $bersih = lvc_aturan_bersihkan($aturan);
    $pdo->prepare('INSERT INTO app_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)')
        ->execute([LVC_KUNCI_SETELAN, json_encode($bersih, JSON_UNESCAPED_UNICODE)]);

    return $bersih;
}

/**
 * Angka mentah seorang customer pada satu tahun.
 *
 * @return array{tahun:int, belanja:int, sesi:int, hemat:int, menunggu_bayar:int, favorit:?array}
 */
function lvc_statistik(PDO $pdo, int $customerId, ?int $tahun = null): array
{
    $tahun = $tahun ?? (int) date('Y');
    $awal = $tahun . '-01-01 00:00:00';
    $akhir = ($tahun + 1) . '-01-01 00:00:00';

    $st = $pdo->prepare(
        "SELECT
            COALESCE(SUM(CASE WHEN status = 'completed' THEN total_price ELSE 0 END), 0) AS belanja,
            SUM(status = 'completed') AS sesi,
            COALESCE(SUM(CASE WHEN status = 'completed' THEN COALESCE(harga_asli, total_price) - total_price ELSE 0 END), 0) AS hemat
         FROM orders
         WHERE customer_id = ? AND COALESCE(completed_at, created_at) >= ? AND COALESCE(completed_at, created_at) < ?"
    );
    $st->execute([$customerId, $awal, $akhir]);
    $o = $st->fetch(PDO::FETCH_ASSOC) ?: [];

    $mb = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE customer_id = ? AND status = 'awaiting_payment'");
    $mb->execute([$customerId]);

    $fav = $pdo->prepare(
        "SELECT t.id, t.name, t.photo_path, t.city, COUNT(*) AS n
           FROM orders o JOIN talents t ON t.id = o.talent_id
          WHERE o.customer_id = ? AND o.status = 'completed'
          GROUP BY t.id, t.name, t.photo_path, t.city
          ORDER BY n DESC, MAX(o.completed_at) DESC
          LIMIT 1"
    );
    $fav->execute([$customerId]);
    $favorit = $fav->fetch(PDO::FETCH_ASSOC) ?: null;

    return [
        'tahun'          => $tahun,
        'belanja'        => (int) ($o['belanja'] ?? 0),
        'sesi'           => (int) ($o['sesi'] ?? 0),
        'hemat'          => (int) ($o['hemat'] ?? 0),
        'menunggu_bayar' => (int) $mb->fetchColumn(),
        'favorit'        => $favorit,
    ];
}

/**
 * lvc_statistik() untuk semua customer sekaligus: tiga kueri GROUP BY.
 *
 * Halaman admin Level customer dulu menjalankan tiga kueri per customer, dua
 * kali (sebaran lalu daftar). Order tamu juga membuat baris customer, jadi
 * jumlahnya terus bertambah dan halaman itu yang paling cepat kena timeout.
 *
 * @param int[] $ids
 * @return array<int, array> id customer => sama seperti lvc_statistik()
 */
function lvc_statistik_banyak(PDO $pdo, array $ids, ?int $tahun = null): array
{
    $tahun = $tahun ?? (int) date('Y');
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn ($i) => $i > 0)));
    $hasil = [];
    foreach ($ids as $id) {
        $hasil[$id] = ['tahun' => $tahun, 'belanja' => 0, 'sesi' => 0, 'hemat' => 0, 'menunggu_bayar' => 0, 'favorit' => null];
    }
    if (!$ids) {
        return $hasil;
    }
    $awal = $tahun . '-01-01 00:00:00';
    $akhir = ($tahun + 1) . '-01-01 00:00:00';
    foreach (array_chunk($ids, 500) as $potong) {
        $daftar = implode(',', $potong);
        $st = $pdo->prepare(
            "SELECT customer_id,
                COALESCE(SUM(CASE WHEN status = 'completed' THEN total_price ELSE 0 END), 0) AS belanja,
                SUM(status = 'completed') AS sesi,
                COALESCE(SUM(CASE WHEN status = 'completed' THEN COALESCE(harga_asli, total_price) - total_price ELSE 0 END), 0) AS hemat
             FROM orders
             WHERE customer_id IN (" . $daftar . ") AND COALESCE(completed_at, created_at) >= ? AND COALESCE(completed_at, created_at) < ?
             GROUP BY customer_id"
        );
        $st->execute([$awal, $akhir]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $o) {
            $id = (int) $o['customer_id'];
            $hasil[$id]['belanja'] = (int) $o['belanja'];
            $hasil[$id]['sesi'] = (int) $o['sesi'];
            $hasil[$id]['hemat'] = (int) $o['hemat'];
        }
        $mb = $pdo->query("SELECT customer_id, COUNT(*) AS n FROM orders WHERE customer_id IN (" . $daftar . ") AND status = 'awaiting_payment' GROUP BY customer_id");
        foreach ($mb->fetchAll(PDO::FETCH_ASSOC) as $m) {
            $hasil[(int) $m['customer_id']]['menunggu_bayar'] = (int) $m['n'];
        }
        /* Talent favorit: paling sering, seri dipecah oleh yang paling baru. */
        $fav = $pdo->query(
            "SELECT o.customer_id, t.id, t.name, t.photo_path, t.city, COUNT(*) AS n, MAX(o.completed_at) AS terakhir
               FROM orders o JOIN talents t ON t.id = o.talent_id
              WHERE o.customer_id IN (" . $daftar . ") AND o.status = 'completed'
              GROUP BY o.customer_id, t.id, t.name, t.photo_path, t.city"
        );
        $terbaik = [];
        foreach ($fav->fetchAll(PDO::FETCH_ASSOC) as $f) {
            $cid = (int) $f['customer_id'];
            $lama = $terbaik[$cid] ?? null;
            if ($lama === null || (int) $f['n'] > (int) $lama['n']
                || ((int) $f['n'] === (int) $lama['n'] && (string) $f['terakhir'] > (string) $lama['terakhir'])) {
                $terbaik[$cid] = $f;
            }
        }
        foreach ($terbaik as $cid => $f) {
            $hasil[$cid]['favorit'] = ['id' => $f['id'], 'name' => $f['name'], 'photo_path' => $f['photo_path'], 'city' => $f['city'], 'n' => $f['n']];
        }
    }
    return $hasil;
}

/**
 * Level seorang customer sekarang, plus jarak ke level berikutnya.
 * Level tertinggi yang ambang belanjanya sudah terlewati itulah yang berlaku.
 */
function lvc_customer(PDO $pdo, int $customerId, ?int $tahun = null, ?array $stat = null): array
{
    $aturan = lvc_aturan($pdo);
    $stat = $stat ?? lvc_statistik($pdo, $customerId, $tahun);

    $sekarang = 0;
    foreach ($aturan as $i => $lv) {
        if ($stat['belanja'] >= $lv['belanja']) {
            $sekarang = $i;
        }
    }
    $berikut = $aturan[$sekarang + 1] ?? null;
    $kurang = $berikut ? max(0, $berikut['belanja'] - $stat['belanja']) : 0;
    $rentang = $berikut ? max(1, $berikut['belanja'] - $aturan[$sekarang]['belanja']) : 1;
    $progres = $berikut ? (int) round(min(100, max(0, ($stat['belanja'] - $aturan[$sekarang]['belanja']) / $rentang * 100))) : 100;

    return [
        'indeks'  => $sekarang,
        'level'   => $aturan[$sekarang],
        'berikut' => $berikut,
        'kurang'  => $kurang,
        'progres' => $progres,
        'diskon'  => (int) $aturan[$sekarang]['diskon'],
        'stat'    => $stat,
        'aturan'  => $aturan,
    ];
}

/**
 * Persen potongan yang berlaku untuk order baru customer ini.
 *
 * Pemesan tamu selalu nol. Itu bukan hukuman, melainkan isi dari janji
 * "masuk dulu supaya potonganmu ikut terpakai": belanja tamu tidak terkumpul
 * ke akun mana pun, jadi tidak pernah menaikkan level siapa pun.
 */
function lvc_diskon_untuk_order(PDO $pdo, int $customerId): int
{
    try {
        $st = $pdo->prepare('SELECT tamu FROM customers WHERE id = ?');
        $st->execute([$customerId]);
        if ((int) $st->fetchColumn() === 1) {
            return 0;
        }
    } catch (Throwable $e) {
        /* Kolom tamu belum ada berarti migrasi belum jalan. Perilaku lama
           dipakai, dan itu tetap benar untuk semua akun yang sudah ada. */
    }

    try {
        return lvc_customer($pdo, $customerId)['diskon'];
    } catch (Throwable $e) {
        return 0;
    }
}

/** Potongan tertinggi yang bisa dicapai customer. Dipakai di ajakan daftar. */
function lvc_diskon_tertinggi(PDO $pdo): int
{
    $tinggi = 0;
    foreach (lvc_aturan($pdo) as $a) {
        $tinggi = max($tinggi, (int) $a['diskon']);
    }

    return $tinggi;
}

/** Harga setelah potongan, dibulatkan ke bawah ke kelipatan Rp500 supaya angkanya enak dibaca. */
function lvc_harga_setelah_diskon(int $hargaAsli, int $diskonPersen): int
{
    if ($diskonPersen <= 0) {
        return $hargaAsli;
    }
    $setelah = $hargaAsli * (100 - $diskonPersen) / 100;

    return max(0, (int) (floor($setelah / 500) * 500));
}

/** Sebaran customer per level tahun ini, untuk halaman admin. */
function lvc_sebaran(PDO $pdo, ?int $tahun = null): array
{
    $aturan = lvc_aturan($pdo);
    $sebaran = array_fill(0, count($aturan), 0);
    $ids = array_map('intval', $pdo->query('SELECT id FROM customers')->fetchAll(PDO::FETCH_COLUMN));
    $statPeta = lvc_statistik_banyak($pdo, $ids, $tahun);
    foreach ($ids as $id) {
        $sebaran[lvc_customer($pdo, $id, $tahun, $statPeta[$id] ?? null)['indeks']]++;
    }

    return $sebaran;
}
