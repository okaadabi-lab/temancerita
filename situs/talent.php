<?php
/**
 * Profil publik satu talent: /talent/{id}-{nama}
 *
 * Halaman ini yang dibagikan talent ke Instagram, X, dan TikTok. Isinya
 * sengaja ringkas: foto besar, siapa dia, layanan dan tarifnya, lalu satu
 * tombol yang membawa pengunjung ke alur pesan yang sudah ada di beranda.
 * Tidak ada alur pesan kedua di sini, supaya aturan harga dan pembayaran
 * tetap satu sumber.
 *
 * Hanya talent yang tampil di beranda (disetujui, aktif, tidak diarsip)
 * yang punya profil. Selain itu 404, jadi tautan lama milik talent yang
 * sudah keluar tidak menampilkan data apa pun.
 */
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/orders.php';
require_once __DIR__ . '/includes/tarif.php';
require_once __DIR__ . '/includes/identitas.php';
require_once __DIR__ . '/includes/offline.php';
require_once __DIR__ . '/includes/foto.php';
require_once __DIR__ . '/includes/profil.php';

$pdo = temancerita_db();
$idTalent = (int) ($_GET['id'] ?? 0);
$t = talent_profil_publik($pdo, $idTalent);

/* Semua halaman ini ada di jalur bertingkat, jadi tautan relatif di header
   dan footer dijangkarkan ke akar situs. */
$page_base = rtrim(APP_URL, '/') . '/';

if ($t === null) {
    http_response_code(404);
    $page_title = 'Profil tidak ditemukan | TemanCerita';
    $page_description = 'Talent ini sudah tidak tersedia. Lihat talent lain di TemanCerita.';
    $page_noindex = true;
    $page_css = ['profil.css'];
    require_once __DIR__ . '/includes/header.php';
    ?>
    <section class="profil profil-kosong">
        <div class="container">
            <h1>Profil ini sudah tidak tersedia</h1>
            <p>Talent yang kamu cari mungkin sedang libur atau sudah tidak aktif. Masih banyak teman ngobrol lain yang siap.</p>
            <a class="btn btn-primary" href="/#talents">Lihat talent lain</a>
        </div>
    </section>
    <?php
    require_once __DIR__ . '/includes/footer.php';
    exit;
}

/* Satu alamat untuk satu talent. Dibuka lewat talent.php?id=12 atau dengan
   nama yang sudah berubah, dialihkan ke alamat yang benar. Penanda UTM ikut
   terbawa supaya asal kunjungannya tidak hilang. */
$jalurBenar = talent_jalur_profil($t);
$jalurDiminta = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
if (rtrim($jalurDiminta, '/') !== $jalurBenar) {
    $sisa = $_GET;
    unset($sisa['id']);
    header('Location: ' . $jalurBenar . ($sisa ? '?' . http_build_query($sisa) : ''), true, 301);
    exit;
}

$id = (int) $t['id'];
$namaDepan = explode(' ', trim((string) $t['name']))[0] ?: (string) $t['name'];
$svc = talent_services($t);
$dasar = (int) $t['rate_per_hour'];
$khusus = tarif_talent($pdo, $id);
$mulai = tarif_mulai($khusus, $dasar, $svc);
$tarifRinci = [];
foreach (tarif_semua($khusus, $dasar, $svc) as $kode => $nilai) {
    $tarifRinci[] = [service_label($kode, false), format_tarif($nilai, $kode)];
}
$offline = offline_aktif($t);
$jadwal = availability_parse($t['availability'] ?? null);
$online = availability_is_now($jadwal);
$ringkasJadwal = availability_summary($jadwal);
$verif = ktp_terverifikasi($t);
$stat = get_rating_stats_bulk($pdo, [$id])[$id] ?? ['average' => 0.0, 'count' => 0];
/* Jumlah order yang sudah diselesaikan talent ini (8 Des 2026). */
$orderSelesai = 0;
try {
    $qs = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE talent_id = ? AND status = 'completed'");
    $qs->execute([$id]);
    $orderSelesai = (int) $qs->fetchColumn();
} catch (Throwable $e) {
    $orderSelesai = 0;
}
$minat = array_values(array_filter(array_map('trim', explode(',', (string) ($t['minat'] ?? '')))));

