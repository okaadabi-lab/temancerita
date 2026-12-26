<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/orders.php';
require_once __DIR__ . '/includes/meta-pixel.php';

$pdo = temancerita_db();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('index.php#talents');
}

csrf_require();

$talentId = (int) ($_POST['talent_id'] ?? 0);
$serviceTypeAwal = ($_POST['service_type'] ?? 'online') === 'offline' ? 'offline' : 'online';
/* Aplikasi Android tidak melayani Rental Pacar Offline (8 Des 2026). */
if ($serviceTypeAwal === 'offline' && tc_aplikasi()) {
    flash_set('error', 'Rental Pacar belum tersedia di aplikasi.');
    redirect('index.php#talents');
}
$kembaliAwal = $serviceTypeAwal === 'offline' ? 'rental-offline.php' : 'index.php#talents';

/* Sejak 13 Okt 2026 memesan tidak lagi mewajibkan akun. Ada tiga macam
   pemesan, dan ketiganya berakhir di satu nomor customer_id yang sama supaya
   seluruh kode order, laporan, dan panel admin di belakangnya tidak perlu
   tahu bedanya.

   1. Customer yang masuk. Jalurnya persis seperti sebelumnya, termasuk
      kewajiban memverifikasi email.
   2. Talent yang masuk dan memesan talent lain. Sisi customer-nya dibuatkan
      otomatis dengan email dan sandi yang sama, jadi dia tidak perlu mendaftar
      ulang dan dashboardnya langsung jadi dua.
   3. Tamu. Cukup nama dan nomor WhatsApp. Dia tidak dapat potongan level,
      dan itu yang membuat ajakan membuat akun jadi masuk akal. */
$customer = current_customer($pdo);

if (!$customer) {
    $talentMasuk = current_talent($pdo);

    if ($talentMasuk) {
        $cid = customer_untuk_talent($pdo, $talentMasuk);
        if ($cid === null) {
            flash_set('error', 'Akun talentmu belum punya email yang bisa dipakai memesan. Hubungi admin lewat WhatsApp.');
            redirect($kembaliAwal);
        }
        $_SESSION['customer_id'] = $cid;
        $customer = current_customer($pdo);
    } else {
        $tamu = tamu_customer(
            $pdo,
            (string) ($_POST['tamu_nama'] ?? ''),
            (string) ($_POST['tamu_hp'] ?? ''),
            (string) ($_POST['tamu_email'] ?? '')
        );
        if (!$tamu['success']) {
            flash_set('error', implode(' ', $tamu['errors']));
            redirect($kembaliAwal);
        }
        /* Penanda ini yang nanti dipakai pesanan-dibuat.php untuk mengenali
           dia. Tidak pernah ikut di alamat halaman, jadi nomor order tetap
           tidak bisa dibuka orang lain dengan menebak. */
        $_SESSION['tamu_customer_id'] = (int) $tamu['customer_id'];
        $st = $pdo->prepare('SELECT * FROM customers WHERE id = ? LIMIT 1');
        $st->execute([(int) $tamu['customer_id']]);
        $customer = $st->fetch() ?: null;
    }
}

if (!$customer) {
    flash_set('error', 'Pesanannya belum bisa diproses. Coba lagi sebentar lagi.');
    redirect($kembaliAwal);
}

/* Verifikasi email hanya diminta dari akun sungguhan. Tamu tidak punya sandi
   dan belum tentu punya email, jadi memintanya cuma akan menghentikan
   pesanan yang sebenarnya sudah siap dibayar. */
if ((int) ($customer['tamu'] ?? 0) === 0 && (int) ($customer['is_verified'] ?? 1) !== 1) {
    flash_set('error', 'Verifikasi emailmu dulu sebelum bisa memesan. Cek kode yang kami kirim ke ' . $customer['email'] . '.');
    redirect('verify-otp.php?role=customer&email=' . urlencode($customer['email']));
}

