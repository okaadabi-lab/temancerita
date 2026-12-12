<?php
/**
 * Tip dan perpanjang sesi (12 Des 2026).
 *
 * Keduanya dibayar dari Dompet Saldo customer dan langsung berlaku, tanpa
 * menunggu admin (sesuai keputusan oka 11 Des: pembayaran tidak perlu dicek
 * admin).
 *
 * Perpanjang: hanya untuk layanan per jam yang sesinya sudah berjalan dan
 * belum ditutup. Jam berakhir sesi digeser maju; durasi order aslinya tidak
 * diubah, menit tambahan dicatat di tabel order_tambahan. Harganya mengikuti
 * harga per menit order itu (sudah termasuk potongan level customer), dan
 * bagian talent dihitung dari harga normal dengan persen talent yang
 * dibekukan di order, sama seperti sesi utamanya.
 *
 * Tip: boleh selama sesi terbuka atau sampai 7 hari setelah order selesai.
 * TAMBAHAN_TIP_PERSEN_TALENT persen tip masuk ke talent.
 *
 * Uang tambahan masuk saldo talent setelah order-nya selesai, lewat
 * tambahan_bagian_talent() yang dipanggil saldo_talent(). Mutasi dompet
 * memakai kunci tambahan:ID supaya satu tambahan tidak pernah terpotong dua
 * kali.
 */

declare(strict_types=1);

require_once __DIR__ . '/dompet.php';
require_once __DIR__ . '/sesi.php';

const TAMBAHAN_PERPANJANG_MENIT = [15, 30, 60];
const TAMBAHAN_PERPANJANG_MAKS = 180;      // total menit tambahan per order
const TAMBAHAN_TIP_PILIHAN = [5000, 10000, 20000, 50000];
const TAMBAHAN_TIP_MIN = 2000;
const TAMBAHAN_TIP_MAKS = 1000000;
const TAMBAHAN_TIP_HARI = 7;
const TAMBAHAN_TIP_PERSEN_TALENT = 100;

/** Tabel sesi ada? Dicek langsung dulu supaya tidak menjalankan DDL tiap kali. */
function tambahan_sesi_siap(PDO $pdo): bool
{
    try {
        $pdo->query('SELECT order_id FROM sesi_order LIMIT 0');
        $pdo->query('SELECT id FROM chat_pesan LIMIT 0');
        return true;
    } catch (Throwable $e) {
        return sesi_siap($pdo);
    }
}

