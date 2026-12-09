<?php
/**
 * Ulasan publik talent: dibaca jendela foto di beranda lewat /ulasan.php.
 *
 * Yang sengaja TIDAK pernah keluar dari sini: id customer, nomor HP, email,
 * id order, dan nama lengkap customer. Nama disamarkan jadi huruf depan dan
 * belakang kata pertamanya saja ("Rizky Pratama" jadi "R***y"), cukup untuk
 * terasa seperti orang sungguhan tanpa membuka siapa orangnya.
 *
 * Rata-rata dan jumlahnya dihitung dengan rumus yang sama persis dengan
 * get_rating_stats_bulk() di includes/orders.php, jadi angka di jendela
 * ("4,8 · 12 ulasan") dan angka di daftar ulasan tidak mungkin berbeda.
 */

const ULASAN_PER_HALAMAN = 5;

/** "Rizky Pratama" -> "R***y", "Al" -> "A*", "" -> "Customer". */
function ulasan_samarkan_nama(?string $nama): string
{
    $nama = trim((string) preg_replace('/\s+/u', ' ', (string) $nama));
    if ($nama === '') {
        return 'Customer';
    }
    $kata = explode(' ', $nama)[0];
    $panjang = mb_strlen($kata, 'UTF-8');
    $depan = mb_strtoupper(mb_substr($kata, 0, 1, 'UTF-8'), 'UTF-8');
    if ($panjang <= 2) {
        return $depan . '*';
    }
    return $depan . str_repeat('*', min(3, $panjang - 2)) . mb_strtolower(mb_substr($kata, -1, 1, 'UTF-8'), 'UTF-8');
}

/** "2026-09-12 20:15:00" -> "12 Sep 2026". */
function ulasan_tanggal(?string $waktu): string
{
    $ts = $waktu ? strtotime($waktu) : false;
    if ($ts === false) {
        return '';
    }
    $bulan = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    return (int) date('j', $ts) . ' ' . $bulan[(int) date('n', $ts) - 1] . ' ' . date('Y', $ts);
}

/** Talent yang boleh tampil di situs. Syaratnya sama dengan daftar di beranda. */
function ulasan_talent_publik(PDO $pdo, int $talentId): bool
{
    $st = $pdo->prepare(
        'SELECT 1 FROM talents
          WHERE id = ? AND is_approved = 1 AND is_active = 1 AND arsip_pada IS NULL AND akun_uji = 0'
    );
    $st->execute([$talentId]);
    return (bool) $st->fetchColumn();
}

/**
 * Satu halaman ulasan untuk satu talent. Null kalau talentnya tidak tampil di
 * situs, supaya endpoint ini tidak bisa dipakai mengintip ulasan talent yang
 * sudah diarsipkan, dinonaktifkan, atau akun uji.
 */
function ulasan_publik(PDO $pdo, int $talentId, int $hal = 1): ?array
{
    if ($talentId < 1 || !ulasan_talent_publik($pdo, $talentId)) {
        return null;
    }
    $hal = max(1, min(1000, $hal));

    $st = $pdo->prepare(
        'SELECT AVG(rating) AS rata, COUNT(*) AS jumlah,
                SUM(rating = 5) AS b5, SUM(rating = 4) AS b4, SUM(rating = 3) AS b3,
                SUM(rating = 2) AS b2, SUM(rating = 1) AS b1
           FROM ratings WHERE talent_id = ?'
    );
    $st->execute([$talentId]);
    $s = $st->fetch() ?: [];
    $jumlah = (int) ($s['jumlah'] ?? 0);

    $per = ULASAN_PER_HALAMAN;
    $mulai = ($hal - 1) * $per;
    $st = $pdo->prepare(
        'SELECT r.rating, r.comment, r.created_at, c.name
           FROM ratings r
      LEFT JOIN customers c ON c.id = r.customer_id
          WHERE r.talent_id = ?
       ORDER BY r.created_at DESC, r.id DESC
          LIMIT ' . (int) $per . ' OFFSET ' . (int) $mulai
    );
    $st->execute([$talentId]);

    $ulasan = [];
    foreach ($st->fetchAll() as $r) {
        $ulasan[] = [
            'nama'     => ulasan_samarkan_nama($r['name'] ?? ''),
            'bintang'  => max(1, min(5, (int) $r['rating'])),
            'komentar' => trim((string) ($r['comment'] ?? '')),
            'tanggal'  => ulasan_tanggal($r['created_at'] ?? null),
        ];
    }

    return [
        'ok'      => true,
        'rata'    => $jumlah > 0 ? round((float) $s['rata'], 1) : 0.0,
        'jumlah'  => $jumlah,
        'sebaran' => [
            5 => (int) ($s['b5'] ?? 0), 4 => (int) ($s['b4'] ?? 0), 3 => (int) ($s['b3'] ?? 0),
            2 => (int) ($s['b2'] ?? 0), 1 => (int) ($s['b1'] ?? 0),
        ],
        'hal'     => $hal,
        'lagi'    => $jumlah > $hal * $per,
        'ulasan'  => $ulasan,
    ];
}

/**
 * JSON yang aman ditaruh di mana pun: < > & ' " ditulis sebagai < dan
 * seterusnya, jadi komentar berisi "<script>" tetap cuma teks.
 */
function ulasan_json(array $data): string
{
    return (string) json_encode(
        $data,
        JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE
    );
}
