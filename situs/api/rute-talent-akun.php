<?php
/**
 * TemanCerita - Endpoint untuk talent yang sudah masuk.
 *
 * Bagian ini yang paling banyak berubah dibanding website: di website talent
 * harus membuka browser untuk tahu ada order baru. Di aplikasi, order baru
 * sampai lewat notifikasi, dan itu alasan utama aplikasi ini dibuat.
 */

declare(strict_types=1);
if (!defined('TC_API')) { http_response_code(404); exit; }

require_once __DIR__ . '/../includes/booking.php';
require_once __DIR__ . '/../includes/orders.php';
require_once __DIR__ . '/../includes/services.php';
require_once __DIR__ . '/../includes/saldo.php';
require_once __DIR__ . '/../includes/profil.php';
require_once __DIR__ . '/../includes/level.php';
require_once __DIR__ . '/token.php';

/** Bentuk satu order dari sudut pandang talent. */
function tal_bentuk_order(array $o): array
{
    return [
        'id'            => (int) $o['id'],
        'customer_nama' => (string) ($o['customer_name'] ?? ''),
        'durasi_menit'  => (int) $o['duration_minutes'],
        'total'         => (int) $o['total_price'],
        'bagian_talent' => isset($o['talent_persen']) && $o['talent_persen'] !== null
            ? (int) round((int) $o['total_price'] * ((int) $o['talent_persen']) / 100)
            : null,
        'talent_persen' => isset($o['talent_persen']) ? (int) $o['talent_persen'] : null,
        'status'        => (string) $o['status'],
        'status_label'  => booking_status_label($o),
        'booking'       => booking_api($o),
        'layanan'       => (string) ($o['service_code'] ?? ''),
        'layanan_label' => order_service_label($o, false),
        'jenis'         => (string) ($o['service_type'] ?? 'online'),
        'dibuat'        => api_waktu($o['created_at'] ?? null),
        'dibayar'       => api_waktu($o['paid_at'] ?? null),
        'selesai'       => api_waktu($o['completed_at'] ?? null),
    ];
}

/** GET /akun/dashboard */
function rute_talent_dashboard(): void
{
    $sesi = api_wajib_masuk('talent');
    $pdo  = api_db();
    $id   = (int) $sesi['akun']['id'];

    $order = get_talent_orders($pdo, $id);

    /* Order yang sudah dibayar tapi belum pernah dilihat talent. Ini yang
       dipakai sebagai lencana angka merah di aplikasi. */
    $baru = 0;
    $dilihat = $sesi['akun']['orders_seen_at'] ?? null;
    foreach ($order as $o) {
        if (!in_array((string) $o['status'], ['pending', 'completed'], true)) { continue; }
        if ($dilihat === null || strtotime((string) $o['created_at']) > strtotime((string) $dilihat)) { $baru++; }
    }

    $rating = get_talent_rating_stats($pdo, $id);

    api_jawab([
        'profil'      => auth_profil_talent($sesi['akun']),
        'saldo'       => saldo_talent($pdo, $id),
        'level'       => level_talent($pdo, $id),
        'rating'      => ['nilai' => round((float) ($rating['average'] ?? 0), 1), 'jumlah' => (int) ($rating['count'] ?? 0)],
        'order_baru'  => $baru,
        'jumlah_order'=> count($order),
        'layanan'     => api_saring_layanan(talent_services($sesi['akun'])),
        /* Tautan profil publik untuk tombol bagikan di aplikasi. Hanya aktif
           kalau talent tampil di beranda; selain itu halaman profilnya 404. */
        'profil_publik' => [
            'aktif'   => talent_profil_publik($pdo, $id) !== null,
            'url'     => talent_url_profil($sesi['akun']),
            'bagikan' => [
                'instagram' => talent_url_profil($sesi['akun'], 'instagram'),
                'tiktok'    => talent_url_profil($sesi['akun'], 'tiktok'),
                'x'         => talent_url_profil($sesi['akun'], 'x'),
                'lainnya'   => talent_url_profil($sesi['akun'], 'app'),
            ],
            'teks'    => talent_teks_bagikan($sesi['akun'], 'app'),
        ],
        'verifikasi'  => [
            'status'        => (string) ($sesi['akun']['ktp_status'] ?? 'belum'),
            'terverifikasi' => (int) ($sesi['akun']['is_verified'] ?? 0) === 1,
            'alasan'        => (string) ($sesi['akun']['ktp_alasan'] ?? ''),
        ],
    ]);
}

