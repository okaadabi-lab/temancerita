<?php
/**
 * TemanCerita - Data offline date untuk panel admin.
 *
 * Pendaftaran offline date berjalan sendiri dari dashboard talent (lihat
 * includes/offline.php): talent dengan KTP terverifikasi mengisi tarif,
 * menyetujui empat aturan, lalu langsung tampil di Rental Offline. Admin
 * tidak menyetujui satu per satu, tapi tetap perlu tahu siapa yang masuk,
 * kapan, dengan tarif berapa, dan apa yang terjadi sesudahnya.
 *
 * Semua pengambilan data untuk admin/offline-date.php ada di sini, bukan di
 * halamannya, supaya bisa diuji tanpa login HTTP. Login admin lewat HTTP
 * mengirim email pemberitahuan ke pemilik, dan uji tidak boleh memicunya.
 *
 * Tanggal daftar diambil dari security_log (kejadian offline_daftar) karena
 * tabel talents tidak punya kolom untuk itu, dan struktur database sengaja
 * tidak diubah.
 */

require_once __DIR__ . '/offline.php';

/** Tab yang sah di halaman admin Offline Date. */
const OFFLINE_ADMIN_TAB = [
    'terdaftar' => 'Terdaftar',
    'dicabut'   => 'Dicabut admin',
    'calon'     => 'Siap daftar',
    'riwayat'   => 'Riwayat',
];

/** Kejadian security_log milik offline date, dengan label untuk admin. */
const OFFLINE_ADMIN_KEJADIAN = [
    'offline_daftar' => 'Mendaftar',
    'offline_atur'   => 'Mengubah pengaturan',
    'offline_keluar' => 'Keluar sendiri',
    'offline_gugur'  => 'Gugur karena KTP',
    'offline_cabut'  => 'Dicabut admin',
    'offline_pulih'  => 'Dipulihkan admin',
];

/** Pendaftar dihitung "baru" selama sekian hari sejak mendaftar. */
const OFFLINE_ADMIN_HARI_BARU = 7;

/** Pilihan urutan daftar talent. */
const OFFLINE_ADMIN_URUT = [
    'baru'         => 'Terbaru',
    'tarif_tinggi' => 'Tarif tertinggi',
    'tarif_rendah' => 'Tarif terendah',
    'nama'         => 'Nama A-Z',
    'kota'         => 'Kota',
];

/** Saringan keadaan di tab Terdaftar. */
const OFFLINE_ADMIN_KEADAAN = [
    'tampil' => 'Tampil di Rental Pacar',
    'jeda'   => 'Dijeda talent',
    'lain'   => 'Terdaftar, tidak tampil',
];

/** Nomor talent dari kolom identitas security_log ("talent#12 Nama"), atau 0. */
function offline_admin_id_dari_penanda(string $penanda): int
{
    return preg_match('/^talent#(\d+)(?:\s|$)/', $penanda, $m) ? (int) $m[1] : 0;
}

/** Nama talent dari kolom identitas security_log, seperti tercatat saat kejadian. */
function offline_admin_nama_dari_penanda(string $penanda): string
{
    return preg_match('/^talent#\d+ (.*)$/s', $penanda, $m) ? trim($m[1]) : '';
}

/** Berapa aturan yang dicentang menurut catatan pendaftaran, atau null kalau tidak terbaca. */
function offline_admin_aturan_disetujui(string $keterangan): ?int
{
    return preg_match('/setuju (\d+) aturan/', $keterangan, $m) ? (int) $m[1] : null;
}

/**
 * Keadaan tampil seorang talent di mata admin.
 *
 * Terdaftar belum tentu tampil: talent bisa menjeda, sedang libur,
 * diarsipkan, persetujuannya dicabut, atau akunnya akun uji. Admin perlu tahu
 * bedanya karena hanya yang "tampil" yang bisa dipesan customer. Syarat
 * tampilnya sama persis dengan kueri di rental-offline.php.
 *
 * @return array{kode: string, label: string, tampil: bool}
 */
