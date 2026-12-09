<?php
/**
 * TemanCerita - Helper Functions
 * Validasi, sanitasi, CSRF, flash message, upload foto.
 */

/** Escape untuk output HTML (cegah XSS). */
function e(?string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
}

/** Redirect lalu stop eksekusi. */
function redirect(string $path): void
{
    header('Location: ' . $path);
    exit;
}

/**
 * Alihkan pengunjung sekarang juga, lalu kerjakan sisanya di belakang
 * (8 Des 2026). Dipakai setelah unggah bukti bayar: email dan Telegram ke
 * admin bisa makan beberapa detik, dan pengunjung tidak perlu menunggu itu.
 * Pesan flash harus sudah diset sebelum memanggil ini.
 */
function redirect_lalu(string $path, callable $kerja): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    ignore_user_abort(true);
    if (!headers_sent()) {
        header('Location: ' . $path);
        header('Content-Length: 0');
        header('Connection: close');
    }
    while (ob_get_level() > 0) {
        @ob_end_clean();
    }
    flush();
    if (function_exists('litespeed_finish_request')) {
        litespeed_finish_request();
    } elseif (function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
    }
    try {
        $kerja();
    } catch (Throwable $e) {
        error_log('[redirect_lalu] ' . $e->getMessage());
    }
    exit;
}

/** Trim + rapikan whitespace ganda. */
function sanitize_text(string $value): string
{
    $value = trim($value);
    $value = preg_replace('/\s+/', ' ', $value);
    return $value ?? '';
}

function validate_email(string $email): bool
{
    return (bool) filter_var(trim($email), FILTER_VALIDATE_EMAIL);
}

/**
 * Validasi & normalisasi nomor WhatsApp Indonesia ke format 62xxxxxxxxxx.
 * Menerima input seperti "08123456789", "+6281234567890", "62 812-3456-789".
 * Return null kalau tidak valid.
 */
function normalize_id_phone(string $phone): ?string
{
    $digits = preg_replace('/[^0-9]/', '', $phone) ?? '';
    if ($digits === '') {
        return null;
    }
    if (str_starts_with($digits, '0')) {
        $digits = '62' . substr($digits, 1);
    } elseif (str_starts_with($digits, '8')) {
        $digits = '62' . $digits;
    }
    if (!str_starts_with($digits, '62')) {
        return null;
    }
    // Panjang wajar nomor Indonesia setelah prefix 62: 9-13 digit
    $length = strlen($digits);
    if ($length < 10 || $length > 15) {
        return null;
    }
    return $digits;
}

function validate_password(string $password): bool
{
    return strlen($password) >= 8;
}

// ── CSRF ──────────────────────────────────────────────────────

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        sesi_buka_lagi();
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/* ── KUNCI SESI ────────────────────────────────────────────────
 *
 * PHP mengunci berkas sesi sejak session_start() sampai halaman selesai.
 * Selama satu halaman admin masih jalan, semua tab admin lain milik orang
 * yang sama menunggu di belakangnya. Satu proses lama (kirim email SMTP,
 * daftar ratusan baris) cukup untuk membuat seluruh admin panel terasa
 * macet, dan kalau antreannya panjang ujungnya "request timeout".
 *
 * sesi_lepas_kunci() menulis sesi lalu melepas kuncinya. Isi $_SESSION
 * tetap bisa dibaca sesudahnya. Pesan flash diambil lebih dulu supaya tetap
 * tampil sekali saja. Kalau sesudah dilepas ternyata masih ada yang perlu
 * ditulis (flash_set, token CSRF baru, keluar), sesi_buka_lagi() membukanya
 * kembali selama header belum terkirim.
 */
function sesi_lepas_kunci(): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return;
    }
    csrf_token();
    if (!array_key_exists('__tc_flash', $GLOBALS)) {
        $GLOBALS['__tc_flash'] = $_SESSION['flash'] ?? null;
        unset($_SESSION['flash']);
    }
    session_write_close();
}

/**
 * Jalankan pekerjaan sesudah jawaban sampai ke browser: halamannya langsung
 * terbuka, pekerjaannya (misalnya email pemberitahuan) jalan di belakang.
 * Kunci sesi dilepas dulu supaya tidak menahan permintaan berikutnya.
 */
