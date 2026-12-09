<?php
/**
 * Uji fitur dashboard talent: katalog layanan, jadwal aktif, alur order, statistik.
 * Bagian DB dibungkus transaksi dan di-rollback, jadi aman dijalankan di data produksi.
 * Cara jalan: php tests/uji-dashboard-talent.php   (folder tests diblokir dari web oleh .htaccess)
 */
if (PHP_SAPI !== 'cli' && !defined('TC_UJI_HTTP')) { http_response_code(404); exit; }
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/mailer.php';
require_once __DIR__ . '/../includes/orders.php';
$pdo = temancerita_db();

$lulus = 0; $gagal = 0;
function uji(string $nama, bool $kondisi, string $info = ''): void { global $lulus, $gagal; if ($kondisi) { $lulus++; echo "  OK   $nama\n"; } else { $gagal++; echo "  GAGAL $nama $info\n"; } }

echo "== 1. Sintaks ==\n";
uji('sintaks includes/services.php, orders.php, functions.php (sudah dimuat lewat require di atas)', function_exists('talent_services') && function_exists('create_order') && function_exists('duration_label'));
foreach (['create-order.php','dashboard-talent.php','dashboard-customer.php','index.php','rental-offline.php','admin/index.php'] as $f) {
    $ok = false; $pesan = '';
    try { $ok = @opcache_compile_file(__DIR__ . '/../' . $f); } catch (Throwable $e) { $pesan = $e->getMessage(); }
    if (!$ok) { $ok = (bool) @opcache_compile_file(__DIR__ . '/../' . $f); }
    uji("sintaks $f", $ok !== false, $pesan);
}

echo "== 2. Katalog layanan ==\n";
uji('normalize buang yang asing + urut katalog', services_normalize(['sleep_call','xx','chat','chat']) === ['chat','sleep_call']);
uji('normalize dari CSV', services_normalize('video_call, CHAT') === ['chat','video_call']);
uji('talent tanpa kolom = default', talent_services(['services' => '']) === TC_LAYANAN_DEFAULT);
uji('talent dengan kolom', talent_services(['services' => 'mabar,chat']) === ['chat','mabar']);
// Bawaan service_label sekarang tanpa emoji. Emoji dilepas dari tampilan situs
// karena bentuknya beda di tiap perangkat, tapi kemampuannya tetap ada untuk
// pemanggil yang memang butuh, misalnya teks pesan WhatsApp.
uji('label bawaan tanpa ikon', service_label('sleep_call') === 'Sleep Call');
uji('label dengan ikon kalau diminta', service_label('sleep_call', true) === '🌙 Sleep Call');
uji('label tanpa ikon', service_label('video_call', false) === 'Video Call');
uji('label offline', service_label('offline', false) === 'Rental Offline');
uji('label kode asing', service_label('zzz', false) === 'Ngobrol');
uji('durasi sleep call', service_durations('sleep_call') === [60,120,180,240,360,480]);
uji('durasi offline', service_durations('offline') === OFFLINE_DURATIONS);
uji('durasi label hari', duration_label(1440) === '1 hari' && duration_label(4320) === '3 hari' && duration_label(90) === '90 menit' && duration_label(120) === '2 jam');

echo "== 3. Jadwal ==\n";
$post = ['hari_aktif' => ['1','2','3','6'], 'mulai' => [1=>'20:00',2=>'20:00',3=>'20:00',6=>'10:00'], 'selesai' => [1=>'02:00',2=>'02:00',3=>'02:00',6=>'22:00']];
$h = availability_from_post($post);
uji('parse form ok', $h['ok'] && count($h['jadwal']) === 4);
uji('ringkasan digabung', availability_summary($h['jadwal']) === 'Sen-Rab 20.00-02.00, Sab 10.00-22.00', availability_summary($h['jadwal']));
$json = availability_to_json($h['jadwal']);
uji('bolak-balik json', availability_parse($json) === $h['jadwal']);
uji('json rusak aman', availability_parse('{bukan json') === [] && availability_parse(null) === []);
$salah = availability_from_post(['hari_aktif' => ['4'], 'mulai' => [4=>'25:00'], 'selesai' => [4=>'02:00']]);
uji('jam tidak valid ditolak', !$salah['ok']);
$sama = availability_from_post(['hari_aktif' => ['4'], 'mulai' => [4=>'20:00'], 'selesai' => [4=>'20:00']]);
uji('jam sama ditolak', !$sama['ok']);
$jd = availability_parse($json);
uji('senin 23.00 = aktif', availability_is_now($jd, new DateTimeImmutable('2026-09-14 23:00')));
uji('selasa 01.30 = aktif (lanjutan senin)', availability_is_now($jd, new DateTimeImmutable('2026-09-15 01:30')));
uji('selasa 12.00 = tidak aktif', !availability_is_now($jd, new DateTimeImmutable('2026-09-15 12:00')));
uji('kamis 01.00 = aktif (lanjutan rabu)', availability_is_now($jd, new DateTimeImmutable('2026-09-17 01:00')));
uji('jumat 01.00 = tidak aktif (kamis tidak ada)', !availability_is_now($jd, new DateTimeImmutable('2026-09-18 01:00')));
uji('sabtu 15.00 = aktif', availability_is_now($jd, new DateTimeImmutable('2026-09-19 15:00')));
uji('tanpa jadwal = fleksibel', availability_is_now([]));
$k = talent_profile_completeness(['photo_path' => 'x', 'bio' => str_repeat('a', 70), 'hobbies' => 'musik', 'rate_per_hour' => 25000, 'services' => 'chat', 'availability' => '{}']);
uji('kelengkapan 100', $k['persen'] === 100 && $k['kurang'] === []);
$k2 = talent_profile_completeness(['photo_path' => null, 'bio' => 'pendek', 'hobbies' => '', 'rate_per_hour' => 25000, 'services' => '', 'availability' => null]);
uji('kelengkapan sebagian', $k2['persen'] === 17 && count($k2['kurang']) === 5, (string) $k2['persen']);

