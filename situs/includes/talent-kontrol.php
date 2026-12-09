<?php
/**
 * TemanCerita - Tindakan kontrol talent aktif.
 *
 * Logikanya ditaruh di sini, bukan di dalam admin/talent-aktif.php, karena
 * kode yang hanya hidup di dalam handler POST sebuah halaman tidak bisa diuji
 * tanpa memalsukan sesi admin. Dipisah begini, uji otomatis bisa memanggilnya
 * langsung dengan akun contoh, dan halamannya tinggal jadi cangkang tipis.
 *
 * Semua fungsi di sini mengembalikan bentuk yang sama:
 *   ['ok' => bool, 'jenis' => 'success'|'error', 'pesan' => string]
 */

declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/services.php';
require_once __DIR__ . '/tarif.php';
require_once __DIR__ . '/identitas.php';
require_once __DIR__ . '/offline.php';

/*
 * Batas tarif dipasang dengan define(), bukan const, karena berkas ini
 * dibungkus if (!function_exists(...)) supaya aman dipanggil dua kali. const
 * hanya sah di ruang lingkup paling luar, jadi di dalam blok if ia langsung
 * bikin galat sintaks dan seluruh berkas gagal dimuat.
 */
if (!defined('TALENT_TARIF_MIN')) { define('TALENT_TARIF_MIN', 5000); }
if (!defined('TALENT_TARIF_MAX')) { define('TALENT_TARIF_MAX', 1000000); }

