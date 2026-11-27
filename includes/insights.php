<?php
/**
 * Rule-Based Financial Intelligence, Anomaly Detection, Duplicate Checking & Forecasting
 * Finance Hub (Pure PHP + SQL Statistical Engine)
 */

declare(strict_types=1);

function fhCheckPotentialDuplicateAndAnomaly(
    PDO $pdo,
    int $businessId,
    int $branchId,
    int $categoryId,
    float $amount,
    string $expenseDate,
    ?string $vendorName = null,
    ?string $receiptHash = null,
    ?int $excludeExpenseId = null
): array {
    $warnings = [];
    $excludeSql = $excludeExpenseId ? ' AND id <> ' . (int)$excludeExpenseId : '';

    // 1. Exact receipt hash match in business (ignoring cancelled/rejected)
    if ($receiptHash !== null && $receiptHash !== '') {
        $stmt = $pdo->prepare(
            "SELECT id, expense_date, amount, status FROM expenses
             WHERE business_id = ? AND receipt_hash = ? AND status IN ('pending', 'approved') $excludeSql
             LIMIT 1"
        );
        $stmt->execute([$businessId, $receiptHash]);
        if ($match = $stmt->fetch()) {
            $warnings[] = [
                'kind'     => 'duplicate_receipt',
                'severity' => 'high',
                'message'  => 'Potential duplicate receipt detected (matches Claim #' . (int)$match['id'] . ' on ' . $match['expense_date'] . '). Requires review before approval.',
            ];
        }
    }

    // 2. Same branch, exact amount & date (or matching vendor within +-3 days)
    $dupStmt = $pdo->prepare(
        "SELECT id, expense_date, vendor_name, status FROM expenses
         WHERE business_id = ? AND branch_id = ? AND ABS(amount - ?) < 0.01
           AND status IN ('pending', 'approved')
           AND (expense_date = ? OR (? <> '' AND vendor_name = ? AND ABS(DATEDIFF(expense_date, ?)) <= 3))
           $excludeSql
         LIMIT 1"
    );
    $vClean = trim((string)($vendorName ?? ''));
    $dupStmt->execute([$businessId, $branchId, $amount, $expenseDate, $vClean, $vClean, $expenseDate]);
    if ($dup = $dupStmt->fetch()) {
        $warnings[] = [
            'kind'     => 'duplicate_amount',
            'severity' => 'medium',
            'message'  => 'Similar expense amount already exists for this branch near ' . $dup['expense_date'] . ' (Claim #' . (int)$dup['id'] . ').',
        ];
    }

    // 3. Statistical category anomaly (requires >= 3 historical approved claims)
    $avgStmt = $pdo->prepare(
        "SELECT COUNT(*) AS cnt, AVG(amount) AS avg_amt
         FROM expenses
         WHERE business_id = ? AND category_id = ? AND status = 'approved' $excludeSql"
    );
    $avgStmt->execute([$businessId, $categoryId]);
    $stat = $avgStmt->fetch();
    $histCount = (int)($stat['cnt'] ?? 0);
    $histAvg = (float)($stat['avg_amt'] ?? 0);
    if ($histCount >= 3 && $histAvg > 0 && $amount > ($histAvg * 2.5)) {
        $ratio = round($amount / $histAvg, 1);
        $warnings[] = [
            'kind'     => 'statistical_anomaly',
            'severity' => 'info',
            'message'  => "Requires Review (Statistical Indicator): Amount is {$ratio}x higher than the category average across {$histCount} prior claims.",
        ];
    }

    return $warnings;
}

