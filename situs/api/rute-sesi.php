<?php
/**
 * TemanCerita API - Chat dan panggilan di dalam aplikasi (Tahap B & C).
 *
 * Semua aturan sesi ada di includes/sesi.php. Berkas ini hanya menerjemahkan
 * permintaan HTTP ke fungsi-fungsi itu dan membentuk jawabannya, dan selalu
 * memeriksa dulu bahwa order yang diminta memang milik akun yang bertanya.
 */

declare(strict_types=1);

if (!defined('TC_API')) { http_response_code(404); exit; }

require_once __DIR__ . '/../includes/sesi.php';

function api_sesi_db(): PDO
{
    $pdo = api_db();
    if (!sesi_siap($pdo)) {
        api_galat('sesi_belum_siap', 'Fitur chat sedang disiapkan. Coba lagi sebentar.', 503);
    }
    return $pdo;
}

/** Order milik akun yang masuk, beserta perannya di order itu. */
function api_sesi_order(array $masuk, int $orderId): array
{
    $o = sesi_order(api_sesi_db(), $orderId);
    $peran = $o ? sesi_peran_di($o, (string) $masuk['peran'], (int) $masuk['akun']['id']) : null;
    if (!$o || $peran === null) {
        api_galat('order_tidak_ada', 'Percakapan tidak ditemukan.', 404);
    }
    return [$o, $peran];
}

function api_sesi_label(array $o): string
{
    require_once __DIR__ . '/../includes/orders.php';
    try {
        return order_service_label($o, false);
    } catch (Throwable $e) {
        return (string) ($o['service_code'] ?? 'Sesi');
    }
}

function api_sesi_bentuk_panggilan(?array $p, string $peran): ?array
{
    if (!$p) {
        return null;
    }
    return [
        'id'        => (int) $p['id'],
        'jenis'     => (string) $p['jenis'],
        'status'    => (string) $p['status'],
        'dari_saya' => $p['pemanggil'] === $peran,
        'dibuat'    => api_waktu($p['dibuat_pada']),
        'diangkat'  => api_waktu($p['diangkat_pada'] ?? null),
    ];
}

/** Rincian booking terjadwal untuk layar chat, atau null untuk order biasa. */
function api_sesi_booking(array $o): ?array
{
    if (empty($o['jadwal_mulai'])) {
        return null;
    }
    require_once __DIR__ . '/../includes/booking.php';
    return booking_api($o);
}

function api_sesi_bentuk_sesi(array $o, array $s): array
{
    $sisa = null;
    if (!empty($s['berakhir_pada']) && empty($s['ditutup_pada'])) {
        $sisa = max(0, strtotime((string) $s['berakhir_pada']) - time());
    }
    return [
        'mulai'        => api_waktu($s['mulai_pada'] ?? null),
        'berakhir'     => api_waktu($s['berakhir_pada'] ?? null),
        'sisa_detik'   => $sisa,
        'durasi_menit' => (int) $o['duration_minutes'],
        'terbuka'      => sesi_terbuka($o, $s),
        'belum_mulai'  => empty($s['mulai_pada']),
        'alasan_tutup' => $s['alasan_tutup'] ?? null,
        /* Booking terjadwal: kenapa ruangnya belum bisa dipakai, dan jamnya. */
        'pesan_tertutup' => sesi_terbuka($o, $s) ? null : sesi_pesan_tertutup($o),
        'booking'      => api_sesi_booking($o),
    ];
}