/** GET /akun/order */
function rute_talent_order_daftar(): void
{
    $sesi = api_wajib_masuk('talent');
    $pdo  = api_db();
    $id   = (int) $sesi['akun']['id'];

    try {
        booking_periksa_semua($pdo, 10);
    } catch (Throwable $e) {
        error_log('[booking] periksa: ' . $e->getMessage());
    }
    $daftar = get_talent_orders($pdo, $id);

    /* Membuka daftar order sama dengan membacanya. Menandai di sini membuat
       lencana angka merah hilang sendiri tanpa tombol tambahan. */
    $pdo->prepare('UPDATE talents SET orders_seen_at = NOW() WHERE id = ?')->execute([$id]);

    api_jawab(['order' => array_map('tal_bentuk_order', booking_urut_talent($daftar))]);
}

/** Bentuk satu baris contoh suara untuk talent pemiliknya. */
function tal_bentuk_cs(?array $r): ?array
{
    if (!$r) {
        return null;
    }
    return [
        'id'      => (int) $r['id'],
        'durasi'  => (int) $r['durasi'],
        'status'  => (string) $r['status'],
        'alasan'  => $r['alasan'] ? (CONTOH_SUARA_ALASAN[$r['alasan']] ?? (string) $r['alasan']) : null,
        'catatan' => $r['catatan'] !== null ? (string) $r['catatan'] : null,
        'dikirim' => api_waktu($r['dibuat_pada'] ?? null),
        'ditinjau'=> api_waktu($r['ditinjau_pada'] ?? null),
        'bisa_diputar' => !empty($r['berkas']),
    ];
}

/** GET /akun/contoh-suara  -> status contoh suara milik talent ini */
function rute_talent_cs_status(): void
{
    $sesi = api_wajib_masuk('talent');
    require_once __DIR__ . '/../includes/contoh-suara.php';
    $m = cs_milik(api_db(), (int) $sesi['akun']['id']);
    api_jawab([
        'tampil'   => tal_bentuk_cs($m['disetujui']),
        'menunggu' => tal_bentuk_cs($m['menunggu']),
        'ditolak'  => tal_bentuk_cs($m['ditolak']),
        /* 15 Des 2026: sampai 3 rekaman (tampil + menunggu). */
        'daftar'   => array_map('tal_bentuk_cs', $m['daftar']),
        'maks'     => CONTOH_SUARA_MAKS_JUMLAH,
        'aturan'   => [
            'min_detik' => CONTOH_SUARA_MIN_DETIK,
            'maks_detik'=> CONTOH_SUARA_MAKS_DETIK,
            'larangan'  => 'Jangan sebut nomor HP/WhatsApp, akun media sosial, atau ajakan bertransaksi dan bertemu di luar TemanCerita. Rekaman ditinjau admin dulu sebelum tampil di profil.',
        ],
    ]);
}

/** POST /akun/contoh-suara (multipart: suara, durasi) -> kirim untuk ditinjau */
function rute_talent_cs_kirim(): void
{
    $sesi = api_wajib_masuk('talent');
    api_rem('cs_kirim' . (int) $sesi['akun']['id'], 10, 3600);
    require_once __DIR__ . '/../includes/contoh-suara.php';
    $h = cs_kirim(api_db(), (int) $sesi['akun']['id'], (array) ($_FILES['suara'] ?? []), (int) ($_POST['durasi'] ?? 0));
    if (!$h['ok']) {
        api_galat('cs_ditolak', (string) $h['pesan'], 422);
    }
    rute_talent_cs_status();
}

/** POST /akun/contoh-suara/tarik {id?} -> hapus satu rekaman (atau semua, tanpa id) */
function rute_talent_cs_tarik(): void
{
    $sesi = api_wajib_masuk('talent');
    require_once __DIR__ . '/../includes/contoh-suara.php';
    cs_tarik(api_db(), (int) $sesi['akun']['id'], max(0, api_angka('id')));
    rute_talent_cs_status();
}

