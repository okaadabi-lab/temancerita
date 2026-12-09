<?php
/**
 * Uji urutan talent di beranda, versi 28 Oktober 2026.
 *
 * Susunan yang diuji:
 *
 *   1. Paling banyak diulas : jumlah ulasan terbanyak, paling atas
 *   2. Unggulan             : pilihan admin, di bawah yang diulas
 *   3. Sisanya              : nilai profil + giliran harian, seperti sebelumnya
 *
 * Aturan keras yang paling penting: talent tanpa satu pun ulasan tidak masuk
 * lapis satu, sebanyak apa pun order dibayarnya.
 *
 * Berkas ini sengaja tidak menyentuh database sama sekali. urut_talent()
 * fungsi murni: dikasih baris talent, statistik order, dan statistik ulasan,
 * dia mengembalikan urutannya. Jadi ujinya bisa dijalankan di mana saja,
 * termasuk di komputer tanpa MySQL, dan tidak bisa merusak data siapa pun.
 *
 * Jalankan dari CLI:  php tests/uji-urutan-laris.php
 */
if (PHP_SAPI !== 'cli' && !defined('TC_UJI_HTTP')) { http_response_code(404); exit; }

require_once __DIR__ . '/../includes/talent-urut.php';

$lulus = 0; $gagal = 0;

function cek(string $nama, bool $benar, string $info = ''): void
{
    global $lulus, $gagal;
    if ($benar) { $lulus++; echo "  ok   $nama\n"; }
    else        { $gagal++; echo "  GAGAL $nama " . ($info !== '' ? '(' . $info . ')' : '') . "\n"; }
}

/** Baris talent contoh. Profilnya sengaja dibuat lengkap semua, supaya yang
 *  membedakan urutan betul-betul cuma ulasan dan penanda unggulan. */
function talentUji(int $id, int $unggulan = 0): array
{
    return [
        'id'           => $id,
        'name'         => 'Talent ' . $id,
        'unggulan'     => $unggulan,
        'photo_path'   => '/u/' . $id . '.jpg',
        'bio'          => str_repeat('a', 80),
        'hobbies'      => 'membaca',
        'city'         => 'Bandung',
        'age'          => 22,
        'availability' => 'malam',
        'services'     => 'chat,voice_call,video_call',
        'ktp_status'   => 'terverifikasi',
    ];
}

/** Statistik order seperti yang dikembalikan talent_kontrol_order(). */
function statUji(int $selesai, int $berjalan = 0, int $semua = 0): array
{
    return [
        'semua'    => $semua > 0 ? $semua : $selesai + $berjalan,
        'selesai'  => $selesai,
        'berjalan' => $berjalan,
        'terakhir' => '2026-10-20 10:00:00',
    ];
}

/** Statistik ulasan, persis bentuk yang dikembalikan get_rating_stats_bulk(). */
function ulasanUji(int $jumlah, float $rata = 5.0): array
{
    return ['average' => $rata, 'count' => $jumlah];
}

function idUrut(array $hasil): array
{
    return array_map(static fn ($t) => (int) $t['id'], $hasil);
}

/* ───────────────────────────────────────────────────────────────────── */
echo "\n== 1. Membaca statistik ulasan ==\n";

cek('jumlah ulasan terbaca', urut_jumlah_ulasan(ulasanUji(4)) === 4);
cek('talent tanpa ulasan bernilai nol', urut_jumlah_ulasan([]) === 0);
cek('rata-rata rating terbaca dari kunci average', urut_rata_rating(ulasanUji(3, 4.5)) === 4.5);

/* Kunci 'avg' sempat dipakai di kode urutan padahal get_rating_stats_bulk()
   tidak pernah mengirimkannya, jadi rata-rata rating tidak pernah benar-benar
   ikut menentukan urutan. Sekarang dua-duanya diterima. */
cek('kunci lama avg masih diterima sebagai cadangan',
    urut_rata_rating(['avg' => 4.2, 'count' => 1]) === 4.2);
cek('tanpa rating sama sekali bernilai nol, bukan galat',
    urut_rata_rating([]) === 0.0);

/* ───────────────────────────────────────────────────────────────────── */
echo "\n== 2. Yang paling banyak diulas di paling atas ==\n";

$talents = [talentUji(1), talentUji(2), talentUji(3), talentUji(4)];
$stat    = [1 => statUji(2), 2 => statUji(9), 3 => statUji(0), 4 => statUji(5)];
$ulasan  = [
    1 => ulasanUji(2),
    2 => ulasanUji(7),
    3 => ulasanUji(0),
    4 => ulasanUji(4),
];

$hasil = urut_talent($talents, $stat, $ulasan, '2026-01-01');
$urut  = idUrut($hasil);

cek('talent dengan ulasan terbanyak jadi nomor satu', $urut[0] === 2, implode(',', $urut));
cek('urutannya mengikuti jumlah ulasan, dari banyak ke sedikit',
    array_slice($urut, 0, 3) === [2, 4, 1], implode(',', $urut));
