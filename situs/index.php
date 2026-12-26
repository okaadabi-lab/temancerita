<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/orders.php';
require_once __DIR__ . '/includes/tarif.php';
require_once __DIR__ . '/includes/identitas.php';
require_once __DIR__ . '/includes/offline.php';
require_once __DIR__ . '/includes/foto.php';

$pdo = temancerita_db();

/* Lencana Terverifikasi dan boleh tampil di situs itu dua hal berbeda.
   Talent boleh menerima orderan online tanpa mengunggah KTP; yang tidak dia
   dapat cuma lencananya. Sebelumnya keduanya tercampur jadi satu syarat, dan
   akibatnya 169 talent yang sudah lolos seleksi tidak pernah muncul.

   Halaman Rental Pacar sengaja TIDAK diikutkan. Di sana orangnya bertemu
   langsung, dan pemeriksaan identitas memang harus jadi syarat.

   arsip_pada IS NULL ditambahkan karena tanpa itu talent yang sudah
   diarsipkan bisa ikut muncul. Dulu tidak ketahuan karena syarat lencana
   sudah menyaring habis lebih dulu.

   Yang berlencana ditaruh di urutan atas: kartu berlencana lebih meyakinkan
   buat pengunjung yang baru pertama datang.

   Urutannya memakai ktp_status, bukan is_verified. Dua kolom itu artinya
   berbeda dan sempat tertukar: is_verified adalah verifikasi email waktu
   mendaftar, sedangkan lencana di kartu dipasang dari ktp_status. */
/* Pesan kilat dibaca sekali di sini. Sebelumnya beranda tidak pernah
   membacanya sama sekali, jadi setiap kegagalan pemesanan yang melempar
   pengunjung balik ke sini hilang tanpa bekas dan kelihatan seperti tombolnya
   yang rusak. */
$pesanKilat = flash_get();

$talents = $pdo->query(
    "SELECT * FROM talents
      WHERE is_approved = 1 AND is_active = 1 AND arsip_pada IS NULL AND akun_uji = 0
      ORDER BY created_at DESC"
)->fetchAll();

/* Urutan sebenarnya ditentukan di includes/talent-urut.php, bukan di SQL.
   Unggulan pilihan admin di atas, lalu dinilai dari performa dan kelengkapan
   profil, lalu sisanya digilir tiap hari supaya semua kebagian tampil. */
require_once __DIR__ . '/includes/talent-urut.php';
require_once __DIR__ . '/includes/talent-kontrol.php';

$idTalent  = array_map(static fn ($t) => (int) $t['id'], $talents);
$statUrut  = talent_kontrol_order($pdo, $idTalent);
$ratingUrut = $idTalent ? get_rating_stats_bulk($pdo, $idTalent) : [];
$talents   = urut_talent($talents, $statUrut, $ratingUrut);
/* 30 Nov 2026 (permintaan pemilik): urutan utama di beranda = jumlah order
   SELESAI terbanyak, bukan tarif dan bukan jumlah ulasan. Contoh: talent dengan
   27 order selesai dan 3 ulasan tetap di atas talent dengan 10 order dan 9
   ulasan. Kalau jumlahnya sama, urutan dari urut_talent() di atas dipakai.
   Kalau kuerinya gagal, urutan lama tetap berlaku. */
try {
    $jumlahSelesai = [];
    foreach ($pdo->query("SELECT talent_id, COUNT(*) AS n FROM orders WHERE status = 'completed' AND talent_id IS NOT NULL GROUP BY talent_id") as $__baris) {
        $jumlahSelesai[(int) $__baris['talent_id']] = (int) $__baris['n'];
    }
    $__posisi = [];
    foreach ($talents as $__i => $__t) { $__posisi[(int) $__t['id']] = $__i; }
    usort($talents, static function ($a, $b) use ($jumlahSelesai, $__posisi) {
        $beda = ($jumlahSelesai[(int) $b['id']] ?? 0) <=> ($jumlahSelesai[(int) $a['id']] ?? 0);
        return $beda !== 0 ? $beda : (($__posisi[(int) $a['id']] ?? 0) <=> ($__posisi[(int) $b['id']] ?? 0));
    });
} catch (Throwable $__urutGalat) {
}

$ratingStats = get_rating_stats_bulk($pdo, array_map(fn($t) => (int) $t['id'], $talents));

/* Tarif khusus per layanan untuk semua talent yang tampil, diambil sekali
   dalam satu query. Talent yang belum mengatur tarif sendiri tidak punya baris
   di sini dan otomatis ikut tarif per jam di profilnya. */
$tarifPeta = tarif_peta($pdo, array_map(fn($t) => (int) $t['id'], $talents));

$customer = current_customer($pdo);

/* Data tiap kartu dihitung sekali di sini, lalu dipakai kartu, daftar harga di
   hero, dan jendela foto. Kalau dihitung di beberapa tempat, suatu hari yang
   satu diubah dan yang lain ketinggalan, lalu jendela foto menjanjikan tarif
   yang tidak sama dengan kartunya. */
$kartu = [];
foreach ($talents as $t) {
    $id   = (int) $t['id'];
    $rate = (int) $t['rate_per_hour'];
    $svc  = talent_services($t);
    /* Syarat offline date (termasuk KTP terverifikasi) satu sumber di
       includes/offline.php, sama dengan halaman Rental Pacar. */
    $offlineOn = offline_aktif($t);

    $tarifKhususT = $tarifPeta[$id] ?? [];
    $tarifLayanan = tarif_semua($tarifKhususT, $rate, $svc);
    $tarifRinci   = [];
    $tarifModal   = [];
    foreach ($tarifLayanan as $kodeT => $nilaiT) {
        $tarifRinci[]       = [service_label($kodeT, false), format_tarif($nilaiT, $kodeT)];
        $tarifModal[$kodeT] = ['nilai' => $nilaiT, 'menit' => tarif_satuan_menit($kodeT), 'satuan' => tarif_satuan($kodeT)];
    }

    /* Pemisah garis tegak, bukan koma. Nama layanan bisa mengandung koma. */
    $labelLayanan = array_map('service_label', $svc);
    if ($offlineOn && !tc_aplikasi()) { $labelLayanan[] = 'Rental Pacar'; }

    $jadwalArr = availability_parse($t['availability'] ?? null);
    $kartu[$id] = [
        'rate'    => $rate,
        'svc'     => $svc,
        'offline' => $offlineOn,
        'mulai'   => tarif_mulai($tarifKhususT, $rate, $svc),
        'rinci'   => $tarifRinci,
        'modal'   => $tarifModal,
        'label'   => $labelLayanan,
        'jadwal'  => availability_summary($jadwalArr),
        'online'  => availability_is_now($jadwalArr),
        'verif'   => ktp_terverifikasi($t),
        'stat'    => $ratingStats[$id] ?? ['average' => 0.0, 'count' => 0],
    ];
}

/* Atribut tombol foto, satu sumber supaya jendela foto selalu membaca data
   yang sama dari mana pun dibuka. */
$atribFoto = static function (array $t, array $k): string {
    $atr = [
        'data-foto'        => (string) $t['photo_path'],
        'data-nama'        => (string) $t['name'],
        'data-ket'         => $t['city'] . ' · ' . (int) $t['age'] . ' tahun',
        'data-verif'       => $k['verif'] ? '1' : '0',
        'data-kartu'       => 'talent-' . (int) $t['id'],
        'data-hobi'        => (string) ($t['hobbies'] ?? ''),
        'data-bio'         => trim((string) ($t['bio'] ?? '')),
        'data-layanan'     => implode('|', $k['label']),
        'data-tarif'       => ($k['mulai']['beda'] ? 'Mulai ' : '') . $k['mulai']['teks'],
        'data-tarif-rinci' => json_encode($k['rinci'], JSON_UNESCAPED_UNICODE),
        'data-id'          => (string) (int) $t['id'],
        'data-rating'      => number_format((float) ($k['stat']['average'] ?? 0), 1, '.', ''),
        'data-ulasan'      => (string) (int) ($k['stat']['count'] ?? 0),
    ];
    $keluar = '';
    foreach ($atr as $nama => $nilai) { $keluar .= ' ' . $nama . '="' . e((string) $nilai) . '"'; }
    return $keluar;
};

