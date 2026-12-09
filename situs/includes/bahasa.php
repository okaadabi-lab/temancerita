<?php
/**
 * Sakelar bahasa: Indonesia (bawaan) dan Inggris, khusus halaman customer.
 *
 * Halamannya tidak ditulis ulang. Di mode Inggris seluruh HTML yang dicetak
 * halaman ditampung dulu, lalu diterjemahkan sekali jalan sebelum dikirim:
 *
 *   1. Kalimat utuh dicocokkan ke kamus, termasuk kalimat yang dipecah tag
 *      sebaris seperti <strong>, <a>, atau <br>. Dengan begitu susunan kata
 *      Inggrisnya bisa berbeda dari aslinya.
 *   2. Kalau kalimat utuhnya tidak ada, tiap potongan teks dicocokkan sendiri.
 *   3. Teks yang memuat angka (jumlah talent, umur, harga, durasi) dicari
 *      lewat kamus angka: angkanya diganti # dulu, lalu dikembalikan.
 *   4. Pola khusus untuk teks yang memuat nama, misalnya "tentang Nadia".
 *   5. Atribut yang dibaca orang ikut diterjemahkan: placeholder, title,
 *      aria-label, alt, value tombol, meta deskripsi, data yang dibaca
 *      jendela foto, dan pesan WhatsApp yang sudah terisi di tautan wa.me.
 *
 * Isi <script>, <style>, <textarea>, <pre>, <svg>, dan elemen bertanda
 * translate="no" tidak disentuh. JSON-LD diterjemahkan nilai teksnya.
 *
 * Nama, kota, bio, hobi, dan ulasan yang ditulis orang tidak ada di kamus,
 * jadi dengan sendirinya dibiarkan apa adanya.
 *
 * Teks yang baru dibuat JavaScript setelah halaman terbuka diterjemahkan di
 * browser oleh assets/js/bahasa.js dengan kamus yang sama (bahasa-kamus.php).
 *
 * Mode Indonesia tidak menyentuh apa pun. Selama pengunjung tidak memilih
 * EN, keluaran halaman sama persis dengan sebelum fitur ini ada, kecuali
 * tombol ID/EN dan tautan hreflang di kepala halaman.
 *
 * Kamusnya ada di includes/bahasa/en.php.
 */

const BAHASA_KUKI = 'tc_bahasa';

/* Tombol ID/EN dan tautan hreflang tampil di semua halaman customer.
   Kalau suatu saat perlu disembunyikan lagi, ubah jadi false: versi Inggris
   tetap bisa dibuka lewat ?lang=en, hanya tombol dan hreflang yang hilang. */
const BAHASA_TAYANG = true;

/* Berkas di akar situs yang punya versi Inggris. Dashboard talent, halaman
   pendaftaran talent, tes talent, dan panel admin sengaja tetap Indonesia. */
const BAHASA_HALAMAN_EN = [
    'index.php', 'talent.php', 'rental-offline.php', 'rental-pacar-kondangan.php',
    'apa-itu-sleep-call.php', 'apakah-jasa-teman-ngobrol-aman.php', 'pacar-virtual.php',
    'susah-tidur-overthinking.php', 'tarif-sleep-call.php', 'teman-curhat-online.php',
    'teman-ngobrol-malam.php', 'teman-ngobrol-online.php', 'kebijakan-privasi.php',
    'masuk.php', 'register-customer.php', 'forgot-password.php', 'verify-otp.php',
    'dashboard-customer.php', 'create-order.php', 'pesanan-dibuat.php', 'ulasan.php',
];

/* Tag sebaris: tetap dianggap bagian dari kalimat yang sama. Tag lain
   (p, div, li, button, label, option, img, input, dan seterusnya) memutus
   kalimat. <img> sengaja memutus karena alamatnya membawa ?v= yang berubah. */
const BAHASA_TAG_SEBARIS = [
    'a', 'abbr', 'b', 'bdi', 'bdo', 'br', 'cite', 'code', 'data', 'dfn', 'em', 'i', 'kbd',
    'mark', 'q', 's', 'samp', 'small', 'span', 'strong', 'sub', 'sup', 'time', 'u', 'var', 'wbr',
];

const BAHASA_TAG_KOSONG = [
    'area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'source', 'track', 'wbr',
];

/* Atribut data-* yang dibaca JavaScript lalu ditampilkan apa adanya. */
const BAHASA_ATRIBUT_DATA = [
    'data-ket' => 'teks',
    'data-tarif' => 'teks',
    'data-layanan' => 'pipa',
    'data-tarif-rinci' => 'json',
    'data-label' => 'teks',
    'data-teks' => 'teks',
    'data-judul' => 'teks',
];

/* ------------------------------------------------------------------ */
/* Bahasa yang sedang dipakai                                          */
/* ------------------------------------------------------------------ */

/** Nama berkas halaman yang sedang berjalan, hanya kalau berkasnya ada di akar situs. */
function bahasa_skrip(): string
{
    $f = (string) ($_SERVER['SCRIPT_FILENAME'] ?? '');
    if ($f === '') {
        return '';
    }
    $akar = realpath(__DIR__ . '/..');
    $dir = realpath(dirname($f));
    if ($akar === false || $dir === false || $dir !== $akar) {
        return '';
    }
    return basename($f);
}

function bahasa_halaman_boleh(): bool
{
    return in_array(bahasa_skrip(), BAHASA_HALAMAN_EN, true);
}

/**
 * Pilihan pengunjung: ?lang=en|id menang, lalu kuki. Pilihan lewat ?lang
 * disimpan setahun supaya halaman berikutnya ikut bahasa yang sama.
 * Halaman yang tidak punya versi Inggris selalu 'id'.
 */
