<?php
/**
 * Ruang Ceri (temanceritaa.com/ceri): halaman tautan bio IG & TikTok.
 * Satu tempat untuk semua yang dibawa Ceri: ngobrol, kuis, kotak curhat, komik, bacaan.
 */
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/seo.php';
require_once __DIR__ . '/includes/ceri.php';

$pdo = temancerita_db();
$pesan = ceri_pesan_hari_ini();
$komik = array_slice(ceri_komik_daftar(), 0, 3);
$dasar = rtrim(APP_URL, '/');

$page_title = 'Ruang Ceri: Curhat Anonim, Cek Social Battery & Komik | TemanCerita';
$page_description = 'Ruang Ceri dari TemanCerita: kirim curhat anonim, cek social battery kamu, baca komik Ceri & Si Ruwet, atau cari teman ngobrol dan sleep call malam ini.';
$page_canonical = $dasar . '/ceri';
$page_base = '/';
$page_og_image = $dasar . ceri_aset('/assets/img/ceri/og-ruang-ceri.jpg');
$page_og_alt = 'Ceri, maskot TemanCerita, melambai';
$page_jsonld = [
    seo_remah(['Beranda' => $dasar . '/', 'Ruang Ceri' => $dasar . '/ceri']),
    ['@context' => 'https://schema.org', '@type' => 'WebPage', 'name' => 'Ruang Ceri', 'url' => $dasar . '/ceri', 'description' => $page_description, 'inLanguage' => 'id-ID', 'isPartOf' => ['@id' => $dasar . '/#situs']],
];

require_once __DIR__ . '/includes/header.php';
echo ceri_gaya();
?>
<main class="container">
<div class="ceri-wrap">
  <div class="ceri-kepala">
    <span class="ceri-bub">hai! aku ceri</span>
    <?= ceri_img('melambai', 170, '', 'Ceri, maskot TemanCerita, melambai', false) ?>
    <h1>mau ngapain <em>malam ini?</em></h1>
    <p>aku gelembung chat yang tugasnya dengerin. pilih aja di bawah. semuanya gratis, kecuali ngobrol sama teman cerita.</p>
  </div>

  <nav class="ceri-menu" aria-label="Menu Ruang Ceri">
    <a class="ceri-tombol utama" href="/?src=ruangceri#talents" data-ev="klik_talent"><?= ceri_img('mendengarkan', 58, '', '') ?><div><b>Butuh teman ngobrol sekarang</b><span>pilih talent sendiri: chat, telepon, atau sleep call sampai ketiduran</span></div><i aria-hidden="true">›</i></a>
    <a class="ceri-tombol" href="<?= e(ceri_utm('cek-social-battery.php', 'ruangceri')) ?>"><?= ceri_img('mengantuk', 58, '', '') ?><div><b>Cek social battery kamu</b><span>kuis 1 menit. hasilnya bisa kamu share ke story</span></div><i aria-hidden="true">›</i></a>
    <a class="ceri-tombol" href="<?= e(ceri_utm('kotak-curhat.php', 'ruangceri')) ?>"><?= ceri_img('sayang', 58, '', '') ?><div><b>Kotak curhat anonim</b><span>cerita ke ceri tanpa nama. nggak perlu daftar</span></div><i aria-hidden="true">›</i></a>
    <a class="ceri-tombol" href="<?= e(ceri_utm('komik-ceri.php', 'ruangceri')) ?>"><?= ceri_img('kaget', 58, '', '') ?><div><b>Komik Ceri &amp; Si Ruwet</b><span>komik baru tiap hari buat kepala yang ramai</span></div><i aria-hidden="true">›</i></a>
    <a class="ceri-tombol" href="<?= e(ceri_utm('artikel.php', 'ruangceri')) ?>"><?= ceri_img('mengedip', 58, '', '') ?><div><b>Bacaan buat jam 2 pagi</b><span>overthinking, susah tidur, social battery, anak rantau</span></div><i aria-hidden="true">›</i></a>
  </nav>

  <section class="ceri-kartu" aria-labelledby="pesanJudul">
    <small>pesan ceri buat malam ini · #<?= (int) $pesan['no'] ?></small>
    <p class="besar" id="pesanJudul"><?= e($pesan['judul']) ?></p>
    <p><?= e($pesan['isi']) ?></p>
    <div class="aksi">
      <a href="https://wa.me/?text=<?= rawurlencode('"' . $pesan['judul'] . ' ' . $pesan['isi'] . '" - pesan dari Ceri buat kamu. ' . $dasar . '/ceri?src=wa') ?>" target="_blank" rel="noopener" data-ev="pesan_share">Kirim ke teman</a>
      <button type="button" class="ghost" id="salinCeri">Salin tautan</button>
    </div>
  </section>

  <?php if ($komik): ?>
  <section aria-labelledby="komikJudul" style="margin:30px 0 8px">
    <h2 id="komikJudul" style="font-size:19px;margin:0 0 12px;color:#fff">Komik terbaru</h2>
    <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:10px">
      <?php foreach ($komik as $k): ?>
      <a href="komik-ceri.php#<?= e($k['id']) ?>" style="display:block;border-radius:14px;overflow:hidden;border:1px solid #2B3D69">
        <img src="/assets/konten/komik/<?= e($k['id']) ?>/01.jpg" width="360" height="450" loading="lazy" decoding="async" alt="<?= e($k['judul'] ?? 'Komik Ceri') ?>" style="display:block;width:100%;height:auto">
      </a>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endif; ?>

  <div class="ceri-sosial">
    <a href="<?= e(TIKTOK_URL) ?>" target="_blank" rel="noopener me" data-ev="klik_tiktok">TikTok @<?= e(TIKTOK_HANDLE) ?></a>
    <a class="gelap" href="<?= e(IG_URL) ?>" target="_blank" rel="noopener me" data-ev="klik_ig">Instagram @<?= e(IG_HANDLE) ?></a>
  </div>

  <?= ceri_kotak_bantuan() ?>
  <p class="ceri-kecil">Ceri adalah maskot TemanCerita: gelembung chat biru yang selalu pakai headphone, karena tugasnya dengerin. <a href="/">Kembali ke beranda</a></p>
</div>
</main>
<script>
(function(){
  function ev(n){try{navigator.sendBeacon('ceri-api.php?aksi=ev&e='+encodeURIComponent(n));}catch(e){}}
  document.querySelectorAll('[data-ev]').forEach(function(a){a.addEventListener('click',function(){ev(a.getAttribute('data-ev'));});});
  var b=document.getElementById('salinCeri');
  if(b){b.addEventListener('click',function(){var u=location.origin+'/ceri?src=salin';
    if(navigator.share){navigator.share({title:'Pesan dari Ceri',text:document.getElementById('pesanJudul').textContent,url:u}).catch(function(){});ev('pesan_share');return;}
    (navigator.clipboard?navigator.clipboard.writeText(u):Promise.reject()).then(function(){b.textContent='Tersalin!';ev('pesan_share');}).catch(function(){prompt('Salin tautan ini:',u);});});}
})();
</script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