/* Tiga ulasan terbaru yang ada komentarnya. Nama customer disingkat jadi
   nama depan dan inisial, karena halaman ini dibagikan ke publik. */
$ulasan = [];
try {
    $q = $pdo->prepare("SELECT r.rating, r.comment, c.name FROM ratings r JOIN customers c ON c.id = r.customer_id
                         WHERE r.talent_id = ? AND r.comment IS NOT NULL AND r.comment <> '' AND c.email NOT LIKE '%contoh.invalid'
                         ORDER BY r.id DESC LIMIT 3");
    $q->execute([$id]);
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $u) {
        $bagian = preg_split('/\s+/', trim((string) $u['name'])) ?: ['Customer'];
        $singkat = $bagian[0] . (isset($bagian[1]) ? ' ' . mb_substr($bagian[1], 0, 1) . '.' : '');
        $ulasan[] = ['bintang' => (int) $u['rating'], 'teks' => (string) $u['comment'], 'nama' => $singkat];
    }
} catch (Throwable $e) {
    $ulasan = [];
}

$foto = $t['photo_path'] ? '/' . ltrim(foto_kecil((string) $t['photo_path']), '/') : '';

/* 15 Des 2026: galeri foto (maks 5), contoh suara (maks 3), top contributor. */
$galeri = $suara = $kontributor = [];
try {
    require_once __DIR__ . '/includes/galeri.php';
    foreach (galeri_semua($pdo, $t) as $g) {
        $galeri[] = '/' . ltrim(foto_kecil($g), '/');
    }
    require_once __DIR__ . '/includes/contoh-suara.php';
    $suara = cs_publik_daftar($pdo, $id);
    require_once __DIR__ . '/includes/kontributor.php';
    $kontributor = kontributor_top($pdo, $id);
} catch (Throwable $e) {
    error_log('[profil] tambahan: ' . $e->getMessage());
}
$tarifTeks = ($mulai['beda'] ? 'mulai ' : '') . $mulai['teks'];
$daftarLayanan = array_map(static fn ($k) => service_label($k, false), $svc);
if ($offline && !tc_aplikasi()) { $daftarLayanan[] = 'Rental Pacar'; }
$urlPesan = '/?talent=' . $id . '#talent-' . $id;

$page_title = $namaDepan . ', ' . (int) $t['age'] . ' · Teman ngobrol di TemanCerita';
$page_description = mb_substr('Ngobrol, curhat, atau sleep call bareng ' . $namaDepan . ' (' . (int) $t['age'] . ', ' . $t['city'] . '). '
    . implode(', ', array_slice($daftarLayanan, 0, 4)) . '. Tarif ' . $tarifTeks . '. Pesan langsung di TemanCerita.', 0, 180);
$page_canonical = talent_url_profil($t);
$page_og_image = $foto !== '' ? rtrim(APP_URL, '/') . $foto : '';
$page_og_alt = 'Foto ' . $namaDepan . ', talent TemanCerita';
/* Profil dibagikan lewat tautan, tidak untuk dicari di Google: halamannya
   tipis dan talent bisa keluar sewaktu-waktu. Katalog di beranda tetap
   yang diindeks. */
$page_noindex = true;
$page_css = ['profil.css'];

require_once __DIR__ . '/includes/meta-pixel.php';
pixel_antre('ViewContent', ['content_type' => 'product', 'content_ids' => ['talent-' . $id], 'content_name' => 'Profil ' . $namaDepan]);

require_once __DIR__ . '/includes/header.php';
?>