function bahasa_aktif(): string
{
    if (array_key_exists('__bahasa_paksa', $GLOBALS) && $GLOBALS['__bahasa_paksa'] !== null) {
        return $GLOBALS['__bahasa_paksa'];
    }
    static $kode = null;
    if ($kode !== null) {
        return $kode;
    }
    $minta = strtolower(trim((string) ($_GET['lang'] ?? '')));
    if ($minta === 'en' || $minta === 'id') {
        bahasa_simpan_kuki($minta);
        $pilih = $minta;
    } else {
        $pilih = (($_COOKIE[BAHASA_KUKI] ?? '') === 'en') ? 'en' : 'id';
    }
    $kode = ($pilih === 'en' && bahasa_halaman_boleh()) ? 'en' : 'id';
    return $kode;
}

function bahasa_en(): bool
{
    return bahasa_aktif() === 'en';
}

/** Pilihan pengunjung apa adanya (tanpa melihat halaman), untuk tombol. */
function bahasa_pilihan(): string
{
    $minta = strtolower(trim((string) ($_GET['lang'] ?? '')));
    if ($minta === 'en' || $minta === 'id') {
        return $minta;
    }
    return (($_COOKIE[BAHASA_KUKI] ?? '') === 'en') ? 'en' : 'id';
}

/** Untuk uji: paksa bahasa tertentu. null mengembalikan ke deteksi biasa. */
function bahasa_paksa(?string $kode): void
{
    $GLOBALS['__bahasa_paksa'] = $kode;
}

