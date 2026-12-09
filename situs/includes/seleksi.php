<?php
/**
 * TemanCerita - Pengumuman "belum lolos" seleksi ke talent.
 *
 * Satu mekanisme untuk dua tahap: tes seleksi dan wawancara. Admin menekan
 * tombol Umumkan belum lolos (di Hasil Tes untuk tahap tes, di halaman Talent
 * untuk tahap wawancara), kolom talents.tolak_* terisi, dan dashboard talent
 * menampilkan pesan permintaan maaf. Tombol Tarik mengosongkannya lagi.
 */

const SELEKSI_TAHAP = ['tes', 'wawancara'];

/** Benar kalau talent ini sedang melihat pesan belum lolos. */
function seleksi_ditolak(?array $talent): bool
{
    return $talent !== null && !empty($talent['tolak_pada']) && in_array((string) ($talent['tolak_tahap'] ?? ''), SELEKSI_TAHAP, true);
}

/** @return array{ok: bool, error?: string} */
function seleksi_tolak(PDO $pdo, int $talentId, string $tahap, string $olehSiapa): array
{
    if (!in_array($tahap, SELEKSI_TAHAP, true)) {
        return ['ok' => false, 'error' => 'Tahap seleksi tidak dikenal.'];
    }
    $stmt = $pdo->prepare('SELECT id FROM talents WHERE id = ?');
    $stmt->execute([$talentId]);
    if (!$stmt->fetchColumn()) {
        return ['ok' => false, 'error' => 'Talent tidak ditemukan.'];
    }
    $pdo->prepare('UPDATE talents SET tolak_tahap = ?, tolak_pada = NOW(), tolak_oleh = ? WHERE id = ?')
        ->execute([$tahap, mb_substr($olehSiapa, 0, 60), $talentId]);
    return ['ok' => true];
}

/**
 * Mengumumkan belum lolos ke semua talent yang tidak diterima sekaligus.
 *
 * Menekan tombol satu per satu untuk ratusan orang bukan pekerjaan yang
 * realistis, dan yang terjadi biasanya bukan admin yang rajin, tapi ratusan
 * orang yang dibiarkan menggantung tanpa kabar.
 *
 * Yang disentuh hanya talent yang belum disetujui, belum diarsipkan, dan
 * belum pernah diberi pengumuman. Yang sudah diterima tidak mungkin ikut
 * kena, dan menjalankannya dua kali tidak menimpa pengumuman yang sudah ada.
 *
 * @param bool $jalankan false berarti cuma menghitung, tidak mengubah apa pun
 * @return array{jumlah: int, diubah: int}
 */
function seleksi_tolak_massal(PDO $pdo, string $tahap, string $olehSiapa, bool $jalankan = false): array
{
    if (!in_array($tahap, SELEKSI_TAHAP, true)) {
        return ['jumlah' => 0, 'diubah' => 0];
    }

    $syarat = 'is_approved = 0 AND arsip_pada IS NULL AND tolak_pada IS NULL';
    $jumlah = (int) $pdo->query('SELECT COUNT(*) FROM talents WHERE ' . $syarat)->fetchColumn();

    if (!$jalankan) { return ['jumlah' => $jumlah, 'diubah' => 0]; }

    $ubah = $pdo->prepare(
        'UPDATE talents SET tolak_tahap = ?, tolak_pada = NOW(), tolak_oleh = ? WHERE ' . $syarat
    );
    $ubah->execute([$tahap, mb_substr($olehSiapa, 0, 60)]);

    return ['jumlah' => $jumlah, 'diubah' => $ubah->rowCount()];
}

function seleksi_batal_tolak(PDO $pdo, int $talentId): void
{
    $pdo->prepare('UPDATE talents SET tolak_tahap = NULL, tolak_pada = NULL, tolak_oleh = NULL WHERE id = ?')
        ->execute([$talentId]);
}

function seleksi_tahap_label(string $tahap): string
{
    return ['tes' => 'tes seleksi', 'wawancara' => 'wawancara'][$tahap] ?? $tahap;
}

/**
 * Teks yang dibaca talent. Dipakai dashboard dan halaman tes supaya seragam.
 * @return array{judul: string, isi: string, tutup: string}
 */
function seleksi_pesan_tolak(string $tahap): array
{
    $isi = $tahap === 'wawancara'
        ? 'Terima kasih sudah meluangkan waktu untuk tes dan wawancara bersama TemanCerita. Setelah kami pertimbangkan, kami belum bisa melanjutkan ke tahap berikutnya di batch ini.'
        : 'Terima kasih sudah meluangkan waktu mengerjakan tes seleksi TemanCerita. Setelah kami periksa, hasilnya belum memenuhi syarat untuk lanjut ke tahap wawancara di batch ini.';
    return [
        'judul' => 'Mohon maaf, kali ini kamu belum lolos',
        'isi' => $isi,
        'tutup' => 'Keputusan ini soal kecocokan dengan kebutuhan kami saat ini, bukan soal kamu sebagai pribadi. Kalau TemanCerita membuka pendaftaran lagi, kamu boleh mencoba kembali. Semoga sukses di kesempatan berikutnya.',
    ];
}
