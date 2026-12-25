<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
aplikasi_tolak_rental(); /* Aplikasi Android tidak memuat Rental Pacar Offline (8 Des 2026). */
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/orders.php';
require_once __DIR__ . '/includes/offline.php';
require_once __DIR__ . '/includes/foto.php';
require_once __DIR__ . '/includes/talent-urut.php';
require_once __DIR__ . '/includes/talent-kontrol.php';
require_once __DIR__ . '/includes/ikon.php';
require_once __DIR__ . '/includes/rental-saring.php';

$pdo = temancerita_db();

/* Syarat umum tampil sama dengan beranda, ditambah syarat offline date dari
   includes/offline.php: terdaftar, sedang menerima pesanan, punya tarif, dan
   KTP-nya terverifikasi. is_verified (verifikasi email) sengaja tidak dipakai;
   dulu kolom itu dikira tanda identitas sudah diperiksa, padahal bukan. */
$talents = $pdo->query(
    'SELECT * FROM talents
      WHERE is_approved = 1 AND is_active = 1 AND arsip_pada IS NULL AND akun_uji = 0
        AND ' . offline_syarat_sql() . '
      ORDER BY created_at DESC'
)->fetchAll();

/* Urutannya ikut aturan beranda: unggulan pilihan admin di depan, lalu
   performa dan kelengkapan profil. */
if ($talents) {
    $idOffline = array_map(static fn ($t) => (int) $t['id'], $talents);
    $talents = urut_talent($talents, talent_kontrol_order($pdo, $idOffline), get_rating_stats_bulk($pdo, $idOffline));
}

$ratingStats = get_rating_stats_bulk($pdo, array_map(fn($t) => (int) $t['id'], $talents));
$customer = current_customer($pdo);

/* Saringan umur, kota, dan kelamin (17 Nov 2026). Semua kartu tetap
   dikirim ke browser supaya saringannya bisa diubah tanpa memuat ulang;
   yang tidak cocok dengan saringan di alamat diberi atribut hidden. Tanpa
   JavaScript formulirnya tetap jalan lewat tombol Terapkan. */
$saring = rental_saring_dari($_GET);
$kotaList = rental_daftar_kota($talents);
$jumlahSemua = count($talents);
$jumlahCocok = 0;
foreach ($talents as $t) {
    if (rental_cocok($t, $saring)) {
        $jumlahCocok++;
    }
}
$adaSaring = $saring['umur'] !== '' || $saring['gender'] !== '' || $saring['kota'] !== '';

require_once __DIR__ . '/includes/seo.php';
$page_title = 'Rental Pacar: Sewa Teman Jalan & Kondangan | TemanCerita';
$page_description = 'Rental pacar untuk menemani kondangan, acara keluarga, atau jalan-jalan. Hanya di tempat umum, talent terverifikasi KTP, minimal dua jam, aturan jelas sejak awal.';
$page_jsonld = [seo_remah(['Beranda' => rtrim(APP_URL, '/') . '/', 'Rental Pacar' => rtrim(APP_URL, '/') . '/rental-offline.php'])];
/* Halaman yang sudah disaring isinya sama dengan halaman utamanya, jadi
   mesin pencari diarahkan ke alamat tanpa saringan. */
if ($adaSaring) {
    $page_canonical = rtrim(APP_URL, '/') . '/rental-offline.php';
}
/* Gaya halaman ini, termasuk kartu foto besarnya, ada di berkasnya sendiri. */
$page_css = ['offline.css'];
require_once __DIR__ . '/includes/header.php';
?>

<section class="ro-hero">
    <div class="container">
        <span class="sec-label">Layanan Terpisah</span>
        <h1>Rental Pacar</h1>
        <p class="ro-sub">Ketemu langsung, bukan lewat layar.</p>
        <p>Butuh rental pacar untuk menemani secara langsung? Jalan-jalan, makan, menemani acara keluarga, atau sekadar teman jalan biar tidak sendirian. Talent di halaman ini adalah mereka yang memang bersedia bertemu langsung, dan identitas setiap talent sudah kami cocokkan dengan KTP.</p>
        <div class="ro-note">
            <span>Durasi 2 sampai 8 jam</span>
            <span>Tarif ditentukan tiap talent</span>
            <span>Hanya di tempat umum</span>
            <span>KTP terverifikasi</span>
        </div>
    </div>
