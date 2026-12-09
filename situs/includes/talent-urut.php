<?php
/**
 * TemanCerita - urutan talent di beranda.
 *
 * Beranda dulu cuma mengurutkan dari yang terbaru mendaftar. Waktu talentnya
 * dua orang itu tidak masalah. Dengan 170-an orang, urutan jadi penentu siapa
 * yang dapat order dan siapa yang tidak pernah dilihat sama sekali.
 *
 * Susunannya empat lapis:
 *
 * 1. Paling banyak diulas. Talent dengan jumlah ulasan terbanyak dari
 *    customer. Ulasan dipilih sebagai ukuran, bukan jumlah order, karena
 *    ulasan menuntut dua hal sekaligus: sesinya benar-benar terjadi, dan
 *    customernya cukup puas untuk mau menuliskannya. Order yang dibayar
 *    belum tentu sesinya jalan, dan sesi yang jalan belum tentu enak.
 *    Talent tanpa satu pun ulasan tidak masuk lapis ini sama sekali,
 *    sebanyak apa pun ordernya.
 * 2. Unggulan. Dipilih manusia lewat panel admin, bukan dihitung mesin.
 *    Penilaian soal siapa yang pantas ditaruh di depan adalah keputusan
 *    pemilik usaha, dan memang seharusnya begitu. Talent yang sudah masuk
 *    lapis 1 tidak diulang di sini.
 * 3. Performa. Rating dan order selesai. Ini yang paling jujur karena
 *    datangnya dari customer sungguhan, bukan dari tebakan siapa pun.
 * 4. Kualitas profil. Foto ada, bio terisi, jadwal jelas, layanan lengkap.
 *    Yang dinilai profilnya, bukan orangnya.
 *
 * Sisanya digilir tiap hari. Tanpa itu, 150 orang di urutan bawah tidak
 * pernah muncul di layar pertama, tidak pernah dapat order, lalu berhenti.
 * Kehilangan talent karena urutan halaman adalah kerugian yang tidak
 * kelihatan di laporan mana pun.
 */
declare(strict_types=1);

