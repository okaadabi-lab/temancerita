<?php
/**
 * Galeri Komik Ceri. Data dari assets/konten/komik/daftar.json (ditulis mesin konten).
 * Komik hanya tampil setelah tanggal tayangnya, supaya tidak mendahului Instagram/TikTok.
 * Teks tiap panel ikut ditulis di halaman (transkrip), jadi bisa dibaca Google.
 */
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/seo.php';
require_once __DIR__ . '/includes/ceri.php';

$pdo = temancerita_db();
$dasar = rtrim(APP_URL, '/');
$semua = ceri_komik_daftar();
$per = 8;
$hal = max(1, (int) ($_GET['hal'] ?? 1));
$total = max(1, (int) ceil(count($semua) / $per));
$hal = min($hal, $total);
$daftar = array_slice($semua, ($hal - 1) * $per, $per);

$page_title = 'Komik Ceri & Si Ruwet: Komik Relatable buat Overthinker' . ($hal > 1 ? ' (Hal. ' . $hal . ')' : '') . ' | TemanCerita';
$page_description = 'Komik Ceri, maskot TemanCerita, dan Si Ruwet si wujud overthinking. Cerita pendek soal jam 2 pagi, social battery, anak rantau, dan chat yang cuma dibaca.';
$page_og_image = $dasar . ceri_aset('/assets/img/ceri/og-komik-ceri.jpg');
$page_og_alt = 'Komik Ceri dan Si Ruwet';
$page_canonical = $dasar . '/komik-ceri.php' . ($hal > 1 ? '?hal=' . $hal : '');
$page_jsonld = [seo_remah(['Beranda' => $dasar . '/', 'Ruang Ceri' => $dasar . '/ceri', 'Komik Ceri' => $dasar . '/komik-ceri.php'])];

require_once __DIR__ . '/includes/header.php';
echo ceri_gaya();
?>
<style>
.komik{margin:34px 0 10px;scroll-margin-top:90px}
.komik h2{font-size:20px;color:#fff;margin:0 0 4px}
.komik .tgl{font-size:12.5px;color:#EAF0FF;margin-bottom:12px}
.komik-geser{display:flex;gap:10px;overflow-x:auto;scroll-snap-type:x mandatory;padding-bottom:10px;-webkit-overflow-scrolling:touch}
.komik-geser img{flex:0 0 86%;max-width:420px;width:86%;height:auto;border-radius:16px;scroll-snap-align:start;border:1px solid #2B3D69;background:#131E40}
@media(min-width:760px){.komik-geser img{flex-basis:48%;width:48%}}
.komik details{margin-top:6px;color:#EAF0FF;font-size:14px}
.komik summary{cursor:pointer;color:#C8DCFF;font-weight:600}
.komik details ol{margin:10px 0 0;padding-left:20px;line-height:1.7}
.komik-bagi{display:flex;gap:8px;flex-wrap:wrap;margin-top:10px}
.komik-bagi a{font-size:13px;font-weight:700;color:#090E1F;background:#F6F2EA;padding:8px 13px;border-radius:99px;text-decoration:none}
.halaman{display:flex;gap:10px;justify-content:center;margin:26px 0}
.halaman a{color:#fff;border:1px solid #2B3D69;border-radius:99px;padding:8px 16px;text-decoration:none}
</style>
<main class="container">
<div class="ceri-wrap">
  <nav class="remah" style="font-size:13px;color:#EAF0FF;margin-bottom:6px"><a href="/" style="color:#C8DCFF;text-decoration:none">Beranda</a> &rsaquo; <a href="/ceri" style="color:#C8DCFF;text-decoration:none">Ruang Ceri</a> &rsaquo; Komik Ceri</nav>
  <div class="ceri-kepala">
    <?= '<img src="' . e(ceri_aset('/assets/img/ceri/si-ruwet.webp')) . '" width="120" height="100" alt="Si Ruwet, wujud overthinking" style="height:auto;display:inline-block;margin-right:-10px">' ?>
    <?= ceri_img('kaget', 130, '', 'Ceri kaget', false) ?>
    <h1>komik ceri &amp; <em>si ruwet</em></h1>
    <p>si ruwet itu wujud overthinking: suka dateng jam 2 pagi bawa skenario terburuk. ceri tugasnya dengerin. komik baru tiap hari di instagram dan tiktok.</p>
  </div>

  <?php if (!$daftar): ?>
    <p style="text-align:center;color:#EAF0FF;margin:30px 0">Komik pertama tayang sebentar lagi. Follow dulu biar nggak ketinggalan.</p>
  <?php endif; ?>

  <?php foreach ($daftar as $k): $id = (string) $k['id']; $n = (int) ($k['slides'] ?? 0); $teks = (array) ($k['teks'] ?? []); ?>
  <article class="komik" id="<?= e($id) ?>">
    <h2><?= e($k['judul'] ?? 'Komik Ceri') ?></h2>
    <div class="tgl"><?= e($k['label'] ?? 'komik ceri') ?> · <?= e(date('j M Y', strtotime((string) ($k['tanggal'] ?? 'now')))) ?></div>
    <div class="komik-geser">
      <?php for ($s = 1; $s <= $n; $s++): ?>
      <img src="/assets/konten/komik/<?= e($id) ?>/<?= sprintf('%02d', $s) ?>.jpg" width="1080" height="1350" loading="lazy" decoding="async" alt="<?= e(($k['judul'] ?? 'Komik Ceri') . ', panel ' . $s . (($teks[$s - 1] ?? '') !== '' ? ': ' . $teks[$s - 1] : '')) ?>">
      <?php endfor; ?>
    </div>
    <?php if ($teks): ?>
    <details><summary>Baca teksnya</summary><ol><?php foreach ($teks as $t): if (trim((string) $t) === '') continue; ?><li><?= e($t) ?></li><?php endforeach; ?></ol></details>
    <?php endif; ?>
    <div class="komik-bagi">
      <a href="https://wa.me/?text=<?= rawurlencode(($k['judul'] ?? 'Komik Ceri') . ' - ' . $dasar . '/komik-ceri.php?src=wa#' . $id) ?>" target="_blank" rel="noopener">Kirim ke teman</a>
      <a href="<?= e(TIKTOK_URL) ?>" target="_blank" rel="noopener">Follow TikTok</a>
      <a href="<?= e(IG_URL) ?>" target="_blank" rel="noopener">Follow Instagram</a>
    </div>
  </article>
  <?php endforeach; ?>

  <?php if ($total > 1): ?>
  <div class="halaman">
    <?php if ($hal > 1): ?><a href="komik-ceri.php<?= $hal > 2 ? '?hal=' . ($hal - 1) : '' ?>">← lebih baru</a><?php endif; ?>
    <?php if ($hal < $total): ?><a href="komik-ceri.php?hal=<?= $hal + 1 ?>">lebih lama →</a><?php endif; ?>
  </div>
  <?php endif; ?>

  <?= ceri_alat() ?>
  <p class="ceri-kecil">Semua cerita di komik ini fiksi dan ilustrasi. <a href="/ceri">Ruang Ceri</a></p>
</div>
</main>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
