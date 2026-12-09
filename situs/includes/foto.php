<?php
/**
 * TemanCerita - Foto kecil (thumbnail) untuk kartu talent.
 *
 * Foto yang diunggah talent disimpan apa adanya, rata-rata 580 KB dan ada
 * yang 2 MB. Waktu kartunya cuma memakai lingkaran 44 piksel, itu tidak
 * terasa. Sekarang foto jadi isi utama kartu dan ada 158 talent, jadi
 * beranda yang digulir sampai bawah menarik 90 MB gambar. Tidak masuk akal
 * untuk pengunjung HP.
 *
 * Berkas ini membuat salinan kecil (WebP, lebar 560 piksel) sekali saja,
 * menyimpannya di assets/uploads/kecil/, dan memakainya lagi selama berkas
 * aslinya tidak berubah. Kalau ada yang gagal (GD tidak ada, folder tidak
 * bisa ditulis, berkas rusak), yang dikembalikan jalur aslinya, jadi
 * halamannya tetap tampil, cuma lebih berat.
 */

const FOTO_KECIL_LEBAR = 560;
const FOTO_KECIL_DIR   = 'assets/uploads/kecil';

/**
 * Jalur foto kecil untuk ditulis di src. Dibuat kalau belum ada atau kalau
 * aslinya lebih baru. Mengembalikan jalur asli kalau tidak bisa dibuat.
 */
function foto_kecil(string $jalurAsli, int $lebar = FOTO_KECIL_LEBAR): string
{
    $jalurAsli = ltrim($jalurAsli, '/');
    if ($jalurAsli === '') { return ''; }

    $akar    = dirname(__DIR__);
    $asli    = $akar . '/' . $jalurAsli;
    $nama    = pathinfo($jalurAsli, PATHINFO_FILENAME);
    $kecil   = FOTO_KECIL_DIR . '/' . preg_replace('/[^a-zA-Z0-9_-]/', '', $nama) . '-' . $lebar . '.webp';
    $tujuan  = $akar . '/' . $kecil;

    /* Jalan cepat: salinan kecil sudah ada, cukup satu pemeriksaan berkas.
       Dulu ada empat (is_file dan filemtime untuk asli dan salinan) per foto,
       dan di penyimpanan hosting bersama tiap pemeriksaan itu terasa. Foto
       yang diganti talent selalu mendapat nama acak baru (handle_photo_upload),
       jadi salinan lama tidak mungkin tertukar dengan foto baru. */
    if (is_file($tujuan)) {
        return $kecil;
    }
    if (!is_file($asli)) { return $jalurAsli; }
    return foto_kecil_buat($asli, $tujuan, $lebar) ? $kecil : $jalurAsli;
}

/** Buat satu foto kecil. Benar kalau berhasil. */
function foto_kecil_buat(string $asli, string $tujuan, int $lebar): bool
{
    if (!function_exists('imagecreatefromstring') || !function_exists('imagewebp')) { return false; }

    $dir = dirname($tujuan);
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) { return false; }
    if (!is_writable($dir)) { return false; }

    $data = @file_get_contents($asli);
    if ($data === false || $data === '') { return false; }
    $sumber = @imagecreatefromstring($data);
    if (!$sumber) { return false; }

    /* Foto dari HP sering disimpan miring dengan tanda arah di EXIF. Browser
       memutarnya sendiri, GD tidak. Kalau tidak diputar di sini, foto kecilnya
       tampil rebah. */
    if (function_exists('exif_read_data')) {
        $exif = @exif_read_data($asli);
        $arah = (int) ($exif['Orientation'] ?? 1);
        if ($arah === 3)      { $sumber = imagerotate($sumber, 180, 0); }
        elseif ($arah === 6)  { $sumber = imagerotate($sumber, -90, 0); }
        elseif ($arah === 8)  { $sumber = imagerotate($sumber, 90, 0); }
    }

    $lebarAsli  = imagesx($sumber);
    $tinggiAsli = imagesy($sumber);
    if ($lebarAsli <= 0 || $tinggiAsli <= 0) { imagedestroy($sumber); return false; }

    /* Foto yang sudah lebih kecil dari target tidak diperbesar. */
    $lebarBaru  = min($lebar, $lebarAsli);
    $tinggiBaru = (int) round($tinggiAsli * $lebarBaru / $lebarAsli);

    $hasil = imagecreatetruecolor($lebarBaru, $tinggiBaru);
    imagealphablending($hasil, false);
    imagesavealpha($hasil, true);
    imagecopyresampled($hasil, $sumber, 0, 0, 0, 0, $lebarBaru, $tinggiBaru, $lebarAsli, $tinggiAsli);

    $sementara = $tujuan . '.tmp';
    $ok = @imagewebp($hasil, $sementara, 78);
    imagedestroy($sumber);
    imagedestroy($hasil);
    if (!$ok) { @unlink($sementara); return false; }

    /* Ditulis ke berkas sementara dulu lalu dipindah, supaya tidak ada
       pengunjung yang sempat memuat berkas yang baru setengah jadi. */
    return @rename($sementara, $tujuan);
}

