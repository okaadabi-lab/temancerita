<?php
/**
 * TemanCerita - Endpoint yang dipakai sisi customer.
 *
 * Termasuk penelusuran talent, yang sengaja dibuat bisa diakses tanpa masuk.
 * Orang harus bisa melihat ada talent seperti apa sebelum memutuskan
 * membuat akun; memaksa daftar dulu adalah cara tercepat kehilangan mereka.
 */

declare(strict_types=1);
if (!defined('TC_API')) { http_response_code(404); exit; }

require_once __DIR__ . '/../includes/orders.php';
require_once __DIR__ . '/../includes/booking.php';
require_once __DIR__ . '/../includes/services.php';
require_once __DIR__ . '/../includes/tarif.php';
require_once __DIR__ . '/../includes/level-customer.php';
require_once __DIR__ . '/../includes/offline.php';
require_once __DIR__ . '/../includes/ulasan.php';
require_once __DIR__ . '/token.php';

/**
 * Bentuk satu kartu talent untuk daftar di aplikasi.
 *
 * $tarifKhusus berisi tarif per layanan talent ini, hanya untuk layanan yang
 * tarifnya dia atur sendiri. Yang tidak ada di situ ikut tarif per jam di
 * profilnya, dan itu dihitung di sini supaya aplikasi tidak perlu tahu
 * aturannya dan tidak bisa salah hitung sendiri.
 */
/**
 * Jumlah order selesai per talent (8 Des 2026), dihitung sekali per
 * permintaan. Ditampilkan di aplikasi sebagai "10 order selesai".
 */
function cust_order_selesai(int $talentId): int
{
    static $peta = null;
    if ($peta === null) {
        $peta = [];
        try {
            foreach (api_db()->query("SELECT talent_id, COUNT(*) n FROM orders WHERE status = 'completed' GROUP BY talent_id")->fetchAll(PDO::FETCH_ASSOC) as $b) {
                $peta[(int) $b['talent_id']] = (int) $b['n'];
            }
        } catch (Throwable $e) {
            $peta = [];
        }
    }
    return $peta[$talentId] ?? 0;
}