/** GET /akun/contoh-suara/{id} -> putar rekaman milik sendiri (termasuk yang menunggu) */
function rute_talent_cs_putar(int $id): void
{
    $sesi = api_wajib_masuk('talent');
    require_once __DIR__ . '/../includes/contoh-suara.php';
    $pdo = api_db();
    cs_siap($pdo);
    $st = $pdo->prepare("SELECT * FROM contoh_suara WHERE id = ? AND talent_id = ? AND status IN ('menunggu', 'disetujui') AND berkas IS NOT NULL");
    $st->execute([$id, (int) $sesi['akun']['id']]);
    $r = $st->fetch();
    if (!$r) {
        api_galat('tidak_ada', 'Rekaman tidak ditemukan.', 404);
    }
    cs_kirim_berkas($r);
}

/** POST /akun/booking {order_id, aksi: terima|tolak, alasan?} */
function rute_talent_booking_jawab(): void
{
    $sesi = api_wajib_masuk('talent');
    $orderId = api_angka('order_id');
    $aksi = api_teks('aksi');
    if ($orderId <= 0 || !in_array($aksi, ['terima', 'tolak'], true)) {
        api_galat('isian_kurang', 'Pilih booking dan jawabannya.');
    }
    $pdo = api_db();
    $h = booking_jawab($pdo, $orderId, (int) $sesi['akun']['id'], $aksi, api_teks('alasan', ''));
    if (!$h['ok']) {
        api_galat('booking_gagal', (string) $h['error'], 409);
    }
    $st = $pdo->prepare('SELECT o.*, c.name AS customer_name FROM orders o JOIN customers c ON c.id = o.customer_id WHERE o.id = ?');
    $st->execute([$orderId]);
    api_jawab(['order' => tal_bentuk_order($st->fetch())]);
}

/** POST /akun/order/status */
function rute_talent_order_status(): void
{
    $sesi = api_wajib_masuk('talent');
    $orderId = api_angka('order_id');
    $status  = api_teks('status');

    if ($orderId <= 0 || $status === '') {
        api_galat('isian_kurang', 'Order dan status wajib diisi.');
    }

    $hasil = update_order_status(api_db(), $orderId, (int) $sesi['akun']['id'], $status);
    if (empty($hasil['success'])) {
        api_galat('status_gagal', $hasil['errors'][0] ?? 'Status order gagal diubah.', 422);
    }
    api_jawab(['tersimpan' => true, 'status' => $status]);
}

/** GET /akun/saldo */
function rute_talent_saldo(): void
{
    $sesi = api_wajib_masuk('talent');
    $pdo  = api_db();
    $id   = (int) $sesi['akun']['id'];

    api_jawab([
        'saldo'   => saldo_talent($pdo, $id),
        'metode'  => saldo_metode(),
        'riwayat' => saldo_riwayat($pdo, $id, 30),
        'rekening' => tal_bentuk_rekening($pdo, $id),
        /* Nama lama, dipertahankan untuk aplikasi versi sebelumnya. */
        'tersimpan' => tal_bentuk_rekening($pdo, $id),
    ]);
}

/** Rekening pencairan dari sudut pandang aplikasi. Kosong berarti belum disimpan. */
function tal_bentuk_rekening(PDO $pdo, int $id): array
{
    $r = rekening_talent($pdo, $id);

    return [
        'terkunci'     => $r !== null,
        'metode'       => $r['metode'] ?? '',
        'nomor'        => $r['nomor'] ?? '',
        'atas_nama'    => $r['atas_nama'] ?? '',
        'dikunci_pada' => $r !== null ? api_waktu($r['dikunci_pada']) : null,
    ];
}

/** POST /akun/rekening  -> simpan rekening sekali, lalu terkunci */
function rute_talent_rekening_simpan(): void
{
    api_rem('simpan_rekening', 20, 900);
    $sesi = api_wajib_masuk('talent');
    $pdo  = api_db();
    $id   = (int) $sesi['akun']['id'];

    $hasil = rekening_simpan($pdo, $id, api_teks('metode'), api_teks('nomor'), api_teks('atas_nama'), api_boolean('setuju'));
    if (!$hasil['ok']) {
        api_galat('rekening_gagal', (string) $hasil['error'], 422);
    }
    api_jawab(['rekening' => tal_bentuk_rekening($pdo, $id)]);
}

