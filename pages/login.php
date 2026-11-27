<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/totp.php';
require_once __DIR__ . '/../includes/brand.php';

fhApplySecurityHeaders(true);

if ($pdo && isLoggedIn()) {
    $activeUser = syncAuthenticatedUser($pdo);
    if ($activeUser) {
        redirect($activeUser['role'] === 'admin' ? 'admin-dashboard.php' : 'manager-dashboard.php');
    }
}

$error = '';
$login_type = in_array($_GET['role'] ?? '', ['admin', 'manager'], true) ? $_GET['role'] : 'admin';
$username_val = '';
$branch_key_val = '';
$needs2fa = !empty($_SESSION['pending_2fa_uid']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyRequestCsrf()) {
        $error = 'Invalid security token. Please refresh the page and try again.';
    } elseif (!$pdo) {
        $error = 'Database service unavailable. Please verify system connectivity.';
    } elseif (isset($_POST['cancel_2fa'])) {
        unset($_SESSION['pending_2fa_uid'], $_SESSION['pending_2fa_biz'], $_SESSION['pending_2fa_branch'], $_SESSION['pending_2fa_role']);
        $needs2fa = false;
    } elseif ($needs2fa && isset($_POST['totp_code'])) {
        $uid = (int)$_SESSION['pending_2fa_uid'];
        $codeInput = cleanInput($_POST['totp_code'] ?? '');
        $rate2fa = fhCheckLoginRateLimit($pdo, '2fa:' . $uid);
        if (!$rate2fa['allowed']) {
            fhAudit($pdo, (int)($_SESSION['pending_2fa_biz'] ?? 0) ?: null, $uid, 'login_2fa_rate_limited', 'user', $uid, 'Blocked 2FA verification after repeated failed codes', 'blocked');
            unset($_SESSION['pending_2fa_uid'], $_SESSION['pending_2fa_biz'], $_SESSION['pending_2fa_branch'], $_SESSION['pending_2fa_role']);
            $needs2fa = false;
            $error = 'Too many failed verification attempts. Please wait 15 minutes before signing in again.';
        } else {
            $uStmt = $pdo->prepare('SELECT * FROM users WHERE id = ? AND is_active = 1 LIMIT 1');
            $uStmt->execute([$uid]);
            $user = $uStmt->fetch();

            if (!$user || (int)$user['totp_enabled'] !== 1 || empty($user['totp_secret_enc'])) {
                $error = 'Two-factor challenge expired. Please sign in again.';
                unset($_SESSION['pending_2fa_uid'], $_SESSION['pending_2fa_biz'], $_SESSION['pending_2fa_branch'], $_SESSION['pending_2fa_role']);
                $needs2fa = false;
            } else {
                $secPrefs = !empty($user['security_prefs_json']) ? json_decode((string)$user['security_prefs_json'], true) : [];
                if (!is_array($secPrefs)) {
                    $secPrefs = [];
                }
                $lastSlice = isset($secPrefs['last_totp_slice']) ? (int)$secPrefs['last_totp_slice'] : null;

                $secret = fhDecryptString($user['totp_secret_enc']);
                $matchedSlice = $secret !== null ? fhVerifyTotpWithSlice($secret, $codeInput, 1, $lastSlice) : null;
                $verified = $matchedSlice !== null;

                // Check one-time recovery code fallback if 6-digit TOTP failed
                if (!$verified && !empty($user['recovery_codes_hash'])) {
                    $hashes = json_decode((string)$user['recovery_codes_hash'], true);
                    if (is_array($hashes)) {
                        foreach ($hashes as $idx => $h) {
                            if (password_verify(strtoupper(trim($codeInput)), $h)) {
                                $verified = true;
                                unset($hashes[$idx]);
                                $pdo->prepare('UPDATE users SET recovery_codes_hash = ? WHERE id = ?')
                                    ->execute([json_encode(array_values($hashes)), $uid]);
                                break;
                            }
                        }
                    }
                }

                fhRecordLoginAttempt($pdo, '2fa:' . $uid, $verified);

                if ($verified) {
                    if ($matchedSlice !== null) {
                        $secPrefs['last_totp_slice'] = $matchedSlice;
                        $pdo->prepare('UPDATE users SET security_prefs_json = ? WHERE id = ?')
                            ->execute([json_encode($secPrefs, JSON_UNESCAPED_UNICODE), $uid]);
                    }
                    $verifiedBranch = $_SESSION['pending_2fa_branch'] ?? ($user['branch_id'] !== null ? (int)$user['branch_id'] : null);
                    unset($_SESSION['pending_2fa_uid'], $_SESSION['pending_2fa_biz'], $_SESSION['pending_2fa_branch'], $_SESSION['pending_2fa_role']);
                    session_regenerate_id(true);
                    $_SESSION['user_id']     = (int)$user['id'];
                    $_SESSION['business_id'] = (int)$user['business_id'];
                    $_SESSION['username']    = $user['username'];
                    $_SESSION['full_name']   = $user['full_name'];
                    $_SESSION['role']        = $user['role'];
                    $_SESSION['branch_id']   = $verifiedBranch;
                    $_SESSION['email']       = $user['email'];
                    fhRegisterUserSession($pdo, (int)$user['id'], (int)$user['business_id'], (int)($user['session_timeout_min'] ?? 60));
                    $pdo->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?')->execute([(int)$user['id']]);
                    fhAudit($pdo, (int)$user['business_id'], (int)$user['id'], 'login_2fa', 'user', (int)$user['id'], 'Signed in with two-factor authentication');
                    redirect($user['role'] === 'admin' ? 'admin-dashboard.php' : 'manager-dashboard.php');
                } else {
                    usleep(random_int(150000, 320000));
                    fhAudit($pdo, (int)$user['business_id'], $uid, 'login_2fa_failed', 'user', $uid, 'Invalid or replayed two-factor verification code', 'failure');
                    $error = 'Invalid verification or recovery code. Please try again.';
                }
            }
        }
    } else {
        $login_type     = ($_POST['login_type'] ?? 'admin') === 'manager' ? 'manager' : 'admin';
        $username_val   = cleanInput($_POST['username'] ?? '');
        $password       = (string)($_POST['password'] ?? '');
        $branch_key_val = strtoupper(cleanInput($_POST['branch_key'] ?? ''));

        $rate = fhCheckLoginRateLimit($pdo, $username_val);
        if (!$rate['allowed']) {
            $error = 'Too many failed sign-in attempts. Please wait 15 minutes before trying again.';
            fhAudit($pdo, null, null, 'login_rate_limited', 'auth', null, 'Rate limited identifier: ' . $username_val, 'blocked');
        } elseif ($username_val === '' || $password === '') {
            $error = 'Please enter your username/email and password.';
        } elseif ($login_type === 'manager' && $branch_key_val === '') {
            $error = 'Branch Key is required for branch manager sign-in.';
        } else {
            try {
                if ($login_type === 'manager') {
                    $stmt = $pdo->prepare(
                        "SELECT u.*, br.id AS matched_branch_id, br.name AS branch_name, br.code AS branch_code, br.is_active AS branch_active
                         FROM users u
                         LEFT JOIN branches br ON br.id = u.branch_id
                         WHERE (u.username = ? OR u.email = ?) AND u.role = 'branch_manager'
                         LIMIT 1"
                    );
                    $stmt->execute([$username_val, $username_val]);
                    $user = $stmt->fetch();

                    if (!$user || !password_verify($password, $user['password'])) {
                        fhRecordLoginAttempt($pdo, $username_val, false);
                        fhAudit($pdo, $user ? (int)$user['business_id'] : null, $user ? (int)$user['id'] : null, 'login_failed', 'user', $user ? (int)$user['id'] : null, 'Failed branch manager sign-in attempt', 'failure');
                        $error = 'Invalid credentials. Please check your details and try again.';
                    } elseif ((int)$user['is_active'] !== 1) {
                        fhRecordLoginAttempt($pdo, $username_val, false);
                        $error = 'Your account is inactive. Contact your administrator.';
                    } else {
                        $verifiedBranchId = null;
                        if ($user['branch_id'] !== null) {
                            if (strtoupper((string)$user['branch_code']) !== $branch_key_val) {
                                fhRecordLoginAttempt($pdo, $username_val, false);
                                $error = 'The Branch Key does not match your assigned branch.';
                            } elseif ((int)$user['branch_active'] !== 1) {
                                $error = 'Your assigned branch is currently deactivated.';
                            } else {
                                $verifiedBranchId = (int)$user['branch_id'];
                            }
                        } else {
                            $error = 'No branch assignment found. Ask your administrator to assign your branch or send an invitation link.';
                        }

                        if ($error === '' && $verifiedBranchId !== null) {
                            fhRecordLoginAttempt($pdo, $username_val, true);
                            if (fhPasswordNeedsRehash($user['password'])) {
                                $pdo->prepare('UPDATE users SET password = ? WHERE id = ?')->execute([fhHashPassword($password), (int)$user['id']]);
                            }
                            if ((int)($user['totp_enabled'] ?? 0) === 1 && !empty($user['totp_secret_enc'])) {
                                $_SESSION['pending_2fa_uid'] = (int)$user['id'];
                                $_SESSION['pending_2fa_biz'] = (int)$user['business_id'];
                                $_SESSION['pending_2fa_branch'] = $verifiedBranchId;
                                $_SESSION['pending_2fa_role'] = 'branch_manager';
                                $needs2fa = true;
                            } else {
                                session_regenerate_id(true);
                                $_SESSION['user_id']     = (int)$user['id'];
                                $_SESSION['business_id'] = (int)$user['business_id'];
                                $_SESSION['username']    = $user['username'];
                                $_SESSION['full_name']   = $user['full_name'];
                                $_SESSION['role']        = $user['role'];
                                $_SESSION['branch_id']   = $verifiedBranchId;
                                $_SESSION['email']       = $user['email'];
                                fhRegisterUserSession($pdo, (int)$user['id'], (int)$user['business_id'], (int)($user['session_timeout_min'] ?? 60));
                                $pdo->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?')->execute([(int)$user['id']]);
                                fhAudit($pdo, (int)$user['business_id'], (int)$user['id'], 'login', 'user', (int)$user['id'], 'Branch manager signed in (' . $branch_key_val . ')');
                                redirect('manager-dashboard.php');
                            }
                        }
                    }
                } else {
                    $stmt = $pdo->prepare("SELECT * FROM users WHERE (username = ? OR email = ?) AND role = 'admin' LIMIT 1");
                    $stmt->execute([$username_val, $username_val]);
                    $user = $stmt->fetch();

                    if (!$user || !password_verify($password, $user['password'])) {
                        fhRecordLoginAttempt($pdo, $username_val, false);
                        fhAudit($pdo, $user ? (int)$user['business_id'] : null, $user ? (int)$user['id'] : null, 'login_failed', 'user', $user ? (int)$user['id'] : null, 'Failed administrator sign-in attempt', 'failure');
                        $error = 'Invalid credentials. Please check your details and try again.';
                    } elseif ((int)$user['is_active'] !== 1) {
                        fhRecordLoginAttempt($pdo, $username_val, false);
                        $error = 'This administrator account is currently disabled.';
                    } else {
                        fhRecordLoginAttempt($pdo, $username_val, true);
                        if (fhPasswordNeedsRehash($user['password'])) {
                            $pdo->prepare('UPDATE users SET password = ? WHERE id = ?')->execute([fhHashPassword($password), (int)$user['id']]);
                        }
                        if ((int)($user['totp_enabled'] ?? 0) === 1 && !empty($user['totp_secret_enc'])) {
                            $_SESSION['pending_2fa_uid'] = (int)$user['id'];
                            $_SESSION['pending_2fa_biz'] = (int)$user['business_id'];
                            $_SESSION['pending_2fa_branch'] = null;
                            $_SESSION['pending_2fa_role'] = 'admin';
                            $needs2fa = true;
                        } else {
                            session_regenerate_id(true);
                            $_SESSION['user_id']     = (int)$user['id'];
                            $_SESSION['business_id'] = (int)$user['business_id'];
                            $_SESSION['username']    = $user['username'];
                            $_SESSION['full_name']   = $user['full_name'];
                            $_SESSION['role']        = 'admin';
                            $_SESSION['branch_id']   = null;
                            $_SESSION['email']       = $user['email'];
                            fhRegisterUserSession($pdo, (int)$user['id'], (int)$user['business_id'], (int)($user['session_timeout_min'] ?? 60));
                            $pdo->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?')->execute([(int)$user['id']]);
                            fhAudit($pdo, (int)$user['business_id'], (int)$user['id'], 'login', 'user', (int)$user['id'], 'Administrator signed in');
                            redirect('admin-dashboard.php');
                        }
                    }
                }
            } catch (PDOException $e) {
                error_log('[FinanceHub Login Error] ' . $e->getMessage());
                $error = 'Sign-in could not complete cleanly. Please try again.';
            }
        }
    }
}

