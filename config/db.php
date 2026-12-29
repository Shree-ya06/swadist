<?php
/**
 * Swadista - Database Configuration & Production Error/Session Hardening
 */
ini_set('display_errors', '0');
ini_set('log_errors', '1');
ini_set('error_log', __DIR__ . '/../logs/php_errors.log');

define('DB_HOST', getenv('SW_DB_HOST') ?: 'localhost');
define('DB_USER', getenv('SW_DB_USER') ?: 'root');
define('DB_PASS', getenv('SW_DB_PASS') ?: '');
define('DB_NAME', getenv('SW_DB_NAME') ?: 'caterflow');

$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);

if ($conn->connect_error) {
    die('Database connection failed: ' . $conn->connect_error .
        '<br>Make sure XAMPP MySQL is running and you have imported database/caterflow.sql');
}

$conn->set_charset('utf8mb4');

/**
 * Seed a default admin account on first run, since the password hash
 * cannot be generated inside plain SQL.
 * Default login: admin@caterflow.com / Admin@123
 */
/**
 * Secure admin setup
 */
$adminEmail = getenv('SW_ADMIN_EMAIL');
$adminPassword = getenv('SW_ADMIN_PASSWORD');

if ($adminEmail && $adminPassword) {
    $check = $conn->query("SELECT id FROM admins LIMIT 1");

    if ($check && $check->num_rows === 0) {
        $hash = password_hash($adminPassword, PASSWORD_DEFAULT);
        $stmt = $conn->prepare(
            "INSERT INTO admins (full_name, email, password) VALUES (?, ?, ?)"
        );
        $name = 'System Admin';
        $stmt->bind_param('sss', $name, $adminEmail, $hash);
        $stmt->execute();
        $stmt->close();
    }
}

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
    ]);
    session_start();
}
/* 60-minute idle session expiration */
if (isset($_SESSION['last_activity']) && (time() - (int)$_SESSION['last_activity']) > 3600) {
    $wasAdmin = isset($_SESSION['admin_id']);
    session_unset();
    session_destroy();
    session_start();
    if ($wasAdmin) $_SESSION['flash']['error'] = 'Admin session expired due to inactivity. Please log in again.';
}
$_SESSION['last_activity'] = time();
date_default_timezone_set('Asia/Kolkata');
