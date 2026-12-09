<?php
/**
 * TemanCerita - Offline date (rental pacar offline).
 *
 * Pendaftarannya dibuka untuk talent yang identitasnya sudah dicocokkan
 * dengan KTP (ktp_status terverifikasi). Yang belum terverifikasi tidak bisa
 * mendaftar. Syarat ini diperiksa di server setiap kali, bukan cuma
 * disembunyikan di tampilan, karena kiriman formulir bisa dibuat sendiri
 * dari luar halaman.
 *
 * Kolom yang dipakai di tabel talents (tidak ada kolom baru):
 *   offline_verified       0 = belum terdaftar
 *                          1 = terdaftar offline date: KTP terverifikasi dan
 *                              sudah menyetujui aturan
 *                          2 = akses dicabut admin; tidak bisa mendaftar ulang
 *                              sampai dipulihkan
 *                          Sampai 30 Sep 2026 angka 1 berarti "diverifikasi
 *                          admin lewat WhatsApp". Tidak ada satu talent pun
 *                          yang pernah berstatus itu, jadi tidak ada data lama
 *                          yang berubah arti.
 *   offline_available      1 = sedang menerima pesanan offline. Talent yang
 *                          sudah terdaftar bisa menjedanya sendiri.
 *   offline_rate_per_hour  tarif per jam, MIN_OFFLINE_RATE_PER_HOUR sampai
 *                          OFFLINE_TARIF_MAKS.
 *
 * Alasan pencabutan disimpan di app_settings dengan kunci offline_cabut_{id}
 * supaya talent bisa membacanya di dashboard. Setiap kejadian juga dicatat
 * di security_log.
 *
 * Talent tampil di halaman Rental Offline dan bisa dipesan offline hanya kalau
 * semua syarat di offline_syarat_sql() / offline_aktif() terpenuhi. Status KTP
 * ikut diperiksa langsung, jadi begitu verifikasinya dicabut talent langsung
 * hilang dari daftar, walaupun kolom offline-nya belum sempat dibereskan.
 */

require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/identitas.php';

const OFFLINE_BELUM = 0;
const OFFLINE_TERDAFTAR = 1;
const OFFLINE_DICABUT = 2;

/** Batas atas tarif per jam, supaya salah ketik tidak jadi harga yang tak masuk akal. */
const OFFLINE_TARIF_MAKS = 1000000;

/**
 * Aturan yang wajib dicentang satu per satu saat mendaftar. Formulir
 * mengirimnya sebagai setuju[kunci], dan semua kunci harus ada.
 */
const OFFLINE_ATURAN = [
    'menemani' => 'Saya paham layanan ini murni menemani, tanpa layanan lain dalam bentuk apa pun.',
    'umum'     => 'Saya hanya bertemu di tempat umum seperti kafe, mal, restoran, atau lokasi acara. Tidak di kos, rumah, hotel, atau kendaraan pribadi.',
    'admin'    => 'Semua pesanan lewat admin TemanCerita supaya tercatat. Saya tidak membuat janji temu di luar pesanan resmi.',
    'aman'     => 'Saya boleh menolak atau menghentikan sesi kapan saja kalau merasa tidak nyaman, lalu segera mengabari admin.',
];

/**
 * Potongan WHERE untuk talent yang sedang membuka offline date.
 *
 * Belum termasuk syarat umum tampil di situs (disetujui, aktif, tidak
 * diarsip, bukan akun uji). Pemanggil menambahkannya sendiri supaya syarat
 * umum itu tetap terbaca di halamannya masing-masing.
 */
function offline_syarat_sql(string $alias = ''): string
{
    $alias = (string) preg_replace('/[^a-z_]/i', '', $alias);
    $a = $alias !== '' ? $alias . '.' : '';
    return $a . 'offline_verified = ' . OFFLINE_TERDAFTAR . ' AND '
        . $a . 'offline_available = 1 AND '
        . $a . 'offline_rate_per_hour > 0 AND '
        . $a . "ktp_status = '" . KTP_TERVERIFIKASI . "'";
}

