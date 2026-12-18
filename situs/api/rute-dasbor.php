<?php
/**
 * TemanCerita API - Dashboard lengkap untuk aplikasi (9 Des 2026).
 *
 * Isinya sama dengan dashboard di website (dashboard-talent.php dan
 * dashboard-customer.php), supaya talent dan customer tidak perlu membuka
 * browser untuk hal-hal yang biasa mereka lakukan di sana.
 */

declare(strict_types=1);

if (!defined('TC_API')) { http_response_code(404); exit; }

require_once __DIR__ . '/../includes/booking.php';
require_once __DIR__ . '/../includes/orders.php';
require_once __DIR__ . '/../includes/services.php';
require_once __DIR__ . '/../includes/tarif.php';
require_once __DIR__ . '/../includes/saldo.php';
require_once __DIR__ . '/../includes/level.php';
require_once __DIR__ . '/../includes/nyawa.php';
require_once __DIR__ . '/../includes/online.php';
require_once __DIR__ . '/../includes/profil.php';
require_once __DIR__ . '/token.php';

/** Akun talent terbaru dari database (sesi token bisa membawa data lama). */
function dsb_talent_segar(PDO $pdo, int $id): array
{
    $st = $pdo->prepare('SELECT * FROM talents WHERE id = ? LIMIT 1');
    $st->execute([$id]);
    return (array) $st->fetch(PDO::FETCH_ASSOC);
}

/** GET /akun/ringkasan  -> semua isi dashboard talent dalam satu permintaan */
function rute_dasbor_talent(): void
{
    $sesi = api_wajib_masuk('talent');
    $pdo  = api_db();
    $id   = (int) $sesi['akun']['id'];

    try {
        online_sinkron_otomatis($pdo, false);
    } catch (Throwable $e) {
        /* Sinkron jam aktif tidak boleh menggagalkan dashboard. */
    }
    $t = dsb_talent_segar($pdo, $id);

    $stats   = get_talent_dashboard_stats($pdo, $id, $t['orders_seen_at'] ?? null);
    $rating  = get_talent_rating_stats($pdo, $id);
    $nyawa   = nyawa_status($pdo, $id);
    $jadwal  = availability_parse($t['availability'] ?? null);
    $layanan = api_saring_layanan(talent_services($t));
    $khusus  = tarif_talent($pdo, $id);
    $rek     = rekening_talent($pdo, $id);
    $menunggu = get_talent_orders_menunggu($pdo, $id);

    $tarif = [];
    foreach (TC_LAYANAN as $kode => $rinci) {
        if (!in_array($kode, api_saring_layanan([$kode]), true)) { continue; }
        [$min, $maks] = tarif_batas($kode);
        $tarif[] = [
            'kode'    => $kode,
            'label'   => service_label($kode, false),
            'aktif'   => in_array($kode, $layanan, true),
            'satuan'  => tarif_satuan($kode),
            'tarif'   => $khusus[$kode] ?? null,
            'bawaan'  => (int) $t['rate_per_hour'],
            'min'     => $min,
            'maks'    => $maks,
        ];
    }

    /* Langkah yang masih perlu dikerjakan, urut dari yang paling penting. */
    $langkah = [];
    if ($nyawa['ditangguhkan']) {
        $langkah[] = ['kode' => 'nyawa', 'judul' => 'Akunmu ditangguhkan', 'isi' => 'Nyawamu habis karena terlalu sering membatalkan order. Hubungi admin untuk dipulihkan.'];
    }
    $ktp = (string) ($t['ktp_status'] ?? 'belum');
    if ($ktp !== 'terverifikasi') {
        $langkah[] = ['kode' => 'ktp', 'judul' => $ktp === 'menunggu' ? 'KTP sedang dicek admin' : 'Verifikasi identitas',
            'isi' => $ktp === 'menunggu' ? 'Biasanya selesai dalam 1x24 jam.' : 'Talent terverifikasi tampil lebih atas dan lebih dipercaya customer. Unggah KTP lewat website.'];
    }
    if ($rek === null) {
        $langkah[] = ['kode' => 'rekening', 'judul' => 'Simpan rekening pencairan', 'isi' => 'Tanpa rekening, saldo belum bisa ditarik.'];
    }
    if (!$jadwal) {
        $langkah[] = ['kode' => 'jadwal', 'judul' => 'Atur jam aktif', 'isi' => 'Profilmu tampil "jam fleksibel". Jam aktif membantu customer tahu kapan kamu ada.'];
    }
    if (trim((string) ($t['bio'] ?? '')) === '') {
        $langkah[] = ['kode' => 'bio', 'judul' => 'Tulis bio', 'isi' => 'Ceritakan sedikit tentang dirimu supaya customer merasa cocok.'];
    }
    if (count($menunggu) > 0) {
        $langkah[] = ['kode' => 'menunggu', 'judul' => count($menunggu) . ' order menunggu pembayaran customer', 'isi' => 'Belum perlu dikerjakan sampai dibayar.'];
    }

    $ulasan = array_map(static fn ($u) => [
        'nama'     => (string) ($u['customer_name'] ?? ''),
        'rating'   => (int) $u['rating'],
        'komentar' => (string) ($u['comment'] ?? ''),
        'layanan'  => service_label((string) ($u['service_code'] ?? 'chat'), false),
        'waktu'    => api_waktu($u['created_at'] ?? null),
    ], get_talent_reviews($pdo, $id, 10));

    $lv = level_talent($pdo, $id);

    api_jawab([
        'profil' => auth_profil_talent($t) + [
            'bio'            => (string) ($t['bio'] ?? ''),
            'hobi'           => (string) ($t['hobbies'] ?? ''),
            'catatan_jadwal' => (string) ($t['availability_note'] ?? ''),
        ],
        'online' => [
            'mode'      => online_mode($t),
            'sekarang'  => availability_is_now($jadwal),
        ],
        'nyawa'   => [
            'sisa'         => (int) $nyawa['nyawa'],
            'maks'         => (int) $nyawa['maks'],
            'ditangguhkan' => (bool) $nyawa['ditangguhkan'],
        ],
        'langkah' => $langkah,
        'statistik' => [
            'order_total'    => $stats['total'],
            'order_aktif'    => $stats['pending'],
            'order_selesai'  => $stats['completed'],
            'order_batal'    => $stats['cancelled'],
            'order_baru'     => $stats['baru'],
            'bersih_bulan'   => $stats['bersih_month'],
            'bersih_total'   => $stats['bersih_total'],
            'jam_total'      => $stats['jam_total'],
        ] + dasbor_talent_hari_ini($pdo, $id),
        'rating'  => ['nilai' => (float) ($rating['average'] ?? 0), 'jumlah' => (int) ($rating['count'] ?? 0)],
        'bulanan' => array_map(static fn ($b) => [
            'label' => $b['label'], 'sesi' => $b['sesi'], 'bersih' => $b['bersih'],
        ], get_talent_monthly($pdo, $id, 6)),
        'level'   => [
            'nama'      => (string) $lv['level']['nama'],
            'warna'     => (string) ($lv['level']['warna'] ?? '#C0C8D8'),
            'bagian'    => (int) $lv['talent'],
            'berikut'   => $lv['berikut'] ? (string) $lv['berikut']['nama'] : null,
            'progres'   => (int) round((float) $lv['progres']),
            'kurang_omzet' => (int) $lv['kurang'],
        ],
        'saldo'   => saldo_talent($pdo, $id),
        'ulasan'  => $ulasan,
        'jadwal'  => array_map(static fn ($h, $j) => ['hari' => (int) $h, 'label' => HARI_LABELS[(int) $h] ?? '', 'mulai' => $j['mulai'], 'selesai' => $j['selesai']], array_keys($jadwal), $jadwal),
        'tarif'   => $tarif,
        'profil_publik' => talent_url_profil($t),
        /* Booking terjadwal yang harus dijawab, tenggat terdekat dulu. */
        'booking_perlu_jawab' => array_map('tal_bentuk_order', booking_perlu_jawab($pdo, $id)),
    ]);
}

