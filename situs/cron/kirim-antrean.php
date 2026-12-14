<?php
/**
 * TemanCerita - Pengirim antrean email otomatis.
 *
 * Dipanggil oleh cron job Hostinger setiap 5 menit:
 *   /usr/bin/php /home/USER/domains/temanceritaa.com/public_html/cron/kirim-antrean.php
 *
 * Bisa juga dipanggil lewat browser dengan kunci:
 *   https://temanceritaa.com/cron/kirim-antrean.php?kunci=...
 *
 * Tugasnya sederhana: memanggil email_outbox_proses() berulang kali sampai
 * antrean habis, jatah harian mentok, atau anggaran waktu satu putaran habis.
 * Rem kuota harian tetap ada di dalam email_outbox_proses(), skrip ini tidak
 * boleh menembusnya.
 */

declare(strict_types=1);

const CRON_KUNCI = 'tc-kirim-4f8a1c6b2d9e';
const CRON_MAKS_EMAIL = 40;      // batas email per satu putaran cron
const CRON_UKURAN_BATCH = 5;     // sekali panggil email_outbox_proses
const CRON_ANGGARAN_DETIK = 45;  // berhenti sebelum PHP kena batas waktu

$viaCli = PHP_SAPI === 'cli';

if (!$viaCli) {
    header('Content-Type: text/plain; charset=utf-8');
    $kunci = (string) ($_GET['kunci'] ?? '');
    if (!hash_equals(CRON_KUNCI, $kunci)) {
        http_response_code(403);
        echo "Kunci salah.\n";
        exit;
    }
}

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/mailer.php';
require_once __DIR__ . '/../includes/orders.php';

/**
 * Kunci antar-proses supaya dua cron tidak mengirim antrean yang sama.
 * Kalau putaran sebelumnya masih jalan, putaran ini keluar diam-diam.
 */
/* Nama kunci memuat jejak folder: situs uji (public_html/uji) punya cron
   sendiri di server yang sama, dan tidak boleh saling menunggu dengan cron
   website asli. */
$kunciFile = sys_get_temp_dir() . '/tc-kirim-antrean-' . substr(md5(__DIR__), 0, 8) . '.lock';
$pegangan = fopen($kunciFile, 'c');
if ($pegangan === false) {
    cron_catat('gagal membuka berkas kunci');
    echo "Gagal membuka berkas kunci.\n";
    exit(1);
}
if (!flock($pegangan, LOCK_EX | LOCK_NB)) {
    echo "Putaran sebelumnya masih berjalan, dilewati.\n";
    exit(0);
}

$mulai = microtime(true);
$total = ['terkirim' => 0, 'gagal' => 0, 'menyerah' => 0, 'dilewati' => 0, 'putaran' => 0];

try {
    $pdo = temancerita_db();

    while (true) {
        if ($total['putaran'] >= (int) ceil(CRON_MAKS_EMAIL / CRON_UKURAN_BATCH)) {
            break;
        }
        if (microtime(true) - $mulai > CRON_ANGGARAN_DETIK) {
            break;
        }

        $ringkas = email_outbox_proses($pdo, CRON_UKURAN_BATCH);
        $total['putaran']++;

        $adaKerja = false;
        foreach (['terkirim', 'gagal', 'menyerah', 'dilewati'] as $k) {
            $n = (int) ($ringkas[$k] ?? 0);
            if ($n > 0) {
                $adaKerja = true;
                $total[$k] += $n;
            }
        }

        // Antrean habis, jatah harian mentok, atau tidak ada yang jatuh tempo.
        if (!$adaKerja) {
            break;
        }

        // Jeda kecil supaya Brevo tidak melihat lonjakan mendadak.
        usleep(400000);
    }
} catch (Throwable $e) {
    cron_catat('error: ' . $e->getMessage());
    echo "Error: " . $e->getMessage() . "\n";
    flock($pegangan, LOCK_UN);
    fclose($pegangan);
    exit(1);
}

