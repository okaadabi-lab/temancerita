<?php
/**
 * Saringan halaman Rental Pacar (17 Nov 2026): kelompok umur, kota, dan
 * jenis kelamin. Dipakai halaman publik rental-offline.php dan halaman admin
 * Rental Pacar, supaya batas umurnya sama persis di kedua tempat.
 *
 * Kelompok umur ditulis seperti yang diminta pemilik (18-25, 25-30, 30-45),
 * tapi batasnya tidak tumpang tindih: umur 25 masuk 18-25, umur 30 masuk
 * 25-30. Kalau tidak begitu, talent umur 25 muncul di dua kelompok.
 */

const RENTAL_UMUR = [
    '18-25' => ['min' => 18, 'maks' => 25, 'label' => '18–25'],
    '25-30' => ['min' => 26, 'maks' => 30, 'label' => '25–30'],
    '30-45' => ['min' => 31, 'maks' => 45, 'label' => '30–45'],
];

const RENTAL_GENDER = [
    'P' => 'Perempuan',
    'L' => 'Laki-laki',
];

/** Kelompok umur seorang talent, atau string kosong kalau di luar semua kelompok. */
function rental_kelompok_umur(int $umur): string
{
    foreach (RENTAL_UMUR as $kunci => $k) {
        if ($umur >= $k['min'] && $umur <= $k['maks']) {
            return $kunci;
        }
    }
    return '';
}

/**
 * Bersihkan saringan dari $_GET. Nilai yang tidak dikenal diabaikan, bukan
 * ditolak, supaya tautan lama atau yang diketik tangan tetap membuka halaman.
 *
 * @return array{umur:string, gender:string, kota:string}
 */
function rental_saring_dari(array $q): array
{
    $teks = static fn ($v): string => is_string($v) ? $v : '';
    $umur = $teks($q['umur'] ?? '');
    $gender = strtoupper($teks($q['gender'] ?? ''));
    $kota = trim(preg_replace('/\s+/u', ' ', $teks($q['kota'] ?? '')) ?? '');
    return [
        'umur' => isset(RENTAL_UMUR[$umur]) ? $umur : '',
        'gender' => isset(RENTAL_GENDER[$gender]) ? $gender : '',
        'kota' => mb_substr($kota, 0, 60),
    ];
}

/**
 * Cocokkan satu talent dengan saringan. Kota dicocokkan sebagian dan tanpa
 * peduli huruf besar kecil, jadi "jak" menemukan Jakarta Selatan dan Jakarta
 * Timur sekaligus.
 */
function rental_cocok(array $t, array $s): bool
{
    if ($s['umur'] !== '' && rental_kelompok_umur((int) ($t['age'] ?? 0)) !== $s['umur']) {
        return false;
    }
    if ($s['gender'] !== '' && strtoupper((string) ($t['gender'] ?? '')) !== $s['gender']) {
        return false;
    }
    if ($s['kota'] !== '' && mb_stripos((string) ($t['city'] ?? ''), $s['kota']) === false) {
        return false;
    }
    return true;
}

/**
 * Nama kota dirapikan untuk tampilan: tiap kata diawali huruf besar
 * ("jakarta selatan" jadi "Jakarta Selatan"), kecuali kata sambung kecil
 * seperti "dan". Datanya di database tidak diubah, hanya tampilannya.
 */
function rental_rapikan_kota(string $kota): string
{
    $kota = trim(preg_replace('/\s+/u', ' ', $kota) ?? '');
    $kecil = ['dan', 'di', 'ke', 'atau'];
    $kata = explode(' ', mb_strtolower($kota));
    foreach ($kata as $i => $k) {
        if ($i > 0 && in_array($k, $kecil, true)) {
            continue;
        }
        $kata[$i] = preg_replace_callback('/^(\(?)(\p{L})/u', static fn ($m) => $m[1] . mb_strtoupper($m[2]), $k) ?? $k;
    }
    return implode(' ', $kata);
}

/**
 * Daftar kota unik beserta jumlah talentnya. Diurutkan dari yang talentnya
 * paling banyak (permintaan pemilik 17 Nov 2026: Bogor 4 di depan), lalu
 * abjad untuk jumlah yang sama. Beda huruf besar kecil dianggap kota sama.
 */
function rental_daftar_kota(array $talents): array
{
    $kota = [];
    foreach ($talents as $t) {
        $c = trim(preg_replace('/\s+/u', ' ', (string) ($t['city'] ?? '')) ?? '');
        if ($c === '') {
            continue;
        }
        $kunci = mb_strtolower($c);
        if (!isset($kota[$kunci])) {
            $kota[$kunci] = ['nama' => rental_rapikan_kota($c), 'jumlah' => 0];
        }
        $kota[$kunci]['jumlah']++;
    }
    uasort($kota, static fn ($a, $b) => [$b['jumlah'], mb_strtolower($a['nama'])] <=> [$a['jumlah'], mb_strtolower($b['nama'])]);
    return array_values($kota);
}