</section>

<section style="padding:8px 0 72px">
    <div class="container">
        <div class="ro-rules">
            <h3>Aturan layanan</h3>
            <ul>
                <li>Setiap talent di halaman ini sudah dicocokkan identitasnya dengan KTP oleh tim TemanCerita.</li>
                <li>Layanan ini murni menemani. Tidak ada layanan di luar itu, dalam bentuk apa pun.</li>
                <li>Pertemuan hanya berlangsung di tempat umum seperti kafe, mall, restoran, atau lokasi acara.</li>
                <li>Talent berhak menolak atau menghentikan sesi kapan saja jika merasa tidak nyaman, tanpa perlu alasan.</li>
                <li>Biaya transportasi, makan, dan tiket masuk ditanggung customer, terpisah dari tarif per jam.</li>
                <li>Pemesanan wajib lewat admin agar tercatat dan bisa ditindaklanjuti kalau terjadi masalah.</li>
            </ul>
        </div>

        <?php if ($talents): ?>
        <form class="rp-saring" id="rpSaring" method="get" action="rental-offline.php" role="search" aria-label="Saring talent rental pacar">
            <?php /* 30 Nov 2026: cari nama talent, supaya customer langganan tidak perlu menggulir. */ ?>
            <div class="rp-baris">
                <label class="rp-label" for="rpNama">Nama</label>
                <div class="rp-kota">
                    <div class="rp-cari"><svg class="tc-ikon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true" focusable="false"><circle cx="11" cy="11" r="6.5"/><path d="M16 16l4.5 4.5"/></svg><input type="search" id="rpNama" name="nama" value="<?= e(mb_substr((string) ($_GET['nama'] ?? ''), 0, 40)) ?>" placeholder="Cari nama talent" autocomplete="off" autocapitalize="off" spellcheck="false" maxlength="40"></div>
                </div>
            </div>
            <div class="rp-baris">
                <span class="rp-label" id="rpLabelUmur">Umur</span>
                <div class="rp-pilih" role="radiogroup" aria-labelledby="rpLabelUmur">
                    <label class="rp-chip"><input type="radio" name="umur" value="" <?= $saring['umur'] === '' ? 'checked' : '' ?>><span>Semua</span></label>
                    <?php foreach (RENTAL_UMUR as $kunci => $k): ?>
                        <label class="rp-chip"><input type="radio" name="umur" value="<?= e($kunci) ?>" <?= $saring['umur'] === $kunci ? 'checked' : '' ?>><span><?= e($k['label']) ?> tahun</span></label>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="rp-baris">
                <span class="rp-label" id="rpLabelGender">Kelamin</span>
                <div class="rp-pilih" role="radiogroup" aria-labelledby="rpLabelGender">
                    <label class="rp-chip"><input type="radio" name="gender" value="" <?= $saring['gender'] === '' ? 'checked' : '' ?>><span>Semua</span></label>
                    <?php foreach (RENTAL_GENDER as $kunci => $label): ?>
                        <label class="rp-chip"><input type="radio" name="gender" value="<?= e($kunci) ?>" <?= $saring['gender'] === $kunci ? 'checked' : '' ?>><span><?= e($label) ?></span></label>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="rp-baris">
                <label class="rp-label" for="rpKota">Kota</label>
                <div class="rp-kota">
                    <div class="rp-cari">
                        <?= ikon('pin') ?>
                        <input type="search" id="rpKota" name="kota" value="<?= e($saring['kota']) ?>" placeholder="Cari kota, misalnya Jakarta" list="rpKotaList" autocomplete="off" maxlength="60">
                    </div>
                    <datalist id="rpKotaList">
                        <?php foreach ($kotaList as $k): ?><option value="<?= e($k['nama']) ?>"></option><?php endforeach; ?>
                    </datalist>
                    <?php if ($kotaList): ?>
                    <div class="rp-kota-cepat" aria-label="Kota yang tersedia">
                        <?php /* Delapan kota dengan talent terbanyak tampil dulu, sisanya
                                 lewat tombol "Kota lainnya" supaya barisnya tidak penuh. */
                        $kotaTampil = 8; ?>
                        <?php foreach ($kotaList as $urutKota => $k): $aktifKota = mb_strtolower($saring['kota']) === mb_strtolower($k['nama']); ?>
                            <button type="button" class="rp-kota-chip<?= $aktifKota ? ' aktif' : '' ?><?= $urutKota >= $kotaTampil && !$aktifKota ? ' rp-kota-lebih' : '' ?>" data-kota="<?= e($k['nama']) ?>"><?= e($k['nama']) ?> <small><?= (int) $k['jumlah'] ?></small></button>
                        <?php endforeach; ?>
                        <?php if (count($kotaList) > $kotaTampil): ?>
                            <button type="button" class="rp-kota-semua" id="rpKotaSemua" aria-expanded="false">+<?= count($kotaList) - $kotaTampil ?> kota lainnya</button>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
            <div class="rp-kaki">
                <p class="rp-jumlah" id="rpJumlah" aria-live="polite">Menampilkan <?= (int) $jumlahCocok ?> dari <?= (int) $jumlahSemua ?> talent</p>
                <div class="rp-tombol">
                    <a class="rp-hapus" id="rpHapus" href="rental-offline.php"<?= $adaSaring ? '' : ' hidden' ?>>Hapus saringan</a>
                    <button type="submit" class="rp-terapkan">Terapkan</button>
                </div>
            </div>
        </form>
        <?php endif; ?>

        <div class="ro-empty" id="rpKosong"<?= ($talents && $jumlahCocok === 0) ? '' : ' hidden' ?>>
            Belum ada talent yang cocok dengan saringan ini.<br>
            Coba kelompok umur lain atau kosongkan pencarian kota. <a href="rental-offline.php" data-rp-reset>Tampilkan semua talent</a>
        </div>

        <div class="of-grid" id="ofGrid">
            <?php if (!$talents): ?>
                <div class="ro-empty">
                    Belum ada talent yang membuka rental pacar saat ini.<br>
                    Pendaftarannya khusus talent yang identitasnya sudah dicocokkan dengan KTP, jadi daftarnya terisi bertahap.
                    Sambil menunggu, kamu bisa <a href="/#talents">ngobrol dulu dengan talent kami</a>.
                </div>
            <?php endif; ?>

            <?php