echo "== 4. Alur order (transaksi, di-rollback) ==\n";
$t = $pdo->query('SELECT * FROM talents WHERE is_approved = 1 AND is_active = 1 AND is_verified = 1 ORDER BY id LIMIT 1')->fetch();
$c = $pdo->query('SELECT * FROM customers ORDER BY id LIMIT 1')->fetch();
$orderSebelum = (int) $pdo->query('SELECT COUNT(*) FROM orders')->fetchColumn();
$servicesSebelum = (string) $t['services'];
uji('ada talent & customer uji', (bool) $t && (bool) $c);
if ($t && $c) {
    $pdo->beginTransaction();
    try {
        $tid = (int) $t['id']; $cid = (int) $c['id'];
        $r = update_talent_services($pdo, $tid, ['chat', 'sleep_call', 'palsu']);
        uji('simpan layanan', $r['success'] && $r['services'] === ['chat','sleep_call']);
        $r0 = update_talent_services($pdo, $tid, []);
        uji('layanan kosong ditolak', !$r0['success']);
        $o1 = create_order($pdo, $cid, $tid, 60, 'online', 'video_call');
        uji('order layanan yang tidak dibuka ditolak', !$o1['success'] && str_contains($o1['errors'][0], 'Video Call'));
        $o2 = create_order($pdo, $cid, $tid, 60, 'online', 'chat');
        uji('order chat 60 menit diterima', $o2['success']);
        $row = $pdo->query('SELECT * FROM orders WHERE id = ' . (int) $o2['order_id'])->fetch();
        uji('kolom service_code tersimpan', $row && $row['service_code'] === 'chat' && $row['service_type'] === 'online');
        uji('harga sesuai rate', (int) $row['total_price'] === calculate_order_price((int) $t['rate_per_hour'], 60));
        $o3 = create_order($pdo, $cid, $tid, 30, 'online', 'sleep_call');
        uji('sleep call 30 menit ditolak (durasi)', !$o3['success']);
        $o4 = create_order($pdo, $cid, $tid, 120, 'online', 'sleep_call');
        uji('sleep call 2 jam diterima', $o4['success']);
        $o5 = create_order($pdo, $cid, $tid, 60, 'online', 'kode_ngawur');
        uji('kode asing ditolak', !$o5['success']);
        $o6 = create_order($pdo, $cid, $tid, 240, 'offline', 'chat');
        uji('offline hanya untuk talent yang aktif offline date (KTP terverifikasi)', offline_aktif($t) ? $o6['success'] : !$o6['success']);
        /* Sejak ada konfirmasi pembayaran, order baru berstatus menunggu pembayaran
           dan belum tampil ke talent. Admin harus menandai dibayar dulu. */
        $stBelum = get_talent_dashboard_stats($pdo, $tid, null);
        uji('order yang belum dibayar tidak dihitung sebagai order menunggu', $stBelum['pending'] === 0);
        uji('konfirmasi bayar order chat', order_tandai_dibayar($pdo, (int) $o2['order_id'])['success']);
        uji('konfirmasi bayar order sleep call', order_tandai_dibayar($pdo, (int) $o4['order_id'])['success']);
        $st = get_talent_dashboard_stats($pdo, $tid, null);
        uji('statistik pending naik 2', $st['pending'] >= 2 && $st['baru'] === $st['pending']);
        $pdo->prepare('UPDATE talents SET orders_seen_at = NOW() WHERE id = ?')->execute([$tid]);
        $st2 = get_talent_dashboard_stats($pdo, $tid, date('Y-m-d H:i:s', time() + 5));
        uji('setelah dilihat, baru = 0', $st2['baru'] === 0);
        $upd = update_order_status($pdo, (int) $o2['order_id'], $tid, 'completed');
        uji('tandai selesai', $upd['success']);
        $st3 = get_talent_dashboard_stats($pdo, $tid, null);
        uji('pendapatan bertambah', $st3['earn_total'] >= (int) $row['total_price'] && $st3['earn_month'] >= (int) $row['total_price']);
        $bl = get_talent_monthly($pdo, $tid, 6);
        uji('grafik 6 bulan', count($bl) === 6 && $bl[5]['ym'] === date('Y-m') && $bl[5]['sesi'] >= 1);
        $lo = get_talent_orders($pdo, $tid);
        uji('order talent punya service_code + label', isset($lo[0]['service_code']) && order_service_label($lo[0]) !== '');
        $rt = submit_rating($pdo, (int) $o2['order_id'], $cid, 5, 'Mantap, ramah banget');
        uji('rating masuk', $rt['success']);
        $ul = get_talent_reviews($pdo, $tid, 5);
        uji('ulasan tampil dengan nama disingkat', $ul && $ul[0]['comment'] === 'Mantap, ramah banget' && !str_contains($ul[0]['customer_short'], '@'));
        $jw = update_talent_availability($pdo, $tid, $post + ['availability_note' => '  catatan   uji ']);
        uji('simpan jadwal', $jw['success']);
        $tt = $pdo->query('SELECT availability, availability_note FROM talents WHERE id = ' . $tid)->fetch();
        uji('jadwal + catatan tersimpan rapi', availability_parse($tt['availability']) === $h['jadwal'] && $tt['availability_note'] === 'catatan uji');
    } catch (Throwable $e) {
        uji('tanpa exception', false, $e->getMessage());
    }
    $pdo->rollBack();
    $orderSesudah = (int) $pdo->query('SELECT COUNT(*) FROM orders')->fetchColumn();
    $tNow = $pdo->query('SELECT services FROM talents WHERE id = ' . (int) $t['id'])->fetch();
    uji('rollback bersih: jumlah order sama', $orderSesudah === $orderSebelum, "$orderSebelum vs $orderSesudah");
    uji('rollback bersih: services talent tidak berubah', (string) $tNow['services'] === $servicesSebelum);
}