/** GET /sesi  -> daftar percakapan akun ini */
function rute_sesi_daftar(): void
{
    $masuk = api_wajib_masuk();
    $pdo = api_sesi_db();
    $peran = (string) $masuk['peran'];
    $kolom = $peran === 'talent' ? 'o.talent_id' : 'o.customer_id';
    $lawan = $peran === 'talent' ? 'customer' : 'talent';

    $st = $pdo->prepare(
        "SELECT o.id, o.status, o.service_code, o.service_type, o.duration_minutes, o.created_at, o.paid_at,
                o.customer_id, o.talent_id,
                t.name AS talent_name, t.photo_path AS talent_foto, c.name AS customer_name,
                s.mulai_pada, s.berakhir_pada, s.ditutup_pada, s.alasan_tutup,
                (SELECT MAX(id) FROM chat_pesan WHERE order_id = o.id) AS pesan_terakhir_id,
                (SELECT COUNT(*) FROM chat_pesan WHERE order_id = o.id AND pengirim = ? AND dibaca_pada IS NULL) AS belum_dibaca
           FROM orders o
           JOIN talents t ON t.id = o.talent_id
           JOIN customers c ON c.id = o.customer_id
      LEFT JOIN sesi_order s ON s.order_id = o.id
          WHERE $kolom = ?
            AND (o.status = 'pending' OR (o.status = 'completed' AND COALESCE(o.completed_at, o.created_at) > ?))
            AND COALESCE(o.service_type, 'online') <> 'offline'
          ORDER BY (o.status = 'pending') DESC, COALESCE(pesan_terakhir_id, 0) DESC, o.id DESC
          LIMIT 60"
    );
    $st->execute([$lawan, (int) $masuk['akun']['id'], date('Y-m-d H:i:s', time() - 14 * 86400)]);

    $ambilPesan = $pdo->prepare('SELECT pengirim, teks, created_at FROM chat_pesan WHERE id = ?');
    $hasil = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $akhir = null;
        if ($r['pesan_terakhir_id']) {
            $ambilPesan->execute([(int) $r['pesan_terakhir_id']]);
            $p = $ambilPesan->fetch(PDO::FETCH_ASSOC);
            if ($p) {
                $akhir = [
                    'dari'  => $p['pengirim'] === 'sistem' ? 'sistem' : ($p['pengirim'] === $peran ? 'saya' : 'lawan'),
                    'teks'  => mb_strimwidth((string) $p['teks'], 0, 90, '…'),
                    'waktu' => api_waktu($p['created_at']),
                ];
            }
        }
        $terbuka = $r['status'] === 'pending' && empty($r['ditutup_pada']);
        $hasil[] = [
            'order_id'     => (int) $r['id'],
            'layanan'      => (string) $r['service_code'],
            'layanan_label'=> api_sesi_label($r),
            'lawan'        => [
                'nama' => $peran === 'talent' ? (string) $r['customer_name'] : (string) $r['talent_name'],
                'foto' => $peran === 'talent' ? null : api_url_berkas($r['talent_foto'] ?? null),
                /* Customer bisa membuka profil talent dari chat (18 Des 2026). */
                'talent_id' => $peran === 'talent' ? null : (int) $r['talent_id'],
            ],
            'terbuka'      => $terbuka,
            'berjalan'     => $terbuka && !empty($r['mulai_pada']),
            'sisa_detik'   => ($terbuka && !empty($r['berakhir_pada'])) ? max(0, strtotime((string) $r['berakhir_pada']) - time()) : null,
            'belum_dibaca' => (int) $r['belum_dibaca'],
            'pesan_akhir'  => $akhir,
            'waktu'        => $akhir['waktu'] ?? api_waktu($r['paid_at'] ?: $r['created_at']),
        ];
    }
    api_jawab(['percakapan' => $hasil]);
}

/**
 * GET /sesi/hitung -> angka kecil untuk tab aplikasi (18 Des 2026).
 *
 *  chat    : pesan dari lawan yang belum dibaca, di percakapan yang sama
 *            dengan daftar Chat (order aktif, atau selesai 14 hari terakhir).
 *  pesanan : customer = order menunggu bayar + order aktif;
 *            talent   = order aktif, termasuk booking yang menunggu jawaban.
 *  booking : talent saja, booking yang menunggu jawaban (perlu diterima/ditolak).
 */