function offline_admin_keadaan(array $t): array
{
    $jadi = static function (string $kode, string $label, bool $tampil = false): array {
        return ['kode' => $kode, 'label' => $label, 'tampil' => $tampil];
    };
    $v = (int) ($t['offline_verified'] ?? 0);
    if ($v === OFFLINE_DICABUT) {
        return $jadi('dicabut', 'Akses dicabut admin');
    }
    if ($v !== OFFLINE_TERDAFTAR) {
        return $jadi('belum', 'Belum terdaftar');
    }
    if ((int) ($t['is_approved'] ?? 0) !== 1) {
        return $jadi('tidak_disetujui', 'Persetujuan talent dicabut');
    }
    if (!empty($t['arsip_pada'])) {
        return $jadi('arsip', 'Talent diarsipkan');
    }
    if (!ktp_terverifikasi($t)) {
        return $jadi('ktp', 'KTP tidak lagi terverifikasi');
    }
    if ((int) ($t['offline_available'] ?? 0) !== 1 || (int) ($t['offline_rate_per_hour'] ?? 0) <= 0) {
        return $jadi('jeda', 'Dijeda talent');
    }
    if ((int) ($t['is_active'] ?? 0) !== 1) {
        return $jadi('libur', 'Talent sedang libur');
    }
    if ((int) ($t['akun_uji'] ?? 0) === 1) {
        return $jadi('uji', 'Akun uji');
    }
    return $jadi('tampil', 'Tampil di Rental Pacar', true);
}

/** Kalimat penjelas untuk talent terdaftar yang tidak tampil. Kosong kalau tampil. */
function offline_admin_penjelasan(string $kode): string
{
    switch ($kode) {
        case 'jeda':
            return 'Talent menjeda pesanan offline dari dashboardnya. Profilnya disembunyikan dari Rental Pacar sampai dia membukanya lagi.';
        case 'libur':
            return 'Terdaftar, tapi talent sedang libur, jadi tidak tampil di Rental Pacar. Dia muncul lagi begitu dionlinekan dari halaman Talent Aktif.';
        case 'arsip':
            return 'Talent diarsipkan, jadi tidak tampil di mana pun.';
        case 'tidak_disetujui':
            return 'Persetujuan talent sudah dicabut, jadi tidak tampil di mana pun.';
        case 'ktp':
            return 'Verifikasi KTP-nya tidak berlaku lagi, jadi tidak tampil dan tidak bisa dipesan offline.';
        case 'uji':
            return 'Akun uji tidak pernah tampil di situs.';
    }
    return '';
}

/**
 * Pendaftaran terakhir tiap talent menurut security_log.
 *
 * @return array<int, array{pada: string, keterangan: string, aturan: ?int, baru: bool}>
 */
function offline_admin_tanggal_daftar(PDO $pdo): array
{
    try {
        /* "baru" dihitung oleh MySQL supaya jam pembandingnya sama dengan jam
           yang menulis created_at, tidak tergantung zona waktu PHP. */
        $q = $pdo->query(
            "SELECT identitas, keterangan, created_at,
                    (created_at >= DATE_SUB(NOW(), INTERVAL " . (int) OFFLINE_ADMIN_HARI_BARU . " DAY)) AS baru
             FROM security_log WHERE jenis = 'offline_daftar' ORDER BY id DESC LIMIT 5000"
        );
        $baris = $q->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        return [];
    }
    $peta = [];
    foreach ($baris as $b) {
        $id = offline_admin_id_dari_penanda((string) $b['identitas']);
        if ($id > 0 && !isset($peta[$id])) {
            $ket = (string) $b['keterangan'];
            $peta[$id] = [
                'pada'       => (string) $b['created_at'],
                'keterangan' => $ket,
                'aturan'     => offline_admin_aturan_disetujui($ket),
                'baru'       => (int) $b['baru'] === 1,
            ];
        }
    }
    return $peta;
}

/**
 * Rincian pencabutan semua talent sekaligus, satu kueri.
 *
 * @return array<int, array{alasan?: string, oleh?: string, pada?: string}>
 */
function offline_admin_info_cabut_semua(PDO $pdo): array
{
    try {
        $baris = $pdo->query("SELECT setting_key, setting_value FROM app_settings WHERE setting_key LIKE 'offline\\_cabut\\_%'")
            ->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        return [];
    }
    $peta = [];
    foreach ($baris as $b) {
        if (!preg_match('/^offline_cabut_(\d+)$/', (string) $b['setting_key'], $m)) {
            continue;
        }
        $data = json_decode((string) $b['setting_value'], true);
        if (is_array($data)) {
            $peta[(int) $m[1]] = $data;
        }
    }
    return $peta;
}