/* Kartu foto besar. Fotonya diambil dari beberapa salinan (560, 900, dan
   1200 piksel) lewat srcset, dan browser memilih yang pas dengan lebar
   kartu dan kerapatan layarnya. Tiga kartu pertama dimuat langsung, sisanya
   saat digulir. */
$ukuranFoto = '(max-width: 560px) calc(100vw - 48px), (max-width: 980px) calc(50vw - 36px), 336px';
?>
<?php
/* Jumlah order selesai per talent (8 Des 2026). */
$jumlahSelesaiOf = [];
try {
    foreach ($pdo->query("SELECT talent_id, COUNT(*) AS n FROM orders WHERE status = 'completed' GROUP BY talent_id") as $__b) {
        $jumlahSelesaiOf[(int) $__b['talent_id']] = (int) $__b['n'];
    }
} catch (Throwable $__e) {
    $jumlahSelesaiOf = [];
}
?>
<?php foreach ($talents as $urutan => $t): ?>
<?php
$id = (int) $t['id'];
$stats = $ratingStats[$id] ?? ['average' => 0.0, 'count' => 0];
$offRate = (int) $t['offline_rate_per_hour'];
$foto = $t['photo_path'] ? foto_set((string) $t['photo_path']) : null;
$hobi = trim((string) ($t['hobbies'] ?? ''));
$bio = trim((string) ($t['bio'] ?? ''));
?>
<article class="talent-card of-kartu reveal" id="offline-<?= $id ?>" data-umur="<?= e(rental_kelompok_umur((int) $t['age'])) ?>" data-gender="<?= e(strtoupper((string) $t['gender'])) ?>" data-kota="<?= e(mb_strtolower(trim((string) $t['city']))) ?>"<?= rental_cocok($t, $saring) ? '' : ' hidden' ?>>
  <div class="of-bingkai">
    <?php if ($foto): ?>
    <button type="button" class="of-foto" data-besar="<?= e($foto['besar']) ?>" data-nama="<?= e($t['name']) ?>" data-ket="<?= e(rental_rapikan_kota((string) $t['city']) . ' · ' . (int) $t['age'] . ' tahun') ?>" aria-label="Lihat foto <?= e($t['name']) ?>">
      <img src="<?= e($foto['src']) ?>"<?php if ($foto['srcset'] !== ''): ?> srcset="<?= e($foto['srcset']) ?>" sizes="<?= e($ukuranFoto) ?>"<?php endif; ?> alt="<?= e($t['name']) ?>" width="900" height="1125" loading="<?= $urutan < 3 ? 'eager' : 'lazy' ?>" decoding="async"<?= $urutan === 0 ? ' fetchpriority="high"' : '' ?>>
      <span class="of-perbesar"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true" focusable="false"><circle cx="11" cy="11" r="6.5"/><path d="M16 16l4.5 4.5M11 8.5v5M8.5 11h5"/></svg></span>
    </button>
    <?php else: ?>
    <div class="of-foto of-inisial" style="background:<?= e(avatar_color($t['email'])) ?>"><?= e(initials($t['name'])) ?></div>
    <?php endif; ?>
    <?php if ($stats['count'] > 0): ?><span class="of-bintang">&#9733; <?= number_format($stats['average'], 1) ?></span><?php endif; ?>
  </div>
  <div class="of-isi">
    <h3 class="of-nama"><span class="talent-nama"><?= e($t['name']) ?></span><span class="of-umur">, <?= (int) $t['age'] ?></span></h3>
    <div class="of-baris"><?= ktp_lencana($t) ?><span class="of-kota"><?= ikon('pin') ?><?= e(rental_rapikan_kota((string) $t['city'])) ?></span></div>
    <?php foreach (label_sesi_ulasan((int) ($jumlahSelesaiOf[$id] ?? 0), (int) $stats['count']) as $barisLabel): ?><div><span class="profil-selesai" style="margin:6px 0 0"><?= e($barisLabel) ?></span></div><?php endforeach; ?>
    <div class="talent-rating">
      <span class="stars-static"><?= render_stars($stats['average']) ?></span>
      <?php if ($stats['count'] > 0): ?>
      <span class="rating-num"><?= number_format($stats['average'], 1) ?> dari <?= (int) $stats['count'] ?> rating</span>
      <?php else: ?>
      <span class="rating-num">Belum ada rating</span>
      <?php endif; ?>
    </div>
    <?php if ($hobi !== ''): ?><p class="of-hobi"><strong>Hobi:</strong> <?= e($hobi) ?></p><?php endif; ?>
    <?php if ($bio !== ''): ?>
    <p class="of-bio" id="bio-offline-<?= $id ?>"><?= e($bio) ?></p>
    <button type="button" class="of-bio-lagi" hidden aria-expanded="false" aria-controls="bio-offline-<?= $id ?>">Selengkapnya</button>
    <?php endif; ?>
  </div>
  <div class="talent-bottom">
    <div class="talent-rate"><strong><?= e(format_rupiah($offRate)) ?></strong> <span class="of-per">/ jam</span></div>
    <button type="button" class="btn-chat" data-pesan-offline="<?= $id ?>" data-nama-talent="<?= e($t['name']) ?>" data-harga="<?= $offRate ?>">Ajak Ketemuan</button>
  </div>
