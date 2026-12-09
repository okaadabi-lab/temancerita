<?php
/**
 * TemanCerita - Meta Pixel dan Conversions API.
 *
 * Seluruh berkas ini mati total selama META_PIXEL_ID kosong: tidak ada skrip
 * yang dicetak, tidak ada permintaan yang dikirim, tidak ada cookie yang
 * dibaca. Jadi aman dipasang di situs yang sedang jalan sebelum ID-nya ada.
 * Begitu ID diisi di config.php, semuanya hidup tanpa perlu menyentuh berkas
 * lain lagi.
 *
 * Dua jalur pengiriman, dan keduanya memang disengaja:
 *
 * 1. Pixel di browser. Cepat, tapi hilang kalau pengunjung memakai pemblokir
 *    iklan atau peramban yang memotong skrip pihak ketiga. Porsi yang hilang
 *    tidak kecil.
 * 2. Conversions API dari server. Tidak bisa diblokir, dan satu-satunya cara
 *    mengirim Purchase, karena pembayaran dikonfirmasi admin di panel, bukan
 *    oleh customer di browsernya.
 *
 * Keduanya mengirim event yang sama dengan event_id yang sama, dan Meta
 * membuang salinannya. Tanpa event_id yang cocok, satu order terhitung dua
 * kali dan seluruh angka ROAS jadi bohong.
 */
declare(strict_types=1);

if (!defined('PIXEL_API_VERSI')) { define('PIXEL_API_VERSI', 'v21.0'); }

