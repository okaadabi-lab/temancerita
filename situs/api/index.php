<?php
/**
 * TemanCerita - Pintu masuk tunggal API aplikasi.
 *
 * Semua permintaan ke /api/... mendarat di sini lewat aturan rewrite di
 * .htaccess. Satu pintu masuk berarti satu tempat untuk memasang pemeriksaan
 * keamanan, pencatatan, dan penanganan galat. Kalau tiap endpoint jadi
 * berkas PHP sendiri yang bisa diakses langsung, cepat atau lambat ada satu
 * yang lupa memanggil pemeriksaan token.
 */

declare(strict_types=1);

define('TC_API', true);
require_once __DIR__ . '/inti.php';
require_once __DIR__ . '/token.php';
require_once __DIR__ . '/rute-auth.php';
require_once __DIR__ . '/rute-customer.php';
require_once __DIR__ . '/rute-talent-akun.php';
require_once __DIR__ . '/rute-aplikasi.php';
require_once __DIR__ . '/rute-sesi.php';
require_once __DIR__ . '/rute-dasbor.php';

/* Aplikasi native tidak butuh CORS, tapi mode pengembangan Expo berjalan di
   browser. Izinnya dibatasi ke metode dan header yang memang dipakai. */
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Authorization, Content-Type, X-TC-App, X-TC-Toko');
header('Access-Control-Allow-Methods: GET, POST, PATCH, OPTIONS');
header('Vary: Origin');

$metode = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if ($metode === 'OPTIONS') { http_response_code(204); exit; }

/* Jalur diambil dari parameter yang diisi .htaccess, bukan dari REQUEST_URI
   mentah, supaya tidak ada selisih tafsir antara server dan kode ini. */
$jalur = (string) ($_GET['__rute'] ?? '');
$jalur = trim(parse_url($jalur, PHP_URL_PATH) ?? '', '/');
$bagian = $jalur === '' ? [] : explode('/', $jalur);
$a = $bagian[0] ?? '';

/* /info dan laporan galat tetap dilayani untuk versi usang: aplikasi lama
   butuh /info untuk tahu ke mana harus mengunduh versi baru. */
if (!in_array($a, ['', 'info'], true) && !($a === 'aplikasi' && ($bagian[1] ?? '') === 'galat')) {
    api_periksa_versi();
}
$b = $bagian[1] ?? '';
$c = $bagian[2] ?? '';
$d = $bagian[3] ?? '';
$e = $bagian[4] ?? '';

/** Tolak permintaan yang metodenya salah, dengan pesan yang jelas. */
function wajib(string $metodeWajib): void
{
    $kini = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    if ($kini !== $metodeWajib) {
        api_galat('metode_salah', 'Alamat itu hanya menerima ' . $metodeWajib . '.', 405);
    }
}