function cust_kartu_talent(array $t, array $rating, array $tarifKhusus = []): array
{
    $r = $rating[(int) $t['id']] ?? ['avg' => 0, 'count' => 0];

    $layananTalent = api_saring_layanan(talent_services($t));
    $tarifPerLayanan = [];
    foreach (tarif_semua($tarifKhusus, (int) $t['rate_per_hour'], $layananTalent) as $kodeLay => $nilaiLay) {
        $tarifPerLayanan[] = [
            'kode'      => $kodeLay,
            'label'     => service_label($kodeLay, false),
            'tarif'     => $nilaiLay,
            'satuan'    => tarif_satuan($kodeLay),
            'per_jam'   => tarif_ke_per_jam($nilaiLay, $kodeLay),
            'sendiri'   => isset($tarifKhusus[$kodeLay]),
        ];
    }

    return [
        'id'            => (int) $t['id'],
        'nama'          => (string) $t['name'],
        'umur'          => (int) $t['age'],
        'gender'        => (string) $t['gender'],
        'kota'          => (string) $t['city'],
        'minat'         => (string) $t['minat'],
        'foto'          => api_url_berkas($t['photo_path'] ?? null),
        'tarif_per_jam' => (int) $t['rate_per_hour'],
        'tarif_teks'    => (string) $t['rate_text'],
        'layanan'       => $layananTalent,
        /* Dua bentuk sengaja: yang pertama angka per jam untuk mengurutkan dan
           membandingkan, yang kedua tulisan siap pakai yang sudah memilih
           layanan per jam termurah supaya tidak menjanjikan harga sejam yang
           sebenarnya berasal dari layanan harian. */
        'tarif_mulai'      => tarif_termurah_per_jam($tarifKhusus, (int) $t['rate_per_hour'], $layananTalent),
        'tarif_mulai_teks' => tarif_mulai($tarifKhusus, (int) $t['rate_per_hour'], $layananTalent)['teks'],
        'tarif_layanan' => $tarifPerLayanan,
        /* Terverifikasi = KTP sudah diperiksa, sama dengan lencana di situs.
           is_verified hanya verifikasi email waktu mendaftar. */
        'terverifikasi' => ktp_terverifikasi($t),
        'offline'       => !api_toko_resmi() && offline_aktif($t),
        /* Aplikasi native (8 Des 2026): status online sama dengan situs
           (jadwal jam aktif), ringkasan jadwal, dan paket durasi + harga
           per layanan supaya aplikasi tidak perlu menghitung sendiri. */
        'online'        => availability_is_now(availability_parse($t['availability'] ?? null)),
        'jadwal_teks'   => availability_summary(availability_parse($t['availability'] ?? null)),
        'paket'         => array_map(static fn (array $l): array => [
            'kode'   => $l['kode'],
            'label'  => $l['label'],
            'durasi' => array_map(static fn (int $m): array => [
                'menit' => $m,
                'label' => durasi_label($m, $l['kode']),
                'harga' => tarif_total((int) $l['tarif'], $l['kode'], $m),
            ], service_durations($l['kode'])),
        ], $tarifPerLayanan),
        'order_selesai' => cust_order_selesai((int) $t['id']),
        /* get_talent_rating_stats / get_rating_stats_bulk memakai kunci
           'average'. Dulu dibaca 'avg', jadi rating selalu tampil 0. */
        'rating'        => round((float) ($r['average'] ?? $r['avg'] ?? 0), 1),
        'jumlah_rating' => (int) ($r['count'] ?? 0),
    ]
    /* Kartu di versi App Store menonjolkan suara dan topik obrolan. Hanya
       ditambahkan di sana: rute detail menulis `$kartu + [...]`, jadi kunci
       yang sudah ada di kartu akan mengalahkan isi detailnya. */
    + (api_toko_appstore() ? [
        'hobi'         => (string) ($t['hobbies'] ?? ''),
        'contoh_suara' => cust_contoh_suara(api_db(), (int) $t['id']),
    ] : []);
}

/**
 * GET /talent  -> daftar talent dengan saringan.
 *
 * Saringan yang didukung sama persis dengan yang ada di beranda website:
 * gender, layanan, minat, hanya yang terverifikasi, dan pencarian nama atau
 * kota. Halaman dibatasi supaya aplikasi tidak menarik 860 baris sekaligus
 * lewat jaringan HP.
 */