if (!function_exists('pixel_aktif')) {

/** Pixel hidup hanya kalau ID-nya benar-benar diisi di config.php. */
function pixel_aktif(): bool
{
    return defined('META_PIXEL_ID') && trim((string) META_PIXEL_ID) !== '';
}

/** Jalur server butuh token terpisah. Pixel di browser tetap jalan tanpa ini. */
function pixel_capi_aktif(): bool
{
    return pixel_aktif() && defined('META_CAPI_TOKEN') && trim((string) META_CAPI_TOKEN) !== '';
}

function pixel_id(): string
{
    return pixel_aktif() ? trim((string) META_PIXEL_ID) : '';
}

/**
 * Halaman yang tidak boleh dipasangi pixel.
 *
 * Panel admin dan dashboard tidak ada gunanya dilacak: yang membukanya kamu
 * dan talent, bukan calon customer. Lebih penting lagi, alamat halaman ikut
 * terkirim ke Meta, dan struktur panel admin bukan sesuatu yang perlu
 * diketahui pihak lain.
 */
function pixel_boleh(): bool
{
    if (!pixel_aktif()) { return false; }
    $jalur = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
    foreach (['/admin/', '/dashboard-', '/api/', '/tests/'] as $larangan) {
        if (strpos($jalur, $larangan) === 0) { return false; }
    }
    return true;
}

/**
 * Pengenal event supaya browser dan server tidak dihitung dua kali.
 *
 * Dirakit dari jenis event plus kunci yang pasti sama di kedua sisi, misalnya
 * nomor order. Sengaja bukan angka acak, karena angka acak di browser tidak
 * akan pernah sama dengan angka acak di server.
 */
function pixel_event_id(string $nama, string $kunci): string
{
    return strtolower($nama) . '.' . preg_replace('/[^A-Za-z0-9_.-]/', '', $kunci);
}

/** Cookie penanda browser yang dipakai Meta mencocokkan kunjungan. */
function pixel_fbp(): ?string
{
    $v = trim((string) ($_COOKIE['_fbp'] ?? ''));
    return $v !== '' ? $v : null;
}

/**
 * Penanda klik iklan.
 *
 * Kalau cookienya belum ada tapi alamatnya membawa fbclid, penandanya dirakit
 * sendiri dengan format yang diminta Meta. Tanpa ini, order yang datang dari
 * klik iklan tidak akan pernah tersambung ke iklannya, dan laporan ROAS-nya
 * kosong padahal iklannya bekerja.
 */
function pixel_fbc(): ?string
{
    $v = trim((string) ($_COOKIE['_fbc'] ?? ''));
    if ($v !== '') { return $v; }

    $klik = preg_replace('/[^A-Za-z0-9_-]/', '', trim((string) ($_GET['fbclid'] ?? '')));
    if ($klik === '') { return null; }

    return 'fb.1.' . (time() * 1000) . '.' . $klik;
}

/**
 * Data pengenal orang selalu diacak sebelum keluar dari server ini.
 *
 * Meta memang menerima email dan nomor HP mentah, tapi mengirimnya mentah
 * berarti data customer berpindah tangan apa adanya. SHA-256 sudah cukup
 * untuk Meta mencocokkan, dan tidak bisa dibalik jadi alamat aslinya.
 */
function pixel_acak(?string $nilai): ?string
{
    $nilai = trim((string) $nilai);
    if ($nilai === '') { return null; }
    return hash('sha256', mb_strtolower($nilai));
}

/** Nomor HP diseragamkan ke format internasional tanpa tanda sebelum diacak. */
function pixel_acak_hp(?string $hp): ?string
{
    $bersih = preg_replace('/[^0-9]/', '', (string) $hp);
    if ($bersih === '') { return null; }
    if (strpos($bersih, '0') === 0)  { $bersih = '62' . substr($bersih, 1); }
    if (strpos($bersih, '62') !== 0) { $bersih = '62' . $bersih; }
    return hash('sha256', $bersih);
}

/* ─────────────────────────────────────────────────────────────────────────
   Pixel di browser
   ───────────────────────────────────────────────────────────────────────── */

/**
 * Menitipkan event untuk dicetak di halaman ini.
 *
 * Bisa dipanggil sebelum header dimuat (event ikut keluar bersama kode dasar)
 * atau sesudahnya (event keluar di footer). Halaman pemanggil tidak perlu
 * tahu mana yang terjadi.
 */
function pixel_antre(string $nama, array $data = [], ?string $eventId = null): void
{
    if (!pixel_boleh()) { return; }
    if (!isset($GLOBALS['__pixel_antrean'])) { $GLOBALS['__pixel_antrean'] = []; }
    $GLOBALS['__pixel_antrean'][] = ['nama' => $nama, 'data' => $data, 'id' => $eventId];
}

/** Mengambil antrean sekaligus mengosongkannya, supaya tidak tercetak dua kali. */
function pixel_ambil_antrean(): array
{
    $antre = $GLOBALS['__pixel_antrean'] ?? [];
    $GLOBALS['__pixel_antrean'] = [];
    return $antre;
}

/** Nilai apa pun yang masuk ke dalam <script> dilewatkan json_encode, bukan ditempel. */
function pixel_js(array $nilai): string
{
    return (string) json_encode(
        $nilai,
        JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );
}

/** Satu baris fbq('track', ...) yang sudah aman dicetak. */
function pixel_baris(array $ev): string
{
    $nama  = preg_replace('/[^A-Za-z]/', '', (string) $ev['nama']);
    if ($nama === '') { return ''; }
    $data  = pixel_js((array) ($ev['data'] ?? []));
    $opsi  = !empty($ev['id']) ? ', ' . pixel_js(['eventID' => (string) $ev['id']]) : '';
    return "  fbq('track', '" . $nama . "', " . $data . $opsi . ");";
}

/**
 * Perakit kode dasar. Dipisah dari pixel_kepala() supaya bisa diuji dengan ID
 * apa pun tanpa mengubah config.php. Fungsi yang cuma bisa diuji lewat
 * konstanta global pada praktiknya tidak pernah diuji sama sekali.
 */
function pixel_kode_dasar(string $id, array $antrean = []): string
{
    $id = preg_replace('/[^0-9]/', '', $id);
    if ($id === '') { return ''; }

    $tambahan = '';
    foreach ($antrean as $ev) {
        $baris = pixel_baris($ev);
        if ($baris !== '') { $tambahan .= "\n" . $baris; }
    }

    $inti = <<<'JS'
!function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?
n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;
n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];t=b.createElement(e);t.async=!0;
t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(window,
document,'script','https://connect.facebook.net/en_US/fbevents.js');
JS;

    return "<script>\n" . $inti . "\n  fbq('init', '" . $id . "');\n  fbq('track', 'PageView');" . $tambahan . "\n</script>\n";
}

/**
 * Kode dasar Pixel, ditaruh di dalam <head>.
 *
 * PageView ikut dikirim di sini. Event lain yang sudah dititipkan halaman
 * sebelum header dimuat keluar bersamanya, supaya urutannya benar: PageView
 * selalu duluan. Meta memakai urutan itu untuk memahami alurnya.
 */
