<?php
/**
 * TemanCerita - Alur rekrutmen Batch 2: keputusan HRD dan jadwal interview.
 *
 * Alurnya:
 *   1. Talent daftar, lalu mengerjakan tes 30 soal (includes/tes2.php).
 *   2. HRD membuka admin > Seleksi, melihat nilai dan jawaban, lalu memilih
 *      Lolos atau Tidak lolos.
 *   3. Yang lolos menerima email untuk masuk ke website. Baru di tahap ini
 *      link grup WhatsApp Batch 2 muncul (di email dan di dashboard), bersama
 *      tombol untuk memilih satu slot interview yang dibuat HRD di admin >
 *      Jadwal Interview. Talent yang belum atau tidak lolos tidak pernah
 *      melihat link grupnya.
 *   5. Interview lewat video call WhatsApp. Setelah itu HRD menyetujui talent
 *      atau menyatakan belum lolos wawancara.
 *
 * Tidak ada Google Sheets: semua slot dan pilihan jadwal disimpan di tabel
 * interview_slot. Satu slot hanya bisa diisi satu talent (UNIQUE talent_id),
 * dan pengisiannya memakai UPDATE bersyarat supaya dua orang yang menekan
 * tombol di detik yang sama tidak bisa mendapat slot yang sama.
 */

require_once __DIR__ . '/tes2.php';
require_once __DIR__ . '/seleksi.php';
require_once __DIR__ . '/angkatan.php';

const TES2_JUMLAH_LABEL = '30 soal pilihan ganda';
const REKRUT_DURASI_DEFAULT = 20;      // menit per slot interview
const REKRUT_BATAS_UBAH_JAM = 3;       // jadwal bisa diubah sampai 3 jam sebelum mulai
const REKRUT_BATAS_PILIH_MENIT = 60;   // slot yang mulai kurang dari 1 jam lagi tidak bisa dipilih
const REKRUT_STATUS_SLOT = ['buka' => 'Kosong', 'dipesan' => 'Terisi', 'selesai' => 'Sudah interview', 'tidak_hadir' => 'Tidak hadir'];
const REKRUT_HARI = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
const REKRUT_BULAN = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

/** "Senin, 14 Okt 2026 · 14.00 WIB" */
function rekrut_label_waktu(string $mulai, bool $tahun = true): string
{
    $t = strtotime($mulai);
    if ($t === false) {
        return '';
    }
    return REKRUT_HARI[(int) date('w', $t)] . ', ' . (int) date('j', $t) . ' ' . REKRUT_BULAN[(int) date('n', $t)]
        . ($tahun ? ' ' . date('Y', $t) : '') . ' · ' . date('H.i', $t) . ' WIB';
}

/**
 * Talent Batch 2 boleh melihat link grup WhatsApp hanya setelah HRD
 * menyatakan lolos tes. Aturannya sama dengan boleh memilih jadwal interview.
 */
function rekrut_boleh_gabung_grup(PDO $pdo, array $talent): bool
{
    /* Keputusan 6 Nov 2026: link grup hanya untuk yang sudah RESMI jadi
       talent, bukan yang baru lolos tes. Sebelumnya syaratnya sama dengan
       boleh memilih jadwal interview, jadi orang yang lolos tes tapi belum
       interview sudah bisa masuk grup, lalu grupnya berisi orang yang
       akhirnya tidak diterima dan harus dikeluarkan satu-satu.

       rekrut_boleh_pilih_jadwal() sengaja TIDAK dipakai lagi di sini, karena
       fungsi itu justru menolak yang is_approved = 1. */
    return rekrut_link_grup($pdo) !== '' && (int) ($talent['is_approved'] ?? 0) === 1;
}