function rute_sesi_hitung(): void
{
    $masuk = api_wajib_masuk();
    $pdo = api_sesi_db();
    $peran = (string) $masuk['peran'];
    $id = (int) $masuk['akun']['id'];
    $kolom = $peran === 'talent' ? 'o.talent_id' : 'o.customer_id';
    $lawan = $peran === 'talent' ? 'customer' : 'talent';

    $st = $pdo->prepare(
        "SELECT COUNT(*) FROM chat_pesan p
           JOIN orders o ON o.id = p.order_id
          WHERE $kolom = ? AND p.pengirim = ? AND p.dibaca_pada IS NULL
            AND (o.status = 'pending' OR (o.status = 'completed' AND COALESCE(o.completed_at, o.created_at) > ?))
            AND COALESCE(o.service_type, 'online') <> 'offline'"
    );
    $st->execute([$id, $lawan, date('Y-m-d H:i:s', time() - 14 * 86400)]);
    $chat = (int) $st->fetchColumn();

    $status = $peran === 'talent' ? "('pending')" : "('pending', 'awaiting_payment')";
    $st = $pdo->prepare("SELECT COUNT(*) FROM orders o WHERE $kolom = ? AND o.status IN $status");
    $st->execute([$id]);
    $pesanan = (int) $st->fetchColumn();

    $booking = 0;
    if ($peran === 'talent') {
        try {
            $st = $pdo->prepare("SELECT COUNT(*) FROM orders o WHERE o.talent_id = ? AND o.status = 'pending' AND o.booking_status = 'menunggu'");
            $st->execute([$id]);
            $booking = (int) $st->fetchColumn();
        } catch (Throwable $e) {
            $booking = 0; // kolom booking belum ada di database lama
        }
    }

    api_jawab(['chat' => $chat, 'pesanan' => $pesanan, 'booking' => $booking]);
}

/** GET /sesi/masuk  -> panggilan yang sedang berdering untuk akun ini */
function rute_sesi_masuk(): void
{
    $masuk = api_wajib_masuk();
    $pdo = api_sesi_db();
    $peran = (string) $masuk['peran'];
    $kolom = $peran === 'talent' ? 'o.talent_id' : 'o.customer_id';
    $st = $pdo->prepare(
        "SELECT p.*, o.id AS oid FROM panggilan p JOIN orders o ON o.id = p.order_id
          WHERE $kolom = ? AND p.status = 'berdering' AND p.pemanggil <> ? AND p.dibuat_pada > ?
          ORDER BY p.id DESC LIMIT 1"
    );
    $st->execute([(int) $masuk['akun']['id'], $peran, date('Y-m-d H:i:s', time() - SESI_DERING_DETIK)]);
    $p = $st->fetch(PDO::FETCH_ASSOC);
    if (!$p) {
        api_jawab(['panggilan' => null]);
    }
    $o = sesi_order($pdo, (int) $p['oid']);
    api_jawab(['panggilan' => api_sesi_bentuk_panggilan($p, $peran) + [
        'order_id' => (int) $p['oid'],
        'lawan'    => [
            'nama' => $peran === 'talent' ? (string) $o['customer_name'] : (string) $o['talent_name'],
            'foto' => $peran === 'talent' ? null : api_url_berkas($o['talent_foto'] ?? null),
        ],
    ]]);
}

