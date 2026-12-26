<?php
require_once __DIR__ . '/aplikasi.php';
if (!isset($tcRegOpen)) {
    require_once __DIR__ . '/mailer.php';
    $tcRegOpen = app_setting(temancerita_db(), 'talent_reg_open', '1') === '1';
}
?>
<?php
/**
 * Partial: <head> + <nav>. Setiap halaman harus set $page_title sebelum
 * require file ini. Butuh $pdo, functions.php, auth.php sudah di-load.
 */
$page_title = $page_title ?? APP_NAME;
require_once __DIR__ . '/seo.php';
require_once __DIR__ . '/ikon.php';
require_once __DIR__ . '/bahasa.php';
/* Sakelar ID/EN. Dipanggil sebelum keluaran pertama: di mode Inggris seluruh
   halaman ditampung lalu diterjemahkan sekali jalan (includes/bahasa.php). */
bahasa_mulai();

$page_description = $page_description ?? 'Platform teman ngobrol & sleep call terpercaya di Indonesia.';

/* Halaman utilitas (form masuk, lupa sandi, dashboard) memasang
   $page_noindex = true; sebelum memuat berkas ini. Halaman seperti itu tidak
   punya nilai di hasil pencarian dan hanya menambah halaman tipis di indeks. */
$page_noindex = !empty($page_noindex);

$__nav_customer = current_customer($pdo);
$__nav_talent = current_talent($pdo);
/* Dompet Saldo (30 Nov 2026): saldo tampil di navbar untuk customer terdaftar. Gagal dengan diam. */
$__nav_saldo = null;
if ($__nav_customer && (int) ($__nav_customer['tamu'] ?? 0) === 0) {
    try { require_once __DIR__ . '/dompet.php'; $__nav_saldo = dompet_saldo_tampil($pdo, (int) $__nav_customer['id']); } catch (Throwable $__dompetGalat) { $__nav_saldo = null; }
}
/* Talent bermode Otomatis: status tampilnya disamakan dengan jam aktifnya,
   paling sering sekali per menit. Gagal dengan diam. */
try { require_once __DIR__ . '/online.php'; online_sinkron_otomatis($pdo); } catch (Throwable $__onlineGalat) { }
/* Ruang Ceri: hitung kunjungan anonim (tanpa IP). Gagal dengan diam, tidak pernah mengganggu halaman. */
try { if (is_file(__DIR__ . '/ceri.php')) { require_once __DIR__ . '/ceri.php'; if (function_exists('ceri_hitung')) { ceri_hitung($pdo, (bool) $__nav_talent); } } } catch (Throwable $__ceriGalat) {}
/* Asal order (26 Des 2026): ingat kanal yang membawa pengunjung, dipakai create-order.php. */
try { if (is_file(__DIR__ . '/asal.php')) { require_once __DIR__ . '/asal.php'; asal_catat(); } } catch (Throwable $__asalGalat) {}
?><!DOCTYPE html>
<html lang="<?= bahasa_aktif() ?>" class="no-js<?= tc_aplikasi() ? ' tc-app' : '' ?>">
<!-- Kelas no-js dilepas segera oleh baris di bawah. Gunanya: kalau JavaScript
     mati atau gagal dimuat, kelas itu tetap menempel dan CSS memaksa semua
     elemen beranimasi tampil apa adanya. Tanpa ini, pengunjung dengan JS
     dimatikan melihat halaman yang kosong melompong. -->
<script>document.documentElement.classList.remove('no-js');</script>
<head>
    <meta charset="UTF-8">
    <?php if (!empty($page_base)): /* Halaman di jalur bertingkat (misalnya /talent/12-nama) memakai base supaya tautan relatif di header dan footer tetap menunjuk ke akar situs. */ ?><base href="<?= e($page_base) ?>"><?php endif; ?>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="<?= e($page_description) ?>">
    <link rel="canonical" href="<?= e(bahasa_kanonis($page_canonical ?? seo_kanonis())) ?>">
