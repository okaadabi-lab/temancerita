<?php
/**
 * TemanCerita - Rute API tambahan untuk aplikasi Android native (8 Des 2026).
 *
 * Melengkapi rute-customer.php: detail pesanan dan pembayarannya (QRIS,
 * unggah bukti, bayar pakai saldo), Dompet Saldo, Status, curhat anonim ke
 * Ceri, dan permintaan hapus akun. Logikanya memakai fungsi yang sama dengan
 * website (includes/qris.php, includes/dompet.php, includes/status.php),
 * jadi admin memproses semuanya dari halaman admin yang sudah ada.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/orders.php';
require_once __DIR__ . '/../includes/qris.php';
require_once __DIR__ . '/../includes/midtrans.php';
require_once __DIR__ . '/../includes/dompet.php';
require_once __DIR__ . '/../includes/apple.php';
require_once __DIR__ . '/../includes/status.php';

/** Pesanan milik customer yang sedang masuk, atau galat 404. */
function apl_order_milik(array $sesi, int $id): array
{
    $st = api_db()->prepare('SELECT o.*, t.name AS talent_name, t.photo_path AS talent_foto FROM orders o JOIN talents t ON t.id = o.talent_id WHERE o.id = ? AND o.customer_id = ? LIMIT 1');
    $st->execute([$id, (int) $sesi['akun']['id']]);
    $o = $st->fetch(PDO::FETCH_ASSOC);
    if (!$o) {
        api_galat('order_tidak_ada', 'Pesanan tidak ditemukan.', 404);
    }
    return $o;
}

/** Bentuk lengkap satu pesanan, termasuk cara bayarnya. */
function apl_bentuk_order_lengkap(PDO $pdo, array $o, array $customer): array
{
    $menunggu = $o['status'] === 'awaiting_payment';
    $otomatis = $menunggu && empty($o['bayar_saldo_pada']) && midtrans_aktif($pdo);
    if ($otomatis) {
        /* Aplikasi memuat ulang detail ini selama halaman bayar terbuka, jadi
           di sinilah pembayaran QRIS dicek tanpa menunggu admin. */
        midtrans_cek_ref($pdo, 'order', (int) $o['id']);
        $baru = $pdo->prepare('SELECT status FROM orders WHERE id = ?');
        $baru->execute([(int) $o['id']]);
        $o['status'] = (string) ($baru->fetchColumn() ?: $o['status']);
        $menunggu = $o['status'] === 'awaiting_payment';
        $otomatis = $menunggu;
    }
    $dasar = cust_bentuk_order($o, (string) $o['talent_name']);
    $saldo = null;
    try {
        if ($menunggu && dompet_boleh($customer) && dompet_siap($pdo)) {
            $saldo = dompet_ringkas($pdo, (int) $customer['id'], (int) $o['id']);
        }
    } catch (Throwable $e) {
        $saldo = null;
    }
    /* Rating (14 Des 2026): aplikasi menampilkan form bintang di detail
       pesanan yang sudah selesai dan belum dinilai. */
    $rt = $pdo->prepare('SELECT rating, comment FROM ratings WHERE order_id = ? LIMIT 1');
    $rt->execute([(int) $o['id']]);
    $nilai = $rt->fetch(PDO::FETCH_ASSOC) ?: null;
    return $dasar + [
        'sudah_dinilai' => $nilai !== null,
        'rating'        => $nilai ? ['bintang' => (int) $nilai['rating'], 'komentar' => (string) ($nilai['comment'] ?? '')] : null,
        'bisa_dinilai'  => $o['status'] === 'completed' && $nilai === null,
        'talent_foto' => api_url_berkas($o['talent_foto'] ?? null),
        'bayar' => [
            'menunggu'       => $menunggu,
            'qris_aktif'     => !api_play_tanpa_bayar() && ($otomatis || ($menunggu && qris_aktif($pdo) && empty($o['bayar_saldo_pada']))),
            /* false di versi Play: hanya bayar dengan saldo yang sudah ada. */
            'cara_lain'      => !api_play_tanpa_bayar(),
            /* true: QRIS Midtrans, lunas otomatis, tidak perlu unggah bukti. */
            'otomatis'       => $otomatis,
            'qris_merchant'  => qris_merchant($pdo),
            'bukti_terkirim' => !empty($o['bukti_bayar']),
            'bukti_waktu'    => api_waktu($o['bukti_diunggah'] ?? null),
            'pakai_saldo'    => !empty($o['bayar_saldo_pada']),
            'saldo_tersedia' => $saldo ? (int) $saldo['tersedia'] : null,
            'saldo_cukup'    => $saldo ? $saldo['tersedia'] >= (int) $o['total_price'] : false,
        ],
    ];
}

