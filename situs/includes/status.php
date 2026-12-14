<?php
/**
 * Status (8 Des 2026).
 *
 * Seperti status WhatsApp: talent dan customer terdaftar bisa membagikan
 * teks pendek dan/atau satu foto. Status tampil 24 jam lalu hilang. Pengguna
 * lain bisa menyukai, melaporkan, atau menyembunyikan semua status dari
 * penulis tertentu (blokir). Tiga laporan dari orang berbeda langsung
 * menyembunyikan status sampai admin memeriksanya di admin/status.php.
 *
 * Supaya tidak dipakai bertukar kontak di luar TemanCerita, teks yang memuat
 * nomor telepon, tautan, atau @akun media sosial ditolak.
 */

const STATUS_MAKS_TEKS = 280;
const STATUS_MAKS_PER_HARI = 5;
const STATUS_UMUR_JAM = 24;
const STATUS_LAPORAN_SEMBUNYI = 3;
const STATUS_DIR = 'assets/uploads/status';
const STATUS_ALASAN = [
    'seksual'   => 'Konten seksual atau tidak pantas',
    'kontak'    => 'Membagikan kontak / ajakan di luar aplikasi',
    'kasar'     => 'Kasar, merundung, atau ujaran kebencian',
    'penipuan'  => 'Penipuan atau spam',
    'lainnya'   => 'Lainnya',
];