function rute_talent_daftar(): void
{
    $pdo = api_db();

    $gender  = strtoupper(api_teks('gender'));
    $layanan = api_teks('layanan');
    $minat   = api_teks('minat');
    $cari    = api_teks('cari');
    $verif   = api_boolean('terverifikasi');
    $hanyaOnline = api_boolean('online');
    $offline = api_boolean('offline');
    $batas   = max(1, min(50, api_angka('batas', 20)));
    $lewati  = max(0, api_angka('lewati', 0));
    $umurMin = api_angka('umur_min', 0);
    $umurMaks = api_angka('umur_maks', 0);
    /* urut: kosong = rekomendasi (online, order selesai), umur_muda, umur_tua. */
    $urutan = api_teks('urut');
    if ($layanan !== '' && api_saring_layanan([$layanan]) === []) {
        api_jawab(['total' => 0, 'batas' => $batas, 'lewati' => $lewati, 'talent' => []]);
        return;
    }

    /* akun_uji = 0: akun percobaan milik pemilik tidak ikut tampil di daftar. */
    $syarat = ['is_approved = 1', 'is_active = 1', 'arsip_pada IS NULL', 'akun_uji = 0'];
    $nilai  = [];

    if (in_array($gender, ['P', 'L'], true)) { $syarat[] = 'gender = ?'; $nilai[] = $gender; }
    if ($verif)   { $syarat[] = "ktp_status = '" . KTP_TERVERIFIKASI . "'"; }
    if ($offline && !api_toko_resmi()) { $syarat[] = offline_syarat_sql(); }
    if ($minat !== '') { $syarat[] = 'minat = ?'; $nilai[] = $minat; }
    if ($umurMin >= 17) { $syarat[] = 'age >= ?'; $nilai[] = $umurMin; }
    if ($umurMaks >= 17 && $umurMaks < 99) { $syarat[] = 'age <= ?'; $nilai[] = $umurMaks; }

    /* App Store: hanya talent yang menerima layanan suara. Kolom kosong berarti
       layanan bawaan, yang sudah termasuk Voice Call dan Sleep Call. */
    if (api_toko_appstore()) {
        $syarat[] = "(services IS NULL OR services = '' OR services LIKE '%voice_call%' OR services LIKE '%sleep_call%')";
    }

    if ($layanan !== '' && service_valid($layanan)) {
        $syarat[] = '(services = ? OR services LIKE ? OR services LIKE ? OR services LIKE ?)';
        $nilai[] = $layanan;
        $nilai[] = $layanan . ',%';
        $nilai[] = '%,' . $layanan . ',%';
        $nilai[] = '%,' . $layanan;
    }

    if ($cari !== '') {
        $syarat[] = '(name LIKE ? OR city LIKE ? OR hobbies LIKE ?)';
        $pola = '%' . $cari . '%';
        $nilai[] = $pola; $nilai[] = $pola; $nilai[] = $pola;
    }

    $where = implode(' AND ', $syarat);

    /* Urutan (8 Des 2026, sama arahnya dengan beranda situs): yang sedang
       online dulu, lalu yang paling banyak menyelesaikan order, lalu yang
       terverifikasi. Talent aktif hanya ratusan, jadi diurutkan di PHP. */
    $stmt = $pdo->prepare('SELECT * FROM talents WHERE ' . $where . " ORDER BY (ktp_status = '" . KTP_TERVERIFIKASI . "') DESC, id DESC");
    $stmt->execute($nilai);
    $semua = $stmt->fetchAll();
    /* Talent yang saling terblokir dengan customer ini tidak ditampilkan. */
    $tamu = api_masuk_opsional();
    if ($tamu && $tamu['peran'] === 'customer') {
        require_once __DIR__ . '/../includes/laporan.php';
        $diblokir = array_flip(blokir_akun_talent_untuk_customer($pdo, $tamu['id']));
        if ($diblokir) {
            $semua = array_values(array_filter($semua, static fn ($t) => !isset($diblokir[(int) $t['id']])));
        }
    }
    $selesai = [];
    try {
        foreach ($pdo->query("SELECT talent_id, COUNT(*) n FROM orders WHERE status = 'completed' GROUP BY talent_id")->fetchAll(PDO::FETCH_ASSOC) as $b) {
            $selesai[(int) $b['talent_id']] = (int) $b['n'];
        }
    } catch (Throwable $e) {
        $selesai = [];
    }
    $urut = [];
    foreach ($semua as $i => $t) {
        $on = availability_is_now(availability_parse($t['availability'] ?? null));
        if ($hanyaOnline && !$on) {
            continue;
        }
        $urut[] = [$on ? 1 : 0, $selesai[(int) $t['id']] ?? 0, -$i, $t];
    }
    usort($urut, static fn ($a, $b) => [$b[0], $b[1], $b[2]] <=> [$a[0], $a[1], $a[2]]);
    if ($urutan === 'umur_muda' || $urutan === 'umur_tua') {
        /* Urut umur; yang umurnya sama tetap memakai urutan rekomendasi. */
        $posisi = array_flip(array_keys($urut));
        $arah = $urutan === 'umur_muda' ? 1 : -1;
        uksort($urut, static fn ($x, $y) => [$arah * (int) $urut[$x][3]['age'], $posisi[$x]] <=> [$arah * (int) $urut[$y][3]['age'], $posisi[$y]]);
        $urut = array_values($urut);
    }
    $total = count($urut);
    $baris = array_map(static fn ($u) => $u[3], array_slice($urut, $lewati, $batas));

    $id = array_map(static fn ($t) => (int) $t['id'], $baris);
    $rating = $id ? get_rating_stats_bulk($pdo, $id) : [];

    api_jawab([
        'total'  => $total,
        'batas'  => $batas,
        'lewati' => $lewati,
        'talent' => (static function () use ($pdo, $baris, $rating, $id) {
            /* Tarif per layanan semua talent di halaman ini, satu query. */
            $tarifPeta = tarif_peta($pdo, $id);
            return array_map(
                static fn ($t) => cust_kartu_talent($t, $rating, $tarifPeta[(int) $t['id']] ?? []),
                $baris
            );
        })(),
    ]);
}

