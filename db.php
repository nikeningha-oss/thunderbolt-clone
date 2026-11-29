
<?php
// ============================================================
// LOAD COMPOSER AND ENVIRONMENT VARIABLES
// ============================================================
require_once __DIR__ . '/vendor/autoload.php';

use Dotenv\Dotenv;

$dotenv = Dotenv::createImmutable(__DIR__);
$dotenv->safeLoad();

// ============================================================
// DATABASE CONFIGURATION
// ============================================================
$db_host = $_ENV['DB_HOST'] ?? 'localhost';
$db_user = $_ENV['DB_USER'] ?? 'root';
$db_pass = $_ENV['DB_PASS'] ?? 'root';
$db_name = $_ENV['DB_NAME'] ?? 'thunderbolt_db';

$conn = new mysqli($db_host, $db_user, $db_pass, $db_name);

if ($conn->connect_error) {
    die("Database Connection Failed.");
}

$conn->set_charset("utf8mb4");

// ============================================================
// EMAIL CONFIGURATION
// ============================================================
define('MAIL_HOST', $_ENV['MAIL_HOST'] ?? 'smtp.gmail.com');
define('MAIL_PORT', (int)($_ENV['MAIL_PORT'] ?? 587));
define('MAIL_USERNAME', $_ENV['MAIL_USERNAME'] ?? '');
define('MAIL_PASSWORD', $_ENV['MAIL_PASSWORD'] ?? '');
define('MAIL_ENCRYPTION', $_ENV['MAIL_ENCRYPTION'] ?? 'tls');

// ============================================================
// ADMIN LOGIN CREDENTIALS
// ============================================================
define('ADMIN_EMAIL', $_ENV['ADMIN_EMAIL'] ?? '');
define('ADMIN_PASSWORD', $_ENV['ADMIN_PASSWORD'] ?? '');
?>
