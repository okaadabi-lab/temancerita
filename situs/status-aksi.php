<?php
/**
 * Aksi kecil di halaman Status (8 Des 2026): suka, laporkan, sembunyikan
 * penulis, hapus status sendiri. Dipanggil lewat fetch, jawabannya JSON.
 */
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/status.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function status_jawab(array $isi, int $kode = 200): void
{
    http_response_code($kode);
    echo json_encode($isi, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_verify((string) ($_POST['csrf_token'] ?? ''))) {
    status_jawab(['ok' => false, 'pesan' => 'Sesi habis. Muat ulang halaman.'], 403);
}

$pdo = temancerita_db();
if (!status_siap($pdo)) {
    status_jawab(['ok' => false, 'pesan' => 'Status belum bisa dipakai.'], 500);
}
$saya = status_saya($pdo);
if (!$saya) {
    status_jawab(['ok' => false, 'pesan' => 'Masuk dulu untuk memakai fitur ini.', 'masuk' => true], 401);
}

$aksi = (string) ($_POST['aksi'] ?? '');
$id = (int) ($_POST['id'] ?? 0);
$st = $pdo->prepare('SELECT * FROM status_posting WHERE id = ? AND dihapus = 0 LIMIT 1');
$st->execute([$id]);
$s = $st->fetch(PDO::FETCH_ASSOC);
if (!$s) {
    status_jawab(['ok' => false, 'pesan' => 'Status sudah tidak ada.'], 404);
}
$kodePenulis = ($s['penulis_tipe'] === 'talent' ? 't' : 'c') . (int) $s['penulis_id'];
$sekarang = date('Y-m-d H:i:s');

if ($aksi === 'suka') {
    $ins = $pdo->prepare('INSERT IGNORE INTO status_suka (status_id, pemberi, created_at) VALUES (?, ?, ?)');
    $ins->execute([$id, $saya['kode'], $sekarang]);
    if ($ins->rowCount() === 0) {
        $pdo->prepare('DELETE FROM status_suka WHERE status_id = ? AND pemberi = ?')->execute([$id, $saya['kode']]);
        $suka = false;
    } else {
        $suka = true;
    }
    $n = $pdo->prepare('SELECT COUNT(*) FROM status_suka WHERE status_id = ?');
    $n->execute([$id]);
    $jumlah = (int) $n->fetchColumn();
    $pdo->prepare('UPDATE status_posting SET jumlah_suka = ? WHERE id = ?')->execute([$jumlah, $id]);
    status_jawab(['ok' => true, 'suka' => $suka, 'jumlah' => $jumlah]);
}

if ($aksi === 'lapor') {
    $alasan = (string) ($_POST['alasan'] ?? 'lainnya');
    if (!isset(STATUS_ALASAN[$alasan])) {
        $alasan = 'lainnya';
    }
    if ($kodePenulis === $saya['kode']) {
        status_jawab(['ok' => false, 'pesan' => 'Ini status kamu sendiri.']);
    }
    $ins = $pdo->prepare('INSERT IGNORE INTO status_laporan (status_id, pelapor, alasan, created_at) VALUES (?, ?, ?, ?)');
    $ins->execute([$id, $saya['kode'], $alasan, $sekarang]);
    $n = $pdo->prepare('SELECT COUNT(*) FROM status_laporan WHERE status_id = ?');
    $n->execute([$id]);
    $jumlah = (int) $n->fetchColumn();
    $sembunyi = $jumlah >= STATUS_LAPORAN_SEMBUNYI ? 1 : (int) $s['disembunyikan'];
    $pdo->prepare('UPDATE status_posting SET jumlah_laporan = ?, disembunyikan = ? WHERE id = ?')->execute([$jumlah, $sembunyi, $id]);
    /* Pelapor juga tidak melihat penulis ini lagi. */
    $pdo->prepare('INSERT IGNORE INTO status_blokir (pemblokir, diblokir, created_at) VALUES (?, ?, ?)')->execute([$saya['kode'], $kodePenulis, $sekarang]);
    if ($ins->rowCount() > 0) {
        try {
            require_once __DIR__ . '/includes/telegram.php';
            tg_kirim($pdo, "🚩 <b>Status dilaporkan</b>\nStatus #" . $id . ' oleh ' . tg_e($s['penulis_tipe']) . ' #' . (int) $s['penulis_id']
                . "\nAlasan: " . tg_e(STATUS_ALASAN[$alasan]) . "\nJumlah laporan: " . $jumlah . ($sembunyi ? ' (otomatis disembunyikan)' : '')
                . "\nCek: " . rtrim(APP_URL, '/') . '/admin/status.php');
        } catch (Throwable $e) {
            error_log('[status] telegram: ' . $e->getMessage());
        }
    }
    status_jawab(['ok' => true, 'pesan' => 'Terima kasih, laporannya kami periksa. Status dari akun ini tidak akan kamu lihat lagi.']);
}

if ($aksi === 'blokir') {
    if ($kodePenulis === $saya['kode']) {
        status_jawab(['ok' => false, 'pesan' => 'Ini status kamu sendiri.']);
    }
    $pdo->prepare('INSERT IGNORE INTO status_blokir (pemblokir, diblokir, created_at) VALUES (?, ?, ?)')->execute([$saya['kode'], $kodePenulis, $sekarang]);
    status_jawab(['ok' => true, 'pesan' => 'Status dari akun ini tidak akan kamu lihat lagi.']);
}

if ($aksi === 'hapus') {
    $lain = status_saya($pdo, 'customer');
    $boleh = $kodePenulis === $saya['kode'] || ($lain !== null && $kodePenulis === $lain['kode']);
    if (!$boleh) {
        status_jawab(['ok' => false, 'pesan' => 'Hanya penulisnya yang bisa menghapus.'], 403);
    }
    $pdo->prepare('UPDATE status_posting SET dihapus = 1 WHERE id = ?')->execute([$id]);
    if (!empty($s['foto']) && strpos((string) $s['foto'], STATUS_DIR . '/') === 0) {
        @unlink(__DIR__ . '/' . $s['foto']);
    }
    status_jawab(['ok' => true, 'pesan' => 'Status dihapus.']);
}

status_jawab(['ok' => false, 'pesan' => 'Aksi tidak dikenal.'], 400);