/** POST /akun/jadwal  {jadwal: [{hari, mulai, selesai}], catatan} */
function rute_dasbor_jadwal(): void
{
    $sesi = api_wajib_masuk('talent');
    $m = api_masukan();
    $post = ['hari_aktif' => [], 'mulai' => [], 'selesai' => [], 'availability_note' => (string) ($m['catatan'] ?? '')];
    foreach ((array) ($m['jadwal'] ?? []) as $j) {
        $h = (int) ($j['hari'] ?? 0);
        if ($h < 1 || $h > 7) { continue; }
        $post['hari_aktif'][] = $h;
        $post['mulai'][$h] = (string) ($j['mulai'] ?? '');
        $post['selesai'][$h] = (string) ($j['selesai'] ?? '');
    }
    $h = update_talent_availability(api_db(), (int) $sesi['akun']['id'], $post);
    if (empty($h['success'])) {
        api_galat('jadwal_gagal', $h['errors'][0] ?? 'Jam aktif gagal disimpan.', 422);
    }
    api_jawab(['tersimpan' => true]);
}

/** POST /akun/tarif  {layanan: [kode], tarif: {kode: angka|null}} */
function rute_dasbor_tarif(): void
{
    $sesi = api_wajib_masuk('talent');
    $pdo = api_db();
    $id = (int) $sesi['akun']['id'];
    $m = api_masukan();
    $kode = (array) ($m['layanan'] ?? []);
    $kode = api_gabung_layanan_tersembunyi($kode, talent_services($sesi['akun']));
    $hasil = update_talent_services($pdo, $id, $kode);
    if (empty($hasil['success'])) {
        api_galat('layanan_gagal', $hasil['errors'][0] ?? 'Pilihan layanan gagal disimpan.', 422);
    }
    $tarif = [];
    foreach ((array) ($m['tarif'] ?? []) as $k => $v) {
        $tarif[(string) $k] = $v === null ? '' : (string) $v;
    }
    $t = simpan_tarif_layanan($pdo, $id, $tarif, $hasil['services']);
    if (empty($t['success'])) {
        api_galat('tarif_gagal', $t['errors'][0] ?? 'Tarif gagal disimpan.', 422);
    }
    api_jawab(['tersimpan' => true]);
}

