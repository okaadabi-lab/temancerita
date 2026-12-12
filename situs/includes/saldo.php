<?php
/**
 * Saldo dan penarikan talent.
 *
 * Saldo = bagian talent dari semua order yang selesai (memakai persen yang
 * dibekukan di tiap order) dikurangi penarikan yang sudah dibayar dan yang
 * masih menunggu konfirmasi. Yang menunggu ikut dikurangi supaya saldo yang
 * sama tidak bisa diminta dua kali.
 *
 * Potongan platform diambil DI SINI, per order, saat order selesai. Saldo
 * yang tampil dan yang bisa ditarik sudah bersih. Tidak ada potongan kedua
 * di penarikan: jumlah yang diajukan talent adalah jumlah yang ditransfer.
 * (Ditegaskan 13 Nov 2026 setelah Oka menanyakan apakah penarikan masih
 * memakai harga kotor. Tidak. Uji tests/uji-potongan-saldo.php menjaganya.)
 *
 * Penarikan tidak menyentuh omzet, jadi progres level tetap jalan walaupun
 * saldonya sudah nol.
 */

const SALDO_MIN_TARIK = 50000;
/** Persen bagian talent untuk order sangat lama yang kolom talent_persen-nya
    kosong. Sama dengan level terendah bawaan. Order baru tidak pernah memakai
    angka ini karena persennya dikunci saat dibayar dan saat selesai. */
const SALDO_PERSEN_CADANGAN = 65;

/**
 * omzet    = jumlah harga sesi (sebelum potongan) dari order yang selesai
 * potongan = bagian platform dari omzet itu
 * diperoleh = omzet - potongan, yaitu bagian talent yang masuk saldo
 *
 * @return array{sesi:int, omzet:int, potongan:int, diperoleh:int, dibayar:int, ditahan:int, tersedia:int, menunggu:?array}
 */
function saldo_talent(PDO $pdo, int $talentId): array
{
    $st = $pdo->prepare(
        "SELECT COUNT(*) AS sesi,
                COALESCE(SUM(COALESCE(harga_asli, total_price)), 0) AS omzet,
                COALESCE(SUM(ROUND(COALESCE(harga_asli, total_price) * COALESCE(talent_persen, " . SALDO_PERSEN_CADANGAN . ") / 100)), 0) AS bagian
           FROM orders WHERE talent_id = ? AND status = 'completed'"
    );
    $st->execute([$talentId]);
    $o = $st->fetch(PDO::FETCH_ASSOC) ?: [];
    $sesi = (int) ($o['sesi'] ?? 0);
    $omzet = (int) ($o['omzet'] ?? 0);
    $diperoleh = (int) ($o['bagian'] ?? 0);

    /* Tip dan perpanjang sesi (12 Des 2026) dari order yang sudah selesai. */
    $tip = 0;
    if (is_file(__DIR__ . '/tambahan.php')) {
        require_once __DIR__ . '/tambahan.php';
        $t = tambahan_bagian_talent($pdo, $talentId);
        $omzet += $t['omzet'];
        $diperoleh += $t['bagian'];
        $tip = $t['tip'];
    }

    $st = $pdo->prepare(
        "SELECT
            COALESCE(SUM(CASE WHEN status = 'dibayar' THEN jumlah ELSE 0 END), 0) AS dibayar,
            COALESCE(SUM(CASE WHEN status = 'menunggu' THEN jumlah ELSE 0 END), 0) AS ditahan
         FROM penarikan WHERE talent_id = ?"
    );
    $st->execute([$talentId]);
    $p = $st->fetch(PDO::FETCH_ASSOC) ?: [];

    $st = $pdo->prepare("SELECT * FROM penarikan WHERE talent_id = ? AND status = 'menunggu' ORDER BY id DESC LIMIT 1");
    $st->execute([$talentId]);
    $menunggu = $st->fetch(PDO::FETCH_ASSOC) ?: null;

    $dibayar = (int) ($p['dibayar'] ?? 0);
    $ditahan = (int) ($p['ditahan'] ?? 0);

    return [
        'sesi'      => $sesi,
        'omzet'     => $omzet,
        'potongan'  => max(0, $omzet - ($diperoleh - $tip)),
        'diperoleh' => $diperoleh,
        'tip'       => $tip,
        'dibayar'   => $dibayar,
        'ditahan'   => $ditahan,
        'tersedia'  => max(0, $diperoleh - $dibayar - $ditahan),
        'menunggu'  => $menunggu,
    ];
}