/**
 * Link grup WhatsApp untuk talent Batch 2 yang lolos.
 *
 * Keputusan 5 Nov 2026: yang lolos masuk ke grup talent yang sudah ada
 * (grup Batch 1), bukan grup Batch 2 yang terpisah. Jadi kalau
 * wa_group_link_batch2 kosong, dipakai wa_group_link. Sebelumnya kosong
 * berarti talent Batch 2 tidak melihat link apa pun; itu sengaja, supaya
 * tidak ada yang nyasar ke grup Batch 1 sebelum diputuskan. Sekarang
 * nyasarnya bukan masalah lagi karena memang itu tujuannya.
 *
 * Kalau suatu saat grupnya mau dipisah lagi, tinggal isi
 * wa_group_link_batch2 di halaman admin Blast WhatsApp. Yang terisi menang.
 *
 * Siapa yang boleh melihatnya diatur di rekrut_boleh_gabung_grup(): hanya
 * talent yang sudah resmi jadi talent (is_approved = 1), bukan yang baru
 * lolos tes.
 */
function rekrut_link_grup(PDO $pdo): string
{
    $batch2 = trim((string) app_setting($pdo, 'wa_group_link_batch2', ''));
    return $batch2 !== '' ? $batch2 : trim((string) app_setting($pdo, 'wa_group_link', ''));
}

function rekrut_nama_grup(PDO $pdo): string
{
    $linkBatch2 = trim((string) app_setting($pdo, 'wa_group_link_batch2', ''));
    return $linkBatch2 !== ''
        ? (string) app_setting($pdo, 'wa_group_name_batch2', 'TemanCerita Batch 2')
        : (string) app_setting($pdo, 'wa_group_name', 'TemanCerita Batch 1');
}

/**
 * Apakah email "kamu diterima" sudah pernah terkirim ke alamat ini.
 *
 * Penandanya tabel email_log, bukan kolom baru di interview_slot, supaya
 * tidak perlu migrasi SQL dan tidak ada kolom yang bisa lupa diisi. Yang
 * dihitung cuma kiriman yang berhasil, jadi kalau dulu gagal, tombol kirim
 * ulang tetap mau bekerja.
 */
