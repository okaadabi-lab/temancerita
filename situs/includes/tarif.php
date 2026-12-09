<?php
/**
 * TemanCerita - Tarif per layanan.
 *
 * Sebelum berkas ini ada, satu talent hanya punya satu angka: talents.rate_per_hour.
 * Angka itu dipakai untuk semua layanan, padahal chat satu jam dan sleep call
 * satu malam tidak setara, dan reminder dihitung harian.
 *
 * Sekarang tiap talent boleh menaruh tarif sendiri per layanan di tabel
 * talent_tarif_layanan. Yang tidak diisi tetap memakai tarif profil, dengan
 * angka yang persis sama seperti sebelum fitur ini ada, jadi tidak ada harga
 * yang berubah diam-diam waktu berkas ini dipasang.
 *
 * SATUAN. Tiap layanan punya satuan tagihan sendiri di TC_LAYANAN:
 *  - 'jam'  untuk layanan sesi pendek (chat, voice call, sleep call, dst)
 *  - 'hari' untuk layanan berdurasi hari (reminder, pacar virtual)
 * Tarif disimpan dalam satuan layanannya sendiri, bukan selalu per jam, supaya
 * angka yang diketik talent sama dengan angka yang dia bayangkan dan tidak ada
 * pembulatan dua kali.
 */

require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/services.php';

/*
 * Batas tarif. Sama persis dengan yang dipakai talent-kontrol.php. Keduanya
 * memakai penjaga defined() supaya berkas mana pun boleh dimuat lebih dulu.
 */
if (!defined('TALENT_TARIF_MIN')) { define('TALENT_TARIF_MIN', 5000); }
if (!defined('TALENT_TARIF_MAX')) { define('TALENT_TARIF_MAX', 1000000); }

/**
 * Satuan tagihan yang dikenal, beserta panjang bawaannya dalam menit.
 * Satu layanan boleh menimpa panjangnya lewat 'satuan_menit' di TC_LAYANAN:
 * reminder memakai satuan 'sesi' sepanjang satu hari, sementara test kesetiaan
 * memakai satuan 'sesi' sepanjang satu jam.
 */
const TC_SATUAN_MENIT = ['jam' => 60, 'hari' => 1440, 'sesi' => 60];

/** Satuan tagihan satu layanan. Default 'jam' kalau tidak ditulis di katalog. */
function tarif_satuan(string $kode): string
{
    $L = TC_LAYANAN[$kode] ?? null;
    $satuan = is_array($L) ? (string) ($L['satuan'] ?? 'jam') : 'jam';
    return isset(TC_SATUAN_MENIT[$satuan]) ? $satuan : 'jam';
}

/** Panjang satu satuan tagihan dalam menit, ikut timpaan layanan kalau ada. */
function tarif_satuan_menit(string $kode): int
{
    $L = TC_LAYANAN[$kode] ?? null;
    $timpa = is_array($L) ? (int) ($L['satuan_menit'] ?? 0) : 0;
    if ($timpa > 0) { return $timpa; }
    return TC_SATUAN_MENIT[tarif_satuan($kode)];
}

/**
 * Apakah durasi layanan ini pantas ditulis sebagai jumlah sesi.
 *
 * Syaratnya semua durasinya kelipatan pas dari satu sesi. Reminder lolos
 * (1, 3, 7 hari dari sesi sepanjang sehari), test kesetiaan tidak (ada durasi
 * 30 dan 90 menit dari sesi sepanjang sejam). Kalau dipaksa, dropdownnya
 * berbunyi "0,5 sesi" dan "1,5 sesi", dan itu lebih membingungkan daripada
 * menulis menitnya apa adanya.
 */
function tarif_durasi_pakai_sesi(string $kode): bool
{
    if (tarif_satuan($kode) !== 'sesi') { return false; }
    $satu = tarif_satuan_menit($kode);
    foreach (service_durations($kode) as $menit) {
        if ($satu <= 0 || $menit % $satu !== 0) { return false; }
    }
    return true;
}

/**
 * Nama durasi yang pantas untuk layanan tertentu.
 * Sama dengan duration_label() kecuali untuk layanan yang durasinya memang
 * dihitung per sesi, dan di situ yang ditulis jumlah sesinya.
 */
function durasi_label(int $menit, string $kode): string
{
    if (tarif_durasi_pakai_sesi($kode)) {
        return (int) ($menit / tarif_satuan_menit($kode)) . ' sesi';
    }
    return duration_label($menit);
}

/** "Rp25.000/jam" atau "Rp15.000/hari". */
function format_tarif(int $nilai, string $kode): string
{
    return format_rupiah($nilai) . '/' . tarif_satuan($kode);
}

/**
 * Tarif per jam di profil -> nilai dalam satuan layanan.
 * Untuk layanan harian: tarif per jam dikali 24. Ini bukan pilihan harga baru,
 * melainkan angka yang sudah berlaku selama ini, cuma ditulis ulang.
 */
function tarif_dari_per_jam(int $perJam, string $kode): int
{
    return (int) round($perJam * tarif_satuan_menit($kode) / 60);
}

