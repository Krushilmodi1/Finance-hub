<?php
/**
 * Branch Manager REST API Endpoint
 * Strictly isolated to the manager's own business and assigned branch.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/insights.php';

$user = requireApiAuth($pdo, 'branch_manager');
$businessId = (int)$user['business_id'];
$managerId  = (int)$user['id'];
$branchId   = $user['branch_id'] !== null ? (int)$user['branch_id'] : null;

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

        $search    = cleanInput($_GET['search'] ?? '');
        $status    = cleanInput($_GET['status'] ?? '');
        $catFilter = filter_input(INPUT_GET, 'category_id', FILTER_VALIDATE_INT) ?: 0;
        $fromDate  = cleanInput($_GET['from_date'] ?? '');
        $toDate    = cleanInput($_GET['to_date'] ?? '');

        $branch = null;
        if ($branchId !== null) {
            $bStmt = $pdo->prepare(
                'SELECT id, name, code, city, state, address, phone, monthly_budget, warning_threshold, is_active
                 FROM branches WHERE id = ? AND business_id = ? LIMIT 1'
            );
            $bStmt->execute([$branchId, $businessId]);
            $branch = $bStmt->fetch() ?: null;
        }

        // Notifications are always accessible to the manager
        $nStmt = $pdo->prepare(
            "SELECT id, title, message, type, related_type, related_id, is_read, created_at
             FROM notifications
             WHERE business_id = ? AND user_id = ?
             ORDER BY created_at DESC LIMIT 30"
        );
        $nStmt->execute([$businessId, $managerId]);
        $notifications = $nStmt->fetchAll();
        $unreadCount = 0;
        foreach ($notifications as $n) {
            if ((int)$n['is_read'] === 0) {
                $unreadCount++;
            }
        }

        if (!$branch || (int)$branch['is_active'] !== 1) {
            jsonResponse([
                'success'         => true,
                'branch_verified' => false,
                'branch_inactive' => $branch && (int)$branch['is_active'] !== 1,
                'business'        => ['name' => $user['business_name'], 'currency_symbol' => $user['currency_symbol']],
                'user'            => [
                    'id'        => $managerId,
                    'full_name' => $user['full_name'],
                    'username'  => $user['username'],
                    'email'     => $user['email'],
                    'phone'     => $user['phone'],
                    'role'      => $user['role'],
                ],
                'notifications'   => $notifications,
                'unread_count'    => $unreadCount,
            ]);
        }

        $metrics = getBranchBudgetMetrics($pdo, $businessId, $branchId, $month, $year);
        $lifeStmt = $pdo->prepare(
            "SELECT COALESCE(SUM(amount), 0) FROM expenses WHERE business_id = ? AND branch_id = ? AND status = 'approved'"
        );
        $lifeStmt->execute([$businessId, $branchId]);
        $metrics['lifetime_approved'] = round((float)($lifeStmt->fetchColumn() ?: 0), 2);

        // Active categories for submission & filtering
        $catStmt = $pdo->prepare(
            'SELECT id, name, icon, color FROM categories WHERE business_id = ? AND is_active = 1 ORDER BY name ASC'
        );
        $catStmt->execute([$businessId]);
        $categories = $catStmt->fetchAll();

        // Monthly trend for THIS branch only
        $trendStmt = $pdo->prepare(
            "SELECT MONTH(expense_date) AS m,
                    COALESCE(SUM(CASE WHEN status = 'approved' THEN amount ELSE 0 END), 0) AS approved_amt,
                    COALESCE(SUM(CASE WHEN status = 'pending' THEN amount ELSE 0 END), 0) AS pending_amt
             FROM expenses
             WHERE business_id = ? AND branch_id = ? AND YEAR(expense_date) = ?
             GROUP BY MONTH(expense_date)"
        );
        $trendStmt->execute([$businessId, $branchId, $year]);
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
            ];
        }

        // Branch expenses (strictly scoped to business_id & branch_id)
        $expSql = "SELECT e.id, e.category_id, e.amount, e.description, e.vendor_name, e.notes, e.notes_enc,
                          e.receipt_path, e.receipt_filename, e.receipt_hash,
                          e.status, e.rejection_reason, e.expense_date, e.approval_date, e.parent_expense_id, e.created_at,
                          c.name AS category_name, c.color AS category_color,
                          u.full_name AS submitted_by_name,
                          au.full_name AS approved_by_name
                   FROM expenses e
                   INNER JOIN categories c ON c.id = e.category_id
                   INNER JOIN users u ON u.id = e.submitted_by
                   LEFT JOIN users au ON au.id = e.approved_by
                   WHERE e.business_id = ? AND e.branch_id = ?";
        $expParams = [$businessId, $branchId];

        if (in_array($status, ['draft', 'pending', 'approved', 'rejected', 'cancelled'], true)) {
            $expSql .= ' AND e.status = ?';
            $expParams[] = $status;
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
            $expSql .= ' AND (e.description LIKE ? OR e.vendor_name LIKE ? OR c.name LIKE ?)';
            $like = '%' . $search . '%';
            array_push($expParams, $like, $like, $like);
        }

        $expSql .= ' ORDER BY e.expense_date DESC, e.id DESC LIMIT 250';
        $eStmt = $pdo->prepare($expSql);
        $eStmt->execute($expParams);
        $expensesRaw = $eStmt->fetchAll();

        // Batch fetch recorded status history for branch expenses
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

        $expenses = array_map(static function ($e) use ($pdo, $businessId, $branchId, $histMap) {
            $eId = (int)$e['id'];
            $decryptedNotes = !empty($e['notes_enc']) ? fhDecryptString((string)$e['notes_enc']) : ($e['notes'] ?? null);
            unset($e['notes_enc']);
            $e['notes'] = $decryptedNotes;
            $e['status_history'] = $histMap[$eId] ?? [];
            $e['warnings'] = ($e['status'] === 'pending' || $e['status'] === 'draft')
                ? fhCheckPotentialDuplicateAndAnomaly(
                    $pdo,
                    $businessId,
                    $branchId,
                    (int)$e['category_id'],
                    (float)$e['amount'],
                    (string)$e['expense_date'],
                    $e['vendor_name'] ?? null,
                    $e['receipt_hash'] ?? null,
                    $eId
                )
                : [];
            return $e;
        }, $expensesRaw);

        // Upcoming recurring schedules for this branch
        $recStmt = $pdo->prepare(
            "SELECT r.id, r.title, r.vendor_name, r.expected_amount, r.frequency, r.next_due_date, r.reminder_days, r.category_id, c.name AS category_name
             FROM recurring_expenses r
             INNER JOIN categories c ON c.id = r.category_id
             WHERE r.business_id = ? AND r.branch_id = ? AND r.is_active = 1
             ORDER BY r.next_due_date ASC LIMIT 20"
        );
        $recStmt->execute([$businessId, $branchId]);
        $recurringExpenses = $recStmt->fetchAll();

        $userPrefs = !empty($user['preferences_json']) ? json_decode((string)$user['preferences_json'], true) : [];
        $secPrefs = !empty($user['security_prefs_json']) ? json_decode((string)$user['security_prefs_json'], true) : [];
        jsonResponse([
            'success'           => true,
            'branch_verified'   => true,
            'business'          => [
                'name'              => $user['business_name'],
                'currency_symbol'   => $user['currency_symbol'],
                'copy_deterrence'   => (int)($user['copy_deterrence'] ?? 0) === 1,
                'watermark_enabled' => (int)($user['watermark_enabled'] ?? 0) === 1,
            ],
            'user'              => [
                'id'               => $managerId,
                'full_name'        => $user['full_name'],
                'username'         => $user['username'],
                'email'            => $user['email'],
                'phone'            => $user['phone'],
                'role'             => $user['role'],
                'auto_privacy_min' => is_array($secPrefs) ? (int)($secPrefs['auto_privacy_min'] ?? 0) : 0,
                'preferences'      => is_array($userPrefs) ? $userPrefs : [],
            ],
            'branch'             => $branch,
            'period'             => ['month' => $month, 'year' => $year],
            'metrics'            => $metrics,
            'monthly_trend'      => $monthlyTrend,
            'categories'         => $categories,
            'expenses'           => $expenses,
            'recurring_expenses' => $recurringExpenses,
            'notifications'      => $notifications,
            'unread_count'       => $unreadCount,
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
            case 'verify_branch': {
                $branchCode = strtoupper(cleanInput($input['branch_code'] ?? ''));
                if ($branchCode === '') {
                    jsonResponse(['success' => false, 'message' => 'Please enter your Branch Key.'], 422);
                }

                $pdo->beginTransaction();
                $bStmt = $pdo->prepare(
                    'SELECT id, name, code, manager_id, is_active FROM branches WHERE code = ? AND business_id = ? FOR UPDATE'
                );
                $bStmt->execute([$branchCode, $businessId]);
                $branch = $bStmt->fetch();

                if (!$branch) {
                    $pdo->rollBack();
                    jsonResponse(['success' => false, 'message' => 'Invalid Branch Key for your organization.'], 404);
                }
                if ((int)$branch['is_active'] !== 1) {
                    $pdo->rollBack();
                    jsonResponse(['success' => false, 'message' => 'This branch is currently deactivated. Contact your administrator.'], 403);
                }
                if ($branch['manager_id'] !== null && (int)$branch['manager_id'] !== $managerId) {
                    $pdo->rollBack();
                    jsonResponse(['success' => false, 'message' => 'This branch is already assigned to another manager.'], 409);
                }

                $pdo->prepare('UPDATE users SET branch_id = ? WHERE id = ? AND business_id = ?')->execute([(int)$branch['id'], $managerId, $businessId]);
                $pdo->prepare('UPDATE branches SET manager_id = ? WHERE id = ?')->execute([$managerId, (int)$branch['id']]);
                $_SESSION['branch_id'] = (int)$branch['id'];

                logActivity($pdo, $businessId, $managerId, 'verify_branch', 'branch', (int)$branch['id'], 'Connected to ' . $branch['name']);
                $pdo->commit();

                jsonResponse(['success' => true, 'message' => 'Connected to ' . $branch['name'] . ' (' . $branch['code'] . ').']);
            }

            case 'submit_expense': {
                if ($branchId === null) {
                    jsonResponse(['success' => false, 'message' => 'You must be connected to an active branch before submitting expenses.'], 403);
                }

                $bChk = $pdo->prepare('SELECT id, name, is_active FROM branches WHERE id = ? AND business_id = ? LIMIT 1');
                $bChk->execute([$branchId, $businessId]);
                $branch = $bChk->fetch();
                if (!$branch || (int)$branch['is_active'] !== 1) {
                    jsonResponse(['success' => false, 'message' => 'Your assigned branch is inactive. Contact your administrator.'], 403);
                }

                $amount     = round((float)($input['amount'] ?? 0), 2);
                $categoryId = (int)($input['category_id'] ?? 0);
                $expDate    = cleanInput($input['expense_date'] ?? '');
                $desc       = cleanInput($input['description'] ?? '');
                $vendor     = cleanInput($input['vendor_name'] ?? '');
                $notes      = cleanInput($input['notes'] ?? '');
                $submitMode = ($input['submit_mode'] ?? 'pending') === 'draft' ? 'draft' : 'pending';
                $parentId   = !empty($input['parent_expense_id']) ? (int)$input['parent_expense_id'] : null;

                if ($amount <= 0 || $amount > 999999999.99) {
                    jsonResponse(['success' => false, 'message' => 'Please enter a valid positive amount.'], 422);
                }
                if ($categoryId <= 0) {
                    jsonResponse(['success' => false, 'message' => 'Please select an expense category.'], 422);
                }
                if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $expDate) || !strtotime($expDate)) {
                    jsonResponse(['success' => false, 'message' => 'Please select a valid expense date.'], 422);
                }
                if (strlen($desc) < 3) {
                    jsonResponse(['success' => false, 'message' => 'Please enter a description (at least 3 characters).'], 422);
                }

                $cChk = $pdo->prepare('SELECT id, name FROM categories WHERE id = ? AND business_id = ? AND is_active = 1 LIMIT 1');
                $cChk->execute([$categoryId, $businessId]);
                $category = $cChk->fetch();
                if (!$category) {
                    jsonResponse(['success' => false, 'message' => 'Invalid or inactive category selected.'], 422);
                }

                if ($parentId !== null) {
                    $pChk = $pdo->prepare('SELECT id FROM expenses WHERE id = ? AND business_id = ? AND branch_id = ? LIMIT 1');
                    $pChk->execute([$parentId, $businessId, $branchId]);
                    if (!$pChk->fetch()) {
                        $parentId = null;
                    }
                }

                $uploadRes = validateReceiptUpload($_FILES['receipt'] ?? ['error' => UPLOAD_ERR_NO_FILE]);
                if (!$uploadRes['ok']) {
                    jsonResponse(['success' => false, 'message' => $uploadRes['message']], 422);
                }

                $notesEnc = null;
                if ($notes !== '') {
                    $notesEnc = fhEncryptString($notes);
                    if ($notesEnc === null) {
                        jsonResponse(['success' => false, 'message' => 'Encryption service unavailable for confidential notes.'], 500);
                    }
                }
                $notesPlainFallback = null;

                $warnings = fhCheckPotentialDuplicateAndAnomaly(
                    $pdo,
                    $businessId,
                    $branchId,
                    $categoryId,
                    $amount,
                    $expDate,
                    $vendor ?: null,
                    $uploadRes['has_file'] ? ($uploadRes['receipt_hash'] ?? null) : null
                );

                $pdo->beginTransaction();
                // Prevent accidental rapid duplicate double-submissions within 20 seconds
                $dupSub = $pdo->prepare(
                    'SELECT id FROM expenses
                     WHERE business_id = ? AND branch_id = ? AND category_id = ? AND submitted_by = ?
                       AND amount = ? AND expense_date = ? AND description = ?
                       AND created_at >= DATE_SUB(NOW(), INTERVAL 20 SECOND)
                     LIMIT 1 FOR UPDATE'
                );
                $dupSub->execute([$businessId, $branchId, $categoryId, $managerId, $amount, $expDate, $desc]);
                $dupRow = $dupSub->fetch();
                if ($dupRow) {
                    $pdo->rollBack();
                    jsonResponse(['success' => false, 'message' => 'Duplicate submission detected: claim #' . $dupRow['id'] . ' was already recorded.'], 409);
                }
                $ins = $pdo->prepare(
                    "INSERT INTO expenses (business_id, branch_id, category_id, submitted_by, amount, description, vendor_name, notes, notes_enc, receipt_path, receipt_filename, receipt_mime, receipt_hash, is_encrypted, enc_meta_json, status, expense_date, parent_expense_id)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
                );
                $ins->execute([
                    $businessId,
                    $branchId,
                    $categoryId,
                    $managerId,
                    $amount,
                    $desc,
                    $vendor ?: null,
                    $notesPlainFallback,
                    $notesEnc,
                    $uploadRes['has_file'] ? $uploadRes['receipt_path'] : null,
                    $uploadRes['has_file'] ? $uploadRes['receipt_filename'] : null,
                    $uploadRes['has_file'] ? $uploadRes['receipt_mime'] : null,
                    $uploadRes['has_file'] ? ($uploadRes['receipt_hash'] ?? null) : null,
                    $uploadRes['has_file'] ? (int)($uploadRes['is_encrypted'] ?? 0) : 0,
                    $uploadRes['has_file'] ? ($uploadRes['enc_meta_json'] ?? null) : null,
                    $submitMode,
                    $expDate,
                    $parentId,
                ]);
                $expenseId = (int)$pdo->lastInsertId();

                recordExpenseStatusHistory($pdo, $businessId, $expenseId, null, $submitMode, $managerId, $submitMode === 'draft' ? 'Saved draft expense' : 'Submitted claim for approval');

                if ($submitMode === 'pending') {
                    $sym = $user['currency_symbol'] ?: '₹';
                    notifyBusinessAdmins(
                        $pdo,
                        $businessId,
                        'New Expense Request',
                        $user['full_name'] . ' (' . $branch['name'] . ') submitted ' . formatCurrency($amount, $sym) . ' for ' . $category['name'] . '.',
                        'warning',
                        'expense',
                        $expenseId
                    );
                }
                fhAudit($pdo, $businessId, $managerId, $submitMode === 'draft' ? 'save_draft_expense' : 'submit_expense', 'expense', $expenseId, ($submitMode === 'draft' ? 'Draft #' : 'Submitted #') . $expenseId . ' (' . $amount . ')');
                $pdo->commit();

                jsonResponse([
                    'success'    => true,
                    'message'    => $submitMode === 'draft' ? "Expense #$expenseId saved as draft." : "Expense #$expenseId submitted for approval.",
                    'expense_id' => $expenseId,
                    'status'     => $submitMode,
                    'warnings'   => $warnings,
                ]);
            }

            case 'update_expense': {
                if ($branchId === null) {
                    jsonResponse(['success' => false, 'message' => 'No branch assigned.'], 403);
                }
                $expenseId  = (int)($input['expense_id'] ?? 0);
                $amount     = round((float)($input['amount'] ?? 0), 2);
                $categoryId = (int)($input['category_id'] ?? 0);
                $expDate    = cleanInput($input['expense_date'] ?? '');
                $desc       = cleanInput($input['description'] ?? '');
                $vendor     = cleanInput($input['vendor_name'] ?? '');
                $notes      = cleanInput($input['notes'] ?? '');
                $submitMode = ($input['submit_mode'] ?? 'pending') === 'draft' ? 'draft' : 'pending';

                if ($expenseId <= 0 || $amount <= 0 || $categoryId <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $expDate) || strlen($desc) < 3) {
                    jsonResponse(['success' => false, 'message' => 'Please complete all required expense fields accurately.'], 422);
                }
                $cChk = $pdo->prepare('SELECT id FROM categories WHERE id = ? AND business_id = ? AND is_active = 1 LIMIT 1');
                $cChk->execute([$categoryId, $businessId]);
                if (!$cChk->fetch()) {
                    jsonResponse(['success' => false, 'message' => 'Invalid or inactive category selected.'], 422);
                }

                $pdo->beginTransaction();
                $stmt = $pdo->prepare('SELECT * FROM expenses WHERE id = ? AND business_id = ? AND branch_id = ? AND submitted_by = ? FOR UPDATE');
                $stmt->execute([$expenseId, $businessId, $branchId, $managerId]);
                $existing = $stmt->fetch();
                if (!$existing) {
                    $pdo->rollBack();
                    jsonResponse(['success' => false, 'message' => 'Expense record not found.'], 404);
                }
                if (!in_array($existing['status'], ['draft', 'rejected'], true)) {
                    $pdo->rollBack();
                    jsonResponse(['success' => false, 'message' => 'Only draft or rejected expenses can be edited or resubmitted.'], 409);
                }

                $uploadRes = validateReceiptUpload($_FILES['receipt'] ?? ['error' => UPLOAD_ERR_NO_FILE]);
                if (!$uploadRes['ok']) {
                    $pdo->rollBack();
                    jsonResponse(['success' => false, 'message' => $uploadRes['message']], 422);
                }

                $notesEnc = null;
                if ($notes !== '') {
                    $notesEnc = fhEncryptString($notes);
                    if ($notesEnc === null) {
                        $pdo->rollBack();
                        jsonResponse(['success' => false, 'message' => 'Encryption service unavailable for confidential notes.'], 500);
                    }
                }
                $rPath = $uploadRes['has_file'] ? $uploadRes['receipt_path'] : $existing['receipt_path'];
                $rName = $uploadRes['has_file'] ? $uploadRes['receipt_filename'] : $existing['receipt_filename'];
                $rMime = $uploadRes['has_file'] ? $uploadRes['receipt_mime'] : $existing['receipt_mime'];
                $rHash = $uploadRes['has_file'] ? ($uploadRes['receipt_hash'] ?? null) : $existing['receipt_hash'];
                $rEnc  = $uploadRes['has_file'] ? (int)($uploadRes['is_encrypted'] ?? 0) : (int)$existing['is_encrypted'];
                $rMeta = $uploadRes['has_file'] ? ($uploadRes['enc_meta_json'] ?? null) : $existing['enc_meta_json'];

                $upd = $pdo->prepare(
                    'UPDATE expenses SET category_id = ?, amount = ?, description = ?, vendor_name = ?, notes_enc = ?,
                                         receipt_path = ?, receipt_filename = ?, receipt_mime = ?, receipt_hash = ?, is_encrypted = ?, enc_meta_json = ?,
                                         status = ?, rejection_reason = NULL, expense_date = ?
                     WHERE id = ? AND business_id = ?'
                );
                $upd->execute([$categoryId, $amount, $desc, $vendor ?: null, $notesEnc, $rPath, $rName, $rMime, $rHash, $rEnc, $rMeta, $submitMode, $expDate, $expenseId, $businessId]);

                recordExpenseStatusHistory($pdo, $businessId, $expenseId, $existing['status'], $submitMode, $managerId, $existing['status'] === 'rejected' ? 'Resubmitted corrected claim' : 'Updated draft claim');
                if ($submitMode === 'pending') {
                    notifyBusinessAdmins($pdo, $businessId, 'Resubmitted Expense Request', $user['full_name'] . ' submitted/updated claim #' . $expenseId . '.', 'info', 'expense', $expenseId);
                }
                fhAudit($pdo, $businessId, $managerId, 'resubmit_expense', 'expense', $expenseId, 'Updated #' . $expenseId . ' -> ' . $submitMode);
                $pdo->commit();

                jsonResponse(['success' => true, 'message' => $submitMode === 'draft' ? "Draft #$expenseId updated." : "Expense #$expenseId submitted for review."]);
            }

            case 'cancel_expense': {
                if ($branchId === null) {
                    jsonResponse(['success' => false, 'message' => 'No branch assigned.'], 403);
                }
                $expenseId = (int)($input['expense_id'] ?? 0);
                if ($expenseId <= 0) {
                    jsonResponse(['success' => false, 'message' => 'Invalid expense ID.'], 400);
                }

                $pdo->beginTransaction();
                $stmt = $pdo->prepare(
                    'SELECT id, status, receipt_path FROM expenses
                     WHERE id = ? AND business_id = ? AND branch_id = ? AND submitted_by = ? FOR UPDATE'
                );
                $stmt->execute([$expenseId, $businessId, $branchId, $managerId]);
                $exp = $stmt->fetch();

                if (!$exp) {
                    $pdo->rollBack();
                    jsonResponse(['success' => false, 'message' => 'Expense not found.'], 404);
                }
                if (!in_array($exp['status'], ['pending', 'draft'], true)) {
                    $pdo->rollBack();
                    jsonResponse(['success' => false, 'message' => 'Only pending or draft expenses can be cancelled.'], 409);
                }

                $pdo->prepare("UPDATE expenses SET status = 'cancelled' WHERE id = ? AND business_id = ?")->execute([$expenseId, $businessId]);
                recordExpenseStatusHistory($pdo, $businessId, $expenseId, $exp['status'], 'cancelled', $managerId, 'Withdrawn by branch manager');
                fhAudit($pdo, $businessId, $managerId, 'cancel_expense', 'expense', $expenseId, 'Cancelled expense #' . $expenseId);
                $pdo->commit();

                jsonResponse(['success' => true, 'message' => 'Expense #' . $expenseId . ' cancelled cleanly.']);
            }

            case 'update_profile': {
                $fullName = cleanInput($input['full_name'] ?? '');
                $email    = cleanInput($input['email'] ?? '');
                $phone    = cleanInput($input['phone'] ?? '');
                $curPass  = (string)($input['current_password'] ?? '');
                $newPass  = (string)($input['new_password'] ?? '');

                if (strlen($fullName) < 2 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    jsonResponse(['success' => false, 'message' => 'Valid full name and email are required.'], 422);
                }

                $dup = $pdo->prepare('SELECT id FROM users WHERE email = ? AND id <> ? LIMIT 1');
                $dup->execute([$email, $managerId]);
                if ($dup->fetch()) {
                    jsonResponse(['success' => false, 'message' => 'Email address is already used by another account.'], 409);
                }

                if ($newPass !== '') {
                    if (strlen($newPass) < 8) {
                        jsonResponse(['success' => false, 'message' => 'New password must be at least 8 characters.'], 422);
                    }
                    $pChk = $pdo->prepare('SELECT password FROM users WHERE id = ? LIMIT 1');
                    $pChk->execute([$managerId]);
                    $pRow = $pChk->fetch();
                    if (!$pRow || !password_verify($curPass, $pRow['password'])) {
                        jsonResponse(['success' => false, 'message' => 'Current password is incorrect.'], 422);
                    }
                    $pdo->prepare('UPDATE users SET full_name = ?, email = ?, phone = ?, password = ? WHERE id = ? AND business_id = ?')
                        ->execute([$fullName, $email, $phone ?: null, fhHashPassword($newPass), $managerId, $businessId]);
                    $oldSid = session_id();
                    fhRevokeOtherSessions($pdo, $managerId, $oldSid);
                    session_regenerate_id(true);
                    fhRevokeSession($pdo, $oldSid);
                    fhRegisterUserSession($pdo, $managerId, $businessId, (int)($user['session_timeout_min'] ?? 60));
                } else {
                    $pdo->prepare('UPDATE users SET full_name = ?, email = ?, phone = ? WHERE id = ? AND business_id = ?')
                        ->execute([$fullName, $email, $phone ?: null, $managerId, $businessId]);
                }

                logActivity($pdo, $businessId, $managerId, 'update_profile', 'user', $managerId, 'Updated manager profile');
                jsonResponse(['success' => true, 'message' => 'Profile updated successfully.']);
            }

            case 'mark_notifications_read': {
                $notifId = (int)($input['notification_id'] ?? 0);
                if ($notifId > 0) {
                    $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ? AND business_id = ?')
                        ->execute([$notifId, $managerId, $businessId]);
                } else {
                    $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = ? AND business_id = ?')
                        ->execute([$managerId, $businessId]);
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
    error_log('[FinanceHub Manager API Error] ' . $e->getMessage());
    jsonResponse(['success' => false, 'message' => 'An unexpected server error occurred.'], 500);
}
