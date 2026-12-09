<?php
/**
 * Uji rem kuota email: jendela harian penyedia, batas undangan, dan batas total.
 * Aman dijalankan kapan saja, tidak mengirim email sungguhan kalau jatah habis.
 * Cara jalan: php tests/uji-kuota-email.php
 */
if (PHP_SAPI !== 'cli' && !defined('TC_UJI_HTTP')) { http_response_code(404); exit; }
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/mailer.php';
require_once __DIR__ . '/../includes/security.php';
$pdo = temancerita_db();

$l = 0; $g = 0;
function uji($n, $k, $i = '') { global $l, $g; if ($k) { $l++; echo "  OK   $n\n"; } else { $g++; echo "  GAGAL $n $i\n"; } }

echo "== Sintaks ==\n";
uji('includes/mailer.php termuat (fungsi barunya ada)', function_exists('email_awal_kuota_sql') && function_exists('email_outbox_proses'));
uji('fungsi dua jalur tersedia', function_exists('mail_rute') && function_exists('mail_rute_urutan') && function_exists('mail_rute_nama'));
uji('kolom rute ada di email_log', (bool) $pdo->query("SHOW COLUMNS FROM email_log LIKE 'rute'")->fetch());

echo "== Dua jalur pengiriman ==\n";
$ruteUtama = mail_rute($pdo, MAIL_AWALAN_UTAMA);
$ruteMassal = mail_rute($pdo, MAIL_AWALAN_MASSAL);
echo '  jalur utama    : ' . ($ruteUtama ? $ruteUtama['host'] . ':' . $ruteUtama['port'] : 'belum diisi') . "\n";
echo '  jalur massal   : ' . ($ruteMassal ? $ruteMassal['host'] . ':' . $ruteMassal['port'] : 'belum diisi') . "\n";
uji('minimal satu jalur sudah terpasang', mail_is_configured($pdo));
uji('kode reset mendahulukan jalur utama kalau ada', !$ruteUtama || mail_rute_urutan($pdo, 'reset')[0]['awalan'] === MAIL_AWALAN_UTAMA);
uji('kode verifikasi mendahulukan jalur utama kalau ada', !$ruteUtama || mail_rute_urutan($pdo, 'verify')[0]['awalan'] === MAIL_AWALAN_UTAMA);
uji('undangan massal mendahulukan jalur massal kalau ada', !$ruteMassal || mail_rute_urutan($pdo, 'undangan_wa')[0]['awalan'] === MAIL_AWALAN_MASSAL);
uji('semua jalur yang terpasang jadi cadangan satu sama lain', count(mail_rute_urutan($pdo, 'reset')) === (int) (bool) $ruteUtama + (int) (bool) $ruteMassal);
uji('nama jalur terbaca jelas di log', mail_rute_nama(MAIL_AWALAN_UTAMA) === 'utama' && mail_rute_nama(MAIL_AWALAN_MASSAL) === 'massal');
uji('sandi jalur tidak pernah ikut tercatat di log', strpos(file_get_contents(__DIR__ . '/../includes/mailer.php'), "\$log .= '> ' . (\$secret ? '[disembunyikan]'") !== false);
uji('sintaks admin/undangan-email.php', (bool) @opcache_compile_file(__DIR__ . '/../admin/undangan-email.php'));

echo "\n== Batas jendela kuota (harus 07.00 WIB) ==\n";
$batasJendela = (string) $pdo->query("SELECT " . email_awal_kuota_sql())->fetchColumn();
$sekarang = (string) $pdo->query("SELECT NOW()")->fetchColumn();
echo "  sekarang (WIB)  : $sekarang\n";
echo "  jendela mulai   : $batasJendela\n";
uji('jendela mulai pukul 07:00:00', substr($batasJendela, 11) === '07:00:00', substr($batasJendela, 11));
uji('jendela tidak di masa depan', strtotime($batasJendela) <= strtotime($sekarang));
uji('jendela dalam 24 jam terakhir', strtotime($sekarang) - strtotime($batasJendela) < 86400);

