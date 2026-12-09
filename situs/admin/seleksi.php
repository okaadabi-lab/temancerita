<?php
/**
 * Pengalih: Seleksi -> Hasil Tes.
 *
 * Sampai 2 Nov 2026 halaman ini berdiri sendiri sebagai menu "Seleksi".
 * Isinya tes Batch 2 (versi 2, 30 soal pilihan ganda), sementara menu
 * "Hasil Tes" berisi tes Angkatan 1 (versi 1, ada esainya). Dua alur yang
 * berbeda, tapi di menu kelihatan dobel dan staf bingung harus buka mana.
 *
 * Sekarang keduanya jadi dua panel di admin/tes-hasil.php. Isi halaman ini
 * pindah utuh ke includes/tes-panel-b2.php. Berkas ini dipertahankan sebagai
 * pengalih supaya tautan lama, bookmark staf, dan email lama tidak mati.
 *
 * Tab dan kata kunci pencarian ikut dibawa, jadi orang yang menyimpan
 * seleksi.php?tab=lolos mendarat tepat di tab yang sama.
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin.php';

require_admin_login();

$bawa = ['tes' => 'b2'];
$tab = (string) ($_GET['tab'] ?? '');
if (in_array($tab, ['menunggu', 'lolos', 'tidak', 'berjalan', 'belum'], true)) {
    $bawa['tab'] = $tab;
}
$cari = trim((string) ($_GET['cari'] ?? ''));
if ($cari !== '') {
    $bawa['cari'] = $cari;
}

/* 301 supaya browser dan mesin pencari ikut memperbarui catatannya. Halaman
   admin memang noindex, tapi 301 juga yang bikin bookmark lama ikut pindah. */
header('Location: tes-hasil.php?' . http_build_query($bawa), true, 301);
exit;
