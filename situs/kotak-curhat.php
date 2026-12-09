<?php
/**
 * Kotak Curhat Anonim ke Ceri.
 * Tanpa akun, tanpa nama, tanpa email/nomor. Yang disimpan: isi cerita, suasana,
 * nama panggilan opsional, dan izin dijadikan konten anonim. Cerita yang diizinkan
 * bisa "dibalas Ceri" lewat video TikTok/Reels (diparafrasakan, tanpa detail pribadi).
 */
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/seo.php';
require_once __DIR__ . '/includes/security.php';
require_once __DIR__ . '/includes/ceri.php';

if (session_status() !== PHP_SESSION_ACTIVE) { @session_start(); }
$pdo = temancerita_db();
$dasar = rtrim(APP_URL, '/');

$SUASANA = ['capek' => 'capek', 'sedih' => 'sedih', 'bingung' => 'bingung', 'cemas' => 'cemas', 'kesel' => 'kesel', 'kangen' => 'kangen', 'kesepian' => 'kesepian', 'lega' => 'lega', 'lainnya' => 'campur aduk'];
$galat = '';
$lama = ['isi' => '', 'suasana' => '', 'panggilan' => '', 'izin' => false];

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    csrf_require();
    $lama = [
        'isi' => trim((string) ($_POST['isi'] ?? '')),
        'suasana' => (string) ($_POST['suasana'] ?? ''),
        'panggilan' => trim((string) ($_POST['panggilan'] ?? '')),
        'izin' => !empty($_POST['izin']),
    ];
    $hp = function_exists('honeypot_check') ? honeypot_check() : null;
    if ($hp !== null && strpos($hp, 'bot:') === 0) {
        $_SESSION['ceri_curhat_ok'] = ['krisis' => false];
        redirect('kotak-curhat.php?terkirim=1');
    }
    if ($hp !== null) {
        $galat = 'Halamannya udah kelamaan kebuka. Tulisan kamu masih ada di bawah, tinggal kirim lagi ya.';
    } elseif (function_exists('ip_throttle_exceeded') && ip_throttle_exceeded($pdo, 'curhat_ceri', 5, 3600)) {
        $galat = 'Ceri udah nerima beberapa cerita dari kamu barusan. Coba lagi sekitar sejam lagi, ya.';
    } elseif (mb_strlen($lama['isi']) < 10) {
        $galat = 'Ceritanya boleh pendek, tapi minimal 10 huruf ya.';
    } elseif (mb_strlen($lama['isi']) > 1500) {
        $galat = 'Ceritanya kepanjangan buat kotak ini (maksimal 1.500 huruf). Kalau pengen cerita panjang, ngobrol langsung sama teman cerita lebih enak.';
    } else {
        $suasana = array_key_exists($lama['suasana'], $SUASANA) ? $lama['suasana'] : 'lainnya';
        $panggilan = mb_substr(preg_replace('/[^\p{L}\p{N} ._-]/u', '', $lama['panggilan']), 0, 30);
        $krisis = ceri_tanda_krisis($lama['isi']);
        try {
            ceri_db($pdo, function (PDO $pdo) use ($lama, $suasana, $panggilan, $krisis) {
                $pdo->prepare('INSERT INTO tc_curhat (dibuat, isi, suasana, panggilan, izin_konten, status, tanda, sidik) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
                    ->execute([ceri_sekarang()->format('Y-m-d H:i:s'), $lama['isi'], $suasana, $panggilan, $lama['izin'] ? 1 : 0, 'baru', $krisis ? 'krisis' : '', ceri_sidik()]);
                return true;
            });
            if (function_exists('ip_throttle_hit')) { ip_throttle_hit($pdo, 'curhat_ceri'); }
            ceri_event($pdo, 'curhat_kirim');
            $_SESSION['ceri_curhat_ok'] = ['krisis' => $krisis];
            redirect('kotak-curhat.php?terkirim=1');
        } catch (Throwable $e) {
            $galat = 'Ceri lagi susah nerima cerita. Coba sebentar lagi ya.';
        }
    }
}

$terkirim = isset($_GET['terkirim']) && isset($_SESSION['ceri_curhat_ok']);
$krisis = $terkirim && !empty($_SESSION['ceri_curhat_ok']['krisis']);
if ($terkirim) { unset($_SESSION['ceri_curhat_ok']); }

