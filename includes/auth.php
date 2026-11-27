<?php
/**
 * Authentication, Authorization & CSRF Helpers
 * Finance Hub
 */

declare(strict_types=1);

function isLoggedIn(): bool {
    return !empty($_SESSION['user_id']) && !empty($_SESSION['business_id']) && !empty($_SESSION['role']);
}

function isAdmin(): bool {
    return isLoggedIn() && $_SESSION['role'] === 'admin';
}

function isBranchManager(): bool {
    return isLoggedIn() && $_SESSION['role'] === 'branch_manager';
}

function redirect(string $url): never {
    header('Location: ' . $url);
    exit;
}

function generateCSRFToken(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function validateCSRFToken(?string $token): bool {
    if (empty($_SESSION['csrf_token']) || empty($token)) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

function verifyRequestCsrf(): bool {
    $token = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
    if ($token === null && str_contains($_SERVER['CONTENT_TYPE'] ?? '', 'application/json')) {
        $decoded = json_decode((string)file_get_contents('php://input'), true);
        if (is_array($decoded) && isset($decoded['csrf_token'])) {
            $token = $decoded['csrf_token'];
        }
    }
    return validateCSRFToken(is_string($token) ? $token : null);
}

/**
 * Re-validates the active user against MySQL on every protected request
 * so deactivated users or deactivated businesses cannot keep using an old session.
 */
function syncAuthenticatedUser(PDO $pdo): ?array {
    if (!isLoggedIn()) {
        return null;
    }

    $stmt = $pdo->prepare(
        'SELECT u.id, u.business_id, u.username, u.email, u.full_name, u.role, u.branch_id, u.phone,
                u.preferences_json, u.totp_enabled, u.session_timeout_min, u.security_prefs_json, u.is_active,
                b.name AS business_name, b.location AS business_location, b.business_type, b.phone AS business_phone,
                b.email AS business_email, b.currency_symbol, b.overspend_policy, b.copy_deterrence, b.watermark_enabled,
                br.name AS branch_name, br.code AS branch_code, br.is_active AS branch_active
         FROM users u
         INNER JOIN businesses b ON b.id = u.business_id
         LEFT JOIN branches br ON br.id = u.branch_id
         WHERE u.id = ? AND u.business_id = ? LIMIT 1'
    );
    $stmt->execute([(int)$_SESSION['user_id'], (int)$_SESSION['business_id']]);
    $user = $stmt->fetch();

    if (!$user || (int)$user['is_active'] !== 1) {
        $_SESSION = [];
        return null;
    }

    $idleMin = (int)($user['session_timeout_min'] ?? 60);
    if (!fhValidateSessionLifecycle($pdo, (int)$user['id'], $idleMin)) {
        $_SESSION = [];
        return null;
    }

    $_SESSION['full_name'] = $user['full_name'];
    $_SESSION['email'] = $user['email'];
    $_SESSION['username'] = $user['username'];
    $_SESSION['role'] = $user['role'];
    $_SESSION['branch_id'] = $user['branch_id'] !== null ? (int)$user['branch_id'] : null;
    $_SESSION['business_name'] = $user['business_name'];
    $_SESSION['currency_symbol'] = $user['currency_symbol'] ?: '₹';

    return $user;
}

function requirePageAuth(PDO $pdo, ?string $requiredRole = null): array {
    fhApplySecurityHeaders(true);
    $user = syncAuthenticatedUser($pdo);
    if (!$user) {
        redirect(appUrl('pages/login.php'));
    }
    if ($requiredRole !== null && $user['role'] !== $requiredRole) {
        $target = $user['role'] === 'admin' ? 'pages/admin-dashboard.php' : 'pages/manager-dashboard.php';
        redirect(appUrl($target));
    }
    return $user;
}

function jsonResponse(array $payload, int $statusCode = 200): never {
    fhApplySecurityHeaders(true);
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

function requireApiAuth(?PDO $pdo, ?string $requiredRole = null): array {
    fhApplySecurityHeaders(true);
    if (!$pdo) {
        jsonResponse(['success' => false, 'message' => 'Database connection unavailable. Please check MySQL configuration.'], 500);
    }

    $user = syncAuthenticatedUser($pdo);
    if (!$user) {
        jsonResponse(['success' => false, 'message' => 'Authentication required. Please sign in again.'], 401);
    }

    if ($requiredRole !== null && $user['role'] !== $requiredRole) {
        jsonResponse(['success' => false, 'message' => 'Forbidden: insufficient permissions.'], 403);
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'GET' && !verifyRequestCsrf()) {
        jsonResponse(['success' => false, 'message' => 'Invalid or expired security token. Please refresh the page.'], 403);
    }

    return $user;
}