/** Syarat WHERE dasar tiap tab. Tab yang tidak dikenal dianggap Terdaftar. */
function offline_admin_syarat_tab(string $tab): array
{
    switch ($tab) {
        case 'dicabut':
            return ['offline_verified = ' . OFFLINE_DICABUT];
        case 'calon':
            return [
                'offline_verified = ' . OFFLINE_BELUM,
                'is_approved = 1',
                'arsip_pada IS NULL',
                "ktp_status = '" . KTP_TERVERIFIKASI . "'",
            ];
    }
    return ['offline_verified = ' . OFFLINE_TERDAFTAR];
}

/**
 * Daftar talent satu tab, lengkap dengan keadaan, tanggal daftar, dan
 * rincian pencabutan. Saringan dirakit jadi kueri berparameter.
 *
 * Akun uji disembunyikan supaya isi daftar sama dengan angka di atasnya.
 * Saringan uji=true memunculkannya, dipakai oleh uji otomatis.
 *
 * @param array{cari?: string, kota?: string, keadaan?: string, urut?: string, uji?: bool} $saring
 */
function offline_admin_daftar(PDO $pdo, string $tab, array $saring = [], ?array $tanggal = null, ?array $cabut = null): array
{
    $tab = in_array($tab, ['terdaftar', 'dicabut', 'calon'], true) ? $tab : 'terdaftar';
    $syarat = offline_admin_syarat_tab($tab);
    if (empty($saring['uji'])) {
        $syarat[] = 'akun_uji = 0';
    }
    $nilai = [];

    $cari = trim((string) ($saring['cari'] ?? ''));
    if ($cari !== '') {
        $syarat[] = '(name LIKE ? OR city LIKE ? OR phone LIKE ? OR email LIKE ?)';
        $pola = '%' . addcslashes($cari, '%_\\') . '%';
        array_push($nilai, $pola, $pola, $pola, $pola);
    }
    $kota = trim((string) ($saring['kota'] ?? ''));
    if ($kota !== '') {
        $syarat[] = 'city = ?';
        $nilai[] = $kota;
    }
    /* Kelamin dan kelompok umur, batasnya sama dengan halaman publik
       Rental Pacar (includes/rental-saring.php). */
    require_once __DIR__ . '/rental-saring.php';
    $gender = strtoupper((string) ($saring['gender'] ?? ''));
    if (isset(RENTAL_GENDER[$gender])) {
        $syarat[] = 'gender = ?';
        $nilai[] = $gender;
    }
    $umur = (string) ($saring['umur'] ?? '');
    if (isset(RENTAL_UMUR[$umur])) {
        $syarat[] = 'age BETWEEN ? AND ?';
        array_push($nilai, RENTAL_UMUR[$umur]['min'], RENTAL_UMUR[$umur]['maks']);
    }

    $s = $pdo->prepare('SELECT * FROM talents WHERE ' . implode(' AND ', $syarat) . ' ORDER BY id DESC');
    $s->execute($nilai);
    $baris = $s->fetchAll(PDO::FETCH_ASSOC);

    $tanggal = $tanggal ?? offline_admin_tanggal_daftar($pdo);
    $cabut = $cabut ?? ($tab === 'dicabut' ? offline_admin_info_cabut_semua($pdo) : []);
    foreach ($baris as &$t) {
        $id = (int) $t['id'];
        $t['_keadaan'] = offline_admin_keadaan($t);
        $t['_daftar'] = $tanggal[$id] ?? null;
        $t['_cabut'] = $cabut[$id] ?? null;
    }
    unset($t);

    $keadaan = (string) ($saring['keadaan'] ?? '');
    if ($tab === 'terdaftar' && isset(OFFLINE_ADMIN_KEADAAN[$keadaan])) {
        $baris = array_values(array_filter($baris, static function (array $t) use ($keadaan): bool {
            $k = $t['_keadaan']['kode'];
            return $keadaan === 'lain' ? !in_array($k, ['tampil', 'jeda'], true) : $k === $keadaan;
        }));
    }

    $urut = (string) ($saring['urut'] ?? 'baru');
    $kolomTarif = $tab === 'calon' ? 'rate_per_hour' : 'offline_rate_per_hour';
    $kapan = static function (array $t) use ($tab): string {
        if ($tab === 'calon') {
            return (string) ($t['ktp_diperiksa'] ?? '');
        }
        if ($tab === 'dicabut') {
            return (string) ($t['_cabut']['pada'] ?? '');
        }
        return (string) ($t['_daftar']['pada'] ?? '');
    };
    usort($baris, static function (array $a, array $b) use ($urut, $kolomTarif, $kapan): int {
        switch ($urut) {
            case 'tarif_tinggi':
                return [(int) $b[$kolomTarif], (int) $b['id']] <=> [(int) $a[$kolomTarif], (int) $a['id']];
            case 'tarif_rendah':
                return [(int) $a[$kolomTarif], (int) $b['id']] <=> [(int) $b[$kolomTarif], (int) $a['id']];
            case 'nama':
                return [mb_strtolower((string) $a['name']), (int) $a['id']] <=> [mb_strtolower((string) $b['name']), (int) $b['id']];
            case 'kota':
                return [mb_strtolower(trim((string) $a['city'])), mb_strtolower((string) $a['name'])]
                    <=> [mb_strtolower(trim((string) $b['city'])), mb_strtolower((string) $b['name'])];
        }
        return [$kapan($b), (int) $b['id']] <=> [$kapan($a), (int) $a['id']];
    });

    return $baris;
}