/** Lebar salinan untuk foto besar (kartu Rental Offline dan penampil fotonya). */
const FOTO_BESAR_LEBAR = [560, 900, 1200];

/**
 * Salinan WebP satu foto dalam beberapa lebar, siap untuk <img srcset>.
 *
 * Kartu Rental Offline menampilkan foto selebar 340 sampai 400 piksel. Di
 * layar HP dan laptop yang kerapatannya dua atau tiga kali lipat, itu butuh
 * berkas 700 sampai 1.200 piksel supaya wajahnya tetap tajam. Salinan 560
 * piksel milik beranda terlalu kecil dan tampak buram, sementara berkas
 * aslinya terlalu berat (rata-rata 580 KB, ada yang 2 MB). Browser memilih
 * sendiri lebar yang pas dari srcset.
 *
 * Foto tidak pernah diperbesar. Lebar yang melebihi foto aslinya diganti satu
 * salinan selebar aslinya. Kalau salinan tidak bisa dibuat (GD tidak ada,
 * folder tidak bisa ditulis), yang dipakai jalur aslinya tanpa srcset, jadi
 * fotonya tetap tampil.
 *
 * Semua jalur diawali garis miring, jadi aman dipakai dari alamat mana pun.
 *
 * @return array{src: string, srcset: string, besar: string, lebar: int, tinggi: int}
 */
function foto_set(string $jalurAsli, array $daftarLebar = FOTO_BESAR_LEBAR): array
{
    $jalurAsli = ltrim($jalurAsli, '/');
    $hasil = ['src' => '/' . $jalurAsli, 'srcset' => '', 'besar' => '/' . $jalurAsli, 'lebar' => 0, 'tinggi' => 0];
    if ($jalurAsli === '') {
        return ['src' => '', 'srcset' => '', 'besar' => '', 'lebar' => 0, 'tinggi' => 0];
    }

    $asli = dirname(__DIR__) . '/' . $jalurAsli;
    $ukuran = is_file($asli) ? @getimagesize($asli) : false;
    if (!$ukuran || (int) $ukuran[0] <= 0 || (int) $ukuran[1] <= 0) {
        return $hasil;
    }
    $lebarAsli = (int) $ukuran[0];
    $tinggiAsli = (int) $ukuran[1];
    /* Foto HP yang disimpan miring (tanda arah EXIF 5 sampai 8) diputar oleh
       foto_kecil(), jadi lebar dan tingginya ditukar di sini juga. */
    if (function_exists('exif_read_data') && in_array((int) ((@exif_read_data($asli))['Orientation'] ?? 1), [5, 6, 7, 8], true)) {
        [$lebarAsli, $tinggiAsli] = [$tinggiAsli, $lebarAsli];
    }

    $daftarLebar = array_values(array_filter(array_map('intval', $daftarLebar), static fn ($l) => $l > 0));
    sort($daftarLebar);
    $pakai = [];
    foreach ($daftarLebar as $l) {
        if ($l >= $lebarAsli) {
            $pakai[] = $lebarAsli;
            break;
        }
        $pakai[] = $l;
    }

    $bagian = [];
    $src = '';
    $besar = '';
    foreach (array_unique($pakai) as $l) {
        $jalur = foto_kecil($jalurAsli, $l);
        if ($jalur === $jalurAsli) {
            continue;
        }
        $bagian[] = '/' . $jalur . ' ' . $l . 'w';
        /* src cadangan untuk browser tanpa srcset: salinan terbesar yang
           tidak lebih dari 900 piksel. */
        if ($src === '' || $l <= 900) {
            $src = '/' . $jalur;
        }
        $besar = '/' . $jalur;
    }

    $hasil['lebar'] = $lebarAsli;
    $hasil['tinggi'] = $tinggiAsli;
    if ($bagian) {
        $hasil['src'] = $src;
        $hasil['srcset'] = implode(', ', $bagian);
        $hasil['besar'] = $besar;
    }
    return $hasil;
}


