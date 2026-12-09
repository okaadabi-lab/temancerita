<?php
/**
 * Masuk / daftar dengan Google. Satu alamat untuk dua langkah:
 *
 *   tanpa ?code   -> mulai: simpan state + PKCE di sesi, lempar ke Google.
 *   dengan ?code  -> kembali dari Google: periksa state, tukar code, cocokkan
 *                    akun, buka sesi, lalu ke dashboard atau ke halaman yang
 *                    tadi dituju.
 *
 * Alamat ini (https://temanceritaa.com/masuk-google.php) yang didaftarkan
 * sebagai "Authorized redirect URI" di Google Cloud Console.
 */
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/security.php';
require_once __DIR__ . '/includes/google.php';

$pdo = temancerita_db();

if (!google_aktif($pdo)) {
    flash_set('error', 'Masuk dengan Google belum tersedia. Pakai email dan sandi dulu ya.');
    redirect('masuk.php');
}

/* Halaman lokal tujuan setelah masuk. Aturannya sama dengan masuk.php:
   hanya jalur lokal, tanpa .., tanpa garis miring di depan. */
$aman = static function (string $b): string {
    if ($b === '' || !preg_match('~^[a-zA-Z0-9_\-/.?=&#]+$~', $b) || str_contains($b, '..') || str_starts_with($b, '/') || str_contains($b, '//')) {
        return '';
    }
    return $b;
};

// ── Langkah 2: kembali dari Google ───────────────────────────
if (isset($_GET['code']) || isset($_GET['error'])) {
    if (isset($_GET['error'])) {
        /* Orangnya menekan Batal di halaman Google. Bukan galat. */
        unset($_SESSION['google_oauth']);
        flash_set('error', 'Masuk dengan Google dibatalkan. Kamu tetap bisa masuk pakai email dan sandi.');
        redirect('masuk.php');
    }

    if (ip_throttle_exceeded($pdo, 'masuk_google', 30, 3600)) {
        security_log($pdo, 'google_dibatasi', '', 'lebih dari 30 percobaan per jam');
        flash_set('error', 'Terlalu banyak percobaan masuk dari jaringan ini. Coba lagi sebentar lagi.');
        redirect('masuk.php');
    }
    ip_throttle_hit($pdo, 'masuk_google');

    $state = google_ambil_state((string) ($_GET['state'] ?? ''));
    if (!$state['ok']) {
        flash_set('error', (string) $state['error']);
        redirect('masuk.php');
    }

    $tukar = google_tukar_profil($pdo, (string) $_GET['code'], $state['verifier']);
    if (!$tukar['ok']) {
        flash_set('error', (string) $tukar['error']);
        redirect('masuk.php');
    }

    $hasil = google_cocokkan_akun($pdo, $tukar['profil']);
    if (!$hasil['ok']) {
        security_log($pdo, 'google_ditolak', $tukar['profil']['email'], (string) $hasil['error']);
        flash_set('error', (string) $hasil['error']);
        redirect('masuk.php');
    }

    google_buka_sesi($hasil);
    security_log($pdo, 'masuk_google', $tukar['profil']['email'], $hasil['cara']);

    $balik = $aman($state['balik']);
    if ($hasil['perlu_hp']) {
        flash_set('success', $hasil['baru']
            ? 'Akunmu sudah jadi. Satu langkah lagi: isi nomor WhatsApp supaya admin bisa menghubungimu soal pesanan.'
            : 'Kamu sudah masuk. Isi nomor WhatsApp dulu ya, supaya admin bisa menghubungimu soal pesanan.');
        redirect('lengkapi-akun.php' . ($balik !== '' ? '?balik=' . rawurlencode($balik) : ''));
    }

    $peran = peran_sesi();
    redirect($balik !== '' ? $balik : masuk_tujuan($peran));
}

// ── Langkah 1: mulai ─────────────────────────────────────────
$balik = $aman((string) ($_GET['balik'] ?? ''));
header('Cache-Control: no-store');
redirect(google_mulai($pdo, $balik));