function bahasa_simpan_kuki(string $kode): void
{
    $_COOKIE[BAHASA_KUKI] = $kode;
    if (headers_sent()) {
        return;
    }
    setcookie(BAHASA_KUKI, $kode, [
        'expires' => time() + 31536000,
        'path' => '/',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

/**
 * Dipanggil paling awal di header.php. Di mode Inggris seluruh keluaran
 * halaman ditampung lalu diterjemahkan saat halaman selesai.
 */
function bahasa_mulai(): void
{
    static $sudah = false;
    if ($sudah) {
        return;
    }
    $sudah = true;
    bahasa_aktif();
    if (!bahasa_en()) {
        return;
    }
    if (!headers_sent()) {
        header('Content-Language: en');
        header('Vary: Cookie', false);
    }
    ob_start('bahasa_saring_keluaran');
}

/** Penampung keluaran. Kalau penerjemah gagal, halaman aslinya yang dikirim. */
function bahasa_saring_keluaran(string $isi, int $fase = 0): string
{
    try {
        $hasil = bahasa_html($isi);
        bahasa_simpan_sisa();
        return bahasa_sisip_asli($hasil);
    } catch (Throwable $e) {
        error_log('bahasa: ' . $e->getMessage() . ' @' . basename($e->getFile()) . ':' . $e->getLine());
        return $isi;
    }
}

/**
 * Tulisan orang yang sengaja tidak diterjemahkan di halaman ini dititipkan ke
 * browser, supaya assets/js/bahasa.js juga tidak menyentuhnya saat menyapu
 * halaman. Disisipkan sebelum </body>; halaman tanpa tulisan orang tidak
 * berubah sama sekali.
 */
function bahasa_sisip_asli(string $html): string
{
    $asli = array_keys($GLOBALS['__bahasa_asli'] ?? []);
    $GLOBALS['__bahasa_asli'] = [];
    $posisi = strripos($html, '</body>');
    if (!$asli || $posisi === false) {
        return $html;
    }
    $json = json_encode(array_values(array_map('strval', $asli)), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
    if ($json === false) {
        return $html;
    }
    return substr($html, 0, $posisi) . '<script type="application/json" id="tc-isi-asli">' . $json . "</script>\n" . substr($html, $posisi);
}

/* ------------------------------------------------------------------ */
/* Kamus                                                                */
/* ------------------------------------------------------------------ */

function bahasa_berkas_kamus(): string
{
    return __DIR__ . '/bahasa/en.php';
}

function bahasa_versi(): string
{
    $a = (int) @filemtime(bahasa_berkas_kamus());
    $b = (int) @filemtime(__DIR__ . '/../assets/js/bahasa.js');
    return (string) max($a, $b, (int) @filemtime(__FILE__));
}

/**
 * Kamus siap pakai:
 *   teks  => kalimat Indonesia (sudah dirapikan) => Inggris
 *   angka => kalimat dengan # di tempat angka => Inggris dengan #
 *   pola  => [[regex tanpa pembatas, flag, ganti], ...]
 */
function bahasa_kamus(): array
{
    static $K = null;
    if ($K !== null) {
        return $K;
    }
    $f = bahasa_berkas_kamus();
    $data = is_file($f) ? (require $f) : [];
    if (!is_array($data)) {
        $data = [];
    }
    $teks = [];
    foreach (['umum', 'halaman', 'klien'] as $bagian) {
        foreach ((array) ($data[$bagian] ?? []) as $id => $en) {
            $teks[bahasa_normal((string) $id)] = (string) $en;
        }
    }
    $angka = [];
    foreach (['angka', 'halaman_angka'] as $bagian) {
        foreach ((array) ($data[$bagian] ?? []) as $id => $en) {
            $angka[bahasa_normal((string) $id)] = (string) $en;
        }
    }
    $pola = [];
    foreach ((array) ($data['pola'] ?? []) as $p) {
        if (!is_array($p) || count($p) < 2) {
            continue;
        }
        $pola[] = [(string) $p[0], (string) ($p[2] ?? ''), (string) $p[1]];
    }
    $K = ['teks' => $teks, 'angka' => $angka, 'pola' => $pola];
    return $K;
}

/** Bagian kamus yang dikirim ke browser (tanpa kalimat panjang halaman). */
function bahasa_kamus_klien(): array
{
    $f = bahasa_berkas_kamus();
    $data = is_file($f) ? (require $f) : [];
    $teks = [];
    foreach (['umum', 'klien'] as $bagian) {
        foreach ((array) ($data[$bagian] ?? []) as $id => $en) {
            $teks[bahasa_normal((string) $id)] = (string) $en;
        }
    }
    $angka = [];
    foreach ((array) ($data['angka'] ?? []) as $id => $en) {
        $angka[bahasa_normal((string) $id)] = (string) $en;
    }
    $pola = [];
    foreach ((array) ($data['pola'] ?? []) as $p) {
        if (is_array($p) && count($p) >= 2) {
            $pola[] = [(string) $p[0], (string) ($p[2] ?? ''), (string) $p[1]];
        }
    }
    return ['t' => $teks, 'a' => $angka, 'p' => $pola];
}

/** Spasi apa pun (termasuk baris baru dan nbsp) jadi satu spasi. */
function bahasa_normal(string $s): string
{
    $s = str_replace("\xC2\xA0", ' ', $s);
    return trim((string) preg_replace('/\s+/u', ' ', $s));
}

/**
 * Tulisan orang yang tampil di halaman customer: bio dan hobi talent, serta
 * isi ulasan. Teks yang persis sama dengan salah satunya tidak disentuh sama
 * sekali, supaya kamus pola tidak mengubah sebagian kalimat orang (bio
 * "Halo semua, aku ..." tetap utuh, bukan jadi "Hi semua, aku ...").
 *
 * Hanya teks panjang (12 huruf ke atas, lebih dari satu kata) yang dijaga,
 * supaya hobi pendek seperti "Musik" tidak ikut menahan label saringan yang
 * kebetulan sama. Nama dan kota tidak perlu: tidak ada kamus yang cocok.
 */
function bahasa_isi_orang(): array
{
    static $isi = null;
    if ($isi !== null) {
        return $isi;
    }
    $isi = [];
    if (!function_exists('temancerita_db')) {
        return $isi;
    }
    $tambah = static function (string $v) use (&$isi): void {
        foreach (array_merge([$v], preg_split('/\R+/u', $v) ?: []) as $b) {
            $b = bahasa_normal($b);
            if (mb_strlen($b) >= 12 && strpos($b, ' ') !== false) {
                $isi[$b] = true;
            }
        }
    };
    try {
        $pdo = temancerita_db();
        foreach ($pdo->query("SELECT hobbies, bio FROM talents WHERE is_approved = 1 AND is_active = 1 AND arsip_pada IS NULL")->fetchAll(PDO::FETCH_ASSOC) as $t) {
            $tambah((string) ($t['hobbies'] ?? ''));
            $tambah((string) ($t['bio'] ?? ''));
        }
        foreach ($pdo->query("SELECT comment FROM ratings WHERE comment IS NOT NULL AND comment <> ''")->fetchAll(PDO::FETCH_COLUMN) as $c) {
            $tambah((string) $c);
        }
    } catch (Throwable $e) {
        error_log('bahasa: isi orang tidak terbaca: ' . $e->getMessage());
    }
    return $isi;
}

/** Apakah teks (sudah dirapikan) tulisan orang. Yang cocok dicatat untuk browser. */
function bahasa_milik_orang(string $s): bool
{
    if (!isset(bahasa_isi_orang()[$s])) {
        return false;
    }
    $GLOBALS['__bahasa_asli'][$s] = true;
    return true;
}

/* ------------------------------------------------------------------ */
/* Menerjemahkan teks biasa                                             */
/* ------------------------------------------------------------------ */

/** Terjemahan satu kalimat teks biasa, atau null kalau tidak ada di kamus. */
function bahasa_teks_inti(string $teks): ?string
{
    $s = bahasa_normal($teks);
    if ($s === '' || !preg_match('/\p{L}/u', $s)) {
        return null;
    }
    /* Tulisan orang dibiarkan apa adanya dan dianggap sudah beres. */
    if (bahasa_milik_orang($s)) {
        return $s;
    }
    $K = bahasa_kamus();
    if (isset($K['teks'][$s])) {
        return $K['teks'][$s];
    }
    /* Alamat email, akun @, dan tautan sama di dua bahasa. */
    if (preg_match('~^(?:[\w.+-]+@[\w-]+(?:\.[\w-]+)+|@[\w.]+|(?:https?://|www\.)\S+)$~u', $s)) {
        return $s;
    }
    $j = bahasa_jadwal($s) ?? bahasa_tanggal($s);
    if ($j !== null) {
        return $j;
    }
    $a = bahasa_cari_angka($s, $K);
    if ($a !== null) {
        return $a;
    }
    return bahasa_cari_pola($s, $K);
}

/**
 * Jadwal aktif talent dari availability_summary(), misalnya
 * "Sen-Jum 19.00-23.00, Sab 10.00-02.00" jadi "Mon-Fri 19:00-23:00, Sat 10:00-02:00".
 * Hanya teks yang seluruhnya berbentuk jadwal yang disentuh.
 */
function bahasa_jadwal(string $s): ?string
{
    static $hari = ['Sen' => 'Mon', 'Sel' => 'Tue', 'Rab' => 'Wed', 'Kam' => 'Thu', 'Jum' => 'Fri', 'Sab' => 'Sat', 'Min' => 'Sun'];
    $h = '(?:Sen|Sel|Rab|Kam|Jum|Sab|Min)';
    $grup = $h . '(?:-' . $h . ')? \d{2}\.\d{2}-\d{2}\.\d{2}';
    if (!preg_match('/^' . $grup . '(?:, ' . $grup . ')*$/', $s)) {
        return null;
    }
    $s = (string) preg_replace_callback('/\b(Sen|Sel|Rab|Kam|Jum|Sab|Min)\b/', static fn ($m) => $hari[$m[1]], $s);
    return (string) preg_replace('/(\d{2})\.(\d{2})/', '$1:$2', $s);
}

/** Terjemahkan teks biasa (untuk dipakai kode PHP: email, pesan WhatsApp). */
function bahasa_teks(string $teks): string
{
    /* Hasil terjemahan yang lewat lagi (misalnya pesan WhatsApp yang sudah
       diterjemahkan halaman, lalu tautan wa.me-nya ikut disaring keluaran)
       dikembalikan apa adanya: sudah bahasa Inggris. */
    static $sudahInggris = [];
    $s = bahasa_normal($teks);
    if (isset($sudahInggris[$s]) || bahasa_milik_orang($s)) {
        return $teks;
    }
    $hasil = bahasa_teks_inti($teks);
    if ($hasil === null && preg_match('/\p{L}/u', $teks)) {
        /* Nilai di luar teks halaman: JSON-LD, pesan WhatsApp, data-*, email. */
        bahasa_catat_sisa('nilai', $s);
    }
    $keluar = bahasa_rapikan_angka($hasil ?? $teks);
    if ($hasil !== null) {
        $sudahInggris[bahasa_normal($keluar)] = true;
    }
    return $keluar;
}

/** Sama seperti bahasa_teks(), tapi per baris. Baris kosong dipertahankan. */
function bahasa_teks_baris(string $teks): string
{
    $baris = preg_split('/\r\n|\n|\r/', $teks) ?: [];
    foreach ($baris as $i => $b) {
        if (trim($b) === '') {
            continue;
        }
        preg_match('/^(\s*)(.*?)(\s*)$/su', $b, $m);
        $baris[$i] = $m[1] . bahasa_teks($m[2]) . $m[3];
    }
    return implode("\n", $baris);
}

/**
 * Kamus angka. "152 talent aktif" dicari sebagai "# talent aktif".
 * Di terjemahannya, # diisi angka berikutnya, dan [talent|talents] tepat
 * setelah angka memilih bentuk tunggal atau jamak menurut angka terakhir.
 */
function bahasa_cari_angka(string $s, array $K): ?string
{
    if (!preg_match('/\d/', $s) || !$K['angka']) {
        return null;
    }
    $angka = [];
    $templat = preg_replace_callback('/\d+(?:[.,]\d+)*/', static function ($m) use (&$angka) {
        $angka[] = $m[0];
        return '#';
    }, $s);
    if ($templat === null || !isset($K['angka'][$templat])) {
        return null;
    }
    return bahasa_isi_angka($K['angka'][$templat], $angka);
}

function bahasa_isi_angka(string $templat, array $angka): string
{
    $i = 0;
    $terakhir = null;
    return (string) preg_replace_callback('/#(\d)?|\[([^\]|]*)\|([^\]]*)\]/u', static function ($m) use (&$i, &$terakhir, $angka) {
        if ($m[0][0] === '#') {
            $n = isset($m[1]) && $m[1] !== '' ? (int) $m[1] - 1 : $i++;
            $terakhir = $angka[$n] ?? '';
            return $terakhir;
        }
        $nilai = (float) str_replace(',', '.', str_replace('.', '', (string) $terakhir));
        return $nilai == 1.0 ? $m[2] : $m[3];
    }, $templat);
}

/** Pola regex. Di hasil, {1} = kelompok apa adanya, {t1} = kelompok ikut diterjemahkan. */
function bahasa_cari_pola(string $s, array $K): ?string
{
    foreach ($K['pola'] as [$re, $bendera, $ganti]) {
        $pembatas = '~' . str_replace('~', '\~', $re) . '~' . (strpos($bendera, 'i') !== false ? 'i' : '') . 'u';
        if (@preg_match($pembatas, $s, $m) !== 1) {
            continue;
        }
        return (string) preg_replace_callback('/\{([tl]?)(\d)\}/', static function ($x) use ($m) {
            $g = $m[(int) $x[2]] ?? '';
            if ($x[1] === 't') {
                $t = bahasa_teks_inti($g);
                return $t ?? $g;
            }
            if ($x[1] === 'l') {
                $bag = explode(', ', $g);
                foreach ($bag as $i => $b) {
                    $bag[$i] = bahasa_teks_inti($b) ?? $b;
                }
                return implode(', ', $bag);
            }
            return $g;
        }, $ganti);
    }
    return null;
}

/**
 * Angka ribuan gaya Indonesia (20.000) jadi gaya Inggris (20,000).
 * Hanya kelompok tiga digit, jadi 4.9 dan jam 23.40 tidak tersentuh.
 */
function bahasa_rapikan_angka(string $s): string
{
    if (!preg_match('/\d/', $s)) {
        return $s;
    }
    if (strpos($s, '.') !== false && preg_match('/\d\.\d{3}/', $s)) {
        $s = (string) preg_replace_callback('/(?<![\d.,])\d{1,3}(?:\.\d{3})+(?![\d]|[.,]\d)/', static function ($m) {
            return str_replace('.', ',', $m[0]);
        }, $s);
    }
    /* Desimal gaya Indonesia (4,8) jadi 4.8. Hanya satu digit di belakang
       koma, jadi 20,000 hasil baris di atas tidak tersentuh. */
    if (strpos($s, ',') !== false) {
        $s = (string) preg_replace('/(?<![\d.,])(\d{1,2}),(\d)(?![\d])/', '$1.$2', $s);
    }
    return bahasa_rapikan_bulan($s);
}

/** Nama bulan Indonesia yang menempel ke angka tanggal atau tahun. */
function bahasa_rapikan_bulan(string $s): string
{
    static $bulan = [
        'Januari' => 'January', 'Februari' => 'February', 'Maret' => 'March', 'April' => 'April',
        'Mei' => 'May', 'Juni' => 'June', 'Juli' => 'July', 'Agustus' => 'August',
        'September' => 'September', 'Oktober' => 'October', 'November' => 'November', 'Desember' => 'December',
        'Agu' => 'Aug', 'Okt' => 'Oct', 'Des' => 'Dec',
    ];
    if (!preg_match('/(Januari|Februari|Maret|Mei|Juni|Juli|Agustus|Oktober|Desember|Agu|Okt|Des)/', $s)) {
        return $s;
    }
    $nama = 'Januari|Februari|Maret|April|Mei|Juni|Juli|Agustus|September|Oktober|November|Desember|Agu|Okt|Des';
    $s = (string) preg_replace_callback('/(\d{1,2}) (' . $nama . ')\b/u', static fn ($m) => $m[1] . ' ' . $bulan[$m[2]], $s);
    return (string) preg_replace_callback('/\b(' . $nama . ') (\d{4})\b/u', static fn ($m) => $bulan[$m[1]] . ' ' . $m[2], $s);
}

/**
 * Teks yang seluruhnya tanggal atau waktu ("30 Sep 2026 13:59", "Sep 2026")
 * dianggap sudah diterjemahkan: cukup nama bulannya yang diganti.
 */
function bahasa_tanggal(string $s): ?string
{
    static $bulan = [
        'Jan' => 'Jan', 'Feb' => 'Feb', 'Mar' => 'Mar', 'Apr' => 'Apr', 'Mei' => 'May', 'Jun' => 'Jun',
        'Jul' => 'Jul', 'Agu' => 'Aug', 'Sep' => 'Sep', 'Okt' => 'Oct', 'Nov' => 'Nov', 'Des' => 'Dec',
        'Januari' => 'January', 'Februari' => 'February', 'Maret' => 'March', 'April' => 'April',
        'Juni' => 'June', 'Juli' => 'July', 'Agustus' => 'August', 'September' => 'September',
        'Oktober' => 'October', 'November' => 'November', 'Desember' => 'December',
    ];
    $nama = implode('|', array_keys($bulan));
    if (!preg_match('/^(?:\d{1,2} )?(?:' . $nama . ')(?: \d{4})?(?: \d{1,2}[:.]\d{2})?$/u', $s)) {
        return null;
    }
    return (string) preg_replace_callback('/\b(' . $nama . ')\b/u', static fn ($m) => $bulan[$m[1]], $s);
}

/* ------------------------------------------------------------------ */
/* Menerjemahkan HTML                                                   */
/* ------------------------------------------------------------------ */

function bahasa_nama_tag(string $tag): string
{
    return preg_match('~^</?([a-zA-Z][a-zA-Z0-9-]*)~', $tag, $m) ? strtolower($m[1]) : '';
}

function bahasa_html(string $html): string
{
    if ($html === '') {
        return $html;
    }
    $bag = preg_split(
        '~(<script\b[^>]*>.*?</script\s*>|<style\b[^>]*>.*?</style\s*>|<textarea\b[^>]*>.*?</textarea\s*>|<pre\b[^>]*>.*?</pre\s*>|<svg\b[^>]*>.*?</svg\s*>|<!--.*?-->|<![^>]*>|</?[a-zA-Z][^>]*>)~is',
        $html,
        -1,
        PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY
    );
    if ($bag === false) {
        return $html;
    }
    $keluar = '';
    $kalimat = [];
    $lewati = null;
    $dalam = 0;
    foreach ($bag as $s) {
        if ($lewati !== null) {
            $keluar .= $s;
            if ($s[0] === '<' && preg_match('~^<(/?)([a-zA-Z][a-zA-Z0-9-]*)~', $s, $m) && strtolower($m[2]) === $lewati) {
                if ($m[1] === '/') {
                    if (--$dalam === 0) {
                        $lewati = null;
                    }
                } elseif (substr($s, -2) !== '/>') {
                    $dalam++;
                }
            }
            continue;
        }
        if ($s[0] !== '<' || !preg_match('~^<[a-zA-Z/!]~', $s)) {
            $kalimat[] = ['t', $s];
            continue;
        }
        $nama = bahasa_nama_tag($s);
        $khusus = $s[1] === '!' || in_array($nama, ['script', 'style', 'textarea', 'pre', 'svg'], true);
        $tanpa = !$khusus && $s[1] !== '/' && preg_match('~\stranslate\s*=\s*["\']?no\b~i', $s);
        if (!$khusus && !$tanpa && in_array($nama, BAHASA_TAG_SEBARIS, true)) {
            $kalimat[] = ['i', $s];
            continue;
        }
        $keluar .= bahasa_kalimat($kalimat);
        $kalimat = [];
        if ($khusus) {
            $keluar .= bahasa_segmen_khusus($s, $nama);
            continue;
        }
        $keluar .= bahasa_tag($s);
        if ($tanpa && !in_array($nama, BAHASA_TAG_KOSONG, true) && substr($s, -2) !== '/>') {
            $lewati = $nama;
            $dalam = 1;
        }
    }
    $keluar .= bahasa_kalimat($kalimat);
    return $keluar;
}

/**
 * Satu kalimat: potongan teks dan tag sebaris yang berurutan.
 *
 * Dicari utuh dulu. Kalau tidak ada, dipecah per anak tingkat atas: tiap
 * elemen sebaris dicoba lagi sebagai kalimat sendiri (isi <b>, isi <span>),
 * dan teks di antaranya diterjemahkan sendiri-sendiri. Jadi
 * <b>judul</b><span>keterangan</span> cukup ditulis di kamus sebagai dua
 * kalimat terpisah.
 */
function bahasa_kalimat(array $kalimat, bool $puncak = true): string
{
    if (!$kalimat) {
        return '';
    }
    $html = '';
    $berhuruf = 0;
    foreach ($kalimat as [$jenis, $isi]) {
        $html .= $isi;
        if ($jenis === 't' && preg_match('/\p{L}/u', $isi)) {
            $berhuruf++;
        }
    }
    $kunci = '';
    if ($berhuruf > 0) {
        preg_match('/^(\s*)(.*?)(\s*)$/su', $html, $m);
        $kunci = bahasa_kunci_html($m[2]);
        /* Bio bertag <br> (nl2br) utuh dibiarkan, bukan dicocokkan ke pola. */
        if (strpos($kunci, '<') !== false
            && isset(bahasa_isi_orang()[bahasa_normal(html_entity_decode(strip_tags($kunci), ENT_QUOTES | ENT_HTML5, 'UTF-8'))])) {
            foreach (preg_split('~<[^>]+>~', $kunci) ?: [] as $bag) {
                $bag = bahasa_normal($bag);
                if ($bag !== '') {
                    $GLOBALS['__bahasa_asli'][$bag] = true;
                }
            }
            return $html;
        }
        $hasil = bahasa_cari_html($kunci);
        if ($hasil !== null) {
            return $m[1] . bahasa_ke_html($hasil) . $m[3];
        }
    }
    $meleset = (int) ($GLOBALS['__bahasa_meleset'] ?? 0);
    $keluar = '';
    $n = count($kalimat);
    $i = 0;
    while ($i < $n) {
        [$jenis, $isi] = $kalimat[$i];
        if ($jenis === 't') {
            $keluar .= bahasa_simpul_teks($isi);
            $i++;
            continue;
        }
        $nama = bahasa_nama_tag($isi);
        if ($isi[1] === '/' || substr($isi, -2) === '/>' || in_array($nama, BAHASA_TAG_KOSONG, true)) {
            $keluar .= bahasa_tag($isi);
            $i++;
            continue;
        }
        $d = 1;
        $j = $i + 1;
        while ($j < $n && $d > 0) {
            [$jj, $ss] = $kalimat[$j];
            if ($jj === 'i' && bahasa_nama_tag($ss) === $nama) {
                if ($ss[1] === '/') {
                    $d--;
                } elseif (substr($ss, -2) !== '/>') {
                    $d++;
                }
            }
            $j++;
        }
        if ($d !== 0 || $j - $i < 2) {
            $keluar .= bahasa_tag($isi);
            $i++;
            continue;
        }
        $keluar .= bahasa_tag($isi) . bahasa_kalimat(array_slice($kalimat, $i + 1, $j - $i - 2), false) . $kalimat[$j - 1][1];
        $i = $j;
    }
    /* Untuk pengumpul: kalimat utuh dicatat hanya kalau ada potongannya yang
       juga tidak ketemu, supaya potongan itu terbaca bersama konteksnya. */
    if ($puncak && $berhuruf > 1 && (int) ($GLOBALS['__bahasa_meleset'] ?? 0) > $meleset) {
        bahasa_catat_sisa('kalimat', $kunci);
    }
    return $keluar;
}

/**
 * Bentuk baku sebuah potongan HTML untuk kunci kamus: spasi dirapikan,
 * entitas di bagian teks diurai (&amp; jadi &), tag dibiarkan.
 */
function bahasa_kunci_html(string $html): string
{
    $bag = preg_split('~(<[^>]+>)~', $html, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [];
    $out = '';
    foreach ($bag as $b) {
        if ($b[0] === '<') {
            $out .= preg_replace('/\s+/', ' ', $b);
        } else {
            $out .= html_entity_decode($b, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }
    }
    return bahasa_normal($out);
}

/** Kebalikan bahasa_kunci_html: bagian teks diamankan lagi, tag dibiarkan. */
function bahasa_ke_html(string $baku): string
{
    if (strpos($baku, '<') === false) {
        return htmlspecialchars($baku, ENT_NOQUOTES, 'UTF-8');
    }
    $bag = preg_split('~(<[a-zA-Z/][^>]*>)~', $baku, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [];
    $out = '';
    foreach ($bag as $b) {
        $out .= ($b[0] === '<' && preg_match('~^<[a-zA-Z/]~', $b)) ? $b : htmlspecialchars($b, ENT_NOQUOTES, 'UTF-8');
    }
    return $out;
}

/** Cari kalimat (boleh bertag) di kamus teks, lalu kamus angka, lalu pola. */
function bahasa_cari_html(string $kunci): ?string
{
    if ($kunci === '') {
        return null;
    }
    $K = bahasa_kamus();
    if (isset($K['teks'][$kunci])) {
        return bahasa_rapikan_angka($K['teks'][$kunci]);
    }
    if (strpos($kunci, '<') === false) {
        $h = bahasa_cari_angka($kunci, $K) ?? bahasa_cari_pola($kunci, $K);
        return $h === null ? null : bahasa_rapikan_angka($h);
    }
    /* Kalimat bertag: angka hanya dicari di bagian teks, bukan di dalam tag. */
    $angka = [];
    $bag = preg_split('~(<[^>]+>)~', $kunci, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [];
    $templat = '';
    foreach ($bag as $b) {
        if ($b[0] === '<') {
            $templat .= $b;
        } else {
            $templat .= preg_replace_callback('/\d+(?:[.,]\d+)*/', static function ($m) use (&$angka) {
                $angka[] = $m[0];
                return '#';
            }, $b);
        }
    }
    if ($angka && isset($K['angka'][$templat])) {
        return bahasa_rapikan_angka(bahasa_isi_angka($K['angka'][$templat], $angka));
    }
    $h = bahasa_cari_pola($kunci, $K);
    return $h === null ? null : bahasa_rapikan_angka($h);
}

/** Satu potongan teks di antara tag. Spasi di tepinya dipertahankan. */
function bahasa_simpul_teks(string $s): string
{
    if (!preg_match('/\S/u', $s)) {
        return $s;
    }
    preg_match('/^(\s*)(.*?)(\s*)$/su', $s, $m);
    $polos = bahasa_normal(html_entity_decode($m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    /* Tulisan orang dikembalikan persis seperti aslinya, termasuk angkanya. */
    if (bahasa_milik_orang($polos)) {
        return $s;
    }
    $t = null;
    if (preg_match('/\p{L}/u', $polos)) {
        $t = bahasa_teks_inti($polos);
        if ($t === null) {
            $GLOBALS['__bahasa_meleset'] = (int) ($GLOBALS['__bahasa_meleset'] ?? 0) + 1;
            bahasa_catat_sisa('teks', $polos);
        }
    }
    $hasil = bahasa_rapikan_angka($t ?? $polos);
    if ($t === null && $hasil === $polos) {
        return $s;
    }
    return $m[1] . htmlspecialchars($hasil, ENT_NOQUOTES, 'UTF-8') . $m[3];
}

/** Terjemahkan atribut yang dibaca orang di dalam satu tag pembuka. */
function bahasa_tag(string $tag): string
{
    if ($tag === '' || $tag[1] === '/' || !preg_match('~\s(?:placeholder|title|aria-label|alt|content|value|data-[a-z-]+|href)\s*=~i', $tag)) {
        return $tag;
    }
    $nama = bahasa_nama_tag($tag);
    return (string) preg_replace_callback(
        '~(\s)([a-zA-Z][a-zA-Z0-9:_-]*)(\s*=\s*)(?:"([^"]*)"|\'([^\']*)\')~',
        static function ($m) use ($nama, $tag) {
            $q = isset($m[5]) ? "'" : '"';
            $nilai = isset($m[5]) ? $m[5] : $m[4];
            $baru = bahasa_atribut($nama, strtolower($m[2]), $nilai, $tag);
            if ($baru === null || $baru === $nilai) {
                return $m[0];
            }
            return $m[1] . $m[2] . $m[3] . $q . $baru . $q;
        },
        $tag
    );
}

/**
 * Terjemahan satu nilai atribut (masih dalam bentuk HTML), atau null kalau
 * atribut ini bukan untuk dibaca orang.
 */
function bahasa_atribut(string $tag, string $atr, string $nilaiHtml, string $utuh): ?string
{
    $nilai = html_entity_decode($nilaiHtml, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $aman = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
    switch ($atr) {
        case 'placeholder':
        case 'title':
        case 'aria-label':
        case 'alt':
            return bahasa_atribut_teks($nilai, $aman);
        case 'value':
            if ($tag === 'input' && preg_match('~\stype\s*=\s*["\']?(submit|button|reset)~i', $utuh)) {
                return bahasa_atribut_teks($nilai, $aman);
            }
            return null;
        case 'content':
            if ($tag !== 'meta') {
                return null;
            }
            if (preg_match('~\sproperty\s*=\s*["\']og:locale["\']~i', $utuh)) {
                return $nilai === 'id_ID' ? 'en_US' : null;
            }
            if (preg_match('~\s(?:name|property)\s*=\s*["\'](description|og:title|og:description|og:image:alt|twitter:title|twitter:description|twitter:image:alt)["\']~i', $utuh)) {
                return bahasa_atribut_teks($nilai, $aman);
            }
            return null;
        case 'href':
            if (!preg_match('~^https?://(?:wa\.me|api\.whatsapp\.com)/~i', $nilai) || strpos($nilai, 'text=') === false) {
                return null;
            }
            $baru = preg_replace_callback('~([?&]text=)([^&#]*)~', static function ($m) {
                $pesan = rawurldecode(str_replace('+', ' ', $m[2]));
                return $m[1] . rawurlencode(bahasa_teks_baris($pesan));
            }, $nilai);
            return $baru === null || $baru === $nilai ? null : $aman($baru);
    }
    if (isset(BAHASA_ATRIBUT_DATA[$atr])) {
        switch (BAHASA_ATRIBUT_DATA[$atr]) {
            case 'teks':
                return bahasa_atribut_teks($nilai, $aman);
            case 'pipa':
                $bag = explode('|', $nilai);
                foreach ($bag as $i => $b) {
                    $bag[$i] = bahasa_teks($b);
                }
                $baru = implode('|', $bag);
                return $baru === $nilai ? null : $aman($baru);
            case 'json':
                $data = json_decode($nilai, true);
                if (!is_array($data)) {
                    return null;
                }
                array_walk_recursive($data, static function (&$v) {
                    if (is_string($v)) {
                        $v = bahasa_teks($v);
                    }
                });
                $baru = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                return $baru === false || $baru === $nilai ? null : $aman($baru);
        }
    }
    return null;
}

function bahasa_atribut_teks(string $nilai, callable $aman): ?string
{
    if (bahasa_milik_orang(bahasa_normal($nilai))) {
        return null;
    }
    if (!preg_match('/\p{L}/u', $nilai)) {
        $r = bahasa_rapikan_angka($nilai);
        return $r === $nilai ? null : $aman($r);
    }
    $t = bahasa_teks_inti($nilai);
    if ($t === null) {
        bahasa_catat_sisa('atribut', bahasa_normal($nilai));
        $r = bahasa_rapikan_angka($nilai);
        return $r === $nilai ? null : $aman($r);
    }
    return $aman(bahasa_rapikan_angka($t));
}

/** <script>, <style>, <textarea>, <pre>, <svg>, komentar, doctype. */
function bahasa_segmen_khusus(string $s, string $nama): string
{
    if ($nama === 'script' && preg_match('~^<script\b[^>]*type\s*=\s*["\']application/ld\+json["\'][^>]*>(.*)</script\s*>$~is', $s, $m)) {
        $data = json_decode(trim($m[1]), true);
        if (!is_array($data)) {
            return $s;
        }
        array_walk_recursive($data, static function (&$v, $k) {
            if (!is_string($v)) {
                return;
            }
            if ((string) $k === 'inLanguage') {
                $v = preg_match('/^id\b/i', $v) ? 'en' : $v;
                return;
            }
            /* Kode bahasa di availableLanguage ("id", "en") bukan teks. */
            if (preg_match('/^[a-z]{2,3}(?:-[A-Za-z]{2,4})?$/', $v)) {
                return;
            }
            if (!in_array((string) $k, ['@context', '@type', '@id', 'url', 'image', 'logo', 'sameAs', 'telephone', 'email', 'priceCurrency', 'price', 'item', 'addressCountry', 'contentUrl', 'thumbnailUrl'], true)) {
                $v = bahasa_teks($v);
            }
        });
        if (isset($data['@context']) && !isset($data['inLanguage']) && in_array($data['@type'] ?? '', ['WebSite', 'WebPage', 'FAQPage', 'Article', 'BlogPosting'], true)) {
            $data['inLanguage'] = 'en';
        }
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG);
        if ($json === false) {
            return $s;
        }
        preg_match('~^(<script\b[^>]*>)~i', $s, $buka);
        return $buka[1] . $json . '</script>';
    }
    if ($nama === 'textarea' && preg_match('~^(<textarea\b[^>]*>)(.*)$~is', $s, $m)) {
        return bahasa_tag($m[1]) . $m[2];
    }
    return $s;
}

/* ------------------------------------------------------------------ */
/* Tombol ID/EN, hreflang, skrip browser                               */
/* ------------------------------------------------------------------ */

/** Alamat halaman ini dalam bahasa tertentu (jalur absolut, parameter lain tetap). */
function bahasa_url(string $kode, ?string $uri = null): string
{
    $uri = $uri ?? (string) ($_SERVER['REQUEST_URI'] ?? '/');
    $jalur = (string) (parse_url($uri, PHP_URL_PATH) ?: '/');
    parse_str((string) (parse_url($uri, PHP_URL_QUERY) ?? ''), $q);
    unset($q['lang']);
    $q['lang'] = $kode;
    return $jalur . '?' . http_build_query($q, '', '&', PHP_QUERY_RFC3986);
}

/** Alamat kanonis untuk bahasa yang sedang tampil. */
function bahasa_kanonis(string $kanonis): string
{
    if (!bahasa_en()) {
        return $kanonis;
    }
    return $kanonis . (strpos($kanonis, '?') === false ? '?' : '&') . 'lang=en';
}

/** <link rel="alternate" hreflang> untuk halaman yang punya dua bahasa. */
function bahasa_tag_alternatif(string $kanonisId): string
{
    if (!BAHASA_TAYANG || !bahasa_halaman_boleh()) {
        return '';
    }
    $en = $kanonisId . (strpos($kanonisId, '?') === false ? '?' : '&') . 'lang=en';
    $h = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
    return '<link rel="alternate" hreflang="id" href="' . $h($kanonisId) . '">' . "\n"
        . '<link rel="alternate" hreflang="en" href="' . $h($en) . '">' . "\n"
        . '<link rel="alternate" hreflang="x-default" href="' . $h($kanonisId) . '">' . "\n";
}

/** Skrip penerjemah browser. Hanya dimuat di mode Inggris. */
function bahasa_skrip_kepala(): string
{
    if (!bahasa_en()) {
        return '';
    }
    $v = rawurlencode(bahasa_versi());
    return '<script src="/bahasa-kamus.php?v=' . $v . '" defer></script>' . "\n"
        . '<script src="/assets/js/bahasa.js?v=' . (int) @filemtime(__DIR__ . '/../assets/js/bahasa.js') . '" defer></script>' . "\n";
}

/** Tombol ID/EN. $tempat: 'nav' (bilah atas) atau 'menu' (menu HP). */
function bahasa_tombol(string $tempat = 'nav'): string
{
    if (!BAHASA_TAYANG || !bahasa_halaman_boleh()) {
        return '';
    }
    $aktif = bahasa_aktif();
    $h = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
    $satu = static function (string $kode, string $teks) use ($aktif, $h): string {
        $pilih = $kode === $aktif;
        return '<a href="' . $h(bahasa_url($kode)) . '" hreflang="' . $kode . '" lang="' . $kode . '"'
            . ($pilih ? ' aria-current="true" class="aktif"' : '') . ' translate="no">' . $teks . '</a>';
    };
    return '<div class="bahasa-pilih bahasa-' . $h($tempat) . '" role="group" aria-label="Bahasa">'
        . $satu('id', 'ID') . $satu('en', 'EN') . '</div>';
}

/* ------------------------------------------------------------------ */
/* Pengumpul teks yang belum diterjemahkan (khusus uji)                */
/* ------------------------------------------------------------------ */

function bahasa_kumpul_aktif(): bool
{
    static $aktif = null;
    if ($aktif !== null) {
        return $aktif;
    }
    $h = (string) ($_SERVER['HTTP_X_BAHASA_KUMPUL'] ?? '');
    $f = __DIR__ . '/../cadangan/bahasa-kumpul.token';
    $aktif = $h !== '' && is_file($f) && hash_equals(trim((string) file_get_contents($f)), $h);
    return $aktif;
}

function bahasa_catat_sisa(string $jenis, string $teks): void
{
    if (!bahasa_kumpul_aktif()) {
        return;
    }
    $GLOBALS['__bahasa_sisa'][$jenis . "\t" . $teks] = true;
}

function bahasa_simpan_sisa(): void
{
    if (!bahasa_kumpul_aktif() || empty($GLOBALS['__bahasa_sisa'])) {
        return;
    }
    $halaman = (string) ($_SERVER['REQUEST_URI'] ?? '');
    $baris = '';
    foreach (array_keys($GLOBALS['__bahasa_sisa']) as $k) {
        $baris .= $halaman . "\t" . $k . "\n";
    }
    @file_put_contents(__DIR__ . '/../cadangan/bahasa-sisa.txt', $baris, FILE_APPEND | LOCK_EX);
    $GLOBALS['__bahasa_sisa'] = [];
}