/** GET /talent/{id} */
function rute_talent_detail(int $id): void
{
    $pdo = api_db();
    $stmt = $pdo->prepare('SELECT * FROM talents WHERE id = ? AND is_approved = 1 AND is_active = 1 AND arsip_pada IS NULL LIMIT 1');
    $stmt->execute([$id]);
    $t = $stmt->fetch();
    if (!$t) { api_galat('tidak_ketemu', 'Talent ini sudah tidak tersedia.', 404); }

    $rating = get_talent_rating_stats($pdo, $id);
    $kartu  = cust_kartu_talent($t, [$id => $rating], tarif_talent($pdo, $id));
    $tamu = api_masuk_opsional();
    if ($tamu && $tamu['peran'] === 'customer') {
        require_once __DIR__ . '/../includes/laporan.php';
        $kartu['terblokir'] = blokir_akun_ada($pdo, $tamu['id'], $id);
    }

    $ulasan = $pdo->prepare(
        'SELECT r.rating, r.comment, r.created_at, c.name
         FROM ratings r JOIN customers c ON c.id = r.customer_id
         WHERE r.talent_id = ? AND r.comment IS NOT NULL AND r.comment <> \'\'
           AND c.email NOT LIKE \'%contoh.invalid\'
         ORDER BY r.id DESC LIMIT 10'
    );
    $ulasan->execute([$id]);

    api_jawab([
        'talent' => $kartu + [
            'bio'                 => (string) $t['bio'],
            'hobi'                => (string) $t['hobbies'],
            'jadwal'              => (object) availability_parse($t['availability'] ?? null),
            'catatan_jadwal'      => (string) ($t['availability_note'] ?? ''),
            'tarif_offline'       => !api_toko_resmi() && offline_aktif($t) ? (int) $t['offline_rate_per_hour'] : 0,
            'offline_terverifikasi'=> !api_toko_resmi() && offline_aktif($t),
            /* Contoh suara yang sudah disetujui admin, atau null. */
            'contoh_suara'        => cust_contoh_suara($pdo, $id),
            /* Sampai 3 contoh suara (15 Des 2026). */
            'contoh_suara_daftar' => cust_contoh_suara_daftar($pdo, $id),
            /* Top contributor bulan ini: nama disamarkan, tanpa nominal. */
            'top_kontributor'     => cust_top_kontributor($pdo, $id),
            /* Foto tambahan (maks 5 termasuk foto utama). */
            'galeri'              => cust_galeri($pdo, $t),
        ],
        'ulasan' => array_map(static fn ($u) => [
            /* Disamarkan sama seperti ulasan di situs: nama lengkap customer
               tidak boleh terbaca oleh customer lain. */
            'nama'    => ulasan_samarkan_nama((string) $u['name']),
            'rating'  => (int) $u['rating'],
            'komentar'=> (string) $u['comment'],
            'waktu'   => api_waktu($u['created_at']),
        ], $ulasan->fetchAll()),
    ]);
}

function cust_contoh_suara(PDO $pdo, int $talentId): ?array
{
    require_once __DIR__ . '/../includes/contoh-suara.php';
    $r = cs_publik($pdo, $talentId);
    return $r ? ['id' => (int) $r['id'], 'durasi' => (int) $r['durasi']] : null;
}