function fhBuildInsights(PDO $pdo, int $businessId, array $branches, array $categoryBreakdown, array $summary, ?float $prevPct): array {
    $insights = [];

    // 1. Threshold pacing alerts (50 / 75 / 90 / 100%)
    foreach ($branches as $br) {
        if ((int)$br['is_active'] !== 1 || (float)$br['allocated'] <= 0) {
            continue;
        }
        $util = (float)$br['utilization'];
        if ($util >= 100) {
            $insights[] = [
                'type'  => 'danger',
                'title' => $br['name'] . ' Exceeded Monthly Budget',
                'detail'=> "Approved spending is at {$util}% of allocated cap.",
            ];
        } elseif ($util >= 90) {
            $insights[] = [
                'type'  => 'warning',
                'title' => $br['name'] . ' Approaching Budget Limit',
                'detail'=> "{$util}% utilized (>= 90% warning threshold).",
            ];
        } elseif ($util >= 75) {
            $insights[] = [
                'type'  => 'info',
                'title' => $br['name'] . ' Over 75% Utilization',
                'detail'=> "{$util}% of monthly allocation used.",
            ];
        }
    }

    // 2. Pending commitment exposure
    $pending = (float)($summary['month_pending'] ?? 0);
    $remaining = (float)($summary['month_remaining'] ?? 0);
    if ($pending > 0 && $remaining > 0 && $pending > ($remaining * 0.6)) {
        $insights[] = [
            'type'  => 'warning',
            'title' => 'High Pending Commitment Exposure',
            'detail'=> 'Pending approvals represent a substantial share of the remaining monthly budget.',
        ];
    }

    // 3. Top category concentration
    if (!empty($categoryBreakdown) && (float)$categoryBreakdown[0]['amount'] > 0 && (float)$categoryBreakdown[0]['percent'] >= 45) {
        $top = $categoryBreakdown[0];
        $insights[] = [
            'type'  => 'info',
            'title' => 'Concentrated Spend: ' . $top['name'],
            'detail'=> "{$top['name']} accounts for {$top['percent']}% of approved expenditure this year.",
        ];
    }

    // 4. Historical MoM velocity (only if previous month had approved spend)
    if ($prevPct !== null && abs($prevPct) >= 10) {
        $dir = $prevPct > 0 ? 'increased' : 'decreased';
        $insights[] = [
            'type'  => $prevPct > 20 ? 'warning' : 'info',
            'title' => 'Monthly Spend Trajectory',
            'detail'=> 'Approved spend has ' . $dir . ' by ' . abs($prevPct) . '% compared to the prior month.',
        ];
    }

    return array_slice($insights, 0, 5);
}

function fhComputeForecast(PDO $pdo, int $businessId, ?int $branchId, int $month, int $year): array {
    // Gather trailing 3 completed/prior months approved totals
    $sql = "SELECT YEAR(expense_date) AS y, MONTH(expense_date) AS m, COALESCE(SUM(amount), 0) AS amt
            FROM expenses
            WHERE business_id = ? AND status = 'approved'
              AND (YEAR(expense_date) * 12 + MONTH(expense_date)) < ?
              AND (YEAR(expense_date) * 12 + MONTH(expense_date)) >= ?";
    $params = [$businessId];
    $curYm = $year * 12 + $month;
    $params[] = $curYm;
    $params[] = $curYm - 3;

    if ($branchId !== null && $branchId > 0) {
        $sql .= ' AND branch_id = ?';
        $params[] = $branchId;
    }
    $sql .= ' GROUP BY YEAR(expense_date), MONTH(expense_date) HAVING amt > 0';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    if (count($rows) < 2) {
        return [
            'available'   => false,
            'estimate'    => null,
            'months_used' => count($rows),
            'methodology' => 'Requires at least 2 prior months of approved spend before calculating a trailing moving-average estimate.',
        ];
    }

    $sum = array_sum(array_map(static fn($r) => (float)$r['amt'], $rows));
    $estimate = round($sum / count($rows), 2);
    return [
        'available'   => true,
        'estimate'    => $estimate,
        'months_used' => count($rows),
        'label'       => 'Estimate (3-Month Moving Average)',
        'methodology' => 'Simple trailing average across ' . count($rows) . ' prior active months. Indicative baseline only — does not reflect seasonal spikes or unapproved pending items.',
    ];
}