switch (true) {

    /* ── Umum ─────────────────────────────────────────────────────────── */
    case $a === '' || $a === 'info':
        api_jawab([
            'nama'         => APP_NAME,
            'api_versi'    => API_VERSI,
            'app_minimal'  => apl_versi_minimal(api_db(), API_APP_MINIMAL),
            /* Nomor versi terbaru diatur untuk Android; iPhone punya jadwal rilis sendiri. */
            'app_terbaru'  => api_toko_appstore() ? '' : apl_versi_terbaru(api_db()),
            'link_unduh'   => api_toko_appstore() ? apple_link_toko(api_db()) : apl_link_unduh(api_db(), api_toko_play()),
            /* Client ID web dan App ID Facebook memang publik (terlihat di
               halaman masuk mana pun). Kosong berarti tombolnya disembunyikan. */
            'google_client' => google_aktif(api_db()) ? google_client_id(api_db()) : '',
            'facebook'      => facebook_aktif(api_db()),
            'apple'         => apple_masuk_aktif(api_db()),
            'situs'        => APP_URL,
            'cs_whatsapp'  => CS_WHATSAPP,
            'instagram'    => IG_URL,
            'waktu_server' => date('c'),
        ]);

    /* ── Autentikasi ──────────────────────────────────────────────────── */
    case $a === 'auth' && $b === 'masuk':        wajib('POST');  rute_auth_masuk();
    case $a === 'auth' && $b === 'daftar':       wajib('POST');  rute_auth_daftar_customer();
    case $a === 'auth' && $b === 'sosial':       wajib('POST');  rute_auth_sosial();
    case $a === 'aplikasi' && $b === 'galat':    wajib('POST');  rute_aplikasi_galat();
    case $a === 'auth' && $b === 'saya':         wajib('GET');   rute_auth_saya();
    case $a === 'auth' && $b === 'keluar':       wajib('POST');  rute_auth_keluar();
    case $a === 'auth' && $b === 'push' && $c === 'tes': wajib('POST'); rute_auth_push_tes();
    case $a === 'auth' && $b === 'push':         wajib('POST');  rute_auth_push();
    case $a === 'auth' && $b === 'ganti-sandi':  wajib('POST');  rute_auth_ganti_sandi();
    case $a === 'auth' && $b === 'lupa-sandi':   wajib('POST');  rute_auth_lupa_sandi();
    case $a === 'auth' && $b === 'reset-sandi':  wajib('POST');  rute_auth_reset_sandi();

    /* ── Talent yang bisa dilihat siapa saja ───────────────────────────── */
    case $a === 'talent' && $b === 'saringan':   wajib('GET');   rute_talent_saringan();
    case $a === 'talent' && $b === '':           wajib('GET');   rute_talent_daftar();
    case $a === 'talent' && ctype_digit($b) && $c === 'slot': wajib('GET'); rute_talent_slot((int) $b);
    case $a === 'talent' && ctype_digit($b) && $c === 'contoh-suara': wajib('GET'); rute_talent_contoh_suara((int) $b);
    case $a === 'talent' && ctype_digit($b) && $c === '':     wajib('GET');   rute_talent_detail((int) $b);

    /* ── Customer ─────────────────────────────────────────────────────── */
    case $a === 'customer' && $b === 'order' && $c === '':
        if ($metode === 'POST') { rute_customer_order_buat(); }
        wajib('GET'); rute_customer_order_daftar();
    /* Aplikasi native (8 Des 2026): detail & pembayaran pesanan. */
    case $a === 'customer' && $b === 'order' && ctype_digit($c) && $d === '':      wajib('GET');  rute_apl_order_detail((int) $c);
    case $a === 'customer' && $b === 'order' && ctype_digit($c) && $d === 'qris':  wajib('GET');  rute_apl_order_qris((int) $c);
    case $a === 'customer' && $b === 'order' && ctype_digit($c) && $d === 'bukti': wajib('POST'); rute_apl_order_bukti((int) $c);
    case $a === 'customer' && $b === 'order' && ctype_digit($c) && $d === 'saldo': wajib('POST'); rute_apl_order_saldo((int) $c);
    case $a === 'customer' && $b === 'rating':   wajib('POST');  rute_customer_rating();
    case $a === 'customer' && $b === 'level':    wajib('GET');   rute_customer_level();
    case $a === 'customer' && $b === 'profil':   wajib('PATCH'); rute_customer_profil_ubah();
    case $a === 'customer' && $b === 'kontributor': wajib('POST'); rute_customer_kontributor();

    /* ── Talent yang sudah masuk ───────────────────────────────────────── */
    case $a === 'akun' && $b === 'ringkasan':                              wajib('GET');  rute_dasbor_talent();
    case $a === 'akun' && $b === 'jadwal':                                 wajib('POST'); rute_dasbor_jadwal();
    case $a === 'akun' && $b === 'tarif':                                  wajib('POST'); rute_dasbor_tarif();
    case $a === 'customer' && $b === 'ringkasan':                          wajib('GET');  rute_dasbor_customer();
    case $a === 'akun' && $b === 'dashboard':    wajib('GET');   rute_talent_dashboard();
    case $a === 'akun' && $b === 'order' && $c === 'status': wajib('POST'); rute_talent_order_status();
    case $a === 'akun' && $b === 'booking':      wajib('POST');  rute_talent_booking_jawab();
    /* Contoh suara talent (11 Des 2026). */
    case $a === 'akun' && $b === 'contoh-suara' && $c === '':
        if ($metode === 'POST') { rute_talent_cs_kirim(); }
        wajib('GET'); rute_talent_cs_status();
    case $a === 'akun' && $b === 'contoh-suara' && $c === 'tarik': wajib('POST'); rute_talent_cs_tarik();
    case $a === 'akun' && $b === 'contoh-suara' && ctype_digit($c): wajib('GET'); rute_talent_cs_putar((int) $c);
    /* Galeri foto talent, maks 5 (15 Des 2026). */
    case $a === 'akun' && $b === 'foto' && $c === '':
        if ($metode === 'POST') { rute_talent_foto_tambah(); }
        wajib('GET'); rute_talent_foto_daftar();
    case $a === 'akun' && $b === 'foto' && ctype_digit($c) && in_array($d, ['hapus', 'utama'], true): wajib('POST'); rute_talent_foto_aksi((int) $c, $d);
    case $a === 'akun' && $b === 'order':        wajib('GET');   rute_talent_order_daftar();
    case $a === 'akun' && $b === 'saldo' && $c === 'tarik':  wajib('POST'); rute_talent_saldo_tarik();
    case $a === 'akun' && $b === 'saldo' && $c === 'batal':  wajib('POST'); rute_talent_saldo_batal();
    case $a === 'akun' && $b === 'saldo':        wajib('GET');   rute_talent_saldo();
    case $a === 'akun' && $b === 'rekening':     wajib('POST');  rute_talent_rekening_simpan();
    case $a === 'akun' && $b === 'status':       wajib('POST');  rute_talent_status_aktif();
    case $a === 'akun' && $b === 'layanan':      wajib('POST');  rute_talent_layanan();
    case $a === 'akun' && $b === 'profil':       wajib('PATCH'); rute_talent_profil_ubah();

    /* ── Dompet Saldo ─────────────────────────────────────────────────── */
    case $a === 'dompet' && $b === '':                                    wajib('GET');  rute_apl_dompet();
    /* Saldo lewat App Store (27 Des 2026). */
    case $a === 'dompet' && $b === 'apple':                               wajib('POST'); rute_apl_dompet_apple();
    case $a === 'apple' && $b === 'notifikasi':                           wajib('POST'); rute_apple_notifikasi();
    case $a === 'dompet' && $b === 'isi' && $c === '':                    wajib('POST'); rute_apl_dompet_isi();
    case $a === 'dompet' && $b === 'isi' && ctype_digit($c) && $d === 'qris':  wajib('GET');  rute_apl_dompet_qris((int) $c);
    case $a === 'dompet' && $b === 'isi' && ctype_digit($c) && $d === 'bukti': wajib('POST'); rute_apl_dompet_bukti((int) $c);
    case $a === 'dompet' && $b === 'isi' && ctype_digit($c) && $d === 'batal': wajib('POST'); rute_apl_dompet_batal((int) $c);

    /* ── Status ──────────────────────────────────────────────────────── */
    case $a === 'status' && $b === '':
        if ($metode === 'POST') { rute_apl_status_buat(); }
        wajib('GET'); rute_apl_status_daftar();
    case $a === 'status' && ctype_digit($b) && $c !== '':                 wajib('POST'); rute_apl_status_aksi((int) $b, $c);

    /* ── Ruang Ceri & akun ───────────────────────────────────────────── */
    case $a === 'ceri' && $b === 'curhat':                                wajib('POST'); rute_apl_ceri_curhat();
    case $a === 'akun' && $b === 'hapus':                                 wajib('POST'); rute_apl_hapus_akun();
    case $a === 'mood' && $b === '':
        if ($metode === 'POST') { rute_apl_mood_simpan(); }
        wajib('GET'); rute_apl_mood();

    /* ── Chat & panggilan di aplikasi (Tahap B & C) ───────────────────── */
    case $a === 'sesi' && $b === '':                                       wajib('GET');  rute_sesi_daftar();
    case $a === 'sesi' && $b === 'masuk':                                  wajib('GET');  rute_sesi_masuk();
    /* Angka di tab Chat dan Pesanan/Order aplikasi (18 Des 2026). */
    case $a === 'sesi' && $b === 'hitung':                                 wajib('GET');  rute_sesi_hitung();
    case $a === 'sesi' && ctype_digit($b) && $c === '':                    wajib('GET');  rute_sesi_detail((int) $b);
    case $a === 'sesi' && ctype_digit($b) && $c === 'pesan':               wajib('POST'); rute_sesi_kirim((int) $b);
    case $a === 'sesi' && ctype_digit($b) && $c === 'panggil':             wajib('POST'); rute_sesi_panggil((int) $b);
    case $a === 'sesi' && ctype_digit($b) && $c === 'suara' && $d === '':   wajib('POST'); rute_sesi_kirim_suara((int) $b);
    case $a === 'sesi' && ctype_digit($b) && $c === 'suara' && ctype_digit($d): wajib('GET'); rute_sesi_ambil_suara((int) $b, (int) $d);
    /* Kirim gambar di chat (14 Des 2026). */
    case $a === 'sesi' && ctype_digit($b) && $c === 'gambar' && $d === '':   wajib('POST'); rute_sesi_kirim_gambar((int) $b);
    case $a === 'sesi' && ctype_digit($b) && $c === 'gambar' && ctype_digit($d): wajib('GET'); rute_sesi_ambil_gambar((int) $b, (int) $d);
    case $a === 'sesi' && ctype_digit($b) && $c === 'mengetik':            wajib('POST'); rute_sesi_mengetik((int) $b);
    case $a === 'sesi' && ctype_digit($b) && $c === 'akhiri':              wajib('POST'); rute_sesi_akhiri((int) $b);
    case $a === 'sesi' && ctype_digit($b) && $c === 'tidak-cocok':         wajib('POST'); rute_sesi_tidak_cocok((int) $b);
    case $a === 'sesi' && ctype_digit($b) && $c === 'perpanjang':          wajib('POST'); rute_sesi_perpanjang((int) $b);
    case $a === 'sesi' && ctype_digit($b) && $c === 'tip':                 wajib('POST'); rute_sesi_tip((int) $b);
    case $a === 'lapor' && $b === '':                                      wajib('POST'); rute_lapor();
    case $a === 'blokir' && $b === '':
        if ($_SERVER['REQUEST_METHOD'] === 'GET') { rute_blokir_daftar(); }
        wajib('POST'); rute_blokir();
    case $a === 'blokir' && $b === 'lepas':                                wajib('POST'); rute_blokir_lepas();
    case $a === 'sesi' && ctype_digit($b) && $c === 'token':               wajib('GET');  rute_sesi_token((int) $b);
    case $a === 'sesi' && ctype_digit($b) && $c === 'panggilan' && ctype_digit($d) && in_array($e, ['terima', 'tolak', 'akhiri'], true):
        wajib('POST'); rute_sesi_panggilan_aksi((int) $b, (int) $d, $e);

    /* ── Notifikasi ───────────────────────────────────────────────────── */
    case $a === 'notif' && $b === 'dibaca':      wajib('POST');  rute_notif_dibaca();
    case $a === 'notif' && $b === '':            wajib('GET');   rute_notif_daftar();

    default:
        api_galat('rute_tidak_ada', 'Alamat itu tidak ada di API TemanCerita.', 404);
}