function pixel_kepala(): string
{
    if (!pixel_boleh()) { return ''; }
    return pixel_kode_dasar(pixel_id(), pixel_ambil_antrean());
}

/**
 * Penanda gambar untuk pengunjung yang mematikan JavaScript.
 *
 * Jumlahnya sedikit, tapi tanpa ini mereka tidak terhitung sama sekali dan
 * angka konversinya terlihat lebih buruk dari kenyataan.
 */
function pixel_noscript(): string
{
    if (!pixel_boleh()) { return ''; }
    $alamat = 'https://www.facebook.com/tr?id=' . rawurlencode(pixel_id()) . '&ev=PageView&noscript=1';
    return '<noscript><img height="1" width="1" style="display:none" alt="" src="'
        . htmlspecialchars($alamat, ENT_QUOTES, 'UTF-8') . '"></noscript>' . "\n";
}

/**
 * Event yang baru dititipkan setelah header dicetak, plus pemantau klik.
 * Dipanggil sekali di footer.
 *
 * Klik tombol WhatsApp dihitung sebagai Lead karena di layanan ini percakapan
 * WhatsApp itulah titik jadinya, bukan pendaftaran akun. Kalau yang dioptimasi
 * Meta adalah pendaftaran, iklannya akan mengejar orang yang suka mendaftar,
 * bukan orang yang benar-benar memesan.
 */
function pixel_kaki(): string
{
    if (!pixel_boleh()) { return ''; }

    $baris = [];
    foreach (pixel_ambil_antrean() as $ev) {
        $b = pixel_baris($ev);
        if ($b !== '') { $baris[] = $b; }
    }

    $pantau = <<<'JS'
  document.addEventListener('click', function (p) {
    var a = p.target && p.target.closest ? p.target.closest('a[href]') : null;
    if (!a || typeof fbq !== 'function') { return; }
    var h = a.getAttribute('href') || '';
    if (h.indexOf('wa.me') > -1 || h.indexOf('api.whatsapp.com') > -1) {
      fbq('track', 'Lead', { content_name: a.dataset.pixelNama || 'whatsapp' });
    }
  }, true);
JS;

    return "<script>\n" . implode("\n", $baris) . ($baris ? "\n" : '') . $pantau . "\n</script>\n";
}

/* ─────────────────────────────────────────────────────────────────────────
   Conversions API
   ───────────────────────────────────────────────────────────────────────── */

/**
 * Menambah kolom penanda iklan di tabel orders kalau belum ada.
 *
 * Aman dipanggil berkali-kali. Tidak pernah mengubah atau menghapus kolom
 * yang sudah ada, cuma menambah yang belum.
 *
 * Kenapa penandanya disimpan di baris order: Purchase baru dikirim saat kamu
 * konfirmasi pembayaran di panel admin, dan saat itu browser customernya
 * sudah lama tidak ada. Kalau penandanya tidak ikut disimpan waktu order
 * dibuat, Meta tidak punya cara menyambungkan order itu ke iklan yang
 * membawanya, dan laporannya kosong padahal iklannya bekerja.
 */
function pixel_siapkan_kolom(PDO $pdo): array
{
    $perlu = [
        'fbp'             => 'VARCHAR(100) NULL',
        'fbc'             => 'VARCHAR(255) NULL',
        'pixel_terkirim'  => 'DATETIME NULL',
    ];

    $ada = [];
    $s = $pdo->prepare(
        'SELECT COLUMN_NAME FROM information_schema.COLUMNS
          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?'
    );
    $s->execute(['orders']);
    foreach ($s->fetchAll() as $k) { $ada[] = strtolower((string) $k['COLUMN_NAME']); }

    $ditambah = [];
    foreach ($perlu as $nama => $tipe) {
        if (in_array($nama, $ada, true)) { continue; }
        $pdo->exec('ALTER TABLE orders ADD COLUMN ' . $nama . ' ' . $tipe);
        $ditambah[] = $nama;
    }
    return $ditambah;
}

/** Menyimpan penanda iklan ke baris order yang baru dibuat. */
function pixel_simpan_penanda(PDO $pdo, int $orderId): bool
{
    if ($orderId <= 0) { return false; }
    $fbp = pixel_fbp();
    $fbc = pixel_fbc();
    if ($fbp === null && $fbc === null) { return false; }

    try {
        $pdo->prepare('UPDATE orders SET fbp = ?, fbc = ? WHERE id = ?')
            ->execute([$fbp, $fbc, $orderId]);
        return true;
    } catch (Throwable $t) {
        return false;
    }
}

