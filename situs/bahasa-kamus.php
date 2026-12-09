<?php
/**
 * Kamus bahasa Inggris untuk penerjemah di browser (assets/js/bahasa.js).
 * Isinya bagian kamus yang dibutuhkan JavaScript: kalimat pendek, kalimat
 * widget chat, kamus angka, dan pola. Kalimat panjang halaman tidak ikut
 * karena sudah diterjemahkan server.
 *
 * Alamatnya selalu membawa ?v=<versi kamus>, jadi aman disimpan browser
 * setahun penuh. Begitu kamus berubah, versinya ikut berubah.
 */
require_once __DIR__ . '/includes/bahasa.php';

header('Content-Type: application/javascript; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex');
if ((string) ($_GET['v'] ?? '') === bahasa_versi()) {
    header('Cache-Control: public, max-age=31536000, immutable');
} else {
    header('Cache-Control: no-cache');
}
echo 'window.TC_KAMUS=' . json_encode(bahasa_kamus_klien(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) . ";\n";