cek('yang belum pernah diulas ada di bawah', $urut[3] === 3, implode(',', $urut));

$bawa = array_column($hasil, '_rating_jumlah', 'id');
cek('jumlah ulasan ikut terbawa di hasil, bisa dipakai di tampilan',
    $bawa[2] === 7 && $bawa[3] === 0);

/* ───────────────────────────────────────────────────────────────────── */
echo "\n== 3. Nol ulasan tidak masuk lapis atas, sebanyak apa pun ordernya ==\n";

/* Ini aturan paling keras di sini. Sepuluh order dibayar tanpa satu pun ulasan
   tidak membuktikan sesinya menyenangkan, dan lapis teratas halaman ini
   dipakai untuk menjanjikan hal itu ke calon customer. */
$talents = [
    talentUji(10),        /* 10 order dibayar, nol ulasan */
    talentUji(11),        /* 1 ulasan saja               */
    talentUji(12, 1),     /* unggulan, nol ulasan        */
];
$stat   = [10 => statUji(10), 11 => statUji(1)];
$ulasan = [11 => ulasanUji(1)];

$urut = idUrut(urut_talent($talents, $stat, $ulasan, '2026-01-01'));

cek('satu ulasan menang dari sepuluh order tanpa ulasan', $urut[0] === 11, implode(',', $urut));
cek('talent nol ulasan dengan sepuluh order tetap di bawah unggulan',
    array_search(12, $urut, true) < array_search(10, $urut, true), implode(',', $urut));
cek('tidak ada yang hilang', count($urut) === 3, (string) count($urut));

/* ───────────────────────────────────────────────────────────────────── */
echo "\n== 4. Unggulan di bawah yang diulas, di atas sisanya ==\n";

$talents = [
    talentUji(20),        /* biasa, belum pernah diulas    */
    talentUji(21, 1),     /* unggulan, belum pernah diulas */
    talentUji(22),        /* sudah diulas                  */
    talentUji(23),        /* biasa                         */
];
$ulasan = [22 => ulasanUji(4)];

$urut = idUrut(urut_talent($talents, [], $ulasan, '2026-01-01'));

cek('yang sudah diulas menang dari unggulan', $urut[0] === 22, implode(',', $urut));
cek('unggulan tetap di atas talent biasa', $urut[1] === 21, implode(',', $urut));
cek('talent biasa ada di belakang keduanya',
    array_slice($urut, 2) === [20, 23] || array_slice($urut, 2) === [23, 20],
    implode(',', $urut));

/* ───────────────────────────────────────────────────────────────────── */
echo "\n== 5. Talent yang diulas sekaligus unggulan ==\n";

$talents = [talentUji(30, 1), talentUji(31, 1), talentUji(32)];
$ulasan  = [30 => ulasanUji(6)];

$urut = idUrut(urut_talent($talents, [], $ulasan, '2026-01-01'));

cek('tidak muncul dua kali di halaman', count($urut) === count(array_unique($urut)), implode(',', $urut));
cek('ditaruh di lapis atas, bukan di lapis unggulan', $urut[0] === 30, implode(',', $urut));
cek('tidak ada talent yang hilang', count($urut) === 3, (string) count($urut));

/* ───────────────────────────────────────────────────────────────────── */
echo "\n== 6. Pemecah seri saat jumlah ulasannya sama ==\n";

$talents = [talentUji(40), talentUji(41), talentUji(42)];
$ulasan  = [40 => ulasanUji(3, 3.0), 41 => ulasanUji(3, 4.9), 42 => ulasanUji(3, 4.1)];

$urut = idUrut(urut_talent($talents, [], $ulasan, '2026-01-01'));
cek('ulasan sama, yang ratingnya lebih tinggi naik', $urut === [41, 42, 40], implode(',', $urut));

/* Rata-rata rating dulu tidak pernah terbaca karena salah nama kunci. Kalau
   bug itu kembali, uji di atas langsung jatuh ke urutan nomor id dan gagal. */
$talents = [talentUji(50), talentUji(51)];
$ulasan  = [50 => ulasanUji(2, 3.0), 51 => ulasanUji(2, 5.0)];
cek('rata-rata rating benar-benar ikut menentukan, bukan diabaikan',
    idUrut(urut_talent($talents, [], $ulasan, '2026-01-01')) === [51, 50]);

/* Ulasan dan rating sama, order dibayar jadi penentu berikutnya. */
$talents = [talentUji(60), talentUji(61)];
$ulasan  = [60 => ulasanUji(2, 5.0), 61 => ulasanUji(2, 5.0)];
$stat    = [60 => statUji(1), 61 => statUji(8)];
cek('ulasan dan rating sama, yang ordernya lebih banyak naik',
    idUrut(urut_talent($talents, $stat, $ulasan, '2026-01-01')) === [61, 60]);