/** Membuang kunci yang isinya kosong supaya tidak dikirim sebagai null. */
function pixel_bersih(array $data): array
{
    return array_filter($data, static fn ($v) => $v !== null && $v !== '' && $v !== []);
}

/**
 * Mengirim satu event ke Meta dari server.
 *
 * Sengaja tidak pernah melempar galat. Halaman admin yang memanggilnya sedang
 * mengerjakan hal lain yang jauh lebih penting, yaitu mencatat pembayaran.
 * Kalau Meta sedang bermasalah, yang boleh gagal cuma laporannya, bukan
 * pencatatan uangnya.
 */
function pixel_capi_kirim(
    string $nama,
    array $custom = [],
    array $pengguna = [],
    ?string $eventId = null,
    ?string $sumberUrl = null,
    ?PDO $pdo = null
): array {
    if (!pixel_capi_aktif()) { return ['ok' => false, 'pesan' => 'Conversions API belum disetel.']; }

    $isi = ['data' => [pixel_bersih([
        'event_name'       => $nama,
        'event_time'       => time(),
        'event_id'         => $eventId,
        'action_source'    => 'website',
        'event_source_url' => $sumberUrl,
        'user_data'        => pixel_bersih($pengguna),
        'custom_data'      => pixel_bersih($custom),
    ])]];

    $alamat = 'https://graph.facebook.com/' . PIXEL_API_VERSI . '/'
        . rawurlencode(pixel_id()) . '/events';

    try {
        $ch = curl_init($alamat);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT        => 6,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_POSTFIELDS     => json_encode(array_merge($isi, [
                'access_token' => trim((string) META_CAPI_TOKEN),
            ])),
        ]);
        $balas = (string) curl_exec($ch);
        $kode  = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $galat = curl_error($ch);
        curl_close($ch);
    } catch (Throwable $t) {
        $balas = ''; $kode = 0; $galat = $t->getMessage();
    }

    $ok = $kode >= 200 && $kode < 300;

    /* Kegagalan dicatat, bukan dibuang diam-diam. Pixel yang berhenti mengirim
       tanpa ada yang tahu adalah cara paling mahal kehilangan data iklan. */
    if (!$ok && $pdo instanceof PDO && function_exists('security_log')) {
        try {
            security_log($pdo, 'pixel', $nama, 'Gagal kirim ke Meta, kode ' . $kode . ' ' . mb_substr($galat . ' ' . $balas, 0, 200));
        } catch (Throwable $t) { /* sudah gagal sekali, jangan gagal dua kali */ }
    }

    return ['ok' => $ok, 'kode' => $kode, 'balas' => mb_substr($balas, 0, 500)];
}

/**
 * Mengumpulkan data satu order dalam bentuk yang diminta Meta.
 *
 * Dipakai dua event yang berbeda waktunya, jadi dikumpulkan sekali di sini
 * supaya keduanya pasti mengirim angka yang sama. Kalau dirakit dua kali,
 * cepat atau lambat yang satu menghitung diskon dan yang satu tidak, dan
 * laporan Meta-nya jadi tidak cocok dengan pembukuanmu.
 */
function pixel_data_order(PDO $pdo, int $orderId): ?array
{
    if ($orderId <= 0) { return null; }

    try {
        $s = $pdo->prepare(
            'SELECT o.id, o.total_price, o.service_code, o.talent_id, o.fbp, o.fbc, o.pixel_terkirim,
                    c.email, c.phone
               FROM orders o
               LEFT JOIN customers c ON c.id = o.customer_id
              WHERE o.id = ? LIMIT 1'
        );
        $s->execute([$orderId]);
        $o = $s->fetch();
    } catch (Throwable $t) {
        return null;
    }
    if (!$o) { return null; }

    return [
        'baris'  => $o,
        'custom' => [
            'currency'     => 'IDR',
            'value'        => (float) ($o['total_price'] ?? 0),
            'content_type' => 'product',
            'content_ids'  => [(string) ($o['service_code'] ?? 'layanan')],
            'order_id'     => (string) $orderId,
        ],
        'pengguna' => [
            'em'                => array_values(array_filter([pixel_acak($o['email'] ?? null)])),
            'ph'                => array_values(array_filter([pixel_acak_hp($o['phone'] ?? null)])),
            'fbp'               => $o['fbp'] ?? pixel_fbp(),
            'fbc'               => $o['fbc'] ?? pixel_fbc(),
            'client_ip_address' => $_SERVER['REMOTE_ADDR'] ?? null,
            'client_user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? null,
        ],
    ];
}

