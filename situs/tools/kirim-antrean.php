<?php
/**
 * Pemroses antrean email.
 * Dipanggil cron job tiap menit, atau dibuka manual dari admin panel.
 * Butuh kunci rahasia supaya tidak bisa dipicu sembarang orang.
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/mailer.php';

$pdo = temancerita_db();
$kunci = app_setting($pdo, 'cron_key', '');
if ($kunci === '') {
    $kunci = bin2hex(random_bytes(16));
    app_setting_save($pdo, 'cron_key', $kunci);
}

$dariCli = (PHP_SAPI === 'cli');
$diberi = $_GET['key'] ?? ($argv[1] ?? '');

if (!$dariCli && !hash_equals($kunci, (string) $diberi)) {
    http_response_code(403);
    exit("Kunci tidak cocok.\n");
}

if (!$dariCli) { header('Content-Type: text/plain'); }

set_time_limit(300);
$r = email_outbox_proses($pdo, 8);
$sisa = email_outbox_ringkasan($pdo);

echo date('Y-m-d H:i:s') . " | diproses " . $r['diproses']
   . ", terkirim " . $r['terkirim']
   . ", ditunda " . $r['gagal']
   . ", menyerah " . $r['menyerah']
   . " | sisa antrean " . $sisa['antre'] . "\n";