function cust_contoh_suara_daftar(PDO $pdo, int $talentId): array
{
    require_once __DIR__ . '/../includes/contoh-suara.php';
    return array_map(static fn ($r) => ['id' => (int) $r['id'], 'durasi' => (int) $r['durasi']], cs_publik_daftar($pdo, $talentId));
}

function cust_top_kontributor(PDO $pdo, int $talentId): array
{
    require_once __DIR__ . '/../includes/kontributor.php';
    try {
        return kontributor_top($pdo, $talentId);
    } catch (Throwable $e) {
        error_log('[api kontributor] ' . $e->getMessage());
        return [];
    }
}

function cust_galeri(PDO $pdo, array $t): array
{
    require_once __DIR__ . '/../includes/galeri.php';
    return array_map(static fn ($p) => api_url_berkas($p), galeri_semua($pdo, $t));
}

/**
 * GET /talent/{id}/contoh-suara?id= -> berkas audio contoh suara yang disetujui.
 * Tidak butuh login (sama seperti profil). Rekaman yang belum disetujui,
 * ditolak, ditarik, atau milik profil yang tidak tampil: 404.
 */
function rute_talent_contoh_suara(int $id): void
{
    api_rem('contoh_suara', 120, 600);
    $pdo = api_db();
    require_once __DIR__ . '/../includes/contoh-suara.php';
    $tamu = api_masuk_opsional();
    if ($tamu && $tamu['peran'] === 'customer') {
        require_once __DIR__ . '/../includes/laporan.php';
        if (blokir_akun_ada($pdo, (int) $tamu['id'], $id)) {
            api_galat('tidak_ada', 'Contoh suara tidak tersedia.', 404);
        }
    }
    $r = cs_publik($pdo, $id, max(0, api_angka('id')));
    if (!$r) {
        api_galat('tidak_ada', 'Contoh suara tidak tersedia.', 404);
    }
    cs_kirim_berkas($r);
}

/** GET /talent/saringan -> pilihan saringan yang tersedia, diambil dari data nyata */
function rute_talent_saringan(): void
{
    $pdo = api_db();
    $minat = $pdo->query(
        "SELECT minat, COUNT(*) n FROM talents
         WHERE is_approved = 1 AND is_active = 1 AND arsip_pada IS NULL AND akun_uji = 0 AND minat <> ''
         GROUP BY minat ORDER BY n DESC"
    )->fetchAll();

    /* Semua layanan yang ada (14 Des 2026: daftar lama memakai kode yang
       salah, jadi hanya Chat, Mabar, dan Reminder yang muncul). Versi Play
       tidak menerima layanan yang disembunyikan. */
    $layanan = [];
    foreach (api_saring_layanan(array_keys(TC_LAYANAN)) as $k) {
        $layanan[] = ['kode' => $k, 'label' => service_label($k), 'ikon' => (string) (TC_LAYANAN[$k]['ikon'] ?? '')];
    }

    api_jawab([
        'minat'   => array_map(static fn ($m) => ['nilai' => (string) $m['minat'], 'jumlah' => (int) $m['n']], $minat),
        'layanan' => $layanan,
        'gender'  => [['nilai' => 'P', 'label' => 'Talent Perempuan'], ['nilai' => 'L', 'label' => 'Talent Laki-laki']],
    ]);
}