</article>
<?php endforeach; ?>
        </div>
    </div>
</section>

<div class="modal-overlay" id="offlineModal">
    <div class="modal-box">
        <button class="modal-close" onclick="closeOfflineModal()">&times;</button>
        <h3>Pesan Sesi Offline</h3>
        <p class="modal-sub">Dengan <strong id="ofName"></strong></p>
        <form id="offlineForm" method="post" action="create-order.php">
            <?= csrf_field() ?>
            <input type="hidden" name="talent_id" id="ofTalentId">
            <input type="hidden" name="service_type" value="offline">
            <div class="form-group">
                <label>Durasi Pertemuan</label>
                <select name="duration_minutes" id="ofDuration" required>
                    <?php foreach (OFFLINE_DURATIONS as $d): ?>
                        <option value="<?= (int) $d ?>"><?= e(duration_label((int) $d)) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="modal-price">Estimasi total <strong id="ofPrice">Rp0</strong></div>
            <?php if (!$customer): ?>
                <div class="om-tamu" style="border-top:1px solid var(--border);margin-top:4px;padding-top:16px">
                    <div class="form-group">
                        <label>Nama kamu *</label>
                        <input type="text" name="tamu_nama" maxlength="100" placeholder="Nama yang dipakai ketemuan" required>
                    </div>
                    <div class="form-group">
                        <label>Nomor WhatsApp *</label>
                        <input type="tel" name="tamu_hp" maxlength="20" placeholder="08xxxxxxxxxx" required>
                    </div>
                    <div class="form-group">
                        <label>Email <span style="font-weight:400;font-size:12px;color:var(--text2);margin-left:4px">boleh dikosongkan</span></label>
                        <input type="email" name="tamu_email" maxlength="190" placeholder="kamu@email.com">
                    </div>
                    <p style="margin:2px 0 0;font-size:12.5px;line-height:1.6;color:var(--text2)">Pesan sekarang tanpa akun. Kalau kamu <a href="masuk.php" style="color:#C8DCFF">masuk dulu</a>, pesananmu tercatat di riwayat dan belanjanya ikut membuka potongan sampai <?= (int) lvc_diskon_tertinggi($pdo) ?> persen.</p>
                </div>
            <?php endif; ?>
            <p class="form-note">Belum termasuk transportasi, makan, dan tiket masuk. Detail tempat dan waktu dibicarakan bersama admin.</p>
            <button type="submit" class="btn btn-primary btn-block">Lanjut ke WhatsApp</button>
        </form>
    </div>
