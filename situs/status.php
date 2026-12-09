<?php
/**
 * Status (8 Des 2026). Lihat includes/status.php.
 */
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/status.php';
require_once __DIR__ . '/includes/profil.php';

$pdo = temancerita_db();
$siap = status_siap($pdo);
$pilihPeran = (string) ($_POST['sebagai'] ?? '');
$saya = $siap ? status_saya($pdo, $pilihPeran) : null;
$talentSaya = current_talent($pdo);
$customerSaya = current_customer($pdo);
$duaPeran = $talentSaya && $customerSaya && (int) ($customerSaya['tamu'] ?? 0) === 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    if (!$saya) {
        flash_set('error', 'Masuk dulu untuk membuat status.');
        redirect('masuk.php');
    }
    $h = status_buat($pdo, $saya, (string) ($_POST['teks'] ?? ''), $_FILES['foto'] ?? ['error' => UPLOAD_ERR_NO_FILE]);
    flash_set($h['ok'] ? 'success' : 'error', $h['ok'] ? 'Status kamu sudah tayang. Hilang sendiri setelah 24 jam.' : (string) $h['error']);
    redirect('status.php');
}

$saring = (string) ($_GET['saring'] ?? 'semua');
if (!in_array($saring, ['semua', 'talent', 'customer'], true)) {
    $saring = 'semua';
}
$daftar = $siap ? status_daftar($pdo, $saya, $saring) : [];
if ($siap) {
    status_bersihkan($pdo);
}
$flash = flash_get();

$page_title = 'Status | TemanCerita';
$page_description = 'Status terbaru dari talent dan teman-teman TemanCerita. Hilang sendiri setelah 24 jam.';
$page_noindex = true;
$page_css = ['status.css'];
require_once __DIR__ . '/includes/header.php';