/* ─────────────────────────────────────────────────────────────────────────
   Foto kecil untuk daftar di admin panel.

   Ditambahkan 5 Nov 2026. Halaman Talent memuat 480 foto sekaligus memakai
   berkas aslinya: rata-rata 353 KB, totalnya sekitar 165 MB untuk satu kali
   buka. Di HP itu yang bikin "loading terus". Waktu servernya sendiri cuma
   0,4 detik; yang lama mengunduh gambarnya.

   foto_kecil() yang sudah ada dipakai di beranda, tapi ada jebakannya kalau
   dipasang begitu saja di sini: thumbnail dibuat saat HTML dirender, jadi
   sekali buka halaman server harus mengecilkan 480 gambar dan malah timeout.

   Karena itu di sini ada jatah. Satu kali render halaman paling banyak
   membuat FOTO_ADMIN_JATAH thumbnail baru; sisanya untuk sementara memakai
   berkas asli. Beberapa kali buka halaman, cache-nya penuh sendiri dan
   semuanya jadi ringan. Tidak ada langkah manual, tidak ada skrip backfill.
   ───────────────────────────────────────────────────────────────────────── */

const FOTO_ADMIN_LEBAR = 160;  /* tampil 52-56 px, 160 cukup untuk layar 2x */
const FOTO_ADMIN_JATAH = 12;   /* thumbnail baru per satu render halaman */

/**
 * Jalur foto untuk daftar admin. Memakai salinan kecil kalau sudah ada;
 * kalau belum, dibuatkan selama jatah render ini masih sisa. Di luar itu
 * dikembalikan jalur aslinya, jadi gambarnya tetap tampil, cuma berat.
 */
function foto_admin(string $jalurAsli, string $awalan = '', int $lebar = FOTO_ADMIN_LEBAR): string
{
    static $jatah = FOTO_ADMIN_JATAH;

    $jalurAsli = ltrim($jalurAsli, '/');
    if ($jalurAsli === '') { return ''; }

    $akar  = dirname(__DIR__);
    $asli  = $akar . '/' . $jalurAsli;
    $nama   = preg_replace('/[^a-zA-Z0-9_-]/', '', (string) pathinfo($jalurAsli, PATHINFO_FILENAME));
    $kecil  = FOTO_KECIL_DIR . '/' . $nama . '-' . $lebar . '.webp';
    $tujuan = $akar . '/' . $kecil;

    /* Satu pemeriksaan berkas saja kalau salinannya sudah ada (lihat foto_kecil). */
    if (is_file($tujuan)) {
        return $awalan . $kecil;
    }
    if (!is_file($asli)) { return $awalan . $jalurAsli; }
    if ($jatah > 0) {
        $jatah--;
        if (foto_kecil_buat($asli, $tujuan, $lebar)) {
            return $awalan . $kecil;
        }
    }
    return $awalan . $jalurAsli;
}

/**
 * Satu tag <img> siap pakai untuk daftar admin.
 *
 * loading="lazy" membuat browser cuma mengunduh foto yang kelihatan di layar,
 * dan width/height mencegah halaman melompat-lompat waktu gambarnya masuk.
 */
function foto_admin_img(string $jalurAsli, string $alt, int $px, string $awalan = '', string $gaya = '', string $kelas = ''): string
{
    $src = foto_admin($jalurAsli, $awalan);
    return '<img src="' . e($src) . '" alt="' . e($alt) . '"'
        . ($kelas !== '' ? ' class="' . e($kelas) . '"' : '')
        . ' width="' . $px . '" height="' . $px . '"'
        . ' loading="lazy" decoding="async"'
        . ($gaya !== '' ? ' style="' . $gaya . '"' : '') . '>';
}