</div>

<script>
window.TC_OFFLINE_RATE = 0;
/* Sudah masuk sebagai customer atau belum. Dipakai jendela pesanan untuk
   memilih antara formulir dan ajakan masuk. */
window.TC_OFFLINE_LOGIN = <?= $customer ? 'true' : 'false' ?>;

function openOfflineModal(id, name, rate, isLoggedIn) {
  document.getElementById('ofTalentId').value = id;
  document.getElementById('ofName').textContent = name;
  window.TC_OFFLINE_RATE = rate;
  updateOfflinePrice();
  /* Formulirnya selalu tampil. Yang belum masuk mengisi nama dan nomor di
     dalam formulir yang sama. */
  document.getElementById('offlineForm').style.display = '';
  document.getElementById('offlineModal').classList.add('open');
}

function closeOfflineModal() {
  document.getElementById('offlineModal').classList.remove('open');
}

function updateOfflinePrice() {
  const dur = parseInt(document.getElementById('ofDuration').value, 10);
  const total = Math.round(window.TC_OFFLINE_RATE * dur / 60);
  document.getElementById('ofPrice').textContent = 'Rp' + total.toLocaleString('id-ID');
}

/* Tombol Ajak Ketemuan membawa datanya di atribut data-*, bukan di onclick.
   Dulu nama talent ditulis lewat json_encode di dalam onclick berpetik dua.
   json_encode memberi petik dua di kedua ujung nama, jadi atributnya
   terpotong di situ, onclick-nya tidak pernah terpasang, dan tombolnya diam
   saja waktu ditekan. Satu pendengar untuk semua tombol. */
document.addEventListener('click', function (e) {
  const tombol = e.target && e.target.closest ? e.target.closest('[data-pesan-offline]') : null;
  if (!tombol) { return; }
  e.preventDefault();
  openOfflineModal(
    parseInt(tombol.getAttribute('data-pesan-offline'), 10),
    tombol.getAttribute('data-nama-talent') || '',
    parseInt(tombol.getAttribute('data-harga'), 10) || 0,
    window.TC_OFFLINE_LOGIN
  );
});

document.addEventListener('keydown', function (e) {
  if ((e.key === 'Escape' || e.key === 'Esc') && document.getElementById('offlineModal').classList.contains('open')) { closeOfflineModal(); }
});