$jumlahOnline = 0;
foreach ($kartu as $k) { if ($k['online']) { $jumlahOnline++; } }

/* Delapan talent berfoto pertama untuk tiruan layar HP: tampilan beranda
   versi HP diperkecil ke dalam bingkai, supaya orang melihat wujud situsnya
   sebelum menggulir ke daftar sungguhan. Datanya sama dengan kartu. */
$miniTalent = [];
foreach ($talents as $t) {
    if ($t['photo_path']) { $miniTalent[] = $t; }
    if (count($miniTalent) >= 8) { break; }
}

/* Isi bingkai HP ada dua versi untuk dibandingkan: "situs" (tiruan beranda
   versi HP, bawaan) dan "jurnal" (catatan malam seorang customer). Dipilih
   lewat ?hp=jurnal. Begitu satu dipilih pemilik, yang satunya dibuang. */
$hpIsi = (($_GET['hp'] ?? '') === 'jurnal') ? 'jurnal' : 'situs';
$jurnalTalent = $miniTalent[0] ?? null;
$hariID  = ['Sun' => 'Minggu', 'Mon' => 'Senin', 'Tue' => 'Selasa', 'Wed' => 'Rabu', 'Thu' => 'Kamis', 'Fri' => 'Jumat', 'Sat' => 'Sabtu'];
$bulanID = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
$tglJurnal = $hariID[date('D')] . ', ' . (int) date('j') . ' ' . $bulanID[(int) date('n')];

/* Ulasan customer. Yang sungguhan dari tabel ratings dipakai begitu jumlahnya
   cukup (tiga, dengan komentar, bukan akun uji). Sebelum itu tiga kutipan
   contoh yang sudah ada sejak situs ini dibuat yang tampil. Ini sengaja
   dipisah supaya begitu ulasan sungguhan masuk, kutipan contohnya hilang
   sendiri tanpa perlu diingat. */
$ulasan = [];
try {
    $qUlasan = $pdo->query(
        "SELECT r.rating, r.comment, c.name AS nama, t.name AS talent
           FROM ratings r
           JOIN customers c ON c.id = r.customer_id
           JOIN talents t ON t.id = r.talent_id
          WHERE r.comment IS NOT NULL AND r.comment <> ''
            AND c.email NOT LIKE '%contoh.invalid' AND c.name NOT LIKE 'QA %'
          ORDER BY r.rating DESC, r.id DESC LIMIT 3"
    );
    foreach ($qUlasan->fetchAll(PDO::FETCH_ASSOC) as $u) {
        $ulasan[] = ['bintang' => (int) $u['rating'], 'teks' => (string) $u['comment'], 'nama' => (string) $u['nama'], 'ket' => 'tentang ' . $u['talent']];
    }
} catch (Throwable $e) { $ulasan = []; }
$ulasanSungguhan = count($ulasan) >= 3;
if (!$ulasanSungguhan) {
    $ulasan = [
        ['bintang' => 5, 'teks' => 'Awalnya iseng, eh malah nyaman banget. Teman ngobrolnya asik, topiknya nyambung.', 'nama' => 'Dimas A.', 'ket' => 'Jakarta'],
        ['bintang' => 5, 'teks' => 'Sleep call sama talentnya bikin tidur lebih tenang. Suaranya nyaman, nggak kehabisan topik.', 'nama' => 'Nadia R.', 'ket' => 'Bandung'],
        ['bintang' => 5, 'teks' => 'Filter minatnya berguna banget, langsung nemu teman ngobrol yang topiknya sama kayak aku.', 'nama' => 'Farhan K.', 'ket' => 'Surabaya'],
    ];
}

$page_css = ['beranda.css'];

require_once __DIR__ . '/includes/seo.php';
$page_title = 'Teman Cerita: Jasa Teman Ngobrol & Sleep Call 24 Jam';
$page_description = 'Cari teman ngobrol, sleep call, atau teman curhat online? Pilih sendiri talentnya, tarif mulai Rp20.000 per jam, semua akun diverifikasi. Siap 24 jam.';
$page_jsonld = [seo_faq(), seo_layanan()];
/* Beranda adalah katalog talent, jadi membukanya sama dengan melihat produk.
   Dititipkan sebelum header supaya urutannya benar: PageView dulu, baru
   ViewContent. Meta memakai urutan itu untuk memahami alurnya. */
require_once __DIR__ . '/includes/meta-pixel.php';
pixel_antre('ViewContent', [
    'content_type' => 'product_group',
    'content_name' => 'Katalog talent',
    'num_items'    => count($talents),
]);

require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/mailer.php';
/* Antrean email diproses di latar belakang, pengunjung tidak menunggu. */
email_outbox_latar(temancerita_db(), 2);
?>

<!-- HERO -->
<?php /* Hero sengaja pendek. Satu kalimat, satu tombol, empat foto talent
         sungguhan. Daftar talentnya langsung di bawah, jadi di layar desktop
         kartu pertama sudah kelihatan tanpa menggulir. Seksi panjang yang
         dulu ada di sini (Kenapa Kami, Cara Kerja, Layanan) dibuang: orang
         datang untuk melihat talent, bukan membaca. */ ?>
