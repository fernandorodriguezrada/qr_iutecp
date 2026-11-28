<?php

date_default_timezone_set("America/Caracas");

define('APP_ENV', getenv('APP_ENV') ?: 'development');
define('DB_HOST', getenv('DB_HOST') ?: 'db');
define('DB_NAME', getenv('DB_NAME') ?: 'db');
define('DB_USER', getenv('DB_USER') ?: 'db');
define('DB_PASS', getenv('DB_PASS') !== false ? getenv('DB_PASS') : 'db');

$qr_rot_env = (int)(getenv('QR_ROTATION_SECONDS') ?: 15);
define('QR_ROTATION_SECONDS', max(5, min(60, $qr_rot_env)));

define('DB_CHARSET', 'utf8mb4');
define('APP_NAME', 'Sistema QR IUTECP');

$is_https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || ($_SERVER['SERVER_PORT'] ?? '') === '443'
    || (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
$scheme = $is_https ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'] ?? 'localhost';
define('APP_URL', "$scheme://$host");

try {
    $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET;
    $pdo = new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::MYSQL_ATTR_USE_BUFFERED_QUERY => true,
    ]);
    $pdo->exec("SET time_zone = '-04:00'");
} catch (PDOException $e) {
    error_log('[QR-IUTECP] Error de conexión BD: ' . $e->getMessage());
    http_response_code(503);
    if (APP_ENV === 'production') {
        die("Error de conexión con el servidor. Intente nuevamente más tarde.");
    }
    die("Error de conexión a la base de datos: " . $e->getMessage());
}