/** POST /customer/order */
function rute_customer_order_buat(): void
{
    api_rem('order', 20, 600);
    $sesi = api_wajib_masuk('customer');
    $pdo  = api_db();

    $talentId = api_angka('talent_id');
    $menit    = api_angka('durasi_menit');
    $jenis    = api_teks('jenis', 'online');
    $layanan  = api_teks('layanan', 'chat');

    if ($talentId <= 0 || $menit <= 0) {
        api_galat('isian_kurang', 'Pilih talent dan durasinya dulu.');
    }
    /* Akun dari Google/Facebook belum punya nomor WhatsApp. Sama dengan
       website (create-order.php): pesanan ditahan sampai nomornya diisi. */
    /* App Store melarang meminta data yang tidak wajib untuk memakai aplikasi. */
    if (!api_toko_appstore() && trim((string) ($sesi['akun']['phone'] ?? '')) === '') {
        api_galat('perlu_hp', 'Isi nomor WhatsApp kamu dulu supaya admin bisa menghubungimu soal pesanan.', 422);
    }
    if (($jenis !== 'online' && api_toko_resmi()) || !in_array($layanan, api_saring_layanan([$layanan]), true)) {
        api_galat('layanan_tutup', 'Layanan ini tidak tersedia di aplikasi. Pilih layanan lain.', 422);
    }

    /* Booking terjadwal (10 Des 2026): jadwal = 'YYYY-MM-DD HH:MM' jam server.
       Kosong berarti pesan sekarang seperti biasa. */
    $jadwal = api_teks('jadwal', '');
    $hasil = $jadwal !== ''
        ? booking_buat($pdo, $sesi['akun'], $talentId, $menit, $layanan, $jadwal)
        : create_order($pdo, (int) $sesi['akun']['id'], $talentId, $menit, $jenis, $layanan);
    if (empty($hasil['success'])) {
        api_galat('order_gagal', $hasil['errors'][0] ?? 'Order gagal dibuat.', 422, ['semua' => $hasil['errors'] ?? []]);
    }

    $order = $hasil['order'] ?? null;
    if (!$order && !empty($hasil['order_id'])) {
        $cari = $pdo->prepare('SELECT * FROM orders WHERE id = ? AND customer_id = ?');
        $cari->execute([(int) $hasil['order_id'], (int) $sesi['akun']['id']]);
        $order = $cari->fetch();
    }
    if (!$order) {
        $cari = $pdo->prepare('SELECT * FROM orders WHERE customer_id = ? ORDER BY id DESC LIMIT 1');
        $cari->execute([(int) $sesi['akun']['id']]);
        $order = $cari->fetch();
    }

    try {
        require_once __DIR__ . '/../includes/asal.php';
        asal_simpan($pdo, (int) ($order['id'] ?? 0), 'aplikasi');
    } catch (Throwable $e) {
        /* catatan asal tidak boleh menggagalkan order */
    }

    $talent = $pdo->prepare('SELECT name FROM talents WHERE id = ? LIMIT 1');
    $talent->execute([$talentId]);
    $namaTalent = (string) $talent->fetchColumn();

    /* Pembayaran masih lewat customer service, sama seperti di website.
       Aplikasi hanya menyiapkan pesannya supaya pengguna tidak perlu
       mengetik ulang nomor order dan rinciannya. */
    $pesan = order_pesan_wa($order, $namaTalent, (string) $sesi['akun']['name']);

    api_jawab([
        'order' => cust_bentuk_order($order, $namaTalent),
        'wa'    => [
            'nomor' => ORDER_WHATSAPP,
            'pesan' => $pesan,
            'tautan'=> 'https://wa.me/' . preg_replace('/\\D/', '', ORDER_WHATSAPP) . '?text=' . rawurlencode($pesan),
        ],
    ], 201);
}

/** Bentuk satu order untuk aplikasi. */
function cust_bentuk_order(array $o, string $namaTalent = ''): array
{
    return [
        'id'            => (int) $o['id'],
        'talent_id'     => (int) $o['talent_id'],
        'talent_nama'   => $namaTalent !== '' ? $namaTalent : (string) ($o['talent_name'] ?? ''),
        'durasi_menit'  => (int) $o['duration_minutes'],
        'tarif_per_jam' => (int) $o['rate_per_hour'],
        'harga_asli'    => (int) ($o['harga_asli'] ?? $o['total_price']),
        'diskon_persen' => (int) ($o['diskon_persen'] ?? 0),
        'total'         => (int) $o['total_price'],
        'status'        => (string) $o['status'],
        'status_label'  => booking_status_label($o),
        'layanan'       => (string) ($o['service_code'] ?? ''),
        'layanan_label' => order_service_label($o, false),
        'jenis'         => (string) ($o['service_type'] ?? 'online'),
        'dibuat'        => api_waktu($o['created_at'] ?? null),
        'dibayar'       => api_waktu($o['paid_at'] ?? null),
        'selesai'       => api_waktu($o['completed_at'] ?? null),
        /* null untuk order "sekarang"; berisi jam dan status untuk booking. */
        'booking'       => booking_api($o),
    ];
}