document.addEventListener('DOMContentLoaded', function () {
  const sel = document.getElementById('ofDuration');
  if (sel) sel.addEventListener('change', updateOfflinePrice);
  const overlay = document.getElementById('offlineModal');
  if (overlay) overlay.addEventListener('click', function (e) { if (e.target === overlay) closeOfflineModal(); });

  /* Datang dari profil talent (rental-offline.php#offline-12): kartunya
     digulir ke tengah dan disorot sebentar supaya langsung ketemu. */
  const cocok = /^#offline-(\d+)$/.exec(window.location.hash);
  const kartu = cocok ? document.getElementById('offline-' + cocok[1]) : null;
  if (kartu) {
    kartu.classList.add('of-sorot', 'visible');
    kartu.scrollIntoView({ block: 'center' });
    setTimeout(function () { kartu.classList.remove('of-sorot'); }, 2600);
  }
});
</script>

<script>
/* Saringan Rental Pacar: umur, kelamin, dan kota. Kartu disembunyikan dan
   dimunculkan di tempat, alamat halaman ikut diperbarui supaya hasilnya
   bisa dibagikan, dan tombol Terapkan disembunyikan karena tidak perlu. */
(function () {
  var form = document.getElementById('rpSaring');
  if (!form) { return; }
  var kartu = Array.prototype.slice.call(document.querySelectorAll('#ofGrid .of-kartu'));
  var kota = document.getElementById('rpKota');
  var namaIn = document.getElementById('rpNama');
  function normNama(t) { return String(t || '').normalize('NFKC').toLowerCase().replace(/\s+/g, ' ').trim(); }
  function namaKartu(c) { if (c.__nama === undefined) { var e = c.querySelector('.talent-nama'); c.__nama = normNama(e ? e.textContent : ''); } return c.__nama; }
  var jumlah = document.getElementById('rpJumlah');
  var kosong = document.getElementById('rpKosong');
  var hapus = document.getElementById('rpHapus');
  var chipKota = Array.prototype.slice.call(form.querySelectorAll('.rp-kota-chip'));
  form.classList.add('rp-js');

  function nilai(nama) {
    var r = form.querySelector('input[name="' + nama + '"]:checked');
    return r ? r.value : '';
  }

  function terapkan() {
    var umur = nilai('umur');
    var gender = nilai('gender');
    var k = (kota.value || '').replace(/\s+/g, ' ').trim().toLowerCase();
    var nm = namaIn ? normNama(namaIn.value) : '';
    var n = 0;
    kartu.forEach(function (c) {
      var cocok = (!umur || c.getAttribute('data-umur') === umur)
        && (!gender || c.getAttribute('data-gender') === gender)
        && (!k || (c.getAttribute('data-kota') || '').indexOf(k) !== -1)
        && (!nm || namaKartu(c).indexOf(nm) !== -1);
      c.hidden = !cocok;
      if (cocok) { n++; c.classList.add('visible'); }
    });
    jumlah.textContent = 'Menampilkan ' + n + ' dari ' + kartu.length + ' talent';
    kosong.hidden = n !== 0;
    hapus.hidden = !(umur || gender || k || nm);
    chipKota.forEach(function (b) { b.classList.toggle('aktif', !!k && (b.getAttribute('data-kota') || '').toLowerCase() === k); });

    var q = new URLSearchParams();
    if (umur) { q.set('umur', umur); }
    if (gender) { q.set('gender', gender); }
    if (k) { q.set('kota', kota.value.trim()); }
    if (nm) { q.set('nama', namaIn.value.trim()); }
    var alamat = location.pathname + (q.toString() ? '?' + q.toString() : '') + location.hash;
    try { history.replaceState(null, '', alamat); } catch (e) { /* abaikan */ }
  }

  form.addEventListener('change', function (e) { if (e.target.name === 'umur' || e.target.name === 'gender') { terapkan(); } });
  var jeda = null;
  kota.addEventListener('input', function () { clearTimeout(jeda); jeda = setTimeout(terapkan, 120); });
  if (namaIn) {
    namaIn.addEventListener('input', function () { clearTimeout(jeda); jeda = setTimeout(terapkan, 120); });
    if (namaIn.value.trim() !== '') { setTimeout(terapkan, 0); }
  }
  form.addEventListener('submit', function (e) { e.preventDefault(); terapkan(); });
  chipKota.forEach(function (b) {
    b.addEventListener('click', function () {
      var sama = b.classList.contains('aktif');
      kota.value = sama ? '' : (b.getAttribute('data-kota') || '');
      terapkan();
    });
  });
  function reset(e) {
    e.preventDefault();
    form.querySelectorAll('input[type=radio][value=""]').forEach(function (r) { r.checked = true; });
    kota.value = '';
    if (namaIn) { namaIn.value = ''; }
    terapkan();
  }
  hapus.addEventListener('click', reset);
  var semuaKota = document.getElementById('rpKotaSemua');
  if (semuaKota) {
    var teksAwal = semuaKota.textContent;
    semuaKota.addEventListener('click', function () {
      var buka = form.classList.toggle('rp-kota-buka');
      semuaKota.setAttribute('aria-expanded', buka ? 'true' : 'false');
      semuaKota.textContent = buka ? 'Tampilkan lebih sedikit' : teksAwal;
    });
  }
  var tautanReset = document.querySelector('[data-rp-reset]');
  if (tautanReset) { tautanReset.addEventListener('click', reset); }
})();
</script>

