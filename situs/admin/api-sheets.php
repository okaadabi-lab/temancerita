<?php
/**
 * Jembatan ke Google Sheets.
 * GET  ?key=...            -> semua data talent sebagai JSON (urut pendaftar pertama)
 * POST ?key=... (JSON)     -> simpan perubahan status seleksi dan catatan dari Sheets
 *
 * Kunci disimpan di app_settings (sheets_key). Tanpa kunci yang cocok, ditolak.
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/mailer.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$pdo = temancerita_db();
$kunci = app_setting($pdo, 'sheets_key', '');
if ($kunci === '') {
    $kunci = bin2hex(random_bytes(20));
    app_setting_save($pdo, 'sheets_key', $kunci);
}
$diberi = (string) ($_GET['key'] ?? '');
if (!hash_equals($kunci, $diberi)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Kunci tidak cocok']);
    exit;
}

$labelStatus = [
    'baru'      => 'Belum dihubungi',
    'dihubungi' => 'Sudah dichat, belum respon',
    'interview' => 'Sudah diinterview',
];
$balikStatus = array_flip($labelStatus);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $raw = file_get_contents('php://input');
    $data = json_decode($raw, true);
    if (!is_array($data) || !isset($data['rows']) || !is_array($data['rows'])) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Format tidak dikenali']);
        exit;
    }
    $stmt = $pdo->prepare('UPDATE talents SET screening_status = ?, screening_note = ?, screening_updated = NOW() WHERE id = ?');
    $n = 0;
    foreach ($data['rows'] as $r) {
        $id = (int) ($r['id'] ?? 0);
        if ($id < 1) { continue; }
        $st = trim((string) ($r['status'] ?? ''));
        $kode = $balikStatus[$st] ?? (isset($labelStatus[$st]) ? $st : null);
        if ($kode === null) { continue; }
        $note = mb_substr(trim((string) ($r['catatan'] ?? '')), 0, 500);
        $stmt->execute([$kode, $note, $id]);
        $n += $stmt->rowCount();
    }
    echo json_encode(['ok' => true, 'diperbarui' => $n]);
    exit;
}

$rows = $pdo->query('SELECT * FROM talents ORDER BY created_at ASC, id ASC')->fetchAll();
$out = [];
$no = 0;
foreach ($rows as $t) {
    $no++;
    $st = $t['screening_status'] ?? 'baru';
    if (!isset($labelStatus[$st])) { $st = 'baru'; }
    $out[] = [
        'no'                => $no,
        'id'                => (int) $t['id'],
        'status'            => $labelStatus[$st],
        'catatan'           => (string) ($t['screening_note'] ?? ''),
        'nama'              => $t['name'],
        'umur'              => (int) $t['age'],
        'gender'            => $t['gender'] === 'P' ? 'Perempuan' : 'Laki-laki',
        'kota'              => $t['city'],
        'email'             => $t['email'],
        'whatsapp'          => $t['phone'],
        'minat'             => MINAT_LABELS[$t['minat']] ?? $t['minat'],
        'hobi'              => $t['hobbies'],
        'rate_online'       => (int) $t['rate_per_hour'],
        'layanan'           => ($t['applied_service'] ?? 'online') === 'both' ? 'Ngobrol, Sleep Call & Rental Offline' : 'Ngobrol & Sleep Call',
        'offline_diminta'   => (int) ($t['offline_available'] ?? 0) === 1 ? 'Ya' : 'Tidak',
        'offline_verif'     => ['Belum', 'Ya', 'Dicabut'][(int) ($t['offline_verified'] ?? 0)] ?? 'Belum',
        'rate_offline'      => (int) ($t['offline_rate_per_hour'] ?? 0),
        'disetujui'         => (int) $t['is_approved'] === 1 ? 'Ya' : 'Belum',
        'akun_aktif'        => (int) $t['is_active'] === 1 ? 'Ya' : 'Tidak',
        'email_terverif'    => (int) ($t['is_verified'] ?? 0) === 1 ? 'Ya' : 'Belum',
        'tanggal_daftar'    => date('d/m/Y H:i', strtotime($t['created_at'])),
        'foto'              => !empty($t['photo_path']) ? 'https://temanceritaa.com/' . ltrim($t['photo_path'], '/') : '',
        'bio'               => $t['bio'],
    ];
}
echo json_encode(['ok' => true, 'jumlah' => count($out), 'diambil' => date('Y-m-d H:i:s'), 'rows' => $out], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
