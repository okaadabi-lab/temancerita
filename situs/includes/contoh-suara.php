<?php
/**
 * TemanCerita - Contoh suara talent (11 Des 2026).
 *
 * Talent merekam perkenalan singkat (15-30 detik) dari aplikasi. Rekaman
 * baru selalu PRIVAT sampai admin menyetujuinya. Customer hanya bisa memutar
 * rekaman yang disetujui, milik talent yang profilnya tampil.
 *
 * Status satu baris:
 *   menunggu   dikirim talent, belum ditinjau (hanya talent & admin)
 *   disetujui  tampil di profil (paling banyak satu per talent)
 *   ditolak    tidak lolos, alasan disimpan; berkasnya dihapus
 *   diganti    versi lama yang digantikan versi baru yang disetujui
 *   ditarik    ditarik talent; berkasnya dihapus
 *
 * Mengganti rekaman: versi yang sudah disetujui TETAP tampil sampai versi
 * baru disetujui. Talent hanya punya satu rekaman menunggu; mengirim lagi
 * menggantikan yang menunggu itu.
 *
 * Contoh suara sengaja terpisah dari pesan suara sesi (chat_pesan, folder
 * suara-chat): tabel, folder, dan alamat API-nya sendiri.
 */

const CONTOH_SUARA_MIN_DETIK = 15;
const CONTOH_SUARA_MAKS_DETIK = 30;
const CONTOH_SUARA_MAKS_BYTE = 1572864; // 1,5 MB; 30 detik AAC 64 kbps sekitar 250 KB
/* 15 Des 2026 (keputusan oka): talent boleh punya sampai 3 contoh suara.
   Yang dihitung: yang tampil + yang menunggu ditinjau. */
const CONTOH_SUARA_MAKS_JUMLAH = 3;
const CONTOH_SUARA_ALASAN = [
    'kontak'     => 'Menyebut nomor HP, WhatsApp, atau kontak pribadi',
    'sosmed'     => 'Menyebut akun media sosial',
    'luar'       => 'Mengajak bertransaksi atau bertemu di luar TemanCerita',
    'tidak_pantas' => 'Isi tidak pantas atau bernada seksual',
    'kualitas'   => 'Suara tidak jelas, terlalu pelan, atau berisik',
    'bukan_sendiri' => 'Bukan suara talent sendiri',
    'lainnya'    => 'Alasan lain (lihat catatan admin)',
];

function cs_siap(PDO $pdo): bool
{
    static $siap = null;
    if ($siap !== null) {
        return $siap;
    }
    try {
        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
            $pdo->exec("CREATE TABLE IF NOT EXISTS contoh_suara (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                talent_id INT UNSIGNED NOT NULL,
                berkas VARCHAR(80) NULL,
                durasi SMALLINT UNSIGNED NOT NULL,
                ukuran INT UNSIGNED NOT NULL DEFAULT 0,
                status VARCHAR(12) NOT NULL DEFAULT 'menunggu',
                alasan VARCHAR(20) NULL,
                catatan VARCHAR(255) NULL,
                dibuat_pada DATETIME NOT NULL,
                ditinjau_pada DATETIME NULL,
                ditinjau_oleh VARCHAR(60) NULL,
                INDEX idx_talent_status (talent_id, status),
                INDEX idx_status (status, dibuat_pada)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        } else {
            $pdo->exec("CREATE TABLE IF NOT EXISTS contoh_suara (
                id INTEGER PRIMARY KEY AUTOINCREMENT, talent_id INTEGER NOT NULL, berkas TEXT NULL,
                durasi INTEGER NOT NULL, ukuran INTEGER NOT NULL DEFAULT 0, status TEXT NOT NULL DEFAULT 'menunggu',
                alasan TEXT NULL, catatan TEXT NULL, dibuat_pada TEXT NOT NULL, ditinjau_pada TEXT NULL, ditinjau_oleh TEXT NULL)");
        }
        return $siap = true;
    } catch (Throwable $e) {
        error_log('[contoh-suara] siap: ' . $e->getMessage());
        return $siap = false;
    }
}

/**
 * Folder rekaman, DI LUAR folder web. Website asli: domains/temanceritaa.com/
 * contoh-suara. Situs uji (public_html/uji) memakai folder sendiri di luar
 * public_html supaya rekaman uji dan asli tidak pernah tercampur.
 */
