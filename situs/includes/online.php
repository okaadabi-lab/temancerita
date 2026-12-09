<?php
/**
 * Status tampil talent: Online, Otomatis, atau Offline (16 Nov 2026).
 *
 * Kolom is_active tetap satu-satunya penentu tampil atau tidaknya profil di
 * situs, jadi belasan kueri publik yang sudah ada tidak perlu diubah.
 * Yang baru adalah mode_online:
 *   manual    is_active diatur langsung oleh talent (Online atau Offline).
 *   otomatis  is_active mengikuti jam aktif yang dia isi. Di luar jamnya
 *             profil tersembunyi dengan sendirinya.
 *
 * Talent yang tidak memilih Online maupun Otomatis berarti Offline dan tidak
 * tampil. Talent yang ditangguhkan karena nyawanya habis tidak bisa memilih
 * apa pun sampai admin memulihkan.
 */

require_once __DIR__ . '/nyawa.php';
require_once __DIR__ . '/services.php';

/** 'online' | 'otomatis' | 'offline' */
function online_mode(array $talent): string
{
    if ((string) ($talent['mode_online'] ?? 'manual') === 'otomatis') {
        return 'otomatis';
    }
    return (int) ($talent['is_active'] ?? 0) === 1 ? 'online' : 'offline';
}

/**
 * Talent memilih statusnya.
 *
 * @return array{ok:bool, pesan:string}
 */
function online_setel(PDO $pdo, array $talent, string $mode): array
{
    $id = (int) $talent['id'];
    if (!in_array($mode, ['online', 'otomatis', 'offline'], true)) {
        return ['ok' => false, 'pesan' => 'Pilihan status tidak dikenal.'];
    }
    $siap = nyawa_siap($pdo);

    if ($mode !== 'offline' && $siap) {
        $ny = nyawa_status($pdo, $id);
        if ($ny['ditangguhkan']) {
            return ['ok' => false, 'pesan' => 'Nyawamu habis, jadi akunmu ditangguhkan dan belum bisa online. Hubungi admin untuk memulihkannya.'];
        }
    }

    if ($mode === 'otomatis') {
        if (!$siap) {
            return ['ok' => false, 'pesan' => 'Mode Otomatis belum aktif di server. Coba lagi sebentar.'];
        }
        $jadwal = availability_parse($talent['availability'] ?? null);
        if (!$jadwal) {
            return ['ok' => false, 'pesan' => 'Isi dulu jam aktifmu di tab Layanan & Jadwal. Mode Otomatis menampilkan profilmu hanya di jam itu.'];
        }
        $tampil = availability_is_now($jadwal) ? 1 : 0;
        $pdo->prepare("UPDATE talents SET mode_online = 'otomatis', is_active = ? WHERE id = ?")->execute([$tampil, $id]);
        return ['ok' => true, 'pesan' => 'Mode Otomatis menyala. Profilmu tampil hanya di jam aktifmu' . ($tampil ? ', dan sekarang sedang tampil.' : ', dan sekarang sedang di luar jam itu.')];
    }

    $nyala = $mode === 'online' ? 1 : 0;
    if ($siap) {
        $pdo->prepare("UPDATE talents SET mode_online = 'manual', is_active = ? WHERE id = ?")->execute([$nyala, $id]);
    } else {
        $pdo->prepare('UPDATE talents SET is_active = ? WHERE id = ?')->execute([$nyala, $id]);
    }
    return ['ok' => true, 'pesan' => $nyala
        ? 'Status diubah jadi Online. Profilmu tampil di halaman utama. Ingat, membatalkan order yang sudah dibayar mengurangi 1 nyawa.'
        : 'Status diubah jadi Offline. Profilmu disembunyikan dari halaman utama sampai kamu online lagi.'];
}

/**
 * Samakan is_active semua talent bermode Otomatis dengan jam aktifnya.
 * Dipanggil dari halaman publik, paling sering sekali per menit. Penandanya
 * berkas kecil, bukan baris database, supaya pengunjung biasa tidak menambah
 * kueri.
 *
 * @return int jumlah talent yang statusnya berubah, -1 kalau dilewati
 */
function online_sinkron_otomatis(PDO $pdo, bool $paksa = false, ?DateTimeInterface $kini = null): int
{
    $tanda = __DIR__ . '/../cron/sinkron-online.tanda';
    if (!$paksa) {
        $mt = @filemtime($tanda);
        if ($mt !== false && (time() - $mt) < 60) {
            return -1;
        }
        @touch($tanda);
    }
    if (!nyawa_siap($pdo)) {
        return -1;
    }
    $ubah = 0;
    try {
        $baris = $pdo->query("SELECT id, is_active, availability, ditangguhkan_pada FROM talents WHERE mode_online = 'otomatis' AND is_approved = 1 AND arsip_pada IS NULL")->fetchAll(PDO::FETCH_ASSOC);
        $up = $pdo->prepare('UPDATE talents SET is_active = ? WHERE id = ?');
        foreach ($baris as $t) {
            $jadwal = availability_parse($t['availability'] ?? null);
            /* Jadwal dikosongkan sesudah memilih Otomatis: tidak ada jam
               untuk diikuti, jadi dihitung offline. */
            $harus = ($jadwal && empty($t['ditangguhkan_pada']) && availability_is_now($jadwal, $kini)) ? 1 : 0;
            if ((int) $t['is_active'] !== $harus) {
                $up->execute([$harus, (int) $t['id']]);
                $ubah++;
            }
        }
    } catch (Throwable $e) {
        error_log('[online] sinkron gagal: ' . $e->getMessage());
        return -1;
    }
    return $ubah;
}
