<?php
/**
 * Ruang Ceri: maskot, penghitung kunjungan, dan data bersama untuk halaman Ceri.
 * Dibuat 30 Sep 2026 (rencana growth 90 hari).
 *
 * Semua fungsi di sini dirancang GAGAL DENGAN DIAM: kalau database atau berkas
 * bermasalah, halaman tetap tampil normal. Penghitung kunjungan tidak menyimpan
 * IP; yang disimpan hanya sidik acak harian (hash IP+browser+tanggal+garam).
 */

if (is_file(__DIR__ . '/ceri-rahasia.php')) {
    require_once __DIR__ . '/ceri-rahasia.php';
}
if (!defined('CERI_GARAM')) { define('CERI_GARAM', 'tc-ceri'); }
if (!defined('CERI_TOKEN')) { define('CERI_TOKEN', ''); }
if (!defined('TIKTOK_HANDLE')) { define('TIKTOK_HANDLE', 'temanceritaa.com'); }
if (!defined('TIKTOK_URL')) { define('TIKTOK_URL', 'https://www.tiktok.com/@temanceritaa.com'); }

/** Sekarang dalam WIB. */
function ceri_sekarang(): DateTimeImmutable
{
    return new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta'));
}

/** Alamat aset dengan penanda versi (pakai aset_ver bila tersedia). */
function ceri_aset(string $jalur): string
{
    if (function_exists('aset_ver')) {
        return aset_ver($jalur);
    }
    $f = __DIR__ . '/..' . $jalur;
    return $jalur . (is_file($f) ? '?v=' . filemtime($f) : '');
}

/** Tag <img> Ceri. Pose: utama, melambai, mendengarkan, mengantuk, sayang, senang, kaget, mengedip. */
function ceri_img(string $pose = 'melambai', int $lebar = 160, string $kelas = '', string $alt = 'Ceri, maskot TemanCerita', bool $malas = true): string
{
    $ok = ['utama', 'melambai', 'mendengarkan', 'mengantuk', 'sayang', 'senang', 'kaget', 'mengedip'];
    if (!in_array($pose, $ok, true)) { $pose = 'utama'; }
    $kecil = $lebar <= 110 ? '-kecil' : '';
    $src = ceri_aset('/assets/img/ceri/ceri-' . $pose . $kecil . '.webp');
    $h = (int) round($lebar * 0.9);
    return '<img src="' . htmlspecialchars($src, ENT_QUOTES) . '" width="' . $lebar . '" height="' . $h . '" alt="' . htmlspecialchars($alt, ENT_QUOTES) . '"'
        . ($kelas !== '' ? ' class="' . htmlspecialchars($kelas, ENT_QUOTES) . '"' : '')
        . ($malas ? ' loading="lazy"' : '') . ' decoding="async" style="height:auto">';
}

/** Tambah utm ke tautan internal, supaya klik antarhalaman Ceri bisa dibaca. */
function ceri_utm(string $url, string $isi): string
{
    return $url . (strpos($url, '?') === false ? '?' : '&') . 'src=' . rawurlencode($isi);
}

/* ------------------------------------------------------------------ */
/* Penghitung kunjungan                                                */
/* ------------------------------------------------------------------ */

function ceri_driver(PDO $pdo): string
{
    try { return (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME); } catch (Throwable $e) { return 'mysql'; }
}

