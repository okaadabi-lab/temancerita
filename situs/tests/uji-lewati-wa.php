<?php
/**
 * Uji: undangan email dilewati kalau talent sudah ditandai diundang lewat WhatsApp.
 * Memakai akun talent milik pemilik sendiri sebagai kelinci percobaan, semua dipulihkan di akhir.
 * Cara jalan: php tests/uji-lewati-wa.php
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
uji('mailer.php termuat', function_exists('email_outbox_proses') && function_exists('email_awal_kuota_sql'));
$src = file_get_contents(__DIR__ . '/../includes/mailer.php');
uji('kode lewati-WA ada di mailer', str_contains($src, 'dilewati: sudah diundang lewat WhatsApp'));

/* akun uji: talent milik pemilik sendiri */
$emailUji = app_setting($pdo, 'admin_otp_email', '');
$t = $pdo->prepare('SELECT id, wa_invited_at FROM talents WHERE email = ? LIMIT 1');
$t->execute([$emailUji]);
$talentUji = $t->fetch();
uji('akun uji ada di tabel talent', (bool) $talentUji, $emailUji);
if (!$talentUji) { echo "\nHASIL: $l lulus, $g gagal\n"; exit; }
$idT = (int) $talentUji['id'];
$waAsli = $talentUji['wa_invited_at'];

$logSebelum = (int) $pdo->query('SELECT COUNT(*) FROM email_log')->fetchColumn();
$batasTotalAsli = (string) $pdo->query("SELECT setting_value FROM app_settings WHERE setting_key = 'email_batas_harian_total'")->fetchColumn();

function antre_uji(PDO $pdo, string $email): int {
    $pdo->prepare("INSERT INTO email_outbox (tujuan, nama, judul, isi_html, isi_teks, keperluan, status, percobaan, coba_lagi_pada, error_terakhir) VALUES (?, 'Uji Lewati', 'UJI LEWATI (abaikan)', '<p>uji</p>', 'uji', 'undangan_wa', 'antre', 0, NOW(), '')")->execute([$email]);
    return (int) $pdo->lastInsertId();
}

echo "\n== Uji 1: talent sudah ditandai WA, email harus dilewati ==\n";
$pdo->prepare('UPDATE talents SET wa_invited_at = NOW() WHERE id = ?')->execute([$idT]);
/* rem dilepas sementara supaya baris undangan ikut terpilih; kalau logika lewatinya salah, paling parah satu email ke inbox pemilik sendiri */
$pdo->prepare("UPDATE app_settings SET setting_value = '999' WHERE setting_key = 'email_batas_harian_total'")->execute();
$pdo->prepare("UPDATE app_settings SET setting_value = '999' WHERE setting_key = 'undangan_batas_harian'")->execute();
$id1 = antre_uji($pdo, $emailUji);
/* baris antrean lain ditunda 1 jam supaya hanya baris uji yang terambil, lalu dikembalikan */
$pdo->prepare("UPDATE email_outbox SET coba_lagi_pada = DATE_ADD(NOW(), INTERVAL 1 HOUR) WHERE keperluan = 'undangan_wa' AND status = 'antre' AND id <> ?")->execute([$id1]);
$h1 = email_outbox_proses($pdo, 1);
$pdo->prepare("UPDATE email_outbox SET coba_lagi_pada = NOW() WHERE keperluan = 'undangan_wa' AND status = 'antre'")->execute();
$r1 = $pdo->query("SELECT status, error_terakhir FROM email_outbox WHERE id = $id1")->fetch();
echo '  status=' . $r1['status'] . ' | ket=' . $r1['error_terakhir'] . ' | dilewati=' . ($h1['dilewati'] ?? 0) . ' terkirim=' . $h1['terkirim'] . "\n";
uji('status jadi batal', $r1['status'] === 'batal');
uji('keterangan menyebut sudah diundang WA', str_contains((string) $r1['error_terakhir'], 'sudah diundang lewat WhatsApp'));
uji('tidak ada email keluar', (int) $pdo->query('SELECT COUNT(*) FROM email_log')->fetchColumn() === $logSebelum);
uji('hitungan dilewati = 1', ($h1['dilewati'] ?? 0) === 1);