$warnaTeks = ['#1B3C9E,#0F2D8A', '#6B3FA0,#3B1F70', '#B4456B,#6E1F45', '#1F7A6B,#0F4A44', '#B8742A,#6E3F12'];
?>
<main class="container st-bungkus">
    <div class="st-kepala">
        <h1>Status</h1>
        <p>Cerita singkat dari talent dan teman-teman. Hilang sendiri setelah 24 jam.</p>
    </div>

    <?php if ($flash): ?>
        <div class="st-pesan <?= $flash['type'] === 'success' ? 'ok' : 'galat' ?>"><?= e($flash['message']) ?></div>
    <?php endif; ?>

    <?php if ($saya): ?>
        <details class="st-tulis" id="tulis">
            <summary>
                <span class="st-av"><?= e(initials($saya['nama'])) ?></span>
                <span class="st-ajak">Lagi kepikiran apa, <?= e(status_nama_tampil($saya['tipe'], $saya['nama'])) ?>?</span>
                <span class="st-plus" aria-hidden="true">+</span>
            </summary>
            <form method="post" enctype="multipart/form-data" class="st-form">
                <?= csrf_field() ?>
                <textarea name="teks" id="stTeks" rows="4" maxlength="<?= STATUS_MAKS_TEKS ?>" placeholder="Tulis status kamu…"></textarea>
                <div class="st-hitung"><span id="stHitung">0</span>/<?= STATUS_MAKS_TEKS ?></div>
                <img id="stPratinjau" alt="" hidden>
                <div class="st-alat">
                    <label class="st-foto-btn">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3.5" y="5" width="17" height="14" rx="2.5"/><circle cx="9" cy="10" r="1.8"/><path d="m20.5 16-4.5-4.5L7 19"/></svg>
                        <span>Foto</span>
                        <input type="file" name="foto" id="stFoto" accept="image/jpeg,image/png,image/webp" hidden>
                    </label>
                    <?php if ($duaPeran): ?>
                        <select name="sebagai" class="st-sebagai" aria-label="Posting sebagai">
                            <option value="talent">sebagai talent</option>
                            <option value="customer">sebagai customer</option>
                        </select>
                    <?php endif; ?>
                    <button type="submit" class="st-kirim" id="stKirim">Posting</button>
                </div>
                <p class="st-aturan">Tanpa nomor HP, tautan, atau akun media sosial. Konten seksual, kasar, atau menipu akan dihapus dan akunnya bisa diblokir.</p>
            </form>
        </details>
    <?php else: ?>
        <div class="st-tamu">
            <b>Mau ikut bikin status?</b>
            <span>Masuk atau daftar gratis dulu, ya.</span>
            <a class="btn btn-primary" href="masuk.php">Masuk</a>
        </div>
    <?php endif; ?>

    <div class="st-saring" role="tablist">
        <?php foreach (['semua' => 'Semua', 'talent' => 'Talent', 'customer' => 'Customer'] as $k => $l): ?>
            <a href="status.php?saring=<?= $k ?>" class="<?= $saring === $k ? 'aktif' : '' ?>" role="tab" aria-selected="<?= $saring === $k ? 'true' : 'false' ?>"><?= $l ?></a>
        <?php endforeach; ?>
    </div>

    <?php if (!$daftar): ?>
        <div class="st-kosong">
            <b>Belum ada status di sini.</b>
            <span><?= $saya ? 'Jadi yang pertama, yuk.' : 'Cek lagi nanti, ya.' ?></span>
        </div>
    <?php endif; ?>

    <div class="st-daftar">
    <?php foreach ($daftar as $s):
        $talent = $s['penulis_tipe'] === 'talent';
        $nama = status_nama_tampil($s['penulis_tipe'], (string) ($talent ? $s['t_nama'] : $s['c_nama']));
        $milikSaya = $saya && (($talent ? 't' : 'c') . (int) $s['penulis_id']) === $saya['kode'];
        $profil = $talent && !empty($s['t_nama']) ? talent_jalur_profil(['id' => $s['penulis_id'], 'name' => $s['t_nama']]) : '';
        $warna = explode(',', $warnaTeks[(int) $s['id'] % count($warnaTeks)]);
        ?>
        <article class="st-kartu" data-id="<?= (int) $s['id'] ?>">
            <header>
                <?php if ($talent && !empty($s['t_foto'])): ?>
                    <img class="st-av" src="<?= e('/' . ltrim((string) $s['t_foto'], '/')) ?>" alt="" width="40" height="40" loading="lazy">
                <?php else: ?>
                    <span class="st-av"><?= e(initials($nama)) ?></span>
                <?php endif; ?>
                <div class="st-siapa">
                    <?php if ($profil !== ''): ?><a href="<?= e($profil) ?>"><b><?= e($nama) ?></b></a><?php else: ?><b><?= e($nama) ?></b><?php endif; ?>
                    <span><span class="st-peran <?= $talent ? 'talent' : '' ?>"><?= $talent ? 'Talent' : 'Customer' ?></span> · <?= e(status_waktu((string) $s['created_at'])) ?></span>
                </div>
                <button type="button" class="st-menu" aria-label="Pilihan" data-milik="<?= $milikSaya ? '1' : '0' ?>">⋯</button>
            </header>
            <?php if (!empty($s['foto'])): ?>
                <?php if (trim((string) $s['teks']) !== ''): ?><p class="st-teks"><?= nl2br(e((string) $s['teks'])) ?></p><?php endif; ?>
                <img class="st-gambar" src="<?= e('/' . ltrim((string) $s['foto'], '/')) ?>" alt="Foto status <?= e($nama) ?>" loading="lazy">
            <?php else: ?>
                <div class="st-teks-besar" style="background:linear-gradient(140deg,<?= e($warna[0]) ?>,<?= e($warna[1]) ?>)"><?= nl2br(e((string) $s['teks'])) ?></div>
            <?php endif; ?>
            <footer>
                <button type="button" class="st-suka<?= !empty($s['saya_suka']) ? ' aktif' : '' ?>" aria-pressed="<?= !empty($s['saya_suka']) ? 'true' : 'false' ?>">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 20.2s-7.6-4.6-7.6-10.2A4.3 4.3 0 0 1 12 7.4 4.3 4.3 0 0 1 19.6 10c0 5.6-7.6 10.2-7.6 10.2Z"/></svg>
                    <span><?= (int) $s['jumlah_suka'] ?></span>
                </button>
                <?php if ($talent && $profil !== ''): ?>
                    <a class="st-ngobrol" href="<?= e($profil) ?>">Ngobrol sama <?= e(explode(' ', $nama)[0]) ?></a>
                <?php endif; ?>
            </footer>
        </article>
    <?php endforeach; ?>
    </div>
</main>