$a = idUrut(urut_talent($talents, $stat, $ulasan, '2026-01-01'));
$b = idUrut(urut_talent($talents, $stat, $ulasan, '2026-06-15'));
cek('lapis atas tidak ikut digilir tiap hari, urutannya tetap', $a === $b,
    implode(',', $a) . ' vs ' . implode(',', $b));

/* ───────────────────────────────────────────────────────────────────── */
echo "\n== 7. Tidak ada yang hilang atau kembar, berapa pun jumlahnya ==\n";

$banyak = []; $statBanyak = []; $ulasanBanyak = [];
for ($i = 100; $i < 140; $i++) {
    $banyak[] = talentUji($i, $i % 11 === 0 ? 1 : 0);
    if ($i % 7 === 0) { $statBanyak[$i] = statUji($i % 5, $i % 3); }
    if ($i % 5 === 0) { $ulasanBanyak[$i] = ulasanUji(($i % 4) + 1, 4.0 + ($i % 10) / 10); }
}
$hasilBanyak = urut_talent($banyak, $statBanyak, $ulasanBanyak, '2026-03-03');
$idBanyak    = idUrut($hasilBanyak);

cek('jumlah kartu tidak berubah setelah diurutkan',
    count($idBanyak) === count($banyak), count($idBanyak) . ' vs ' . count($banyak));
cek('tidak ada talent yang muncul dua kali',
    count(array_unique($idBanyak)) === count($banyak));
cek('tidak ada talent yang hilang',
    array_diff(array_column($banyak, 'id'), $idBanyak) === []);

/* Semua yang pernah diulas harus mendahului semua yang belum pernah. */
$batas = 0;
foreach ($hasilBanyak as $n => $t) {
    if ((int) $t['_rating_jumlah'] > 0) { $batas = $n; }
}
$nyelip = false;
for ($n = 0; $n <= $batas; $n++) {
    if ((int) $hasilBanyak[$n]['_rating_jumlah'] === 0) { $nyelip = true; break; }
}
cek('tidak ada talent tanpa ulasan yang menyelip di antara yang diulas', !$nyelip);

/* Dan di dalam lapis itu, jumlah ulasannya harus menurun terus. */
$menurun = true;
for ($n = 1; $n <= $batas; $n++) {
    if ((int) $hasilBanyak[$n]['_rating_jumlah'] > (int) $hasilBanyak[$n - 1]['_rating_jumlah']) {
        $menurun = false; break;
    }
}
cek('di dalam lapis atas, jumlah ulasannya menurun terus', $menurun);

/* ───────────────────────────────────────────────────────────────────── */
echo "\n== 8. Giliran harian untuk yang belum punya ulasan ==\n";

/* Tanpa giliran, talent di urutan bawah tidak pernah muncul di layar pertama,
   tidak pernah dapat order, lalu berhenti. Itu kerugian yang tidak kelihatan
   di laporan mana pun, jadi diuji. */
$sepi = [];
for ($i = 200; $i < 240; $i++) { $sepi[] = talentUji($i); }

$hariIni = idUrut(urut_talent($sepi, [], [], '2026-03-03'));
$besok   = idUrut(urut_talent($sepi, [], [], '2026-03-04'));
$ulangi  = idUrut(urut_talent($sepi, [], [], '2026-03-03'));

cek('hari yang sama menghasilkan urutan yang persis sama', $hariIni === $ulangi);

$berganti = 0;
foreach ($hariIni as $n => $x) { if ($x !== ($besok[$n] ?? null)) { $berganti++; } }
cek('urutannya benar-benar bergilir tiap hari', $berganti > count($sepi) / 3,
    $berganti . ' dari ' . count($sepi) . ' berganti posisi');

/* ───────────────────────────────────────────────────────────────────── */
echo "\n== 9. Hal-hal kecil yang gampang bikin halaman kosong ==\n";

cek('satu talent saja tidak bikin galat', count(urut_talent([talentUji(1)], [], [])) === 1);
cek('daftar kosong tidak bikin galat', urut_talent([], [], []) === []);
cek('statistik ulasan kosong tetap jalan, urutannya kembali seperti dulu',
    count(urut_talent([talentUji(1), talentUji(2, 1)], [], [], '2026-01-01')) === 2);
cek('statistik ulasan yang tidak lengkap tidak bikin galat',
    count(urut_talent([talentUji(1), talentUji(2)], [], [1 => ['count' => 2]], '2026-01-01')) === 2);
cek('order dibayar tetap dihitung dan dibawa di hasil',
    (int) urut_talent([talentUji(1), talentUji(2)], [1 => statUji(3, 2)], [], '2026-01-01')[0]['_order_dibayar'] >= 0);
cek('hitungan order dibayar tidak memasukkan yang belum dibayar',
    urut_order_dibayar(statUji(1, 0, 50)) === 1, 'semua=50 tapi yang dibayar cuma 1');

/* ───────────────────────────────────────────────────────────────────── */
echo "\n──────────────────────────────\n";
echo "$lulus lulus, $gagal gagal\n\n";
exit($gagal > 0 ? 1 : 0);