/** Buat tabel Ruang Ceri bila belum ada. Dipanggil hanya saat query pertama gagal. */
function ceri_siapkan_tabel(PDO $pdo): void
{
    if (ceri_driver($pdo) === 'sqlite') {
        $pdo->exec('CREATE TABLE IF NOT EXISTS tc_kunjungan_unik (tanggal TEXT NOT NULL, sidik TEXT NOT NULL, sumber TEXT NOT NULL DEFAULT \'langsung\', PRIMARY KEY (tanggal, sidik))');
        $pdo->exec('CREATE TABLE IF NOT EXISTS tc_kunjungan_harian (tanggal TEXT NOT NULL, sumber TEXT NOT NULL, halaman TEXT NOT NULL, tayang INTEGER NOT NULL DEFAULT 0, unik INTEGER NOT NULL DEFAULT 0, PRIMARY KEY (tanggal, sumber, halaman))');
        $pdo->exec('CREATE TABLE IF NOT EXISTS tc_curhat (id INTEGER PRIMARY KEY AUTOINCREMENT, dibuat TEXT NOT NULL, isi TEXT NOT NULL, suasana TEXT NOT NULL DEFAULT \'\', panggilan TEXT NOT NULL DEFAULT \'\', izin_konten INTEGER NOT NULL DEFAULT 0, status TEXT NOT NULL DEFAULT \'baru\', tanda TEXT NOT NULL DEFAULT \'\', sidik TEXT NOT NULL DEFAULT \'\')');
        return;
    }
    $pdo->exec('CREATE TABLE IF NOT EXISTS tc_kunjungan_unik (tanggal DATE NOT NULL, sidik CHAR(32) NOT NULL, sumber VARCHAR(20) NOT NULL DEFAULT \'langsung\', PRIMARY KEY (tanggal, sidik)) DEFAULT CHARSET=utf8mb4');
    $pdo->exec('CREATE TABLE IF NOT EXISTS tc_kunjungan_harian (tanggal DATE NOT NULL, sumber VARCHAR(20) NOT NULL, halaman VARCHAR(120) NOT NULL, tayang INT NOT NULL DEFAULT 0, unik INT NOT NULL DEFAULT 0, PRIMARY KEY (tanggal, sumber, halaman)) DEFAULT CHARSET=utf8mb4');
    $pdo->exec('CREATE TABLE IF NOT EXISTS tc_curhat (id INT AUTO_INCREMENT PRIMARY KEY, dibuat DATETIME NOT NULL, isi TEXT NOT NULL, suasana VARCHAR(20) NOT NULL DEFAULT \'\', panggilan VARCHAR(40) NOT NULL DEFAULT \'\', izin_konten TINYINT NOT NULL DEFAULT 0, status VARCHAR(12) NOT NULL DEFAULT \'baru\', tanda VARCHAR(12) NOT NULL DEFAULT \'\', sidik CHAR(32) NOT NULL DEFAULT \'\', INDEX (dibuat)) DEFAULT CHARSET=utf8mb4');
}

/** Jalankan fn($pdo); kalau gagal karena tabel belum ada, buat tabel lalu ulangi sekali. */
function ceri_db(PDO $pdo, callable $fn)
{
    try {
        return $fn($pdo);
    } catch (Throwable $e) {
        ceri_siapkan_tabel($pdo);
        return $fn($pdo);
    }
}

/** Dari mana pengunjung datang: src/utm_source, referer, atau browser dalam aplikasi. */
function ceri_sumber(): string
{
    $q = (string) ($_GET['src'] ?? ($_GET['utm_source'] ?? ''));
    if ($q !== '') {
        $q = strtolower(preg_replace('/[^a-z0-9_-]/i', '', $q));
        $peta = ['ig' => 'instagram', 'insta' => 'instagram', 'tt' => 'tiktok', 'wa' => 'whatsapp'];
        $q = $peta[$q] ?? $q;
        if ($q !== '') { return substr($q, 0, 20); }
    }
    $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
    $ref = strtolower((string) parse_url((string) ($_SERVER['HTTP_REFERER'] ?? ''), PHP_URL_HOST));
    $saya = strtolower((string) ($_SERVER['HTTP_HOST'] ?? 'temanceritaa.com'));
    if ($ref !== '') {
        if ($ref === $saya || substr($ref, -strlen('.' . $saya)) === '.' . $saya) { return 'internal'; }
        foreach (['instagram' => 'instagram', 'tiktok' => 'tiktok', 'google' => 'google', 'bing' => 'search', 'yahoo' => 'search', 'duckduckgo' => 'search', 'facebook' => 'facebook', 'fb.' => 'facebook', 't.co' => 'x', 'x.com' => 'x', 'twitter' => 'x', 'whatsapp' => 'whatsapp', 'wa.me' => 'whatsapp', 'youtube' => 'youtube', 'linktr' => 'linktree', 'threads' => 'threads'] as $cari => $nama) {
            if (strpos($ref, $cari) !== false) { return $nama; }
        }
        return 'lain';
    }
    if (preg_match('/Instagram/i', $ua)) { return 'instagram'; }
    if (preg_match('/musical_ly|TikTok|BytedanceWebview|trill/i', $ua)) { return 'tiktok'; }
    if (preg_match('/FBAN|FBAV/i', $ua)) { return 'facebook'; }
    return 'langsung';
}

