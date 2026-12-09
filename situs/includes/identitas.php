<?php
/**
 * TemanCerita - Verifikasi identitas talent lewat KTP.
 *
 * Alurnya: talent mengunggah foto KTP dari dashboardnya, statusnya jadi
 * "menunggu", admin memeriksanya di Admin > Verifikasi identitas, lalu
 * menerima atau menolak. Yang diterima mendapat lencana terverifikasi di
 * kartu talent, dan customer bisa menyaring hanya yang terverifikasi.
 *
 * Verifikasi ini TIDAK menentukan talent boleh tampil atau tidak. Yang
 * menentukan itu tetap is_approved yang kamu tekan sendiri setelah wawancara.
 * Lencana ini murni tanda tambahan.
 *
 * Satu pengecualian: sejak 30 Sep 2026 KTP terverifikasi menjadi syarat
 * mendaftar offline date (includes/offline.php), karena di sana talent
 * bertemu customer secara langsung. Begitu verifikasinya hilang, pendaftaran
 * offline ikut gugur lewat ktp_gugurkan_offline() di bawah.
 *
 * Soal berkasnya: KTP adalah data pribadi yang dilindungi UU PDP. Berkasnya
 * disimpan di folder berkas-identitas yang ditutup .htaccess, dengan nama acak
 * 32 karakter, dan hanya bisa dilihat lewat admin/lihat-ktp.php yang memeriksa
 * sesi admin lebih dulu. Jangan pernah memindahkannya ke assets/uploads.
 */

const KTP_BELUM = 'belum';
const KTP_MENUNGGU = 'menunggu';
const KTP_TERVERIFIKASI = 'terverifikasi';
const KTP_DITOLAK = 'ditolak';

/** Status yang dikenal, apa pun di luar ini dianggap belum. */
function ktp_status(?array $talent): string
{
    $s = (string) ($talent['ktp_status'] ?? KTP_BELUM);
    return in_array($s, [KTP_BELUM, KTP_MENUNGGU, KTP_TERVERIFIKASI, KTP_DITOLAK], true) ? $s : KTP_BELUM;
}

/** Benar kalau talent ini berhak memakai lencana terverifikasi. */
function ktp_terverifikasi(?array $talent): bool
{
    return ktp_status($talent) === KTP_TERVERIFIKASI;
}

function ktp_label(string $status): string
{
    return [
        KTP_BELUM => 'Belum mengunggah',
        KTP_MENUNGGU => 'Menunggu diperiksa',
        KTP_TERVERIFIKASI => 'Terverifikasi',
        KTP_DITOLAK => 'Ditolak',
    ][$status] ?? $status;
}

/**
 * Terima berkas KTP dari formulir dan simpan ke folder terkunci.
 * Mengembalikan ['ok' => bool, 'berkas' => string|null, 'error' => string|null].
 */
function ktp_simpan_unggahan(string $kolom, ?string $berkasLama = null): array
{
    if (empty($_FILES[$kolom]) || $_FILES[$kolom]['error'] === UPLOAD_ERR_NO_FILE) {
        return ['ok' => false, 'berkas' => null, 'error' => 'Belum ada berkas yang dipilih.'];
    }
    $f = $_FILES[$kolom];
    if ($f['error'] !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'berkas' => null, 'error' => 'Unggahan gagal, coba ulangi. (kode ' . $f['error'] . ')'];
    }
    if ($f['size'] > KTP_MAX_BYTES) {
        return ['ok' => false, 'berkas' => null, 'error' => 'Ukuran berkas maksimal 4MB. Kecilkan dulu fotonya.'];
    }
    // Tipe diperiksa dari isi berkas, bukan dari nama atau kata browser.
    $info = @getimagesize($f['tmp_name']);
    if ($info === false) {
        return ['ok' => false, 'berkas' => null, 'error' => 'Berkasnya bukan gambar yang bisa dibaca. Kirim foto JPG atau PNG.'];
    }
    $boleh = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];
    if (!isset($boleh[$info[2]])) {
        return ['ok' => false, 'berkas' => null, 'error' => 'Format harus JPG, PNG, atau WEBP.'];
    }
    if (!is_dir(KTP_DIR)) {
        @mkdir(KTP_DIR, 0700, true);
    }
    $nama = bin2hex(random_bytes(16)) . '.' . $boleh[$info[2]];
    $tujuan = rtrim(KTP_DIR, '/') . '/' . $nama;
    if (!move_uploaded_file($f['tmp_name'], $tujuan)) {
        return ['ok' => false, 'berkas' => null, 'error' => 'Gagal menyimpan berkas di server.'];
    }
    @chmod($tujuan, 0600);
    if ($berkasLama) {
        ktp_hapus_berkas($berkasLama);
    }
    return ['ok' => true, 'berkas' => $nama, 'error' => null];
}

