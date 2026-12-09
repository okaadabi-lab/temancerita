<?php
/**
 * Admin > KPI (26 Nov 2026).
 *
 * Dua kartu kinerja di satu halaman:
 *  - Admin order: jumlah order SELESAI per hari, minggu, dan bulan, dipecah
 *    menurut harga asli (di bawah Rp50rb, Rp50rb-Rp99rb, Rp100rb ke atas).
 *    Nominal gaji sengaja tidak ditampilkan; pemilik menghitungnya sendiri.
 *    Dihitung dari order selesai pertama sampai sekarang.
 *  - HRD: jumlah kandidat yang mengisi jadwal interview, dengan target 100
 *    per minggu dan 400 per bulan. Satu kandidat dihitung sekali, pada saat
 *    pertama dia memilih slot, jadi pindah jadwal tidak menambah angka.
 *
 * Minggu dihitung Senin sampai Minggu, bulan memakai bulan kalender.
 * Peran HRD hanya melihat kartu HRD, peran Admin order hanya kartu admin.
 * Omzet usaha hanya tampil untuk pemilik.
 *
 * Grafik digambar sebagai SVG di server, tanpa pustaka JavaScript dari luar.
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin.php';
require_once __DIR__ . '/../includes/security.php';

$pdo = temancerita_db();
require_admin_login();
if (!admin_halaman_boleh('kpi.php')) {
    redirect(admin_halaman_awal());
}

/* Kelompok harga asli order: kode => [judul grafik, warna]. */
const KPI_KELOMPOK = [
    'k' => ['Di bawah 50rb', '#2152D0'],
    's' => ['50rb–99rb', '#F5A524'],
    'b' => ['100rb ke atas', '#1E7A4F'],
];
const KPI_HR_MINGGU   = 100;
const KPI_HR_BULAN    = 400;

$peran      = admin_peran_aktif();
$lihatAdmin = $peran !== 'hrd';
$lihatHr    = $peran !== 'admin';
$lihatOmzet = admin_boleh_uang();