function rekrut_sudah_dikabari_diterima(PDO $pdo, string $email): bool
{
    try {
        $st = $pdo->prepare("SELECT 1 FROM email_log
                              WHERE tujuan = ? AND keperluan LIKE 'diterima%' AND berhasil = 1
                              LIMIT 1");
        $st->execute([$email]);
        return $st->fetchColumn() !== false;
    } catch (Throwable $e) {
        /* Kalau tabelnya tidak bisa dibaca, lebih baik dianggap belum pernah
           dikirim: talent kebanyakan email jauh lebih ringan akibatnya
           daripada talent yang diterima tapi tidak pernah dikabari. */
        return false;
    }
}

/** Email "kamu diterima jadi talent", dikirim setelah HRD menyetujui hasil interview. */
function rekrut_kirim_diterima(PDO $pdo, array $talent): array
{
    $isi = rekrut_isi_diterima($pdo, $talent);
    if (!function_exists('smtp_send')) {
        return ['ok' => false, 'error' => 'Pengirim email tidak tersedia.'];
    }
    return smtp_send($pdo, (string) $talent['email'], $isi['nama'], $isi['judul'], $isi['html'], $isi['teks'], 'diterima');
}

/**
 * Isi email penerimaan. Dipisah supaya bisa diuji tanpa mengirim apa pun.
 * @return array{nama: string, judul: string, html: string, teks: string}
 */
function rekrut_isi_diterima(PDO $pdo, array $talent): array
{
    $nama = trim((string) ($talent['name'] ?? ''));
    $panggil = $nama !== '' ? explode(' ', $nama)[0] : 'kamu';
    $situs = defined('APP_URL') ? rtrim((string) APP_URL, '/') : 'https://temanceritaa.com';
    $link = $situs . '/masuk';
    $grup = rekrut_link_grup($pdo);
    $grupNama = rekrut_nama_grup($pdo);
    $judul = 'Kamu diterima jadi talent TemanCerita';

    $teks = "Halo $panggil,\n\n"
        . "Selamat, kamu resmi diterima jadi talent TemanCerita.\n\n"
        . "Profilmu sekarang sudah tampil di website dan kamu sudah bisa menerima order.\n\n"
        . ($grup !== ''
            ? "Satu langkah lagi: gabung grup WhatsApp talent $grupNama. Semua pengumuman, jadwal, dan info order dibagikan di sana.\n$grup\n\n"
            : "Link grup WhatsApp talent akan kami kirim menyusul.\n\n")
        . "Yang perlu kamu cek di dashboard:\n"
        . "1. Masuk ke $link dengan email dan sandi yang kamu pakai saat daftar.\n"
        . "2. Lengkapi profil, tarif per layanan, dan jam aktifmu.\n"
        . "3. Isi rekening pencairan supaya pembayaran bisa diproses.\n\n"
        . "Kalau ada yang mau ditanyakan, balas email ini atau chat admin lewat tombol di website.\n\n"
        . "Selamat bergabung,\nTim TemanCerita";

    $html = '<div style="font-family:Arial,sans-serif;font-size:15px;line-height:1.65;color:#1F2A44;max-width:560px">'
        . '<p>Halo ' . htmlspecialchars($panggil, ENT_QUOTES) . ',</p>'
        . '<p><b>Selamat, kamu resmi diterima jadi talent TemanCerita.</b></p>'
        . '<p>Profilmu sekarang sudah tampil di website dan kamu sudah bisa menerima order.</p>'
        . ($grup !== ''
            ? '<p>Satu langkah lagi: gabung grup WhatsApp talent <b>' . htmlspecialchars($grupNama, ENT_QUOTES) . '</b>. '
              . 'Semua pengumuman, jadwal, dan info order dibagikan di sana.</p>'
              . '<p style="margin:22px 0"><a href="' . htmlspecialchars($grup, ENT_QUOTES) . '" style="background:#25D366;color:#fff;text-decoration:none;padding:12px 22px;border-radius:999px;font-weight:bold">Gabung grup WhatsApp talent</a></p>'
            : '<p>Link grup WhatsApp talent akan kami kirim menyusul.</p>')
        . '<p>Yang perlu kamu cek di dashboard:</p>'
        . '<ol><li>Masuk ke <a href="' . htmlspecialchars($link, ENT_QUOTES) . '">' . htmlspecialchars($link, ENT_QUOTES) . '</a> dengan email dan sandi yang kamu pakai saat daftar.</li>'
        . '<li>Lengkapi profil, tarif per layanan, dan jam aktifmu.</li>'
        . '<li>Isi rekening pencairan supaya pembayaran bisa diproses.</li></ol>'
        . '<p>Kalau ada yang mau ditanyakan, balas email ini atau chat admin lewat tombol di website.</p>'
        . '<p>Selamat bergabung,<br>Tim TemanCerita</p></div>';

    return ['nama' => $nama, 'judul' => $judul, 'html' => $html, 'teks' => $teks];
}

/** Slot interview milik seorang talent (yang masih berlaku), atau null. */
function rekrut_slot_talent(PDO $pdo, int $talentId): ?array
{
    $st = $pdo->prepare('SELECT * FROM interview_slot WHERE talent_id = ? LIMIT 1');
    $st->execute([$talentId]);
    $b = $st->fetch(PDO::FETCH_ASSOC);
    return $b ?: null;
}

/** Slot kosong yang masih bisa dipilih talent, urut dari yang paling dekat. */
function rekrut_slot_kosong(PDO $pdo, int $hariKeDepan = 21): array
{
    $st = $pdo->prepare(
        "SELECT * FROM interview_slot
          WHERE talent_id IS NULL AND status = 'buka'
            AND mulai > DATE_ADD(NOW(), INTERVAL " . REKRUT_BATAS_PILIH_MENIT . " MINUTE)
            AND mulai < DATE_ADD(NOW(), INTERVAL ? DAY)
          ORDER BY mulai ASC LIMIT 300"
    );
    $st->execute([max(1, min(60, $hariKeDepan))]);
    return $st->fetchAll(PDO::FETCH_ASSOC);
}

/** Apakah talent ini boleh memilih jadwal: Batch 2, tesnya dinyatakan lolos, belum disetujui, belum ditolak. */
function rekrut_boleh_pilih_jadwal(PDO $pdo, array $talent): bool
{
    if ((int) ($talent['is_approved'] ?? 0) === 1 || seleksi_ditolak($talent)) {
        return false;
    }
    if (angkatan_dari_tanggal((string) ($talent['created_at'] ?? '')) !== 'baru') {
        return false;
    }
    $h = tes2_hasil($pdo, (int) $talent['id']);
    return $h !== null && $h['status'] !== 'berjalan' && $h['keputusan'] === 'lulus';
}

/**
 * Talent memilih (atau mengganti) slot interview.
 * @return array{ok: bool, error?: string, slot?: array}
 */
function rekrut_pilih_slot(PDO $pdo, array $talent, int $slotId): array
{
    $talentId = (int) $talent['id'];
    if (!rekrut_boleh_pilih_jadwal($pdo, $talent)) {
        return ['ok' => false, 'error' => 'Jadwal interview hanya bisa dipilih setelah kamu dinyatakan lolos tes.'];
    }
    $lama = rekrut_slot_talent($pdo, $talentId);
    if ($lama && (int) $lama['id'] === $slotId) {
        return ['ok' => true, 'slot' => $lama];
    }
    if ($lama && !rekrut_boleh_ubah($lama)) {
        return ['ok' => false, 'error' => 'Jadwal kamu sudah terlalu dekat atau sudah lewat, jadi tidak bisa diganti lagi. Hubungi admin kalau ada kendala.'];
    }
    $pdo->beginTransaction();
    try {
        if ($lama) {
            $pdo->prepare("UPDATE interview_slot SET talent_id = NULL, dipilih_pada = NULL, status = 'buka' WHERE id = ? AND talent_id = ?")
                ->execute([(int) $lama['id'], $talentId]);
        }
        $st = $pdo->prepare(
            "UPDATE interview_slot SET talent_id = ?, dipilih_pada = NOW(), status = 'dipesan'
              WHERE id = ? AND talent_id IS NULL AND status = 'buka'
                AND mulai > DATE_ADD(NOW(), INTERVAL " . REKRUT_BATAS_PILIH_MENIT . " MINUTE)"
        );
        $st->execute([$talentId, $slotId]);
        if ($st->rowCount() !== 1) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Slot itu baru saja diambil orang lain atau sudah tidak tersedia. Pilih jam lain ya.'];
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['ok' => false, 'error' => 'Jadwal gagal disimpan. Coba lagi sebentar.'];
    }
    return ['ok' => true, 'slot' => rekrut_slot_talent($pdo, $talentId)];
}

/** Jadwal masih boleh diganti atau dibatalkan talent kalau mulainya lebih dari 3 jam lagi. */
function rekrut_boleh_ubah(array $slot): bool
{
    return ($slot['status'] ?? '') === 'dipesan'
        && strtotime((string) $slot['mulai']) - time() > REKRUT_BATAS_UBAH_JAM * 3600;
}

function rekrut_batal_slot(PDO $pdo, int $talentId): array
{
    $slot = rekrut_slot_talent($pdo, $talentId);
    if (!$slot) {
        return ['ok' => false, 'error' => 'Kamu belum memilih jadwal.'];
    }
    if (!rekrut_boleh_ubah($slot)) {
        return ['ok' => false, 'error' => 'Jadwal kurang dari ' . REKRUT_BATAS_UBAH_JAM . ' jam lagi, jadi tidak bisa dibatalkan dari sini. Hubungi admin.'];
    }
    $pdo->prepare("UPDATE interview_slot SET talent_id = NULL, dipilih_pada = NULL, status = 'buka' WHERE id = ? AND talent_id = ?")
        ->execute([(int) $slot['id'], $talentId]);
    return ['ok' => true];
}

/**
 * HRD membuat banyak slot sekaligus dalam satu hari.
 * Slot yang jamnya sudah ada dilewati, jadi aman ditekan dua kali.
 * @return array{ok: bool, error?: string, dibuat?: int, dilewati?: int}
 */
function rekrut_buat_slot(PDO $pdo, string $tanggal, string $jamMulai, string $jamSelesai, int $durasi, string $oleh): array
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal) || !preg_match('/^\d{2}:\d{2}$/', $jamMulai) || !preg_match('/^\d{2}:\d{2}$/', $jamSelesai)) {
        return ['ok' => false, 'error' => 'Tanggal atau jam tidak valid.'];
    }
    if ($durasi < 10 || $durasi > 120) {
        return ['ok' => false, 'error' => 'Durasi per slot antara 10 dan 120 menit.'];
    }
    $awal = strtotime($tanggal . ' ' . $jamMulai . ':00');
    $akhir = strtotime($tanggal . ' ' . $jamSelesai . ':00');
    if ($awal === false || $akhir === false || $akhir <= $awal) {
        return ['ok' => false, 'error' => 'Jam selesai harus setelah jam mulai.'];
    }
    if ($awal < time()) {
        return ['ok' => false, 'error' => 'Slot tidak bisa dibuat untuk waktu yang sudah lewat.'];
    }
    if (($akhir - $awal) / 60 / $durasi > 48) {
        return ['ok' => false, 'error' => 'Terlalu banyak slot sekaligus. Maksimal 48 slot per hari.'];
    }
    $ins = $pdo->prepare(
        "INSERT IGNORE INTO interview_slot (mulai, durasi_menit, status, dibuat_oleh, created_at) VALUES (?, ?, 'buka', ?, NOW())"
    );
    $dibuat = 0; $dilewati = 0;
    for ($t = $awal; $t + $durasi * 60 <= $akhir; $t += $durasi * 60) {
        $ins->execute([date('Y-m-d H:i:s', $t), $durasi, mb_substr($oleh, 0, 60)]);
        $ins->rowCount() === 1 ? $dibuat++ : $dilewati++;
    }
    return ['ok' => true, 'dibuat' => $dibuat, 'dilewati' => $dilewati];
}