/** GET /customer/order/{id} */
function rute_apl_order_detail(int $id): void
{
    $sesi = api_wajib_masuk('customer');
    $o = apl_order_milik($sesi, $id);
    api_jawab(['order' => apl_bentuk_order_lengkap(api_db(), $o, $sesi['akun'])]);
}

/** Kirim berkas gambar QRIS. Dipakai untuk pesanan dan isi saldo. */
function apl_kirim_qris(): void
{
    $jalur = qris_jalur_gambar(api_db());
    if ($jalur === null || !is_file($jalur)) {
        api_galat('qris_mati', 'Pembayaran QRIS sedang tidak tersedia.', 404);
    }
    $info = @getimagesize($jalur);
    header('Content-Type: ' . (string) ($info['mime'] ?? 'image/png'));
    header('Cache-Control: private, max-age=300');
    header('Content-Length: ' . (string) filesize($jalur));
    readfile($jalur);
    exit;
}

/** GET /customer/order/{id}/qris */
function rute_apl_order_qris(int $id): void
{
    apl_tolak_bayar_play();
    $sesi = api_wajib_masuk('customer');
    $o = apl_order_milik($sesi, $id);
    if ($o['status'] !== 'awaiting_payment') {
        api_galat('sudah_dibayar', 'Pesanan ini sudah tidak menunggu pembayaran.', 409);
    }
    $pdo = api_db();
    if (midtrans_aktif($pdo)) {
        $h = midtrans_qris($pdo, 'order', $id, (int) $o['total_price'], $sesi['akun']);
        if (empty($h['ok']) || !midtrans_kirim_gambar($pdo, $h['tx'])) {
            api_galat('qris_gagal', (string) ($h['error'] ?? 'QRIS belum bisa ditampilkan. Coba lagi.'), 503);
        }
        exit;
    }
    apl_kirim_qris();
}