/**
 * GET /talent/{id}/slot?layanan=&durasi_menit=[&tanggal=YYYY-MM-DD]
 *
 * Tanpa tanggal: 14 hari ke depan dengan jumlah jam yang masih bisa dipesan.
 * Dengan tanggal: daftar jam mulai (HH:MM) yang masih kosong. Dihitung di
 * server dengan jam server, jadi tidak pernah menawarkan slot yang terisi.
 */
function rute_talent_slot(int $id): void
{
    $pdo = api_db();
    $layanan = strtolower(api_teks('layanan', 'chat'));
    $menit = api_angka('durasi_menit');
    if (!booking_layanan_boleh($layanan, $menit)) {
        api_galat('tidak_bisa_booking', 'Layanan atau durasi ini belum bisa dibooking untuk jam tertentu.', 422);
    }
    $st = $pdo->prepare('SELECT id, availability, services FROM talents WHERE id = ? AND is_approved = 1 AND is_active = 1 AND arsip_pada IS NULL');
    $st->execute([$id]);
    $t = $st->fetch();
    if (!$t) {
        api_galat('tidak_ada', 'Talent tidak ditemukan.', 404);
    }
    if (!in_array($layanan, api_saring_layanan(talent_services($t)), true)) {
        api_galat('layanan_tutup', 'Talent ini tidak membuka layanan itu.', 422);
    }
    $tanggal = api_teks('tanggal', '');
    $kini = time();
    if ($tanggal !== '') {
        api_jawab(['tanggal' => $tanggal, 'slot' => booking_slot_tersedia($pdo, $t, $tanggal, $menit, $kini)]);
    }
    $hari = [];
    for ($i = 0; $i <= BOOKING_MAKS_HARI; $i++) {
        $tg = date('Y-m-d', strtotime('+' . $i . ' day', $kini));
        $hari[] = ['tanggal' => $tg, 'jumlah' => count(booking_slot_tersedia($pdo, $t, $tg, $menit, $kini))];
    }
    api_jawab([
        'hari' => $hari,
        'jadwal_teks' => availability_summary(availability_parse($t['availability'] ?? null)),
        'aturan' => 'Booking minimal 2 jam dari sekarang, paling jauh 14 hari. Talent punya 1 jam untuk menerima setelah pembayaran dikonfirmasi. Kalau ditolak atau tidak dijawab, uangmu otomatis masuk ke Dompet Saldo. Booking yang sudah dibayar tidak bisa dibatalkan.',
    ]);
}

/** GET /customer/order */
function rute_customer_order_daftar(): void
{
    $sesi = api_wajib_masuk('customer');
    try {
        booking_periksa_semua(api_db(), 10);
    } catch (Throwable $e) {
        error_log('[booking] periksa: ' . $e->getMessage());
    }
    $daftar = get_customer_orders(api_db(), (int) $sesi['akun']['id']);
    api_jawab([
        'order' => array_map(static fn ($o) => cust_bentuk_order($o, (string) ($o['talent_name'] ?? '')) + [
            'sudah_dinilai' => !empty($o['rating_id']),
            'nilai'         => isset($o['rating_value']) ? (int) $o['rating_value'] : null,
            /* Foto talent di daftar Pesanan aplikasi (18 Des 2026). */
            /* Query daftar memakai talent_photo, query detail memakai talent_foto. */
            'talent_foto'   => api_url_berkas($o['talent_photo'] ?? $o['talent_foto'] ?? null),
        ], $daftar),
    ]);
}