/** Hapus slot yang masih kosong. Slot yang sudah dipilih talent tidak bisa dihapus dari sini. */
function rekrut_hapus_slot(PDO $pdo, int $slotId): bool
{
    $st = $pdo->prepare("DELETE FROM interview_slot WHERE id = ? AND talent_id IS NULL");
    $st->execute([$slotId]);
    return $st->rowCount() === 1;
}

/** HRD menandai hasil sebuah slot: selesai, tidak_hadir, atau melepas talent dari slot. */
function rekrut_tandai_slot(PDO $pdo, int $slotId, string $aksi): bool
{
    if ($aksi === 'lepas') {
        $st = $pdo->prepare("UPDATE interview_slot SET talent_id = NULL, dipilih_pada = NULL, status = 'buka' WHERE id = ?");
    } elseif (in_array($aksi, ['selesai', 'tidak_hadir', 'dipesan'], true)) {
        $st = $pdo->prepare("UPDATE interview_slot SET status = ? WHERE id = ? AND talent_id IS NOT NULL");
        $st->execute([$aksi, $slotId]);
        return $st->rowCount() === 1;
    } else {
        return false;
    }
    $st->execute([$slotId]);
    return $st->rowCount() === 1;
}

/**
 * Keputusan HRD atas hasil tes Batch 2.
 *   lulus  -> email ajakan memilih jadwal interview dikirim
 *   tidak  -> talent melihat pesan belum lolos tes di dashboard
 *   menunggu -> keputusan dibatalkan
 * @return array{ok: bool, error?: string, email?: array}
 */