/** POST /customer/order/{id}/bukti  (multipart, berkas "bukti") */
function rute_apl_order_bukti(int $id): void
{
    apl_tolak_bayar_play();
    api_rem('bukti', 20, 3600);
    $sesi = api_wajib_masuk('customer');
    $pdo = api_db();
    $o = apl_order_milik($sesi, $id);
    if ($o['status'] !== 'awaiting_payment') {
        api_galat('sudah_dibayar', 'Pesanan ini sudah tidak menunggu pembayaran.', 409);
    }
    $simpan = bukti_simpan_unggahan('bukti');
    if (!$simpan['ok']) {
        api_galat('bukti_gagal', (string) $simpan['error'], 422);
    }
    $catat = bukti_catat($pdo, $id, (int) $sesi['akun']['id'], (string) $simpan['berkas']);
    if (!$catat['ok']) {
        api_galat('bukti_gagal', (string) $catat['error'], 422);
    }
    security_log($pdo, 'bukti_qris', (string) $sesi['akun']['email'], 'order #' . $id . ' (aplikasi)');
    $o = apl_order_milik($sesi, $id);
    $jawab = json_encode(['ok' => true, 'data' => ['order' => apl_bentuk_order_lengkap($pdo, $o, $sesi['akun'])]], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    /* Jawab dulu, kabari admin sesudahnya, supaya unggahan tidak terasa macet. */
    apl_jawab_lalu($jawab, static function () use ($pdo, $id): void {
        bukti_kabari_admin($pdo, $id);
        order_kabari_telegram($pdo, 'bukti', $id);
    });
}

/** POST /customer/order/{id}/saldo  {aksi: bayar|batal} */
function rute_apl_order_saldo(int $id): void
{
    $sesi = api_wajib_masuk('customer');
    $pdo = api_db();
    apl_order_milik($sesi, $id);
    if (api_teks('aksi', 'bayar') === 'batal') {
        dompet_batal_bayar($pdo, (int) $sesi['akun']['id'], $id);
    } else {
        $h = dompet_minta_bayar($pdo, $sesi['akun'], $id);
        if (empty($h['ok'])) {
            api_galat('saldo_gagal', (string) $h['error'], 422);
        }
        /* 11 Des 2026: saldo langsung dipotong, tanpa menunggu admin. */
        $potong = dompet_potong($pdo, $id, 'otomatis');
        if (empty($potong['ok'])) {
            dompet_batal_bayar($pdo, (int) $sesi['akun']['id'], $id);
            api_galat('saldo_gagal', (string) $potong['error'], 422);
        }
        /* Kabar Telegram "dibayar" sudah dikirim order_tandai_dibayar(). */
    }
    $o = apl_order_milik($sesi, $id);
    api_jawab(['order' => apl_bentuk_order_lengkap($pdo, $o, $sesi['akun'])]);
}

/** Kirim jawaban JSON, tutup koneksi, lalu kerjakan sisanya. */
function apl_jawab_lalu(string $json, callable $kerja): void
{
    ignore_user_abort(true);
    http_response_code(200);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('Content-Length: ' . strlen($json));
    header('Connection: close');
    echo $json;
    while (ob_get_level() > 0) {
        @ob_end_flush();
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
        error_log('[api lalu] ' . $e->getMessage());
    }
    exit;
}

/* ── Dompet Saldo ─────────────────────────────────────────────────────── */

function apl_bentuk_topup(?array $t): ?array
{
    if (!$t) {
        return null;
    }
    return [
        'id'       => (int) $t['id'],
        'nominal'  => (int) $t['nominal'],
        'bonus'    => (int) $t['bonus'],
        'status'   => (string) $t['status'],
        'bukti'    => !empty($t['bukti']),
        'dibuat'   => api_waktu($t['created_at'] ?? null),
        'alasan'   => (string) ($t['catatan_admin'] ?? ''),
    ];
}

/** GET /dompet */
function rute_apl_dompet(): void
{
    $sesi = api_wajib_masuk('customer');
    $pdo = api_db();
    $c = $sesi['akun'];
    if (!dompet_boleh($c) || !dompet_siap($pdo)) {
        api_galat('dompet_mati', 'Dompet saldo belum bisa dipakai di akun ini.', 409);
    }
    $otomatis = midtrans_aktif($pdo);
    if ($otomatis) {
        $buka = dompet_topup_terbuka($pdo, (int) $c['id']);
        if ($buka) {
            midtrans_cek_ref($pdo, 'topup', (int) $buka['id']);
        }
    }
    $r = dompet_ringkas($pdo, (int) $c['id']);
    $mutasi = array_map(static fn (array $m): array => [
        'jumlah' => (int) $m['jumlah'],
        'ket'    => dompet_keterangan($m),
        'waktu'  => api_waktu($m['created_at'] ?? null),
    ], dompet_riwayat($pdo, (int) $c['id'], 40));
    api_jawab([
        'saldo'       => (int) $r['saldo'],
        'ditahan'     => (int) $r['ditahan'],
        'tersedia'    => (int) $r['tersedia'],
        'pilihan'     => DOMPET_PILIHAN,
        'minimal'     => DOMPET_MIN_TOPUP,
        'maksimal'    => DOMPET_MAX_TOPUP,
        'bonus_min'   => DOMPET_BONUS_MIN,
        'bonus_persen'=> DOMPET_BONUS_PERSEN,
        'qris_aktif'  => !api_play_tanpa_bayar() && ($otomatis || qris_aktif($pdo)),
        /* false di versi Play: saldo hanya ditampilkan dan dipakai. */
        'isi_tersedia'=> !api_play_tanpa_bayar(),
        /* Versi App Store: saldo dibeli lewat Apple. null di versi lain. */
        'apple'       => api_toko_appstore() ? apple_info_beli($pdo, $c) : null,
        'qris_merchant' => qris_merchant($pdo),
        'otomatis'    => $otomatis,
        'topup'       => apl_bentuk_topup(dompet_topup_terbuka($pdo, (int) $c['id'])),
        'riwayat'     => array_map('apl_bentuk_topup', dompet_topup_riwayat($pdo, (int) $c['id'], 8)),
        'mutasi'      => $mutasi,
    ]);
}

/**
 * POST /dompet/apple {transaksi} : transaksi StoreKit 2 (JWS) dari iPhone.
 * Aman dikirim berulang: satu transaksi hanya menambah saldo satu kali.
 */
function rute_apl_dompet_apple(): void
{
    api_rem('dompet_apple', 40, 3600);
    $sesi = api_wajib_masuk('customer');
    if (!api_toko_appstore()) {
        api_galat('tidak_tersedia', 'Fitur ini tidak tersedia di versi aplikasi ini.', 403);
    }
    $pdo = api_db();
    $h = apple_terima_pembelian($pdo, $sesi['akun'], (string) (api_masukan()['transaksi'] ?? ''));
    if (empty($h['ok'])) {
        security_log($pdo, 'apple_beli_ditolak', (string) $sesi['akun']['email'], (string) $h['error']);
        api_galat('apple_gagal', (string) $h['error'], (int) ($h['status'] ?? 422));
    }
    if (!empty($h['baru'])) {
        security_log($pdo, 'apple_beli', (string) $sesi['akun']['email'], $h['produk'] . ' ' . $h['transaksi']);
    }
    rute_apl_dompet();
}

/** POST /apple/notifikasi : App Store Server Notifications V2 (refund). */
function rute_apple_notifikasi(): void
{
    api_rem('apple_notifikasi', 300, 300);
    $h = apple_terima_notifikasi(api_db(), (string) (api_masukan()['signedPayload'] ?? ''));
    if (empty($h['ok'])) {
        api_galat('apple_notifikasi', (string) $h['error'], (int) ($h['status'] ?? 400));
    }
    api_jawab(['diterima' => true]);
}

/** POST /dompet/isi {nominal} */
function rute_apl_dompet_isi(): void
{
    apl_tolak_bayar_play();
    api_rem('topup', 10, 3600);
    $sesi = api_wajib_masuk('customer');
    $h = dompet_topup_buat(api_db(), $sesi['akun'], api_angka('nominal'));
    if (empty($h['ok'])) {
        api_galat('topup_gagal', (string) $h['error'], 422);
    }
    rute_apl_dompet();
}

function apl_topup_milik(array $sesi, int $id): array
{
    $st = api_db()->prepare('SELECT * FROM dompet_topup WHERE id = ? AND customer_id = ? LIMIT 1');
    $st->execute([$id, (int) $sesi['akun']['id']]);
    $t = $st->fetch(PDO::FETCH_ASSOC);
    if (!$t) {
        api_galat('topup_tidak_ada', 'Permintaan isi saldo tidak ditemukan.', 404);
    }
    return $t;
}

/** GET /dompet/isi/{id}/qris */
function rute_apl_dompet_qris(int $id): void
{
    apl_tolak_bayar_play();
    $sesi = api_wajib_masuk('customer');
    $t = apl_topup_milik($sesi, $id);
    if (!in_array($t['status'], ['menunggu_bayar', 'menunggu_cek'], true)) {
        api_galat('topup_selesai', 'Isi saldo ini sudah diproses.', 409);
    }
    $pdo = api_db();
    if (midtrans_aktif($pdo)) {
        $h = midtrans_qris($pdo, 'topup', $id, (int) $t['nominal'], $sesi['akun']);
        if (empty($h['ok']) || !midtrans_kirim_gambar($pdo, $h['tx'])) {
            api_galat('qris_gagal', (string) ($h['error'] ?? 'QRIS belum bisa ditampilkan. Coba lagi.'), 503);
        }
        exit;
    }
    apl_kirim_qris();
}

/** POST /dompet/isi/{id}/bukti (multipart "bukti") */
function rute_apl_dompet_bukti(int $id): void
{
    apl_tolak_bayar_play();
    api_rem('bukti', 20, 3600);
    $sesi = api_wajib_masuk('customer');
    $pdo = api_db();
    apl_topup_milik($sesi, $id);
    $simpan = bukti_simpan_unggahan('bukti');
    if (!$simpan['ok']) {
        api_galat('bukti_gagal', (string) $simpan['error'], 422);
    }
    $h = dompet_topup_bukti($pdo, $id, (int) $sesi['akun']['id'], (string) $simpan['berkas']);
    if (empty($h['ok'])) {
        api_galat('bukti_gagal', (string) $h['error'], 422);
    }
    security_log($pdo, 'bukti_topup', (string) $sesi['akun']['email'], 'isi saldo #' . $id . ' (aplikasi)');
    $jawab = json_encode(['ok' => true, 'data' => ['pesan' => 'Bukti bayarmu sudah kami terima. Saldo masuk begitu admin mencocokkannya dengan mutasi.']], JSON_UNESCAPED_UNICODE);
    apl_jawab_lalu($jawab, static function () use ($pdo, $id): void {
        dompet_kabari_admin_topup($pdo, $id);
    });
}

/** POST /dompet/isi/{id}/batal */
function rute_apl_dompet_batal(int $id): void
{
    $sesi = api_wajib_masuk('customer');
    $ok = dompet_topup_batal(api_db(), $id, (int) $sesi['akun']['id']);
    if (!$ok) {
        api_galat('topup_gagal', 'Isi saldo ini sudah diproses admin, tidak bisa dibatalkan lagi.', 409);
    }
    rute_apl_dompet();
}

/* ── Status ───────────────────────────────────────────────────────────── */

/** Identitas status dari token: sama dengan status_saya() di website. */
function apl_status_saya(): ?array
{
    if (token_dari_header() === '') {
        return null;
    }
    $sesi = api_wajib_masuk();
    $a = $sesi['akun'];
    if ($sesi['peran'] === 'customer' && (int) ($a['tamu'] ?? 0) === 1) {
        return null;
    }
    return [
        'kode' => ($sesi['peran'] === 'talent' ? 't' : 'c') . (int) $a['id'],
        'tipe' => $sesi['peran'],
        'id'   => (int) $a['id'],
        'nama' => (string) $a['name'],
        'foto' => $a['photo_path'] ?? null,
    ];
}

function apl_bentuk_status(array $s, ?array $saya): array
{
    $talent = $s['penulis_tipe'] === 'talent';
    $kode = ($talent ? 't' : 'c') . (int) $s['penulis_id'];
    return [
        'id'        => (int) $s['id'],
        'penulis'   => [
            'tipe' => (string) $s['penulis_tipe'],
            'id'   => (int) $s['penulis_id'],
            'nama' => status_nama_tampil((string) $s['penulis_tipe'], (string) ($talent ? $s['t_nama'] : $s['c_nama'])),
            'foto' => $talent ? api_url_berkas($s['t_foto'] ?? null) : null,
        ],
        'teks'      => (string) $s['teks'],
        'foto'      => api_url_berkas($s['foto'] ?? null),
        'suka'      => (int) $s['jumlah_suka'],
        'saya_suka' => !empty($s['saya_suka']),
        'milik_saya'=> $saya !== null && $saya['kode'] === $kode,
        'dibuat'    => api_waktu($s['created_at'] ?? null),
        'waktu'     => status_waktu((string) $s['created_at']),
    ];
}

/** GET /status?saring=semua|talent|customer */
function rute_apl_status_daftar(): void
{
    $pdo = api_db();
    if (!status_siap($pdo)) {
        api_galat('status_mati', 'Status belum bisa dipakai.', 503);
    }
    $saya = apl_status_saya();
    $saring = (string) ($_GET['saring'] ?? 'semua');
    $daftar = status_daftar($pdo, $saya, in_array($saring, ['talent', 'customer'], true) ? $saring : 'semua');
    status_bersihkan($pdo);
    api_jawab([
        'boleh_tulis' => $saya !== null,
        'maks_teks'   => STATUS_MAKS_TEKS,
        'alasan'      => STATUS_ALASAN,
        'status'      => array_map(static fn (array $s): array => apl_bentuk_status($s, $saya), $daftar),
    ]);
}

/** POST /status (multipart: teks, foto) */
function rute_apl_status_buat(): void
{
    api_rem('status', 10, 3600);
    $pdo = api_db();
    $saya = apl_status_saya();
    if (!$saya || !status_siap($pdo)) {
        api_galat('perlu_masuk', 'Masuk dulu untuk membuat status.', 401);
    }
    $h = status_buat($pdo, $saya, (string) ($_POST['teks'] ?? api_teks('teks')), $_FILES['foto'] ?? ['error' => UPLOAD_ERR_NO_FILE]);
    if (empty($h['ok'])) {
        api_galat('status_gagal', (string) $h['error'], 422);
    }
    api_jawab(['id' => (int) $h['id'], 'pesan' => 'Status kamu sudah tayang. Hilang sendiri setelah 24 jam.'], 201);
}

/** POST /status/{id}/{suka|lapor|blokir|hapus} */
function rute_apl_status_aksi(int $id, string $aksi): void
{
    $pdo = api_db();
    $saya = apl_status_saya();
    if (!$saya || !status_siap($pdo)) {
        api_galat('perlu_masuk', 'Masuk dulu untuk memakai fitur ini.', 401);
    }
    $st = $pdo->prepare('SELECT * FROM status_posting WHERE id = ? AND dihapus = 0 LIMIT 1');
    $st->execute([$id]);
    $s = $st->fetch(PDO::FETCH_ASSOC);
    if (!$s) {
        api_galat('status_tidak_ada', 'Status sudah tidak ada.', 404);
    }
    $kodePenulis = ($s['penulis_tipe'] === 'talent' ? 't' : 'c') . (int) $s['penulis_id'];
    $kini = date('Y-m-d H:i:s');

    if ($aksi === 'suka') {
        $ins = $pdo->prepare('INSERT IGNORE INTO status_suka (status_id, pemberi, created_at) VALUES (?, ?, ?)');
        $ins->execute([$id, $saya['kode'], $kini]);
        $suka = $ins->rowCount() > 0;
        if (!$suka) {
            $pdo->prepare('DELETE FROM status_suka WHERE status_id = ? AND pemberi = ?')->execute([$id, $saya['kode']]);
        }
        $n = $pdo->prepare('SELECT COUNT(*) FROM status_suka WHERE status_id = ?');
        $n->execute([$id]);
        $jumlah = (int) $n->fetchColumn();
        $pdo->prepare('UPDATE status_posting SET jumlah_suka = ? WHERE id = ?')->execute([$jumlah, $id]);
        api_jawab(['suka' => $suka, 'jumlah' => $jumlah]);
    }
    if ($aksi === 'lapor' || $aksi === 'blokir') {
        if ($kodePenulis === $saya['kode']) {
            api_galat('milik_sendiri', 'Ini status kamu sendiri.');
        }
        if ($aksi === 'lapor') {
            $alasan = api_teks('alasan', 'lainnya');
            if (!isset(STATUS_ALASAN[$alasan])) {
                $alasan = 'lainnya';
            }
            $ins = $pdo->prepare('INSERT IGNORE INTO status_laporan (status_id, pelapor, alasan, created_at) VALUES (?, ?, ?, ?)');
            $ins->execute([$id, $saya['kode'], $alasan, $kini]);
            $n = $pdo->prepare('SELECT COUNT(*) FROM status_laporan WHERE status_id = ?');
            $n->execute([$id]);
            $jumlah = (int) $n->fetchColumn();
            $sembunyi = $jumlah >= STATUS_LAPORAN_SEMBUNYI ? 1 : (int) $s['disembunyikan'];
            $pdo->prepare('UPDATE status_posting SET jumlah_laporan = ?, disembunyikan = ? WHERE id = ?')->execute([$jumlah, $sembunyi, $id]);
            if ($ins->rowCount() > 0) {
                try {
                    require_once __DIR__ . '/../includes/telegram.php';
                    tg_kirim($pdo, "🚩 <b>Status dilaporkan</b> (aplikasi)\nStatus #" . $id . ' oleh ' . tg_e((string) $s['penulis_tipe']) . ' #' . (int) $s['penulis_id']
                        . "\nAlasan: " . tg_e(STATUS_ALASAN[$alasan]) . "\nJumlah laporan: " . $jumlah . ($sembunyi ? ' (otomatis disembunyikan)' : ''));
                } catch (Throwable $e) {
                    error_log('[api status] ' . $e->getMessage());
                }
            }
        }
        $pdo->prepare('INSERT IGNORE INTO status_blokir (pemblokir, diblokir, created_at) VALUES (?, ?, ?)')->execute([$saya['kode'], $kodePenulis, $kini]);
        api_jawab(['pesan' => $aksi === 'lapor' ? 'Terima kasih, laporannya kami periksa. Status dari akun ini tidak akan kamu lihat lagi.' : 'Status dari akun ini tidak akan kamu lihat lagi.']);
    }
    if ($aksi === 'hapus') {
        if ($kodePenulis !== $saya['kode']) {
            api_galat('bukan_milik', 'Hanya penulisnya yang bisa menghapus.', 403);
        }
        $pdo->prepare('UPDATE status_posting SET dihapus = 1 WHERE id = ?')->execute([$id]);
        if (!empty($s['foto']) && strpos((string) $s['foto'], STATUS_DIR . '/') === 0) {
            @unlink(__DIR__ . '/../' . $s['foto']);
        }
        api_jawab(['pesan' => 'Status dihapus.']);
    }
    api_galat('aksi_salah', 'Aksi tidak dikenal.', 404);
}

/* ── Ceri ─────────────────────────────────────────────────────────────── */

/** POST /ceri/curhat {isi, suasana, panggilan, izin} */
function rute_apl_ceri_curhat(): void
{
    api_rem('curhat', 5, 3600);
    require_once __DIR__ . '/../includes/ceri.php';
    $pdo = api_db();
    $suasanaBoleh = ['capek', 'sedih', 'bingung', 'cemas', 'kesel', 'kangen', 'kesepian', 'lega', 'lainnya'];
    $isi = trim(api_teks('isi'));
    if (mb_strlen($isi) < 10) {
        api_galat('terlalu_pendek', 'Ceritanya boleh pendek, tapi minimal 10 huruf ya.');
    }
    if (mb_strlen($isi) > 1500) {
        api_galat('terlalu_panjang', 'Maksimal 1.500 huruf ya.');
    }
    $suasana = in_array(api_teks('suasana'), $suasanaBoleh, true) ? api_teks('suasana') : 'lainnya';
    $panggilan = mb_substr((string) preg_replace('/[^\p{L}\p{N} ._-]/u', '', api_teks('panggilan')), 0, 30);
    $krisis = ceri_tanda_krisis($isi);
    ceri_db($pdo, function (PDO $pdo) use ($isi, $suasana, $panggilan, $krisis) {
        $pdo->prepare('INSERT INTO tc_curhat (dibuat, isi, suasana, panggilan, izin_konten, status, tanda, sidik) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([ceri_sekarang()->format('Y-m-d H:i:s'), $isi, $suasana, $panggilan, api_boolean('izin') ? 1 : 0, 'baru', $krisis ? 'krisis' : '', ceri_sidik()]);
        return true;
    });
    ceri_event($pdo, 'curhat_kirim');
    api_jawab(['krisis' => $krisis, 'pesan' => 'Ceritamu sudah sampai ke Ceri. Makasih udah mau cerita.'], 201);
}

/* ── Akun ─────────────────────────────────────────────────────────────── */

/** POST /akun/hapus {alasan} : ajukan penghapusan akun (diproses admin ≤ 7 hari). */
function rute_apl_hapus_akun(): void
{
    api_rem('hapus_akun', 3, 3600);
    $sesi = api_wajib_masuk();
    $pdo = api_db();
    $a = $sesi['akun'];
    $alasan = mb_substr(api_teks('alasan'), 0, 500);
    $pdo->exec("CREATE TABLE IF NOT EXISTS hapus_akun (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, peran VARCHAR(20) NOT NULL, akun_id INT UNSIGNED NULL,
        email VARCHAR(190) NOT NULL DEFAULT '', nama VARCHAR(190) NOT NULL DEFAULT '', alasan VARCHAR(500) NOT NULL DEFAULT '',
        dari VARCHAR(20) NOT NULL DEFAULT 'web', status VARCHAR(20) NOT NULL DEFAULT 'baru', ip VARCHAR(64) NOT NULL DEFAULT '',
        created_at DATETIME NOT NULL, diproses_pada DATETIME NULL, INDEX (status), INDEX (email)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->prepare('INSERT INTO hapus_akun (peran, akun_id, email, nama, alasan, dari, ip, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
        ->execute([$sesi['peran'], (int) $a['id'], (string) ($a['email'] ?? ''), (string) $a['name'], $alasan, 'aplikasi', substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 64), date('Y-m-d H:i:s')]);
    try {
        require_once __DIR__ . '/../includes/telegram.php';
        tg_kirim($pdo, "🗑 <b>Permintaan hapus akun</b> (aplikasi)\n• " . tg_e($sesi['peran']) . ' #' . (int) $a['id'] . ' ' . tg_e((string) $a['name']) . ' (' . tg_e((string) ($a['email'] ?? '')) . ")\n" . ($alasan !== '' ? 'Alasan: ' . tg_e($alasan) . "\n" : '') . 'Proses dalam 7 hari.');
    } catch (Throwable $e) {
        error_log('[api hapus akun] ' . $e->getMessage());
    }
    token_cabut_semua($pdo, $sesi['peran'], (int) $a['id']);
    require_once __DIR__ . '/../includes/mood.php';
    mood_hapus_akun($pdo, (string) $sesi['peran'], (int) $a['id']);
    api_jawab(['pesan' => 'Permintaan hapus akun sudah kami terima. Akun dan data pribadinya dihapus paling lambat 7 hari.']);
}

/* ── Mood harian (12 Des 2026) ─────────────────────────────────────────── */

/** GET /mood?hari=30 */
function rute_apl_mood(): void
{
    $sesi = api_wajib_masuk();
    require_once __DIR__ . '/../includes/mood.php';
    $pdo = api_db();
    $riwayat = mood_riwayat($pdo, (string) $sesi['peran'], (int) $sesi['akun']['id'], api_angka('hari', 30));
    $hariIni = ($riwayat[0]['tanggal'] ?? '') === date('Y-m-d') ? $riwayat[0] : null;
    api_jawab([
        'hari_ini' => $hariIni,
        'riwayat'  => $riwayat,
        'ringkas'  => mood_ringkas($riwayat),
        'label'    => MOOD_LABEL,
    ]);
}

/** POST /mood {skor, catatan?} */
function rute_apl_mood_simpan(): void
{
    $sesi = api_wajib_masuk();
    api_rem('mood' . (int) $sesi['akun']['id'], 30, 3600);
    require_once __DIR__ . '/../includes/mood.php';
    $h = mood_simpan(api_db(), (string) $sesi['peran'], (int) $sesi['akun']['id'], api_angka('skor'), api_teks('catatan'));
    if (!$h['ok']) {
        api_galat('mood_gagal', (string) $h['error'], 422);
    }
    rute_apl_mood();
}

/**
 * POST /aplikasi/galat  {pesan, tumpukan, versi, perangkat}  (15 Des 2026)
 *
 * Laporan crash dari aplikasi. Tidak wajib masuk (crash bisa terjadi
 * sebelum masuk), tapi dibatasi per IP. Jenis galat baru dikabarkan ke
 * Telegram admin, paling banyak satu kabar per jenis.
 */
function rute_aplikasi_galat(): void
{
    api_rem('galat_apl', 30, 3600);
    $pdo = api_db();
    $sesi = null;
    try { $sesi = api_masuk_opsional(); } catch (Throwable $e) {}

    $pesan = api_teks('pesan');
    if ($pesan === '') { api_jawab(['tersimpan' => false]); }
    $baru = apl_galat_simpan(
        $pdo,
        $pesan,
        api_teks('tumpukan'),
        api_teks('versi', (string) ($_SERVER['HTTP_X_TC_APP'] ?? '')),
        api_teks('perangkat'),
        (string) ($sesi['peran'] ?? ''),
        isset($sesi['id']) ? (int) $sesi['id'] : null
    );
    if ($baru) {
        if (random_int(1, 20) === 1) { apl_galat_rapikan($pdo); }
        try {
            require_once __DIR__ . '/../includes/telegram.php';
            tg_kirim($pdo, '🐞 <b>Galat baru di aplikasi</b> ' . htmlspecialchars(api_teks('versi'), ENT_QUOTES, 'UTF-8') . "\n"
                . htmlspecialchars(mb_substr(apl_galat_bersihkan($pesan), 0, 300), ENT_QUOTES, 'UTF-8')
                . "\nLihat: Admin → Galat aplikasi");
        } catch (Throwable $e) {
            error_log('[galat apl] telegram: ' . $e->getMessage());
        }
    }
    api_jawab(['tersimpan' => true]);
}

/** Versi Play: isi saldo dan QRIS tidak tersedia. Pesan netral tanpa tautan. */
function apl_tolak_bayar_play(): void
{
    if (api_play_tanpa_bayar()) {
        api_galat('tidak_tersedia', 'Fitur ini tidak tersedia di versi aplikasi ini.', 403);
    }
}