echo "\n== Uji 2: talent belum ditandai WA, rem menyala, email harus tetap antre (bukan batal) ==\n";
$pdo->prepare('UPDATE talents SET wa_invited_at = NULL WHERE id = ?')->execute([$idT]);
$pdo->prepare("UPDATE app_settings SET setting_value = '0' WHERE setting_key = 'undangan_batas_harian'")->execute();
$id2 = antre_uji($pdo, $emailUji);
$logSebelum2 = (int) $pdo->query('SELECT COUNT(*) FROM email_log')->fetchColumn();
$h2 = email_outbox_proses($pdo, 1);
$r2 = $pdo->query("SELECT status FROM email_outbox WHERE id = $id2")->fetch();
echo '  status=' . $r2['status'] . ' | diproses=' . $h2['diproses'] . "\n";
uji('tetap antre, tidak dibatalkan', $r2['status'] === 'antre');
uji('tidak ada email keluar', (int) $pdo->query('SELECT COUNT(*) FROM email_log')->fetchColumn() === $logSebelum2);

echo "\n== Pemulihan ==\n";
$pdo->prepare('DELETE FROM email_outbox WHERE id IN (?, ?)')->execute([$id1, $id2]);
$pdo->prepare('UPDATE talents SET wa_invited_at = ? WHERE id = ?')->execute([$waAsli, $idT]);
$pdo->prepare("UPDATE app_settings SET setting_value = '250' WHERE setting_key = 'undangan_batas_harian'")->execute();
$pdo->prepare("UPDATE app_settings SET setting_value = ? WHERE setting_key = 'email_batas_harian_total'")->execute([$batasTotalAsli !== '' ? $batasTotalAsli : '285']);
$cekWa = $pdo->query("SELECT wa_invited_at FROM talents WHERE id = $idT")->fetchColumn();
uji('wa_invited_at akun uji dikembalikan', ($cekWa === null && $waAsli === null) || (string) $cekWa === (string) $waAsli, var_export($cekWa, true));
uji('batas undangan kembali 250', (string) $pdo->query("SELECT setting_value FROM app_settings WHERE setting_key = 'undangan_batas_harian'")->fetchColumn() === '250');
uji('batas total kembali', (string) $pdo->query("SELECT setting_value FROM app_settings WHERE setting_key = 'email_batas_harian_total'")->fetchColumn() === ($batasTotalAsli !== '' ? $batasTotalAsli : '285'));
$tertunda = (int) $pdo->query("SELECT COUNT(*) FROM email_outbox WHERE keperluan = 'undangan_wa' AND status = 'antre' AND coba_lagi_pada > NOW()")->fetchColumn();
uji('tidak ada antrean yang masih tertunda', $tertunda === 0, (string) $tertunda);
uji('baris uji terhapus', (int) $pdo->query("SELECT COUNT(*) FROM email_outbox WHERE id IN ($id1, $id2)")->fetchColumn() === 0);

echo "\n== Keadaan antrean sekarang ==\n";
foreach ($pdo->query("SELECT status, COUNT(*) c FROM email_outbox WHERE keperluan = 'undangan_wa' GROUP BY status") as $r) echo '  ' . $r['status'] . ' = ' . $r['c'] . "\n";
$sudahWaDiAntrean = (int) $pdo->query("SELECT COUNT(*) FROM email_outbox o JOIN talents t ON t.email = o.tujuan COLLATE utf8mb4_unicode_ci WHERE o.keperluan = 'undangan_wa' AND o.status = 'antre' AND t.wa_invited_at IS NOT NULL")->fetchColumn();
echo "  di antrean yang sudah ditandai WA (akan dilewati besok): $sudahWaDiAntrean\n";

echo "\nHASIL: $l lulus, $g gagal\n";
