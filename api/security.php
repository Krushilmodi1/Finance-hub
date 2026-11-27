<?php
/**
 * Account Security, Privacy Policies, Session Management & RFC 6238 TOTP 2FA API
 * Finance Hub
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/totp.php';

$user = requireApiAuth($pdo);
$userId = (int)$user['id'];
$businessId = (int)$user['business_id'];
$currentSid = session_id();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $sessStmt = $pdo->prepare(
        'SELECT session_id, ip_address, user_agent, created_at, last_activity_at, expires_at, revoked_at
         FROM user_sessions
         WHERE user_id = ? AND revoked_at IS NULL AND expires_at > NOW()
         ORDER BY last_activity_at DESC LIMIT 15'
    );
    $sessStmt->execute([$userId]);
    $sessions = array_map(static function ($s) use ($currentSid) {
        return [
            'id_prefix'        => substr((string)$s['session_id'], 0, 8) . '…',
            'is_current'       => hash_equals($currentSid, (string)$s['session_id']),
            'ip_address'       => $s['ip_address'],
            'user_agent'       => substr((string)($s['user_agent'] ?? 'Browser'), 0, 80),
            'created_at'       => $s['created_at'],
            'last_activity_at' => $s['last_activity_at'],
        ];
    }, $sessStmt->fetchAll());

    $logStmt = $pdo->prepare(
        "SELECT id, action, details, ip_address, outcome, created_at
         FROM activity_log
         WHERE business_id = ? AND (user_id = ? OR ? = 'admin')
           AND action IN ('login', 'login_failed', 'login_2fa', 'login_2fa_failed', 'logout', 'enable_2fa', 'disable_2fa', 'revoke_sessions', 'update_security', 'update_profile')
         ORDER BY created_at DESC LIMIT 20"
    );
    $logStmt->execute([$businessId, $userId, $user['role']]);

    $secPrefs = !empty($user['security_prefs_json']) ? json_decode((string)$user['security_prefs_json'], true) : [];
    $autoPrivacyMin = is_array($secPrefs) && isset($secPrefs['auto_privacy_min']) ? (int)$secPrefs['auto_privacy_min'] : 0;

    jsonResponse([
        'success'            => true,
        'totp_enabled'       => (int)($user['totp_enabled'] ?? 0) === 1,
        'session_timeout_min'=> (int)($user['session_timeout_min'] ?? 60),
        'auto_privacy_min'   => $autoPrivacyMin,
        'overspend_policy'   => $user['overspend_policy'] ?? 'allow_override',
        'copy_deterrence'    => (int)($user['copy_deterrence'] ?? 0) === 1,
        'watermark_enabled'  => (int)($user['watermark_enabled'] ?? 0) === 1,
        'sessions'           => $sessions,
        'recent_security'    => $logStmt->fetchAll(),
    ]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $input = json_decode((string)file_get_contents('php://input'), true);
    if (!is_array($input)) {
        $input = $_POST;
    }
    $action = cleanInput($input['action'] ?? '');

    switch ($action) {
        case 'begin_totp_setup': {
            $secret = fhGenerateBase32Secret(20);
            $_SESSION['pending_totp_secret'] = $secret;
            $uri = fhBuildOtpAuthUri((string)$user['email'], $secret, 'Finance Hub');
            jsonResponse([
                'success'     => true,
                'secret'      => $secret,
                'otpauth_uri' => $uri,
            ]);
        }

        case 'confirm_totp_enable': {
            $rate2fa = fhCheckLoginRateLimit($pdo, 'sec2fa:' . $userId);
            if (!$rate2fa['allowed']) {
                jsonResponse(['success' => false, 'message' => 'Too many 2FA verification attempts. Wait 15 minutes before retrying.'], 429);
            }
            $secret = (string)($_SESSION['pending_totp_secret'] ?? '');
            $code = cleanInput($input['code'] ?? '');
            if ($secret === '') {
                jsonResponse(['success' => false, 'message' => 'Setup session expired. Generate a new 2FA key first.'], 400);
            }
            $matchedSlice = fhVerifyTotpWithSlice($secret, $code);
            fhRecordLoginAttempt($pdo, 'sec2fa:' . $userId, $matchedSlice !== null);
            if ($matchedSlice === null) {
                jsonResponse(['success' => false, 'message' => 'Verification code did not match. Ensure your device clock is synchronized.'], 422);
            }
            $encSecret = fhEncryptString($secret);
            if ($encSecret === null) {
                jsonResponse(['success' => false, 'message' => 'Encryption service unavailable to store 2FA secret.'], 500);
            }
            $recovery = fhGenerateRecoveryCodes(8);
            $secPrefs = !empty($user['security_prefs_json']) ? json_decode((string)$user['security_prefs_json'], true) : [];
            if (!is_array($secPrefs)) {
                $secPrefs = [];
            }
            $secPrefs['last_totp_slice'] = $matchedSlice;
            $pdo->prepare('UPDATE users SET totp_secret_enc = ?, totp_enabled = 1, recovery_codes_hash = ?, security_prefs_json = ? WHERE id = ? AND business_id = ?')
                ->execute([$encSecret, json_encode($recovery['hashes']), json_encode($secPrefs, JSON_UNESCAPED_UNICODE), $userId, $businessId]);
            unset($_SESSION['pending_totp_secret']);

            fhRevokeSession($pdo, $currentSid);
            session_regenerate_id(true);
            fhRegisterUserSession($pdo, $userId, $businessId, (int)($user['session_timeout_min'] ?? 60));

            fhAudit($pdo, $businessId, $userId, 'enable_2fa', 'user', $userId, 'Enabled TOTP two-factor authentication');
            jsonResponse([
                'success'        => true,
                'message'        => 'Two-factor authentication is now enabled. Store these recovery codes safely — they are shown only once.',
                'recovery_codes' => $recovery['plain'],
            ]);
        }

        case 'disable_totp': {
            $rateDis = fhCheckLoginRateLimit($pdo, 'sec2fa:' . $userId);
            if (!$rateDis['allowed']) {
                jsonResponse(['success' => false, 'message' => 'Too many failed password attempts. Wait 15 minutes before retrying.'], 429);
            }
            $curPass = (string)($input['current_password'] ?? '');
            $uRowStmt = $pdo->prepare('SELECT password FROM users WHERE id = ? LIMIT 1');
            $uRowStmt->execute([$userId]);
            $uRow = $uRowStmt->fetch();
            $okPwd = $uRow && password_verify($curPass, (string)$uRow['password']);
            fhRecordLoginAttempt($pdo, 'sec2fa:' . $userId, $okPwd);
            if (!$okPwd) {
                fhAudit($pdo, $businessId, $userId, 'disable_2fa', 'user', $userId, 'Failed password check while disabling 2FA', 'failure');
                jsonResponse(['success' => false, 'message' => 'Current password verification failed.'], 403);
            }
            $pdo->prepare('UPDATE users SET totp_secret_enc = NULL, totp_enabled = 0, recovery_codes_hash = NULL WHERE id = ? AND business_id = ?')
                ->execute([$userId, $businessId]);
            fhRevokeSession($pdo, $currentSid);
            session_regenerate_id(true);
            fhRegisterUserSession($pdo, $userId, $businessId, (int)($user['session_timeout_min'] ?? 60));
            fhAudit($pdo, $businessId, $userId, 'disable_2fa', 'user', $userId, 'Disabled TOTP two-factor authentication');
            jsonResponse(['success' => true, 'message' => 'Two-factor authentication disabled.']);
        }

        case 'revoke_other_sessions': {
            fhRevokeOtherSessions($pdo, $userId, $currentSid);
            fhAudit($pdo, $businessId, $userId, 'revoke_sessions', 'user', $userId, 'Signed out all other active sessions');
            jsonResponse(['success' => true, 'message' => 'All other sessions have been revoked.']);
        }

        case 'update_security_settings': {
            $timeout = max(15, min(720, (int)($input['session_timeout_min'] ?? ($user['session_timeout_min'] ?? 60))));
            $autoPrivacyMin = in_array((int)($input['auto_privacy_min'] ?? 0), [0, 2, 5, 10, 15], true)
                ? (int)($input['auto_privacy_min'] ?? 0)
                : 0;
            $secPrefs = !empty($user['security_prefs_json']) ? json_decode((string)$user['security_prefs_json'], true) : [];
            if (!is_array($secPrefs)) {
                $secPrefs = [];
            }
            $secPrefs['auto_privacy_min'] = $autoPrivacyMin;

            $pdo->prepare('UPDATE users SET session_timeout_min = ?, security_prefs_json = ? WHERE id = ? AND business_id = ?')
                ->execute([$timeout, json_encode($secPrefs, JSON_UNESCAPED_UNICODE), $userId, $businessId]);
            $_SESSION['idle_limit_sec'] = $timeout * 60;

            if ($user['role'] === 'admin') {
                $policy = ($input['overspend_policy'] ?? 'allow_override') === 'strict' ? 'strict' : 'allow_override';
                $copyDet = !empty($input['copy_deterrence']) ? 1 : 0;
                $watermark = !empty($input['watermark_enabled']) ? 1 : 0;
                $pdo->prepare('UPDATE businesses SET overspend_policy = ?, copy_deterrence = ?, watermark_enabled = ? WHERE id = ?')
                    ->execute([$policy, $copyDet, $watermark, $businessId]);
            }

            fhAudit($pdo, $businessId, $userId, 'update_security', 'user', $userId, 'Updated security & privacy policies');
            jsonResponse(['success' => true, 'message' => 'Security settings saved cleanly.']);
        }

        default:
            jsonResponse(['success' => false, 'message' => 'Unknown security action.'], 400);
    }
}

jsonResponse(['success' => false, 'message' => 'Method not allowed.'], 405);