if (!function_exists('urut_talent')) {

/** Batas wajar panjang bio: cukup mengenalkan diri, tidak sampai jadi esai. */
if (!defined('URUT_BIO_IDEAL')) { define('URUT_BIO_IDEAL', 60); }

/*
 * Berapa ulasan yang membuat seorang talent masuk lapis paling atas.
 *
 * Satu, bukan tiga atau lima. Sekarang baru 14 talent yang pernah diulas sama
 * sekali, jadi batas yang lebih tinggi akan membuat lapis ini hampir kosong
 * dan perubahan ini tidak terasa apa-apa. Kalau nanti ulasannya sudah ramai
 * dan lapis atas jadi terlalu panjang, angka ini yang dinaikkan.
 */
if (!defined('URUT_ULASAN_MIN')) { define('URUT_ULASAN_MIN', 1); }

/**
 * Jumlah ulasan yang diterima seorang talent.
 *
 * get_rating_stats_bulk() mengembalikan kunci 'average' dan 'count'. Kunci
 * 'avg' sempat dipakai di berkas ini dan tidak pernah ada isinya, jadi nilai
 * rata-rata rating tidak pernah benar-benar ikut menentukan urutan. Sekarang
 * keduanya diterima: 'average' yang asli, 'avg' sebagai jaring pengaman kalau
 * ada pemanggil lama yang masih mengirim bentuk itu.
 *
 * @param array $r satu baris hasil get_rating_stats_bulk()
 */
function urut_jumlah_ulasan(array $r): int
{
    return (int) ($r['count'] ?? 0);
}

/** Rata-rata rating seorang talent, 0 kalau belum pernah diulas. */
function urut_rata_rating(array $r): float
{
    return (float) ($r['average'] ?? $r['avg'] ?? 0);
}

/**
 * Jumlah order yang uangnya benar-benar masuk untuk seorang talent.
 *
 * Tidak lagi menentukan urutan, tapi tetap dihitung dan dibawa di hasil karena
 * dipakai untuk menilai performa dan berguna kalau suatu saat mau ditampilkan
 * di kartunya.
 *
 * Yang dihitung hanya 'pending' (sudah dibayar, menunggu sesi) dan 'completed'
 * (selesai). Order 'awaiting_payment', 'expired', dan 'cancelled' tidak ikut.
 *
 * @param array $o satu baris hasil talent_kontrol_order()
 */
function urut_order_dibayar(array $o): int
{
    return (int) ($o['selesai'] ?? 0) + (int) ($o['berjalan'] ?? 0);
}

/**
 * Menambah kolom penanda unggulan kalau belum ada. Aman dipanggil berkali-kali.
 */
function urut_siapkan_kolom(PDO $pdo): array
{
    $perlu = [
        'unggulan'      => 'TINYINT(1) NOT NULL DEFAULT 0',
        'unggulan_pada' => 'DATETIME NULL',
    ];

    $ada = [];
    $s = $pdo->prepare(
        'SELECT COLUMN_NAME FROM information_schema.COLUMNS
          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?'
    );
    $s->execute(['talents']);
    foreach ($s->fetchAll() as $k) { $ada[] = strtolower((string) $k['COLUMN_NAME']); }

    $ditambah = [];
    foreach ($perlu as $nama => $tipe) {
        if (in_array($nama, $ada, true)) { continue; }
        $pdo->exec('ALTER TABLE talents ADD COLUMN ' . $nama . ' ' . $tipe);
        $ditambah[] = $nama;
    }
    return $ditambah;
}

/**
 * Nilai kualitas profil, 0 sampai 100.
 *
 * Yang dinilai semuanya hal yang bisa diperbaiki sendiri oleh talentnya:
 * pasang foto, isi bio, tulis jadwal, pilih layanan. Tidak ada satu pun
 * penilaian tentang penampilan atau ciri fisik orangnya.
 */
function urut_skor_profil(array $t): int
{
    $skor = 0;

    /* Foto paling menentukan. Kartu tanpa foto hampir tidak pernah diklik. */
    if (!empty($t['photo_path'])) { $skor += 30; }

    /* Bio yang terlalu pendek tidak memberi alasan buat memilih, yang terlalu
       panjang tidak terbaca. Keduanya dinilai lebih rendah dari yang pas. */
    $bio = mb_strlen(trim((string) ($t['bio'] ?? '')));
    if ($bio >= URUT_BIO_IDEAL)      { $skor += 20; }
    elseif ($bio > 0)                { $skor += 10; }

    if (trim((string) ($t['hobbies'] ?? '')) !== '') { $skor += 10; }
    if (trim((string) ($t['city'] ?? '')) !== '')    { $skor += 5; }
    if ((int) ($t['age'] ?? 0) > 0)                  { $skor += 5; }

    /* Jadwal yang jelas mengurangi order yang batal karena talentnya ternyata
       tidak bisa di jam yang diminta. */
    if (trim((string) ($t['availability'] ?? '')) !== '') { $skor += 10; }

    /* Makin banyak layanan, makin besar kemungkinan cocok dengan yang dicari. */
    $layanan = array_filter(array_map('trim', explode(',', (string) ($t['services'] ?? ''))));
    $skor += min(10, count($layanan) * 3);

    /* Lencana identitas menambah kepercayaan, tapi bukan syarat tampil. */
    if ((string) ($t['ktp_status'] ?? '') === 'terverifikasi') { $skor += 10; }

    return min(100, $skor);
}

/**
 * Nilai performa, 0 sampai 100, dari rating dan order yang selesai.
 *
 * Talent baru tidak dihukum: yang belum punya order sama sekali diberi nilai
 * tengah, bukan nol. Kalau diberi nol, yang baru masuk tidak akan pernah naik
 * karena tidak pernah kelihatan, dan tidak pernah kelihatan karena tidak
 * punya order. Lingkaran itu harus diputus dari awal.
 */
function urut_skor_performa(int $selesai, float $rataRating, int $jumlahRating): int
{
    if ($selesai === 0 && $jumlahRating === 0) { return 50; }

    $skor = 0;
    $skor += min(50, $selesai * 5);

    if ($jumlahRating > 0) {
        $skor += (int) round(($rataRating / 5) * 40);
        /* Rating dari satu orang belum tentu mewakili. Nilai penuh baru
           diberikan setelah beberapa customer sepakat. */
        $skor += min(10, $jumlahRating * 2);
    }

    return min(100, $skor);
}

/**
 * Pengacak yang hasilnya sama sepanjang hari.
 *
 * Sengaja bukan acak betulan. Kalau urutannya berubah tiap kali halaman
 * dimuat ulang, pengunjung yang mau kembali ke kartu yang tadi dilihatnya
 * tidak akan pernah menemukannya lagi.
 */
function urut_acak_stabil(array $daftar, string $benih): array
{
    $berkunci = [];
    foreach ($daftar as $t) {
        $berkunci[] = [
            'kunci' => md5($benih . '-' . (int) ($t['id'] ?? 0)),
            'baris' => $t,
        ];
    }
    usort($berkunci, static fn ($a, $b) => strcmp($a['kunci'], $b['kunci']));
    return array_column($berkunci, 'baris');
}

/**
 * Urutan akhir kartu talent di beranda.
 *
 * @param array       $talents    baris talent apa adanya dari database
 * @param array       $statOrder  hasil talent_kontrol_order(), dikunci id talent.
 *                                Dari sinilah jumlah order dibayar dibaca, jadi
 *                                kalau dikirim kosong lapis paling laris ikut
 *                                kosong dan urutannya kembali seperti dulu.
 * @param array       $rating     hasil get_rating_stats_bulk(), dikunci id talent
 * @param string|null $benih      penentu giliran harian, biasanya tanggal
 * @param int         $depan      berapa kartu pertama yang diisi lapis teratas
 */
function urut_talent(
    array $talents,
    array $statOrder = [],
    array $rating = [],
    ?string $benih = null,
    int $depan = 8
): array {
    if (count($talents) < 2) { return $talents; }
    $benih = $benih ?? date('Y-m-d');

    $laris    = [];
    $unggulan = [];
    $biasa    = [];

    foreach ($talents as $t) {
        $id = (int) ($t['id'] ?? 0);
        $o  = $statOrder[$id] ?? [];
        $r  = $rating[$id] ?? [];

        $t['_order_dibayar'] = urut_order_dibayar($o);
        $t['_rating_rata']   = urut_rata_rating($r);
        $t['_rating_jumlah'] = urut_jumlah_ulasan($r);

        $t['_skor_profil']   = urut_skor_profil($t);
        $t['_skor_performa'] = urut_skor_performa(
            (int) ($o['selesai'] ?? 0),
            $t['_rating_rata'],
            $t['_rating_jumlah']
        );
        /* Dibagi rata. Performa lebih jujur, tapi hampir semua talent belum
           punya order sama sekali, jadi kalau performa diberi bobot besar
           sekarang, yang menentukan hampir seluruhnya cuma nilai tengah yang
           sama untuk semua orang. */
        $t['_skor'] = (int) round(($t['_skor_profil'] + $t['_skor_performa']) / 2);

        /* Urutan pemeriksaannya penting. Yang sudah diulas diperiksa lebih
           dulu, jadi talent yang diulas sekaligus unggulan muncul sekali saja,
           di lapis atas, bukan dua kali di dua lapis berbeda.

           Talent tanpa ulasan jatuh ke cabang berikutnya walaupun ordernya
           banyak. Itu memang disengaja: sepuluh order tanpa satu pun ulasan
           tidak membuktikan sesinya menyenangkan, dan lapis teratas halaman
           ini dipakai untuk menjanjikan hal itu ke calon customer. */
        if ($t['_rating_jumlah'] >= URUT_ULASAN_MIN) { $laris[] = $t; }
        elseif ((int) ($t['unggulan'] ?? 0) === 1)   { $unggulan[] = $t; }
        else                                         { $biasa[] = $t; }
    }

    /* Lapis paling atas: yang ulasannya paling banyak di paling depan. Kalau
       jumlah ulasannya sama, yang ratingnya lebih tinggi menang, lalu yang
       ordernya lebih banyak, lalu yang profilnya lebih lengkap. Nomor id
       dipakai sebagai penentu terakhir supaya urutannya tidak pernah
       berubah-ubah sendiri saat nilainya persis sama. */
    usort($laris, static function ($a, $b) {
        return [$b['_rating_jumlah'], $b['_rating_rata'], $b['_order_dibayar'], $b['_skor'], (int) $a['id']]
           <=> [$a['_rating_jumlah'], $a['_rating_rata'], $a['_order_dibayar'], $a['_skor'], (int) $b['id']];
    });

    /* Unggulan tidak ikut digilir. Ini pilihan sadar pemilik usaha, dan
       memindah-mindahkannya tiap hari justru menghapus maksudnya. */
    usort($unggulan, static fn ($a, $b) => $b['_skor'] <=> $a['_skor']);

    usort($biasa, static fn ($a, $b) => $b['_skor'] <=> $a['_skor']);

    /* Dibagi empat lapis menurut nilai, lalu tiap lapis diacak dengan benih
       hari ini. Jadi yang profilnya bagus tetap di lapis atas, tapi siapa yang
       kebagian layar pertama berganti tiap hari. */
    $lapis = urut_bagi_lapis($biasa, 4);
    foreach ($lapis as $i => $isi) { $lapis[$i] = urut_acak_stabil($isi, $benih . '-' . $i); }

    /* Yang paling banyak diulas dulu, baru unggulan. Bukti tertulis dari
       customer ditaruh di depan pilihan tangan, dan pilihan tangan ditaruh di
       depan sisanya. */
    $hasil = array_merge($laris, $unggulan);

    /* Beberapa kartu pertama diisi dari lapis teratas saja, supaya kesan
       pertama halaman ini kuat. */
    $sisaDepan = max(0, $depan - count($hasil));
    while ($sisaDepan > 0 && $lapis[0]) {
        $hasil[] = array_shift($lapis[0]);
        $sisaDepan--;
    }

    /* Sesudah itu keempat lapis diselang-seling. Tujuannya supaya makin ke
       bawah halaman tetap ada yang menarik, bukan sisa-sisa saja, sehingga
       orang mau terus menggulir dan talent di bawah ikut kelihatan. */
    $putaran = 0;
    while (array_filter($lapis)) {
        $urutanLapis = $putaran % 2 === 0 ? [0, 1, 2, 3] : [1, 0, 3, 2];
        foreach ($urutanLapis as $i) {
            if ($lapis[$i]) { $hasil[] = array_shift($lapis[$i]); }
        }
        $putaran++;
    }

    return $hasil;
}

/** Membagi daftar yang sudah terurut jadi beberapa lapis sama besar. */
function urut_bagi_lapis(array $daftar, int $jumlah): array
{
    $lapis = array_fill(0, $jumlah, []);
    if (!$daftar) { return $lapis; }

    $per = (int) ceil(count($daftar) / $jumlah);
    foreach ($daftar as $n => $t) {
        $lapis[min($jumlah - 1, intdiv($n, $per))][] = $t;
    }
    return $lapis;
}

} // if (!function_exists('urut_talent'))