<section class="profil">
    <div class="container">
        <a class="profil-kembali" href="/#talents">&larr; Semua talent</a>
        <div class="profil-grid">
            <div class="profil-foto">
                <?php if ($foto !== ''): ?>
                    <img src="<?= e($foto) ?>" alt="<?= e($page_og_alt) ?>" width="560" height="700" fetchpriority="high">
                <?php else: ?>
                    <div class="profil-inisial" style="background:<?= e(avatar_color((string) $t['name'])) ?>"><?= e(initials((string) $t['name'])) ?></div>
                <?php endif; ?>
                <span class="profil-status<?= $online ? ' on' : '' ?>"><?= $online ? 'Online sekarang' : e($ringkasJadwal !== '' ? $ringkasJadwal : 'Jadwal menyesuaikan') ?></span>
            </div>
            <?php if (count($galeri) > 1): ?>
                <div class="profil-galeri" aria-label="Foto lain">
                    <?php foreach ($galeri as $i => $g): ?>
                        <button type="button" class="<?= $i === 0 ? 'aktif' : '' ?>" data-foto="<?= e($g) ?>" aria-label="Foto <?= $i + 1 ?>"><img src="<?= e($g) ?>" alt="" width="64" height="80" loading="lazy"></button>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <div class="profil-isi">
                <div class="profil-merek">TemanCerita</div>
                <h1><?= e($namaDepan) ?><span>, <?= (int) $t['age'] ?></span></h1>
                <div class="profil-baris">
                    <?php if ($verif): ?><span class="profil-lencana"><?= ikon('centang', 'tc-ikon') ?> Terverifikasi</span><?php endif; ?>
                    <?php if (!empty($t['city'])): ?><span><?= ikon('pin', 'tc-ikon') ?> <?= e((string) $t['city']) ?></span><?php endif; ?>
                    <?php if ($orderSelesai > 0 || (int) $stat['count'] === 0): ?><span class="profil-selesai"><?= e(label_sesi_ulasan($orderSelesai, 0)[0]) ?></span><?php endif; /* jumlah ulasan sudah tampil di bintang */ ?>
                    <?php if ((int) $stat['count'] > 0): ?><span class="profil-bintang">★ <?= e(number_format((float) $stat['average'], 1, ',', '.')) ?> <small>(<?= (int) $stat['count'] ?> ulasan)</small></span><?php endif; ?>
                </div>

                <?php if (trim((string) ($t['bio'] ?? '')) !== ''): ?>
                    <p class="profil-bio"><?= nl2br(e(trim((string) $t['bio']))) ?></p>
                <?php endif; ?>

                <?php if ($minat): ?>
                    <div class="profil-chip"><?php foreach ($minat as $m): ?><span><?= e($m) ?></span><?php endforeach; ?></div>
                <?php endif; ?>
                <?php if (trim((string) ($t['hobbies'] ?? '')) !== ''): ?>
                    <p class="profil-hobi"><b>Hobi</b> <?= e(trim((string) $t['hobbies'])) ?></p>
                <?php endif; ?>

                <div class="profil-tarif">
                    <h2>Layanan dan tarif</h2>
                    <?php foreach ($tarifRinci as [$label, $harga]): ?>
                        <div class="profil-tarif-baris"><span><?= e($label) ?></span><b><?= e($harga) ?></b></div>
                    <?php endforeach; ?>
                    <?php if ($offline && !tc_aplikasi()): ?>
                        <div class="profil-tarif-baris"><span><a href="/rental-offline.php#offline-<?= (int) $id ?>">Rental Pacar</a></span><b><?= e(format_rupiah((int) $t['offline_rate_per_hour'])) ?>/jam</b></div>
                    <?php endif; ?>
                </div>

                <div class="profil-aksi">
                    <a class="btn btn-primary btn-lg" href="<?= e($urlPesan) ?>">Ngobrol dengan <?= e($namaDepan) ?></a>
                    <button type="button" class="btn btn-outline" id="profilBagikan" data-url="<?= e($page_canonical) ?>" data-judul="<?= e($page_title) ?>">Bagikan</button>
                </div>
                <p class="profil-catatan">Bayar lewat TemanCerita, bukan ke talent langsung. Setelah pembayaran dikonfirmasi, talent menghubungimu lewat WhatsApp.</p>
            </div>
        </div>

        <?php if ($suara || $kontributor): ?>
            <div class="profil-tambahan">
                <?php if ($suara): ?>
                    <div class="profil-kotak">
                        <h2>Dengar suaranya</h2>
                        <?php foreach ($suara as $i => $r): ?>
                            <div class="profil-suara"><span>Suara <?= $i + 1 ?> · <?= (int) $r['durasi'] ?> detik</span><audio controls preload="none" src="/api/talent/<?= $id ?>/contoh-suara?id=<?= (int) $r['id'] ?>"></audio></div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <?php if ($kontributor): ?>
                    <div class="profil-kotak">
                        <h2>Top contributor bulan ini</h2>
                        <ol class="profil-kontributor">
                            <?php foreach ($kontributor as $k): ?>
                                <li><b>#<?= (int) $k['peringkat'] ?></b> <?= e($k['nama']) ?></li>
                            <?php endforeach; ?>
                        </ol>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <?php if ($ulasan): ?>
            <div class="profil-ulasan">
                <h2>Kata customer</h2>
                <div class="profil-ulasan-daftar">
                    <?php foreach ($ulasan as $u): ?>
                        <blockquote>
                            <div class="profil-bintang"><?= str_repeat('★', max(1, min(5, $u['bintang']))) ?></div>
                            <p><?= e($u['teks']) ?></p>
                            <div class="profil-ulasan-oleh"><?= e($u['nama']) ?></div>
                        </blockquote>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
