<?php
/**
 * TemanCerita - Lama simpan isi chat (14 Des 2026, keputusan Oka).
 *
 * Sesuai kebijakan privasi:
 *   - Isi chat, pesan suara, dan foto di chat disimpan paling lama 1 tahun
 *     setelah sesinya selesai, lalu dihapus otomatis.
 *   - Kalau akun minta dihapus, isi chat di semua pesanannya dihapus paling
 *     lambat 7 hari setelah permintaan masuk.
 *   - Pengecualian: chat pesanan yang laporannya masih ditangani admin
 *     (status bukan "selesai"/"ditolak") disimpan sampai laporannya tuntas,
 *     karena itu bukti untuk memeriksa penyalahgunaan.
 *
 * Yang dihapus adalah isinya (teks, berkas suara, berkas gambar). Barisnya
 * tetap ada dengan teks "Pesan sudah dihapus", supaya waktu dan jumlah pesan
 * masih bisa dipakai untuk menyelesaikan sengketa pembayaran.
 *
 * Dipanggil dari cron/kirim-antrean.php setiap 5 menit, dengan batas jumlah
 * pesanan per putaran supaya cron tidak lama.
 */

declare(strict_types=1);

require_once __DIR__ . '/sesi.php';

const RETENSI_CHAT_HARI = 365;
const RETENSI_HAPUS_AKUN_HARI = 7;
const RETENSI_TEKS_DIHAPUS = 'Pesan sudah dihapus';

/** Pesanan yang isi chat-nya sudah waktunya dihapus dan masih berisi sesuatu. */
function retensi_order_dibersihkan(PDO $pdo, int $batas, ?int $kini = null): array
{
    $kini ??= time();
    $batasSesi = date('Y-m-d H:i:s', $kini - RETENSI_CHAT_HARI * 86400);
    $batasHapus = date('Y-m-d H:i:s', $kini - RETENSI_HAPUS_AKUN_HARI * 86400);
    $berisi = "EXISTS (SELECT 1 FROM chat_pesan c WHERE c.order_id = o.id AND (c.teks <> '" . RETENSI_TEKS_DIHAPUS . "' OR c.berkas IS NOT NULL))";

    $id = [];

    /* 1. Sesi selesai lebih dari setahun lalu. */
    $st = $pdo->prepare("SELECT o.id FROM orders o JOIN sesi_order s ON s.order_id = o.id
        WHERE COALESCE(s.ditutup_pada, s.berakhir_pada) IS NOT NULL
          AND COALESCE(s.ditutup_pada, s.berakhir_pada) < ? AND $berisi
        ORDER BY o.id LIMIT " . (int) $batas);
    $st->execute([$batasSesi]);
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $v) { $id[(int) $v] = true; }

    /* 2. Akun yang minta dihapus 7 hari lalu atau lebih. */
    try {
        $st = $pdo->prepare("SELECT peran, akun_id, email FROM hapus_akun WHERE created_at <= ?");
        $st->execute([$batasHapus]);
        $minta = $st->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        $minta = []; // tabel belum pernah dibuat: belum ada permintaan
    }
    foreach ($minta as $m) {
        $peran = (string) $m['peran'] === 'talent' ? 'talent' : 'customer';
        $akunId = (int) ($m['akun_id'] ?? 0);
        if ($akunId <= 0 && (string) $m['email'] !== '') {
            $cari = $pdo->prepare($peran === 'talent' ? 'SELECT id FROM talents WHERE email = ? LIMIT 1' : 'SELECT id FROM customers WHERE email = ? LIMIT 1');
            $cari->execute([(string) $m['email']]);
            $akunId = (int) $cari->fetchColumn();
        }
        if ($akunId <= 0 || count($id) >= $batas) { continue; }
        $st = $pdo->prepare("SELECT o.id FROM orders o WHERE o.{$peran}_id = ? AND $berisi ORDER BY o.id LIMIT " . (int) $batas);
        $st->execute([$akunId]);
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $v) { $id[(int) $v] = true; }
    }

    /* Laporan yang masih ditangani menahan penghapusan. */
    $hasil = [];
    foreach (array_keys($id) as $orderId) {
        try {
            $st = $pdo->prepare("SELECT COUNT(*) FROM laporan_kasus WHERE order_id = ? AND status NOT IN ('selesai', 'ditolak')");
            $st->execute([$orderId]);
            if ((int) $st->fetchColumn() > 0) { continue; }
        } catch (Throwable $e) {
            // tabel laporan belum ada: tidak ada laporan yang menahan
        }
        $hasil[] = $orderId;
        if (count($hasil) >= $batas) { break; }
    }
    return $hasil;
}

/** Hapus isi chat satu pesanan: berkas suara dan gambar ikut dihapus dari disk. */
function retensi_bersihkan_order(PDO $pdo, int $orderId): int
{
    $st = $pdo->prepare("SELECT jenis, berkas FROM chat_pesan WHERE order_id = ? AND berkas IS NOT NULL");
    $st->execute([$orderId]);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $nama = basename((string) $r['berkas']);
        if ($nama === '') { continue; }
        $folder = (string) $r['jenis'] === 'gambar' ? sesi_folder_gambar() : sesi_folder_suara();
        if (is_file($folder . '/' . $nama)) { @unlink($folder . '/' . $nama); }
    }
    $up = $pdo->prepare("UPDATE chat_pesan SET teks = ?, berkas = NULL, durasi = NULL, jenis = 'teks'
        WHERE order_id = ? AND (teks <> ? OR berkas IS NOT NULL)");
    $up->execute([RETENSI_TEKS_DIHAPUS, $orderId, RETENSI_TEKS_DIHAPUS]);
    return $up->rowCount();
}

/** Satu putaran pembersihan untuk cron. Mengembalikan [jumlah order, jumlah pesan]. */
function retensi_jalankan(PDO $pdo, int $batasOrder = 50, ?int $kini = null): array
{
    $order = 0;
    $pesan = 0;
    foreach (retensi_order_dibersihkan($pdo, $batasOrder, $kini) as $orderId) {
        $pesan += retensi_bersihkan_order($pdo, $orderId);
        $order++;
    }
    return [$order, $pesan];
}