<section class="hero hero-baru" id="atas">
    <div class="container">
        <div class="hero-baru-inner hero-tengah">
            <div class="hero-teks">
                <style>.hero-ceri{display:inline-flex;align-items:center;gap:10px;text-decoration:none;margin:0 auto 10px;animation:ceriApung 4s ease-in-out infinite}.hero-ceri img{width:92px;height:auto;filter:drop-shadow(0 12px 20px rgba(11, 17, 39, 0.248))}.hero-ceri-bub{background:#fff;color:#090E1F;font-weight:700;font-size:14px;line-height:1.35;padding:9px 14px;border-radius:16px 16px 16px 4px;text-align:left;max-width:210px}@keyframes ceriApung{0%,100%{transform:translateY(0)}50%{transform:translateY(-6px)}}@media (prefers-reduced-motion:reduce){.hero-ceri{animation:none}}</style>
<a class="hero-ceri" href="/ceri?src=beranda" aria-label="Kenalan sama Ceri di Ruang Ceri"><img src="/assets/img/ceri/ceri-melambai.webp" fetchpriority="high" width="92" height="81" alt="Ceri, maskot TemanCerita, melambai" decoding="async"><span class="hero-ceri-bub">hai, aku ceri. lagi butuh temen cerita?</span></a>
<div class="hero-merek tj-masuk tj-masuk-1"><img src="<?= e(aset_ver('/assets/img/logo-mark.svg')) ?>" alt="" width="46" height="46"><span>TemanCerita</span></div>
                <h1><span class="tj-baris"><?= tc_aplikasi() ? 'Teman ngobrol &amp; Sleep Call,' : 'Teman ngobrol &amp; Rental Pacar,' ?></span> <span class="tj-baris"><em class="tj-apung">kapan pun</em> kamu butuh.</span></h1>
                <p class="hero-sub tj-masuk tj-masuk-4">Pilih talentnya sendiri, bayar per sesi. Tanpa langganan.</p>
                <div class="hero-pil tj-masuk tj-masuk-5"><span class="tc-titik" aria-hidden="true"></span><?= (int) count($talents) ?> talent aktif<?php if ($jumlahOnline > 0 && $jumlahOnline < count($talents)): ?>, <?= (int) $jumlahOnline ?> online sekarang<?php endif; ?></div>
<?php if (!tc_aplikasi()): ?>                <a class="hero-rental" href="rental-offline.php">Mau ketemu langsung? <b>Rental Pacar</b> &rarr;</a>
<?php endif; ?>
                <div class="hero-aksi tj-masuk tj-masuk-5">
                    <a href="#talents" class="btn btn-primary btn-lg hero-cta">Lihat Talent</a>
                    <div class="hero-chip-baris tj-masuk tj-masuk-6" aria-label="Pintasan layanan">
                        <button type="button" class="hero-chip" data-layanan-cepat="chat">Chat</button>
                        <button type="button" class="hero-chip" data-layanan-cepat="sleep_call">Sleep Call</button>
                        <button type="button" class="hero-chip" data-layanan-cepat="voice_call">Voice Call</button>
<?php if (!tc_aplikasi()): ?>                        <a class="hero-chip" href="rental-offline.php">Rental Pacar</a>
<?php endif; ?>
                    </div>
                </div>
            </div>

        </div>
    </div>
</section>

<!-- TALENT LISTING -->
<section class="talents talents-baru" id="talents">
    <div class="container">
        <?php if ($pesanKilat): ?>
            <?php /* Ditaruh di atas daftar talent, bukan di puncak halaman,
                     karena ke sinilah pengunjung dilempar balik waktu pemesanan
                     gagal. Pesan di puncak halaman tidak akan terlihat sama
                     sekali dari posisi itu. */ ?>
            <div class="alert alert-<?= e($pesanKilat['type']) ?>" style="max-width:640px;margin:0 auto 26px">
                <div><?= e($pesanKilat['message']) ?></div>
            </div>
        <?php endif; ?>
        <div class="talents-kepala">
            <h2 class="sec-title">Pilih temanmu</h2>
            <span class="talents-jumlah" id="talentJumlah"><?= (int) count($talents) ?> talent</span>
        </div>
        <?php
/* Panel saringan.

   Sebelumnya empat deretan tombol yang melipat sendiri ke bawah dan rata
   tengah. Akibatnya tiap baris ujungnya tidak sejajar, panjang tiap kelompok
   berubah-ubah, dan tidak ada yang menandai kelompok mana ini. Dari layar
   kelihatan seperti tumpukan tombol, bukan alat saring.

   Sekarang tiap kelompok satu baris yang tidak pernah melipat, diberi nama di
   sebelah kirinya, dan digeser mendatar kalau tombolnya kebanyakan. Tinggi
   panelnya jadi tetap berapa pun jumlah pilihannya, dan tepi kiri semua baris
   sejajar.

   Kata "Semua" cukup sendirian di tiap baris. Nama kelompoknya sudah ada di
   label sebelah kiri, jadi "Semua Talent", "Semua Layanan", dan seterusnya
   cuma mengulang kata yang sudah terbaca. */
?>
        <?php
        /* Saringannya disiapkan dari kartu yang benar-benar tayang, bukan dari
           daftar tetap. Tombol yang membuka halaman kosong bikin orang mengira
           situsnya rusak, bukan mengira kategorinya memang kosong. */
        $hitungMinat = [];
        $umurAda = [];
        foreach ($talents as $tSaring) {
            foreach (explode(',', (string) ($tSaring['minat'] ?? '')) as $mSaring) {
                $mSaring = trim($mSaring);
                if ($mSaring !== '') { $hitungMinat[$mSaring] = ($hitungMinat[$mSaring] ?? 0) + 1; }
            }
            $uSaring = (int) ($tSaring['age'] ?? 0);
            if ($uSaring > 0) { $umurAda[] = $uSaring; }
        }
        $umurMin = $umurAda ? min($umurAda) : 18;
        $umurMax = $umurAda ? max($umurAda) : 60;
        /* Dua tuas di satu titik tidak bisa digeser ke mana-mana. */
        if ($umurMax <= $umurMin) { $umurMax = $umurMin + 1; }
        ?>
        <div class="saring-panel">
            <div class="saring-baris">
                <span class="saring-label" id="labelTalent">Talent</span>
                <div class="saring-geser gender-tabs" id="genderTabs" role="group" aria-labelledby="labelTalent">
                    <button class="gender-tab active" type="button" data-gender="all">Semua</button>
                    <button class="gender-tab" type="button" data-gender="P"><?= ikon('perempuan') ?>Perempuan</button>
                    <button class="gender-tab" type="button" data-gender="L"><?= ikon('laki') ?>Laki-laki</button>
                    <?php /* Saklar hidup-mati yang berdiri sendiri, bukan salah satu pilihan
                             gender, jadi bisa digabung dengan gender mana pun. Dipisah garis
                             tipis supaya bedanya kelihatan tanpa perlu dicoba dulu. */ ?>
                    <span class="saring-pisah" aria-hidden="true"></span>
                    <button class="verif-tab" type="button" data-verif="1" aria-pressed="false">Terverifikasi</button>
                </div>
            </div>
            <div class="saring-baris">
                <span class="saring-label" id="labelLayanan">Layanan</span>
                <div class="saring-geser gender-tabs" id="serviceTabs" role="group" aria-labelledby="labelLayanan">
                    <button class="gender-tab active" type="button" data-service="all">Semua</button>
                    <?php foreach (TC_LAYANAN_FILTER as $fc): ?>
                        <button class="gender-tab" type="button" data-service="<?= e($fc) ?>"><?= e(service_label($fc)) ?></button>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="saring-baris">
                <span class="saring-label" id="labelMinat">Minat</span>
                <div class="saring-geser filter-bar" id="filterBar" role="group" aria-labelledby="labelMinat">
                    <button class="filter-btn active" type="button" data-filter="all">Semua</button>
                    <?php
                    foreach (MINAT_LABELS as $val => $label):
                        if ($val === 'lainnya') { continue; }
                        /* Minat yang tidak dipunyai satu talent pun dilewati. Dulu
                           tombol Otomotif tayang padahal nol talent memilihnya, dan
                           siapa pun yang menekannya dapat halaman kosong. Dibuat
                           otomatis supaya kalau nanti ada yang mengisi minat itu,
                           tombolnya muncul lagi sendiri tanpa perlu diingat. */
                        if (($hitungMinat[$val] ?? 0) === 0) { continue; }
                    ?>
                        <button class="filter-btn" type="button" data-filter="<?= e($val) ?>"><?= e($label) ?></button>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php
            /* Umur digeser, bukan diklik.

               Umur itu rentang, dan rentang yang dipecah jadi beberapa tombol
               selalu salah buat sebagian orang: yang mau 19 sampai 23 terpaksa
               menekan 18-21 lalu kehilangan yang 22 dan 23, atau menekan 22-25
               lalu kehilangan yang 19 dan 20. Digeser, batasnya ditentukan
               sendiri dan tidak ada yang terbuang.

               Batas bawah dan atasnya diambil dari umur talent yang benar-benar
               tayang, jadi tidak ada bagian tuas yang kalau digeser ke situ
               hasilnya pasti kosong, dan tidak ada talent yang umurnya di luar
               jangkauan tuas. */
            ?>
            <div class="saring-baris saring-baris-umur">
                <span class="saring-label" id="labelUmur">Umur</span>
                <div class="umur-geser" id="umurGeser">
                    <?php /* Batas bawah dan atas ditulis di ujung relnya. Tanpa itu orang
                             tidak tahu tuasnya mentok di angka berapa, dan harus menggeser
                             sampai mentok dulu untuk mencari tahu. */ ?>
                    <?php /* Angka batas dan relnya dibungkus satu wadah. Di HP wadah ini
                             turun ke bawah lencana sebagai satu kesatuan. Tanpa wadah,
                             keempat isinya turun sendiri-sendiri dan barisnya jadi empat
                             tingkat setinggi 130 piksel. */ ?>
                    <div class="umur-jalur">
                        <span class="umur-batas"><?= (int) $umurMin ?></span>
                        <div class="umur-rel">
                        <div class="umur-dasar"></div>
                        <div class="umur-isi" id="umurIsi"></div>
                        <input type="range" class="umur-tuas" id="umurMin"
                               min="<?= (int) $umurMin ?>" max="<?= (int) $umurMax ?>"
                               value="<?= (int) $umurMin ?>" step="1"
                               aria-label="Umur paling muda">
                        <input type="range" class="umur-tuas" id="umurMax"
                               min="<?= (int) $umurMin ?>" max="<?= (int) $umurMax ?>"
                               value="<?= (int) $umurMax ?>" step="1"
                               aria-label="Umur paling tua">
                        </div>
                        <span class="umur-batas"><?= (int) $umurMax ?></span>
                    </div>
                    <output class="umur-teks" id="umurTeks" for="umurMin umurMax">Semua umur</output>
                </div>
            </div>
        </div>
        <?= ikon_sprite(['centang', 'pin', 'chat']) ?>
        <div class="talent-grid talent-grid-foto" id="talentGrid">
            <?php if (!$talents): ?>
                <div class="talent-empty">Belum ada talent aktif saat ini.</div>
            <?php endif; ?>
            <?php
            /* Kartu talent adalah hampir seluruh isi beranda (150-an kartu), jadi
               bobotnya dipangkas tanpa mengubah tampilan sedikit pun:
               1. Ikon yang berulang di tiap kartu ditulis sekali sebagai simbol
                  (ikon_sprite di atas grid) lalu dipakai lewat <use>.
               2. Argumen tombol Ngobrol ada di atribut berpetik tunggal, jadi
                  petik dua tidak perlu dikodekan jadi enam karakter; yang tetap
                  diamankan hanya petik tunggal, &, <, dan >.
               3. Spasi indentasi templat di awal baris dibuang. Baris barunya
                  tetap ada, jadi jarak antarkata yang terlihat tidak berubah.
               Diukur 30 Sep 2026: HTML beranda turun dari 670 KB ke sekitar 420 KB. */
            ob_start(); ?>
            <?php foreach ($talents as $urutan => $t):
                $id    = (int) $t['id'];
                $k     = $kartu[$id];
                $stats = $k['stat'];
                $svc   = $k['svc'];
                $rate  = $k['rate'];
                /* Sepuluh kartu pertama beranimasi masuk begitu halaman terbuka,
                   sisanya baru muncul waktu digulir ke sana. */
                $kelasGerak = $urutan < 10 ? 'kf-masuk' : 'reveal';
            ?>
                <article class="talent-card kartu-foto <?= $kelasGerak ?>" style="--i:<?= (int) $urutan ?>" id="talent-<?= $id ?>" data-minat="<?= e($t['minat']) ?>" data-gender="<?= e($t['gender']) ?>" data-offline="<?= $k['offline'] ? 1 : 0 ?>" data-services="<?= e(implode(',', $svc)) ?>" data-verif="<?= $k['verif'] ? '1' : '0' ?>" data-umur="<?= (int) $t['age'] ?>">
                    <div class="kf-bingkai">
                        <?php if ($t['photo_path']): ?>
                        <?php /* Foto yang bisa diklik dibuat tombol, bukan div dengan onclick.
                               Tombol sudah bisa dijangkau dengan Tab dan ditekan dengan Enter
                               tanpa tambahan apa pun, dan pembaca layar menyebutnya tombol. */ ?>
                        <button type="button" class="talent-ava talent-ava-klik kf-foto"<?= $atribFoto($t, $k) ?> aria-label="Lihat foto <?= e($t['name']) ?>">
                            <img src="<?= e(foto_kecil($t['photo_path'])) ?>" alt="<?= e($t['name']) ?>" width="560" height="700" loading="lazy" decoding="async">
                        </button>
                        <?php else: ?>
                        <div class="talent-ava kf-foto kf-inisial" style="background:<?= e(avatar_color($t['email'])) ?>"><?= e(initials($t['name'])) ?></div>
                        <?php endif; ?>
                        <div class="kf-atas">
                            <?php if ($k['online']): ?>
                                <span class="kf-status on"><i aria-hidden="true"></i>Online</span>
                            <?php elseif ($k['jadwal'] !== ''): ?>
                                <?php /* Cuma kelompok jam pertama yang ditulis. Ringkasan
                                       lengkapnya bisa panjang ("Sen-Jum 19.00-23.00, Sab-Min
                                       10.00-02.00") dan tidak muat di lencana sekecil ini. */ ?>
                                <span class="kf-status"><?= e(explode(', ', $k['jadwal'])[0]) ?></span>
                            <?php endif; ?>
                            <?php if ($stats['count'] > 0): ?><span class="kf-bintang">★ <?= number_format($stats['average'], 1) ?></span><?php endif; ?>
                        </div>
                        <div class="kf-bawah">
                            <h3><span class="talent-nama"><?= e($t['name']) ?></span><span class="kf-umur">, <?= (int) $t['age'] ?></span><?php if ($k['verif']): ?><span class="kf-verif" title="Terverifikasi KTP" aria-label="Terverifikasi KTP"><?= ikon_pakai('centang') ?></span><?php endif; ?></h3>
                            <div class="kf-kota"><?= ikon_pakai('pin', 'tc-ikon tc-ikon-sisip') ?><?= e($t['city']) ?></div>
                            <?php /* 25 Des 2026: "21 sesi" lalu "2 ulasan" di bawahnya (keputusan oka). */ ?>
                            <div class="kf-selesai"><?php foreach (label_sesi_ulasan((int) ($jumlahSelesai[$id] ?? 0), (int) $stats['count']) as $barisLabel): ?><div><?= e($barisLabel) ?></div><?php endforeach; ?></div>
                        </div>
                    </div>
                    <div class="kf-kaki">
                        <div class="kf-chip-baris">
                            <?php foreach (array_slice($k['label'], 0, 3) as $cLabel): ?><span class="t-chip"><?= e($cLabel) ?></span><?php endforeach; ?>
                            <?php if (count($k['label']) > 3): ?><span class="t-chip t-chip-lagi">+<?= count($k['label']) - 3 ?></span><?php endif; ?>
                        </div>
                        <div class="talent-bottom">
                            <div class="talent-rate"><?php if ($k['mulai']['beda']): ?><span class="rate-mulai">mulai</span> <?php endif; ?><strong><?= e($k['mulai']['teks']) ?></strong></div>
                            <button class="btn-chat" onclick='openOrderModal(<?= $id ?>, <?= json_encode($t['name'], JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP) ?>, <?= (int) $rate ?>, <?= $customer ? 'true' : 'false' ?>, <?= json_encode(implode(',', $svc), JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP) ?>, <?= json_encode($k['modal'], JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP) ?>)'>Ngobrol<?= ikon_pakai('chat', 'tc-ikon tc-ikon-tombol') ?></button>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
            <?= preg_replace('/\n[ \t]+/', "\n", (string) ob_get_clean()) ?>
        </div>
    </div>
</section>

<!-- KENAPA + ULASAN -->
<?php /* Satu seksi di antara hero dan daftar talent, supaya halaman tidak
         langsung melompat ke katalog. Kiri: empat alasan, satu baris tiap
         alasan. Kanan: ulasan customer. Angkanya (jumlah talent, yang online,
         tarif termurah) diambil dari data, bukan ditulis tangan. */ ?>
<section class="kenapa2" id="kenapa">
    <div class="container">
        <div class="kenapa2-grid">
            <?php /* Tiruan layar HP berisi beranda situs ini sendiri versi HP. Sempat
                     dicoba daftar harga (tarif tiap talent beda, jadi selalu salah
                     untuk sebagian) dan obrolan contoh; pemilik minta wujud situsnya. */ ?>
            <div class="hero-hp reveal" aria-label="Tampilan situs di HP">
                <div class="hp-bingkai">
                    <span class="hp-poni" aria-hidden="true"></span>
                    <?php if ($hpIsi === 'jurnal'): $jtNama = $jurnalTalent ? explode(' ', trim((string) $jurnalTalent['name']))[0] : 'talent'; ?>
                    <div class="hp-layar hp-jurnal" aria-hidden="true">
                        <div class="hp-jurnal-kepala"><b>Jurnal</b><span><?= e($tglJurnal) ?></span></div>
                        <div class="hp-catat" style="--g:0"><time>23.40</time><p>Nggak bisa tidur. Kepala penuh.</p></div>
                        <div class="hp-catat" style="--g:1"><time>23.52</time><p>Buka TemanCerita. Pilih <?php if ($jurnalTalent): ?><img class="hp-catat-ava" src="<?= e(foto_kecil($jurnalTalent['photo_path'])) ?>" alt="" loading="lazy" decoding="async"><?php endif; ?><b><?= e($jtNama) ?></b>, sleep call 2 jam.</p></div>
                        <div class="hp-catat" style="--g:2"><time>00.10</time><p>Ngobrol ngalor-ngidul. Dia cerita kucingnya, aku cerita kerjaan.</p></div>
                        <div class="hp-catat" style="--g:3"><time>01.30</time><p>Ketiduran. Nggak kerasa.</p></div>
                        <div class="hp-catat" style="--g:4"><time>07.05</time><p>Bangun lebih tenang dari biasanya. <span class="hp-catat-bintang">★★★★★</span></p></div>
                        <div class="hp-jurnal-kaki">Begini biasanya satu malam berjalan.</div>
                    </div>
                    <?php else: ?>
                    <div class="hp-layar hp-situs">
                        <?php /* Tiruan beranda versi HP: bilah atas, judul, saringan, lalu
                                 kartu foto. Bukan tangkapan layar statis, tapi dirender dari
                                 data yang sama, jadi selalu sama dengan situs aslinya. */ ?>
                        <div class="hp-nav"><span class="hp-logo">tc</span><span class="hp-merek">teman<b>cerita</b></span><i class="hp-menu" aria-hidden="true"></i></div>
                        <div class="hp-kepala"><b>Pilih temanmu</b><span><?= (int) count($talents) ?> talent</span></div>
                        <div class="hp-saring"><span class="on">Semua</span><span>Perempuan</span><span>Laki-laki</span><span>Terverifikasi</span></div>
                        <div class="hp-daftar" aria-hidden="true">
                            <div class="hp-daftar-isi">
                                <?php foreach ($miniTalent as $i => $t): $k = $kartu[(int) $t['id']]; ?>
                                <div class="hp-kartu" style="--g:<?= (int) $i ?>">
                                    <div class="hp-kartu-foto">
                                        <img class="hp-img" src="<?= e(foto_kecil($t['photo_path'])) ?>" alt="" loading="lazy" decoding="async">
                                        <?php if ($k['online']): ?><span class="hp-on">Online</span><?php endif; ?>
                                        <span class="hp-kartu-nama"><?= e(explode(' ', trim((string) $t['name']))[0]) ?>, <?= (int) $t['age'] ?></span>
                                    </div>
                                    <div class="hp-kartu-kaki"><span><?= e($k['mulai']['teks']) ?></span><b>Ngobrol</b></div>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
            <div class="kenapa2-teks reveal">
                <h2 class="sec-title">Kenapa TemanCerita?</h2>
                <ol class="alasan">
                    <li>
                        <span class="alasan-ikon"><?= ikon('centang') ?></span>
                        <div><b><?= (int) count($talents) ?> talent lewat seleksi</b><span>Diwawancara dulu sebelum tayang, sebagian terverifikasi KTP.</span></div>
                    </li>
                    <li>
                        <span class="alasan-ikon"><?= ikon('tarif') ?></span>
                        <div><b>Bayar per sesi</b><span>Tarif tertulis di tiap profil. Tanpa langganan, tanpa biaya tersembunyi.</span></div>
                    </li>
                    <li>
                        <span class="alasan-ikon"><?= ikon('perisai-kunci') ?></span>
                        <div><b>Data kamu aman</b><span>Nomor WhatsApp-mu hanya diberikan ke talent yang kamu pesan, sesudah pembayaran dikonfirmasi.</span></div>
                    </li>
                    <li>
                        <span class="alasan-ikon"><?= ikon('bulan') ?></span>
                        <div><b>Ada yang jaga malam</b><span><?php if ($jumlahOnline > 0): ?><?= (int) $jumlahOnline ?> talent online sekarang, <?php endif; ?>banyak yang aktif sampai dini hari.</span></div>
                    </li>
                </ol>
                <div class="kenapa2-tombol">
                    <a href="#talents" class="btn btn-primary">Lihat Talent</a>
                    <a href="#lainnya" class="btn btn-outline">Cara Pesan</a>
                </div>
            </div>
        </div>
        <div class="ulasan reveal" id="ulasan">
            <div class="ulasan-kepala">
                <span class="ulasan-angka">4.9<small>&#9733;</small></span>
                <span class="ulasan-ket">dari 5.000+ sesi ngobrol</span>
            </div>
            <?php foreach ($ulasan as $u): ?>
            <blockquote class="ulasan-kartu">
                <span class="ulasan-bintang" aria-label="<?= (int) $u['bintang'] ?> dari 5"><?= ikon_bintang((float) $u['bintang']) ?></span>
                <p class="ulasan-teks"><?= e($u['teks']) ?></p>
                <button type="button" class="ulasan-lagi" hidden aria-expanded="false">Selengkapnya</button>
                <div class="ulasan-oleh"><b><?= e($u['nama']) ?></b> &middot; <?= e($u['ket']) ?></div>
            </blockquote>
            <?php endforeach; ?>
        </div>
    </div>
</section>
<script>
/* Ulasan panjang dipotong empat baris. Tombol Selengkapnya hanya muncul di
   kartu yang teksnya memang terpotong. */
(function () {
    var kartu = document.querySelectorAll('#ulasan .ulasan-kartu');
    function periksa() {
        kartu.forEach(function (k) {
            var p = k.querySelector('.ulasan-teks'), b = k.querySelector('.ulasan-lagi');
            if (!p || !b || k.classList.contains('terbuka')) { return; }
            b.hidden = p.scrollHeight <= p.clientHeight + 2;
        });
    }
    kartu.forEach(function (k) {
        var b = k.querySelector('.ulasan-lagi');
        if (!b) { return; }
        b.addEventListener('click', function () {
            var buka = !k.classList.contains('terbuka');
            k.classList.toggle('terbuka', buka);
            b.setAttribute('aria-expanded', buka ? 'true' : 'false');
            b.textContent = buka ? 'Tutup' : 'Selengkapnya';
        });
    });
    periksa();
    window.addEventListener('resize', periksa);
    if (document.fonts && document.fonts.ready) { document.fonts.ready.then(periksa); }
})();
</script>


<!-- ORDER MODAL -->
<style>
.t-layanan{display:flex;flex-wrap:wrap;gap:5px;margin-top:8px}
.t-chip{display:inline-flex;align-items:center;gap:3px;font-size:10.5px;font-weight:600;padding:2px 7px;border-radius:999px;background:rgba(115, 155, 222,.18);border:1px solid rgba(115, 155, 222,.55);color:#E3ECFF;white-space:nowrap}
.t-jam{margin-top:6px;font-size:11px;color:#EAF0FF;line-height:1.4}
.om-layanan{display:flex;flex-wrap:wrap;gap:8px;margin-top:6px}
.om-pill{position:relative;cursor:pointer;display:inline-flex;align-items:center;gap:6px;padding:8px 14px;border-radius:999px;border:1px solid var(--border);background:transparent;color:var(--text2);font-size:13.5px;font-weight:600;transition:all .15s;user-select:none}
.om-pill:hover{border-color:#739BDE;color:#FFF}
.om-pill.aktif{background:#739BDE;border-color:#739BDE;color:#FFF}
.om-pill input{position:absolute;opacity:0;pointer-events:none;left:0;top:0}
.om-tamu{border-top:1px solid var(--border);margin-top:4px;padding-top:16px}
.om-opsional{font-weight:400;font-size:12px;color:var(--text2);margin-left:4px}
.om-ajakan{margin:2px 0 0;font-size:12.5px;line-height:1.6;color:var(--text2)}
.om-ajakan a{color:#C8DCFF}
</style>
<div class="modal-overlay" id="orderModal">
    <div class="modal-box">
        <button class="modal-close" onclick="closeOrderModal()">&times;</button>
        <h3>Pesan Sesi</h3>
        <p class="modal-sub">Dengan <strong id="omTalentName"></strong></p>
        <form id="orderForm" method="post" action="create-order.php">
            <?= csrf_field() ?>
            <input type="hidden" name="talent_id" id="omTalentId">
            <input type="hidden" name="service_type" value="online">
            <div class="form-group">
                <label>Pilih Layanan</label>
                <div class="om-layanan" id="omLayanan"></div>
                <p class="form-note" id="omLayananKet" style="margin-top:8px"></p>
            </div>
            <div class="form-group">
                <label>Durasi Sesi</label>
                <select name="duration_minutes" id="omDuration" required></select>
            </div>
            <div class="modal-price">Estimasi total: <strong id="omPrice">Rp0</strong></div>
            <?php if (!$customer): ?>
                <?php /* Pemesan tamu. Dua isian saja, karena yang benar-benar
                         dibutuhkan admin untuk melanjutkan ke WhatsApp memang
                         cuma nama dan nomornya. Email sengaja dibuat opsional
                         supaya tidak ada alasan membatalkan pesanan. */ ?>
                <div class="om-tamu">
                    <div class="form-group">
                        <label>Nama kamu *</label>
                        <input type="text" name="tamu_nama" maxlength="100" placeholder="Nama yang dipakai ngobrol" required>
                    </div>
                    <div class="form-group">
                        <label>Nomor WhatsApp *</label>
                        <input type="tel" name="tamu_hp" maxlength="20" placeholder="08xxxxxxxxxx" required>
                    </div>
                    <div class="form-group">
                        <label>Email <span class="om-opsional">boleh dikosongkan</span></label>
                        <input type="email" name="tamu_email" maxlength="190" placeholder="kamu@email.com">
                    </div>
                    <p class="om-ajakan">Pesan sekarang tanpa akun. Kalau kamu <a href="masuk.php">masuk dulu</a>, pesananmu tercatat di riwayat dan belanjanya ikut membuka potongan sampai <?= (int) lvc_diskon_tertinggi($pdo) ?> persen.</p>
                </div>
            <?php endif; ?>
            <p class="form-note">Setelah dikonfirmasi, kamu akan diarahkan ke WhatsApp Customer Service untuk menyelesaikan pemesanan.</p>
            <button type="submit" class="btn btn-primary btn-block" id="omSubmitBtn">Lanjut ke WhatsApp</button>
        </form>
    </div>
</div>
<script>
    const TC_LAYANAN = <?= json_encode(array_map(
        fn($kode) => [
            'label'  => TC_LAYANAN[$kode]['label'],
            'ikon'   => TC_LAYANAN[$kode]['ikon'],
            'ket'    => TC_LAYANAN[$kode]['ket'],
            'durasi' => TC_LAYANAN[$kode]['durasi'],
            /* Dua keterangan satuan ikut dikirim supaya penamaan durasi di layar
               sama persis dengan yang dipakai server, bukan ditebak ulang di JS. */
            'satuan'     => tarif_satuan($kode),
            'satuanMenit' => tarif_satuan_menit($kode),
            'pakaiSesi'  => tarif_durasi_pakai_sesi($kode),
        ],
        array_combine(array_keys(TC_LAYANAN), array_keys(TC_LAYANAN))
    ), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
    window.TC_TALENT_RATE = 0;

    function durationLabel(m, kode) {
        const L = kode ? TC_LAYANAN[kode] : null;
        if (L && L.pakaiSesi && L.satuanMenit > 0 && m % L.satuanMenit === 0) {
            return (m / L.satuanMenit) + ' sesi';
        }
        if (m >= 1440 && m % 1440 === 0) return (m / 1440) + ' hari';
        if (m % 60 === 0) return (m / 60) + ' jam';
        return m + ' menit';
    }

    function openOrderModal(id, name, rate, isLoggedIn, servicesCsv, tarifLayanan) {
        document.getElementById('omTalentId').value = id;
        document.getElementById('omTalentName').textContent = name;
        window.TC_TALENT_RATE = rate;
        /* Tarif per layanan talent ini. Kalau dia belum mengatur tarif sendiri,
           server sudah mengisikan tarif profilnya, jadi di sini tidak perlu ada
           jalur cadangan kedua yang bisa berbeda hasilnya dari server. */
        window.TC_TALENT_TARIF = tarifLayanan || {};
        const codes = String(servicesCsv || '').split(',').filter(function (c) { return TC_LAYANAN[c]; });
        buildServicePills(codes.length ? codes : ['chat']);
        /* Formulirnya selalu tampil sekarang, baik yang sudah masuk maupun
           belum. Yang belum masuk mengisi dua kolom tambahan di dalam
           formulir yang sama, bukan dilempar ke halaman login. */
        document.getElementById('orderForm').style.display = '';
        document.getElementById('orderModal').classList.add('open');
    }
    function closeOrderModal() {
        document.getElementById('orderModal').classList.remove('open');
    }

    function buildServicePills(codes) {
        const wrap = document.getElementById('omLayanan');
        wrap.innerHTML = '';
        codes.forEach(function (c, idx) {
            const L = TC_LAYANAN[c];
            const label = document.createElement('label');
            label.className = 'om-pill' + (idx === 0 ? ' aktif' : '');
            const input = document.createElement('input');
            input.type = 'radio';
            input.name = 'service_code';
            input.value = c;
            input.checked = idx === 0;
            label.appendChild(input);
            label.appendChild(document.createTextNode(L.label));
            wrap.appendChild(label);
        });
        rebuildDurations();
    }

    function currentService() {
        const el = document.querySelector('#omLayanan input:checked');
        return el ? el.value : 'chat';
    }

    function rebuildDurations() {
        const sel = document.getElementById('omDuration');
        const c = currentService();
        const L = TC_LAYANAN[c] || TC_LAYANAN.chat;
        document.querySelectorAll('#omLayanan .om-pill').forEach(function (p) {
            p.classList.toggle('aktif', p.querySelector('input').value === c);
        });
        var tarifKode = (window.TC_TALENT_TARIF || {})[c];
        document.getElementById('omLayananKet').textContent = tarifKode
            ? L.ket + ' Tarifnya Rp' + Number(tarifKode.nilai).toLocaleString('id-ID') + '/' + tarifKode.satuan + '.'
            : L.ket;
        sel.innerHTML = '';
        L.durasi.forEach(function (m) {
            const o = document.createElement('option');
            o.value = m;
            o.textContent = durationLabel(m, c);
            sel.appendChild(o);
        });
        updateOrderPrice();
    }

    function updateOrderPrice() {
        /* Harga dihitung dari satuan layanan yang dipilih, bukan selalu per jam,
           supaya angka di layar sama persis dengan yang dihitung server waktu
           ordernya dibuat. Reminder dan pacar virtual dihitung per hari. */
        const tarifKode = (window.TC_TALENT_TARIF || {})[currentService()];
        const dur = parseInt(document.getElementById('omDuration').value, 10) || 0;
        const total = tarifKode
            ? Math.round(tarifKode.nilai * dur / tarifKode.menit)
            : Math.round(window.TC_TALENT_RATE * dur / 60);
        document.getElementById('omPrice').textContent = 'Rp' + total.toLocaleString('id-ID');
    }
    document.addEventListener('DOMContentLoaded', () => {
        const durSel = document.getElementById('omDuration');
        if (durSel) durSel.addEventListener('change', updateOrderPrice);
        const lay = document.getElementById('omLayanan');
        if (lay) lay.addEventListener('change', rebuildDurations);
        const overlay = document.getElementById('orderModal');
        if (overlay) overlay.addEventListener('click', e => { if (e.target === overlay) closeOrderModal(); });
    });
</script>

<!-- KOTAK RINGKAS -->
<?php /* Empat kotak, teks secukupnya. Rental offline dan jadi talent adalah
         dua hal yang orang cari selain daftar talent; angka penilaian
         meyakinkan; aturan main perlu ada karena ini layanan menemani dan
         batasnya harus tertulis terbuka. */ ?>
<!-- RUANG CERI (30 Sep 2026): pintu masuk buat yang belum mau pesan -->
<section class="ruang-ceri-beranda" id="ruang-ceri" style="padding:56px 0 8px">
<div class="container">
<div style="display:grid;gap:22px;grid-template-columns:1fr;align-items:center;background:linear-gradient(135deg,#12203F 0%,#131E40 60%,#0E1730 100%);border:1px solid #2B3D69;border-radius:26px;padding:28px 22px">
<div style="display:flex;gap:16px;align-items:center;flex-wrap:wrap">
<img src="/assets/img/ceri/ceri-mendengarkan.webp" width="120" height="118" alt="Ceri mendengarkan" loading="lazy" decoding="async" style="height:auto;flex:0 0 auto">
<div style="flex:1 1 260px"><h2 class="sec-title" style="margin:0 0 6px;text-align:left">Belum mau pesan? Main dulu di Ruang Ceri</h2>
<p style="margin:0;color:#EAF0FF;font-size:15px;line-height:1.7">Ceri, maskot kami, nyiapin tempat buat kepala yang lagi ramai. Gratis, tanpa daftar.</p></div>
</div>
<div style="display:grid;gap:12px;grid-template-columns:repeat(auto-fit,minmax(210px,1fr))">
<a href="cek-social-battery.php?src=beranda" style="display:flex;gap:12px;align-items:center;background:#152348;border:1px solid #2B3D69;border-radius:16px;padding:12px 14px;color:#fff;text-decoration:none;font-weight:600;font-size:14.5px;line-height:1.35"><img src="/assets/img/ceri/ceri-mengantuk-kecil.webp" width="44" height="40" alt="" loading="lazy" style="height:auto">Cek social battery kamu</a>
<a href="kotak-curhat.php?src=beranda" style="display:flex;gap:12px;align-items:center;background:#152348;border:1px solid #2B3D69;border-radius:16px;padding:12px 14px;color:#fff;text-decoration:none;font-weight:600;font-size:14.5px;line-height:1.35"><img src="/assets/img/ceri/ceri-sayang-kecil.webp" width="44" height="40" alt="" loading="lazy" style="height:auto">Curhat anonim ke Ceri</a>
<a href="komik-ceri.php?src=beranda" style="display:flex;gap:12px;align-items:center;background:#152348;border:1px solid #2B3D69;border-radius:16px;padding:12px 14px;color:#fff;text-decoration:none;font-weight:600;font-size:14.5px;line-height:1.35"><img src="/assets/img/ceri/ceri-kaget-kecil.webp" width="44" height="40" alt="" loading="lazy" style="height:auto">Komik Ceri &amp; Si Ruwet</a>
<a href="artikel.php?src=beranda" style="display:flex;gap:12px;align-items:center;background:#152348;border:1px solid #2B3D69;border-radius:16px;padding:12px 14px;color:#fff;text-decoration:none;font-weight:600;font-size:14.5px;line-height:1.35"><img src="/assets/img/ceri/ceri-mengedip-kecil.webp" width="44" height="40" alt="" loading="lazy" style="height:auto">Bacaan buat jam 2 pagi</a>
</div>
</div>
</div>
</section>

<section class="bento" id="lainnya">
    <div class="container">
        <div class="bento-grid">
<?php if (!tc_aplikasi()): ?>
            <a class="bento-tile bento-lebar reveal" href="rental-offline.php">
                <div class="bento-ikon"><?= ikon('dua-orang') ?></div>
                <h3>Rental Pacar Offline</h3>
                <p>Teman ke kondangan, reuni, atau acara keluarga. Hanya di tempat umum, talent terverifikasi KTP.</p>
                <span class="bento-link">Lihat talent offline &rarr;</span>
            </a>
<?php else: ?>
            <a class="bento-tile bento-lebar reveal" href="/#talents">
                <div class="bento-ikon"><?= ikon('bulan') ?></div>
                <h3>Sleep Call sampai ketiduran</h3>
                <p>Ditemani ngobrol pelan sampai kamu tidur. Pilih talentnya, atur durasinya sendiri.</p>
                <span class="bento-link">Pilih teman sleep call &rarr;</span>
            </a>
<?php endif; ?>
            <div class="bento-tile bento-angka reveal">
                <strong>4.9<small>&#9733;</small></strong>
                <span>dari 5.000+ sesi ngobrol</span>
            </div>
            <div class="bento-tile reveal">
                <div class="bento-ikon"><?= ikon('dompet') ?></div>
                <h3>Jadi talent</h3>
                <p>Tarif dan jam aktif kamu yang atur.</p>
                <?php if (app_setting($pdo, 'talent_reg_open', '1') === '1'): ?>
                    <a href="register-talent.php" class="btn btn-primary">Daftar</a>
                <?php else: ?>
                    <a href="daftar-talent-tutup.php" class="bento-link">Pendaftaran ditutup sementara &rarr;</a>
                <?php endif; ?>
            </div>
            <div class="bento-tile bento-lebar bento-langkah reveal">
                <h3>Cara pesan</h3>
                <ol class="langkah-ringkas">
                    <li><b>1</b>Pilih talent</li>
                    <li><b>2</b>Pilih layanan dan durasi</li>
                    <li><b>3</b>Bayar, lalu mulai di WhatsApp</li>
                </ol>
            </div>
            <div class="bento-tile bento-lebar reveal" id="aturan">
                <h3>Aturan main</h3>
                <div class="aturan-dua">
                    <ul class="aturan-boleh-ringkas">
                        <li>Cerita apa saja, seberat apa pun</li>
                        <li>Ditemani sampai tertidur</li>
                        <li>Booking ulang talent yang sama</li>
                    </ul>
                    <ul class="aturan-tidak-ringkas">
                        <li>Obrolan berbau seksual</li>
                        <li>Minta kontak pribadi talent</li>
                        <li>Transaksi di luar TemanCerita</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- FAQ -->
<section class="faq faq-baru" id="faq">
    <div class="container">
        <h2 class="sec-title">Tanya jawab</h2>
        <div class="faq-list">
            <?php foreach (TC_FAQ as $__f): ?>
            <details class="faq-item">
                <summary><?= e($__f['tanya']) ?></summary>
                <p><?= e($__f['jawab']) ?></p>
            </details>
            <?php endforeach; ?>
        </div>
        <?php /* div, bukan <nav>: gaya navbar situs menempel ke semua <nav> dan
                 memberinya latar gelap. */ ?>
        <div class="baca-juga" role="navigation" aria-label="Bacaan lain">
            <h3>Baca juga</h3>
            <ul>
                <li><a href="jasa-sleep-call.php">Jasa sleep call 24 jam</a></li>
                <li><a href="apa-itu-sleep-call.php">Apa itu sleep call?</a></li>
                <li><a href="tarif-sleep-call.php">Kisaran tarif sleep call</a></li>
                <li><a href="teman-curhat-online.php">Teman curhat online</a></li>
                <li><a href="pacar-virtual.php">Pacar virtual, apa saja isinya</a></li>
                <li><a href="rental-pacar-kondangan.php">Rental pacar untuk kondangan</a></li>
                <li><a href="teman-ngobrol-online.php">Teman ngobrol online</a></li>
                <li><a href="teman-ngobrol-malam.php">Teman ngobrol malam</a></li>
                <li><a href="susah-tidur-overthinking.php">Susah tidur karena overthinking</a></li>
                <li><a href="apakah-jasa-teman-ngobrol-aman.php">Amankah jasa teman ngobrol?</a></li>
            </ul>
        </div>
    </div>
</section>

<script src="/_chat.js?v=<?= (int) @filemtime(__DIR__ . '/_chat.js') ?>" defer></script>

<?php /* Jendela foto talent.

   Sengaja bukan satu layar penuh. Daftar talent di belakangnya tetap
   terlihat, jadi orang merasa masih berada di halaman yang sama dan lebih
   gampang menutupnya lalu lanjut melihat yang lain. Jendela penuh layar
   terasa seperti pindah halaman, dan orang yang merasa pindah halaman
   cenderung menekan tombol kembali, bukan menutup. */ ?>
<div class="modal-overlay" id="fotoModal" aria-hidden="true">
    <div class="modal-box foto-box" role="dialog" aria-modal="true" aria-labelledby="fotoNama">
        <div class="foto-bingkai">
            <button class="modal-close" type="button" id="fotoTutup" aria-label="Tutup">&times;</button>
            <img id="fotoGambar" src="" alt="">
        </div>
        <div class="foto-isi">
            <h3 class="foto-nama" id="fotoNama"></h3>
            <p class="foto-ket" id="fotoKet"></p>
            <div class="foto-ulasan" id="fotoUlasan" hidden></div>
            <p class="foto-bio" id="fotoBio" hidden></p>
            <button type="button" class="foto-bio-lagi" id="fotoBioLagi" hidden aria-expanded="false" aria-controls="fotoBio">Selengkapnya</button>
            <p class="foto-hobi" id="fotoHobi" hidden></p>
            <div class="foto-layanan" id="fotoLayanan" hidden></div>
            <div class="foto-tarif" id="fotoTarif" hidden></div>
            <div class="foto-aksi">
                <button type="button" class="btn-chat" id="fotoNgobrol">Ngobrol Sekarang<?= ikon('chat', 'tc-ikon tc-ikon-tombol') ?></button>
                <button type="button" class="foto-tutup-teks" id="fotoTutup2">Tutup</button>
            </div>
        </div>
    </div>
</div>
<script>
(function () {
    var tirai = document.getElementById('fotoModal');
    if (!tirai) { return; }

    var gambar  = document.getElementById('fotoGambar');
    var nama    = document.getElementById('fotoNama');
    var ket     = document.getElementById('fotoKet');
    var hobi    = document.getElementById('fotoHobi');
    var bio     = document.getElementById('fotoBio');
    var bioLagi = document.getElementById('fotoBioLagi');
    var layanan = document.getElementById('fotoLayanan');
    var tarif   = document.getElementById('fotoTarif');
    var ngobrol = document.getElementById('fotoNgobrol');
    var idKartu = '';
    var asal    = null;

    function buka(tombol) {
        idKartu = tombol.getAttribute('data-kartu') || '';
        asal    = tombol;
        gambar.src = tombol.getAttribute('data-foto') || '';
        gambar.alt = tombol.getAttribute('data-nama') || '';
        nama.textContent = tombol.getAttribute('data-nama') || '';
        if (tombol.getAttribute('data-verif') === '1') {
            var l = document.createElement('span');
            l.className = 'lencana-verif';
            l.textContent = 'Terverifikasi';
            nama.appendChild(l);
        }
        ket.textContent = tombol.getAttribute('data-ket') || '';
        if (window.tcUlasan) { window.tcUlasan(tombol); }

        var isiHobi = tombol.getAttribute('data-hobi') || '';
        hobi.textContent = '';
        if (isiHobi !== '') {
            var tebal = document.createElement('strong');
            tebal.textContent = 'Hobi: ';
            hobi.appendChild(tebal);
            hobi.appendChild(document.createTextNode(isiHobi));
        }
        hobi.hidden = isiHobi === '';

        /* Bio tidak lagi ada di kartu, jadi di sinilah satu-satunya tempat
           membacanya. Dipotong empat baris; tombol Selengkapnya cuma muncul
           kalau memang ada yang terpotong. */
        var isiBio = tombol.getAttribute('data-bio') || '';
        bio.textContent = isiBio;
        bio.classList.remove('terbuka');
        bio.hidden = isiBio === '';
        bioLagi.hidden = true;
        bioLagi.textContent = 'Selengkapnya';
        bioLagi.setAttribute('aria-expanded', 'false');
        if (isiBio !== '') {
            setTimeout(function () {
                bioLagi.hidden = !(bio.scrollHeight > bio.clientHeight + 2);
            }, 0);
        }

        /* textContent, bukan innerHTML. Nama layanan datang dari data talent,
           dan apa pun yang datang dari data tidak pernah ditulis sebagai HTML. */
        layanan.textContent = '';
        var daftar = (tombol.getAttribute('data-layanan') || '').split('|').filter(function (x) { return x !== ''; });
        daftar.forEach(function (nama) {
            var chip = document.createElement('span');
            chip.className = 't-chip';
            chip.textContent = nama;
            layanan.appendChild(chip);
        });
        layanan.hidden = daftar.length === 0;

        /* Rincian tarif per layanan. Dibangun sebagai elemen, bukan innerHTML:
           nama layanan datang dari katalog tapi harganya dari data talent, dan
           apa pun yang datang dari data tidak pernah ditulis sebagai HTML. */
        tarif.textContent = '';
        var rinci = [];
        try { rinci = JSON.parse(tombol.getAttribute('data-tarif-rinci') || '[]'); } catch (err) { rinci = []; }
        if (rinci.length) {
            rinci.forEach(function (baris) {
                var b = document.createElement('div');
                b.className = 'foto-tarif-baris';
                var kiri = document.createElement('span');
                kiri.textContent = baris[0];
                var kanan = document.createElement('b');
                kanan.textContent = baris[1];
                b.appendChild(kiri);
                b.appendChild(kanan);
                tarif.appendChild(b);
            });
        } else {
            var satu = document.createElement('b');
            satu.textContent = tombol.getAttribute('data-tarif') || '';
            tarif.appendChild(satu);
        }
        tarif.hidden = tarif.textContent === '';
        tirai.classList.add('open');
        tirai.setAttribute('aria-hidden', 'false');
        document.body.style.overflow = 'hidden';
        /* Cadangan untuk browser yang belum mengerti :has(). Di browser baru,
           aturan CSS-nya yang bekerja dan kelas ini cuma ikut menempel. */
        document.body.classList.add('jendela-terbuka');
        ngobrol.focus();
    }

    function tutup() {
        if (!tirai.classList.contains('open')) { return; }
        tirai.classList.remove('open');
        tirai.setAttribute('aria-hidden', 'true');
        document.body.style.overflow = '';
        document.body.classList.remove('jendela-terbuka');
        /* Gambarnya dikosongkan supaya foto orang sebelumnya tidak sempat
           berkedip sepersekian detik waktu jendela dibuka untuk talent lain. */
        gambar.removeAttribute('src');
        if (asal) { asal.focus(); asal = null; }
    }

    /* Satu pendengar untuk seluruh halaman, bukan satu per kartu. Dengan
       170-an kartu di beranda, memasang 170 pendengar itu pemborosan yang
       tidak perlu, dan kartu yang muncul belakangan tetap ikut bekerja. */
    document.addEventListener('click', function (e) {
        if (!e.target || !e.target.closest) { return; }
        var tombol = e.target.closest('button.talent-ava');
        if (tombol) { e.preventDefault(); buka(tombol); }
    });

    /* Tombol Ngobrol di jendela foto menekan tombol asli di kartunya, bukan
       memanggil openOrderModal dengan salinan datanya. Kalau argumennya
       disalin ke sini, suatu hari yang satu diubah dan yang lain ketinggalan. */
    ngobrol.addEventListener('click', function () {
        var kartu = idKartu ? document.getElementById(idKartu) : null;
        var asli  = kartu ? kartu.querySelector('.btn-chat') : null;
        tutup();
        if (asli) { asli.click(); }
    });

    bioLagi.addEventListener('click', function () {
        var buka = bio.classList.toggle('terbuka');
        bioLagi.textContent = buka ? 'Tutup' : 'Selengkapnya';
        bioLagi.setAttribute('aria-expanded', buka ? 'true' : 'false');
    });

    document.getElementById('fotoTutup').addEventListener('click', tutup);
    document.getElementById('fotoTutup2').addEventListener('click', tutup);

    tirai.addEventListener('click', function (e) {
        if (e.target === tirai) { tutup(); }
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' || e.key === 'Esc') { tutup(); }
    });
})();
</script>
<script src="/assets/js/halaman-talent.js?v=<?= (int) @filemtime(__DIR__ . '/assets/js/halaman-talent.js') ?>"></script>
<script>
/* Datang dari profil talent yang dibagikan (/talent/12-nama, tombol
   "Ngobrol dengan ..."): alamatnya /?talent=12#talent-12. Kartu talent itu
   digulir ke tengah, diberi sorotan, lalu jendela pesannya dibuka lewat
   tombol di kartunya sendiri, supaya alur harga dan pembayaran sama persis
   dengan kalau pengunjung menekan tombolnya sendiri. */
(function () {
    var cocok = /[?&]talent=(\d+)/.exec(window.location.search);
    if (!cocok) return;
    var kartu = document.getElementById('talent-' + cocok[1]);
    if (!kartu) return;
    kartu.classList.add('kf-sorot');
    kartu.scrollIntoView({ block: 'center' });
    var tombol = kartu.querySelector('.btn-chat');
    if (tombol) { setTimeout(function () { tombol.click(); }, 450); }
})();
</script>
<script src="/assets/js/ulasan.js?v=<?= (int) @filemtime(__DIR__ . '/assets/js/ulasan.js') ?>" defer></script>
<?php
require_once __DIR__ . '/includes/footer.php'; ?>