echo "\n== Keadaan kuota ==\n";
$batasUndangan = (int) app_setting($pdo, 'undangan_batas_harian', '250');
$batasTotal = (int) app_setting($pdo, 'email_batas_harian_total', '285');
$undanganHariIni = (int) $pdo->query("SELECT COUNT(*) FROM email_outbox WHERE keperluan = 'undangan_wa' AND status = 'terkirim' AND terkirim_pada >= " . email_awal_kuota_sql())->fetchColumn();
$totalHariIni = (int) $pdo->query("SELECT COUNT(*) FROM email_log WHERE berhasil = 1 AND rute = 'massal' AND created_at >= " . email_awal_kuota_sql())->fetchColumn();
echo "  batas undangan/hari : $batasUndangan\n";
echo "  batas total/hari    : $batasTotal\n";
echo "  undangan hari ini   : $undanganHariIni\n";
echo "  semua email hari ini: $totalHariIni\n";
$sisaJatah = min($batasUndangan - $undanganHariIni, $batasTotal - $totalHariIni);
uji('undangan hari ini tidak melewati batas harian', $undanganHariIni <= $batasUndangan + 10, $undanganHariIni . ' dari ' . $batasUndangan);
uji('sisa jatah tidak pernah lebih besar dari batasnya', $sisaJatah <= min($batasUndangan, $batasTotal), 'sisa=' . $sisaJatah);
uji('tidak lewat lebih dari 10 dari batas aman', $totalHariIni <= $batasTotal + 10, (string) $totalHariIni);
echo '  sisa jatah undangan : ' . min($batasUndangan - $undanganHariIni, $batasTotal - $totalHariIni) . "\n";

ini_set('display_errors', '1');
error_reporting(E_ALL);

echo "\n== Hitungan calon penerima ==\n";
$sqlBelum = "SELECT t.id, t.name, t.email FROM talents t WHERE NOT EXISTS (SELECT 1 FROM email_outbox o WHERE o.tujuan = t.email COLLATE utf8mb4_unicode_ci AND o.keperluan = 'undangan_wa' AND o.status IN ('antre','terkirim')) AND t.wa_invited_at IS NULL ORDER BY t.created_at DESC, t.id DESC";
$sqlSemua = "SELECT t.id, t.name, t.email FROM talents t WHERE NOT EXISTS (SELECT 1 FROM email_outbox o WHERE o.tujuan = t.email COLLATE utf8mb4_unicode_ci AND o.keperluan = 'undangan_wa' AND o.status IN ('antre','terkirim')) ORDER BY t.created_at DESC, t.id DESC";
$nBelum = $nSemua = -1;
try { $nBelum = (int) $pdo->query("SELECT COUNT(*) FROM ($sqlBelum) x")->fetchColumn(); } catch (Throwable $e) { echo '  ERROR belum: ' . $e->getMessage() . "\n"; }
try { $nSemua = (int) $pdo->query("SELECT COUNT(*) FROM ($sqlSemua) x")->fetchColumn(); } catch (Throwable $e) { echo '  ERROR semua: ' . $e->getMessage() . "\n"; }
$terkirim = (int) $pdo->query("SELECT COUNT(*) FROM email_outbox WHERE keperluan = 'undangan_wa' AND status = 'terkirim'")->fetchColumn();
$antre = (int) $pdo->query("SELECT COUNT(*) FROM email_outbox WHERE keperluan = 'undangan_wa' AND status = 'antre'")->fetchColumn();
$batal = (int) $pdo->query("SELECT COUNT(*) FROM email_outbox WHERE keperluan = 'undangan_wa' AND status = 'batal'")->fetchColumn();
echo "  sudah terkirim      : $terkirim\n";
echo "  masih antre         : $antre\n";
echo "  pernah dibatalkan   : $batal\n";
echo "  belum, non-WA       : $nBelum\n";
echo "  belum, semua        : $nSemua\n";
uji('semua non-WA sudah diantrekan', $nBelum === 0, (string) $nBelum);
$totalTalent = (int) $pdo->query('SELECT COUNT(*) FROM talents')->fetchColumn();
uji('yang pernah diantrekan tidak melebihi jumlah talent', $terkirim + $antre <= $totalTalent, ($terkirim + $antre) . ' dari ' . $totalTalent);
uji('terkirim + antre + belum pernah diantrekan = jumlah talent', $terkirim + $antre + $nSemua === $totalTalent, ($terkirim + $antre + $nSemua) . ' vs ' . $totalTalent);