function cs_folder(): string
{
    $uji = defined('TC_LINGKUNGAN') && TC_LINGKUNGAN === 'uji';
    $dir = $uji ? dirname(__DIR__, 3) . '/contoh-suara-uji' : dirname(__DIR__, 2) . '/contoh-suara';
    if (!is_dir($dir)) {
        @mkdir($dir, 0750, true);
    }
    return $dir;
}

function cs_kini(): string
{
    return date('Y-m-d H:i:s');
}

function cs_hapus_berkas(?string $nama): void
{
    if ($nama === null || $nama === '') {
        return;
    }
    $jalur = cs_folder() . '/' . basename($nama);
    if (is_file($jalur)) {
        @unlink($jalur);
    }
}

/** Baris terbaru per status untuk satu talent. */
function cs_milik(PDO $pdo, int $talentId): array
{
    $hasil = ['disetujui' => null, 'menunggu' => null, 'ditolak' => null, 'daftar' => []];
    if (!cs_siap($pdo)) {
        return $hasil;
    }
    $st = $pdo->prepare("SELECT * FROM contoh_suara WHERE talent_id = ? AND status IN ('disetujui', 'menunggu', 'ditolak') ORDER BY id DESC");
    $st->execute([$talentId]);
    $st2 = $st->fetchAll(PDO::FETCH_ASSOC);
    foreach ($st2 as $r) {
        if ($hasil[$r['status']] === null) {
            $hasil[$r['status']] = $r;
        }
    }
    /* Semua yang tampil dan menunggu (maks 3), terbaru dulu. */
    $hasil['daftar'] = array_values(array_filter($st2 ?? [], static fn ($r) => in_array($r['status'], ['disetujui', 'menunggu'], true)));
    /* Penolakan lama yang sudah disusul kiriman baru tidak perlu ditampilkan. */
    foreach ($hasil['daftar'] as $r) {
        if ($hasil['ditolak'] && (int) $r['id'] > (int) $hasil['ditolak']['id']) {
            $hasil['ditolak'] = null;
        }
    }
    return $hasil;
}

/**
 * Talent mengirim rekaman baru untuk ditinjau.
 *
 * @return array{ok:bool, pesan:?string, id?:int}
 */
function cs_kirim(PDO $pdo, int $talentId, array $f, int $durasi): array
{
    if (!cs_siap($pdo)) {
        return ['ok' => false, 'pesan' => 'Contoh suara sedang tidak tersedia.'];
    }
    if (($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string) ($f['tmp_name'] ?? ''))) {
        return ['ok' => false, 'pesan' => 'Rekaman gagal terkirim. Coba lagi.'];
    }
    if ($durasi < CONTOH_SUARA_MIN_DETIK || $durasi > CONTOH_SUARA_MAKS_DETIK) {
        return ['ok' => false, 'pesan' => 'Panjang rekaman harus ' . CONTOH_SUARA_MIN_DETIK . '-' . CONTOH_SUARA_MAKS_DETIK . ' detik.'];
    }
    $ukuran = (int) ($f['size'] ?? 0);
    if ($ukuran < 2000 || $ukuran > CONTOH_SUARA_MAKS_BYTE) {
        return ['ok' => false, 'pesan' => 'Ukuran rekaman tidak wajar. Rekam ulang ya.'];
    }
    $kepala = (string) file_get_contents((string) $f['tmp_name'], false, null, 0, 12);
    if (substr($kepala, 4, 4) !== 'ftyp') {
        return ['ok' => false, 'pesan' => 'Format rekaman tidak dikenali.'];
    }
    $ada = $pdo->prepare("SELECT COUNT(*) FROM contoh_suara WHERE talent_id = ? AND status IN ('disetujui', 'menunggu')");
    $ada->execute([$talentId]);
    if ((int) $ada->fetchColumn() >= CONTOH_SUARA_MAKS_JUMLAH) {
        return ['ok' => false, 'pesan' => 'Kamu sudah punya ' . CONTOH_SUARA_MAKS_JUMLAH . ' contoh suara. Hapus salah satu dulu sebelum merekam yang baru.'];
    }
    $nama = 't' . $talentId . '_' . bin2hex(random_bytes(12)) . '.m4a';
    $dir = cs_folder();
    if (!is_dir($dir) || !move_uploaded_file((string) $f['tmp_name'], $dir . '/' . $nama)) {
        return ['ok' => false, 'pesan' => 'Rekaman gagal disimpan. Coba lagi.'];
    }
    @chmod($dir . '/' . $nama, 0640);

    $pdo->prepare("INSERT INTO contoh_suara (talent_id, berkas, durasi, ukuran, status, dibuat_pada) VALUES (?, ?, ?, ?, 'menunggu', ?)")
        ->execute([$talentId, $nama, $durasi, $ukuran, cs_kini()]);
    $id = (int) $pdo->lastInsertId();
    cs_kabari_admin($pdo, $talentId, $id);
    return ['ok' => true, 'pesan' => null, 'id' => $id];
}

