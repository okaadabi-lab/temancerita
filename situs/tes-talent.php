<?php
/**
 * TemanCerita - Halaman tes seleksi untuk talent.
 *
 * Alurnya: layar pembuka berisi aturan, lalu talent menekan Mulai. Sejak
 * ditekan, waktu berjalan di sisi server (kolom mulai_pada), jadi menutup
 * tab atau menyegarkan halaman tidak menambah waktu. Jawaban disimpan
 * otomatis setiap dua puluh lima detik supaya tidak hilang kalau koneksi
 * terputus. Begitu dikumpulkan, jawaban terkunci.
 *
 * Pengaman pengumpulan: tes hanya bisa dikumpulkan lewat kotak konfirmasi
 * di halaman (bukan dialog bawaan browser) yang menyebut berapa soal masih
 * kosong, dan server menolak kiriman yang belum lengkap tanpa tanda "yakin".
 * Ini menutup kejadian talent baru menjawab satu soal lalu tesnya terkunci.
 */

require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/tes.php';

$pdo = temancerita_db();
require_talent_login();
$talent = current_talent($pdo);
if (!$talent) {
    logout_talent();
    redirect('masuk.php');
}

$talentId = (int) $talent['id'];

// Pendaftar Batch 2 (mulai 5 Okt 2026) memakai tes 30 soal yang selalu terbuka.
require_once __DIR__ . '/includes/angkatan.php';
if (angkatan_dari_tanggal((string) ($talent['created_at'] ?? '')) === 'baru') {
    redirect('tes-batch2.php');
}

// Selama tes belum dibuka admin, tidak ada yang bisa masuk ke sini.
if (!tes_dibuka($pdo)) {
    flash_set('error', 'Tes seleksi belum dibuka. Tunggu pengumuman dari tim kami di grup WhatsApp ya.');
    redirect('dashboard-talent.php');
}
$hasil = tes_hasil_talent($pdo, $talentId);
$hasil = $hasil ? tes_baca($hasil) : null;
$errors = [];
$peringatan = '';

// Tes yang ditinggal lewat dari batas waktu dikunci otomatis begitu halaman dibuka.
if ($hasil && $hasil['status'] === 'berjalan' && !tes_masih_boleh_kumpul($hasil)) {
    tes_kumpulkan($pdo, $hasil, $hasil['jawaban_arr'], true);
    $hasil = tes_baca((array) tes_hasil_talent($pdo, $talentId));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $aksi = $_POST['aksi'] ?? '';

    if ($aksi === 'mulai') {
        $mulai = tes_mulai($pdo, $talentId);
        if (!$mulai['ok']) {
            $errors[] = $mulai['error'];
            $hasil = $mulai['hasil'];
        } else {
            redirect('tes-talent.php?kerja=1');
        }
    } elseif ($aksi === 'simpan') {
        // Penyimpanan otomatis lewat fetch(). Selalu membalas JSON.
        header('Content-Type: application/json');
        if (!$hasil || $hasil['status'] !== 'berjalan') {
            echo json_encode(['ok' => false, 'alasan' => 'tidak_berjalan']);
            exit;
        }
        $jawaban = tes_bersihkan_jawaban($_POST['j'] ?? []);
        tes_simpan_sementara($pdo, (int) $hasil['id'], $jawaban);
        echo json_encode([
            'ok' => true,
            'sisa' => tes_sisa_detik($hasil),
            'terjawab' => tes_jumlah_terjawab($jawaban),
        ]);
        exit;
    } elseif ($aksi === 'kumpulkan') {
        if (!$hasil || $hasil['status'] !== 'berjalan') {
            $errors[] = 'Tes ini sudah pernah dikumpulkan.';
        } else {
            $jawaban = tes_bersihkan_jawaban($_POST['j'] ?? []);
            $habis = tes_sisa_detik($hasil) <= 0;
            $putusan = tes_boleh_kumpul($jawaban, $habis, ($_POST['yakin'] ?? '') === '1');
            if ($putusan['boleh']) {
                tes_kumpulkan($pdo, $hasil, $jawaban, $habis);
                redirect('tes-talent.php?selesai=1');
            }
            // Kiriman tanpa konfirmasi (misalnya tombol Enter yang tidak sengaja
            // mengirim formulir) tidak mengunci tes. Jawaban disimpan, talent lanjut.
            tes_simpan_sementara($pdo, (int) $hasil['id'], $jawaban);
            $peringatan = 'Jawaban kamu tersimpan, tapi belum dikumpulkan karena masih ada '
                . $putusan['kurang'] . ' soal yang kosong. Gulir ke bawah untuk lanjut mengerjakan. '
                . 'Tombol Kumpulkan ada di paling bawah halaman.';
        }
    }
    $hasil = tes_hasil_talent($pdo, $talentId);
    $hasil = $hasil ? tes_baca($hasil) : null;
}