/**
 * Kota yang ada di satu tab beserta jumlahnya, untuk pilihan saringan.
 *
 * @return array<string, int>
 */
function offline_admin_kota(PDO $pdo, string $tab, bool $uji = false): array
{
    $syarat = offline_admin_syarat_tab($tab);
    if (!$uji) {
        $syarat[] = 'akun_uji = 0';
    }
    $hasil = [];
    $q = $pdo->query(
        "SELECT TRIM(city) AS kota, COUNT(*) AS n FROM talents WHERE " . implode(' AND ', $syarat)
        . " AND TRIM(COALESCE(city, '')) <> '' GROUP BY TRIM(city) ORDER BY n DESC, kota ASC"
    );
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $b) {
        $hasil[(string) $b['kota']] = (int) $b['n'];
    }
    return $hasil;
}

/**
 * Hitungan per keadaan dari sekumpulan baris talent. Dipisah dari kuerinya
 * supaya aturan hitungnya bisa diuji dengan data buatan, tanpa harus
 * membuat talent sungguhan yang ikut terhitung di situs.
 *
 * Akun uji dilewati, sama seperti halaman Rental Offline yang tidak pernah
 * menampilkannya.
 *
 * @return array<string, int>
 */
function offline_admin_hitung(array $daftarTalent, array $tanggal): array
{
    $h = [
        'terdaftar' => 0, 'tampil' => 0, 'jeda' => 0, 'lain' => 0, 'dicabut' => 0, 'baru' => 0,
        'calon' => 0, 'ktp_menunggu' => 0, 'tarif_min' => 0, 'tarif_rata' => 0, 'tarif_maks' => 0,
    ];
    $tarif = [];
    foreach ($daftarTalent as $t) {
        if ((int) ($t['akun_uji'] ?? 0) === 1) {
            continue;
        }
        $kode = offline_admin_keadaan($t)['kode'];
        if ($kode === 'belum') {
            continue;
        }
        if ($kode === 'dicabut') {
            $h['dicabut']++;
            continue;
        }
        $h['terdaftar']++;
        if ($kode === 'tampil') {
            $h['tampil']++;
            $tarif[] = (int) $t['offline_rate_per_hour'];
        } elseif ($kode === 'jeda') {
            $h['jeda']++;
        } else {
            $h['lain']++;
        }
        if (!empty($tanggal[(int) $t['id']]['baru'])) {
            $h['baru']++;
        }
    }
    if ($tarif) {
        $h['tarif_min'] = min($tarif);
        $h['tarif_maks'] = max($tarif);
        $h['tarif_rata'] = (int) round(array_sum($tarif) / count($tarif));
    }
    return $h;
}

