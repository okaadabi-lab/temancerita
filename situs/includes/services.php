<?php
/**
 * TemanCerita - Katalog layanan talent, jadwal aktif, dan statistik dashboard.
 *
 * Setiap talent memilih sendiri layanan mana yang sanggup dia tangani
 * (chat saja, voice call, video call, sleep call, dst). Pilihan ini disimpan
 * di kolom talents.services sebagai daftar kode dipisah koma, dipakai untuk:
 *  - membatasi pilihan customer di modal order (create_order menolak layanan
 *    yang tidak dibuka talent),
 *  - menampilkan lencana layanan di kartu talent,
 *  - filter "Layanan" di halaman utama.
 *
 * Rental pacar offline TIDAK termasuk di sini karena punya alur verifikasi
 * sendiri (offline_verified + offline_available).
 */

/**
 * Kode layanan => detail. Urutan array = urutan tampil.
 *
 * 'satuan' menentukan satuan tagihan layanan itu: 'jam' (default, boleh tidak
 * ditulis), 'hari', atau 'sesi'. Tujuannya supaya angka yang diketik talent
 * terbaca wajar ("Rp75.000/hari", "Rp5.000/sesi"), bukan angka per jam yang
 * harus dikali 24 di kepala.
 *
 * 'satuan_menit' menentukan panjang satu satuan, dan hanya perlu ditulis kalau
 * berbeda dari bawaan satuannya. Satu "sesi" bawaannya satu jam; reminder
 * memakai 1440 karena satu sesi reminder itu satu hari penuh menemani.
 *
 * Lihat includes/tarif.php.
 */
const TC_LAYANAN = [
    'chat' => [
        'label' => 'Chat',
        'ikon' => '💬',
        'ket' => 'Ngobrol lewat teks WhatsApp. Paling ringan, bisa sambil kerja.',
        'durasi' => [30, 60, 90, 120, 180, 360, 720],
    ],
    'voice_call' => [
        'label' => 'Voice Call',
        'ikon' => '📞',
        'ket' => 'Telepon suara. Customer mendengar suaramu langsung.',
        'durasi' => [30, 60, 90, 120],
    ],
    'video_call' => [
        'label' => 'Video Call',
        'ikon' => '📹',
        'ket' => 'Panggilan video. Wajahmu terlihat, pastikan kamu nyaman dulu.',
        'durasi' => [30, 60, 90, 120],
    ],
    'sleep_call' => [
        'label' => 'Sleep Call',
        'ikon' => '🌙',
        'ket' => 'Menemani sampai customer tertidur, biasanya malam sampai dini hari.',
        'durasi' => [60, 120, 180, 240, 360, 480],
    ],
    'voice_note' => [
        'label' => 'Voice Note',
        'ikon' => '🎤',
        'ket' => 'Saling kirim pesan suara, tidak perlu telepon langsung.',
        'durasi' => [30, 60, 120, 180, 240],
    ],
    'pacar_virtual' => [
        'label' => 'Pacar Virtual',
        'ikon' => '💞',
        'ket' => 'Perhatian harian lewat chat: sapaan pagi, tanya kabar, pengingat.',
        'durasi' => [720, 1440, 4320, 10080],
        'satuan' => 'hari',
    ],
    'mabar' => [
        'label' => 'Teman Mabar',
        'ikon' => '🎮',
        'ket' => 'Main game bareng (Mobile Legends, Roblox, dll) sambil on mic.',
        'durasi' => [60, 120, 180, 240],
    ],
    'reminder' => [
        'label' => 'Reminder',
        'ikon' => '⏰',
        'ket' => 'Mengingatkan makan, minum obat, atau jadwal lewat chat.',
        'durasi' => [1440, 4320, 10080],
        'satuan' => 'sesi',
        'satuan_menit' => 1440,
    ],
    'test_kesetiaan' => [
        'label' => 'Test Kesetiaan',
        'ikon' => '🕵️',
        'ket' => 'Menguji kesetiaan pasangan customer lewat chat, sesuai skenario.',
        'durasi' => [30, 60, 90, 120],
        'satuan' => 'sesi',
        'satuan_menit' => 60,
    ],
];

/** Layanan yang otomatis aktif untuk talent yang belum pernah mengatur pilihan. */
const TC_LAYANAN_DEFAULT = ['chat', 'voice_call', 'sleep_call'];

/** Layanan inti yang jadi tombol filter di halaman utama. */
const TC_LAYANAN_FILTER = ['chat', 'voice_call', 'video_call', 'sleep_call', 'mabar'];