function kerja_sesudah_respons(callable $kerja): void
{
    register_shutdown_function(static function () use ($kerja): void {
        if (session_status() === PHP_SESSION_ACTIVE) {
            @session_write_close();
        }
        if (function_exists('fastcgi_finish_request')) {
            @fastcgi_finish_request();
        } elseif (function_exists('litespeed_finish_request')) {
            @litespeed_finish_request();
        }
        @ignore_user_abort(true);
        @set_time_limit(90);
        try {
            $kerja();
        } catch (Throwable $e) {
            error_log('[latar] ' . $e->getMessage());
        }
    });
}

/** Buka lagi sesi yang kuncinya sudah dilepas. Benar kalau sesi aktif. */
function sesi_buka_lagi(): bool
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return true;
    }
    if (session_status() === PHP_SESSION_DISABLED || headers_sent() || session_id() === '') {
        return false;
    }
    return @session_start();
}

/**
 * Jalankan pekerjaan yang menunggu jaringan (SMTP, Telegram, Google) tanpa
 * memegang kunci sesi, lalu buka sesinya lagi untuk flash dan redirect.
 */
function sesi_tanpa_kunci(callable $kerja)
{
    $tadiAktif = session_status() === PHP_SESSION_ACTIVE && !headers_sent();
    if ($tadiAktif) {
        session_write_close();
    }
    try {
        return $kerja();
    } finally {
        if ($tadiAktif) {
            sesi_buka_lagi();
        }
    }
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function csrf_verify(?string $token): bool
{
    if (empty($_SESSION['csrf_token']) || empty($token)) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Dipanggil di awal setiap handler POST. Menghentikan request kalau token invalid.
 *
 * Penyebab paling sering bukan serangan, tapi sesi yang kedaluwarsa: orang
 * membuka formulir, pergi ke aplikasi lain, lalu kembali dan menekan kirim.
 * Dulu jawabannya berupa teks polos dengan status 403, dan peramban bawaan
 * WhatsApp atau Instagram menggantinya dengan layar "halaman tidak tersedia"
 * yang tidak menjelaskan apa pun. Sekarang yang muncul halaman utuh berbahasa
 * Indonesia lengkap dengan tombol untuk mengulang, dan formulirnya bisa
 * dilanjutkan tanpa mengetik ulang dari nol.
 *
 * Permintaannya tetap ditolak. Yang berubah hanya cara memberitahunya.
 */
function csrf_require(): void
{
    $token = $_POST['csrf_token'] ?? null;
    if (csrf_verify($token)) {
        return;
    }

    /* Sesi baru supaya token berikutnya valid dan orangnya bisa langsung coba lagi. */
    if (session_status() !== PHP_SESSION_ACTIVE) {
        @session_start();
    }

    csrf_halaman_kedaluwarsa();
}

/**
 * Alamat untuk mengulang formulir yang barusan gagal.
 * Hanya jalur di dalam situs sendiri yang dipakai, tidak pernah alamat luar.
 */
function csrf_alamat_ulang(): string
{
    $jalur = (string) ($_SERVER['REQUEST_URI'] ?? '/');
    $jalur = explode('?', $jalur)[0];
    if ($jalur === '' || $jalur[0] !== '/' || strpos($jalur, '//') === 0) {
        $jalur = '/';
    }

    /* Beberapa isian aman dibawa kembali supaya tidak perlu diketik ulang.
       Sengaja tidak termasuk kode OTP maupun password. */
    $bawa = [];
    foreach (['role', 'email'] as $kunci) {
        $nilai = trim((string) ($_POST[$kunci] ?? ''));
        if ($nilai !== '' && mb_strlen($nilai) <= 190) {
            $bawa[$kunci] = $nilai;
        }
    }

    return $jalur . ($bawa ? '?' . http_build_query($bawa) : '');
}

/** Halaman ramah pengganti layar error peramban. */
function csrf_halaman_kedaluwarsa(): void
{
    $ulang = csrf_alamat_ulang();

    http_response_code(200); // supaya peramban dalam aplikasi menampilkan halaman ini, bukan layar errornya sendiri
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    /* Pengunjung situs versi Inggris mendapat halaman ini dalam bahasa Inggris
       (includes/bahasa.php). Di halaman lain bahasa_aktif() selalu 'id'. */
    require_once __DIR__ . '/bahasa.php';
    bahasa_mulai();

    echo '<!DOCTYPE html><html lang="' . bahasa_aktif() . '"><head><meta charset="UTF-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1.0">'
        . '<meta name="robots" content="noindex">'
        . '<title>Sesi kedaluwarsa | TemanCerita</title>'
        . '<style>'
        . 'body{margin:0;font-family:system-ui,-apple-system,Segoe UI,Roboto,Arial,sans-serif;background:#0F2D8A;color:#1F2A44;'
        . 'display:flex;align-items:center;justify-content:center;min-height:100vh;padding:24px;box-sizing:border-box;}'
        . '.kotak{background:#fff;border-radius:18px;padding:30px 26px;max-width:430px;width:100%;box-shadow:0 18px 50px rgba(0,0,0,.25);}'
        . 'h1{margin:0 0 10px;font-size:21px;color:#0F2D8A;}'
        . 'p{margin:0 0 12px;font-size:15px;line-height:1.7;color:#33415C;}'
        . 'ul{margin:0 0 16px;padding-left:20px;font-size:14.5px;line-height:1.8;color:#33415C;}'
        . '.tombol{display:block;text-align:center;background:#1848CC;color:#fff;text-decoration:none;font-weight:600;'
        . 'padding:13px 18px;border-radius:12px;font-size:15px;}'
        . '.tombol.kedua{background:#fff;color:#33415C;border:1px solid #D5DCEA;margin-top:9px;}'
        . '.kecil{font-size:12.5px;color:#6B7280;margin-top:16px;margin-bottom:0;}'
        . '</style></head><body><div class="kotak">'
        . '<h1>Sesi kamu kedaluwarsa</h1>'
        . '<p>Halaman tadi dibuka terlalu lama sebelum tombol kirim ditekan, jadi datanya tidak kami terima. Ini bukan karena akunmu bermasalah.</p>'
        . '<p>Supaya lancar, coba begini:</p>'
        . '<ul>'
        . '<li>Ambil dulu kodenya dari email, baru buka halamannya</li>'
        . '<li>Isi dan kirim tanpa berpindah aplikasi terlalu lama</li>'
        . '<li>Kalau membukanya dari dalam WhatsApp, pilih Buka di peramban supaya lebih stabil</li>'
        . '</ul>'
        . '<a class="tombol" href="' . e($ulang) . '">Coba lagi</a>'
        . '<a class="tombol kedua" href="' . e(rtrim(defined('APP_URL') ? APP_URL : '', '/')) . '/">Kembali ke beranda</a>'
        . '<p class="kecil">Masih tidak bisa juga? Kabari tim kami lewat grup WhatsApp, nanti kami bantu manual.</p>'
        . '</div></body></html>';
    exit;
}

// ── FLASH MESSAGES ────────────────────────────────────────────

function flash_set(string $type, string $message): void
{
    sesi_buka_lagi();
    unset($GLOBALS['__tc_flash']);
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function flash_get(): ?array
{
    if (array_key_exists('__tc_flash', $GLOBALS)) {
        $flash = $GLOBALS['__tc_flash'];
        unset($GLOBALS['__tc_flash']);
        if (!empty($flash)) {
            return $flash;
        }
    }
    if (empty($_SESSION['flash'])) {
        return null;
    }
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $flash;
}

// ── UPLOAD FOTO ───────────────────────────────────────────────

/**
 * Validasi & pindahkan file upload foto profil.
 *
 * @param string $fieldName nama field $_FILES
 * @param string|null $oldPathToDelete path relatif foto lama (akan dihapus kalau upload baru sukses)
 * @return array{ok: bool, path: ?string, error: ?string} path adalah path relatif (untuk disimpan di DB)
 */
function handle_photo_upload(string $fieldName, ?string $oldPathToDelete = null): array
{
    if (empty($_FILES[$fieldName]) || $_FILES[$fieldName]['error'] === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true, 'path' => null, 'error' => null]; // tidak ada file, bukan error
    }

    $file = $_FILES[$fieldName];

    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'path' => null, 'error' => 'Upload foto gagal (kode error: ' . $file['error'] . ').'];
    }

    if ($file['size'] > MAX_UPLOAD_BYTES) {
        return ['ok' => false, 'path' => null, 'error' => 'Ukuran foto maksimal 2MB.'];
    }

    // Validasi tipe file berdasarkan isi file, bukan hanya ekstensi/mime dari browser
    $imageInfo = @getimagesize($file['tmp_name']);
    if ($imageInfo === false) {
        return ['ok' => false, 'path' => null, 'error' => 'File yang diupload bukan gambar yang valid.'];
    }

    $allowedTypes = [
        IMAGETYPE_JPEG => 'jpg',
        IMAGETYPE_PNG => 'png',
        IMAGETYPE_WEBP => 'webp',
    ];
    $imageType = $imageInfo[2];
    if (!isset($allowedTypes[$imageType])) {
        return ['ok' => false, 'path' => null, 'error' => 'Format foto harus JPG, PNG, atau WEBP.'];
    }

    if (!is_dir(UPLOAD_DIR)) {
        @mkdir(UPLOAD_DIR, 0755, true);
    }

    $ext = $allowedTypes[$imageType];
    $filename = bin2hex(random_bytes(16)) . '.' . $ext;
    $destination = rtrim(UPLOAD_DIR, '/') . '/' . $filename;

    if (!move_uploaded_file($file['tmp_name'], $destination)) {
        return ['ok' => false, 'path' => null, 'error' => 'Gagal menyimpan file foto di server.'];
    }

    if ($oldPathToDelete) {
        $oldFull = rtrim(UPLOAD_DIR, '/') . '/' . basename($oldPathToDelete);
        if (is_file($oldFull)) {
            @unlink($oldFull);
        }
    }

    return ['ok' => true, 'path' => UPLOAD_URL . '/' . $filename, 'error' => null];
}