echo "== 5. HTTP halaman ==\n";
function ambil(string $path): array {
    $ctx = stream_context_create(['http' => ['method' => 'GET', 'follow_location' => 0, 'ignore_errors' => true, 'timeout' => 20, 'header' => "User-Agent: uji-internal\r\n"]]);
    $body = @file_get_contents(APP_URL . '/' . $path, false, $ctx);
    $status = 0; foreach ($http_response_header ?? [] as $hd) { if (preg_match('~^HTTP/\S+\s+(\d+)~', $hd, $m)) { $status = (int) $m[1]; } }
    return [$status, (string) $body];
}
/* Beranda diminta di alamat kanonisnya. Sejak /index.php dialihkan permanen ke /,
   meminta index.php hanya akan menghasilkan 301 dengan badan kosong. */
[$s, $b] = ambil('');
uji('beranda 200 di alamat kanonis', $s === 200, (string) $s);
[$sIdx] = ambil('index.php');
uji('index.php dialihkan permanen ke /', $sIdx === 301, (string) $sIdx);
uji('index ada filter layanan', str_contains($b, 'id="serviceTabs"'));
uji('index ada chip layanan di kartu', str_contains($b, 'class="t-chip"'));
uji('index ada modal layanan', str_contains($b, 'buildServicePills') && str_contains($b, 'const TC_LAYANAN ='));
uji('index kartu punya id anchor', (bool) preg_match('~id="talent-\d+"~', $b));
[$s] = ambil('dashboard-talent.php'); uji('dashboard talent tanpa login -> 302', $s === 302, (string) $s);
[$s] = ambil('dashboard-customer.php'); uji('dashboard customer tanpa login -> 302', $s === 302, (string) $s);
[$s] = ambil('create-order.php'); uji('create-order GET -> 302', $s === 302, (string) $s);
[$s, $b] = ambil('rental-offline.php'); uji('rental offline 200', $s === 200, (string) $s);
[$s] = ambil('admin/index.php'); uji('admin tanpa login -> 302', $s === 302, (string) $s);
// Halaman Price List dihapus. Alamatnya sengaja dibiarkan hidup sebagai
    // pengalihan permanen supaya tautan lama dan nilai SEO-nya tidak hilang.
    [$s] = ambil('pricelist.php'); uji('pricelist dialihkan permanen', $s === 301, (string) $s);

echo "\nHASIL: $lulus lulus, $gagal gagal\n";