/** Versi PHP dari offline_syarat_sql() untuk satu baris talent. */
function offline_aktif(?array $t): bool
{
    if (!$t) {
        return false;
    }
    return (int) ($t['offline_verified'] ?? 0) === OFFLINE_TERDAFTAR
        && (int) ($t['offline_available'] ?? 0) === 1
        && (int) ($t['offline_rate_per_hour'] ?? 0) > 0
        && ktp_terverifikasi($t);
}

/**
 * Keadaan offline date seorang talent.
 *
 * kode: belum_disetujui | dicabut | ktp_belum | ktp_menunggu | ktp_ditolak
 *       | bisa_daftar | aktif | jeda
 *
 * @return array{kode: string, boleh_daftar: bool, terdaftar: bool, aktif: bool}
 */
function offline_status(?array $t): array
{
    $jadi = static function (string $kode, bool $bolehDaftar = false, bool $terdaftar = false, bool $aktif = false): array {
        return ['kode' => $kode, 'boleh_daftar' => $bolehDaftar, 'terdaftar' => $terdaftar, 'aktif' => $aktif];
    };
    if (!$t || (int) ($t['is_approved'] ?? 0) !== 1) {
        return $jadi('belum_disetujui');
    }
    $v = (int) ($t['offline_verified'] ?? 0);
    if ($v === OFFLINE_DICABUT) {
        return $jadi('dicabut');
    }
    $ktp = ktp_status($t);
    if ($ktp !== KTP_TERVERIFIKASI) {
        return $jadi('ktp_' . $ktp);
    }
    if ($v !== OFFLINE_TERDAFTAR) {
        return $jadi('bisa_daftar', true);
    }
    $aktif = offline_aktif($t);
    return $jadi($aktif ? 'aktif' : 'jeda', false, true, $aktif);
}

/** Kalimat untuk talent yang belum bisa mendaftar, sesuai alasannya. */
function offline_pesan_tolak(string $kode, ?string $alasanCabut = null): string
{
    switch ($kode) {
        case 'belum_disetujui':
            return 'Rental pacar terbuka setelah akunmu disetujui dan KTP kamu terverifikasi.';
        case 'ktp_belum':
            return 'Rental pacar khusus talent yang KTP-nya sudah terverifikasi. Unggah foto KTP kamu dulu di kartu Verifikasi identitas.';
        case 'ktp_menunggu':
            return 'KTP kamu sedang diperiksa tim kami. Begitu terverifikasi, kamu bisa langsung mendaftar rental pacar.';
        case 'ktp_ditolak':
            return 'Verifikasi KTP kamu belum berhasil. Unggah ulang foto KTP yang jelas, lalu daftar rental pacar setelah terverifikasi.';
        case 'dicabut':
            $alasan = trim((string) $alasanCabut);
            return 'Akses rental pacar kamu sedang dinonaktifkan admin' . ($alasan !== '' ? ' dengan alasan: ' . rtrim($alasan, '.') : '')
                . '. Hubungi admin kalau ada yang perlu diluruskan.';
    }
    return 'Rental pacar belum bisa kamu daftar saat ini.';
}

/** Angka tarif dari formulir: "Rp150.000" jadi 150000. Isian aneh jadi 0. */
function offline_tarif_bersih($mentah): int
{
    $angka = (string) preg_replace('/[^0-9]/', '', (string) $mentah);
    if ($angka === '' || strlen($angka) > 9) {
        return 0;
    }
    return (int) $angka;
}

/** null kalau tarifnya sah, atau kalimat salahnya. */
function offline_tarif_salah(int $tarif): ?string
{
    if ($tarif < MIN_OFFLINE_RATE_PER_HOUR) {
        return 'Tarif offline minimal ' . format_rupiah(MIN_OFFLINE_RATE_PER_HOUR) . ' per jam.';
    }
    if ($tarif > OFFLINE_TARIF_MAKS) {
        return 'Tarif offline maksimal ' . format_rupiah(OFFLINE_TARIF_MAKS) . ' per jam.';
    }
    return null;
}

