<?php
/**
 * Galeri foto talent (15 Des 2026, keputusan oka: maksimal 5 foto).
 *
 * Foto utama tetap di talents.photo_path (dipakai kartu, admin, notifikasi).
 * Foto tambahan di tabel talent_foto. Totalnya, utama ikut dihitung,
 * paling banyak GALERI_MAKS. Seperti foto utama, foto tambahan langsung
 * tampil; admin bisa menghapusnya dari halaman talent di admin.
 */

require_once __DIR__ . '/functions.php';

const GALERI_MAKS = 5;

function galeri_siap(PDO $pdo): bool
{
    static $siap = null;
    if ($siap !== null) { return $siap; }
    try {
        $pdo->query('SELECT id FROM talent_foto LIMIT 0');
        return $siap = true;
    } catch (Throwable $e) {
    }
    try {
        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
            $pdo->exec("CREATE TABLE IF NOT EXISTS talent_foto (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                talent_id INT UNSIGNED NOT NULL,
                jalur VARCHAR(255) NOT NULL,
                urutan SMALLINT UNSIGNED NOT NULL DEFAULT 0,
                dibuat_pada DATETIME NOT NULL,
                KEY idx_talent_foto (talent_id, urutan)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        } else {
            $pdo->exec('CREATE TABLE IF NOT EXISTS talent_foto (id INTEGER PRIMARY KEY AUTOINCREMENT, talent_id INTEGER NOT NULL,
                jalur TEXT NOT NULL, urutan INTEGER NOT NULL DEFAULT 0, dibuat_pada TEXT NOT NULL)');
        }
        return $siap = true;
    } catch (Throwable $e) {
        error_log('[galeri] tabel gagal: ' . $e->getMessage());
        return $siap = false;
    }
}

/** Foto tambahan (tanpa foto utama), urut. @return list<array{id:int, jalur:string}> */
function galeri_tambahan(PDO $pdo, int $talentId): array
{
    if (!galeri_siap($pdo)) {
        return [];
    }
    $st = $pdo->prepare('SELECT id, jalur FROM talent_foto WHERE talent_id = ? ORDER BY urutan ASC, id ASC LIMIT ' . GALERI_MAKS);
    $st->execute([$talentId]);
    return array_map(static fn ($r) => ['id' => (int) $r['id'], 'jalur' => (string) $r['jalur']], $st->fetchAll(PDO::FETCH_ASSOC));
}

/** Semua jalur foto untuk ditampilkan: utama dulu, lalu tambahan. Maks 5. */
function galeri_semua(PDO $pdo, array $talent): array
{
    $semua = [];
    if (!empty($talent['photo_path'])) {
        $semua[] = (string) $talent['photo_path'];
    }
    foreach (galeri_tambahan($pdo, (int) $talent['id']) as $f) {
        $semua[] = $f['jalur'];
    }
    return array_slice($semua, 0, GALERI_MAKS);
}

/** Masih boleh menambah berapa foto lagi. */
function galeri_sisa(PDO $pdo, array $talent): int
{
    return max(0, GALERI_MAKS - count(galeri_semua($pdo, $talent)));
}

/**
 * Tambah foto dari $_FILES[$field]. Kalau talent belum punya foto utama,
 * foto ini langsung jadi foto utama.
 *
 * @return array{ok:bool, error:?string}
 */
function galeri_tambah(PDO $pdo, array $talent, string $field): array
{
    if (!galeri_siap($pdo)) {
        return ['ok' => false, 'error' => 'Galeri foto sedang tidak tersedia.'];
    }
    if (empty($_FILES[$field]) || ($_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['ok' => false, 'error' => 'Pilih foto dulu.'];
    }
    if (galeri_sisa($pdo, $talent) <= 0) {
        return ['ok' => false, 'error' => 'Maksimal ' . GALERI_MAKS . ' foto. Hapus salah satu dulu.'];
    }
    $u = handle_photo_upload($field);
    if (!$u['ok'] || !$u['path']) {
        return ['ok' => false, 'error' => $u['error'] ?: 'Foto gagal diunggah.'];
    }
    $talentId = (int) $talent['id'];
    if (empty($talent['photo_path'])) {
        $pdo->prepare('UPDATE talents SET photo_path = ? WHERE id = ?')->execute([$u['path'], $talentId]);
        return ['ok' => true, 'error' => null];
    }
    $urut = $pdo->prepare('SELECT COALESCE(MAX(urutan), 0) + 1 FROM talent_foto WHERE talent_id = ?');
    $urut->execute([$talentId]);
    $pdo->prepare('INSERT INTO talent_foto (talent_id, jalur, urutan, dibuat_pada) VALUES (?, ?, ?, ?)')
        ->execute([$talentId, $u['path'], (int) $urut->fetchColumn(), date('Y-m-d H:i:s')]);
    return ['ok' => true, 'error' => null];
}

function galeri_hapus_berkas(string $jalur): void
{
    $f = rtrim(UPLOAD_DIR, '/') . '/' . basename($jalur);
    if ($jalur !== '' && is_file($f)) {
        @unlink($f);
    }
}

/** Hapus satu foto tambahan milik talent ini. */
function galeri_hapus(PDO $pdo, int $talentId, int $fotoId): bool
{
    if (!galeri_siap($pdo)) {
        return false;
    }
    $st = $pdo->prepare('SELECT jalur FROM talent_foto WHERE id = ? AND talent_id = ?');
    $st->execute([$fotoId, $talentId]);
    $jalur = $st->fetchColumn();
    if ($jalur === false) {
        return false;
    }
    $pdo->prepare('DELETE FROM talent_foto WHERE id = ? AND talent_id = ?')->execute([$fotoId, $talentId]);
    galeri_hapus_berkas((string) $jalur);
    return true;
}

/** Jadikan foto tambahan sebagai foto utama; foto utama lama pindah ke galeri. */
function galeri_jadikan_utama(PDO $pdo, array $talent, int $fotoId): bool
{
    if (!galeri_siap($pdo)) {
        return false;
    }
    $talentId = (int) $talent['id'];
    $st = $pdo->prepare('SELECT jalur FROM talent_foto WHERE id = ? AND talent_id = ?');
    $st->execute([$fotoId, $talentId]);
    $jalur = $st->fetchColumn();
    if ($jalur === false) {
        return false;
    }
    $lama = (string) ($talent['photo_path'] ?? '');
    $pdo->prepare('UPDATE talents SET photo_path = ? WHERE id = ?')->execute([(string) $jalur, $talentId]);
    if ($lama !== '') {
        $pdo->prepare('UPDATE talent_foto SET jalur = ? WHERE id = ?')->execute([$lama, $fotoId]);
    } else {
        $pdo->prepare('DELETE FROM talent_foto WHERE id = ?')->execute([$fotoId]);
    }
    return true;
}