/**
 * Angka ringkas di atas halaman admin Offline Date.
 *
 * @return array<string, int>
 */
function offline_admin_ringkas(PDO $pdo, ?array $tanggal = null): array
{
    $tanggal = $tanggal ?? offline_admin_tanggal_daftar($pdo);
    $baris = $pdo->query('SELECT * FROM talents WHERE offline_verified IN (1, 2) AND akun_uji = 0')->fetchAll(PDO::FETCH_ASSOC);
    $h = offline_admin_hitung($baris, $tanggal);

    $h['calon'] = (int) $pdo->query(
        'SELECT COUNT(*) FROM talents WHERE ' . implode(' AND ', offline_admin_syarat_tab('calon')) . ' AND akun_uji = 0'
    )->fetchColumn();
    /* Sama persis dengan angka menu Verifikasi KTP, supaya dua angka yang
       menunjuk ke halaman yang sama tidak berbeda. */
    $h['ktp_menunggu'] = (int) $pdo->query("SELECT COUNT(*) FROM talents WHERE ktp_status = '" . KTP_MENUNGGU . "'")->fetchColumn();
    return $h;
}

/** Angka di menu admin: pendaftar offline date yang masih terdaftar dan mendaftar dalam 7 hari terakhir. */
function offline_admin_jumlah_baru(PDO $pdo): int
{
    /* Dipanggil menu admin di SETIAP halaman. Dulu memakai
       offline_admin_tanggal_daftar(), yang membaca sampai 5.000 baris
       security_log setiap kali. Cukup baris tujuh hari terakhir: talent yang
       pendaftaran terakhirnya baru pasti punya baris dalam rentang itu. */
    $idBaru = [];
    try {
        $q = $pdo->query(
            "SELECT identitas FROM security_log
              WHERE jenis = 'offline_daftar'
                AND created_at >= DATE_SUB(NOW(), INTERVAL " . (int) OFFLINE_ADMIN_HARI_BARU . " DAY)"
        );
        foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $penanda) {
            $id = offline_admin_id_dari_penanda((string) $penanda);
            if ($id > 0) {
                $idBaru[$id] = $id;
            }
        }
    } catch (Throwable $e) {
        return 0;
    }
    $idBaru = array_values($idBaru);
    if (!$idBaru) {
        return 0;
    }
    $tanda = implode(',', array_fill(0, count($idBaru), '?'));
    $s = $pdo->prepare("SELECT COUNT(*) FROM talents WHERE id IN ($tanda) AND offline_verified = " . OFFLINE_TERDAFTAR . ' AND akun_uji = 0');
    $s->execute($idBaru);
    return (int) $s->fetchColumn();
}

/**
 * Statistik order offline per talent, satu kueri untuk semua.
 *
 * @return array<int, array{semua: int, selesai: int, berjalan: int, menunggu: int, terakhir: ?string}>
 */
function offline_admin_order(PDO $pdo, array $idTalent): array
{
    $idTalent = array_values(array_unique(array_map('intval', $idTalent)));
    if (!$idTalent) {
        return [];
    }
    $tanda = implode(',', array_fill(0, count($idTalent), '?'));
    $q = $pdo->prepare(
        "SELECT talent_id,
                COUNT(*) AS semua,
                SUM(status = 'completed') AS selesai,
                SUM(status = 'pending') AS berjalan,
                SUM(status = 'awaiting_payment') AS menunggu,
                MAX(created_at) AS terakhir
         FROM orders WHERE service_type = 'offline' AND talent_id IN ($tanda) GROUP BY talent_id"
    );
    $q->execute($idTalent);
    $hasil = [];
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $b) {
        $hasil[(int) $b['talent_id']] = [
            'semua'    => (int) $b['semua'],
            'selesai'  => (int) $b['selesai'],
            'berjalan' => (int) $b['berjalan'],
            'menunggu' => (int) $b['menunggu'],
            'terakhir' => $b['terakhir'] !== null ? (string) $b['terakhir'] : null,
        ];
    }
    return $hasil;
}

