<?php
/**
 * TemanCerita - Penyaring kontak pribadi di chat dan status.
 *
 * Tujuannya satu: customer dan talent tidak bisa bertukar kontak lalu
 * bertransaksi di luar aplikasi. Yang ditolak:
 *   - nomor HP (termasuk yang diberi spasi, titik, ditulis dengan huruf
 *     "nol delapan satu dua", atau huruf o/l/i yang menyamar jadi angka),
 *   - alamat email (juga "nama at gmail dot com"),
 *   - akun media sosial dengan "@" dan ajakan pindah ke WA/IG/Telegram dll,
 *   - tautan.
 *
 * Angka biasa tetap boleh: jam (20.00), harga (Rp150.000), tanggal
 * (12-12-2026), umur. Batasnya 9 digit berturut-turut, karena nomor HP
 * Indonesia paling pendek 10 digit.
 */

declare(strict_types=1);

if (!function_exists('kontak_terlarang')) {

defined('KONTAK_MIN_DIGIT') || define('KONTAK_MIN_DIGIT', 9);

/** Pesan penolakan untuk ditampilkan ke pengguna. */
defined('KONTAK_PESAN_TOLAK') || define('KONTAK_PESAN_TOLAK', 'Demi keamanan kalian berdua, nomor HP, email, akun media sosial (@), dan tautan tidak boleh dibagikan. Semua obrolan dan pembayaran tetap di TemanCerita ya.');

/** Rapikan teks: huruf kecil, bentuk Unicode standar, angka lebar penuh jadi angka biasa. */
function kontak_normal(string $teks): string
{
    if (class_exists('Normalizer')) {
        $n = Normalizer::normalize($teks, Normalizer::FORM_KC);
        if (is_string($n)) { $teks = $n; }
    }
    $teks = mb_strtolower($teks);
    // Karakter tak terlihat sering dipakai untuk memecah kata.
    return (string) preg_replace('/[\x{200B}-\x{200F}\x{2060}\x{FEFF}\x{00AD}]/u', '', $teks);
}

/** Ubah angka yang ditulis dengan kata jadi digit: "nol delapan satu" -> "0 8 1". */
function kontak_kata_ke_angka(string $teks): string
{
    static $peta = [
        'nol' => '0', 'kosong' => '0', 'zero' => '0', 'enol' => '0',
        'satu' => '1', 'siji' => '1', 'one' => '1',
        'dua' => '2', 'loro' => '2', 'two' => '2',
        'tiga' => '3', 'telu' => '3', 'three' => '3',
        'empat' => '4', 'papat' => '4', 'four' => '4',
        'lima' => '5', 'limo' => '5', 'five' => '5',
        'enam' => '6', 'enem' => '6', 'six' => '6',
        'tujuh' => '7', 'pitu' => '7', 'seven' => '7',
        'delapan' => '8', 'lapan' => '8', 'wolu' => '8', 'eight' => '8',
        'sembilan' => '9', 'songo' => '9', 'nine' => '9',
    ];
    $pola = '/\b(' . implode('|', array_keys($peta)) . ')\b/u';
    return (string) preg_replace_callback($pola, fn ($m) => $peta[$m[1]], $teks);
}

/**
 * Huruf yang menyamar jadi angka di dalam potongan berangka: "o812", "08l2", "789o".
 * Hanya potongan (dipisah spasi) yang sudah berisi angka asli dan selain itu
 * cuma berisi huruf samaran yang diubah, jadi kata biasa ("bisa", "tanggal")
 * tidak pernah ikut berubah.
 */
function kontak_samaran_ke_angka(string $teks): string
{
    return (string) preg_replace_callback('/\S+/u', function ($m) {
        $potong = $m[0];
        if (!preg_match('/[0-9]/', $potong) || !preg_match('/^[0-9oOlLiI|.\-()+\/]+$/', $potong)) {
            return $potong;
        }
        return strtr($potong, ['o' => '0', 'O' => '0', 'l' => '1', 'L' => '1', 'i' => '1', 'I' => '1', '|' => '1']);
    }, $teks);
}

/** Ada deretan angka (boleh diselingi spasi/tanda baca) sepanjang 9 digit atau lebih? */
function kontak_ada_nomor(string $teks): bool
{
    if (!preg_match_all('/[0-9][0-9\s.,\-_\/\\\\()+*#~]{6,}[0-9]/u', $teks, $m)) {
        return false;
    }
    foreach ($m[0] as $potong) {
        if (strlen((string) preg_replace('/[^0-9]/', '', $potong)) >= KONTAK_MIN_DIGIT) {
            return true;
        }
    }
    return false;
}

/**
 * Jenis kontak terlarang yang ditemukan di teks: 'nomor', 'email', 'akun',
 * 'tautan', atau null kalau aman.
 */
function kontak_terlarang(string $teks): ?string
{
    $polos = kontak_normal($teks);
    if ($polos === '') {
        return null;
    }

    // Nomor HP: asli, samaran huruf, dan yang ditulis dengan kata.
    if (kontak_ada_nomor($polos)
        || kontak_ada_nomor(kontak_samaran_ke_angka($polos))
        || kontak_ada_nomor(kontak_kata_ke_angka($polos))) {
        return 'nomor';
    }

    // Email, termasuk "nama at gmail dot com" dan "nama@gmail" tanpa .com.
    if (preg_match('/[a-z0-9._%+\-]+\s*(@|\(at\)|\[at\]|\{at\})\s*[a-z0-9\-]+/u', $polos)
        || preg_match('/[a-z0-9._%+\-]{2,}\s+(at|et)\s+[a-z0-9\-]+\s*(\.|dot|titik)\s*[a-z]{2,}/u', $polos)
        || preg_match('/\b(g\s*-?\s*mail|gmial|yahoo|ymail|hotmail|outlook|icloud|proton\s*mail|live\.com)\b/u', $polos)
        || preg_match('/\b(e-?mail|imel|surel)\s*(ku|aku|mu|kamu|gw|gue|saya|nya)?\s*[:=]/u', $polos)) {
        return 'email';
    }

    // Tautan dan domain.
    if (preg_match('~(https?://|www\.|wa\.me|t\.me|bit\.ly|s\.id/|linktr\.ee|lynk\.id|instagram\.com|tiktok\.com|facebook\.com|fb\.com|fb\.me|x\.com/|twitter\.com|discord\.gg|line\.me)~u', $polos)
        || preg_match('/\b[a-z0-9\-]{2,}\s*(\.|\(dot\)|\[dot\]|\s+dot\s+|\s+titik\s+)\s*(com|co\.id|co|id|net|org|me|ly|io|gg|app|link|xyz|site|my\.id|biz\.id|web\.id)\b/u', $polos)) {
        return 'tautan';
    }

    // Akun media sosial dengan "@", apa pun platformnya.
    if (preg_match('/@\s?[a-z0-9_.]{2,}/u', $polos)) {
        return 'akun';
    }

    // Ajakan pindah ke aplikasi lain atau menukar akun.
    $aplikasi = 'wa|w\.a|whatsapp|whatsap|wasap|wassap|watsap|ig|insta|instagram|igeh|tele|telegram|tg|line|fb|facebook|tiktok|tt|twitter|snap|snapchat|discord|dc|michat|mi\s*chat|bigo|signal|messenger|threads';
    $siapa = 'ku|aku|mu|kamu|lu|lo|loe|gw|gue|gua|saya|nya|sy';
    if (preg_match('/\b(' . $aplikasi . ')\s*(' . $siapa . ')\b/u', $polos)
        || preg_match('/\b(' . $aplikasi . ')(' . $siapa . ')\b/u', $polos)
        || preg_match('/\b(chat|chatt|hubungi|kontak|contact|add|ad|follow|folow|follback|fol|save|simpan|pindah|lanjut|lanjutin|dm|telpon|telepon|call|vc|wa)\s*(aja\s*|saja\s*|langsung\s*|yuk\s*)?(di|ke|lewat|via|pake|pakai)\s*(' . $aplikasi . ')\b/u', $polos)
        || preg_match('/\b(nomor|nomer|nmr|no|nope|no\.?\s*hp|kontak|akun|id|user\s*name|username|uname)\s*(' . $aplikasi . ')\b/u', $polos)
        || preg_match('/\b(' . $aplikasi . ')\s*(:|=|->|>|id\b|user\s*name|username|nya\s*apa|berapa|dong|donk|dnk)/u', $polos)
        || preg_match('/\b(dm|inbox|ib|pm|japri)\s*(di\s*|ke\s*|via\s*|lewat\s*)?(' . $aplikasi . ')\b/u', $polos)
        || preg_match('/\b(line\s*id|id\s*line|kontak\s*pribadi|nomor\s*pribadi|di\s*luar\s*aplikasi|di\s*luar\s*app|luar\s*apk)\b/u', $polos)) {
        return 'akun';
    }

    return null;
}

/**
 * Nomor yang dipecah ke beberapa pesan berturut-turut ("0812", "3456", "7890").
 * $sebelumnya berisi teks pesan terakhir dari pengirim yang sama, dari yang
 * paling lama ke paling baru. Hanya pesan yang isinya hampir semua angka yang
 * dihitung, supaya obrolan biasa yang kebetulan ada angkanya tidak tertolak.
 */
function kontak_nomor_terpecah(array $sebelumnya, string $teksBaru): bool
{
    $potongan = [];
    foreach (array_merge($sebelumnya, [$teksBaru]) as $t) {
        $p = kontak_samaran_ke_angka(kontak_kata_ke_angka(kontak_normal((string) $t)));
        $digit = (string) preg_replace('/[^0-9]/', '', $p);
        $isi = (string) preg_replace('/[\s.,\-_\/\\\\()+*#~]/u', '', $p);
        $angkaSaja = $digit !== '' && $isi !== '' && strlen($digit) >= 2 && strlen($digit) / max(1, mb_strlen($isi)) >= 0.6;
        $potongan[] = $angkaSaja ? $digit : null;
    }
    // Pesan baru harus termasuk deretan angka; gabungkan mundur selama berurutan.
    if (end($potongan) === null) {
        return false;
    }
    $gabung = '';
    for ($i = count($potongan) - 1; $i >= 0 && $potongan[$i] !== null; $i--) {
        $gabung = $potongan[$i] . $gabung;
        if (strlen($gabung) >= KONTAK_MIN_DIGIT) {
            return true;
        }
    }
    return false;
}

}