/**
 * Talent menarik contoh suaranya. Dengan $id: hanya rekaman itu. Tanpa $id
 * (aplikasi lama): semua yang tampil dan menunggu berhenti disajikan.
 */
function cs_tarik(PDO $pdo, int $talentId, int $id = 0): int
{
    if (!cs_siap($pdo)) {
        return 0;
    }
    $st = $pdo->prepare("SELECT id, berkas FROM contoh_suara WHERE talent_id = ? AND status IN ('disetujui', 'menunggu')" . ($id > 0 ? ' AND id = ?' : ''));
    $st->execute($id > 0 ? [$talentId, $id] : [$talentId]);
    $n = 0;
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $pdo->prepare("UPDATE contoh_suara SET status = 'ditarik', berkas = NULL WHERE id = ?")->execute([(int) $r['id']]);
        cs_hapus_berkas($r['berkas']);
        $n++;
    }
    return $n;
}

/**
 * Admin menyetujui atau menolak satu rekaman yang menunggu.
 *
 * @return array{ok:bool, pesan:?string}
 */
function cs_tinjau(PDO $pdo, int $id, string $aksi, string $admin, string $alasan = '', string $catatan = ''): array
{
    if (!cs_siap($pdo)) {
        return ['ok' => false, 'pesan' => 'Contoh suara belum aktif.'];
    }
    $st = $pdo->prepare('SELECT * FROM contoh_suara WHERE id = ?');
    $st->execute([$id]);
    $r = $st->fetch(PDO::FETCH_ASSOC);
    if (!$r || $r['status'] !== 'menunggu') {
        return ['ok' => false, 'pesan' => 'Rekaman ini sudah tidak menunggu peninjauan.'];
    }
    $talentId = (int) $r['talent_id'];
    $kini = cs_kini();
    $admin = mb_substr($admin, 0, 60);
    $catatan = mb_substr(trim(preg_replace('/\s+/u', ' ', $catatan) ?? ''), 0, 255);
    if ($aksi === 'setujui') {
        $up = $pdo->prepare("UPDATE contoh_suara SET status = 'disetujui', ditinjau_pada = ?, ditinjau_oleh = ? WHERE id = ? AND status = 'menunggu'");
        $up->execute([$kini, $admin, $id]);
        if ($up->rowCount() !== 1) {
            return ['ok' => false, 'pesan' => 'Rekaman ini baru saja berubah.'];
        }
        /* Sejak 15 Des 2026 talent boleh punya sampai 3 rekaman, jadi yang
           lama tidak lagi digantikan. Batasnya dijaga saat mengirim. */
        cs_push($pdo, $talentId, 'Contoh suara disetujui', 'Contoh suaramu sudah tampil di profil. Customer bisa mendengarkannya sebelum memesan.');
        return ['ok' => true, 'pesan' => null];
    }
    if ($aksi === 'tolak') {
        if (!isset(CONTOH_SUARA_ALASAN[$alasan])) {
            return ['ok' => false, 'pesan' => 'Pilih alasan penolakan.'];
        }
        if ($alasan === 'lainnya' && $catatan === '') {
            return ['ok' => false, 'pesan' => 'Tulis catatan untuk alasan lainnya.'];
        }
        $up = $pdo->prepare("UPDATE contoh_suara SET status = 'ditolak', alasan = ?, catatan = ?, ditinjau_pada = ?, ditinjau_oleh = ?, berkas = NULL WHERE id = ? AND status = 'menunggu'");
        $up->execute([$alasan, $catatan !== '' ? $catatan : null, $kini, $admin, $id]);
        if ($up->rowCount() !== 1) {
            return ['ok' => false, 'pesan' => 'Rekaman ini baru saja berubah.'];
        }
        cs_hapus_berkas($r['berkas']);
        cs_push($pdo, $talentId, 'Contoh suara belum disetujui', CONTOH_SUARA_ALASAN[$alasan] . '. Rekam ulang dari menu Profil.' . ($catatan !== '' ? ' Catatan admin: ' . $catatan : ''));
        return ['ok' => true, 'pesan' => null];
    }
    return ['ok' => false, 'pesan' => 'Pilih setujui atau tolak.'];
}