/** Keterangan security_log diubah jadi kalimat yang enak dibaca admin. */
function offline_admin_keterangan(string $jenis, string $ket): string
{
    switch ($jenis) {
        case 'offline_daftar':
            if (preg_match('/^tarif (\d+) per jam, setuju (\d+) aturan$/', $ket, $m)) {
                return 'Tarif ' . format_rupiah((int) $m[1]) . ' per jam, menyetujui ' . (int) $m[2] . ' dari ' . count(OFFLINE_ATURAN) . ' aturan';
            }
            break;
        case 'offline_atur':
            if (preg_match('/^(menerima pesanan|jeda), tarif (\d+)$/', $ket, $m)) {
                return ($m[1] === 'jeda' ? 'Menjeda pesanan' : 'Membuka pesanan') . ', tarif ' . format_rupiah((int) $m[2]) . ' per jam';
            }
            break;
        case 'offline_keluar':
            return 'Keluar sendiri lewat dashboard';
        case 'offline_gugur':
            if (preg_match('/status KTP sekarang ([a-z_]+)/', $ket, $m)) {
                return 'Verifikasi KTP hilang (sekarang: ' . mb_strtolower(ktp_label($m[1])) . '). Talent perlu daftar ulang setelah KTP-nya terverifikasi lagi';
            }
            return 'Verifikasi KTP hilang. Talent perlu daftar ulang setelah KTP-nya terverifikasi lagi';
        case 'offline_cabut':
            if (preg_match('/^oleh (.+?): (.*)$/s', $ket, $m)) {
                return 'Oleh ' . $m[1] . '. Alasan: ' . $m[2];
            }
            break;
        case 'offline_pulih':
            if (preg_match('/^oleh (.+)$/s', $ket, $m)) {
                return 'Oleh ' . $m[1];
            }
            break;
    }
    return $ket;
}

/**
 * Jejak offline date dari security_log, terbaru dulu.
 *
 * @return list<array{id: int, jenis: string, label: string, talent_id: int, nama: string, keterangan: string, pada: string}>
 */
function offline_admin_riwayat(PDO $pdo, int $talentId = 0, int $batas = 300): array
{
    $jenis = array_keys(OFFLINE_ADMIN_KEJADIAN);
    $nilai = $jenis;
    $sql = 'SELECT id, jenis, identitas, keterangan, created_at FROM security_log WHERE jenis IN ('
        . implode(',', array_fill(0, count($jenis), '?')) . ')';
    if ($talentId > 0) {
        $sql .= ' AND identitas LIKE ?';
        $nilai[] = 'talent#' . $talentId . ' %';
    }
    $sql .= ' ORDER BY id DESC LIMIT ' . max(1, min(2000, $batas));
    try {
        $s = $pdo->prepare($sql);
        $s->execute($nilai);
        $baris = $s->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        return [];
    }
    $hasil = [];
    foreach ($baris as $b) {
        $j = (string) $b['jenis'];
        $hasil[] = [
            'id'         => (int) $b['id'],
            'jenis'      => $j,
            'label'      => OFFLINE_ADMIN_KEJADIAN[$j] ?? $j,
            'talent_id'  => offline_admin_id_dari_penanda((string) $b['identitas']),
            'nama'       => offline_admin_nama_dari_penanda((string) $b['identitas']),
            'keterangan' => offline_admin_keterangan($j, (string) $b['keterangan']),
            'pada'       => (string) $b['created_at'],
        ];
    }
    return $hasil;
}

/**
 * Sisi terpendek foto (piksel) yang dianggap cukup untuk kartu besar Rental
 * Offline. Kartunya selebar 340 piksel dan dibuka sampai 1200 piksel di
 * penampil foto, jadi foto di bawah ini tampak lembek di layar HP.
 */
const OFFLINE_ADMIN_FOTO_MIN = 800;

/**
 * Sisi terpendek foto profil kalau terlalu kecil untuk kartu besar Rental
 * Offline, 0 kalau belum ada foto atau berkasnya hilang, null kalau cukup.
 * Sisi terpendek dipakai, bukan lebar, supaya foto yang tersimpan miring
 * (tanda arah EXIF) tetap dinilai benar.
 */
