<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/brand.php';

if (!$pdo) {
    http_response_code(500);
    exit('Database connection unavailable.');
}

$user = requirePageAuth($pdo, 'admin');
$csrfToken = generateCSRFToken();
$userName = $user['full_name'];
$parts = preg_split('/\s+/', trim($userName));
$initials = strtoupper(substr($parts[0] ?? 'A', 0, 1) . (isset($parts[1]) ? substr($parts[1], 0, 1) : substr($parts[0] ?? 'D', 1, 1)));
$curMonth = (int)date('n');
$curYear = (int)date('Y');

$fhAssetPrefix = '../';
$fhPageCss = ['assets/css/dashboard.css'];
$fhUserPrefsJson = !empty($user['preferences_json']) ? $user['preferences_json'] : 'null';
$copyDetClass = (int)($user['copy_deterrence'] ?? 0) === 1 ? 'copy-deterrence-on' : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Command Center | Finance Hub</title>
    <?php require __DIR__ . '/../includes/theme_head.php'; ?>
</head>
<body class="<?= e($copyDetClass) ?>">
    <div class="fh-wallpaper-stage" aria-hidden="true"></div>
    <div class="sidebar-backdrop" id="sidebarBackdrop" onclick="toggleSidebar(false)"></div>

    <div class="dashboard-layout">
        <!-- Floating Liquid Glass Sidebar -->
        <aside class="sidebar" id="sidebar" aria-label="Workspace navigation">
            <div class="sidebar-header">
                <div class="sidebar-brand-row">
                    <a href="../index.php" aria-label="Finance Hub Home"><?= financeHubLogo(true) ?></a>
                    <button type="button" class="sidebar-collapse-btn" onclick="toggleCollapseSidebar()" title="Collapse sidebar" aria-label="Collapse sidebar">
                        <?= fhIcon('collapse', 15) ?>
                    </button>
                    <button type="button" class="sidebar-close-btn" onclick="toggleSidebar(false)" aria-label="Close navigation">
                        <?= fhIcon('close', 15) ?>
                    </button>
                </div>
                <div class="sidebar-org-pill" id="bizBadge"><?= e($user['business_name']) ?></div>
            </div>

            <nav class="sidebar-nav">
                <div class="sidebar-section">
                    <div class="sidebar-section-title">Workspace</div>
                    <a class="sidebar-link active" data-page="overview" data-tooltip="Overview" onclick="showPage('overview')">
                        <span class="nav-icon"><?= fhIcon('dashboard', 18) ?></span>
                        <span class="sidebar-link-label">Overview</span>
                    </a>
                    <a class="sidebar-link" data-page="pending" data-tooltip="Approvals" onclick="showPage('pending')">
                        <span class="nav-icon"><?= fhIcon('clock', 18) ?></span>
                        <span class="sidebar-link-label">Approvals</span>
                        <span class="badge-count" id="pendingBadgeCount">0</span>
                    </a>
                    <a class="sidebar-link" data-page="all-expenses" data-tooltip="Expenses" onclick="showPage('all-expenses')">
                        <span class="nav-icon"><?= fhIcon('receipt', 18) ?></span>
                        <span class="sidebar-link-label">Expenses</span>
                    </a>
                </div>

                <div class="sidebar-section">
                    <div class="sidebar-section-title">Organization</div>
                    <a class="sidebar-link" data-page="branches" data-tooltip="Branches & Budgets" onclick="showPage('branches')">
                        <span class="nav-icon"><?= fhIcon('branch', 18) ?></span>
                        <span class="sidebar-link-label">Branches &amp; Budgets</span>
                    </a>
                    <a class="sidebar-link" data-page="recurring" data-tooltip="Recurring Expenses" onclick="showPage('recurring')">
                        <span class="nav-icon"><?= fhIcon('repeat', 18) ?></span>
                        <span class="sidebar-link-label">Recurring</span>
                    </a>
                    <a class="sidebar-link" data-page="analytics" data-tooltip="Analytics" onclick="showPage('analytics')">
                        <span class="nav-icon"><?= fhIcon('chart', 18) ?></span>
                        <span class="sidebar-link-label">Analytics</span>
                    </a>
                    <a class="sidebar-link" data-page="reports" data-tooltip="Reports" onclick="showPage('reports')">
                        <span class="nav-icon"><?= fhIcon('report', 18) ?></span>
                        <span class="sidebar-link-label">Reports</span>
                    </a>
                </div>

                <div class="sidebar-section">
                    <div class="sidebar-section-title">Governance</div>
                    <a class="sidebar-link" data-page="categories" data-tooltip="Categories" onclick="showPage('categories')">
                        <span class="nav-icon"><?= fhIcon('tag', 18) ?></span>
                        <span class="sidebar-link-label">Categories</span>
                    </a>
                    <a class="sidebar-link" data-page="users" data-tooltip="Managers & Invites" onclick="showPage('users')">
                        <span class="nav-icon"><?= fhIcon('users', 18) ?></span>
                        <span class="sidebar-link-label">Managers &amp; Invites</span>
                    </a>
                    <a class="sidebar-link" data-page="audit" data-tooltip="Audit Trail" onclick="showPage('audit')">
                        <span class="nav-icon"><?= fhIcon('shield', 18) ?></span>
                        <span class="sidebar-link-label">Audit Trail</span>
                    </a>
                    <a class="sidebar-link" data-page="security" data-tooltip="Security & Privacy" onclick="showPage('security')">
                        <span class="nav-icon"><?= fhIcon('lock', 18) ?></span>
                        <span class="sidebar-link-label">Security &amp; 2FA</span>
                    </a>
                    <a class="sidebar-link" data-page="settings" data-tooltip="Settings" onclick="showPage('settings')">
                        <span class="nav-icon"><?= fhIcon('settings', 18) ?></span>
                        <span class="sidebar-link-label">Settings</span>
                    </a>
                </div>
            </nav>

            <div class="sidebar-footer">
                <div class="sidebar-user">
                    <div class="sidebar-user-avatar"><?= e($initials) ?></div>
                    <div class="sidebar-user-info">
                        <h4 id="sidebarUserName"><?= e($userName) ?></h4>
                        <span>Administrator</span>
                    </div>
                    <a href="logout.php" title="Sign out" aria-label="Sign out" style="color:var(--text-secondary);display:inline-flex;padding:5px">
                        <?= fhIcon('logout', 17) ?>
                    </a>
                </div>
            </div>
        </aside>

        <main class="main-content">
            <!-- Floating Translucent Glass Topbar -->
            <header class="dashboard-header lg-nav">
                <div class="dashboard-header-left">
                    <button type="button" class="sidebar-toggle" onclick="toggleSidebar()" aria-label="Open menu">
                        <?= fhIcon('menu', 18) ?>
                    </button>
                    <div>
                        <h1 id="pageTitle">Overview</h1>
                        <div class="breadcrumb">
                            <span><?= e($user['business_name']) ?></span>
                            <span>/</span>
                            <span id="breadcrumbPage">Overview</span>
                        </div>
                    </div>
                </div>

                <div class="dashboard-header-right">
                    <button type="button" class="cmd-trigger-btn" onclick="FHCommandPalette.open()" title="Open Command Palette (Ctrl+K)">
                        <?= fhIcon('search', 14) ?>
                        <span>Quick jump…</span>
                        <kbd class="kbd-hint">Ctrl+K</kbd>
                    </button>

                    <div class="header-period-group" aria-label="Reporting period">
                        <select id="periodMonth" class="form-control" onchange="loadDashboard()" aria-label="Month">
                            <?php for ($m = 1; $m <= 12; $m++): ?>
                                <option value="<?= $m ?>" <?= $m === $curMonth ? 'selected' : '' ?>><?= e(date('M', mktime(0, 0, 0, $m, 1))) ?></option>
                            <?php endfor; ?>
                        </select>
                        <select id="periodYear" class="form-control" onchange="loadDashboard()" aria-label="Year">
                            <?php for ($y = $curYear - 2; $y <= $curYear + 1; $y++): ?>
                                <option value="<?= $y ?>" <?= $y === $curYear ? 'selected' : '' ?>><?= $y ?></option>
                            <?php endfor; ?>
                        </select>
                    </div>

                    <button type="button" class="header-icon-btn" id="privacyToggleBtn" onclick="FHTheme.togglePrivacy()" title="Visual Privacy Mode (Mask Sensitive Totals)" aria-pressed="false" aria-label="Toggle privacy masking">
                        <?= fhIcon('eye', 16) ?>
                    </button>

                    <?= fhThemeCapsuleSwitch('adminThemeToggle') ?>

                    <button type="button" class="header-icon-btn" onclick="FHUI.openModal('fhAppearanceModal')" title="Appearance & Wallpaper Studio" aria-label="Customize Appearance">
                        <?= fhIcon('palette', 16) ?>
                    </button>

                    <div class="popover-anchor">
                        <button type="button" class="header-icon-btn" id="notifBellBtn" onclick="fhToggleMenu('notifDropdown')" aria-label="Notifications">
                            <?= fhIcon('bell', 16) ?>
                            <span class="notif-badge-num" id="notifCountBadge" style="display:none">0</span>
                        </button>
                        <div class="popover-menu lg-elevated notif-dropdown" id="notifDropdown">
                            <div class="popover-header">
                                <span>Notifications</span>
                                <button type="button" class="btn btn-ghost btn-xs" onclick="markNotificationsRead(0)">Mark all read</button>
                            </div>
                            <div class="notif-list" id="notifList"></div>
                        </div>
                    </div>

                    <div class="popover-anchor">
                        <button type="button" class="profile-trigger" onclick="fhToggleMenu('profileDropdown')" aria-haspopup="true">
                            <span class="profile-chip-avatar"><?= e($initials) ?></span>
                            <span id="headerUserName" style="max-width:105px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?= e($userName) ?></span>
                            <?= fhIcon('chevron-down', 14) ?>
                        </button>
                        <div class="popover-menu lg-elevated profile-dropdown" id="profileDropdown">
                            <div style="padding:0.75rem 1rem;border-bottom:1px solid var(--border-color)">
                                <div style="font-weight:700;font-size:0.86rem" id="dropUserName"><?= e($userName) ?></div>
                                <div style="font-size:0.76rem;color:var(--text-secondary)" id="dropUserEmail"><?= e($user['email']) ?></div>
                            </div>
                            <button type="button" class="dropdown-item" onclick="fhCloseMenus(); FHUI.openModal('fhAppearanceModal');">
                                <?= fhIcon('palette', 15) ?> Appearance Studio
                            </button>
                            <button type="button" class="dropdown-item" onclick="fhCloseMenus(); showPage('security');">
                                <?= fhIcon('lock', 15) ?> Security &amp; 2FA
                            </button>
                            <button type="button" class="dropdown-item" onclick="fhCloseMenus(); showPage('settings');">
                                <?= fhIcon('settings', 15) ?> Organization Settings
                            </button>
                            <a class="dropdown-item danger" href="logout.php">
                                <?= fhIcon('logout', 15) ?> Sign Out
                            </a>
                        </div>
                    </div>
                </div>
            </header>

            <div class="dashboard-body">
                <!-- ==================== OVERVIEW PAGE ==================== -->
                <div class="page-content active" id="page-overview">
                    <div id="budgetAlertsBanner" style="display:none;margin-bottom:var(--space-4)"></div>

                    <section class="fh-hero-banner lg-frosted lg-interactive" aria-label="Period financial summary">
                        <div>
                            <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
                                <span class="badge badge-accent" id="heroPeriodBadge">Current Period</span>
                                <span id="heroTrendPill" class="badge badge-info" style="display:none"></span>
                            </div>
                            <div class="hero-balance-val num sensitive-copy-guard" id="heroApprovedVal">₹0.00</div>
                            <p style="font-size:0.88rem;color:var(--text-secondary);margin-bottom:14px">
                                Approved expenditure across <strong id="heroBranchCount">0</strong> active branches &middot;
                                Pending queue: <strong id="heroPendingVal" class="num">₹0.00</strong>
                            </p>
                            <div style="display:flex;gap:8px;flex-wrap:wrap">
                                <button type="button" class="btn btn-primary btn-sm" onclick="showPage('pending')">
                                    <?= fhIcon('clock', 15) ?> Review Queue (<span id="heroPendingCount">0</span>)
                                </button>
                                <button type="button" class="btn btn-secondary btn-sm" onclick="openCreateBranchModal()">
                                    <?= fhIcon('plus', 15) ?> New Branch
                                </button>
                                <button type="button" class="btn btn-secondary btn-sm" onclick="openInviteModal(0)">
                                    <?= fhIcon('mail', 15) ?> Invite Manager
                                </button>
                            </div>
                        </div>

                        <div style="display:flex;align-items:center;justify-content:space-around;gap:16px;flex-wrap:wrap">
                            <div id="heroRadialGauge" aria-label="Monthly budget utilization gauge"></div>
                            <div style="display:flex;flex-direction:column;gap:8px;min-width:165px">
                                <div>
                                    <span style="font-size:0.74rem;color:var(--text-secondary);display:block">Allocated Budget</span>
                                    <strong class="num sensitive-copy-guard" style="font-size:1.05rem" id="heroAllocatedVal">₹0.00</strong>
                                </div>
                                <div>
                                    <span style="font-size:0.74rem;color:var(--text-secondary);display:block">Available Balance</span>
                                    <strong class="num sensitive-copy-guard" style="font-size:1.05rem;color:var(--status-success)" id="heroRemainingVal">₹0.00</strong>
                                </div>
                            </div>
                        </div>
                    </section>

                    <!-- Swipeable Mobile / 4-Column KPI Strip -->
                    <section class="kpi-strip" aria-label="Key financial metrics">
                        <div class="kpi-card lg-frosted lg-interactive">
                            <div class="kpi-top">
                                <span class="kpi-icon"><?= fhIcon('wallet', 18) ?></span>
                                <span class="badge badge-success" id="statMonthUtil">0% used</span>
                            </div>
                            <h3 class="num sensitive-copy-guard" id="statMonthApproved">₹0.00</h3>
                            <p>Approved Spend (Period)</p>
                        </div>

                        <div class="kpi-card lg-frosted lg-interactive">
                            <div class="kpi-top">
                                <span class="kpi-icon"><?= fhIcon('clock', 18) ?></span>
                                <span class="badge badge-warning" id="statPendingCountBadge">0 pending</span>
                            </div>
                            <h3 class="num sensitive-copy-guard" id="statPendingAmount">₹0.00</h3>
                            <p>Awaiting Approval</p>
                        </div>

                        <div class="kpi-card lg-frosted lg-interactive">
                            <div class="kpi-top">
                                <span class="kpi-icon"><?= fhIcon('branch', 18) ?></span>
                                <span class="badge badge-info" id="statBranchTotalBadge">0 total</span>
                            </div>
                            <h3 class="num" id="statActiveBranches">0</h3>
                            <p>Active Branches</p>
                        </div>

                        <div class="kpi-card lg-frosted lg-interactive">
                            <div class="kpi-top">
                                <span class="kpi-icon"><?= fhIcon('shield', 18) ?></span>
                                <span class="badge badge-info" id="statRejectedBadge">0 rejected</span>
                            </div>
                            <h3 class="num sensitive-copy-guard" id="statMonthRemaining">₹0.00</h3>
                            <p>Available Budget (Period)</p>
                        </div>
                    </section>

                    <!-- Bento Drag-and-Drop + Keyboard Accessible Board -->
                    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;gap:10px;flex-wrap:wrap">
                        <span style="font-size:0.78rem;color:var(--text-secondary)">
                            Drag widget handles or use arrow buttons to customize your layout
                        </span>
                        <button type="button" class="btn btn-ghost btn-xs" onclick="resetBentoOrder()">
                            <?= fhIcon('refresh', 13) ?> Reset Layout
                        </button>
                    </div>

                    <div class="bento-board" id="adminBentoBoard">
                        <div class="dashboard-card lg-frosted bento-widget bento-span-8" data-widget-id="trend">
                            <div class="card-header">
                                <div style="display:flex;align-items:center;gap:8px">
                                    <span class="drag-handle" title="Drag to reorder"><?= fhIcon('grip', 16) ?></span>
                                    <h3>Monthly Expenditure Trajectory (<span id="chartYearLabel"><?= $curYear ?></span>)</h3>
                                </div>
                                <div style="display:flex;align-items:center;gap:10px">
                                    <div class="chart-legend">
                                        <span class="chart-legend-item"><span class="chart-legend-swatch" style="background:var(--fh-accent)"></span>Approved</span>
                                        <span class="chart-legend-item"><span class="chart-legend-swatch" style="background:var(--status-warning)"></span>Pending</span>
                                    </div>
                                    <button type="button" class="btn btn-ghost btn-xs" onclick="moveWidget('trend', -1)" aria-label="Move trend earlier">&larr;</button>
                                    <button type="button" class="btn btn-ghost btn-xs" onclick="moveWidget('trend', 1)" aria-label="Move trend later">&rarr;</button>
                                </div>
                            </div>
                            <div class="card-body">
                                <div class="canvas-chart-wrap"><canvas id="overviewTrendCanvas"></canvas></div>
                            </div>
                        </div>

                        <div class="dashboard-card lg-frosted bento-widget bento-span-4" data-widget-id="inbox">
                            <div class="card-header">
                                <div style="display:flex;align-items:center;gap:8px">
                                    <span class="drag-handle" title="Drag to reorder"><?= fhIcon('grip', 16) ?></span>
                                    <h3>Approval Inbox</h3>
                                </div>
                                <button type="button" class="btn btn-ghost btn-xs" onclick="showPage('pending')">View All</button>
                            </div>
                            <div class="card-body" id="overviewPendingInbox" style="padding:0.75rem 1rem"></div>
                        </div>

                        <div class="dashboard-card lg-frosted bento-widget bento-span-6" data-widget-id="insights">
                            <div class="card-header">
                                <div style="display:flex;align-items:center;gap:8px">
                                    <span class="drag-handle" title="Drag to reorder"><?= fhIcon('grip', 16) ?></span>
                                    <h3>Financial Insights &amp; Forecast</h3>
                                </div>
                                <span class="badge badge-info">Rule-Based Summary</span>
                            </div>
                            <div class="card-body" id="overviewInsightsList"></div>
                        </div>

                        <div class="dashboard-card lg-frosted bento-widget bento-span-6" data-widget-id="branches">
                            <div class="card-header">
                                <div style="display:flex;align-items:center;gap:8px">
                                    <span class="drag-handle" title="Drag to reorder"><?= fhIcon('grip', 16) ?></span>
                                    <h3>Branch Budget Utilization</h3>
                                </div>
                                <button type="button" class="btn btn-ghost btn-xs" onclick="showPage('branches')">Manage</button>
                            </div>
                            <div class="card-body" id="overviewBranchesList"></div>
                        </div>

                        <div class="dashboard-card lg-frosted bento-widget bento-span-6" data-widget-id="recurring">
                            <div class="card-header">
                                <div style="display:flex;align-items:center;gap:8px">
                                    <span class="drag-handle" title="Drag to reorder"><?= fhIcon('grip', 16) ?></span>
                                    <h3>Upcoming Recurring</h3>
                                </div>
                                <button type="button" class="btn btn-ghost btn-xs" onclick="showPage('recurring')">Schedules</button>
                            </div>
                            <div class="card-body" id="overviewRecurringList"></div>
                        </div>

                        <div class="dashboard-card lg-frosted bento-widget bento-span-6" data-widget-id="activity">
                            <div class="card-header">
                                <div style="display:flex;align-items:center;gap:8px">
                                    <span class="drag-handle" title="Drag to reorder"><?= fhIcon('grip', 16) ?></span>
                                    <h3>Recent Audit Activity</h3>
                                </div>
                                <button type="button" class="btn btn-secondary btn-xs" onclick="openBudgetModal(0)">Allocate Budget</button>
                            </div>
                            <div class="card-body" id="recentActivityList" style="max-height:290px;overflow-y:auto"></div>
                        </div>
                    </div>
                </div>

                <!-- ==================== APPROVAL INBOX PAGE ==================== -->
                <div class="page-content" id="page-pending">
                    <div id="bulkApproveBar" class="alert alert-info" style="display:none;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px">
                        <span><strong id="bulkCountLabel">0</strong> selected &middot; Total: <strong class="num" id="bulkSumLabel">₹0.00</strong></span>
                        <button type="button" class="btn btn-success btn-sm" onclick="bulkApproveSelected()">Approve Selected</button>
                    </div>

                    <div class="dashboard-card lg-frosted">
                        <div class="card-header">
                            <h3>Pending Approval Queue (<span id="pendingHeaderCount">0</span>)</h3>
                            <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
                                <select id="pendingBranchFilter" class="form-control" style="width:auto;min-height:36px" onchange="renderPendingTable()">
                                    <option value="">All Branches</option>
                                </select>
                                <select id="pendingCatFilter" class="form-control" style="width:auto;min-height:36px" onchange="renderPendingTable()">
                                    <option value="">All Categories</option>
                                </select>
                            </div>
                        </div>
                        <div class="table-responsive">
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th style="width:36px"><input type="checkbox" id="pendingSelectAll" onchange="toggleSelectAllPending(this.checked)" aria-label="Select all pending claims"></th>
                                        <th>Date</th>
                                        <th>Branch</th>
                                        <th>Category &amp; Indicators</th>
                                        <th>Submitted By</th>
                                        <th>Description / Vendor</th>
                                        <th style="text-align:right">Amount</th>
                                        <th>Receipt</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody id="pendingTableBody"></tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- ==================== ALL EXPENSES LEDGER PAGE ==================== -->
                <div class="page-content" id="page-all-expenses">
                    <div class="dashboard-card lg-frosted">
                        <div class="card-header">
                            <h3>Expense Ledger</h3>
                            <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
                                <div class="segmented-control" aria-label="Switch ledger view">
                                    <button type="button" class="seg-btn active" id="viewBtnTable" onclick="setExpenseViewMode('table')">
                                        <?= fhIcon('list', 14) ?> Table
                                    </button>
                                    <button type="button" class="seg-btn" id="viewBtnCard" onclick="setExpenseViewMode('card')">
                                        <?= fhIcon('grid', 14) ?> Cards
                                    </button>
                                </div>
                                <button type="button" class="btn btn-secondary btn-sm" onclick="exportExpensesCsv()">
                                    <?= fhIcon('download', 15) ?> CSV
                                </button>
                                <button type="button" class="btn btn-primary btn-sm" onclick="openReport('print')">
                                    <?= fhIcon('printer', 15) ?> Print PDF
                                </button>
                            </div>
                        </div>
                        <div class="filter-bar">
                            <input type="text" id="expSearch" class="form-control search-input" placeholder="Search description, vendor, branch, manager…" oninput="debouncedFilterExpenses()">
                            <select id="expBranchFilter" class="form-control" onchange="renderAllExpensesTable()">
                                <option value="">All Branches</option>
                            </select>
                            <select id="expCategoryFilter" class="form-control" onchange="renderAllExpensesTable()">
                                <option value="">All Categories</option>
                            </select>
                            <select id="expStatusFilter" class="form-control" onchange="renderAllExpensesTable()">
                                <option value="">All Statuses</option>
                                <option value="pending">Pending</option>
                                <option value="approved">Approved</option>
                                <option value="rejected">Rejected</option>
                                <option value="draft">Draft</option>
                                <option value="cancelled">Cancelled</option>
                            </select>
                            <input type="date" id="expFromDate" class="form-control" onchange="renderAllExpensesTable()" aria-label="From date">
                            <input type="date" id="expToDate" class="form-control" onchange="renderAllExpensesTable()" aria-label="To date">
                            <button type="button" class="btn btn-secondary btn-sm" onclick="resetExpenseFilters()">Reset</button>
                        </div>

                        <div id="allExpensesTableWrap" class="table-responsive">
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th class="sortable" data-sort="expense_date" onclick="sortExpenses('expense_date')">Date</th>
                                        <th class="sortable" data-sort="branch_name" onclick="sortExpenses('branch_name')">Branch</th>
                                        <th class="sortable" data-sort="category_name" onclick="sortExpenses('category_name')">Category</th>
                                        <th>Manager</th>
                                        <th>Description / Vendor</th>
                                        <th class="sortable" data-sort="amount" style="text-align:right" onclick="sortExpenses('amount')">Amount</th>
                                        <th class="sortable" data-sort="status" onclick="sortExpenses('status')">Status</th>
                                        <th>Receipt</th>
                                        <th>Details</th>
                                    </tr>
                                </thead>
                                <tbody id="allExpensesBody"></tbody>
                            </table>
                        </div>
                        <div id="allExpensesCardWrap" class="expense-cards-grid" style="display:none"></div>
                        <div class="table-pagination" id="expensesPagination"></div>
                    </div>
                </div>

                <!-- ==================== BRANCHES & BUDGETS PAGE ==================== -->
                <div class="page-content" id="page-branches">
                    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:1.1rem;flex-wrap:wrap;gap:12px">
                        <div>
                            <h2 style="font-size:1.15rem">Branches &amp; Budget Allocation</h2>
                            <p style="font-size:0.84rem;color:var(--text-secondary)">Manage branch caps, warning thresholds, and assigned managers.</p>
                        </div>
                        <div style="display:flex;gap:8px;flex-wrap:wrap">
                            <button type="button" class="btn btn-secondary" onclick="openBudgetModal(0)">Allocate Monthly Budget</button>
                            <button type="button" class="btn btn-primary" onclick="openCreateBranchModal()">
                                <?= fhIcon('plus', 16) ?> Create Branch
                            </button>
                        </div>
                    </div>
                    <div class="two-col-grid" id="branchesGrid"></div>
                </div>

                <!-- ==================== RECURRING EXPENSES PAGE ==================== -->
                <div class="page-content" id="page-recurring">
                    <div class="dashboard-card lg-frosted">
                        <div class="card-header">
                            <div>
                                <h3>Recurring Expense Schedules</h3>
                                <p style="font-size:0.78rem;color:var(--text-secondary)">Due reminders are evaluated when the workspace is accessed; normal manager submission &amp; approval remain preserved.</p>
                            </div>
                            <button type="button" class="btn btn-primary btn-sm" onclick="openRecurringModal(0)">
                                <?= fhIcon('plus', 15) ?> Add Recurring Schedule
                            </button>
                        </div>
                        <div class="table-responsive">
                            <table class="data-table">
                                <thead><tr><th>Title &amp; Vendor</th><th>Branch</th><th>Category</th><th style="text-align:right">Expected Amount</th><th>Frequency</th><th>Next Due</th><th>Status</th><th>Actions</th></tr></thead>
                                <tbody id="recurringTableBody"></tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- ==================== ANALYTICS PAGE ==================== -->
                <div class="page-content" id="page-analytics">
                    <div class="two-col-grid" style="margin-bottom:var(--space-5)">
                        <div class="dashboard-card lg-frosted">
                            <div class="card-header">
                                <h3>Branch Allocation vs Approved Spend</h3>
                                <div class="chart-legend">
                                    <span class="chart-legend-item"><span class="chart-legend-swatch" style="background:var(--fh-accent)"></span>Allocated</span>
                                    <span class="chart-legend-item"><span class="chart-legend-swatch" style="background:var(--fh-accent-secondary)"></span>Approved</span>
                                </div>
                            </div>
                            <div class="card-body">
                                <div class="canvas-chart-wrap"><canvas id="branchCompareCanvas"></canvas></div>
                            </div>
                        </div>

                        <div class="dashboard-card lg-frosted">
                            <div class="card-header"><h3>Category Distribution (Annual Approved)</h3></div>
                            <div class="card-body" style="display:flex;flex-direction:column;gap:14px">
                                <div class="canvas-chart-wrap" style="min-height:240px"><canvas id="categoryDonutCanvas"></canvas></div>
                                <div id="categoryLegendList" class="chart-legend" style="justify-content:center"></div>
                            </div>
                        </div>
                    </div>

                    <div class="two-col-grid">
                        <div class="dashboard-card lg-frosted">
                            <div class="card-header">
                                <h3>Daily Approved Spend Heatmap</h3>
                                <span class="badge badge-info" id="heatmapPeriodBadge">Period</span>
                            </div>
                            <div class="card-body" id="dailyHeatmapContainer"></div>
                        </div>

                        <div class="dashboard-card lg-frosted">
                            <div class="card-header"><h3>Category Breakdown &amp; Forecast</h3></div>
                            <div class="card-body" style="padding:0">
                                <div id="forecastBanner" style="padding:1rem 1.25rem;border-bottom:1px solid var(--border-color)"></div>
                                <div class="table-responsive">
                                    <table class="data-table">
                                        <thead><tr><th>Category</th><th style="text-align:right">Claims</th><th style="text-align:right">Approved</th><th style="text-align:right">Share</th></tr></thead>
                                        <tbody id="analyticsCategoryBody"></tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- ==================== REPORTS CENTER PAGE ==================== -->
                <div class="page-content" id="page-reports">
                    <div class="dashboard-card lg-frosted">
                        <div class="card-header"><h3>Financial Reporting Center</h3></div>
                        <div class="card-body">
                            <p style="color:var(--text-secondary);font-size:0.88rem;margin-bottom:1.1rem">
                                Export verified spreadsheets protected against formula injection or open printable PDF-ready packs.
                            </p>
                            <div class="two-col-grid" style="margin-bottom:1.25rem">
                                <div class="form-group">
                                    <label class="form-label" for="repType">Report Type</label>
                                    <select id="repType" class="form-control">
                                        <option value="expenses">Detailed Expense Ledger</option>
                                        <option value="branch_summary">Branch Summary &amp; Budget Status</option>
                                        <option value="category_summary">Category Breakdown Summary</option>
                                        <option value="budget_vs_actual">Monthly Budget vs Actual Report</option>
                                        <option value="vendor_summary">Vendor Expenditure Report</option>
                                        <option value="recurring_summary">Recurring Expense Schedule</option>
                                    </select>
                                </div>
                                <div class="form-group">
                                    <label class="form-label" for="repBranch">Branch Scope</label>
                                    <select id="repBranch" class="form-control"><option value="0">All Branches</option></select>
                                </div>
                                <div class="form-group">
                                    <label class="form-label" for="repStatus">Expense Status</label>
                                    <select id="repStatus" class="form-control">
                                        <option value="all">All Statuses</option>
                                        <option value="approved">Approved Only</option>
                                        <option value="pending">Pending Only</option>
                                        <option value="rejected">Rejected Only</option>
                                    </select>
                                </div>
                                <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px">
                                    <div class="form-group">
                                        <label class="form-label" for="repFrom">From Date</label>
                                        <input type="date" id="repFrom" class="form-control" value="<?= date('Y-m-01') ?>">
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label" for="repTo">To Date</label>
                                        <input type="date" id="repTo" class="form-control" value="<?= date('Y-m-d') ?>">
                                    </div>
                                </div>
                            </div>
                            <div style="display:flex;gap:10px;flex-wrap:wrap">
                                <button type="button" class="btn btn-primary" onclick="openReport('print')">
                                    <?= fhIcon('printer', 16) ?> Open Printable / PDF Report
                                </button>
                                <button type="button" class="btn btn-secondary" onclick="openReport('csv')">
                                    <?= fhIcon('download', 16) ?> Download Safe CSV
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- ==================== CATEGORIES PAGE ==================== -->
                <div class="page-content" id="page-categories">
                    <div class="dashboard-card lg-frosted">
                        <div class="card-header">
                            <h3>Expense Categories</h3>
                            <button type="button" class="btn btn-primary btn-sm" onclick="openCategoryModal(0)">
                                <?= fhIcon('plus', 15) ?> Add Category
                            </button>
                        </div>
                        <div class="table-responsive">
                            <table class="data-table">
                                <thead><tr><th>Category</th><th>Description</th><th>Usage</th><th>Status</th><th>Actions</th></tr></thead>
                                <tbody id="categoriesTableBody"></tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- ==================== USERS & MANAGER INVITATIONS PAGE ==================== -->
                <div class="page-content" id="page-users">
                    <div class="dashboard-card lg-frosted" style="margin-bottom:var(--space-5)">
                        <div class="card-header">
                            <h3>Users &amp; Branch Managers</h3>
                            <div style="display:flex;gap:8px;flex-wrap:wrap">
                                <button type="button" class="btn btn-secondary btn-sm" onclick="openInviteModal(0)">
                                    <?= fhIcon('mail', 15) ?> Issue Manager Invite
                                </button>
                                <button type="button" class="btn btn-primary btn-sm" onclick="openUserModal(0)">
                                    <?= fhIcon('plus', 15) ?> Add User Directly
                                </button>
                            </div>
                        </div>
                        <div class="table-responsive">
                            <table class="data-table">
                                <thead><tr><th>Name</th><th>Username / Email</th><th>Role</th><th>Assigned Branch</th><th>Status</th><th>Actions</th></tr></thead>
                                <tbody id="usersTableBody"></tbody>
                            </table>
                        </div>
                    </div>

                    <div class="dashboard-card lg-frosted">
                        <div class="card-header"><h3>Manager Invitation Tokens</h3></div>
                        <div class="table-responsive">
                            <table class="data-table">
                                <thead><tr><th>Invited Email</th><th>Target Branch</th><th>Expires</th><th>Status</th><th>Action</th></tr></thead>
                                <tbody id="invitationsTableBody"></tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- ==================== AUDIT TRAIL PAGE ==================== -->
                <div class="page-content" id="page-audit">
                    <div class="dashboard-card lg-frosted">
                        <div class="card-header">
                            <h3>Immutable Application Audit Trail</h3>
                            <input type="text" id="auditSearchInput" class="form-control" style="max-width:260px;min-height:36px" placeholder="Filter actions, actors, IP…" oninput="renderAuditTable()">
                        </div>
                        <div class="table-responsive">
                            <table class="data-table">
                                <thead><tr><th>Timestamp</th><th>Actor</th><th>Action</th><th>Details</th><th>Outcome</th><th>IP</th></tr></thead>
                                <tbody id="auditTableBody"></tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- ==================== SECURITY & PRIVACY CENTER ==================== -->
                <div class="page-content" id="page-security">
                    <div class="two-col-grid">
                        <div class="dashboard-card lg-frosted">
                            <div class="card-header"><h3>Two-Factor Authentication (TOTP)</h3></div>
                            <div class="card-body" id="secTotpCardBody">
                                <p style="color:var(--text-secondary);font-size:0.88rem">Loading security configuration…</p>
                            </div>
                        </div>

                        <div class="dashboard-card lg-frosted">
                            <div class="card-header"><h3>Governance &amp; Privacy Policies</h3></div>
                            <div class="card-body">
                                <form id="secPolicyForm" onsubmit="saveSecurityPolicies(event)">
                                    <div class="form-group">
                                        <label class="form-label" for="secOverspendPolicy">Branch Overspending Policy</label>
                                        <select id="secOverspendPolicy" class="form-control">
                                            <option value="allow_override">Allow Admin Approval Override (Audited)</option>
                                            <option value="strict">Strict Cap — Block Approval Over Allocated Budget</option>
                                        </select>
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label" for="secSessionTimeout">Idle Session Timeout (Minutes)</label>
                                        <input type="number" id="secSessionTimeout" class="form-control" min="15" max="720" value="60">
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label" for="secAutoPrivacy">Auto Privacy Mask on Inactivity</label>
                                        <select id="secAutoPrivacy" class="form-control">
                                            <option value="0">Disabled (Manual toggle only)</option>
                                            <option value="2">Mask balances after 2 minutes</option>
                                            <option value="5">Mask balances after 5 minutes</option>
                                            <option value="10">Mask balances after 10 minutes</option>
                                            <option value="15">Mask balances after 15 minutes</option>
                                        </select>
                                    </div>
                                    <div class="form-group">
                                        <label style="display:flex;align-items:center;gap:8px;font-size:0.87rem;cursor:pointer">
                                            <input type="checkbox" id="secWatermarkChk">
                                            <span>Enable non-intrusive user/business watermark on receipts &amp; reports</span>
                                        </label>
                                    </div>
                                    <div class="form-group">
                                        <label style="display:flex;align-items:center;gap:8px;font-size:0.87rem;cursor:pointer">
                                            <input type="checkbox" id="secCopyDeterChk">
                                            <span>Enable selective copy deterrence on sensitive ledger totals (visual deterrence only)</span>
                                        </label>
                                    </div>
                                    <button type="submit" class="btn btn-primary btn-sm">Save Security Policies</button>
                                </form>
                            </div>
                        </div>
                    </div>

                    <div class="two-col-grid" style="margin-top:var(--space-5)">
                        <div class="dashboard-card lg-frosted">
                            <div class="card-header">
                                <h3>Active Sessions</h3>
                                <button type="button" class="btn btn-danger btn-xs" onclick="revokeOtherSessions()">Revoke Other Sessions</button>
                            </div>
                            <div class="card-body" id="secSessionsList"></div>
                        </div>

                        <div class="dashboard-card lg-frosted">
                            <div class="card-header"><h3>Recent Security Events</h3></div>
                            <div class="card-body" id="secRecentEvents"></div>
                        </div>
                    </div>
                </div>

                <!-- ==================== ORGANIZATION SETTINGS PAGE ==================== -->
                <div class="page-content" id="page-settings">
                    <div class="dashboard-card lg-frosted" style="max-width:780px">
                        <div class="card-header">
                            <h3>Profile &amp; Organization Settings</h3>
                            <button type="button" class="btn btn-secondary btn-sm" onclick="FHUI.openModal('fhAppearanceModal')">
                                <?= fhIcon('palette', 15) ?> Appearance &amp; Wallpaper Studio
                            </button>
                        </div>
                        <div class="card-body">
                            <form id="settingsForm" onsubmit="saveSettings(event)">
                                <div class="two-col-grid">
                                    <div class="form-group">
                                        <label class="form-label" for="setFullName">Administrator Name</label>
                                        <input type="text" id="setFullName" class="form-control" required>
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label" for="setEmail">Account Email</label>
                                        <input type="email" id="setEmail" class="form-control" required>
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label" for="setPhone">Admin Phone</label>
                                        <input type="text" id="setPhone" class="form-control">
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label" for="setBizName">Organization Name</label>
                                        <input type="text" id="setBizName" class="form-control" required>
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label" for="setBizLoc">Location / HQ City</label>
                                        <input type="text" id="setBizLoc" class="form-control">
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label" for="setBizType">Business Sector</label>
                                        <input type="text" id="setBizType" class="form-control">
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label" for="setBizEmail">Organization Email</label>
                                        <input type="email" id="setBizEmail" class="form-control">
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label" for="setBizPhone">Organization Phone</label>
                                        <input type="text" id="setBizPhone" class="form-control">
                                    </div>
                                </div>
                                <hr style="border:none;border-top:1px solid var(--border-color);margin:1.25rem 0">
                                <h4 style="margin-bottom:0.85rem">Security — Change Password (Optional)</h4>
                                <div class="two-col-grid">
                                    <div class="form-group">
                                        <label class="form-label" for="setCurPass">Current Password</label>
                                        <input type="password" id="setCurPass" class="form-control" autocomplete="current-password">
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label" for="setNewPass">New Password (min 8 chars)</label>
                                        <input type="password" id="setNewPass" class="form-control" autocomplete="new-password">
                                    </div>
                                </div>
                                <button type="submit" class="btn btn-primary">Save Settings</button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <!-- Contextual Side Panel: Expense Inspection -->
    <div class="modal-overlay side-drawer-overlay" id="expenseDetailModal" role="dialog" aria-modal="true" aria-labelledby="expDetailTitle">
        <div class="modal modal-side-drawer">
            <div class="modal-header">
                <div>
                    <span class="badge badge-info" id="expDetailCode" style="margin-bottom:4px">#CLAIM</span>
                    <h2 id="expDetailTitle">Expense Inspection</h2>
                </div>
                <button type="button" class="modal-close" onclick="FHUI.closeModal('expenseDetailModal')" aria-label="Close panel">
                    <?= fhIcon('close', 18) ?>
                </button>
            </div>
            <div class="modal-body" id="expenseDetailBody"></div>
            <div class="modal-footer" id="expenseDetailFooter"></div>
        </div>
    </div>

    <!-- Modal: Reject / Reverse Reason -->
    <div class="modal-overlay" id="rejectModal" role="dialog" aria-modal="true" aria-labelledby="rejectTitle">
        <div class="modal lg-elevated" style="max-width:460px">
            <div class="modal-header">
                <h2 id="rejectTitle">Reject Expense Request</h2>
                <button type="button" class="modal-close" onclick="FHUI.closeModal('rejectModal')" aria-label="Close"><?= fhIcon('close', 18) ?></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="rejectExpenseId">
                <input type="hidden" id="rejectActionMode" value="reject">
                <div class="form-group">
                    <label class="form-label" for="rejectReasonInput">Mandatory Reason *</label>
                    <textarea id="rejectReasonInput" class="form-control" rows="3" placeholder="Provide audit justification…" required></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="FHUI.closeModal('rejectModal')">Cancel</button>
                <button type="button" class="btn btn-danger" onclick="submitRejectExpense()">Confirm</button>
            </div>
        </div>
    </div>

    <!-- Modal: Create / Edit Branch -->
    <div class="modal-overlay" id="branchModal" role="dialog" aria-modal="true" aria-labelledby="branchModalTitle">
        <div class="modal lg-elevated" style="max-width:600px">
            <div class="modal-header">
                <h2 id="branchModalTitle">Create Branch</h2>
                <button type="button" class="modal-close" onclick="FHUI.closeModal('branchModal')" aria-label="Close"><?= fhIcon('close', 18) ?></button>
            </div>
            <form id="branchForm" onsubmit="saveBranch(event)">
                <div class="modal-body">
                    <input type="hidden" id="branchEditId" value="0">
                    <div class="two-col-grid">
                        <div class="form-group">
                            <label class="form-label" for="branchName">Branch Name *</label>
                            <input type="text" id="branchName" class="form-control" required placeholder="e.g. Mumbai South Hub">
                        </div>
                        <div class="form-group" id="branchCodeGroup">
                            <label class="form-label" for="branchCodeInput">Branch Code (optional)</label>
                            <input type="text" id="branchCodeInput" class="form-control" placeholder="Auto-generated if blank">
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="branchCity">City *</label>
                            <input type="text" id="branchCity" class="form-control" required>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="branchState">State *</label>
                            <input type="text" id="branchState" class="form-control" required>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="branchBudget">Monthly Budget *</label>
                            <input type="number" id="branchBudget" class="form-control" step="0.01" min="0" required>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="branchThreshold">Warning Threshold (%)</label>
                            <input type="number" id="branchThreshold" class="form-control" min="10" max="100" value="80">
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="branchPhone">Phone</label>
                            <input type="text" id="branchPhone" class="form-control">
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="branchAddress">Street Address</label>
                            <input type="text" id="branchAddress" class="form-control">
                        </div>
                    </div>

                    <div id="createManagerWrap">
                        <hr style="border:none;border-top:1px solid var(--border-color);margin:0.9rem 0">
                        <div class="form-group">
                            <label class="form-label" for="branchMgrMode">Manager Assignment</label>
                            <select id="branchMgrMode" class="form-control" onchange="toggleBranchManagerInputs()">
                                <option value="new">Create New Branch Manager Account</option>
                                <option value="existing">Assign Existing Manager</option>
                                <option value="none">Leave Unassigned (Invite Later)</option>
                            </select>
                        </div>
                        <div id="newMgrFields" class="two-col-grid">
                            <div class="form-group">
                                <label class="form-label" for="mgrName">Manager Full Name *</label>
                                <input type="text" id="mgrName" class="form-control">
                            </div>
                            <div class="form-group">
                                <label class="form-label" for="mgrEmail">Manager Email *</label>
                                <input type="email" id="mgrEmail" class="form-control">
                            </div>
                            <div class="form-group">
                                <label class="form-label" for="mgrUsername">Username</label>
                                <input type="text" id="mgrUsername" class="form-control" placeholder="Auto-generated if blank">
                            </div>
                            <div class="form-group">
                                <label class="form-label" for="mgrPassword">Initial Password *</label>
                                <input type="password" id="mgrPassword" class="form-control" placeholder="Min 8 characters">
                            </div>
                        </div>
                        <div id="existingMgrField" class="form-group" style="display:none">
                            <label class="form-label" for="existingMgrSelect">Select Manager</label>
                            <select id="existingMgrSelect" class="form-control"></select>
                        </div>
                    </div>

                    <div id="editManagerWrap" class="form-group" style="display:none">
                        <label class="form-label" for="editMgrSelect">Assigned Branch Manager</label>
                        <select id="editMgrSelect" class="form-control"></select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="FHUI.closeModal('branchModal')">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save Branch</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal: Allocate Budget -->
    <div class="modal-overlay" id="budgetModal" role="dialog" aria-modal="true" aria-labelledby="budgetModalTitle">
        <div class="modal lg-elevated" style="max-width:460px">
            <div class="modal-header">
                <h2 id="budgetModalTitle">Allocate Monthly Budget</h2>
                <button type="button" class="modal-close" onclick="FHUI.closeModal('budgetModal')" aria-label="Close"><?= fhIcon('close', 18) ?></button>
            </div>
            <form id="budgetForm" onsubmit="saveBudgetAllocation(event)">
                <div class="modal-body">
                    <div class="form-group">
                        <label class="form-label" for="budgetBranchId">Branch *</label>
                        <select id="budgetBranchId" class="form-control" required></select>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="budgetCatId">Scope</label>
                        <select id="budgetCatId" class="form-control"><option value="0">Entire Branch Cap (Recommended)</option></select>
                    </div>
                    <div class="two-col-grid">
                        <div class="form-group">
                            <label class="form-label" for="budgetMonth">Month *</label>
                            <select id="budgetMonth" class="form-control" required>
                                <?php for ($m = 1; $m <= 12; $m++): ?>
                                    <option value="<?= $m ?>" <?= $m === $curMonth ? 'selected' : '' ?>><?= e(date('F', mktime(0, 0, 0, $m, 1))) ?></option>
                                <?php endfor; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="budgetYear">Year *</label>
                            <input type="number" id="budgetYear" class="form-control" value="<?= $curYear ?>" min="2020" max="2040" required>
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="budgetAmount">Allocated Amount *</label>
                        <input type="number" id="budgetAmount" class="form-control" step="0.01" min="0" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="budgetAdjReason">Adjustment Note</label>
                        <input type="text" id="budgetAdjReason" class="form-control" placeholder="e.g. Q4 seasonal expansion">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="FHUI.closeModal('budgetModal')">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save Allocation</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal: Manager Invitation -->
    <div class="modal-overlay" id="inviteModal" role="dialog" aria-modal="true" aria-labelledby="inviteModalTitle">
        <div class="modal lg-elevated" style="max-width:480px">
            <div class="modal-header">
                <h2 id="inviteModalTitle">Issue Manager Invitation</h2>
                <button type="button" class="modal-close" onclick="FHUI.closeModal('inviteModal')" aria-label="Close"><?= fhIcon('close', 18) ?></button>
            </div>
            <form id="inviteForm" onsubmit="submitInvitation(event)">
                <div class="modal-body">
                    <div class="form-group">
                        <label class="form-label" for="invBranchId">Branch *</label>
                        <select id="invBranchId" class="form-control" required></select>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="invEmail">Manager Work Email *</label>
                        <input type="email" id="invEmail" class="form-control" required placeholder="manager@company.com">
                    </div>
                    <div class="two-col-grid">
                        <div class="form-group">
                            <label class="form-label" for="invFullName">Full Name</label>
                            <input type="text" id="invFullName" class="form-control">
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="invHours">Valid For (Hours)</label>
                            <input type="number" id="invHours" class="form-control" min="1" max="168" value="48">
                        </div>
                    </div>
                    <div id="invResultBox" class="alert alert-success" style="display:none;flex-direction:column;gap:6px"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="FHUI.closeModal('inviteModal')">Close</button>
                    <button type="submit" class="btn btn-primary">Generate Invitation Token</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal: Recurring Expense -->
    <div class="modal-overlay" id="recurringModal" role="dialog" aria-modal="true" aria-labelledby="recModalTitle">
        <div class="modal lg-elevated" style="max-width:520px">
            <div class="modal-header">
                <h2 id="recModalTitle">Recurring Expense Schedule</h2>
                <button type="button" class="modal-close" onclick="FHUI.closeModal('recurringModal')" aria-label="Close"><?= fhIcon('close', 18) ?></button>
            </div>
            <form id="recurringForm" onsubmit="saveRecurring(event)">
                <div class="modal-body">
                    <input type="hidden" id="recEditId" value="0">
                    <div class="two-col-grid">
                        <div class="form-group">
                            <label class="form-label" for="recTitle">Expense Title *</label>
                            <input type="text" id="recTitle" class="form-control" required placeholder="e.g. Office Lease Rent">
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="recVendor">Vendor</label>
                            <input type="text" id="recVendor" class="form-control" placeholder="e.g. Skyline Properties">
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="recBranchId">Branch *</label>
                            <select id="recBranchId" class="form-control" required></select>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="recCategoryId">Category *</label>
                            <select id="recCategoryId" class="form-control" required></select>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="recAmount">Expected Amount *</label>
                            <input type="number" id="recAmount" class="form-control" step="0.01" min="0.01" required>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="recFrequency">Frequency</label>
                            <select id="recFrequency" class="form-control">
                                <option value="monthly">Monthly</option>
                                <option value="weekly">Weekly</option>
                                <option value="quarterly">Quarterly</option>
                                <option value="yearly">Yearly</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="recNextDue">Next Due Date *</label>
                            <input type="date" id="recNextDue" class="form-control" required value="<?= date('Y-m-d', strtotime('+7 days')) ?>">
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="recRemindDays">Remind Days Prior</label>
                            <input type="number" id="recRemindDays" class="form-control" min="0" max="30" value="5">
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="FHUI.closeModal('recurringModal')">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save Schedule</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal: Category -->
    <div class="modal-overlay" id="categoryModal" role="dialog" aria-modal="true" aria-labelledby="catModalTitle">
        <div class="modal lg-elevated" style="max-width:440px">
            <div class="modal-header">
                <h2 id="catModalTitle">Expense Category</h2>
                <button type="button" class="modal-close" onclick="FHUI.closeModal('categoryModal')" aria-label="Close"><?= fhIcon('close', 18) ?></button>
            </div>
            <form id="categoryForm" onsubmit="saveCategory(event)">
                <div class="modal-body">
                    <input type="hidden" id="catEditId" value="0">
                    <div class="form-group">
                        <label class="form-label" for="catName">Category Name *</label>
                        <input type="text" id="catName" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="catColor">Color Tag</label>
                        <input type="color" id="catColor" class="form-control" value="#376DE8" style="height:42px;padding:4px">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="catDesc">Description</label>
                        <textarea id="catDesc" class="form-control" rows="2"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="FHUI.closeModal('categoryModal')">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save Category</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal: User -->
    <div class="modal-overlay" id="userModal" role="dialog" aria-modal="true" aria-labelledby="userModalTitle">
        <div class="modal lg-elevated" style="max-width:540px">
            <div class="modal-header">
                <h2 id="userModalTitle">Add User</h2>
                <button type="button" class="modal-close" onclick="FHUI.closeModal('userModal')" aria-label="Close"><?= fhIcon('close', 18) ?></button>
            </div>
            <form id="userForm" onsubmit="saveUser(event)">
                <div class="modal-body">
                    <input type="hidden" id="userEditId" value="0">
                    <div class="two-col-grid">
                        <div class="form-group">
                            <label class="form-label" for="usrFullName">Full Name *</label>
                            <input type="text" id="usrFullName" class="form-control" required>
                        </div>
                        <div class="form-group" id="usrUsernameWrap">
                            <label class="form-label" for="usrUsername">Username *</label>
                            <input type="text" id="usrUsername" class="form-control" required>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="usrEmail">Email *</label>
                            <input type="email" id="usrEmail" class="form-control" required>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="usrPhone">Phone</label>
                            <input type="text" id="usrPhone" class="form-control">
                        </div>
                        <div class="form-group" id="usrRoleWrap">
                            <label class="form-label" for="usrRole">Role *</label>
                            <select id="usrRole" class="form-control" onchange="toggleUserBranchField()">
                                <option value="branch_manager">Branch Manager</option>
                                <option value="admin">Administrator</option>
                            </select>
                        </div>
                        <div class="form-group" id="usrBranchWrap">
                            <label class="form-label" for="usrBranchId">Assign Branch</label>
                            <select id="usrBranchId" class="form-control"><option value="">Unassigned</option></select>
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="usrPassword" id="usrPassLabel">Password *</label>
                        <input type="password" id="usrPassword" class="form-control" placeholder="Min 8 characters">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="FHUI.closeModal('userModal')">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save User</button>
                </div>
            </form>
        </div>
    </div>

    <?php require __DIR__ . '/../includes/app_overlays.php'; ?>

    <script src="../assets/js/theme.js?v=21"></script>
    <script src="../assets/js/motion.js?v=21"></script>
    <script src="../assets/js/ui.js?v=21"></script>
    <script src="../assets/js/command-palette.js?v=21"></script>
    <script src="../assets/js/charts.js?v=21"></script>
    <script>
        const CSRF_TOKEN = <?= json_encode($csrfToken) ?>;
        const DEFAULT_WIDGET_ORDER = ['trend', 'inbox', 'insights', 'branches', 'recurring', 'activity'];

        let state = null;
        let secState = null;
        let currentPage = 'overview';
        let expenseViewMode = 'table';
        let expSort = { key: 'expense_date', dir: 'desc' };
        let expPage = 1;
        let searchDebounceTimer = null;
        let selectedPendingIds = new Set();
        let prefsConfigured = false;

        const pageTitles = {
            'overview':     ['Overview', 'Overview'],
            'pending':      ['Approvals', 'Pending Queue'],
            'all-expenses': ['Expense Ledger', 'Expenses'],
            'branches':     ['Branches & Budgets', 'Branches'],
            'recurring':    ['Recurring Expenses', 'Recurring'],
            'analytics':    ['Financial Analytics', 'Analytics'],
            'reports':      ['Reporting Center', 'Reports'],
            'categories':   ['Expense Categories', 'Categories'],
            'users':        ['Managers & Invitations', 'Users'],
            'audit':        ['Audit Trail', 'Audit Logs'],
            'security':     ['Security & Privacy Center', 'Security'],
            'settings':     ['Profile & Organization', 'Settings']
        };

        function esc(s) { return FHUI.esc(s); }
        function toast(msg, type = 'success') { FHUI.toast(msg, type); }
        function curSym() { return state?.business?.currency_symbol || '₹'; }
        function money(v) {
            return curSym() + (Number(v) || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        }
        function fmtDate(d) {
            if (!d) return '—';
            const dt = new Date(d);
            return isNaN(dt.getTime()) ? d : dt.toLocaleDateString('en-IN', { day: '2-digit', month: 'short', year: 'numeric' });
        }
        function statusBadge(s) {
            const cls = s === 'approved' ? 'badge-success' : (s === 'rejected' ? 'badge-error' : (s === 'pending' ? 'badge-warning' : 'badge-info'));
            return `<span class="badge ${cls}">${esc(String(s || '').toUpperCase())}</span>`;
        }

        function fhCloseMenus() { document.querySelectorAll('.popover-menu').forEach(p => p.classList.remove('active')); }
        function fhToggleMenu(id) {
            const el = document.getElementById(id);
            if (!el) return;
            const wasActive = el.classList.contains('active');
            fhCloseMenus();
            if (!wasActive) el.classList.add('active');
        }
        document.addEventListener('click', (e) => { if (!e.target.closest('.popover-anchor')) fhCloseMenus(); });

        function toggleSidebar(forceOpen) {
            const sb = document.getElementById('sidebar');
            const bd = document.getElementById('sidebarBackdrop');
            const open = typeof forceOpen === 'boolean' ? forceOpen : !sb.classList.contains('active');
            sb.classList.toggle('active', open);
            bd.classList.toggle('active', open);
        }

        function toggleCollapseSidebar() {
            document.body.classList.toggle('sidebar-collapsed');
            setTimeout(() => renderVisibleCharts(), 260);
        }

        function showPage(pageId) {
            currentPage = pageId;
            document.querySelectorAll('.page-content').forEach(p => p.classList.remove('active'));
            const target = document.getElementById('page-' + pageId);
            if (target) target.classList.add('active');

            document.querySelectorAll('.sidebar-link').forEach(l => l.classList.remove('active'));
            const link = document.querySelector(`.sidebar-link[data-page="${pageId}"]`);
            if (link) link.classList.add('active');

            const pair = pageTitles[pageId] || ['Workspace', pageId];
            document.getElementById('pageTitle').textContent = pair[0];
            document.getElementById('breadcrumbPage').textContent = pair[1];
            toggleSidebar(false);
            if (pageId === 'security') loadSecurityCenter();
            setTimeout(() => renderVisibleCharts(), 50);
        }

        async function apiPost(payload) {
            const res = await fetch('../api/admin.php', {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF_TOKEN },
                body: JSON.stringify(Object.assign({}, payload, { csrf_token: CSRF_TOKEN }))
            });
            const data = await res.json();
            if (!res.ok || !data.success) throw new Error(data.message || 'Action failed');
            return data;
        }

        async function loadDashboard(silent = false) {
            try {
                const month = document.getElementById('periodMonth').value;
                const year = document.getElementById('periodYear').value;
                const res = await fetch(`../api/admin.php?action=dashboard_data&month=${month}&year=${year}`, { credentials: 'same-origin' });
                const data = await res.json();
                if (!res.ok || !data.success) {
                    if (res.status === 401) { window.location.href = 'login.php'; return; }
                    if (!silent) toast(data.message || 'Failed to load workspace data.', 'error');
                    return;
                }
                state = data;
                document.body.classList.toggle('copy-deterrence-on', !!data.business?.copy_deterrence);
                if (!prefsConfigured && window.FHTheme) {
                    prefsConfigured = true;
                    FHTheme.configureBackend('../api/preferences.php', CSRF_TOKEN, data.user.preferences || {});
                    if (FHTheme.configureAutoPrivacy) FHTheme.configureAutoPrivacy(data.user.auto_privacy_min || 0);
                    applySavedWidgetOrder((data.user.preferences || {}).widgetOrder);
                }
                renderAll();
            } catch (err) {
                if (!silent) toast('Unable to reach server.', 'error');
            }
        }

        function applySavedWidgetOrder(order) {
            const board = document.getElementById('adminBentoBoard');
            if (!board || !Array.isArray(order) || !order.length) return;
            const map = {};
            Array.from(board.children).forEach(el => { if (el.dataset.widgetId) map[el.dataset.widgetId] = el; });
            order.forEach(id => { if (map[id]) board.appendChild(map[id]); });
        }

        function moveWidget(widgetId, delta) {
            FHUI.moveBentoWidget('#adminBentoBoard', widgetId, delta, saveBentoOrder);
        }

        function saveBentoOrder(order) {
            if (window.FHTheme) FHTheme.setPref('widgetOrder', order);
            toast('Dashboard layout saved.');
        }

        function resetBentoOrder() {
            applySavedWidgetOrder(DEFAULT_WIDGET_ORDER);
            if (window.FHTheme) FHTheme.setPref('widgetOrder', DEFAULT_WIDGET_ORDER);
            toast('Widget layout restored to default.');
        }

        function renderAll() {
            if (!state) return;
            const s = state.summary;
            const mSelect = document.getElementById('periodMonth');
            const ySelect = document.getElementById('periodYear');
            const periodText = `${mSelect.options[mSelect.selectedIndex].text} ${ySelect.value}`;

            document.getElementById('pendingBadgeCount').textContent = s.pending_count;
            document.getElementById('pendingHeaderCount').textContent = s.pending_count;
            document.getElementById('heroPeriodBadge').textContent = periodText;
            document.getElementById('heroBranchCount').textContent = s.active_branches;
            document.getElementById('heroPendingCount').textContent = s.pending_count;
            document.getElementById('heroPendingVal').textContent = money(s.month_pending);
            document.getElementById('heroAllocatedVal').textContent = money(s.month_allocated);
            document.getElementById('heroRemainingVal').textContent = money(s.month_remaining);

            const trendPill = document.getElementById('heroTrendPill');
            if (s.prev_comparison_pct !== null && s.prev_comparison_pct !== undefined) {
                const pct = Number(s.prev_comparison_pct);
                trendPill.style.display = 'inline-flex';
                trendPill.className = `badge ${pct > 0 ? 'badge-warning' : 'badge-success'}`;
                trendPill.textContent = `${pct > 0 ? '+' : ''}${pct}% vs prior month`;
            } else {
                trendPill.style.display = 'none';
            }

            FHMotion.animateNumber(document.getElementById('heroApprovedVal'), s.month_approved, money);
            FHMotion.animateNumber(document.getElementById('statMonthApproved'), s.month_approved, money);
            FHMotion.animateNumber(document.getElementById('statPendingAmount'), s.pending_expenses, money);
            FHMotion.animateNumber(document.getElementById('statActiveBranches'), s.active_branches, v => String(Math.round(v)));
            FHMotion.animateNumber(document.getElementById('statMonthRemaining'), s.month_remaining, money);

            document.getElementById('statMonthUtil').textContent = `${s.month_utilization}% used`;
            document.getElementById('statMonthUtil').className = `badge ${s.month_utilization > 100 ? 'badge-error' : (s.month_utilization >= 80 ? 'badge-warning' : 'badge-success')}`;
            document.getElementById('statPendingCountBadge').textContent = `${s.pending_count} pending`;
            document.getElementById('statBranchTotalBadge').textContent = `${s.total_branches} total`;
            document.getElementById('statRejectedBadge').textContent = `${s.rejected_count} rejected`;
            document.getElementById('chartYearLabel').textContent = state.period.year;
            document.getElementById('heatmapPeriodBadge').textContent = periodText;

            FHCharts.renderRadialGauge(document.getElementById('heroRadialGauge'), s.month_utilization, 'Budget Used');

            renderBudgetAlertsBanner();
            populateFilterSelects();
            renderOverviewInbox();
            renderOverviewInsights();
            renderOverviewBranches();
            renderOverviewRecurring();
            renderRecentActivity();
            renderPendingTable();
            renderAllExpensesTable();
            renderBranchesGrid();
            renderRecurringTable();
            renderCategoriesTable();
            renderUsersAndInvitations();
            renderAuditTable();
            renderNotifications();
            populateSettingsForm();
            renderVisibleCharts();
        }

        function renderVisibleCharts() {
            if (!state) return;
            if (currentPage === 'overview') {
                const labels = state.monthly_trend.map(r => r.label);
                FHCharts.drawAreaTrendChart(document.getElementById('overviewTrendCanvas'), labels, [
                    { label: 'Approved Spend', values: state.monthly_trend.map(r => r.approved), color: 'primary' },
                    { label: 'Pending Review', values: state.monthly_trend.map(r => r.pending), color: 'warning' }
                ], curSym());
            }
            if (currentPage === 'analytics') renderAnalytics();
        }

        function renderBudgetAlertsBanner() {
            const box = document.getElementById('budgetAlertsBanner');
            const alerts = state.budget_alerts || [];
            if (!alerts.length) { box.style.display = 'none'; box.innerHTML = ''; return; }
            box.style.display = 'block';
            box.innerHTML = `
                <div class="alert alert-warning" style="justify-content:space-between;flex-wrap:wrap;gap:10px">
                    <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap">
                        <?= fhIcon('alert', 18) ?>
                        <div>
                            <strong>Branch Budget Threshold Notice:</strong>
                            ${alerts.map(a => `${esc(a.branch_name)} is at ${a.utilization}% (${a.over_budget ? 'over budget' : 'threshold ' + a.threshold + '%'})`).join(' &middot; ')}
                        </div>
                    </div>
                    <button type="button" class="btn btn-secondary btn-xs" onclick="showPage('branches')">Review Budgets</button>
                </div>
            `;
        }

        function populateFilterSelects() {
            const branches = state.branches || [];
            const cats = state.categories || [];
            const bOpts = '<option value="">All Branches</option>' + branches.map(b => `<option value="${b.id}">${esc(b.name)} (${esc(b.code)})</option>`).join('');
            const cOpts = '<option value="">All Categories</option>' + cats.map(c => `<option value="${c.id}">${esc(c.name)}</option>`).join('');

            ['pendingBranchFilter', 'expBranchFilter', 'repBranch', 'usrBranchId', 'budgetBranchId', 'invBranchId', 'recBranchId'].forEach(id => {
                const el = document.getElementById(id);
                if (!el) return;
                const prev = el.value;
                if (id === 'repBranch') el.innerHTML = '<option value="0">All Branches</option>' + branches.map(b => `<option value="${b.id}">${esc(b.name)}</option>`).join('');
                else if (id === 'usrBranchId') el.innerHTML = '<option value="">Unassigned</option>' + branches.map(b => `<option value="${b.id}">${esc(b.name)} (${esc(b.code)})</option>`).join('');
                else if (id === 'budgetBranchId' || id === 'invBranchId' || id === 'recBranchId') el.innerHTML = branches.map(b => `<option value="${b.id}">${esc(b.name)} (${esc(b.code)})</option>`).join('');
                else el.innerHTML = bOpts;
                if (prev) el.value = prev;
            });

            ['expCategoryFilter', 'pendingCatFilter', 'budgetCatId', 'recCategoryId'].forEach(id => {
                const el = document.getElementById(id);
                if (!el) return;
                const prev = el.value;
                if (id === 'budgetCatId') el.innerHTML = '<option value="0">Entire Branch Cap (Recommended)</option>' + cats.map(c => `<option value="${c.id}">Category Cap: ${esc(c.name)}</option>`).join('');
                else if (id === 'recCategoryId') el.innerHTML = cats.map(c => `<option value="${c.id}">${esc(c.name)}</option>`).join('');
                else el.innerHTML = cOpts;
                if (prev) el.value = prev;
            });
        }

        function renderOverviewInbox() {
            const box = document.getElementById('overviewPendingInbox');
            const rows = (state.pending_requests || []).slice(0, 4);
            if (!rows.length) {
                box.innerHTML = `<div class="empty-state" style="padding:1.5rem 0.5rem">${FHUI.emptySvg('pending')}<h3>Queue Clear</h3><p style="font-size:0.82rem">No pending requests awaiting decision.</p></div>`;
                return;
            }
            box.innerHTML = rows.map(e => `
                <div class="activity-item" style="justify-content:space-between;align-items:center">
                    <div style="min-width:0">
                        <h4 style="font-size:0.84rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">${esc(e.description)}</h4>
                        <span style="font-size:0.75rem;color:var(--text-secondary)">${esc(e.branch_name)} &middot; <strong class="num">${money(e.amount)}</strong> ${(e.warnings && e.warnings.length) ? '<span class="badge badge-warning">Review</span>' : ''}</span>
                    </div>
                    <button type="button" class="btn btn-secondary btn-xs" onclick="openExpenseDetail(${e.id})">Inspect</button>
                </div>
            `).join('');
        }

        function renderOverviewInsights() {
            const box = document.getElementById('overviewInsightsList');
            const ins = state.insights || [];
            const fc = state.forecast || {};
            let html = '';
            if (fc.available) {
                html += `<div class="alert alert-info" style="margin-bottom:10px"><div><strong>${esc(fc.label)}: <span class="num">${money(fc.estimate)}</span></strong><br><small style="color:var(--text-secondary)">${esc(fc.methodology)}</small></div></div>`;
            } else {
                html += `<div style="font-size:0.81rem;color:var(--text-secondary);margin-bottom:10px;padding:8px 10px;border-radius:10px;background:var(--lg-clear-bg);border:1px solid var(--border-color)"><strong>Spending Forecast:</strong> ${esc(fc.methodology || 'Insufficient history.')}</div>`;
            }
            if (!ins.length) {
                html += '<p style="font-size:0.84rem;color:var(--text-secondary)">All branches are operating cleanly within normal thresholds.</p>';
            } else {
                html += ins.map(i => `
                    <div class="activity-item">
                        <span class="activity-dot" style="background:${i.type === 'danger' ? 'var(--status-error)' : (i.type === 'warning' ? 'var(--status-warning)' : 'var(--fh-accent)')}"></span>
                        <div class="activity-content">
                            <h4>${esc(i.title)}</h4>
                            <span>${esc(i.detail)}</span>
                        </div>
                    </div>
                `).join('');
            }
            box.innerHTML = html;
        }

        function renderOverviewBranches() {
            const box = document.getElementById('overviewBranchesList');
            const branches = state.branches || [];
            if (!branches.length) {
                box.innerHTML = `<div class="empty-state">${FHUI.emptySvg('branch')}<h3>No Branches</h3><p style="font-size:0.83rem">Create your first branch to begin.</p></div>`;
                return;
            }
            box.innerHTML = branches.slice(0, 5).map(b => {
                const util = Number(b.utilization) || 0;
                const thresh = Number(b.warning_threshold) || 80;
                const fillCls = util > 100 ? 'danger' : (util >= thresh ? 'warning' : '');
                return `
                    <div style="margin-bottom:0.95rem">
                        <div style="display:flex;justify-content:space-between;align-items:baseline;margin-bottom:4px;gap:8px">
                            <span style="font-weight:600;font-size:0.86rem">${esc(b.name)} <small style="color:var(--text-secondary)">(${esc(b.code)})</small></span>
                            <span class="num" style="font-size:0.8rem;color:var(--text-secondary)">${money(b.spent)} / ${money(b.allocated)} (${util}%)</span>
                        </div>
                        <div class="progress-bar"><div class="progress-fill ${fillCls}" style="width:${Math.min(100, util)}%"></div></div>
                    </div>
                `;
            }).join('');
        }

        function renderOverviewRecurring() {
            const box = document.getElementById('overviewRecurringList');
            const rows = (state.recurring_expenses || []).filter(r => Number(r.is_active) === 1).slice(0, 4);
            if (!rows.length) {
                box.innerHTML = `<div class="empty-state" style="padding:1.25rem"><p style="font-size:0.84rem">No upcoming recurring schedules. Add rent, utilities, or retainers cleanly.</p></div>`;
                return;
            }
            box.innerHTML = rows.map(r => `
                <div class="activity-item" style="justify-content:space-between;align-items:center">
                    <div>
                        <h4 style="font-size:0.85rem">${esc(r.title)}</h4>
                        <span style="font-size:0.75rem;color:var(--text-secondary)">${esc(r.branch_name)} &middot; Due ${fmtDate(r.next_due_date)} (${esc(r.frequency)})</span>
                    </div>
                    <strong class="num" style="font-size:0.86rem">${money(r.expected_amount)}</strong>
                </div>
            `).join('');
        }

        function renderRecentActivity() {
            const box = document.getElementById('recentActivityList');
            const acts = state.recent_activity || [];
            if (!acts.length) {
                box.innerHTML = `<div class="empty-state" style="padding:1.25rem"><p>No recent audit activity yet.</p></div>`;
                return;
            }
            box.innerHTML = acts.map(a => {
                const dotColor = a.action.includes('approve') ? 'var(--status-success)' : (a.action.includes('reject') || a.action.includes('fail') ? 'var(--status-error)' : 'var(--fh-accent)');
                return `
                    <div class="activity-item">
                        <span class="activity-dot" style="background:${dotColor}"></span>
                        <div class="activity-content">
                            <h4>${esc(a.actor_name)} — ${esc(a.action.replace(/_/g, ' '))}</h4>
                            <span>${esc(a.details || '')} &middot; ${fmtDate(a.created_at)}</span>
                        </div>
                    </div>
                `;
            }).join('');
        }

        function renderPendingTable() {
            const tbody = document.getElementById('pendingTableBody');
            const bf = document.getElementById('pendingBranchFilter').value;
            const cf = document.getElementById('pendingCatFilter').value;
            let rows = state.pending_requests || [];
            if (bf) rows = rows.filter(r => String(r.branch_id) === bf);
            if (cf) rows = rows.filter(r => String(r.category_id) === cf);

            if (!rows.length) {
                tbody.innerHTML = `<tr><td colspan="9"><div class="empty-state">${FHUI.emptySvg('pending')}<h3>Queue Empty</h3><p>All pending expense claims in this filter have been processed.</p></div></td></tr>`;
                selectedPendingIds.clear();
                updateBulkBar();
                return;
            }

            tbody.innerHTML = rows.map(e => {
                const warnHtml = (e.warnings && e.warnings.length)
                    ? `<div style="margin-top:4px"><span class="badge badge-warning" title="${esc(e.warnings[0].message)}">Review Alert</span></div>` : '';
                return `
                    <tr>
                        <td><input type="checkbox" ${selectedPendingIds.has(Number(e.id)) ? 'checked' : ''} onchange="togglePendingSelection(${e.id}, this.checked)" aria-label="Select claim #${e.id}"></td>
                        <td>${fmtDate(e.expense_date)}</td>
                        <td><strong>${esc(e.branch_name)}</strong><br><small style="color:var(--text-secondary)">${esc(e.branch_code)}</small></td>
                        <td><span class="badge badge-info" style="border-left:3px solid ${esc(e.category_color || '#376DE8')}">${esc(e.category_name)}</span>${warnHtml}</td>
                        <td>${esc(e.submitted_by_name)}</td>
                        <td style="max-width:220px">${esc(e.description)}${e.vendor_name ? `<br><small style="color:var(--text-secondary)">Vendor: ${esc(e.vendor_name)}</small>` : ''}</td>
                        <td class="num" style="text-align:right;font-weight:700">${money(e.amount)}</td>
                        <td>${e.receipt_path ? `<button type="button" class="btn btn-secondary btn-xs" onclick="viewReceipt(${e.id}, '${esc(e.receipt_filename || 'receipt')}')">View</button>` : '<span style="color:var(--text-muted)">None</span>'}</td>
                        <td style="white-space:nowrap">
                            <button type="button" class="btn btn-success btn-xs" onclick="approveExpense(${e.id})">Approve</button>
                            <button type="button" class="btn btn-danger btn-xs" onclick="openRejectModal(${e.id})">Reject</button>
                            <button type="button" class="btn btn-ghost btn-xs" onclick="openExpenseDetail(${e.id})">Inspect</button>
                        </td>
                    </tr>
                `;
            }).join('');
            updateBulkBar();
        }

        function togglePendingSelection(id, checked) {
            if (checked) selectedPendingIds.add(Number(id));
            else selectedPendingIds.delete(Number(id));
            updateBulkBar();
        }

        function toggleSelectAllPending(checked) {
            selectedPendingIds.clear();
            if (checked) {
                (state.pending_requests || []).forEach(r => selectedPendingIds.add(Number(r.id)));
            }
            renderPendingTable();
        }

        function updateBulkBar() {
            const bar = document.getElementById('bulkApproveBar');
            const rows = (state.pending_requests || []).filter(r => selectedPendingIds.has(Number(r.id)));
            if (!rows.length) { bar.style.display = 'none'; return; }
            const sum = rows.reduce((a, b) => a + Number(b.amount || 0), 0);
            document.getElementById('bulkCountLabel').textContent = rows.length;
            document.getElementById('bulkSumLabel').textContent = money(sum);
            bar.style.display = 'flex';
        }

        async function bulkApproveSelected() {
            const ids = Array.from(selectedPendingIds);
            if (!ids.length) return;
            const rows = (state.pending_requests || []).filter(r => selectedPendingIds.has(Number(r.id)));
            const sum = rows.reduce((a, b) => a + Number(b.amount || 0), 0);
            const ok = await FHUI.confirm({
                title: 'Confirm Bulk Approval',
                message: `Approve ${ids.length} selected expense claims totaling ${money(sum)}? Partial failures under strict budget rules will be skipped and reported accurately.`,
                confirmLabel: `Approve ${ids.length} Claims`
            });
            if (!ok) return;
            try {
                const res = await apiPost({ action: 'bulk_approve_expenses', expense_ids: ids });
                selectedPendingIds.clear();
                toast(res.message, (res.failed && res.failed.length) ? 'warning' : 'success');
                await loadDashboard();
            } catch (err) {
                toast(err.message, 'error');
            }
        }

        function setExpenseViewMode(mode) {
            expenseViewMode = mode;
            document.getElementById('viewBtnTable').classList.toggle('active', mode === 'table');
            document.getElementById('viewBtnCard').classList.toggle('active', mode === 'card');
            document.getElementById('allExpensesTableWrap').style.display = mode === 'table' ? 'block' : 'none';
            document.getElementById('allExpensesCardWrap').style.display = mode === 'card' ? 'grid' : 'none';
            renderAllExpensesTable();
        }

        function sortExpenses(key) {
            if (expSort.key === key) expSort.dir = expSort.dir === 'asc' ? 'desc' : 'asc';
            else { expSort.key = key; expSort.dir = (key === 'amount' || key === 'expense_date') ? 'desc' : 'asc'; }
            document.querySelectorAll('#page-all-expenses th.sortable').forEach(th => {
                th.classList.remove('sort-asc', 'sort-desc');
                if (th.dataset.sort === expSort.key) th.classList.add(expSort.dir === 'asc' ? 'sort-asc' : 'sort-desc');
            });
            expPage = 1;
            renderAllExpensesTable();
        }

        function debouncedFilterExpenses() {
            clearTimeout(searchDebounceTimer);
            searchDebounceTimer = setTimeout(() => { expPage = 1; renderAllExpensesTable(); }, 180);
        }

        function resetExpenseFilters() {
            ['expSearch', 'expBranchFilter', 'expCategoryFilter', 'expStatusFilter', 'expFromDate', 'expToDate'].forEach(id => {
                const el = document.getElementById(id);
                if (el) el.value = '';
            });
            expPage = 1;
            renderAllExpensesTable();
        }

        function getFilteredExpenses() {
            const q = (document.getElementById('expSearch').value || '').trim().toLowerCase();
            const b = document.getElementById('expBranchFilter').value;
            const c = document.getElementById('expCategoryFilter').value;
            const st = document.getElementById('expStatusFilter').value;
            const fd = document.getElementById('expFromDate').value;
            const td = document.getElementById('expToDate').value;

            let rows = (state.expenses || []).filter(e => {
                if (b && String(e.branch_id) !== b) return false;
                if (c && String(e.category_id) !== c) return false;
                if (st && e.status !== st) return false;
                if (fd && e.expense_date < fd) return false;
                if (td && e.expense_date > td) return false;
                if (q) {
                    const hay = `${e.description} ${e.vendor_name || ''} ${e.branch_name} ${e.category_name} ${e.submitted_by_name}`.toLowerCase();
                    if (!hay.includes(q)) return false;
                }
                return true;
            });
            return FHUI.sortRows(rows, expSort.key, expSort.dir);
        }

        function renderAllExpensesTable() {
            const filtered = getFilteredExpenses();
            const pgMeta = FHUI.paginate(filtered, expPage, 10);
            expPage = pgMeta.page;
            const rows = pgMeta.items;
            const tbody = document.getElementById('allExpensesBody');
            const cardWrap = document.getElementById('allExpensesCardWrap');

            if (!rows.length) {
                const emptyHtml = `<div class="empty-state">${FHUI.emptySvg('ledger')}<h3>No Matching Records</h3><p>Broaden your filter criteria or create a new expense claim.</p></div>`;
                tbody.innerHTML = `<tr><td colspan="9">${emptyHtml}</td></tr>`;
                cardWrap.innerHTML = `<div style="grid-column:1/-1">${emptyHtml}</div>`;
            } else {
                tbody.innerHTML = rows.map(e => `
                    <tr>
                        <td>${fmtDate(e.expense_date)}</td>
                        <td><strong>${esc(e.branch_name)}</strong></td>
                        <td><span class="badge badge-info" style="border-left:3px solid ${esc(e.category_color || '#376DE8')}">${esc(e.category_name)}</span></td>
                        <td>${esc(e.submitted_by_name)}</td>
                        <td style="max-width:220px">${esc(e.description)}${e.vendor_name ? `<br><small style="color:var(--text-secondary)">Vendor: ${esc(e.vendor_name)}</small>` : ''}</td>
                        <td class="num sensitive-copy-guard" style="text-align:right;font-weight:700">${money(e.amount)}</td>
                        <td>${statusBadge(e.status)}</td>
                        <td>${e.receipt_path ? `<button type="button" class="btn btn-secondary btn-xs" onclick="viewReceipt(${e.id}, '${esc(e.receipt_filename || 'receipt')}')">View</button>` : '—'}</td>
                        <td><button type="button" class="btn btn-ghost btn-xs" onclick="openExpenseDetail(${e.id})">Inspect</button></td>
                    </tr>
                `).join('');

                cardWrap.innerHTML = rows.map(e => `
                    <article class="expense-card-item">
                        <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:8px">
                            <span class="badge badge-info">${esc(e.category_name)}</span>
                            ${statusBadge(e.status)}
                        </div>
                        <h4 style="font-size:0.95rem">${esc(e.description)}</h4>
                        <div class="num sensitive-copy-guard" style="font-size:1.25rem;font-weight:800">${money(e.amount)}</div>
                        <div style="font-size:0.78rem;color:var(--text-secondary)">
                            ${esc(e.branch_name)} &middot; ${esc(e.submitted_by_name)} &middot; ${fmtDate(e.expense_date)}
                        </div>
                        <div style="display:flex;gap:8px;margin-top:auto;padding-top:8px">
                            <button type="button" class="btn btn-secondary btn-xs" style="flex:1" onclick="openExpenseDetail(${e.id})">Inspect</button>
                            ${e.receipt_path ? `<button type="button" class="btn btn-ghost btn-xs" onclick="viewReceipt(${e.id}, '${esc(e.receipt_filename || 'receipt')}')">Receipt</button>` : ''}
                        </div>
                    </article>
                `).join('');
            }
            FHUI.renderPagination('expensesPagination', pgMeta, (p) => { expPage = p; renderAllExpensesTable(); });
        }

        function openExpenseDetail(expenseId) {
            const exp = (state.pending_requests || []).find(x => Number(x.id) === Number(expenseId))
                     || (state.expenses || []).find(x => Number(x.id) === Number(expenseId));
            if (!exp) return;

            document.getElementById('expDetailCode').textContent = `CLAIM #${exp.id}`;
            document.getElementById('expDetailTitle').textContent = exp.category_name;

            const warningsHtml = (exp.warnings && exp.warnings.length)
                ? exp.warnings.map(w => `<div class="alert alert-warning" style="margin-bottom:10px;font-size:0.83rem"><?= fhIcon('alert', 16) ?> <span>${esc(w.message)}</span></div>`).join('')
                : '';

            const hist = exp.status_history || [];
            const timelineHtml = hist.length
                ? `<div class="timeline">${hist.map(h => `
                        <div class="timeline-step ${h.to_status === 'approved' ? 'done' : (h.to_status === 'rejected' || h.to_status === 'cancelled' ? 'rejected' : 'pending')}">
                            <strong>${esc(h.to_status.toUpperCase())} — ${esc(h.actor_name)}</strong>
                            <span>${esc(h.note || '')} &middot; ${fmtDate(h.created_at)}</span>
                        </div>`).join('')}</div>`
                : `<div class="timeline">
                        <div class="timeline-step done"><strong>Submitted by ${esc(exp.submitted_by_name)}</strong><span>${fmtDate(exp.created_at || exp.expense_date)}</span></div>
                        <div class="timeline-step ${exp.status === 'pending' ? 'pending' : (exp.status === 'approved' ? 'done' : 'rejected')}">
                            <strong>${esc(exp.status.toUpperCase())}</strong><span>${exp.approval_date ? fmtDate(exp.approval_date) : 'Awaiting decision'}</span>
                        </div>
                   </div>`;

            document.getElementById('expenseDetailBody').innerHTML = `
                ${warningsHtml}
                <div class="lg-clear" style="border-radius:var(--radius-lg);padding:1rem;margin-bottom:1rem">
                    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px">
                        <span style="font-size:0.78rem;color:var(--text-secondary)">Claim Amount</span>
                        ${statusBadge(exp.status)}
                    </div>
                    <div class="num sensitive-copy-guard" style="font-size:1.85rem;font-weight:800">${money(exp.amount)}</div>
                </div>
                <div style="display:grid;gap:10px;font-size:0.88rem">
                    <div><span style="color:var(--text-secondary)">Branch:</span> <strong>${esc(exp.branch_name)} (${esc(exp.branch_code)})</strong></div>
                    ${exp.vendor_name ? `<div><span style="color:var(--text-secondary)">Vendor:</span> <strong>${esc(exp.vendor_name)}</strong></div>` : ''}
                    <div><span style="color:var(--text-secondary)">Expense Date:</span> <strong>${fmtDate(exp.expense_date)}</strong></div>
                    <div><span style="color:var(--text-secondary)">Description:</span><p style="margin-top:4px">${esc(exp.description)}</p></div>
                    ${exp.notes ? `<div><span style="color:var(--text-secondary)">Encrypted Notes:</span><p style="margin-top:4px;background:var(--lg-clear-bg);padding:8px 10px;border-radius:8px">${esc(exp.notes)}</p></div>` : ''}
                    ${exp.rejection_reason ? `<div class="alert alert-error"><strong>Notice:</strong> ${esc(exp.rejection_reason)}</div>` : ''}
                    ${exp.receipt_path ? `<div><button type="button" class="btn btn-secondary btn-sm" onclick="viewReceipt(${exp.id}, '${esc(exp.receipt_filename || 'receipt')}')">View Encrypted Receipt (${esc(exp.receipt_filename || 'File')})</button></div>` : ''}
                </div>
                ${timelineHtml}
            `;

            const footer = document.getElementById('expenseDetailFooter');
            if (exp.status === 'pending') {
                footer.innerHTML = `
                    <button type="button" class="btn btn-danger" onclick="FHUI.closeModal('expenseDetailModal'); openRejectModal(${exp.id});">Reject</button>
                    <button type="button" class="btn btn-success" onclick="FHUI.closeModal('expenseDetailModal'); approveExpense(${exp.id});">Approve Expense</button>
                `;
            } else if (exp.status === 'approved') {
                footer.innerHTML = `
                    <button type="button" class="btn btn-danger btn-sm" onclick="FHUI.closeModal('expenseDetailModal'); openReverseModal(${exp.id});">Reverse Approved</button>
                    <button type="button" class="btn btn-secondary" onclick="FHUI.closeModal('expenseDetailModal')">Close</button>
                `;
            } else {
                footer.innerHTML = `<button type="button" class="btn btn-secondary" onclick="FHUI.closeModal('expenseDetailModal')">Close</button>`;
            }
            FHUI.openModal('expenseDetailModal');
        }

        async function approveExpense(id) {
            const ok = await FHUI.confirm({
                title: 'Approve Expense Request',
                message: 'Approving updates approved branch expenditure and sends a confirmation notification.',
                confirmLabel: 'Approve Expense'
            });
            if (!ok) return;
            try {
                const res = await apiPost({ action: 'approve_expense', expense_id: id });
                toast(res.message);
                await loadDashboard();
            } catch (err) {
                toast(err.message, 'error');
            }
        }

        function openRejectModal(id) {
            document.getElementById('rejectExpenseId').value = id;
            document.getElementById('rejectActionMode').value = 'reject';
            document.getElementById('rejectTitle').textContent = 'Reject Expense Request';
            document.getElementById('rejectReasonInput').value = '';
            FHUI.openModal('rejectModal');
        }

        function openReverseModal(id) {
            document.getElementById('rejectExpenseId').value = id;
            document.getElementById('rejectActionMode').value = 'reverse';
            document.getElementById('rejectTitle').textContent = 'Reverse Approved Expense';
            document.getElementById('rejectReasonInput').value = '';
            FHUI.openModal('rejectModal');
        }

        async function submitRejectExpense() {
            const id = Number(document.getElementById('rejectExpenseId').value);
            const mode = document.getElementById('rejectActionMode').value;
            const reason = document.getElementById('rejectReasonInput').value.trim();
            if (reason.length < 3) { toast('Provide a reason (minimum 3 characters).', 'warning'); return; }
            try {
                const res = await apiPost({ action: mode === 'reverse' ? 'reverse_expense' : 'reject_expense', expense_id: id, reason });
                FHUI.closeModal('rejectModal');
                toast(res.message);
                await loadDashboard();
            } catch (err) {
                toast(err.message, 'error');
            }
        }

        function renderBranchesGrid() {
            const grid = document.getElementById('branchesGrid');
            const branches = state.branches || [];
            if (!branches.length) {
                grid.innerHTML = `<div class="dashboard-card lg-frosted" style="grid-column:1/-1"><div class="empty-state">${FHUI.emptySvg('branch')}<h3>No Branches Yet</h3><p>Create your first branch to allocate budgets.</p></div></div>`;
                return;
            }
            grid.innerHTML = branches.map(b => {
                const util = Number(b.utilization) || 0;
                const thresh = Number(b.warning_threshold) || 80;
                const fillCls = util > 100 ? 'danger' : (util >= thresh ? 'warning' : '');
                const active = Number(b.is_active) === 1;
                return `
                    <article class="dashboard-card lg-frosted">
                        <div class="card-header">
                            <div>
                                <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
                                    <h3>${esc(b.name)}</h3>
                                    <span class="badge ${active ? 'badge-success' : 'badge-error'}">${active ? 'Active' : 'Inactive'}</span>
                                </div>
                                <small style="color:var(--text-secondary)">${esc(b.city || '')}${b.state ? ', ' + esc(b.state) : ''} &middot; Alert at ${thresh}%</small>
                            </div>
                            <button type="button" class="btn btn-secondary btn-xs" onclick="copyBranchCode('${esc(b.code)}')" title="Copy Branch Key">${esc(b.code)}</button>
                        </div>
                        <div class="card-body">
                            <div style="display:flex;justify-content:space-between;font-size:0.84rem;margin-bottom:6px">
                                <span>Manager: <strong>${esc(b.manager_name || 'Unassigned')}</strong></span>
                                <span class="badge badge-warning">${Number(b.pending_count || 0)} pending</span>
                            </div>
                            <div class="lg-clear" style="display:grid;grid-template-columns:repeat(3,1fr);gap:8px;margin:12px 0;padding:10px;border-radius:var(--radius-md)">
                                <div><small style="color:var(--text-secondary);display:block;font-size:0.71rem">Allocated</small><strong class="num sensitive-copy-guard" style="font-size:0.86rem">${money(b.allocated)}</strong></div>
                                <div><small style="color:var(--text-secondary);display:block;font-size:0.71rem">Approved</small><strong class="num sensitive-copy-guard" style="font-size:0.86rem">${money(b.spent)}</strong></div>
                                <div><small style="color:var(--text-secondary);display:block;font-size:0.71rem">Remaining</small><strong class="num sensitive-copy-guard" style="font-size:0.86rem;color:${Number(b.remaining) < 0 ? 'var(--status-error)' : 'var(--status-success)'}">${money(b.remaining)}</strong></div>
                            </div>
                            <div class="progress-bar" style="margin-bottom:12px"><div class="progress-fill ${fillCls}" style="width:${Math.min(100, util)}%"></div></div>
                            <div style="display:flex;gap:8px;flex-wrap:wrap">
                                <button type="button" class="btn btn-primary btn-xs" onclick="openBudgetModal(${b.id})">Allocate Budget</button>
                                <button type="button" class="btn btn-secondary btn-xs" onclick="openInviteModal(${b.id})">Invite Manager</button>
                                <button type="button" class="btn btn-secondary btn-xs" onclick="openEditBranchModal(${b.id})">Edit</button>
                                <button type="button" class="btn btn-ghost btn-xs" onclick="toggleBranch(${b.id}, ${active ? 1 : 0})">${active ? 'Deactivate' : 'Reactivate'}</button>
                            </div>
                        </div>
                    </article>
                `;
            }).join('');
        }

        function renderRecurringTable() {
            const tbody = document.getElementById('recurringTableBody');
            const rows = state.recurring_expenses || [];
            if (!rows.length) {
                tbody.innerHTML = `<tr><td colspan="8"><div class="empty-state">${FHUI.emptySvg('ledger')}<h3>No Recurring Schedules</h3><p>Add monthly rent, internet, or maintenance obligations.</p></div></td></tr>`;
                return;
            }
            tbody.innerHTML = rows.map(r => {
                const act = Number(r.is_active) === 1;
                return `
                    <tr>
                        <td><strong>${esc(r.title)}</strong>${r.vendor_name ? `<br><small style="color:var(--text-secondary)">${esc(r.vendor_name)}</small>` : ''}</td>
                        <td>${esc(r.branch_name)}</td>
                        <td>${esc(r.category_name)}</td>
                        <td class="num" style="text-align:right;font-weight:700">${money(r.expected_amount)}</td>
                        <td>${esc(r.frequency)}</td>
                        <td>${fmtDate(r.next_due_date)}</td>
                        <td><span class="badge ${act ? 'badge-success' : 'badge-info'}">${act ? 'Active' : 'Paused'}</span></td>
                        <td>
                            <button type="button" class="btn btn-secondary btn-xs" onclick="openRecurringModal(${r.id})">Edit</button>
                            <button type="button" class="btn btn-ghost btn-xs" onclick="toggleRecurring(${r.id})">${act ? 'Pause' : 'Resume'}</button>
                        </td>
                    </tr>
                `;
            }).join('');
        }

        function openRecurringModal(recId) {
            document.getElementById('recEditId').value = recId;
            if (recId) {
                const r = (state.recurring_expenses || []).find(x => Number(x.id) === Number(recId));
                document.getElementById('recModalTitle').textContent = 'Edit Recurring Schedule';
                document.getElementById('recTitle').value = r?.title || '';
                document.getElementById('recVendor').value = r?.vendor_name || '';
                document.getElementById('recBranchId').value = r?.branch_id || '';
                document.getElementById('recCategoryId').value = r?.category_id || '';
                document.getElementById('recAmount').value = r?.expected_amount || '';
                document.getElementById('recFrequency').value = r?.frequency || 'monthly';
                document.getElementById('recNextDue').value = r?.next_due_date || '';
                document.getElementById('recRemindDays').value = r?.reminder_days ?? 5;
            } else {
                document.getElementById('recurringForm').reset();
                document.getElementById('recEditId').value = '0';
                document.getElementById('recModalTitle').textContent = 'Add Recurring Schedule';
            }
            FHUI.openModal('recurringModal');
        }

        async function saveRecurring(e) {
            e.preventDefault();
            try {
                const res = await apiPost({
                    action: 'save_recurring',
                    recurring_id: document.getElementById('recEditId').value,
                    title: document.getElementById('recTitle').value.trim(),
                    vendor_name: document.getElementById('recVendor').value.trim(),
                    branch_id: document.getElementById('recBranchId').value,
                    category_id: document.getElementById('recCategoryId').value,
                    expected_amount: document.getElementById('recAmount').value,
                    frequency: document.getElementById('recFrequency').value,
                    next_due_date: document.getElementById('recNextDue').value,
                    reminder_days: document.getElementById('recRemindDays').value
                });
                FHUI.closeModal('recurringModal');
                toast(res.message);
                await loadDashboard();
            } catch (err) { toast(err.message, 'error'); }
        }

        async function toggleRecurring(id) {
            try {
                const res = await apiPost({ action: 'toggle_recurring', recurring_id: id });
                toast(res.message);
                await loadDashboard();
            } catch (err) { toast(err.message, 'error'); }
        }

        function renderAnalytics() {
            const branches = state.branches || [];
            FHCharts.drawGroupedBarChart(
                document.getElementById('branchCompareCanvas'),
                branches.map(b => b.name),
                [
                    { label: 'Allocated', values: branches.map(b => Number(b.allocated)), color: 'primary' },
                    { label: 'Approved Spend', values: branches.map(b => Number(b.spent)), color: 'accent' }
                ],
                curSym()
            );

            const cats = (state.category_breakdown || []).filter(c => Number(c.amount) > 0);
            FHCharts.drawDonutChart(
                document.getElementById('categoryDonutCanvas'),
                cats.map(c => ({ label: c.name, value: Number(c.amount), color: c.color })),
                curSym()
            );
            document.getElementById('categoryLegendList').innerHTML = cats.map(c => `
                <span class="chart-legend-item">
                    <span class="chart-legend-swatch" style="background:${esc(c.color)}"></span>
                    ${esc(c.name)} (${c.percent}%)
                </span>
            `).join('');

            const m = Number(document.getElementById('periodMonth').value);
            const y = Number(document.getElementById('periodYear').value);
            const daysInMonth = new Date(y, m, 0).getDate();
            FHCharts.renderHeatmap(document.getElementById('dailyHeatmapContainer'), daysInMonth, state.daily_heatmap || [], curSym());

            const fc = state.forecast || {};
            document.getElementById('forecastBanner').innerHTML = fc.available
                ? `<div style="font-size:0.86rem"><strong>${esc(fc.label)}:</strong> <span class="num">${money(fc.estimate)}</span> <small style="color:var(--text-secondary)">&mdash; ${esc(fc.methodology)}</small></div>`
                : `<div style="font-size:0.83rem;color:var(--text-secondary)"><strong>Estimate Forecast:</strong> ${esc(fc.methodology || 'Requires >= 2 prior months of approved spend.')}</div>`;

            document.getElementById('analyticsCategoryBody').innerHTML = (state.category_breakdown || []).map(c => `
                <tr>
                    <td><span class="chart-legend-swatch" style="background:${esc(c.color)};margin-right:8px"></span><strong>${esc(c.name)}</strong></td>
                    <td class="num" style="text-align:right">${c.count}</td>
                    <td class="num" style="text-align:right">${money(c.amount)}</td>
                    <td class="num" style="text-align:right">${c.percent}%</td>
                </tr>
            `).join('');
        }

        function renderCategoriesTable() {
            const tbody = document.getElementById('categoriesTableBody');
            tbody.innerHTML = (state.categories || []).map(c => {
                const active = Number(c.is_active) === 1;
                return `
                    <tr>
                        <td><span class="chart-legend-swatch" style="background:${esc(c.color)};margin-right:8px"></span><strong>${esc(c.name)}</strong></td>
                        <td>${esc(c.description || '—')}</td>
                        <td class="num">${c.usage_count} claims</td>
                        <td><span class="badge ${active ? 'badge-success' : 'badge-error'}">${active ? 'Active' : 'Disabled'}</span></td>
                        <td>
                            <button type="button" class="btn btn-secondary btn-xs" onclick="openCategoryModal(${c.id})">Edit</button>
                            <button type="button" class="btn btn-ghost btn-xs" onclick="toggleCategory(${c.id})">${active ? 'Disable' : 'Enable'}</button>
                        </td>
                    </tr>
                `;
            }).join('');
        }

        function renderUsersAndInvitations() {
            const tbody = document.getElementById('usersTableBody');
            tbody.innerHTML = (state.users || []).map(u => {
                const active = Number(u.is_active) === 1;
                const isSelf = Number(u.id) === Number(state.user.id);
                return `
                    <tr>
                        <td><strong>${esc(u.full_name)}</strong></td>
                        <td><code>${esc(u.username)}</code><br><small style="color:var(--text-secondary)">${esc(u.email)}</small></td>
                        <td><span class="badge ${u.role === 'admin' ? 'badge-accent' : 'badge-info'}">${u.role === 'admin' ? 'Admin' : 'Manager'}</span></td>
                        <td>${u.branch_name ? `${esc(u.branch_name)} (${esc(u.branch_code)})` : '<span style="color:var(--text-muted)">—</span>'}</td>
                        <td><span class="badge ${active ? 'badge-success' : 'badge-error'}">${active ? 'Active' : 'Inactive'}</span></td>
                        <td>
                            <button type="button" class="btn btn-secondary btn-xs" onclick="openUserModal(${u.id})">Edit</button>
                            ${isSelf ? '' : `<button type="button" class="btn btn-ghost btn-xs" onclick="toggleUser(${u.id}, ${active ? 1 : 0})">${active ? 'Disable' : 'Enable'}</button>`}
                        </td>
                    </tr>
                `;
            }).join('');

            const invBody = document.getElementById('invitationsTableBody');
            const invs = state.invitations || [];
            if (!invs.length) {
                invBody.innerHTML = '<tr><td colspan="5" style="text-align:center;color:var(--text-secondary);padding:1.5rem">No manager invitations issued yet.</td></tr>';
                return;
            }
            invBody.innerHTML = invs.map(i => {
                const expired = new Date(i.expires_at).getTime() < Date.now();
                let st = '<span class="badge badge-warning">Pending</span>';
                if (i.used_at) st = '<span class="badge badge-success">Accepted</span>';
                else if (i.revoked_at) st = '<span class="badge badge-error">Revoked</span>';
                else if (expired) st = '<span class="badge badge-info">Expired</span>';

                return `
                    <tr>
                        <td><strong>${esc(i.email)}</strong>${i.full_name ? `<br><small>${esc(i.full_name)}</small>` : ''}</td>
                        <td>${esc(i.branch_name)} (${esc(i.branch_code)})</td>
                        <td>${fmtDate(i.expires_at)}</td>
                        <td>${st}</td>
                        <td>${(!i.used_at && !i.revoked_at && !expired) ? `<button type="button" class="btn btn-danger btn-xs" onclick="revokeInvitation(${i.id})">Revoke</button>` : '—'}</td>
                    </tr>
                `;
            }).join('');
        }

        function renderAuditTable() {
            const tbody = document.getElementById('auditTableBody');
            const q = (document.getElementById('auditSearchInput')?.value || '').trim().toLowerCase();
            let logs = state.audit_logs || [];
            if (q) logs = logs.filter(l => `${l.actor_name} ${l.action} ${l.details || ''} ${l.ip_address || ''}`.toLowerCase().includes(q));
            if (!logs.length) {
                tbody.innerHTML = '<tr><td colspan="6" style="text-align:center;padding:1.5rem;color:var(--text-secondary)">No audit events matching your filter.</td></tr>';
                return;
            }
            tbody.innerHTML = logs.map(l => `
                <tr>
                    <td style="white-space:nowrap">${fmtDate(l.created_at)}</td>
                    <td><strong>${esc(l.actor_name)}</strong></td>
                    <td><code>${esc(l.action)}</code></td>
                    <td>${esc(l.details || '—')}</td>
                    <td><span class="badge ${l.outcome === 'success' ? 'badge-success' : 'badge-error'}">${esc(l.outcome || 'success')}</span></td>
                    <td><code>${esc(l.ip_address || '—')}</code></td>
                </tr>
            `).join('');
        }

        async function loadSecurityCenter() {
            try {
                const res = await fetch('../api/security.php', { credentials: 'same-origin' });
                const data = await res.json();
                if (!res.ok || !data.success) return;
                secState = data;
                document.getElementById('secOverspendPolicy').value = data.overspend_policy || 'allow_override';
                document.getElementById('secSessionTimeout').value = data.session_timeout_min || 60;
                document.getElementById('secAutoPrivacy').value = String(data.auto_privacy_min || 0);
                if (window.FHTheme && FHTheme.configureAutoPrivacy) FHTheme.configureAutoPrivacy(data.auto_privacy_min || 0);
                document.getElementById('secWatermarkChk').checked = !!data.watermark_enabled;
                document.getElementById('secCopyDeterChk').checked = !!data.copy_deterrence;

                const totpBox = document.getElementById('secTotpCardBody');
                if (data.totp_enabled) {
                    totpBox.innerHTML = `
                        <div class="alert alert-success">Two-factor authentication is currently <strong>active</strong> on your administrator account.</div>
                        <form onsubmit="disableTotp(event)">
                            <div class="form-group">
                                <label class="form-label" for="disableTotpPwd">Confirm Current Password to Disable 2FA</label>
                                <input type="password" id="disableTotpPwd" class="form-control" required>
                            </div>
                            <button type="submit" class="btn btn-danger btn-sm">Disable Two-Factor Auth</button>
                        </form>
                    `;
                } else {
                    totpBox.innerHTML = `
                        <p style="font-size:0.88rem;color:var(--text-secondary);margin-bottom:1rem">
                            Protect administrator approvals and organization settings with RFC 6238 authenticator codes (Google Authenticator, Authy, 1Password, or Bitwarden).
                        </p>
                        <button type="button" class="btn btn-primary btn-sm" onclick="beginTotpSetup()">Configure Authenticator App</button>
                        <div id="totpSetupArea" style="margin-top:1rem"></div>
                    `;
                }

                document.getElementById('secSessionsList').innerHTML = (data.sessions || []).map(s => `
                    <div class="activity-item" style="justify-content:space-between;align-items:center">
                        <div>
                            <h4 style="font-size:0.84rem">${esc(s.id_prefix)} ${s.is_current ? '<span class="badge badge-success">Current</span>' : ''}</h4>
                            <span style="font-size:0.75rem;color:var(--text-secondary)">IP: ${esc(s.ip_address)} &middot; Active: ${fmtDate(s.last_activity_at)}</span>
                        </div>
                    </div>
                `).join('') || '<p style="font-size:0.84rem;color:var(--text-secondary)">No active tracked sessions.</p>';

                document.getElementById('secRecentEvents').innerHTML = (data.recent_security || []).map(ev => `
                    <div class="activity-item">
                        <span class="activity-dot" style="background:${ev.outcome === 'success' ? 'var(--status-success)' : 'var(--status-error)'}"></span>
                        <div class="activity-content">
                            <h4>${esc(ev.action)}</h4>
                            <span>${esc(ev.details || '')} &middot; ${fmtDate(ev.created_at)}</span>
                        </div>
                    </div>
                `).join('') || '<p style="font-size:0.84rem;color:var(--text-secondary)">No security events yet.</p>';
            } catch (err) {}
        }

        async function secPost(payload) {
            const res = await fetch('../api/security.php', {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF_TOKEN },
                body: JSON.stringify(Object.assign({}, payload, { csrf_token: CSRF_TOKEN }))
            });
            const data = await res.json();
            if (!res.ok || !data.success) throw new Error(data.message || 'Security update failed');
            return data;
        }

        async function beginTotpSetup() {
            try {
                const res = await secPost({ action: 'begin_totp_setup' });
                document.getElementById('totpSetupArea').innerHTML = `
                    <div class="lg-clear" style="padding:12px;border-radius:12px;margin-bottom:10px">
                        <div style="font-size:0.78rem;color:var(--text-secondary)">Manual Authenticator Key (Base32):</div>
                        <code style="font-size:0.95rem;font-weight:700;word-break:break-all">${esc(res.secret)}</code>
                    </div>
                    <form onsubmit="confirmTotpEnable(event)">
                        <div class="form-group">
                            <label class="form-label" for="totpVerifyInput">Enter 6-digit verification code</label>
                            <input type="text" id="totpVerifyInput" class="form-control" required maxlength="6" placeholder="123456">
                        </div>
                        <button type="submit" class="btn btn-success btn-sm">Verify &amp; Activate 2FA</button>
                    </form>
                `;
            } catch (err) { toast(err.message, 'error'); }
        }

        async function confirmTotpEnable(e) {
            e.preventDefault();
            try {
                const res = await secPost({ action: 'confirm_totp_enable', code: document.getElementById('totpVerifyInput').value.trim() });
                toast('Two-factor authentication activated!');
                document.getElementById('secTotpCardBody').innerHTML = `
                    <div class="alert alert-warning" style="flex-direction:column;gap:8px">
                        <strong>Save Your One-Time Recovery Codes (Shown Once):</strong>
                        <code style="display:grid;grid-template-columns:repeat(2,1fr);gap:4px">${(res.recovery_codes || []).map(c => esc(c)).join('<br>')}</code>
                    </div>
                    <button type="button" class="btn btn-secondary btn-sm" onclick="loadSecurityCenter()">Done</button>
                `;
            } catch (err) { toast(err.message, 'error'); }
        }

        async function disableTotp(e) {
            e.preventDefault();
            try {
                const res = await secPost({ action: 'disable_totp', current_password: document.getElementById('disableTotpPwd').value });
                toast(res.message);
                await loadSecurityCenter();
            } catch (err) { toast(err.message, 'error'); }
        }

        async function revokeOtherSessions() {
            try {
                const res = await secPost({ action: 'revoke_other_sessions' });
                toast(res.message);
                await loadSecurityCenter();
            } catch (err) { toast(err.message, 'error'); }
        }

        async function saveSecurityPolicies(e) {
            e.preventDefault();
            try {
                const res = await secPost({
                    action: 'update_security_settings',
                    overspend_policy: document.getElementById('secOverspendPolicy').value,
                    session_timeout_min: document.getElementById('secSessionTimeout').value,
                    auto_privacy_min: document.getElementById('secAutoPrivacy').value,
                    watermark_enabled: document.getElementById('secWatermarkChk').checked,
                    copy_deterrence: document.getElementById('secCopyDeterChk').checked
                });
                if (window.FHTheme && FHTheme.configureAutoPrivacy) FHTheme.configureAutoPrivacy(document.getElementById('secAutoPrivacy').value);
                toast(res.message);
                await loadDashboard(true);
            } catch (err) { toast(err.message, 'error'); }
        }

        function openInviteModal(branchId) {
            document.getElementById('inviteForm').reset();
            document.getElementById('invResultBox').style.display = 'none';
            if (branchId) document.getElementById('invBranchId').value = String(branchId);
            FHUI.openModal('inviteModal');
        }

        async function submitInvitation(e) {
            e.preventDefault();
            try {
                const res = await apiPost({
                    action: 'create_invitation',
                    branch_id: document.getElementById('invBranchId').value,
                    email: document.getElementById('invEmail').value.trim(),
                    full_name: document.getElementById('invFullName').value.trim(),
                    expires_hours: document.getElementById('invHours').value
                });
                const box = document.getElementById('invResultBox');
                box.style.display = 'flex';
                box.innerHTML = `<strong>Invitation Token (Share Securely):</strong><code style="word-break:break-all">${esc(res.token)}</code><small>Valid until ${esc(res.expires_at)} at registration page.</small>`;
                toast('Invitation issued cleanly.');
                await loadDashboard(true);
            } catch (err) { toast(err.message, 'error'); }
        }

        async function revokeInvitation(id) {
            try {
                const res = await apiPost({ action: 'revoke_invitation', invitation_id: id });
                toast(res.message);
                await loadDashboard(true);
            } catch (err) { toast(err.message, 'error'); }
        }

        function renderNotifications() {
            const badge = document.getElementById('notifCountBadge');
            const list = document.getElementById('notifList');
            const unread = Number(state.unread_count) || 0;
            badge.style.display = unread > 0 ? 'inline-flex' : 'none';
            badge.textContent = unread > 9 ? '9+' : String(unread);

            const items = state.notifications || [];
            if (!items.length) {
                list.innerHTML = '<div class="empty-state" style="padding:1.5rem"><p>No notifications yet.</p></div>';
                return;
            }
            list.innerHTML = items.map(n => `
                <div class="notif-item ${Number(n.is_read) === 0 ? 'unread' : ''}" data-notif-id="${n.id}" onclick="markNotificationsRead(${n.id})">
                    <h5>${esc(n.title)}</h5>
                    <p>${esc(n.message)}</p>
                    <time>${fmtDate(n.created_at)}</time>
                </div>
            `).join('');

            list.querySelectorAll('.notif-item').forEach(el => {
                FHUI.attachSwipeDismiss(el, () => markNotificationsRead(Number(el.dataset.notifId)));
            });
        }

        function populateSettingsForm() {
            const u = state.user;
            const b = state.business;
            document.getElementById('setFullName').value = u.full_name || '';
            document.getElementById('setEmail').value = u.email || '';
            document.getElementById('setPhone').value = u.phone || '';
            document.getElementById('setBizName').value = b.name || '';
            document.getElementById('setBizLoc').value = b.location || '';
            document.getElementById('setBizType').value = b.business_type || b.type || '';
            document.getElementById('setBizEmail').value = b.email || '';
            document.getElementById('setBizPhone').value = b.phone || '';
            document.getElementById('sidebarUserName').textContent = u.full_name || '';
            document.getElementById('headerUserName').textContent = u.full_name || '';
            document.getElementById('dropUserName').textContent = u.full_name || '';
            document.getElementById('dropUserEmail').textContent = u.email || '';
            document.getElementById('bizBadge').textContent = b.name || '';
        }

        function populateManagerSelects(selectedId = '') {
            const mgrs = (state.users || []).filter(u => u.role === 'branch_manager' && Number(u.is_active) === 1);
            const opts = '<option value="">Unassigned</option>' + mgrs.map(m => `<option value="${m.id}">${esc(m.full_name)} (${esc(m.email)})</option>`).join('');
            document.getElementById('existingMgrSelect').innerHTML = opts;
            document.getElementById('editMgrSelect').innerHTML = opts;
            if (selectedId) document.getElementById('editMgrSelect').value = String(selectedId);
        }

        function toggleBranchManagerInputs() {
            const mode = document.getElementById('branchMgrMode').value;
            document.getElementById('newMgrFields').style.display = mode === 'new' ? 'grid' : 'none';
            document.getElementById('existingMgrField').style.display = mode === 'existing' ? 'block' : 'none';
            ['mgrName', 'mgrEmail', 'mgrPassword'].forEach(id => { document.getElementById(id).required = mode === 'new'; });
        }

        function openCreateBranchModal() {
            document.getElementById('branchForm').reset();
            document.getElementById('branchEditId').value = '0';
            document.getElementById('branchThreshold').value = '80';
            document.getElementById('branchModalTitle').textContent = 'Create New Branch';
            document.getElementById('branchCodeGroup').style.display = 'block';
            document.getElementById('createManagerWrap').style.display = 'block';
            document.getElementById('editManagerWrap').style.display = 'none';
            populateManagerSelects();
            toggleBranchManagerInputs();
            FHUI.openModal('branchModal');
        }

        function openEditBranchModal(branchId) {
            const b = (state.branches || []).find(x => Number(x.id) === Number(branchId));
            if (!b) return;
            document.getElementById('branchEditId').value = b.id;
            document.getElementById('branchModalTitle').textContent = `Edit ${b.name}`;
            document.getElementById('branchCodeGroup').style.display = 'none';
            document.getElementById('createManagerWrap').style.display = 'none';
            document.getElementById('editManagerWrap').style.display = 'block';
            document.getElementById('branchName').value = b.name || '';
            document.getElementById('branchCity').value = b.city || '';
            document.getElementById('branchState').value = b.state || '';
            document.getElementById('branchBudget').value = b.monthly_budget || 0;
            document.getElementById('branchThreshold').value = b.warning_threshold || 80;
            document.getElementById('branchPhone').value = b.phone || '';
            document.getElementById('branchAddress').value = b.address || '';
            ['mgrName', 'mgrEmail', 'mgrPassword'].forEach(id => { document.getElementById(id).required = false; });
            populateManagerSelects(b.manager_id || '');
            FHUI.openModal('branchModal');
        }

        async function saveBranch(e) {
            e.preventDefault();
            const id = Number(document.getElementById('branchEditId').value);
            const payload = {
                action: id ? 'update_branch' : 'create_branch',
                branch_id: id,
                name: document.getElementById('branchName').value.trim(),
                city: document.getElementById('branchCity').value.trim(),
                state: document.getElementById('branchState').value.trim(),
                monthly_budget: document.getElementById('branchBudget').value,
                warning_threshold: document.getElementById('branchThreshold').value,
                phone: document.getElementById('branchPhone').value.trim(),
                address: document.getElementById('branchAddress').value.trim()
            };
            if (!id) {
                payload.code = document.getElementById('branchCodeInput').value.trim();
                payload.manager_mode = document.getElementById('branchMgrMode').value;
                if (payload.manager_mode === 'new') {
                    payload.manager_name = document.getElementById('mgrName').value.trim();
                    payload.manager_email = document.getElementById('mgrEmail').value.trim();
                    payload.manager_username = document.getElementById('mgrUsername').value.trim();
                    payload.manager_password = document.getElementById('mgrPassword').value;
                } else if (payload.manager_mode === 'existing') {
                    payload.existing_manager_id = document.getElementById('existingMgrSelect').value;
                }
            } else {
                payload.manager_id = document.getElementById('editMgrSelect').value;
            }
            try {
                const res = await apiPost(payload);
                FHUI.closeModal('branchModal');
                toast(res.message || 'Branch saved.');
                await loadDashboard();
            } catch (err) { toast(err.message, 'error'); }
        }

        async function toggleBranch(branchId, currentActive) {
            const ok = await FHUI.confirm({
                title: currentActive ? 'Deactivate Branch' : 'Reactivate Branch',
                message: currentActive ? 'Deactivated branches preserve financial history but cannot submit new claims.' : 'Reactivating allows branch expense submissions.',
                confirmLabel: currentActive ? 'Deactivate' : 'Reactivate',
                variant: currentActive ? 'danger' : 'primary'
            });
            if (!ok) return;
            try {
                const res = await apiPost({ action: 'toggle_branch', branch_id: branchId });
                toast(res.message);
                await loadDashboard();
            } catch (err) { toast(err.message, 'error'); }
        }

        function openBudgetModal(branchId) {
            if (branchId) document.getElementById('budgetBranchId').value = String(branchId);
            const curB = (state.branches || []).find(b => Number(b.id) === Number(branchId));
            document.getElementById('budgetAmount').value = curB ? curB.allocated : '';
            document.getElementById('budgetMonth').value = document.getElementById('periodMonth').value;
            document.getElementById('budgetYear').value = document.getElementById('periodYear').value;
            FHUI.openModal('budgetModal');
        }

        async function saveBudgetAllocation(e) {
            e.preventDefault();
            try {
                const res = await apiPost({
                    action: 'allocate_budget',
                    branch_id: document.getElementById('budgetBranchId').value,
                    category_id: document.getElementById('budgetCatId').value,
                    month: document.getElementById('budgetMonth').value,
                    year: document.getElementById('budgetYear').value,
                    allocated_amount: document.getElementById('budgetAmount').value,
                    reason: document.getElementById('budgetAdjReason').value.trim()
                });
                FHUI.closeModal('budgetModal');
                toast(res.message);
                await loadDashboard();
            } catch (err) { toast(err.message, 'error'); }
        }

        function openCategoryModal(catId) {
            document.getElementById('catEditId').value = catId;
            if (catId) {
                const c = (state.categories || []).find(x => Number(x.id) === Number(catId));
                document.getElementById('catModalTitle').textContent = 'Edit Category';
                document.getElementById('catName').value = c?.name || '';
                document.getElementById('catColor').value = c?.color || '#376DE8';
                document.getElementById('catDesc').value = c?.description || '';
            } else {
                document.getElementById('categoryForm').reset();
                document.getElementById('catEditId').value = '0';
                document.getElementById('catModalTitle').textContent = 'Add Expense Category';
            }
            FHUI.openModal('categoryModal');
        }

        async function saveCategory(e) {
            e.preventDefault();
            try {
                const res = await apiPost({
                    action: 'save_category',
                    category_id: document.getElementById('catEditId').value,
                    name: document.getElementById('catName').value.trim(),
                    color: document.getElementById('catColor').value,
                    description: document.getElementById('catDesc').value.trim()
                });
                FHUI.closeModal('categoryModal');
                toast(res.message);
                await loadDashboard();
            } catch (err) { toast(err.message, 'error'); }
        }

        async function toggleCategory(catId) {
            try {
                const res = await apiPost({ action: 'toggle_category', category_id: catId });
                toast(res.message);
                await loadDashboard();
            } catch (err) { toast(err.message, 'error'); }
        }

        function toggleUserBranchField() {
            document.getElementById('usrBranchWrap').style.display = document.getElementById('usrRole').value === 'branch_manager' ? 'block' : 'none';
        }

        function openUserModal(userId) {
            document.getElementById('userEditId').value = userId;
            if (userId) {
                const u = (state.users || []).find(x => Number(x.id) === Number(userId));
                document.getElementById('userModalTitle').textContent = `Edit ${u.full_name}`;
                document.getElementById('usrFullName').value = u.full_name || '';
                document.getElementById('usrUsername').value = u.username || '';
                document.getElementById('usrUsernameWrap').style.display = 'none';
                document.getElementById('usrRoleWrap').style.display = 'none';
                document.getElementById('usrEmail').value = u.email || '';
                document.getElementById('usrPhone').value = u.phone || '';
                document.getElementById('usrRole').value = u.role;
                document.getElementById('usrBranchId').value = u.branch_id || '';
                document.getElementById('usrPassword').required = false;
                document.getElementById('usrPassLabel').textContent = 'Reset Password (Optional)';
            } else {
                document.getElementById('userForm').reset();
                document.getElementById('userEditId').value = '0';
                document.getElementById('userModalTitle').textContent = 'Add User / Manager';
                document.getElementById('usrUsernameWrap').style.display = 'block';
                document.getElementById('usrRoleWrap').style.display = 'block';
                document.getElementById('usrPassword').required = true;
                document.getElementById('usrPassLabel').textContent = 'Password *';
            }
            toggleUserBranchField();
            FHUI.openModal('userModal');
        }

        async function saveUser(e) {
            e.preventDefault();
            const id = Number(document.getElementById('userEditId').value);
            const payload = {
                action: id ? 'update_user' : 'create_user',
                user_id: id,
                full_name: document.getElementById('usrFullName').value.trim(),
                email: document.getElementById('usrEmail').value.trim(),
                phone: document.getElementById('usrPhone').value.trim(),
                branch_id: document.getElementById('usrBranchId').value,
                password: document.getElementById('usrPassword').value
            };
            if (!id) {
                payload.username = document.getElementById('usrUsername').value.trim();
                payload.role = document.getElementById('usrRole').value;
            }
            try {
                const res = await apiPost(payload);
                FHUI.closeModal('userModal');
                toast(res.message);
                await loadDashboard();
            } catch (err) { toast(err.message, 'error'); }
        }

        async function toggleUser(userId, currentActive) {
            const ok = await FHUI.confirm({
                title: currentActive ? 'Disable User' : 'Enable User',
                message: currentActive ? 'Disabled users cannot sign in until re-enabled.' : 'Re-enable this user account?',
                confirmLabel: currentActive ? 'Disable' : 'Enable',
                variant: currentActive ? 'danger' : 'primary'
            });
            if (!ok) return;
            try {
                const res = await apiPost({ action: 'toggle_user', user_id: userId });
                toast(res.message);
                await loadDashboard();
            } catch (err) { toast(err.message, 'error'); }
        }

        async function saveSettings(e) {
            e.preventDefault();
            try {
                const res = await apiPost({
                    action: 'update_profile',
                    full_name: document.getElementById('setFullName').value.trim(),
                    email: document.getElementById('setEmail').value.trim(),
                    phone: document.getElementById('setPhone').value.trim(),
                    business_name: document.getElementById('setBizName').value.trim(),
                    business_location: document.getElementById('setBizLoc').value.trim(),
                    business_type: document.getElementById('setBizType').value.trim(),
                    business_email: document.getElementById('setBizEmail').value.trim(),
                    business_phone: document.getElementById('setBizPhone').value.trim(),
                    current_password: document.getElementById('setCurPass').value,
                    new_password: document.getElementById('setNewPass').value
                });
                document.getElementById('setCurPass').value = '';
                document.getElementById('setNewPass').value = '';
                toast(res.message);
                await loadDashboard();
            } catch (err) { toast(err.message, 'error'); }
        }

        function viewReceipt(expenseId, filename) {
            const url = `../api/receipt.php?id=${expenseId}`;
            const dlUrl = `${url}&download=1`;
            const body = document.getElementById('receiptModalBody');
            document.getElementById('receiptModalTitle').textContent = `Receipt: ${filename}`;
            document.getElementById('receiptDownloadLink').href = dlUrl;
            const wm = state?.business?.watermark_enabled
                ? `<div class="fh-watermark-layer" aria-hidden="true"><span>FINANCE HUB &bull; ${esc(state.business.name)}</span><span>CONFIDENTIAL &bull; ID:${state.user.id}</span></div>` : '';

            if (/\.pdf$/i.test(filename)) {
                body.innerHTML = `${wm}<iframe src="${url}" style="width:100%;height:460px;border:1px solid var(--border-color);border-radius:10px" title="Receipt PDF"></iframe>`;
            } else {
                body.innerHTML = `<div style="position:relative;display:flex;justify-content:center;align-items:center;padding:16px;background:var(--bg-subtle);border:1px solid var(--border-color);border-radius:12px">${wm}<img src="${url}" alt="Expense receipt" style="max-width:100%;min-width:160px;min-height:140px;max-height:520px;object-fit:contain;border-radius:8px"></div>`;
            }
            FHUI.openModal('receiptModal');
        }

        function openReport(format) {
            const type = document.getElementById('repType').value;
            const branchId = document.getElementById('repBranch').value || '0';
            const statusVal = document.getElementById('repStatus').value;
            const status = statusVal === 'all' ? '' : statusVal;
            const from_date = document.getElementById('repFrom').value;
            const to_date = document.getElementById('repTo').value;
            const month = document.getElementById('periodMonth').value;
            const year = document.getElementById('periodYear').value;
            const qs = new URLSearchParams({ format, type, branch_id: branchId, status, from_date, to_date, month, year });
            window.open(`../api/reports.php?${qs.toString()}`, '_blank');
        }

        function exportExpensesCsv() {
            const branchId = document.getElementById('expBranchFilter').value || '0';
            const status = document.getElementById('expStatusFilter').value || '';
            const from_date = document.getElementById('expFromDate').value;
            const to_date = document.getElementById('expToDate').value;
            const qs = new URLSearchParams({ format: 'csv', type: 'expenses', branch_id: branchId, status, from_date, to_date });
            window.open(`../api/reports.php?${qs.toString()}`, '_blank');
        }

        function copyBranchCode(code) {
            if (navigator.clipboard) navigator.clipboard.writeText(code).then(() => toast(`Copied branch code ${code}`)).catch(() => {});
            else toast(`Branch code: ${code}`);
        }

        async function markNotificationsRead(notificationId = 0) {
            try {
                await apiPost({ action: 'mark_notifications_read', notification_id: notificationId });
                await loadDashboard(true);
            } catch (err) {}
        }

        function initCommandPalette() {
            FHCommandPalette.init(() => {
                const items = [
                    { title: 'Overview', subtitle: 'Summary KPIs, insights & forecast', group: 'View', run: () => showPage('overview') },
                    { title: 'Approvals Queue', subtitle: 'Review, bulk-approve or reject pending claims', group: 'View', run: () => showPage('pending') },
                    { title: 'Expense Ledger', subtitle: 'Filter, sort & switch table/card views', group: 'View', run: () => showPage('all-expenses') },
                    { title: 'Branches & Budgets', subtitle: 'Manage branch allocations & thresholds', group: 'View', run: () => showPage('branches') },
                    { title: 'Recurring Expenses', subtitle: 'Manage rent, utilities & reminder schedules', group: 'View', run: () => showPage('recurring') },
                    { title: 'Analytics & Heatmap', subtitle: 'Charts, category share & spending forecast', group: 'View', run: () => showPage('analytics') },
                    { title: 'Reporting Center', subtitle: 'Safe CSV exports & printable executive packs', group: 'View', run: () => showPage('reports') },
                    { title: 'Security & Privacy Center', subtitle: '2FA/TOTP, active sessions, privacy policies', group: 'Security', run: () => showPage('security') },
                    { title: 'Toggle Privacy Masking', subtitle: 'Mask or reveal sensitive totals', group: 'Privacy', run: () => FHTheme.togglePrivacy() },
                    { title: 'Open Appearance & Wallpaper Studio', subtitle: 'Themes, wallpapers, accents & glass blur', group: 'Studio', run: () => FHUI.openModal('fhAppearanceModal') }
                ];
                if (state && Array.isArray(state.branches)) {
                    state.branches.forEach(b => {
                        items.push({
                            title: `Branch: ${b.name}`,
                            subtitle: `${b.code} • ${money(b.spent)} / ${money(b.allocated)}`,
                            group: 'Branch',
                            run: () => { showPage('branches'); openEditBranchModal(b.id); }
                        });
                    });
                }
                if (state && Array.isArray(state.expenses)) {
                    state.expenses.slice(0, 12).forEach(e => {
                        items.push({
                            title: `Claim: ${e.description}`,
                            subtitle: `${e.branch_name} • ${money(e.amount)} • ${e.status}`,
                            group: 'Expense',
                            run: () => openExpenseDetail(e.id)
                        });
                    });
                }
                return items;
            });
        }

        document.addEventListener('DOMContentLoaded', () => {
            FHTheme.onChange(() => renderVisibleCharts());
            FHUI.initBentoReorder('#adminBentoBoard', saveBentoOrder);
            if (FHUI.initCopyDeterrence) FHUI.initCopyDeterrence();
            initCommandPalette();
            loadDashboard();
            window.addEventListener('resize', () => renderVisibleCharts());
            setInterval(() => { if (!document.hidden) loadDashboard(true); }, 30000);
        });
    </script>
</body>
</html>