/* Pengingat untuk customer yang pesanannya belum dibayar. Ditumpangkan ke cron
   yang sudah jalan supaya tidak perlu jadwal baru di hPanel. Satu order hanya
   diingatkan sekali, ditandai lewat kolom orders.ingat_pada. Dibungkus
   try/catch karena tugas utama cron ini tetap mengirim antrean email. */
$ingat = ['dikirim' => 0, 'dilewati' => 0];
try {
    $ingat = order_ingatkan_customer($pdo, 3, 24, 10);
} catch (Throwable $eIngat) {
    cron_catat('pengingat order gagal: ' . $eIngat->getMessage());
}

/* Booking terjadwal: lepas slot yang tidak dibayar, kembalikan ke saldo
   booking yang tidak dijawab talent dalam 1 jam, dan ingatkan booking yang
   mulai 15 menit lagi. */
try {
    require_once __DIR__ . '/../includes/booking.php';
    booking_periksa_semua($pdo, 50);
} catch (Throwable $eBooking) {
    cron_catat('periksa booking gagal: ' . $eBooking->getMessage());
}

/* Sesi chat/telepon di aplikasi yang tidak sedang dibuka siapa pun: tutup
   yang waktunya habis dan kirim peringatan lambat membalas. */
try {
    require_once __DIR__ . '/../includes/sesi.php';
    sesi_periksa_semua($pdo, 80);
} catch (Throwable $eSesi) {
    cron_catat('periksa sesi gagal: ' . $eSesi->getMessage());
}

/* Lama simpan isi chat (kebijakan privasi 14 Des 2026): hapus isi chat 1 tahun
   setelah sesi selesai, dan 7 hari setelah permintaan hapus akun. */
try {
    require_once __DIR__ . '/../includes/retensi.php';
    [$retOrder, $retPesan] = retensi_jalankan($pdo, 50);
    if ($retOrder > 0) {
        cron_catat('retensi chat: ' . $retOrder . ' pesanan, ' . $retPesan . ' pesan dihapus isinya');
    }
} catch (Throwable $eRetensi) {
    cron_catat('retensi chat gagal: ' . $eRetensi->getMessage());
}

/* QRIS Midtrans: jaring terakhir kalau notifikasi pembayaran tidak sampai. */
try {
    require_once __DIR__ . '/../includes/midtrans.php';
    midtrans_cek_semua($pdo, 30);
} catch (Throwable $eMidtrans) {
    cron_catat('cek midtrans gagal: ' . $eMidtrans->getMessage());
}

$lama = round(microtime(true) - $mulai, 1);
$pesan = sprintf(
    'terkirim=%d gagal=%d menyerah=%d dilewati=%d putaran=%d ingat=%d lama=%ss',
    $total['terkirim'],
    $total['gagal'],
    $total['menyerah'],
    $total['dilewati'],
    $total['putaran'],
    $ingat['dikirim'],
    $lama
);

// Hanya catat kalau memang ada yang dikerjakan, supaya log tidak penuh baris kosong.
if ($total['terkirim'] + $total['gagal'] + $total['menyerah'] + $total['dilewati'] + $ingat['dikirim'] > 0) {
    cron_catat($pesan);
}

echo $pesan . "\n";

flock($pegangan, LOCK_UN);
fclose($pegangan);

/** Tulis satu baris ke cron/kirim-antrean.log (maks 200 KB, dipangkas otomatis). */
function cron_catat(string $pesan): void
{
    $berkas = __DIR__ . '/kirim-antrean.log';
    if (is_file($berkas) && filesize($berkas) > 200000) {
        $isi = (string) file_get_contents($berkas);
        file_put_contents($berkas, substr($isi, -100000));
    }
    file_put_contents(
        $berkas,
        date('Y-m-d H:i:s') . ' ' . $pesan . "\n",
        FILE_APPEND | LOCK_EX
    );
}
