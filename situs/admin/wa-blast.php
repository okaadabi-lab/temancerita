<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin.php';
require_once __DIR__ . '/../includes/mailer.php';

$pdo = temancerita_db();
require_admin_login();
$flash = flash_get();

$link = app_setting($pdo, 'wa_group_link', '');
$namaGrup = app_setting($pdo, 'wa_group_name', 'TemanCerita Batch 1');
$linkB2 = (string) app_setting($pdo, 'wa_group_link_batch2', '');
$namaB2 = (string) app_setting($pdo, 'wa_group_name_batch2', '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $aksi = $_POST['action'] ?? '';

    if ($aksi === 'simpan_link') {
        $l = trim((string) ($_POST['wa_group_link'] ?? ''));
        $n = sanitize_text($_POST['wa_group_name'] ?? '');
        if ($l !== '' && !preg_match('#^https://chat\.whatsapp\.com/#', $l)) {
            flash_set('error', 'Link harus diawali https://chat.whatsapp.com/');
        } else {
            app_setting_save($pdo, 'wa_group_link', $l);
            app_setting_save($pdo, 'wa_group_name', $n !== '' ? $n : 'TemanCerita Batch 1');
            flash_set('success', 'Link grup tersimpan.');
        }
        redirect('wa-blast.php');
    }

    if ($aksi === 'simpan_link_batch2') {
        /* Kosong bukan berarti talent Batch 2 tidak melihat grup apa pun.
           Kosong berarti "pakai grup yang sama dengan Batch 1", lihat
           rekrut_link_grup() di includes/rekrut.php. Jadi mengosongkan kolom
           ini adalah cara mengembalikan Batch 2 ke grup lama. */
        $l2 = trim((string) ($_POST['wa_group_link_batch2'] ?? ''));
        $n2 = sanitize_text($_POST['wa_group_name_batch2'] ?? '');
        if ($l2 !== '' && !preg_match('#^https://chat\.whatsapp\.com/#', $l2)) {
            flash_set('error', 'Link Batch 2 harus diawali https://chat.whatsapp.com/');
        } else {
            app_setting_save($pdo, 'wa_group_link_batch2', $l2);
            app_setting_save($pdo, 'wa_group_name_batch2', $n2);
            flash_set('success', $l2 === ''
                ? 'Grup Batch 2 dikosongkan. Talent Batch 2 yang lolos sekarang diarahkan ke grup yang sama dengan Batch 1.'
                : 'Grup khusus Batch 2 tersimpan. Talent Batch 2 yang lolos diarahkan ke grup itu, bukan ke grup Batch 1.');
        }
        redirect('wa-blast.php');
    }

    if ($aksi === 'tandai') {
        $id = (int) ($_POST['talent_id'] ?? 0);
        $pdo->prepare('UPDATE talents SET wa_invited_at = NOW() WHERE id = ?')->execute([$id]);
        echo json_encode(['ok' => true]);
        exit;
    }

    if ($aksi === 'batal_tandai') {
        $id = (int) ($_POST['talent_id'] ?? 0);
        $pdo->prepare('UPDATE talents SET wa_invited_at = NULL WHERE id = ?')->execute([$id]);
        echo json_encode(['ok' => true]);
        exit;
    }

    if ($aksi === 'reset_semua') {
        $pdo->exec('UPDATE talents SET wa_invited_at = NULL');
        flash_set('success', 'Semua penanda undangan dikosongkan.');
        redirect('wa-blast.php');
    }
}

$filter = $_GET['f'] ?? 'belum';
$where = "WHERE photo_path IS NOT NULL AND photo_path <> ''";
if ($filter === 'belum') { $where .= ' AND wa_invited_at IS NULL'; }
if ($filter === 'sudah') { $where .= ' AND wa_invited_at IS NOT NULL'; }

$rows = $pdo->query('SELECT id, name, phone, city, age, gender, screening_status, wa_invited_at , photo_path FROM talents ' . $where . ' ORDER BY created_at ASC, id ASC LIMIT 400')->fetchAll();