<?= bahasa_tag_alternatif($page_canonical ?? seo_kanonis()) ?>
    <meta name="robots" content="<?= $page_noindex ? 'noindex, follow' : 'index, follow, max-image-preview:large, max-snippet:-1' ?>">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="TemanCerita">
    <meta property="og:locale" content="id_ID">
    <meta property="og:title" content="<?= e($page_title) ?>">
    <meta property="og:description" content="<?= e($page_description) ?>">
    <meta property="og:url" content="<?= e(bahasa_kanonis($page_canonical ?? seo_kanonis())) ?>">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="<?= e($page_title) ?>">
    <meta name="twitter:description" content="<?= e($page_description) ?>">
    <meta name="twitter:image" content="https://temanceritaa.com<?= aset_ver('/assets/img/og-cover.png') ?>">
    <title><?= e($page_title) ?></title>
    <!-- Ikon situs. Urutannya disengaja: browser modern memilih SVG karena tajam
         di ukuran berapa pun, sisanya jadi cadangan untuk yang belum mendukung. -->
    <link rel="icon" href="<?= aset_ver('/favicon.ico') ?>" sizes="any">
    <link rel="icon" type="image/svg+xml" href="<?= aset_ver('/assets/img/logo-mark.svg') ?>">
    <link rel="icon" type="image/png" sizes="16x16" href="<?= aset_ver('/assets/img/favicon-16.png') ?>">
    <link rel="icon" type="image/png" sizes="32x32" href="<?= aset_ver('/assets/img/favicon-32.png') ?>">
    <link rel="icon" type="image/png" sizes="48x48" href="<?= aset_ver('/assets/img/favicon-48.png') ?>">
    <link rel="icon" type="image/png" sizes="192x192" href="<?= aset_ver('/assets/img/favicon-192.png') ?>">
    <link rel="apple-touch-icon" sizes="180x180" href="<?= aset_ver('/apple-touch-icon.png') ?>">
    <link rel="manifest" href="/site.webmanifest">
    <meta name="theme-color" content="#0D152E">
    <?php if (!empty($page_og_image)): /* Halaman yang punya gambar sendiri, misalnya profil talent yang dibagikan ke media sosial. */ ?>
    <meta property="og:image" content="<?= e($page_og_image) ?>">
    <meta property="og:image:alt" content="<?= e($page_og_alt ?? $page_title) ?>">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:image" content="<?= e($page_og_image) ?>">
    <?php else: ?>
    <meta property="og:image" content="https://temanceritaa.com<?= aset_ver('/assets/img/og-cover.png') ?>">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta property="og:image:alt" content="TemanCerita, teman ngobrol dan sleep call online">
    <?php endif; ?>
    <meta name="theme-color" content="#0D152E">
    <?php /* Sambungan ke Google Fonts dibuka lebih awal: stylesheet huruf menahan
             tampilan halaman, jadi setiap ratus milidetik di jaringan HP terasa. */ ?>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <?php /* 27 Nov 2026: stylesheet huruf dimuat di latar (preload lalu dipasang
             saat selesai) supaya tidak menahan tampilan pertama. Teks sempat
             tampil dengan huruf bawaan HP sebentar, lalu berganti. */
          $__urlHuruf = 'https://fonts.googleapis.com/css2?family=DM+Sans:ital,opsz,wght@0,9..40,400;0,9..40,500;0,9..40,600;0,9..40,700;1,9..40,400&family=DM+Serif+Display:ital@0;1'
              . (in_array('beranda.css', (array) ($page_css ?? []), true) ? '&family=Playfair+Display:wght@600' : '') . '&display=swap'; ?>
    <link rel="preload" as="style" href="<?= e($__urlHuruf) ?>" onload="this.onload=null;this.rel='stylesheet'">
    <noscript><link rel="stylesheet" href="<?= e($__urlHuruf) ?>"></noscript>
<?php
/* Sakelar penggabung CSS (28 Nov 2026). false = kembali ke banyak <link> seperti dulu.
   Dimatikan 28 Nov 2026: uji A/B hanya +1 poin PageSpeed, tidak sepadan. */