/** GET /sesi/{id}?sejak=N  -> keadaan sesi dan pesan baru */
function rute_sesi_detail(int $orderId): void
{
    $masuk = api_wajib_masuk();
    [$o, $peran] = api_sesi_order($masuk, $orderId);
    $pdo = api_sesi_db();
    $s = sesi_periksa($pdo, $o);
    $o = sesi_order($pdo, $orderId) ?? $o;   // status bisa berubah kalau sesi baru ditutup
    $lawan = $peran === 'talent' ? 'customer' : 'talent';

    $pdo->prepare('UPDATE chat_pesan SET dibaca_pada = ? WHERE order_id = ? AND pengirim = ? AND dibaca_pada IS NULL')
        ->execute([sesi_kini(), $orderId, $lawan]);

    $sejak = max(0, api_angka('sejak'));
    $st = $pdo->prepare('SELECT id, pengirim, jenis, teks, durasi, created_at FROM chat_pesan WHERE order_id = ? AND id > ? ORDER BY id ASC LIMIT 300');
    $st->execute([$orderId, $sejak]);
    $pesan = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $p) {
        $pesan[] = [
            'id'    => (int) $p['id'],
            'dari'  => $p['pengirim'] === 'sistem' ? 'sistem' : ($p['pengirim'] === $peran ? 'saya' : 'lawan'),
            'jenis' => (string) ($p['jenis'] ?? 'teks'),
            'teks'  => (string) $p['teks'],
            'durasi'=> $p['durasi'] !== null ? (int) $p['durasi'] : null,
            'waktu' => api_waktu($p['created_at']),
        ];
    }

    $dibacaLawan = $pdo->prepare('SELECT COALESCE(MAX(id), 0) FROM chat_pesan WHERE order_id = ? AND pengirim = ? AND dibaca_pada IS NOT NULL');
    $dibacaLawan->execute([$orderId, $peran]);

    /* Banner lambat membalas: talent melihat peringatan, customer melihat
       bahwa admin sudah dikabari. */
    $lambat = null;
    if (sesi_terbuka($o, $s) && (int) $s['lambat_level'] > 0) {
        $tunggu = sesi_pesan_menunggu($pdo, $orderId);
        if ($tunggu && (int) $tunggu['id'] === (int) $s['lambat_pesan_id']) {
            $lambat = [
                'level' => (int) $s['lambat_level'],
                'menit' => (int) floor((time() - strtotime((string) $tunggu['created_at'])) / 60),
            ];
        }
    }

    $jenis = sesi_jenis_panggilan($o);
    $terbuka = sesi_terbuka($o, $s);
    $agora = $jenis && sesi_agora_siap($pdo);
    api_jawab([
        'order'  => [
            'id'            => $orderId,
            'status'        => (string) $o['status'],
            'layanan'       => (string) $o['service_code'],
            'layanan_label' => api_sesi_label($o),
        ],
        'peran'  => $peran,
        'lawan'  => [
            'nama' => $peran === 'talent' ? (string) $o['customer_name'] : (string) $o['talent_name'],
            'foto' => $peran === 'talent' ? null : api_url_berkas($o['talent_foto'] ?? null),
            'talent_id' => $peran === 'talent' ? null : (int) $o['talent_id'],
        ],
        'sesi'   => api_sesi_bentuk_sesi($o, $s),
        /* Refund "tidak cocok" di 5 menit pertama (15 Des 2026), customer saja. */
        'tidak_cocok' => $peran === 'customer' ? api_sesi_tidak_cocok($pdo, $o, $s, $masuk) : null,
        'bisa'   => [
            /* 'chat' dipertahankan untuk aplikasi versi lama. */
            'chat'  => $terbuka,
            'teks'  => $terbuka && sesi_boleh_teks($o),
            'vn'    => $terbuka && sesi_boleh_vn($o),
            'gambar'=> $terbuka && sesi_boleh_gambar($o),
            /* Layanan telepon yang kuncinya belum diisi admin. */
            'telepon_belum_aktif' => $terbuka && $jenis !== [] && !$agora,
            'suara' => $terbuka && $agora && in_array('suara', $jenis, true),
            'video' => $terbuka && $agora && in_array('video', $jenis, true),
        ],
        'lambat' => $lambat,
        'lawan_mengetik' => sesi_terbuka($o, $s) && sesi_lawan_mengetik($s, $peran),
        'terblokir' => sesi_terblokir($pdo, $o),
        'pesan'  => $pesan,
        'dibaca_lawan_sampai' => (int) $dibacaLawan->fetchColumn(),
        'panggilan' => api_sesi_bentuk_panggilan(sesi_panggilan_aktif($pdo, $orderId), $peran),
        'tambahan' => api_sesi_tambahan($pdo, $o, $s, $peran),
    ]);
}

