<?php
/**
 * Satu set ikon garis untuk seluruh situs.
 *
 * Dipakai menggantikan emoji supaya tampilannya sama di semua perangkat.
 * Emoji digambar oleh sistem operasi, jadi bentuk dan warnanya berbeda-beda
 * antara Android, iOS, Windows, dan Mac. Ikon ini digambar sendiri, mewarisi
 * warna teks induknya, dan tetap tajam di ukuran berapa pun.
 */

/** Jalur gambar tiap ikon. Semua digambar di kanvas 24x24. */
function ikon_jalur(string $nama): ?string
{
    static $daftar = [
        'perisai'       => '<path d="M12 3.2 5 6v5.3c0 4.2 2.9 7.7 7 8.9 4.1-1.2 7-4.7 7-8.9V6l-7-2.8Z"/>',
        'perisai-kunci' => '<path d="M12 3.2 5 6v5.3c0 4.2 2.9 7.7 7 8.9 4.1-1.2 7-4.7 7-8.9V6l-7-2.8Z"/><rect x="9.4" y="10.8" width="5.2" height="4" rx="1"/><path d="M10.7 10.8v-1a1.3 1.3 0 0 1 2.6 0v1"/>',
        'centang'       => '<circle cx="12" cy="12" r="8.2"/><path d="m8.4 12.3 2.5 2.4 4.7-4.9"/>',
        'tarif'         => '<path d="M12.7 3.4H19a1.6 1.6 0 0 1 1.6 1.6v6.3l-9.3 9.4a1.6 1.6 0 0 1-2.3 0l-5.7-5.7a1.6 1.6 0 0 1 0-2.3l9.4-9.3Z"/><circle cx="16.4" cy="7.6" r="1.2"/>',
        'bulan'         => '<path d="M20.2 14.4A8.3 8.3 0 0 1 9.6 3.8a8.3 8.3 0 1 0 10.6 10.6Z"/>',
        'chat'          => '<path d="M20.5 11.8c0 3.9-3.8 7.1-8.5 7.1-.9 0-1.8-.12-2.7-.35L4.2 20.2l1.4-3.4a6.7 6.7 0 0 1-2.1-5c0-3.9 3.8-7.1 8.5-7.1s8.5 3.2 8.5 7.1Z"/>',
        'orang'         => '<circle cx="12" cy="8.2" r="3.4"/><path d="M4.8 19.6a7.2 7.2 0 0 1 14.4 0"/>',
        'dua-orang'     => '<circle cx="9" cy="8.4" r="3"/><path d="M3.6 19.4a5.6 5.6 0 0 1 10.8 0"/><path d="M15.8 6a3 3 0 0 1 0 5.6"/><path d="M17 14.4a5.6 5.6 0 0 1 3.4 5"/>',
        'ponsel'        => '<rect x="6.8" y="2.8" width="10.4" height="18.4" rx="2.4"/><path d="M10.6 5.6h2.8"/><path d="M12 18.1h.01"/>',
        'jam'           => '<circle cx="12" cy="12" r="8.2"/><path d="M12 7.4V12l3 1.8"/>',
        'pin'           => '<path d="M12 21s6.4-5.5 6.4-10.3a6.4 6.4 0 1 0-12.8 0C5.6 15.5 12 21 12 21Z"/><circle cx="12" cy="10.6" r="2.3"/>',
        'dompet'        => '<path d="M3.6 7.6A2.4 2.4 0 0 1 6 5.2h11.4a1.6 1.6 0 0 1 1.6 1.6v1.2"/><rect x="3.6" y="7.6" width="16.8" height="11.2" rx="2.4"/><path d="M16.3 12.6h1.7"/>',
        'perempuan'     => '<circle cx="12" cy="9" r="4.4"/><path d="M12 13.4V21"/><path d="M9.2 18h5.6"/>',
        'laki'          => '<circle cx="10.2" cy="13.8" r="4.6"/><path d="m13.6 10.4 5.8-5.8"/><path d="M15.2 4.6h4.2v4.2"/>',
    ];

    return $daftar[$nama] ?? null;
}


