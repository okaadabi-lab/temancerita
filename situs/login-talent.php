<?php
/**
 * Halaman lama khusus talent. Sejak 13 Okt 2026 pintu masuknya cuma satu, di masuk.php.
 * Berkas ini dipertahankan supaya tautan lama, bookmark, dan email yang
 * sudah telanjur beredar tidak berakhir di halaman 404.
 */
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';

$ikut = isset($_GET['balik']) ? '?balik=' . urlencode((string) $_GET['balik']) : '';
redirect('masuk.php' . $ikut);