// ── MISC ──────────────────────────────────────────────────────

function initials(string $name): string
{
    $parts = preg_split('/\s+/', trim($name));
    $letters = array_map(fn($w) => mb_strtoupper(mb_substr($w, 0, 1)), array_filter($parts));
    return implode('', array_slice($letters, 0, 2));
}

/** Warna avatar konsisten berdasarkan nama (deterministik, bukan acak tiap render). */
function avatar_color(string $seed): string
{
    $palette = ['#2F5FD8', '#1B3FA8', '#5A4BD8', '#8A3A72', '#3E5FA8', '#7A3550', '#2A72C8'];
    $hash = crc32($seed);
    return $palette[$hash % count($palette)];
}

/* Label minat sengaja tanpa emoji. Warna pilnya diatur MINAT_TAG_CLASS di
   bawah, jadi pembedanya sudah ada tanpa perlu ikon yang bentuknya berubah-ubah
   antar perangkat. Label ini juga ikut terbawa ke ekspor Excel dan Google
   Sheets, dan di sana emoji cuma jadi karakter aneh. */
const MINAT_LABELS = [
    'musik' => 'Musik',
    'otomotif' => 'Otomotif',
    'traveling' => 'Traveling',
    'sports' => 'Sports',
    'gaming' => 'Gaming',
    'film' => 'Film',
    'kuliner' => 'Kuliner',
    'lainnya' => 'Lainnya',
];