/** Sidik harian anonim untuk menghitung pengunjung unik tanpa menyimpan IP. */
function ceri_sidik(?string $tanggal = null): string
{
    $ip = (string) ($_SERVER['HTTP_CF_CONNECTING_IP'] ?? ($_SERVER['REMOTE_ADDR'] ?? ''));
    $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
    $tanggal = $tanggal ?? ceri_sekarang()->format('Y-m-d');
    return substr(hash('sha256', CERI_GARAM . '|' . $tanggal . '|' . $ip . '|' . $ua), 0, 32);
}

function ceri_bot(): bool
{
    $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
    return $ua === '' || (bool) preg_match('/bot|crawl|spider|slurp|facebookexternalhit|meta-externalagent|preview|monitor|curl|wget|python|httpclient|headless|lighthouse|pingdom|uptime|scan|fetch|java\/|go-http|axios|okhttp|semrush|ahrefs|mj12|dataprovider|petal/i', $ua);
}

/**
 * Catat satu kunjungan halaman. Dipanggil dari header.php.
 * Dilewati untuk bot, permintaan non-GET, dan talent/admin yang sedang masuk.
 */
function ceri_hitung(PDO $pdo, bool $lewati = false): void
{
    try {
        if ($lewati || PHP_SAPI === 'cli' || ($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET' || ceri_bot()) { return; }
        $hari = ceri_sekarang()->format('Y-m-d');
        $sumber = ceri_sumber();
        $halaman = substr((string) (parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/'), 0, 120);
        if (preg_match('#^/talent/(\d+)#', $halaman)) { $halaman = '/talent/*'; }
        $sidik = ceri_sidik($hari);
        $sqlite = ceri_driver($pdo) === 'sqlite';
        ceri_db($pdo, function (PDO $pdo) use ($hari, $sumber, $halaman, $sidik, $sqlite) {
            $st = $pdo->prepare(($sqlite ? 'INSERT OR IGNORE' : 'INSERT IGNORE') . ' INTO tc_kunjungan_unik (tanggal, sidik, sumber) VALUES (?, ?, ?)');
            $st->execute([$hari, $sidik, $sumber]);
            $baru = $st->rowCount() > 0 ? 1 : 0;
            if ($sqlite) {
                $pdo->prepare('INSERT INTO tc_kunjungan_harian (tanggal, sumber, halaman, tayang, unik) VALUES (?, ?, ?, 1, ?) ON CONFLICT(tanggal, sumber, halaman) DO UPDATE SET tayang = tayang + 1, unik = unik + excluded.unik')->execute([$hari, $sumber, $halaman, $baru]);
            } else {
                $pdo->prepare('INSERT INTO tc_kunjungan_harian (tanggal, sumber, halaman, tayang, unik) VALUES (?, ?, ?, 1, ?) ON DUPLICATE KEY UPDATE tayang = tayang + 1, unik = unik + VALUES(unik)')->execute([$hari, $sumber, $halaman, $baru]);
            }
            return true;
        });
        // Bersih-bersih sidik lama sesekali (sidik hanya berguna di hari yang sama).
        if (mt_rand(1, 200) === 1) {
            $batas = ceri_sekarang()->modify('-3 days')->format('Y-m-d');
            $pdo->prepare('DELETE FROM tc_kunjungan_unik WHERE tanggal < ?')->execute([$batas]);
        }
    } catch (Throwable $e) {
        // diam: penghitung tidak boleh mengganggu halaman
    }
}

/** Catat kejadian (kuis selesai, curhat terkirim, dll) sebagai baris 'ev:nama'. */
function ceri_event(PDO $pdo, string $nama): bool
{
    $boleh = ['kuis_mulai', 'kuis_selesai', 'kuis_unduh', 'kuis_share', 'curhat_kirim', 'pesan_share', 'komik_buka', 'klik_tiktok', 'klik_ig', 'klik_talent'];
    if (!in_array($nama, $boleh, true) || ceri_bot()) { return false; }
    try {
        $hari = ceri_sekarang()->format('Y-m-d');
        $sqlite = ceri_driver($pdo) === 'sqlite';
        return (bool) ceri_db($pdo, function (PDO $pdo) use ($hari, $nama, $sqlite) {
            $sql = $sqlite
                ? 'INSERT INTO tc_kunjungan_harian (tanggal, sumber, halaman, tayang, unik) VALUES (?, \'event\', ?, 1, 0) ON CONFLICT(tanggal, sumber, halaman) DO UPDATE SET tayang = tayang + 1'
                : 'INSERT INTO tc_kunjungan_harian (tanggal, sumber, halaman, tayang, unik) VALUES (?, \'event\', ?, 1, 0) ON DUPLICATE KEY UPDATE tayang = tayang + 1';
            $pdo->prepare($sql)->execute([$hari, 'ev:' . $nama]);
            return true;
        });
    } catch (Throwable $e) {
        return false;
    }
}

/* ------------------------------------------------------------------ */
/* Konten Ceri                                                         */
/* ------------------------------------------------------------------ */

/** Pesan Ceri untuk malam ini. Sama untuk semua orang di tanggal yang sama. */
function ceri_pesan_hari_ini(?DateTimeImmutable $t = null): array
{
    $pesan = [
        ['kamu nggak harus kuat terus.', 'capek itu bukan kalah. itu tanda kamu udah berusaha dari tadi.'],
        ['hari ini cukup kamu bertahan.', 'besok dipikirin besok. malam ini istirahat dulu.'],
        ['kamu nggak ngerepotin.', 'orang yang sayang sama kamu pengen tau kabarmu yang asli.'],
        ['pelan-pelan juga sampai.', 'nggak semua hal harus beres minggu ini.'],
        ['perasaan kamu valid.', 'walaupun kamu belum bisa jelasin kenapa.'],
        ['taruh hp-nya sebentar.', 'yang belum dibales, masih bisa dibales besok pagi.'],
        ['kamu boleh istirahat tanpa merasa bersalah.', 'istirahat itu bukan hadiah. itu kebutuhan.'],
        ['si ruwet boleh dateng, tapi nggak boleh nginep.', 'tulis satu hal yang ngeganjel, terus tutup bukunya.'],
        ['ada yang bersyukur kamu ada.', 'mungkin dia nggak bilang, tapi dia ada.'],
        ['kamu udah jauh.', 'coba liat kamu setahun lalu. dia pasti bangga.'],
        ['nggak apa-apa belum tau jawabannya.', 'nggak semua pertanyaan harus dijawab malam ini.'],
        ['minum air dulu.', 'hal kecil kayak gini juga termasuk ngerawat diri.'],
        ['kamu bukan beban.', 'minta tolong itu bentuk keberanian.'],
        ['besok bisa mulai lagi dari awal.', 'hari yang jelek bukan berarti hidup yang jelek.'],
        ['cerita itu nggak harus rapi.', 'mulai dari "nggak tau kenapa, tapi..." juga boleh.'],
        ['capek sosial itu wajar.', 'kamu cuma butuh ngecas, bukan berarti nggak sayang orangnya.'],
        ['kamu nggak ketinggalan.', 'hidup bukan lomba lari. kamu jalan di jalur kamu.'],
        ['tarik napas 4 detik.', 'tahan 4, buang pelan 6 detik. ulang sampai bahunya turun.'],
        ['kangen rumah itu wajar.', 'artinya ada rumah yang pantas dikangenin.'],
        ['kamu boleh bilang "aku lagi nggak baik".', 'jujur sama perasaan sendiri itu langkah pertama.'],
        ['yang kamu rasain hari ini nggak permanen.', 'perasaan itu kayak cuaca. dia lewat.'],
        ['kamu nggak sendirian melek jam segini.', 'banyak yang lagi ngerasain hal yang mirip.'],
        ['udah cukup buat hari ini.', 'bilang itu ke diri sendiri, terus tidur ya.'],
        ['kamu layak didengerin sampai selesai.', 'tanpa dipotong, tanpa dihakimi.'],
        ['coba chat duluan.', 'orang yang tadi kepikiran, mungkin juga lagi mikirin kamu.'],
        ['maafin diri kamu yang kemarin.', 'dia udah ngelakuin yang dia bisa dengan yang dia tau.'],
        ['nggak produktif sehari itu nggak dosa.', 'kamu manusia, bukan mesin.'],
        ['kamu berhak bahagia juga.', 'bukan cuma bikin orang lain bahagia.'],
        ['satu langkah kecil udah cukup.', 'nggak harus lompat jauh buat maju.'],
        ['besok pagi, buka jendela.', 'cahaya pagi bantu badan ngerti kapan harus bangun.'],
        ['kamu nggak aneh.', 'kamu cuma lagi capek, dan itu manusiawi.'],
    ];
    $t = $t ?? ceri_sekarang();
    $i = ((int) $t->format('z') + (int) $t->format('Y') * 7) % count($pesan);
    return ['judul' => $pesan[$i][0], 'isi' => $pesan[$i][1], 'no' => $i + 1];
}

/** Daftar komik yang sudah tayang (tanggal <= hari ini), terbaru dulu. */
function ceri_komik_daftar(bool $semua = false): array
{
    $f = __DIR__ . '/../assets/konten/komik/daftar.json';
    if (!is_file($f)) { return []; }
    $d = json_decode((string) file_get_contents($f), true);
    if (!is_array($d)) { return []; }
    $hari = ceri_sekarang()->format('Y-m-d');
    $d = array_values(array_filter($d, static function ($k) use ($hari, $semua) {
        return is_array($k) && !empty($k['id']) && ($semua || (($k['tanggal'] ?? '9999') <= $hari));
    }));
    usort($d, static function ($a, $b) { return strcmp((string) ($b['tanggal'] ?? ''), (string) ($a['tanggal'] ?? '')); });
    return $d;
}

/** Deteksi kalimat yang mengarah ke krisis (untuk menampilkan bantuan). */
function ceri_tanda_krisis(string $teks): bool
{
    return (bool) preg_match('/bunuh\s*diri|akhiri\s*hidup|mengakhiri\s*hidup|pengen\s*mati|ingin\s*mati|mau\s*mati\s*aja|nyakitin\s*diri|menyakiti\s*diri|self\s*harm|sayat|gantung\s*diri|nggak\s*mau\s*hidup|ga\s*mau\s*hidup|gak\s*mau\s*hidup|capek\s*hidup|lelah\s*hidup/i', $teks);
}

/** Kotak bantuan darurat, dipakai di beberapa halaman. */
function ceri_kotak_bantuan(): string
{
    return '<div class="ceri-bantuan" role="note"><strong>Kalau kamu sedang dalam bahaya atau kepikiran menyakiti diri sendiri,</strong> tolong jangan dipendam sendirian malam ini. Hubungi orang yang kamu percaya, atau layanan kesehatan jiwa Kemenkes di <a href="tel:119" rel="nofollow">119 ext. 8</a> (gratis, juga lewat <a href="https://healing119.id" target="_blank" rel="noopener nofollow">healing119.id</a>). Dalam keadaan darurat, telepon <a href="tel:112" rel="nofollow">112</a>. TemanCerita adalah teman ngobrol, bukan layanan krisis atau pengganti tenaga profesional.</div>';
}

/** Gaya bersama halaman-halaman Ceri. */
function ceri_gaya(): string
{
    return <<<'CSS'
<style>
.ceri-wrap{max-width:760px;margin:0 auto;padding:34px 0 70px}
.ceri-kepala{text-align:center;padding:10px 0 6px}
.ceri-kepala img{display:block;margin:0 auto 6px;filter:drop-shadow(0 16px 26px rgba(11, 17, 39, 0.248))}
.ceri-kepala h1{font-family:'DM Serif Display',serif;font-weight:400;font-size:40px;line-height:1.12;margin:6px 0 10px;color:#fff}
.ceri-kepala h1 em{color:#F4C86A}
.ceri-kepala p{color:#EAF0FF;font-size:16px;line-height:1.7;margin:0 auto;max-width:520px}
.ceri-bub{display:inline-block;background:#fff;color:#090E1F;font-weight:700;font-size:15px;padding:10px 16px;border-radius:18px;position:relative;margin-bottom:6px}
.ceri-bub:after{content:"";position:absolute;left:50%;bottom:-8px;width:16px;height:16px;background:#fff;transform:translateX(-50%) rotate(45deg)}
.ceri-menu{display:grid;gap:12px;margin:26px 0}
.ceri-tombol{display:flex;align-items:center;gap:14px;background:#152348;border:1px solid #2B3D69;border-radius:18px;padding:14px 16px;color:#fff;text-decoration:none;transition:transform .15s,border-color .15s,background .15s}
.ceri-tombol:hover{transform:translateY(-2px);border-color:#739BDE;background:#132040;color:#fff}
.ceri-tombol img{flex:0 0 58px;width:58px;height:auto}
.ceri-tombol b{display:block;font-size:16px;line-height:1.3}
.ceri-tombol span{display:block;font-size:13.5px;color:#EAF0FF;margin-top:2px;line-height:1.45}
.ceri-tombol i{margin-left:auto;font-style:normal;color:#C8DCFF;font-size:20px}
.ceri-tombol.utama{background:linear-gradient(135deg,#739BDE,#2B3D69);border-color:#739ADE}
.ceri-tombol.utama span{color:#EAF1FF}
.ceri-kartu{background:#F6F2EA;color:#090E1F;border-radius:22px;padding:24px 24px 20px;margin:22px 0;position:relative;box-shadow:0 14px 0 rgba(11, 17, 39, 0.154)}
.ceri-kartu small{display:block;font-weight:700;font-size:12px;letter-spacing:1.2px;text-transform:uppercase;opacity:.6;margin-bottom:8px}
.ceri-kartu .besar{font-family:'DM Serif Display',serif;font-size:30px;line-height:1.15;margin:0 0 8px}
.ceri-kartu p{margin:0;color:#0E152B;font-size:15.5px;line-height:1.6}
.ceri-kartu .aksi{display:flex;gap:8px;flex-wrap:wrap;margin-top:14px}
.ceri-kartu .aksi a,.ceri-kartu .aksi button{border:0;cursor:pointer;background:#0E1730;color:#fff;font-weight:700;font-size:13.5px;padding:9px 14px;border-radius:99px;text-decoration:none;font-family:inherit}
.ceri-kartu .aksi .ghost{background:transparent;color:#090E1F;border:1.5px solid #2B3D69}
.ceri-sosial{display:flex;gap:10px;justify-content:center;flex-wrap:wrap;margin:26px 0 8px}
.ceri-sosial a{display:inline-flex;align-items:center;gap:8px;background:#fff;color:#090E1F;font-weight:700;padding:11px 18px;border-radius:99px;text-decoration:none;font-size:14.5px}
.ceri-sosial a.gelap{background:#0E1730;color:#fff;border:1px solid #2B3D69}
.ceri-bantuan{background:rgba(255,159,182,.1);border:1px solid rgba(255,159,182,.45);border-radius:14px;padding:14px 16px;font-size:13.5px;line-height:1.7;color:#FFD9E2;margin:22px 0}
.ceri-bantuan a{color:#FFE3EA;text-decoration:underline}
.ceri-kecil{font-size:12.5px;color:#EAF0FF;text-align:center;line-height:1.6;margin-top:18px}
.ceri-kecil a{color:#EAF0FF}
.catatan-ceri{display:flex;gap:14px;align-items:flex-start;background:#101B35;border:1px solid #2B3D69;border-radius:16px;padding:16px 18px;margin:26px 0}
.catatan-ceri img{flex:0 0 64px;width:64px;height:auto}
.catatan-ceri b{display:block;color:#F4C86A;font-size:13px;letter-spacing:.6px;text-transform:uppercase;margin-bottom:4px}
.catatan-ceri p{margin:0 !important;color:#DCE7FA !important;font-size:15px !important;line-height:1.7 !important}
.ceri-alat{display:grid;gap:12px;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));margin:18px 0}
.ceri-alat a{display:flex;gap:12px;align-items:center;background:#152348;border:1px solid #2B3D69;border-radius:14px;padding:12px 14px;color:#fff;text-decoration:none;font-weight:600;font-size:14.5px;line-height:1.35}
.ceri-alat a:hover{border-color:#739BDE}
.ceri-alat img{width:44px;height:auto;flex:0 0 44px}
@media(max-width:640px){.ceri-kepala h1{font-size:32px}.ceri-wrap{padding-top:22px}}
</style>
CSS;
}

/** Blok "catatan ceri" untuk artikel. */
function ceri_catatan(string $isiHtml, string $pose = 'mendengarkan'): string
{
    return '<div class="catatan-ceri">' . ceri_img($pose, 64, '', '') . '<div><b>catatan ceri</b><p>' . $isiHtml . '</p></div></div>';
}

/** Deretan alat Ruang Ceri (dipakai di akhir artikel). */
function ceri_alat(): string
{
    return '<div class="ceri-alat">'
        . '<a href="' . ceri_utm('cek-social-battery.php', 'artikel') . '">' . ceri_img('mengantuk', 44, '', '') . 'Cek social battery kamu (1 menit)</a>'
        . '<a href="' . ceri_utm('kotak-curhat.php', 'artikel') . '">' . ceri_img('mendengarkan', 44, '', '') . 'Kirim curhat anonim ke Ceri</a>'
        . '<a href="' . ceri_utm('komik-ceri.php', 'artikel') . '">' . ceri_img('kaget', 44, '', '') . 'Baca komik Ceri &amp; Si Ruwet</a>'
        . '</div>';
}