<?php /* Penampil foto. Satu untuk semua kartu. Fotonya utuh (tidak
   dipotong 4:5 seperti di kartu) dan sebesar layar. Panah kiri-kanan,
   geser jari, dan tombol panah keyboard berpindah ke talent sebelah, jadi
   orang bisa membandingkan wajah tanpa menutup dan membuka lagi. */ ?>
<div class="modal-overlay of-lihat" id="ofLihat" aria-hidden="true">
  <div class="of-lihat-isi" role="dialog" aria-modal="true" aria-labelledby="ofLihatNama">
    <p class="of-lihat-urut" id="ofLihatUrut" aria-live="polite"></p>
    <button type="button" class="of-lihat-tutup" id="ofLihatTutup" aria-label="Tutup">&times;</button>
    <button type="button" class="of-lihat-geser kiri" id="ofLihatKiri" aria-label="Foto sebelumnya">&#8249;</button>
    <figure class="of-lihat-bingkai"><img id="ofLihatGambar" alt=""></figure>
    <button type="button" class="of-lihat-geser kanan" id="ofLihatKanan" aria-label="Foto berikutnya">&#8250;</button>
    <div class="of-lihat-ket">
      <div><b id="ofLihatNama"></b><span id="ofLihatKet"></span></div>
      <button type="button" class="btn-chat" id="ofLihatAjak">Ajak Ketemuan</button>
    </div>
  </div>
</div>