/** Baris talent terbaru langsung dari database, bukan salinan lama di sesi. */
function offline_baca(PDO $pdo, int $talentId): ?array
{
    $s = $pdo->prepare('SELECT * FROM talents WHERE id = ? LIMIT 1');
    $s->execute([$talentId]);
    $t = $s->fetch(PDO::FETCH_ASSOC);
    return $t ?: null;
}

/** Penanda talent di security_log. Nomornya ikut supaya tidak tertukar dengan talent senama. */
function offline_penanda(array $t): string
{
    return mb_substr('talent#' . (int) $t['id'] . ' ' . (string) ($t['name'] ?? ''), 0, 190);
}

/**
 * Rincian pencabutan: ['alasan' => ..., 'oleh' => ..., 'pada' => ...], atau
 * null kalau tidak ada. Dibaca langsung dari tabel, bukan lewat app_setting(),
 * karena app_setting() menyimpan salinan sekali per permintaan dan akan
 * memberi jawaban basi sesaat setelah pencabutan.
 */
function offline_info_cabut(PDO $pdo, int $talentId): ?array
{
    try {
        $s = $pdo->prepare('SELECT setting_value FROM app_settings WHERE setting_key = ? LIMIT 1');
        $s->execute(['offline_cabut_' . $talentId]);
        $isi = $s->fetchColumn();
    } catch (Throwable $e) {
        return null;
    }
    $data = is_string($isi) && $isi !== '' ? json_decode($isi, true) : null;
    return is_array($data) ? $data : null;
}

/**
 * Talent mendaftar offline date.
 *
 * @param mixed $setuju isi setuju[] dari formulir
 * @return array{ok: bool, pesan: string}
 */
function offline_daftar(PDO $pdo, int $talentId, $tarifMentah, $setuju): array
{
    $t = offline_baca($pdo, $talentId);
    $st = offline_status($t);
    if ($st['terdaftar']) {
        return ['ok' => false, 'pesan' => 'Kamu sudah terdaftar rental pacar. Tarif dan jeda pesanan bisa diatur di tab Rental Pacar.'];
    }
    if (!$st['boleh_daftar']) {
        $info = $st['kode'] === 'dicabut' ? offline_info_cabut($pdo, $talentId) : null;
        return ['ok' => false, 'pesan' => offline_pesan_tolak($st['kode'], $info['alasan'] ?? null)];
    }

    $setuju = is_array($setuju) ? $setuju : [];
    foreach (array_keys(OFFLINE_ATURAN) as $kunci) {
        if (empty($setuju[$kunci])) {
            return ['ok' => false, 'pesan' => 'Centang semua aturan rental pacar dulu. Semuanya wajib disetujui.'];
        }
    }

    $tarif = offline_tarif_bersih($tarifMentah);
    $salah = offline_tarif_salah($tarif);
    if ($salah !== null) {
        return ['ok' => false, 'pesan' => $salah];
    }

    /* Syaratnya diulang di WHERE. Kalau verifikasi KTP dicabut atau akses
       offline-nya dicabut admin di detik yang sama, pembaruan ini tidak
       mengenai baris apa pun. */
    $u = $pdo->prepare(
        "UPDATE talents
            SET offline_verified = ?, offline_available = 1, offline_rate_per_hour = ?, applied_service = 'both'
          WHERE id = ? AND is_approved = 1 AND ktp_status = ? AND offline_verified = ?"
    );
    $u->execute([OFFLINE_TERDAFTAR, $tarif, $talentId, KTP_TERVERIFIKASI, OFFLINE_BELUM]);
    if ($u->rowCount() !== 1) {
        return ['ok' => false, 'pesan' => 'Pendaftaran belum bisa diproses. Muat ulang halaman, lalu coba lagi.'];
    }
    security_log($pdo, 'offline_daftar', offline_penanda($t), 'tarif ' . $tarif . ' per jam, setuju ' . count(OFFLINE_ATURAN) . ' aturan');
    return ['ok' => true, 'pesan' => 'Kamu resmi terdaftar rental pacar. Profilmu sekarang tampil di halaman Rental Pacar.'];
}