$page_title = 'Kotak Curhat Anonim: Cerita ke Ceri Tanpa Nama | TemanCerita';
$page_description = 'Tempat curhat online anonim. Tulis apa yang lagi berat, tanpa daftar, tanpa nama, tanpa nomor. Ceri baca semuanya, dan beberapa bisa dibalas lewat video.';
$page_og_image = $dasar . ceri_aset('/assets/img/ceri/og-kotak-curhat.jpg');
$page_og_alt = 'Kotak curhat anonim bareng Ceri';
$page_jsonld = [seo_remah(['Beranda' => $dasar . '/', 'Ruang Ceri' => $dasar . '/ceri', 'Kotak Curhat' => $dasar . '/kotak-curhat.php'])];
if ($terkirim) { $page_noindex = true; }

require_once __DIR__ . '/includes/header.php';
echo ceri_gaya();
?>
<style>
.curhat-form{background:#152348;border:1px solid #2B3D69;border-radius:22px;padding:22px 20px;margin-top:20px}
.curhat-form label.judul{display:block;font-weight:700;color:#fff;font-size:15px;margin:0 0 8px}
.curhat-form textarea{width:100%;min-height:190px;border-radius:14px;padding:14px 16px;font-family:inherit;font-size:16px;line-height:1.6;border:1.5px solid #2B3D69;resize:vertical}
.curhat-hitung{font-size:12.5px;color:#EAF0FF;text-align:right;margin-top:4px}
.chip-baris{display:flex;flex-wrap:wrap;gap:8px;margin:6px 0 18px}
.chip-baris label{cursor:pointer}
.chip-baris input{position:absolute;opacity:0;pointer-events:none}
.chip-baris span{display:inline-block;padding:8px 14px;border-radius:99px;background:#131E40;border:1.5px solid #2B3D69;color:#DCE7FA;font-size:14px}
.chip-baris input:checked + span{background:#739BDE;border-color:#9DB8FF;color:#fff}
.chip-baris input:focus-visible + span{outline:2px solid #F4C86A}
.curhat-form input[type=text]{width:100%;border-radius:12px;padding:12px 14px;font-size:15px;border:1.5px solid #2B3D69;font-family:inherit}
.izin{display:flex;gap:10px;align-items:flex-start;margin:16px 0 18px;color:#DCE7FA;font-size:14px;line-height:1.55;cursor:pointer}
.izin input{margin-top:4px}
.curhat-kirim{width:100%;border:0;cursor:pointer;background:#F6F2EA;color:#090E1F;font-weight:800;font-size:16px;padding:15px;border-radius:99px;font-family:inherit}
.curhat-kirim:hover{background:#fff}
.curhat-galat{background:rgba(245,165,36,.12);border:1px solid rgba(245,165,36,.45);color:#FFD990;border-radius:12px;padding:12px 14px;font-size:14px;margin-bottom:14px}
.curhat-janji{display:grid;gap:8px;margin:16px 0 0;padding:0;list-style:none}
.curhat-janji li{font-size:13.5px;color:#EAF0FF;padding-left:22px;position:relative;line-height:1.55}
.curhat-janji li:before{content:"";position:absolute;left:4px;top:7px;width:8px;height:8px;border-radius:50%;background:#9DB8FF}
</style>
<main class="container">
<div class="ceri-wrap">
<?php if ($terkirim): ?>
  <div class="ceri-kepala">
    <?= ceri_img('sayang', 160, '', 'Ceri tersenyum', false) ?>
    <h1>makasih udah <em>cerita.</em></h1>
    <p>ceritamu udah sampai ke ceri. kamu barusan ngelakuin hal yang nggak gampang: ngeluarin isi kepala. semoga sedikit lebih ringan ya.</p>
  </div>
  <?php if ($krisis): ?><?= ceri_kotak_bantuan() ?><?php endif; ?>
  <div class="ceri-menu">
    <a class="ceri-tombol utama" href="/?src=curhat#talents" data-ev="klik_talent"><?= ceri_img('mendengarkan', 58, '', '') ?><div><b>Pengen didengerin langsung?</b><span>teman cerita siap nemenin lewat chat, telepon, atau sleep call</span></div><i aria-hidden="true">›</i></a>
    <a class="ceri-tombol" href="cek-social-battery.php?src=curhat"><?= ceri_img('mengantuk', 58, '', '') ?><div><b>Cek social battery kamu</b><span>kuis 1 menit, biar tau perlu ngecas berapa lama</span></div><i aria-hidden="true">›</i></a>
    <a class="ceri-tombol" href="<?= e(TIKTOK_URL) ?>" target="_blank" rel="noopener" data-ev="klik_tiktok"><?= ceri_img('mengedip', 58, '', '') ?><div><b>Follow Ceri di TikTok</b><span>siapa tau ceritamu (versi anonim) dibales ceri lewat video</span></div><i aria-hidden="true">›</i></a>
  </div>
  <p class="ceri-kecil"><a href="kotak-curhat.php">tulis cerita lain</a> · <a href="/ceri">ruang ceri</a></p>
<?php else: ?>
  <nav class="remah" style="font-size:13px;color:#EAF0FF;margin-bottom:6px"><a href="/" style="color:#C8DCFF;text-decoration:none">Beranda</a> &rsaquo; <a href="/ceri" style="color:#C8DCFF;text-decoration:none">Ruang Ceri</a> &rsaquo; Kotak Curhat</nav>
  <div class="ceri-kepala">
    <span class="ceri-bub">ceri dengerin kok</span>
    <?= ceri_img('mendengarkan', 150, '', 'Ceri mendengarkan', false) ?>
    <h1>cerita ke ceri,<br><em>tanpa nama.</em></h1>
    <p>tulis aja apa yang lagi berat, sepanjang atau sependek yang kamu mau. nggak perlu daftar, nggak perlu rapi.</p>
  </div>

  <form class="curhat-form" method="post" action="kotak-curhat.php" autocomplete="off">
    <?php if ($galat): ?><div class="curhat-galat" role="alert"><?= e($galat) ?></div><?php endif; ?>
    <?= csrf_field() ?>
    <?= function_exists('honeypot_field') ? honeypot_field() : '' ?>
    <label class="judul" for="isi">lagi kepikiran apa?</label>
    <textarea id="isi" name="isi" maxlength="1500" required placeholder="nggak tau kenapa, tapi..."><?= e($lama['isi']) ?></textarea>
    <div class="curhat-hitung"><span id="hitung">0</span>/1500</div>

    <label class="judul" style="margin-top:12px">rasanya lebih ke...</label>
    <div class="chip-baris">
      <?php foreach ($SUASANA as $k => $label): ?>
      <label><input type="radio" name="suasana" value="<?= e($k) ?>"<?= $lama['suasana'] === $k ? ' checked' : '' ?>><span><?= e($label) ?></span></label>
      <?php endforeach; ?>
    </div>

    <label class="judul" for="panggilan">nama panggilan (boleh kosong / samaran)</label>
    <input type="text" id="panggilan" name="panggilan" maxlength="30" value="<?= e($lama['panggilan']) ?>" placeholder="misal: kucing oren">

    <label class="izin"><input type="checkbox" name="izin" value="1"<?= $lama['izin'] ? ' checked' : '' ?>><span>boleh dibales ceri lewat konten, <b>tanpa nama dan tanpa detail yang bisa ngenalin aku</b> (ceritanya diparafrasakan).</span></label>
    <button type="submit" class="curhat-kirim">kirim ke ceri</button>
    <ul class="curhat-janji">
      <li>kami nggak nyimpan nama asli, email, atau nomor kamu. jangan tulis data pribadi ya.</li>
      <li>ceri nggak bisa bales satu-satu di sini. kalau pengen ngobrol dua arah, pilih <a href="/?src=curhat#talents" style="color:#EAF0FF">teman cerita</a>.</li>
      <li>kotak ini bukan layanan darurat.</li>
    </ul>
  </form>
  <?= ceri_kotak_bantuan() ?>
  <p class="ceri-kecil"><a href="/ceri">← kembali ke Ruang Ceri</a></p>
<?php endif; ?>
</div>
</main>
<script>
(function(){
  var t=document.getElementById('isi'),h=document.getElementById('hitung');
  if(t&&h){var u=function(){h.textContent=t.value.length;};t.addEventListener('input',u);u();}
  document.querySelectorAll('[data-ev]').forEach(function(a){a.addEventListener('click',function(){try{navigator.sendBeacon('ceri-api.php?aksi=ev&e='+a.getAttribute('data-ev'));}catch(e){}});});
})();
</script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
