<?php
/**
 * Admin REST API Endpoint
 * Handles overview analytics, approvals, branch management, budgets, categories, users, notifications, and profile.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/insights.php';

$user = requireApiAuth($pdo, 'admin');
$businessId = (int)$user['business_id'];
$adminId = (int)$user['id'];

$method = $_SERVER['REQUEST_METHOD'];

try {
    if ($method === 'GET') {
        $action = $_GET['action'] ?? 'dashboard_data';
        if ($action !== 'dashboard_data') {
            jsonResponse(['success' => false, 'message' => 'Unknown action.'], 400);
        }

        $month = filter_input(INPUT_GET, 'month', FILTER_VALIDATE_INT) ?: (int)date('n');
        $year  = filter_input(INPUT_GET, 'year', FILTER_VALIDATE_INT) ?: (int)date('Y');
        $month = max(1, min(12, $month));
        $year  = max(2020, min(2100, $year));

        $search     = cleanInput($_GET['search'] ?? '');
        $status     = cleanInput($_GET['status'] ?? '');
        $branchFilter = filter_input(INPUT_GET, 'branch_id', FILTER_VALIDATE_INT) ?: 0;
        $catFilter  = filter_input(INPUT_GET, 'category_id', FILTER_VALIDATE_INT) ?: 0;
        $fromDate   = cleanInput($_GET['from_date'] ?? '');
        $toDate     = cleanInput($_GET['to_date'] ?? '');

        // Business profile
        $bizStmt = $pdo->prepare('SELECT id, name, location, business_type, phone, email, currency_symbol FROM businesses WHERE id = ? LIMIT 1');
        $bizStmt->execute([$businessId]);
        $business = $bizStmt->fetch();

        // Overall expense totals (all-time & selected month)
        $totStmt = $pdo->prepare(
            "SELECT
                COALESCE(SUM(amount), 0) AS total_expenses,
                COALESCE(SUM(CASE WHEN status = 'approved' THEN amount ELSE 0 END), 0) AS approved_expenses,
                COALESCE(SUM(CASE WHEN status = 'pending' THEN amount ELSE 0 END), 0) AS pending_expenses,
                COALESCE(SUM(CASE WHEN status = 'rejected' THEN amount ELSE 0 END), 0) AS rejected_expenses,
                COUNT(*) AS total_count,
                SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) AS pending_count,
                SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) AS approved_count,
                SUM(CASE WHEN status = 'rejected' THEN 1 ELSE 0 END) AS rejected_count
             FROM expenses
             WHERE business_id = ?"
        );
        $totStmt->execute([$businessId]);
        $totals = $totStmt->fetch() ?: [];

        // Selected month expense totals for budget comparison
        $monthStmt = $pdo->prepare(
            "SELECT
                COALESCE(SUM(CASE WHEN status = 'approved' THEN amount ELSE 0 END), 0) AS approved_month,
                COALESCE(SUM(CASE WHEN status = 'pending' THEN amount ELSE 0 END), 0) AS pending_month
             FROM expenses
             WHERE business_id = ? AND MONTH(expense_date) = ? AND YEAR(expense_date) = ?"
        );
        $monthStmt->execute([$businessId, $month, $year]);
        $monthAgg = $monthStmt->fetch() ?: [];

        // Branches with manager info & monthly budget calculations
        $brStmt = $pdo->prepare(
            "SELECT br.id, br.name, br.code, br.address, br.city, br.state, br.phone, br.manager_id,
                    br.monthly_budget, br.warning_threshold, br.is_active, br.created_at,
                    u.full_name AS manager_name, u.email AS manager_email, u.username AS manager_username,
                    b.allocated_amount AS month_allocated
             FROM branches br
             LEFT JOIN users u ON u.id = br.manager_id
             LEFT JOIN budgets b ON b.branch_id = br.id AND b.month = ? AND b.year = ? AND b.category_key = 0
             WHERE br.business_id = ?
             ORDER BY br.is_active DESC, br.name ASC"
        );
        $brStmt->execute([$month, $year, $businessId]);
        $branchesRaw = $brStmt->fetchAll();

        $branches = [];
        $activeBranchCount = 0;
        $totalAllocatedMonth = 0.0;
        $budgetAlerts = [];

        foreach ($branchesRaw as $b) {
            $bId = (int)$b['id'];
            $allocated = $b['month_allocated'] !== null ? (float)$b['month_allocated'] : (float)$b['monthly_budget'];
            $threshold = isset($b['warning_threshold']) ? (int)$b['warning_threshold'] : 80;
            $metrics = getBranchBudgetMetrics($pdo, $businessId, $bId, $month, $year);
            if ((int)$b['is_active'] === 1) {
                $activeBranchCount++;
                $totalAllocatedMonth += $allocated;
                if ($allocated > 0 && $metrics['utilization'] >= $threshold) {
                    $budgetAlerts[] = [
                        'branch_id'   => $bId,
                        'branch_name' => $b['name'],
                        'utilization' => $metrics['utilization'],
                        'threshold'   => $threshold,
                        'over_budget' => $metrics['utilization'] > 100,
                    ];
                }
            }
            $branches[] = [
                'id'                => $bId,
                'name'              => $b['name'],
                'code'              => $b['code'],
                'address'           => $b['address'],
                'city'              => $b['city'],
                'state'             => $b['state'],
                'phone'             => $b['phone'],
                'manager_id'        => $b['manager_id'] ? (int)$b['manager_id'] : null,
                'manager_name'      => $b['manager_name'],
                'manager_email'     => $b['manager_email'],
                'monthly_budget'    => (float)$b['monthly_budget'],
                'warning_threshold' => $threshold,
                'allocated'         => $allocated,
                'spent'             => $metrics['approved'],
                'pending'           => $metrics['pending'],
                'remaining'         => $metrics['remaining'],
                'utilization'       => $metrics['utilization'],
                'pending_count'     => $metrics['pending_count'],
                'is_active'         => (int)$b['is_active'],
            ];
        }

        $approvedMonth = (float)($monthAgg['approved_month'] ?? 0);
        $remainingMonth = $totalAllocatedMonth - $approvedMonth;
        $monthUtilization = $totalAllocatedMonth > 0 ? round(($approvedMonth / $totalAllocatedMonth) * 100, 1) : 0.0;

        // Previous month historical comparison (only returned when actual previous month data exists)
        $prevMonth = $month === 1 ? 12 : $month - 1;
        $prevYear  = $month === 1 ? $year - 1 : $year;
        $prevStmt = $pdo->prepare(
            "SELECT COALESCE(SUM(CASE WHEN status = 'approved' THEN amount ELSE 0 END), 0) AS prev_approved
             FROM expenses WHERE business_id = ? AND MONTH(expense_date) = ? AND YEAR(expense_date) = ?"
        );
        $prevStmt->execute([$businessId, $prevMonth, $prevYear]);
        $prevApproved = (float)($prevStmt->fetchColumn() ?: 0);
        $prevComparisonPct = $prevApproved > 0 ? round((($approvedMonth - $prevApproved) / $prevApproved) * 100, 1) : null;

        // Daily spending heatmap for selected month/year
        $hmStmt = $pdo->prepare(
            "SELECT DAY(expense_date) AS d, COALESCE(SUM(amount), 0) AS amt, COUNT(*) AS cnt
             FROM expenses
             WHERE business_id = ? AND status = 'approved' AND MONTH(expense_date) = ? AND YEAR(expense_date) = ?
             GROUP BY DAY(expense_date)"
        );
        $hmStmt->execute([$businessId, $month, $year]);
        $dailyHeatmap = [];
        foreach ($hmStmt->fetchAll() as $hmRow) {
            $dailyHeatmap[] = [
                'day'    => (int)$hmRow['d'],
                'amount' => (float)$hmRow['amt'],
                'count'  => (int)$hmRow['cnt'],
            ];
        }

        // 12-Month Trend for selected year
        $trendStmt = $pdo->prepare(
            "SELECT MONTH(expense_date) AS m,
                    COALESCE(SUM(CASE WHEN status = 'approved' THEN amount ELSE 0 END), 0) AS approved_amt,
                    COALESCE(SUM(CASE WHEN status = 'pending' THEN amount ELSE 0 END), 0) AS pending_amt,
                    COALESCE(SUM(amount), 0) AS total_amt
             FROM expenses
             WHERE business_id = ? AND YEAR(expense_date) = ?
             GROUP BY MONTH(expense_date)"
        );
        $trendStmt->execute([$businessId, $year]);
        $trendMap = [];
        foreach ($trendStmt->fetchAll() as $row) {
            $trendMap[(int)$row['m']] = $row;
        }
        $monthNames = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
        $monthlyTrend = [];
        for ($m = 1; $m <= 12; $m++) {
            $monthlyTrend[] = [
                'month'    => $m,
                'label'    => $monthNames[$m - 1],
                'approved' => isset($trendMap[$m]) ? (float)$trendMap[$m]['approved_amt'] : 0.0,
                'pending'  => isset($trendMap[$m]) ? (float)$trendMap[$m]['pending_amt'] : 0.0,
                'total'    => isset($trendMap[$m]) ? (float)$trendMap[$m]['total_amt'] : 0.0,
            ];
        }

        // Category breakdown (approved expenses for selected year)
        $catAggStmt = $pdo->prepare(
            "SELECT c.id, c.name, c.color, c.icon,
                    COALESCE(SUM(CASE WHEN e.status = 'approved' AND YEAR(e.expense_date) = ? THEN e.amount ELSE 0 END), 0) AS approved_amount,
                    COUNT(e.id) AS expense_count
             FROM categories c
             LEFT JOIN expenses e ON e.category_id = c.id AND e.business_id = c.business_id
             WHERE c.business_id = ?
             GROUP BY c.id, c.name, c.color, c.icon
             ORDER BY approved_amount DESC, c.name ASC"
        );
        $catAggStmt->execute([$year, $businessId]);
        $catAggRows = $catAggStmt->fetchAll();
        $catApprovedSum = array_sum(array_map(static fn($r) => (float)$r['approved_amount'], $catAggRows));
        $categoryBreakdown = array_map(static function ($r) use ($catApprovedSum) {
            $amt = (float)$r['approved_amount'];
            return [
                'id'      => (int)$r['id'],
                'name'    => $r['name'],
                'color'   => $r['color'],
                'icon'    => $r['icon'],
                'amount'  => $amt,
                'count'   => (int)$r['expense_count'],
                'percent' => $catApprovedSum > 0 ? round(($amt / $catApprovedSum) * 100, 1) : 0.0,
            ];
        }, $catAggRows);

        // Pending expenses
        $pendingSql = "SELECT e.id, e.branch_id, e.category_id, e.submitted_by, e.amount, e.description, e.vendor_name, e.notes, e.notes_enc,
                              e.receipt_path, e.receipt_filename, e.receipt_hash, e.status, e.expense_date, e.created_at,
                              br.name AS branch_name, br.code AS branch_code,
                              c.name AS category_name, c.color AS category_color,
                              u.full_name AS submitted_by_name
                       FROM expenses e
                       INNER JOIN branches br ON br.id = e.branch_id
                       INNER JOIN categories c ON c.id = e.category_id
                       INNER JOIN users u ON u.id = e.submitted_by
                       WHERE e.business_id = ? AND e.status = 'pending'";
        $pendingParams = [$businessId];
        if ($branchFilter > 0) {
            $pendingSql .= ' AND e.branch_id = ?';
            $pendingParams[] = $branchFilter;
        }
        $pendingSql .= ' ORDER BY e.created_at DESC';
        $pStmt = $pdo->prepare($pendingSql);
        $pStmt->execute($pendingParams);
        $pendingRequestsRaw = $pStmt->fetchAll();

        $pendingRequests = array_map(static function ($p) use ($pdo, $businessId) {
            $p['notes'] = !empty($p['notes_enc']) ? fhDecryptString((string)$p['notes_enc']) : ($p['notes'] ?? null);
            unset($p['notes_enc']);
            $p['warnings'] = fhCheckPotentialDuplicateAndAnomaly(
                $pdo,
                $businessId,
                (int)$p['branch_id'],
                (int)$p['category_id'],
                (float)$p['amount'],
                (string)$p['expense_date'],
                $p['vendor_name'] ?? null,
                $p['receipt_hash'] ?? null,
                (int)$p['id']
            );
            return $p;
        }, $pendingRequestsRaw);

        // Filtered expenses list
        $expSql = "SELECT e.id, e.branch_id, e.category_id, e.submitted_by, e.amount, e.description, e.vendor_name, e.notes, e.notes_enc,
                          e.receipt_path, e.receipt_filename, e.status, e.rejection_reason,
                          e.expense_date, e.approval_date, e.created_at,
                          br.name AS branch_name, br.code AS branch_code,
                          c.name AS category_name, c.color AS category_color,
                          u.full_name AS submitted_by_name,
                          au.full_name AS approved_by_name
                   FROM expenses e
                   INNER JOIN branches br ON br.id = e.branch_id
                   INNER JOIN categories c ON c.id = e.category_id
                   INNER JOIN users u ON u.id = e.submitted_by
                   LEFT JOIN users au ON au.id = e.approved_by
                   WHERE e.business_id = ?";
        $expParams = [$businessId];

        if (in_array($status, ['draft', 'pending', 'approved', 'rejected', 'cancelled'], true)) {
            $expSql .= ' AND e.status = ?';
            $expParams[] = $status;
        }
        if ($branchFilter > 0) {
            $expSql .= ' AND e.branch_id = ?';
            $expParams[] = $branchFilter;
        }
        if ($catFilter > 0) {
            $expSql .= ' AND e.category_id = ?';
            $expParams[] = $catFilter;
        }
        if ($fromDate !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fromDate)) {
            $expSql .= ' AND e.expense_date >= ?';
            $expParams[] = $fromDate;
        }
        if ($toDate !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $toDate)) {
            $expSql .= ' AND e.expense_date <= ?';
            $expParams[] = $toDate;
        }
        if ($search !== '') {
            $expSql .= ' AND (e.description LIKE ? OR e.vendor_name LIKE ? OR br.name LIKE ? OR c.name LIKE ? OR u.full_name LIKE ?)';
            $like = '%' . $search . '%';
            array_push($expParams, $like, $like, $like, $like, $like);
        }

        $expSql .= ' ORDER BY e.expense_date DESC, e.id DESC LIMIT 250';
        $eStmt = $pdo->prepare($expSql);
        $eStmt->execute($expParams);
        $expensesRaw = $eStmt->fetchAll();

        $histMap = [];
        if (!empty($expensesRaw)) {
            $ids = array_map(static fn($r) => (int)$r['id'], $expensesRaw);
            $ph = implode(',', array_fill(0, count($ids), '?'));
            $hStmt = $pdo->prepare(
                "SELECT h.expense_id, h.from_status, h.to_status, h.note, h.created_at, u.full_name AS actor_name
                 FROM expense_status_history h
                 INNER JOIN users u ON u.id = h.changed_by
                 WHERE h.business_id = ? AND h.expense_id IN ($ph)
                 ORDER BY h.created_at ASC, h.id ASC"
            );
            $hStmt->execute(array_merge([$businessId], $ids));
            foreach ($hStmt->fetchAll() as $hRow) {
                $histMap[(int)$hRow['expense_id']][] = $hRow;
            }
        }

        $expenses = array_map(static function ($e) use ($histMap) {
            $e['notes'] = !empty($e['notes_enc']) ? fhDecryptString((string)$e['notes_enc']) : ($e['notes'] ?? null);
            unset($e['notes_enc']);
            $e['status_history'] = $histMap[(int)$e['id']] ?? [];
            return $e;
        }, $expensesRaw);

        // Categories
        $catStmt = $pdo->prepare(
            "SELECT c.id, c.name, c.icon, c.color, c.description, c.is_active,
                    COUNT(e.id) AS usage_count
             FROM categories c
             LEFT JOIN expenses e ON e.category_id = c.id
             WHERE c.business_id = ?
             GROUP BY c.id
             ORDER BY c.is_active DESC, c.name ASC"
        );
        $catStmt->execute([$businessId]);
        $categories = $catStmt->fetchAll();

        // Users
        $usrStmt = $pdo->prepare(
            "SELECT u.id, u.full_name, u.username, u.email, u.phone, u.role, u.branch_id, u.is_active, u.last_login_at, u.created_at,
                    br.name AS branch_name, br.code AS branch_code
             FROM users u
             LEFT JOIN branches br ON br.id = u.branch_id
             WHERE u.business_id = ?
             ORDER BY u.role ASC, u.is_active DESC, u.full_name ASC"
        );
        $usrStmt->execute([$businessId]);
        $users = $usrStmt->fetchAll();

        // Notifications
        $nStmt = $pdo->prepare(
            "SELECT id, title, message, type, related_type, related_id, is_read, created_at
             FROM notifications
             WHERE business_id = ? AND user_id = ?
             ORDER BY created_at DESC LIMIT 30"
        );
        $nStmt->execute([$businessId, $adminId]);
        $notifications = $nStmt->fetchAll();
        $unreadCount = 0;
        foreach ($notifications as $n) {
            if ((int)$n['is_read'] === 0) {
                $unreadCount++;
            }
        }

        // Recent Activity & Searchable Audit Logs
        $actStmt = $pdo->prepare(
            "SELECT a.id, a.action, a.entity_type, a.entity_id, a.details, a.ip_address, a.outcome, a.created_at,
                    COALESCE(u.full_name, 'System / Guest') AS actor_name
             FROM activity_log a
             LEFT JOIN users u ON u.id = a.user_id
             WHERE a.business_id = ?
             ORDER BY a.created_at DESC LIMIT 60"
        );
        $actStmt->execute([$businessId]);
        $auditLogs = $actStmt->fetchAll();
        $recentActivity = array_slice($auditLogs, 0, 12);

        // Manager Invitations
        $invStmt = $pdo->prepare(
            "SELECT mi.id, mi.branch_id, mi.email, mi.full_name, mi.expires_at, mi.used_at, mi.revoked_at, mi.created_at,
                    br.name AS branch_name, br.code AS branch_code
             FROM manager_invitations mi
             INNER JOIN branches br ON br.id = mi.branch_id
             WHERE mi.business_id = ?
             ORDER BY mi.created_at DESC LIMIT 30"
        );
        $invStmt->execute([$businessId]);
        $invitations = $invStmt->fetchAll();

        // Recurring Expenses (evaluate on access without claiming background daemon cron)
        $recStmt = $pdo->prepare(
            "SELECT r.*, br.name AS branch_name, c.name AS category_name
             FROM recurring_expenses r
             INNER JOIN branches br ON br.id = r.branch_id
             INNER JOIN categories c ON c.id = r.category_id
             WHERE r.business_id = ?
             ORDER BY r.is_active DESC, r.next_due_date ASC LIMIT 50"
        );
        $recStmt->execute([$businessId]);
        $recurringExpenses = $recStmt->fetchAll();

        foreach ($recurringExpenses as $rec) {
            if ((int)$rec['is_active'] === 1) {
                $daysUntil = (int)floor((strtotime((string)$rec['next_due_date']) - strtotime(date('Y-m-d'))) / 86400);
                $lastRem = $rec['last_reminded_at'] ? date('Y-m-d', strtotime((string)$rec['last_reminded_at'])) : null;
                if ($daysUntil <= (int)$rec['reminder_days'] && $lastRem !== date('Y-m-d')) {
                    createNotification(
                        $pdo,
                        $businessId,
                        $adminId,
                        'Recurring Expense Due',
                        $rec['title'] . ' for ' . $rec['branch_name'] . ' is due on ' . $rec['next_due_date'] . '.',
                        'info',
                        'recurring',
                        (int)$rec['id']
                    );
                    $pdo->prepare('UPDATE recurring_expenses SET last_reminded_at = NOW() WHERE id = ?')->execute([(int)$rec['id']]);
                }
            }
        }

        $summaryPayload = [
            'total_expenses'      => (float)($totals['total_expenses'] ?? 0),
            'approved_expenses'   => (float)($totals['approved_expenses'] ?? 0),
            'pending_expenses'    => (float)($totals['pending_expenses'] ?? 0),
            'rejected_expenses'   => (float)($totals['rejected_expenses'] ?? 0),
            'total_count'         => (int)($totals['total_count'] ?? 0),
            'pending_count'       => (int)($totals['pending_count'] ?? 0),
            'approved_count'      => (int)($totals['approved_count'] ?? 0),
            'rejected_count'      => (int)($totals['rejected_count'] ?? 0),
            'active_branches'     => $activeBranchCount,
            'total_branches'      => count($branches),
            'month_allocated'     => round($totalAllocatedMonth, 2),
            'month_approved'      => round($approvedMonth, 2),
            'month_pending'       => round((float)($monthAgg['pending_month'] ?? 0), 2),
            'month_remaining'     => round($remainingMonth, 2),
            'month_utilization'   => $monthUtilization,
            'prev_comparison_pct' => $prevComparisonPct,
        ];

        $insights = fhBuildInsights($pdo, $businessId, $branches, $categoryBreakdown, $summaryPayload, $prevComparisonPct);
        $forecast = fhComputeForecast($pdo, $businessId, $branchFilter ?: null, $month, $year);

        $business['overspend_policy']  = $user['overspend_policy'] ?? 'allow_override';
        $business['copy_deterrence']   = (int)($user['copy_deterrence'] ?? 0) === 1;
        $business['watermark_enabled'] = (int)($user['watermark_enabled'] ?? 0) === 1;

        $userPrefs = !empty($user['preferences_json']) ? json_decode((string)$user['preferences_json'], true) : [];
        $secPrefs = !empty($user['security_prefs_json']) ? json_decode((string)$user['security_prefs_json'], true) : [];
        jsonResponse([
            'success' => true,
            'business' => $business,
            'user' => [
                'id'               => $adminId,
                'full_name'        => $user['full_name'],
                'username'         => $user['username'],
                'email'            => $user['email'],
                'phone'            => $user['phone'],
                'role'             => $user['role'],
                'auto_privacy_min' => is_array($secPrefs) ? (int)($secPrefs['auto_privacy_min'] ?? 0) : 0,
                'preferences'      => is_array($userPrefs) ? $userPrefs : [],
            ],
            'period'             => ['month' => $month, 'year' => $year],
            'summary'            => $summaryPayload,
            'insights'           => $insights,
            'forecast'           => $forecast,
            'monthly_trend'      => $monthlyTrend,
            'daily_heatmap'      => $dailyHeatmap,
            'budget_alerts'      => $budgetAlerts,
            'category_breakdown' => $categoryBreakdown,
            'branches'           => $branches,
            'pending_requests'   => $pendingRequests,
            'expenses'           => $expenses,
            'categories'         => $categories,
            'users'              => $users,
            'invitations'        => $invitations,
            'recurring_expenses' => $recurringExpenses,
            'notifications'      => $notifications,
            'unread_count'       => $unreadCount,
            'recent_activity'    => $recentActivity,
            'audit_logs'         => $auditLogs,
        ]);
    }

    if ($method === 'POST') {
        $input = $_POST;
        if (empty($input) && str_contains($_SERVER['CONTENT_TYPE'] ?? '', 'application/json')) {
            $decoded = json_decode(file_get_contents('php://input'), true);
            if (is_array($decoded)) {
                $input = $decoded;
            }
        }
        $action = cleanInput($input['action'] ?? '');

        switch ($action) {
            case 'approve_expense': {
                $expenseId = (int)($input['expense_id'] ?? 0);
                $overrideReason = cleanInput($input['override_reason'] ?? '');
                if ($expenseId <= 0) {
                    jsonResponse(['success' => false, 'message' => 'Invalid expense ID.'], 400);
                }

                $pdo->beginTransaction();
                $stmt = $pdo->prepare(
                    'SELECT e.id, e.branch_id, e.submitted_by, e.amount, e.description, e.expense_date, e.status, br.name AS branch_name
                     FROM expenses e
                     INNER JOIN branches br ON br.id = e.branch_id
                     WHERE e.id = ? AND e.business_id = ? FOR UPDATE'
                );
                $stmt->execute([$expenseId, $businessId]);
                $exp = $stmt->fetch();

                if (!$exp) {
                    $pdo->rollBack();
                    jsonResponse(['success' => false, 'message' => 'Expense record not found.'], 404);
                }
                if ($exp['status'] !== 'pending') {
                    $pdo->rollBack();
                    jsonResponse(['success' => false, 'message' => 'This expense has already been ' . $exp['status'] . '.'], 409);
                }

                $expMonth = (int)date('n', strtotime((string)$exp['expense_date'] ?? 'now'));
                $expYear  = (int)date('Y', strtotime((string)$exp['expense_date'] ?? 'now'));
                $preMetrics = getBranchBudgetMetrics($pdo, $businessId, (int)$exp['branch_id'], $expMonth, $expYear);
                $wouldExceed = $preMetrics['allocated'] > 0 && ($preMetrics['approved'] + (float)$exp['amount']) > $preMetrics['allocated'];

                if ($wouldExceed && ($user['overspend_policy'] ?? 'allow_override') === 'strict') {
                    $pdo->rollBack();
                    jsonResponse([
                        'success' => false,
                        'message' => 'Strict overspending policy blocked approval: approving exceeds remaining branch budget (' . formatCurrency($preMetrics['remaining'], $user['currency_symbol'] ?: '₹') . '). Increase the branch budget or update overspending policy.',
                    ], 422);
                }

                $upd = $pdo->prepare(
                    "UPDATE expenses SET status = 'approved', approved_by = ?, approval_date = NOW(), rejection_reason = NULL
                     WHERE id = ? AND business_id = ? AND status = 'pending'"
                );
                $upd->execute([$adminId, $expenseId, $businessId]);

                if ($upd->rowCount() !== 1) {
                    $pdo->rollBack();
                    jsonResponse(['success' => false, 'message' => 'Could not approve expense (concurrent update).'], 409);
                }

                $histNote = $wouldExceed && $overrideReason !== '' ? ('Approved (Budget Override: ' . $overrideReason . ')') : 'Approved by administrator';
                recordExpenseStatusHistory($pdo, $businessId, $expenseId, 'pending', 'approved', $adminId, $histNote);

                $sym = $user['currency_symbol'] ?: '₹';
                createNotification(
                    $pdo,
                    $businessId,
                    (int)$exp['submitted_by'],
                    'Expense Approved',
                    'Your expense #' . $expenseId . ' (' . formatCurrency($exp['amount'], $sym) . ') for ' . $exp['branch_name'] . ' was approved.',
                    'success',
                    'expense',
                    $expenseId
                );

                // Check branch budget threshold after approval
                $brInfoStmt = $pdo->prepare('SELECT warning_threshold FROM branches WHERE id = ? LIMIT 1');
                $brInfoStmt->execute([(int)$exp['branch_id']]);
                $warnThresh = (int)($brInfoStmt->fetchColumn() ?: 80);
                $postMetrics = getBranchBudgetMetrics($pdo, $businessId, (int)$exp['branch_id'], $expMonth, $expYear);
                if ($postMetrics['allocated'] > 0 && $postMetrics['utilization'] >= $warnThresh) {
                    $isOver = $postMetrics['utilization'] > 100;
                    notifyBusinessAdmins(
                        $pdo,
                        $businessId,
                        $isOver ? 'Budget Exceeded Alert' : 'Budget Warning Alert',
                        $exp['branch_name'] . ' reached ' . $postMetrics['utilization'] . '% of its monthly budget (' . formatCurrency($postMetrics['approved'], $sym) . ' / ' . formatCurrency($postMetrics['allocated'], $sym) . ').',
                        $isOver ? 'danger' : 'warning',
                        'branch',
                        (int)$exp['branch_id']
                    );
                    createNotification(
                        $pdo,
                        $businessId,
                        (int)$exp['submitted_by'],
                        $isOver ? 'Branch Budget Exceeded' : 'Branch Budget Warning',
                        $exp['branch_name'] . ' is now at ' . $postMetrics['utilization'] . '% budget utilization for this month.',
                        $isOver ? 'danger' : 'warning',
                        'branch',
                        (int)$exp['branch_id']
                    );
                }

                fhAudit($pdo, $businessId, $adminId, 'approve_expense', 'expense', $expenseId, 'Approved #' . $expenseId . ' (' . $exp['amount'] . ')');
                $pdo->commit();

                jsonResponse(['success' => true, 'message' => 'Expense #' . $expenseId . ' approved successfully.']);
            }

            case 'bulk_approve_expenses': {
                $ids = $input['expense_ids'] ?? [];
                if (!is_array($ids) || empty($ids)) {
                    jsonResponse(['success' => false, 'message' => 'Select at least one pending claim to bulk approve.'], 422);
                }
                $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn($v) => $v > 0)));
                $approvedIds = [];
                $failed = [];
                $sym = $user['currency_symbol'] ?: '₹';

                foreach ($ids as $eid) {
                    $pdo->beginTransaction();
                    try {
                        $stmt = $pdo->prepare(
                            'SELECT e.id, e.branch_id, e.submitted_by, e.amount, e.expense_date, e.status, br.name AS branch_name
                             FROM expenses e INNER JOIN branches br ON br.id = e.branch_id
                             WHERE e.id = ? AND e.business_id = ? FOR UPDATE'
                        );
                        $stmt->execute([$eid, $businessId]);
                        $exp = $stmt->fetch();
                        if (!$exp || $exp['status'] !== 'pending') {
                            $pdo->rollBack();
                            $failed[] = ['id' => $eid, 'message' => $exp ? 'Already ' . $exp['status'] : 'Not found'];
                            continue;
                        }
                        $expMonth = (int)date('n', strtotime((string)$exp['expense_date'] ?? 'now'));
                        $expYear  = (int)date('Y', strtotime((string)$exp['expense_date'] ?? 'now'));
                        $preM = getBranchBudgetMetrics($pdo, $businessId, (int)$exp['branch_id'], $expMonth, $expYear);
                        if ($preM['allocated'] > 0 && ($preM['approved'] + (float)$exp['amount']) > $preM['allocated'] && ($user['overspend_policy'] ?? 'allow_override') === 'strict') {
                            $pdo->rollBack();
                            $failed[] = ['id' => $eid, 'message' => 'Blocked by strict budget cap'];
                            continue;
                        }
                        $upd = $pdo->prepare("UPDATE expenses SET status = 'approved', approved_by = ?, approval_date = NOW(), rejection_reason = NULL WHERE id = ? AND status = 'pending'");
                        $upd->execute([$adminId, $eid]);
                        if ($upd->rowCount() !== 1) {
                            $pdo->rollBack();
                            $failed[] = ['id' => $eid, 'message' => 'Concurrent update'];
                            continue;
                        }
                        recordExpenseStatusHistory($pdo, $businessId, $eid, 'pending', 'approved', $adminId, 'Bulk approved by administrator');
                        createNotification($pdo, $businessId, (int)$exp['submitted_by'], 'Expense Approved', "Your expense #$eid (" . formatCurrency($exp['amount'], $sym) . ') was approved.', 'success', 'expense', $eid);
                        fhAudit($pdo, $businessId, $adminId, 'bulk_approve_expense', 'expense', $eid, "Bulk approved #$eid");
                        $pdo->commit();
                        $approvedIds[] = $eid;
                    } catch (Throwable $ex) {
                        if ($pdo->inTransaction()) $pdo->rollBack();
                        $failed[] = ['id' => $eid, 'message' => 'Processing error'];
                    }
                }

                $okCount = count($approvedIds);
                $failCount = count($failed);
                jsonResponse([
                    'success'     => $okCount > 0,
                    'message'     => $failCount > 0 ? "$okCount approved, $failCount skipped." : "$okCount expenses approved cleanly.",
                    'approved_ids'=> $approvedIds,
                    'failed'      => $failed,
                ], $okCount > 0 ? 200 : 422);
            }

            case 'reject_expense': {
                $expenseId = (int)($input['expense_id'] ?? 0);
                $reason = cleanInput($input['reason'] ?? '');
                if ($expenseId <= 0) {
                    jsonResponse(['success' => false, 'message' => 'Invalid expense ID.'], 400);
                }
                if (strlen($reason) < 3) {
                    jsonResponse(['success' => false, 'message' => 'Please provide a rejection reason (at least 3 characters).'], 422);
                }

                $pdo->beginTransaction();
                $stmt = $pdo->prepare(
                    'SELECT e.id, e.branch_id, e.submitted_by, e.amount, e.status, br.name AS branch_name
                     FROM expenses e
                     INNER JOIN branches br ON br.id = e.branch_id
                     WHERE e.id = ? AND e.business_id = ? FOR UPDATE'
                );
                $stmt->execute([$expenseId, $businessId]);
                $exp = $stmt->fetch();

                if (!$exp) {
                    $pdo->rollBack();
                    jsonResponse(['success' => false, 'message' => 'Expense record not found.'], 404);
                }
                if ($exp['status'] !== 'pending') {
                    $pdo->rollBack();
                    jsonResponse(['success' => false, 'message' => 'This expense has already been ' . $exp['status'] . '.'], 409);
                }

                $upd = $pdo->prepare(
                    "UPDATE expenses SET status = 'rejected', approved_by = ?, approval_date = NOW(), rejection_reason = ?
                     WHERE id = ? AND business_id = ? AND status = 'pending'"
                );
                $upd->execute([$adminId, $reason, $expenseId, $businessId]);

                recordExpenseStatusHistory($pdo, $businessId, $expenseId, 'pending', 'rejected', $adminId, $reason);
                $sym = $user['currency_symbol'] ?: '₹';
                createNotification(
                    $pdo,
                    $businessId,
                    (int)$exp['submitted_by'],
                    'Expense Rejected',
                    'Your expense #' . $expenseId . ' (' . formatCurrency($exp['amount'], $sym) . ') was rejected: ' . $reason,
                    'danger',
                    'expense',
                    $expenseId
                );
                fhAudit($pdo, $businessId, $adminId, 'reject_expense', 'expense', $expenseId, 'Rejected #' . $expenseId . ': ' . $reason);
                $pdo->commit();

                jsonResponse(['success' => true, 'message' => 'Expense #' . $expenseId . ' rejected.']);
            }

            case 'reverse_expense': {
                $expenseId = (int)($input['expense_id'] ?? 0);
                $reason = cleanInput($input['reason'] ?? '');
                if ($expenseId <= 0 || strlen($reason) < 3) {
                    jsonResponse(['success' => false, 'message' => 'Valid expense ID and reversal reason are required.'], 422);
                }
                $pdo->beginTransaction();
                $stmt = $pdo->prepare('SELECT id, branch_id, submitted_by, amount, status FROM expenses WHERE id = ? AND business_id = ? FOR UPDATE');
                $stmt->execute([$expenseId, $businessId]);
                $exp = $stmt->fetch();
                if (!$exp || $exp['status'] !== 'approved') {
                    $pdo->rollBack();
                    jsonResponse(['success' => false, 'message' => 'Only approved expenses can be reversed.'], 409);
                }
                $pdo->prepare("UPDATE expenses SET status = 'cancelled', rejection_reason = ? WHERE id = ? AND business_id = ?")
                    ->execute(['REVERSED: ' . $reason, $expenseId, $businessId]);
                recordExpenseStatusHistory($pdo, $businessId, $expenseId, 'approved', 'cancelled', $adminId, 'Reversed approved entry: ' . $reason);
                createNotification($pdo, $businessId, (int)$exp['submitted_by'], 'Approved Expense Reversed', "Claim #$expenseId was reversed by administrator: $reason", 'warning', 'expense', $expenseId);
                fhAudit($pdo, $businessId, $adminId, 'reverse_expense', 'expense', $expenseId, "Reversed #$expenseId: $reason");
                $pdo->commit();
                jsonResponse(['success' => true, 'message' => "Approved expense #$expenseId has been reversed and logged cleanly."]);
            }

            case 'create_branch': {
                $name   = cleanInput($input['name'] ?? '');
                $city   = cleanInput($input['city'] ?? '');
                $state  = cleanInput($input['state'] ?? '');
                $address = cleanInput($input['address'] ?? '');
                $phone  = cleanInput($input['phone'] ?? '');
                $budget   = (float)($input['monthly_budget'] ?? 0);
                $threshold = max(10, min(100, (int)($input['warning_threshold'] ?? 80)));
                $code   = strtoupper(cleanInput($input['code'] ?? ''));
                $managerMode = cleanInput($input['manager_mode'] ?? 'new');

                if (strlen($name) < 2 || strlen($city) < 2) {
                    jsonResponse(['success' => false, 'message' => 'Branch name and city are required.'], 422);
                }
                if ($budget < 0) {
                    jsonResponse(['success' => false, 'message' => 'Monthly budget cannot be negative.'], 422);
                }

                $pdo->beginTransaction();

                if ($code === '') {
                    $code = generateUniqueBranchCode($pdo);
                } else {
                    if (!preg_match('/^[A-Z0-9-]{3,20}$/', $code)) {
                        $pdo->rollBack();
                        jsonResponse(['success' => false, 'message' => 'Branch code must be 3-20 alphanumeric/hyphen characters.'], 422);
                    }
                    $chk = $pdo->prepare('SELECT id FROM branches WHERE code = ? LIMIT 1');
                    $chk->execute([$code]);
                    if ($chk->fetch()) {
                        $pdo->rollBack();
                        jsonResponse(['success' => false, 'message' => 'Branch code already exists. Leave blank to auto-generate.'], 409);
                    }
                }

                $dupName = $pdo->prepare('SELECT id FROM branches WHERE business_id = ? AND name = ? LIMIT 1');
                $dupName->execute([$businessId, $name]);
                if ($dupName->fetch()) {
                    $pdo->rollBack();
                    jsonResponse(['success' => false, 'message' => 'A branch with this name already exists in your business.'], 409);
                }

                $bIns = $pdo->prepare(
                    'INSERT INTO branches (business_id, name, code, address, city, state, phone, monthly_budget, warning_threshold, is_active)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1)'
                );
                $bIns->execute([$businessId, $name, $code, $address ?: null, $city, $state ?: null, $phone ?: null, $budget, $threshold]);
                $branchId = (int)$pdo->lastInsertId();

                $assignedManagerId = null;

                if ($managerMode === 'new') {
                    $mName  = cleanInput($input['manager_name'] ?? '');
                    $mEmail = cleanInput($input['manager_email'] ?? '');
                    $mPass  = (string)($input['manager_password'] ?? '');
                    $mUser  = cleanInput($input['manager_username'] ?? '');

                    if (strlen($mName) < 2 || !filter_var($mEmail, FILTER_VALIDATE_EMAIL) || strlen($mPass) < 8) {
                        $pdo->rollBack();
                        jsonResponse(['success' => false, 'message' => 'Valid manager name, email, and password (min 8 chars) are required.'], 422);
                    }

                    if ($mUser === '') {
                        $baseUser = preg_replace('/[^a-z0-9_]/', '', strtolower(explode('@', $mEmail)[0]));
                        $mUser = (strlen($baseUser) >= 3 ? $baseUser : 'mgr') . '_' . random_int(100, 999);
                    }

                    $uChk = $pdo->prepare('SELECT id FROM users WHERE email = ? OR username = ? LIMIT 1');
                    $uChk->execute([$mEmail, $mUser]);
                    if ($uChk->fetch()) {
                        $pdo->rollBack();
                        jsonResponse(['success' => false, 'message' => 'Manager email or username already exists.'], 409);
                    }

                    $uIns = $pdo->prepare(
                        "INSERT INTO users (business_id, username, email, password, full_name, role, branch_id, is_active)
                         VALUES (?, ?, ?, ?, ?, 'branch_manager', ?, 1)"
                    );
                    $uIns->execute([$businessId, $mUser, $mEmail, fhHashPassword($mPass), $mName, $branchId]);
                    $assignedManagerId = (int)$pdo->lastInsertId();
                } elseif ($managerMode === 'existing') {
                    $existingId = (int)($input['existing_manager_id'] ?? 0);
                    if ($existingId > 0) {
                        $mChk = $pdo->prepare("SELECT id FROM users WHERE id = ? AND business_id = ? AND role = 'branch_manager' AND is_active = 1 LIMIT 1");
                        $mChk->execute([$existingId, $businessId]);
                        if (!$mChk->fetch()) {
                            $pdo->rollBack();
                            jsonResponse(['success' => false, 'message' => 'Selected manager not found or inactive.'], 404);
                        }
                        $pdo->prepare('UPDATE branches SET manager_id = NULL WHERE business_id = ? AND manager_id = ?')->execute([$businessId, $existingId]);
                        $pdo->prepare('UPDATE users SET branch_id = ? WHERE id = ? AND business_id = ?')->execute([$branchId, $existingId, $businessId]);
                        $assignedManagerId = $existingId;
                    }
                }

                if ($assignedManagerId !== null) {
                    $pdo->prepare('UPDATE branches SET manager_id = ? WHERE id = ?')->execute([$assignedManagerId, $branchId]);
                    createNotification(
                        $pdo,
                        $businessId,
                        $assignedManagerId,
                        'Branch Assigned',
                        'You have been assigned as manager of ' . $name . ' (Branch Key: ' . $code . ').',
                        'info',
                        'branch',
                        $branchId
                    );
                }

                // Initialize current month budget record
                $curMonth = (int)date('n');
                $curYear = (int)date('Y');
                $pdo->prepare(
                    'INSERT INTO budgets (business_id, branch_id, month, year, allocated_amount, allocated_by)
                     VALUES (?, ?, ?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE allocated_amount = VALUES(allocated_amount), allocated_by = VALUES(allocated_by)'
                )->execute([$businessId, $branchId, $curMonth, $curYear, $budget, $adminId]);

                logActivity($pdo, $businessId, $adminId, 'create_branch', 'branch', $branchId, 'Created branch ' . $name . ' (' . $code . ')');
                $pdo->commit();

                jsonResponse([
                    'success' => true,
                    'message' => 'Branch "' . $name . '" created successfully.',
                    'branch'  => ['id' => $branchId, 'name' => $name, 'code' => $code, 'warning_threshold' => $threshold],
                ]);
            }

            case 'update_branch': {
                $branchId = (int)($input['branch_id'] ?? 0);
                $name     = cleanInput($input['name'] ?? '');
                $city     = cleanInput($input['city'] ?? '');
                $state    = cleanInput($input['state'] ?? '');
                $address  = cleanInput($input['address'] ?? '');
                $phone    = cleanInput($input['phone'] ?? '');
                $budget   = (float)($input['monthly_budget'] ?? 0);
                $threshold = max(10, min(100, (int)($input['warning_threshold'] ?? 80)));
                $managerId = isset($input['manager_id']) && $input['manager_id'] !== '' ? (int)$input['manager_id'] : null;

                if ($branchId <= 0 || strlen($name) < 2 || strlen($city) < 2 || $budget < 0) {
                    jsonResponse(['success' => false, 'message' => 'Invalid branch details.'], 422);
                }

                $pdo->beginTransaction();
                $bChk = $pdo->prepare('SELECT id, name, manager_id FROM branches WHERE id = ? AND business_id = ? FOR UPDATE');
                $bChk->execute([$branchId, $businessId]);
                $existing = $bChk->fetch();
                if (!$existing) {
                    $pdo->rollBack();
                    jsonResponse(['success' => false, 'message' => 'Branch not found.'], 404);
                }

                if ($managerId !== null) {
                    $mChk = $pdo->prepare("SELECT id FROM users WHERE id = ? AND business_id = ? AND role = 'branch_manager' AND is_active = 1 LIMIT 1");
                    $mChk->execute([$managerId, $businessId]);
                    if (!$mChk->fetch()) {
                        $pdo->rollBack();
                        jsonResponse(['success' => false, 'message' => 'Selected manager is invalid or inactive.'], 422);
                    }
                    $pdo->prepare('UPDATE branches SET manager_id = NULL WHERE business_id = ? AND manager_id = ? AND id <> ?')->execute([$businessId, $managerId, $branchId]);
                }

                if ($existing['manager_id'] && (int)$existing['manager_id'] !== $managerId) {
                    $pdo->prepare('UPDATE users SET branch_id = NULL WHERE id = ? AND business_id = ? AND branch_id = ?')
                        ->execute([(int)$existing['manager_id'], $businessId, $branchId]);
                }
                if ($managerId !== null) {
                    $pdo->prepare('UPDATE users SET branch_id = ? WHERE id = ? AND business_id = ?')
                        ->execute([$branchId, $managerId, $businessId]);
                }

                $pdo->prepare(
                    'UPDATE branches SET name = ?, city = ?, state = ?, address = ?, phone = ?, monthly_budget = ?, warning_threshold = ?, manager_id = ?
                     WHERE id = ? AND business_id = ?'
                )->execute([$name, $city, $state ?: null, $address ?: null, $phone ?: null, $budget, $threshold, $managerId, $branchId, $businessId]);

                // Keep current month budget synced
                $curMonth = (int)date('n');
                $curYear = (int)date('Y');
                $pdo->prepare(
                    'INSERT INTO budgets (business_id, branch_id, month, year, allocated_amount, allocated_by)
                     VALUES (?, ?, ?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE allocated_amount = VALUES(allocated_amount), allocated_by = VALUES(allocated_by)'
                )->execute([$businessId, $branchId, $curMonth, $curYear, $budget, $adminId]);

                logActivity($pdo, $businessId, $adminId, 'update_branch', 'branch', $branchId, 'Updated branch ' . $name);
                $pdo->commit();

                jsonResponse(['success' => true, 'message' => 'Branch updated successfully.']);
            }

            case 'toggle_branch': {
                $branchId = (int)($input['branch_id'] ?? 0);
                $stmt = $pdo->prepare('SELECT id, name, is_active FROM branches WHERE id = ? AND business_id = ? LIMIT 1');
                $stmt->execute([$branchId, $businessId]);
                $b = $stmt->fetch();
                if (!$b) {
                    jsonResponse(['success' => false, 'message' => 'Branch not found.'], 404);
                }
                $newState = (int)$b['is_active'] === 1 ? 0 : 1;
                $pdo->prepare('UPDATE branches SET is_active = ? WHERE id = ? AND business_id = ?')->execute([$newState, $branchId, $businessId]);
                logActivity($pdo, $businessId, $adminId, $newState ? 'activate_branch' : 'deactivate_branch', 'branch', $branchId, $b['name']);
                jsonResponse(['success' => true, 'message' => 'Branch ' . ($newState ? 'activated' : 'deactivated') . '.']);
            }

            case 'allocate_budget': {
                $branchId   = (int)($input['branch_id'] ?? 0);
                $categoryId = isset($input['category_id']) && (int)$input['category_id'] > 0 ? (int)$input['category_id'] : null;
                $catKey     = $categoryId ?: 0;
                $month      = (int)($input['month'] ?? 0);
                $year       = (int)($input['year'] ?? 0);
                $amount     = (float)($input['allocated_amount'] ?? -1);
                $adjReason  = cleanInput($input['reason'] ?? 'Monthly allocation update');

                if ($branchId <= 0 || $month < 1 || $month > 12 || $year < 2020 || $year > 2100 || $amount < 0) {
                    jsonResponse(['success' => false, 'message' => 'Invalid budget allocation parameters.'], 422);
                }

                $bStmt = $pdo->prepare('SELECT id, name, manager_id, monthly_budget FROM branches WHERE id = ? AND business_id = ? LIMIT 1');
                $bStmt->execute([$branchId, $businessId]);
                $branch = $bStmt->fetch();
                if (!$branch) {
                    jsonResponse(['success' => false, 'message' => 'Branch not found.'], 404);
                }
                if ($categoryId !== null) {
                    $cChk = $pdo->prepare('SELECT id FROM categories WHERE id = ? AND business_id = ? LIMIT 1');
                    $cChk->execute([$categoryId, $businessId]);
                    if (!$cChk->fetch()) {
                        jsonResponse(['success' => false, 'message' => 'Selected category not found in your organization.'], 404);
                    }
                }

                $pdo->beginTransaction();
                $prevStmt = $pdo->prepare('SELECT allocated_amount FROM budgets WHERE branch_id = ? AND month = ? AND year = ? AND category_key = ? LIMIT 1');
                $prevStmt->execute([$branchId, $month, $year, $catKey]);
                $prevRow = $prevStmt->fetch();
                $prevAmt = $prevRow ? (float)$prevRow['allocated_amount'] : ($catKey === 0 ? (float)$branch['monthly_budget'] : 0.0);

                $pdo->prepare(
                    'INSERT INTO budgets (business_id, branch_id, category_id, category_key, month, year, allocated_amount, allocated_by)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE allocated_amount = VALUES(allocated_amount), allocated_by = VALUES(allocated_by)'
                )->execute([$businessId, $branchId, $categoryId, $catKey, $month, $year, $amount, $adminId]);

                $pdo->prepare(
                    'INSERT INTO budget_adjustments (business_id, branch_id, category_id, month, year, previous_amount, new_amount, reason, adjusted_by)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
                )->execute([$businessId, $branchId, $categoryId, $month, $year, $prevAmt, $amount, $adjReason, $adminId]);

                if ($catKey === 0 && $month === (int)date('n') && $year === (int)date('Y')) {
                    $pdo->prepare('UPDATE branches SET monthly_budget = ? WHERE id = ? AND business_id = ?')->execute([$amount, $branchId, $businessId]);
                }

                if ($branch['manager_id'] && $catKey === 0) {
                    $sym = $user['currency_symbol'] ?: '₹';
                    createNotification(
                        $pdo,
                        $businessId,
                        (int)$branch['manager_id'],
                        'Monthly Budget Updated',
                        $branch['name'] . ' budget for ' . date('F', mktime(0, 0, 0, $month, 1)) . ' ' . $year . ' set to ' . formatCurrency($amount, $sym) . '.',
                        'info',
                        'budget',
                        $branchId
                    );
                }
                fhAudit($pdo, $businessId, $adminId, 'allocate_budget', 'branch', $branchId, "Budget $month/$year (cat=$catKey) = $amount");
                $pdo->commit();

                jsonResponse(['success' => true, 'message' => 'Budget allocation saved cleanly.']);
            }

            case 'create_invitation': {
                $branchId = (int)($input['branch_id'] ?? 0);
                $email    = cleanInput($input['email'] ?? '');
                $fullName = cleanInput($input['full_name'] ?? '');
                $hours    = max(1, min(168, (int)($input['expires_hours'] ?? 48)));

                if ($branchId <= 0 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    jsonResponse(['success' => false, 'message' => 'Select a valid branch and enter the manager email address.'], 422);
                }
                $bChk = $pdo->prepare('SELECT id, name, is_active FROM branches WHERE id = ? AND business_id = ? LIMIT 1');
                $bChk->execute([$branchId, $businessId]);
                $br = $bChk->fetch();
                if (!$br || (int)$br['is_active'] !== 1) {
                    jsonResponse(['success' => false, 'message' => 'Branch not found or inactive.'], 404);
                }

                $rawToken = bin2hex(random_bytes(24));
                $tokenHash = hash('sha256', $rawToken);
                $expiresAt = date('Y-m-d H:i:s', time() + ($hours * 3600));

                $pdo->prepare(
                    'INSERT INTO manager_invitations (business_id, branch_id, email, full_name, token_hash, invited_by, expires_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?)'
                )->execute([$businessId, $branchId, $email, $fullName ?: null, $tokenHash, $adminId, $expiresAt]);
                $invId = (int)$pdo->lastInsertId();

                fhAudit($pdo, $businessId, $adminId, 'create_invitation', 'invitation', $invId, "Invited $email to {$br['name']}");
                jsonResponse([
                    'success'    => true,
                    'message'    => 'Invitation token created. Share this token securely — it expires in ' . $hours . ' hours.',
                    'token'      => $rawToken,
                    'invite_url' => appUrl('pages/register.php?role=branch_manager&invite=' . $rawToken),
                    'expires_at' => $expiresAt,
                ]);
            }

            case 'revoke_invitation': {
                $invId = (int)($input['invitation_id'] ?? 0);
                $upd = $pdo->prepare('UPDATE manager_invitations SET revoked_at = NOW() WHERE id = ? AND business_id = ? AND used_at IS NULL AND revoked_at IS NULL');
                $upd->execute([$invId, $businessId]);
                if ($upd->rowCount() < 1) {
                    jsonResponse(['success' => false, 'message' => 'Invitation cannot be revoked or was already used.'], 404);
                }
                fhAudit($pdo, $businessId, $adminId, 'revoke_invitation', 'invitation', $invId, "Revoked manager invite #$invId");
                jsonResponse(['success' => true, 'message' => 'Invitation revoked.']);
            }

            case 'save_recurring': {
                $recId      = (int)($input['recurring_id'] ?? 0);
                $branchId   = (int)($input['branch_id'] ?? 0);
                $categoryId = (int)($input['category_id'] ?? 0);
                $title      = cleanInput($input['title'] ?? '');
                $vendor     = cleanInput($input['vendor_name'] ?? '');
                $amount     = round((float)($input['expected_amount'] ?? 0), 2);
                $freq       = in_array($input['frequency'] ?? '', ['weekly', 'monthly', 'quarterly', 'yearly'], true) ? $input['frequency'] : 'monthly';
                $nextDue    = cleanInput($input['next_due_date'] ?? '');
                $remDays    = max(0, min(30, (int)($input['reminder_days'] ?? 5)));

                if ($branchId <= 0 || $categoryId <= 0 || strlen($title) < 2 || $amount <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $nextDue)) {
                    jsonResponse(['success' => false, 'message' => 'Complete all recurring schedule details accurately.'], 422);
                }
                $brOwn = $pdo->prepare('SELECT id FROM branches WHERE id = ? AND business_id = ? LIMIT 1');
                $brOwn->execute([$branchId, $businessId]);
                $catOwn = $pdo->prepare('SELECT id FROM categories WHERE id = ? AND business_id = ? LIMIT 1');
                $catOwn->execute([$categoryId, $businessId]);
                if (!$brOwn->fetch() || !$catOwn->fetch()) {
                    jsonResponse(['success' => false, 'message' => 'Selected branch or category does not belong to your organization.'], 404);
                }

                if ($recId > 0) {
                    $pdo->prepare(
                        'UPDATE recurring_expenses SET branch_id = ?, category_id = ?, title = ?, vendor_name = ?, expected_amount = ?, frequency = ?, next_due_date = ?, reminder_days = ?
                         WHERE id = ? AND business_id = ?'
                    )->execute([$branchId, $categoryId, $title, $vendor ?: null, $amount, $freq, $nextDue, $remDays, $recId, $businessId]);
                } else {
                    $pdo->prepare(
                        'INSERT INTO recurring_expenses (business_id, branch_id, category_id, title, vendor_name, expected_amount, frequency, next_due_date, reminder_days, created_by)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                    )->execute([$businessId, $branchId, $categoryId, $title, $vendor ?: null, $amount, $freq, $nextDue, $remDays, $adminId]);
                }
                fhAudit($pdo, $businessId, $adminId, 'save_recurring', 'recurring', $recId ?: (int)$pdo->lastInsertId(), "Saved recurring schedule: $title");
                jsonResponse(['success' => true, 'message' => 'Recurring schedule saved.']);
            }

            case 'toggle_recurring': {
                $recId = (int)($input['recurring_id'] ?? 0);
                $stmt = $pdo->prepare('SELECT is_active FROM recurring_expenses WHERE id = ? AND business_id = ? LIMIT 1');
                $stmt->execute([$recId, $businessId]);
                $cur = $stmt->fetch();
                if (!$cur) {
                    jsonResponse(['success' => false, 'message' => 'Recurring schedule not found.'], 404);
                }
                $next = (int)$cur['is_active'] === 1 ? 0 : 1;
                $pdo->prepare('UPDATE recurring_expenses SET is_active = ? WHERE id = ? AND business_id = ?')->execute([$next, $recId, $businessId]);
                jsonResponse(['success' => true, 'message' => $next ? 'Recurring schedule resumed.' : 'Recurring schedule paused.']);
            }

            case 'save_category': {
                $catId = (int)($input['category_id'] ?? 0);
                $name  = cleanInput($input['name'] ?? '');
                $desc  = cleanInput($input['description'] ?? '');
                $color = cleanInput($input['color'] ?? '#6366f1');
                $icon  = cleanInput($input['icon'] ?? 'folder');

                if (strlen($name) < 2) {
                    jsonResponse(['success' => false, 'message' => 'Category name must be at least 2 characters.'], 422);
                }
                if (!preg_match('/^#[0-9a-fA-F]{6}$/', $color)) {
                    $color = '#6366f1';
                }

                if ($catId > 0) {
                    $chk = $pdo->prepare('SELECT id FROM categories WHERE id = ? AND business_id = ? LIMIT 1');
                    $chk->execute([$catId, $businessId]);
                    if (!$chk->fetch()) {
                        jsonResponse(['success' => false, 'message' => 'Category not found.'], 404);
                    }
                    $pdo->prepare('UPDATE categories SET name = ?, description = ?, color = ?, icon = ? WHERE id = ? AND business_id = ?')
                        ->execute([$name, $desc ?: null, $color, $icon ?: 'folder', $catId, $businessId]);
                    logActivity($pdo, $businessId, $adminId, 'update_category', 'category', $catId, $name);
                    jsonResponse(['success' => true, 'message' => 'Category updated.']);
                } else {
                    $dup = $pdo->prepare('SELECT id FROM categories WHERE business_id = ? AND name = ? LIMIT 1');
                    $dup->execute([$businessId, $name]);
                    if ($dup->fetch()) {
                        jsonResponse(['success' => false, 'message' => 'Category name already exists.'], 409);
                    }
                    $pdo->prepare('INSERT INTO categories (business_id, name, icon, color, description, is_active) VALUES (?, ?, ?, ?, ?, 1)')
                        ->execute([$businessId, $name, $icon ?: 'folder', $color, $desc ?: null]);
                    $newId = (int)$pdo->lastInsertId();
                    logActivity($pdo, $businessId, $adminId, 'create_category', 'category', $newId, $name);
                    jsonResponse(['success' => true, 'message' => 'Category created.']);
                }
            }

            case 'toggle_category': {
                $catId = (int)($input['category_id'] ?? 0);
                $stmt = $pdo->prepare('SELECT id, name, is_active FROM categories WHERE id = ? AND business_id = ? LIMIT 1');
                $stmt->execute([$catId, $businessId]);
                $cat = $stmt->fetch();
                if (!$cat) {
                    jsonResponse(['success' => false, 'message' => 'Category not found.'], 404);
                }
                $newState = (int)$cat['is_active'] === 1 ? 0 : 1;
                $pdo->prepare('UPDATE categories SET is_active = ? WHERE id = ? AND business_id = ?')->execute([$newState, $catId, $businessId]);
                logActivity($pdo, $businessId, $adminId, $newState ? 'activate_category' : 'deactivate_category', 'category', $catId, $cat['name']);
                jsonResponse(['success' => true, 'message' => 'Category ' . ($newState ? 'activated' : 'deactivated') . '.']);
            }

            case 'create_user': {
                $fullName = cleanInput($input['full_name'] ?? '');
                $username = cleanInput($input['username'] ?? '');
                $email    = cleanInput($input['email'] ?? '');
                $phone    = cleanInput($input['phone'] ?? '');
                $role     = cleanInput($input['role'] ?? 'branch_manager');
                $password = (string)($input['password'] ?? '');
                $branchId = isset($input['branch_id']) && $input['branch_id'] !== '' ? (int)$input['branch_id'] : null;

                if (!in_array($role, ['admin', 'branch_manager'], true)) {
                    $role = 'branch_manager';
                }
                if (strlen($fullName) < 2 || strlen($username) < 3 || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 8) {
                    jsonResponse(['success' => false, 'message' => 'Full name, username (3+ chars), valid email, and password (8+ chars) are required.'], 422);
                }

                $pdo->beginTransaction();
                $dup = $pdo->prepare('SELECT id FROM users WHERE username = ? OR email = ? LIMIT 1');
                $dup->execute([$username, $email]);
                if ($dup->fetch()) {
                    $pdo->rollBack();
                    jsonResponse(['success' => false, 'message' => 'Username or email already exists.'], 409);
                }

                if ($role === 'admin') {
                    $branchId = null;
                } elseif ($branchId !== null) {
                    $bChk = $pdo->prepare('SELECT id FROM branches WHERE id = ? AND business_id = ? LIMIT 1');
                    $bChk->execute([$branchId, $businessId]);
                    if (!$bChk->fetch()) {
                        $pdo->rollBack();
                        jsonResponse(['success' => false, 'message' => 'Selected branch not found.'], 404);
                    }
                }

                $ins = $pdo->prepare(
                    'INSERT INTO users (business_id, username, email, password, full_name, role, branch_id, phone, is_active)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1)'
                );
                $ins->execute([$businessId, $username, $email, fhHashPassword($password), $fullName, $role, $branchId, $phone ?: null]);
                $newUserId = (int)$pdo->lastInsertId();

                if ($branchId !== null) {
                    $pdo->prepare('UPDATE branches SET manager_id = ? WHERE id = ? AND business_id = ?')->execute([$newUserId, $branchId, $businessId]);
                    createNotification($pdo, $businessId, $newUserId, 'Welcome to Finance Hub', 'Your branch manager account has been created and assigned.', 'info', 'user', $newUserId);
                }

                logActivity($pdo, $businessId, $adminId, 'create_user', 'user', $newUserId, "Created $role: $username");
                $pdo->commit();

                jsonResponse(['success' => true, 'message' => 'User account created successfully.']);
            }

            case 'update_user': {
                $targetId = (int)($input['user_id'] ?? 0);
                $fullName = cleanInput($input['full_name'] ?? '');
                $email    = cleanInput($input['email'] ?? '');
                $phone    = cleanInput($input['phone'] ?? '');
                $branchId = isset($input['branch_id']) && $input['branch_id'] !== '' ? (int)$input['branch_id'] : null;
                $newPass  = (string)($input['password'] ?? '');

                if ($targetId <= 0 || strlen($fullName) < 2 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    jsonResponse(['success' => false, 'message' => 'Valid user details are required.'], 422);
                }

                $pdo->beginTransaction();
                $uStmt = $pdo->prepare('SELECT id, role, branch_id FROM users WHERE id = ? AND business_id = ? FOR UPDATE');
                $uStmt->execute([$targetId, $businessId]);
                $target = $uStmt->fetch();
                if (!$target) {
                    $pdo->rollBack();
                    jsonResponse(['success' => false, 'message' => 'User not found.'], 404);
                }

                $dup = $pdo->prepare('SELECT id FROM users WHERE email = ? AND id <> ? LIMIT 1');
                $dup->execute([$email, $targetId]);
                if ($dup->fetch()) {
                    $pdo->rollBack();
                    jsonResponse(['success' => false, 'message' => 'Email is already in use by another account.'], 409);
                }

                if ($target['role'] === 'admin') {
                    $branchId = null;
                } elseif ($branchId !== null) {
                    $bChk = $pdo->prepare('SELECT id FROM branches WHERE id = ? AND business_id = ? LIMIT 1');
                    $bChk->execute([$branchId, $businessId]);
                    if (!$bChk->fetch()) {
                        $pdo->rollBack();
                        jsonResponse(['success' => false, 'message' => 'Selected branch not found.'], 404);
                    }
                    $pdo->prepare('UPDATE branches SET manager_id = NULL WHERE business_id = ? AND manager_id = ? AND id <> ?')->execute([$businessId, $targetId, $branchId]);
                    $pdo->prepare('UPDATE branches SET manager_id = ? WHERE id = ? AND business_id = ?')->execute([$targetId, $branchId, $businessId]);
                } else {
                    $pdo->prepare('UPDATE branches SET manager_id = NULL WHERE business_id = ? AND manager_id = ?')->execute([$businessId, $targetId]);
                }

                if ($newPass !== '') {
                    if (strlen($newPass) < 8) {
                        $pdo->rollBack();
                        jsonResponse(['success' => false, 'message' => 'New password must be at least 8 characters.'], 422);
                    }
                    $pdo->prepare('UPDATE users SET full_name = ?, email = ?, phone = ?, branch_id = ?, password = ? WHERE id = ? AND business_id = ?')
                        ->execute([$fullName, $email, $phone ?: null, $branchId, fhHashPassword($newPass), $targetId, $businessId]);
                    fhRevokeAllUserSessions($pdo, $targetId);
                } else {
                    $pdo->prepare('UPDATE users SET full_name = ?, email = ?, phone = ?, branch_id = ? WHERE id = ? AND business_id = ?')
                        ->execute([$fullName, $email, $phone ?: null, $branchId, $targetId, $businessId]);
                }

                logActivity($pdo, $businessId, $adminId, 'update_user', 'user', $targetId, 'Updated user ' . $fullName);
                $pdo->commit();

                jsonResponse(['success' => true, 'message' => 'User updated successfully.']);
            }

            case 'toggle_user': {
                $targetId = (int)($input['user_id'] ?? 0);
                if ($targetId === $adminId) {
                    jsonResponse(['success' => false, 'message' => 'You cannot deactivate your own active admin account.'], 422);
                }
                $uStmt = $pdo->prepare('SELECT id, full_name, is_active FROM users WHERE id = ? AND business_id = ? LIMIT 1');
                $uStmt->execute([$targetId, $businessId]);
                $target = $uStmt->fetch();
                if (!$target) {
                    jsonResponse(['success' => false, 'message' => 'User not found.'], 404);
                }
                $newState = (int)$target['is_active'] === 1 ? 0 : 1;
                $pdo->prepare('UPDATE users SET is_active = ? WHERE id = ? AND business_id = ?')->execute([$newState, $targetId, $businessId]);
                if ($newState === 0) {
                    fhRevokeAllUserSessions($pdo, $targetId);
                }
                logActivity($pdo, $businessId, $adminId, $newState ? 'activate_user' : 'deactivate_user', 'user', $targetId, $target['full_name']);
                jsonResponse(['success' => true, 'message' => 'User ' . ($newState ? 'activated' : 'deactivated') . '.']);
            }

            case 'update_profile': {
                $fullName = cleanInput($input['full_name'] ?? '');
                $email    = cleanInput($input['email'] ?? '');
                $phone    = cleanInput($input['phone'] ?? '');
                $bizName  = cleanInput($input['business_name'] ?? '');
                $bizLoc   = cleanInput($input['business_location'] ?? '');
                $bizType  = cleanInput($input['business_type'] ?? '');
                $bizPhone = cleanInput($input['business_phone'] ?? '');
                $bizEmail = cleanInput($input['business_email'] ?? '');
                $curPass  = (string)($input['current_password'] ?? '');
                $newPass  = (string)($input['new_password'] ?? '');

                if (strlen($fullName) < 2 || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($bizName) < 2 || strlen($bizLoc) < 2) {
                    jsonResponse(['success' => false, 'message' => 'Full name, valid email, business name, and location are required.'], 422);
                }

                $dup = $pdo->prepare('SELECT id FROM users WHERE email = ? AND id <> ? LIMIT 1');
                $dup->execute([$email, $adminId]);
                if ($dup->fetch()) {
                    jsonResponse(['success' => false, 'message' => 'Email address is already used by another user.'], 409);
                }

                $pdo->beginTransaction();

                if ($newPass !== '') {
                    if (strlen($newPass) < 8) {
                        $pdo->rollBack();
                        jsonResponse(['success' => false, 'message' => 'New password must be at least 8 characters.'], 422);
                    }
                    $pChk = $pdo->prepare('SELECT password FROM users WHERE id = ? LIMIT 1');
                    $pChk->execute([$adminId]);
                    $pRow = $pChk->fetch();
                    if (!$pRow || !password_verify($curPass, $pRow['password'])) {
                        $pdo->rollBack();
                        jsonResponse(['success' => false, 'message' => 'Current password is incorrect.'], 422);
                    }
                    $pdo->prepare('UPDATE users SET full_name = ?, email = ?, phone = ?, password = ? WHERE id = ?')
                        ->execute([$fullName, $email, $phone ?: null, fhHashPassword($newPass), $adminId]);
                    $oldSid = session_id();
                    fhRevokeOtherSessions($pdo, $adminId, $oldSid);
                    session_regenerate_id(true);
                    fhRevokeSession($pdo, $oldSid);
                    fhRegisterUserSession($pdo, $adminId, $businessId, (int)($user['session_timeout_min'] ?? 60));
                } else {
                    $pdo->prepare('UPDATE users SET full_name = ?, email = ?, phone = ? WHERE id = ?')
                        ->execute([$fullName, $email, $phone ?: null, $adminId]);
                }

                $pdo->prepare(
                    'UPDATE businesses SET name = ?, location = ?, business_type = ?, phone = ?, email = ? WHERE id = ?'
                )->execute([$bizName, $bizLoc, $bizType ?: null, $bizPhone ?: null, $bizEmail ?: null, $businessId]);

                logActivity($pdo, $businessId, $adminId, 'update_profile', 'business', $businessId, 'Updated admin & business settings');
                $pdo->commit();

                jsonResponse(['success' => true, 'message' => 'Profile and business settings updated.']);
            }

            case 'mark_notifications_read': {
                $notifId = (int)($input['notification_id'] ?? 0);
                if ($notifId > 0) {
                    $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ? AND business_id = ?')
                        ->execute([$notifId, $adminId, $businessId]);
                } else {
                    $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = ? AND business_id = ?')
                        ->execute([$adminId, $businessId]);
                }
                jsonResponse(['success' => true, 'message' => 'Notifications marked as read.']);
            }

            default:
                jsonResponse(['success' => false, 'message' => 'Unknown action.'], 400);
        }
    }

    jsonResponse(['success' => false, 'message' => 'Method not allowed.'], 405);
} catch (Throwable $e) {
    if ($pdo && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('[FinanceHub Admin API Error] ' . $e->getMessage());
    jsonResponse(['success' => false, 'message' => 'An unexpected server error occurred.'], 500);
}
