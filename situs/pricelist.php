<?php
/**
 * Halaman Price List dihapus atas permintaan pemilik.
 *
 * Alasannya bukan soal tampilan: tarif di TemanCerita ditentukan masing-masing
 * talent dan tertulis di kartu profilnya, jadi satu halaman harga terpusat
 * justru menyesatkan. Calon customer melihat angka yang belum tentu cocok
 * dengan talent yang dia pilih.
 *
 * Berkasnya tidak dihapus melainkan dijadikan pengalihan permanen, karena
 * alamat ini sudah terlanjur diindeks Google dan pernah dibagikan. Dihapus
 * begitu saja artinya orang yang mengikuti tautan lama mendarat di halaman
 * kosong, dan nilai SEO yang sudah menempel di alamat ini hilang percuma.
 * Dengan 301, keduanya ikut pindah ke daftar talent tempat harga sebenarnya.
 */
require_once __DIR__ . '/includes/config.php';

header('Location: ' . rtrim(APP_URL, '/') . '/#talents', true, 301);
exit;
