<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';

/* Tanpa penanda apa pun, keluar berarti keluar dari semua peran. Penanda
   as=customer dan as=talent dipertahankan supaya tautan lama tetap bekerja,
   dan supaya orang yang punya dua peran bisa keluar dari satu sisi saja. */
$as = $_GET['as'] ?? '';

if ($as === '') {
    logout_semua();
    flash_set('success', 'Kamu berhasil keluar. Sampai jumpa lagi!');
    redirect('masuk.php');
} elseif ($as === 'talent') {
    logout_talent();
    flash_set('success', 'Kamu berhasil logout. Sampai jumpa lagi!');
    redirect('masuk.php');
} elseif ($as === 'admin') {
    logout_admin();
    redirect('admin/login.php');
} else {
    logout_customer();
    flash_set('success', 'Kamu berhasil logout. Sampai jumpa lagi!');
    redirect('masuk.php');
}