<div class="st-lembar" id="stLembar" hidden>
    <div class="st-lembar-isi" role="dialog" aria-modal="true" aria-label="Pilihan status">
        <div id="stLembarUtama">
            <button type="button" data-aksi="lapor-buka">Laporkan status</button>
            <button type="button" data-aksi="blokir">Sembunyikan semua status dari akun ini</button>
            <button type="button" data-aksi="hapus" class="bahaya">Hapus status saya</button>
        </div>
        <div id="stLembarLapor" hidden>
            <p>Kenapa status ini dilaporkan?</p>
            <?php foreach (STATUS_ALASAN as $k => $l): ?>
                <button type="button" data-aksi="lapor" data-alasan="<?= e($k) ?>"><?= e($l) ?></button>
            <?php endforeach; ?>
        </div>
        <button type="button" data-aksi="tutup" class="st-batal">Batal</button>
    </div>
</div>
<div class="st-toast" id="stToast" hidden></div>

<script>
(function(){
  var csrf=<?= json_encode(csrf_token()) ?>, masuk=<?= $saya ? 'true' : 'false' ?>;
  var toast=document.getElementById('stToast'), t0;
  function kabar(p){toast.textContent=p;toast.hidden=false;clearTimeout(t0);t0=setTimeout(function(){toast.hidden=true;},2600);}
  function kirim(aksi,id,extra){
    var fd=new FormData();fd.append('csrf_token',csrf);fd.append('aksi',aksi);fd.append('id',id);
    if(extra){for(var k in extra){fd.append(k,extra[k]);}}
    return fetch('status-aksi.php',{method:'POST',body:fd,credentials:'same-origin'}).then(function(r){return r.json();});
  }
  /* Penghitung huruf dan pratinjau foto */
  var ta=document.getElementById('stTeks'),hit=document.getElementById('stHitung');
  if(ta){ta.addEventListener('input',function(){hit.textContent=ta.value.length;});}
  var ft=document.getElementById('stFoto'),pr=document.getElementById('stPratinjau');
  if(ft){ft.addEventListener('change',function(){var f=ft.files&&ft.files[0];if(!f){pr.hidden=true;return;}pr.src=URL.createObjectURL(f);pr.hidden=false;});}
  var form=document.querySelector('.st-form');
  if(form){form.addEventListener('submit',function(){var b=document.getElementById('stKirim');b.disabled=true;b.textContent='Mengirim…';});}
  /* Suka */
  document.querySelectorAll('.st-suka').forEach(function(b){
    b.addEventListener('click',function(){
      if(!masuk){location.href='masuk.php';return;}
      var k=b.closest('.st-kartu'),n=b.querySelector('span');
      var aktif=!b.classList.contains('aktif');b.classList.toggle('aktif',aktif);n.textContent=Math.max(0,(+n.textContent)+(aktif?1:-1));
      kirim('suka',k.getAttribute('data-id')).then(function(j){if(j.ok){b.classList.toggle('aktif',j.suka);n.textContent=j.jumlah;}}).catch(function(){});
    });
  });
  /* Lembar pilihan */
  var lembar=document.getElementById('stLembar'),utama=document.getElementById('stLembarUtama'),lapor=document.getElementById('stLembarLapor'),idAktif=0,kartuAktif=null;
  function tutup(){lembar.hidden=true;utama.hidden=false;lapor.hidden=true;}
  document.querySelectorAll('.st-menu').forEach(function(b){
    b.addEventListener('click',function(){
      if(!masuk){location.href='masuk.php';return;}
      kartuAktif=b.closest('.st-kartu');idAktif=kartuAktif.getAttribute('data-id');
      var milik=b.getAttribute('data-milik')==='1';
      utama.querySelector('[data-aksi="hapus"]').hidden=!milik;
      utama.querySelector('[data-aksi="lapor-buka"]').hidden=milik;
      utama.querySelector('[data-aksi="blokir"]').hidden=milik;
      lembar.hidden=false;
    });
  });
  lembar.addEventListener('click',function(e){
    if(e.target===lembar){tutup();return;}
    var b=e.target.closest('button');if(!b)return;
    var a=b.getAttribute('data-aksi');
    if(a==='tutup'){tutup();return;}
    if(a==='lapor-buka'){utama.hidden=true;lapor.hidden=false;return;}
    if(a==='hapus'&&!confirm('Hapus status ini?'))return;
    var extra=a==='lapor'?{alasan:b.getAttribute('data-alasan')}:null;
    kirim(a,idAktif,extra).then(function(j){
      tutup();kabar(j.pesan||'Selesai.');
      if(j.ok&&(a==='lapor'||a==='blokir'||a==='hapus')){location.reload();}
    }).catch(function(){tutup();kabar('Gagal, coba lagi.');});
  });
})();
</script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
