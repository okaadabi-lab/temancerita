<?php
/**
 * Versi Google Play (14 Des 2026). Aplikasi yang diunggah ke Play Store
 * mengirim header X-TC-Toko: play. Layanan yang berisiko dianggap layanan
 * pendamping atau menipu pihak ketiga oleh Google (Pacar Virtual, Test
 * Kesetiaan, dan Rental Pacar / ketemu langsung)
 * tidak ditampilkan dan tidak bisa dipesan dari versi itu. Website dan APK
 * yang dipasang langsung tidak berubah.
 */
const API_LAYANAN_TANPA_PLAY = ['pacar_virtual', 'test_kesetiaan'];

function api_toko_play(): bool
{
    return strtolower(trim((string) ($_SERVER['HTTP_X_TC_TOKO'] ?? ''))) === 'play';
}

/** Buang layanan yang disembunyikan di versi Play dari daftar kode layanan. */
function api_saring_layanan(array $kode): array
{
    if (!api_toko_play()) {
        return $kode;
    }
    return array_values(array_filter($kode, static fn ($k) => !in_array((string) $k, API_LAYANAN_TANPA_PLAY, true)));
}

/**
 * Simpan pilihan layanan dari versi Play tanpa menghapus layanan tersembunyi
 * yang sudah diaktifkan talent lewat website.
 */
function api_gabung_layanan_tersembunyi(array $kodeBaru, array $kodeLama): array
{
    if (!api_toko_play()) {
        return $kodeBaru;
    }
    $simpan = array_values(array_filter($kodeLama, static fn ($k) => in_array((string) $k, API_LAYANAN_TANPA_PLAY, true)));
    return array_values(array_unique(array_merge(api_saring_layanan($kodeBaru), $simpan)));
}

/**
 * Versi Play tanpa pembayaran di dalam aplikasi (15 Des 2026, keputusan oka).
 * Selama true: isi saldo dan QRIS tidak tersedia dari aplikasi versi Play;
 * pesanan hanya bisa dibayar dengan saldo yang sudah ada. Pesan ke pengguna
 * netral, tanpa tautan ke cara bayar lain. Website dan APK langsung tidak
 * terpengaruh. Untuk membuka lagi: ubah fungsi ini (oka yang memutuskan).
 */
function api_play_tanpa_bayar(): bool
{
    return api_toko_play();
}