/** Tip dan perpanjang sesi (12 Des 2026) untuk layar sesi dan detail order. */
function api_sesi_tambahan(PDO $pdo, array $o, array $s, string $peran): ?array
{
    if (!is_file(__DIR__ . '/../includes/tambahan.php')) {
        return null;
    }
    require_once __DIR__ . '/../includes/tambahan.php';
    try {
        if (!tambahan_siap($pdo)) {
            return null;
        }
        $orderId = (int) $o['id'];
        $hasil = [
            'menit'     => tambahan_menit($pdo, $orderId),
            'tip_total' => tambahan_tip_total($pdo, $orderId),
        ];
        if ($peran !== 'customer') {
            return $hasil;
        }
        $p = tambahan_cek_perpanjang($pdo, $o, $s);
        $t = tambahan_cek_tip($o);
        $hasil['saldo'] = dompet_ringkas($pdo, (int) $o['customer_id'])['tersedia'];
        $hasil['perpanjang'] = [
            'boleh'   => $p['boleh'],
            'alasan'  => $p['alasan'],
            'pilihan' => array_map(static fn ($x) => ['menit' => $x[0], 'harga' => $x[1]], $p['pilihan']),
        ];
        $hasil['tip'] = [
            'boleh'   => $t['boleh'],
            'alasan'  => $t['alasan'],
            'pilihan' => TAMBAHAN_TIP_PILIHAN,
            'min'     => TAMBAHAN_TIP_MIN,
            'maks'    => TAMBAHAN_TIP_MAKS,
        ];
        return $hasil;
    } catch (Throwable $e) {
        error_log('[api tambahan] ' . $e->getMessage());
        return null;
    }
}

/** POST /sesi/{id}/perpanjang {menit} */
function rute_sesi_perpanjang(int $orderId): void
{
    $masuk = api_wajib_masuk('customer');
    [$o, $peran] = api_sesi_order($masuk, $orderId);
    if ($peran !== 'customer') {
        api_galat('bukan_customer', 'Hanya customer yang bisa memperpanjang sesi.', 403);
    }
    api_rem('perpanjang' . (int) $masuk['akun']['id'], 10, 600);
    require_once __DIR__ . '/../includes/tambahan.php';
    $h = tambahan_perpanjang(api_sesi_db(), (int) $masuk['akun']['id'], $orderId, api_angka('menit'));
    if (empty($h['ok'])) {
        api_galat('perpanjang_gagal', (string) $h['error'], 422);
    }
    api_jawab(['ok' => true, 'menit' => (int) $h['menit'], 'jumlah' => (int) $h['jumlah'], 'berakhir' => api_waktu($h['berakhir'])]);
}

/** POST /sesi/{id}/tip {jumlah, pesan?} */
function rute_sesi_tip(int $orderId): void
{
    $masuk = api_wajib_masuk('customer');
    [$o, $peran] = api_sesi_order($masuk, $orderId);
    if ($peran !== 'customer') {
        api_galat('bukan_customer', 'Hanya customer yang bisa memberi tip.', 403);
    }
    api_rem('tip' . (int) $masuk['akun']['id'], 10, 600);
    require_once __DIR__ . '/../includes/tambahan.php';
    $h = tambahan_tip(api_sesi_db(), (int) $masuk['akun']['id'], $orderId, api_angka('jumlah'), api_teks('pesan'));
    if (empty($h['ok'])) {
        api_galat('tip_gagal', (string) $h['error'], 422);
    }
    api_jawab(['ok' => true, 'jumlah' => (int) $h['jumlah']]);
}

/** POST /sesi/{id}/pesan {teks} */
function rute_sesi_kirim(int $orderId): void
{
    $masuk = api_wajib_masuk();
    [$o, $peran] = api_sesi_order($masuk, $orderId);
    api_rem('chat_' . $peran . (int) $masuk['akun']['id'], 40, 60);
    $h = sesi_kirim_pesan(api_sesi_db(), $o, $peran, api_teks('teks'));
    if (!$h['ok']) {
        api_galat('pesan_ditolak', (string) $h['pesan'], 422);
    }
    api_jawab(['id' => (int) $h['id']]);
}

function api_sesi_jawab_panggilan(array $o, string $peran, array $h, bool $denganToken): void
{
    if (!$h['ok']) {
        api_galat('panggilan_ditolak', (string) $h['pesan'], 422);
    }
    $pdo = api_sesi_db();
    $p = $h['panggilan'];
    $data = ['panggilan' => api_sesi_bentuk_panggilan($p, $peran)];
    if ($denganToken && in_array($p['status'], ['berdering', 'aktif'], true)) {
        $data['agora'] = sesi_agora_token($pdo, $o, sesi_baris($pdo, (int) $o['id']), $peran);
    }
    api_jawab($data);
}