function offline_admin_foto_kurang(array $t): ?int
{
    $jalur = ltrim((string) ($t['photo_path'] ?? ''), '/');
    if ($jalur === '') {
        return 0;
    }
    $berkas = dirname(__DIR__) . '/' . $jalur;
    $ukuran = is_file($berkas) ? @getimagesize($berkas) : false;
    if (!$ukuran || (int) $ukuran[0] <= 0 || (int) $ukuran[1] <= 0) {
        return 0;
    }
    $sisi = min((int) $ukuran[0], (int) $ukuran[1]);
    return $sisi < OFFLINE_ADMIN_FOTO_MIN ? $sisi : null;
}

/** Pesan WhatsApp untuk meminta talent mengunggah foto profil yang lebih jelas. */
function offline_admin_pesan_foto(array $t): string
{
    $nama = trim((string) ($t['name'] ?? ''));
    $panggil = $nama !== '' ? (string) preg_split('/\s+/', $nama)[0] : '';
    return 'Halo' . ($panggil !== '' ? ' ' . $panggil : '') . ', ini admin TemanCerita. '
        . 'Foto profil kamu di halaman Rental Pacar sekarang tampil besar, tapi berkas fotonya masih kecil jadi kelihatan kurang tajam. '
        . 'Boleh unggah ulang foto yang lebih jelas lewat dashboard talent, bagian Profil? '
        . 'Paling bagus foto potret dengan wajah terlihat jelas dan cahaya terang. Makasih ya.';
}

/** Pesan WhatsApp untuk mengajak talent yang KTP-nya sudah terverifikasi supaya mendaftar. */
function offline_admin_pesan_ajakan(array $t): string
{
    $nama = trim((string) ($t['name'] ?? ''));
    $panggil = $nama !== '' ? (string) preg_split('/\s+/', $nama)[0] : '';
    return 'Halo' . ($panggil !== '' ? ' ' . $panggil : '') . ', ini admin TemanCerita. '
        . 'KTP kamu sudah terverifikasi, jadi sekarang kamu bisa daftar Rental Pacar. '
        . 'Caranya: masuk ke dashboard talent di temanceritaa.com, buka tab Rental Pacar, isi tarif per jam kamu, lalu setujui aturannya. '
        . 'Profilmu langsung tampil di halaman Rental Pacar. '
        . 'Kalau ada yang mau ditanyakan, balas pesan ini ya.';
}

/** Format tanggal-jam pendek untuk admin, "1 Okt 2026 14.05". Kosong kalau tidak ada. */
function offline_admin_waktu(?string $waktu, bool $jam = true): string
{
    if ($waktu === null || trim($waktu) === '' || strtotime($waktu) === false) {
        return '';
    }
    $bulan = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    $d = strtotime($waktu);
    return (int) date('j', $d) . ' ' . $bulan[(int) date('n', $d) - 1] . ' ' . date('Y', $d) . ($jam ? ' ' . date('H.i', $d) : '');
}

/**
 * Isi berkas Excel satu tab, siap untuk xl_write().
 *
 * Gaya sel mengikuti includes/xlsx.php: 1 judul kolom, 2 teks biasa,
 * 6 angka rupiah.
 *
 * @param array<int, array> $order  hasil offline_admin_order()
 * @param array<int, array> $rating hasil get_rating_stats_bulk()
 * @return array{sheet: string, lebar: list<int>, data: list<list<array>>}
 */