if (!defined('TC_CSS_GABUNG')) {
    define('TC_CSS_GABUNG', false);
}
if (!function_exists('css_gabung_tampil')) {
    /**
     * 28 Nov 2026: semua <link> CSS dan <style> di <head> digabung jadi satu
     * berkas assets/css/gabung-<sidik>.css, dengan urutan yang sama persis
     * seperti aslinya, supaya HP cukup menunggu satu unduhan CSS.
     *
     * Berkas aslinya tetap disunting seperti biasa. Nama berkas gabungan
     * dihitung dari waktu ubah dan ukuran setiap berkas sumber serta isi tema
     * di header, jadi begitu ada yang berubah, gabungan baru dibuat otomatis
     * dan browser langsung mengambil yang baru.
     *
     * Kalau ada apa pun yang tidak dikenali atau gagal ditulis, HTML aslinya
     * dikeluarkan apa adanya (cara lama), jadi tampilan tidak pernah rusak.
     * Untuk mematikan: ubah TC_CSS_GABUNG jadi false.
     */
    function css_gabung_tampil(string $html, string $prefix): string
    {
        if (!defined('TC_CSS_GABUNG') || !TC_CSS_GABUNG) {
            return $html;
        }
        try {
            $dir = __DIR__ . '/../assets/css/';
            $pola = '~<link rel="stylesheet" href="' . preg_quote($prefix, '~') . 'assets/css/([a-z0-9-]+\.css)\?v=\d+">|<style\b[^>]*>(.*?)</style>~s';
            if (!preg_match_all($pola, $html, $m, PREG_SET_ORDER)) {
                return $html;
            }
            /* Pengaman: selain link, style, komentar, dan spasi, tidak boleh ada yang lain. */
            $sisa = preg_replace([$pola, '~<!--.*?-->~s'], '', $html);
            if (trim($sisa) !== '') {
                return $html;
            }
            $bagian = [];
            $sidik = '';
            foreach ($m as $x) {
                if (!empty($x[1])) {
                    $f = $dir . $x[1];
                    if (!is_file($f)) {
                        return $html;
                    }
                    $bagian[] = ['berkas', $x[1]];
                    $sidik .= $x[1] . ':' . filemtime($f) . ':' . filesize($f) . '|';
                } else {
                    $bagian[] = ['tema', $x[2]];
                    $sidik .= 'tema:' . md5($x[2]) . '|';
                }
            }
            $nama = 'gabung-' . substr(md5($sidik), 0, 12) . '.css';
            $tujuan = $dir . $nama;
            if (!is_file($tujuan)) {
                $isi = "@charset \"UTF-8\";\n";
                foreach ($bagian as [$jenis, $nilai]) {
                    if ($jenis === 'berkas') {
                        $teks = file_get_contents($dir . $nilai);
                        if ($teks === false) {
                            return $html;
                        }
                        $isi .= "/* ==== " . $nilai . " ==== */\n" . $teks . "\n";
                    } else {
                        $isi .= "/* ==== tema biru (includes/header.php) ==== */\n" . $nilai . "\n";
                    }
                }
                $sementara = $tujuan . '.' . getmypid() . '.tmp';
                if (@file_put_contents($sementara, $isi) === false || !@rename($sementara, $tujuan)) {
                    @unlink($sementara);
                    return $html;
                }
                /* Bersihkan gabungan lama (lebih dari 2 hari) supaya foldernya tidak menumpuk. */
                foreach ((array) glob($dir . 'gabung-*.css') as $lama) {
                    if ($lama !== $tujuan && @filemtime($lama) < time() - 172800) {
                        @unlink($lama);
                    }
                }
            }
            return '    <link rel="stylesheet" href="' . e($prefix) . 'assets/css/' . $nama . '">' . "\n";
        } catch (Throwable $galat) {
            return $html;
        }
    }
}
/* Semua keluaran sampai hidup.css ditampung, lalu diganti satu <link> gabungan. */
ob_start();
?>
    <link rel="stylesheet" href="<?= isset($asset_prefix) ? e($asset_prefix) : '' ?>assets/css/style.css?v=<?= (int) @filemtime(__DIR__ . '/../assets/css/style.css') ?>">

