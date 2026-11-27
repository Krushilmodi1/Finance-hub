<?php
/**
 * Real CSV & Printable Financial Report Endpoint
 * Serves formula-safe CSV downloads and watermarked printable HTML reports from MySQL.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

if (!$pdo) {
    http_response_code(500);
    exit('Database unavailable.');
}

$user = requirePageAuth($pdo);
$businessId = (int)$user['business_id'];
$sym = $user['currency_symbol'] ?: '₹';

$format     = cleanInput($_GET['format'] ?? 'print'); // csv | print
$reportType = cleanInput($_GET['type'] ?? 'expenses'); // expenses | branch_summary | category_summary | budget_vs_actual | vendor_summary | recurring_summary
$status     = cleanInput($_GET['status'] ?? '');
$catFilter  = filter_input(INPUT_GET, 'category_id', FILTER_VALIDATE_INT) ?: 0;
$fromDate   = cleanInput($_GET['from_date'] ?? date('Y-m-01'));
$toDate     = cleanInput($_GET['to_date'] ?? date('Y-m-d'));
$month      = filter_input(INPUT_GET, 'month', FILTER_VALIDATE_INT) ?: (int)date('n');
$year       = filter_input(INPUT_GET, 'year', FILTER_VALIDATE_INT) ?: (int)date('Y');

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fromDate)) $fromDate = date('Y-m-01');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $toDate)) $toDate = date('Y-m-d');

// Role-based branch isolation (derived strictly server-side)
if ($user['role'] === 'branch_manager') {
    if ($user['branch_id'] === null) {
        http_response_code(403);
        exit('No branch assigned.');
    }
    $branchFilter = (int)$user['branch_id'];
} else {
    $branchFilter = filter_input(INPUT_GET, 'branch_id', FILTER_VALIDATE_INT) ?: 0;
}

// Fetch itemized expenses
$sql = "SELECT e.id, e.expense_date, br.name AS branch_name, br.code AS branch_code,
               c.name AS category_name, u.full_name AS submitted_by, e.vendor_name, e.description,
               e.amount, e.status, e.rejection_reason, au.full_name AS approved_by, e.approval_date
        FROM expenses e
        INNER JOIN branches br ON br.id = e.branch_id
        INNER JOIN categories c ON c.id = e.category_id
        INNER JOIN users u ON u.id = e.submitted_by
        LEFT JOIN users au ON au.id = e.approved_by
        WHERE e.business_id = ? AND e.expense_date >= ? AND e.expense_date <= ?";
$params = [$businessId, $fromDate, $toDate];

if ($branchFilter > 0) {
    $sql .= ' AND e.branch_id = ?';
    $params[] = $branchFilter;
}
if ($catFilter > 0) {
    $sql .= ' AND e.category_id = ?';
    $params[] = $catFilter;
}
if (in_array($status, ['draft', 'pending', 'approved', 'rejected', 'cancelled'], true)) {
    $sql .= ' AND e.status = ?';
    $params[] = $status;
}
$sql .= ' ORDER BY e.expense_date DESC, e.id DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

// Totals calculation
$totalAll = 0.0;
$totalApproved = 0.0;
$totalPending = 0.0;
$totalRejected = 0.0;
foreach ($rows as $r) {
    $amt = (float)$r['amount'];
    $totalAll += $amt;
    if ($r['status'] === 'approved') $totalApproved += $amt;
    elseif ($r['status'] === 'pending') $totalPending += $amt;
    elseif ($r['status'] === 'rejected') $totalRejected += $amt;
}

// Branch summary / Budget vs Actual
$branchRows = [];
if ($reportType === 'branch_summary' || $reportType === 'budget_vs_actual') {
    $bSql = "SELECT id, name, code, monthly_budget FROM branches WHERE business_id = ?";
    $bParams = [$businessId];
    if ($branchFilter > 0) {
        $bSql .= ' AND id = ?';
        $bParams[] = $branchFilter;
    }
    $bSql .= ' ORDER BY name ASC';
    $bStmt = $pdo->prepare($bSql);
    $bStmt->execute($bParams);
    foreach ($bStmt->fetchAll() as $b) {
        $m = getBranchBudgetMetrics($pdo, $businessId, (int)$b['id'], $month, $year);
        $branchRows[] = [
            'name'        => $b['name'],
            'code'        => $b['code'],
            'allocated'   => $m['allocated'],
            'approved'    => $m['approved'],
            'pending'     => $m['pending'],
            'rejected'    => $m['rejected'],
            'remaining'   => $m['remaining'],
            'utilization' => $m['utilization'],
        ];
    }
}

// Category summary
$categoryRows = [];
if ($reportType === 'category_summary') {
    $cSql = "SELECT c.name,
                    COUNT(e.id) AS item_count,
                    COALESCE(SUM(CASE WHEN e.status = 'approved' THEN e.amount ELSE 0 END), 0) AS approved_amt,
                    COALESCE(SUM(CASE WHEN e.status = 'pending' THEN e.amount ELSE 0 END), 0) AS pending_amt,
                    COALESCE(SUM(CASE WHEN e.status = 'rejected' THEN e.amount ELSE 0 END), 0) AS rejected_amt,
                    COALESCE(SUM(e.amount), 0) AS total_amt
             FROM categories c
             LEFT JOIN expenses e ON e.category_id = c.id AND e.business_id = c.business_id
                AND e.expense_date >= ? AND e.expense_date <= ?";
    $cParams = [$fromDate, $toDate];
    if ($branchFilter > 0) {
        $cSql .= ' AND e.branch_id = ?';
        $cParams[] = $branchFilter;
    }
    $cSql .= ' WHERE c.business_id = ? GROUP BY c.id, c.name ORDER BY approved_amt DESC, c.name ASC';
    $cParams[] = $businessId;
    $cStmt = $pdo->prepare($cSql);
    $cStmt->execute($cParams);
    $categoryRows = $cStmt->fetchAll();
}

// Vendor summary
$vendorRows = [];
if ($reportType === 'vendor_summary') {
    $vSql = "SELECT COALESCE(NULLIF(TRIM(e.vendor_name), ''), 'Unspecified Vendor') AS vendor,
                    COUNT(e.id) AS item_count,
                    COALESCE(SUM(CASE WHEN e.status = 'approved' THEN e.amount ELSE 0 END), 0) AS approved_amt,
                    COALESCE(SUM(CASE WHEN e.status = 'pending' THEN e.amount ELSE 0 END), 0) AS pending_amt
             FROM expenses e
             WHERE e.business_id = ? AND e.expense_date >= ? AND e.expense_date <= ?";
    $vParams = [$businessId, $fromDate, $toDate];
    if ($branchFilter > 0) {
        $vSql .= ' AND e.branch_id = ?';
        $vParams[] = $branchFilter;
    }
    $vSql .= ' GROUP BY vendor ORDER BY approved_amt DESC, vendor ASC';
    $vStmt = $pdo->prepare($vSql);
    $vStmt->execute($vParams);
    $vendorRows = $vStmt->fetchAll();
}

// Recurring expenses report
$recurringRows = [];
if ($reportType === 'recurring_summary') {
    $rSql = "SELECT r.title, r.vendor_name, br.name AS branch_name, c.name AS category_name,
                    r.expected_amount, r.frequency, r.next_due_date, r.is_active
             FROM recurring_expenses r
             INNER JOIN branches br ON br.id = r.branch_id
             INNER JOIN categories c ON c.id = r.category_id
             WHERE r.business_id = ?";
    $rParams = [$businessId];
    if ($branchFilter > 0) {
        $rSql .= ' AND r.branch_id = ?';
        $rParams[] = $branchFilter;
    }
    $rSql .= ' ORDER BY r.next_due_date ASC';
    $rStmt = $pdo->prepare($rSql);
    $rStmt->execute($rParams);
    $recurringRows = $rStmt->fetchAll();
}

fhAudit($pdo, $businessId, (int)$user['id'], 'export_report', 'report', null, "Generated $reportType ($format) [$fromDate..$toDate]");

if ($format === 'csv') {
    $filename = 'financehub_' . $reportType . '_' . date('Ymd_His') . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');

    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");

    fputcsv($out, [fhCsvSafeCell('Finance Hub Financial Report'), fhCsvSafeCell($user['business_name'])]);
    fputcsv($out, ['Report Type', fhCsvSafeCell(strtoupper(str_replace('_', ' ', $reportType))), 'Period', fhCsvSafeCell("$fromDate to $toDate")]);
    fputcsv($out, []);

    if ($reportType === 'branch_summary' || $reportType === 'budget_vs_actual') {
        fputcsv($out, ['Branch', 'Code', 'Allocated Budget', 'Approved Spend', 'Pending Spend', 'Rejected Spend', 'Remaining Budget', 'Utilization (%)']);
        foreach ($branchRows as $br) {
            fputcsv($out, [
                fhCsvSafeCell($br['name']),
                fhCsvSafeCell($br['code']),
                number_format($br['allocated'], 2, '.', ''),
                number_format($br['approved'], 2, '.', ''),
                number_format($br['pending'], 2, '.', ''),
                number_format($br['rejected'], 2, '.', ''),
                number_format($br['remaining'], 2, '.', ''),
                number_format($br['utilization'], 1, '.', '') . '%',
            ]);
        }
    } elseif ($reportType === 'category_summary') {
        fputcsv($out, ['Category', 'Count', 'Approved Amount', 'Pending Amount', 'Rejected Amount', 'Total Submitted']);
        foreach ($categoryRows as $cr) {
            fputcsv($out, [
                fhCsvSafeCell($cr['name']),
                (int)$cr['item_count'],
                number_format((float)$cr['approved_amt'], 2, '.', ''),
                number_format((float)$cr['pending_amt'], 2, '.', ''),
                number_format((float)$cr['rejected_amt'], 2, '.', ''),
                number_format((float)$cr['total_amt'], 2, '.', ''),
            ]);
        }
    } elseif ($reportType === 'vendor_summary') {
        fputcsv($out, ['Vendor', 'Claims', 'Approved Spend', 'Pending Spend']);
        foreach ($vendorRows as $vr) {
            fputcsv($out, [
                fhCsvSafeCell($vr['vendor']),
                (int)$vr['item_count'],
                number_format((float)$vr['approved_amt'], 2, '.', ''),
                number_format((float)$vr['pending_amt'], 2, '.', ''),
            ]);
        }
    } elseif ($reportType === 'recurring_summary') {
        fputcsv($out, ['Title', 'Vendor', 'Branch', 'Category', 'Expected Amount', 'Frequency', 'Next Due Date', 'Status']);
        foreach ($recurringRows as $rr) {
            fputcsv($out, [
                fhCsvSafeCell($rr['title']),
                fhCsvSafeCell($rr['vendor_name'] ?: '-'),
                fhCsvSafeCell($rr['branch_name']),
                fhCsvSafeCell($rr['category_name']),
                number_format((float)$rr['expected_amount'], 2, '.', ''),
                ucfirst((string)$rr['frequency']),
                $rr['next_due_date'],
                (int)$rr['is_active'] === 1 ? 'Active' : 'Paused',
            ]);
        }
    } else {
        fputcsv($out, ['ID', 'Expense Date', 'Branch', 'Code', 'Category', 'Vendor', 'Submitted By', 'Description', 'Amount', 'Status', 'Reviewed By', 'Rejection Reason']);
        foreach ($rows as $r) {
            fputcsv($out, [
                '#' . $r['id'],
                $r['expense_date'],
                fhCsvSafeCell($r['branch_name']),
                fhCsvSafeCell($r['branch_code']),
                fhCsvSafeCell($r['category_name']),
                fhCsvSafeCell($r['vendor_name'] ?? ''),
                fhCsvSafeCell($r['submitted_by']),
                fhCsvSafeCell($r['description']),
                number_format((float)$r['amount'], 2, '.', ''),
                ucfirst($r['status']),
                fhCsvSafeCell($r['approved_by'] ?? ''),
                fhCsvSafeCell($r['rejection_reason'] ?? ''),
            ]);
        }
        fputcsv($out, []);
        fputcsv($out, ['Summary', 'Total Submitted', number_format($totalAll, 2, '.', ''), 'Approved', number_format($totalApproved, 2, '.', ''), 'Pending', number_format($totalPending, 2, '.', ''), 'Rejected', number_format($totalRejected, 2, '.', '')]);
    }

    fclose($out);
    exit;
}

// Printable HTML Report
$reportTitles = [
    'expenses'          => 'Detailed Expense Report',
    'branch_summary'    => 'Branch-wise Expenditure Report',
    'category_summary'  => 'Category-wise Expenditure Report',
    'budget_vs_actual'  => 'Budget vs Actual Report',
    'vendor_summary'    => 'Vendor Expenditure Report',
    'recurring_summary' => 'Recurring Expense Schedule Report',
];
$title = $reportTitles[$reportType] ?? 'Financial Report';
$watermarkOn = (int)($user['watermark_enabled'] ?? 0) === 1;
$watermarkText = 'FINANCE HUB • ' . strtoupper((string)$user['business_name']) . ' • ID:' . (int)$user['id'] . ' • ' . date('Y-m-d H:i');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($title) ?> | <?= e($user['business_name']) ?></title>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@700;800&display=swap');
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif; color: #17263D; background: #E7EEF6; padding: 32px; line-height: 1.5; }
        .sheet { position: relative; max-width: 1050px; margin: 0 auto; background: #FFFFFF; border: 1px solid #CFD8E6; border-radius: 18px; padding: 32px; box-shadow: 0 12px 32px rgba(23, 38, 61, 0.08); overflow: hidden; }
        .top-bar { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 2px solid #E1E7F0; padding-bottom: 20px; margin-bottom: 24px; gap: 16px; flex-wrap: wrap; }
        .brand { font-family: 'Plus Jakarta Sans', sans-serif; font-size: 20px; font-weight: 800; color: #17263D; letter-spacing: -0.02em; }
        .brand span { color: #376DE8; }
        .meta { font-size: 13px; color: #53647A; margin-top: 4px; }
        .actions { display: flex; gap: 10px; }
        .btn { padding: 9px 16px; border-radius: 10px; font-size: 13px; font-weight: 600; cursor: pointer; text-decoration: none; border: 1px solid #C8D3E3; background: #FFFFFF; color: #17263D; }
        .btn-primary { background: #376DE8; color: #FFFFFF; border-color: #376DE8; }
        .kpis { display: grid; grid-template-columns: repeat(4, 1fr); gap: 14px; margin-bottom: 24px; }
        .kpi { border: 1px solid #E1E7F0; border-radius: 12px; padding: 14px; background: #F4F7FC; }
        .kpi label { font-size: 11px; text-transform: uppercase; letter-spacing: 0.5px; color: #53647A; display: block; margin-bottom: 4px; }
        .kpi strong { font-family: 'Plus Jakarta Sans', sans-serif; font-size: 18px; color: #17263D; font-variant-numeric: tabular-nums; }
        table { width: 100%; border-collapse: collapse; margin-top: 12px; font-size: 13px; }
        th, td { padding: 10px 12px; border-bottom: 1px solid #E1E7F0; text-align: left; }
        th { background: #F0F4FA; font-size: 11px; text-transform: uppercase; letter-spacing: 0.5px; color: #53647A; }
        .num { text-align: right; font-variant-numeric: tabular-nums; font-weight: 600; }
        .pill { display: inline-block; padding: 2px 8px; border-radius: 999px; font-size: 11px; font-weight: 700; text-transform: uppercase; }
        .pill-approved { background: rgba(21, 128, 85, 0.14); color: #158055; }
        .pill-pending { background: rgba(180, 105, 14, 0.14); color: #B4690E; }
        .pill-rejected { background: rgba(200, 58, 75, 0.14); color: #C83A4B; }
        .pill-draft, .pill-cancelled { background: rgba(83, 100, 122, 0.14); color: #53647A; }
        .watermark-grid { position: absolute; inset: 0; pointer-events: none; display: grid; grid-template-columns: repeat(2, 1fr); gap: 48px; align-content: center; justify-items: center; opacity: 0.08; }
        .watermark-grid span { font-size: 12px; font-weight: 700; transform: rotate(-20deg); letter-spacing: 1px; color: #17263D; white-space: nowrap; }
        @media print {
            body { background: #fff; padding: 0; }
            .sheet { border: none; box-shadow: none; padding: 0; }
            .actions { display: none; }
        }
        @media (max-width: 720px) {
            body { padding: 12px; }
            .sheet { padding: 16px; }
            .kpis { grid-template-columns: repeat(2, 1fr); }
        }
    </style>
</head>
<body>
<div class="sheet">
    <?php if ($watermarkOn): ?>
        <div class="watermark-grid" aria-hidden="true">
            <?php for ($w = 0; $w < 6; $w++): ?><span><?= e($watermarkText) ?></span><?php endfor; ?>
        </div>
    <?php endif; ?>

    <div class="top-bar">
        <div>
            <div class="brand">Finance<span>Hub</span> &mdash; <?= e($title) ?></div>
            <div class="meta">
                <strong><?= e($user['business_name']) ?></strong> |
                Period: <?= e(formatDate($fromDate)) ?> to <?= e(formatDate($toDate)) ?> |
                Generated on <?= e(date('d M Y, h:i A')) ?> by <?= e($user['full_name']) ?>
            </div>
        </div>
        <div class="actions">
            <a class="btn" href="?<?= e(http_build_query(array_merge($_GET, ['format' => 'csv']))) ?>">Download CSV</a>
            <button class="btn btn-primary" onclick="window.print()">Print / Save PDF</button>
        </div>
    </div>

    <div class="kpis">
        <div class="kpi"><label>Total Submitted</label><strong><?= e(formatCurrency($totalAll, $sym)) ?></strong></div>
        <div class="kpi"><label>Approved</label><strong style="color:#158055"><?= e(formatCurrency($totalApproved, $sym)) ?></strong></div>
        <div class="kpi"><label>Pending</label><strong style="color:#B4690E"><?= e(formatCurrency($totalPending, $sym)) ?></strong></div>
        <div class="kpi"><label>Rejected</label><strong style="color:#C83A4B"><?= e(formatCurrency($totalRejected, $sym)) ?></strong></div>
    </div>

    <?php if ($reportType === 'branch_summary' || $reportType === 'budget_vs_actual'): ?>
        <h3 style="margin-bottom:8px;font-size:15px">Branch Budget &amp; Spend Summary (<?= e(date('F Y', mktime(0, 0, 0, $month, 1, $year))) ?>)</h3>
        <table>
            <thead>
                <tr>
                    <th>Branch</th><th>Code</th><th class="num">Allocated</th><th class="num">Approved</th>
                    <th class="num">Pending</th><th class="num">Remaining</th><th class="num">Utilization</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($branchRows)): ?>
                    <tr><td colspan="7" style="text-align:center;color:#53647A">No branch records found.</td></tr>
                <?php else: foreach ($branchRows as $br): ?>
                    <tr>
                        <td><strong><?= e($br['name']) ?></strong></td>
                        <td><?= e($br['code']) ?></td>
                        <td class="num"><?= e(formatCurrency($br['allocated'], $sym)) ?></td>
                        <td class="num"><?= e(formatCurrency($br['approved'], $sym)) ?></td>
                        <td class="num"><?= e(formatCurrency($br['pending'], $sym)) ?></td>
                        <td class="num" style="color:<?= $br['remaining'] < 0 ? '#C83A4B' : '#158055' ?>"><?= e(formatCurrency($br['remaining'], $sym)) ?></td>
                        <td class="num"><?= e(number_format($br['utilization'], 1)) ?>%</td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    <?php elseif ($reportType === 'category_summary'): ?>
        <h3 style="margin-bottom:8px;font-size:15px">Category-wise Expenditure</h3>
        <table>
            <thead>
                <tr>
                    <th>Category</th><th class="num">Claims</th><th class="num">Approved</th>
                    <th class="num">Pending</th><th class="num">Rejected</th><th class="num">Total</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($categoryRows as $cr): ?>
                    <tr>
                        <td><strong><?= e($cr['name']) ?></strong></td>
                        <td class="num"><?= (int)$cr['item_count'] ?></td>
                        <td class="num"><?= e(formatCurrency($cr['approved_amt'], $sym)) ?></td>
                        <td class="num"><?= e(formatCurrency($cr['pending_amt'], $sym)) ?></td>
                        <td class="num"><?= e(formatCurrency($cr['rejected_amt'], $sym)) ?></td>
                        <td class="num"><?= e(formatCurrency($cr['total_amt'], $sym)) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php elseif ($reportType === 'vendor_summary'): ?>
        <h3 style="margin-bottom:8px;font-size:15px">Vendor Expenditure Summary</h3>
        <table>
            <thead><tr><th>Vendor / Payee</th><th class="num">Claims</th><th class="num">Approved Spend</th><th class="num">Pending Spend</th></tr></thead>
            <tbody>
                <?php if (empty($vendorRows)): ?>
                    <tr><td colspan="4" style="text-align:center;color:#53647A">No vendor records found in this range.</td></tr>
                <?php else: foreach ($vendorRows as $vr): ?>
                    <tr>
                        <td><strong><?= e($vr['vendor']) ?></strong></td>
                        <td class="num"><?= (int)$vr['item_count'] ?></td>
                        <td class="num"><?= e(formatCurrency($vr['approved_amt'], $sym)) ?></td>
                        <td class="num"><?= e(formatCurrency($vr['pending_amt'], $sym)) ?></td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    <?php elseif ($reportType === 'recurring_summary'): ?>
        <h3 style="margin-bottom:8px;font-size:15px">Recurring Expense Schedules</h3>
        <table>
            <thead><tr><th>Title</th><th>Vendor</th><th>Branch</th><th>Category</th><th class="num">Expected</th><th>Frequency</th><th>Next Due</th></tr></thead>
            <tbody>
                <?php if (empty($recurringRows)): ?>
                    <tr><td colspan="7" style="text-align:center;color:#53647A">No recurring schedules configured.</td></tr>
                <?php else: foreach ($recurringRows as $rr): ?>
                    <tr>
                        <td><strong><?= e($rr['title']) ?></strong></td>
                        <td><?= e($rr['vendor_name'] ?: '-') ?></td>
                        <td><?= e($rr['branch_name']) ?></td>
                        <td><?= e($rr['category_name']) ?></td>
                        <td class="num"><?= e(formatCurrency($rr['expected_amount'], $sym)) ?></td>
                        <td><?= e(ucfirst((string)$rr['frequency'])) ?></td>
                        <td><?= e(formatDate($rr['next_due_date'])) ?></td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    <?php else: ?>
        <h3 style="margin-bottom:8px;font-size:15px">Itemized Expenses (<?= count($rows) ?> records)</h3>
        <table>
            <thead>
                <tr>
                    <th>#</th><th>Date</th><th>Branch</th><th>Category</th><th>Vendor</th><th>Submitted By</th><th>Description</th><th class="num">Amount</th><th>Status</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rows)): ?>
                    <tr><td colspan="9" style="text-align:center;color:#53647A">No expenses match the selected filters.</td></tr>
                <?php else: foreach ($rows as $r): ?>
                    <tr>
                        <td>#<?= (int)$r['id'] ?></td>
                        <td><?= e(formatDate($r['expense_date'])) ?></td>
                        <td><?= e($r['branch_name']) ?> (<?= e($r['branch_code']) ?>)</td>
                        <td><?= e($r['category_name']) ?></td>
                        <td><?= e($r['vendor_name'] ?: '-') ?></td>
                        <td><?= e($r['submitted_by']) ?></td>
                        <td>
                            <?= e($r['description']) ?>
                            <?php if ($r['status'] === 'rejected' && !empty($r['rejection_reason'])): ?>
                                <div style="font-size:11px;color:#C83A4B">Reason: <?= e($r['rejection_reason']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td class="num"><?= e(formatCurrency($r['amount'], $sym)) ?></td>
                        <td><span class="pill pill-<?= e($r['status']) ?>"><?= e(ucfirst($r['status'])) ?></span></td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>
</body>
</html>
