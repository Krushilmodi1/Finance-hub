<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

if ($pdo && isLoggedIn()) {
    fhRevokeSession($pdo, session_id());
    fhAudit($pdo, (int)$_SESSION['business_id'], (int)$_SESSION['user_id'], 'logout', 'user', (int)$_SESSION['user_id'], 'User signed out');
}

$_SESSION = [];

if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params['path'],
        $params['domain'],
        $params['secure'],
        $params['httponly']
    );
}
session_destroy();

fhApplySecurityHeaders(true);
redirect('../index.php');