/** Hapus satu berkas KTP. basename dipakai supaya jalur tidak bisa ditipu. */
function ktp_hapus_berkas(?string $berkas): void
{
    if (!$berkas) {
        return;
    }
    $p = rtrim(KTP_DIR, '/') . '/' . basename($berkas);
    if (is_file($p)) {
        @unlink($p);
    }
}

/** Jalur berkas di server, atau null kalau berkasnya tidak ada. */
function ktp_jalur(?string $berkas): ?string
{
    if (!$berkas) {
        return null;
    }
    $p = rtrim(KTP_DIR, '/') . '/' . basename($berkas);
    return is_file($p) ? $p : null;
}

/** Talent mengunggah atau mengunggah ulang. Statusnya kembali ke menunggu. */
function ktp_ajukan(PDO $pdo, int $talentId, string $berkas): void
{
    $pdo->prepare(
        'UPDATE talents
            SET ktp_berkas = ?, ktp_status = ?, ktp_diunggah = NOW(),
                ktp_diperiksa = NULL, ktp_oleh = NULL, ktp_alasan = NULL
          WHERE id = ?'
    )->execute([$berkas, KTP_MENUNGGU, $talentId]);
    ktp_gugurkan_offline($pdo, $talentId);
}

/**
 * Keputusan admin.
 * @return array{ok: bool, error?: string}
 */
function ktp_putuskan(PDO $pdo, int $talentId, bool $terima, string $alasan, string $olehSiapa): array
{
    $s = $pdo->prepare('SELECT ktp_status FROM talents WHERE id = ?');
    $s->execute([$talentId]);
    $sekarang = $s->fetchColumn();
    if ($sekarang === false) {
        return ['ok' => false, 'error' => 'Talent tidak ditemukan.'];
    }
    if ((string) $sekarang === KTP_BELUM) {
        return ['ok' => false, 'error' => 'Talent ini belum mengunggah KTP.'];
    }
    if (!$terima && trim($alasan) === '') {
        return ['ok' => false, 'error' => 'Tulis dulu alasan penolakannya supaya talent tahu apa yang harus diperbaiki.'];
    }
    $pdo->prepare(
        'UPDATE talents
            SET ktp_status = ?, ktp_diperiksa = NOW(), ktp_oleh = ?, ktp_alasan = ?
          WHERE id = ?'
    )->execute([
        $terima ? KTP_TERVERIFIKASI : KTP_DITOLAK,
        mb_substr($olehSiapa, 0, 60),
        $terima ? null : mb_substr(trim($alasan), 0, 255),
        $talentId,
    ]);
    if (!$terima) {
        ktp_gugurkan_offline($pdo, $talentId);
    }
    return ['ok' => true];
}

/** Cabut verifikasi yang sudah diberikan, misalnya kalau ternyata keliru. */
function ktp_cabut(PDO $pdo, int $talentId, string $alasan, string $olehSiapa): void
{
    $pdo->prepare(
        'UPDATE talents
            SET ktp_status = ?, ktp_diperiksa = NOW(), ktp_oleh = ?, ktp_alasan = ?
          WHERE id = ?'
    )->execute([KTP_DITOLAK, mb_substr($olehSiapa, 0, 60), mb_substr(trim($alasan), 0, 255) ?: 'Verifikasi dicabut admin.', $talentId]);
    ktp_gugurkan_offline($pdo, $talentId);
}

/**
 * Offline date mensyaratkan KTP terverifikasi. Begitu verifikasinya hilang
 * (ditolak, dicabut, atau KTP diunggah ulang), pendaftaran offline ikut gugur:
 * talent hilang dari halaman Rental Offline dan perlu mendaftar ulang setelah
 * terverifikasi lagi. Akses yang dicabut admin (offline_verified = 2) tidak
 * disentuh, supaya pencabutan itu tidak ikut terhapus.
 *
 * Ditulis langsung di sini, tidak memanggil includes/offline.php, supaya dua
 * berkas itu tidak saling memuat.
 */
