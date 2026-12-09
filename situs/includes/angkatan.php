<?php
/**
 * Pembagian angkatan talent.
 *
 * Angkatan 1 adalah semua yang mendaftar sebelum pendaftaran talent dibuka
 * lagi pada 5 Oktober 2026. Batch 2 adalah yang mendaftar sejak tanggal itu.
 * Pembaginya cukup tanggal daftar (created_at), jadi tidak ada data yang
 * perlu diubah, dan setiap pendaftar baru otomatis masuk Batch 2.
 *
 * Halaman admin menampilkan Batch 2 lebih dulu. Angkatan 1 dibuka lewat
 * tombol tersendiri supaya pendaftar baru tidak tenggelam di antara ratusan
 * nama lama.
 */

const ANGKATAN_BATCH2_MULAI = '2026-10-05 00:00:00';
const ANGKATAN_BATCH2_TANGGAL = '5 Okt 2026';
const ANGKATAN_LABEL = ['baru' => 'Batch 2', 'lama' => 'Angkatan 1'];

/** Membaca pilihan angkatan dari URL. Apa pun selain "lama" dianggap Batch 2. */
function angkatan_pilih($nilai): string
{
    return $nilai === 'lama' ? 'lama' : 'baru';
}

/**
 * Potongan SQL untuk menyaring satu angkatan.
 *
 * Nama kolom hanya boleh huruf, angka, titik, dan garis bawah, dan batas
 * tanggalnya konstanta, jadi tidak ada masukan pengguna yang ikut masuk ke SQL.
 */
function angkatan_sql(string $angkatan, string $kolom = 'created_at'): string
{
    if (!preg_match('/^[a-z_][a-z0-9_]*(\.[a-z_][a-z0-9_]*)?$/i', $kolom)) {
        throw new InvalidArgumentException('Nama kolom angkatan tidak sah.');
    }
    return $kolom . (angkatan_pilih($angkatan) === 'lama' ? ' < ' : ' >= ') . "'" . ANGKATAN_BATCH2_MULAI . "'";
}

/** Angkatan seorang talent menurut tanggal daftarnya. */
function angkatan_dari_tanggal(?string $tanggal): string
{
    $t = $tanggal ? strtotime($tanggal) : false;
    return ($t !== false && $t < strtotime(ANGKATAN_BATCH2_MULAI)) ? 'lama' : 'baru';
}

/** Alamat halaman dengan pilihan angkatan, misalnya "index.php?angkatan=lama". */
function angkatan_url(string $halaman, string $angkatan, array $tambahan = []): string
{
    if (angkatan_pilih($angkatan) === 'lama') {
        $tambahan = ['angkatan' => 'lama'] + $tambahan;
    }
    $tambahan = array_filter($tambahan, static fn ($v) => $v !== '' && $v !== null);
    return $halaman . ($tambahan ? '?' . http_build_query($tambahan) : '');
}

/** Jumlah talent per angkatan: ['baru' => n, 'lama' => n]. */
function angkatan_jumlah_talent(PDO $pdo): array
{
    $b = $pdo->query(
        'SELECT SUM(' . angkatan_sql('baru') . ') AS baru, SUM(' . angkatan_sql('lama') . ') AS lama FROM talents'
    )->fetch(PDO::FETCH_ASSOC);
    return ['baru' => (int) ($b['baru'] ?? 0), 'lama' => (int) ($b['lama'] ?? 0)];
}

/** Jumlah hasil tes per angkatan pemiliknya: ['baru' => n, 'lama' => n]. */
function angkatan_jumlah_tes(PDO $pdo): array
{
    $b = $pdo->query(
        'SELECT SUM(' . angkatan_sql('baru', 't.created_at') . ') AS baru, SUM(' . angkatan_sql('lama', 't.created_at') . ') AS lama
           FROM tes_hasil h JOIN talents t ON t.id = h.talent_id
          WHERE h.versi = 1'
    )->fetch(PDO::FETCH_ASSOC);
    return ['baru' => (int) ($b['baru'] ?? 0), 'lama' => (int) ($b['lama'] ?? 0)];
}

/**
 * Syarat talent yang boleh diberi pengumuman "belum lolos tes" sekaligus.
 *
 * Sengaja lebih ketat daripada sekadar "belum disetujui": talent harus sudah
 * menyelesaikan tes, keputusannya bukan Lanjut wawancara atau Cadangan,
 * belum diarsip, belum pernah dikabari, bukan akun uji, dan termasuk angkatan
 * yang sedang dibuka. Pendaftar yang belum sempat tes tidak pernah ikut.
 */
