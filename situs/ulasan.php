<?php
/**
 * GET /ulasan.php?id=<talent>&hal=<halaman>
 * Daftar ulasan publik satu talent untuk jendela foto di beranda.
 * Hanya membaca. Talent yang tidak tampil di situs dijawab 404.
 */
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/ulasan.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    http_response_code(405);
    header('Allow: GET');
    echo ulasan_json(['ok' => false, 'pesan' => 'Metode tidak didukung.']);
    exit;
}

$id  = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$hal = filter_input(INPUT_GET, 'hal', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 1000]]);
if (!$id) {
    http_response_code(400);
    echo ulasan_json(['ok' => false, 'pesan' => 'Talent tidak valid.']);
    exit;
}

try {
    $data = ulasan_publik(temancerita_db(), (int) $id, $hal ? (int) $hal : 1);
} catch (Throwable $e) {
    error_log('ulasan.php: ' . $e->getMessage());
    http_response_code(500);
    echo ulasan_json(['ok' => false, 'pesan' => 'Ulasan belum bisa dimuat.']);
    exit;
}

if ($data === null) {
    http_response_code(404);
    echo ulasan_json(['ok' => false, 'pesan' => 'Talent tidak ditemukan.']);
    exit;
}

header('Cache-Control: public, max-age=60');
echo ulasan_json($data);
