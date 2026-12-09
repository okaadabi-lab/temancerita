<?php
/**
 * Test bootstrap - TIDAK dipakai di production.
 * Mendefinisikan konfigurasi memakai SQLite in-memory supaya bisa
 * dites tanpa perlu server MySQL sungguhan. Struktur query di
 * includes/auth.php ditulis portable (standard SQL + PDO placeholders)
 * sehingga hasil tes ini representatif untuk perilaku di MySQL/Hostinger.
 */

error_reporting(E_ALL);
ini_set('display_errors', '1');
date_default_timezone_set('Asia/Jakarta');

define('DB_DRIVER', 'sqlite');
define('DB_SQLITE_PATH', getenv('TEMANCERITA_TEST_DB') ?: ':memory:');

define('ADMIN_USERNAME', 'admin');
// password hash untuk "supersecret123" (dipakai di tes saja)
define('ADMIN_PASSWORD_HASH', password_hash('supersecret123', PASSWORD_BCRYPT));

define('ADMIN_WHATSAPP', '6282260105311');
define('APP_NAME', 'TemanCerita (test)');
define('APP_URL', 'http://localhost:8000');
define('UPLOAD_DIR', __DIR__ . '/tmp_uploads');
define('UPLOAD_URL', 'assets/uploads');
define('MAX_UPLOAD_BYTES', 2 * 1024 * 1024);

if (!is_dir(UPLOAD_DIR)) {
    mkdir(UPLOAD_DIR, 0777, true);
}

// Unit test murni memanipulasi array $_SESSION secara langsung (tanpa cookie
// sungguhan), supaya tidak bergantung pada session save path yang mungkin
// tidak tersedia di lingkungan test. Alur HTTP asli tetap diuji terpisah
// lewat tests/integration (request sungguhan + cookie sungguhan).
if (!isset($_SESSION) || !is_array($_SESSION)) {
    $_SESSION = [];
}

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

function tc_reset_test_db(): PDO
{
    $pdo = temancerita_db();
    $schema = file_get_contents(__DIR__ . '/../sql/schema.sqlite.sql');
    $pdo->exec($schema);
    // bersihkan isi tabel (in case a file-based sqlite db is reused across runs)
    $pdo->exec('DELETE FROM login_attempts');
    $pdo->exec('DELETE FROM talents');
    $pdo->exec('DELETE FROM customers');
    return $pdo;
}