const HARI_LABELS = [1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu'];
const HARI_SINGKAT = [1 => 'Sen', 2 => 'Sel', 3 => 'Rab', 4 => 'Kam', 5 => 'Jum', 6 => 'Sab', 7 => 'Min'];

// ── LAYANAN ───────────────────────────────────────────────────

/** Apakah kode layanan dikenal (tidak termasuk 'offline'). */
function service_valid(string $code): bool
{
    return isset(TC_LAYANAN[$code]);
}

/**
 * Label tampil untuk kode layanan, termasuk 'offline' dan kode lama yang kosong.
 *
 * $withIcon sekarang mati secara bawaan. Emoji di label bikin tampilan situs
 * tidak seragam karena bentuknya beda di tiap perangkat, dan warna pil-nya
 * sudah cukup membedakan satu layanan dari yang lain. Pemanggil yang memang
 * butuh emoji (misalnya teks WhatsApp) tinggal mengirim true.
 */
function service_label(string $code, bool $withIcon = false): string
{
    if ($code === 'offline') {
        return ($withIcon ? '🤝 ' : '') . 'Rental Pacar';
    }
    if (!isset(TC_LAYANAN[$code])) {
        return ($withIcon ? '💬 ' : '') . 'Ngobrol';
    }
    return ($withIcon ? TC_LAYANAN[$code]['ikon'] . ' ' : '') . TC_LAYANAN[$code]['label'];
}

/** Pilihan durasi (menit) untuk sebuah layanan. */
function service_durations(string $code): array
{
    if ($code === 'offline') {
        return OFFLINE_DURATIONS;
    }
    return TC_LAYANAN[$code]['durasi'] ?? ORDER_DURATIONS;
}

/**
 * Bersihkan daftar kode dari input apa pun (POST, CSV DB): buang yang tidak
 * dikenal, buang duplikat, dan urutkan sesuai urutan katalog.
 */
function services_normalize($codes): array
{
    if (is_string($codes)) {
        $codes = explode(',', $codes);
    }
    if (!is_array($codes)) {
        return [];
    }
    $set = [];
    foreach ($codes as $c) {
        $c = strtolower(trim((string) $c));
        if ($c !== '' && service_valid($c)) {
            $set[$c] = true;
        }
    }
    $out = [];
    foreach (array_keys(TC_LAYANAN) as $k) {
        if (isset($set[$k])) {
            $out[] = $k;
        }
    }
    return $out;
}

/** Daftar layanan yang dibuka seorang talent (array kode). Kosong di DB = default. */
function talent_services(array $talent): array
{
    $raw = (string) ($talent['services'] ?? '');
    if (trim($raw) === '') {
        return TC_LAYANAN_DEFAULT;
    }
    return services_normalize($raw);
}

/** Simpan ke bentuk CSV untuk kolom talents.services. */
function services_to_csv(array $codes): string
{
    return implode(',', services_normalize($codes));
}

/** Simpan pilihan layanan talent. Minimal satu layanan harus dipilih. */
function update_talent_services(PDO $pdo, int $talentId, $codes): array
{
    $clean = services_normalize($codes);
    if (!$clean) {
        return ['success' => false, 'errors' => ['Pilih minimal satu layanan yang bisa kamu tangani.']];
    }
    $stmt = $pdo->prepare('UPDATE talents SET services = ? WHERE id = ?');
    $stmt->execute([implode(',', $clean), $talentId]);
    return ['success' => true, 'errors' => [], 'services' => $clean];
}

// ── JADWAL AKTIF ──────────────────────────────────────────────

/** Validasi "HH:MM". */
function jam_valid(string $jam): bool
{
    return (bool) preg_match('/^([01][0-9]|2[0-3]):[0-5][0-9]$/', $jam);
}

/**
 * Parse JSON jadwal dari DB menjadi [hari(1-7) => ['mulai' => 'HH:MM', 'selesai' => 'HH:MM']].
 * Jam selesai boleh lebih kecil dari jam mulai (lewat tengah malam), itu wajar untuk sleep call.
 */
function availability_parse(?string $json): array
{
    if ($json === null || trim($json) === '') {
        return [];
    }
    $data = json_decode($json, true);
    if (!is_array($data)) {
        return [];
    }
    $out = [];
    foreach ($data as $hari => $slot) {
        $h = (int) $hari;
        if ($h < 1 || $h > 7 || !is_array($slot)) {
            continue;
        }
        $mulai = (string) ($slot['mulai'] ?? '');
        $selesai = (string) ($slot['selesai'] ?? '');
        if (jam_valid($mulai) && jam_valid($selesai)) {
            $out[$h] = ['mulai' => $mulai, 'selesai' => $selesai];
        }
    }
    ksort($out);
    return $out;
}

/**
 * Bangun jadwal dari input form dashboard:
 *   hari_aktif[] = [1,2,...], mulai[1] = '20:00', selesai[1] = '02:00'
 * @return array{ok: bool, jadwal: array, errors: string[]}
 */
function availability_from_post(array $post): array
{
    $hariAktif = $post['hari_aktif'] ?? [];
    if (!is_array($hariAktif)) {
        $hariAktif = [];
    }
    $mulaiAll = is_array($post['mulai'] ?? null) ? $post['mulai'] : [];
    $selesaiAll = is_array($post['selesai'] ?? null) ? $post['selesai'] : [];
    $jadwal = [];
    $errors = [];
    foreach ($hariAktif as $h) {
        $h = (int) $h;
        if ($h < 1 || $h > 7) {
            continue;
        }
        $mulai = trim((string) ($mulaiAll[$h] ?? ''));
        $selesai = trim((string) ($selesaiAll[$h] ?? ''));
        if (!jam_valid($mulai) || !jam_valid($selesai)) {
            $errors[] = 'Jam untuk hari ' . (HARI_LABELS[$h] ?? $h) . ' belum lengkap.';
            continue;
        }
        if ($mulai === $selesai) {
            $errors[] = 'Jam mulai dan selesai hari ' . (HARI_LABELS[$h] ?? $h) . ' tidak boleh sama.';
            continue;
        }
        $jadwal[$h] = ['mulai' => $mulai, 'selesai' => $selesai];
    }
    ksort($jadwal);
    return ['ok' => !$errors, 'jadwal' => $jadwal, 'errors' => $errors];
}

function availability_to_json(array $jadwal): ?string
{
    if (!$jadwal) {
        return null;
    }
    return json_encode($jadwal, JSON_UNESCAPED_UNICODE);
}

/** Format "20:00" menjadi "20.00" (gaya Indonesia). */
function jam_tampil(string $jam): string
{
    return str_replace(':', '.', $jam);
}

/**
 * Ringkasan jadwal yang pendek untuk kartu talent, misalnya
 * "Sen-Jum 20.00-02.00, Sab-Min 21.00-03.00". Hari berurutan dengan jam sama digabung.
 */
function availability_summary(array $jadwal): string
{
    if (!$jadwal) {
        return '';
    }
    $grup = [];
    foreach ($jadwal as $h => $slot) {
        $key = $slot['mulai'] . '-' . $slot['selesai'];
        $last = $grup ? count($grup) - 1 : -1;
        if ($last >= 0 && $grup[$last]['key'] === $key && $grup[$last]['akhir'] === $h - 1) {
            $grup[$last]['akhir'] = $h;
        } else {
            $grup[] = ['key' => $key, 'awal' => $h, 'akhir' => $h, 'slot' => $slot];
        }
    }
    $bagian = [];
    foreach ($grup as $g) {
        $hari = $g['awal'] === $g['akhir']
            ? HARI_SINGKAT[$g['awal']]
            : HARI_SINGKAT[$g['awal']] . '-' . HARI_SINGKAT[$g['akhir']];
        $bagian[] = $hari . ' ' . jam_tampil($g['slot']['mulai']) . '-' . jam_tampil($g['slot']['selesai']);
    }
    return implode(', ', $bagian);
}

/** Apakah talent sedang di dalam jam aktifnya sekarang (WIB). Tidak ada jadwal = dianggap fleksibel (true). */
function availability_is_now(array $jadwal, ?DateTimeInterface $now = null): bool
{
    if (!$jadwal) {
        return true;
    }
    $now = $now ?: new DateTimeImmutable('now');
    $hari = (int) $now->format('N');
    $menit = (int) $now->format('H') * 60 + (int) $now->format('i');
    $cek = function (int $h, int $m) use ($jadwal): bool {
        if (!isset($jadwal[$h])) {
            return false;
        }
        [$mh, $mm] = explode(':', $jadwal[$h]['mulai']);
        [$sh, $sm] = explode(':', $jadwal[$h]['selesai']);
        $mulai = (int) $mh * 60 + (int) $mm;
        $selesai = (int) $sh * 60 + (int) $sm;
        if ($mulai < $selesai) {
            return $m >= $mulai && $m < $selesai;
        }
        // lewat tengah malam: aktif dari mulai sampai 24.00 di hari itu
        return $m >= $mulai;
    };
    if ($cek($hari, $menit)) {
        return true;
    }
    // sisa jadwal hari kemarin yang lewat tengah malam (mis. Sen 22.00-03.00, sekarang Sel 01.00)
    $kemarin = $hari === 1 ? 7 : $hari - 1;
    if (isset($jadwal[$kemarin])) {
        [$mh, $mm] = explode(':', $jadwal[$kemarin]['mulai']);
        [$sh, $sm] = explode(':', $jadwal[$kemarin]['selesai']);
        $mulai = (int) $mh * 60 + (int) $mm;
        $selesai = (int) $sh * 60 + (int) $sm;
        if ($mulai >= $selesai && $menit < $selesai) {
            return true;
        }
    }
    return false;
}

/** Simpan jadwal + catatan jam aktif talent. */
function update_talent_availability(PDO $pdo, int $talentId, array $post): array
{
    $hasil = availability_from_post($post);
    if (!$hasil['ok']) {
        return ['success' => false, 'errors' => $hasil['errors']];
    }
    $catatan = mb_substr(sanitize_text((string) ($post['availability_note'] ?? '')), 0, 200);
    $stmt = $pdo->prepare('UPDATE talents SET availability = ?, availability_note = ? WHERE id = ?');
    $stmt->execute([availability_to_json($hasil['jadwal']), $catatan === '' ? null : $catatan, $talentId]);
    return ['success' => true, 'errors' => [], 'jadwal' => $hasil['jadwal']];
}

// ── STATISTIK DASHBOARD ───────────────────────────────────────

/**
 * Angka ringkas untuk kartu statistik di dashboard talent.
 * Pendapatan = jumlah total_price order yang berstatus completed (estimasi,
 * karena pembayaran nyata dikonfirmasi admin).
 */
function get_talent_dashboard_stats(PDO $pdo, int $talentId, ?string $seenAt = null): array
{
    $stmt = $pdo->prepare(
        "SELECT
            COUNT(*) AS total,
            SUM(status = 'pending') AS pending,
            SUM(status = 'completed') AS completed,
            SUM(status = 'cancelled') AS cancelled,
            COALESCE(SUM(CASE WHEN status = 'completed' THEN COALESCE(harga_asli, total_price) ELSE 0 END), 0) AS earn_total,
            COALESCE(SUM(CASE WHEN status = 'completed' AND completed_at >= DATE_FORMAT(NOW(), '%Y-%m-01') THEN COALESCE(harga_asli, total_price) ELSE 0 END), 0) AS earn_month,
            COALESCE(SUM(CASE WHEN status = 'completed' THEN ROUND(COALESCE(harga_asli, total_price) * COALESCE(talent_persen, 65) / 100) ELSE 0 END), 0) AS bersih_total,
            COALESCE(SUM(CASE WHEN status = 'completed' AND completed_at >= DATE_FORMAT(NOW(), '%Y-%m-01') THEN ROUND(COALESCE(harga_asli, total_price) * COALESCE(talent_persen, 65) / 100) ELSE 0 END), 0) AS bersih_month,
            COALESCE(SUM(CASE WHEN status = 'completed' THEN duration_minutes ELSE 0 END), 0) AS menit_total
         FROM orders WHERE talent_id = ?"
    );
    $stmt->execute([$talentId]);
    $r = $stmt->fetch() ?: [];

    $baru = 0;
    if ($seenAt) {
        $s = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE talent_id = ? AND status = 'pending' AND created_at > ?");
        $s->execute([$talentId, $seenAt]);
        $baru = (int) $s->fetchColumn();
    } else {
        $baru = (int) ($r['pending'] ?? 0);
    }

    return [
        'total' => (int) ($r['total'] ?? 0),
        'pending' => (int) ($r['pending'] ?? 0),
        'completed' => (int) ($r['completed'] ?? 0),
        'cancelled' => (int) ($r['cancelled'] ?? 0),
        'earn_total' => (int) ($r['earn_total'] ?? 0),
        'earn_month' => (int) ($r['earn_month'] ?? 0),
        'bersih_total' => (int) ($r['bersih_total'] ?? 0),
        'bersih_month' => (int) ($r['bersih_month'] ?? 0),
        'jam_total' => round(((int) ($r['menit_total'] ?? 0)) / 60, 1),
        'baru' => $baru,
    ];
}

/** Pendapatan dan jumlah sesi selesai per bulan, 6 bulan terakhir (termasuk bulan ini). */
function get_talent_monthly(PDO $pdo, int $talentId, int $bulan = 6): array
{
    $stmt = $pdo->prepare(
        "SELECT DATE_FORMAT(completed_at, '%Y-%m') AS ym, COUNT(*) AS sesi, COALESCE(SUM(COALESCE(harga_asli, total_price)), 0) AS pendapatan,
                COALESCE(SUM(ROUND(COALESCE(harga_asli, total_price) * COALESCE(talent_persen, 65) / 100)), 0) AS bersih
         FROM orders
         WHERE talent_id = ? AND status = 'completed' AND completed_at IS NOT NULL
           AND completed_at >= DATE_SUB(DATE_FORMAT(NOW(), '%Y-%m-01'), INTERVAL ? MONTH)
         GROUP BY ym"
    );
    $stmt->execute([$talentId, $bulan - 1]);
    $peta = [];
    foreach ($stmt->fetchAll() as $row) {
        $peta[$row['ym']] = ['sesi' => (int) $row['sesi'], 'pendapatan' => (int) $row['pendapatan'], 'bersih' => (int) ($row['bersih'] ?? 0)];
    }
    $namaBulan = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    $out = [];
    $awal = new DateTimeImmutable('first day of this month');
    for ($i = $bulan - 1; $i >= 0; $i--) {
        $d = $awal->sub(new DateInterval('P' . $i . 'M'));
        $ym = $d->format('Y-m');
        $out[] = [
            'ym' => $ym,
            'label' => $namaBulan[(int) $d->format('n')] . ' ' . $d->format('y'),
            'sesi' => $peta[$ym]['sesi'] ?? 0,
            'pendapatan' => $peta[$ym]['pendapatan'] ?? 0,
            'bersih' => $peta[$ym]['bersih'] ?? 0,
        ];
    }
    return $out;
}

/** Ulasan (rating + komentar) untuk talent, terbaru dulu. Nama customer disingkat demi privasi. */
function get_talent_reviews(PDO $pdo, int $talentId, int $limit = 10): array
{
    $limit = max(1, min(50, $limit));
    $stmt = $pdo->prepare(
        "SELECT r.rating, r.comment, r.created_at, c.name AS customer_name, o.service_code, o.service_type
         FROM ratings r
         JOIN customers c ON c.id = r.customer_id
         JOIN orders o ON o.id = r.order_id
         WHERE r.talent_id = ?
         ORDER BY r.created_at DESC
         LIMIT $limit"
    );
    $stmt->execute([$talentId]);
    $rows = $stmt->fetchAll();
    foreach ($rows as &$row) {
        $parts = preg_split('/\s+/', trim((string) $row['customer_name']));
        $first = $parts[0] ?? '';
        $row['customer_short'] = $first . (isset($parts[1]) ? ' ' . mb_substr($parts[1], 0, 1) . '.' : '');
    }
    return $rows;
}

/** Catat kapan talent terakhir membuka daftar order (untuk badge "baru"). */
function mark_talent_orders_seen(PDO $pdo, int $talentId): void
{
    $pdo->prepare('UPDATE talents SET orders_seen_at = NOW() WHERE id = ?')->execute([$talentId]);
}

/**
 * Kelengkapan profil dalam persen + daftar yang masih kurang.
 * Dipakai untuk mendorong talent melengkapi profil supaya lebih sering dipilih.
 */
function talent_profile_completeness(array $talent): array
{
    $cek = [
        'foto' => ['ok' => !empty($talent['photo_path']), 'label' => 'Foto profil'],
        'bio' => ['ok' => mb_strlen(trim((string) ($talent['bio'] ?? ''))) >= 60, 'label' => 'Bio minimal 60 karakter'],
        'hobi' => ['ok' => mb_strlen(trim((string) ($talent['hobbies'] ?? ''))) >= 3, 'label' => 'Hobi & kesukaan'],
        'tarif' => ['ok' => (int) ($talent['rate_per_hour'] ?? 0) >= MIN_RATE_PER_HOUR, 'label' => 'Tarif per jam'],
        'layanan' => ['ok' => trim((string) ($talent['services'] ?? '')) !== '', 'label' => 'Pilih layanan yang kamu buka'],
        'jadwal' => ['ok' => trim((string) ($talent['availability'] ?? '')) !== '', 'label' => 'Jadwal jam aktif'],
    ];
    $total = count($cek);
    $lolos = 0;
    $kurang = [];
    foreach ($cek as $k => $c) {
        if ($c['ok']) {
            $lolos++;
        } else {
            $kurang[] = $c['label'];
        }
    }
    return ['persen' => (int) round($lolos / $total * 100), 'kurang' => $kurang, 'lolos' => $lolos, 'total' => $total];
}
