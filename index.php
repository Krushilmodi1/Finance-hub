<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/brand.php';

$activeUser = null;
if ($pdo && isLoggedIn()) {
    $activeUser = syncAuthenticatedUser($pdo);
}
$dashboardUrl = $activeUser
    ? ($activeUser['role'] === 'admin' ? 'pages/admin-dashboard.php' : 'pages/manager-dashboard.php')
    : 'pages/login.php';

$fhAssetPrefix = '';
$fhPageCss = ['assets/css/landing.css'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Finance Hub — Clarity in every expense. Control across every branch. Branch-wise expense management, budget control, and auditable approvals.">
    <title>Finance Hub — Branch-Wise Expense Management</title>
    <?php require __DIR__ . '/includes/theme_head.php'; ?>
</head>
<body>
    <div class="fh-wallpaper-stage" aria-hidden="true"></div>

    <!-- Floating Liquid Glass Navigation -->
    <div class="fh-header-wrap" id="landingHeaderWrap">
        <header class="fh-nav lg-nav">
            <a href="index.php" aria-label="Finance Hub Home"><?= financeHubLogo(true) ?></a>

            <nav class="fh-nav-links" aria-label="Primary navigation">
                <a href="#features">Workspace</a>
                <a href="#workflow">Approval Flow</a>
                <a href="#roles">Roles</a>
                <a href="#themes">Atmosphere</a>
            </nav>

            <div class="fh-nav-actions">
                <?= fhThemeCapsuleSwitch('landingThemeToggle') ?>
                <button type="button" class="header-icon-btn" onclick="FHUI.openModal('fhAppearanceModal')" title="Appearance Studio" aria-label="Appearance settings">
                    <?= fhIcon('palette', 16) ?>
                </button>
                <?php if ($activeUser): ?>
                    <a href="<?= e($dashboardUrl) ?>" class="btn btn-primary btn-sm">Open Workspace</a>
                <?php else: ?>
                    <a href="pages/login.php" class="btn btn-secondary btn-sm">Sign In</a>
                    <a href="pages/register.php" class="btn btn-primary btn-sm">Get Started</a>
                <?php endif; ?>
                <button type="button" class="fh-mobile-menu-btn lg-clear" id="mobileMenuBtn" aria-expanded="false" aria-label="Toggle navigation">
                    <?= fhIcon('menu', 18) ?>
                </button>
            </div>
        </header>

        <div class="fh-mobile-drawer lg-elevated" id="navMenu">
            <a href="#features" class="dropdown-item">Workspace Capabilities</a>
            <a href="#workflow" class="dropdown-item">Approval Workflow</a>
            <a href="#roles" class="dropdown-item">Admin &amp; Manager Roles</a>
            <a href="#themes" class="dropdown-item">Themes &amp; Wallpapers</a>
            <?php if ($activeUser): ?>
                <a href="<?= e($dashboardUrl) ?>" class="btn btn-primary" style="width:100%">Open Workspace</a>
            <?php else: ?>
                <a href="pages/login.php" class="btn btn-secondary" style="width:100%">Sign In</a>
                <a href="pages/register.php" class="btn btn-primary" style="width:100%">Get Started</a>
            <?php endif; ?>
        </div>
    </div>

    <main>
        <!-- Cinematic Hero & Interactive Glass Product Stage -->
        <section class="fh-hero">
            <div class="container">
                <div class="fh-hero-grid">
                    <div class="fh-hero-card lg-frosted fh-reveal">
                        <span class="fh-eyebrow"><?= fhIcon('shield', 14) ?> Multi-Branch Expense Governance</span>
                        <h1>Clarity in every expense. Control across every branch.</h1>
                        <p>
                            Bring your branches, monthly budgets, encrypted receipts, and multi-stage financial approvals together in one calm, connected workspace.
                        </p>
                        <div class="fh-hero-actions">
                            <a href="<?= $activeUser ? e($dashboardUrl) : 'pages/register.php' ?>" class="btn btn-primary btn-lg">
                                <?= $activeUser ? 'Enter Command Center' : 'Get Started' ?>
                                <?= fhIcon('arrow-right', 16) ?>
                            </a>
                            <a href="#features" class="btn btn-secondary btn-lg">Explore Workspace</a>
                        </div>
                    </div>

                    <!-- Interactive Layered Glass Showcase (Illustrative Preview Data) -->
                    <div class="fh-stage-wrap fh-reveal">
                        <div class="fh-stage lg-frosted" data-tilt-stage>
                            <div class="fh-stage-topbar">
                                <div style="display:flex;align-items:center;gap:8px">
                                    <span class="badge badge-accent">Illustrative Preview</span>
                                    <strong style="font-size:0.86rem">Consolidated HQ Ledger</strong>
                                </div>
                                <span class="badge badge-success" id="heroBarReadout">Apr: ₹1,84,200</span>
                            </div>

                            <div class="fh-stage-body">
                                <div class="fh-stage-panel lg-clear">
                                    <div style="font-size:0.75rem;color:var(--text-secondary)">Remaining Organization Budget</div>
                                    <div class="num" style="font-size:1.55rem;font-weight:800;margin:2px 0">₹4,62,400.00</div>
                                    <div class="fh-mini-bars" role="group" aria-label="Interactive monthly spending preview">
                                        <button type="button" class="fh-mini-bar" style="height:48%" data-month="Jan" data-amount="₹1,12,000" aria-label="January spending"></button>
                                        <button type="button" class="fh-mini-bar" style="height:64%" data-month="Feb" data-amount="₹1,48,500" aria-label="February spending"></button>
                                        <button type="button" class="fh-mini-bar" style="height:56%" data-month="Mar" data-amount="₹1,31,900" aria-label="March spending"></button>
                                        <button type="button" class="fh-mini-bar active" style="height:84%" data-month="Apr" data-amount="₹1,84,200" aria-label="April spending"></button>
                                        <button type="button" class="fh-mini-bar" style="height:71%" data-month="May" data-amount="₹1,59,400" aria-label="May spending"></button>
                                    </div>
                                </div>

                                <div class="fh-stage-panel lg-clear" style="display:flex;flex-direction:column;justify-content:space-between;gap:10px">
                                    <div>
                                        <div style="display:flex;justify-content:space-between;font-size:0.78rem;margin-bottom:5px">
                                            <span>North Regional Hub</span>
                                            <strong class="num">72%</strong>
                                        </div>
                                        <div class="progress-bar"><div class="progress-fill" style="width:72%"></div></div>
                                    </div>
                                    <div>
                                        <div style="display:flex;justify-content:space-between;font-size:0.78rem;margin-bottom:5px">
                                            <span>West Operations</span>
                                            <strong class="num">48%</strong>
                                        </div>
                                        <div class="progress-bar"><div class="progress-fill" style="width:48%"></div></div>
                                    </div>
                                    <div style="display:flex;justify-content:space-between;align-items:center;padding-top:4px">
                                        <span style="font-size:0.75rem;color:var(--text-secondary)">Receipt Vault</span>
                                        <span class="badge badge-success">Encrypted</span>
                                    </div>
                                </div>
                            </div>

                            <div class="fh-floating-notif lg-elevated">
                                <div style="display:flex;align-items:center;gap:10px">
                                    <span class="fh-feature-icon" style="margin:0;width:32px;height:32px"><?= fhIcon('check', 15) ?></span>
                                    <div>
                                        <div style="font-size:0.82rem;font-weight:700">Expense Approved &middot; INV-842</div>
                                        <div style="font-size:0.74rem;color:var(--text-secondary)">Branch budget recalculated &amp; logged to audit history</div>
                                    </div>
                                </div>
                                <span class="badge badge-success">Verified</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- Bento Capabilities Showcase -->
        <section class="fh-section" id="features">
            <div class="container">
                <div class="fh-section-head">
                    <div>
                        <span class="badge badge-accent" style="margin-bottom:8px">Connected Financial Architecture</span>
                        <h2>Designed for real financial operations</h2>
                    </div>
                    <p>Every workflow prioritizes accounting integrity, duplicate protection, branch isolation, and rapid executive clarity.</p>
                </div>

                <div class="fh-bento-showcase">
                    <article class="fh-bento-card lg-frosted lg-interactive span-7 fh-reveal">
                        <span class="fh-feature-icon"><?= fhIcon('shield', 20) ?></span>
                        <h3 style="font-size:1.2rem;margin-bottom:8px">Strict Multi-Branch Isolation &amp; Duplicate Guard</h3>
                        <p style="color:var(--text-secondary);font-size:0.92rem">
                            Branch managers view strictly their assigned branch records, while administrators review claims flagged for duplicate amounts, matching receipt hashes, or statistical outliers before funds move.
                        </p>
                    </article>

                    <article class="fh-bento-card lg-frosted lg-interactive span-5 fh-reveal">
                        <span class="fh-feature-icon"><?= fhIcon('lock', 20) ?></span>
                        <h3 style="font-size:1.2rem;margin-bottom:8px">Encrypted Document Vault</h3>
                        <p style="color:var(--text-secondary);font-size:0.92rem">
                            Uploaded invoices are inspected, encrypted at rest, and streamed exclusively after server authorization checks.
                        </p>
                    </article>

                    <article class="fh-bento-card lg-frosted lg-interactive span-4 fh-reveal">
                        <span class="fh-feature-icon"><?= fhIcon('repeat', 20) ?></span>
                        <h3 style="font-size:1.12rem;margin-bottom:8px">Recurring Schedules</h3>
                        <p style="color:var(--text-secondary);font-size:0.89rem">
                            Track recurring rent, utilities, and subscriptions while preserving formal manager submission and admin approval.
                        </p>
                    </article>

                    <article class="fh-bento-card lg-frosted lg-interactive span-4 fh-reveal">
                        <span class="fh-feature-icon"><?= fhIcon('eye', 20) ?></span>
                        <h3 style="font-size:1.12rem;margin-bottom:8px">Privacy Mode &amp; Watermarks</h3>
                        <p style="color:var(--text-secondary);font-size:0.89rem">
                            Toggle visual masking for sensitive totals in open offices and add account watermarks on exported packs.
                        </p>
                    </article>

                    <article class="fh-bento-card lg-frosted lg-interactive span-4 fh-reveal">
                        <span class="fh-feature-icon"><?= fhIcon('report', 20) ?></span>
                        <h3 style="font-size:1.12rem;margin-bottom:8px">Executive Reporting</h3>
                        <p style="color:var(--text-secondary);font-size:0.89rem">
                            Export reconciled CSV ledgers protected against formula injection or open clean print-to-PDF financial summaries.
                        </p>
                    </article>
                </div>
            </div>
        </section>

        <!-- Interactive 6-Step Approval Workflow -->
        <section class="fh-section" id="workflow">
            <div class="container">
                <div class="fh-section-head">
                    <div>
                        <span class="badge badge-info" style="margin-bottom:8px">Auditable State Machine</span>
                        <h2>Six-step approval governance</h2>
                    </div>
                    <p>Select any stage to inspect how accountability and budget controls work end to end.</p>
                </div>

                <div class="fh-workflow-rail fh-reveal" role="tablist" aria-label="Approval workflow steps">
                    <button type="button" class="fh-workflow-step lg-clear active" data-step="1" role="tab">
                        <span class="fh-step-index">1</span>
                        <h4 style="font-size:0.88rem">Submission</h4>
                    </button>
                    <button type="button" class="fh-workflow-step lg-clear" data-step="2" role="tab">
                        <span class="fh-step-index">2</span>
                        <h4 style="font-size:0.88rem">Receipt Vault</h4>
                    </button>
                    <button type="button" class="fh-workflow-step lg-clear" data-step="3" role="tab">
                        <span class="fh-step-index">3</span>
                        <h4 style="font-size:0.88rem">Admin Review</h4>
                    </button>
                    <button type="button" class="fh-workflow-step lg-clear" data-step="4" role="tab">
                        <span class="fh-step-index">4</span>
                        <h4 style="font-size:0.88rem">Approve / Reject</h4>
                    </button>
                    <button type="button" class="fh-workflow-step lg-clear" data-step="5" role="tab">
                        <span class="fh-step-index">5</span>
                        <h4 style="font-size:0.88rem">Budget Sync</h4>
                    </button>
                    <button type="button" class="fh-workflow-step lg-clear" data-step="6" role="tab">
                        <span class="fh-step-index">6</span>
                        <h4 style="font-size:0.88rem">Financial Insights</h4>
                    </button>
                </div>

                <div class="lg-frosted" style="margin-top:14px;padding:1.15rem 1.35rem;border-radius:var(--radius-xl)">
                    <p id="workflowDetailText" style="font-size:0.94rem;color:var(--text-primary)">
                        Branch managers record vendor details, amounts, dates, and optional notes with draft saving or immediate submission.
                    </p>
                </div>
            </div>
        </section>

        <!-- Interactive Role Experience Showcase -->
        <section class="fh-section" id="roles">
            <div class="container">
                <div class="fh-section-head">
                    <div>
                        <span class="badge badge-accent" style="margin-bottom:8px">Role-Tailored Clarity</span>
                        <h2>Built for headquarters and every regional branch</h2>
                    </div>
                    <div class="segmented-control" role="tablist" aria-label="Role preview switcher">
                        <button type="button" class="seg-btn active" data-role-tab="admin">Administrator</button>
                        <button type="button" class="seg-btn" data-role-tab="manager">Branch Manager</button>
                    </div>
                </div>

                <div class="fh-role-panel lg-frosted fh-reveal">
                    <div id="roleShowcaseContent"></div>
                    <div id="roleShowcaseCard" class="lg-clear" style="padding:1.5rem;border-radius:var(--radius-xl)"></div>
                </div>
            </div>
        </section>

        <!-- Light & Dark Atmospheric Material Showcase -->
        <section class="fh-section" id="themes">
            <div class="container">
                <div class="fh-section-head">
                    <div>
                        <span class="badge badge-info" style="margin-bottom:8px">Visual Personalization</span>
                        <h2>Daylight clarity and midnight poise</h2>
                    </div>
                    <p>Switch seamlessly between Alpine Dawn daylight and calm Midnight Peaks night ambiance—or open Appearance Studio to choose any of six backdrops.</p>
                </div>

                <div class="fh-theme-pair fh-reveal">
                    <div class="fh-theme-demo-card fh-theme-demo-light">
                        <div>
                            <span class="badge badge-info" style="background:rgba(255,255,255,0.65);color:#17263D">Light Mode</span>
                            <h3 style="margin-top:10px;color:#17263D">Alpine Dawn &amp; Pearl Glass</h3>
                            <p style="font-size:0.88rem;color:#43546B;margin-top:6px">Luminous cool-slate contrast with frosted translucent surfaces.</p>
                        </div>
                        <button type="button" class="btn btn-secondary btn-sm" style="align-self:flex-start" onclick="FHTheme.setTheme('light')">Preview Light Mode</button>
                    </div>

                    <div class="fh-theme-demo-card fh-theme-demo-dark">
                        <div>
                            <span class="badge badge-info" style="background:rgba(255,255,255,0.14);color:#F0F5FF">Dark Mode</span>
                            <h3 style="margin-top:10px;color:#F0F5FF">Midnight Peaks &amp; Moonlight Glass</h3>
                            <p style="font-size:0.88rem;color:#B0C0D6;margin-top:6px">Deep navy horizon with subtle rim highlights for effortless night focus.</p>
                        </div>
                        <button type="button" class="btn btn-secondary btn-sm" style="align-self:flex-start;color:#F0F5FF;border-color:rgba(255,255,255,0.3)" onclick="FHTheme.setTheme('dark')">Preview Dark Mode</button>
                    </div>
                </div>
            </div>
        </section>
    </main>

    <!-- Atmospheric Footer -->
    <footer class="fh-footer">
        <div class="container">
            <div class="fh-footer-card lg-frosted">
                <div>
                    <?= financeHubLogo(true) ?>
                    <p style="color:var(--text-secondary);font-size:0.88rem;margin-top:12px;max-width:340px">
                        Branch-wise expense governance, budget pacing, and auditable financial workflows built for distributed organizations.
                    </p>
                </div>
                <div class="fh-footer-links">
                    <strong style="color:var(--text-primary);margin-bottom:4px">Platform</strong>
                    <a href="#features">Workspace Capabilities</a>
                    <a href="#workflow">Approval Governance</a>
                    <a href="#roles">Role Experience</a>
                    <a href="#themes">Themes &amp; Appearance</a>
                </div>
                <div class="fh-footer-links">
                    <strong style="color:var(--text-primary);margin-bottom:4px">Workspace Access</strong>
                    <a href="pages/login.php">Sign In</a>
                    <a href="pages/register.php">Create Organization</a>
                    <a href="<?= e($dashboardUrl) ?>">Dashboard</a>
                    <span style="margin-top:8px;font-size:0.78rem;color:var(--text-muted)">&copy; <?= date('Y') ?> Finance Hub</span>
                </div>
            </div>
        </div>
    </footer>

    <?php require __DIR__ . '/includes/app_overlays.php'; ?>

    <script src="assets/js/theme.js?v=20"></script>
    <script src="assets/js/motion.js?v=20"></script>
    <script src="assets/js/ui.js?v=20"></script>
    <script src="assets/js/main.js?v=20"></script>
</body>
</html>