const MINAT_TAG_CLASS = [
    'musik' => 'tag-blue',
    'otomotif' => 'tag-green',
    'traveling' => 'tag-orange',
    'sports' => 'tag-pink',
    'gaming' => 'tag-purple',
    'film' => 'tag-red',
    'kuliner' => 'tag-green',
    'lainnya' => 'tag-blue',
];

// ── GENDER ────────────────────────────────────────────────────

const GENDER_LABELS = [
    'P' => 'Perempuan',
    'L' => 'Laki-laki',
];

// ── RATE / TARIF ──────────────────────────────────────────────

const MIN_RATE_PER_HOUR = 20000;

/**
 * Validasi rate: HARUS berupa angka bulat murni (tanpa huruf, simbol mata
 * uang, titik, koma, spasi, dsb) dan >= MIN_RATE_PER_HOUR. Menerima input
 * sebagai string (langsung dari $_POST) supaya kita bisa menolak input
 * seperti "20.000", "20rb", "Rp20000", "20000.5" yang secara PHP type-juggling
 * bisa lolos validasi numerik biasa.
 */
function validate_rate_input(string $raw): bool
{
    $raw = trim($raw);
    if ($raw === '' || !ctype_digit($raw)) {
        return false; // hanya digit 0-9 murni yang diterima, tidak ada tanda lain
    }
    $value = (int) $raw;
    return $value >= MIN_RATE_PER_HOUR;
}