/**
 * Talent yang sudah terdaftar mengatur tarif, menjeda, atau membuka lagi pesanan.
 * Menjeda tidak mewajibkan tarif yang sah; tarif lama dipakai kalau isiannya salah.
 *
 * @return array{ok: bool, pesan: string}
 */
function offline_atur(PDO $pdo, int $talentId, bool $terima, $tarifMentah): array
{
    $t = offline_baca($pdo, $talentId);
    $st = offline_status($t);
    if (!$st['terdaftar']) {
        if ($st['boleh_daftar']) {
            return ['ok' => false, 'pesan' => 'Daftar rental pacar dulu lewat formulir di tab Rental Pacar.'];
        }
        $info = $st['kode'] === 'dicabut' ? offline_info_cabut($pdo, $talentId) : null;
        return ['ok' => false, 'pesan' => offline_pesan_tolak($st['kode'], $info['alasan'] ?? null)];
    }

    $tarif = offline_tarif_bersih($tarifMentah);
    $salah = offline_tarif_salah($tarif);
    if ($salah !== null) {
        if ($terima) {
            return ['ok' => false, 'pesan' => $salah];
        }
        $tarif = (int) $t['offline_rate_per_hour'];
    }

    $pdo->prepare(
        'UPDATE talents SET offline_available = ?, offline_rate_per_hour = ?
          WHERE id = ? AND offline_verified = ? AND ktp_status = ?'
    )->execute([$terima ? 1 : 0, $tarif, $talentId, OFFLINE_TERDAFTAR, KTP_TERVERIFIKASI]);

    $sesudah = offline_status(offline_baca($pdo, $talentId));
    if (!$sesudah['terdaftar'] || $sesudah['aktif'] !== $terima) {
        return ['ok' => false, 'pesan' => 'Pengaturan belum tersimpan. Muat ulang halaman, lalu coba lagi.'];
    }
    security_log($pdo, 'offline_atur', offline_penanda($t), ($terima ? 'menerima pesanan' : 'jeda') . ', tarif ' . $tarif);
    return ['ok' => true, 'pesan' => $terima
        ? 'Tersimpan. Kamu menerima pesanan offline dengan tarif ' . format_rupiah($tarif) . ' per jam.'
        : 'Pesanan offline dijeda. Profilmu disembunyikan dari halaman Rental Pacar sampai kamu membukanya lagi.'];
}

/**
 * Talent keluar dari offline date. Bisa mendaftar lagi kapan saja selama
 * syaratnya masih terpenuhi. Pesanan yang sudah masuk tetap berjalan.
 *
 * @return array{ok: bool, pesan: string}
 */
function offline_keluar(PDO $pdo, int $talentId): array
{
    $t = offline_baca($pdo, $talentId);
    if (!$t || (int) ($t['offline_verified'] ?? 0) !== OFFLINE_TERDAFTAR) {
        return ['ok' => false, 'pesan' => 'Kamu memang belum terdaftar rental pacar.'];
    }
    $pdo->prepare('UPDATE talents SET offline_verified = ?, offline_available = 0 WHERE id = ? AND offline_verified = ?')
        ->execute([OFFLINE_BELUM, $talentId, OFFLINE_TERDAFTAR]);
    security_log($pdo, 'offline_keluar', offline_penanda($t), 'keluar sendiri lewat dashboard');
    return ['ok' => true, 'pesan' => 'Kamu sudah keluar dari rental pacar. Profilmu tidak lagi tampil di halaman Rental Pacar.'];
}

/**
 * Admin mencabut akses offline date. Talent hilang dari halaman Rental
 * Offline dan tidak bisa mendaftar ulang sampai aksesnya dipulihkan.
 *
 * @return array{ok: bool, pesan: string}
 */
