<?php
/**
 * Sakelar antar panel di halaman Hasil Tes.
 *
 * Dibuat 3 Nov 2026 waktu menu Seleksi dan Hasil Tes digabung. Dua alur yang
 * dulu jadi dua menu sekarang jadi dua panel di satu halaman:
 *
 *   b2  Batch 2    tes versi 2, 30 soal pilihan ganda, dinilai otomatis.
 *                  HRD tinggal memutuskan Lolos atau Tidak lolos.
 *   a1  Angkatan 1 tes versi 1, bagian A dan B otomatis tapi empat esainya
 *                  dinilai tangan. Di sini juga unduh CSV dan umumkan massal.
 *
 * Bentuknya sengaja sama persis dengan sakelar angkatan yang sudah ada di
 * halaman ini (angkatan_pilihan_html), supaya orang yang sudah terbiasa tidak
 * perlu belajar pola baru.
 */

if (!function_exists('tes_sakelar_html')) {
    /**
     * @param string $aktif     'b2' atau 'a1'
     * @param int    $jumlahB2  menunggu keputusan di Batch 2
     * @param int    $jumlahA1  menunggu penilaian esai di Angkatan 1
     */
    function tes_sakelar_html(string $aktif, int $jumlahB2, int $jumlahA1): string
    {
        $panel = [
            'b2' => [
                'judul' => 'Batch 2',
                'ket'   => 'Tes 30 soal pilihan ganda &middot; keputusan Lolos atau Tidak lolos',
                'label' => 'menunggu keputusan',
                'n'     => $jumlahB2,
                'url'   => 'tes-hasil.php?tes=b2',
            ],
            'a1' => [
                'judul' => 'Angkatan 1',
                'ket'   => 'Tes lama dengan esai &middot; penilaian esai, unduh CSV, umumkan massal',
                'label' => 'menunggu penilaian',
                'n'     => $jumlahA1,
                'url'   => 'tes-hasil.php?tes=a1',
            ],
        ];

        $html = '<div class="tes-sakelar">';
        foreach ($panel as $kode => $p) {
            $ini  = $kode === $aktif;
            $html .= '<a class="ts-kartu' . ($ini ? ' ts-aktif' : '') . '"'
                . ' href="' . htmlspecialchars($p['url'], ENT_QUOTES, 'UTF-8') . '"'
                . ($ini ? ' aria-current="page"' : '') . '>'
                . '<span class="ts-judul">' . htmlspecialchars($p['judul'], ENT_QUOTES, 'UTF-8');
            if ($p['n'] > 0) {
                $html .= ' <b>' . $p['n'] . '</b>';
            }
            $html .= '</span>'
                . '<span class="ts-ket">' . $p['ket'] . '</span>'
                . ($p['n'] > 0
                    ? '<span class="ts-tunggu">' . $p['n'] . ' ' . $p['label'] . '</span>'
                    : '<span class="ts-beres">tidak ada antrean</span>')
                . '</a>';
        }
        return $html . '</div>';
    }
}

if (!function_exists('tes_sakelar_css')) {
    /** CSS-nya ikut di sini supaya kedua panel tidak perlu menyalin aturan yang sama. */
    function tes_sakelar_css(): string
    {
        return <<<'CSS'
<style>
.tes-sakelar{display:grid;gap:12px;grid-template-columns:1fr;margin:0 0 20px;}
@media(min-width:720px){.tes-sakelar{grid-template-columns:1fr 1fr;}}
.ts-kartu{display:block;text-decoration:none;background:#fff;border:1.5px solid #E5E9F5;border-radius:14px;padding:16px 18px;transition:border-color .15s,box-shadow .15s;}
.ts-kartu:hover{border-color:#C3D0EA;}
.ts-kartu.ts-aktif{border-color:#3F70C9;box-shadow:0 0 0 3px rgba(63,112,201,.14);}
.ts-judul{display:block;font-size:17px;font-weight:700;color:#15224A;line-height:1.3;}
.ts-judul b{display:inline-block;background:#3F70C9;color:#fff;border-radius:999px;padding:1px 9px;font-size:12.5px;font-weight:700;margin-left:4px;vertical-align:1px;}
.ts-ket{display:block;font-size:12.5px;color:#5B6B8C;margin-top:4px;line-height:1.55;}
.ts-tunggu{display:inline-block;margin-top:9px;background:#FFF1D6;color:#7A5A00;border-radius:999px;padding:3px 11px;font-size:11.5px;font-weight:700;}
.ts-beres{display:inline-block;margin-top:9px;background:#EEF2FB;color:#5B6B8C;border-radius:999px;padding:3px 11px;font-size:11.5px;font-weight:700;}
</style>
CSS;
    }
}
