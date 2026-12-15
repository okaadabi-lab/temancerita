<?php
/**
 * uji-fitur-15des.php: uji integrasi di MariaDB (15 Des 2026).
 *   A. refund "tidak cocok" 5 menit pertama, ke saldo, 1x per 24 jam
 *   B. top contributor bulanan (samar, sembunyi, batal tidak dihitung)
 *   C. galeri foto maks 5
 *   D. contoh suara maks 3
 * Memakai order id 9000-9199 dan hanya menghapus id itu. Berhenti kalau id
 * itu sudah dipakai data lain, atau kalau TC_LINGKUNGAN bukan 'uji'.
 * Jalankan: TC_UJI_LOKAL=1 php tests/uji-fitur-15des.php
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../includes/config.php';
require __DIR__ . '/../includes/db.php';
require __DIR__ . '/../includes/functions.php';
require __DIR__ . '/../includes/mailer.php';
require __DIR__ . '/../includes/tidak-cocok.php';
require __DIR__ . '/../includes/kontributor.php';
require __DIR__ . '/../includes/galeri.php';
require __DIR__ . '/../includes/contoh-suara.php';
/* Uji ini mengubah nama customer #1-3 dan talent #7, jadi hanya untuk
   database LOKAL salinan skema, bukan database situs uji yang dipakai orang. */
