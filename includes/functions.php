<?php
/**
 * Shared Business Logic, Formatting & Financial Calculations
 * Finance Hub
 */

declare(strict_types=1);

function e(?string $value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function cleanInput(?string $value): string {
    return trim(strip_tags((string)$value));
}

function formatCurrency(float|int|string $amount, string $symbol = '₹'): string {
    return $symbol . number_format((float)$amount, 2);
}

function formatDate(?string $date): string {
    if (empty($date)) {
        return '-';
    }
    $ts = strtotime($date);
    return $ts ? date('d M Y', $ts) : $date;
}

function getStatusBadge(string $status): string {
    $badges = [
        'draft'     => '<span class="badge badge-info">Draft</span>',
        'pending'   => '<span class="badge badge-warning">Pending</span>',
        'approved'  => '<span class="badge badge-success">Approved</span>',
        'rejected'  => '<span class="badge badge-danger">Rejected</span>',
        'cancelled' => '<span class="badge badge-info">Cancelled</span>',
    ];
    return $badges[$status] ?? '<span class="badge">' . e($status) . '</span>';
}

function generateUniqueBranchCode(PDO $pdo): string {
    $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    for ($attempt = 0; $attempt < 25; $attempt++) {
        $suffix = '';
        for ($i = 0; $i < 4; $i++) {
            $suffix .= $chars[random_int(0, strlen($chars) - 1)];
        }
        $code = 'BR-' . $suffix;
        $stmt = $pdo->prepare('SELECT id FROM branches WHERE code = ? LIMIT 1');
        $stmt->execute([$code]);
        if (!$stmt->fetch()) {
            return $code;
        }
    }
    return 'BR-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
}

function seedDefaultCategories(PDO $pdo, int $businessId): void {
    $defaults = [
        ['Office Supplies', 'briefcase', '#6366f1', 'Stationery, printing, office equipment'],
        ['Travel & Transport', 'plane', '#f59e0b', 'Business travel, fuel, transport costs'],
        ['Utilities', 'zap', '#10b981', 'Electricity, water, internet, phone bills'],
        ['Rent & Maintenance', 'home', '#ef4444', 'Office rent, repairs, maintenance'],
        ['Salaries & Wages', 'users', '#8b5cf6', 'Employee salaries, wages, bonuses'],
        ['Marketing', 'trending-up', '#ec4899', 'Advertising, promotions, events'],
        ['IT & Software', 'monitor', '#06b6d4', 'Software licenses, hardware, IT services'],
        ['Miscellaneous', 'more-horizontal', '#64748b', 'Other uncategorized expenses'],
    ];

    $stmt = $pdo->prepare(
        'INSERT IGNORE INTO categories (business_id, name, icon, color, description, is_active) VALUES (?, ?, ?, ?, ?, 1)'
    );
    foreach ($defaults as $cat) {
        $stmt->execute([$businessId, $cat[0], $cat[1], $cat[2], $cat[3]]);
    }
}

function logActivity(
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
    fhAudit($pdo, $businessId, $userId, $action, $entityType, $entityId, $details, $outcome, $meta);
}

function recordExpenseStatusHistory(
    PDO $pdo,
    int $businessId,
    int $expenseId,
    ?string $fromStatus,
    string $toStatus,
    int $actorId,
    ?string $note = null
): void {
    try {
        $stmt = $pdo->prepare(
            'INSERT INTO expense_status_history (business_id, expense_id, from_status, to_status, changed_by, note)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([$businessId, $expenseId, $fromStatus, $toStatus, $actorId, $note]);
    } catch (Throwable $e) {
    }
}

function createNotification(
    PDO $pdo,
    int $businessId,
    int $userId,
    string $title,
    string $message,
    string $type = 'info',
    ?string $relatedType = null,
    ?int $relatedId = null
): void {
    try {
        $stmt = $pdo->prepare(
            'INSERT INTO notifications (business_id, user_id, title, message, type, related_type, related_id)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([$businessId, $userId, $title, $message, $type, $relatedType, $relatedId]);
    } catch (PDOException $e) {
        error_log('[FinanceHub Notification Error] ' . $e->getMessage());
    }
}

function notifyBusinessAdmins(
    PDO $pdo,
    int $businessId,
    string $title,
    string $message,
    string $type = 'info',
    ?string $relatedType = null,
    ?int $relatedId = null
): void {
    $stmt = $pdo->prepare(
        "SELECT id FROM users WHERE business_id = ? AND role = 'admin' AND is_active = 1"
    );
    $stmt->execute([$businessId]);
    $admins = $stmt->fetchAll();
    foreach ($admins as $admin) {
        createNotification($pdo, $businessId, (int)$admin['id'], $title, $message, $type, $relatedType, $relatedId);
    }
}

/**
 * Returns effective monthly budget for a branch in a given month/year.
 * Checks explicit `budgets` row first, then falls back to `branches.monthly_budget`.
 */
function getBranchAllocatedBudget(PDO $pdo, int $businessId, int $branchId, int $month, int $year, ?int $categoryId = null): float {
    $catKey = $categoryId ?: 0;
    $stmt = $pdo->prepare(
        'SELECT allocated_amount FROM budgets WHERE business_id = ? AND branch_id = ? AND month = ? AND year = ? AND category_key = ? LIMIT 1'
    );
    $stmt->execute([$businessId, $branchId, $month, $year, $catKey]);
    $row = $stmt->fetch();
    if ($row !== false) {
        return (float)$row['allocated_amount'];
    }
    if ($categoryId !== null) {
        return 0.00;
    }

    $bStmt = $pdo->prepare('SELECT monthly_budget FROM branches WHERE id = ? AND business_id = ? LIMIT 1');
    $bStmt->execute([$branchId, $businessId]);
    $bRow = $bStmt->fetch();
    return $bRow ? (float)$bRow['monthly_budget'] : 0.00;
}

/**
 * Computes accurate branch expenditure and budget utilization for a month/year.
 */
function getBranchBudgetMetrics(PDO $pdo, int $businessId, int $branchId, int $month, int $year): array {
    $allocated = getBranchAllocatedBudget($pdo, $businessId, $branchId, $month, $year);

    $stmt = $pdo->prepare(
        "SELECT
            COALESCE(SUM(CASE WHEN status = 'approved' THEN amount ELSE 0 END), 0) AS approved_amount,
            COALESCE(SUM(CASE WHEN status = 'pending' THEN amount ELSE 0 END), 0) AS pending_amount,
            COALESCE(SUM(CASE WHEN status = 'rejected' THEN amount ELSE 0 END), 0) AS rejected_amount,
            COALESCE(SUM(amount), 0) AS total_amount,
            COUNT(*) AS total_count,
            SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) AS pending_count,
            SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) AS approved_count,
            SUM(CASE WHEN status = 'rejected' THEN 1 ELSE 0 END) AS rejected_count
         FROM expenses
         WHERE business_id = ? AND branch_id = ? AND MONTH(expense_date) = ? AND YEAR(expense_date) = ?"
    );
    $stmt->execute([$businessId, $branchId, $month, $year]);
    $agg = $stmt->fetch() ?: [];

    $approved = (float)($agg['approved_amount'] ?? 0);
    $pending = (float)($agg['pending_amount'] ?? 0);
    $rejected = (float)($agg['rejected_amount'] ?? 0);
    $remaining = $allocated - $approved;
    $utilization = $allocated > 0 ? round(($approved / $allocated) * 100, 1) : 0.0;

    return [
        'month'          => $month,
        'year'           => $year,
        'allocated'      => round($allocated, 2),
        'approved'       => round($approved, 2),
        'pending'        => round($pending, 2),
        'rejected'       => round($rejected, 2),
        'total_submitted'=> round((float)($agg['total_amount'] ?? 0), 2),
        'remaining'      => round($remaining, 2),
        'utilization'    => $utilization,
        'total_count'    => (int)($agg['total_count'] ?? 0),
        'pending_count'  => (int)($agg['pending_count'] ?? 0),
        'approved_count' => (int)($agg['approved_count'] ?? 0),
        'rejected_count' => (int)($agg['rejected_count'] ?? 0),
    ];
}

function validateReceiptUpload(array $file): array {
    if (!isset($file['error']) || is_array($file['error'])) {
        return ['ok' => false, 'message' => 'Invalid file upload payload.'];
    }
    if ($file['error'] === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true, 'has_file' => false];
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'message' => 'File upload failed with error code ' . $file['error'] . '.'];
    }
    if ($file['size'] <= 0 || $file['size'] > MAX_FILE_SIZE) {
        return ['ok' => false, 'message' => 'Receipt file must be between 1 byte and 5 MB.'];
    }

    $rawBytes = @file_get_contents($file['tmp_name']);
    if ($rawBytes === false || $rawBytes === '') {
        return ['ok' => false, 'message' => 'Unable to read uploaded receipt payload.'];
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->buffer($rawBytes);
    $allowed = [
        'image/jpeg'      => 'jpg',
        'image/png'       => 'png',
        'image/webp'      => 'webp',
        'application/pdf' => 'pdf',
    ];

    if (!$mime || !isset($allowed[$mime])) {
        return ['ok' => false, 'message' => 'Only JPG, PNG, WEBP images or PDF bills are allowed.'];
    }

    if (!is_dir(UPLOAD_DIR) && !mkdir(UPLOAD_DIR, 0750, true)) {
        return ['ok' => false, 'message' => 'Server upload directory could not be initialized.'];
    }

    // Verify genuine file payload structure matching declared MIME type (blocks polyglot / spoofed executables)
    if ($mime === 'application/pdf') {
        if (!str_starts_with(ltrim($rawBytes), '%PDF-')) {
            return ['ok' => false, 'message' => 'Uploaded PDF signature failed verification.'];
        }
    } else {
        $imgInfo = @getimagesizefromstring($rawBytes);
        $validImgMimes = ['image/jpeg', 'image/png', 'image/webp'];
        if (!$imgInfo || empty($imgInfo['mime']) || !in_array($imgInfo['mime'], $validImgMimes, true) || $imgInfo[0] < 1 || $imgInfo[1] < 1) {
            return ['ok' => false, 'message' => 'Uploaded image payload failed verification.'];
        }
    }

    $receiptHash = hash('sha256', $rawBytes);
    $baseName = 'rcpt_' . date('Ymd_His') . '_' . bin2hex(random_bytes(8)) . '.' . $allowed[$mime];
    $encrypted = fhEncryptBytes($rawBytes);

    if ($encrypted === null) {
        return ['ok' => false, 'message' => 'Encryption service unavailable — confidential receipts cannot be stored unencrypted.'];
    }

    $vaultDir = fhVaultDir();
    $storedName = $baseName . '.enc';
    $destPath = $vaultDir . DIRECTORY_SEPARATOR . $storedName;
    if (@file_put_contents($destPath, $encrypted['ciphertext']) === false) {
        return ['ok' => false, 'message' => 'Could not store encrypted receipt in private vault.'];
    }
    @chmod($destPath, 0600);
    $isEncrypted = 1;
    $encMetaJson = json_encode([
        'iv'     => $encrypted['iv'],
        'tag'    => $encrypted['tag'],
        'key_id' => $encrypted['key_id'],
    ]);

    $originalName = preg_replace('/[^a-zA-Z0-9._-]/', '_', basename((string)$file['name']));

    return [
        'ok'               => true,
        'has_file'         => true,
        'receipt_path'     => $storedName,
        'receipt_filename' => $originalName ?: $storedName,
        'receipt_mime'     => $mime,
        'receipt_hash'     => $receiptHash,
        'is_encrypted'     => $isEncrypted,
        'enc_meta_json'    => $encMetaJson,
    ];
}