function rekrut_putuskan(PDO $pdo, int $hasilId, string $keputusan, string $oleh, bool $kirimEmail = true): array
{
    if (!in_array($keputusan, ['lulus', 'tidak', 'menunggu'], true)) {
        return ['ok' => false, 'error' => 'Keputusan tidak dikenal.'];
    }
    $st = $pdo->prepare('SELECT h.*, t.name, t.email, t.is_approved FROM tes_hasil h JOIN talents t ON t.id = h.talent_id WHERE h.id = ? AND h.versi = ?');
    $st->execute([$hasilId, TES2_VERSI]);
    $b = $st->fetch(PDO::FETCH_ASSOC);
    if (!$b) {
        return ['ok' => false, 'error' => 'Hasil tes Batch 2 tidak ditemukan.'];
    }
    if ($b['status'] === 'berjalan') {
        return ['ok' => false, 'error' => 'Tes ini belum dikumpulkan.'];
    }
    $talentId = (int) $b['talent_id'];
    $pdo->prepare('UPDATE tes_hasil SET keputusan = ?, dinilai_oleh = ?, dinilai_pada = NOW() WHERE id = ?')
        ->execute([$keputusan, mb_substr($oleh, 0, 60), $hasilId]);

    if ($keputusan === 'tidak') {
        seleksi_tolak($pdo, $talentId, 'tes', $oleh);
        $slot = rekrut_slot_talent($pdo, $talentId);
        if ($slot && $slot['status'] === 'dipesan') {
            rekrut_tandai_slot($pdo, (int) $slot['id'], 'lepas');
        }
        return ['ok' => true];
    }
    // Lulus atau dibatalkan: pengumuman belum lolos tahap tes (kalau ada) dicabut.
    $pdo->prepare("UPDATE talents SET tolak_tahap = NULL, tolak_pada = NULL, tolak_oleh = NULL WHERE id = ? AND tolak_tahap = 'tes'")
        ->execute([$talentId]);
    if ($keputusan === 'menunggu') {
        return ['ok' => true];
    }
    $email = ['ok' => false, 'error' => 'tidak dikirim'];
    if ($kirimEmail) {
        $email = rekrut_kirim_undangan($pdo, $b);
        if (!empty($email['ok']) || !empty($email['antre'])) {
            $pdo->prepare('UPDATE tes_hasil SET dichat_pada = NOW(), dichat_oleh = ? WHERE id = ?')
                ->execute([mb_substr('email: ' . $oleh, 0, 60), $hasilId]);
        }
    }
    return ['ok' => true, 'email' => $email];
}

