<?php
/** Uji includes/asal.php di SQLite memori. Jalankan: php tests/uji-asal-order.php */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../includes/asal.php';
$ok = 0; $gagal = [];
function cek(string $n, $a, $b): void { global $ok, $gagal; if ($a === $b) { $ok++; } else { $gagal[] = $n . ': ' . var_export($a, true) . ' != ' . var_export($b, true); } }
function datang(array $get, string $ref = '', string $ua = 'Mozilla/5.0 (iPhone)'): string { $_GET = $get; $_SERVER['HTTP_HOST'] = 'temanceritaa.com'; $_SERVER['HTTP_REFERER'] = $ref; $_SERVER['HTTP_USER_AGENT'] = $ua; return asal_kanal_sekarang(); }
cek('google', datang([], 'https://www.google.com/'), 'google');
cek('login google bukan kanal', datang([], 'https://accounts.google.com/o/oauth2'), '');
cek('midtrans bukan kanal', datang([], 'https://app.midtrans.com/x'), '');
cek('chatgpt', datang(['utm_source' => 'chatgpt.com'], 'https://chatgpt.com/'), 'chatgptcom');
cek('ig bio', datang(['src' => 'ig']), 'instagram');
cek('tt bio', datang(['src' => 'tt']), 'tiktok');
cek('aplikasi ig', datang([], '', 'Mozilla/5.0 Instagram 300'), 'instagram');
cek('internal', datang([], 'https://temanceritaa.com/artikel.php'), '');
cek('langsung', datang([]), '');
cek('src antarhalaman', datang(['src' => 'artikel']), '');
cek('iklan', datang(['src' => 'ads_sc_01'], 'https://l.instagram.com/'), 'ads_sc_01');
cek('susun', asal_susun('Goo<gle', '/jasa-sleep-call.php', '20261226'), 'google|/jasa-sleep-call.php|20261226');
cek('talent disamakan', asal_susun('google', '/talent/12-budi', '20261226'), 'google|/talent/*|20261226');
cek('urai', asal_urai('google|/jasa-sleep-call.php|20261226')['kanal'] ?? null, 'google');
cek('urai talent', asal_urai('google|/talent/*|20261226')['halaman'] ?? null, '/talent/*');
foreach (['', 'x', "google|/a|20261226\n", "a' OR 1=1|/|20261226", 'google|<script>|20261226', 'internal|/|20261226'] as $i => $j) { cek('cookie rusak ' . $i, asal_urai($j), null); }
$p = new PDO('sqlite::memory:'); $p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$p->exec('CREATE TABLE orders (id INTEGER PRIMARY KEY, customer_id INT, status TEXT, total_price INT, created_at TEXT)');
foreach ([[1, 'completed', 50000], [1, 'pending', 20000], [2, 'expired', 30000], [3, 'completed', 25000], [4, 'completed', 10000]] as $i => $o) { $p->prepare('INSERT INTO orders VALUES (?,?,?,?,?)')->execute([$i + 1, $o[0], $o[1], $o[2], $i === 4 ? '2026-01-01 10:00:00' : '2026-12-26 10:00:00']); }
$_COOKIE = [ASAL_COOKIE => 'google|/jasa-sleep-call.php|20261226'];
foreach ([1, 2, 3] as $id) { cek("simpan $id", asal_simpan($p, $id), true); }
cek('tidak ditimpa', asal_simpan($p, 1, 'aplikasi'), false);
$_COOKIE = []; cek('tanpa cookie', asal_simpan($p, 4), true);
cek('isi langsung', $p->query('SELECT asal FROM orders WHERE id=4')->fetchColumn(), 'langsung');
cek('id nol', asal_simpan($p, 0), false);
$r = asal_rekap($p, '2026-12-01');
cek('rekap google', $r[0], ['asal' => 'google', 'dibuat' => 3, 'dibayar' => 2, 'baru' => 1, 'nilai' => 70000]);
cek('rekap langsung', $r[1], ['asal' => 'langsung', 'dibuat' => 1, 'dibayar' => 1, 'baru' => 1, 'nilai' => 25000]);
cek('halaman', asal_rekap($p, '2026-12-01', 'asal_halaman')[0]['asal'], '/jasa-sleep-call.php');
cek('label', asal_label('chatgptcom') . asal_label(null), 'ChatGPTSebelum dicatat');
echo $gagal ? implode("\n", $gagal) . "\nGAGAL " . count($gagal) . "\n" : "uji-asal-order: $ok lulus\n"; exit($gagal ? 1 : 0);
