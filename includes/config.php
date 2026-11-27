<?php
/**
 * Core Application & Database Configuration
 * Finance Hub - Branch-wise Expense Management System
 */

declare(strict_types=1);

// Load optional local overrides (not required for default XAMPP setup)
$localConfig = __DIR__ . '/config.local.php';
if (file_exists($localConfig)) {
    require_once $localConfig;
}

// Database credentials (defaults match standard XAMPP MySQL/MariaDB)
if (!defined('DB_HOST')) define('DB_HOST', '127.0.0.1');
if (!defined('DB_PORT')) define('DB_PORT', '3306');
if (!defined('DB_NAME')) define('DB_NAME', 'expense_management');
if (!defined('DB_USER')) define('DB_USER', 'root');
if (!defined('DB_PASS')) define('DB_PASS', '');
if (!defined('DB_CHARSET')) define('DB_CHARSET', 'utf8mb4');

// Application settings
if (!defined('APP_NAME')) define('APP_NAME', 'Finance Hub');
if (!defined('APP_VERSION')) define('APP_VERSION', '2.0.0');
if (!defined('APP_ENV')) define('APP_ENV', 'local'); // Set to 'production' in includes/config.local.php on live servers
if (!defined('UPLOAD_DIR')) define('UPLOAD_DIR', dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR);
if (!defined('MAX_FILE_SIZE')) define('MAX_FILE_SIZE', 5 * 1024 * 1024); // 5MB

// Timezone
date_default_timezone_set('Asia/Kolkata');

// Error logging (never expose raw DB credentials or stack traces to users)
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

require_once __DIR__ . '/crypto.php';
require_once __DIR__ . '/security.php';

// Security headers (strict CSP, nosniff, DENY framing)
fhApplySecurityHeaders(false);

// Secure session configuration
if (session_status() === PHP_SESSION_NONE) {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443);

    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_strict_mode', '1');

    session_name('FINANCEHUB_SID');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => '',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

// Dynamic base path helper (works under /expense-management or /)
function appBasePath(): string {
    static $basePath = null;
    if ($basePath !== null) {
        return $basePath;
    }
    $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    foreach (['/pages/', '/api/'] as $marker) {
        $pos = strpos($scriptName, $marker);
        if ($pos !== false) {
            $basePath = substr($scriptName, 0, $pos);
            return $basePath;
        }
    }
    $dir = rtrim(dirname($scriptName), '/');
    $basePath = ($dir === '.' || $dir === '\\') ? '' : $dir;
    return $basePath;
}

function appUrl(string $path = ''): string {
    $base = appBasePath();
    $clean = '/' . ltrim($path, '/');
    return ($base === '' ? '' : $base) . ($path === '' ? '/' : $clean);
}

// PDO Database Connection
$pdo = null;
$dbConnectionError = false;

try {
    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=%s',
        DB_HOST,
        DB_PORT,
        DB_NAME,
        DB_CHARSET
    );
    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];
    $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
} catch (PDOException $e) {
    $dbConnectionError = true;
    error_log('[FinanceHub DB Error] ' . $e->getMessage());
}