function ktp_gugurkan_offline(PDO $pdo, int $talentId): void
{
    $u = $pdo->prepare('UPDATE talents SET offline_verified = 0, offline_available = 0 WHERE id = ? AND offline_verified = 1');
    $u->execute([$talentId]);

    /* Dicatat supaya halaman admin Offline Date bisa menjelaskan kenapa seorang
       talent tiba-tiba hilang dari Rental Pacar. security_log ada di
       includes/security.php, yang tidak selalu dimuat bersama berkas ini, dan
       pencatatan tidak boleh menghentikan keputusan KTP-nya. */
    if ($u->rowCount() === 1 && function_exists('security_log')) {
        $s = $pdo->prepare('SELECT name, ktp_status FROM talents WHERE id = ?');
        $s->execute([$talentId]);
        $b = $s->fetch(PDO::FETCH_ASSOC) ?: [];
        security_log(
            $pdo,
            'offline_gugur',
            mb_substr('talent#' . $talentId . ' ' . (string) ($b['name'] ?? ''), 0, 190),
            'status KTP sekarang ' . (string) ($b['ktp_status'] ?? 'tidak diketahui') . ', harus daftar ulang'
        );
    }
}

/**
 * Catat siapa membuka atau memutuskan KTP siapa. KTP itu data pribadi, jadi
 * aksesnya harus meninggalkan jejak, bukan cuma dipercayakan pada niat baik.
 * Kegagalan mencatat tidak boleh menghentikan pekerjaan admin, tapi tabelnya
 * memang ada, jadi kegagalan di sini berarti ada yang salah dan perlu dilihat.
 */
function ktp_catat_akses(PDO $pdo, int $talentId, string $adminNama, string $aksi): void
{
    try {
        $pdo->prepare('INSERT INTO ktp_akses_log (talent_id, admin_nama, ip, aksi, dibuat_pada) VALUES (?, ?, ?, ?, NOW())')
            ->execute([
                $talentId,
                mb_substr($adminNama, 0, 60),
                mb_substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45),
                mb_substr($aksi, 0, 30),
            ]);
    } catch (Throwable $e) {
        // Sengaja diam. Admin tetap bisa bekerja walau pencatatan gagal.
    }
}

/** Berapa yang sedang menunggu diperiksa, untuk angka di menu admin. */
function ktp_jumlah_menunggu(PDO $pdo): int
{
    try {
        $s = $pdo->prepare('SELECT COUNT(*) FROM talents WHERE ktp_status = ?');
        $s->execute([KTP_MENUNGGU]);
        return (int) $s->fetchColumn();
    } catch (Throwable $e) {
        return 0;
    }
}

/** Lencana kecil untuk kartu talent di beranda. Kosong kalau belum terverifikasi. */
function ktp_lencana(?array $talent, bool $besar = false): string
{
    if (!ktp_terverifikasi($talent)) {
        return '';
    }
    $kelas = $besar ? 'lencana-verif besar' : 'lencana-verif';
    return '<span class="' . $kelas . '" title="Identitas talent ini sudah dicocokkan dengan KTP oleh tim TemanCerita">'
        . '<svg viewBox="0 0 24 24" fill="none" aria-hidden="true">'
        . '<path d="M12 2l2.4 1.8 3-.2.6 2.9 2.4 1.8-1.3 2.7 1.3 2.7-2.4 1.8-.6 2.9-3-.2L12 22l-2.4-1.8-3 .2-.6-2.9L3.6 15.7 4.9 13 3.6 10.3 6 8.5l.6-2.9 3 .2L12 2z" fill="currentColor" opacity=".18"/>'
        . '<path d="M12 2l2.4 1.8 3-.2.6 2.9 2.4 1.8-1.3 2.7 1.3 2.7-2.4 1.8-.6 2.9-3-.2L12 22l-2.4-1.8-3 .2-.6-2.9L3.6 15.7 4.9 13 3.6 10.3 6 8.5l.6-2.9 3 .2L12 2z" stroke="currentColor" stroke-width="1.4" stroke-linejoin="round"/>'
        . '<path d="M8.6 12.2l2.2 2.2 4.6-4.6" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>'
        . '</svg>Terverifikasi</span>';
}
