<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/brand.php';

if (!$pdo) {
    http_response_code(500);
    exit('Database connection unavailable.');
}

$user = requirePageAuth($pdo, 'branch_manager');
$csrfToken = generateCSRFToken();
$userName = $user['full_name'];
$parts = preg_split('/\s+/', trim($userName));
$initials = strtoupper(substr($parts[0] ?? 'M', 0, 1) . (isset($parts[1]) ? substr($parts[1], 0, 1) : substr($parts[0] ?? 'G', 1, 1)));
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
    <title>Branch Workspace | Finance Hub</title>
    <?php require __DIR__ . '/../includes/theme_head.php'; ?>
</head>
<body class="<?= e($copyDetClass) ?>">
    <div class="fh-wallpaper-stage" aria-hidden="true"></div>
    <div class="sidebar-backdrop" id="sidebarBackdrop" onclick="toggleSidebar(false)"></div>

    <div class="dashboard-layout">
        <!-- Floating Liquid Glass Sidebar -->
        <aside class="sidebar" id="sidebar" aria-label="Branch manager navigation">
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
                <div class="sidebar-org-pill" id="branchBadge">
                    <?= e($user['branch_name'] ? $user['branch_name'] . ' (' . $user['branch_code'] . ')' : 'Assignment Pending') ?>
                </div>
            </div>

            <nav class="sidebar-nav">
                <div class="sidebar-section">
                    <div class="sidebar-section-title">Branch Ledger</div>
                    <a class="sidebar-link active" data-page="overview" data-tooltip="Overview" onclick="showPage('overview')">
                        <span class="nav-icon"><?= fhIcon('dashboard', 18) ?></span>
                        <span class="sidebar-link-label">Overview</span>
                    </a>
                    <a class="sidebar-link" data-tooltip="Submit Expense" onclick="openExpenseModal(0)">
                        <span class="nav-icon"><?= fhIcon('plus', 18) ?></span>
                        <span class="sidebar-link-label">New Expense</span>
                    </a>
                    <a class="sidebar-link" data-page="my-expenses" data-tooltip="Expense History" onclick="showPage('my-expenses')">
                        <span class="nav-icon"><?= fhIcon('receipt', 18) ?></span>
                        <span class="sidebar-link-label">Expenses</span>
                    </a>
                </div>

                <div class="sidebar-section">
                    <div class="sidebar-section-title">Reports &amp; Security</div>
                    <a class="sidebar-link" data-page="my-reports" data-tooltip="Branch Reports" onclick="showPage('my-reports')">
                        <span class="nav-icon"><?= fhIcon('report', 18) ?></span>
                        <span class="sidebar-link-label">Reports</span>
                    </a>
                    <a class="sidebar-link" data-page="security" data-tooltip="Security & 2FA" onclick="showPage('security')">
                        <span class="nav-icon"><?= fhIcon('lock', 18) ?></span>
                        <span class="sidebar-link-label">Security &amp; 2FA</span>
                    </a>
                    <a class="sidebar-link" data-page="settings" data-tooltip="Profile & Password" onclick="showPage('settings')">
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
                        <span id="sidebarBranchLabel"><?= e($user['branch_name'] ?: 'Unassigned') ?></span>
                    </div>
                    <a href="logout.php" title="Sign out" aria-label="Sign out" style="color:var(--text-secondary);display:inline-flex;padding:5px">
                        <?= fhIcon('logout', 17) ?>
                    </a>
                </div>
            </div>
        </aside>

        <main class="main-content">
            <!-- Translucent Topbar -->
            <header class="dashboard-header lg-nav">
                <div class="dashboard-header-left">
                    <button type="button" class="sidebar-toggle" onclick="toggleSidebar()" aria-label="Open menu">
                        <?= fhIcon('menu', 18) ?>
                    </button>
                    <div>
                        <h1 id="pageTitle">Branch Overview</h1>
                        <div class="breadcrumb">
                            <span id="crumbBranch"><?= e($user['branch_name'] ?: $user['business_name']) ?></span>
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

                    <button type="button" class="header-icon-btn" id="privacyToggleBtn" onclick="FHTheme.togglePrivacy()" title="Visual Privacy Mode" aria-pressed="false" aria-label="Toggle privacy masking">
                        <?= fhIcon('eye', 16) ?>
                    </button>

                    <?= fhThemeCapsuleSwitch('mgrThemeToggle') ?>

                    <button type="button" class="header-icon-btn" onclick="FHUI.openModal('fhAppearanceModal')" title="Appearance & Wallpaper Studio" aria-label="Customize Appearance">
                        <?= fhIcon('palette', 16) ?>
                    </button>

                    <div class="popover-anchor">
                        <button type="button" class="header-icon-btn" onclick="fhToggleMenu('notifDropdown')" aria-label="Notifications">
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
                                <?= fhIcon('settings', 15) ?> Profile &amp; Password
                            </button>
                            <a class="dropdown-item danger" href="logout.php">
                                <?= fhIcon('logout', 15) ?> Sign Out
                            </a>
                        </div>
                    </div>
                </div>
            </header>

            <div class="dashboard-body">
                <!-- UNASSIGNED / INACTIVE BRANCH GUARD -->
                <div id="verifyView" style="display:none;max-width:540px;margin:2.5rem auto">
                    <div class="dashboard-card lg-frosted">
                        <div class="card-header">
                            <h3>Branch Access Unavailable</h3>
                            <span class="badge badge-warning">Pending</span>
                        </div>
                        <div class="card-body">
                            <div id="verifyStatusMsg" class="alert alert-warning" style="margin-bottom:1rem">
                                Your account is not currently assigned to an active branch. Please contact your organization administrator to assign your branch or reactivate it.
                            </div>
                            <a href="logout.php" class="btn btn-secondary">Sign Out</a>
                        </div>
                    </div>
                </div>

                <!-- VERIFIED WORKSPACE -->
                <div id="managerWorkspace">
                    <!-- Overview -->
                    <div class="page-content active" id="page-overview">
                        <div id="mgrThresholdBanner" style="display:none;margin-bottom:var(--space-4)"></div>

                        <section class="fh-hero-banner lg-frosted lg-interactive" aria-label="Branch budget availability">
                            <div>
                                <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
                                    <span class="badge badge-accent" id="heroBranchPill">Branch</span>
                                    <span class="badge badge-info" id="heroPeriodPill">Period</span>
                                </div>
                                <div class="hero-balance-val num sensitive-copy-guard" id="heroRemainingBalance">₹0.00</div>
                                <p style="font-size:0.88rem;color:var(--text-secondary);margin-bottom:14px">
                                    Available remaining balance out of <strong class="num" id="heroAllocatedSummary">₹0.00</strong> allocated
                                    &middot; Pending review: <strong class="num" id="heroPendingSummary">₹0.00</strong>
                                </p>
                                <div style="display:flex;gap:8px;flex-wrap:wrap">
                                    <button type="button" class="btn btn-primary" onclick="openExpenseModal(0)">
                                        <?= fhIcon('plus', 16) ?> Submit New Expense
                                    </button>
                                    <button type="button" class="btn btn-secondary" onclick="showPage('my-expenses')">
                                        <?= fhIcon('receipt', 16) ?> Expense History
                                    </button>
                                </div>
                            </div>

                            <div style="display:flex;align-items:center;justify-content:space-around;gap:16px;flex-wrap:wrap">
                                <div id="mgrRadialGauge"></div>
                                <div style="display:flex;flex-direction:column;gap:8px;min-width:155px">
                                    <div>
                                        <span style="font-size:0.74rem;color:var(--text-secondary);display:block">Approved This Month</span>
                                        <strong class="num sensitive-copy-guard" style="font-size:1.05rem" id="heroApprovedVal">₹0.00</strong>
                                    </div>
                                    <div>
                                        <span style="font-size:0.74rem;color:var(--text-secondary);display:block">Rejected Claims</span>
                                        <strong class="num sensitive-copy-guard" style="font-size:1.05rem;color:var(--status-error)" id="heroRejectedVal">₹0.00</strong>
                                    </div>
                                </div>
                            </div>
                        </section>

                        <section class="kpi-strip" aria-label="Branch metrics">
                            <div class="kpi-card lg-frosted lg-interactive">
                                <div class="kpi-top"><span class="kpi-icon"><?= fhIcon('wallet', 18) ?></span><span class="badge badge-info">Monthly Cap</span></div>
                                <h3 class="num sensitive-copy-guard" id="statAllocated">₹0.00</h3>
                                <p>Allocated Budget</p>
                            </div>
                            <div class="kpi-card lg-frosted lg-interactive">
                                <div class="kpi-top"><span class="kpi-icon"><?= fhIcon('check', 18) ?></span><span class="badge badge-success" id="statUtilBadge">0% used</span></div>
                                <h3 class="num sensitive-copy-guard" id="statApproved">₹0.00</h3>
                                <p>Approved Spend</p>
                            </div>
                            <div class="kpi-card lg-frosted lg-interactive">
                                <div class="kpi-top"><span class="kpi-icon"><?= fhIcon('clock', 18) ?></span><span class="badge badge-warning" id="statPendingCountBadge">0 open</span></div>
                                <h3 class="num sensitive-copy-guard" id="statPending">₹0.00</h3>
                                <p>Pending Review</p>
                            </div>
                            <div class="kpi-card lg-frosted lg-interactive">
                                <div class="kpi-top"><span class="kpi-icon"><?= fhIcon('chart', 18) ?></span><span class="badge badge-accent">Cumulative</span></div>
                                <h3 class="num sensitive-copy-guard" id="statLifetime">₹0.00</h3>
                                <p>Lifetime Branch Spend</p>
                            </div>
                        </section>

                        <div class="two-col-grid">
                            <div class="dashboard-card lg-frosted">
                                <div class="card-header">
                                    <h3>Monthly Branch Spend Trend (<span id="mgrChartYear"><?= $curYear ?></span>)</h3>
                                    <div class="chart-legend">
                                        <span class="chart-legend-item"><span class="chart-legend-swatch" style="background:var(--fh-accent)"></span>Approved</span>
                                        <span class="chart-legend-item"><span class="chart-legend-swatch" style="background:var(--status-warning)"></span>Pending</span>
                                    </div>
                                </div>
                                <div class="card-body"><div class="canvas-chart-wrap"><canvas id="mgrTrendCanvas"></canvas></div></div>
                            </div>

                            <div class="dashboard-card lg-frosted">
                                <div class="card-header">
                                    <h3>Recent Submissions</h3>
                                    <button type="button" class="btn btn-ghost btn-xs" onclick="showPage('my-expenses')">View All</button>
                                </div>
                                <div class="card-body" id="recentSubmissionsList"></div>
                            </div>
                        </div>
                    </div>

                    <!-- Expense History -->
                    <div class="page-content" id="page-my-expenses">
                        <div class="dashboard-card lg-frosted">
                            <div class="card-header">
                                <h3>Branch Expense History</h3>
                                <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
                                    <div class="segmented-control">
                                        <button type="button" class="seg-btn active" id="mgrViewTable" onclick="setMgrViewMode('table')"><?= fhIcon('list', 14) ?> Table</button>
                                        <button type="button" class="seg-btn" id="mgrViewCard" onclick="setMgrViewMode('card')"><?= fhIcon('grid', 14) ?> Cards</button>
                                    </div>
                                    <button type="button" class="btn btn-primary btn-sm" onclick="openExpenseModal(0)"><?= fhIcon('plus', 15) ?> Submit Expense</button>
                                </div>
                            </div>

                            <div class="filter-bar">
                                <input type="text" id="mgrSearch" class="form-control search-input" placeholder="Search description, vendor, or category…" oninput="debouncedMgrFilter()">
                                <select id="mgrCatFilter" class="form-control" onchange="renderExpensesHistory()"><option value="">All Categories</option></select>
                                <select id="mgrStatusFilter" class="form-control" onchange="renderExpensesHistory()">
                                    <option value="">All Statuses</option>
                                    <option value="pending">Pending</option>
                                    <option value="approved">Approved</option>
                                    <option value="rejected">Rejected</option>
                                    <option value="draft">Draft</option>
                                    <option value="cancelled">Cancelled</option>
                                </select>
                                <input type="date" id="mgrFromDate" class="form-control" onchange="renderExpensesHistory()" aria-label="From date">
                                <input type="date" id="mgrToDate" class="form-control" onchange="renderExpensesHistory()" aria-label="To date">
                                <button type="button" class="btn btn-secondary btn-sm" onclick="resetMgrFilters()">Reset</button>
                            </div>

                            <div id="mgrTableWrap" class="table-responsive">
                                <table class="data-table">
                                    <thead>
                                        <tr>
                                            <th class="sortable" data-sort="expense_date" onclick="sortMgrExpenses('expense_date')">Date</th>
                                            <th class="sortable" data-sort="category_name" onclick="sortMgrExpenses('category_name')">Category</th>
                                            <th>Description / Vendor</th>
                                            <th class="sortable" data-sort="amount" style="text-align:right" onclick="sortMgrExpenses('amount')">Amount</th>
                                            <th class="sortable" data-sort="status" onclick="sortMgrExpenses('status')">Status</th>
                                            <th>Receipt</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody id="mgrExpensesBody"></tbody>
                                </table>
                            </div>
                            <div id="mgrCardWrap" class="expense-cards-grid" style="display:none"></div>
                            <div class="table-pagination" id="mgrPagination"></div>
                        </div>
                    </div>

                    <!-- Branch Reports -->
                    <div class="page-content" id="page-my-reports">
                        <div class="dashboard-card lg-frosted">
                            <div class="card-header"><h3>Branch Financial Reports</h3></div>
                            <div class="card-body">
                                <p style="color:var(--text-secondary);font-size:0.88rem;margin-bottom:1.1rem">
                                    Generate formula-safe CSV spreadsheets and printable executive summaries scoped strictly to your branch.
                                </p>
                                <div class="two-col-grid" style="margin-bottom:1.25rem">
                                    <div class="form-group">
                                        <label class="form-label" for="mgrRepType">Report Scope</label>
                                        <select id="mgrRepType" class="form-control">
                                            <option value="expenses">Branch Expense Ledger</option>
                                            <option value="budget_vs_actual">Branch Budget vs Actual</option>
                                            <option value="category_summary">Category Summary</option>
                                            <option value="vendor_summary">Vendor Expenditure Summary</option>
                                        </select>
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label" for="mgrRepStatus">Status</label>
                                        <select id="mgrRepStatus" class="form-control">
                                            <option value="all">All Statuses</option>
                                            <option value="approved">Approved Only</option>
                                            <option value="pending">Pending Only</option>
                                            <option value="rejected">Rejected Only</option>
                                        </select>
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label" for="mgrRepFrom">From Date</label>
                                        <input type="date" id="mgrRepFrom" class="form-control" value="<?= date('Y-m-01') ?>">
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label" for="mgrRepTo">To Date</label>
                                        <input type="date" id="mgrRepTo" class="form-control" value="<?= date('Y-m-d') ?>">
                                    </div>
                                </div>
                                <div style="display:flex;gap:10px;flex-wrap:wrap">
                                    <button type="button" class="btn btn-primary" onclick="openMgrReport('print')"><?= fhIcon('printer', 16) ?> Open Printable Report</button>
                                    <button type="button" class="btn btn-secondary" onclick="openMgrReport('csv')"><?= fhIcon('download', 16) ?> Export Safe CSV</button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Security Center -->
                    <div class="page-content" id="page-security">
                        <div class="two-col-grid">
                            <div class="dashboard-card lg-frosted">
                                <div class="card-header"><h3>Two-Factor Authentication (TOTP)</h3></div>
                                <div class="card-body" id="mgrTotpCardBody"><p>Loading…</p></div>
                            </div>
                            <div class="dashboard-card lg-frosted">
                                <div class="card-header">
                                    <h3>Active Sessions &amp; Privacy Lock</h3>
                                    <button type="button" class="btn btn-danger btn-xs" onclick="revokeMgrOtherSessions()">Revoke Others</button>
                                </div>
                                <div class="card-body">
                                    <div id="mgrSessionsList" style="margin-bottom:1.1rem"></div>
                                    <form onsubmit="saveMgrPrivacySettings(event)" style="border-top:1px solid var(--border-color);padding-top:1rem">
                                        <div class="form-group">
                                            <label class="form-label" for="mgrAutoPrivacy">Auto Privacy Mask on Inactivity</label>
                                            <select id="mgrAutoPrivacy" class="form-control">
                                                <option value="0">Disabled (Manual toggle only)</option>
                                                <option value="2">Mask balances after 2 minutes</option>
                                                <option value="5">Mask balances after 5 minutes</option>
                                                <option value="10">Mask balances after 10 minutes</option>
                                                <option value="15">Mask balances after 15 minutes</option>
                                            </select>
                                        </div>
                                        <button type="submit" class="btn btn-primary btn-sm">Save Privacy Setting</button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Profile Settings -->
                    <div class="page-content" id="page-settings">
                        <div class="dashboard-card lg-frosted" style="max-width:680px">
                            <div class="card-header">
                                <h3>Profile &amp; Account Security</h3>
                                <button type="button" class="btn btn-secondary btn-sm" onclick="FHUI.openModal('fhAppearanceModal')">
                                    <?= fhIcon('palette', 15) ?> Appearance Studio
                                </button>
                            </div>
                            <div class="card-body">
                                <form id="mgrSettingsForm" onsubmit="saveMgrSettings(event)">
                                    <div class="two-col-grid">
                                        <div class="form-group">
                                            <label class="form-label" for="setFullName">Full Name</label>
                                            <input type="text" id="setFullName" class="form-control" required>
                                        </div>
                                        <div class="form-group">
                                            <label class="form-label" for="setEmail">Email</label>
                                            <input type="email" id="setEmail" class="form-control" required>
                                        </div>
                                        <div class="form-group">
                                            <label class="form-label" for="setPhone">Phone</label>
                                            <input type="text" id="setPhone" class="form-control">
                                        </div>
                                    </div>
                                    <hr style="border:none;border-top:1px solid var(--border-color);margin:1.25rem 0">
                                    <h4 style="margin-bottom:0.85rem">Change Password (Optional)</h4>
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
                                    <button type="submit" class="btn btn-primary">Save Profile</button>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <!-- Mobile Quick-Submit FAB -->
    <button type="button" class="btn btn-primary mobile-fab" id="mobileSubmitFab" onclick="openExpenseModal(0)" aria-label="Submit Expense" title="Submit Expense">
        <?= fhIcon('plus', 22) ?>
    </button>

    <!-- Modal / Bottom Sheet: Submit / Edit / Resubmit Expense -->
    <div class="modal-overlay" id="newExpenseModal" role="dialog" aria-modal="true" aria-labelledby="newExpenseTitle">
        <div class="modal lg-elevated mobile-sheet" style="max-width:580px">
            <div class="modal-header">
                <div>
                    <span class="badge badge-accent" style="margin-bottom:4px" id="expModalPill">New Claim</span>
                    <h2 id="newExpenseTitle">Submit Branch Expense</h2>
                </div>
                <button type="button" class="modal-close" onclick="FHUI.closeModal('newExpenseModal')" aria-label="Close"><?= fhIcon('close', 18) ?></button>
            </div>
            <form id="submitExpenseForm" onsubmit="submitExpenseWithProgress(event, 'pending')">
                <div class="modal-body">
                    <input type="hidden" id="editExpenseId" value="0">
                    <div id="submitBudgetHint" class="alert alert-info" style="margin-bottom:1rem;font-size:0.82rem">
                        Available branch budget: <strong class="num" id="hintRemaining">₹0.00</strong>
                    </div>

                    <div class="two-col-grid">
                        <div class="form-group">
                            <label class="form-label" for="expAmount">Amount *</label>
                            <input type="number" id="expAmount" class="form-control" step="0.01" min="0.01" required placeholder="0.00" oninput="updateBudgetImpactHint()">
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="expDate">Expense Date *</label>
                            <input type="date" id="expDate" class="form-control" value="<?= date('Y-m-d') ?>" required>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="expCategory">Expense Category *</label>
                            <select id="expCategory" class="form-control" required></select>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="expVendor">Vendor / Merchant</label>
                            <input type="text" id="expVendor" class="form-control" placeholder="e.g. Reliance Digital">
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="expDesc">Description / Purpose *</label>
                        <textarea id="expDesc" class="form-control" rows="2" required placeholder="Invoice reference and purpose"></textarea>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="expNotes">Confidential Notes (Encrypted at Rest)</label>
                        <input type="text" id="expNotes" class="form-control" placeholder="Optional internal justification">
                    </div>

                    <div class="form-group" style="margin-bottom:0">
                        <label class="form-label">Receipt Document (JPG, PNG, WEBP, PDF &le; 5MB)</label>
                        <div class="file-upload-area" id="receiptDropzone" onclick="document.getElementById('expReceiptInput').click()">
                            <input type="file" id="expReceiptInput" accept=".jpg,.jpeg,.png,.webp,.pdf" style="display:none" onchange="handleReceiptPicked(this.files[0])">
                            <?= fhIcon('upload', 22) ?>
                            <div style="font-weight:600;margin-top:6px;font-size:0.86rem" id="dropzoneLabel">Click or drag &amp; drop bill / receipt</div>
                            <small style="color:var(--text-secondary)">Stored inside encrypted document vault</small>
                        </div>
                        <div id="localReceiptPreview" style="margin-top:8px;display:none"></div>
                        <div class="upload-progress-wrap" id="uploadProgressWrap">
                            <div style="display:flex;justify-content:space-between;font-size:0.76rem;margin-bottom:4px">
                                <span>Encrypting &amp; uploading…</span>
                                <span id="uploadPctText">0%</span>
                            </div>
                            <div class="progress-bar"><div class="progress-fill" id="uploadProgressBar" style="width:0%"></div></div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer" style="justify-content:space-between">
                    <button type="button" class="btn btn-secondary" onclick="submitExpenseWithProgress(event, 'draft')">Save Draft</button>
                    <div style="display:flex;gap:8px">
                        <button type="button" class="btn btn-ghost" onclick="FHUI.closeModal('newExpenseModal')">Cancel</button>
                        <button type="submit" class="btn btn-primary" id="submitExpenseBtn">Submit for Approval</button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- Side Panel: Approval Status Timeline -->
    <div class="modal-overlay side-drawer-overlay" id="mgrExpenseDrawer" role="dialog" aria-modal="true" aria-labelledby="mgrDrawerTitle">
        <div class="modal modal-side-drawer">
            <div class="modal-header">
                <div>
                    <span class="badge badge-info" id="mgrDrawerBadge" style="margin-bottom:4px">#CLAIM</span>
                    <h2 id="mgrDrawerTitle">Submission Timeline</h2>
                </div>
                <button type="button" class="modal-close" onclick="FHUI.closeModal('mgrExpenseDrawer')" aria-label="Close panel">
                    <?= fhIcon('close', 18) ?>
                </button>
            </div>
            <div class="modal-body" id="mgrDrawerBody"></div>
            <div class="modal-footer" id="mgrDrawerFooter"></div>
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
        let state = null;
        let currentPage = 'overview';
        let mgrViewMode = 'table';
        let mgrSort = { key: 'expense_date', dir: 'desc' };
        let mgrPage = 1;
        let mgrSearchTimer = null;
        let selectedReceiptFile = null;
        let prefsConfigured = false;

        const pageTitles = {
            'overview':    ['Branch Overview', 'Overview'],
            'my-expenses': ['Expense History', 'Expenses'],
            'my-reports':  ['Branch Reports', 'Reports'],
            'security':    ['Security & 2FA', 'Security'],
            'settings':    ['Profile & Account Security', 'Settings']
        };

        function esc(s) { return FHUI.esc(s); }
        function toast(msg, type = 'success') { FHUI.toast(msg, type); }
        function curSym() { return state?.business?.currency_symbol || '₹'; }
        function money(v) { return curSym() + (Number(v) || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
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
            setTimeout(() => renderChart(), 260);
        }

        function showPage(pageId) {
            currentPage = pageId;
            document.querySelectorAll('.page-content').forEach(p => p.classList.remove('active'));
            const t = document.getElementById('page-' + pageId);
            if (t) t.classList.add('active');
            document.querySelectorAll('.sidebar-link').forEach(l => l.classList.remove('active'));
            const link = document.querySelector(`.sidebar-link[data-page="${pageId}"]`);
            if (link) link.classList.add('active');
            const pair = pageTitles[pageId] || ['Branch Workspace', pageId];
            document.getElementById('pageTitle').textContent = pair[0];
            document.getElementById('breadcrumbPage').textContent = pair[1];
            toggleSidebar(false);
            if (pageId === 'security') loadMgrSecurity();
            if (pageId === 'overview') setTimeout(() => renderChart(), 50);
        }

        async function apiPost(payload) {
            const res = await fetch('../api/manager.php', {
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
                const res = await fetch(`../api/manager.php?action=dashboard_data&month=${month}&year=${year}`, { credentials: 'same-origin' });
                const data = await res.json();
                if (!res.ok || !data.success) {
                    if (res.status === 401) { window.location.href = 'login.php'; return; }
                    if (!silent) toast(data.message || 'Failed to load branch workspace.', 'error');
                    return;
                }
                state = data;
                document.body.classList.toggle('copy-deterrence-on', !!data.business?.copy_deterrence);
                if (!prefsConfigured && window.FHTheme && data.user) {
                    prefsConfigured = true;
                    FHTheme.configureBackend('../api/preferences.php', CSRF_TOKEN, data.user.preferences || {});
                    if (FHTheme.configureAutoPrivacy) FHTheme.configureAutoPrivacy(data.user.auto_privacy_min || 0);
                }
                renderAll();
            } catch (err) {
                if (!silent) toast('Unable to reach server.', 'error');
            }
        }

        function renderAll() {
            if (!state) return;
            renderNotifications();
            if (!state.branch_verified) {
                document.getElementById('verifyView').style.display = 'block';
                document.getElementById('managerWorkspace').style.display = 'none';
                document.getElementById('mobileSubmitFab').style.display = 'none';
                if (state.branch_inactive) {
                    document.getElementById('verifyStatusMsg').className = 'alert alert-error';
                    document.getElementById('verifyStatusMsg').textContent = 'Your assigned branch is currently deactivated by your administrator.';
                }
                return;
            }
            document.getElementById('verifyView').style.display = 'none';
            document.getElementById('managerWorkspace').style.display = 'block';
            document.getElementById('mobileSubmitFab').style.display = '';

            const br = state.branch;
            const m = state.metrics;
            const mSelect = document.getElementById('periodMonth');
            const ySelect = document.getElementById('periodYear');
            const periodLabel = `${mSelect.options[mSelect.selectedIndex].text} ${ySelect.value}`;

            document.getElementById('branchBadge').textContent = `${br.name} (${br.code})`;
            document.getElementById('crumbBranch').textContent = br.name;
            document.getElementById('sidebarBranchLabel').textContent = br.name;
            document.getElementById('heroBranchPill').textContent = `${br.name} (${br.code})`;
            document.getElementById('heroPeriodPill').textContent = periodLabel;
            document.getElementById('heroAllocatedSummary').textContent = money(m.allocated);
            document.getElementById('heroPendingSummary').textContent = money(m.pending);
            document.getElementById('heroApprovedVal').textContent = money(m.approved);
            document.getElementById('heroRejectedVal').textContent = money(m.rejected);
            document.getElementById('mgrChartYear').textContent = state.period.year;

            FHMotion.animateNumber(document.getElementById('heroRemainingBalance'), m.remaining, money);
            FHMotion.animateNumber(document.getElementById('statAllocated'), m.allocated, money);
            FHMotion.animateNumber(document.getElementById('statApproved'), m.approved, money);
            FHMotion.animateNumber(document.getElementById('statPending'), m.pending, money);
            FHMotion.animateNumber(document.getElementById('statLifetime'), m.lifetime_approved, money);

            const util = Number(m.utilization) || 0;
            const thresh = Number(br.warning_threshold) || 80;
            const utilBadge = document.getElementById('statUtilBadge');
            utilBadge.textContent = `${util}% used`;
            utilBadge.className = `badge ${util > 100 ? 'badge-error' : (util >= thresh ? 'badge-warning' : 'badge-success')}`;
            document.getElementById('statPendingCountBadge').textContent = `${m.pending_count || 0} open`;

            const banner = document.getElementById('mgrThresholdBanner');
            if (util >= thresh && Number(m.allocated) > 0) {
                banner.style.display = 'block';
                banner.innerHTML = `<div class="alert ${util > 100 ? 'alert-error' : 'alert-warning'}"><?= fhIcon('alert', 17) ?> <strong>Budget Alert:</strong> Your branch has utilized <strong>${util}%</strong> of its ${periodLabel} budget (threshold: ${thresh}%).</div>`;
            } else {
                banner.style.display = 'none';
            }

            FHCharts.renderRadialGauge(document.getElementById('mgrRadialGauge'), util, 'Used');
            populateCategoryOptions();
            renderChart();
            renderRecentSubmissions();
            renderExpensesHistory();
            populateSettingsForm();
        }

        function renderChart() {
            if (!state || !state.branch_verified || currentPage !== 'overview') return;
            const trend = state.monthly_trend || [];
            FHCharts.drawAreaTrendChart(
                document.getElementById('mgrTrendCanvas'),
                trend.map(r => r.label),
                [
                    { label: 'Approved', values: trend.map(r => r.approved), color: 'primary' },
                    { label: 'Pending', values: trend.map(r => r.pending), color: 'warning' }
                ],
                curSym()
            );
        }

        function populateCategoryOptions() {
            const cats = state.categories || [];
            const opts = cats.map(c => `<option value="${c.id}">${esc(c.name)}</option>`).join('');
            const submitSel = document.getElementById('expCategory');
            if (submitSel) submitSel.innerHTML = opts || '<option value="">No active categories</option>';
            const filterSel = document.getElementById('mgrCatFilter');
            if (filterSel) {
                const prev = filterSel.value;
                filterSel.innerHTML = '<option value="">All Categories</option>' + opts;
                if (prev) filterSel.value = prev;
            }
        }

        function renderRecentSubmissions() {
            const box = document.getElementById('recentSubmissionsList');
            const rows = (state.expenses || []).slice(0, 5);
            if (!rows.length) {
                box.innerHTML = `<div class="empty-state" style="padding:1.5rem">${FHUI.emptySvg('ledger')}<h3>No Expenses Yet</h3><p style="font-size:0.82rem">Submit a branch expense to begin tracking status updates.</p></div>`;
                return;
            }
            box.innerHTML = rows.map(e => `
                <div class="activity-item" style="justify-content:space-between;align-items:center">
                    <div style="min-width:0">
                        <h4 style="font-size:0.85rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">${esc(e.description)}</h4>
                        <span style="font-size:0.75rem;color:var(--text-secondary)">${esc(e.category_name)} &middot; ${fmtDate(e.expense_date)} &middot; <strong class="num">${money(e.amount)}</strong></span>
                    </div>
                    <div style="display:flex;align-items:center;gap:6px;flex-shrink:0">
                        ${statusBadge(e.status)}
                        <button type="button" class="btn btn-ghost btn-xs" onclick="openMgrExpenseDrawer(${e.id})">Timeline</button>
                    </div>
                </div>
            `).join('');
        }

        function setMgrViewMode(mode) {
            mgrViewMode = mode;
            document.getElementById('mgrViewTable').classList.toggle('active', mode === 'table');
            document.getElementById('mgrViewCard').classList.toggle('active', mode === 'card');
            document.getElementById('mgrTableWrap').style.display = mode === 'table' ? 'block' : 'none';
            document.getElementById('mgrCardWrap').style.display = mode === 'card' ? 'grid' : 'none';
            renderExpensesHistory();
        }

        function sortMgrExpenses(key) {
            if (mgrSort.key === key) mgrSort.dir = mgrSort.dir === 'asc' ? 'desc' : 'asc';
            else { mgrSort.key = key; mgrSort.dir = (key === 'amount' || key === 'expense_date') ? 'desc' : 'asc'; }
            document.querySelectorAll('#page-my-expenses th.sortable').forEach(th => {
                th.classList.remove('sort-asc', 'sort-desc');
                if (th.dataset.sort === mgrSort.key) th.classList.add(mgrSort.dir === 'asc' ? 'sort-asc' : 'sort-desc');
            });
            mgrPage = 1;
            renderExpensesHistory();
        }

        function debouncedMgrFilter() {
            clearTimeout(mgrSearchTimer);
            mgrSearchTimer = setTimeout(() => { mgrPage = 1; renderExpensesHistory(); }, 180);
        }

        function resetMgrFilters() {
            ['mgrSearch', 'mgrCatFilter', 'mgrStatusFilter', 'mgrFromDate', 'mgrToDate'].forEach(id => {
                const el = document.getElementById(id);
                if (el) el.value = '';
            });
            mgrPage = 1;
            renderExpensesHistory();
        }

        function renderExpensesHistory() {
            const q = (document.getElementById('mgrSearch').value || '').trim().toLowerCase();
            const cat = document.getElementById('mgrCatFilter').value;
            const st = document.getElementById('mgrStatusFilter').value;
            const fd = document.getElementById('mgrFromDate').value;
            const td = document.getElementById('mgrToDate').value;

            let filtered = (state.expenses || []).filter(e => {
                if (cat && String(e.category_id) !== cat) return false;
                if (st && e.status !== st) return false;
                if (fd && e.expense_date < fd) return false;
                if (td && e.expense_date > td) return false;
                if (q && !(`${e.description} ${e.vendor_name || ''} ${e.category_name}`.toLowerCase().includes(q))) return false;
                return true;
            });
            filtered = FHUI.sortRows(filtered, mgrSort.key, mgrSort.dir);
            const pgMeta = FHUI.paginate(filtered, mgrPage, 10);
            mgrPage = pgMeta.page;
            const rows = pgMeta.items;
            const tbody = document.getElementById('mgrExpensesBody');
            const cardWrap = document.getElementById('mgrCardWrap');

            if (!rows.length) {
                const emptyHtml = `<div class="empty-state">${FHUI.emptySvg('ledger')}<h3>No Expenses Found</h3><p>Submit a new expense or broaden your filter selection.</p></div>`;
                tbody.innerHTML = `<tr><td colspan="7">${emptyHtml}</td></tr>`;
                cardWrap.innerHTML = `<div style="grid-column:1/-1">${emptyHtml}</div>`;
            } else {
                tbody.innerHTML = rows.map(e => `
                    <tr>
                        <td>${fmtDate(e.expense_date)}</td>
                        <td><span class="badge badge-info" style="border-left:3px solid ${esc(e.category_color || '#376DE8')}">${esc(e.category_name)}</span></td>
                        <td style="max-width:250px">
                            ${esc(e.description)}
                            ${e.vendor_name ? `<div style="font-size:0.75rem;color:var(--text-secondary)">Vendor: ${esc(e.vendor_name)}</div>` : ''}
                            ${e.rejection_reason ? `<div style="font-size:0.75rem;color:var(--status-error);margin-top:3px">${esc(e.rejection_reason)}</div>` : ''}
                        </td>
                        <td class="num sensitive-copy-guard" style="text-align:right;font-weight:700">${money(e.amount)}</td>
                        <td>${statusBadge(e.status)}</td>
                        <td>${e.receipt_path ? `<button type="button" class="btn btn-secondary btn-xs" onclick="viewReceipt(${e.id}, '${esc(e.receipt_filename || 'receipt')}')">View</button>` : '—'}</td>
                        <td style="white-space:nowrap">
                            <button type="button" class="btn btn-ghost btn-xs" onclick="openMgrExpenseDrawer(${e.id})">Timeline</button>
                            ${(e.status === 'draft' || e.status === 'rejected') ? `<button type="button" class="btn btn-secondary btn-xs" onclick="openExpenseModal(${e.id})">${e.status === 'rejected' ? 'Resubmit' : 'Edit'}</button>` : ''}
                            ${(e.status === 'pending' || e.status === 'draft') ? `<button type="button" class="btn btn-danger btn-xs" onclick="cancelExpense(${e.id})">Cancel</button>` : ''}
                        </td>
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
                        <small style="color:var(--text-secondary)">Date: ${fmtDate(e.expense_date)}</small>
                        ${e.rejection_reason ? `<div class="alert alert-error" style="padding:6px 10px;font-size:0.78rem">${esc(e.rejection_reason)}</div>` : ''}
                        <div style="display:flex;gap:8px;margin-top:auto;padding-top:8px">
                            <button type="button" class="btn btn-secondary btn-xs" style="flex:1" onclick="openMgrExpenseDrawer(${e.id})">Timeline</button>
                            ${(e.status === 'draft' || e.status === 'rejected') ? `<button type="button" class="btn btn-primary btn-xs" onclick="openExpenseModal(${e.id})">${e.status === 'rejected' ? 'Resubmit' : 'Edit'}</button>` : ''}
                        </div>
                    </article>
                `).join('');
            }
            FHUI.renderPagination('mgrPagination', pgMeta, (p) => { mgrPage = p; renderExpensesHistory(); });
        }

        function openMgrExpenseDrawer(expenseId) {
            const exp = (state.expenses || []).find(x => Number(x.id) === Number(expenseId));
            if (!exp) return;
            document.getElementById('mgrDrawerBadge').textContent = `CLAIM #${exp.id}`;
            document.getElementById('mgrDrawerTitle').textContent = exp.category_name;

            const hist = exp.status_history || [];
            const timelineHtml = hist.length
                ? `<div class="timeline">${hist.map(h => `
                        <div class="timeline-step ${h.to_status === 'approved' ? 'done' : (h.to_status === 'rejected' || h.to_status === 'cancelled' ? 'rejected' : 'pending')}">
                            <strong>${esc(h.to_status.toUpperCase())} &mdash; ${esc(h.actor_name)}</strong>
                            <span>${esc(h.note || '')} &middot; ${fmtDate(h.created_at)}</span>
                        </div>`).join('')}</div>`
                : `<div class="timeline">
                        <div class="timeline-step done"><strong>Submitted to Finance Hub</strong><span>${fmtDate(exp.created_at || exp.expense_date)}</span></div>
                        <div class="timeline-step ${exp.status === 'approved' ? 'done' : (exp.status === 'rejected' || exp.status === 'cancelled' ? 'rejected' : 'pending')}">
                            <strong>${esc(exp.status.toUpperCase())}</strong><span>${exp.approval_date ? fmtDate(exp.approval_date) : 'Awaiting decision'}</span>
                        </div>
                   </div>`;

            document.getElementById('mgrDrawerBody').innerHTML = `
                <div class="lg-clear" style="border-radius:var(--radius-lg);padding:1rem;margin-bottom:1rem">
                    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:4px">
                        <span style="font-size:0.78rem;color:var(--text-secondary)">Claim Amount</span>
                        ${statusBadge(exp.status)}
                    </div>
                    <div class="num sensitive-copy-guard" style="font-size:1.85rem;font-weight:800">${money(exp.amount)}</div>
                </div>
                <div style="display:grid;gap:8px;font-size:0.88rem">
                    ${exp.vendor_name ? `<div><span style="color:var(--text-secondary)">Vendor:</span> <strong>${esc(exp.vendor_name)}</strong></div>` : ''}
                    <div><span style="color:var(--text-secondary)">Expense Date:</span> <strong>${fmtDate(exp.expense_date)}</strong></div>
                    <div><span style="color:var(--text-secondary)">Purpose:</span> <p style="margin-top:3px">${esc(exp.description)}</p></div>
                    ${exp.notes ? `<div><span style="color:var(--text-secondary)">Encrypted Notes:</span><p style="margin-top:3px;background:var(--lg-clear-bg);padding:8px 10px;border-radius:8px">${esc(exp.notes)}</p></div>` : ''}
                    ${exp.rejection_reason ? `<div class="alert alert-error"><strong>Rejection Reason:</strong> ${esc(exp.rejection_reason)}</div>` : ''}
                    ${exp.receipt_path ? `<div><button type="button" class="btn btn-secondary btn-sm" onclick="viewReceipt(${exp.id}, '${esc(exp.receipt_filename || 'receipt')}')">View Encrypted Receipt</button></div>` : ''}
                </div>
                ${timelineHtml}
            `;

            const footer = document.getElementById('mgrDrawerFooter');
            if (exp.status === 'rejected' || exp.status === 'draft') {
                footer.innerHTML = `<button type="button" class="btn btn-primary" onclick="FHUI.closeModal('mgrExpenseDrawer'); openExpenseModal(${exp.id});">${exp.status === 'rejected' ? 'Correct &amp; Resubmit' : 'Edit Draft'}</button><button type="button" class="btn btn-secondary" onclick="FHUI.closeModal('mgrExpenseDrawer')">Close</button>`;
            } else if (exp.status === 'pending') {
                footer.innerHTML = `<button type="button" class="btn btn-danger" onclick="FHUI.closeModal('mgrExpenseDrawer'); cancelExpense(${exp.id});">Withdraw Request</button><button type="button" class="btn btn-secondary" onclick="FHUI.closeModal('mgrExpenseDrawer')">Close</button>`;
            } else {
                footer.innerHTML = `<button type="button" class="btn btn-secondary" onclick="FHUI.closeModal('mgrExpenseDrawer')">Close</button>`;
            }
            FHUI.openModal('mgrExpenseDrawer');
        }

        function openExpenseModal(expenseId = 0) {
            if (!state || !state.branch_verified) { toast('Your branch access must be verified first.', 'warning'); return; }
            document.getElementById('submitExpenseForm').reset();
            document.getElementById('editExpenseId').value = expenseId;
            selectedReceiptFile = null;
            document.getElementById('localReceiptPreview').style.display = 'none';
            document.getElementById('localReceiptPreview').innerHTML = '';
            document.getElementById('uploadProgressWrap').classList.remove('active');
            document.getElementById('uploadProgressBar').style.width = '0%';

            if (expenseId > 0) {
                const ex = (state.expenses || []).find(x => Number(x.id) === Number(expenseId));
                document.getElementById('expModalPill').textContent = ex?.status === 'rejected' ? 'Resubmit' : 'Edit Draft';
                document.getElementById('newExpenseTitle').textContent = ex?.status === 'rejected' ? `Resubmit Claim #${expenseId}` : `Edit Draft #${expenseId}`;
                document.getElementById('expAmount').value = ex?.amount || '';
                document.getElementById('expDate').value = ex?.expense_date || new Date().toISOString().slice(0, 10);
                document.getElementById('expCategory').value = ex?.category_id || '';
                document.getElementById('expVendor').value = ex?.vendor_name || '';
                document.getElementById('expDesc').value = ex?.description || '';
                document.getElementById('expNotes').value = ex?.notes || '';
                document.getElementById('dropzoneLabel').textContent = ex?.receipt_filename ? `Existing: ${ex.receipt_filename} (optional replace)` : 'Click or drag & drop bill / receipt';
            } else {
                document.getElementById('expModalPill').textContent = 'New Claim';
                document.getElementById('newExpenseTitle').textContent = 'Submit Branch Expense';
                document.getElementById('expDate').value = new Date().toISOString().slice(0, 10);
                document.getElementById('dropzoneLabel').textContent = 'Click or drag & drop bill / receipt';
            }
            updateBudgetImpactHint();
            FHUI.openModal('newExpenseModal');
        }

        function updateBudgetImpactHint() {
            const rem = Number(state?.metrics?.remaining || 0);
            const amt = Number(document.getElementById('expAmount').value || 0);
            const after = rem - amt;
            const hint = document.getElementById('submitBudgetHint');
            hint.className = `alert ${after < 0 ? 'alert-warning' : 'alert-info'}`;
            hint.innerHTML = `Available budget: <strong class="num">${money(rem)}</strong> &rarr; Projected remaining: <strong class="num">${money(after)}</strong>`;
        }

        function handleReceiptPicked(file) {
            if (!file) return;
            if (file.size > 5 * 1024 * 1024) { toast('File exceeds 5MB upload limit.', 'error'); return; }
            selectedReceiptFile = file;
            document.getElementById('dropzoneLabel').textContent = `Selected: ${file.name} (${(file.size / 1024).toFixed(1)} KB)`;
            const prevBox = document.getElementById('localReceiptPreview');
            if (file.type.startsWith('image/')) {
                const reader = new FileReader();
                reader.onload = (e) => {
                    prevBox.style.display = 'block';
                    prevBox.innerHTML = `<img src="${e.target.result}" alt="Receipt preview" style="max-height:130px;border-radius:8px;border:1px solid var(--border-color)">`;
                };
                reader.readAsDataURL(file);
            } else {
                prevBox.style.display = 'block';
                prevBox.innerHTML = `<span class="badge badge-info">PDF Ready: ${esc(file.name)}</span>`;
            }
        }

        function setupDropzone() {
            const dz = document.getElementById('receiptDropzone');
            if (!dz) return;
            dz.addEventListener('dragover', (e) => { e.preventDefault(); dz.classList.add('dragover'); });
            dz.addEventListener('dragleave', () => dz.classList.remove('dragover'));
            dz.addEventListener('drop', (e) => {
                e.preventDefault();
                dz.classList.remove('dragover');
                if (e.dataTransfer.files && e.dataTransfer.files[0]) handleReceiptPicked(e.dataTransfer.files[0]);
            });
        }

        function submitExpenseWithProgress(e, submitMode = 'pending') {
            if (e) e.preventDefault();
            const form = document.getElementById('submitExpenseForm');
            if (!form.reportValidity()) return;

            const editId = Number(document.getElementById('editExpenseId').value);
            const btn = document.getElementById('submitExpenseBtn');
            btn.classList.add('is-loading');
            btn.disabled = true;

            const fd = new FormData();
            fd.append('action', editId > 0 ? 'update_expense' : 'submit_expense');
            if (editId > 0) fd.append('expense_id', String(editId));
            fd.append('submit_mode', submitMode);
            fd.append('csrf_token', CSRF_TOKEN);
            fd.append('amount', document.getElementById('expAmount').value);
            fd.append('expense_date', document.getElementById('expDate').value);
            fd.append('category_id', document.getElementById('expCategory').value);
            fd.append('vendor_name', document.getElementById('expVendor').value.trim());
            fd.append('description', document.getElementById('expDesc').value.trim());
            fd.append('notes', document.getElementById('expNotes').value.trim());
            if (selectedReceiptFile) fd.append('receipt', selectedReceiptFile);

            const wrap = document.getElementById('uploadProgressWrap');
            const bar = document.getElementById('uploadProgressBar');
            const pct = document.getElementById('uploadPctText');
            wrap.classList.add('active');

            const xhr = new XMLHttpRequest();
            xhr.open('POST', '../api/manager.php', true);
            xhr.setRequestHeader('X-CSRF-Token', CSRF_TOKEN);
            xhr.upload.onprogress = (ev) => {
                if (ev.lengthComputable) {
                    const p = Math.round((ev.loaded / ev.total) * 100);
                    bar.style.width = p + '%';
                    pct.textContent = p + '%';
                }
            };
            xhr.onload = async () => {
                btn.classList.remove('is-loading');
                btn.disabled = false;
                try {
                    const res = JSON.parse(xhr.responseText);
                    if (xhr.status >= 200 && xhr.status < 300 && res.success) {
                        FHUI.closeModal('newExpenseModal');
                        toast(res.message || 'Saved successfully.');
                        if (res.warnings && res.warnings.length) toast(res.warnings[0].message, 'warning');
                        await loadDashboard();
                    } else {
                        toast(res.message || 'Submission failed.', 'error');
                    }
                } catch (err) { toast('Unexpected server response.', 'error'); }
            };
            xhr.onerror = () => { btn.classList.remove('is-loading'); btn.disabled = false; toast('Network error submitting expense.', 'error'); };
            xhr.send(fd);
        }

        async function cancelExpense(id) {
            const ok = await FHUI.confirm({
                title: 'Cancel Expense Claim',
                message: 'Are you sure you want to withdraw and cancel this expense?',
                confirmLabel: 'Cancel Expense',
                variant: 'danger'
            });
            if (!ok) return;
            try {
                const res = await apiPost({ action: 'cancel_expense', expense_id: id });
                toast(res.message);
                await loadDashboard();
            } catch (err) { toast(err.message, 'error'); }
        }

        async function loadMgrSecurity() {
            try {
                const res = await fetch('../api/security.php', { credentials: 'same-origin' });
                const data = await res.json();
                if (!res.ok || !data.success) return;
                const totpBox = document.getElementById('mgrTotpCardBody');
                if (document.getElementById('mgrAutoPrivacy')) {
                    document.getElementById('mgrAutoPrivacy').value = String(data.auto_privacy_min || 0);
                }
                if (data.totp_enabled) {
                    totpBox.innerHTML = `<div class="alert alert-success">Two-factor authentication is active.</div><form onsubmit="disableMgrTotp(event)"><div class="form-group"><label class="form-label" for="mgrDisPwd">Confirm Current Password</label><input type="password" id="mgrDisPwd" class="form-control" required></div><button type="submit" class="btn btn-danger btn-sm">Disable 2FA</button></form>`;
                } else {
                    totpBox.innerHTML = `<p style="font-size:0.86rem;color:var(--text-secondary);margin-bottom:10px">Secure your manager account with standard 6-digit authenticator verification.</p><button type="button" class="btn btn-primary btn-sm" onclick="beginMgrTotp()">Configure 2FA</button><div id="mgrTotpArea" style="margin-top:12px"></div>`;
                }
                document.getElementById('mgrSessionsList').innerHTML = (data.sessions || []).map(s => `
                    <div class="activity-item">
                        <div>
                            <h4 style="font-size:0.84rem">${esc(s.id_prefix)} ${s.is_current ? '<span class="badge badge-success">Current</span>' : ''}</h4>
                            <span style="font-size:0.75rem;color:var(--text-secondary)">IP: ${esc(s.ip_address)} &middot; ${fmtDate(s.last_activity_at)}</span>
                        </div>
                    </div>
                `).join('') || '<p style="font-size:0.84rem;color:var(--text-secondary)">No active sessions recorded.</p>';
            } catch (err) {}
        }

        async function secMgrPost(payload) {
            const res = await fetch('../api/security.php', {
                method: 'POST', credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF_TOKEN },
                body: JSON.stringify(Object.assign({}, payload, { csrf_token: CSRF_TOKEN }))
            });
            const d = await res.json();
            if (!res.ok || !d.success) throw new Error(d.message || 'Action failed');
            return d;
        }

        async function beginMgrTotp() {
            try {
                const res = await secMgrPost({ action: 'begin_totp_setup' });
                document.getElementById('mgrTotpArea').innerHTML = `<div class="lg-clear" style="padding:10px;border-radius:10px;margin-bottom:10px"><small>Base32 Secret:</small><br><code>${esc(res.secret)}</code></div><form onsubmit="confirmMgrTotp(event)"><div class="form-group"><label class="form-label" for="mgrTotpCode">6-Digit Code</label><input type="text" id="mgrTotpCode" class="form-control" required maxlength="6"></div><button type="submit" class="btn btn-success btn-sm">Activate 2FA</button></form>`;
            } catch (err) { toast(err.message, 'error'); }
        }

        async function confirmMgrTotp(e) {
            e.preventDefault();
            try {
                const res = await secMgrPost({ action: 'confirm_totp_enable', code: document.getElementById('mgrTotpCode').value.trim() });
                toast('2FA enabled!');
                document.getElementById('mgrTotpCardBody').innerHTML = `<div class="alert alert-warning" style="flex-direction:column;gap:6px"><strong>One-Time Recovery Codes:</strong><code>${(res.recovery_codes || []).map(c => esc(c)).join('<br>')}</code></div>`;
            } catch (err) { toast(err.message, 'error'); }
        }

        async function disableMgrTotp(e) {
            e.preventDefault();
            try {
                const res = await secMgrPost({ action: 'disable_totp', current_password: document.getElementById('mgrDisPwd').value });
                toast(res.message);
                await loadMgrSecurity();
            } catch (err) { toast(err.message, 'error'); }
        }

        async function revokeMgrOtherSessions() {
            try {
                const res = await secMgrPost({ action: 'revoke_other_sessions' });
                toast(res.message);
                await loadMgrSecurity();
            } catch (err) { toast(err.message, 'error'); }
        }

        async function saveMgrPrivacySettings(e) {
            e.preventDefault();
            try {
                const autoPrivacyMin = document.getElementById('mgrAutoPrivacy').value;
                const res = await secMgrPost({ action: 'update_security_settings', auto_privacy_min: autoPrivacyMin });
                if (window.FHTheme && FHTheme.configureAutoPrivacy) FHTheme.configureAutoPrivacy(autoPrivacyMin);
                toast(res.message);
            } catch (err) { toast(err.message, 'error'); }
        }

        function renderNotifications() {
            const badge = document.getElementById('notifCountBadge');
            const list = document.getElementById('notifList');
            const unread = Number(state.unread_count) || 0;
            badge.style.display = unread > 0 ? 'inline-flex' : 'none';
            badge.textContent = unread > 9 ? '9+' : String(unread);

            const items = state.notifications || [];
            if (!items.length) { list.innerHTML = '<div class="empty-state" style="padding:1.5rem"><p>No notifications yet.</p></div>'; return; }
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

        async function markNotificationsRead(notificationId = 0) {
            try { await apiPost({ action: 'mark_notifications_read', notification_id: notificationId }); await loadDashboard(true); } catch (err) {}
        }

        function populateSettingsForm() {
            const u = state.user;
            if (!u) return;
            document.getElementById('setFullName').value = u.full_name || '';
            document.getElementById('setEmail').value = u.email || '';
            document.getElementById('setPhone').value = u.phone || '';
            document.getElementById('sidebarUserName').textContent = u.full_name || '';
            document.getElementById('headerUserName').textContent = u.full_name || '';
            document.getElementById('dropUserName').textContent = u.full_name || '';
            document.getElementById('dropUserEmail').textContent = u.email || '';
        }

        async function saveMgrSettings(e) {
            e.preventDefault();
            try {
                const res = await apiPost({
                    action: 'update_profile',
                    full_name: document.getElementById('setFullName').value.trim(),
                    email: document.getElementById('setEmail').value.trim(),
                    phone: document.getElementById('setPhone').value.trim(),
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

        function openMgrReport(format) {
            const type = document.getElementById('mgrRepType').value;
            const statusVal = document.getElementById('mgrRepStatus').value;
            const status = statusVal === 'all' ? '' : statusVal;
            const from_date = document.getElementById('mgrRepFrom').value;
            const to_date = document.getElementById('mgrRepTo').value;
            const month = document.getElementById('periodMonth').value;
            const year = document.getElementById('periodYear').value;
            const qs = new URLSearchParams({ format, type, status, from_date, to_date, month, year });
            window.open(`../api/reports.php?${qs.toString()}`, '_blank');
        }

        function initCommandPalette() {
            FHCommandPalette.init(() => {
                const items = [
                    { title: 'Branch Overview', subtitle: 'Available allowance & spending trend', group: 'View', run: () => showPage('overview') },
                    { title: 'Submit New Expense', subtitle: 'Create claim or draft with encrypted receipt', group: 'Action', run: () => openExpenseModal(0) },
                    { title: 'Expense History', subtitle: 'Table/card history & approval timelines', group: 'View', run: () => showPage('my-expenses') },
                    { title: 'Branch Reports', subtitle: 'Formula-safe CSV & printable packs', group: 'View', run: () => showPage('my-reports') },
                    { title: 'Security & Two-Factor Auth', subtitle: 'Manage 2FA & active sessions', group: 'Security', run: () => showPage('security') },
                    { title: 'Toggle Privacy Masking', subtitle: 'Mask or reveal sensitive totals', group: 'Privacy', run: () => FHTheme.togglePrivacy() },
                    { title: 'Open Appearance & Wallpaper Studio', subtitle: 'Themes, wallpapers, accents & glass blur', group: 'Studio', run: () => FHUI.openModal('fhAppearanceModal') }
                ];
                if (state && Array.isArray(state.expenses)) {
                    state.expenses.slice(0, 12).forEach(e => {
                        items.push({
                            title: `Claim: ${e.description}`,
                            subtitle: `${e.category_name} • ${money(e.amount)} • ${e.status}`,
                            group: 'Expense',
                            run: () => openMgrExpenseDrawer(e.id)
                        });
                    });
                }
                return items;
            });
        }

        document.addEventListener('DOMContentLoaded', () => {
            FHTheme.onChange(() => renderChart());
            if (FHUI.initCopyDeterrence) FHUI.initCopyDeterrence();
            setupDropzone();
            initCommandPalette();
            loadDashboard();
            window.addEventListener('resize', () => renderChart());
            setInterval(() => { if (!document.hidden) loadDashboard(true); }, 30000);
        });
    </script>
</body>
</html>