function offline_cabut(PDO $pdo, int $talentId, string $alasan, string $oleh): array
{
    $t = offline_baca($pdo, $talentId);
    if (!$t) {
        return ['ok' => false, 'pesan' => 'Talent tidak ditemukan.'];
    }
    $alasan = trim((string) preg_replace('/\s+/', ' ', $alasan));
    if ($alasan === '') {
        return ['ok' => false, 'pesan' => 'Tulis alasannya dulu. Talent akan membacanya di dashboard.'];
    }
    if ((int) $t['offline_verified'] === OFFLINE_DICABUT) {
        return ['ok' => false, 'pesan' => 'Akses rental pacar ' . $t['name'] . ' memang sudah dicabut.'];
    }
    $alasan = mb_substr($alasan, 0, 200);
    $pdo->prepare('UPDATE talents SET offline_verified = ?, offline_available = 0 WHERE id = ?')
        ->execute([OFFLINE_DICABUT, $talentId]);
    /* Ditulis langsung, bukan lewat app_setting_save(), supaya berkas ini
       tidak perlu memuat includes/mailer.php hanya demi satu fungsi. */
    $pdo->prepare(
        'INSERT INTO app_settings (setting_key, setting_value) VALUES (?, ?)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
    )->execute(['offline_cabut_' . $talentId, (string) json_encode(
        ['alasan' => $alasan, 'oleh' => mb_substr($oleh, 0, 60), 'pada' => date('Y-m-d H:i:s')],
        JSON_UNESCAPED_UNICODE
    )]);
    security_log($pdo, 'offline_cabut', offline_penanda($t), mb_substr('oleh ' . $oleh . ': ' . $alasan, 0, 255));
    return ['ok' => true, 'pesan' => 'Akses rental pacar ' . $t['name'] . ' dicabut. Dia tidak tampil di Rental Pacar dan tidak bisa mendaftar lagi sampai kamu memulihkannya.'];
}

/**
 * Admin memulihkan akses yang pernah dicabut. Talent tetap harus mendaftar
 * ulang sendiri dan menyetujui aturannya lagi.
 *
 * @return array{ok: bool, pesan: string}
 */
function offline_pulihkan(PDO $pdo, int $talentId, string $oleh): array
{
    $t = offline_baca($pdo, $talentId);
    if (!$t) {
        return ['ok' => false, 'pesan' => 'Talent tidak ditemukan.'];
    }
    if ((int) $t['offline_verified'] !== OFFLINE_DICABUT) {
        return ['ok' => false, 'pesan' => 'Akses rental pacar ' . $t['name'] . ' memang tidak sedang dicabut.'];
    }
    $pdo->prepare('UPDATE talents SET offline_verified = ?, offline_available = 0 WHERE id = ? AND offline_verified = ?')
        ->execute([OFFLINE_BELUM, $talentId, OFFLINE_DICABUT]);
    $pdo->prepare('DELETE FROM app_settings WHERE setting_key = ?')->execute(['offline_cabut_' . $talentId]);
    security_log($pdo, 'offline_pulih', offline_penanda($t), 'oleh ' . $oleh);
    return ['ok' => true, 'pesan' => 'Akses rental pacar ' . $t['name'] . ' dipulihkan. Dia bisa mendaftar lagi dari dashboardnya'
        . (ktp_terverifikasi($t) ? '.' : ' setelah KTP-nya terverifikasi.')];
}

/** Berapa talent yang sedang tampil di halaman Rental Offline, untuk angka di admin. */
function offline_jumlah_aktif(PDO $pdo): int
{
    try {
        return (int) $pdo->query(
            'SELECT COUNT(*) FROM talents WHERE is_approved = 1 AND is_active = 1 AND arsip_pada IS NULL AND akun_uji = 0 AND '
            . offline_syarat_sql()
        )->fetchColumn();
    } catch (Throwable $e) {
        return 0;
    }
}
