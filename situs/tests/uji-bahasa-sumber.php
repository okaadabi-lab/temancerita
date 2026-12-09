<?php
/**
 * Pemeriksa kode sumber untuk kamus Inggris.
 *
 * uji-bahasa-kumpul.php hanya melihat teks yang kebetulan tampil saat
 * dijalankan. Berkas ini membaca kode halaman customer beserta semua include
 * dan skrip JS-nya, lalu mencari teks Indonesia yang belum punya terjemahan:
 * pesan galat, keadaan kosong, label status, dan cabang yang jarang terjadi.
 *
 * Yang diperiksa:
 *   - HTML di luar tag PHP, lewat penerjemah yang sama dengan halaman asli
 *   - string PHP yang terbaca seperti kalimat Indonesia
 *   - string JavaScript (berkas .js dan <script> di halaman), dicocokkan ke
 *     kamus yang dikirim ke browser (tanpa bagian 'halaman')
 *
 * HTML halaman dirakit ulang dulu: setiap <?= ... ?> diganti nilai contoh
 * (angka, harga, tanggal, atau "123" untuk nama), jadi kalimat seperti
 * "Beri rating untuk <?= $nama ?>" diperiksa utuh lewat kamus pola.
 *
 * Yang masih bisa muncul sebagai potongan dan perlu ditinjau manual:
 *   - kalimat yang terbelah blok if/foreach di tengahnya,
 *   - string PHP atau JS yang disambung dengan variabel ('Kode ' . $x),
 *   - teks di include bersama yang sebenarnya hanya dipakai talent/admin
 *     (dilaporkan di kelompok talent-admin/ kalau berkasnya jelas).
 * Terjemahan saat halaman benar-benar tampil diperiksa tests/uji-bahasa.php.
 *
 * Alat bantu, bukan uji lulus/gagal. Tidak menyentuh database.
 */