/** Kebalikannya, dipakai untuk membandingkan antar layanan. */
function tarif_ke_per_jam(int $nilai, string $kode): int
{
    return (int) round($nilai * 60 / tarif_satuan_menit($kode));
}

/** Total harga satu sesi, dihitung langsung dari satuan layanannya. */
function tarif_total(int $nilai, string $kode, int $menit): int
{
    return (int) round($nilai * $menit / tarif_satuan_menit($kode));
}

/**
 * Batas bawah dan atas tarif, dalam satuan layanan.
 *
 * Batasnya TIDAK ikut dikali 24 untuk layanan harian. Kalau dikali, tarif
 * reminder paling murah jadi Rp120.000 sehari, padahal reminder sehari itu
 * beberapa pesan, bukan 24 jam menemani, dan justru layanan inilah yang paling
 * butuh dipasang murah. Yang dijaga batas ini adalah harga satu satuan
 * tagihan, apa pun satuannya.
 *
 * Tarif warisan (dari tarif profil) memang bisa keluar dari batas ini untuk
 * layanan harian, dan itu disengaja: mengubahnya berarti mengubah harga yang
 * sudah berlaku tanpa diminta. Batas ini hanya berlaku untuk angka yang
 * benar-benar diketik seseorang.
 *
 * $kode sengaja tetap ada di tanda tangan walau sekarang tidak dipakai, supaya
 * pemanggilnya tidak perlu diubah kalau suatu hari ada layanan yang butuh
 * batas sendiri.
 */
function tarif_batas(string $kode): array
{
    return [TALENT_TARIF_MIN, TALENT_TARIF_MAX];
}

/**
 * Tarif khusus banyak talent sekaligus: [talent_id => [kode => nilai]].
 * Satu query untuk semua, supaya beranda yang menampilkan 150-an talent tidak
 * menembak database sekali per kartu.
 */
function tarif_peta(PDO $pdo, array $talentIds): array
{
    $ids = [];
    foreach ($talentIds as $id) {
        $id = (int) $id;
        if ($id > 0) { $ids[$id] = true; }
    }
    $ids = array_keys($ids);
    if (!$ids) { return []; }

    $tanya = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare('SELECT talent_id, service_code, tarif FROM talent_tarif_layanan WHERE talent_id IN (' . $tanya . ')');
    $stmt->execute($ids);

    $mentah = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $baris) {
        $kode = (string) $baris['service_code'];
        if (!service_valid($kode)) { continue; }
        $mentah[(int) $baris['talent_id']][$kode] = (int) $baris['tarif'];
    }

    /* Urutannya disamakan dengan urutan katalog, bukan urutan baris di
       database. Tanpa ini urutannya ditentukan MySQL dan bisa berbeda dari
       satu panggilan ke panggilan berikutnya, jadi apa pun yang menampilkan
       atau membandingkan hasilnya jadi tidak bisa ditebak. */
    $out = [];
    foreach ($mentah as $talentId => $tarifnya) {
        $rapi = [];
        foreach (array_keys(TC_LAYANAN) as $kode) {
            if (isset($tarifnya[$kode])) { $rapi[$kode] = $tarifnya[$kode]; }
        }
        $out[$talentId] = $rapi;
    }
    return $out;
}

/** Tarif khusus satu talent: [kode => nilai dalam satuan layanan]. */
function tarif_talent(PDO $pdo, int $talentId): array
{
    $peta = tarif_peta($pdo, [$talentId]);
    return $peta[$talentId] ?? [];
}

/**
 * Tarif yang berlaku untuk satu layanan, dalam satuan layanan itu.
 * Belum diatur sendiri = ikut tarif profil.
 */
function tarif_berlaku(array $khusus, int $tarifDasar, string $kode): int
{
    if (isset($khusus[$kode]) && (int) $khusus[$kode] > 0) {
        return (int) $khusus[$kode];
    }
    return tarif_dari_per_jam($tarifDasar, $kode);
}

/** Semua layanan yang dibuka talent -> tarif berlaku. Urutannya ikut katalog. */
function tarif_semua(array $khusus, int $tarifDasar, array $layanan): array
{
    $out = [];
    foreach (array_keys(TC_LAYANAN) as $kode) {
        if (!in_array($kode, $layanan, true)) { continue; }
        $out[$kode] = tarif_berlaku($khusus, $tarifDasar, $kode);
    }
    return $out;
}

/**
 * Tarif per jam termurah di antara layanan yang dibuka talent, setelah semua
 * diratakan ke per jam. Dipakai untuk mengurutkan dan membandingkan antar
 * talent, bukan untuk ditampilkan apa adanya: lihat tarif_mulai().
 */
function tarif_termurah_per_jam(array $khusus, int $tarifDasar, array $layanan): int
{
    $angka = [];
    foreach (tarif_semua($khusus, $tarifDasar, $layanan) as $kode => $nilai) {
        $angka[] = tarif_ke_per_jam($nilai, $kode);
    }
    return $angka ? min($angka) : $tarifDasar;
}

