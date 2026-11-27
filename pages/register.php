<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/brand.php';

fhApplySecurityHeaders(true);

if ($pdo && isLoggedIn()) {
    $activeUser = syncAuthenticatedUser($pdo);
    if ($activeUser) {
        redirect($activeUser['role'] === 'admin' ? 'admin-dashboard.php' : 'manager-dashboard.php');
    }
}

$errors = [];
$inviteCode = cleanInput($_GET['invite'] ?? ($_POST['invite_token'] ?? ''));
$role = cleanInput($_GET['role'] ?? ($_POST['role'] ?? ($inviteCode !== '' ? 'branch_manager' : 'admin')));
if (!in_array($role, ['admin', 'branch_manager'], true)) {
    $role = 'admin';
}

$full_name = '';
$username  = '';
$email     = '';
$biz_name  = '';
$biz_location = '';
$biz_type  = '';
$biz_phone = '';
$biz_email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyRequestCsrf()) {
        $errors[] = 'Invalid security token. Please refresh and try again.';
    } elseif (!$pdo) {
        $errors[] = 'Database connection is unavailable. Please try again shortly.';
    } else {
        $full_name = cleanInput($_POST['full_name'] ?? '');
        $username  = cleanInput($_POST['username'] ?? '');
        $email     = cleanInput($_POST['email'] ?? '');
        $password  = (string)($_POST['password'] ?? '');
        $confirm_password = (string)($_POST['confirm_password'] ?? '');
        $role      = ($_POST['role'] ?? 'admin') === 'branch_manager' ? 'branch_manager' : 'admin';

        $biz_name     = cleanInput($_POST['biz_name'] ?? '');
        $biz_location = cleanInput($_POST['biz_location'] ?? '');
        $biz_type     = cleanInput($_POST['biz_type'] ?? '');
        $biz_phone    = cleanInput($_POST['biz_phone'] ?? '');
        $biz_email    = cleanInput($_POST['biz_email'] ?? '');
        $inviteCode   = cleanInput($_POST['invite_token'] ?? '');

        if (strlen($full_name) < 2) $errors[] = 'Full name must be at least 2 characters.';
        if (!preg_match('/^[a-zA-Z0-9_]{3,50}$/', $username)) $errors[] = 'Username must be 3-50 letters, numbers, or underscores.';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Please enter a valid email address.';
        if (strlen($password) < 8) $errors[] = 'Password must be at least 8 characters.';
        if ($password !== $confirm_password) $errors[] = 'Passwords do not match.';

        if ($role === 'admin') {
            if (strlen($biz_name) < 2) $errors[] = 'Organization name is required.';
            if (strlen($biz_location) < 2) $errors[] = 'Organization location is required.';
            if ($biz_email !== '' && !filter_var($biz_email, FILTER_VALIDATE_EMAIL)) {
                $errors[] = 'Organization email address is invalid.';
            }
        } else {
            if (strlen($inviteCode) < 16) {
                $errors[] = 'A valid, unexpired administrator invitation token is required to register as a Branch Manager.';
            }
        }

        if (empty($errors)) {
            try {
                $pdo->beginTransaction();

                $dupStmt = $pdo->prepare('SELECT id FROM users WHERE username = ? OR email = ? LIMIT 1');
                $dupStmt->execute([$username, $email]);
                if ($dupStmt->fetch()) {
                    $pdo->rollBack();
                    $errors[] = 'Username or email is already registered.';
                } elseif ($role === 'admin') {
                    $bIns = $pdo->prepare(
                        'INSERT INTO businesses (name, location, business_type, phone, email, currency_symbol)
                         VALUES (?, ?, ?, ?, ?, ?)'
                    );
                    $bIns->execute([
                        $biz_name,
                        $biz_location,
                        $biz_type ?: null,
                        $biz_phone ?: null,
                        $biz_email ?: $email,
                        '₹',
                    ]);
                    $businessId = (int)$pdo->lastInsertId();

                    $uIns = $pdo->prepare(
                        "INSERT INTO users (business_id, username, email, password, full_name, role, is_active)
                         VALUES (?, ?, ?, ?, ?, 'admin', 1)"
                    );
                    $uIns->execute([
                        $businessId,
                        $username,
                        $email,
                        fhHashPassword($password),
                        $full_name,
                    ]);
                    $userId = (int)$pdo->lastInsertId();

                    seedDefaultCategories($pdo, $businessId);
                    createNotification(
                        $pdo,
                        $businessId,
                        $userId,
                        'Welcome to Finance Hub',
                        'Your organization "' . $biz_name . '" is ready. Create your first branch to begin.',
                        'success',
                        'business',
                        $businessId
                    );
                    fhAudit($pdo, $businessId, $userId, 'register_business', 'business', $businessId, 'Registered organization ' . $biz_name);
                    $pdo->commit();

                    redirect('login.php?registered=1&role=admin');
                } else {
                    // Expiring cryptographic manager invitation token verification (replaces bare branch codes)
                    $tokenHash = hash('sha256', $inviteCode);
                    $invStmt = $pdo->prepare(
                        'SELECT mi.*, br.name AS branch_name, br.code AS branch_code, br.is_active AS branch_active
                         FROM manager_invitations mi
                         INNER JOIN branches br ON br.id = mi.branch_id
                         WHERE mi.token_hash = ?
                         FOR UPDATE'
                    );
                    $invStmt->execute([$tokenHash]);
                    $invite = $invStmt->fetch();

                    if (!$invite) {
                        $pdo->rollBack();
                        $errors[] = 'Invitation token not recognized. Please request a fresh invitation from your administrator.';
                    } elseif ($invite['revoked_at'] !== null) {
                        $pdo->rollBack();
                        $errors[] = 'This invitation has been revoked by the administrator.';
                    } elseif ($invite['used_at'] !== null) {
                        $pdo->rollBack();
                        $errors[] = 'This invitation token has already been used.';
                    } elseif (strtotime((string)$invite['expires_at']) < time()) {
                        $pdo->rollBack();
                        $errors[] = 'This invitation token has expired. Ask your administrator to issue a new invite.';
                    } elseif ((int)$invite['branch_active'] !== 1) {
                        $pdo->rollBack();
                        $errors[] = 'The target branch is currently inactive.';
                    } elseif (strtolower((string)$invite['email']) !== strtolower($email)) {
                        $pdo->rollBack();
                        $errors[] = 'Registration email must match the invited address (' . e($invite['email']) . ').';
                    } else {
                        $businessId = (int)$invite['business_id'];
                        $branchId   = (int)$invite['branch_id'];

                        $uIns = $pdo->prepare(
                            "INSERT INTO users (business_id, username, email, password, full_name, role, branch_id, is_active)
                             VALUES (?, ?, ?, ?, ?, 'branch_manager', ?, 1)"
                        );
                        $uIns->execute([
                            $businessId,
                            $username,
                            $email,
                            fhHashPassword($password),
                            $full_name,
                            $branchId,
                        ]);
                        $userId = (int)$pdo->lastInsertId();

                        $pdo->prepare('UPDATE branches SET manager_id = ? WHERE id = ?')->execute([$userId, $branchId]);
                        $pdo->prepare('UPDATE manager_invitations SET used_at = NOW() WHERE id = ?')->execute([(int)$invite['id']]);

                        notifyBusinessAdmins(
                            $pdo,
                            $businessId,
                            'Invited Manager Joined',
                            $full_name . ' accepted their invitation for ' . $invite['branch_name'] . ' (' . $invite['branch_code'] . ').',
                            'info',
                            'branch',
                            $branchId
                        );
                        fhAudit($pdo, $businessId, $userId, 'accept_invitation', 'branch', $branchId, 'Manager accepted invite for ' . $invite['branch_name']);
                        $pdo->commit();

                        redirect('login.php?registered=1&role=manager');
                    }
                }
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('[FinanceHub Register Error] ' . $e->getMessage());
                $errors[] = 'Registration failed due to a database error. Please try again.';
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
    <title>Create Account | Finance Hub</title>
    <?php require __DIR__ . '/../includes/theme_head.php'; ?>
</head>
<body>
    <div class="fh-wallpaper-stage" aria-hidden="true"></div>

    <div class="auth-viewport">
        <aside class="auth-visual-panel lg-frosted">
            <div>
                <div class="auth-top-row">
                    <a href="../index.php" aria-label="Finance Hub Home"><?= financeHubLogo(true) ?></a>
                    <?= fhThemeCapsuleSwitch('registerThemeToggle') ?>
                </div>
                <h2 style="font-size:1.75rem;margin-top:2rem;margin-bottom:0.75rem">Set up Finance Hub for your organization.</h2>
                <p style="color:var(--text-secondary);font-size:0.95rem">
                    Administrators onboard new multi-branch organizations, while branch managers join strictly via expiring administrator invitation tokens.
                </p>
            </div>

            <div class="auth-highlights">
                <div class="auth-highlight-card lg-clear">
                    <span class="auth-highlight-icon"><?= fhIcon('branch', 18) ?></span>
                    <div>
                        <strong style="font-size:0.9rem">Unlimited Branches &amp; Categories</strong>
                        <p style="font-size:0.8rem;color:var(--text-secondary)">Default expense categories and budget governance controls initialize automatically.</p>
                    </div>
                </div>
                <div class="auth-highlight-card lg-clear">
                    <span class="auth-highlight-icon"><?= fhIcon('key', 18) ?></span>
                    <div>
                        <strong style="font-size:0.9rem">Invitation-Verified Manager Access</strong>
                        <p style="font-size:0.8rem;color:var(--text-secondary)">Managers cannot self-register by guessing branch codes—only valid signed invitations are accepted.</p>
                    </div>
                </div>
            </div>
        </aside>

        <section class="auth-form-card lg-elevated">
            <div class="auth-header">
                <h1>Create Account</h1>
                <p>Complete two quick steps to establish your workspace access.</p>
            </div>

            <div class="auth-steps-bar" aria-label="Registration progress">
                <div class="auth-step-pill active" id="stepPill1">1. Account &amp; Role</div>
                <div class="auth-step-pill" id="stepPill2">2. Organization / Invite</div>
            </div>

            <?php if (!empty($errors)): ?>
                <div class="alert alert-danger" role="alert">
                    <div><?= implode('<br>', array_map('e', $errors)) ?></div>
                </div>
            <?php endif; ?>

            <form method="POST" action="register.php" id="registerForm">
                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">

                <!-- STEP 1 -->
                <div id="regStep1">
                    <div class="form-group">
                        <label class="form-label">Account Role</label>
                        <div class="segmented-control" style="width:100%">
                            <button type="button" class="seg-btn <?= $role === 'admin' ? 'active' : '' ?>" style="flex:1" data-reg-role="admin" onclick="setRegRole('admin')">
                                Organization Admin
                            </button>
                            <button type="button" class="seg-btn <?= $role === 'branch_manager' ? 'active' : '' ?>" style="flex:1" data-reg-role="branch_manager" onclick="setRegRole('branch_manager')">
                                Invited Manager
                            </button>
                        </div>
                        <input type="hidden" name="role" id="regRoleInput" value="<?= e($role) ?>">
                    </div>

                    <div class="form-grid-2">
                        <div class="form-group">
                            <label class="form-label" for="regFullName">Full Name *</label>
                            <input type="text" id="regFullName" name="full_name" class="form-control" value="<?= e($full_name) ?>" required placeholder="e.g. Rohan Mehta">
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="regUsername">Username *</label>
                            <input type="text" id="regUsername" name="username" class="form-control" value="<?= e($username) ?>" required placeholder="rohan_hq">
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="regEmail">Work Email *</label>
                        <input type="email" id="regEmail" name="email" class="form-control" value="<?= e($email) ?>" required placeholder="name@company.com">
                    </div>

                    <div class="form-grid-2">
                        <div class="form-group">
                            <label class="form-label" for="regPassword">Password (min 8 chars) *</label>
                            <div class="input-password-wrap">
                                <input type="password" id="regPassword" name="password" class="form-control" required minlength="8" oninput="evalRegPassword(this.value)">
                                <button type="button" class="pwd-toggle-btn" onclick="toggleRegPwd('regPassword', this)" aria-label="Show password"><?= fhIcon('eye', 16) ?></button>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="regConfirm">Confirm Password *</label>
                            <div class="input-password-wrap">
                                <input type="password" id="regConfirm" name="confirm_password" class="form-control" required minlength="8">
                                <button type="button" class="pwd-toggle-btn" onclick="toggleRegPwd('regConfirm', this)" aria-label="Show password"><?= fhIcon('eye', 16) ?></button>
                            </div>
                        </div>
                    </div>

                    <div class="pwd-strength" id="pwdStrength" data-level="0" style="margin-bottom:1rem">
                        <div class="pwd-bars">
                            <div class="pwd-bar"></div><div class="pwd-bar"></div><div class="pwd-bar"></div><div class="pwd-bar"></div>
                        </div>
                        <div class="pwd-strength-label" id="pwdStrengthText">Use at least 8 characters with uppercase, numbers, or symbols.</div>
                    </div>

                    <button type="button" class="btn btn-primary btn-lg" style="width:100%" onclick="goRegStep(2)">
                        Continue <?= fhIcon('arrow-right', 16) ?>
                    </button>
                </div>

                <!-- STEP 2 -->
                <div id="regStep2" style="display:none">
                    <div id="adminOrgFields" style="<?= $role === 'admin' ? '' : 'display:none' ?>">
                        <div class="form-group">
                            <label class="form-label" for="bizName">Organization / Company Name *</label>
                            <input type="text" id="bizName" name="biz_name" class="form-control" value="<?= e($biz_name) ?>" placeholder="e.g. Apex Retail Pvt Ltd">
                        </div>
                        <div class="form-grid-2">
                            <div class="form-group">
                                <label class="form-label" for="bizLoc">Headquarters City / Region *</label>
                                <input type="text" id="bizLoc" name="biz_location" class="form-control" value="<?= e($biz_location) ?>" placeholder="Mumbai, MH">
                            </div>
                            <div class="form-group">
                                <label class="form-label" for="bizType">Industry Sector</label>
                                <input type="text" id="bizType" name="biz_type" class="form-control" value="<?= e($biz_type) ?>" placeholder="Retail / Logistics">
                            </div>
                        </div>
                        <div class="form-grid-2">
                            <div class="form-group">
                                <label class="form-label" for="bizPhone">Business Phone</label>
                                <input type="text" id="bizPhone" name="biz_phone" class="form-control" value="<?= e($biz_phone) ?>">
                            </div>
                            <div class="form-group">
                                <label class="form-label" for="bizEmail">Billing Email</label>
                                <input type="email" id="bizEmail" name="biz_email" class="form-control" value="<?= e($biz_email) ?>">
                            </div>
                        </div>
                    </div>

                    <div id="managerInviteFields" style="<?= $role === 'branch_manager' ? '' : 'display:none' ?>">
                        <div class="alert alert-info">
                            Managers require an expiring invitation token issued by an organization administrator. Your Work Email must match the invited address.
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="inviteTokenInput">Invitation Token *</label>
                            <input type="text" id="inviteTokenInput" name="invite_token" class="form-control" value="<?= e($inviteCode) ?>" placeholder="Paste administrator invitation token">
                        </div>
                    </div>

                    <div style="display:flex;gap:10px;margin-top:6px">
                        <button type="button" class="btn btn-secondary" onclick="goRegStep(1)">Back</button>
                        <button type="submit" class="btn btn-primary btn-lg" style="flex:1">Complete Registration</button>
                    </div>
                </div>
            </form>

            <div class="auth-footer">
                Already have an account? <a href="login.php">Sign in</a>
            </div>
        </section>
    </div>

    <?php require __DIR__ . '/../includes/app_overlays.php'; ?>
    <script src="../assets/js/theme.js?v=20"></script>
    <script src="../assets/js/motion.js?v=20"></script>
    <script src="../assets/js/ui.js?v=20"></script>
    <script>
        function setRegRole(role) {
            document.getElementById('regRoleInput').value = role;
            document.querySelectorAll('[data-reg-role]').forEach(b => b.classList.toggle('active', b.dataset.regRole === role));
            document.getElementById('adminOrgFields').style.display = role === 'admin' ? 'block' : 'none';
            document.getElementById('managerInviteFields').style.display = role === 'branch_manager' ? 'block' : 'none';
            document.getElementById('bizName').required = role === 'admin';
            document.getElementById('bizLoc').required = role === 'admin';
            document.getElementById('inviteTokenInput').required = role === 'branch_manager';
        }

        function goRegStep(step) {
            if (step === 2) {
                const name = document.getElementById('regFullName');
                const usr = document.getElementById('regUsername');
                const em = document.getElementById('regEmail');
                const pw = document.getElementById('regPassword');
                const cf = document.getElementById('regConfirm');
                if (!name.checkValidity() || !usr.checkValidity() || !em.checkValidity() || !pw.checkValidity() || pw.value !== cf.value) {
                    if (pw.value !== cf.value) {
                        FHUI.toast('Passwords do not match.', 'error');
                    } else {
                        FHUI.toast('Please complete all required account fields first.', 'warning');
                    }
                    document.getElementById('registerForm').reportValidity();
                    return;
                }
            }
            document.getElementById('regStep1').style.display = step === 1 ? 'block' : 'none';
            document.getElementById('regStep2').style.display = step === 2 ? 'block' : 'none';
            document.getElementById('stepPill1').classList.toggle('active', step === 1);
            document.getElementById('stepPill2').classList.toggle('active', step === 2);
        }

        function evalRegPassword(val) {
            let score = 0;
            if (val.length >= 8) score++;
            if (/[A-Z]/.test(val) && /[a-z]/.test(val)) score++;
            if (/\d/.test(val)) score++;
            if (/[^A-Za-z0-9]/.test(val)) score++;
            const el = document.getElementById('pwdStrength');
            const txt = document.getElementById('pwdStrengthText');
            el.setAttribute('data-level', String(score));
            const labels = ['Enter a password (min 8 chars)', 'Weak password', 'Fair password', 'Good password', 'Strong password'];
            txt.textContent = labels[score] || labels[0];
        }

        function toggleRegPwd(id, btn) {
            const inp = document.getElementById(id);
            if (!inp) return;
            inp.type = inp.type === 'password' ? 'text' : 'password';
        }

        document.addEventListener('DOMContentLoaded', () => {
            setRegRole(document.getElementById('regRoleInput').value);
        });
    </script>
</body>
</html>