if (PHP_SAPI !== 'cli' && !defined('TC_UJI_HTTP')) {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/../includes/bahasa.php';
header('Content-Type: text/plain; charset=utf-8');

$akar = (string) realpath(__DIR__ . '/..');

/* Pengumpul bahasa.php dinyalakan dari dalam, tanpa lewat HTTP. */
$fToken = $akar . '/cadangan/bahasa-kumpul.token';
$tokenLama = is_file($fToken) ? (string) file_get_contents($fToken) : null;
$token = bin2hex(random_bytes(12));
file_put_contents($fToken, $token);
$_SERVER['HTTP_X_BAHASA_KUMPUL'] = $token;
bahasa_paksa('en');
bahasa_kumpul_aktif();
if ($tokenLama === null) {
    @unlink($fToken);
} else {
    file_put_contents($fToken, $tokenLama);
}

/* ---------------- berkas yang diperiksa ---------------- */

$antrian = [];
foreach (BAHASA_HALAMAN_EN as $f) {
    $antrian[] = $akar . '/' . $f;
}
$antrian[] = $akar . '/includes/header.php';
$antrian[] = $akar . '/includes/footer.php';

/* Include yang jelas bukan untuk customer, atau tidak berisi teks tampil. */
$lewatiBerkas = ['config.php', 'db.php', 'bahasa.php', 'en.php', 'en-halaman.php', 'meta-pixel.php', 'ikon.php'];

$berkasPhp = [];
$berkasJs = [];
while ($antrian) {
    $f = realpath((string) array_shift($antrian));
    if ($f === false || isset($berkasPhp[$f]) || !is_file($f) || in_array(basename($f), $lewatiBerkas, true)) {
        continue;
    }
    $berkasPhp[$f] = true;
    $src = (string) file_get_contents($f);
    if (preg_match_all('~(?:require|include)(?:_once)?\s*\(?\s*(?:__DIR__\s*\.\s*)?[\'"]([^\'"]+\.php)[\'"]~', $src, $m)) {
        foreach ($m[1] as $rel) {
            $antrian[] = dirname($f) . '/' . ltrim($rel, '/');
        }
    }
    if (preg_match_all('~<script\b[^>]*\bsrc\s*=\s*["\']/?([^"\'?#]+\.js)~i', $src, $m)) {
        foreach ($m[1] as $rel) {
            $j = realpath($akar . '/' . ltrim($rel, '/'));
            if ($j !== false && strpos($j, $akar) === 0 && basename($j) !== 'bahasa.js') {
                $berkasJs[$j] = true;
            }
        }
    }
}

/* ---------------- penanda kalimat Indonesia ---------------- */

const KATA_ID = [
    'yang', 'dan', 'di', 'ke', 'dari', 'untuk', 'dengan', 'tidak', 'tak', 'kamu', 'kami', 'kita', 'aku', 'saya', 'ini', 'itu',
    'ada', 'atau', 'sudah', 'belum', 'bisa', 'akan', 'juga', 'karena', 'kalau', 'jika', 'saja', 'lebih', 'sampai', 'jam',
    'hari', 'lihat', 'pesan', 'pesanan', 'masuk', 'daftar', 'dulu', 'sesi', 'harga', 'tarif', 'gratis', 'aman', 'cari',
    'pilih', 'semua', 'baru', 'lagi', 'kembali', 'halaman', 'akun', 'sandi', 'nomor', 'jadi', 'bukan', 'sama', 'tiap',
    'setiap', 'mulai', 'selesai', 'menit', 'detik', 'bulan', 'tahun', 'minggu', 'bayar', 'dibayar', 'pembayaran', 'ulasan',
    'teman', 'ngobrol', 'curhat', 'tidur', 'malam', 'silakan', 'tolong', 'mohon', 'maaf', 'terima', 'kasih', 'berhasil',
    'gagal', 'salah', 'wajib', 'harus', 'boleh', 'perlu', 'coba', 'ulang', 'kirim', 'dikirim', 'kode', 'verifikasi',
    'terverifikasi', 'lupa', 'ganti', 'simpan', 'hapus', 'batal', 'dibatalkan', 'lanjut', 'tunggu', 'menunggu', 'sedang',
    'sekarang', 'nanti', 'hanya', 'cuma', 'lewat', 'tanpa', 'oleh', 'pada', 'dalam', 'sebelum', 'setelah', 'supaya', 'agar',
    'tapi', 'tetapi', 'lalu', 'masih', 'banyak', 'nama', 'umur', 'kota', 'perempuan', 'layanan', 'bintang', 'beri', 'tulis',
    'cerita', 'suara', 'waktu', 'tanggal', 'kedaluwarsa', 'ditolak', 'aktif', 'tersedia', 'ketemuan', 'tempat', 'umum',
    'acara', 'pacar', 'sewa', 'biaya', 'potongan', 'belanja', 'hemat', 'setia', 'reguler', 'profil', 'foto', 'ubah',
    'keluar', 'halo', 'selamat', 'datang', 'konfirmasi', 'tim', 'bantuan', 'hubungi', 'grup', 'nggak', 'gak', 'aja',
    'banget', 'bareng', 'gimana', 'bagaimana', 'apa', 'siapa', 'kapan', 'mana', 'kenapa', 'berapa', 'sehingga', 'maka',
    'tersimpan', 'diperbarui', 'dihapus', 'ditemukan', 'terlalu', 'minimal', 'maksimal', 'harap', 'isi', 'kosong', 'valid',
    'sesuai', 'cocok', 'lama', 'singkat', 'panjang', 'terdaftar', 'dipakai', 'digunakan', 'percobaan', 'sisa', 'tutup',
    'buka', 'dibuka', 'ditutup', 'kirimi', 'kabari', 'catatan', 'diskon', 'rincian', 'durasi', 'jumlah', 'hasil', 'tampil',
    'menampilkan', 'sebelumnya', 'berikutnya', 'selanjutnya', 'pertama', 'terakhir', 'semuanya', 'sendiri', 'lain',
];

function mirip_indonesia(string $s): bool
{
    static $re = null;
    if ($re === null) {
        $re = '~(?<![\p{L}\p{N}_])(?:' . implode('|', KATA_ID) . ')(?![\p{L}\p{N}_])~iu';
    }
    return (bool) preg_match($re, $s);
}

/** String yang jelas kode: SQL, jalur berkas, nama kelas, format tanggal, pola regex. */
function jelas_kode(string $s): bool
{
    if (preg_match('~^\s*(SELECT|INSERT|UPDATE|DELETE|CREATE|ALTER|SHOW|FROM|WHERE|AND|OR|ORDER BY|GROUP BY|LEFT JOIN|JOIN)\b~i', $s)) {
        return true;
    }
    if (preg_match('~\$[a-z_]|->|::|=>|\bfunction\b|\breturn\b|;\s*$|^[a-z0-9_\-./]+$|^[#.][\w-]+|^\w+\(|\)\s*\{~i', $s)) {
        return true;
    }
    if (preg_match('#^/.*/[imsuxU]*$|^~.*~[imsuxU]*$#', $s)) {
        return true;
    }
    /* Alamat dengan parameter (halaman.php?id=) dan kunci seperti "id:halaman". */
    if (preg_match('#^/?[\w\-./]+\.php\?[\w=&\-]*$|^[a-z]+:[a-z_\-]+$#', $s)) {
        return true;
    }
    return false;
}

function mirip_label(string $s): bool
{
    return (bool) preg_match('/^\p{Lu}\p{Ll}+(?: \p{Lu}?\p{Ll}+){0,3}$/u', $s);
}

/**
 * Atribut dari tag yang terbelah tag PHP, misalnya
 * <input value="<?= e($x) ?>" placeholder="Nama kamu">, dan isi pesan
 * WhatsApp (text=) di tautan wa.me.
 */
function periksa_atribut_lepas(string $berkas, int $baris, string $potong): void
{
    if (preg_match_all('~\b(placeholder|title|aria-label|alt)\s*=\s*(["\'])(.*?)\2~is', $potong, $m, PREG_SET_ORDER)) {
        foreach ($m as $x) {
            $t = bahasa_normal(html_entity_decode($x[3], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if (preg_match('/\p{L}/u', $t) && strpos($t, '<?') === false && bahasa_teks_inti($t) === null && (mirip_indonesia($t) || mirip_label($t))) {
                lapor($berkas, $baris, 'atribut', $t);
            }
        }
    }
    if (preg_match_all('~[?&]text=([^&"\'#\s<]+)~', $potong, $m)) {
        foreach ($m[1] as $pesan) {
            foreach (preg_split('/\r\n|\n|\r/', rawurldecode(str_replace('+', ' ', $pesan))) ?: [] as $b) {
                $t = bahasa_normal($b);
                if (preg_match('/\p{L}/u', $t) && bahasa_teks_inti($t) === null) {
                    lapor($berkas, $baris, 'wa', $t);
                }
            }
        }
    }
}

/* ---------------- pemeriksa ---------------- */

$laporan = [];
/* Include bersama yang teksnya hanya tampil di dashboard talent, panel admin,
   aplikasi, atau catatan keamanan. Tetap diperiksa, tapi dilaporkan terpisah
   karena bagian itu memang sengaja berbahasa Indonesia. */
const BERKAS_TALENT_ADMIN = [
    'includes/talent-kontrol.php', 'includes/admin.php', 'includes/push.php', 'includes/level.php',
    'includes/services.php', 'includes/identitas.php', 'includes/offline.php', 'includes/pendaftaran.php',
    'includes/security.php', 'includes/profil.php', 'includes/foto.php', 'includes/talent-urut.php',
];

function lapor(string $berkas, int $baris, string $jenis, string $teks): void
{
    global $laporan, $akar;
    if (in_array(str_replace($akar . '/', '', $berkas), BERKAS_TALENT_ADMIN, true)) {
        $jenis = 'talent-admin/' . $jenis;
    }
    $teks = bahasa_normal($teks);
    if ($teks === '' || mb_strlen($teks) > 700) {
        $teks = mb_substr($teks, 0, 700) . '…';
    }
    $kunci = $jenis . "\t" . $teks;
    $rel = str_replace($akar . '/', '', $berkas);
    if (!isset($laporan[$kunci])) {
        $laporan[$kunci] = [];
    }
    $laporan[$kunci][$rel . ':' . $baris] = true;
}

/** HTML lewat penerjemah asli; yang lolos tanpa terjemahan dilaporkan. */
function periksa_html(string $berkas, int $baris, string $html): void
{
    /* Awal token masih di dalam tag yang dibuka sebelum tag PHP. */
    $gt = strpos($html, '>');
    $lt = strpos($html, '<');
    if ($gt !== false && ($lt === false || $gt < $lt)) {
        periksa_atribut_lepas($berkas, $baris, substr($html, 0, $gt));
        $html = substr($html, $gt + 1);
    }
    /* Akhir token berhenti di tengah tag. */
    $lt = strrpos($html, '<');
    if ($lt !== false && strpos($html, '>', $lt) === false) {
        periksa_atribut_lepas($berkas, $baris, substr($html, $lt));
        $html = substr($html, 0, $lt);
    }
    periksa_atribut_lepas($berkas, $baris, (string) preg_replace('~\b(placeholder|title|aria-label|alt)\s*=~i', 'x=', $html));
    if (!preg_match('/\p{L}/u', strip_tags($html)) && !preg_match('~\s(placeholder|title|aria-label|alt|content|value|data-[a-z-]+)\s*=~i', $html)) {
        return;
    }
    $GLOBALS['__bahasa_sisa'] = [];
    bahasa_html($html);
    foreach (array_keys($GLOBALS['__bahasa_sisa'] ?? []) as $k) {
        [$jenis, $teks] = explode("\t", $k, 2);
        if ($jenis === 'kalimat') {
            continue;
        }
        if (!mirip_indonesia($teks) && !mirip_label($teks)) {
            continue;
        }
        lapor($berkas, $baris, $jenis === 'teks' ? 'html' : $jenis, $teks);
    }
    $GLOBALS['__bahasa_sisa'] = [];
}

/** Kamus yang dikirim ke browser. */
function kamus_klien_siap(): array
{
    static $K = null;
    if ($K === null) {
        $k = bahasa_kamus_klien();
        $K = ['teks' => $k['t'], 'angka' => $k['a'], 'pola' => $k['p']];
    }
    return $K;
}

function terjemah_klien(string $s): ?string
{
    $s = bahasa_normal($s);
    $K = kamus_klien_siap();
    if (isset($K['teks'][$s])) {
        return $K['teks'][$s];
    }
    if (preg_match('~^(?:[\w.+-]+@[\w-]+(?:\.[\w-]+)+|@[\w.]+|(?:https?://|www\.)\S+)$~u', $s)) {
        return $s;
    }
    $j = bahasa_jadwal($s) ?? bahasa_tanggal($s);
    if ($j !== null) {
        return $j;
    }
    return bahasa_cari_angka($s, $K) ?? bahasa_cari_pola($s, $K);
}

function periksa_js(string $berkas, int $barisAwal, string $js): void
{
    /* Komentar dibuang (panjang baris dipertahankan supaya nomor baris tetap benar). */
    $js = (string) preg_replace_callback('~/\*.*?\*/~s', static fn ($m) => str_repeat("\n", substr_count($m[0], "\n")), $js);
    $js = (string) preg_replace('~^[ \t]*//[^\n]*~m', '', $js);
    if (!preg_match_all('~\'(?:[^\'\\\\\n]|\\\\.)*\'|"(?:[^"\\\\\n]|\\\\.)*"|`(?:[^`\\\\]|\\\\.)*`~', $js, $m, PREG_OFFSET_CAPTURE)) {
        return;
    }
    foreach ($m[0] as [$lit, $pos]) {
        $isi = substr($lit, 1, -1);
        $isi = (string) preg_replace('~\\\\u([0-9a-fA-F]{4})~', '&#x$1;', $isi);
        $isi = html_entity_decode(stripcslashes($isi), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $baris = $barisAwal + substr_count(substr($js, 0, $pos), "\n");
        /* Kalimat bertag yang utuh ada di kamus (misalnya pesan krisis Kirana). */
        if (strpos($isi, '<') !== false && terjemah_klien(bahasa_kunci_html($isi)) !== null) {
            continue;
        }
        /* Daftar kata kunci pencocok ketikan pengunjung: huruf kecil semua,
           di dalam larik. Tidak pernah tampil, jadi tidak perlu kamus. */
        $sebelum = rtrim(substr($js, 0, $pos));
        if ($lit[0] !== '`' && !preg_match('/\p{Lu}/u', $isi) && preg_match('~[\[,]$~', $sebelum)) {
            continue;
        }
        /* Template literal: bagian ${...} memutus kalimat. */
        $bagian = $lit[0] === '`' ? preg_split('~\$\{[^}]*\}~', $isi) : [$isi];
        foreach ($bagian as $b) {
            foreach (preg_split('~<[^>]+>~', $b) ?: [] as $teks) {
                $t = bahasa_normal($teks);
                if ($t === '' || !preg_match('/\p{L}{2}/u', $t) || jelas_kode($t) || !mirip_indonesia($t)) {
                    continue;
                }
                if (terjemah_klien($t) !== null) {
                    continue;
                }
                $jenis = bahasa_teks_inti($t) !== null ? 'js-hanya-halaman' : 'js';
                lapor($berkas, $baris, $jenis, $t);
            }
        }
    }
}

function periksa_string_php(string $berkas, int $baris, string $isi): void
{
    $t = bahasa_normal($isi);
    if ($t === '' || !preg_match('/\p{L}{2}/u', $t)) {
        return;
    }
    /* Potongan tag yang dirangkai di PHP: '" title="..." >'. */
    if (preg_match('~\b(?:placeholder|title|aria-label|alt)\s*=\s*["\']~i', $isi) && !preg_match('~<[a-zA-Z/][^>]*>~', $isi)) {
        periksa_atribut_lepas($berkas, $baris, $isi);
        return;
    }
    if (jelas_kode($t)) {
        return;
    }
    if (strpos($t, '<') !== false && preg_match('~<[a-zA-Z/][^>]*>~', $t)) {
        periksa_html($berkas, $baris, $isi);
        return;
    }
    if (!mirip_indonesia($t)) {
        return;
    }
    if (bahasa_teks_inti($t) !== null) {
        return;
    }
    /* Pesan sprintf: %s dan %d diganti contoh supaya kamus angka dan pola bisa dicoba. */
    if (preg_match('~%[sd]~', $t)) {
        $contoh = (string) preg_replace(['~%d~', '~%s~'], ['2', 'Nadia'], $t);
        if (bahasa_teks_inti($contoh) !== null) {
            return;
        }
    }
    lapor($berkas, $baris, 'php', $t);
}

/**
 * Nilai contoh pengganti <?= ... ?> saat HTML halaman dirakit ulang, supaya
 * kalimat seperti "Beri rating untuk <?= $nama ?>" diperiksa utuh seperti
 * saat halaman tampil, bukan sebagai potongan.
 */
function contoh_nilai(string $ekspresi): string
{
    if (preg_match('~csrf_field|ikon\s*\(|render_stars|lencana|json_encode|nl2br|\bfoto_|avatar_color|http_build_query|rawurlencode|urlencode|\burl\b|_url\(|APP_URL~i', $ekspresi)) {
        return '';
    }
    if (preg_match('~rupiah~i', $ekspresi)) {
        return 'Rp20.000';
    }
    if (preg_match('~\bdate\s*\(\s*[\'"]Y[\'"]\s*\)~', $ekspresi)) {
        return '2026';
    }
    if (preg_match('~\bdate\s*\(|tanggal~i', $ekspresi)) {
        return '30 Sep 2026';
    }
    if (preg_match('~\(int\)|\(float\)|count\s*\(|number_format|jumlah|\$jml|total|persen|diskon|progres|\bumur|\[.age.\]|tahun~i', $ekspresi)) {
        return '2';
    }
    return '123';
}

/** HTML hasil rakitan: <script> diperiksa sebagai JS, <style> dibuang, sisanya lewat penerjemah. */
function periksa_rakitan(string $berkas, int $baris, string $html): void
{
    $html = (string) preg_replace_callback('~<script\b(?![^>]*\bsrc=)(?![^>]*application/ld\+json)[^>]*>(.*?)</script\s*>~is', static function ($m) use ($berkas, $baris, $html) {
        periksa_js($berkas, $baris + substr_count(substr($html, 0, (int) strpos($html, $m[0])), "\n"), $m[1]);
        return '';
    }, $html);
    /* Skrip yang terbelah blok PHP: potongan di rakitan ini saja. */
    if (preg_match('~<script\b(?![^>]*\bsrc=)[^>]*>(?!.*</script)(.*)$~is', $html, $m)) {
        periksa_js($berkas, $baris, $m[1]);
        $html = substr($html, 0, -strlen($m[0]));
    }
    if (stripos($html, '<script') === false && preg_match('~^(.*?)</script\s*>~is', $html, $m)) {
        periksa_js($berkas, $baris, $m[1]);
        $html = substr($html, strlen($m[0]));
    }
    $html = (string) preg_replace('~<style\b[^>]*>.*?</style\s*>~is', '', $html);
    $html = (string) preg_replace('~<script\b[^>]*application/ld\+json[^>]*>.*?</script\s*>~is', '', $html);
    periksa_html($berkas, $baris, $html);
}

/* ---------------- jalan ---------------- */

foreach (array_keys($berkasPhp) as $f) {
    $src = (string) file_get_contents($f);
    $token = token_get_all($src);
    $n = count($token);

    /* Langkah 1: HTML dirakit ulang. <?= ?> diganti nilai contoh; blok PHP
       lain (if, foreach) memutus rakitan karena isinya bisa cabang berbeda. */
    $rakit = '';
    $rakitBaris = 1;
    for ($i = 0; $i < $n; $i++) {
        $t = $token[$i];
        if (!is_array($t)) {
            continue;
        }
        if ($t[0] === T_INLINE_HTML) {
            if ($rakit === '') {
                $rakitBaris = $t[2];
            }
            $rakit .= $t[1];
            continue;
        }
        if ($t[0] === T_OPEN_TAG_WITH_ECHO || $t[0] === T_OPEN_TAG) {
            $ekspresi = '';
            $j = $i + 1;
            while ($j < $n && !(is_array($token[$j]) && $token[$j][0] === T_CLOSE_TAG)) {
                $ekspresi .= is_array($token[$j]) ? $token[$j][1] : $token[$j];
                $j++;
            }
            $gema = $t[0] === T_OPEN_TAG_WITH_ECHO
                || (bool) preg_match('~^\s*(?:echo|print)\b[^;]*;?\s*$~s', $ekspresi);
            if ($gema) {
                $rakit .= contoh_nilai($ekspresi);
            } else {
                if ($rakit !== '') {
                    periksa_rakitan($f, $rakitBaris, $rakit);
                }
                $rakit = '';
            }
            $i = $j;
        }
    }
    if ($rakit !== '') {
        periksa_rakitan($f, $rakitBaris, $rakit);
    }

    /* Langkah 2: string PHP. */
    foreach ($token as $i => $t) {
        if (!is_array($t)) {
            continue;
        }
        [$id, $teks, $baris] = $t;
        if ($id === T_CONSTANT_ENCAPSED_STRING) {
            /* Argumen error_log dan kunci array tidak tampil ke pengunjung. */
            $sebelum = '';
            for ($j = $i - 1; $j >= 0 && $j > $i - 4; $j--) {
                $sebelum = (is_array($token[$j]) ? $token[$j][1] : $token[$j]) . $sebelum;
            }
            if (preg_match('~error_log\s*\($|\[\s*$~', $sebelum)) {
                continue;
            }
            $sesudah = '';
            for ($j = $i + 1; $j < count($token) && $j < $i + 3; $j++) {
                $sesudah .= is_array($token[$j]) ? $token[$j][1] : $token[$j];
            }
            if (preg_match('~^\s*\]~', $sesudah) && preg_match('~\[\s*$~', $sebelum)) {
                continue;
            }
            $q = $teks[0];
            $isi = substr($teks, 1, -1);
            $isi = $q === "'" ? str_replace(["\\'", '\\\\'], ["'", '\\'], $isi) : stripcslashes($isi);
            periksa_string_php($f, $baris, $isi);
            continue;
        }
        if ($id === T_ENCAPSED_AND_WHITESPACE) {
            periksa_string_php($f, $baris, stripcslashes($teks));
        }
    }
}
foreach (array_keys($berkasJs) as $f) {
    periksa_js($f, 1, (string) file_get_contents($f));
}

/* ---------------- laporan ---------------- */

ksort($laporan);
$per = [];
foreach ($laporan as $k => $lokasi) {
    [$jenis, $teks] = explode("\t", $k, 2);
    $per[$jenis][] = '[' . implode(', ', array_slice(array_keys($lokasi), 0, 3)) . (count($lokasi) > 3 ? ', …' : '') . '] ' . $teks;
}
echo '== Berkas PHP: ' . count($berkasPhp) . ', JS: ' . count($berkasJs) . " ==\n";
foreach (array_keys($berkasPhp + $berkasJs) as $f) {
    echo '  ' . str_replace($akar . '/', '', $f) . "\n";
}
echo "\n== Belum ada di kamus: " . count($laporan) . " ==\n";
foreach ($per as $jenis => $daftar) {
    echo "\n##### " . $jenis . ' (' . count($daftar) . ")\n" . implode("\n", $daftar) . "\n";
}