</section>

<style>
.profil-galeri{display:flex;gap:8px;margin-top:10px;flex-wrap:wrap;}
.profil-galeri button{padding:0;border:2px solid transparent;border-radius:12px;overflow:hidden;background:none;cursor:pointer;width:64px;height:80px;}
.profil-galeri button.aktif{border-color:#FFD166;}
.profil-galeri img{width:100%;height:100%;object-fit:cover;display:block;}
.profil-tambahan{display:grid;gap:14px;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));margin-top:40px;}
.profil-kotak{background:rgba(255,255,255,.05);border:1px solid #2A4FA8;border-radius:18px;padding:18px;}
.profil-kotak h2{font-family:'DM Serif Display',Georgia,serif;font-weight:400;font-size:22px;color:#FFFFFF;margin:0 0 12px;}
.profil-suara{display:flex;flex-direction:column;gap:6px;margin-bottom:10px;color:#C9D6F5;font-size:13px;}
.profil-suara audio{width:100%;height:36px;}
.profil-kontributor{list-style:none;margin:0;padding:0;display:grid;gap:8px;color:#E6ECFA;}
.profil-kontributor b{color:#FFD166;margin-right:6px;}
</style>
<script>
(function () {
    var utama = document.querySelector('.profil-foto img');
    document.querySelectorAll('.profil-galeri button').forEach(function (b) {
        b.addEventListener('click', function () {
            if (!utama) return;
            utama.src = b.getAttribute('data-foto');
            document.querySelectorAll('.profil-galeri button').forEach(function (x) { x.classList.remove('aktif'); });
            b.classList.add('aktif');
        });
    });
})();
(function () {
    var b = document.getElementById('profilBagikan');
    if (!b) return;
    b.addEventListener('click', function () {
        var url = b.getAttribute('data-url'), judul = b.getAttribute('data-judul');
        if (navigator.share) {
            navigator.share({ title: judul, url: url }).catch(function () {});
            return;
        }
        (navigator.clipboard ? navigator.clipboard.writeText(url) : Promise.reject()).then(function () {
            b.textContent = 'Tautan tersalin';
            setTimeout(function () { b.textContent = 'Bagikan'; }, 2000);
        }).catch(function () { window.prompt('Salin tautan ini:', url); });
    });
})();
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