/**
 * Angka "mulai" yang pantas dipampang di kartu talent.
 *
 * Yang dipilih adalah layanan per jam yang paling murah, BUKAN yang paling
 * murah setelah diratakan ke per jam. Bedanya penting: reminder Rp15.000
 * sehari itu setara Rp625 per jam, dan kalau angka itu yang dipampang, kartunya
 * berbunyi "mulai Rp625/jam" padahal tidak ada satu pun yang bisa dipesan
 * sejam seharga itu. Layanan harian baru dipakai kalau talent memang tidak
 * membuka satu pun layanan per jam.
 *
 * 'beda' menandai apakah tarif antar layanannya memang berbeda-beda. Kalau
 * semuanya sama, kata "mulai" cuma bikin ragu tanpa menambah informasi.
 *
 * @return array{kode: string, nilai: int, satuan: string, teks: string, beda: bool}
 */
function tarif_mulai(array $khusus, int $tarifDasar, array $layanan): array
{
    $semua = tarif_semua($khusus, $tarifDasar, $layanan);
    if (!$semua) {
        return ['kode' => 'chat', 'nilai' => $tarifDasar, 'satuan' => 'jam',
                'teks' => format_tarif($tarifDasar, 'chat'), 'beda' => false];
    }

    $perJam = [];
    $jamSaja = [];
    foreach ($semua as $kode => $nilai) {
        $perJam[] = tarif_ke_per_jam($nilai, $kode);
        if (tarif_satuan($kode) === 'jam') { $jamSaja[$kode] = $nilai; }
    }

    $pilihan = $jamSaja ?: $semua;
    $nilaiPilih = min($pilihan);
    $kodePilih  = (string) array_search($nilaiPilih, $pilihan, true);

    return [
        'kode'   => $kodePilih,
        'nilai'  => $nilaiPilih,
        'satuan' => tarif_satuan($kodePilih),
        'teks'   => format_tarif($nilaiPilih, $kodePilih),
        'beda'   => count(array_unique($perJam)) > 1,
    ];
}

/**
 * Simpan tarif khusus per layanan.
 *
 * Kolom yang dikosongkan berarti "ikut tarif profil", jadi barisnya dihapus,
 * bukan disimpan nol. Layanan yang tidak lagi dibuka talent ikut dibuang,
 * supaya angka lama tidak muncul lagi diam-diam waktu layanannya dibuka ulang.
 *
 * Semua baris ditulis ulang di dalam satu transaksi. Kalau ada satu yang gagal,
 * tidak ada yang berubah sama sekali.
 *
 * Dipisah jadi dua: periksa_tarif_layanan() memvalidasi tanpa menyentuh
 * database, simpan_tarif_layanan() menulis. Pemanggil yang perlu memeriksa
 * dulu sebelum mengubah hal lain (dashboard talent menyimpan daftar layanan
 * dan tarifnya sekaligus) memakai yang pertama.
 *
 * @return array{errors: string[], tarif: array<string,int>}
 */
function periksa_tarif_layanan(array $masukan, array $layananAktif): array
{
    $errors = [];
    $bersih = [];

    foreach ($layananAktif as $kode) {
        if (!service_valid($kode)) { continue; }
        $mentah = preg_replace('/[^0-9]/', '', (string) ($masukan[$kode] ?? ''));
        if ($mentah === '' || (int) $mentah === 0) { continue; }

        $nilai = (int) $mentah;
        [$min, $max] = tarif_batas($kode);
        if ($nilai < $min || $nilai > $max) {
            $errors[] = 'Tarif ' . service_label($kode, false) . ' harus antara '
                . format_rupiah($min) . ' dan ' . format_rupiah($max)
                . ' per ' . tarif_satuan($kode) . '.';
            continue;
        }
        $bersih[$kode] = $nilai;
    }

    return ['errors' => $errors, 'tarif' => $bersih];
}

/**
 * Simpan tarif khusus per layanan. Lihat periksa_tarif_layanan() untuk aturannya.
 */
function simpan_tarif_layanan(PDO $pdo, int $talentId, array $masukan, array $layananAktif): array
{
    $uji = periksa_tarif_layanan($masukan, $layananAktif);
    if ($uji['errors']) {
        return ['success' => false, 'errors' => $uji['errors'], 'tarif' => []];
    }
    $simpan = $uji['tarif'];

    try {
        $pdo->beginTransaction();
        $pdo->prepare('DELETE FROM talent_tarif_layanan WHERE talent_id = ?')->execute([$talentId]);
        if ($simpan) {
            $ins = $pdo->prepare('INSERT INTO talent_tarif_layanan (talent_id, service_code, tarif) VALUES (?, ?, ?)');
            foreach ($simpan as $kode => $nilai) {
                $ins->execute([$talentId, $kode, $nilai]);
            }
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        return ['success' => false, 'errors' => ['Tarif gagal disimpan. Coba lagi sebentar lagi.'], 'tarif' => []];
    }

    return ['success' => true, 'errors' => [], 'tarif' => $simpan];
}