/** POST /akun/saldo/tarik */
function rute_talent_saldo_tarik(): void
{
    api_rem('tarik_saldo', 10, 900);
    $sesi = api_wajib_masuk('talent');

    /* Tujuan transfer tidak diambil dari isian: selalu rekening yang terkunci.
       Kalau aplikasi versi lama masih mengirim metode/nomor, isian itu diabaikan. */
    $jumlah = api_angka('jumlah');
    if ($jumlah <= 0) {
        api_galat('isian_kurang', 'Isi jumlah yang mau ditarik.');
    }

    $hasil = saldo_ajukan(api_db(), $sesi['akun'], $jumlah);
    if (!$hasil['ok']) {
        api_galat('tarik_gagal', (string) $hasil['error'], 422);
    }
    api_jawab(['diajukan' => true, 'id' => (int) $hasil['id']]);
}

/** POST /akun/saldo/batal */
function rute_talent_saldo_batal(): void
{
    $sesi = api_wajib_masuk('talent');
    $id = api_angka('id');
    if ($id <= 0) { api_galat('isian_kurang', 'Pilih pengajuan yang mau dibatalkan.'); }
    $ok = saldo_batalkan(api_db(), (int) $sesi['akun']['id'], $id);
    if (!$ok) { api_galat('batal_gagal', 'Pengajuan itu sudah diproses, tidak bisa dibatalkan.', 422); }
    api_jawab(['dibatalkan' => true]);
}

/** POST /akun/status  -> online atau libur */
function rute_talent_status_aktif(): void
{
    $sesi = api_wajib_masuk('talent');
    $aktif = api_boolean('aktif');
    /* Lewat pintu yang sama dengan dashboard web, supaya talent yang
       ditangguhkan (nyawa habis) tidak bisa online lewat aplikasi. */
    require_once __DIR__ . '/../includes/online.php';
    $hasil = online_setel(api_db(), $sesi['akun'], $aktif ? 'online' : 'offline');
    if (!$hasil['ok']) { api_galat('status_ditolak', $hasil['pesan'], 422); }
    api_jawab(['aktif' => $aktif]);
}

/** POST /akun/layanan */
function rute_talent_layanan(): void
{
    $sesi = api_wajib_masuk('talent');
    $kode = api_gabung_layanan_tersembunyi((array) (api_masukan()['layanan'] ?? []), talent_services($sesi['akun']));
    $hasil = update_talent_services(api_db(), (int) $sesi['akun']['id'], $kode);
    if (empty($hasil['success'])) {
        api_galat('layanan_gagal', $hasil['errors'][0] ?? 'Pilihan layanan gagal disimpan.', 422);
    }
    api_jawab(['layanan' => api_saring_layanan(services_normalize($kode))]);
}

/** PATCH /akun/profil */
function rute_talent_profil_ubah(): void
{
    $sesi = api_wajib_masuk('talent');
    $pdo  = api_db();

    $bio    = api_teks('bio');
    $hobi   = api_teks('hobi');
    $kota   = api_teks('kota');
    $catatan= api_teks('catatan_jadwal');

    if (mb_strlen($bio) > 1000)   { api_galat('terlalu_panjang', 'Bio maksimal 1000 karakter.'); }
    if (mb_strlen($hobi) > 500)   { api_galat('terlalu_panjang', 'Hobi maksimal 500 karakter.'); }
    if (mb_strlen($catatan) > 200){ api_galat('terlalu_panjang', 'Catatan jadwal maksimal 200 karakter.'); }

    $set = [];
    $nilai = [];
    if ($bio !== '')    { $set[] = 'bio = ?';               $nilai[] = $bio; }
    if ($hobi !== '')   { $set[] = 'hobbies = ?';           $nilai[] = $hobi; }
    if ($kota !== '')   { $set[] = 'city = ?';              $nilai[] = $kota; }
    if ($catatan !== ''){ $set[] = 'availability_note = ?'; $nilai[] = $catatan; }

    if (!$set) { api_galat('isian_kurang', 'Tidak ada yang diubah.'); }

    $set[] = 'updated_at = NOW()';
    $nilai[] = (int) $sesi['akun']['id'];
    $pdo->prepare('UPDATE talents SET ' . implode(', ', $set) . ' WHERE id = ?')->execute($nilai);

    $stmt = $pdo->prepare('SELECT * FROM talents WHERE id = ? LIMIT 1');
    $stmt->execute([(int) $sesi['akun']['id']]);
    api_jawab(['profil' => auth_profil_talent($stmt->fetch())]);
}