function tambahan_siap(PDO $pdo): bool
{
    static $siap = [];
    $k = spl_object_id($pdo);
    if (isset($siap[$k])) {
        return $siap[$k];
    }
    if (!dompet_siap($pdo)) {
        return $siap[$k] = false;
    }
    try {
        $pdo->query('SELECT id FROM order_tambahan LIMIT 0');
        return $siap[$k] = true;
    } catch (Throwable $e) {
    }
    try {
        if (dompet_mysql($pdo)) {
            $pdo->exec("CREATE TABLE IF NOT EXISTS order_tambahan (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                order_id INT UNSIGNED NOT NULL,
                customer_id INT UNSIGNED NOT NULL,
                talent_id INT UNSIGNED NOT NULL,
                jenis VARCHAR(12) NOT NULL,
                menit SMALLINT UNSIGNED NOT NULL DEFAULT 0,
                jumlah INT UNSIGNED NOT NULL,
                nilai_asli INT UNSIGNED NOT NULL,
                talent_persen TINYINT UNSIGNED NOT NULL,
                pesan VARCHAR(200) NULL,
                created_at DATETIME NOT NULL,
                KEY idx_tambahan_order (order_id),
                KEY idx_tambahan_talent (talent_id, id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        } else {
            $pdo->exec('CREATE TABLE IF NOT EXISTS order_tambahan (id INTEGER PRIMARY KEY AUTOINCREMENT, order_id INTEGER NOT NULL,
                customer_id INTEGER NOT NULL, talent_id INTEGER NOT NULL, jenis TEXT NOT NULL, menit INTEGER NOT NULL DEFAULT 0,
                jumlah INTEGER NOT NULL, nilai_asli INTEGER NOT NULL, talent_persen INTEGER NOT NULL, pesan TEXT NULL, created_at TEXT NOT NULL)');
        }
        $pdo->query('SELECT id FROM order_tambahan LIMIT 0');
        return $siap[$k] = true;
    } catch (Throwable $e) {
        error_log('[tambahan] tabel gagal dibuat: ' . $e->getMessage());
        return $siap[$k] = false;
    }
}

/** Total menit yang sudah ditambahkan ke order ini. */
function tambahan_menit(PDO $pdo, int $orderId): int
{
    if (!tambahan_siap($pdo)) {
        return 0;
    }
    $st = $pdo->prepare("SELECT COALESCE(SUM(menit), 0) FROM order_tambahan WHERE order_id = ? AND jenis = 'perpanjang'");
    $st->execute([$orderId]);
    return (int) $st->fetchColumn();
}

/** Total tip untuk order ini. */
function tambahan_tip_total(PDO $pdo, int $orderId): int
{
    if (!tambahan_siap($pdo)) {
        return 0;
    }
    $st = $pdo->prepare("SELECT COALESCE(SUM(jumlah), 0) FROM order_tambahan WHERE order_id = ? AND jenis = 'tip'");
    $st->execute([$orderId]);
    return (int) $st->fetchColumn();
}

/** Harga perpanjang: [dibayar customer, nilai normal untuk bagian talent]. */
function tambahan_harga_perpanjang(array $o, int $menit): array
{
    $durasi = max(1, (int) $o['duration_minutes']);
    $bayar = (int) $o['total_price'];
    $normal = (int) ($o['harga_asli'] ?? 0) > 0 ? (int) $o['harga_asli'] : $bayar;
    $bulat = static fn (float $x): int => (int) (ceil($x / 500) * 500);
    return [$bulat($bayar / $durasi * $menit), $bulat($normal / $durasi * $menit)];
}

/**
 * Bisa diperpanjang sekarang? Mengembalikan ['boleh'=>bool, 'alasan'=>?string,
 * 'pilihan'=>[[menit, harga], ...]].
 */
function tambahan_cek_perpanjang(PDO $pdo, array $o, ?array $sesi = null): array
{
    $tolak = static fn (string $a): array => ['boleh' => false, 'alasan' => $a, 'pilihan' => []];
    if (!tambahan_siap($pdo) || !tambahan_sesi_siap($pdo)) {
        return $tolak('Fitur perpanjang sedang disiapkan.');
    }
    require_once __DIR__ . '/tarif.php';
    $kode = (string) ($o['service_code'] ?? '');
    if (($o['service_type'] ?? 'online') === 'offline' || tarif_satuan($kode) !== 'jam') {
        return $tolak('Layanan ini tidak bisa diperpanjang per menit.');
    }
    if (($o['status'] ?? '') !== 'pending') {
        return $tolak('Sesi ini sudah tidak berjalan.');
    }
    $sesi = $sesi ?? sesi_baris($pdo, (int) $o['id']);
    if (!empty($sesi['ditutup_pada'])) {
        return $tolak('Sesi ini sudah ditutup.');
    }
    if (empty($sesi['berakhir_pada'])) {
        return $tolak('Sesi belum dimulai. Perpanjang bisa dipakai setelah talent mulai menemani.');
    }
    if (strtotime((string) $sesi['berakhir_pada']) <= time()) {
        return $tolak('Waktu sesi sudah habis.');
    }
    $sisaJatah = TAMBAHAN_PERPANJANG_MAKS - tambahan_menit($pdo, (int) $o['id']);
    $pilihan = [];
    foreach (TAMBAHAN_PERPANJANG_MENIT as $m) {
        if ($m <= $sisaJatah) {
            $pilihan[] = [$m, tambahan_harga_perpanjang($o, $m)[0]];
        }
    }
    if (!$pilihan) {
        return $tolak('Sesi ini sudah diperpanjang maksimal ' . sesi_lama_teks(TAMBAHAN_PERPANJANG_MAKS) . '.');
    }
    return ['boleh' => true, 'alasan' => null, 'pilihan' => $pilihan];
}

/** Bisa memberi tip untuk order ini? */
function tambahan_cek_tip(array $o): array
{
    $status = (string) ($o['status'] ?? '');
    if ($status === 'pending') {
        return ['boleh' => true, 'alasan' => null];
    }
    if ($status === 'completed') {
        $selesai = strtotime((string) ($o['completed_at'] ?? $o['created_at'] ?? ''));
        if ($selesai && $selesai > time() - TAMBAHAN_TIP_HARI * 86400) {
            return ['boleh' => true, 'alasan' => null];
        }
        return ['boleh' => false, 'alasan' => 'Tip bisa diberikan sampai ' . TAMBAHAN_TIP_HARI . ' hari setelah sesi selesai.'];
    }
    return ['boleh' => false, 'alasan' => 'Tip hanya untuk sesi yang sudah dibayar.'];
}

/** Ambil order milik customer di dalam transaksi, terkunci. */
function tambahan_order_terkunci(PDO $pdo, int $customerId, int $orderId): array
{
    $st = $pdo->prepare('SELECT o.*, t.name AS talent_name, c.name AS customer_name FROM orders o
        JOIN talents t ON t.id = o.talent_id JOIN customers c ON c.id = o.customer_id
        WHERE o.id = ? AND o.customer_id = ?' . (dompet_mysql($pdo) ? ' FOR UPDATE' : ''));
    $st->execute([$orderId, $customerId]);
    $o = $st->fetch(PDO::FETCH_ASSOC);
    if (!$o) {
        throw new DomainException('Pesanan tidak ditemukan.');
    }
    return $o;
}

function tambahan_simpan(PDO $pdo, array $o, string $jenis, int $menit, int $jumlah, int $nilaiAsli, ?string $pesan): int
{
    $persen = $jenis === 'tip'
        ? TAMBAHAN_TIP_PERSEN_TALENT
        : (int) ($o['talent_persen'] ?? 0);
    if ($persen <= 0) {
        require_once __DIR__ . '/saldo.php';
        $persen = SALDO_PERSEN_CADANGAN;
    }
    $pdo->prepare('INSERT INTO order_tambahan (order_id, customer_id, talent_id, jenis, menit, jumlah, nilai_asli, talent_persen, pesan, created_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
        ->execute([(int) $o['id'], (int) $o['customer_id'], (int) $o['talent_id'], $jenis, $menit, $jumlah, $nilaiAsli, $persen,
            $pesan !== null && $pesan !== '' ? mb_substr($pesan, 0, 200) : null, date('Y-m-d H:i:s')]);
    $id = (int) $pdo->lastInsertId();
    dompet_catat($pdo, (int) $o['customer_id'], $jenis, -$jumlah, ['order_id' => (int) $o['id'], 'kunci' => 'tambahan:' . $id, 'oleh' => 'customer']);
    return $id;
}

/**
 * Customer memperpanjang sesi yang sedang berjalan.
 *
 * @return array{ok:bool, error:?string, menit?:int, jumlah?:int, berakhir?:string}
 */
function tambahan_perpanjang(PDO $pdo, int $customerId, int $orderId, int $menit): array
{
    if (!in_array($menit, TAMBAHAN_PERPANJANG_MENIT, true)) {
        return ['ok' => false, 'error' => 'Pilih 15, 30, atau 60 menit.'];
    }
    if (!tambahan_siap($pdo) || !tambahan_sesi_siap($pdo)) {
        return ['ok' => false, 'error' => 'Fitur perpanjang sedang disiapkan. Coba lagi sebentar.'];
    }
    $h = dompet_transaksi($pdo, function () use ($pdo, $customerId, $orderId, $menit) {
        dompet_kunci_customer($pdo, $customerId);
        $o = tambahan_order_terkunci($pdo, $customerId, $orderId);
        $sesi = sesi_baris($pdo, $orderId);
        $cek = tambahan_cek_perpanjang($pdo, $o, $sesi);
        if (!$cek['boleh']) {
            throw new DomainException((string) $cek['alasan']);
        }
        if (!in_array($menit, array_column($cek['pilihan'], 0), true)) {
            throw new DomainException('Sisa jatah perpanjang sesi ini tidak cukup untuk ' . $menit . ' menit.');
        }
        [$harga, $normal] = tambahan_harga_perpanjang($o, $menit);
        $r = dompet_ringkas($pdo, $customerId);
        if ($r['tersedia'] < $harga) {
            throw new DomainException('Saldo kamu ' . format_rupiah($r['tersedia']) . ', kurang ' . format_rupiah($harga - $r['tersedia']) . ' untuk perpanjang ' . $menit . ' menit. Isi saldo dulu ya.');
        }
        tambahan_simpan($pdo, $o, 'perpanjang', $menit, $harga, $normal, null);
        $akhir = date('Y-m-d H:i:s', strtotime((string) $sesi['berakhir_pada']) + $menit * 60);
        $up = $pdo->prepare('UPDATE sesi_order SET berakhir_pada = ?, sisa5_dikirim = 0 WHERE order_id = ? AND ditutup_pada IS NULL');
        $up->execute([$akhir, $orderId]);
        if ($up->rowCount() !== 1) {
            throw new DomainException('Sesi baru saja ditutup. Saldo kamu tidak dipotong.');
        }
        sesi_pesan_sistem($pdo, $orderId, 'Sesi diperpanjang ' . sesi_lama_teks($menit) . '. Sekarang berakhir pukul ' . date('H:i', strtotime($akhir)) . '.');
        return ['ok' => true, 'error' => null, 'menit' => $menit, 'jumlah' => $harga, 'berakhir' => $akhir,
            '_talent' => (int) $o['talent_id'], '_nama' => (string) $o['customer_name']];
    });
    if (!empty($h['ok'])) {
        sesi_push($pdo, 'talent', (int) $h['_talent'], 'Sesi diperpanjang',
            $h['_nama'] . ' menambah ' . sesi_lama_teks($menit) . '. Sesi berakhir pukul ' . date('H:i', strtotime((string) $h['berakhir'])) . '.',
            ['jenis' => 'chat', 'tujuan' => 'chat', 'order_id' => $orderId]);
        unset($h['_talent'], $h['_nama']);
    }
    return $h;
}

/**
 * Customer memberi tip.
 *
 * @return array{ok:bool, error:?string, jumlah?:int}
 */
function tambahan_tip(PDO $pdo, int $customerId, int $orderId, int $jumlah, string $pesan = ''): array
{
    if ($jumlah < TAMBAHAN_TIP_MIN || $jumlah > TAMBAHAN_TIP_MAKS) {
        return ['ok' => false, 'error' => 'Tip minimal ' . format_rupiah(TAMBAHAN_TIP_MIN) . ' dan maksimal ' . format_rupiah(TAMBAHAN_TIP_MAKS) . '.'];
    }
    if ($jumlah % 500 !== 0) {
        return ['ok' => false, 'error' => 'Nominal tip harus kelipatan Rp500.'];
    }
    if (!tambahan_siap($pdo)) {
        return ['ok' => false, 'error' => 'Fitur tip sedang disiapkan. Coba lagi sebentar.'];
    }
    $pesan = trim(preg_replace('/\s+/u', ' ', $pesan) ?? '');
    $h = dompet_transaksi($pdo, function () use ($pdo, $customerId, $orderId, $jumlah, $pesan) {
        dompet_kunci_customer($pdo, $customerId);
        $o = tambahan_order_terkunci($pdo, $customerId, $orderId);
        $cek = tambahan_cek_tip($o);
        if (!$cek['boleh']) {
            throw new DomainException((string) $cek['alasan']);
        }
        $r = dompet_ringkas($pdo, $customerId);
        if ($r['tersedia'] < $jumlah) {
            throw new DomainException('Saldo kamu ' . format_rupiah($r['tersedia']) . ', kurang ' . format_rupiah($jumlah - $r['tersedia']) . ' untuk tip ini. Isi saldo dulu ya.');
        }
        tambahan_simpan($pdo, $o, 'tip', 0, $jumlah, $jumlah, $pesan);
        if (tambahan_sesi_siap($pdo)) {
            sesi_pesan_sistem($pdo, $orderId, $o['customer_name'] . ' memberi tip ' . format_rupiah($jumlah) . ($pesan !== '' ? ': "' . mb_substr($pesan, 0, 200) . '"' : '.'));
        }
        return ['ok' => true, 'error' => null, 'jumlah' => $jumlah, '_talent' => (int) $o['talent_id'], '_nama' => (string) $o['customer_name']];
    });
    if (!empty($h['ok'])) {
        sesi_push($pdo, 'talent', (int) $h['_talent'], 'Kamu dapat tip! 🎉',
            $h['_nama'] . ' memberi tip ' . format_rupiah($jumlah) . '. Masuk ke saldomu setelah sesinya selesai.',
            ['jenis' => 'sesi', 'tujuan' => 'order', 'order_id' => $orderId]);
        unset($h['_talent'], $h['_nama']);
    }
    return $h;
}

/**
 * Bagian talent dari tambahan pada order yang sudah selesai.
 *
 * @return array{omzet:int, bagian:int, tip:int}
 */
function tambahan_bagian_talent(PDO $pdo, int $talentId): array
{
    try {
        $pdo->query('SELECT id FROM order_tambahan LIMIT 0');
    } catch (Throwable $e) {
        return ['omzet' => 0, 'bagian' => 0, 'tip' => 0];
    }
    $st = $pdo->prepare(
        "SELECT COALESCE(SUM(CASE WHEN a.jenis = 'perpanjang' THEN a.nilai_asli ELSE 0 END), 0) AS omzet,
                COALESCE(SUM(ROUND(a.nilai_asli * a.talent_persen / 100)), 0) AS bagian,
                COALESCE(SUM(CASE WHEN a.jenis = 'tip' THEN ROUND(a.nilai_asli * a.talent_persen / 100) ELSE 0 END), 0) AS tip
           FROM order_tambahan a JOIN orders o ON o.id = a.order_id
          WHERE a.talent_id = ? AND o.status = 'completed'"
    );
    $st->execute([$talentId]);
    $r = $st->fetch(PDO::FETCH_ASSOC) ?: [];
    return ['omzet' => (int) ($r['omzet'] ?? 0), 'bagian' => (int) ($r['bagian'] ?? 0), 'tip' => (int) ($r['tip'] ?? 0)];
}

/**
 * Order dibatalkan (refund) atau dialihkan ke talent lain: tip dan perpanjang
 * yang sudah dibayar untuk order ini dikembalikan ke saldo customer. Kunci
 * tambahan-kembali:ID membuat satu tambahan tidak pernah dikembalikan dua kali.
 *
 * @return int jumlah rupiah yang dikembalikan sekarang
 */
function tambahan_kembalikan(PDO $pdo, int $orderId, string $oleh): int
{
    if (!tambahan_siap($pdo)) {
        return 0;
    }
    $st = $pdo->prepare('SELECT * FROM order_tambahan WHERE order_id = ? ORDER BY id');
    $st->execute([$orderId]);
    $total = 0;
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $a) {
        $kunci = 'tambahan-kembali:' . (int) $a['id'];
        $ada = $pdo->prepare('SELECT 1 FROM dompet_mutasi WHERE kunci = ? LIMIT 1');
        $ada->execute([$kunci]);
        if ($ada->fetchColumn()) {
            continue;
        }
        try {
            dompet_catat($pdo, (int) $a['customer_id'], 'refund', (int) $a['jumlah'], [
                'order_id' => $orderId, 'kunci' => $kunci, 'oleh' => $oleh,
                'catatan' => ($a['jenis'] === 'tip' ? 'Tip' : 'Perpanjang sesi') . ' dikembalikan karena pesanan #' . $orderId . ' dibatalkan',
            ]);
            $total += (int) $a['jumlah'];
        } catch (Throwable $e) {
            error_log('[tambahan] kembalikan #' . $a['id'] . ': ' . $e->getMessage());
        }
    }
    return $total;
}
