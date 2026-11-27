<?php
/**
 * Isolated Local Demonstration Database Seeder (CLI-Only)
 *
 * Strictly for local development & UI/workflow testing in a SEPARATE database
 * (`expense_management_demo`). Refuses web requests and refuses execution when
 * APP_ENV is set to 'production'.
 *
 * Usage:
 *   php cli/seed_demo.php
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Forbidden: this demonstration seeder may only run from the local CLI.\n");
}

$rootDir = dirname(__DIR__);
require_once $rootDir . '/includes/config.php';

$env = defined('APP_ENV') ? strtolower((string)APP_ENV) : 'local';
if (!in_array($env, ['local', 'development', 'dev'], true)) {
    fwrite(STDERR, "REFUSED: Demonstration seeding is disabled when APP_ENV='" . $env . "'.\n");
    exit(1);
}

$demoDbName = 'expense_management_demo';
if (defined('DB_NAME') && DB_NAME === $demoDbName) {
    // Expected when user points local env at demo DB; still verify host is local
}

$demoHost = defined('DB_HOST') ? DB_HOST : '127.0.0.1';
if (!in_array($demoHost, ['127.0.0.1', 'localhost', '::1'], true)) {
    fwrite(STDERR, "REFUSED: Demonstration seeder may only target loopback databases (127.0.0.1 / localhost).\n");
    exit(1);
}

$adminEmail   = 'admin@example.test';
$adminPass    = 'FinanceHub-Local-Admin-2026!';
$managerEmail = 'manager@example.test';
$managerPass  = 'FinanceHub-Local-Manager-2026!';
$branchCode1  = 'DEMO-01';
$branchCode2  = 'DEMO-02';

try {
    $serverDsn = sprintf('mysql:host=%s;port=%s;charset=%s', DB_HOST, DB_PORT, DB_CHARSET);
    $serverPdo = new PDO($serverDsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);

    // Load schema.sql cleanly into the isolated demonstration database (never touching production DB)
    $schemaPath = $rootDir . '/database/schema.sql';
    $schemaSql = file_get_contents($schemaPath);
    if ($schemaSql === false) {
        throw new RuntimeException('Unable to read database/schema.sql');
    }

    $serverPdo->exec("CREATE DATABASE IF NOT EXISTS `{$demoDbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $serverPdo->exec("USE `{$demoDbName}`");

    $demoSql = preg_replace('/CREATE\s+DATABASE\s+IF\s+NOT\s+EXISTS\s+`expense_management`[^;]*;/i', '', $schemaSql);
    $demoSql = preg_replace('/USE\s+`expense_management`\s*;/i', '', (string)$demoSql);
    $demoSql = preg_replace('/^\s*--.*$/m', '', (string)$demoSql);
    $statements = array_filter(array_map('trim', explode(';', (string)$demoSql)));
    foreach ($statements as $stmtSql) {
        if ($stmtSql !== '') {
            try {
                $serverPdo->exec($stmtSql);
            } catch (PDOException $e) {
                // Ignore idempotent constraint/column already exists errors when re-seeding
                if (!in_array((string)$e->getCode(), ['42000', '42S21', 'HY000'], true) && !str_contains($e->getMessage(), 'Duplicate')) {
                    throw $e;
                }
            }
        }
    }

    require_once $rootDir . '/includes/functions.php';

    $demoPdo = new PDO(
        sprintf('mysql:host=%s;port=%s;dbname=%s;charset=%s', DB_HOST, DB_PORT, $demoDbName, DB_CHARSET),
        DB_USER,
        DB_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );

    // Clear and reseed synthetic demo org cleanly inside the isolated demo database ONLY
    $demoPdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    foreach ([
        'expense_status_history', 'expenses', 'budget_adjustments', 'budgets',
        'recurring_expenses', 'notifications', 'activity_log', 'login_attempts',
        'user_sessions', 'manager_invitations', 'categories', 'branches', 'users', 'businesses'
    ] as $tbl) {
        $demoPdo->exec("TRUNCATE TABLE `{$tbl}`");
    }
    $demoPdo->exec('SET FOREIGN_KEY_CHECKS = 1');

    $demoPdo->beginTransaction();

    $demoPdo->prepare(
        "INSERT INTO businesses (name, location, business_type, phone, email, currency_symbol, overspend_policy, copy_deterrence, watermark_enabled)
         VALUES (?, ?, ?, ?, ?, ?, 'allow_override', 0, 1)"
    )->execute(['Meridian Demo Group', 'Mumbai, IN', 'Retail Operations', '+91-22-4000-0100', 'finance@example.test', '₹']);
    $bizId = (int)$demoPdo->lastInsertId();

    $demoPdo->prepare(
        "INSERT INTO users (business_id, username, email, password, full_name, role, is_active)
         VALUES (?, ?, ?, ?, ?, 'admin', 1)"
    )->execute([$bizId, 'demo_admin', $adminEmail, fhHashPassword($adminPass), 'Demo Administrator']);
    $adminId = (int)$demoPdo->lastInsertId();

    seedDefaultCategories($demoPdo, $bizId);
    $cats = [];
    $cStmt = $demoPdo->prepare('SELECT id, name FROM categories WHERE business_id = ?');
    $cStmt->execute([$bizId]);
    foreach ($cStmt->fetchAll() as $cr) {
        $cats[$cr['name']] = (int)$cr['id'];
    }

    $demoPdo->prepare(
        "INSERT INTO branches (business_id, name, code, city, state, monthly_budget, warning_threshold, is_active)
         VALUES (?, ?, ?, ?, ?, ?, ?, 1)"
    )->execute([$bizId, 'Metro Central Branch', $branchCode1, 'Mumbai', 'Maharashtra', 150000.00, 80]);
    $branch1 = (int)$demoPdo->lastInsertId();

    $demoPdo->prepare(
        "INSERT INTO branches (business_id, name, code, city, state, monthly_budget, warning_threshold, is_active)
         VALUES (?, ?, ?, ?, ?, ?, ?, 1)"
    )->execute([$bizId, 'West Regional Hub', $branchCode2, 'Pune', 'Maharashtra', 110000.00, 75]);
    $branch2 = (int)$demoPdo->lastInsertId();

    $demoPdo->prepare(
        "INSERT INTO users (business_id, username, email, password, full_name, role, branch_id, is_active)
         VALUES (?, ?, ?, ?, ?, 'branch_manager', ?, 1)"
    )->execute([$bizId, 'demo_manager', $managerEmail, fhHashPassword($managerPass), 'Demo Branch Manager', $branch1]);
    $mgrId = (int)$demoPdo->lastInsertId();

    $demoPdo->prepare('UPDATE branches SET manager_id = ? WHERE id = ?')->execute([$mgrId, $branch1]);

    $curM = (int)date('n');
    $curY = (int)date('Y');
    $bgtStmt = $demoPdo->prepare(
        'INSERT INTO budgets (business_id, branch_id, category_id, category_key, month, year, allocated_amount, allocated_by)
         VALUES (?, ?, NULL, 0, ?, ?, ?, ?)'
    );
    $bgtStmt->execute([$bizId, $branch1, $curM, $curY, 150000.00, $adminId]);
    $bgtStmt->execute([$bizId, $branch2, $curM, $curY, 110000.00, $adminId]);

    $today = date('Y-m-d');
    $expStmt = $demoPdo->prepare(
        'INSERT INTO expenses (business_id, branch_id, category_id, submitted_by, amount, description, vendor_name, notes_enc, status, approved_by, approval_date, expense_date)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $noteEnc = fhEncryptString('Synthetic local demonstration record — safe non-production entry.');
    $expStmt->execute([$bizId, $branch1, $cats['IT & Software'], $mgrId, 34500.00, 'Synthetic cloud workstation & firewall license', 'DemoCloud Systems', $noteEnc, 'approved', $adminId, date('Y-m-d H:i:s'), $today]);
    $expStmt->execute([$bizId, $branch1, $cats['Office Supplies'], $mgrId, 12800.00, 'Synthetic branch printer consumables & paper', 'Demo Stationery Co', $noteEnc, 'pending', null, null, $today]);
    $expStmt->execute([$bizId, $branch2, $cats['Utilities'], $adminId, 21400.00, 'Synthetic facility power & fiber link cycle', 'Demo Power Utility', $noteEnc, 'approved', $adminId, date('Y-m-d H:i:s'), $today]);

    $demoPdo->commit();

    echo "SUCCESS: Seeded isolated demo database '{$demoDbName}'.\n";
    echo "  Admin  : {$adminEmail} / {$adminPass}\n";
    echo "  Manager: {$managerEmail} / {$managerPass} (Branch Key: {$branchCode1})\n";
    echo "To run locally against the demo DB, set DB_NAME='{$demoDbName}' in includes/config.local.php.\n";
} catch (Throwable $e) {
    if (isset($demoPdo) && $demoPdo->inTransaction()) {
        $demoPdo->rollBack();
    }
    fwrite(STDERR, "ERROR: " . $e->getMessage() . "\n");
    exit(1);
}