/** GET /notif  -> daftar notifikasi dalam aplikasi */
function rute_notif_daftar(): void
{
    $sesi = api_wajib_masuk();
    $stmt = api_db()->prepare(
        'SELECT * FROM app_notif WHERE peran = ? AND user_id = ? ORDER BY id DESC LIMIT 50'
    );
    $stmt->execute([$sesi['peran'], (int) $sesi['akun']['id']]);
    $baris = $stmt->fetchAll();

    api_jawab([
        'belum_dibaca' => count(array_filter($baris, static fn ($n) => $n['dibaca_pada'] === null)),
        'notif' => array_map(static fn ($n) => [
            'id'     => (int) $n['id'],
            'jenis'  => (string) $n['jenis'],
            'judul'  => (string) $n['judul'],
            'isi'    => (string) $n['isi'],
            'tautan' => $n['tautan'] !== null ? (string) $n['tautan'] : null,
            'dibaca' => $n['dibaca_pada'] !== null,
            'waktu'  => api_waktu($n['created_at']),
        ], $baris),
    ]);
}

/** POST /notif/dibaca */
function rute_notif_dibaca(): void
{
    $sesi = api_wajib_masuk();
    $id = api_angka('id');
    $pdo = api_db();
    if ($id > 0) {
        $pdo->prepare('UPDATE app_notif SET dibaca_pada = NOW() WHERE id = ? AND peran = ? AND user_id = ? AND dibaca_pada IS NULL')
            ->execute([$id, $sesi['peran'], (int) $sesi['akun']['id']]);
    } else {
        $pdo->prepare('UPDATE app_notif SET dibaca_pada = NOW() WHERE peran = ? AND user_id = ? AND dibaca_pada IS NULL')
            ->execute([$sesi['peran'], (int) $sesi['akun']['id']]);
    }
    api_jawab(['dibaca' => true]);
}

/* ── Galeri foto (15 Des 2026, maks 5 termasuk foto utama) ─────────── */

function tal_ambil_talent(int $id): array
{
    $st = api_db()->prepare('SELECT * FROM talents WHERE id = ?');
    $st->execute([$id]);
    return (array) $st->fetch(PDO::FETCH_ASSOC);
}

/** GET /akun/foto */
function rute_talent_foto_daftar(): void
{
    $sesi = api_wajib_masuk('talent');
    require_once __DIR__ . '/../includes/galeri.php';
    $pdo = api_db();
    $t = tal_ambil_talent((int) $sesi['akun']['id']);
    api_jawab([
        'utama'    => api_url_berkas($t['photo_path'] ?? null),
        'tambahan' => array_map(static fn ($f) => ['id' => $f['id'], 'url' => api_url_berkas($f['jalur'])], galeri_tambahan($pdo, (int) $t['id'])),
        'maks'     => GALERI_MAKS,
        'sisa'     => galeri_sisa($pdo, $t),
    ]);
}

/** POST /akun/foto (multipart: foto) */
function rute_talent_foto_tambah(): void
{
    $sesi = api_wajib_masuk('talent');
    api_rem('foto_tambah' . (int) $sesi['akun']['id'], 20, 3600);
    require_once __DIR__ . '/../includes/galeri.php';
    $h = galeri_tambah(api_db(), tal_ambil_talent((int) $sesi['akun']['id']), 'foto');
    if (!$h['ok']) {
        api_galat('foto_ditolak', (string) $h['error'], 422);
    }
    rute_talent_foto_daftar();
}

/** POST /akun/foto/{id}/hapus | /akun/foto/{id}/utama */
function rute_talent_foto_aksi(int $fotoId, string $aksi): void
{
    $sesi = api_wajib_masuk('talent');
    require_once __DIR__ . '/../includes/galeri.php';
    $pdo = api_db();
    $t = tal_ambil_talent((int) $sesi['akun']['id']);
    $ok = $aksi === 'hapus' ? galeri_hapus($pdo, (int) $t['id'], $fotoId) : galeri_jadikan_utama($pdo, $t, $fotoId);
    if (!$ok) {
        api_galat('tidak_ada', 'Foto tidak ditemukan.', 404);
    }
    rute_talent_foto_daftar();
}