/** Metode pembayaran yang diterima. Bisa ditambah kapan saja. */
function saldo_metode(): array
{
    return ['BCA', 'BRI', 'BNI', 'Mandiri', 'Bank lain', 'GoPay', 'OVO', 'DANA', 'ShopeePay'];
}

/* ── Rekening pencairan ─────────────────────────────────────────
   Talent menyimpan rekening SEKALI. Setelah tersimpan, rekening dikunci:
   talent tidak bisa menggantinya sendiri, dan setiap penarikan otomatis
   dikirim ke rekening itu. Tujuannya satu: kalau akun talent dibobol
   orang lain, uangnya tetap tidak bisa dibelokkan ke rekening lain.

   Kalau talent memang perlu ganti (rekening ditutup, salah ketik), admin
   yang membuka kuncinya dengan alasan. Setiap simpan dan buka kunci
   tercatat di tabel rekening_riwayat, lengkap dengan data lamanya. */

/**
 * Rekening talent yang sudah terkunci, atau null kalau belum disimpan.
 *
 * @return array{metode:string, nomor:string, atas_nama:string, dikunci_pada:string}|null
 */
function rekening_talent(PDO $pdo, int $talentId): ?array
{
    $st = $pdo->prepare('SELECT payout_metode, payout_nomor, payout_nama, payout_dikunci_pada FROM talents WHERE id = ? LIMIT 1');
    $st->execute([$talentId]);
    $r = $st->fetch(PDO::FETCH_ASSOC);
    if (!$r || empty($r['payout_dikunci_pada']) || (string) $r['payout_nomor'] === '') {
        return null;
    }

    return [
        'metode'       => (string) $r['payout_metode'],
        'nomor'        => (string) $r['payout_nomor'],
        'atas_nama'    => (string) $r['payout_nama'],
        'dikunci_pada' => (string) $r['payout_dikunci_pada'],
    ];
}

/**
 * Periksa isian rekening tanpa menyimpan apa pun.
 * Nomor dirapikan jadi angka saja: spasi, titik, dan tanda hubung dibuang,
 * supaya "0812-3456 7890" dan "081234567890" dianggap nomor yang sama.
 *
 * @return array{ok:bool, error:?string, metode:string, nomor:string, atas_nama:string}
 */
function rekening_periksa(string $metode, string $nomor, string $atasNama): array
{
    $metode = trim($metode);
    $nomor = preg_replace('/[\s.\-]+/', '', trim($nomor)) ?? '';
    $atasNama = trim(preg_replace('/\s+/', ' ', $atasNama) ?? '');
    $gagal = static fn (string $pesan) => ['ok' => false, 'error' => $pesan, 'metode' => $metode, 'nomor' => $nomor, 'atas_nama' => $atasNama];

    if (!in_array($metode, saldo_metode(), true)) {
        return $gagal('Pilih bank atau e-wallet tujuan.');
    }
    if (preg_match('/^[0-9]{6,30}$/', $nomor) !== 1) {
        return $gagal('Nomor rekening atau nomor e-wallet harus angka saja, 6 sampai 30 digit.');
    }
    if (mb_strlen($atasNama) < 3 || mb_strlen($atasNama) > 100 || preg_match('/[0-9]/', $atasNama) === 1) {
        return $gagal('Isi nama pemilik rekening sesuai buku tabungan atau akun e-wallet, tanpa angka.');
    }

    return ['ok' => true, 'error' => null, 'metode' => $metode, 'nomor' => $nomor, 'atas_nama' => $atasNama];
}

/**
 * Talent menyimpan rekening. Hanya berhasil sekali: kalau sudah terkunci,
 * ditolak. Penguncian dilakukan di satu UPDATE bersyarat supaya dua kiriman
 * bersamaan tidak bisa sama-sama lolos.
 *
 * @return array{ok:bool, error:?string}
 */