/** POST /sesi/{id}/panggil {jenis: suara|video} */
function rute_sesi_panggil(int $orderId): void
{
    $masuk = api_wajib_masuk();
    [$o, $peran] = api_sesi_order($masuk, $orderId);
    api_rem('panggil_' . $peran . (int) $masuk['akun']['id'], 12, 300);
    $jenis = api_teks('jenis') === 'video' ? 'video' : 'suara';
    api_sesi_jawab_panggilan($o, $peran, sesi_panggil(api_sesi_db(), $o, $peran, $jenis), true);
}

/** POST /sesi/{id}/panggilan/{pid}/{terima|tolak|akhiri} */
function rute_sesi_panggilan_aksi(int $orderId, int $panggilanId, string $aksi): void
{
    $masuk = api_wajib_masuk();
    [$o, $peran] = api_sesi_order($masuk, $orderId);
    $h = sesi_panggilan_aksi(api_sesi_db(), $o, $peran, $panggilanId, $aksi);
    api_sesi_jawab_panggilan($o, $peran, $h, $aksi === 'terima');
}

/** GET /sesi/{id}/token  -> token Agora baru untuk panggilan yang sedang aktif */
function rute_sesi_token(int $orderId): void
{
    $masuk = api_wajib_masuk();
    [$o, $peran] = api_sesi_order($masuk, $orderId);
    $pdo = api_sesi_db();
    $s = sesi_periksa($pdo, $o);
    $p = sesi_panggilan_aktif($pdo, $orderId);
    if (!sesi_terbuka($o, $s) || !$p) {
        api_galat('tidak_ada_panggilan', 'Tidak ada panggilan yang sedang berjalan.', 409);
    }
    api_jawab(['agora' => sesi_agora_token($pdo, $o, $s, $peran), 'panggilan' => api_sesi_bentuk_panggilan($p, $peran)]);
}

/** POST /sesi/{id}/suara  (multipart: suara, durasi) */
function rute_sesi_kirim_suara(int $orderId): void
{
    $masuk = api_wajib_masuk();
    [$o, $peran] = api_sesi_order($masuk, $orderId);
    api_rem('suara_' . $peran . (int) $masuk['akun']['id'], 20, 300);
    $h = sesi_kirim_suara(api_sesi_db(), $o, $peran, (array) ($_FILES['suara'] ?? []), (int) ($_POST['durasi'] ?? 0));
    if (!$h['ok']) {
        api_galat('suara_ditolak', (string) $h['pesan'], 422);
    }
    api_jawab(['id' => (int) $h['id']]);
}

/** POST /sesi/{id}/gambar  (multipart: gambar) */
function rute_sesi_kirim_gambar(int $orderId): void
{
    $masuk = api_wajib_masuk();
    [$o, $peran] = api_sesi_order($masuk, $orderId);
    api_rem('gambar_' . $peran . (int) $masuk['akun']['id'], 20, 300);
    $h = sesi_kirim_gambar(api_sesi_db(), $o, $peran, (array) ($_FILES['gambar'] ?? []));
    if (!$h['ok']) {
        api_galat('gambar_ditolak', (string) $h['pesan'], 422);
    }
    api_jawab(['id' => (int) $h['id']]);
}

/** GET /sesi/{id}/gambar/{pesanId}  -> JPEG, hanya untuk kedua pihak order */
function rute_sesi_ambil_gambar(int $orderId, int $pesanId): void
{
    $masuk = api_wajib_masuk();
    api_sesi_order($masuk, $orderId);
    $st = api_sesi_db()->prepare("SELECT berkas FROM chat_pesan WHERE id = ? AND order_id = ? AND jenis = 'gambar' LIMIT 1");
    $st->execute([$pesanId, $orderId]);
    $nama = (string) $st->fetchColumn();
    $jalur = sesi_folder_gambar() . '/' . basename($nama);
    if ($nama === '' || !is_file($jalur)) {
        api_galat('gambar_hilang', 'Gambar tidak ditemukan.', 404);
    }
    header_remove('Content-Type');
    header('Content-Type: image/jpeg');
    header('Content-Length: ' . filesize($jalur));
    header('Cache-Control: private, max-age=604800');
    header('X-Content-Type-Options: nosniff');
    readfile($jalur);
    exit;
}