/**
 * Menambahkan penanda versi ke alamat aset statis.
 *
 * CDN Hostinger menyimpan berkas statis sampai tujuh hari (cache-control:
 * public, max-age=604800). Tanpa penanda ini, logo atau ikon yang baru diganti
 * tidak sampai ke pengunjung yang pernah membuka situs sebelumnya, dan kita
 * tidak punya cara memaksa CDN melepasnya lebih cepat.
 *
 * Penandanya adalah waktu ubah berkas itu sendiri, bukan satu angka bersama,
 * supaya mengganti satu berkas tidak ikut membatalkan simpanan berkas lain.
 */
function aset_ver(string $relatif): string
{
    $bersih = '/' . ltrim($relatif, '/');
    $fisik  = __DIR__ . '/..' . $bersih;
    $waktu  = @filemtime($fisik);
    return $waktu === false ? $bersih : $bersih . '?v=' . $waktu;
}

/**
 * Satu ikon sebagai SVG inline.
 *
 * Selalu aria-hidden: ikon di situs ini menemani teks yang sudah menjelaskan
 * maksudnya, jadi kalau ikut dibaca screen reader isinya malah dobel.
 */
function ikon(string $nama, string $kelas = 'tc-ikon'): string
{
    $jalur = ikon_jalur($nama);
    if ($jalur === null) { return ''; }

    return '<svg class="' . htmlspecialchars($kelas, ENT_QUOTES, 'UTF-8') . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $jalur . '</svg>';
}

/** Deretan lima bintang penilaian. */
function ikon_bintang(float $nilai = 5.0, string $kelas = 'tc-bintang'): string
{
    $nilai = max(0, min(5, $nilai));
    $penuh = (int) round($nilai);
    $label = 'Penilaian ' . number_format($nilai, 1, ',', '.') . ' dari 5';
    $keluar = '<span class="' . htmlspecialchars($kelas, ENT_QUOTES, 'UTF-8') . '" role="img" aria-label="' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '">';
    for ($i = 1; $i <= 5; $i++) {
        $isi = $i <= $penuh ? 'currentColor' : 'none';
        $keluar .= '<svg viewBox="0 0 24 24" fill="' . $isi . '" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="m12 3.6 2.6 5.3 5.8.85-4.2 4.1 1 5.75L12 16.9l-5.2 2.7 1-5.75-4.2-4.1 5.8-.85L12 3.6Z"/></svg>';
    }

    return $keluar . '</span>';
}

/**
 * Ikon lewat <use> yang menunjuk satu simbol bersama.
 *
 * Dipakai di bagian yang mengulang ikon yang sama ratusan kali, misalnya
 * kartu talent di beranda, supaya jalur SVG-nya cukup ditulis sekali oleh
 * ikon_sprite() dan tidak digambar ulang di tiap kartu. Tampilannya sama
 * persis dengan ikon(): ukuran, warna, dan ketebalan garis diwarisi dari
 * simbolnya dan dari warna teks induknya.
 */
function ikon_pakai(string $nama, string $kelas = 'tc-ikon'): string
{
    if (ikon_jalur($nama) === null) { return ''; }
    $id = 'ikon-' . preg_replace('/[^a-z0-9-]/', '', $nama);
    return '<svg class="' . htmlspecialchars($kelas, ENT_QUOTES, 'UTF-8') . '" aria-hidden="true" focusable="false">'
        . '<use href="#' . $id . '" xlink:href="#' . $id . '"></use></svg>';
}

/** Definisi simbol untuk ikon_pakai(). Dicetak sekali di halaman yang memakainya. */
function ikon_sprite(array $daftar): string
{
    $isi = '';
    foreach (array_unique($daftar) as $nama) {
        $jalur = ikon_jalur((string) $nama);
        if ($jalur === null) { continue; }
        $isi .= '<symbol id="ikon-' . preg_replace('/[^a-z0-9-]/', '', (string) $nama) . '" viewBox="0 0 24 24" fill="none" stroke="currentColor"'
            . ' stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">' . $jalur . '</symbol>';
    }
    return $isi === '' ? '' : '<svg class="ikon-sprite" width="0" height="0" style="position:absolute;width:0;height:0;overflow:hidden" aria-hidden="true" focusable="false">' . $isi . '</svg>';
}