function offline_admin_ekspor(string $tab, array $baris, array $order = [], array $rating = []): array
{
    $url = rtrim(defined('APP_URL') ? (string) APP_URL : 'https://temanceritaa.com', '/');
    $teks = static fn ($v): array => ['v' => (string) $v, 's' => 2];
    $angka = static fn ($v): array => ['v' => (int) $v, 's' => 2, 'n' => true];
    $rupiah = static fn ($v): array => ['v' => (int) $v, 's' => 6, 'n' => true];
    $gender = static fn (array $t): string => ($t['gender'] ?? '') === 'P' ? 'Perempuan' : 'Laki-laki';

    if ($tab === 'calon') {
        $judul = ['No', 'Nama', 'Kota', 'Umur', 'Gender', 'WhatsApp', 'Email', 'Status Talent', 'KTP Diverifikasi', 'Tarif Online / Jam', 'Profil'];
        $lebar = [5, 26, 16, 6, 11, 16, 30, 13, 18, 16, 36];
        $data = [array_map(static fn ($h): array => ['v' => $h, 's' => 1], $judul)];
        foreach (array_values($baris) as $i => $t) {
            $data[] = [
                $angka($i + 1), $teks($t['name']), $teks($t['city']), $angka($t['age']), $teks($gender($t)),
                $teks($t['phone']), $teks($t['email']), $teks((int) $t['is_active'] === 1 ? 'Online' : 'Libur'),
                $teks(offline_admin_waktu($t['ktp_diperiksa'] ?? null)), $rupiah($t['rate_per_hour']),
                $teks($url . '/talent/' . (int) $t['id']),
            ];
        }
        return ['sheet' => 'Siap Daftar', 'lebar' => $lebar, 'data' => $data];
    }

    $dicabut = $tab === 'dicabut';
    $judul = ['No', 'Nama', 'Keadaan', 'Tarif Offline / Jam', 'Tarif Online / Jam', 'Kota', 'Umur', 'Gender', 'WhatsApp', 'Email',
        'KTP Diverifikasi', $dicabut ? 'Terakhir Mendaftar' : 'Terdaftar Sejak', 'Aturan Disetujui',
        'Order Offline', 'Order Offline Selesai', 'Rating', 'Ulasan'];
    $lebar = [5, 26, 24, 16, 16, 16, 6, 11, 16, 30, 18, 18, 14, 12, 12, 8, 8];
    if ($dicabut) {
        array_push($judul, 'Dicabut Pada', 'Dicabut Oleh', 'Alasan');
        array_push($lebar, 18, 14, 40);
    }
    $judul[] = 'Profil';
    $lebar[] = 36;

    $data = [array_map(static fn ($h): array => ['v' => $h, 's' => 1], $judul)];
    foreach (array_values($baris) as $i => $t) {
        $id = (int) $t['id'];
        $daftar = $t['_daftar'] ?? null;
        $o = $order[$id] ?? ['semua' => 0, 'selesai' => 0];
        $r = $rating[$id] ?? ['average' => 0, 'count' => 0];
        $baris1 = [
            $angka($i + 1), $teks($t['name']), $teks(($t['_keadaan'] ?? offline_admin_keadaan($t))['label']),
            $rupiah($t['offline_rate_per_hour']), $rupiah($t['rate_per_hour']), $teks($t['city']), $angka($t['age']),
            $teks($gender($t)), $teks($t['phone']), $teks($t['email']),
            $teks(offline_admin_waktu($t['ktp_diperiksa'] ?? null)),
            $teks($daftar ? offline_admin_waktu($daftar['pada']) : ''),
            $teks($daftar && $daftar['aturan'] !== null ? $daftar['aturan'] . ' dari ' . count(OFFLINE_ATURAN) : ''),
            $angka($o['semua']), $angka($o['selesai']),
            $teks((int) $r['count'] > 0 ? number_format((float) $r['average'], 1, ',', '') : ''),
            $angka($r['count']),
        ];
        if ($dicabut) {
            $c = $t['_cabut'] ?? [];
            array_push($baris1, $teks(offline_admin_waktu($c['pada'] ?? null)), $teks($c['oleh'] ?? ''), $teks($c['alasan'] ?? ''));
        }
        $baris1[] = $teks($url . '/talent/' . $id);
        $data[] = $baris1;
    }
    return ['sheet' => $dicabut ? 'Dicabut Admin' : 'Terdaftar', 'lebar' => $lebar, 'data' => $data];
}

/** Isi berkas Excel tab Riwayat. */
function offline_admin_ekspor_riwayat(array $riwayat): array
{
    $judul = ['Waktu', 'Nomor Talent', 'Nama (saat kejadian)', 'Kejadian', 'Keterangan'];
    $data = [array_map(static fn ($h): array => ['v' => $h, 's' => 1], $judul)];
    foreach ($riwayat as $r) {
        $data[] = [
            ['v' => offline_admin_waktu($r['pada']), 's' => 2],
            ['v' => (int) $r['talent_id'], 's' => 2, 'n' => true],
            ['v' => (string) $r['nama'], 's' => 2],
            ['v' => (string) $r['label'], 's' => 2],
            ['v' => (string) $r['keterangan'], 's' => 2],
        ];
    }
    return ['sheet' => 'Riwayat Rental Pacar', 'lebar' => [18, 12, 26, 20, 70], 'data' => $data];
}