/** Format rate untuk ditampilkan, mis. 20000 -> "Rp20.000/jam". */
function format_rate(int $ratePerHour): string
{
    return 'Rp' . number_format($ratePerHour, 0, ',', '.') . '/jam';
}

/** Format harga total, mis. 45000 -> "Rp45.000". */
function format_rupiah(int $amount): string
{
    return 'Rp' . number_format($amount, 0, ',', '.');
}

// ── ORDER ─────────────────────────────────────────────────────

/** Pilihan durasi sesi yang bisa dipesan customer, dalam menit. */
const ORDER_DURATIONS = [30, 60, 90, 120];

/** Durasi untuk sesi offline (menit): 2, 4, 6, 8 jam. */
const OFFLINE_DURATIONS = [120, 240, 360, 480];

const MIN_OFFLINE_RATE_PER_HOUR = 50000;

/** Label durasi yang enak dibaca, misal 120 menit jadi '2 jam'. */
function duration_label(int $minutes): string
{
    if ($minutes >= 1440 && $minutes % 1440 === 0) {
        return ($minutes / 1440) . ' hari';
    }
    if ($minutes % 60 === 0) {
        return ($minutes / 60) . ' jam';
    }
    return $minutes . ' menit';
}

/** Hitung total harga: rate per jam dikonversi ke basis durasi (menit). */
function calculate_order_price(int $ratePerHour, int $durationMinutes): int
{
    return (int) round($ratePerHour * $durationMinutes / 60);
}

// ── RATING ────────────────────────────────────────────────────

function validate_rating_value(int $rating): bool
{
    return $rating >= 1 && $rating <= 5;
}

/**
 * Bintang penilaian statis (tampilan saja, bukan input).
 *
 * Dulu memakai karakter bintang biasa. Sekarang memakai ikon SVG yang sama
 * dengan bintang di seksi testimoni, supaya bentuknya seragam di seluruh situs
 * dan tidak berubah mengikuti huruf yang kebetulan tersedia di perangkat.
 */
function render_stars(float $rating): string
{
    require_once __DIR__ . '/ikon.php';

    return ikon_bintang($rating);
}

/**
 * Foto talent bulat untuk tabel admin. Kalau ada fotonya, bisa diklik untuk
 * membuka ukuran penuh di tab baru. Kalau belum ada, dipakai lingkaran
 * berinisial supaya barisnya tetap rapi dan ketahuan siapa yang belum unggah.
 *
 * @param array  $t      baris talent, minimal punya name dan photo_path
 * @param int    $ukuran diameter dalam piksel
 * @param string $awalan awalan path, isi '../' kalau dipanggil dari folder admin
 */
function foto_talent(array $t, int $ukuran = 48, string $awalan = ''): string
{
    $nama = (string) ($t['name'] ?? '');
    $gaya = 'width:' . $ukuran . 'px;height:' . $ukuran . 'px;border-radius:50%;object-fit:cover;'
        . 'border:2px solid #E5E9F5;background:#EEF2FB;flex-shrink:0;';

    if (!empty($t['photo_path'])) {
        $url = $awalan . ltrim((string) $t['photo_path'], '/');
        /* Lingkaran 30 sampai 88 piksel tidak butuh foto asli (rata-rata
           350 KB, ada yang 2 MB). Daftar order dan hasil tes yang memuat
           ratusan baris dulu menarik puluhan MB gambar. Yang ditampilkan
           sekarang salinan kecil; tautannya tetap ke foto asli. */
        $src = $url;
        if ($ukuran <= 160) {
            require_once __DIR__ . '/foto.php';
            if (function_exists('foto_admin')) {
                $src = foto_admin((string) $t['photo_path'], $awalan);
            }
        }
        return '<a href="' . e($url) . '" target="_blank" rel="noopener" title="Lihat foto ukuran penuh">'
            . '<img src="' . e($src) . '" alt="Foto ' . e($nama) . '" width="' . $ukuran . '" height="' . $ukuran . '" loading="lazy" decoding="async" style="display:block;' . $gaya . '">'
            . '</a>';
    }

    $pecah = preg_split('/\s+/u', trim($nama)) ?: [];
    $inisial = '';
    foreach ($pecah as $kata) {
        if ($kata !== '' && mb_strlen($inisial) < 2) {
            $inisial .= mb_strtoupper(mb_substr($kata, 0, 1));
        }
    }
    if ($inisial === '') {
        $inisial = '?';
    }
    $palet = ['#4B7BEF', '#7A6BE8', '#C77D2E', '#3E7AD8', '#B0566E', '#3E6FA8'];
    $warna = $palet[abs(crc32($nama)) % count($palet)];

    return '<span title="Talent ini belum mengunggah foto" style="' . $gaya
        . 'background:' . $warna . ';color:#fff;font-weight:700;border-color:' . $warna . ';'
        . 'display:flex;align-items:center;justify-content:center;'
        . 'font-size:' . (int) round($ukuran * 0.36) . 'px;">' . e($inisial) . '</span>';
}