function status_siap(PDO $pdo): bool
{
    static $siap = null;
    if ($siap !== null) {
        return $siap;
    }
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS status_posting (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            penulis_tipe VARCHAR(10) NOT NULL,
            penulis_id INT UNSIGNED NOT NULL,
            teks VARCHAR(600) NOT NULL DEFAULT '',
            foto VARCHAR(190) NULL,
            jumlah_suka INT UNSIGNED NOT NULL DEFAULT 0,
            jumlah_laporan INT UNSIGNED NOT NULL DEFAULT 0,
            disembunyikan TINYINT(1) NOT NULL DEFAULT 0,
            dihapus TINYINT(1) NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL,
            kedaluwarsa DATETIME NOT NULL,
            INDEX idx_aktif (dihapus, disembunyikan, kedaluwarsa),
            INDEX idx_penulis (penulis_tipe, penulis_id, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS status_suka (
            status_id INT UNSIGNED NOT NULL,
            pemberi VARCHAR(24) NOT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (status_id, pemberi)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS status_laporan (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            status_id INT UNSIGNED NOT NULL,
            pelapor VARCHAR(24) NOT NULL,
            alasan VARCHAR(20) NOT NULL,
            created_at DATETIME NOT NULL,
            UNIQUE KEY uniq_lapor (status_id, pelapor)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS status_blokir (
            pemblokir VARCHAR(24) NOT NULL,
            diblokir VARCHAR(24) NOT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (pemblokir, diblokir)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        return $siap = true;
    } catch (Throwable $e) {
        error_log('[status] siap: ' . $e->getMessage());
        return $siap = false;
    }
}

/**
 * Siapa yang sedang membuka halaman. Kode identitas "t12" untuk talent #12,
 * "c34" untuk customer #34. Tamu (pemesan tanpa akun) tidak bisa menulis.
 *
 * @return array{kode:string,tipe:string,id:int,nama:string,foto:?string}|null
 */
function status_saya(PDO $pdo, string $pilih = ''): ?array
{
    $talent = function_exists('current_talent') ? current_talent($pdo) : null;
    $customer = function_exists('current_customer') ? current_customer($pdo) : null;
    if ($customer && (int) ($customer['tamu'] ?? 0) === 1) {
        $customer = null;
    }
    if ($talent && ($pilih !== 'customer' || !$customer)) {
        return ['kode' => 't' . (int) $talent['id'], 'tipe' => 'talent', 'id' => (int) $talent['id'], 'nama' => (string) $talent['name'], 'foto' => $talent['photo_path'] ?? null];
    }
    if ($customer) {
        return ['kode' => 'c' . (int) $customer['id'], 'tipe' => 'customer', 'id' => (int) $customer['id'], 'nama' => (string) $customer['name'], 'foto' => null];
    }
    return null;
}

/** Nama yang ditampilkan: talent nama lengkap, customer cukup nama depan. */
function status_nama_tampil(string $tipe, string $nama): string
{
    $nama = trim($nama);
    if ($tipe === 'customer') {
        $depan = preg_split('/\s+/u', $nama)[0] ?? '';
        return $depan !== '' ? $depan : 'Customer';
    }
    return $nama !== '' ? $nama : 'Talent';
}

/** Teks memuat nomor telepon, tautan, atau akun media sosial? */
function status_teks_bermasalah(string $teks): bool
{
    require_once __DIR__ . '/kontak.php';
    if (kontak_terlarang($teks) !== null) {
        return true;
    }
    $polos = mb_strtolower($teks);
    if (preg_match_all('/[0-9][0-9\s.\-()+]{6,}[0-9]/', $polos, $m)) {
        foreach ($m[0] as $potong) {
            if (strlen((string) preg_replace('/[^0-9]/', '', $potong)) >= 9) {
                return true;
            }
        }
    }
    if (preg_match('~(https?://|www\.|\.(com|id|net|org|me|ly|co)\b|wa\.me|t\.me|bit\.ly)~i', $polos)) {
        return true;
    }
    if (preg_match('/(^|\s)@[a-z0-9_.]{3,}/i', $polos)) {
        return true;
    }
    if (preg_match('/\b(whatsapp|wasap|telegram|line\s*id|id\s*line|dm\s*ig|ig\s*:|instagram\s*:|nomor\s*(wa|hp)|no\s*(wa|hp)|kontak\s*pribadi)\b/i', $polos)) {
        return true;
    }
    return false;
}

/** Simpan foto status: dikecilkan ke 1280 px dan dikodekan ulang jadi JPEG (metadata ikut terbuang). */
function status_simpan_foto(array $f): array
{
    if (($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true, 'jalur' => null];
    }
    if (($f['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file((string) $f['tmp_name'])) {
        return ['ok' => false, 'error' => 'Foto gagal diunggah. Coba lagi.'];
    }
    if ((int) $f['size'] > 8 * 1024 * 1024) {
        return ['ok' => false, 'error' => 'Foto terlalu besar, maksimal 8 MB.'];
    }
    $info = @getimagesize((string) $f['tmp_name']);
    $tipe = $info[2] ?? 0;
    if (!in_array($tipe, [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true) || !function_exists('imagecreatetruecolor')) {
        return ['ok' => false, 'error' => 'Foto harus JPG, PNG, atau WEBP.'];
    }
    $src = $tipe === IMAGETYPE_JPEG ? @imagecreatefromjpeg($f['tmp_name']) : ($tipe === IMAGETYPE_PNG ? @imagecreatefrompng($f['tmp_name']) : @imagecreatefromwebp($f['tmp_name']));
    if (!$src) {
        return ['ok' => false, 'error' => 'Foto tidak bisa dibaca.'];
    }
    if ($tipe === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
        $exif = @exif_read_data($f['tmp_name']);
        $o = (int) ($exif['Orientation'] ?? 1);
        if ($o === 3) { $src = imagerotate($src, 180, 0); }
        elseif ($o === 6) { $src = imagerotate($src, -90, 0); }
        elseif ($o === 8) { $src = imagerotate($src, 90, 0); }
    }
    $w = imagesx($src); $h = imagesy($src);
    $s = min(1, 1280 / max($w, $h));
    $nw = max(1, (int) round($w * $s)); $nh = max(1, (int) round($h * $s));
    $dst = imagecreatetruecolor($nw, $nh);
    imagefill($dst, 0, 0, imagecolorallocate($dst, 14, 23, 48));
    imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);

    $dir = __DIR__ . '/../' . STATUS_DIR;
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    if (!is_file($dir . '/.htaccess')) {
        @file_put_contents($dir . '/.htaccess', "Options -Indexes\n<FilesMatch \"\\.(php|phtml|phar|pl|py|cgi|sh)$\">\n  Require all denied\n</FilesMatch>\nphp_flag engine off\n");
    }
    $nama = date('Ymd') . '-' . bin2hex(random_bytes(8)) . '.jpg';
    $ok = imagejpeg($dst, $dir . '/' . $nama, 84);
    imagedestroy($src); imagedestroy($dst);
    if (!$ok) {
        return ['ok' => false, 'error' => 'Foto gagal disimpan.'];
    }
    return ['ok' => true, 'jalur' => STATUS_DIR . '/' . $nama];
}

function status_buat(PDO $pdo, array $saya, string $teks, array $foto): array
{
    $teks = trim(preg_replace("/\r\n?/", "\n", $teks));
    $teks = preg_replace("/\n{3,}/", "\n\n", $teks);
    if (mb_strlen($teks) > STATUS_MAKS_TEKS) {
        return ['ok' => false, 'error' => 'Status maksimal ' . STATUS_MAKS_TEKS . ' karakter.'];
    }
    if ($teks !== '' && status_teks_bermasalah($teks)) {
        return ['ok' => false, 'error' => 'Status tidak boleh berisi nomor HP, tautan, atau akun media sosial. Semua obrolan lewat TemanCerita ya.'];
    }
    $st = $pdo->prepare('SELECT COUNT(*) FROM status_posting WHERE penulis_tipe = ? AND penulis_id = ? AND created_at > ?');
    $st->execute([$saya['tipe'], $saya['id'], date('Y-m-d H:i:s', time() - 86400)]);
    if ((int) $st->fetchColumn() >= STATUS_MAKS_PER_HARI) {
        return ['ok' => false, 'error' => 'Maksimal ' . STATUS_MAKS_PER_HARI . ' status dalam 24 jam.'];
    }
    $simpan = status_simpan_foto($foto);
    if (!$simpan['ok']) {
        return $simpan;
    }
    if ($teks === '' && $simpan['jalur'] === null) {
        return ['ok' => false, 'error' => 'Tulis sesuatu atau pilih foto dulu.'];
    }
    $pdo->prepare('INSERT INTO status_posting (penulis_tipe, penulis_id, teks, foto, created_at, kedaluwarsa) VALUES (?, ?, ?, ?, ?, ?)')
        ->execute([$saya['tipe'], $saya['id'], $teks, $simpan['jalur'], date('Y-m-d H:i:s'), date('Y-m-d H:i:s', time() + STATUS_UMUR_JAM * 3600)]);
    return ['ok' => true, 'id' => (int) $pdo->lastInsertId()];
}

/** Hapus status dan foto yang kedaluwarsa lebih dari 7 hari. Dipanggil sesekali. */
function status_bersihkan(PDO $pdo): void
{
    if (random_int(1, 40) !== 1) {
        return;
    }
    try {
        $batas = date('Y-m-d H:i:s', time() - 7 * 86400);
        $st = $pdo->prepare('SELECT id, foto FROM status_posting WHERE kedaluwarsa < ? LIMIT 200');
        $st->execute([$batas]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $b) {
            if (!empty($b['foto']) && strpos((string) $b['foto'], STATUS_DIR . '/') === 0) {
                @unlink(__DIR__ . '/../' . $b['foto']);
            }
            $pdo->prepare('DELETE FROM status_suka WHERE status_id = ?')->execute([$b['id']]);
            $pdo->prepare('DELETE FROM status_laporan WHERE status_id = ?')->execute([$b['id']]);
            $pdo->prepare('DELETE FROM status_posting WHERE id = ?')->execute([$b['id']]);
        }
    } catch (Throwable $e) {
        error_log('[status] bersihkan: ' . $e->getMessage());
    }
}

/**
 * Daftar status aktif, terbaru dulu, sudah digabung dengan nama dan foto
 * penulis, jumlah suka, dan apakah saya sudah menyukainya.
 */
function status_daftar(PDO $pdo, ?array $saya, string $saring = 'semua', int $batas = 60): array
{
    $syarat = 's.dihapus = 0 AND s.disembunyikan = 0 AND s.kedaluwarsa > NOW()';
    $param = [];
    if ($saring === 'talent' || $saring === 'customer') {
        $syarat .= ' AND s.penulis_tipe = ?';
        $param[] = $saring;
    }
    if ($saya) {
        $syarat .= " AND CONCAT(IF(s.penulis_tipe = 'talent', 't', 'c'), s.penulis_id) NOT IN (SELECT diblokir FROM status_blokir WHERE pemblokir = ?)";
        $param[] = $saya['kode'];
    }
    $sql = "SELECT s.*,
                t.name AS t_nama, t.photo_path AS t_foto,
                c.name AS c_nama"
        . ($saya ? ", EXISTS(SELECT 1 FROM status_suka k WHERE k.status_id = s.id AND k.pemberi = ?) AS saya_suka" : ', 0 AS saya_suka')
        . " FROM status_posting s
            LEFT JOIN talents t ON s.penulis_tipe = 'talent' AND t.id = s.penulis_id
            LEFT JOIN customers c ON s.penulis_tipe = 'customer' AND c.id = s.penulis_id
            WHERE $syarat
            ORDER BY s.id DESC LIMIT " . max(1, min(200, $batas));
    if ($saya) {
        array_unshift($param, $saya['kode']);
    }
    $st = $pdo->prepare($sql);
    $st->execute($param);
    return $st->fetchAll(PDO::FETCH_ASSOC);
}

/** "5 menit lalu", "3 jam lalu". */
function status_waktu(string $waktu): string
{
    $d = max(0, time() - (int) strtotime($waktu));
    if ($d < 60) { return 'baru saja'; }
    if ($d < 3600) { return (int) floor($d / 60) . ' menit lalu'; }
    return (int) floor($d / 3600) . ' jam lalu';
}