const KPI_BULAN = ['', 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

/** Senin dari minggu yang memuat $ts, sebagai Y-m-d. */
function kpi_senin(int $ts): string
{
    return date('Y-m-d', strtotime(date('Y-m-d', $ts)) - ((int) date('N', $ts) - 1) * 86400);
}

function kpi_label_hari(string $ymd): string
{
    $ts = strtotime($ymd);
    return date('j', $ts) . ' ' . KPI_BULAN[(int) date('n', $ts)];
}

function kpi_label_bulan(string $ym): string
{
    $ts = strtotime($ym . '-01');
    return KPI_BULAN[(int) date('n', $ts)] . ' ' . date('y', $ts);
}

function kpi_rp(int $n): string
{
    return 'Rp' . number_format($n, 0, ',', '.');
}

/** Kelompok harga asli sebelum potongan: k (< 50rb), s (50rb–99.999), b (>= 100rb). */
function kpi_kelompok(int $hargaAsli): string
{
    return $hargaAsli >= 100000 ? 'b' : ($hargaAsli >= 50000 ? 's' : 'k');
}

/**
 * Grafik batang SVG.
 *
 * @param string[] $label
 * @param int[]    $nilai
 */
function kpi_grafik(array $label, array $nilai, ?int $target = null, bool $rupiah = false, string $warna = '#2152D0'): string
{
    $w = 760; $h = 250; $kiri = 48; $kanan = 12; $atas = 22; $bawah = 40;
    $n = max(1, count($nilai));
    $maks = max(1, max($nilai ?: [0]), (int) ($target ?? 0));
    $maks = (int) ceil($maks * 1.12);
    $lebarArea = $w - $kiri - $kanan;
    $tinggiArea = $h - $atas - $bawah;
    $slot = $lebarArea / $n;
    $batang = max(4, min(46, $slot * 0.62));
    $y = static fn (float $v): float => $atas + $tinggiArea - ($v / $maks) * $tinggiArea;
    $singkat = static function (int $v) use ($rupiah): string {
        if (!$rupiah) { return number_format($v, 0, ',', '.'); }
        if ($v >= 1000000) { return 'Rp' . rtrim(rtrim(number_format($v / 1000000, 1, ',', '.'), '0'), ',') . 'jt'; }
        if ($v >= 1000) { return 'Rp' . number_format($v / 1000, 0, ',', '.') . 'rb'; }
        return 'Rp' . $v;
    };

    $s = '<svg class="grafik" viewBox="0 0 ' . $w . ' ' . $h . '" role="img" preserveAspectRatio="xMidYMid meet">';
    for ($i = 0; $i <= 4; $i++) {
        $v = $maks * $i / 4;
        $yy = round($y($v), 1);
        $s .= '<line x1="' . $kiri . '" x2="' . ($w - $kanan) . '" y1="' . $yy . '" y2="' . $yy . '" class="g-garis"/>';
        $s .= '<text x="' . ($kiri - 6) . '" y="' . ($yy + 4) . '" class="g-sumbu" text-anchor="end">' . e($singkat((int) round($v))) . '</text>';
    }
    $setiap = $n > 16 ? (int) ceil($n / 10) : 1;
    foreach (array_values($nilai) as $i => $v) {
        $x = $kiri + $slot * $i + ($slot - $batang) / 2;
        $yy = $y((float) $v);
        $tinggi = max(0, $atas + $tinggiArea - $yy);
        $judul = e(($label[$i] ?? '') . ': ' . ($rupiah ? kpi_rp((int) $v) : number_format((int) $v, 0, ',', '.')));
        $s .= '<rect x="' . round($x, 1) . '" y="' . round($yy, 1) . '" width="' . round($batang, 1) . '" height="' . round($tinggi, 1) . '" rx="3" fill="' . e($warna) . '"><title>' . $judul . '</title></rect>';
        if ($v > 0 && $n <= 16) {
            $s .= '<text x="' . round($x + $batang / 2, 1) . '" y="' . round($yy - 5, 1) . '" class="g-nilai" text-anchor="middle">' . e($singkat((int) $v)) . '</text>';
        }
        if ($i % $setiap === 0 || $i === $n - 1) {
            $s .= '<text x="' . round($x + $batang / 2, 1) . '" y="' . ($h - $bawah + 16) . '" class="g-sumbu" text-anchor="middle">' . e((string) ($label[$i] ?? '')) . '</text>';
        }
    }
    if ($target !== null && $target > 0) {
        $yy = round($y((float) $target), 1);
        $s .= '<line x1="' . $kiri . '" x2="' . ($w - $kanan) . '" y1="' . $yy . '" y2="' . $yy . '" class="g-target"/>';
        $s .= '<text x="' . ($w - $kanan) . '" y="' . ($yy - 5) . '" class="g-target-teks" text-anchor="end">Target ' . number_format($target, 0, ',', '.') . '</text>';
    }
    return $s . '</svg>';
}

/**
 * Grafik batang berkelompok: beberapa deret berdampingan dalam satu grafik,
 * dengan keterangan warna di atasnya.
 *
 * @param string[] $label
 * @param array<string, array{0:string,1:string,2:int[]}> $deret kode => [judul, warna, nilai]
 */
function kpi_grafik_grup(array $label, array $deret): string
{
    $w = 760; $h = 270; $kiri = 40; $kanan = 12; $atas = 42; $bawah = 40;
    $n = max(1, count($label));
    $k = max(1, count($deret));
    $semua = [0];
    foreach ($deret as [, , $nilai]) { $semua = array_merge($semua, $nilai); }
    /* Skala dibulatkan ke kelipatan 4 supaya kelima garis sumbu jatuh di bilangan bulat. */
    $maks = (int) (ceil(max(1, max($semua)) * 1.12 / 4) * 4);
    $lebarArea = $w - $kiri - $kanan;
    $tinggiArea = $h - $atas - $bawah;
    $slot = $lebarArea / $n;
    $grup = $slot * 0.78;
    $batang = max(2, min(22, $grup / $k));
    $grup = $batang * $k;
    $y = static fn (float $v): float => $atas + $tinggiArea - ($v / $maks) * $tinggiArea;

    $s = '<svg class="grafik" viewBox="0 0 ' . $w . ' ' . $h . '" role="img" preserveAspectRatio="xMidYMid meet">';
    $lx = $kiri;
    foreach ($deret as [$judul, $warna]) {
        $s .= '<rect x="' . $lx . '" y="10" width="12" height="12" rx="3" fill="' . e($warna) . '"/>';
        $s .= '<text x="' . ($lx + 17) . '" y="20" class="g-legenda">' . e($judul) . '</text>';
        $lx += 30 + (int) (mb_strlen($judul) * 6.6);
    }
    for ($i = 0; $i <= 4; $i++) {
        $v = $maks * $i / 4;
        $yy = round($y($v), 1);
        $s .= '<line x1="' . $kiri . '" x2="' . ($w - $kanan) . '" y1="' . $yy . '" y2="' . $yy . '" class="g-garis"/>';
        $s .= '<text x="' . ($kiri - 6) . '" y="' . ($yy + 4) . '" class="g-sumbu" text-anchor="end">' . (int) round($v) . '</text>';
    }
    $setiap = $n > 16 ? (int) ceil($n / 10) : 1;
    for ($i = 0; $i < $n; $i++) {
        $x0 = $kiri + $slot * $i + ($slot - $grup) / 2;
        $j = 0;
        foreach ($deret as [$judul, $warna, $nilai]) {
            $v = (int) ($nilai[$i] ?? 0);
            $x = $x0 + $batang * $j;
            $yy = $y((float) $v);
            $tinggi = max(0, $atas + $tinggiArea - $yy);
            $s .= '<rect x="' . round($x, 1) . '" y="' . round($yy, 1) . '" width="' . round(max(1, $batang - 1), 1) . '" height="' . round($tinggi, 1) . '" rx="2" fill="' . e($warna) . '"><title>' . e(($label[$i] ?? '') . ' · ' . $judul . ': ' . $v) . '</title></rect>';
            if ($v > 0 && $n <= 16) {
                $s .= '<text x="' . round($x + $batang / 2, 1) . '" y="' . round($yy - 4, 1) . '" class="g-nilai" text-anchor="middle">' . $v . '</text>';
            }
            $j++;
        }
        if ($i % $setiap === 0 || $i === $n - 1) {
            $s .= '<text x="' . round($x0 + $grup / 2, 1) . '" y="' . ($h - $bawah + 16) . '" class="g-sumbu" text-anchor="middle">' . e((string) ($label[$i] ?? '')) . '</text>';
        }
    }
    return $s . '</svg>';
}

$kini      = time();
$hariIni   = date('Y-m-d', $kini);
$mingguIni = kpi_senin($kini);
$bulanIni  = date('Y-m', $kini);

/* ── KPI admin ──────────────────────────────────────────────────────── */
/* 26 Nov 2026 (revisi): nominal gaji admin tidak ditampilkan. Pemilik
   menghitung sendiri dari jumlah order per kelompok harga asli:
   di bawah Rp50rb, Rp50rb sampai di bawah Rp100rb, dan Rp100rb ke atas. */
$adm = null;
if ($lihatAdmin) {
    $kosong = ['order' => 0, 'k' => 0, 's' => 0, 'b' => 0, 'omzet' => 0];
    $adm = [
        'hari' => $kosong, 'minggu' => $kosong, 'bulan' => $kosong, 'total' => $kosong,
        'perHari' => [], 'perMinggu' => [], 'perBulan' => [],
        'pertama' => null,
    ];
    $baris = $pdo->query(
        "SELECT COALESCE(completed_at, paid_at, created_at) AS waktu,
                COALESCE(harga_asli, total_price) AS harga_asli,
                total_price
           FROM orders
          WHERE status = 'completed'
          ORDER BY waktu ASC"
    )->fetchAll(PDO::FETCH_ASSOC);
    foreach ($baris as $b) {
        $ts = strtotime((string) $b['waktu']);
        if ($ts === false) { continue; }
        $kel = kpi_kelompok((int) $b['harga_asli']);
        $omzet = (int) $b['total_price'];
        $kunci = ['perHari' => date('Y-m-d', $ts), 'perMinggu' => kpi_senin($ts), 'perBulan' => date('Y-m', $ts)];
        $adm['pertama'] = $adm['pertama'] ?? $kunci['perHari'];
        foreach ($kunci as $wadah => $k) {
            $adm[$wadah][$k] = $adm[$wadah][$k] ?? $kosong;
            $adm[$wadah][$k]['order']++;
            $adm[$wadah][$k][$kel]++;
            $adm[$wadah][$k]['omzet'] += $omzet;
        }
        $adm['total']['order']++;
        $adm['total'][$kel]++;
        $adm['total']['omzet'] += $omzet;
    }
    $adm['hari']   = $adm['perHari'][$hariIni] ?? $kosong;
    $adm['minggu'] = $adm['perMinggu'][$mingguIni] ?? $kosong;
    $adm['bulan']  = $adm['perBulan'][$bulanIni] ?? $kosong;

    /* Deret grafik: 30 hari, 12 minggu, dan bulan sejak order pertama (paling banyak 12). */
    $deret = static function (array $kunciList, array $wadah, callable $label) use ($kosong): array {
        $g = ['label' => [], 'k' => [], 's' => [], 'b' => []];
        foreach ($kunciList as $k) {
            $r = $wadah[$k] ?? $kosong;
            $g['label'][] = $label($k);
            $g['k'][] = $r['k']; $g['s'][] = $r['s']; $g['b'][] = $r['b'];
        }
        return $g;
    };
    $hariList = [];
    for ($i = 29; $i >= 0; $i--) { $hariList[] = date('Y-m-d', strtotime($hariIni . ' -' . $i . ' day')); }
    $mingguList = [];
    for ($i = 11; $i >= 0; $i--) { $mingguList[] = date('Y-m-d', strtotime($mingguIni . ' -' . ($i * 7) . ' day')); }
    $bulanAdmin = [];
    $mulai = $adm['pertama'] ? substr($adm['pertama'], 0, 7) : $bulanIni;
    $kursor = strtotime($mulai . '-01');
    while (date('Y-m', $kursor) <= $bulanIni) {
        $bulanAdmin[] = date('Y-m', $kursor);
        $kursor = strtotime('+1 month', $kursor);
    }
    $grafikHari   = $deret($hariList, $adm['perHari'], 'kpi_label_hari');
    $grafikMinggu = $deret($mingguList, $adm['perMinggu'], 'kpi_label_hari');
    $grafikBulan  = $deret(array_slice($bulanAdmin, -12), $adm['perBulan'], 'kpi_label_bulan');
}

/* ── KPI HRD ────────────────────────────────────────────────────────── */
$hr = null;
if ($lihatHr) {
    $hr = ['minggu' => 0, 'bulan' => 0, 'hari' => 0, 'total' => 0, 'perMinggu' => [], 'perBulan' => [], 'menunggu' => 0, 'disetujui_bulan' => 0];
    $pilih = $pdo->query(
        "SELECT talent_id, MIN(dipilih_pada) AS waktu
           FROM interview_slot
          WHERE talent_id IS NOT NULL AND dipilih_pada IS NOT NULL
          GROUP BY talent_id"
    )->fetchAll(PDO::FETCH_ASSOC);
    foreach ($pilih as $p) {
        $ts = strtotime((string) $p['waktu']);
        if ($ts === false) { continue; }
        $hr['total']++;
        $m = kpi_senin($ts); $b = date('Y-m', $ts);
        $hr['perMinggu'][$m] = ($hr['perMinggu'][$m] ?? 0) + 1;
        $hr['perBulan'][$b]  = ($hr['perBulan'][$b] ?? 0) + 1;
        if (date('Y-m-d', $ts) === $hariIni) { $hr['hari']++; }
    }
    $hr['minggu'] = (int) ($hr['perMinggu'][$mingguIni] ?? 0);
    $hr['bulan']  = (int) ($hr['perBulan'][$bulanIni] ?? 0);
    try {
        $hr['menunggu'] = (int) $pdo->query(
            "SELECT COUNT(*) FROM interview_slot s JOIN talents t ON t.id = s.talent_id
              WHERE s.usul_lolos_pada IS NOT NULL AND t.is_approved = 0 AND t.tolak_pada IS NULL"
        )->fetchColumn();
        $st = $pdo->prepare("SELECT COUNT(*) FROM interview_slot WHERE disetujui_pemilik_pada >= ?");
        $st->execute([$bulanIni . '-01 00:00:00']);
        $hr['disetujui_bulan'] = (int) $st->fetchColumn();
    } catch (Throwable $e) {
        /* kolom persetujuan belum ada: biarkan nol */
    }
    $grafikHrMinggu = ['label' => [], 'nilai' => []];
    for ($i = 11; $i >= 0; $i--) {
        $d = date('Y-m-d', strtotime($mingguIni . ' -' . ($i * 7) . ' day'));
        $grafikHrMinggu['label'][] = kpi_label_hari($d);
        $grafikHrMinggu['nilai'][] = (int) ($hr['perMinggu'][$d] ?? 0);
    }
    $grafikHrBulan = ['label' => [], 'nilai' => []];
    for ($i = 5; $i >= 0; $i--) {
        $ym = date('Y-m', strtotime($bulanIni . '-01 -' . $i . ' month'));
        $grafikHrBulan['label'][] = kpi_label_bulan($ym);
        $grafikHrBulan['nilai'][] = (int) ($hr['perBulan'][$ym] ?? 0);
    }
    /* Target berjalan: sisa hari menentukan berapa per hari yang masih perlu dikejar. */
    $sisaHariMinggu = 8 - (int) date('N', $kini);
    $sisaHariBulan  = (int) date('t', $kini) - (int) date('j', $kini) + 1;
}

function kpi_persen(int $nilai, int $target): int
{
    return $target > 0 ? (int) floor($nilai * 100 / $target) : 0;
}

function kpi_kelas(int $persen): string
{
    return $persen >= 100 ? 'tercapai' : ($persen >= 60 ? 'jalan' : 'kurang');
}

$navAktif = 'kpi';
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>KPI | Admin TemanCerita</title>
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=DM+Serif+Display&display=swap" rel="stylesheet">
<style>
:root{--biru:#0F2D8A;--biru2:#2152D0;--garis:#E5E9F5;--teks:#1F2A44;--abu:#6B7A99;--latar:#F4F6FC;--hijau:#1E7A4F;--kuning:#A66A00;--merah:#B3261E;}
*{box-sizing:border-box;}
body{margin:0;background:var(--latar);color:var(--teks);font-family:'DM Sans',system-ui,sans-serif;}
.bungkus{max-width:1180px;margin:0 auto;padding:22px 20px 70px;}
h1{font-family:'DM Serif Display',serif;font-size:28px;color:var(--biru);margin:0 0 4px;font-weight:400;}
h2{font-family:'DM Serif Display',serif;font-size:22px;color:var(--biru);margin:30px 0 4px;font-weight:400;}
h3{font-size:14.5px;margin:0 0 8px;color:var(--teks);}
.sub{color:var(--abu);font-size:13.5px;margin:0 0 16px;line-height:1.6;}
.angka{display:grid;gap:12px;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));margin-bottom:14px;}
.angka div{background:#fff;border:1px solid var(--garis);border-radius:12px;padding:14px 16px;}
.angka b{display:block;font-size:24px;color:var(--biru);font-variant-numeric:tabular-nums;}
.angka span{font-size:12.5px;color:var(--abu);}
.angka small{display:block;font-size:12px;color:var(--abu);margin-top:4px;}
.angka .uang b{color:var(--hijau);}
.kartu{background:#fff;border:1px solid var(--garis);border-radius:14px;padding:16px 18px;margin-bottom:14px;}
.dua{display:grid;gap:18px;grid-template-columns:minmax(0,1fr);}
.grafik{width:100%;height:auto;display:block;}
.g-garis{stroke:#EDF0F7;stroke-width:1;}
.g-sumbu{fill:#8A95AE;font-size:11px;font-family:'DM Sans',sans-serif;}
.g-nilai{fill:#33415C;font-size:10.5px;font-weight:700;font-family:'DM Sans',sans-serif;}
.g-legenda{fill:#33415C;font-size:12px;font-weight:600;font-family:'DM Sans',sans-serif;}
.g-target{stroke:#E0476A;stroke-width:1.5;stroke-dasharray:6 4;}
.g-target-teks{fill:#E0476A;font-size:11px;font-weight:700;font-family:'DM Sans',sans-serif;}
.target{display:grid;gap:14px;grid-template-columns:repeat(2,minmax(0,1fr));margin-bottom:14px;}
@media(max-width:700px){.target{grid-template-columns:minmax(0,1fr);}}
.target .kartu{margin:0;}
.target .angka-besar{font-size:30px;font-weight:700;color:var(--biru);font-variant-numeric:tabular-nums;}
.target .angka-besar small{font-size:15px;color:var(--abu);font-weight:600;}
.bar{height:12px;border-radius:999px;background:#EEF1F8;overflow:hidden;margin:10px 0 8px;}
.bar i{display:block;height:100%;border-radius:999px;}
.tercapai .bar i{background:var(--hijau);} .jalan .bar i{background:#F5A524;} .kurang .bar i{background:#E0476A;}
.status{display:inline-block;padding:2px 10px;border-radius:999px;font-size:11.5px;font-weight:700;}
.tercapai .status{background:#E3F4EA;color:var(--hijau);} .jalan .status{background:#FFF1D6;color:var(--kuning);} .kurang .status{background:#FBE0E5;color:var(--merah);}
.ket{font-size:12.5px;color:var(--abu);line-height:1.6;}
table{width:100%;border-collapse:collapse;font-size:13.5px;}
th,td{text-align:left;padding:9px 10px;border-bottom:1px solid var(--garis);}
th{font-size:11.5px;text-transform:uppercase;letter-spacing:.6px;color:var(--abu);}
td.k,th.k{text-align:right;font-variant-numeric:tabular-nums;}
.tab{display:flex;gap:8px;margin:4px 0 12px;flex-wrap:wrap;}
.tab button{border:1px solid var(--garis);background:#fff;border-radius:999px;padding:7px 14px;font-family:inherit;font-size:13px;font-weight:600;color:#33415C;cursor:pointer;}
.tab button.aktif{background:var(--biru);border-color:var(--biru);color:#fff;}
.panel[hidden]{display:none;}
.info{background:#FFF8E6;border:1px solid #E8C96A;border-radius:12px;padding:12px 16px;margin-bottom:14px;font-size:13.5px;color:#6B4A05;}
.info a{color:#6B4A05;font-weight:700;}
</style>
</head>
<body>
<?php require __DIR__ . '/../includes/admin-nav.php'; ?>
<div class="bungkus">
    <h1>KPI Tim</h1>
    <p class="sub">Angka diperbarui setiap halaman dibuka. Minggu dihitung Senin sampai Minggu, bulan memakai bulan kalender. Hari ini <?= e(kpi_label_hari($hariIni) . ' ' . date('Y')) ?>.</p>

<?php if ($adm !== null):
    $rincian = static fn (array $r): string => $r['k'] . ' di bawah 50rb · ' . $r['s'] . ' 50rb–99rb · ' . $r['b'] . ' 100rb ke atas';
    $tigaGrafik = static function (array $g, string $akhiran): string {
        $deret = [];
        foreach (KPI_KELOMPOK as $kode => [$judul, $warna]) {
            $deret[$kode] = [$judul, $warna, $g[$kode]];
        }
        return '<div><h3>' . e('Order selesai per kelompok harga' . $akhiran) . '</h3>' . kpi_grafik_grup($g['label'], $deret) . '</div>';
    };
?>
    <h2>Admin order</h2>
    <p class="sub">Dihitung dari order yang sudah <b>Selesai</b>, dikelompokkan menurut <b>harga asli sebelum potongan</b>: di bawah Rp50.000, Rp50.000 sampai Rp99.999, dan Rp100.000 ke atas. Semua admin digabung, sejak order pertama.</p>

    <div class="angka">
        <div><b><?= number_format($adm['hari']['order'], 0, ',', '.') ?></b><span>Order selesai hari ini</span><small><?= e($rincian($adm['hari'])) ?></small></div>
        <div><b><?= number_format($adm['minggu']['order'], 0, ',', '.') ?></b><span>Order selesai minggu ini</span><small><?= e($rincian($adm['minggu'])) ?></small></div>
        <div><b><?= number_format($adm['bulan']['order'], 0, ',', '.') ?></b><span>Order selesai bulan ini</span><small><?= e($rincian($adm['bulan'])) ?></small></div>
        <div><b><?= number_format($adm['total']['order'], 0, ',', '.') ?></b><span>Order selesai sejak awal</span><small><?= e($rincian($adm['total'])) ?></small></div>
    </div>
    <?php if ($lihatOmzet): ?>
    <div class="angka">
        <div><b><?= e(kpi_rp($adm['hari']['omzet'])) ?></b><span>Omzet order selesai hari ini</span></div>
        <div><b><?= e(kpi_rp($adm['minggu']['omzet'])) ?></b><span>Omzet order selesai minggu ini</span></div>
        <div><b><?= e(kpi_rp($adm['bulan']['omzet'])) ?></b><span>Omzet order selesai bulan ini</span><small>hanya terlihat oleh pemilik</small></div>
        <div><b><?= e(kpi_rp($adm['total']['omzet'])) ?></b><span>Omzet order selesai sejak awal</span></div>
    </div>
    <?php endif; ?>

    <div class="kartu">
        <div class="tab" data-grup="admin">
            <button type="button" class="aktif" data-panel="adm-hari">Per hari (30 hari)</button>
            <button type="button" data-panel="adm-minggu">Per minggu (12 minggu)</button>
            <button type="button" data-panel="adm-bulan">Per bulan</button>
        </div>
        <div class="panel" id="adm-hari"><div class="dua"><?= $tigaGrafik($grafikHari, ', per hari') ?></div></div>
        <div class="panel" id="adm-minggu" hidden><div class="dua"><?= $tigaGrafik($grafikMinggu, ', per minggu (label = hari Senin)') ?></div></div>
        <div class="panel" id="adm-bulan" hidden><div class="dua"><?= $tigaGrafik($grafikBulan, ', per bulan') ?></div></div>
    </div>

    <div class="kartu">
        <h3>Rekap per bulan sejak order pertama</h3>
        <div style="overflow-x:auto">
        <table>
            <thead><tr><th>Bulan</th><th class="k">Order selesai</th><th class="k">&lt; 50rb</th><th class="k">50rb–99rb</th><th class="k">≥ 100rb</th><?php if ($lihatOmzet): ?><th class="k">Omzet</th><?php endif; ?></tr></thead>
            <tbody>
            <?php foreach (array_reverse($bulanAdmin) as $ym): $r = $adm['perBulan'][$ym] ?? ['order' => 0, 'k' => 0, 's' => 0, 'b' => 0, 'omzet' => 0]; ?>
                <tr>
                    <td><?= e(kpi_label_bulan($ym)) ?><?= $ym === $bulanIni ? ' <span class="ket">(berjalan)</span>' : '' ?></td>
                    <td class="k"><b><?= number_format((int) $r['order'], 0, ',', '.') ?></b></td>
                    <td class="k"><?= (int) $r['k'] ?></td>
                    <td class="k"><?= (int) $r['s'] ?></td>
                    <td class="k"><?= (int) $r['b'] ?></td>
                    <?php if ($lihatOmzet): ?><td class="k"><?= e(kpi_rp((int) $r['omzet'])) ?></td><?php endif; ?>
                </tr>
            <?php endforeach; ?>
            <tr><td><b>Total</b></td><td class="k"><b><?= number_format($adm['total']['order'], 0, ',', '.') ?></b></td><td class="k"><b><?= $adm['total']['k'] ?></b></td><td class="k"><b><?= $adm['total']['s'] ?></b></td><td class="k"><b><?= $adm['total']['b'] ?></b></td><?php if ($lihatOmzet): ?><td class="k"><b><?= e(kpi_rp($adm['total']['omzet'])) ?></b></td><?php endif; ?></tr>
            </tbody>
        </table>
        </div>
        <p class="ket" style="margin:10px 0 0">Order yang di-refund atau dibatalkan tidak dihitung karena statusnya bukan Selesai. Kalau order selesai kemudian di-refund, angkanya ikut turun.</p>
    </div>
<?php endif; ?>

<?php if ($hr !== null):
    $pM = kpi_persen($hr['minggu'], KPI_HR_MINGGU); $pB = kpi_persen($hr['bulan'], KPI_HR_BULAN);
    $kurangM = max(0, KPI_HR_MINGGU - $hr['minggu']); $kurangB = max(0, KPI_HR_BULAN - $hr['bulan']);
?>
    <h2>HRD, rekrutmen</h2>
    <p class="sub">Yang dihitung: kandidat yang <b>mengisi jadwal interview</b>. Satu kandidat dihitung sekali, saat pertama kali memilih slot. Target <?= KPI_HR_MINGGU ?> orang per minggu dan <?= KPI_HR_BULAN ?> orang per bulan.</p>

    <?php if ($hr['menunggu'] > 0): ?>
        <div class="info"><b><?= $hr['menunggu'] ?> kandidat</b> sudah diajukan lolos dan menunggu persetujuan pemilik. <a href="interview.php">Buka Jadwal Interview</a></div>
    <?php endif; ?>

    <div class="target">
        <div class="kartu <?= kpi_kelas($pM) ?>">
            <h3>Minggu ini <span class="status"><?= $pM >= 100 ? 'Tercapai' : $pM . '%' ?></span></h3>
            <div class="angka-besar"><?= $hr['minggu'] ?> <small>/ <?= KPI_HR_MINGGU ?> orang</small></div>
            <div class="bar"><i style="width:<?= min(100, $pM) ?>%"></i></div>
            <div class="ket"><?= $kurangM > 0 ? 'Kurang ' . $kurangM . ' orang, sekitar ' . (int) ceil($kurangM / max(1, $sisaHariMinggu)) . ' orang per hari untuk ' . $sisaHariMinggu . ' hari tersisa.' : 'Target minggu ini sudah tercapai.' ?></div>
        </div>
        <div class="kartu <?= kpi_kelas($pB) ?>">
            <h3>Bulan ini <span class="status"><?= $pB >= 100 ? 'Tercapai' : $pB . '%' ?></span></h3>
            <div class="angka-besar"><?= $hr['bulan'] ?> <small>/ <?= KPI_HR_BULAN ?> orang</small></div>
            <div class="bar"><i style="width:<?= min(100, $pB) ?>%"></i></div>
            <div class="ket"><?= $kurangB > 0 ? 'Kurang ' . $kurangB . ' orang, sekitar ' . (int) ceil($kurangB / max(1, $sisaHariBulan)) . ' orang per hari untuk ' . $sisaHariBulan . ' hari tersisa.' : 'Target bulan ini sudah tercapai.' ?></div>
        </div>
    </div>
    <div class="angka">
        <div><b><?= $hr['hari'] ?></b><span>Isi jadwal interview hari ini</span></div>
        <div><b><?= $hr['disetujui_bulan'] ?></b><span>Disetujui pemilik bulan ini</span></div>
        <div><b><?= $hr['menunggu'] ?></b><span>Menunggu persetujuan pemilik</span></div>
        <div><b><?= number_format($hr['total'], 0, ',', '.') ?></b><span>Isi jadwal interview sejak awal</span></div>
    </div>
    <div class="kartu">
        <div class="tab" data-grup="hr">
            <button type="button" class="aktif" data-panel="hr-minggu">Per minggu (12 minggu)</button>
            <button type="button" data-panel="hr-bulan">Per bulan (6 bulan)</button>
        </div>
        <div class="panel" id="hr-minggu"><h3>Kandidat isi jadwal interview per minggu (label = hari Senin)</h3><?= kpi_grafik($grafikHrMinggu['label'], $grafikHrMinggu['nilai'], KPI_HR_MINGGU, false, '#4B5BEF') ?></div>
        <div class="panel" id="hr-bulan" hidden><h3>Kandidat isi jadwal interview per bulan</h3><?= kpi_grafik($grafikHrBulan['label'], $grafikHrBulan['nilai'], KPI_HR_BULAN, false, '#4B5BEF') ?></div>
    </div>
<?php endif; ?>
</div>
<script>
document.querySelectorAll('.tab[data-grup]').forEach(function (tab) {
    tab.addEventListener('click', function (ev) {
        var b = ev.target.closest('button[data-panel]');
        if (!b) { return; }
        tab.querySelectorAll('button').forEach(function (x) {
            x.classList.toggle('aktif', x === b);
            var p = document.getElementById(x.getAttribute('data-panel'));
            if (p) { p.hidden = x !== b; }
        });
    });
});
</script>
</body>
</html>
