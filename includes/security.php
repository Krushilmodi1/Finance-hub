<?php
/**
 * Application Security Hardening, Rate Limiting, Session Lifecycle & Audit Trail
 * Finance Hub
 */

declare(strict_types=1);

function fhApplySecurityHeaders(bool $noStore = false): void {
    if (headers_sent()) {
        return;
    }
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443);

    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: geolocation=(), microphone=(), camera=()');
    if ($isHttps) {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
    header(
        "Content-Security-Policy: default-src 'self'; "
        . "script-src 'self' 'unsafe-inline'; "
        . "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; "
        . "font-src 'self' https://fonts.gstatic.com data:; "
        . "img-src 'self' data: blob:; "
        . "object-src 'self'; "
        . "frame-ancestors 'none'; "
        . "base-uri 'self'; "
        . "form-action 'self'"
        . ($isHttps ? '; upgrade-insecure-requests' : '')
    );
    if ($noStore) {
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0, private');
        header('Pragma: no-cache');
        header('Expires: 0');
    }
}

function fhClientIp(): string {
    return substr((string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 45);
}

function fhCheckLoginRateLimit(PDO $pdo, string $identifier): array {
    $ip = fhClientIp();
    $idNorm = strtolower(substr(trim($identifier), 0, 120));
    try {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM login_attempts
             WHERE success = 0
               AND attempted_at >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)
               AND (ip_address = ? OR (identifier <> "" AND identifier = ?))'
        );
        $stmt->execute([$ip, $idNorm]);
        $fails = (int)$stmt->fetchColumn();
        if ($fails >= 5) {
            return ['allowed' => false, 'attempts' => $fails, 'wait_minutes' => 15];
        }
    } catch (Throwable $e) {
        // Never crash if table not yet migrated
    }
    return ['allowed' => true, 'attempts' => 0, 'wait_minutes' => 0];
}

function fhRecordLoginAttempt(PDO $pdo, string $identifier, bool $success): void {
    $ip = fhClientIp();
    $idNorm = strtolower(substr(trim($identifier), 0, 120));
    try {
        $stmt = $pdo->prepare(
            'INSERT INTO login_attempts (ip_address, identifier, attempted_at, success) VALUES (?, ?, NOW(), ?)'
        );
        $stmt->execute([$ip, $idNorm, $success ? 1 : 0]);
        if ($success) {
            $pdo->prepare('DELETE FROM login_attempts WHERE identifier = ? AND ip_address = ? AND success = 0')->execute([$idNorm, $ip]);
        }
    } catch (Throwable $e) {
    }
}

function fhRegisterUserSession(PDO $pdo, int $userId, int $businessId, int $timeoutMin = 60): void {
    $sid = session_id();
    if ($sid === '') {
        return;
    }
    $timeoutMin = max(15, min(720, $timeoutMin));
    $ip = fhClientIp();
    $ua = substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
    try {
        $stmt = $pdo->prepare(
            'INSERT INTO user_sessions (session_id, user_id, business_id, ip_address, user_agent, created_at, last_activity_at, expires_at, revoked_at)
             VALUES (?, ?, ?, ?, ?, NOW(), NOW(), DATE_ADD(NOW(), INTERVAL 12 HOUR), NULL)
             ON DUPLICATE KEY UPDATE last_activity_at = NOW(), expires_at = DATE_ADD(NOW(), INTERVAL 12 HOUR), revoked_at = NULL'
        );
        $stmt->execute([$sid, $userId, $businessId, $ip, $ua]);
        $_SESSION['idle_limit_sec'] = $timeoutMin * 60;
        $_SESSION['last_activity_ts'] = time();
    } catch (Throwable $e) {
    }
}

function fhValidateSessionLifecycle(PDO $pdo, int $userId, int $idleLimitMin = 60): bool {
    $sid = session_id();
    if ($sid === '') {
        return false;
    }
    $idleSec = max(900, $idleLimitMin * 60);
    if (isset($_SESSION['last_activity_ts']) && (time() - (int)$_SESSION['last_activity_ts']) > $idleSec) {
        return false;
    }
    $_SESSION['last_activity_ts'] = time();

    try {
        $stmt = $pdo->prepare(
            'SELECT revoked_at, expires_at, last_activity_at FROM user_sessions WHERE session_id = ? AND user_id = ? LIMIT 1'
        );
        $stmt->execute([$sid, $userId]);
        $row = $stmt->fetch();
        if ($row) {
            if ($row['revoked_at'] !== null || strtotime((string)$row['expires_at']) < time()) {
                return false;
            }
            $pdo->prepare('UPDATE user_sessions SET last_activity_at = NOW() WHERE session_id = ?')->execute([$sid]);
        } else {
            fhRegisterUserSession($pdo, $userId, (int)($_SESSION['business_id'] ?? 0), $idleLimitMin);
        }
    } catch (Throwable $e) {
    }
    return true;
}

function fhRevokeSession(PDO $pdo, string $sid): void {
    try {
        $pdo->prepare('UPDATE user_sessions SET revoked_at = NOW() WHERE session_id = ?')->execute([$sid]);
    } catch (Throwable $e) {
    }
}

function fhRevokeOtherSessions(PDO $pdo, int $userId, string $keepSid): void {
    try {
        $pdo->prepare('UPDATE user_sessions SET revoked_at = NOW() WHERE user_id = ? AND session_id <> ? AND revoked_at IS NULL')->execute([$userId, $keepSid]);
    } catch (Throwable $e) {
    }
}

function fhRevokeAllUserSessions(PDO $pdo, int $userId): void {
    try {
        $pdo->prepare('UPDATE user_sessions SET revoked_at = NOW() WHERE user_id = ? AND revoked_at IS NULL')->execute([$userId]);
    } catch (Throwable $e) {
    }
}

function fhAudit(
    PDO $pdo,
    ?int $businessId,
    ?int $userId,
    string $action,
    ?string $entityType = null,
    ?int $entityId = null,
    ?string $details = null,
    string $outcome = 'success',
    array $meta = []
): void {
    try {
        $metaJson = !empty($meta) ? json_encode($meta, JSON_UNESCAPED_UNICODE) : null;
        $stmt = $pdo->prepare(
            'INSERT INTO activity_log (business_id, user_id, action, entity_type, entity_id, details, ip_address, outcome, metadata_json)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $businessId,
            $userId,
            substr($action, 0, 100),
            $entityType,
            $entityId,
            $details,
            fhClientIp(),
            substr($outcome, 0, 20),
            $metaJson,
        ]);
    } catch (Throwable $e) {
        // Fallback if v2 columns not present yet
        if ($userId !== null) {
            try {
                $stmt = $pdo->prepare(
                    'INSERT INTO activity_log (business_id, user_id, action, entity_type, entity_id, details, ip_address)
                     VALUES (?, ?, ?, ?, ?, ?, ?)'
                );
                $stmt->execute([$businessId, $userId, $action, $entityType, $entityId, $details, fhClientIp()]);
            } catch (Throwable $ignored) {
            }
        }
    }
}

/**
 * Neutralizes spreadsheet formula injection in CSV exports (`=`, `+`, `-`, `@`, `\t`, `\r`).
 */
function fhCsvSafeCell(mixed $val): string {
    $str = (string)($val ?? '');
    if ($str !== '' && preg_match('/^[=+\-@\t\r]/', $str)) {
        return "'" . $str;
    }
    return $str;
}