/** Email "kamu lolos tes, pilih jadwal interview". */
function rekrut_kirim_undangan(PDO $pdo, array $talent): array
{
    $isi = rekrut_isi_undangan($pdo, $talent);
    if (!function_exists('smtp_send')) {
        return ['ok' => false, 'error' => 'Pengirim email tidak tersedia.'];
    }
    return smtp_send($pdo, (string) $talent['email'], $isi['nama'], $isi['judul'], $isi['html'], $isi['teks'], 'seleksi');
}

/**
 * Isi email undangan, dipisah supaya bisa diuji tanpa mengirim email.
 * Link grup WhatsApp Batch 2 ikut di email ini karena grupnya memang baru
 * terbuka untuk talent yang lolos tes.
 * @return array{nama: string, judul: string, html: string, teks: string}
 */
function rekrut_isi_undangan(PDO $pdo, array $talent): array
{
    $nama = trim((string) ($talent['name'] ?? ''));
    $panggil = $nama !== '' ? explode(' ', $nama)[0] : 'kamu';
    $situs = defined('APP_URL') ? rtrim((string) APP_URL, '/') : 'https://temanceritaa.com';
    $link = $situs . '/masuk';
    $judul = 'Kamu lolos tes seleksi TemanCerita, pilih jadwal interview';
    /* Link grup sengaja tidak diambil di sini. Keputusan 6 Nov 2026: grup
       hanya untuk yang sudah resmi jadi talent. Email ini dikirim waktu orang
       baru lolos tes, jadi dia belum berhak. */
    $teks = "Halo $panggil,\n\n"
        . "Selamat, kamu lolos tes seleksi talent TemanCerita.\n\n"
        . "Langkah berikutnya adalah interview singkat lewat video call WhatsApp bersama HRD kami. "
        . "Jadwalnya kamu pilih sendiri:\n\n"
        . "1. Masuk ke $link dengan email dan sandi yang kamu pakai saat daftar.\n"
        . "2. Di dashboard, klik \"Pilih jadwal interview\".\n"
        . "3. Pilih hari dan jam yang paling pas. Slotnya terbatas, siapa cepat dia dapat.\n\n"
        . "Pastikan nomor WhatsApp di profilmu aktif, karena HRD akan menelepon ke nomor itu pada jam yang kamu pilih.\n\n"
        . "Link grup WhatsApp talent kami kirim setelah kamu resmi diterima, jadi tidak perlu dicari sekarang.\n\n"
        . "Sampai ketemu,\nTim TemanCerita";
    $html = '<div style="font-family:Arial,sans-serif;font-size:15px;line-height:1.65;color:#1F2A44;max-width:560px">'
        . '<p>Halo ' . htmlspecialchars($panggil, ENT_QUOTES) . ',</p>'
        . '<p><b>Selamat, kamu lolos tes seleksi talent TemanCerita.</b></p>'
        . '<p>Langkah berikutnya adalah interview singkat lewat <b>video call WhatsApp</b> bersama HRD kami. Jadwalnya kamu pilih sendiri:</p>'
        . '<ol><li>Masuk ke <a href="' . htmlspecialchars($link, ENT_QUOTES) . '">' . htmlspecialchars($link, ENT_QUOTES) . '</a> dengan email dan sandi yang kamu pakai saat daftar.</li>'
        . '<li>Di dashboard, klik <b>Pilih jadwal interview</b>.</li>'
        . '<li>Pilih hari dan jam yang paling pas. Slotnya terbatas, siapa cepat dia dapat.</li></ol>'
        . '<p>Pastikan nomor WhatsApp di profilmu aktif, karena HRD akan menelepon ke nomor itu pada jam yang kamu pilih.</p>'
        . '<p style="margin:22px 0"><a href="' . htmlspecialchars($link, ENT_QUOTES) . '" style="background:#0F2D8A;color:#fff;text-decoration:none;padding:12px 22px;border-radius:999px;font-weight:bold">Pilih jadwal interview</a></p>'
        . '<p>Link grup WhatsApp talent kami kirim setelah kamu resmi diterima, jadi tidak perlu dicari sekarang.</p>'
        . '<p>Sampai ketemu,<br>Tim TemanCerita</p></div>';
    return ['nama' => $nama, 'judul' => $judul, 'html' => $html, 'teks' => $teks];
}