/**
 * Sandi sementara untuk reset darurat lewat admin.
 *
 * Dibuat supaya gampang dibacakan lewat telepon dan diketik di HP: tanpa huruf
 * yang mirip angka (i, l, o), tanpa angka 0 dan 1, tanpa simbol yang sulit
 * dicari di papan ketik ponsel. Ruang tebakannya 23^4 x 8^4 lebih dari 1,1
 * miliar kombinasi, dan sandi ini hanya dipakai sekali lalu diganti pemiliknya.
 */
function sandi_sementara(): string
{
    $huruf = 'abcdefghjkmnpqrstuvwxyz';
    $angka = '23456789';
    $hasil = '';
    for ($i = 0; $i < 4; $i++) {
        $hasil .= $huruf[random_int(0, strlen($huruf) - 1)];
    }
    $hasil .= '-';
    for ($i = 0; $i < 4; $i++) {
        $hasil .= $angka[random_int(0, strlen($angka) - 1)];
    }

    return $hasil;
}

/* ── Simpanan angka menu admin (lihat includes/admin-nav.php) ─────────── */
if (!defined('ADMIN_NAV_HITUNG_DETIK')) {
    define('ADMIN_NAV_HITUNG_DETIK', 20);
}

if (!function_exists('admin_nav_hitung_berkas')) {
function admin_nav_hitung_berkas(): string
{
    return dirname(__DIR__) . '/cron/nav-hitung.json';
}

/** Buang simpanan angka menu supaya halaman berikutnya menghitung ulang. */
function admin_nav_hitung_buang(): void
{
    @unlink(admin_nav_hitung_berkas());
}
}

/**
 * Rapatkan HTML halaman admin sebelum dikirim: indentasi kode PHP (spasi dan
 * baris kosong) ikut terkirim ke browser dan memakan sekitar sepertiga ukuran
 * halaman daftar. Setiap deretan spasi yang mengandung baris baru diganti satu
 * baris baru, jadi tampilan tidak berubah (spasi antarkata tetap ada).
 * Isi <pre>, <textarea>, dan <script> tidak disentuh. Jawaban yang bukan HTML
 * (unduhan Excel, gambar KTP) dikembalikan apa adanya.
 */
function admin_rapatkan_html(string $isi, int $fase = PHP_OUTPUT_HANDLER_END): string
{
    if ($isi === '') {
        return $isi;
    }
    foreach (headers_list() as $h) {
        if (stripos($h, 'content-type:') === 0 && stripos($h, 'text/html') === false) {
            return $isi;
        }
    }
    $bagian = preg_split('#(<(pre|textarea|script)\b[^>]*>.*?</\2>)#is', $isi, -1, PREG_SPLIT_DELIM_CAPTURE);
    if (!is_array($bagian)) {
        return $isi;
    }
    $hasil = '';
    $n = count($bagian);
    for ($i = 0; $i < $n; $i++) {
        $potong = $bagian[$i];
        if ($i % 3 === 1) {
            $hasil .= $potong;      /* blok yang dilindungi, utuh */
            $i++;                   /* lewati nama tag hasil tangkapan kedua */
            continue;
        }
        $hasil .= preg_replace('/[ \t]*\n\s*/', "\n", $potong) ?? $potong;
    }
    return $hasil;
}


/* Mode aplikasi Android (8 Des 2026): tc_aplikasi() dipakai di banyak halaman. */
require_once __DIR__ . '/aplikasi.php';
