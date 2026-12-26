<?php
/**
 * API kecil Ruang Ceri.
 *
 * Publik  : ?aksi=ev&e=kuis_selesai            -> catat kejadian (tanpa data pribadi)
 * Bertoken: ?aksi=statistik&hari=30&token=...  -> pengunjung unik per hari & sumber
 *           ?aksi=curhat&sejak=0&token=...     -> isi kotak curhat (anonim)
 *           ?aksi=tandai&id=12&status=dipakai&token=...
 * Token ada di includes/ceri-rahasia.php (CERI_TOKEN). Dipakai sesi Claude terjadwal
 * untuk scoreboard dan ide konten "curhat anonim dibalas Ceri".
 */
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/ceri.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');

function ceri_api_keluar(array $data, int $kode = 200): void
{
    http_response_code($kode);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$aksi = (string) ($_GET['aksi'] ?? '');

try {
    $pdo = temancerita_db();
} catch (Throwable $e) {
    ceri_api_keluar(['ok' => false, 'galat' => 'db'], 503);
}

if ($aksi === 'ev') {
    $ok = ceri_event($pdo, (string) ($_GET['e'] ?? ($_POST['e'] ?? '')));
    ceri_api_keluar(['ok' => $ok]);
}

$token = (string) ($_SERVER['HTTP_X_CERI_TOKEN'] ?? ($_GET['token'] ?? ''));
if (CERI_TOKEN === '' || !hash_equals(CERI_TOKEN, $token)) {
    ceri_api_keluar(['ok' => false, 'galat' => 'token'], 403);
}

if ($aksi === 'statistik') {
    $hari = max(1, min(120, (int) ($_GET['hari'] ?? 30)));
    $mulai = ceri_sekarang()->modify('-' . ($hari - 1) . ' days')->format('Y-m-d');
    $baris = ceri_db($pdo, function (PDO $pdo) use ($mulai) {
        $st = $pdo->prepare('SELECT tanggal, sumber, halaman, tayang, unik FROM tc_kunjungan_harian WHERE tanggal >= ? ORDER BY tanggal');
        $st->execute([$mulai]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    });
    $harian = []; $halaman = []; $sumberTotal = []; $event = [];
    foreach ($baris as $b) {
        $t = (string) $b['tanggal'];
        if ($b['sumber'] === 'event') {
            $event[$t][substr((string) $b['halaman'], 3)] = (int) $b['tayang'];
            continue;
        }
        $harian[$t] = $harian[$t] ?? ['tanggal' => $t, 'unik' => 0, 'tayang' => 0, 'sumber' => []];
        $harian[$t]['unik'] += (int) $b['unik'];
        $harian[$t]['tayang'] += (int) $b['tayang'];
        $harian[$t]['sumber'][$b['sumber']] = ($harian[$t]['sumber'][$b['sumber']] ?? 0) + (int) $b['unik'];
        $halaman[$b['halaman']] = ($halaman[$b['halaman']] ?? 0) + (int) $b['tayang'];
        $sumberTotal[$b['sumber']] = ($sumberTotal[$b['sumber']] ?? 0) + (int) $b['unik'];
    }
    foreach ($harian as $t => &$h) { $h['event'] = $event[$t] ?? []; arsort($h['sumber']); }
    unset($h);
    arsort($halaman); arsort($sumberTotal);
    $curhatBaru = (int) ceri_db($pdo, function (PDO $pdo) {
        return $pdo->query("SELECT COUNT(*) FROM tc_curhat WHERE status = 'baru'")->fetchColumn();
    });
    /* Order per kanal (26 Des 2026), jumlah saja tanpa data customer. */
    $orderAsal = [];
    try {
        require_once __DIR__ . '/includes/asal.php';
        foreach (asal_rekap($pdo, $mulai) as $r) {
            $orderAsal[$r['asal'] !== '' ? $r['asal'] : 'belum_dicatat'] = ['dibuat' => $r['dibuat'], 'dibayar' => $r['dibayar'], 'baru' => $r['baru']];
        }
    } catch (Throwable $e) {
        $orderAsal = [];
    }
    $u = array_sum(array_column(array_values($harian), 'unik'));
    ceri_api_keluar([
        'ok' => true,
        'zona' => 'Asia/Jakarta',
        'dari' => $mulai,
        'total_unik' => $u,
        'rata_unik_per_hari' => $harian ? round($u / count($harian), 1) : 0,
        'sumber' => $sumberTotal,
        'halaman_teratas' => array_slice($halaman, 0, 20, true),
        'harian' => array_values($harian),
        'curhat_baru' => $curhatBaru,
        'order_asal' => $orderAsal,
    ]);
}

if ($aksi === 'curhat') {
    $sejak = max(0, (int) ($_GET['sejak'] ?? 0));
    $batas = max(1, min(200, (int) ($_GET['batas'] ?? 50)));
    $status = (string) ($_GET['status'] ?? '');
    $rows = ceri_db($pdo, function (PDO $pdo) use ($sejak, $batas, $status) {
        $sql = 'SELECT id, dibuat, isi, suasana, panggilan, izin_konten, status, tanda FROM tc_curhat WHERE id > ?';
        $arg = [$sejak];
        if ($status !== '') { $sql .= ' AND status = ?'; $arg[] = $status; }
        $st = $pdo->prepare($sql . ' ORDER BY id LIMIT ' . $batas);
        $st->execute($arg);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    });
    ceri_api_keluar(['ok' => true, 'jumlah' => count($rows), 'curhat' => $rows]);
}

if ($aksi === 'tandai') {
    $id = (int) ($_GET['id'] ?? 0);
    $status = (string) ($_GET['status'] ?? '');
    if ($id < 1 || !in_array($status, ['baru', 'dibaca', 'dipakai', 'arsip'], true)) {
        ceri_api_keluar(['ok' => false, 'galat' => 'parameter'], 400);
    }
    $n = ceri_db($pdo, function (PDO $pdo) use ($id, $status) {
        $st = $pdo->prepare('UPDATE tc_curhat SET status = ? WHERE id = ?');
        $st->execute([$status, $id]);
        return $st->rowCount();
    });
    ceri_api_keluar(['ok' => true, 'diubah' => $n]);
}

/*
 * Komik: simpan satu episode ke galeri web. Dipanggil sesi Claude terjadwal setelah
 * gambar diunggah ke Zernio. Server mengunduh gambar dari host yang diizinkan, lalu
 * menyimpannya permanen di assets/konten/komik/<id>/NN.jpg dan memperbarui daftar.json.
 * POST JSON: {id, judul, label, tanggal (Y-m-d), teks: [..], urls: [..]}
 */
if ($aksi === 'komik_simpan') {
    $in = json_decode((string) file_get_contents('php://input'), true);
    if (!is_array($in)) { ceri_api_keluar(['ok' => false, 'galat' => 'json'], 400); }
    $id = (string) ($in['id'] ?? '');
    $tanggal = (string) ($in['tanggal'] ?? '');
    $urls = array_values((array) ($in['urls'] ?? []));
    if (!preg_match('/^[a-z0-9][a-z0-9-]{2,70}$/', $id) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal) || count($urls) < 1 || count($urls) > 12) {
        ceri_api_keluar(['ok' => false, 'galat' => 'parameter'], 400);
    }
    $boleh = ['media.zernio.com', 'temanceritaa.com'];
    $dir = __DIR__ . '/assets/konten/komik/' . $id;
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) { ceri_api_keluar(['ok' => false, 'galat' => 'folder'], 500); }
    $simpan = [];
    foreach ($urls as $i => $u) {
        $u = (string) $u;
        $host = strtolower((string) parse_url($u, PHP_URL_HOST));
        if (parse_url($u, PHP_URL_SCHEME) !== 'https' || !in_array($host, $boleh, true)) { ceri_api_keluar(['ok' => false, 'galat' => 'host', 'url' => $u], 400); }
        $ch = curl_init($u);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 25, CURLOPT_MAXFILESIZE => 4000000, CURLOPT_USERAGENT => 'TemanCerita-Komik/1.0']);
        $isi = curl_exec($ch);
        $kode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $info = is_string($isi) && $isi !== '' ? @getimagesizefromstring($isi) : false;
        if ($kode !== 200 || !$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG], true) || strlen((string) $isi) > 4000000) {
            ceri_api_keluar(['ok' => false, 'galat' => 'gambar', 'url' => $u, 'http' => $kode], 400);
        }
        $nama = sprintf('%02d.jpg', $i + 1);
        if ($info[2] === IMAGETYPE_PNG && function_exists('imagecreatefromstring')) {
            $im = imagecreatefromstring($isi); ob_start(); imagejpeg($im, null, 92); $isi = (string) ob_get_clean(); imagedestroy($im);
        }
        file_put_contents($dir . '/' . $nama, $isi, LOCK_EX);
        $simpan[] = rtrim(APP_URL, '/') . '/assets/konten/komik/' . $id . '/' . $nama;
    }
    $fDaftar = __DIR__ . '/assets/konten/komik/daftar.json';
    $daftar = is_file($fDaftar) ? (json_decode((string) file_get_contents($fDaftar), true) ?: []) : [];
    $daftar = array_values(array_filter($daftar, static function ($k) use ($id) { return ($k['id'] ?? '') !== $id; }));
    $daftar[] = [
        'id' => $id,
        'judul' => mb_substr((string) ($in['judul'] ?? 'Komik Ceri'), 0, 90),
        'label' => mb_substr((string) ($in['label'] ?? 'komik ceri'), 0, 40),
        'tanggal' => $tanggal,
        'slides' => count($simpan),
        'teks' => array_map(static function ($t) { return mb_substr((string) $t, 0, 400); }, array_slice((array) ($in['teks'] ?? []), 0, 12)),
    ];
    usort($daftar, static function ($a, $b) { return strcmp((string) $a['tanggal'], (string) $b['tanggal']); });
    file_put_contents($fDaftar, json_encode($daftar, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), LOCK_EX);
    ceri_api_keluar(['ok' => true, 'id' => $id, 'urls' => $simpan, 'jumlah_komik' => count($daftar)]);
}

if ($aksi === 'komik_daftar') {
    ceri_api_keluar(['ok' => true, 'komik' => ceri_komik_daftar(true)]);
}

ceri_api_keluar(['ok' => false, 'galat' => 'aksi'], 400);
