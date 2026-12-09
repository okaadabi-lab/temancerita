<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/xlsx.php';

$pdo = temancerita_db();
require_admin_login();

$rows = $pdo->query('SELECT * FROM talents ORDER BY created_at ASC, id ASC')->fetchAll();

$judul = [
    'No', 'Status Seleksi', 'Catatan Seleksi', 'Nama Lengkap', 'Umur', 'Gender', 'Kota',
    'Email', 'WhatsApp', 'Minat', 'Hobi', 'Rate Online / Jam', 'Layanan Dilamar',
    'Rental Offline Diminta', 'Rental Offline Diverifikasi', 'Rate Offline / Jam',
    'Disetujui', 'Akun Aktif', 'Email Terverifikasi', 'Tanggal Daftar', 'Bio',
];
$lebar = [5, 26, 30, 24, 6, 10, 16, 30, 16, 14, 30, 16, 24, 14, 16, 16, 11, 11, 13, 18, 50];

$gayaStatus = ['baru' => 3, 'dihubungi' => 4, 'interview' => 5];
$labelStatus = [
    'baru'      => 'Belum dihubungi',
    'dihubungi' => 'Sudah dichat, belum respon',
    'interview' => 'Sudah diinterview',
];

$data = [];
$data[] = array_map(function ($h) { return ['v' => $h, 's' => 1]; }, $judul);

$no = 0;
foreach ($rows as $t) {
    $no++;
    $st = $t['screening_status'] ?? 'baru';
    if (!isset($labelStatus[$st])) { $st = 'baru'; }

    $data[] = [
        ['v' => $no, 's' => 2, 'n' => true],
        ['v' => $labelStatus[$st], 's' => $gayaStatus[$st]],
        ['v' => $t['screening_note'] ?? '', 's' => 2],
        ['v' => $t['name'], 's' => 2],
        ['v' => $t['age'], 's' => 2, 'n' => true],
        ['v' => $t['gender'] === 'P' ? 'Perempuan' : 'Laki-laki', 's' => 2],
        ['v' => $t['city'], 's' => 2],
        ['v' => $t['email'], 's' => 2],
        ['v' => $t['phone'], 's' => 2],
        ['v' => MINAT_LABELS[$t['minat']] ?? $t['minat'], 's' => 2],
        ['v' => $t['hobbies'], 's' => 2],
        ['v' => $t['rate_per_hour'], 's' => 6, 'n' => true],
        ['v' => ($t['applied_service'] ?? 'online') === 'both' ? 'Ngobrol, Sleep Call & Rental Offline' : 'Ngobrol & Sleep Call', 's' => 2],
        ['v' => (int) ($t['offline_available'] ?? 0) === 1 ? 'Ya' : 'Tidak', 's' => 2],
        ['v' => ['Belum', 'Ya', 'Dicabut'][(int) ($t['offline_verified'] ?? 0)] ?? 'Belum', 's' => 2],
        ['v' => (int) ($t['offline_rate_per_hour'] ?? 0), 's' => 6, 'n' => true],
        ['v' => (int) $t['is_approved'] === 1 ? 'Ya' : 'Belum', 's' => 2],
        ['v' => (int) $t['is_active'] === 1 ? 'Ya' : 'Tidak', 's' => 2],
        ['v' => (int) ($t['is_verified'] ?? 0) === 1 ? 'Ya' : 'Belum', 's' => 2],
        ['v' => date('d/m/Y H:i', strtotime($t['created_at'])), 's' => 2],
        ['v' => $t['bio'], 's' => 2],
    ];
}

$namaFile = 'Data-Talent-TemanCerita-' . date('Y-m-d-Hi') . '.xlsx';
$tmp = sys_get_temp_dir() . '/tc-' . bin2hex(random_bytes(6)) . '.xlsx';

try {
    xl_write($tmp, 'Data Talent', $data, $lebar);
} catch (Throwable $e) {
    flash_set('error', 'Gagal membuat file Excel: ' . $e->getMessage());
    redirect('index.php');
}

header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="' . $namaFile . '"');
header('Content-Length: ' . filesize($tmp));
header('Cache-Control: no-store');
readfile($tmp);
unlink($tmp);
