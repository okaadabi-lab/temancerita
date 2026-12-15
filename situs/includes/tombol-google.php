<?php
/**
 * Tombol "Lanjutkan dengan Google" untuk halaman masuk dan daftar.
 *
 * Pemakaian: $googleBalik = 'halaman.php'; require __DIR__ . '/includes/tombol-google.php';
 * Tidak menampilkan apa pun kalau fitur Google belum dinyalakan di admin,
 * jadi aman dipasang sebelum Client ID-nya ada.
 *
 * Tombolnya putih dengan logo "G" empat warna sesuai panduan branding
 * Sign in with Google. Logonya SVG di dalam halaman, jadi tidak ada berkas
 * gambar tambahan yang perlu dimuat.
 */
require_once __DIR__ . '/google.php';

if (!google_aktif($pdo)) {
    return;
}
/* Google menolak login dari dalam WebView, jadi di aplikasi Android tombolnya
   tidak ditampilkan. Masuk dengan email dan sandi tetap jalan (8 Des 2026). */
if (function_exists('tc_aplikasi') && tc_aplikasi()) {
    return;
}
$googleBalik = (string) ($googleBalik ?? '');
$googleLabel = (string) ($googleLabel ?? 'Lanjutkan dengan Google');
?>
<style>
/* Kartu formulir masuk dan daftar berlatar putih, jadi teks pendampingnya
   abu kebiruan #5B6B8C (5,4:1 di atas putih), sama dengan .form-sub. */
.g-tombol{display:flex;align-items:center;justify-content:center;gap:10px;width:100%;box-sizing:border-box;background:#fff;color:#1F2A44;border:1px solid #DADCE0;border-radius:999px;padding:13px 18px;font-family:inherit;font-size:15px;font-weight:700;text-decoration:none;transition:background .15s ease,box-shadow .15s ease}
.g-tombol:hover{background:#F3F6FD;box-shadow:0 2px 10px rgba(15,45,138,.18)}
.g-tombol:focus-visible{outline:3px solid #8FB6FF;outline-offset:2px}
.g-ikon{display:inline-flex;align-items:center;justify-content:center;width:20px;height:20px;flex:0 0 20px;line-height:0}.g-ikon svg{display:block;width:20px;height:20px}
.g-atau{display:flex;align-items:center;gap:12px;margin:18px 0;color:#5B6B8C;font-size:12.5px}
.g-atau::before,.g-atau::after{content:"";flex:1;height:1px;background:#E1E7F3}
.g-catatan{margin:10px 0 0;font-size:12px;color:#5B6B8C;text-align:center;line-height:1.55}
</style>
<a class="g-tombol" href="masuk-google.php<?= $googleBalik !== '' ? '?balik=' . rawurlencode($googleBalik) : '' ?>" rel="nofollow">
    <span class="g-ikon" aria-hidden="true"><svg viewBox="0 0 48 48" width="20" height="20"><path fill="#EA4335" d="M24 9.5c3.54 0 6.71 1.22 9.21 3.6l6.85-6.85C35.9 2.38 30.47 0 24 0 14.62 0 6.51 5.38 2.56 13.22l7.98 6.19C12.43 13.72 17.74 9.5 24 9.5z"/><path fill="#4285F4" d="M46.98 24.55c0-1.57-.15-3.09-.38-4.55H24v9.02h12.94c-.58 2.96-2.26 5.48-4.78 7.18l7.73 6c4.51-4.18 7.09-10.36 7.09-17.65z"/><path fill="#FBBC05" d="M10.53 28.59c-.48-1.45-.76-2.99-.76-4.59s.27-3.14.76-4.59l-7.98-6.19C.92 16.46 0 20.12 0 24c0 3.88.92 7.54 2.56 10.78l7.97-6.19z"/><path fill="#34A853" d="M24 48c6.48 0 11.93-2.13 15.89-5.81l-7.73-6c-2.15 1.45-4.92 2.3-8.16 2.3-6.26 0-11.57-4.22-13.47-9.91l-7.98 6.19C6.51 42.62 14.62 48 24 48z"/></svg></span><?= e($googleLabel) ?>
</a>
<p class="g-catatan">Tanpa sandi baru. Kami hanya membaca nama dan email dari akun Google-mu. Kalau akunmu baru dibuat lewat Google, kamu menyatakan berusia 18 tahun ke atas dan setuju dengan <a href="syarat-ketentuan.php">Syarat &amp; Ketentuan</a> serta <a href="kebijakan-privasi.php">Kebijakan Privasi</a>.</p>
<div class="g-atau">atau pakai email</div>