/** GET /sesi/{id}/suara/{pesanId}  -> berkas audio, hanya untuk kedua pihak order */
function rute_sesi_ambil_suara(int $orderId, int $pesanId): void
{
    $masuk = api_wajib_masuk();
    api_sesi_order($masuk, $orderId);
    $st = api_sesi_db()->prepare("SELECT berkas FROM chat_pesan WHERE id = ? AND order_id = ? AND jenis = 'suara' LIMIT 1");
    $st->execute([$pesanId, $orderId]);
    $nama = (string) $st->fetchColumn();
    $jalur = sesi_folder_suara() . '/' . basename($nama);
    if ($nama === '' || !is_file($jalur)) {
        api_galat('suara_hilang', 'Pesan suara tidak ditemukan.', 404);
    }
    header_remove('Content-Type');
    header('Content-Type: audio/mp4');
    header('Content-Length: ' . filesize($jalur));
    header('Cache-Control: private, max-age=86400');
    readfile($jalur);
    exit;
}

/** POST /sesi/{id}/mengetik */
function rute_sesi_mengetik(int $orderId): void
{
    $masuk = api_wajib_masuk();
    [$o, $peran] = api_sesi_order($masuk, $orderId);
    sesi_mengetik(api_sesi_db(), $o, $peran);
    api_jawab(['ok' => true]);
}

/** POST /sesi/{id}/akhiri  -> akhiri sesi lebih awal */
function rute_sesi_akhiri(int $orderId): void
{
    $masuk = api_wajib_masuk();
    [$o, $peran] = api_sesi_order($masuk, $orderId);
    $h = sesi_akhiri_awal(api_sesi_db(), $o, $peran);
    if (!$h['ok']) {
        api_galat('akhiri_gagal', (string) $h['pesan'], 422);
    }
    api_jawab(['diakhiri' => true]);
}

/** Status tombol "Tidak cocok" untuk customer. */
function api_sesi_tidak_cocok(PDO $pdo, array $o, array $s, array $masuk): array
{
    require_once __DIR__ . '/../includes/tidak-cocok.php';
    try {
        $st = tc_status($pdo, $o, $s, (array) $masuk['akun']);
    } catch (Throwable $e) {
        error_log('[api tidak cocok] ' . $e->getMessage());
        $st = ['boleh' => false, 'sisa_detik' => 0, 'pesan' => ''];
    }
    return ['boleh' => $st['boleh'], 'sisa_detik' => $st['sisa_detik'], 'pesan' => $st['pesan'] !== '' ? $st['pesan'] : null];
}

/** POST /sesi/{id}/tidak-cocok  {catatan}  -> akhiri sesi, uang ke Dompet Saldo */
function rute_sesi_tidak_cocok(int $orderId): void
{
    $masuk = api_wajib_masuk();
    [$o, $peran] = api_sesi_order($masuk, $orderId);
    if ($peran !== 'customer') {
        api_galat('bukan_customer', 'Hanya customer yang bisa memakai ini.', 403);
    }
    require_once __DIR__ . '/../includes/tidak-cocok.php';
    $h = tc_jalankan(api_sesi_db(), $o, (array) $masuk['akun'], api_teks('catatan'));
    if (!$h['ok']) {
        api_galat('tidak_cocok_gagal', (string) $h['pesan'], 422);
    }
    api_jawab(['diakhiri' => true, 'jumlah' => (int) $h['jumlah'], 'pesan' => (string) $h['pesan']]);
}

/* ── Lapor & blokir ─────────────────────────────────────────────────────── */

/**
 * Lawan bicara dari isian permintaan: lewat order_id (dari chat/telepon)
 * atau talent_id (customer dari profil talent). Talent hanya bisa melapor
 * atau memblokir customer yang pernah memesannya.
 */