function pixel_sumber_url(): string
{
    return rtrim((string) (defined('APP_URL') ? APP_URL : ''), '/') . '/';
}

/**
 * Order baru dibuat: dikirim sebagai InitiateCheckout.
 *
 * Harus lewat server, bukan browser. Setelah tombol Pesan ditekan, customer
 * langsung dilempar ke WhatsApp tanpa sempat membuka satu halaman pun, jadi
 * tidak ada tempat untuk menjalankan pixel di browsernya.
 */
function pixel_initiate_checkout(PDO $pdo, int $orderId): array
{
    if (!pixel_capi_aktif()) { return ['ok' => false, 'pesan' => 'Conversions API belum disetel.']; }

    $d = pixel_data_order($pdo, $orderId);
    if ($d === null) { return ['ok' => false, 'pesan' => 'Order tidak ditemukan.']; }

    return pixel_capi_kirim(
        'InitiateCheckout',
        $d['custom'],
        $d['pengguna'],
        pixel_event_id('InitiateCheckout', (string) $orderId),
        pixel_sumber_url(),
        $pdo
    );
}

/**
 * Pembayaran dikonfirmasi admin: dikirim sebagai Purchase.
 *
 * Aman dipanggil berulang. Order yang sudah pernah dikirim dilewati, karena
 * satu pembayaran yang terkirim dua kali membuat laporan ROAS dua kali lipat
 * dari kenyataan, dan itu kesalahan yang menuntunmu menaikkan budget untuk
 * iklan yang sebenarnya rugi.
 */
function pixel_purchase(PDO $pdo, int $orderId): array
{
    if (!pixel_capi_aktif()) { return ['ok' => false, 'pesan' => 'Conversions API belum disetel.']; }

    $d = pixel_data_order($pdo, $orderId);
    if ($d === null) { return ['ok' => false, 'pesan' => 'Order tidak ditemukan.']; }
    if (!empty($d['baris']['pixel_terkirim'])) { return ['ok' => false, 'pesan' => 'Sudah pernah dikirim.']; }

    $hasil = pixel_capi_kirim(
        'Purchase',
        $d['custom'],
        $d['pengguna'],
        pixel_event_id('Purchase', (string) $orderId),
        pixel_sumber_url(),
        $pdo
    );

    if (!empty($hasil['ok'])) {
        try {
            $pdo->prepare('UPDATE orders SET pixel_terkirim = NOW() WHERE id = ?')->execute([$orderId]);
        } catch (Throwable $t) { /* eventnya sudah sampai, penandanya saja yang gagal */ }
    }

    return $hasil;
}

/**
 * Event yang penandanya cuma orangnya, tanpa order. Misalnya pendaftaran.
 *
 * Dipakai untuk halaman yang langsung mengalihkan setelah berhasil, jadi
 * tidak ada halaman HTML yang sempat tampil untuk menjalankan pixel browser.
 */
function pixel_capi_orang(
    PDO $pdo,
    string $nama,
    ?string $email = null,
    ?string $hp = null,
    array $custom = [],
    ?string $kunci = null
): array {
    if (!pixel_capi_aktif()) { return ['ok' => false, 'pesan' => 'Conversions API belum disetel.']; }

    return pixel_capi_kirim(
        $nama,
        $custom,
        [
            'em'                => array_values(array_filter([pixel_acak($email)])),
            'ph'                => array_values(array_filter([pixel_acak_hp($hp)])),
            'fbp'               => pixel_fbp(),
            'fbc'               => pixel_fbc(),
            'client_ip_address' => $_SERVER['REMOTE_ADDR'] ?? null,
            'client_user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? null,
        ],
        $kunci !== null ? pixel_event_id($nama, $kunci) : null,
        pixel_sumber_url(),
        $pdo
    );
}

} // if (!function_exists('pixel_aktif'))