<script>
(function () {
  var tirai = document.getElementById('ofLihat');
  if (!tirai) { return; }
  var gambar = document.getElementById('ofLihatGambar');
  var nama = document.getElementById('ofLihatNama');
  var ket = document.getElementById('ofLihatKet');
  var urut = document.getElementById('ofLihatUrut');
  var kiri = document.getElementById('ofLihatKiri');
  var kanan = document.getElementById('ofLihatKanan');
  var tutupX = document.getElementById('ofLihatTutup');
  var ajak = document.getElementById('ofLihatAjak');
  var semua = [];
  /* Hanya foto dari kartu yang sedang tampil, supaya geser kiri-kanan di
     penampil mengikuti hasil saringan. Dihitung ulang tiap kali dibuka. */
  function kumpulkan() {
    semua = Array.prototype.slice.call(document.querySelectorAll('.of-foto[data-besar]')).filter(function (f) {
      var k = f.closest('.of-kartu');
      return !k || !k.hidden;
    });
  }
  var indeks = -1;
  var asal = null;

  function tampil(i) {
    if (!semua.length) { return; }
    indeks = (i + semua.length) % semua.length;
    var t = semua[indeks];
    gambar.src = t.getAttribute('data-besar') || '';
    gambar.alt = t.getAttribute('data-nama') || '';
    nama.textContent = t.getAttribute('data-nama') || '';
    ket.textContent = t.getAttribute('data-ket') || '';
    urut.textContent = semua.length > 1 ? (indeks + 1) + ' / ' + semua.length : '';
  }

  function buka(t) {
    kumpulkan();
    asal = t;
    tampil(semua.indexOf(t));
    kiri.hidden = kanan.hidden = semua.length < 2;
    tirai.classList.add('open');
    tirai.setAttribute('aria-hidden', 'false');
    document.body.style.overflow = 'hidden';
    document.body.classList.add('jendela-terbuka');
    tutupX.focus();
  }

  function tutup() {
    if (!tirai.classList.contains('open')) { return; }
    tirai.classList.remove('open');
    tirai.setAttribute('aria-hidden', 'true');
    document.body.style.overflow = '';
    document.body.classList.remove('jendela-terbuka');
    /* Dikosongkan supaya foto sebelumnya tidak sempat berkedip waktu
       penampil dibuka lagi untuk talent lain. */
    gambar.removeAttribute('src');
    if (asal) { asal.focus(); asal = null; }
  }

  document.addEventListener('click', function (e) {
    var t = e.target && e.target.closest ? e.target.closest('.of-foto[data-besar]') : null;
    if (t) { e.preventDefault(); buka(t); }
  });
  kiri.addEventListener('click', function () { tampil(indeks - 1); });
  kanan.addEventListener('click', function () { tampil(indeks + 1); });
  tutupX.addEventListener('click', tutup);
  tirai.addEventListener('click', function (e) {
    if (e.target === tirai || e.target.classList.contains('of-lihat-isi') || e.target.classList.contains('of-lihat-bingkai')) { tutup(); }
  });

  /* Tombol Ajak Ketemuan menekan tombol asli di kartunya, bukan memanggil
     openOfflineModal dengan salinan datanya, supaya tarif dan alur
     pesanannya selalu sama dengan kartu. */
  ajak.addEventListener('click', function () {
    var kartu = semua[indeks] ? semua[indeks].closest('.of-kartu') : null;
    var asli = kartu ? kartu.querySelector('.talent-bottom .btn-chat') : null;
    asal = null;
    tutup();
    if (asli) { asli.click(); }
  });

  document.addEventListener('keydown', function (e) {
    if (!tirai.classList.contains('open')) { return; }
    if (e.key === 'Escape' || e.key === 'Esc') { tutup(); }
    else if (e.key === 'ArrowLeft' && semua.length > 1) { tampil(indeks - 1); }
    else if (e.key === 'ArrowRight' && semua.length > 1) { tampil(indeks + 1); }
    else if (e.key === 'Tab') {
      /* Fokus diputar di dalam penampil, tidak lari ke halaman di belakangnya. */
      var bisa = [tutupX, kiri, kanan, ajak].filter(function (b) { return !b.hidden; });
      var pos = bisa.indexOf(document.activeElement);
      e.preventDefault();
      bisa[(pos + (e.shiftKey ? -1 : 1) + bisa.length) % bisa.length].focus();
    }
  });

  var awalX = null;
  tirai.addEventListener('touchstart', function (e) { awalX = e.touches.length === 1 ? e.touches[0].clientX : null; }, { passive: true });
  tirai.addEventListener('touchend', function (e) {
    if (awalX === null || semua.length < 2) { return; }
    var geser = e.changedTouches[0].clientX - awalX;
    awalX = null;
    if (Math.abs(geser) > 50) { tampil(indeks + (geser < 0 ? 1 : -1)); }
  }, { passive: true });

  /* Bio dipotong tiga baris. Tombol Selengkapnya cuma muncul kalau memang
     ada yang terpotong, dan dihitung ulang kalau lebar layar berubah. */
  function cekBio() {
    Array.prototype.forEach.call(document.querySelectorAll('.of-bio'), function (p) {
      var tombol = p.nextElementSibling;
      if (!tombol || !tombol.classList.contains('of-bio-lagi') || p.classList.contains('terbuka')) { return; }
      tombol.hidden = !(p.scrollHeight > p.clientHeight + 2);
    });
  }
  document.addEventListener('click', function (e) {
    var tombol = e.target && e.target.closest ? e.target.closest('.of-bio-lagi') : null;
    if (!tombol) { return; }
    var p = tombol.previousElementSibling;
    var terbuka = p.classList.toggle('terbuka');
    tombol.textContent = terbuka ? 'Tutup' : 'Selengkapnya';
    tombol.setAttribute('aria-expanded', terbuka ? 'true' : 'false');
  });
  var jeda = null;
  window.addEventListener('resize', function () { clearTimeout(jeda); jeda = setTimeout(cekBio, 150); });
  if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', cekBio); } else { cekBio(); }
  window.addEventListener('load', cekBio);
})();
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