<style id="blue-theme-permanent">:root{--bg:#131E40;--white:#152348;--blue-light:#142043;--blue:#739BDE;--blue-mid:#739ADE;--blue-dark:#090E1F;--text:#FFFFFF;--text2:#EAF0FF;--text3:#EAF0FF;--border:#2B3D69;--accent-light:#111E3C;}body{background:#131E40;color:#FFFFFF;}.navbar,nav{background:#0E1730 !important;border-bottom:1px solid #2B3D69;}.hero{background:linear-gradient(160deg,#142043 0%,#131E40 60%);}.how{background:#111C3C;}.footer,footer{background:#0E1730;}input,textarea,select{background:#FFFFFF !important;color:#0D152E !important;}::placeholder{color:#7A8CB5 !important;}.gender-tab{background:#152348 !important;color:#EAF0FF !important;border:1px solid #2B3D69 !important;}.gender-tab:hover{background:#132142 !important;color:#FFFFFF !important;}.gender-tab.active{background:#739BDE !important;color:#FFFFFF !important;border-color:#739BDE !important;}.gender-tab.active:hover{background:#7391DE !important;color:#FFFFFF !important;}input[type=radio],input[type=checkbox]{background:transparent !important;width:auto !important;height:auto !important;min-height:0 !important;padding:0 !important;border:0 !important;box-shadow:none !important;appearance:auto !important;-webkit-appearance:auto !important;accent-color:#739BDE;flex:0 0 auto;}.pilih-layanan{display:grid;gap:10px;margin-top:8px;}@media(min-width:640px){.pilih-layanan{grid-template-columns:1fr 1fr;}}.pilih-kartu{display:flex;align-items:flex-start;gap:10px;cursor:pointer;background:#152348;border:1px solid #2B3D69;border-radius:12px;padding:14px 16px;transition:border-color .15s,background .15s;}.pilih-kartu:hover{border-color:#739BDE;background:#132040;}.pilih-kartu input{margin-top:3px;}.pilih-kartu:has(input:checked){border-color:#739BDE;background:#152447;box-shadow:0 0 0 3px rgba(115, 155, 222,.18);}.pilih-isi{display:block;min-width:0;}.pilih-judul{display:block;font-weight:700;color:#FFFFFF;font-size:15px;line-height:1.35;}.pilih-ket{display:block;color:#EAF0FF;font-size:13px;margin-top:4px;line-height:1.5;}.pilih-tanda{display:inline-block;margin-top:9px;background:#F5A524;color:#3A2600;font-size:11px;font-weight:700;letter-spacing:.2px;padding:3px 9px;border-radius:999px;white-space:nowrap;}.kenapa{padding:56px 0 8px;}.kenapa-grid{display:grid;gap:16px;grid-template-columns:repeat(auto-fit,minmax(230px,1fr));}.kenapa-item{background:linear-gradient(160deg,#12203F 0%,#101B35 100%);border:1px solid #2B3D69;border-radius:16px;padding:22px 20px;transition:transform .2s,border-color .2s,box-shadow .2s;}.kenapa-item:hover{transform:translateY(-4px);border-color:#739BDE;box-shadow:0 14px 34px rgba(11, 17, 39, 0.248);}.kenapa-ikon{font-size:26px;line-height:1;margin-bottom:12px;}.kenapa-item h4{margin:0 0 6px;font-size:16px;color:#FFFFFF;}.kenapa-item p{margin:0;font-size:13.5px;line-height:1.65;color:#EAF0FF;}.layanan{padding:64px 0;}.lay-grid{display:grid;gap:18px;grid-template-columns:repeat(auto-fit,minmax(270px,1fr));margin-top:32px;align-items:stretch;}.lay-card{position:relative;display:flex;flex-direction:column;background:#152348;border:1px solid #2B3D69;border-radius:20px;padding:28px 24px;transition:transform .2s,border-color .2s,box-shadow .2s;}.lay-card:hover{transform:translateY(-6px);border-color:#739BDE;box-shadow:0 18px 44px rgba(11, 17, 39, 0.275);}.lay-unggulan{background:linear-gradient(165deg,#152447 0%,#142043 100%);border-color:#739BDE;}.lay-badge{position:absolute;top:-11px;left:24px;background:#F5A524;color:#3A2600;font-size:11px;font-weight:800;letter-spacing:.3px;padding:4px 12px;border-radius:999px;}.lay-ikon{font-size:32px;line-height:1;margin-bottom:14px;}.lay-card h3{margin:0 0 10px;font-size:20px;color:#FFFFFF;}.lay-card>p{margin:0 0 16px;font-size:14px;line-height:1.7;color:#EAF0FF;}.lay-list{list-style:none;margin:0 0 22px;padding:0;}.lay-list li{position:relative;padding-left:22px;margin-bottom:8px;font-size:13.5px;color:#DCE7FA;}.lay-list li:before{content:"";position:absolute;left:0;top:6px;width:8px;height:8px;border-radius:50%;background:#739BDE;}.lay-btn{margin-top:auto;text-align:center;}.aturan{padding:64px 0;}.aturan-wrap{display:grid;gap:28px;grid-template-columns:1fr;}@media(min-width:960px){.aturan-wrap{grid-template-columns:0.85fr 1.15fr;align-items:center;}}.aturan-kolom{display:grid;gap:16px;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));}.aturan-kartu{border-radius:18px;padding:24px 22px;border:1px solid #2B3D69;background:#152348;}.aturan-kartu h4{margin:0 0 14px;font-size:16px;color:#FFFFFF;display:flex;align-items:center;gap:8px;}.aturan-kartu ul{list-style:none;margin:0;padding:0;}.aturan-kartu li{position:relative;padding-left:26px;margin-bottom:10px;font-size:13.5px;line-height:1.6;color:#DCE7FA;}.aturan-boleh{border-color:#739BDE;background:linear-gradient(160deg,#142244 0%,#111D3A 100%);}.aturan-boleh h4:before{content:"👍";}.aturan-boleh li:before{content:"✓";position:absolute;left:0;top:0;color:#EAF0FF;font-weight:800;}.aturan-tidak{border-color:#8A3040;background:linear-gradient(160deg,#963478 0%,#33204F 100%);}.aturan-tidak h4:before{content:"🚫";}.aturan-tidak li:before{content:"×";position:absolute;left:1px;top:-2px;color:#FF8C8C;font-weight:800;font-size:17px;}.faq{padding:64px 0;}.faq-list{max-width:760px;margin:32px auto 0;display:grid;gap:10px;}.faq-item{background:#152348;border:1px solid #2B3D69;border-radius:14px;overflow:hidden;transition:border-color .2s;}.faq-item[open]{border-color:#739BDE;background:#12203F;}.faq-item summary{cursor:pointer;list-style:none;padding:18px 52px 18px 22px;font-weight:600;font-size:15px;color:#FFFFFF;position:relative;}.faq-item summary::-webkit-details-marker{display:none;}.faq-item summary:after{content:"+";position:absolute;right:22px;top:50%;transform:translateY(-50%);font-size:22px;font-weight:400;color:#EAF0FF;transition:transform .2s;}.faq-item[open] summary:after{content:"–";color:#FFFFFF;}.faq-item summary:hover{background:rgba(115, 155, 222,.12);}.faq-item p{margin:0;padding:0 22px 20px;font-size:14px;line-height:1.75;color:#EAF0FF;}.faq-item p a{color:#C8DCFF;text-decoration:underline;}.ajakan{padding:20px 0 72px;}.ajakan-box{position:relative;overflow:hidden;text-align:center;border-radius:26px;padding:52px 28px;background:linear-gradient(135deg,#152447 0%,#131E40 55%,#0E1730 100%);border:1px solid #739BDE;box-shadow:0 22px 60px rgba(11, 17, 39, 0.275);}.ajakan-box:before{content:"";position:absolute;width:340px;height:340px;border-radius:50%;background:radial-gradient(circle,rgba(120,165,255,.28) 0%,transparent 70%);top:-140px;right:-90px;}.ajakan-box h2{position:relative;margin:0 0 12px;font-size:30px;color:#FFFFFF;line-height:1.25;}.ajakan-box p{position:relative;margin:0 auto 28px;max-width:520px;font-size:15px;line-height:1.7;color:#EAF0FF;}.ajakan-tombol{position:relative;display:flex;flex-wrap:wrap;gap:12px;justify-content:center;}@media(max-width:640px){.ajakan-box{padding:40px 20px;}.ajakan-box h2{font-size:24px;}}/* kontras tombol outline */.btn-outline{color:#E3ECFF !important;border-color:#7398DE !important;background:transparent !important;}.btn-outline:hover{color:#FFFFFF !important;border-color:#8FB6FF !important;background:rgba(115, 155, 222,.16) !important;}.wa-ajak{display:flex;flex-wrap:wrap;gap:16px;align-items:center;justify-content:space-between;background:linear-gradient(135deg,#152447 0%,#142043 100%);border:1px solid #739BDE;border-radius:16px;padding:20px 22px;margin-bottom:20px;}.wa-ajak-isi{display:flex;gap:14px;align-items:flex-start;flex:1 1 320px;}.wa-ajak-ikon{font-size:28px;line-height:1;}.wa-ajak strong{display:block;color:#FFFFFF;font-size:16px;margin-bottom:4px;}.wa-ajak p{margin:0;color:#EAF0FF;font-size:13.5px;line-height:1.6;}.wa-ajak-btn{display:inline-block;background:#739BDE;color:#FFFFFF !important;text-decoration:none;font-weight:700;font-size:14px;padding:12px 24px;border-radius:999px;white-space:nowrap;transition:background .15s,transform .15s;}.wa-ajak-btn:hover{background:#739ADE;transform:translateY(-1px);color:#FFFFFF !important;}@media(max-width:600px){.wa-ajak{flex-direction:column;align-items:stretch;}.wa-ajak-btn{text-align:center;}}.tutup-wrap{padding:70px 0 90px;}.tutup-kartu{max-width:720px;margin:0 auto;background:#152348;border:1px solid #2B3D69;border-radius:22px;padding:44px 40px;}.tutup-lencana{display:inline-block;background:#F5A524;color:#3A2600;font-size:12px;font-weight:800;letter-spacing:.4px;padding:6px 16px;border-radius:999px;margin-bottom:18px;}.tutup-kartu h1{margin:0 0 18px;font-size:32px;line-height:1.25;color:#FFFFFF;}.tutup-kartu p{color:#EAF0FF;font-size:15px;line-height:1.8;margin:0 0 14px;}.tutup-utama{font-size:16.5px !important;color:#E3ECFF !important;}.tutup-utama strong{color:#FFFFFF;}.tutup-catatan{background:rgba(245,165,36,.12);border-left:3px solid #F5A524;padding:12px 16px;border-radius:8px;}.tutup-kotak{background:#131E40;border:1px solid #2B3D69;border-radius:16px;padding:24px 26px;margin-top:22px;}.tutup-kotak h3{margin:0 0 8px;font-size:17px;color:#FFFFFF;}.tutup-kotak p{margin:0 0 16px;font-size:14px;}.tutup-tombol{display:flex;gap:10px;flex-wrap:wrap;}.tutup-kecil{margin-top:26px !important;font-size:13.5px !important;color:#EAF0FF !important;}.tutup-kecil a{color:#C8DCFF;text-decoration:underline;}@media(max-width:640px){.tutup-kartu{padding:32px 24px;}.tutup-kartu h1{font-size:25px;}}</style>
    <!-- Lapisan penajam: dimuat paling akhir supaya menimpa tema biru di atasnya. -->
    <link rel="stylesheet" href="<?= isset($asset_prefix) ? e($asset_prefix) : '' ?>assets/css/tajam.css?v=<?= (int) @filemtime(__DIR__ . '/../assets/css/tajam.css') ?>">
<?php
/* Halaman boleh menitipkan berkas CSS tambahan lewat $page_css sebelum
   memuat berkas ini. Beranda memakainya untuk assets/css/beranda.css supaya
   susunan berandanya tidak ikut terbawa ke halaman lain. */
if (!empty($page_css)): foreach ((array) $page_css as $__css): ?>
    <link rel="stylesheet" href="<?= isset($asset_prefix) ? e($asset_prefix) : '' ?>assets/css/<?= e($__css) ?>?v=<?= (int) @filemtime(__DIR__ . '/../assets/css/' . $__css) ?>">
<?php endforeach; endif; ?>
<?php /* hidup.css paling akhir: tombol Masuk/Daftar putih, kartu talent, jendela
         talent putih, dashboard dengan kartu putih. Lihat komentar di berkasnya. */ ?>
    <link rel="stylesheet" href="<?= isset($asset_prefix) ? e($asset_prefix) : '' ?>assets/css/hidup.css?v=<?= (int) @filemtime(__DIR__ . '/../assets/css/hidup.css') ?>">
<?= css_gabung_tampil((string) ob_get_clean(), isset($asset_prefix) ? (string) $asset_prefix : '') ?>
    <?= seo_tag_jsonld(seo_organisasi()) ?>
    <?= seo_tag_jsonld(seo_situs()) ?>
<?php if (!empty($page_jsonld)): foreach ($page_jsonld as $__ld): ?>
    <?= seo_tag_jsonld($__ld) ?>
<?php endforeach; endif; ?>
<?php
/* 27 Nov 2026: khusus beranda, skrip GA4 dan Meta Pixel baru diunduh setelah
   pengunjung menggulir/menyentuh layar, paling lambat 5 detik. Antrean
   gtag()/fbq() tetap jalan dari awal, jadi tidak ada event yang hilang selama
   halaman masih terbuka. Halaman lain (order, bayar) tetap memuat langsung
   supaya konversi iklan tidak terlewat. */
$__tundaLacak = in_array('beranda.css', (array) ($page_css ?? []), true);
if (defined('GA_MEASUREMENT_ID') && GA_MEASUREMENT_ID !== ''): ?>
<?php if (!$__tundaLacak): ?>
    <script async src="https://www.googletagmanager.com/gtag/js?id=<?= e(GA_MEASUREMENT_ID) ?>"></script>
<?php endif; ?>
    <script>
        window.dataLayer = window.dataLayer || [];
        function gtag(){dataLayer.push(arguments);}
        gtag('js', new Date());
        gtag('config', '<?= e(GA_MEASUREMENT_ID) ?>');
    </script>
<?php endif; ?>
<?php
/* Meta Pixel. Berkasnya tidak mencetak apa pun selama META_PIXEL_ID kosong,
   jadi baris ini aman walau iklan belum jalan. */
require_once __DIR__ . '/meta-pixel.php';
$__pixel = pixel_kepala();
if (!empty($__tundaLacak)) {
    /* Unduhan fbevents.js dipindah ke pemuat tunda di bawah. Kalau bentuk
       potongan Meta berubah dan tidak cocok, Pixel tetap dimuat seperti biasa. */
    $__pixel = str_replace("t=b.createElement(e);t.async=!0;\nt.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)", "window.__tcFbSrc=v", $__pixel);
}
echo $__pixel;
/* Mode iklan (22 Nov 2026): pengunjung dari link iklan (?src=ads_*) tidak melihat Rental Pacar, Pacar Virtual, dan Test Kesetiaan; link ?src=ads_sc_* langsung ke Sleep Call. Isinya di includes/iklan.php. Hapus dua baris ini untuk mematikan. */
try { if (is_file(__DIR__ . '/iklan.php')) { require_once __DIR__ . '/iklan.php'; if (function_exists('iklan_kepala')) { iklan_kepala(); } } } catch (Throwable $__iklanGalat) {}
/* Mode aplikasi Android (8 Des 2026): tab bawah, tanpa Rental Pacar Offline. Lihat includes/aplikasi.php. */
echo aplikasi_kepala(isset($asset_prefix) ? (string) $asset_prefix : '');
?>
<?php if (!empty($__tundaLacak)): ?>
<script>
(function () {
    var sudah = false;
    function muat() {
        if (sudah) { return; }
        sudah = true;
<?php if (defined('GA_MEASUREMENT_ID') && GA_MEASUREMENT_ID !== ''): ?>
        var g = document.createElement('script'); g.async = true; g.src = 'https://www.googletagmanager.com/gtag/js?id=<?= e(GA_MEASUREMENT_ID) ?>'; document.head.appendChild(g);
<?php endif; ?>
        if (window.__tcFbSrc) { var f = document.createElement('script'); f.async = true; f.src = window.__tcFbSrc; document.head.appendChild(f); }
    }
    ['scroll', 'pointerdown', 'keydown', 'touchstart'].forEach(function (e) { window.addEventListener(e, muat, { once: true, passive: true }); });
    setTimeout(muat, 5000);
})();
</script>
<?php endif; ?>
<?= bahasa_skrip_kepala() ?></head>
<body>
<?php echo pixel_noscript(); ?>

<nav>
    <div class="container nav-inner">
        <a class="logo" href="/">
            <img class="logo-mark" src="<?= aset_ver('/assets/img/logo-mark.svg') ?>" width="36" height="36" alt="" aria-hidden="true" decoding="async">
            <span class="logo-kata">teman<b>cerita</b></span>
        </a>
        <ul class="nav-menu">
            <li><a href="/#talents">Temukan Teman</a></li>
<?php if (!tc_aplikasi()): ?>            <li><a href="rental-offline.php">Rental Pacar</a></li>
<?php endif; ?>
<li><a href="/ceri">Ruang Ceri</a></li>
            <li><a href="/#faq">Tanya Jawab</a></li>
        </ul>
        <div class="nav-right">
<?= bahasa_tombol('nav') ?>
            <?php if ($__nav_customer && $__nav_talent): ?>
                <?php /* Dua peran sekaligus. Pemilih dashboard ditaruh di sini
                         supaya dia bisa pindah sisi tanpa keluar dulu. */ ?>
                <?php if ($__nav_saldo !== null): ?><a href="dompet.php" class="nav-user-chip nav-saldo" title="Dompet Saldo"><?= e(format_rupiah($__nav_saldo)) ?></a><?php endif; ?>
<a href="dashboard-customer.php" class="nav-user-chip"><?= ikon('orang', 'tc-ikon tc-ikon-sisip') ?>Customer</a>
                <a href="dashboard-talent.php" class="nav-user-chip"><?= ikon('perisai', 'tc-ikon tc-ikon-sisip') ?>Talent</a>
                <a href="logout.php" class="btn btn-ghost">Keluar</a>
            <?php elseif ($__nav_customer): ?>
                <?php if ($__nav_saldo !== null): ?><a href="dompet.php" class="nav-user-chip nav-saldo" title="Dompet Saldo"><?= e(format_rupiah($__nav_saldo)) ?></a><?php endif; ?>
<a href="dashboard-customer.php" class="nav-user-chip"><?= ikon('orang', 'tc-ikon tc-ikon-sisip') ?><?= e($__nav_customer['name']) ?></a>
                <a href="logout.php?as=customer" class="btn btn-ghost">Logout</a>
            <?php elseif ($__nav_talent): ?>
                <a href="dashboard-talent.php" class="nav-user-chip<?= !empty($__nav_talent['photo_path']) ? ' berfoto' : '' ?>"><?php if (!empty($__nav_talent['photo_path'])): ?><img class="nav-chip-foto" src="<?= e((isset($asset_prefix) ? $asset_prefix : '') . $__nav_talent['photo_path']) ?>" alt="" width="26" height="26" decoding="async"><?php else: ?><?= ikon('perisai', 'tc-ikon tc-ikon-sisip') ?><?php endif; ?><?= e($__nav_talent['name']) ?></a>
                <a href="logout.php?as=talent" class="btn btn-ghost">Logout</a>
            <?php else: ?>
                <a href="masuk.php" class="btn btn-outline">Masuk</a>
                <a href="register-customer.php" class="btn btn-primary">Daftar</a>
            <?php endif; ?>
            <button class="nav-toggle" id="navToggle" aria-label="Buka menu"><span></span></button>
        </div>
    </div>
    <div class="mobile-menu" id="mobileMenu">
<?= bahasa_tombol('menu') ?>
        <a href="/#talents">Temukan Teman</a>
<?php if (!tc_aplikasi()): ?>        <a href="rental-offline.php">Rental Pacar</a>
<?php endif; ?>
<a href="/ceri">Ruang Ceri</a>
        <a href="/#faq">Tanya Jawab</a>
        <?php if ($__nav_customer && $__nav_talent): ?>
            <a href="dashboard-customer.php"><?= ikon('orang', 'tc-ikon tc-ikon-sisip') ?>Dashboard Customer</a>
<?php if ($__nav_saldo !== null): ?><a href="dompet.php">Dompet Saldo · <?= e(format_rupiah($__nav_saldo)) ?></a><?php endif; ?>
            <a href="dashboard-talent.php"><?= ikon('perisai', 'tc-ikon tc-ikon-sisip') ?>Dashboard Talent</a>
            <a href="logout.php">Keluar</a>
        <?php elseif ($__nav_customer): ?>
            <a href="dashboard-customer.php"><?= ikon('orang', 'tc-ikon tc-ikon-sisip') ?>Dashboard Saya</a>
<?php if ($__nav_saldo !== null): ?><a href="dompet.php">Dompet Saldo · <?= e(format_rupiah($__nav_saldo)) ?></a><?php endif; ?>
            <a href="logout.php?as=customer">Logout</a>
        <?php elseif ($__nav_talent): ?>
            <a href="dashboard-talent.php"><?= ikon('perisai', 'tc-ikon tc-ikon-sisip') ?>Dashboard Talent</a>
            <a href="logout.php?as=talent">Logout</a>
        <?php else: ?>
            <a href="masuk.php">Masuk</a>
            <a href="register-customer.php" class="btn btn-primary" style="margin-top:6px;text-align:center;">Daftar Sekarang</a>
        <?php endif; ?>
    </div>
</nav>