$stat = $pdo->query("SELECT
    COUNT(*) AS total,
    SUM(wa_invited_at IS NOT NULL) AS sudah,
    SUM(wa_invited_at IS NULL) AS belum
    FROM talents WHERE photo_path IS NOT NULL AND photo_path <> ''")->fetch();

$pesanDasar = "Halo {nama}, terima kasih sudah mendaftar jadi talent TemanCerita.\n\n"
    . "Semua info seleksi, jadwal wawancara, dan pengumuman kami bagikan lewat grup WhatsApp " . $namaGrup . ".\n\n"
    . "Gabung di sini ya:\n" . $link . "\n\n"
    . "Sampai ketemu di grup.";
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Undang ke Grup WhatsApp | Admin TemanCerita</title>
<link rel="stylesheet" href="../assets/css/style.css?v=<?= (int) @filemtime(__DIR__ . '/../assets/css/style.css') ?>">
<style>
body{margin:0;}
body{background:#F5F7FC;}
.wrap{max-width:1100px;margin:0 auto;padding:26px 20px 70px;}
.judul{display:flex;flex-wrap:wrap;gap:12px;align-items:center;justify-content:space-between;margin-bottom:20px;}
.judul h1{margin:0;font-size:25px;color:#0F2D8A;}
.kecil{color:#6B7280;font-size:12.5px;}
.kartu{background:#fff;border:1px solid #E5E9F5;border-radius:14px;padding:20px 22px;margin-bottom:16px;}
.kartu h2{margin:0 0 10px;font-size:17px;color:#0F2D8A;}
.angka-baris{display:grid;gap:12px;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));margin-bottom:16px;}
.angka-kartu{background:#fff;border:1px solid #E5E9F5;border-radius:14px;padding:16px 18px;}
.angka-kartu b{display:block;font-size:24px;color:#0F2D8A;line-height:1.2;}
.angka-kartu.hijau b{color:#12633A;}
.angka-kartu.merah b{color:#B3261E;}
.tab{display:flex;gap:8px;margin-bottom:14px;flex-wrap:wrap;}
.tab a{padding:8px 16px;border-radius:999px;border:1px solid #D5DCEA;color:#33415C;text-decoration:none;font-size:13px;background:#fff;}
.tab a.aktif{background:#0F2D8A;border-color:#0F2D8A;color:#fff;}
table{width:100%;border-collapse:collapse;background:#fff;border:1px solid #E5E9F5;border-radius:14px;overflow:hidden;font-size:13.5px;}
th{background:#0F2D8A;color:#fff;text-align:left;padding:12px 10px;font-size:12px;}
td{padding:11px 10px;border-bottom:1px solid #EEF1F8;vertical-align:middle;}
tr.sudah{background:#F2FBF5;}
tr.sudah td{color:#5B7A68;}
.wa-btn{display:inline-block;background:#25D366;color:#fff;text-decoration:none;padding:8px 16px;border-radius:10px;font-weight:600;font-size:13px;white-space:nowrap;}
.wa-btn:hover{background:#1DA851;}
.mini{background:#fff;border:1px solid #D5DCEA;border-radius:9px;padding:6px 12px;font-size:12px;cursor:pointer;}
.alert{padding:12px 16px;border-radius:12px;margin-bottom:16px;font-size:14px;}
.alert-success{background:#D3F2DD;color:#12633A;}
.alert-error{background:#FBD5D5;color:#8A1C1C;}
.baris{display:flex;gap:10px;flex-wrap:wrap;align-items:center;}
.baris input[type=url],.baris input[type=text]{flex:1 1 280px;padding:10px 12px;border:1px solid #D5DCEA;border-radius:10px;font-size:14px;}
textarea{width:100%;min-height:130px;padding:12px;border:1px solid #D5DCEA;border-radius:10px;font-size:13.5px;line-height:1.6;font-family:inherit;}
.peringatan{background:#FFF7E6;border:1px solid #F5D08A;border-radius:12px;padding:16px 18px;margin-bottom:16px;font-size:13.5px;line-height:1.7;color:#5C4708;}
.peringatan b{color:#3A2C00;}
</style>
</head>
<body>
<?php $navAktif = 'wa'; require __DIR__ . '/../includes/admin-nav.php'; ?>
<div class="wrap">
    <div class="judul">
        <div>
            <h1>Undang Talent ke Grup WhatsApp</h1>
            <div class="kecil">Kirim satu per satu dengan aman. Pesan sudah terisi otomatis, kamu tinggal tekan kirim di WhatsApp.</div>
        </div>
    </div>

    <?php if ($flash): ?><div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div><?php endif; ?>

    <div class="peringatan">
        <b>Baca dulu sebelum mulai.</b><br>
        WhatsApp memblokir nomor yang mengirim pesan ke banyak orang asing dalam waktu singkat. Supaya nomor kamu aman:
        kirim <b>maksimal 20 sampai 30 pesan per jam</b>, beri jeda beberapa detik antar pesan, dan berhenti sejenak kalau WhatsApp mulai lambat merespons.
        Dengan <?= (int) $stat['total'] ?> talent, sebar ke beberapa hari, atau bagi tugas ke admin sosmed.
    </div>

    <div class="angka-baris">
        <div class="angka-kartu"><b><?= (int) $stat['total'] ?></b><span class="kecil">Talent berfoto</span></div>
        <div class="angka-kartu hijau"><b><?= (int) $stat['sudah'] ?></b><span class="kecil">Sudah diundang</span></div>
        <div class="angka-kartu merah"><b><?= (int) $stat['belum'] ?></b><span class="kecil">Belum diundang</span></div>
    </div>

    <div class="kartu">
        <h2>Link dan nama grup</h2>
        <form method="post" class="baris">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="simpan_link">
            <input type="url" name="wa_group_link" value="<?= e($link) ?>" placeholder="https://chat.whatsapp.com/..." required>
            <input type="text" name="wa_group_name" value="<?= e($namaGrup) ?>" placeholder="Nama grup" style="flex:0 1 220px">
            <button type="submit" class="btn btn-primary">Simpan</button>
        </form>
        <p class="kecil" style="margin-top:8px">Link ini juga otomatis muncul di dashboard setiap talent yang sudah disetujui.</p>
    </div>

    <div class="kartu">
        <h2>Grup untuk Batch 2</h2>
        <p class="kecil" style="margin-bottom:10px">
            <?php if ($linkB2 === ''): ?>
                Sekarang <b>kosong</b>, jadi talent Batch 2 yang lolos tes diarahkan ke grup yang sama dengan Batch 1
                (<?= e($namaGrup) ?>). Ini yang dipakai sekarang. Isi kolom di bawah hanya kalau Batch 2 mau dipisah
                ke grup sendiri.
            <?php else: ?>
                Batch 2 dipisah ke grup sendiri. Kosongkan kolomnya kalau mau dikembalikan ke grup yang sama dengan Batch 1.
            <?php endif; ?>
            Link ini cuma ditunjukkan ke talent Batch 2 yang <b>sudah lolos tes</b>, dan ikut masuk ke email undangan
            interview serta email penerimaan.
        </p>
        <form method="post" class="baris">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="simpan_link_batch2">
            <input type="url" name="wa_group_link_batch2" value="<?= e($linkB2) ?>" placeholder="Kosongkan = pakai grup Batch 1">
            <input type="text" name="wa_group_name_batch2" value="<?= e($namaB2) ?>" placeholder="Nama grup Batch 2" style="flex:0 1 220px">
            <button type="submit" class="btn btn-primary">Simpan</button>
        </form>
    </div>

    <div class="kartu">
        <h2>Isi pesan</h2>
        <p class="kecil" style="margin:0 0 8px">Tulis <code>{nama}</code> untuk menyebut nama talent. Pesan tersimpan di browser kamu.</p>
        <textarea id="tplPesan"><?= e($pesanDasar) ?></textarea>
    </div>

    <div class="tab">
        <a href="?f=belum" class="<?= $filter === 'belum' ? 'aktif' : '' ?>">Belum diundang</a>
        <a href="?f=sudah" class="<?= $filter === 'sudah' ? 'aktif' : '' ?>">Sudah diundang</a>
        <a href="?f=semua" class="<?= $filter === 'semua' ? 'aktif' : '' ?>">Semua</a>
    </div>

    <table>
        <thead>
            <tr>
                <th style="width:46px">No</th><th style="width:60px">Foto</th>
                <th>Talent</th>
                <th style="width:150px">WhatsApp</th>
                <th style="width:130px">Kota</th>
                <th style="width:150px">Kirim</th>
                <th style="width:150px">Status</th>
            </tr>
        </thead>
        <tbody>
        <?php if (!$rows): ?>
            <tr><td colspan="6" style="text-align:center;padding:40px;color:#6B7280">Tidak ada talent di filter ini.</td></tr>
        <?php endif; ?>
        <?php $no = 0; foreach ($rows as $t): $no++; ?>
            <tr id="baris<?= (int) $t['id'] ?>" class="<?= $t['wa_invited_at'] ? 'sudah' : '' ?>">
                <td class="kecil"><?= $no ?></td>
                <td><?= foto_talent($t, 44, '../') ?></td><td>
                    <strong><?= e($t['name']) ?></strong>
                    <span class="kecil">(<?= (int) $t['age'] ?> th, <?= $t['gender'] === 'P' ? 'P' : 'L' ?>)</span>
                </td>
                <td class="kecil"><?= e($t['phone']) ?></td>
                <td class="kecil"><?= e($t['city']) ?></td>
                <td>
                    <a class="wa-btn" target="_blank" rel="noopener"
                       href="#"
                       data-telepon="<?= e($t['phone']) ?>"
                       data-nama="<?= e($t['name']) ?>"
                       data-id="<?= (int) $t['id'] ?>"
                       onclick="return kirim(this)">Kirim WhatsApp</a>
                </td>
                <td>
                    <span class="kecil" id="status<?= (int) $t['id'] ?>">
                        <?= $t['wa_invited_at'] ? 'Diundang ' . date('d M H:i', strtotime($t['wa_invited_at'])) : 'Belum' ?>
                    </span>
                    <?php if ($t['wa_invited_at']): ?>
                        <br><button class="mini" onclick="batal(<?= (int) $t['id'] ?>)">Batalkan</button>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>

    <?php if (count($rows) >= 400): ?>
        <p class="kecil" style="margin-top:12px">Menampilkan 400 teratas. Sisanya muncul setelah yang ini ditandai terkirim.</p>
    <?php endif; ?>

    <form method="post" style="margin-top:24px" onsubmit="return confirm('Semua penanda undangan akan dikosongkan. Lanjut?')">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="reset_semua">
        <button type="submit" class="btn btn-outline">Kosongkan Semua Penanda</button>
    </form>
</div>

<script>
const CSRF = <?= json_encode(csrf_token()) ?>;
const tpl = document.getElementById('tplPesan');
const simpan = localStorage.getItem('tcPesanWa');
if (simpan) { tpl.value = simpan; }
tpl.addEventListener('input', () => localStorage.setItem('tcPesanWa', tpl.value));

function kirim(el) {
    const telepon = el.dataset.telepon.replace(/[^0-9]/g, '');
    const nama = el.dataset.nama.split(' ')[0];
    const pesan = tpl.value.split('{nama}').join(nama);
    window.open('https://wa.me/' + telepon + '?text=' + encodeURIComponent(pesan), '_blank');
    tandai(el.dataset.id);
    return false;
}

function kirimPost(id, aksi) {
    const fd = new FormData();
    fd.append('csrf_token', CSRF);
    fd.append('action', aksi);
    fd.append('talent_id', id);
    return fetch('wa-blast.php', { method: 'POST', body: fd });
}

async function tandai(id) {
    await kirimPost(id, 'tandai');
    const s = document.getElementById('status' + id);
    if (s) { s.textContent = 'Baru saja diundang'; }
    const b = document.getElementById('baris' + id);
    if (b) { b.classList.add('sudah'); }
}

async function batal(id) {
    await kirimPost(id, 'batal_tandai');
    location.reload();
}
</script>
</body>
</html>