/**
 * Contoh suara yang boleh diputar customer untuk talent ini, atau null.
 * Syaratnya sama dengan profil yang tampil: disetujui admin, aktif, tidak
 * diarsip. Profil yang dinonaktifkan otomatis berhenti menyajikannya.
 */
function cs_publik(PDO $pdo, int $talentId, int $id = 0): ?array
{
    foreach (cs_publik_daftar($pdo, $talentId) as $r) {
        if ($id <= 0 || (int) $r['id'] === $id) {
            return $r;
        }
    }
    return null;
}

/** Semua contoh suara yang boleh diputar customer (maks 3), terbaru dulu. */
function cs_publik_daftar(PDO $pdo, int $talentId): array
{
    if (!cs_siap($pdo)) {
        return [];
    }
    $st = $pdo->prepare("SELECT c.* FROM contoh_suara c JOIN talents t ON t.id = c.talent_id
        WHERE c.talent_id = ? AND c.status = 'disetujui' AND c.berkas IS NOT NULL
          AND t.is_approved = 1 AND t.is_active = 1 AND t.arsip_pada IS NULL
        ORDER BY c.id DESC LIMIT " . CONTOH_SUARA_MAKS_JUMLAH);
    $st->execute([$talentId]);
    $hasil = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        if (is_file(cs_folder() . '/' . basename((string) $r['berkas']))) {
            $hasil[] = $r;
        }
    }
    return $hasil;
}

/** Kirim berkas audio lalu selesai. */
function cs_kirim_berkas(array $r): void
{
    $jalur = cs_folder() . '/' . basename((string) $r['berkas']);
    if ((string) $r['berkas'] === '' || !is_file($jalur)) {
        http_response_code(404);
        exit;
    }
    header_remove('Content-Type');
    header('Content-Type: audio/mp4');
    header('Content-Length: ' . filesize($jalur));
    header('Cache-Control: private, max-age=600');
    header('X-Content-Type-Options: nosniff');
    readfile($jalur);
    exit;
}

function cs_jumlah_menunggu(PDO $pdo): int
{
    if (!cs_siap($pdo)) {
        return 0;
    }
    return (int) $pdo->query("SELECT COUNT(*) FROM contoh_suara WHERE status = 'menunggu'")->fetchColumn();
}

function cs_push(PDO $pdo, int $talentId, string $judul, string $isi): void
{
    try {
        require_once __DIR__ . '/push.php';
        push_kirim($pdo, 'talent', $talentId, $judul, $isi, ['jenis' => 'contoh_suara', 'tujuan' => 'profil']);
    } catch (Throwable $e) {
        error_log('[contoh-suara] push: ' . $e->getMessage());
    }
}

function cs_kabari_admin(PDO $pdo, int $talentId, int $id): void
{
    try {
        require_once __DIR__ . '/telegram.php';
        if (!function_exists('tg_aktif') || !tg_aktif($pdo)) {
            return;
        }
        $st = $pdo->prepare('SELECT name FROM talents WHERE id = ?');
        $st->execute([$talentId]);
        $nama = (string) $st->fetchColumn();
        tg_kirim($pdo, "🎙 <b>Contoh suara baru</b> #{$id}\nTalent: <b>" . tg_e($nama) . "</b>\nDengarkan dan tinjau di admin: "
            . rtrim((string) (defined('APP_URL') ? APP_URL : ''), '/') . '/admin/contoh-suara.php');
    } catch (Throwable $e) {
        error_log('[contoh-suara] telegram: ' . $e->getMessage());
    }
}