/* Akun yang dibuat lewat Google belum punya nomor WhatsApp, padahal nomor
   itu yang dipakai admin mengabari soal pembayaran. Pesanannya ditahan
   sampai nomornya diisi, lalu dia dikembalikan ke halaman talent tadi. */
if ((int) ($customer['tamu'] ?? 0) === 0 && trim((string) ($customer['phone'] ?? '')) === '') {
    flash_set('error', 'Isi nomor WhatsApp dulu ya, supaya admin bisa mengabari soal pesananmu. Setelah itu pesan lagi.');
    redirect('lengkapi-akun.php?balik=' . rawurlencode($serviceTypeAwal === 'offline' ? 'rental-offline.php' : 'index.php#talents'));
}

$durationMinutes = (int) ($_POST['duration_minutes'] ?? 0);
$serviceType = $serviceTypeAwal;
$serviceCode = strtolower(trim((string) ($_POST['service_code'] ?? 'chat')));
$kembali = $kembaliAwal;

if ($talentId <= 0) {
    flash_set('error', 'Talent tidak ditemukan.');
    redirect($kembali);
}

$result = create_order($pdo, (int) $customer['id'], $talentId, $durationMinutes, $serviceType, $serviceCode);

if (!$result['success']) {
    flash_set('error', implode(' ', $result['errors']));
    redirect($kembali);
}

$stmt = $pdo->prepare('SELECT name FROM talents WHERE id = ?');
$stmt->execute([$talentId]);
$talent = $stmt->fetch();
$talentName = $talent ? $talent['name'] : 'talent';

/* Kanal yang membawa customer ini (Google, Instagram, dst) dicatat di order. */
try {
    require_once __DIR__ . '/includes/asal.php';
    asal_simpan($pdo, (int) $result['order_id']);
} catch (Throwable $tAsal) {
    // sengaja didiamkan, order tetap jalan
}

/* Penanda iklan disimpan ke baris ordernya sekarang, selagi browser customer
   masih ada. Purchase baru dikirim nanti waktu kamu konfirmasi pembayaran di
   panel, dan saat itu tidak ada lagi cara menyambungkan order ini ke iklan
   yang membawanya.

   Event InitiateCheckout juga dikirim dari server, bukan browser, karena
   setelah baris ini customer langsung dilempar ke WhatsApp tanpa sempat
   membuka satu halaman pun.

   Semuanya dibungkus try/catch: kalau Meta sedang bermasalah, yang boleh
   gagal cuma laporannya, bukan ordernya. */
try {
    pixel_simpan_penanda($pdo, (int) $result['order_id']);
    pixel_initiate_checkout($pdo, (int) $result['order_id']);
} catch (Throwable $tPixel) {
    // sengaja didiamkan, order tetap jalan
}

$stmt = $pdo->prepare('SELECT * FROM orders WHERE id = ?');
$stmt->execute([$result['order_id']]);
$order = $stmt->fetch();

/* Order tercatat sebagai "menunggu pembayaran". Talent belum melihat apa pun
   sampai admin mengonfirmasi uangnya masuk. Yang tidak dibayar dalam 24 jam
   ditutup otomatis. */
order_kedaluwarsa_otomatis($pdo, 24);

/* Dulu baris ini melempar browser langsung ke wa.me.

   Itu yang bikin tombol Lanjut ke WhatsApp terasa mati: ordernya masuk ke
   database, tapi lompatan ke alamat luar dari balasan server bisa dibatalkan
   browser, dan pengunjung tertinggal di halaman yang sama tanpa satu pun
   pesan. Dari sisi mereka kelihatan seperti tombolnya rusak, padahal ordernya
   sudah terbuat. Ada lima order hari ini yang ujungnya begitu.

   Sekarang pindahnya ke halaman sendiri, dan perpindahan ke WhatsApp
   dilakukan dengan menekan tautan. Tindakan yang datang dari jari pengunjung
   tidak pernah dibatalkan browser mana pun. */
redirect('pesanan-dibuat.php?id=' . (int) $result['order_id']);