$csrfToken = generateCSRFToken();
$fhAssetPrefix = '../';
$fhPageCss = ['assets/css/auth.css'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign In | Finance Hub</title>
    <?php require __DIR__ . '/../includes/theme_head.php'; ?>
</head>
<body>
    <div class="fh-wallpaper-stage" aria-hidden="true"></div>

    <div class="auth-viewport">
        <aside class="auth-visual-panel lg-frosted">
            <div>
                <div class="auth-top-row">
                    <a href="../index.php" aria-label="Finance Hub Home"><?= financeHubLogo(true) ?></a>
                    <?= fhThemeCapsuleSwitch('loginThemeToggle') ?>
                </div>
                <h2 style="font-size:1.75rem;margin-top:2rem;margin-bottom:0.75rem">Branch financial clarity in one connected hub.</h2>
                <p style="color:var(--text-secondary);font-size:0.95rem">
                    Sign in as an organization administrator or verified branch manager to submit expenses, approve budgets, and inspect encrypted receipts.
                </p>
            </div>

            <div class="auth-highlights">
                <div class="auth-highlight-card lg-clear">
                    <span class="auth-highlight-icon"><?= fhIcon('shield', 18) ?></span>
                    <div>
                        <strong style="font-size:0.9rem">Strict Role &amp; Branch Isolation</strong>
                        <p style="font-size:0.8rem;color:var(--text-secondary)">Every organization and branch operates within verified server-enforced boundaries.</p>
                    </div>
                </div>
                <div class="auth-highlight-card lg-clear">
                    <span class="auth-highlight-icon"><?= fhIcon('lock', 18) ?></span>
                    <div>
                        <strong style="font-size:0.9rem">Encrypted Receipt Vault &amp; Optional 2FA</strong>
                        <p style="font-size:0.8rem;color:var(--text-secondary)">Receipts are encrypted at rest and accounts support authenticator two-factor security.</p>
                    </div>
                </div>
            </div>
        </aside>

        <section class="auth-form-card lg-elevated">
            <?php if ($needs2fa): ?>
                <div class="auth-header">
                    <span class="badge badge-accent" style="margin-bottom:8px">Two-Factor Security</span>
                    <h1>Enter Verification Code</h1>
                    <p>Provide the 6-digit code from your authenticator app or an 8-character recovery code.</p>
                </div>

                <?php if ($error !== ''): ?>
                    <div class="alert alert-danger" role="alert"><?= e($error) ?></div>
                <?php endif; ?>

                <form method="POST" action="login.php">
                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                    <div class="form-group">
                        <label class="form-label" for="totpCodeInput">6-Digit Authenticator or Recovery Code</label>
                        <input type="text" id="totpCodeInput" name="totp_code" class="form-control" autocomplete="one-time-code" required autofocus placeholder="123456">
                    </div>
                    <div style="display:flex;gap:10px">
                        <button type="submit" name="cancel_2fa" value="1" class="btn btn-secondary">Back</button>
                        <button type="submit" class="btn btn-primary" style="flex:1">Verify &amp; Enter</button>
                    </div>
                </form>
            <?php else: ?>
                <div class="auth-header">
                    <h1>Welcome back</h1>
                    <p>Select your role and sign in to your Finance Hub workspace.</p>
                </div>

                <?php if (isset($_GET['registered'])): ?>
                    <div class="alert alert-success" role="status">
                        Registration successful. Please sign in to open your workspace.
                    </div>
                <?php endif; ?>

                <?php if ($error !== ''): ?>
                    <div class="alert alert-danger" role="alert"><?= e($error) ?></div>
                <?php endif; ?>

                <div class="segmented-control" style="width:100%;margin-bottom:1.2rem" role="tablist" aria-label="Sign-in role">
                    <button type="button" class="seg-btn <?= $login_type === 'admin' ? 'active' : '' ?>" style="flex:1" data-role="admin" onclick="setLoginRole('admin')">
                        Administrator
                    </button>
                    <button type="button" class="seg-btn <?= $login_type === 'manager' ? 'active' : '' ?>" style="flex:1" data-role="manager" onclick="setLoginRole('manager')">
                        Branch Manager
                    </button>
                </div>

                <form method="POST" action="login.php" id="loginForm">
                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                    <input type="hidden" name="login_type" id="loginTypeInput" value="<?= e($login_type) ?>">

                    <div class="form-group">
                        <label class="form-label" for="usernameInput">Username or Email</label>
                        <input type="text" id="usernameInput" name="username" class="form-control" value="<?= e($username_val) ?>" required autocomplete="username" placeholder="name@company.com">
                    </div>

                    <div class="form-group" id="branchKeyGroup" style="<?= $login_type === 'manager' ? '' : 'display:none' ?>">
                        <label class="form-label" for="branchKeyInput">Branch Key</label>
                        <input type="text" id="branchKeyInput" name="branch_key" class="form-control" value="<?= e($branch_key_val) ?>" <?= $login_type === 'manager' ? 'required' : '' ?> placeholder="e.g. BR-HQZ4" style="text-transform:uppercase;font-weight:700;letter-spacing:0.04em">
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="passwordInput">Password</label>
                        <div class="input-password-wrap">
                            <input type="password" id="passwordInput" name="password" class="form-control" required autocomplete="current-password" placeholder="Enter your password">
                            <button type="button" class="pwd-toggle-btn" onclick="togglePwdVisibility('passwordInput', this)" aria-label="Show password">
                                <?= fhIcon('eye', 17) ?>
                            </button>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary btn-lg" style="width:100%;margin-top:4px">Sign In to Finance Hub</button>
                </form>

                <div class="auth-footer">
                    New organization or invited manager? <a href="register.php">Create an account</a>
                </div>
            <?php endif; ?>
        </section>
    </div>

    <?php require __DIR__ . '/../includes/app_overlays.php'; ?>
    <script src="../assets/js/theme.js?v=21"></script>
    <script src="../assets/js/motion.js?v=21"></script>
    <script src="../assets/js/ui.js?v=21"></script>
    <script>
        function setLoginRole(role) {
            document.getElementById('loginTypeInput').value = role;
            document.querySelectorAll('[data-role]').forEach(btn => btn.classList.toggle('active', btn.dataset.role === role));
            const bkGroup = document.getElementById('branchKeyGroup');
            const bkInput = document.getElementById('branchKeyInput');
            if (role === 'manager') {
                bkGroup.style.display = 'block';
                bkInput.required = true;
            } else {
                bkGroup.style.display = 'none';
                bkInput.required = false;
            }
        }
        function togglePwdVisibility(inputId, btn) {
            const inp = document.getElementById(inputId);
            if (!inp) return;
            const show = inp.type === 'password';
            inp.type = show ? 'text' : 'password';
            btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
        }
    </script>
</body>
</html>