/**
 * Langkah di dashboard untuk talent Batch 2 yang belum disetujui.
 * Bentuk tiap langkah sama dengan $langkah di dashboard-talent.php.
 */
function rekrut_langkah_batch2(PDO $pdo, array $talent): array
{
    $l = [];
    if (seleksi_ditolak($talent)) {
        return $l;
    }
    $hasil = tes2_hasil($pdo, (int) $talent['id']);
    if (!$hasil) {
        $l[] = ['ikon' => 'tes', 'judul' => 'Kerjakan tes seleksi', 'ket' => TES2_JUMLAH_LABEL . ', ' . TES2_DURASI_MENIT . ' menit, satu kali kesempatan. Kerjakan sekali duduk dan baca setiap soal dengan teliti.', 'aksi' => 'Kerjakan', 'url' => 'tes-batch2.php', 'luar' => false, 'selesai' => false, 'mendesak' => true];
        $l[] = ['ikon' => 'chat', 'judul' => 'Grup WhatsApp talent', 'ket' => 'Linknya dibagikan setelah kamu resmi jadi talent, bukan setelah lolos tes.', 'aksi' => '', 'url' => '', 'luar' => false, 'selesai' => false];
        return $l;
    }
    if ($hasil['status'] === 'berjalan') {
        $l[] = ['ikon' => 'tes', 'judul' => 'Tes kamu masih berjalan', 'ket' => 'Sisa waktu sekitar ' . max(1, (int) ceil(tes2_sisa_detik($hasil) / 60)) . ' menit.', 'aksi' => 'Lanjutkan', 'url' => 'tes-batch2.php', 'luar' => false, 'selesai' => false, 'mendesak' => true];
        return $l;
    }
    $l[] = ['ikon' => 'tes', 'judul' => 'Tes seleksi sudah dikumpulkan', 'ket' => 'Terkumpul ' . rekrut_label_waktu((string) $hasil['selesai_pada']) . ($hasil['keputusan'] === 'lulus' ? '. Hasilnya: kamu lolos.' : '. HRD kami sedang memeriksa hasilnya.'), 'aksi' => '', 'url' => '', 'luar' => false, 'selesai' => true];
    if ($hasil['keputusan'] === 'lulus') {
        /* Tidak ada tombol Gabung di sini. rekrut_langkah_batch2() cuma
           dipakai untuk talent yang BELUM disetujui, dan sejak 6 Nov 2026
           grup hanya untuk yang sudah resmi jadi talent. Yang ditampilkan
           keterangannya saja, supaya dia tahu grupnya ada dan kapan dapat
           linknya, bukan merasa ada yang disembunyikan. */
        $l[] = ['ikon' => 'chat', 'judul' => 'Grup WhatsApp talent', 'ket' => 'Linknya kamu terima lewat email begitu interview lolos dan kamu resmi jadi talent.', 'aksi' => '', 'url' => '', 'luar' => false, 'selesai' => false];
        $slot = rekrut_slot_talent($pdo, (int) $talent['id']);
        if (!$slot) {
            $l[] = ['ikon' => 'bintang', 'judul' => 'Kamu lolos tes. Pilih jadwal interview', 'baru' => 'Lolos', 'ket' => 'Interview lewat video call WhatsApp. Pilih jam yang paling pas, slotnya terbatas.', 'aksi' => 'Pilih jadwal', 'url' => 'jadwal-interview.php', 'luar' => false, 'selesai' => false, 'mendesak' => true];
        } elseif ($slot['status'] === 'selesai') {
            $l[] = ['ikon' => 'bintang', 'judul' => 'Interview sudah selesai', 'ket' => 'Terima kasih. Keputusan akhir akan muncul di dashboard ini.', 'aksi' => '', 'url' => '', 'luar' => false, 'selesai' => true];
        } else {
            $l[] = ['ikon' => 'bintang', 'judul' => 'Jadwal interview: ' . rekrut_label_waktu((string) $slot['mulai'], false), 'ket' => 'HRD akan video call WhatsApp ke nomor ' . (string) ($talent['phone'] ?? '') . '. Pastikan nomornya aktif.', 'aksi' => 'Lihat', 'url' => 'jadwal-interview.php', 'luar' => false, 'selesai' => false];
        }
    } else {
        $l[] = ['ikon' => 'bintang', 'judul' => 'Menunggu hasil seleksi', 'ket' => 'Kalau kamu lolos, kami kirim email untuk memilih jadwal interview. Cek juga folder spam.', 'aksi' => '', 'url' => '', 'luar' => false, 'selesai' => false];
        $l[] = ['ikon' => 'chat', 'judul' => 'Grup WhatsApp talent', 'ket' => 'Linknya dibagikan setelah kamu resmi jadi talent, bukan setelah lolos tes.', 'aksi' => '', 'url' => '', 'luar' => false, 'selesai' => false];
    }
    return $l;
}