/** GET /customer/ringkasan  -> isi dashboard customer */
function rute_dasbor_customer(): void
{
    $sesi = api_wajib_masuk('customer');
    $pdo  = api_db();
    $id   = (int) $sesi['akun']['id'];

    $order = get_customer_orders($pdo, $id);
    $hitung = ['awaiting_payment' => 0, 'pending' => 0, 'completed' => 0, 'cancelled' => 0];
    $belumBayar = [];
    $belumRating = [];
    $terakhir = null;
    foreach ($order as $o) {
        $s = (string) $o['status'];
        if (isset($hitung[$s])) { $hitung[$s]++; }
        $bentuk = [
            'id'            => (int) $o['id'],
            'talent_id'     => (int) $o['talent_id'],
            'talent_nama'   => (string) ($o['talent_name'] ?? ''),
            'talent_foto'   => api_url_berkas($o['talent_photo'] ?? null),
            'layanan_label' => order_service_label($o, false),
            'durasi_menit'  => (int) $o['duration_minutes'],
            'total'         => (int) $o['total_price'],
            'waktu'         => api_waktu($o['completed_at'] ?? $o['created_at'] ?? null),
        ];
        if ($s === 'awaiting_payment') { $belumBayar[] = $bentuk; }
        if ($s === 'completed' && empty($o['rating_id'])) { $belumRating[] = $bentuk; }
        if ($s === 'completed' && $terakhir === null) { $terakhir = $bentuk; }
    }

    $lv = null;
    try {
        require_once __DIR__ . '/../includes/level-customer.php';
        $l = lvc_customer($pdo, $id);
        $lv = [
            'nama'    => (string) ($l['level']['nama'] ?? ''),
            'warna'   => (string) ($l['level']['warna'] ?? '#C0C8D8'),
            'diskon'  => (int) $l['diskon'],
            'berikut' => $l['berikut'] ? (string) ($l['berikut']['nama'] ?? '') : null,
            'progres' => (int) round((float) $l['progres']),
            'kurang_belanja' => (int) $l['kurang'],
        ];
    } catch (Throwable $e) {
        $lv = null;
    }

    $saldo = null;
    try {
        require_once __DIR__ . '/../includes/dompet.php';
        if (dompet_siap($pdo)) {
            $r = dompet_ringkas($pdo, $id);
            $saldo = ['tersedia' => (int) ($r['tersedia'] ?? 0), 'ditahan' => (int) ($r['ditahan'] ?? 0)];
        }
    } catch (Throwable $e) {
        $saldo = null;
    }

    require_once __DIR__ . '/../includes/booking.php';
    $booking = [];
    try {
        booking_periksa_semua($pdo, 10);
        foreach (booking_customer_aktif($pdo, $id) as $b) {
            $booking[] = cust_bentuk_order($b, (string) ($b['talent_name'] ?? '')) + ['talent_foto' => api_url_berkas($b['talent_photo'] ?? null)];
        }
    } catch (Throwable $e) {
        error_log('[booking] dasbor customer: ' . $e->getMessage());
    }

    api_jawab([
        'booking'      => $booking,
        'hitung'       => $hitung,
        'belum_bayar'  => array_slice($belumBayar, 0, 5),
        'belum_rating' => array_slice($belumRating, 0, 5),
        'terakhir'     => $terakhir,
        'level'        => $lv,
        'saldo'        => $saldo,
    ]);
}


/**
 * Ringkasan hari ini untuk dashboard talent di aplikasi (18 Des 2026):
 * order yang dibayar hari ini (talent baru melihat order setelah dibayar), sesi selesai hari ini, dan bagian talent hari ini.
 */
function dasbor_talent_hari_ini(PDO $pdo, int $talentId): array
{
    $awal = date('Y-m-d 00:00:00');
    try {
        $st = $pdo->prepare(
            "SELECT
                SUM(paid_at IS NOT NULL AND paid_at >= ?) AS masuk,
                SUM(status = 'completed' AND completed_at >= ?) AS selesai,
                COALESCE(SUM(CASE WHEN status = 'completed' AND completed_at >= ?
                    THEN ROUND(COALESCE(harga_asli, total_price) * COALESCE(talent_persen, 65) / 100) ELSE 0 END), 0) AS bersih
             FROM orders WHERE talent_id = ? AND (paid_at >= ? OR completed_at >= ?)"
        );
        $st->execute([$awal, $awal, $awal, $talentId, $awal, $awal]);
        $r = $st->fetch() ?: [];
    } catch (Throwable $e) {
        $r = [];
    }
    return [
        'order_hari_ini'   => (int) ($r['masuk'] ?? 0),
        'selesai_hari_ini' => (int) ($r['selesai'] ?? 0),
        'bersih_hari_ini'  => (int) ($r['bersih'] ?? 0),
    ];
}