$sedangKerja = $hasil && $hasil['status'] === 'berjalan';
$sudahSelesai = $hasil && $hasil['status'] !== 'berjalan';
$baruSelesai = isset($_GET['selesai']);

$page_title = 'Tes Seleksi Talent | TemanCerita';
$page_noindex = true; // halaman utilitas, tidak perlu masuk hasil pencarian
require_once __DIR__ . '/includes/header.php';
?>
<style>
.tes-wrap{max-width:820px;margin:0 auto;}
.tes-kartu{background:linear-gradient(160deg,#1D49AF 0%,#193E96 100%);border:1px solid var(--border);border-radius:18px;padding:26px 28px;margin-bottom:18px;}
.tes-kartu h2{margin:0 0 12px;font-size:22px;color:#FFF;}
.tes-kartu p{color:#EAF0FF;line-height:1.7;margin:0 0 12px;}
.tes-aturan{list-style:none;padding:0;margin:14px 0 0;}
.tes-aturan li{position:relative;padding:8px 0 8px 30px;color:#D8E4FA;font-size:14.5px;line-height:1.6;border-bottom:1px solid rgba(255,255,255,.07);}
.tes-aturan li:last-child{border-bottom:0;}
.tes-aturan li::before{content:"";position:absolute;left:6px;top:16px;width:8px;height:8px;border-radius:50%;background:#7BA5FF;}
.tes-bar{position:sticky;top:0;z-index:30;background:#13378A;border:1px solid var(--border);border-radius:14px;padding:12px 18px;display:flex;align-items:center;gap:16px;flex-wrap:wrap;margin-bottom:20px;box-shadow:0 8px 24px rgba(12, 34, 120, 0.154);}
.tes-jam{font-size:26px;font-weight:700;color:#FFF;font-variant-numeric:tabular-nums;letter-spacing:.5px;}
.tes-jam.mepet{color:#FFC46B;}
.tes-jam.kritis{color:#FF9A8B;}
.tes-bar-info{font-size:13px;color:#EAF0FF;}
.tes-maju{flex:1;min-width:150px;height:8px;background:#0F2D74;border-radius:999px;overflow:hidden;}
.tes-maju span{display:block;height:100%;width:0;background:linear-gradient(90deg,#4A7FD8,#7BA5FF);transition:width .3s;}
.tes-simpan-status{font-size:12.5px;color:#EAF0FF;min-width:120px;text-align:right;}
.tes-peringatan{background:rgba(255,196,107,.12);border:1px solid rgba(255,196,107,.5);border-radius:14px;padding:14px 18px;margin-bottom:18px;color:#FFE3B3;font-size:14.5px;line-height:1.6;}
.tes-petunjuk{background:rgba(123,165,255,.1);border:1px dashed rgba(123,165,255,.45);border-radius:12px;padding:12px 16px;margin-bottom:18px;color:#EAF0FF;font-size:13.5px;line-height:1.6;}
.tes-bagian{margin:28px 0 14px;}
.tes-bagian h3{margin:0 0 4px;font-size:17px;color:#FFF;}
.tes-bagian p{margin:0;font-size:13.5px;color:#EAF0FF;}
.soal{background:#193E96;border:1px solid var(--border);border-radius:14px;padding:18px 20px;margin-bottom:14px;}
.soal.terjawab{border-color:rgba(123,165,255,.55);}
.soal.kosong-sorot{border-color:#FFC46B;box-shadow:0 0 0 3px rgba(255,196,107,.25);}
.soal-no{font-size:12px;font-weight:700;color:#C8DCFF;letter-spacing:.6px;text-transform:uppercase;}
.soal-teks{margin:6px 0 14px;color:#FFF;font-size:15.5px;line-height:1.6;}
.opsi{display:block;position:relative;padding:11px 14px 11px 40px;margin-bottom:8px;border:1px solid var(--border);border-radius:10px;color:#D8E4FA;font-size:14.5px;line-height:1.55;cursor:pointer;transition:border-color .15s,background .15s;}
.opsi:hover{border-color:#4A7FD8;background:rgba(74,127,216,.1);}
.opsi input{position:absolute;left:14px;top:14px;accent-color:#7BA5FF;}
.opsi.dipilih{border-color:#7BA5FF;background:rgba(123,165,255,.14);}
.esai textarea{width:100%;min-height:110px;background:#13378A;border:1px solid var(--border);border-radius:10px;color:#FFF;padding:12px 14px;font-family:inherit;font-size:14.5px;line-height:1.6;resize:vertical;}
.esai textarea:focus{outline:none;border-color:#7BA5FF;}
.esai-hitung{font-size:12px;color:#EAF0FF;text-align:right;margin-top:6px;}
.tes-akhir{background:#13378A;border:1px solid var(--border);border-radius:14px;padding:20px 22px;margin-top:28px;}
.tes-akhir h3{margin:0 0 6px;font-size:17px;color:#FFF;}
.tes-akhir p{margin:0 0 14px;font-size:13.5px;color:#EAF0FF;line-height:1.6;}
.tes-akhir .ringkas{font-size:15px;color:#FFF;margin-bottom:14px;}
.tes-akhir .ringkas b{color:#C8DCFF;}
.tes-dialog{position:fixed;inset:0;z-index:200;background:rgba(10, 30, 76, 0.82);display:flex;align-items:center;justify-content:center;padding:20px;}
.tes-dialog[hidden]{display:none;}
.tes-dialog-kotak{background:#193E96;border:1px solid var(--border);border-radius:18px;padding:24px 26px;max-width:460px;width:100%;box-shadow:0 20px 60px rgba(12, 34, 120, 0.275);}
.tes-dialog-kotak h3{margin:0 0 10px;font-size:19px;color:#FFF;}
.tes-dialog-kotak p{margin:0 0 10px;color:#EAF0FF;font-size:14.5px;line-height:1.65;}
.tes-dialog-kotak .nomor-kosong{display:flex;flex-wrap:wrap;gap:6px;margin:6px 0 14px;}
.tes-dialog-kotak .nomor-kosong span{background:rgba(255,196,107,.16);border:1px solid rgba(255,196,107,.5);color:#FFE3B3;border-radius:8px;padding:3px 9px;font-size:13px;font-weight:600;}
.tes-dialog-aksi{display:grid;gap:10px;margin-top:16px;}
.tes-dialog-aksi .btn{width:100%;justify-content:center;text-align:center;}
.btn-lembut{background:transparent;border:1px solid var(--border);color:#EAF0FF;font-size:13.5px;padding:10px 14px;border-radius:10px;cursor:pointer;font-family:inherit;}
.btn-lembut:hover{border-color:#7BA5FF;color:#FFF;}
.tes-hasil-ikon{width:64px;height:64px;border-radius:50%;background:rgba(255, 111, 145, 0.16);border:1px solid rgba(255, 111, 145, 0.45);display:flex;align-items:center;justify-content:center;font-size:30px;margin-bottom:14px;}
.tes-langkah{display:grid;gap:10px;margin-top:16px;}
.tes-langkah div{background:rgba(255,255,255,.05);border:1px solid var(--border);border-radius:10px;padding:12px 14px;color:#D8E4FA;font-size:14px;line-height:1.6;}
@media (max-width:640px){
  .tes-kartu{padding:20px 18px;}
  .tes-jam{font-size:22px;}
  .tes-simpan-status{text-align:left;min-width:0;}
  .tes-dialog-kotak{padding:20px 18px;}
}
</style>

<main class="container" style="padding:36px 0 60px;">
<div class="tes-wrap">

<?php foreach ($errors as $e): ?>
    <div class="alert alert-error"><?= e($e) ?></div>
<?php endforeach; ?>

<?php if (seleksi_ditolak($talent)): $tesPesan = seleksi_pesan_tolak((string) ($talent['tolak_tahap'] ?? 'tes')); ?>

    <div class="tes-kartu" id="hasilTes">
        <h2><?= e($tesPesan['judul']) ?></h2>
        <p><?= e($tesPesan['isi']) ?></p>
        <p><?= e($tesPesan['tutup']) ?></p>
        <a href="dashboard-talent.php" class="btn btn-primary" style="margin-top:10px;">Kembali ke dashboard</a>
    </div>

<?php elseif ($baruSelesai || ($sudahSelesai && !$sedangKerja)): ?>

    <div class="tes-kartu" style="text-align:center;">
        <div class="tes-hasil-ikon" style="margin-left:auto;margin-right:auto;">✓</div>
        <h2>Jawaban kamu sudah masuk</h2>
        <p style="max-width:520px;margin:0 auto 6px;">
            Terima kasih sudah mengerjakan. Jawaban kamu tersimpan pada
            <?= e(date('j F Y, H:i', strtotime((string) ($hasil['selesai_pada'] ?? 'now')))) ?> WIB
            dan sekarang menunggu diperiksa tim kami.
        </p>
        <?php if (!empty($hasil['waktu_habis'])): ?>
            <p style="color:#FFD990;font-size:13.5px;">Catatan: tes terkunci karena waktunya habis. Jawaban yang sempat terisi tetap kami hitung.</p>
        <?php endif; ?>
        <div class="tes-langkah" style="text-align:left;">
            <div><strong>Selanjutnya apa?</strong> Kami memeriksa jawaban esai satu per satu, jadi butuh beberapa hari. Hasilnya diumumkan lewat grup WhatsApp.</div>
            <div><strong>Belum gabung grup?</strong> Buka dashboard kamu, tombol hijau Gabung Sekarang ada di paling atas. Semua pengumuman lewat sana.</div>
            <div><strong>Nilai tidak kami bagikan</strong> supaya prosesnya adil untuk semua pendaftar. Yang lolos akan dihubungi untuk jadwal wawancara.</div>
        </div>
        <a href="dashboard-talent.php" class="btn btn-primary" style="margin-top:18px;">Kembali ke dashboard</a>
    </div>

<?php elseif ($sedangKerja): ?>

    <?php
    $jawaban = $hasil['jawaban_arr'];
    $sisa = tes_sisa_detik($hasil);
    $nomor = 0;
    $totalSoal = tes_jumlah_soal();
    ?>
    <?php if ($peringatan !== ''): ?>
        <div class="tes-peringatan" id="peringatanKumpul"><?= e($peringatan) ?></div>
    <?php endif; ?>
    <form method="post" id="formTes" autocomplete="off">
        <?= csrf_field() ?>
        <input type="hidden" name="aksi" value="kumpulkan">
        <input type="hidden" name="yakin" id="yakinKumpul" value="0">

        <div class="tes-bar">
            <div>
                <div class="tes-jam" id="jam">--:--</div>
                <div class="tes-bar-info">sisa waktu</div>
            </div>
            <div class="tes-maju"><span id="majuBar"></span></div>
            <div class="tes-bar-info" id="majuTeks">0 dari <?= $totalSoal ?> soal</div>
            <div class="tes-simpan-status" id="simpanStatus">tersimpan otomatis</div>
        </div>

        <div class="tes-petunjuk">
            Semua <?= $totalSoal ?> soal ada di halaman ini, urut dari atas ke bawah. Setelah menjawab satu soal,
            gulir ke bawah untuk soal berikutnya. Tombol Kumpulkan ada di paling bawah, dan tes baru dianggap
            selesai setelah kamu menekannya.
        </div>

        <div class="tes-bagian">
            <h3>Bagian A. Pemahaman layanan dan aturan</h3>
            <p>Pilih satu jawaban yang paling tepat.</p>
        </div>
        <?php foreach (TES_SOAL_A as $soal): $nomor++; ?>
            <?php $terisi = isset($jawaban[$soal['id']]); ?>
            <div class="soal<?= $terisi ? ' terjawab' : '' ?>" data-soal="<?= e($soal['id']) ?>" data-nomor="<?= $nomor ?>">
                <div class="soal-no">Soal <?= $nomor ?> dari <?= $totalSoal ?></div>
                <div class="soal-teks"><?= e($soal['teks']) ?></div>
                <?php foreach (tes_urutan_opsi($soal['id'], array_keys($soal['opsi']), $talentId) as $k): ?>
                    <?php $pilih = ($jawaban[$soal['id']] ?? '') === $k; ?>
                    <label class="opsi<?= $pilih ? ' dipilih' : '' ?>">
                        <input type="radio" name="j[<?= e($soal['id']) ?>]" value="<?= e($k) ?>"<?= $pilih ? ' checked' : '' ?>>
                        <?= e($soal['opsi'][$k]) ?>
                    </label>
                <?php endforeach; ?>
            </div>
        <?php endforeach; ?>

        <div class="tes-bagian">
            <h3>Bagian B. Studi kasus</h3>
            <p>Bayangkan kamu sudah jadi talent dan situasi ini benar-benar terjadi. Pilih yang paling mendekati langkah kamu.</p>
        </div>
        <?php foreach (TES_SOAL_B as $soal): $nomor++; ?>
            <?php $terisi = isset($jawaban[$soal['id']]); ?>
            <div class="soal<?= $terisi ? ' terjawab' : '' ?>" data-soal="<?= e($soal['id']) ?>" data-nomor="<?= $nomor ?>">
                <div class="soal-no">Soal <?= $nomor ?> dari <?= $totalSoal ?></div>
                <div class="soal-teks"><?= e($soal['teks']) ?></div>
                <?php foreach (tes_urutan_opsi($soal['id'], array_keys($soal['opsi']), $talentId) as $k): ?>
                    <?php $pilih = ($jawaban[$soal['id']] ?? '') === $k; ?>
                    <label class="opsi<?= $pilih ? ' dipilih' : '' ?>">
                        <input type="radio" name="j[<?= e($soal['id']) ?>]" value="<?= e($k) ?>"<?= $pilih ? ' checked' : '' ?>>
                        <?= e($soal['opsi'][$k]['teks']) ?>
                    </label>
                <?php endforeach; ?>
            </div>
        <?php endforeach; ?>

        <div class="tes-bagian">
            <h3>Bagian C. Esai singkat</h3>
            <p>Tulis dengan bahasa kamu sendiri. Tidak ada jawaban contoh yang kami cari, yang kami baca cara kamu menanggapi.</p>
        </div>
        <?php foreach (TES_SOAL_C as $soal): $nomor++; ?>
            <?php $isi = (string) ($jawaban[$soal['id']] ?? ''); ?>
            <div class="soal esai<?= $isi !== '' ? ' terjawab' : '' ?>" data-soal="<?= e($soal['id']) ?>" data-nomor="<?= $nomor ?>">
                <div class="soal-no">Soal <?= $nomor ?> dari <?= $totalSoal ?></div>
                <div class="soal-teks"><?= e($soal['teks']) ?></div>
                <textarea name="j[<?= e($soal['id']) ?>]" maxlength="<?= (int) $soal['maks'] ?>" data-maks="<?= (int) $soal['maks'] ?>" placeholder="Tulis jawaban kamu di sini"><?= e($isi) ?></textarea>
                <div class="esai-hitung"><span><?= mb_strlen($isi) ?></span> / <?= (int) $soal['maks'] ?> karakter</div>
            </div>
        <?php endforeach; ?>

        <div class="tes-akhir" id="tesAkhir">
            <h3>Ini akhir dari tes</h3>
            <div class="ringkas">Kamu sudah menjawab <b id="akhirTerjawab">0</b> dari <?= $totalSoal ?> soal.</div>
            <p>Periksa dulu kalau masih ada yang terlewat. Sekali dikumpulkan, jawaban tidak bisa diubah lagi.</p>
            <button type="button" class="btn btn-primary" id="tombolKirim">Kumpulkan jawaban</button>
        </div>
    </form>

    <div class="tes-dialog" id="dialogKumpul" hidden role="dialog" aria-modal="true" aria-labelledby="dialogJudul">
        <div class="tes-dialog-kotak">
            <h3 id="dialogJudul"></h3>
            <p id="dialogIsi"></p>
            <div class="nomor-kosong" id="dialogKosong"></div>
            <div class="tes-dialog-aksi">
                <button type="button" class="btn btn-primary" id="dialogUtama"></button>
                <button type="button" class="btn-lembut" id="dialogKedua"></button>
            </div>
        </div>
    </div>

    <script>
    (function () {
        var sisa = <?= (int) $sisa ?>;
        var totalSoal = <?= $totalSoal ?>;
        var form = document.getElementById('formTes');
        var jam = document.getElementById('jam');
        var majuBar = document.getElementById('majuBar');
        var majuTeks = document.getElementById('majuTeks');
        var akhirTerjawab = document.getElementById('akhirTerjawab');
        var status = document.getElementById('simpanStatus');
        var yakin = document.getElementById('yakinKumpul');
        var tombolKirim = document.getElementById('tombolKirim');
        var dialog = document.getElementById('dialogKumpul');
        var dialogJudul = document.getElementById('dialogJudul');
        var dialogIsi = document.getElementById('dialogIsi');
        var dialogKosong = document.getElementById('dialogKosong');
        var dialogUtama = document.getElementById('dialogUtama');
        var dialogKedua = document.getElementById('dialogKedua');
        var dikirim = false;

        function duaDigit(n) { return (n < 10 ? '0' : '') + n; }

        function gambarJam() {
            var m = Math.floor(sisa / 60), d = sisa % 60;
            jam.textContent = duaDigit(m) + ':' + duaDigit(d);
            jam.className = 'tes-jam' + (sisa <= 60 ? ' kritis' : (sisa <= 300 ? ' mepet' : ''));
        }

        function soalKosong() {
            var kosong = [];
            form.querySelectorAll('.soal').forEach(function (kotak) {
                var isi = false;
                var radio = kotak.querySelector('input[type=radio]:checked');
                var area = kotak.querySelector('textarea');
                if (radio) isi = true;
                if (area && area.value.trim() !== '') isi = true;
                kotak.classList.toggle('terjawab', isi);
                if (!isi) kosong.push(kotak);
            });
            return kosong;
        }

        function hitungTerjawab() {
            var n = totalSoal - soalKosong().length;
            majuBar.style.width = Math.round(n / totalSoal * 100) + '%';
            majuTeks.textContent = n + ' dari ' + totalSoal + ' soal';
            akhirTerjawab.textContent = n;
            return n;
        }

        form.addEventListener('change', function (ev) {
            if (ev.target.type === 'radio') {
                var kotak = ev.target.closest('.soal');
                kotak.querySelectorAll('.opsi').forEach(function (l) { l.classList.remove('dipilih'); });
                ev.target.closest('.opsi').classList.add('dipilih');
                kotak.classList.remove('kosong-sorot');
            }
            hitungTerjawab();
        });

        form.addEventListener('input', function (ev) {
            if (ev.target.tagName === 'TEXTAREA') {
                var hitung = ev.target.parentElement.querySelector('.esai-hitung span');
                if (hitung) hitung.textContent = ev.target.value.length;
                ev.target.closest('.soal').classList.remove('kosong-sorot');
            }
            hitungTerjawab();
        });

        // Tombol Enter di pilihan jawaban tidak boleh mengirim formulir.
        form.addEventListener('keydown', function (ev) {
            if (ev.key === 'Enter' && ev.target.tagName !== 'TEXTAREA') { ev.preventDefault(); }
        });

        // Satu-satunya jalan mengumpulkan adalah lewat kirim() di bawah.
        form.addEventListener('submit', function (ev) {
            if (!dikirim) { ev.preventDefault(); }
        });

        function simpan(diam) {
            if (dikirim) return;
            var data = new FormData(form);
            data.set('aksi', 'simpan');
            if (!diam) status.textContent = 'menyimpan...';
            fetch('tes-talent.php', { method: 'POST', body: data, headers: { 'X-Requested-With': 'fetch' } })
                .then(function (r) { return r.json(); })
                .then(function (j) {
                    if (j && j.ok) {
                        status.textContent = 'tersimpan ' + new Date().toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' });
                        if (typeof j.sisa === 'number') sisa = j.sisa;
                    } else {
                        status.textContent = 'gagal menyimpan';
                    }
                })
                .catch(function () { status.textContent = 'koneksi terputus'; });
        }

        function kirim() {
            if (dikirim) return;
            dikirim = true;
            yakin.value = '1';
            tombolKirim.disabled = true;
            tombolKirim.textContent = 'Mengirim...';
            form.submit();
        }

        function tutupDialog() { dialog.hidden = true; }

        function bukaDialog() {
            var kosong = soalKosong();
            hitungTerjawab();
            dialogKosong.innerHTML = '';
            if (kosong.length > 0) {
                dialogJudul.textContent = 'Masih ada ' + kosong.length + ' soal yang kosong';
                dialogIsi.textContent = 'Kamu baru menjawab ' + (totalSoal - kosong.length) + ' dari ' + totalSoal
                    + ' soal. Soal yang kosong dihitung nol. Yang belum terisi:';
                kosong.forEach(function (kotak) {
                    var s = document.createElement('span');
                    s.textContent = 'Soal ' + kotak.getAttribute('data-nomor');
                    dialogKosong.appendChild(s);
                });
                dialogUtama.textContent = 'Lanjut isi soal yang kosong';
                dialogUtama.onclick = function () {
                    tutupDialog();
                    kosong.forEach(function (kotak) { kotak.classList.add('kosong-sorot'); });
                    kosong[0].scrollIntoView({ behavior: 'smooth', block: 'center' });
                };
                dialogKedua.textContent = 'Tetap kumpulkan dengan ' + kosong.length + ' soal kosong';
                dialogKedua.onclick = function () {
                    if (confirm('Yakin? ' + kosong.length + ' soal kosong akan dinilai nol dan tes tidak bisa diulang.')) { kirim(); }
                };
            } else {
                dialogJudul.textContent = 'Kumpulkan jawaban sekarang?';
                dialogIsi.textContent = 'Semua ' + totalSoal + ' soal sudah terisi. Setelah dikumpulkan, jawaban tidak bisa diubah lagi.';
                dialogUtama.textContent = 'Ya, kumpulkan';
                dialogUtama.onclick = kirim;
                dialogKedua.textContent = 'Periksa lagi dulu';
                dialogKedua.onclick = tutupDialog;
            }
            dialog.hidden = false;
        }

        tombolKirim.addEventListener('click', bukaDialog);
        dialog.addEventListener('click', function (ev) { if (ev.target === dialog) tutupDialog(); });
        document.addEventListener('keydown', function (ev) { if (ev.key === 'Escape' && !dialog.hidden) tutupDialog(); });

        setInterval(function () {
            if (dikirim) return;
            sisa = Math.max(0, sisa - 1);
            gambarJam();
            if (sisa === 0) { kirim(); }
        }, 1000);

        setInterval(function () { simpan(true); }, 25000);
        window.addEventListener('beforeunload', function (ev) {
            if (!dikirim) { ev.preventDefault(); ev.returnValue = ''; }
        });

        gambarJam();
        hitungTerjawab();
    })();
    </script>

<?php else: ?>

    <div class="tes-kartu">
        <h2>Tes seleksi talent TemanCerita</h2>
        <p>
            Halo <?= e($talent['name']) ?>. Tes ini bagian dari seleksi, dan hasilnya kami pakai
            untuk menentukan siapa yang lanjut ke tahap wawancara. Isinya bukan soal hafalan.
            Sebagian besar menanyakan bagaimana kamu bersikap saat menghadapi customer.
        </p>
        <ul class="tes-aturan">
            <li>Waktu pengerjaan <?= TES_DURASI_MENIT ?> menit, dihitung sejak kamu menekan tombol mulai.</li>
            <li><?= tes_jumlah_soal() ?> soal: <?= count(TES_SOAL_A) ?> pemahaman, <?= count(TES_SOAL_B) ?> studi kasus, <?= count(TES_SOAL_C) ?> esai singkat.</li>
            <li>Semua soal ada di satu halaman panjang. Gulir ke bawah untuk soal berikutnya. Tombol Kumpulkan ada di paling bawah, tekan hanya kalau semua sudah terisi.</li>
            <li>Jawaban tersimpan otomatis. Kalau koneksi putus, buka lagi halaman ini dan lanjutkan.</li>
            <li>Waktunya tetap berjalan walaupun tab ditutup, jadi kerjakan dalam satu duduk.</li>
            <li>Hanya satu kali kesempatan. Pastikan sinyal dan baterai kamu aman dulu.</li>
            <li>Jawab apa adanya. Jawaban yang terdengar sempurna tapi tidak seperti kamu justru mudah terbaca saat wawancara.</li>
        </ul>
        <form method="post" style="margin-top:22px;" onsubmit="return confirm('Waktu mulai berjalan begitu kamu menekan OK. Sudah siap?');">
            <?= csrf_field() ?>
            <input type="hidden" name="aksi" value="mulai">
            <button type="submit" class="btn btn-primary">Mulai tes sekarang</button>
            <a href="dashboard-talent.php" class="btn btn-ghost" style="margin-left:8px;">Nanti saja</a>
        </form>
    </div>

<?php endif; ?>

</div>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