function api_lapor_lawan(array $masuk, array $m): array
{
    $pdo = api_db();
    $peran = (string) $masuk['peran'];
    $saya = (int) $masuk['akun']['id'];
    $orderId = (int) ($m['order_id'] ?? 0);
    if ($orderId > 0) {
        $st = $pdo->prepare('SELECT customer_id, talent_id FROM orders WHERE id = ? LIMIT 1');
        $st->execute([$orderId]);
        $o = $st->fetch(PDO::FETCH_ASSOC);
        if (!$o || (int) $o[$peran . '_id'] !== $saya) {
            api_galat('order_tidak_ada', 'Order tidak ditemukan.', 404);
        }
        return [$peran === 'talent' ? (int) $o['customer_id'] : (int) $o['talent_id'], $orderId];
    }
    if ($peran === 'customer' && (int) ($m['talent_id'] ?? 0) > 0) {
        $st = $pdo->prepare('SELECT id FROM talents WHERE id = ? LIMIT 1');
        $st->execute([(int) $m['talent_id']]);
        if (!$st->fetchColumn()) {
            api_galat('tidak_ketemu', 'Talent tidak ditemukan.', 404);
        }
        return [(int) $m['talent_id'], null];
    }
    if ($peran === 'talent' && (int) ($m['customer_id'] ?? 0) > 0) {
        $st = $pdo->prepare('SELECT 1 FROM orders WHERE talent_id = ? AND customer_id = ? LIMIT 1');
        $st->execute([$saya, (int) $m['customer_id']]);
        if (!$st->fetchColumn()) {
            api_galat('tidak_ketemu', 'Customer tidak ditemukan.', 404);
        }
        return [(int) $m['customer_id'], null];
    }
    api_galat('isian_kurang', 'Pilih siapa yang dilaporkan.');
}

/** POST /lapor {order_id|talent_id|customer_id, sumber, alasan, keterangan, blokir?} */
function rute_lapor(): void
{
    $masuk = api_wajib_masuk();
    api_rem('lapor_' . $masuk['peran'] . (int) $masuk['akun']['id'], 10, 3600);
    require_once __DIR__ . '/../includes/laporan.php';
    $m = api_masukan();
    [$lawan, $orderId] = api_lapor_lawan($masuk, $m);
    $pdo = api_db();
    $h = laporan_buat($pdo, (string) $masuk['peran'], (int) $masuk['akun']['id'], $lawan, $orderId,
        (string) ($m['sumber'] ?? 'profil'), (string) ($m['alasan'] ?? ''), (string) ($m['keterangan'] ?? ''));
    if (!$h['ok']) {
        api_galat('lapor_gagal', (string) $h['pesan'], 422);
    }
    if (!empty($m['blokir'])) {
        blokir_akun_pasang($pdo, (string) $masuk['peran'], (int) $masuk['akun']['id'], $lawan);
    }
    api_jawab(['kode' => $h['kode'], 'diblokir' => !empty($m['blokir'])]);
}

/** POST /blokir {order_id|talent_id|customer_id} */
function rute_blokir(): void
{
    $masuk = api_wajib_masuk();
    require_once __DIR__ . '/../includes/laporan.php';
    [$lawan] = api_lapor_lawan($masuk, api_masukan());
    blokir_akun_pasang(api_db(), (string) $masuk['peran'], (int) $masuk['akun']['id'], $lawan);
    api_jawab(['diblokir' => true]);
}

/** POST /blokir/lepas {id} */
function rute_blokir_lepas(): void
{
    $masuk = api_wajib_masuk();
    require_once __DIR__ . '/../includes/laporan.php';
    $id = (int) (api_masukan()['id'] ?? 0);
    blokir_akun_lepas(api_db(), (string) $masuk['peran'], (int) $masuk['akun']['id'], $id);
    api_jawab(['dilepas' => true]);
}

/** GET /blokir -> daftar akun yang saya blokir */
function rute_blokir_daftar(): void
{
    $masuk = api_wajib_masuk();
    require_once __DIR__ . '/../includes/laporan.php';
    $hasil = [];
    foreach (blokir_akun_daftar(api_db(), (string) $masuk['peran'], (int) $masuk['akun']['id']) as $b) {
        $hasil[] = ['id' => (int) $b['id'], 'nama' => (string) $b['nama'], 'sejak' => api_waktu($b['created_at'])];
    }
    api_jawab(['blokir' => $hasil, 'alasan' => LAPORAN_ALASAN]);
}