if (!function_exists('talent_kontrol')) {

/** Daftar tindakan yang dikenal. Apa pun di luar ini ditolak. */
function talent_kontrol_aksi(): array
{
    return ['libur', 'online', 'cabut', 'verif', 'batal_verif', 'tarif', 'tarif_layanan', 'catatan', 'unggulkan', 'lepas_unggulan', 'offline_cabut', 'offline_pulihkan', 'pulihkan_nyawa'];
}

/** Bentuk jawaban seragam supaya pemanggilnya tidak perlu menebak. */
function talent_kontrol_jawab(bool $ok, string $pesan): array
{
    return ['ok' => $ok, 'jenis' => $ok ? 'success' : 'error', 'pesan' => $pesan];
}

/**
 * Jalankan satu tindakan kontrol pada satu talent.
 *
 * $opsi dipakai oleh tindakan yang butuh nilai tambahan: 'tarif' untuk aksi
 * tarif, 'catatan' untuk aksi catatan. $oleh dicatat ke security_log supaya
 * jelas siapa yang menekan tombolnya, karena panel ini dipakai beramai-ramai.
 */
function talent_kontrol(PDO $pdo, string $aksi, int $id, array $opsi = [], string $oleh = 'admin'): array
{
    if (!in_array($aksi, talent_kontrol_aksi(), true)) {
        return talent_kontrol_jawab(false, 'Tindakan tidak dikenal.');
    }
    if ($id <= 0) {
        return talent_kontrol_jawab(false, 'Talent itu tidak ditemukan.');
    }

    $cari = $pdo->prepare('SELECT * FROM talents WHERE id = ? LIMIT 1');
    $cari->execute([$id]);
    $t = $cari->fetch();
    if (!$t) {
        return talent_kontrol_jawab(false, 'Talent itu tidak ditemukan.');
    }

    $nama = (string) $t['name'];

    switch ($aksi) {

        /* Online atau libur. Paling sering dipakai dan paling ringan
           akibatnya, jadi tidak perlu syarat apa pun. */
        case 'online':
        case 'libur':
            $nyala = $aksi === 'online' ? 1 : 0;
            if ((int) $t['is_approved'] !== 1 && $nyala === 1) {
                return talent_kontrol_jawab(false,
                    $nama . ' belum disetujui, jadi belum bisa dionlinekan. Setujui dulu dari halaman Talent.');
            }
            require_once __DIR__ . '/nyawa.php';
            if ($nyala === 1 && nyawa_status($pdo, $id)['ditangguhkan']) {
                return talent_kontrol_jawab(false,
                    $nama . ' sedang ditangguhkan karena nyawanya habis. Tekan Pulihkan nyawa dulu, baru bisa online.');
            }
            /* Admin menyetel langsung, jadi mode Otomatis dilepas. Kalau
               tidak, sinkron jam aktif akan membalik lagi setelan admin. */
            if (nyawa_siap($pdo)) {
                $pdo->prepare("UPDATE talents SET is_active = ?, mode_online = 'manual', updated_at = NOW() WHERE id = ?")
                    ->execute([$nyala, $id]);
            } else {
            $pdo->prepare('UPDATE talents SET is_active = ?, updated_at = NOW() WHERE id = ?')
                ->execute([$nyala, $id]);
            }
            security_log($pdo, 'talent_aktif', $nama, ($nyala ? 'dionlinekan' : 'diliburkan') . ' oleh ' . $oleh);
            return talent_kontrol_jawab(true, $nyala
                ? $nama . ' kembali online.'
                : $nama . ' disetel libur, profilnya disembunyikan dari situs.');

        /* Nyawa kembali penuh dan penangguhan dicabut. Status online tidak
           ikut dinyalakan, talent sendiri yang menyalakannya. */
        case 'pulihkan_nyawa':
            require_once __DIR__ . '/nyawa.php';
            if (!nyawa_pulihkan($pdo, $id, $oleh)) {
                return talent_kontrol_jawab(false, 'Fitur nyawa belum aktif di database.');
            }
            security_log($pdo, 'talent_nyawa', $nama, 'nyawa dipulihkan oleh ' . $oleh);
            return talent_kontrol_jawab(true,
                'Nyawa ' . $nama . ' kembali penuh dan penangguhannya dicabut. Dia bisa menyalakan status online lagi dari dashboardnya.');

        /* Cabut persetujuan. Sengaja tidak menghapus apa pun: talent hilang
           dari situs tapi akun, riwayat order, dan saldonya utuh. Menghapus
           baris berarti riwayat keuangannya ikut hilang. */
        case 'cabut':
            if ((int) $t['is_approved'] !== 1) {
                return talent_kontrol_jawab(false, $nama . ' memang sudah tidak berstatus aktif.');
            }
            $pdo->prepare('UPDATE talents SET is_approved = 0, is_active = 0, updated_at = NOW() WHERE id = ?')
                ->execute([$id]);
            security_log($pdo, 'talent_cabut', $nama, 'persetujuan dicabut oleh ' . $oleh);
            return talent_kontrol_jawab(true,
                'Persetujuan ' . $nama . ' dicabut. Datanya tetap tersimpan dan bisa disetujui lagi dari halaman Talent.');

        /* Lencana terverifikasi di kartu talent berasal dari pemeriksaan KTP
           (ktp_status), bukan dari is_verified yang artinya verifikasi email.
           Dulu tombol di sini membalik is_verified, sehingga lencana yang
           dilihat customer tidak pernah ikut berubah. Memasang lencana harus
           lewat halaman Verifikasi identitas sambil melihat foto KTP-nya,
           karena lencana itu sekaligus syarat rental pacar. Mencabutnya boleh
           dari sini, dan pendaftaran rental pacar-nya ikut gugur. */
        case 'verif':
            return talent_kontrol_jawab(false,
                'Lencana terverifikasi dipasang dari halaman Verifikasi identitas, sambil memeriksa foto KTP ' . $nama . '.');

        case 'batal_verif':
            if (!ktp_terverifikasi($t)) {
                return talent_kontrol_jawab(false, $nama . ' memang belum terverifikasi KTP.');
            }
            ktp_cabut($pdo, $id, 'Verifikasi KTP kamu dicabut admin. Hubungi admin untuk penjelasannya.', $oleh);
            security_log($pdo, 'talent_verif', $nama, 'verifikasi KTP dicabut oleh ' . $oleh);
            return talent_kontrol_jawab(true, 'Verifikasi KTP ' . $nama . ' dicabut. Lencananya hilang dan pendaftaran rental pacar-nya ikut gugur.');

        /* Akses offline date. Pencabutan wajib beralasan karena talent
           membacanya di dashboard, dan dia tidak bisa mendaftar ulang sampai
           aksesnya dipulihkan. */
        case 'offline_cabut':
            $hasilOff = offline_cabut($pdo, $id, (string) ($opsi['alasan'] ?? ''), $oleh);
            return talent_kontrol_jawab($hasilOff['ok'], $hasilOff['pesan']);

        case 'offline_pulihkan':
            $hasilOff = offline_pulihkan($pdo, $id, $oleh);
            return talent_kontrol_jawab($hasilOff['ok'], $hasilOff['pesan']);

        /* Tarif. Batas atas dan bawah dijaga di sini, bukan cuma di HTML,
           karena batas di HTML bisa dilewati siapa pun yang mengirim POST
           sendiri. */
        case 'tarif':
            $tarif = (int) ($opsi['tarif'] ?? 0);
            if ($tarif < TALENT_TARIF_MIN || $tarif > TALENT_TARIF_MAX) {
                return talent_kontrol_jawab(false,
                    'Tarif harus antara ' . format_rupiah(TALENT_TARIF_MIN)
                    . ' dan ' . format_rupiah(TALENT_TARIF_MAX) . ' per jam.');
            }
            $pdo->prepare('UPDATE talents SET rate_per_hour = ?, updated_at = NOW() WHERE id = ?')
                ->execute([$tarif, $id]);
            security_log($pdo, 'talent_tarif', $nama, 'tarif jadi ' . $tarif . ' oleh ' . $oleh);
            return talent_kontrol_jawab(true,
                'Tarif ' . $nama . ' diubah jadi ' . format_rupiah($tarif) . ' per jam.');

        /* Tarif per layanan. Kolom yang dikosongkan berarti layanan itu kembali
           ikut tarif per jam di profil talent, bukan jadi gratis. Layanan yang
           tidak dibuka talent diabaikan, jadi admin tidak bisa memasang harga
           untuk sesuatu yang memang tidak dijual. */
        case 'tarif_layanan':
            $masuk = $opsi['tarif_layanan'] ?? [];
            if (!is_array($masuk)) { $masuk = []; }

            $ambil = $pdo->prepare('SELECT services FROM talents WHERE id = ?');
            $ambil->execute([$id]);
            $layananTalent = talent_services(['services' => (string) $ambil->fetchColumn()]);

            $hasilTarif = simpan_tarif_layanan($pdo, $id, $masuk, $layananTalent);
            if (!$hasilTarif['success']) {
                return talent_kontrol_jawab(false, implode(' ', $hasilTarif['errors']));
            }
            $jumlahKhusus = count($hasilTarif['tarif']);
            security_log($pdo, 'talent_tarif_layanan', $nama,
                $jumlahKhusus . ' layanan bertarif sendiri, diatur oleh ' . $oleh);
            return talent_kontrol_jawab(true, $jumlahKhusus > 0
                ? 'Tarif per layanan ' . $nama . ' disimpan. ' . $jumlahKhusus . ' layanan punya tarif sendiri, sisanya ikut tarif profil.'
                : 'Semua layanan ' . $nama . ' sekarang ikut tarif profilnya.');

        /* Unggulan. Ini satu-satunya tempat di seluruh sistem yang memutuskan
           siapa yang tampil paling depan di beranda, dan keputusannya diambil
           manusia. Sisanya diurutkan mesin dari kelengkapan profil dan
           performa, hal-hal yang bisa diperbaiki sendiri oleh talentnya. */
        case 'unggulkan':
            if ((int) $t['is_approved'] !== 1) {
                return talent_kontrol_jawab(false, 'Setujui ' . $nama . ' dulu sebelum diunggulkan.');
            }
            $pdo->prepare('UPDATE talents SET unggulan = 1, unggulan_pada = NOW(), updated_at = NOW() WHERE id = ?')
                ->execute([$id]);
            security_log($pdo, 'talent_aktif', $nama, 'dijadikan unggulan oleh ' . $oleh);
            return talent_kontrol_jawab(true, $nama . ' dijadikan unggulan dan naik ke urutan atas beranda.');

        case 'lepas_unggulan':
            $pdo->prepare('UPDATE talents SET unggulan = 0, unggulan_pada = NULL, updated_at = NOW() WHERE id = ?')
                ->execute([$id]);
            security_log($pdo, 'talent_aktif', $nama, 'dilepas dari unggulan oleh ' . $oleh);
            return talent_kontrol_jawab(true, $nama . ' dilepas dari unggulan, sekarang ikut urutan biasa.');

        /* Catatan internal. Tidak pernah tampil ke customer maupun ke talent
           yang bersangkutan; ini ruang admin untuk saling mengabari. */
        case 'catatan':
            $catatan = mb_substr(trim((string) ($opsi['catatan'] ?? '')), 0, 500);
            $pdo->prepare('UPDATE talents SET screening_note = ?, screening_updated = NOW() WHERE id = ?')
                ->execute([$catatan, $id]);
            return talent_kontrol_jawab(true, $catatan === ''
                ? 'Catatan untuk ' . $nama . ' dikosongkan.'
                : 'Catatan untuk ' . $nama . ' disimpan.');
    }

    return talent_kontrol_jawab(false, 'Tindakan tidak dikenal.');
}

/**
 * Angka ringkas talent aktif untuk kartu di atas halaman.
 *
 * Dihitung dari seluruh talent aktif, bukan dari hasil saringan, supaya
 * angkanya tidak berubah-ubah tiap kali orang menyaring dan bikin bingung.
 */
function talent_kontrol_ringkas(PDO $pdo): array
{
    $b = $pdo->query(
        "SELECT COUNT(*) AS total,
                SUM(is_active = 1) AS online,
                SUM(is_active = 0) AS libur,
                SUM(ktp_status = '" . KTP_TERVERIFIKASI . "') AS terverifikasi,
                SUM(unggulan = 1) AS unggulan,
                SUM(" . offline_syarat_sql() . " AND is_active = 1 AND akun_uji = 0) AS offline
         FROM talents WHERE is_approved = 1 AND arsip_pada IS NULL"
    )->fetch();

    return [
        'total'         => (int) ($b['total'] ?? 0),
        'online'        => (int) ($b['online'] ?? 0),
        'libur'         => (int) ($b['libur'] ?? 0),
        'terverifikasi' => (int) ($b['terverifikasi'] ?? 0),
        'unggulan'      => (int) ($b['unggulan'] ?? 0),
        'offline'       => (int) ($b['offline'] ?? 0),
    ];
}

/**
 * Daftar talent aktif sesuai saringan.
 *
 * Saringan dirakit jadi kueri berparameter, tidak pernah ditempel langsung
 * ke SQL, supaya kotak pencarian tidak bisa dipakai menyuntik perintah.
 */
function talent_kontrol_daftar(PDO $pdo, array $saring = []): array
{
    $syarat = ['is_approved = 1', 'arsip_pada IS NULL'];
    $nilai  = [];

    $status = (string) ($saring['status'] ?? '');
    if ($status === 'online') { $syarat[] = 'is_active = 1'; }
    if ($status === 'libur')  { $syarat[] = 'is_active = 0'; }

    /* Saringan unggulan. Berguna waktu mau melihat cepat siapa saja yang
       sekarang ada di barisan depan beranda. */
    if ((string) ($saring['unggulan'] ?? '') === 'ya') { $syarat[] = 'unggulan = 1'; }

    $verif = (string) ($saring['verif'] ?? '');
    /* Terverifikasi di sini berarti KTP-nya sudah diperiksa, sama dengan
       lencana yang dilihat customer. Bukan is_verified (verifikasi email). */
    if ($verif === 'ya')    { $syarat[] = "ktp_status = '" . KTP_TERVERIFIKASI . "'"; }
    if ($verif === 'belum') { $syarat[] = "ktp_status <> '" . KTP_TERVERIFIKASI . "'"; }

    $layanan = (string) ($saring['layanan'] ?? '');
    if ($layanan === 'offline') {
        /* Semua yang terdaftar offline date, termasuk yang sedang jeda atau
           aksesnya dicabut, supaya admin bisa mengatur semuanya dari sini. */
        $syarat[] = 'offline_verified IN (1, 2)';
    } elseif ($layanan !== '' && function_exists('service_valid') && service_valid($layanan)) {
        $syarat[] = '(services = ? OR services LIKE ? OR services LIKE ? OR services LIKE ?)';
        array_push($nilai, $layanan, $layanan . ',%', '%,' . $layanan . ',%', '%,' . $layanan);
    }

    $cari = trim((string) ($saring['cari'] ?? ''));
    if ($cari !== '') {
        $syarat[] = '(name LIKE ? OR city LIKE ? OR phone LIKE ? OR email LIKE ?)';
        $pola = '%' . $cari . '%';
        array_push($nilai, $pola, $pola, $pola, $pola);
    }

    $urutSah = [
        'baru'  => 'id DESC',
        'nama'  => 'name ASC',
        'tarif' => 'rate_per_hour DESC',
        'kota'  => 'city ASC, name ASC',
    ];
    $urut = $urutSah[(string) ($saring['urut'] ?? 'baru')] ?? 'id DESC';

    $stmt = $pdo->prepare('SELECT * FROM talents WHERE ' . implode(' AND ', $syarat) . ' ORDER BY ' . $urut);
    $stmt->execute($nilai);
    return $stmt->fetchAll();
}

/**
 * Statistik order per talent, diambil sekali untuk banyak talent.
 *
 * Kalau diambil per baris, satu halaman berisi 170 talent berarti 170 kueri
 * tambahan, dan halamannya jadi lambat tanpa alasan.
 */
function talent_kontrol_order(PDO $pdo, array $idTalent): array
{
    if (!$idTalent) { return []; }
    $tanda = implode(',', array_fill(0, count($idTalent), '?'));
    $q = $pdo->prepare(
        "SELECT talent_id,
                COUNT(*) AS semua,
                SUM(status = 'completed') AS selesai,
                SUM(status = 'pending') AS berjalan,
                MAX(created_at) AS terakhir
         FROM orders WHERE talent_id IN ($tanda) GROUP BY talent_id"
    );
    $q->execute(array_map('intval', $idTalent));

    $hasil = [];
    foreach ($q->fetchAll() as $b) {
        $hasil[(int) $b['talent_id']] = [
            'semua'    => (int) $b['semua'],
            'selesai'  => (int) $b['selesai'],
            'berjalan' => (int) $b['berjalan'],
            'terakhir' => $b['terakhir'],
        ];
    }
    return $hasil;
}

/** Ubah nomor HP jadi bentuk yang dipakai tautan wa.me. */
function talent_kontrol_wa(string $hp): string
{
    $d = preg_replace('/\\D/', '', $hp);
    if (strpos($d, '0') === 0) { $d = '62' . substr($d, 1); }
    return $d;
}

}