function angkatan_syarat_tolak_massal(string $angkatan): string
{
    return 'is_approved = 0 AND arsip_pada IS NULL AND tolak_pada IS NULL AND COALESCE(akun_uji, 0) = 0
        AND ' . angkatan_sql($angkatan, 'created_at') . "
        AND EXISTS (SELECT 1 FROM tes_hasil h
                     WHERE h.talent_id = talents.id AND h.versi = 1
                       AND h.status IN ('selesai', 'dinilai')
                       AND h.keputusan NOT IN ('lulus', 'cadangan'))";
}

/**
 * Hitung, dan kalau $jalankan true sekaligus umumkan, "belum lolos tes" untuk
 * satu angkatan. Mengembalikan ['jumlah' => calon, 'diubah' => yang benar-benar diubah].
 */
function angkatan_tolak_massal(PDO $pdo, string $angkatan, string $oleh, bool $jalankan): array
{
    $syarat = angkatan_syarat_tolak_massal($angkatan);
    $jumlah = (int) $pdo->query('SELECT COUNT(*) FROM talents WHERE ' . $syarat)->fetchColumn();
    if (!$jalankan || $jumlah === 0) {
        return ['jumlah' => $jumlah, 'diubah' => 0];
    }
    $st = $pdo->prepare("UPDATE talents SET tolak_tahap = 'tes', tolak_pada = NOW(), tolak_oleh = ? WHERE " . $syarat);
    $st->execute([mb_substr($oleh, 0, 60)]);
    return ['jumlah' => $jumlah, 'diubah' => $st->rowCount()];
}

/** Mengeluarkan talent dari arsip. Angkatannya tidak berubah karena ikut tanggal daftar. */
function angkatan_pulihkan_arsip(PDO $pdo, int $talentId): bool
{
    if ($talentId <= 0) {
        return false;
    }
    $st = $pdo->prepare('UPDATE talents SET arsip_pada = NULL, arsip_alasan = NULL WHERE id = ? AND arsip_pada IS NOT NULL');
    $st->execute([$talentId]);
    return $st->rowCount() === 1;
}

/**
 * Dua tombol besar untuk berpindah angkatan. Dipakai di halaman Talent dan
 * Hasil Tes supaya bentuk dan letaknya sama di keduanya.
 */
function angkatan_pilihan_html(string $aktif, string $urlBaru, string $urlLama, int $nBaru, int $nLama, string $satuan): string
{
    $aktif = angkatan_pilih($aktif);
    $kartu = static function (string $kunci, string $url, string $judul, string $ket, int $n) use ($aktif, $satuan): string {
        return '<a class="akt-kartu' . ($aktif === $kunci ? ' aktif' : '') . '" href="' . e($url) . '"'
            . ($aktif === $kunci ? ' aria-current="page"' : '') . '>'
            . '<span class="akt-judul">' . e($judul) . '<span class="akt-angka">' . $n . '</span></span>'
            . '<span class="akt-ket">' . e($ket) . ' · ' . $n . ' ' . e($satuan) . '</span></a>';
    };
    return '<style>
.akt{display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:10px;margin:0 0 16px;}
.akt-kartu{display:block;background:#fff;border:1.5px solid #E5E9F5;border-radius:14px;padding:13px 16px;text-decoration:none;color:#33415C;transition:border-color .15s,box-shadow .15s;}
.akt-kartu:hover{border-color:#8FB6FF;}
.akt-kartu.aktif{border-color:#406CD6;box-shadow:0 0 0 3px rgba(15,45,138,.10);background:#F7F9FF;}
.akt-judul{display:flex;align-items:center;gap:8px;font-weight:700;font-size:15.5px;color:#0F2D8A;}
.akt-angka{display:inline-block;min-width:24px;padding:1px 8px;border-radius:999px;background:#EEF2FB;color:#0F2D8A;font-size:12px;font-weight:800;text-align:center;}
.akt-kartu.aktif .akt-angka{background:#1B42B4;color:#fff;}
.akt-ket{display:block;font-size:12.5px;color:#6B7280;margin-top:3px;}
</style>
<nav class="akt" aria-label="Pilih angkatan">'
        . $kartu('baru', $urlBaru, ANGKATAN_LABEL['baru'], 'Daftar mulai ' . ANGKATAN_BATCH2_TANGGAL, $nBaru)
        . $kartu('lama', $urlLama, ANGKATAN_LABEL['lama'] . ' (database lama)', 'Daftar sebelum ' . ANGKATAN_BATCH2_TANGGAL, $nLama)
        . '</nav>';
}