function rekening_simpan(PDO $pdo, int $talentId, string $metode, string $nomor, string $atasNama, bool $setuju): array
{
    if (!$setuju) {
        return ['ok' => false, 'error' => 'Centang dulu pernyataan bahwa datanya sudah benar. Rekening tidak bisa kamu ganti sendiri setelah disimpan.'];
    }
    $p = rekening_periksa($metode, $nomor, $atasNama);
    if (!$p['ok']) {
        return ['ok' => false, 'error' => $p['error']];
    }

    $st = $pdo->prepare('UPDATE talents SET payout_metode = ?, payout_nomor = ?, payout_nama = ?, payout_dikunci_pada = NOW()
                          WHERE id = ? AND payout_dikunci_pada IS NULL');
    $st->execute([$p['metode'], $p['nomor'], $p['atas_nama'], $talentId]);
    if ($st->rowCount() !== 1) {
        return ['ok' => false, 'error' => 'Rekeningmu sudah tersimpan dan terkunci. Kalau perlu diganti, hubungi admin.'];
    }

    $pdo->prepare('INSERT INTO rekening_riwayat (talent_id, aksi, metode, nomor, atas_nama, oleh) VALUES (?, ?, ?, ?, ?, ?)')
        ->execute([$talentId, 'simpan', $p['metode'], $p['nomor'], $p['atas_nama'], 'talent']);

    return ['ok' => true, 'error' => null];
}

/**
 * Admin membuka kunci supaya talent bisa menyimpan rekening baru.
 * Data lama tidak hilang: disalin ke rekening_riwayat bersama alasannya.
 * Penarikan yang sedang menunggu tidak ikut berubah, karena setiap
 * pengajuan menyimpan salinan tujuan transfernya sendiri.
 *
 * @return array{ok:bool, error:?string}
 */
function rekening_buka_kunci(PDO $pdo, int $talentId, string $admin, string $alasan): array
{
    $alasan = trim(preg_replace('/\s+/', ' ', $alasan) ?? '');
    if (mb_strlen($alasan) < 5) {
        return ['ok' => false, 'error' => 'Tulis alasan membuka kunci, minimal 5 huruf. Ini tercatat untuk jejak.'];
    }
    $lama = rekening_talent($pdo, $talentId);
    if ($lama === null) {
        return ['ok' => false, 'error' => 'Talent ini belum punya rekening yang terkunci.'];
    }

    $st = $pdo->prepare('UPDATE talents SET payout_metode = NULL, payout_nomor = NULL, payout_nama = NULL, payout_dikunci_pada = NULL
                          WHERE id = ? AND payout_dikunci_pada IS NOT NULL');
    $st->execute([$talentId]);
    if ($st->rowCount() !== 1) {
        return ['ok' => false, 'error' => 'Kunci rekening sudah dibuka sebelumnya.'];
    }

    $pdo->prepare('INSERT INTO rekening_riwayat (talent_id, aksi, metode, nomor, atas_nama, oleh, alasan) VALUES (?, ?, ?, ?, ?, ?, ?)')
        ->execute([$talentId, 'buka_kunci', $lama['metode'], $lama['nomor'], $lama['atas_nama'], mb_substr($admin, 0, 60), mb_substr($alasan, 0, 255)]);

    return ['ok' => true, 'error' => null];
}

/** Jejak simpan dan buka kunci rekening seorang talent, terbaru dulu. */
function rekening_riwayat(PDO $pdo, int $talentId, int $limit = 20): array
{
    $limit = max(1, min(100, $limit));
    $st = $pdo->prepare('SELECT * FROM rekening_riwayat WHERE talent_id = ? ORDER BY id DESC LIMIT ' . $limit);
    $st->execute([$talentId]);

    return $st->fetchAll(PDO::FETCH_ASSOC);
}

/** Nomor yang disamarkan untuk tampilan ringkas: 1234567890 -> ••••7890. */
function rekening_samar(string $nomor): string
{
    return mb_strlen($nomor) <= 4 ? $nomor : '••••' . mb_substr($nomor, -4);
}

/**
 * Talent mengajukan penarikan. Tujuannya selalu rekening yang terkunci;
 * tidak ada isian tujuan dari luar yang dipercaya.
 *
 * @return array{ok:bool, error:?string, id:?int}
 */
function saldo_ajukan(PDO $pdo, array $talent, int $jumlah): array
{
    $talentId = (int) $talent['id'];
    if ((int) ($talent['is_approved'] ?? 0) !== 1) {
        return ['ok' => false, 'error' => 'Penarikan baru bisa diajukan setelah akunmu disetujui.', 'id' => null];
    }

    $rek = rekening_talent($pdo, $talentId);
    if ($rek === null) {
        return ['ok' => false, 'error' => 'Simpan rekening pencairanmu dulu sebelum menarik saldo.', 'id' => null];
    }
    if ($jumlah < SALDO_MIN_TARIK) {
        return ['ok' => false, 'error' => 'Penarikan minimal ' . format_rupiah(SALDO_MIN_TARIK) . '.', 'id' => null];
    }

    $saldo = saldo_talent($pdo, $talentId);
    if ($saldo['menunggu']) {
        return ['ok' => false, 'error' => 'Masih ada penarikan yang menunggu konfirmasi. Tunggu itu selesai dulu.', 'id' => null];
    }
    if ($jumlah > $saldo['tersedia']) {
        return ['ok' => false, 'error' => 'Saldo tersedia kamu ' . format_rupiah($saldo['tersedia']) . ', tidak cukup untuk jumlah itu.', 'id' => null];
    }

    $pdo->prepare('INSERT INTO penarikan (talent_id, jumlah, metode, nomor, atas_nama, status, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())')
        ->execute([$talentId, $jumlah, $rek['metode'], $rek['nomor'], $rek['atas_nama'], 'menunggu']);

    return ['ok' => true, 'error' => null, 'id' => (int) $pdo->lastInsertId()];
}

/** Talent membatalkan pengajuannya sendiri selama belum diproses. */
function saldo_batalkan(PDO $pdo, int $talentId, int $id): bool
{
    $st = $pdo->prepare("UPDATE penarikan SET status = 'dibatalkan', diproses_pada = NOW(), diproses_oleh = 'talent' WHERE id = ? AND talent_id = ? AND status = 'menunggu'");
    $st->execute([$id, $talentId]);

    return $st->rowCount() === 1;
}

/**
 * Admin memproses: 'dibayar' atau 'ditolak'.
 *
 * @return array{ok:bool, error:?string}
 */
function saldo_proses(PDO $pdo, int $id, string $status, string $catatan, string $admin): array
{
    if (!in_array($status, ['dibayar', 'ditolak'], true)) {
        return ['ok' => false, 'error' => 'Status tidak dikenal.'];
    }
    $st = $pdo->prepare("UPDATE penarikan SET status = ?, catatan_admin = ?, diproses_oleh = ?, diproses_pada = NOW() WHERE id = ? AND status = 'menunggu'");
    $st->execute([$status, mb_substr(trim($catatan), 0, 255), mb_substr($admin, 0, 60), $id]);
    if ($st->rowCount() !== 1) {
        return ['ok' => false, 'error' => 'Penarikan ini sudah diproses atau tidak ditemukan.'];
    }

    /* Uang adalah hal yang paling ditunggu orang, jadi kabarnya dikirim
       langsung ke HP, bukan menunggu talent membuka dashboard sendiri. */
    try {
        require_once __DIR__ . '/push.php';
        $baris = $pdo->prepare('SELECT talent_id, jumlah FROM penarikan WHERE id = ? LIMIT 1');
        $baris->execute([$id]);
        $p = $baris->fetch();
        if ($p) {
            push_penarikan($pdo, (int) $p['talent_id'], (int) $p['jumlah'], $status, trim($catatan));
        }
    } catch (Throwable $e) {
        error_log('[saldo] notifikasi gagal: ' . $e->getMessage());
    }

    return ['ok' => true, 'error' => null];
}

function saldo_riwayat(PDO $pdo, int $talentId, int $limit = 20): array
{
    $limit = max(1, min(100, $limit));
    $st = $pdo->prepare('SELECT * FROM penarikan WHERE talent_id = ? ORDER BY id DESC LIMIT ' . $limit);
    $st->execute([$talentId]);

    return $st->fetchAll(PDO::FETCH_ASSOC);
}

function saldo_menunggu_jumlah(PDO $pdo): int
{
    try {
        return (int) $pdo->query("SELECT COUNT(*) FROM penarikan WHERE status = 'menunggu'")->fetchColumn();
    } catch (Throwable $e) {
        return 0;
    }
}

function saldo_status_label(string $status): string
{
    return [
        'menunggu'   => 'Menunggu konfirmasi',
        'dibayar'    => 'Sudah dibayar',
        'ditolak'    => 'Ditolak',
        'dibatalkan' => 'Dibatalkan',
    ][$status] ?? $status;
}