if (getenv('TC_UJI_LOKAL') !== '1') { fwrite(STDERR, "Hanya untuk database lokal. Jalankan dengan TC_UJI_LOKAL=1.\n"); exit(2); }
if (!defined('TC_LINGKUNGAN') || TC_LINGKUNGAN !== 'uji') { fwrite(STDERR, "Hanya untuk database uji.\n"); exit(2); }
$pdo = temancerita_db();
$lulus = 0; $gagal = [];
function cek($n, $b, $p = '') { global $lulus, $gagal; if ($b) $lulus++; else $gagal[] = "$n $p"; }
sesi_siap($pdo); dompet_siap($pdo); refund_siap($pdo);
$pdo->exec("UPDATE customers SET tamu = 0 WHERE id IN (1,2,3)");
$bersih = function () use ($pdo) {
    foreach (['orders' => 'id', 'dompet_mutasi' => 'order_id', 'sesi_order' => 'order_id', 'chat_pesan' => 'order_id'] as $tabel => $kolom) {
        try { $pdo->exec("DELETE FROM $tabel WHERE $kolom BETWEEN 9000 AND 9199"); } catch (Throwable $e) {}
    }
};
$dipakai = (int) $pdo->query("SELECT COUNT(*) FROM orders WHERE id BETWEEN 9000 AND 9199 AND (service_code <> 'chat' OR rate_per_hour <> total_price)")->fetchColumn();
if ($dipakai > 0) { fwrite(STDERR, "Order id 9000-9199 sudah dipakai data lain. Uji dihentikan.\n"); exit(3); }
$bersih();
function buat_order(PDO $pdo, int $id, int $cust, int $talent, int $harga, string $status = 'pending', string $paid = 'now') {
    $pdo->prepare("INSERT INTO orders (id, customer_id, talent_id, service_code, service_type, duration_minutes, rate_per_hour, total_price, status, paid_at, created_at)
        VALUES (?, ?, ?, 'chat', 'online', 60, ?, ?, ?, ?, NOW())")->execute([$id, $cust, $talent, $harga, $harga, $status, date('Y-m-d H:i:s', strtotime($paid))]);
}
function ambil(PDO $pdo, int $id) { $s = $pdo->prepare('SELECT * FROM orders WHERE id=?'); $s->execute([$id]); return $s->fetch(PDO::FETCH_ASSOC); }
function cust(PDO $pdo, int $id) { $s = $pdo->prepare('SELECT * FROM customers WHERE id=?'); $s->execute([$id]); return $s->fetch(PDO::FETCH_ASSOC); }
function saldo(PDO $pdo, int $c) { return (int) $pdo->query("SELECT COALESCE(SUM(jumlah),0) FROM dompet_mutasi WHERE customer_id=$c")->fetchColumn(); }
// reset tidak cocok riwayat
$pdo->exec("UPDATE orders SET refund_oleh = NULL WHERE refund_oleh = 'customer (tidak cocok)' AND customer_id IN (1, 2, 3)");

/* A. tidak cocok */
buat_order($pdo, 9001, 1, 7, 50000);
$o = sesi_order($pdo, 9001); $s = sesi_baris($pdo, 9001);
cek('A1 belum mulai: tombol tidak ada', !tc_status($pdo, $o, $s, cust($pdo, 1))['boleh']);
sesi_mulai($pdo, $o); $s = sesi_baris($pdo, 9001);
$st = tc_status($pdo, $o, $s, cust($pdo, 1));
cek('A2 baru mulai: boleh, sisa <= 300', $st['boleh'] && $st['sisa_detik'] > 290 && $st['sisa_detik'] <= 300);
$sebelum = saldo($pdo, 1);
$h = tc_jalankan($pdo, $o, cust($pdo, 1));
$b = ambil($pdo, 9001);
cek('A3 refund jalan: order batal, alasan tidak_cocok, dibatalkan_oleh refund', $h['ok'] && $b['status'] === 'cancelled' && $b['refund_alasan'] === 'tidak_cocok' && $b['dibatalkan_oleh'] === 'refund', $h['pesan']);
cek('A4 uang ke saldo penuh (order dibayar QRIS)', saldo($pdo, 1) - $sebelum === 50000);
cek('A5 sesi tertutup alasan tidak_cocok', sesi_baris($pdo, 9001)['alasan_tutup'] === 'tidak_cocok');
cek('A6 tekan dua kali tidak dobel', !tc_jalankan($pdo, $o, cust($pdo, 1))['ok'] && saldo($pdo, 1) - $sebelum === 50000);
buat_order($pdo, 9002, 1, 7, 40000); $o2 = sesi_order($pdo, 9002); sesi_baris($pdo, 9002); sesi_mulai($pdo, $o2);
$st = tc_status($pdo, $o2, sesi_baris($pdo, 9002), cust($pdo, 1));

cek('A7 kedua kali dalam 24 jam ditolak dengan pesan', !$st['boleh'] && str_contains($st['pesan'], '24 jam'));
cek('A8 tc_jalankan juga menolak (bukan hanya tampilan)', !tc_jalankan($pdo, $o2, cust($pdo, 1))['ok'] && ambil($pdo, 9002)['status'] === 'pending');
$pdo->exec("UPDATE orders SET refund_pada = DATE_SUB(NOW(), INTERVAL 25 HOUR) WHERE id = 9001");
cek('A9 setelah 24 jam boleh lagi', tc_status($pdo, $o2, sesi_baris($pdo, 9002), cust($pdo, 1))['boleh']);
buat_order($pdo, 9003, 2, 7, 30000); $o3 = sesi_order($pdo, 9003); sesi_baris($pdo, 9003); sesi_mulai($pdo, $o3);
$pdo->exec("UPDATE sesi_order SET mulai_pada = DATE_SUB(NOW(), INTERVAL 301 SECOND) WHERE order_id = 9003");
cek('A10 lewat 5 menit: tidak boleh', !empty(sesi_baris($pdo, 9003)['mulai_pada']) && !tc_status($pdo, $o3, sesi_baris($pdo, 9003), cust($pdo, 2))['boleh'] && !tc_jalankan($pdo, $o3, cust($pdo, 2))['ok']);
cek('A11 customer lain tidak bisa', !tc_jalankan($pdo, $o2, cust($pdo, 2))['ok']);
$tamu = cust($pdo, 3); $tamu['tamu'] = 1;
buat_order($pdo, 9004, 3, 7, 30000); $o4 = sesi_order($pdo, 9004); sesi_baris($pdo, 9004); sesi_mulai($pdo, $o4);
cek('A12 akun tamu tidak dapat refund cepat', !empty(sesi_baris($pdo, 9004)['mulai_pada']) && !tc_status($pdo, $o4, sesi_baris($pdo, 9004), $tamu)['boleh']);

/* B. kontributor */
$pdo->exec("DELETE FROM orders WHERE id BETWEEN 9100 AND 9199");
buat_order($pdo, 9101, 1, 7, 100000, 'completed');
buat_order($pdo, 9102, 2, 7, 150000, 'completed');
buat_order($pdo, 9103, 3, 7, 90000, 'pending');
buat_order($pdo, 9104, 3, 7, 500000, 'cancelled');
buat_order($pdo, 9105, 1, 7, 999999, 'completed', '-40 days');
$pdo->exec("UPDATE customers SET name='Budi Santoso' WHERE id=1"); $pdo->exec("UPDATE customers SET name='Sari' WHERE id=2"); $pdo->exec("UPDATE customers SET name='Al' WHERE id=3");
kontributor_atur($pdo, 1, true); kontributor_atur($pdo, 2, true); kontributor_atur($pdo, 3, true);
$top = kontributor_top($pdo, 7);
$nama = array_column($top, 'nama');
cek('B1 urutan: total bulan ini, batal & bulan lalu tidak dihitung', isset($nama[0]) && $nama[0] === 'Sa*i', json_encode($top));
cek('B2 nama disamarkan', in_array('Bu********o', $nama, true) && in_array('A*', $nama, true), json_encode($nama));
cek('B3 maks 3', count($top) <= 3);
kontributor_atur($pdo, 2, false);
$top2 = array_column(kontributor_top($pdo, 7), 'nama');
cek('B4 customer yang sembunyi langsung hilang', !in_array('Sa*i', $top2, true) && count($top2) >= 1);
kontributor_atur($pdo, 2, true);
cek('B5 tidak ada nominal di hasil', !str_contains(json_encode(kontributor_top($pdo, 7)), '150000'));

/* C. galeri */
galeri_siap($pdo); $pdo->exec("DELETE FROM talent_foto WHERE talent_id = 7");
$t = $pdo->query("SELECT * FROM talents WHERE id = 7")->fetch(PDO::FETCH_ASSOC);
$utama = $t['photo_path']; if (!$utama) { $pdo->exec("UPDATE talents SET photo_path='assets/uploads/asli.jpg' WHERE id=7"); $t['photo_path'] = $utama = 'assets/uploads/asli.jpg'; $kosongkan = true; }
for ($i = 0; $i < 6; $i++) {
    $pdo->prepare('INSERT INTO talent_foto (talent_id, jalur, urutan, dibuat_pada) VALUES (7, ?, ?, NOW())')->execute(["assets/uploads/uji$i.jpg", $i]);
}
cek('C1 galeri_semua maks 5', count(galeri_semua($pdo, $t)) === 5);
cek('C2 sisa 0 saat penuh', galeri_sisa($pdo, $t) === 0);
$_FILES['x'] = ['error' => UPLOAD_ERR_OK, 'size' => 10, 'tmp_name' => '/tmp/none', 'name' => 'a.jpg'];
cek('C3 tambah ditolak saat penuh', !galeri_tambah($pdo, $t, 'x')['ok']);
$id0 = (int) $pdo->query("SELECT id FROM talent_foto WHERE talent_id=7 ORDER BY id LIMIT 1")->fetchColumn();
galeri_jadikan_utama($pdo, $t, $id0);
$t2 = $pdo->query("SELECT * FROM talents WHERE id = 7")->fetch(PDO::FETCH_ASSOC);
cek('C4 jadikan utama: tukar dengan foto utama lama', $t2['photo_path'] === 'assets/uploads/uji0.jpg' && $pdo->query("SELECT jalur FROM talent_foto WHERE id=$id0")->fetchColumn() === $utama);
cek('C5 hapus milik talent lain ditolak', !galeri_hapus($pdo, 999, $id0));
cek('C6 hapus milik sendiri', galeri_hapus($pdo, 7, $id0));
$pdo->prepare('UPDATE talents SET photo_path = ? WHERE id = 7')->execute([!empty($kosongkan) ? null : $utama]);
galeri_siap($pdo); $pdo->exec("DELETE FROM talent_foto WHERE talent_id = 7");

/* D. contoh suara maks 3 */
cs_siap($pdo);
$pdo->exec("DELETE FROM contoh_suara WHERE talent_id = 7");
foreach (['disetujui', 'disetujui', 'menunggu'] as $st) {
    $pdo->prepare("INSERT INTO contoh_suara (talent_id, berkas, durasi, ukuran, status, dibuat_pada) VALUES (7, ?, 20, 5000, ?, NOW())")->execute(['f' . random_int(1, 99999) . '.m4a', $st]);
}
$m = cs_milik($pdo, 7);
cek('D1 cs_milik daftar berisi 3', count($m['daftar']) === 3);
$tmp = tempnam('/tmp', 'cs'); file_put_contents($tmp, str_repeat('a', 4) . 'ftyp' . str_repeat('b', 5000));
$r = cs_kirim($pdo, 7, ['error' => UPLOAD_ERR_OK, 'tmp_name' => $tmp, 'size' => 5008], 20);
cek('D2 kirim ke-4 ditolak (atau gagal sebelum simpan)', !$r['ok']);
cek('D3 jumlah tetap 3', (int) $pdo->query("SELECT COUNT(*) FROM contoh_suara WHERE talent_id=7 AND status IN ('disetujui','menunggu')")->fetchColumn() === 3);
$idTarik = (int) $pdo->query("SELECT id FROM contoh_suara WHERE talent_id=7 AND status='disetujui' ORDER BY id LIMIT 1")->fetchColumn();
cs_tarik($pdo, 7, $idTarik);
cek('D4 tarik satu saja', (int) $pdo->query("SELECT COUNT(*) FROM contoh_suara WHERE talent_id=7 AND status IN ('disetujui','menunggu')")->fetchColumn() === 2);
$idTunggu = (int) $pdo->query("SELECT id FROM contoh_suara WHERE talent_id=7 AND status='menunggu'")->fetchColumn();
cs_tinjau($pdo, $idTunggu, 'setujui', 'uji');
cek('D5 setujui tidak mengganti yang lama', (int) $pdo->query("SELECT COUNT(*) FROM contoh_suara WHERE talent_id=7 AND status='disetujui'")->fetchColumn() === 2);
$pdo->exec("DELETE FROM contoh_suara WHERE talent_id = 7");

/* bersih */
$bersih();
echo "Lulus: $lulus\n"; if ($gagal) { echo "GAGAL:\n - " . implode("\n - ", $gagal) . "\n"; exit(1); }