/** POST /customer/rating */
function rute_customer_rating(): void
{
    api_rem('rating', 20, 600);
    $sesi = api_wajib_masuk('customer');

    $orderId = api_angka('order_id');
    $nilai   = api_angka('rating');
    $komen   = api_teks('komentar');

    if ($orderId <= 0 || $nilai < 1 || $nilai > 5) {
        api_galat('isian_kurang', 'Pilih order dan beri bintang 1 sampai 5.');
    }

    /* Ulasan tampil di profil publik talent, jadi kontak pribadi ikut disaring. */
    require_once __DIR__ . '/../includes/kontak.php';
    if ($komen !== '' && kontak_terlarang($komen) !== null) {
        api_galat('rating_kontak', 'Ulasan tidak boleh berisi nomor HP, email, akun media sosial, atau tautan.', 422);
    }
    $pdo = api_db();
    $hasil = submit_rating($pdo, $orderId, (int) $sesi['akun']['id'], $nilai, $komen === '' ? null : $komen);
    if (empty($hasil['success'])) {
        api_galat('rating_gagal', $hasil['errors'][0] ?? 'Penilaian gagal disimpan.', 422);
    }
    /* Kabari talent bahwa ada ulasan baru (14 Des 2026). */
    try {
        $st = $pdo->prepare('SELECT talent_id FROM orders WHERE id = ?');
        $st->execute([$orderId]);
        $talentId = (int) $st->fetchColumn();
        if ($talentId > 0) {
            require_once __DIR__ . '/../includes/push.php';
            push_kirim($pdo, 'talent', $talentId, 'Ulasan baru ' . str_repeat('★', $nilai),
                'Customer memberi ' . $nilai . ' bintang untuk sesimu. Lihat di dashboard.', ['jenis' => 'ulasan', 'order_id' => $orderId]);
        }
    } catch (Throwable $e) {
        error_log('[rating] push: ' . $e->getMessage());
    }
    api_jawab(['tersimpan' => true]);
}

/** GET /customer/level */
function rute_customer_level(): void
{
    $sesi = api_wajib_masuk('customer');
    $pdo  = api_db();
    $lv   = lvc_customer($pdo, (int) $sesi['akun']['id']);
    api_jawab([
        'level'  => $lv,
        'diskon' => lvc_diskon_untuk_order($pdo, (int) $sesi['akun']['id']),
    ]);
}

/** PATCH /customer/profil */
function rute_customer_profil_ubah(): void
{
    $sesi = api_wajib_masuk('customer');
    $nama = api_teks('nama');
    $hp   = api_teks('hp');
    if ($nama === '' || $hp === '') {
        api_galat('isian_kurang', 'Nama dan nomor HP wajib diisi.');
    }
    $hasil = update_customer_profile(api_db(), (int) $sesi['akun']['id'], $nama, $hp);
    if (empty($hasil['success'])) {
        api_galat('ubah_gagal', $hasil['errors'][0] ?? 'Profil gagal disimpan.', 422);
    }
    $stmt = api_db()->prepare('SELECT * FROM customers WHERE id = ? LIMIT 1');
    $stmt->execute([(int) $sesi['akun']['id']]);
    api_jawab(['profil' => auth_profil_customer($stmt->fetch())]);
}

/** POST /customer/kontributor {tampil: 1|0} -> tampil/sembunyi di Top Contributor */
function rute_customer_kontributor(): void
{
    $sesi = api_wajib_masuk('customer');
    require_once __DIR__ . '/../includes/kontributor.php';
    $tampil = api_teks('tampil') === '1';
    if (!kontributor_atur(api_db(), (int) $sesi['akun']['id'], $tampil)) {
        api_galat('gagal', 'Pengaturan belum bisa disimpan. Coba lagi sebentar lagi.', 500);
    }
    api_jawab(['tampil_kontributor' => $tampil]);
}