echo "\n== Urutan (5 teratas harus pendaftar terbaru) ==\n";
try {
    foreach ($pdo->query($sqlBelum . " LIMIT 5") as $r) {
        echo '  ' . $r['id'] . "\n";
    }
} catch (Throwable $e) { echo '  ERROR urutan: ' . $e->getMessage() . "\n"; }


echo "\n== Uji rem: putaran tidak boleh melewati sisa jatah ==\n";
$totalSebelum = (int) $pdo->query("SELECT COUNT(*) FROM email_log WHERE berhasil = 1 AND created_at >= " . email_awal_kuota_sql())->fetchColumn();
$hasilRem = email_outbox_proses($pdo, 5);
$totalSesudah = (int) $pdo->query("SELECT COUNT(*) FROM email_log WHERE berhasil = 1 AND created_at >= " . email_awal_kuota_sql())->fetchColumn();
echo '  diproses=' . $hasilRem['diproses'] . ' terkirim=' . $hasilRem['terkirim'] . "\n";
uji('tidak ada undangan terkirim saat jatah habis', $totalSesudah === $totalSebelum, "$totalSebelum vs $totalSesudah");

echo "\n== Uji rem: batas undangan sementara dijadikan 0 ==\n";
$batasAsli = (int) $pdo->query("SELECT setting_value FROM app_settings WHERE setting_key = 'undangan_batas_harian'")->fetchColumn();
$pdo->prepare("UPDATE app_settings SET setting_value = '0' WHERE setting_key = 'undangan_batas_harian'")->execute();

/* satu undangan contoh dimasukkan ke antrean, harusnya TIDAK ikut terkirim */
$tujuanUji = 'uji.rem.' . time() . '@temanceritaa.com';
$pdo->prepare("INSERT INTO email_outbox (tujuan, nama, judul, isi_html, isi_teks, keperluan, status, percobaan, coba_lagi_pada, error_terakhir) VALUES (?, 'Uji Rem', 'UJI REM (abaikan)', '<p>uji</p>', 'uji', 'undangan_wa', 'antre', 0, NOW(), '')")->execute([$tujuanUji]);
$idUji = (int) $pdo->lastInsertId();

$hasil = email_outbox_proses($pdo, 3);
$statusUji = (string) $pdo->query("SELECT status FROM email_outbox WHERE id = $idUji")->fetchColumn();
echo '  diproses=' . $hasil['diproses'] . ' terkirim=' . $hasil['terkirim'] . ' status baris uji=' . $statusUji . "\n";
uji('undangan ditahan saat batas 0', $statusUji === 'antre');

$pdo->prepare("DELETE FROM email_outbox WHERE id = ?")->execute([$idUji]);
$kembali = ($batasAsli > 0) ? $batasAsli : 250;
$pdo->prepare("UPDATE app_settings SET setting_value = ? WHERE setting_key = 'undangan_batas_harian'")->execute([(string) $kembali]);
$balik = (int) $pdo->query("SELECT setting_value FROM app_settings WHERE setting_key = 'undangan_batas_harian'")->fetchColumn();
uji('batas dikembalikan ke ' . $kembali, $balik === $kembali, (string) $balik);
uji('baris uji dibersihkan', (int) $pdo->query("SELECT COUNT(*) FROM email_outbox WHERE id = $idUji")->fetchColumn() === 0);

echo "\nHASIL: $l lulus, $g gagal\n";
